<?php

/**
 * Module:      check_partner_eval.ajax.php
 * Description: Polling data source for the "just submitted" confirmation
 *              banner folded into the judging dashboard (eval/dashboard.eval.php,
 *              pub/eval_dashboard.pub.php) right after a fresh scoresheet submit.
 *              Returns the requesting judge's own total/assigned score, the
 *              system-computed consensus (evalComputedConsensus - informational
 *              only, never the judge-entered evalFinalScore), and other judges'
 *              totals/assigned scores once they've submitted. Drafts (in-progress
 *              autosaves) are excluded throughout.
 */

ob_start();
require('../paths.php');
require(CONFIG.'bootstrap.php');
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

$status = 0;
$my_total = "";
$my_final_score = "";
$computed_consensus = "";
$other_judges = array();

$session_active = FALSE;
if ((isset($_SESSION['session_set_'.$prefix_session])) && (isset($_SESSION['loginUsername']))) $session_active = TRUE;

// CSRF: require a same-origin Referer for this session-authenticated read.
$referrer_ok = (isset($_SERVER['HTTP_REFERER'])) && (parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) === $_SERVER['SERVER_NAME']);

$eid = (isset($_GET['id'])) ? (int)sterilize($_GET['id']) : 0;

if ((!$session_active) || (!$referrer_ok) || ($eid <= 0)) $status = 9;

else {

	// Owner-view explicitly disabled - an entrant must never reach partner-judge
	// data through this endpoint, even for their own entry.
	$can_view = can_view_entry_evaluation($eid, $_SESSION['user_id'], $_SESSION['userLevel'], FALSE);

	if (!$can_view) $status = 9;

	else {

		$query_mine = "SELECT (evalAromaScore+evalAppearanceScore+evalFlavorScore+evalMouthfeelScore+evalOverallScore) AS total, evalFinalScore, evalComputedConsensus FROM ".$prefix."evaluation WHERE eid=? AND evalJudgeInfo=?".eval_draft_filter_clause(TRUE)." ORDER BY id DESC LIMIT 1";
		$row_mine = $db_conn->rawQueryOne($query_mine, array($eid, $_SESSION['user_id']));

		if (!empty($row_mine)) {
			$my_total = $row_mine['total'];
			$my_final_score = $row_mine['evalFinalScore'];
			$computed_consensus = $row_mine['evalComputedConsensus'];
		}

		$query_others = "SELECT evalJudgeInfo, (evalAromaScore+evalAppearanceScore+evalFlavorScore+evalMouthfeelScore+evalOverallScore) AS total, evalFinalScore FROM ".$prefix."evaluation WHERE eid=? AND evalJudgeInfo<>?".eval_draft_filter_clause(TRUE)." ORDER BY evalInitialDate ASC";
		$rows_others = $db_conn->rawQuery($query_others, array($eid, $_SESSION['user_id']));

		if (!empty($rows_others)) {
			foreach ($rows_others as $row_other) {
				$other_judges[] = array(
					"total" => $row_other['total'],
					"final_score" => $row_other['evalFinalScore']
				);
			}
		}

		$status = 1;

	}

}

echo json_encode(array(
	"status" => "$status",
	"my_total" => $my_total,
	"my_final_score" => $my_final_score,
	"computed_consensus" => $computed_consensus,
	"other_judges" => $other_judges
));

mysqli_close($connection);

?>
