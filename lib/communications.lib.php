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
 * $group_key one of: "judges", "stewards", "staff", "participants",
 * "participants_with_entries", "participants_non_paid".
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
				'type' => substr($group_key, 0, -1)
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
 * prefsDisplayWinners == 'Y' - offering this before results are public would either render
 * empty or leak unpublished rankings. Returns "" when none of the recipient's entries have a
 * result yet - see comm_block_entries() above for why the caller treats that as "don't send".
 */
function comm_block_results($user_id) {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	if (!function_exists('winner_check')) include (LIB.'common.lib.php');

	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewBrewerID', $user_id);
	$db_conn->where('brewConfirmed', '1');
	$db_conn->orderBy('id', 'ASC');
	$rows = $db_conn->get($brewing_db_table, null, "id, brewName, brewStyle");

	if (empty($rows)) return "";

	$rows_html = "";
	foreach ($rows as $row) {
		$result = winner_check($row['id'], $judging_scores_db_table, $judging_tables_db_table, $brewing_db_table, $_SESSION['prefsWinnerMethod']);
		if (empty($result)) continue;
		$rows_html .= sprintf("<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>\r\n", h($row['id']), h($row['brewName']), h($row['brewStyle']), $result);
	}

	if (empty($rows_html)) return "";

	$html = "<p><strong>Your Results</strong></p>\r\n".COMM_BLOCK_TABLE_OPEN;
	$html .= "<tr><th align='left'>Entry #</th><th align='left'>Name</th><th align='left'>Style</th><th align='left'>Result</th></tr>\r\n";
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
	// table_location($table_id,...,"known-id") resolves a judging_locations.id (t.tableLocation
	// is an FK, not a display string - see lib/common.lib.php) into "Location Name, formatted
	// date/time", already used the same way by includes/db/admin_judging_assign.db.php.
	if (!function_exists('table_location')) include (LIB.'common.lib.php');
	$db_conn = new MysqliDb($connection);

	$sql = sprintf("SELECT a.assignTable, a.assignment, a.assignRound, a.assignRoles, t.tableName, t.tableLocation, t.tableNumber FROM %s a, %s t WHERE a.bid = ? AND a.assignment IN ('J','S') AND t.id = a.assignTable ORDER BY t.tableNumber ASC;", $judging_assignments_db_table, $judging_tables_db_table);
	$rows = $db_conn->rawQuery($sql, array($user_id));

	if (empty($rows)) return "";

	$html = "<p><strong>Your Table Assignment(s)</strong></p>\r\n".COMM_BLOCK_TABLE_OPEN;
	$html .= "<tr><th align='left'>Table</th><th align='left'>Role</th><th align='left'>Location &amp; Date/Time</th></tr>\r\n";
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

		// table_location()'s result embeds judgingLocName, which is HTMLPurifier-sanitized at
		// save time (includes/process/process_judging_locations.inc.php) - already safe to echo
		// raw in body context, same as comm_message/comm_signature elsewhere in this file.
		$location_date_time = (!empty($row['tableLocation'])) ? table_location($row['tableLocation'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeZone'], $_SESSION['prefsTimeFormat'], "known-id") : "";
		$html .= sprintf("<tr><td>%s &ndash; %s</td><td>%s</td><td>%s</td></tr>\r\n", h($row['tableNumber']), h($row['tableName']), $role, $location_date_time);
	}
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
 * "table_assignments") for one recipient, in a fixed order, below the admin's authored message.
 *
 * Returns FALSE (strictly, never "") if any SELECTED block compiled to zero rows for this
 * recipient - the caller must then skip sending to this recipient entirely, rather than send an
 * email that promised that content and delivered none. Returns "" (not FALSE) when no blocks
 * were selected at all - there's no promised content to fall short of, so sending proceeds.
 */
function comm_compile_blocks($block_keys, $user_id) {

	if (empty($block_keys)) return "";

	$html = "";

	foreach (array("entries", "results", "table_assignments") as $block_key) {

		if (!in_array($block_key, $block_keys)) continue;

		if ($block_key == "entries") $part = comm_block_entries($user_id);
		elseif ($block_key == "results") $part = comm_block_results($user_id);
		else $part = comm_block_table_assignments($user_id);

		if ($part === "") return FALSE;
		$html .= $part;

	}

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
function comm_wrap_email_body($inner_html, $contact_email = '') {

	$competition_name = isset($_SESSION['contestName']) ? $_SESSION['contestName'] : '';
	// contestHostWebsite is sterilize()'d at save time, same precedent as comm_substitute_tags().
	$competition_link = (!empty($_SESSION['contestHostWebsite'])) ? sprintf("<a href='%s'>%s</a>", $_SESSION['contestHostWebsite'], $competition_name) : $competition_name;

	$disclaimer = "<p style=\"font-size: 9px; color: #888888; margin-top: 20px;\">You are receiving this email because you have an account with ".$competition_link.".";
	if (!empty($contact_email)) $disclaimer .= " If you believe you received this message in error, please contact us at ".h($contact_email).".";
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

	// These three are competition-wide, not per-recipient - only resolved (and queried) when the
	// message actually uses them, so a send that doesn't reference drop-off/session info never
	// pays for those lookups at all.
	if (strpos($text, '[dropoff-locations]') !== FALSE) $replacements['[dropoff-locations]'] = comm_tag_dropoff_locations();
	if (strpos($text, '[judging-sessions]') !== FALSE) $replacements['[judging-sessions]'] = comm_tag_judging_sessions();
	if (strpos($text, '[non-judging-sessions]') !== FALSE) $replacements['[non-judging-sessions]'] = comm_tag_non_judging_sessions();

	return str_replace(array_keys($replacements), array_values($replacements), $text);

}

?>
