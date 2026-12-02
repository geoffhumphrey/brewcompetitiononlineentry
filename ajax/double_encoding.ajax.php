<?php

/**
 * Module:      double_encoding.ajax.php
 * Description: Backs admin/double_encoding.admin.php - the first-class admin
 *              version of the historical, never-committed root-level
 *              cleanup_double_encoding.php tool. Runs per-target (the live
 *              tables, or one archived competition's suffixed tables) so a
 *              long-running scan/fix across many years of archives never
 *              risks a single blocking page load timing out - the page's
 *              own JS drives one target at a time.
 */

ob_start();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require('../paths.php');
require(CONFIG.'bootstrap.php');

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

$referrer_ok = (isset($_SERVER['HTTP_REFERER'])) && (parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) === $_SERVER['SERVER_NAME']);

$session_active = FALSE;
if ((isset($_SESSION['session_set_'.$prefix_session])) && (isset($_SESSION['loginUsername']))) $session_active = TRUE;

$response = array(
	"status" => 0,
	"message" => "",
	"data" => null
);

// Organizer-only (userLevel==0) - matches the existing dashboard alert's own
// gate (index.php) for this same feature, not the broader admin tier.
if (($session_active) && ($referrer_ok) && (isset($_SESSION['userLevel'])) && ($_SESSION['userLevel'] == 0)) {

	$db_conn = new MysqliDb($connection);
	// fix is POSTed (see the token check below); scan/list_targets are GET.
	$action = isset($_REQUEST['action']) ? sterilize($_REQUEST['action']) : "";

	if ($action == "list_targets") {

		$targets = array(array("suffix" => null, "label" => "Live competition data"));

		if (table_exists($prefix."archive")) {
			$rows_archive = $db_conn->get($prefix."archive");
			if ($rows_archive) {
				foreach ($rows_archive as $row_archive) {
					$targets[] = array("suffix" => $row_archive['archiveSuffix'], "label" => $row_archive['archiveSuffix']);
				}
			}
		}

		$response['status'] = 1;
		$response['data'] = $targets;

	}

	elseif (($action == "scan") || ($action == "fix")) {

		// fix bulk-mutates every affected table (live + every archive) in one click -
		// require it be POSTed with the CSRF token, not just the GET + referrer check
		// every read-only action here relies on. scan is read-only and stays GET.
		if ($action == "fix") {
			$token_ok = (isset($_SERVER['REQUEST_METHOD'])) && (strtoupper($_SERVER['REQUEST_METHOD']) === "POST")
				&& (isset($_SESSION['user_session_token'])) && (isset($_POST['token']))
				&& (hash_equals($_SESSION['user_session_token'], $_POST['token']));
			if (!$token_ok) {
				ob_clean();
				echo json_encode(array("status" => 0, "message" => "Invalid request.", "data" => null));
				mysqli_close($connection);
				exit();
			}
		}

		// $suffix gets concatenated directly into table names below (table names can't be
		// parameterized in SQL) - sterilize() alone doesn't strip backticks/SQL
		// metacharacters (it's built for string-literal contexts, not identifiers), so this
		// must be validated against a strict allowlist before it's ever used that way, not
		// just relying on table_exists()'s own parameterized lookup to incidentally catch a
		// malformed value. Matches the exact pattern admin/archive.admin.php's own
		// archiveSuffix input already enforces client-side (^[a-zA-Z0-9]+$).
		$suffix = null;
		if ((isset($_REQUEST['suffix'])) && ($_REQUEST['suffix'] !== "")) {
			if (!preg_match('/^[a-zA-Z0-9]+$/', $_REQUEST['suffix'])) {
				ob_clean();
				echo json_encode(array("status" => 0, "message" => "Invalid suffix.", "data" => null));
				mysqli_close($connection);
				exit();
			}
			$suffix = $_REQUEST['suffix'];
		}

		$tables_columns = get_double_encoding_tables_columns($prefix, $suffix);

		$results = array();
		$total = 0;

		foreach ($tables_columns as $table => $columns) {

			if ($action == "scan") {
				$by_column = scan_double_encoded_table($db_conn, $table, $columns);
				$table_total = array_sum($by_column);
				if ($table_total > 0) {
					$results[] = array("table" => $table, "count" => $table_total, "columns" => $by_column);
					$total += $table_total;
				}
			}
			else {
				$updated = fix_double_encoded_table($db_conn, $table, $columns);
				if ($updated > 0) {
					$results[] = array("table" => $table, "count" => $updated);
					$total += $updated;
				}
			}

		}

		// Re-arm the dashboard's own once-per-session scan after fixing the
		// live tables, so the "Data Cleanup Available" alert clears itself
		// on the next admin page load instead of trusting a stale cache.
		if (($action == "fix") && (empty($suffix))) {
			unset($_SESSION['double_encoding_checked']);
			unset($_SESSION['double_encoding_detected']);
		}

		$response['status'] = 1;
		$response['data'] = array("total" => $total, "tables" => $results);

	}

	else $response['message'] = "Unknown action.";

}

else $response['message'] = "Unauthorized.";

ob_clean();
echo json_encode($response, JSON_UNESCAPED_UNICODE);

mysqli_close($connection);

?>
