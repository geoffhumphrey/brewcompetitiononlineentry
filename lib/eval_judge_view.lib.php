<?php

/**
 * Admin Judge View helpers.
 * Lists judges with electronic evaluations and loads evaluations for a
 * selected judge. Unlike Overview/Entrant Tracker, drafts are intentionally
 * INCLUDED here (no eval_draft_filter_clause()) - an admin reviewing a
 * judge's activity needs to see their in-progress work too, not just what's
 * been finalized.
 * Ported from the brewcompetitiononlineentry-plus fork's lib/eval_judge_view.lib.php,
 * adapted to this codebase's $db_conn/MysqliDb idiom (no raw mysqli_query()).
 */

/**
 * Judges who have at least one evaluation (draft or submitted), sorted by
 * last/first name.
 *
 * @return array
 */
function get_eval_judge_view_judges() {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$query_judges = "SELECT DISTINCT b.uid, b.brewerFirstName, b.brewerLastName, b.brewerJudgeID
		FROM ".$prefix."evaluation e
		INNER JOIN ".$prefix."brewer b ON e.evalJudgeInfo = b.uid
		ORDER BY b.brewerLastName ASC, b.brewerFirstName ASC";

	$rows_judges = $db_conn->rawQuery($query_judges);

	$judges = array();
	foreach ($rows_judges as $row) {
		$judges[] = array(
			"uid" => (int)$row['uid'],
			"first_name" => $row['brewerFirstName'],
			"last_name" => $row['brewerLastName'],
			"judge_id" => $row['brewerJudgeID']
		);
	}

	return $judges;

}

/**
 * Every evaluation (draft or submitted) by the given judge.
 *
 * @param int|string $judge_uid users.id / brewer.uid / evaluation.evalJudgeInfo
 * @return array
 */
function get_eval_judge_view_evaluations($judge_uid) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$out = array();
	$judge_uid = (int)$judge_uid;
	if ($judge_uid <= 0) return $out;

	$query_evals = "SELECT e.id, e.eid, e.evalTable, e.evalAromaScore, e.evalAppearanceScore, e.evalFlavorScore,
			e.evalMouthfeelScore, e.evalOverallScore, e.evalFinalScore, e.evalInitialDate, e.evalUpdatedDate,
			e.evalScoresheet, e.evalDraft, b.brewJudgingNumber, b.brewCategory, b.brewCategorySort, b.brewSubCategory, b.brewStyle
		FROM ".$prefix."evaluation e
		INNER JOIN ".$prefix."brewing b ON e.eid = b.id
		WHERE e.evalJudgeInfo = ?
		ORDER BY b.brewCategorySort ASC, b.brewSubCategory ASC, b.brewJudgingNumber ASC";

	$rows_evals = $db_conn->rawQuery($query_evals, array($judge_uid));

	foreach ($rows_evals as $row) {

		$judge_score = (float)$row['evalAromaScore']
			+ (float)$row['evalAppearanceScore']
			+ (float)$row['evalFlavorScore']
			+ (float)$row['evalMouthfeelScore']
			+ (float)$row['evalOverallScore'];

		$out[] = array(
			"id" => (int)$row['id'],
			"eid" => (int)$row['eid'],
			"table" => $row['evalTable'],
			"judge_score" => $judge_score,
			"consensus_score" => $row['evalFinalScore'],
			"date_added" => $row['evalInitialDate'],
			"date_updated" => $row['evalUpdatedDate'],
			"scoresheet" => $row['evalScoresheet'],
			"is_draft" => !empty($row['evalDraft']),
			"brewJudgingNumber" => $row['brewJudgingNumber'],
			"brewCategory" => $row['brewCategory'],
			"brewCategorySort" => $row['brewCategorySort'],
			"brewSubCategory" => $row['brewSubCategory'],
			"brewStyle" => $row['brewStyle']
		);

	}

	return $out;

}
