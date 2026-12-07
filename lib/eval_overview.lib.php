<?php

/**
 * Admin Judging Overview helpers.
 * Builds per-table progress, issue counts, and import readiness for a
 * judging session (judging_locations.id via judging_tables.tableLocation).
 * Ported from the brewcompetitiononlineentry-plus fork's lib/eval_overview.lib.php,
 * adapted to this codebase's $db_conn/MysqliDb idiom (no raw mysqli_query()) and
 * its own batched style/entry-count lookup pattern (see admin/judging_tables.admin.php),
 * rather than the fork's per-style-id query-per-table loop.
 */

/**
 * Returns an array of table status rows for the given judging session.
 *
 * @param int|string $session_id judging_locations.id
 * @return array
 */
function get_eval_overview_tables($session_id) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$tables_out = array();
	$session_id = (int)$session_id;
	if ($session_id <= 0) return $tables_out;

	$disp_max = 0;
	if ((isset($_SESSION['jPrefsScoreDispMax'])) && (is_numeric($_SESSION['jPrefsScoreDispMax']))) $disp_max = (float)$_SESSION['jPrefsScoreDispMax'];

	$db_conn->where('tableLocation', $session_id);
	$db_conn->orderBy('tableNumber', 'ASC');
	$rows_tables = $db_conn->get($prefix."judging_tables", null, "id, tableNumber, tableName, tableStyles");
	if (empty($rows_tables)) return $tables_out;

	$table_meta = array();
	$table_ids = array();
	foreach ($rows_tables as $row_table) {
		$tid = (int)$row_table['id'];
		$table_ids[] = $tid;
		$table_meta[$tid] = array(
			"table_number" => $row_table['tableNumber'],
			"table_name" => $row_table['tableName'],
			"table_label" => $row_table['tableNumber']." - ".$row_table['tableName'],
			"tableStyles" => $row_table['tableStyles'],
			"entry_ids" => array(),
			"issues" => array(
				"single_eval" => 0,
				"score_disparity" => 0,
				"duplicate_judge_evals" => 0,
				"duplicate_places" => 0,
				"mini_bos_mismatch" => 0
			)
		);
	}

	// Batched style -> group/num lookup, same pattern as
	// admin/judging_tables.admin.php's $styles_by_id_jt - fetched once for
	// every style instead of once per style per table (the fork's own
	// score_style_data() helper does the latter and doesn't exist in this
	// codebase at all).
	$styles_by_id = array();
	$rows_all_styles = $db_conn->get($prefix."styles", null, "id,brewStyleGroup,brewStyleNum");
	foreach ($rows_all_styles as $row_style) {
		$styles_by_id[$row_style['id']] = $row_style;
	}

	// Batched received-entry lookup, grouped by style group/num - same
	// pattern as admin/judging_tables.admin.php's $brewing_count_by_style_jt,
	// but keeping the entry ids themselves (not just a count), since Overview
	// needs to cross-reference each entry's actual evaluations below.
	$db_conn->where('brewReceived', '1');
	$rows_entries = $db_conn->get($prefix."brewing", null, "id, brewCategorySort, brewSubCategory");
	$entry_ids_by_style = array();
	foreach ($rows_entries as $row_entry) {
		$style_key = $row_entry['brewCategorySort']."|".$row_entry['brewSubCategory'];
		if (!isset($entry_ids_by_style[$style_key])) $entry_ids_by_style[$style_key] = array();
		$entry_ids_by_style[$style_key][] = (int)$row_entry['id'];
	}

	foreach ($table_meta as $tid => $meta) {
		foreach (explode(",", $meta['tableStyles']) as $style_id) {
			if ($style_id === "") continue;
			if (!isset($styles_by_id[$style_id])) continue;
			$style_key = $styles_by_id[$style_id]['brewStyleGroup']."|".$styles_by_id[$style_id]['brewStyleNum'];
			if (!isset($entry_ids_by_style[$style_key])) continue;
			foreach ($entry_ids_by_style[$style_key] as $eid) {
				$table_meta[$tid]['entry_ids'][$eid] = TRUE;
			}
		}
	}

	// Batched non-draft evaluations for these tables in one pass.
	$evals_by_table_eid = array();
	if (!empty($table_ids)) {
		$placeholders = implode(",", array_fill(0, count($table_ids), "?"));
		$query_evals = "SELECT id, eid, evalJudgeInfo, evalTable, evalAromaScore, evalAppearanceScore, evalFlavorScore, evalMouthfeelScore, evalOverallScore, evalFinalScore, evalPlace, evalMiniBOS FROM ".$prefix."evaluation WHERE evalTable IN (".$placeholders.")".eval_draft_filter_clause(TRUE);
		$rows_evals = $db_conn->rawQuery($query_evals, $table_ids);
		foreach ($rows_evals as $row_eval) {
			$tid = (int)$row_eval['evalTable'];
			$eid = (int)$row_eval['eid'];
			if (!isset($evals_by_table_eid[$tid])) $evals_by_table_eid[$tid] = array();
			if (!isset($evals_by_table_eid[$tid][$eid])) $evals_by_table_eid[$tid][$eid] = array();
			$evals_by_table_eid[$tid][$eid][] = $row_eval;
		}
	}

	// Draft (in-progress, not yet submitted) rows at these tables -
	// informational only, never counted toward "scored" or as an issue;
	// surfaced separately so admin knows a table that otherwise looks
	// complete may still have a judge mid-scoresheet.
	$draft_count_by_table = array();
	if (!empty($table_ids)) {
		$placeholders = implode(",", array_fill(0, count($table_ids), "?"));
		$query_drafts = "SELECT evalTable, COUNT(*) AS count FROM ".$prefix."evaluation WHERE evalTable IN (".$placeholders.") AND evalDraft='1' GROUP BY evalTable";
		$rows_drafts = $db_conn->rawQuery($query_drafts, $table_ids);
		foreach ($rows_drafts as $row_draft) {
			$draft_count_by_table[(int)$row_draft['evalTable']] = (int)$row_draft['count'];
		}
	}

	// Official imported scores for entries on these tables, batched.
	$all_entry_ids = array();
	foreach ($table_meta as $meta) {
		foreach (array_keys($meta['entry_ids']) as $eid) $all_entry_ids[$eid] = TRUE;
	}
	$imported_eids = array();
	if (!empty($all_entry_ids)) {
		$eid_keys = array_keys($all_entry_ids);
		$placeholders = implode(",", array_fill(0, count($eid_keys), "?"));
		$query_scores = "SELECT eid, scoreEntry FROM ".$prefix."judging_scores WHERE eid IN (".$placeholders.")";
		$rows_scores = $db_conn->rawQuery($query_scores, $eid_keys);
		foreach ($rows_scores as $row_score) {
			if (($row_score['scoreEntry'] !== "") && ($row_score['scoreEntry'] !== NULL)) {
				$imported_eids[(int)$row_score['eid']] = TRUE;
			}
		}
	}

	foreach ($table_meta as $tid => $meta) {

		$scored = 0;
		$imported = 0;
		$places_awarded = array();

		foreach (array_keys($meta['entry_ids']) as $eid) {

			if (isset($imported_eids[$eid])) $imported += 1;

			$entry_evals = array();
			if ((isset($evals_by_table_eid[$tid])) && (isset($evals_by_table_eid[$tid][$eid]))) {
				$entry_evals = $evals_by_table_eid[$tid][$eid];
			}
			$count_evals = count($entry_evals);

			if ($count_evals == 0) continue;

			$scored += 1;

			if ($count_evals == 1) $table_meta[$tid]['issues']['single_eval'] += 1;

			$judge_scores = array();
			$judge_ids = array();
			$mini_bos_count = 0;
			$eval_places = array();

			foreach ($entry_evals as $row_eval) {
				$judge_total = (float)$row_eval['evalAromaScore'] + (float)$row_eval['evalAppearanceScore'] + (float)$row_eval['evalFlavorScore'] + (float)$row_eval['evalMouthfeelScore'] + (float)$row_eval['evalOverallScore'];
				$judge_scores[] = $judge_total;
				$judge_ids[] = $row_eval['evalJudgeInfo'];
				if (!empty($row_eval['evalMiniBOS'])) $mini_bos_count += (int)$row_eval['evalMiniBOS'];
				if ((!empty($row_eval['evalPlace'])) && ($row_eval['evalPlace'] !== "0")) $eval_places[] = $row_eval['evalPlace'];
			}

			if ((!empty($judge_scores)) && ($disp_max > 0)) {
				if ((max($judge_scores) - min($judge_scores)) > $disp_max) {
					$table_meta[$tid]['issues']['score_disparity'] += 1;
				}
			}

			if (!empty($judge_ids)) {
				foreach (array_count_values($judge_ids) as $jid_count) {
					if ($jid_count > 1) {
						$table_meta[$tid]['issues']['duplicate_judge_evals'] += 1;
						break;
					}
				}
			}

			if (($mini_bos_count > 0) && ($count_evals > $mini_bos_count)) {
				$table_meta[$tid]['issues']['mini_bos_mismatch'] += 1;
			}

			if (!empty($eval_places)) {
				if (count(array_unique($eval_places)) === 1) $places_awarded[] = $eval_places[0];
				else {
					foreach ($eval_places as $place_val) $places_awarded[] = $place_val;
				}
			}

		}

		$table_meta[$tid]['scored'] = $scored;
		$table_meta[$tid]['imported'] = $imported;

		if ((isset($_SESSION['prefsWinnerMethod'])) && ($_SESSION['prefsWinnerMethod'] == "0") && (!empty($places_awarded))) {
			$places_for_dupe_check = array();
			foreach ($places_awarded as $place_val) {
				if (in_array((string)$place_val, array("1","2","3"), true)) $places_for_dupe_check[] = (string)$place_val;
			}
			if ((!empty($places_for_dupe_check)) && (count(array_unique($places_for_dupe_check)) < count($places_for_dupe_check))) {
				$table_meta[$tid]['issues']['duplicate_places'] = 1;
			}
		}

		$issue_total =
			$table_meta[$tid]['issues']['single_eval'] +
			$table_meta[$tid]['issues']['score_disparity'] +
			$table_meta[$tid]['issues']['duplicate_judge_evals'] +
			$table_meta[$tid]['issues']['duplicate_places'] +
			$table_meta[$tid]['issues']['mini_bos_mismatch'];

		$entries = count($meta['entry_ids']);
		$drafts = isset($draft_count_by_table[$tid]) ? $draft_count_by_table[$tid] : 0;
		$complete = (($entries > 0) && ($scored >= $entries));
		// A draft in progress blocks "Ready to Import" the same as a real
		// issue would - that judge's real submission could still change the
		// table's scores/consensus, so it's not safe to treat as done.
		$has_issues = ($issue_total > 0) || ($drafts > 0);
		$already_imported = (($entries > 0) && ($imported >= $entries));
		$import_ready = (($complete) && (!$has_issues) && (!$already_imported));

		$percent = 0;
		if ($entries > 0) $percent = (int)round(($scored / $entries) * 100);
		if ($percent > 100) $percent = 100;

		$status = "in_progress";
		if ($already_imported) $status = "imported";
		elseif ($import_ready) $status = "ready";
		elseif ($has_issues) $status = "issues";

		$tables_out[] = array(
			"table_id" => $tid,
			"table_number" => $table_meta[$tid]['table_number'],
			"table_name" => $table_meta[$tid]['table_name'],
			"table_label" => $table_meta[$tid]['table_label'],
			"entries" => $entries,
			"scored" => $scored,
			"imported" => $imported,
			"percent" => $percent,
			"import_ready" => $import_ready ? 1 : 0,
			"already_imported" => $already_imported ? 1 : 0,
			"issue_total" => $issue_total,
			"issues" => $table_meta[$tid]['issues'],
			"drafts" => $drafts,
			"status" => $status
		);

	}

	return $tables_out;

}
