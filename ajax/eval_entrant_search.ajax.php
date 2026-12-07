<?php

/**
 * Module:      eval_entrant_search.ajax.php
 * Description: Typeahead search backing the Entrant/Category Placement
 *              Tracker's "add to tracking" search box.
 */

ob_start();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require('../paths.php');
require(CONFIG.'bootstrap.php');
include (LIB.'eval_entrant_tracker.lib.php');

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

$referrer_ok = (isset($_SERVER['HTTP_REFERER'])) && (parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) === $_SERVER['SERVER_NAME']);

$session_active = FALSE;
if ((isset($_SESSION['session_set_'.$prefix_session])) && (isset($_SESSION['loginUsername']))) $session_active = TRUE;

$response = array(
	"success" => false,
	"results" => array(),
	"message" => ""
);

if (($session_active) && ($referrer_ok) && ($_SESSION['userLevel'] <= 1) && (session_pref_enabled('prefsEvalAdminTools', 1))) {

	$mode = "entrant";
	if (isset($_GET['mode'])) $mode = strtolower(trim((string)sterilize($_GET['mode'])));
	if (($mode !== "entrant") && ($mode !== "category")) $mode = "entrant";

	$query = "";
	if (isset($_GET['q'])) $query = trim(strip_tags((string)$_GET['q']));

	$limit = 15;
	if ((isset($_GET['limit'])) && (is_numeric($_GET['limit']))) $limit = (int)$_GET['limit'];

	$response['success'] = true;
	if (strlen($query) >= 2) {
		if ($mode === "category") $response['results'] = get_category_tracker_search($query, $limit);
		else $response['results'] = get_entrant_tracker_search($query, $limit);
	}
}

else $response['message'] = "Unauthorized.";

ob_clean();
echo json_encode($response);

mysqli_close($connection);

?>
