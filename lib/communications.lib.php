<?php
/**
 * Module:      communications.lib.php
 * Description: Recipient-group resolution, auto-appended content-block compilers, and
 *              personalization-tag substitution for the Communications Center.
 */

// Hard application-level ceilings - never DB-configurable. An admin's own hourly/daily input
// (prefsCommSendLimitHourly/Daily) is clamped to these regardless of what they type; see
// includes/process/process_prefs.inc.php. Grounded in real consumer-SMTP figures (Yahoo's
// 100/hr, Zoho Standard's 250/day are the tightest common ones) - these ceilings sit above
// free-tier limits deliberately, since the goal is stopping the app itself from being a spam
// cannon, not guaranteeing deliverability on every possible provider.
if (!defined('COMM_SEND_LIMIT_HOURLY_MAX')) define('COMM_SEND_LIMIT_HOURLY_MAX', 250);
if (!defined('COMM_SEND_LIMIT_DAILY_MAX')) define('COMM_SEND_LIMIT_DAILY_MAX', 1000);
// Sends above this many recipients require an explicit "you are about to email N people" confirmation.
if (!defined('COMM_RECIPIENT_CONFIRM_THRESHOLD')) define('COMM_RECIPIENT_CONFIRM_THRESHOLD', 100);
// This many consecutive send failures on one communication's queue rows sets comm_flagged=1 and
// halts further processing of that communication until an admin reviews it.
if (!defined('COMM_CONSECUTIVE_FAILURE_LIMIT')) define('COMM_CONSECUTIVE_FAILURE_LIMIT', 3);
// Rows drained per invocation of drain_mail_queue() - this is piggybacked on ordinary admin
// page-load traffic (no cron exists in this codebase), so one invocation must stay cheap rather
// than draining an entire backlog synchronously inside a single page request.
if (!defined('COMM_DRAIN_BATCH_MAX')) define('COMM_DRAIN_BATCH_MAX', 25);

// Every merge tag comm_substitute_tags() recognizes - kept as one list so a BCC send (which
// never calls comm_substitute_tags(), since a shared body can't be personalized) can be checked
// against exactly the same set rather than a second, driftable copy.
if (!defined('COMM_MERGE_TAGS')) define('COMM_MERGE_TAGS', array(
	'[first-name]', '[last-name]', '[email]', '[phone]', '[address]', '[club]',
	'[competition-name]', '[competition-link]',
	'[dropoff-locations]', '[judging-sessions]', '[non-judging-sessions]'
));

/**
 * TRUE if $text contains any recognized merge tag - used to block BCC sends (which can't
 * personalize/substitute at all) from silently mailing out literal, unsubstituted tag text.
 */
function comm_contains_merge_tags($text) {
	foreach (COMM_MERGE_TAGS as $tag) {
		if (strpos($text, $tag) !== FALSE) return TRUE;
	}
	return FALSE;
}

/**
 * TRUE if this communication still has at least one 'pending' mail_queue row - i.e. it's
 * genuinely still queued, as opposed to communications.comm_in_process, which is always reset
 * back to 0 at the end of the one synchronous pass a send runs in, even when plenty of its
 * recipients ended up deferred into mail_queue to drain later. mail_queue rows are rendered
 * snapshots (subject/body baked in at the time they were queued) - editing the communication can
 * never retroactively change them, and sending again would resolve the audience fresh and
 * create a second, overlapping batch under the same comm_id, risking recipients who are in both
 * batches getting emailed twice. Used by admin/communications.admin.php and includes/process/
 * process_communications.inc.php to block editing/re-sending until that queue is drained or
 * cancelled. Deliberately does not count 'failed' rows (left behind once a communication is
 * comm_flagged/Halted - see process_mail_queue.inc.php) - those will never fire again on their
 * own, so they're not a staleness/duplicate risk, just leftover bookkeeping a cancel cleans up.
 */
function comm_has_pending_queue($comm_id) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('queue_comm_id', $comm_id);
	$db_conn->where('queue_status', 'pending');
	$row = $db_conn->getOne($mail_queue_db_table, "COUNT(*) as c");

	return (!empty($row)) && ((int)$row['c'] > 0);

}

/**
 * Bulk mail_queue rows (queue_comm_id set) that have been sitting pending for longer than
 * $hours_threshold - the account-wide send budget has likely been holding them back the whole
 * time. Used to gate the admin/default.admin.php and admin/communications.admin.php auto-drain
 * piggyback behind a warning modal (continue, or halt that communication) rather than letting
 * it keep silently draining unattended. Already-flagged (Halted) communications are excluded -
 * they already have their own Unflag-and-Resume recovery path, so there's no need to also nag
 * about them here.
 */
function comm_stale_pending_queue($hours_threshold = 24) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$cutoff = time() - ($hours_threshold * 3600);

	$db_conn->where('queue_status', 'pending');
	$db_conn->where('queue_comm_id', 0, '>');
	$db_conn->where('queue_created_at', $cutoff, '<');
	$db_conn->groupBy('queue_comm_id');
	$rows_queue = $db_conn->get($mail_queue_db_table, null, "queue_comm_id, COUNT(*) as pending_count, MIN(queue_created_at) as oldest_created_at");

	if (empty($rows_queue)) return array();

	$stale = array();

	foreach ($rows_queue as $row_queue) {

		$db_conn->where('id', (int)$row_queue['queue_comm_id']);
		$row_comm = $db_conn->getOne($communications_db_table, "comm_title, comm_flagged");

		if ((!$row_comm) || ($row_comm['comm_flagged'] == 1)) continue;

		$stale[] = array(
			'comm_id' => (int)$row_queue['queue_comm_id'],
			'comm_title' => $row_comm['comm_title'],
			'pending_count' => (int)$row_queue['pending_count'],
			'oldest_created_at' => (int)$row_queue['oldest_created_at']
		);

	}

	return $stale;

}

// Shared brewer columns every recipient-resolving query below pulls, so every recipient row
// (regardless of which group matched it) has what comm_substitute_tags() needs for
// [email]/[phone]/[address]/[club] without a separate per-recipient lookup.
if (!defined('COMM_RECIPIENT_BREWER_COLUMNS')) define('COMM_RECIPIENT_BREWER_COLUMNS', "brewerFirstName, brewerLastName, brewerEmail, brewerPhone1, brewerAddress, brewerCity, brewerState, brewerZip, brewerClubs, brewerJudge, brewerSteward, brewerStaff");

/**
 * Formats a brewer row's address columns into one line: "street, city, state zip" - any
 * missing piece is dropped rather than leaving stray punctuation.
 */
function comm_format_brewer_address($row) {

	$city_state_zip = trim(trim(($row['brewerCity'] ?? '').($row['brewerState'] ? ', '.$row['brewerState'] : '')).' '.($row['brewerZip'] ?? ''));

	$parts = array_filter(array(trim($row['brewerAddress'] ?? ''), $city_state_zip));

	return implode(', ', $parts);

}

/**
 * Resolves a recipient-group key into a flat array of recipient rows:
 * [{id, name, email, phone, address, club, type}, ...] - "type" is the brewer-table role the
 * person matched on ("judge","steward","staff","participant"), used only for display, not for
 * re-filtering.
 *
 * $group_key one of: "judges", "stewards", "staff", "assigned_judges", "assigned_stewards",
 * "assigned_staff", "participants", "participants_with_entries", "participants_non_paid".
 */
function comm_resolve_group($group_key) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$recipients = array();

	if (in_array($group_key, array("judges", "stewards", "staff"))) {

		$column = ($group_key == "judges") ? "brewerJudge" : (($group_key == "stewards") ? "brewerSteward" : "brewerStaff");

		$sql = sprintf("SELECT b.uid, b.%s FROM %s b WHERE b.%s = 'Y';", str_replace(', ', ', b.', COMM_RECIPIENT_BREWER_COLUMNS), $brewer_db_table, $column);
		$rows = $db_conn->rawQuery($sql);

		foreach ($rows as $row) {
			if (empty($row['brewerEmail'])) continue;
			$recipients[] = array(
				'id' => $row['uid'],
				'name' => trim($row['brewerFirstName'].' '.$row['brewerLastName']),
				'email' => $row['brewerEmail'],
				'phone' => $row['brewerPhone1'],
				'address' => comm_format_brewer_address($row),
				'club' => $row['brewerClubs'],
				'type' => ($group_key == "judges") ? "judge" : (($group_key == "stewards") ? "steward" : "staff")
			);
		}

	}

	// "judges"/"stewards"/"staff" above are the self-declared willingness pool
	// (brewerJudge/brewerSteward/brewerStaff = 'Y' on the brewer table itself - anyone who said
	// they're willing, whether or not they've actually been put on the roster). These three are
	// the narrower, already-vetted pool assignments are actually made from: rows in the staff
	// table (added via Admin > Participants' "Make Staff/Judge/Steward" actions) with the
	// matching staff_judge/staff_steward/staff_staff flag set - same distinction and join
	// includes/db/output_email_export.db.php's "judges"/"stewards"/"staff" filters already draw
	// (there, confusingly, under the SAME group names this function uses for the willingness
	// pool above - no relation between the two naming schemes).
	elseif (in_array($group_key, array("assigned_judges", "assigned_stewards", "assigned_staff"))) {

		$column = ($group_key == "assigned_judges") ? "staff_judge" : (($group_key == "assigned_stewards") ? "staff_steward" : "staff_staff");
		$type = ($group_key == "assigned_judges") ? "judge" : (($group_key == "assigned_stewards") ? "steward" : "staff");

		$sql = sprintf("SELECT br.uid, br.%s FROM %s br, %s s WHERE s.%s = 1 AND s.uid = br.uid;", str_replace(', ', ', br.', COMM_RECIPIENT_BREWER_COLUMNS), $brewer_db_table, $staff_db_table, $column);
		$rows = $db_conn->rawQuery($sql);

		foreach ($rows as $row) {
			if (empty($row['brewerEmail'])) continue;
			$recipients[] = array(
				'id' => $row['uid'],
				'name' => trim($row['brewerFirstName'].' '.$row['brewerLastName']),
				'email' => $row['brewerEmail'],
				'phone' => $row['brewerPhone1'],
				'address' => comm_format_brewer_address($row),
				'club' => $row['brewerClubs'],
				'type' => $type
			);
		}

	}

	elseif ($group_key == "participants") {

		$db_conn->where('uid', 1, '>');
		$rows = $db_conn->get($brewer_db_table, null, "uid, ".COMM_RECIPIENT_BREWER_COLUMNS);

		foreach ($rows as $row) {
			if (empty($row['brewerEmail'])) continue;
			$recipients[] = array(
				'id' => $row['uid'],
				'name' => trim($row['brewerFirstName'].' '.$row['brewerLastName']),
				'email' => $row['brewerEmail'],
				'phone' => $row['brewerPhone1'],
				'address' => comm_format_brewer_address($row),
				'club' => $row['brewerClubs'],
				'type' => 'participant'
			);
		}

	}

	elseif ($group_key == "participants_with_entries") {

		$sql = sprintf("SELECT DISTINCT b.uid, b.%s FROM %s b, %s e WHERE e.brewBrewerID = b.uid AND e.brewConfirmed = 1;", str_replace(', ', ', b.', COMM_RECIPIENT_BREWER_COLUMNS), $brewer_db_table, $brewing_db_table);
		$rows = $db_conn->rawQuery($sql);

		foreach ($rows as $row) {
			if (empty($row['brewerEmail'])) continue;
			$recipients[] = array(
				'id' => $row['uid'],
				'name' => trim($row['brewerFirstName'].' '.$row['brewerLastName']),
				'email' => $row['brewerEmail'],
				'phone' => $row['brewerPhone1'],
				'address' => comm_format_brewer_address($row),
				'club' => $row['brewerClubs'],
				'type' => 'participant'
			);
		}

	}

	elseif ($group_key == "participants_non_paid") {

		if (!function_exists('total_fees')) include (LIB.'common.lib.php');

		$sql = sprintf("SELECT DISTINCT b.uid, b.%s FROM %s b, %s e WHERE e.brewBrewerID = b.uid AND e.brewConfirmed = 1;", str_replace(', ', ', b.', COMM_RECIPIENT_BREWER_COLUMNS), $brewer_db_table, $brewing_db_table);
		$rows = $db_conn->rawQuery($sql);

		foreach ($rows as $row) {

			if (empty($row['brewerEmail'])) continue;

			$owed = total_fees($_SESSION['contestEntryFee'], $_SESSION['contestEntryFee2'], $_SESSION['contestEntryFeeDiscount'], $_SESSION['contestEntryFeeDiscountNum'], $_SESSION['contestEntryCap'], $_SESSION['contestEntryFeePasswordNum'], $row['uid'], "default", $_SESSION['comp_id']);
			$paid = total_fees_paid($_SESSION['contestEntryFee'], $_SESSION['contestEntryFee2'], $_SESSION['contestEntryFeeDiscount'], $_SESSION['contestEntryFeeDiscountNum'], $_SESSION['contestEntryCap'], $_SESSION['contestEntryFeePasswordNum'], $row['uid'], "default", $_SESSION['comp_id']);

			if ($owed <= $paid) continue;

			$recipients[] = array(
				'id' => $row['uid'],
				'name' => trim($row['brewerFirstName'].' '.$row['brewerLastName']),
				'email' => $row['brewerEmail'],
				'phone' => $row['brewerPhone1'],
				'address' => comm_format_brewer_address($row),
				'club' => $row['brewerClubs'],
				'type' => 'participant'
			);

		}

	}

	return $recipients;

}

/**
 * Resolves a full audience - selected groups plus individually-picked brewers - into a flat,
 * de-duplicated array of recipient rows: [{id, name, email, type}, ...]. Keyed/de-duplicated by
 * lowercased email so the same person reached via two different selected groups (or a group and
 * an individual pick) is only ever counted/emailed once. Shared by the actual send
 * (includes/process/process_communications.inc.php) and the Compose page's audience-preview AJAX
 * endpoint (ajax/communications_resolve_audience.ajax.php), so both always agree on who's in it.
 *
 * $post_groups: array of group keys (see comm_resolve_group()). $post_individuals: array of
 * brewer uids.
 */
function comm_resolve_audience($post_groups, $post_individuals) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$recipients = array();

	foreach ($post_groups as $group_key) {
		foreach (comm_resolve_group($group_key) as $recipient) {
			$recipients[strtolower($recipient['email'])] = $recipient;
		}
	}

	if (!empty($post_individuals)) {

		$db_conn->where('uid', $post_individuals, 'in');
		$rows_individuals = $db_conn->get($brewer_db_table, null, "uid, ".COMM_RECIPIENT_BREWER_COLUMNS);

		foreach ($rows_individuals as $row) {

			if (empty($row['brewerEmail'])) continue;

			$type = 'participant';
			if ($row['brewerJudge'] == 'Y') $type = 'judge';
			elseif ($row['brewerSteward'] == 'Y') $type = 'steward';
			elseif ($row['brewerStaff'] == 'Y') $type = 'staff';

			$recipients[strtolower($row['brewerEmail'])] = array(
				'id' => $row['uid'],
				'name' => trim($row['brewerFirstName'].' '.$row['brewerLastName']),
				'email' => $row['brewerEmail'],
				'phone' => $row['brewerPhone1'],
				'address' => comm_format_brewer_address($row),
				'club' => $row['brewerClubs'],
				'type' => $type
			);

		}

	}

	// Account-level opt-out (brewerCommOptOut='Y') - blocks every Comms Center send
	// unconditionally, regardless of comm_purpose, no exception for Transactional/operational
	// messages. This is the single choke point: both the real send
	// (includes/process/process_communications.inc.php) and the audience-preview AJAX endpoint
	// (ajax/communications_resolve_audience.ajax.php) call only this function, never
	// comm_resolve_group() directly - so the Compose form's own per-group $group_counts estimate
	// (admin/communications.admin.php) is NOT filtered here and can slightly overcount an
	// opted-out recipient, same already-accepted direction as that estimate's own
	// group/individual-overlap overcounting.
	if (!empty($recipients)) {

		$recipient_ids = array_column($recipients, 'id');
		$db_conn->where('uid', $recipient_ids, 'in');
		$db_conn->where('brewerCommOptOut', 'Y');
		$rows_opted_out = $db_conn->get($brewer_db_table, null, "uid");

		$opted_out_ids = array();
		foreach ($rows_opted_out as $row_opt) $opted_out_ids[] = (int)$row_opt['uid'];

		if (!empty($opted_out_ids)) {
			foreach ($recipients as $key => $recipient) {
				if (in_array((int)$recipient['id'], $opted_out_ids)) unset($recipients[$key]);
			}
		}

	}

	return array_values($recipients);

}

// Shared table chrome for every auto-append content block below - matches
// includes/process/process_users_register.inc.php's existing bordered-table convention for
// generated emails, with a header row added since these list multiple rows per recipient.
if (!defined('COMM_BLOCK_TABLE_OPEN')) define('COMM_BLOCK_TABLE_OPEN', "<table cellpadding='5' cellspacing='0' border='1' style='border-collapse: collapse;'>\r\n");

/**
 * Compiles a recipient's own confirmed entries into an HTML table, appended below the admin's
 * authored message. Always offered when sending to participants. Returns "" when the recipient
 * has no confirmed entries - the caller (comm_compile_blocks()) treats that as "don't send this
 * email at all" when Entries was one of the selected blocks, rather than sending a message that
 * implies entries exist when there are none.
 */
function comm_block_entries($user_id) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewBrewerID', $user_id);
	$db_conn->where('brewConfirmed', '1');
	$db_conn->orderBy('id', 'ASC');
	$rows = $db_conn->get($brewing_db_table, null, "id, brewName, brewStyle");

	if (empty($rows)) return "";

	$html = "<p><strong>Your Entries</strong></p>\r\n".COMM_BLOCK_TABLE_OPEN;
	$html .= "<tr><th align='left'>Entry #</th><th align='left'>Name</th><th align='left'>Style</th></tr>\r\n";
	foreach ($rows as $row) {
		$html .= sprintf("<tr><td>%s</td><td>%s</td><td>%s</td></tr>\r\n", h($row['id']), h($row['brewName']), h($row['brewStyle']));
	}
	$html .= "</table>\r\n";

	return $html;

}

/**
 * Compiles a recipient's own results into an HTML table. Only ever called by the caller when
 * prefsDisplayWinners == 'Y' (the checkbox's own visibility gate in admin/communications.admin.php),
 * but that alone doesn't mean results are actually out yet - this function independently re-checks
 * the real release timing itself (same as includes/constants.inc.php's $show_scores/$show_scoresheets
 * and eval/db.eval.php's token-access gate), since a send could happen at any time regardless of
 * what the checkbox's visibility implied. Score and the Scoresheets link are shown once scoresheets
 * are viewable (results release OR the earlier Scoresheet Early-Release date, whichever comes first -
 * the score is already visible on the scoresheet itself once that's viewable, so there's no reason to
 * additionally hide it here); Mini BOS and Result/placement stay hidden until results themselves
 * release, since those reveal competitive standing. Mirrors the column structure of the recipient's
 * own Entries list table (pub/brewer_entries.pub.php) in its $show_scores state: Entry #, Judging #,
 * Name, Style, Score, Mini BOS (when prefsDisplayTableAwards is on), Result/Place - every confirmed
 * entry is listed, not only the ones that placed, same as that table shows blank Score/Result cells
 * rather than omitting the row. Returns "" when the recipient has no confirmed entries, or when
 * nothing is releasable yet at all - see comm_block_entries() above for why the caller treats "" as
 * "don't send".
 */
function comm_block_results($user_id) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	if (!function_exists('winner_check')) include (LIB.'common.lib.php');

	$results_released = (($_SESSION['prefsDisplayWinners'] == 'Y') && (judging_winner_display($_SESSION['prefsWinnerDelay'])));
	$scoresheets_released = ($results_released) || (($_SESSION['prefsDisplayScoresheets'] == 'Y') && (judging_winner_display($_SESSION['prefsScoresheetDelay'])));

	if ((!$results_released) && (!$scoresheets_released)) return "";

	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewBrewerID', $user_id);
	$db_conn->where('brewConfirmed', '1');
	$db_conn->orderBy('id', 'ASC');
	$rows = $db_conn->get($brewing_db_table, null, "id, brewName, brewStyle, brewJudgingNumber");

	if (empty($rows)) return "";

	$show_score = $scoresheets_released;
	$show_result = $results_released;
	$show_mini_bos = ($results_released) && ($_SESSION['prefsDisplayTableAwards'] == 1);

	// Built per-row first, keeping each row's scoresheet link (or "") alongside its other
	// cells rather than concatenated into one string yet - whether the Scoresheets column
	// gets shown at all (below) depends on whether ANY row in this set actually has one,
	// which isn't known until after this loop finishes.
	$row_cells = array();
	$any_scoresheet_link = FALSE;
	foreach ($rows as $row) {
		$score = ($show_score) ? score_check($row['id'], $judging_scores_db_table) : "";
		$result = ($show_result) ? winner_check($row['id'], $judging_scores_db_table, $judging_tables_db_table, $brewing_db_table, $_SESSION['prefsWinnerMethod']) : "";
		$scoresheet_link = "";
		if ($scoresheets_released) {
			// Links to every judge's evaluation of this entry via one shared, per-entry
			// token (eval_token_for_entry() keeps all of an entry's evaluation rows
			// aligned onto it) - works with no login, same as the in-app "View" link's
			// view=all semantics (pub/brewer_entries.pub.php), gated by the same
			// release-timing check at view time (eval/db.eval.php).
			$eval_token = eval_token_for_entry($row['id']);
			if (!empty($eval_token)) {
				$scoresheet_link = sprintf("<a href=\"%s\" target=\"_blank\">View</a>", h($base_url."includes/output.inc.php?section=evaluation&go=default&view=all&id=".$row['id']."&token=".urlencode($eval_token)));
				$any_scoresheet_link = TRUE;
			}
		}
		$cells = sprintf("<td>%s</td>", h(sprintf("%06s", $row['id'])));
		$cells .= sprintf("<td>%s</td>", h(sprintf("%06s", $row['brewJudgingNumber'])));
		$cells .= sprintf("<td>%s</td>", h($row['brewName']));
		$cells .= sprintf("<td>%s</td>", h($row['brewStyle']));
		if ($show_score) $cells .= sprintf("<td>%s</td>", h($score));
		if ($show_mini_bos) $cells .= sprintf("<td>%s</td>", (minibos_check($row['id'], $judging_scores_db_table)) ? "Yes" : "&nbsp;");
		if ($show_result) $cells .= sprintf("<td>%s</td>", h($result));
		$row_cells[] = array('cells' => $cells, 'scoresheet_link' => $scoresheet_link);
	}

	$rows_html = "";
	foreach ($row_cells as $row_cell) {
		$rows_html .= "<tr>".$row_cell['cells'];
		if ($any_scoresheet_link) $rows_html .= sprintf("<td>%s</td>", (!empty($row_cell['scoresheet_link'])) ? $row_cell['scoresheet_link'] : "&nbsp;");
		$rows_html .= "</tr>\r\n";
	}

	$html = "<p><strong>Your Results</strong></p>\r\n".COMM_BLOCK_TABLE_OPEN;
	$html .= "<tr><th align='left'>Entry #</th><th align='left'>Judging #</th><th align='left'>Name</th><th align='left'>Style</th>";
	if ($show_score) $html .= "<th align='left'>Score</th>";
	if ($show_mini_bos) $html .= "<th align='left'>Mini BOS</th>";
	if ($show_result) $html .= "<th align='left'>Result</th>";
	if ($any_scoresheet_link) $html .= "<th align='left'>Scoresheets</th>";
	$html .= "</tr>\r\n";
	$html .= $rows_html;
	$html .= "</table>\r\n";

	return $html;

}

/**
 * Compiles a recipient's own judge/steward table assignment(s) into an HTML table. Only ever
 * called by the caller when the selected audience includes Judges and/or Stewards. Returns ""
 * when the recipient has no assignment yet - see comm_block_entries() above for why the caller
 * treats that as "don't send".
 */
function comm_block_table_assignments($user_id) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$sql = sprintf("SELECT a.assignTable, a.assignment, a.assignRound, a.assignRoles, t.tableName, t.tableLocation, t.tableNumber FROM %s a, %s t WHERE a.bid = ? AND a.assignment IN ('J','S') AND t.id = a.assignTable ORDER BY t.tableNumber ASC;", $judging_assignments_db_table, $judging_tables_db_table);
	$rows = $db_conn->rawQuery($sql, array($user_id));

	if (empty($rows)) return "";

	$html = "<p><strong>Your Table Assignment(s)</strong></p>\r\n".COMM_BLOCK_TABLE_OPEN;
	$html .= "<tr><th align='left'>Table</th><th align='left'>Role</th><th align='left'>Location Name</th><th align='left'>Location Address</th><th align='left'>Date/Time</th></tr>\r\n";
	foreach ($rows as $row) {

		$role = ($row['assignment'] == 'J') ? 'Judge' : 'Steward';

		// Judge-only designations - assignRoles stores comma-separated substring tokens
		// ("HJ","TL","MBOS"), same convention output/pullsheets.output.php and
		// lib/common.lib.php already display these from.
		if (($row['assignment'] == 'J') && (!empty($row['assignRoles']))) {
			$role_designations = array();
			if (strpos($row['assignRoles'], "HJ") !== FALSE) $role_designations[] = "Head Judge";
			if (strpos($row['assignRoles'], "TL") !== FALSE) $role_designations[] = "Team Lead";
			if (strpos($row['assignRoles'], "MBOS") !== FALSE) $role_designations[] = "Mini-BOS Judge";
			if (!empty($role_designations)) $role .= " (".implode(", ", $role_designations).")";
		}

		$location = (!empty($row['tableLocation'])) ? comm_resolve_location($row['tableLocation']) : array();
		$html .= sprintf("<tr><td>%s &ndash; %s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>\r\n", h($row['tableNumber']), h($row['tableName']), $role, isset($location['name']) ? $location['name'] : '', isset($location['address']) ? $location['address'] : '', isset($location['date_time']) ? $location['date_time'] : '');
	}
	$html .= "</table>\r\n";

	return $html;

}

/**
 * Resolves one judging_locations.id into its name, formatted date/time, and (Traditional
 * sessions only - judgingLocType 0, "a single day in a central location" per
 * admin/judging_locations.admin.php - a Distributed session's judgingLocation is per-steward
 * drop-off/pickup detail, not one central address worth printing here) street address, as
 * separate values - unlike table_location() (lib/common.lib.php), which bundles name+date/time
 * into one comma-joined string, omits the timezone, and never returns the address at all,
 * comm_block_table_assignments()/comm_block_availability_judges()/
 * comm_block_availability_stewards() below need these apart, in their own table columns, with
 * the timezone abbreviation included (via getTimeZoneDateTime()'s "date-time" return format,
 * lib/date_time.lib.php - "date-time-no-gmt" is what table_location() uses instead). Returns
 * array() if the location no longer exists.
 */
function comm_resolve_location($location_id) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	if (!function_exists('getTimeZoneDateTime')) include (LIB.'date_time.lib.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('id', $location_id);
	$row_location = $db_conn->getOne($judging_locations_db_table, "judgingLocName, judgingDate, judgingLocType, judgingLocation");

	if (empty($row_location)) return array();

	return array(
		'name' => $row_location['judgingLocName'],
		'date_time' => getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_location['judgingDate'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "long", "date-time"),
		// judgingLocation is HTMLPurifier-sanitized at save time (includes/process/
		// process_judging_locations.inc.php), same as judgingLocName above - already safe to
		// echo raw in body context.
		'address' => ($row_location['judgingLocType'] == "0") ? $row_location['judgingLocation'] : ''
	);

}

/**
 * Compiles a recipient's own stated judging availability into an HTML table - the judging
 * locations/sessions they marked "Y" to via brewerJudgeLocation ("Y-<judging_locations.id>,
 * N-<id>,..." - same format pub/register.pub.php and pub/brewer.pub.php write, parsed the same
 * way available_at_location() in lib/common.lib.php already does). This is the brewer's own
 * stated willingness to judge, not an actual table assignment - see
 * comm_block_table_assignments() above for that - and it isn't mutually exclusive with
 * comm_block_availability_stewards() below: a brewer can mark themselves willing to judge
 * and/or steward. Returns "" when the recipient has marked no location "Y" - see
 * comm_block_entries() above for why the caller treats that as "don't send".
 */
function comm_block_availability_judges($user_id) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('uid', $user_id);
	$row_brewer = $db_conn->getOne($brewer_db_table, "brewerJudgeLocation");

	if (empty($row_brewer['brewerJudgeLocation'])) return "";

	$rows_html = "";
	foreach (explode(",", $row_brewer['brewerJudgeLocation']) as $entry) {
		if (strpos($entry, "Y-") !== 0) continue;
		$location = comm_resolve_location(substr($entry, 2));
		if (empty($location)) continue;
		$rows_html .= sprintf("<tr><td>%s</td><td>%s</td></tr>\r\n", $location['name'], $location['date_time']);
	}

	if ($rows_html === "") return "";

	$html = "<p><strong>Your Judging Availability</strong></p>\r\n".COMM_BLOCK_TABLE_OPEN;
	$html .= "<tr><th align='left'>Location</th><th align='left'>Date/Time</th></tr>\r\n";
	$html .= $rows_html;
	$html .= "</table>\r\n";

	return $html;

}

/**
 * Same as comm_block_availability_judges() above, for the recipient's stewarding availability
 * (brewerStewardLocation).
 */
function comm_block_availability_stewards($user_id) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('uid', $user_id);
	$row_brewer = $db_conn->getOne($brewer_db_table, "brewerStewardLocation");

	if (empty($row_brewer['brewerStewardLocation'])) return "";

	$rows_html = "";
	foreach (explode(",", $row_brewer['brewerStewardLocation']) as $entry) {
		if (strpos($entry, "Y-") !== 0) continue;
		$location = comm_resolve_location(substr($entry, 2));
		if (empty($location)) continue;
		$rows_html .= sprintf("<tr><td>%s</td><td>%s</td></tr>\r\n", $location['name'], $location['date_time']);
	}

	if ($rows_html === "") return "";

	$html = "<p><strong>Your Stewarding Availability</strong></p>\r\n".COMM_BLOCK_TABLE_OPEN;
	$html .= "<tr><th align='left'>Location</th><th align='left'>Date/Time</th></tr>\r\n";
	$html .= $rows_html;
	$html .= "</table>\r\n";

	return $html;

}

/**
 * Deterministic secret for the repeat-safe mail-queue-drain endpoint
 * (ajax/drain_mail_queue.ajax.php), so an admin with real server/task-scheduler cron can hit it
 * unauthenticated on a schedule instead of relying solely on the admin-page-load piggyback in
 * admin/default.admin.php. Derived from this install's own secrets rather than stored
 * separately - admin/communications.admin.php displays the resulting URL for an admin to copy
 * into their own crontab.
 */
function mail_queue_drain_token() {
	require (CONFIG.'config.php');
	return hash('sha256', $password.$server_root.'communications_mail_queue_drain');
}

/**
 * Concatenates the selected auto-append content blocks (by key: "entries", "results",
 * "table_assignments", "availability_judges", "availability_stewards") for one recipient, in a
 * fixed order, below the admin's authored message.
 *
 * Entries/Results/Table Assignments are each individually mandatory: picking one means the
 * admin wants only recipients who actually have that content, so an empty one skips the
 * recipient entirely (returns FALSE - see below). Availability - Judges/Stewards are the one
 * pairing explicitly NOT mutually exclusive (a recipient can be willing to judge, steward, both,
 * or neither) - so when both are selected for one send (e.g. a single reminder meant to reach a
 * mixed judge/steward audience), an empty one is just omitted rather than disqualifying a
 * recipient who only has the other.
 *
 * Returns FALSE (strictly, never "") if any SELECTED mandatory block compiled to zero rows for
 * this recipient, or if every selected block (mandatory or availability) came back empty - the
 * caller must then skip sending to this recipient entirely, rather than send an email that
 * promised content and delivered none. Returns "" (not FALSE) when no blocks were selected at
 * all - there's no promised content to fall short of, so sending proceeds.
 */
function comm_compile_blocks($block_keys, $user_id) {

	if (empty($block_keys)) return "";

	$html = "";
	$any_block_selected = FALSE;

	foreach (array("entries", "results", "table_assignments") as $block_key) {
		if (!in_array($block_key, $block_keys)) continue;
		$any_block_selected = TRUE;
		if ($block_key == "entries") $part = comm_block_entries($user_id);
		elseif ($block_key == "results") $part = comm_block_results($user_id);
		else $part = comm_block_table_assignments($user_id);
		if ($part === "") return FALSE;
		$html .= $part;
	}

	foreach (array("availability_judges", "availability_stewards") as $block_key) {
		if (!in_array($block_key, $block_keys)) continue;
		$any_block_selected = TRUE;
		$part = ($block_key == "availability_judges") ? comm_block_availability_judges($user_id) : comm_block_availability_stewards($user_id);
		$html .= $part;
	}

	if (($any_block_selected) && ($html === "")) return FALSE;

	return $html;

}

/**
 * Wraps a fully-assembled Communications Center email body (authored message + auto-append
 * blocks + signature, in that order) in the shared Arial/12pt presentation requested for every
 * generated email. Both the <body> and an inner <div> carry the style, since mail clients vary
 * in which of the two they honor.
 */
/**
 * $contact_email: the address a reply would actually reach (comm_reply_to if set, else the
 * sending/from address) - shown in the mandatory anti-spam disclaimer appended below as the
 * absolute last line, after the signature and any auto-append content. Competition name/link use
 * the same session values as comm_substitute_tags()'s [competition-link] tag, but this disclaimer
 * isn't itself a tag - it's appended unconditionally by every call site, BCC included, since it
 * needs no per-recipient personalization.
 */
function comm_wrap_email_body($inner_html, $contact_email = '', $comm_purpose = 'transactional') {

	$competition_name = isset($_SESSION['contestName']) ? $_SESSION['contestName'] : '';
	// contestHostWebsite is sterilize()'d at save time, same precedent as comm_substitute_tags().
	$competition_link = (!empty($_SESSION['contestHostWebsite'])) ? sprintf("<a href='%s'>%s</a>", $_SESSION['contestHostWebsite'], $competition_name) : $competition_name;

	$disclaimer = "<p style=\"font-size: 9px; color: #888888; margin-top: 20px;\">You are receiving this email because you have an account with ".$competition_link.".";
	if (!empty($contact_email)) $disclaimer .= " If you believe you received this message in error, please contact us at ".h($contact_email).".";
	// Points to the account-level opt-out (brewerCommOptOut) on every send, regardless of
	// comm_purpose - that gate blocks ALL Comms Center mail unconditionally, not just
	// Promotional, so this instruction belongs on every message, not only Promotional ones.
	if (!empty($competition_name)) $disclaimer .= " If you do not wish to receive any further emails from ".$competition_name.", log in and select &quot;Opt Out&quot; under Communications when you edit your account.";
	// CAN-SPAM requires a valid physical postal address in commercial (Promotional) email -
	// Transactional/relationship email is exempt, so the address is only appended here.
	// prefsCommMailingAddress is sterilize()'d at save time, same precedent as contestName/
	// contestHostWebsite above - not re-escaped here.
	if (($comm_purpose == 'promotional') && (!empty($_SESSION['prefsCommMailingAddress']))) $disclaimer .= " ".nl2br($_SESSION['prefsCommMailingAddress']);
	$disclaimer .= "</p>";

	return "<html><body style=\"font-family: Arial, Helvetica, sans-serif; font-size: 12pt;\"><div style=\"font-family: Arial, Helvetica, sans-serif; font-size: 12pt;\">".$inner_html.$disclaimer."</div></body></html>";

}

/**
 * Default signature offered when composing a brand-new communication (never offered again once
 * a comm_signature value - even an intentionally-cleared empty string - has actually been saved,
 * so an admin who clears their signature on purpose doesn't have it silently reappear): the
 * current admin's own name from their brewer record, plus their title when their login email
 * matches a row in the contacts table (the same list admin/site_preferences.admin.php's "Contact
 * Display" feature and pub/contact.pub.php draw from).
 */
function comm_default_signature() {

	if (empty($_SESSION['loginUsername'])) return "";

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	require (LANG.'language.lang.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewerEmail', $_SESSION['loginUsername']);
	$row_brewer = $db_conn->getOne($brewer_db_table, "brewerFirstName, brewerLastName");

	$name = ($row_brewer) ? trim($row_brewer['brewerFirstName'].' '.$row_brewer['brewerLastName']) : '';
	if ($name === '') return "";

	$db_conn->where('contactEmail', $_SESSION['loginUsername']);
	$row_contact = $db_conn->getOne($contacts_db_table, "contactPosition");
	$title = ((!empty($row_contact)) && (!empty($row_contact['contactPosition']))) ? $row_contact['contactPosition'] : '';

	$html = "<p>";
	$html .= ucfirst(strtolower($label_thank_you)).",";
	$html .= "</p>";
	$html .= "<p>";
	$html .= h($name);
	if ($title !== '') $html .= "<br>".h($title);
	$html .= "</p>";

	return $html;

}

/**
 * Competition-wide (not per-recipient) bulleted-list tags below - same list for every
 * recipient in a send, so each is built once per request (static cache) rather than re-querying
 * for every recipient in a bulk Individual-mode send.
 */

function comm_tag_dropoff_locations() {

	static $html = null;
	if ($html !== null) return $html;

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->orderBy('dropLocationName', 'ASC');
	$rows = $db_conn->get($drop_off_db_table, null, "dropLocationName, dropLocation, dropLocationPhone");

	if (empty($rows)) { $html = ''; return $html; }

	// dropLocationName/dropLocation/dropLocationPhone are purify()'d at save time
	// (includes/process/process_drop_off.inc.php) - safe to echo raw, not re-wrapped in h().
	$html = "<ul>\r\n";
	foreach ($rows as $row) {
		$html .= "<li><strong>".$row['dropLocationName']."</strong>";
		if (!empty($row['dropLocation'])) $html .= "<br>".$row['dropLocation'];
		if (!empty($row['dropLocationPhone'])) $html .= "<br>".$row['dropLocationPhone'];
		$html .= "</li>\r\n";
	}
	$html .= "</ul>\r\n";

	return $html;

}

/**
 * Shared by comm_tag_judging_sessions()/comm_tag_non_judging_sessions() - judgingLocType < 2 is
 * a judging session (Traditional/Distributed), == 2 is a non-judging (staffing) session, matching
 * includes/db/judging_locations.db.php's own convention.
 */
function comm_tag_judging_locations_list($non_judging) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	$db_conn = new MysqliDb($connection);

	if ($non_judging) $db_conn->where('judgingLocType', 2);
	else $db_conn->where('judgingLocType', 2, '<');
	$db_conn->orderBy('judgingDate', 'ASC');
	$rows = $db_conn->get($judging_locations_db_table, null, "judgingLocName, judgingLocation, judgingDate, judgingDateEnd");

	if (empty($rows)) return '';

	// judgingLocName/judgingLocation are purify()'d at save time
	// (includes/process/process_judging_locations.inc.php) - safe to echo raw, not re-wrapped in h().
	$html = "<ul>\r\n";
	foreach ($rows as $row) {
		$html .= "<li><strong>".$row['judgingLocName']."</strong>";
		if (!empty($row['judgingDate'])) {
			$html .= ", ".getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row['judgingDate'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "long", "date-time-no-gmt");
			if (!empty($row['judgingDateEnd'])) $html .= " &ndash; ".getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row['judgingDateEnd'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "long", "date-time-no-gmt");
		}
		if (!empty($row['judgingLocation'])) $html .= "<br>".$row['judgingLocation'];
		$html .= "</li>\r\n";
	}
	$html .= "</ul>\r\n";

	return $html;

}

function comm_tag_judging_sessions() {
	static $html = null;
	if ($html === null) $html = comm_tag_judging_locations_list(FALSE);
	return $html;
}

function comm_tag_non_judging_sessions() {
	static $html = null;
	if ($html === null) $html = comm_tag_judging_locations_list(TRUE);
	return $html;
}

/**
 * Substitutes the personalization tags against one recipient's frozen snapshot row
 * ({id,name,email,phone,address,club,type}). Never used in BCC mode - a shared body can't be
 * personalized per-recipient, so the compose UI hides the tag picker entirely in that mode
 * instead of validating against it.
 */
function comm_substitute_tags($text, $recipient) {

	require (CONFIG.'config.php');

	$name_parts = explode(' ', trim($recipient['name']), 2);
	$first_name = $name_parts[0];
	$last_name = isset($name_parts[1]) ? $name_parts[1] : '';

	$competition_name = isset($_SESSION['contestName']) ? $_SESSION['contestName'] : '';
	// contestHostWebsite is sterilize()'d at save time (admin/competition_info.admin.php), same as
	// contestName itself - both are safe to drop directly into raw HTML/attribute context without
	// re-escaping here, matching how contestName is already used unescaped just below.
	$competition_link = (!empty($_SESSION['contestHostWebsite'])) ? sprintf("<a href='%s'>%s</a>", $_SESSION['contestHostWebsite'], $competition_name) : $competition_name;

	$replacements = array(
		'[first-name]' => $first_name,
		'[last-name]' => $last_name,
		'[email]' => isset($recipient['email']) ? $recipient['email'] : '',
		'[phone]' => isset($recipient['phone']) ? $recipient['phone'] : '',
		'[address]' => isset($recipient['address']) ? $recipient['address'] : '',
		'[club]' => isset($recipient['club']) ? $recipient['club'] : '',
		'[competition-name]' => $competition_name,
		'[competition-link]' => $competition_link
	);

	// These four are competition-wide, not per-recipient - only resolved (and queried, for the
	// first three) when the message actually uses them, so a send that doesn't reference
	// drop-off/session info or the logo never pays for those lookups at all.
	if (strpos($text, '[dropoff-locations]') !== FALSE) $replacements['[dropoff-locations]'] = comm_tag_dropoff_locations();
	if (strpos($text, '[judging-sessions]') !== FALSE) $replacements['[judging-sessions]'] = comm_tag_judging_sessions();
	if (strpos($text, '[non-judging-sessions]') !== FALSE) $replacements['[non-judging-sessions]'] = comm_tag_non_judging_sessions();

	// contestLogo (set in $_SESSION at login/competition-switch, from contest_info.contestLogo)
	// is just the filename - same convention every other hotlink to it in this codebase follows
	// (e.g. sections/sidebar.sec.php, index.pub.php): $base_url."user_images/".filename, only
	// when the file actually exists on disk. Resolves straight to a ready-made <img> tag (same
	// height='150' sizing process_email.inc.php/process_brewer.inc.php/
	// process_users_register.inc.php already use for a logo dropped into a transactional email)
	// rather than the bare URL, so the admin doesn't have to hand-build an <img> around it - h()'d
	// per those same call sites' own comments ("contestLogo is purify()-only (no sterilize()) -
	// needs h() in src='...'").
	if (strpos($text, '[logo]') !== FALSE) {
		$replacements['[logo]'] = ((!empty($_SESSION['contestLogo'])) && (file_exists(USER_IMAGES.$_SESSION['contestLogo']))) ? "<img src='".h($base_url."user_images/".$_SESSION['contestLogo'])."' height='150'>" : '';
	}

	return str_replace(array_keys($replacements), array_values($replacements), $text);

}

?>
