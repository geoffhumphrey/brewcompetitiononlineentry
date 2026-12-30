<?php

/**
 * Module:      communications_resolve_audience.ajax.php
 * Description: Resolves the Compose form's currently-selected audience (groups + individuals)
 *              into real recipient rows, without saving anything - powers the "Preview as"
 *              dropdown on admin/communications.admin.php, which needs a real recipient to
 *              personalize the preview against. Read-only; uses comm_resolve_audience() so it
 *              always agrees with what an actual send would resolve.
 */

ob_start();
require('../paths.php');
require(CONFIG.'bootstrap.php');
require(LIB.'communications.lib.php');
require(LIB.'email.lib.php');
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

$referrer_ok = (isset($_SERVER['HTTP_REFERER'])) && (parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) === $_SERVER['SERVER_NAME']);

$session_active = FALSE;
if ((isset($_SESSION['session_set_'.$prefix_session])) && (isset($_SESSION['loginUsername']))) $session_active = TRUE;

$csrf_posted = isset($_POST['user_session_token']) ? (string)$_POST['user_session_token'] : '';
$csrf_session = isset($_SESSION['user_session_token']) ? (string)$_SESSION['user_session_token'] : '';
$csrf_valid = (($csrf_posted !== '') && ($csrf_session !== '') && (hash_equals($csrf_session, $csrf_posted)));

$return_json = array("success" => FALSE);

// mail_own_smtp_available() (lib/email.lib.php), not the $mail_use_own_smtp global - that variable
// is only ever set inside includes/process.inc.php's bootstrap chain, which this AJAX endpoint
// doesn't require.
if (($session_active) && ($referrer_ok) && ($csrf_valid) && ($_SESSION['userLevel'] <= 1) && (session_pref_enabled('prefsCommunications', 1)) && (mail_own_smtp_available())) {

	$post_groups = array();
	if ((isset($_POST['comm_groups'])) && (is_array($_POST['comm_groups']))) {
		foreach ($_POST['comm_groups'] as $group_key) {
			$group_key = sterilize($group_key);
			if (in_array($group_key, array("judges", "stewards", "staff", "assigned_judges", "assigned_stewards", "assigned_staff", "participants", "participants_with_entries", "participants_non_paid"))) $post_groups[] = $group_key;
		}
	}

	// Mirrors process_communications.inc.php's own gate - an Admin (userLevel 1) can't reach
	// these two mass-blast groups, so neither can this preview.
	if ($_SESSION['userLevel'] > 0) $post_groups = array_diff($post_groups, array("participants", "participants_non_paid"));

	$post_individuals = array();
	if (!empty($_POST['comm_individuals'])) {
		foreach (explode(',', sterilize($_POST['comm_individuals'])) as $individual_id) {
			$individual_id = (int)trim($individual_id);
			if ($individual_id > 0) $post_individuals[] = $individual_id;
		}
	}

	$recipients = comm_resolve_audience($post_groups, $post_individuals);

	$return_json = array(
		"success" => TRUE,
		"recipients" => array_map(function($r) { return array("id" => (int)$r['id'], "name" => $r['name'], "email" => $r['email']); }, $recipients)
	);

}

echo json_encode($return_json);

mysqli_close($connection);

?>
