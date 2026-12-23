<?php
/*
 * Module:      process_mail_queue.inc.php
 * Description: Drains includes/db_tables.inc.php's mail_queue table - rows
 *              sendPHPMailerMessage() (lib/email.lib.php) wrote instead of
 *              sending immediately, because the account-wide send budget
 *              (prefsCommSendLimitHourly/Daily, tracked via mail_log) was
 *              exhausted at the time. There is no cron/background-task
 *              mechanism anywhere in this codebase, so draining is
 *              piggybacked on ordinary qualifying admin page-load traffic
 *              (see admin/default.admin.php) and also exposed as a
 *              repeat-safe endpoint (ajax/drain_mail_queue.ajax.php) for
 *              admins who do have real server/task-scheduler cron.
 *
 *              Rows drain strictly by queue_priority then FIFO
 *              (0 = password reset, 10 = other transactional,
 *              20 = bulk/Communications Center) - transactional mail is
 *              never jumped by bulk, and bulk never jumps transactional.
 *
 *              A bulk (queue_comm_id set) row is skipped - left pending,
 *              not attempted - whenever its owning communication is
 *              comm_flagged (3 consecutive failures already) or whenever
 *              the admin's own SMTP configuration ($mail_use_own_smtp) is
 *              no longer available, so a HOSTED account that disables its
 *              own SMTP mid-send never has its remaining bulk volume
 *              silently fall back through the shared default account.
 *              Transactional rows are unaffected by either check.
 */

use PHPMailer\PHPMailer\PHPMailer;

if (!function_exists('drain_mail_queue')) {

function drain_mail_queue() {

	require (CONFIG.'config.php');
	require (INCLUDES.'db_tables.inc.php');
	if (!function_exists('sendPHPMailerMessageDirect')) include (LIB.'email.lib.php');
	if (!defined('COMM_CONSECUTIVE_FAILURE_LIMIT')) include (LIB.'communications.lib.php');

	$db_conn = new MysqliDb($connection);

	$now = time();

	// mail_log exists purely to answer "how many sent in the trailing window" - prune
	// opportunistically here too, in case no immediate send has run recently to do it.
	$db_conn->where('mail_sent_at', $now - 90000, '<');
	$db_conn->delete($mail_log_db_table);

	$hourly_limit = (isset($_SESSION['prefsCommSendLimitHourly'])) && ($_SESSION['prefsCommSendLimitHourly'] !== null) ? (int)$_SESSION['prefsCommSendLimitHourly'] : null;
	$daily_limit = (isset($_SESSION['prefsCommSendLimitDaily'])) && ($_SESSION['prefsCommSendLimitDaily'] !== null) ? (int)$_SESSION['prefsCommSendLimitDaily'] : null;

	$db_conn->where('mail_sent_at', $now - 3600, '>=');
	$row_hourly = $db_conn->getOne($mail_log_db_table, "COUNT(*) as 'count'");
	$sent_this_hour = (int)$row_hourly['count'];

	$db_conn->where('mail_sent_at', $now - 86400, '>=');
	$row_daily = $db_conn->getOne($mail_log_db_table, "COUNT(*) as 'count'");
	$sent_today = (int)$row_daily['count'];

	$mail_use_own_smtp = (function_exists('mail_own_smtp_available')) ? mail_own_smtp_available() : FALSE;

	$db_conn->where('queue_status', 'pending');
	$db_conn->orderBy('queue_priority', 'ASC');
	$db_conn->orderBy('queue_created_at', 'ASC');
	// Pull a larger slice than the per-pass send cap - a flagged/gated bulk row is skipped
	// without consuming budget, and without this headroom it could starve later, otherwise
	// eligible rows further down the same priority/FIFO order within this one pass.
	$rows = $db_conn->get($mail_queue_db_table, COMM_DRAIN_BATCH_MAX * 4);

	if (empty($rows)) return;

	$comm_flagged_cache = array();
	$drained = 0;

	foreach ($rows as $row) {

		if ($drained >= COMM_DRAIN_BATCH_MAX) break;
		if (($hourly_limit !== null) && ($sent_this_hour >= $hourly_limit)) break;
		if (($daily_limit !== null) && ($sent_today >= $daily_limit)) break;

		$comm_id = $row['queue_comm_id'];
		$is_bulk = (!empty($comm_id));

		if ($is_bulk) {

			if (!array_key_exists($comm_id, $comm_flagged_cache)) {
				$db_conn->where('id', $comm_id);
				$row_comm_flag = $db_conn->getOne($communications_db_table, "comm_flagged");
				// A missing/already-deleted communication is treated the same as flagged -
				// there's nothing left to safely count failures/progress against.
				$comm_flagged_cache[$comm_id] = (!$row_comm_flag) || ((int)$row_comm_flag['comm_flagged'] === 1);
			}

			if ($comm_flagged_cache[$comm_id]) continue;
			if (!$mail_use_own_smtp) continue;

		}

		$sent_ok = FALSE;

		try {
			$mail = new PHPMailer(true);
			$mail->CharSet = 'UTF-8';
			$mail->Encoding = 'base64';
			$mail->addAddress($row['queue_recipient_email'], (string)$row['queue_recipient_name']);
			$mail->setFrom($row['queue_from_email'], (string)$row['queue_from_name']);
			if (!empty($row['queue_reply_to'])) $mail->addReplyTo($row['queue_reply_to']);
			$mail->Subject = $row['queue_subject'];
			$mail->isHTML(true);
			$mail->Body = $row['queue_body'];
			$sent_ok = sendPHPMailerMessageDirect($mail);
		} catch (\Exception $e) {
			$sent_ok = FALSE;
		}

		if ($sent_ok) {

			$db_conn->where('id', $row['id']);
			$db_conn->delete($mail_queue_db_table);

			$db_conn->insert($mail_log_db_table, array('mail_sent_at' => time()));
			$sent_this_hour++;
			$sent_today++;
			$drained++;

			if (!empty($row['queue_meta'])) apply_mail_queue_side_effect($row['queue_meta']);

			if ($is_bulk) {

				$db_conn->where('id', $comm_id);
				$row_comm_progress = $db_conn->getOne($communications_db_table, "comm_in_process_count, comm_in_process_remaining");

				$update = array('comm_consecutive_failures' => 0);
				if ($row_comm_progress) {
					$update['comm_in_process_count'] = (int)$row_comm_progress['comm_in_process_count'] + 1;
					$update['comm_in_process_remaining'] = max(0, (int)$row_comm_progress['comm_in_process_remaining'] - 1);
				}

				$db_conn->where('id', $comm_id);
				$db_conn->update($communications_db_table, $update);

			}

		}

		else {

			if ($is_bulk) {

				$db_conn->where('id', $comm_id);
				$row_comm_failures = $db_conn->getOne($communications_db_table, "comm_consecutive_failures");
				$failures = ($row_comm_failures) ? ((int)$row_comm_failures['comm_consecutive_failures'] + 1) : 1;

				$update = array('comm_consecutive_failures' => $failures);
				if ($failures >= COMM_CONSECUTIVE_FAILURE_LIMIT) {
					$update['comm_flagged'] = 1;
					$comm_flagged_cache[$comm_id] = TRUE;
				}

				$db_conn->where('id', $comm_id);
				$db_conn->update($communications_db_table, $update);

				// This row used its one chance - further rows for this communication are left
				// pending untouched (not attempted again) once comm_flagged is set above, until
				// an admin reviews and un-flags it via admin/communications.admin.php.
				$db_conn->where('id', $row['id']);
				$db_conn->update($mail_queue_db_table, array('queue_status' => 'failed'));

			}

			// Transactional (priority 0/10) failures are left 'pending' for retry on a later
			// drain pass - a transient SMTP hiccup shouldn't permanently strand, e.g., a
			// password-reset email with no comm_flagged-style mechanism to recover from it.

		}

	}

}

}
?>
