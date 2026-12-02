<?php

/**
 * Module:      style_guidelines.ajax.php
 * Description: Backs the Style Guidelines Lookup panel on the judge's
 *              electronic scoresheet (eval/scoresheet.eval.php,
 *              pub/eval_scoresheet.pub.php). Scoped to the competition's
 *              active style set via $_SESSION['prefsStyleSet'] - only the
 *              latest version per body (style_guidelines_lookup_supported())
 *              has guideline data to show at all.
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

if (($session_active) && ($referrer_ok) && ($_SESSION['userLevel'] <= 2)) {

	$style_set = isset($_SESSION['prefsStyleSet']) ? $_SESSION['prefsStyleSet'] : "";

	if (!style_guidelines_lookup_supported($style_set)) {
		$response['message'] = "Style Guidelines Lookup is not available for this competition's style set.";
	}

	else {

		$action = isset($_GET['action']) ? sterilize($_GET['action']) : "";

		if ($action == "index") {

			$db_conn = new MysqliDb($connection);
			list($cascade_where, $params) = style_set_cascade_where($style_set);
			$sql = "SELECT id, brewStyleGroup, brewStyleNum, brewStyle, brewStyleCategory FROM ".$prefix."styles WHERE (".$cascade_where.") AND brewStyleOwn != 'custom'";
			if (style_set_no_numbering($style_set)) $sql .= " ORDER BY brewStyleCategory, brewStyle ASC";
			else $sql .= " ORDER BY brewStyleCategory, brewStyleGroup, brewStyleNum ASC";
			$rows = (!empty($params)) ? $db_conn->rawQuery($sql, $params) : $db_conn->rawQuery($sql);

			$index = array();
			if ($rows) {
				$no_numbering = style_set_no_numbering($style_set);
				$separator = isset($_SESSION['style_set_display_separator']) ? $_SESSION['style_set_display_separator'] : "";
				foreach ($rows as $row) {
					// Same formatting the entry info box uses (style_number_const()) -
					// group/num glued together with no separator read as "1407" instead
					// of "14.07" for a style set like AABC2025 that defines one.
					$code = $no_numbering ? "" : style_number_const($row['brewStyleGroup'], $row['brewStyleNum'], $separator, 0);
					$index[] = array(
						"id" => (int)$row['id'],
						"code" => $code,
						"name" => $row['brewStyle'],
						"category" => $row['brewStyleCategory']
					);
				}
			}

			$response['status'] = 1;
			$response['data'] = $index;

		}

		elseif ($action == "style") {

			$style_id = (isset($_GET['id'])) && (is_numeric($_GET['id'])) ? (int)$_GET['id'] : 0;

			if ($style_id <= 0) {
				$response['message'] = "Invalid style id.";
			}
			else {

				// Re-validate the id actually falls within the active style
				// set's own cascade, rather than trusting "any id exists" -
				// prevents a style from a different competition/style set
				// being looked up through this endpoint.
				$db_conn = new MysqliDb($connection);
				list($cascade_where, $params) = style_set_cascade_where($style_set);
				$sql = "SELECT id FROM ".$prefix."styles WHERE id=? AND (".$cascade_where.") AND brewStyleOwn != 'custom'";
				$check_params = array_merge(array($style_id), $params);
				$row_check = $db_conn->rawQueryOne($sql, $check_params);

				if (!$row_check) {
					$response['message'] = "Style not found for this competition's style set.";
				}
				else {
					$info = get_style_guideline_info($style_id, $style_set);
					if ($info) {
						$response['status'] = 1;
						$response['data'] = $info;
					}
					else $response['message'] = "Style not found.";
				}

			}

		}

		else $response['message'] = "Unknown action.";

	}

}

else $response['message'] = "Unauthorized.";

ob_clean();
echo json_encode($response, JSON_UNESCAPED_UNICODE);

mysqli_close($connection);

?>
