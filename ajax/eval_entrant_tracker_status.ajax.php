<?php

/**
 * Module:      eval_entrant_tracker_status.ajax.php
 * Description: 30-second poll JSON wrapper around get_entrant_tracker_status()
 *              / get_category_tracker_status(), feeding the Entrant/Category
 *              Placement Tracker's live panels and summary bar without a
 *              full page reload.
 *
 *              "bos_pull_breakdown" is a flat, per-style-type tally built by
 *              get_eval_tracker_bos_pull_breakdown() - independent of each
 *              entrant/category's own rollup `status`, so a Gold entrant's
 *              other BoS-pull-eligible entries still count here. See
 *              lib/eval_entrant_tracker.lib.php for why the fork's single
 *              "BoS Pull" count (status === 'bos_pull') undercounted.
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
	"updated" => "",
	"updated_ts" => time(),
	"entrants" => array(),
	"counts" => array(
		"selected" => 0,
		"clear" => 0,
		"pending" => 0,
		"has_place" => 0,
		"gold" => 0
	),
	"bos_pull_breakdown" => array(),
	"message" => ""
);

if (($session_active) && ($referrer_ok) && ($_SESSION['userLevel'] <= 1) && (session_pref_enabled('prefsEvalAdminTools', 1))) {

	$mode = "entrant";
	if (isset($_GET['mode'])) $mode = strtolower(trim((string)sterilize($_GET['mode'])));
	if (($mode !== "entrant") && ($mode !== "category")) $mode = "entrant";

	$uids_raw = (isset($_GET['uids'])) ? sterilize($_GET['uids']) : "";
	$cids_raw = (isset($_GET['cids'])) ? sterilize($_GET['cids']) : "";

	$uids = eval_entrant_tracker_normalize_uids($uids_raw);
	$cids = eval_entrant_tracker_normalize_category_ids($cids_raw);
	$include_eval_places = ((isset($_SESSION['prefsEval'])) && ($_SESSION['prefsEval'] == 1));

	$response['success'] = true;
	$response['updated_ts'] = time();
	$response['updated'] = getTimeZoneDateTime($_SESSION['prefsTimeZone'], time(), $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time");

	if (($mode === "category") && (!empty($cids))) {
		$response['entrants'] = get_category_tracker_status($cids, $include_eval_places);
	}
	elseif (($mode === "entrant") && (!empty($uids))) {
		$response['entrants'] = get_entrant_tracker_status($uids, $include_eval_places);
	}

	$response['counts']['selected'] = count($response['entrants']);

	if (!empty($response['entrants'])) {
		foreach ($response['entrants'] as $entrant) {
			if ($entrant['status'] == "gold") $response['counts']['gold'] += 1;
			elseif ($entrant['status'] == "pending") $response['counts']['pending'] += 1;
			elseif ($entrant['status'] == "has_place") $response['counts']['has_place'] += 1;
			elseif ($entrant['status'] == "bos_pull") $response['counts']['has_place'] += 1; // BoS-pull-eligible but not Gold - folded into the "Placed" per-entity bucket; the BoS Pull number itself now comes only from the breakdown below.
			else $response['counts']['clear'] += 1;
		}
		$response['bos_pull_breakdown'] = get_eval_tracker_bos_pull_breakdown($response['entrants']);
	}
}

else $response['message'] = "Unauthorized.";

ob_clean();
echo json_encode($response);

mysqli_close($connection);

?>
