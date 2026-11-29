<?php

/**
 * Module:      eval_overview_status.ajax.php
 * Description: 30-second poll JSON wrapper around get_eval_overview_tables(),
 *              feeding the Judging Progress admin page's live table-status
 *              cards without a full page reload.
 */

ob_start();
require('../paths.php');
require(CONFIG.'bootstrap.php');
include (LIB.'eval_overview.lib.php');
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

$referrer_ok = (isset($_SERVER['HTTP_REFERER'])) && (parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) === $_SERVER['SERVER_NAME']);

$session_active = FALSE;
if ((isset($_SESSION['session_set_'.$prefix_session])) && (isset($_SESSION['loginUsername']))) $session_active = TRUE;

$return_json = array("success" => FALSE);

if (($session_active) && ($referrer_ok) && ($_SESSION['userLevel'] <= 1) && (session_pref_enabled('prefsEvalAdminTools', 1))) {

	$session_id_param = (isset($_GET['session_id'])) ? sterilize($_GET['session_id']) : "";

	if ($session_id_param == "all") {

		// Same "all sessions on one screen" view as the page's own initial
		// render - union every session's tables into one flat list; the
		// client matches cards back up by table_id regardless of which
		// session section they're grouped under, so a flat list is fine here.
		$overview_tables = array();
		$db_conn->where('judgingLocType', 2, '<');
		$rows_sessions = $db_conn->get($prefix."judging_locations", null, "id");
		foreach ($rows_sessions as $row_session) {
			$overview_tables = array_merge($overview_tables, get_eval_overview_tables((int)$row_session['id']));
		}

		$return_json = array(
			"success" => TRUE,
			"updated" => getTimeZoneDateTime($_SESSION['prefsTimeZone'], time(), $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time"),
			"tables" => $overview_tables
		);

	}

	elseif ((is_numeric($session_id_param)) && ($session_id_param > 0)) {

		$overview_tables = get_eval_overview_tables((int)$session_id_param);

		$return_json = array(
			"success" => TRUE,
			"updated" => getTimeZoneDateTime($_SESSION['prefsTimeZone'], time(), $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time"),
			"tables" => $overview_tables
		);

	}

}

echo json_encode($return_json);

mysqli_close($connection);

?>
