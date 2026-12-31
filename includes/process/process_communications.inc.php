<?php
/*
 * Module:      process_communications.inc.php
 * Description: Communications Center compose/save-draft/send/delete/unflag action handlers
 *              (see admin/communications.admin.php). Dispatched from includes/process.inc.php
 *              via action=="communications", $filter distinguishing the sub-operation.
 *
 *              Every branch independently re-verifies prefsCommunications AND
 *              $mail_use_own_smtp (not just userLevel) before doing anything - this is the
 *              processing-level half of the HOSTED gate described in
 *              includes/process.inc.php, since a hosted installation must never be able to
 *              drive Communications Center sends against the shared default SMTP account no
 *              matter what the UI does or doesn't show.
 *
 *              All DB access uses $db_conn (MysqliDb)'s parameterized builder - no
 *              sprintf()-built SQL strings except for simple static joins with bound params,
 *              matching includes/process/process_vouchers.inc.php's precedent.
 */

use PHPMailer\PHPMailer\PHPMailer;

require_once (LIB.'email.lib.php');
require_once (LIB.'communications.lib.php');

$comm_errors = array();

$redirect = $base_url."index.php?section=admin&go=communications";

if ((!isset($_SERVER['HTTP_REFERER'])) || (!isset($_SESSION['loginUsername'])) || (!isset($_SESSION['userLevel'])) || ($_SESSION['userLevel'] > 1)) {
	$comm_errors[] = "Not authorized.";
}

elseif ((!session_pref_enabled('prefsCommunications', 1)) || (!mail_own_smtp_available())) {
	$comm_errors[] = "The Communications Center is not currently enabled for this competition.";
}

if (empty($comm_errors)) {

	// Instantiate HTMLPurifier - the TinyMCE body is sanitized before storage AND before send,
	// matching includes/process/process_comp_info.inc.php's established convention.
	require (CLASSES.'htmlpurifier/HTMLPurifier.standalone.php');
	$config_html_purifier = HTMLPurifier_Config::createDefault();
	$purifier = new HTMLPurifier($config_html_purifier);

	// comm_created_by/comm_sent_by store this admin's stable chc_users.id, not their
	// user_name - user_name is the admin's email address and gets re-normalized/overwritten
	// on every login (includes/logincheck.inc.php), so it's not a durable identifier.
	$db_conn->where('user_name', $_SESSION['loginUsername']);
	$current_admin_id = (int)$db_conn->getValue($users_db_table, "id");

	// Delete/duplicate are plain GET links (admin/communications.admin.php's Actions column,
	// matching every other admin list's Edit/Delete icon-link convention) - save_draft/send
	// stay POST forms and keep posting comm_id there, so both sources are checked.
	$comm_id = isset($_POST['comm_id']) ? (int)sterilize($_POST['comm_id']) : (int)$id;

	// --------------------------- Delete a draft/sent communication ------------------------------- //

	if ($filter == "delete") {

		if ($comm_id > 0) {
			$db_conn->where('id', $comm_id);
			$result = $db_conn->delete($communications_db_table);
			if (!$result) $comm_errors[] = $db_conn->getLastError();
		}

	}

	// --------------------------- Un-flag a halted communication ------------------------------- //

	elseif ($filter == "unflag") {

		if ($comm_id > 0) {
			$db_conn->where('id', $comm_id);
			$result = $db_conn->update($communications_db_table, array('comm_flagged' => 0, 'comm_consecutive_failures' => 0));
			if (!$result) $comm_errors[] = $db_conn->getLastError();
		}

	}

	// --------------------------- Halt a communication flagged stale (24h+) by the admin/default.admin.php or ------------------------------- //
	// --------------------------- admin/communications.admin.php stale-queue warning modal ------------------------------- //

	elseif ($filter == "halt_stale") {

		if ($comm_id > 0) {
			$db_conn->where('id', $comm_id);
			$result = $db_conn->update($communications_db_table, array('comm_flagged' => 1, 'comm_consecutive_failures' => COMM_CONSECUTIVE_FAILURE_LIMIT));
			if (!$result) $comm_errors[] = $db_conn->getLastError();
		}

		// Sends back to wherever the admin actually clicked Halt from (Dashboard or Comms
		// Center), not the Comms Center Manage view every other filter below defaults to.
		if (!empty($_SERVER['HTTP_REFERER'])) $redirect = $_SERVER['HTTP_REFERER'];

	}

	// --------------------------- Cancel a communication's still-queued recipients ------------------------------- //

	elseif ($filter == "cancel_queued") {

		if ($comm_id > 0) {

			// Clears every remaining bulk mail_queue row for this communication - both still-
			// pending (never attempted) and failed (left behind by the Halted flow above) - so
			// nothing from this batch can ever fire again, stale content included.
			$db_conn->where('queue_comm_id', $comm_id);
			$result = $db_conn->delete($mail_queue_db_table);

			if ($result !== FALSE) {
				$db_conn->where('id', $comm_id);
				$db_conn->update($communications_db_table, array(
					'comm_in_process' => 0,
					'comm_in_process_remaining' => 0,
					'comm_consecutive_failures' => 0,
					'comm_flagged' => 0,
					'comm_cancelled' => 1
				));
			}
			else $comm_errors[] = $db_conn->getLastError();

		}

	}

	// --------------------------- Duplicate a past communication into a new draft ------------------------------- //

	elseif ($filter == "duplicate") {

		if ($comm_id > 0) {

			$db_conn->where('id', $comm_id);
			$row_comm = $db_conn->getOne($communications_db_table, "comm_title, comm_reply_to, comm_audience, comm_message, comm_signature, comm_blocks, comm_send_mode, comm_purpose");

			if ($row_comm) {

				$data = array(
					'comm_title' => substr($row_comm['comm_title']." (copy)", 0, 250),
					'comm_reply_to' => $row_comm['comm_reply_to'],
					'comm_audience' => $row_comm['comm_audience'],
					'comm_recipients' => null,
					'comm_message' => $row_comm['comm_message'],
					'comm_signature' => $row_comm['comm_signature'],
					'comm_blocks' => $row_comm['comm_blocks'],
					'comm_send_mode' => $row_comm['comm_send_mode'],
					'comm_purpose' => $row_comm['comm_purpose'],
					'comm_draft' => 1,
					'comm_date' => time(),
					'comm_in_process' => 0,
					'comm_in_process_count' => 0,
					'comm_in_process_remaining' => 0,
					'comm_in_process_last' => 0,
					'comm_consecutive_failures' => 0,
					'comm_flagged' => 0,
					'comm_cancelled' => 0,
					'comm_created_by' => $current_admin_id
				);
				$new_id = $db_conn->insert($communications_db_table, $data);
				if ($new_id) $redirect = $base_url."index.php?section=admin&go=communications&action=edit&id=".$new_id;
				else $comm_errors[] = $db_conn->getLastError();

			}

		}

	}

	// --------------------------- Save a draft, or send ------------------------------- //

	elseif (($filter == "save_draft") || ($filter == "send")) {

		// A Halted communication has its own separate Unflag-and-Resume recovery path (the
		// "unflag" branch above) - editing/sending it directly instead would re-resolve the
		// audience fresh while the original halted batch's never-attempted recipients stay
		// sitting in mail_queue, now unflagged and eligible to drain on their own, so anyone in
		// both sets would be emailed twice. See comm_has_pending_queue()'s own docblock
		// (lib/communications.lib.php) for why a queued batch blocks editing/re-sending at all.
		if ($comm_id > 0) {
			$db_conn->where('id', $comm_id);
			$row_comm_existing = $db_conn->getOne($communications_db_table, "comm_flagged, comm_draft, comm_in_process, comm_cancelled");
			if ($row_comm_existing) {
				if ($row_comm_existing['comm_flagged'] == 1) {
					$comm_errors[] = "This communication was halted after consecutive send failures - it can't be edited or sent again until you unflag it (see the Unflag and Resume button above).";
				}
				elseif (comm_has_pending_queue($comm_id)) {
					$comm_errors[] = "This communication still has recipients waiting in the send queue from an earlier send - it can't be edited or sent again until that queue finishes draining, or you cancel the queued recipients.";
				}
				// Same "Sent" condition the Manage list's Status column uses (its final else
				// branch) - once a communication has fully gone out, it's done: not editable and
				// not re-sendable. Duplicate/Delete remain the only actions available for it.
				elseif (($row_comm_existing['comm_draft'] != 1) && ($row_comm_existing['comm_in_process'] != 1) && ($row_comm_existing['comm_cancelled'] != 1)) {
					$comm_errors[] = "This communication has already been sent and can no longer be edited. Duplicate it to send a similar message.";
				}
			}
		}

		$comm_title = substr(sterilize(trim((string)($_POST['comm_title'] ?? ''))), 0, 250);
		$comm_reply_to = trim(sterilize((string)($_POST['comm_reply_to'] ?? '')));
		$comm_message = $purifier->purify((string)($_POST['comm_message'] ?? ''));
		$comm_signature = $purifier->purify((string)($_POST['comm_signature'] ?? ''));
		$comm_send_mode = (isset($_POST['comm_send_mode'])) && ($_POST['comm_send_mode'] == 'bcc') ? 'bcc' : 'individual';
		$comm_purpose = (isset($_POST['comm_purpose'])) && ($_POST['comm_purpose'] == 'promotional') ? 'promotional' : 'transactional';

		if (($comm_reply_to !== '') && (!filter_var($comm_reply_to, FILTER_VALIDATE_EMAIL))) {
			$comm_errors[] = "The Reply-To address is not a valid email address.";
		}

		$post_groups = array();
		if ((isset($_POST['comm_groups'])) && (is_array($_POST['comm_groups']))) {
			foreach ($_POST['comm_groups'] as $group_key) {
				$group_key = sterilize($group_key);
				if (in_array($group_key, array("judges", "stewards", "staff", "assigned_judges", "assigned_stewards", "assigned_staff", "participants", "participants_with_entries", "participants_non_paid"))) $post_groups[] = $group_key;
			}
		}

		// The two true mass-blast groups require Top-Level Admin specifically - an Admin
		// (userLevel 1) can reach individuals/Judges/Stewards/Staff but not these two.
		if ($_SESSION['userLevel'] > 0) {
			foreach (array("participants", "participants_non_paid") as $top_level_only_group) {
				if (in_array($top_level_only_group, $post_groups)) $comm_errors[] = "Only a Top-Level Admin may send to that group.";
			}
		}

		$post_individuals = array();
		if (!empty($_POST['comm_individuals'])) {
			foreach (explode(',', sterilize($_POST['comm_individuals'])) as $individual_id) {
				$individual_id = (int)trim($individual_id);
				if ($individual_id > 0) $post_individuals[] = $individual_id;
			}
		}

		$post_blocks = array();
		if ((isset($_POST['comm_blocks'])) && (is_array($_POST['comm_blocks']))) {
			foreach ($_POST['comm_blocks'] as $block_key) {
				$block_key = sterilize($block_key);
				if (in_array($block_key, array("entries", "results", "table_assignments", "availability_judges", "availability_stewards"))) $post_blocks[] = $block_key;
			}
		}

		// Results can't be offered before they're published, and Table Assignments/Availability
		// only make sense when the audience actually includes the role(s) they're about - either
		// a role-based group (self-declared-willingness or its narrower assigned-pool
		// counterpart), or an individually hand-picked recipient who happens to be that role
		// themselves (checked below; an individual pick carries no group checkbox of its own, so
		// checking $post_groups alone would silently drop the block for e.g. a judge added only
		// via the Individuals picker). Matches the gates the Compose UI itself enforces, re-checked
		// here independently.
		if ((in_array("results", $post_blocks)) && ((!isset($_SESSION['prefsDisplayWinners'])) || ($_SESSION['prefsDisplayWinners'] != 'Y'))) {
			$post_blocks = array_diff($post_blocks, array("results"));
		}

		$post_individuals_has_judge = FALSE;
		$post_individuals_has_steward = FALSE;
		if (!empty($post_individuals)) {
			$db_conn->where('uid', $post_individuals, 'in');
			$db_conn->where('brewerJudge', 'Y');
			$post_individuals_has_judge = ((int)$db_conn->getValue($brewer_db_table, "COUNT(*)") > 0);
			$db_conn->where('uid', $post_individuals, 'in');
			$db_conn->where('brewerSteward', 'Y');
			$post_individuals_has_steward = ((int)$db_conn->getValue($brewer_db_table, "COUNT(*)") > 0);
		}

		if ((in_array("table_assignments", $post_blocks)) && (empty(array_intersect(array("judges", "stewards", "assigned_judges", "assigned_stewards"), $post_groups))) && (!$post_individuals_has_judge) && (!$post_individuals_has_steward)) {
			$post_blocks = array_diff($post_blocks, array("table_assignments"));
		}
		if ((in_array("availability_judges", $post_blocks)) && (empty(array_intersect(array("judges", "assigned_judges"), $post_groups))) && (!$post_individuals_has_judge)) {
			$post_blocks = array_diff($post_blocks, array("availability_judges"));
		}
		if ((in_array("availability_stewards", $post_blocks)) && (empty(array_intersect(array("stewards", "assigned_stewards"), $post_groups))) && (!$post_individuals_has_steward)) {
			$post_blocks = array_diff($post_blocks, array("availability_stewards"));
		}
		// A shared BCC body can't be personalized per-recipient - same reasoning the plan
		// applies to hiding the tag picker in this mode applies equally to content blocks.
		if ($comm_send_mode == 'bcc') $post_blocks = array();

		if (empty($comm_title)) $comm_errors[] = "A title is required.";
		if ((empty($post_groups)) && (empty($post_individuals))) $comm_errors[] = "At least one recipient or group is required.";

		// BCC never calls comm_substitute_tags() (see its own docblock) - a tag left in a BCC
		// title, message, or signature would otherwise go out as literal, unsubstituted text
		// like "[first-name]" rather than being silently dropped or caught anywhere else.
		if (($comm_send_mode == 'bcc') && ((comm_contains_merge_tags($comm_title)) || (comm_contains_merge_tags($comm_message)) || (comm_contains_merge_tags($comm_signature)))) {
			$comm_errors[] = "Merge Tags are not supported in BCC Sending Mode. Please either remove them below or switch to Individual Sending Mode.";
		}

		if (empty($comm_errors)) {

			$comm_audience = json_encode(array('groups' => $post_groups, 'individuals' => $post_individuals));
			$comm_blocks_json = json_encode(array_values($post_blocks));

			if ($filter == "save_draft") {

				$data = array(
					'comm_title' => $comm_title,
					'comm_reply_to' => blank_to_null($comm_reply_to),
					'comm_audience' => $comm_audience,
					'comm_message' => $comm_message,
					'comm_signature' => $comm_signature,
					'comm_blocks' => $comm_blocks_json,
					'comm_send_mode' => $comm_send_mode,
					'comm_purpose' => $comm_purpose,
					'comm_draft' => 1,
					'comm_date' => time(),
					'comm_cancelled' => 0
				);

				if ($comm_id > 0) {
					$db_conn->where('id', $comm_id);
					$result = $db_conn->update($communications_db_table, $data);
				}
				else {
					$data['comm_recipients'] = null;
					$data['comm_in_process'] = 0;
					$data['comm_in_process_count'] = 0;
					$data['comm_in_process_remaining'] = 0;
					$data['comm_in_process_last'] = 0;
					$data['comm_consecutive_failures'] = 0;
					$data['comm_flagged'] = 0;
					$data['comm_created_by'] = $current_admin_id;
					$result = $db_conn->insert($communications_db_table, $data);
					if ($result) $comm_id = $result;
				}

				if (!$result) $comm_errors[] = $db_conn->getLastError();

			}

			elseif ($filter == "send") {

				// Resolve the audience NOW - never at draft-save time, since a draft can sit for
				// weeks while group membership drifts.
				$recipients = comm_resolve_audience($post_groups, $post_individuals);

				// A BCC send is one all-or-nothing SMTP transaction (see the budget check further
				// below) - if the recipient count alone already exceeds the hourly/daily cap, no
				// amount of waiting will ever let it fit, unlike Individual mode which can always
				// queue the overflow. Computed here (before the elseif chain below) so it's just
				// a plain condition there instead of swallowing every BCC send, cap-exceeding or not.
				$bcc_hard_cap_exceeded = FALSE;
				if ($comm_send_mode == 'bcc') {

					$hourly_limit = isset($_SESSION['prefsCommSendLimitHourly']) ? (int)$_SESSION['prefsCommSendLimitHourly'] : null;
					$daily_limit = isset($_SESSION['prefsCommSendLimitDaily']) ? (int)$_SESSION['prefsCommSendLimitDaily'] : null;
					$hard_cap = min(($hourly_limit !== null) ? $hourly_limit : PHP_INT_MAX, ($daily_limit !== null) ? $daily_limit : PHP_INT_MAX);

					if (($hard_cap !== PHP_INT_MAX) && (count($recipients) > $hard_cap)) {
						$bcc_hard_cap_exceeded = TRUE;
						$limit_label = (($hourly_limit !== null) && ($hard_cap == $hourly_limit)) ? "hourly" : "daily";
					}

				}

				// CAN-SPAM requires a valid physical postal address in commercial (Promotional)
				// email - rather than silently omit it, a Promotional send is blocked outright
				// until one is configured. Transactional sends are unaffected.
				if (($comm_purpose == 'promotional') && (trim((string)($_SESSION['prefsCommMailingAddress'] ?? '')) === '')) {
					$comm_errors[] = "A mailing address must be configured in Site Preferences (Communications Center) before a Promotional communication can be sent.";
				}

				elseif (empty($recipients)) $comm_errors[] = "No valid recipients were found for the selected audience.";

				elseif ($bcc_hard_cap_exceeded) {
					$comm_errors[] = sprintf("The total number of recipients you've chosen (%d) exceeds the %s send limit (%d). Because you've chosen BCC as your Sending Mode, this message can't be sent and can't be queued - a BCC send is a single all-or-nothing transaction, so it can never fit within that limit no matter when you try again. Switch Sending Mode to Individual so some emails can send now and the rest queue automatically for later.", count($recipients), $limit_label, $hard_cap);
				}

				// Sends above the confirmation threshold are staged as a draft first, and only
				// actually sent once comm_confirmed=1 comes back on a second submission of the
				// same draft - the Compose UI surfaces the count and a "Send Now" confirmation.
				elseif ((count($recipients) > COMM_RECIPIENT_CONFIRM_THRESHOLD) && ((!isset($_POST['comm_confirmed'])) || ($_POST['comm_confirmed'] != '1'))) {

					$data = array(
						'comm_title' => $comm_title,
						'comm_reply_to' => blank_to_null($comm_reply_to),
						'comm_audience' => $comm_audience,
						'comm_message' => $comm_message,
						'comm_signature' => $comm_signature,
						'comm_blocks' => $comm_blocks_json,
						'comm_send_mode' => $comm_send_mode,
						'comm_purpose' => $comm_purpose,
						'comm_draft' => 1,
						'comm_date' => time(),
						'comm_cancelled' => 0
					);

					if ($comm_id > 0) {
						$db_conn->where('id', $comm_id);
						$db_conn->update($communications_db_table, $data);
					}
					else {
						$data['comm_recipients'] = null;
						$data['comm_in_process'] = 0;
						$data['comm_in_process_count'] = 0;
						$data['comm_in_process_remaining'] = 0;
						$data['comm_in_process_last'] = 0;
						$data['comm_consecutive_failures'] = 0;
						$data['comm_flagged'] = 0;
						$data['comm_created_by'] = $current_admin_id;
						$comm_id = $db_conn->insert($communications_db_table, $data);
					}

					$redirect = $base_url."index.php?section=admin&go=communications&action=edit&id=".$comm_id."&confirm_count=".count($recipients);

				}

				else {

					$recipients_count = count($recipients);

					$data = array(
						'comm_title' => $comm_title,
						'comm_reply_to' => blank_to_null($comm_reply_to),
						'comm_audience' => $comm_audience,
						'comm_recipients' => json_encode($recipients),
						'comm_message' => $comm_message,
						'comm_signature' => $comm_signature,
						'comm_blocks' => $comm_blocks_json,
						'comm_send_mode' => $comm_send_mode,
						'comm_purpose' => $comm_purpose,
						'comm_draft' => 0,
						'comm_date' => time(),
						'comm_in_process' => 1,
						'comm_in_process_count' => 0,
						'comm_in_process_remaining' => $recipients_count,
						'comm_in_process_last' => $recipients_count,
						'comm_in_process_date' => time(),
						'comm_consecutive_failures' => 0,
						'comm_flagged' => 0,
						'comm_cancelled' => 0,
						'comm_sent_by' => $current_admin_id
					);

					if ($comm_id > 0) {
						$db_conn->where('id', $comm_id);
						$db_conn->update($communications_db_table, $data);
					}
					else {
						$data['comm_created_by'] = $current_admin_id;
						$comm_id = $db_conn->insert($communications_db_table, $data);
					}

					$url_domain = str_replace("www.", "", $_SERVER['SERVER_NAME']);
					$from_name = html_entity_decode($_SESSION['contestName']." Server");
					$from_name = mb_convert_encoding($from_name, "UTF-8");
					$from_email = (!empty($_SESSION['prefsEmailFrom'])) ? $_SESSION['prefsEmailFrom'] : "noreply@".$url_domain;
					$from_email = mb_convert_encoding($from_email, "UTF-8");

					$sent_count = 0;
					$queued_count = 0;
					$failed_count = 0;
					$skipped_count = 0;
					$consecutive_failures = 0;
					$flagged_mid_send = FALSE;

					if ($comm_send_mode == 'bcc') {

						// One SMTP transaction covers every recipient via BCC - can't be
						// partially sent or deferred into mail_queue a row at a time, so the
						// whole batch must fit the remaining budget right now, or not go at all.
						$remaining_budget = mail_budget_remaining();

						if (($remaining_budget !== null) && ($remaining_budget < $recipients_count)) {
							$comm_errors[] = sprintf("Sending to all %d recipients right now would exceed the remaining send budget (%d left). Try again once more budget frees up, or switch to Individual sending so it can queue automatically.", $recipients_count, $remaining_budget);
							$db_conn->where('id', $comm_id);
							$db_conn->update($communications_db_table, array('comm_in_process' => 0));
						}

						else {

							try {
								$mail = new PHPMailer(true);
								$mail->CharSet = 'UTF-8';
								$mail->Encoding = 'base64';
								$mail->addAddress($from_email, $from_name);
								foreach ($recipients as $recipient) $mail->addBCC($recipient['email'], $recipient['name']);
								$mail->setFrom($from_email, $from_name);
								if (!empty($comm_reply_to)) $mail->addReplyTo($comm_reply_to);
								$mail->Subject = $comm_title;
								$mail->isHTML(true);
								// No comm_substitute_tags() here - BCC is one shared body with no single
								// recipient to personalize against (same reasoning the compose UI uses to
								// hide the tag picker and auto-append blocks in this mode). The signature
								// isn't per-recipient either, so it's still appended as authored.
								$mail->Body = comm_wrap_email_body($comm_message.$comm_signature, (!empty($comm_reply_to)) ? $comm_reply_to : $from_email, $comm_purpose);
								$sent_ok = sendPHPMailerMessageDirect($mail);
							} catch (\Exception $e) {
								$sent_ok = FALSE;
							}

							if ($sent_ok) {
								log_mail_sends($recipients_count);
								$sent_count = $recipients_count;
							}
							else $failed_count = $recipients_count;

							$db_conn->where('id', $comm_id);
							$db_conn->update($communications_db_table, array(
								'comm_in_process' => 0,
								'comm_in_process_count' => $sent_count,
								'comm_in_process_remaining' => $recipients_count - $sent_count,
								'comm_consecutive_failures' => $sent_ok ? 0 : 1,
								'comm_flagged' => $sent_ok ? 0 : 1
							));

						}

					}

					else {

						foreach ($recipients as $recipient) {

							$personal_blocks = comm_compile_blocks($post_blocks, $recipient['id']);

							// A selected auto-append block (own Entries/Results/Table Assignment) came
							// back with zero rows for this recipient - skip them entirely rather than
							// send an email that promised that content and delivered none.
							if ($personal_blocks === FALSE) {
								$skipped_count++;
								continue;
							}

							$personal_signature = ($comm_signature !== '') ? comm_substitute_tags($comm_signature, $recipient) : '';
							$personal_body = comm_substitute_tags($comm_message, $recipient).$personal_blocks.$personal_signature;

							if ($flagged_mid_send) {
								// Already halted - record the remaining never-attempted recipients
								// as pending bulk queue rows so they aren't lost, and so they can
								// resume automatically once an admin reviews and un-flags this
								// communication (includes/process/process_mail_queue.inc.php skips
								// a flagged communication's pending rows until then).
								$db_conn->insert($mail_queue_db_table, array(
									'queue_priority' => 20,
									'queue_comm_id' => $comm_id,
									'queue_recipient_email' => $recipient['email'],
									'queue_recipient_name' => blank_to_null($recipient['name']),
									'queue_from_email' => $from_email,
									'queue_from_name' => blank_to_null($from_name),
									'queue_reply_to' => blank_to_null($comm_reply_to),
									'queue_subject' => comm_substitute_tags($comm_title, $recipient),
									'queue_body' => comm_wrap_email_body($personal_body, (!empty($comm_reply_to)) ? $comm_reply_to : $from_email, $comm_purpose),
									'queue_status' => 'pending',
									'queue_created_at' => time()
								));
								$queued_count++;
								continue;
							}

							try {
								$mail = new PHPMailer(true);
								$mail->CharSet = 'UTF-8';
								$mail->Encoding = 'base64';
								$mail->addAddress($recipient['email'], $recipient['name']);
								$mail->setFrom($from_email, $from_name);
								if (!empty($comm_reply_to)) $mail->addReplyTo($comm_reply_to);
								$mail->Subject = comm_substitute_tags($comm_title, $recipient);
								$mail->isHTML(true);
								$mail->Body = comm_wrap_email_body($personal_body, (!empty($comm_reply_to)) ? $comm_reply_to : $from_email, $comm_purpose);
								$result = sendPHPMailerMessage($mail, 20, $comm_id);
							} catch (\Exception $e) {
								$result = "failed";
							}

							if ($result == "sent") { $sent_count++; $consecutive_failures = 0; }
							elseif ($result == "queued") { $queued_count++; $consecutive_failures = 0; }
							else {
								$failed_count++;
								$consecutive_failures++;
								if ($consecutive_failures >= COMM_CONSECUTIVE_FAILURE_LIMIT) $flagged_mid_send = TRUE;
							}

						}

						$db_conn->where('id', $comm_id);
						$db_conn->update($communications_db_table, array(
							'comm_in_process' => 0,
							'comm_in_process_count' => $sent_count,
							'comm_in_process_remaining' => $recipients_count - $sent_count - $queued_count - $skipped_count,
							'comm_consecutive_failures' => $flagged_mid_send ? COMM_CONSECUTIVE_FAILURE_LIMIT : 0,
							'comm_flagged' => $flagged_mid_send ? 1 : 0
						));

					}

					// The alert reports the TOTAL backlog actually sitting in mail_queue right now
					// (every still-pending bulk row, not just the ones this one request queued) -
					// a second send while an earlier one is still backed up would otherwise show
					// only its own delta and understate how much is really waiting.
					$db_conn->where('queue_status', 'pending');
					$db_conn->where('queue_priority', 20);
					$row_queue_pending_total = $db_conn->getOne($mail_queue_db_table, "COUNT(*) as total");
					$queued_total_pending = (int)$row_queue_pending_total['total'];

					$next_available_time = ($queued_total_pending > 0) ? (int)mail_budget_next_available_time() : 0;

					$redirect = $base_url."index.php?section=admin&go=communications&msg=1&sent=".$sent_count."&queued=".$queued_total_pending."&failed=".$failed_count."&skipped=".$skipped_count."&next_available=".$next_available_time;

				}

			}

		}

	}

}

if (!empty($comm_errors)) $_SESSION['error_output'] = $comm_errors;

$redirect = prep_redirect_link($redirect);
$redirect_go_to = sprintf("Location: %s", $redirect);

?>
