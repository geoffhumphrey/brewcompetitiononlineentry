<?php
/**
 * Module:      drain_mail_queue.ajax.php
 * Description: Repeat-safe endpoint for draining includes/db_tables.inc.php's mail_queue
 *              table (see includes/process/process_mail_queue.inc.php for the actual drain
 *              logic). There is no cron/background-task mechanism anywhere in this codebase,
 *              so the queue is also drained opportunistically on qualifying admin page loads
 *              (admin/default.admin.php) - this endpoint exists purely for an admin who has
 *              real server/task-scheduler cron and wants tighter, more regular draining than
 *              "whenever an admin next loads the dashboard" provides.
 *
 *              Authorized either by an authenticated Top-Level Admin session (for manual/
 *              browser use) or by a deterministic per-install secret token
 *              (lib/communications.lib.php's mail_queue_drain_token()) passed as ?token=... -
 *              admin/communications.admin.php displays the resulting URL for an admin to copy
 *              into their own crontab. Calling this when there's nothing to drain is a cheap
 *              no-op either way.
 */

ob_start();
require('../paths.php');
require(CONFIG.'bootstrap.php');

if (!function_exists('mail_queue_drain_token')) include (LIB.'communications.lib.php');

$token_ok = (isset($_GET['token'])) && (is_string($_GET['token'])) && (hash_equals(mail_queue_drain_token(), $_GET['token']));
$session_ok = (isset($_SESSION['session_set_'.$prefix_session])) && (isset($_SESSION['loginUsername'])) && ($_SESSION['userLevel'] == 0);

header('Content-Type: application/json');

if ((!$token_ok) && (!$session_ok)) {
	http_response_code(403);
	echo json_encode(array('status' => 'error', 'message' => 'Not authorized.'));
	exit();
}

if (!table_exists($prefix."mail_queue")) {
	echo json_encode(array('status' => 'ok', 'message' => 'Nothing to drain.'));
	exit();
}

include_once (PROCESS.'process_mail_queue.inc.php');
drain_mail_queue();

echo json_encode(array('status' => 'ok'));

?>
