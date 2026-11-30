<?php

/**
 * Entrant/Category Placement Tracker helpers.
 * Ported from the brewcompetitiononlineentry-plus fork's
 * lib/eval_entrant_tracker.lib.php, adapted to this codebase's $db_conn/
 * MysqliDb idiom (parameterized rawQuery(), no raw mysqli_query()).
 *
 * Session mode was deliberately NOT ported - it only ever reshaped
 * get_eval_overview_tables() output (the same function the Judging Progress
 * page already uses), so it added no real capability over Overview itself.
 * A multi-session select on Overview covers the one thing Session mode did
 * that Overview's single-session view didn't.
 *
 * The fork's "Gold Conflict"/"BoS Pull"/"Clear"/"Judging Incomplete" summary
 * labels were found to be inaccurate or ambiguous on review of real
 * competition data - see get_eval_tracker_bos_pull_breakdown() below for the
 * specific fix to BoS Pull (it was previously a single number that
 * undercounted, since an entrant with Gold could never also register in the
 * BoS Pull bucket under the strict per-entrant status priority chain).
 */

function eval_entrant_tracker_normalize_uids($uids_raw) {

	$uids = array();

	if (is_array($uids_raw)) $uids_in = $uids_raw;
	else $uids_in = explode(",", (string) $uids_raw);

	foreach ($uids_in as $uid_raw) {
		$uid = (int) sterilize($uid_raw);
		if ($uid > 0) $uids[$uid] = $uid;
	}

	return array_values($uids);
}

/**
 * Builds the composite category identity used throughout this file:
 * brewCategorySort ALONE is not unique to one style - a single BJCP-style
 * category number commonly holds several distinct styles distinguished only
 * by brewSubCategory (e.g. category 26 holds Belgian Single/Dubbel/Tripel/
 * Dark Strong Ale as subcategories A/B/C/D). Grouping or filtering by
 * brewCategorySort alone silently pools every subcategory's entries
 * together and picks an arbitrary one of their style names to display -
 * confirmed live when searching "Single" matched "Belgian Single" but the
 * tracker populated as "Belgian Tripel" with all of category 26's entries.
 */
function eval_entrant_tracker_category_composite_id($category_sort, $sub_category) {
	$id = (string)$category_sort;
	if (!empty($sub_category)) $id .= "_".$sub_category;
	return preg_replace("/[^A-Za-z0-9_-]/", "", $id);
}

function eval_entrant_tracker_normalize_category_ids($category_raw) {

	$categories = array();
	if (is_array($category_raw)) $category_in = $category_raw;
	else $category_in = explode(",", (string) $category_raw);

	foreach ($category_in as $category_item) {
		$category = trim((string) $category_item);
		if ($category === "") continue;
		$category = preg_replace("/[^A-Za-z0-9_-]/", "", $category);
		if ($category === "") continue;
		$categories[$category] = $category;
	}

	return array_values($categories);
}

/**
 * Formats a category/subcategory pair for display using this installation's
 * configured style-set numbering convention (style_number_const() in
 * lib/common.lib.php) - e.g. "26A" for a BJCP set (no separator, leading
 * zeros trimmed) or "26.A" for AABC (dot separator). The composite id built
 * by eval_entrant_tracker_category_composite_id() ("26_A") is only ever a
 * safe internal identifier (DOM ids, URL params, localStorage keys) - this
 * is the human-facing equivalent, for anywhere that id would otherwise leak
 * into the UI looking unlike every other style reference in the app.
 */
function eval_entrant_tracker_display_style_number($category_sort, $sub_category) {
	$separator = (isset($_SESSION['style_set_display_separator'])) ? $_SESSION['style_set_display_separator'] : "";
	return style_number_const($category_sort, $sub_category, $separator, 0);
}

function eval_entrant_tracker_place_to_int($place) {
	if ($place === NULL) return 0;
	if ($place === "") return 0;
	if (!is_numeric($place)) return 0;
	$place_num = (int) $place;
	if ($place_num <= 0) return 0;
	return $place_num;
}

function eval_entrant_tracker_is_bos_pull($place_num, $style_type, $style_type_map) {
	if ($place_num <= 0) return FALSE;
	if ($place_num > 3) return FALSE;
	if (($style_type <= 0) || (!isset($style_type_map[$style_type]))) return FALSE;

	$type = $style_type_map[$style_type];
	if ((string)$type['styleTypeBOS'] !== "Y") return FALSE;

	$method = (int) $type['styleTypeBOSMethod'];
	if ($method <= 0) $method = 1;
	if ($place_num <= $method) return TRUE;
	return FALSE;
}

/**
 * Style types flagged for Best of Show, keyed by id - used only to build the
 * BoS Pull breakdown's per-style-type labels/thresholds (see
 * get_eval_tracker_bos_pull_breakdown()), kept separate from the full
 * style_type_map used for per-entry eligibility so the breakdown never has
 * to re-filter a larger map on every call.
 */
function get_eval_tracker_bos_style_type_map() {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where("styleTypeBOS", "Y");
	$rows = $db_conn->get($prefix."style_types", null, "id, styleTypeName, styleTypeBOSMethod");

	$map = array();
	foreach ($rows as $row) {
		$method = (int)$row['styleTypeBOSMethod'];
		if ($method <= 0) $method = 1;
		$map[(int)$row['id']] = array("name" => $row['styleTypeName'], "method" => $method);
	}

	return $map;
}

/**
 * Maps a style key ("brewCategorySort|brewSubCategory") to the judging
 * table(s) it's assigned to, competition-wide (not scoped to one judging
 * session/location - unlike get_eval_overview_tables(), the Tracker has no
 * session concept at all, so an entry could be judged under any location).
 *
 * This is the pre-import, setup-time table assignment derived from
 * judging_tables.tableStyles - the same resolution
 * get_eval_overview_tables() already relies on (see lib/eval_overview.lib.php) -
 * used as a fallback for entries that don't have an official score yet, so
 * a "pending" entry still shows which table it's assigned to instead of a
 * blank Table column. Once an entry is officially scored, the caller
 * prefers the judging_scores.scoreTable join instead - that's the actual
 * table used, which could in principle differ from this setup-time
 * assignment (e.g. a BOS round reassignment).
 *
 * A style can resolve to more than one table if the same style is assigned
 * to multiple tables (e.g. one per round/location) - all matches are kept
 * rather than silently picking one.
 */
function get_eval_tracker_table_assignment_map() {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$styles_by_id = array();
	$rows_all_styles = $db_conn->get($prefix."styles", null, "id,brewStyleGroup,brewStyleNum");
	foreach ($rows_all_styles as $row_style) {
		$styles_by_id[$row_style['id']] = $row_style;
	}

	$rows_tables = $db_conn->get($prefix."judging_tables", null, "id, tableNumber, tableName, tableStyles");

	$map = array();
	foreach ($rows_tables as $row_table) {
		if (empty($row_table['tableStyles'])) continue;
		$table_label = trim($row_table['tableNumber']." - ".$row_table['tableName'], " -");
		if ($table_label === "") continue;
		foreach (explode(",", $row_table['tableStyles']) as $style_id) {
			if (($style_id === "") || (!isset($styles_by_id[$style_id]))) continue;
			$style_key = $styles_by_id[$style_id]['brewStyleGroup']."|".$styles_by_id[$style_id]['brewStyleNum'];
			if (!isset($map[$style_key])) $map[$style_key] = array();
			$map[$style_key][$table_label] = TRUE;
		}
	}

	foreach ($map as $style_key => $labels) $map[$style_key] = array_keys($labels);

	return $map;
}

/**
 * Flat, per-style-type tally of entries eligible to be pulled for Best of
 * Show, across every entry belonging to the given entrants/categories.
 *
 * Deliberately independent of each entity's overall rollup `status` - the
 * fork's single "BoS Pull" count was really "entrants whose status equals
 * bos_pull", which is masked to 0 for any entrant who also has a Gold,
 * because Gold is checked first in the mutually-exclusive priority chain.
 * An entry here counts toward its style type's total regardless of whether
 * that entry's entrant/category also has a Gold elsewhere.
 *
 * @param array $entities output of get_entrant_tracker_status() or
 *                         get_category_tracker_status()
 * @return array list of {style_type, name, method, count}, sorted by name
 */
function get_eval_tracker_bos_pull_breakdown($entities) {

	$style_type_map = get_eval_tracker_bos_style_type_map();
	$tally = array();

	foreach ($entities as $entity) {
		if (empty($entity['entries'])) continue;
		foreach ($entity['entries'] as $entry) {
			if (empty($entry['bos_pull'])) continue;
			$style_type = (int)$entry['style_type'];
			if (!isset($tally[$style_type])) {
				$name = (isset($style_type_map[$style_type])) ? $style_type_map[$style_type]['name'] : "Other";
				$method = (isset($style_type_map[$style_type])) ? $style_type_map[$style_type]['method'] : 1;
				$tally[$style_type] = array("style_type" => $style_type, "name" => $name, "method" => $method, "count" => 0);
			}
			$tally[$style_type]['count'] += 1;
		}
	}

	usort($tally, function($a, $b) { return strcmp($a['name'], $b['name']); });
	return array_values($tally);
}

/**
 * Maps brewCategorySort => the category's real display name (e.g. "26" =>
 * "Monastic Ale"), scoped to the competition's active style set via the
 * same includes/db/styles.db.php logic admin/styles.admin.php and
 * admin/entries_by_style.admin.php already rely on - style set version
 * compatibility (BJCP2025/BJCP2026/AABC2025/etc.) is real, fragile logic
 * that belongs in exactly one place, not re-derived here.
 *
 * Picks the FIRST subcategory in brewStyleNum order ("A") for a given
 * brewStyleGroup, not MAX()/an arbitrary row - some BJCP categories (e.g.
 * 21) nest a sub-grouping with its own name under the category (21's base
 * A/B/C subcategories are "IPA"; 21's B1-B7 nested sub-group is "Specialty
 * IPA") - and brewStyleGroup numbers are also reused across different
 * style sets/versions with entirely different category names. "A" is
 * reliably the category's own top-level name in both cases.
 */
function get_eval_tracker_category_names() {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$section = "admin";
	$go = "styles";
	$action = "default";
	$filter = "default";
	$view = "default";
	$id = "default";
	$bid = "default";

	include(DB.'styles.db.php');

	$names = array();
	if (!empty($rows_styles)) {
		foreach ($rows_styles as $row_style) {
			$group = (string)$row_style['brewStyleGroup'];
			if (($group !== "") && (!isset($names[$group]))) {
				$names[$group] = trim((string)$row_style['brewStyleCategory']);
			}
		}
	}

	return $names;
}

function get_entrant_tracker_search($query, $limit = 15) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$results = array();
	$query = trim((string)$query);
	$limit = (int) $limit;
	if ($limit <= 0) $limit = 15;
	if ($limit > 50) $limit = 50;
	if (strlen($query) < 2) return $results;

	$like = "%".$query."%";

	$sql = "SELECT b.uid, b.brewerFirstName, b.brewerLastName, b.brewerClubs, COUNT(br.id) AS entry_count
			FROM ".$prefix."brewer b
			INNER JOIN ".$prefix."brewing br ON br.brewBrewerID = b.uid AND br.brewReceived = '1'
			WHERE (
				b.brewerFirstName LIKE ?
				OR b.brewerLastName LIKE ?
				OR CONCAT(IFNULL(b.brewerFirstName,''), ' ', IFNULL(b.brewerLastName,'')) LIKE ?
				OR CONCAT(IFNULL(b.brewerLastName,''), ', ', IFNULL(b.brewerFirstName,'')) LIKE ?
				OR b.brewerClubs LIKE ?
			)
			GROUP BY b.uid, b.brewerFirstName, b.brewerLastName, b.brewerClubs
			ORDER BY b.brewerLastName ASC, b.brewerFirstName ASC
			LIMIT ".$limit;
	$rows = $db_conn->rawQuery($sql, array($like, $like, $like, $like, $like));

	foreach ($rows as $row) {
		$name = trim($row['brewerFirstName']." ".$row['brewerLastName']);
		if ($name === "") $name = "Entrant #".(int)$row['uid'];
		$results[] = array(
			"uid" => (int) $row['uid'],
			"name" => $name,
			"club" => (!empty($row['brewerClubs'])) ? $row['brewerClubs'] : "",
			"entry_count" => (int) $row['entry_count']
		);
	}

	return $results;
}

function get_category_tracker_search($query, $limit = 15) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$results = array();
	$query = trim((string)$query);
	$limit = (int) $limit;
	if ($limit <= 0) $limit = 15;
	if ($limit > 50) $limit = 50;
	if (strlen($query) < 2) return $results;

	$like = "%".$query."%";

	// Grouped by (brewCategorySort, brewSubCategory) together - the actual
	// style identity - not brewCategorySort alone. See
	// eval_entrant_tracker_category_composite_id() above for why.
	$sql = "SELECT
				br.brewCategorySort AS category_sort,
				br.brewSubCategory AS sub_category,
				MAX(br.brewCategory) AS category_name,
				MAX(br.brewStyle) AS sample_style,
				COUNT(br.id) AS entry_count
			FROM ".$prefix."brewing br
			WHERE br.brewReceived = '1'
			AND br.brewCategorySort IS NOT NULL
			AND br.brewCategorySort <> ''
			AND (
				br.brewCategorySort LIKE ?
				OR br.brewCategory LIKE ?
				OR br.brewStyle LIKE ?
			)
			GROUP BY br.brewCategorySort, br.brewSubCategory
			ORDER BY CAST(br.brewCategorySort AS UNSIGNED) ASC, br.brewCategorySort ASC, br.brewSubCategory ASC
			LIMIT ".$limit;
	$rows = $db_conn->rawQuery($sql, array($like, $like, $like));

	// Totals/subcategory-counts per whole category, used below to decide
	// whether a matched category qualifies for an "All of Category N"
	// aggregate row (only categories with 2+ subcategories - a category
	// with just one subcategory already has nothing to aggregate beyond
	// the single row $rows already returns for it).
	$category_totals = array();
	$category_names = array();
	$has_any_match = FALSE;
	foreach ($rows as $row) { if ((string)$row['category_sort'] !== "") { $has_any_match = TRUE; break; } }

	if ($has_any_match) {

		$category_names = get_eval_tracker_category_names();

		$sql_totals = "SELECT br.brewCategorySort AS category_sort,
					COUNT(DISTINCT IFNULL(NULLIF(br.brewSubCategory,''), '__none__')) AS num_subcats,
					COUNT(br.id) AS total_entries
				FROM ".$prefix."brewing br
				WHERE br.brewReceived = '1'
				AND br.brewCategorySort IS NOT NULL
				AND br.brewCategorySort <> ''
				GROUP BY br.brewCategorySort";
		$rows_totals = $db_conn->rawQuery($sql_totals);
		foreach ($rows_totals as $row_totals) {
			$category_totals[(string)$row_totals['category_sort']] = array(
				"num_subcats" => (int)$row_totals['num_subcats'],
				"total_entries" => (int)$row_totals['total_entries']
			);
		}
	}

	$category_sorts_seen = array();

	foreach ($rows as $row) {

		$category_sort = (string)$row['category_sort'];

		// Emit the whole-category aggregate immediately before the first
		// subcategory match under it, so related rows stay grouped together
		// in the results list.
		if (($category_sort !== "") && (!isset($category_sorts_seen[$category_sort]))) {
			$category_sorts_seen[$category_sort] = TRUE;
			if ((isset($category_totals[$category_sort])) && ($category_totals[$category_sort]['num_subcats'] > 1)) {
				$whole_id = preg_replace("/[^A-Za-z0-9_-]/", "", $category_sort);
				if ($whole_id !== "") {
					$label = "All of Category ".$whole_id;
					if (!empty($category_names[$category_sort])) $label .= " - ".$category_names[$category_sort];
					$results[] = array(
						"id" => $whole_id,
						"name" => $label,
						"meta" => $whole_id,
						"entry_count" => $category_totals[$category_sort]['total_entries']
					);
				}
			}
		}

		$category_id = eval_entrant_tracker_category_composite_id($row['category_sort'], $row['sub_category']);
		if ($category_id === "") continue;
		$label = "Category ".$category_id;
		if (!empty($row['sample_style'])) $label = trim((string)$row['sample_style']);
		elseif (!empty($row['category_name'])) $label = trim((string)$row['category_name']);
		$results[] = array(
			"id" => $category_id,
			"name" => $label,
			"meta" => eval_entrant_tracker_display_style_number($row['category_sort'], $row['sub_category']),
			"entry_count" => (int)$row['entry_count']
		);
	}

	return $results;
}

function get_entrant_tracker_status($uids, $include_eval_places = TRUE) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$uids = eval_entrant_tracker_normalize_uids($uids);
	$data = array();
	if (empty($uids)) return $data;

	$uid_lookup = array();
	foreach ($uids as $uid) $uid_lookup[$uid] = $uid;

	$style_type_map = array();
	$rows_style_types = $db_conn->get($prefix."style_types", null, "id, styleTypeBOS, styleTypeBOSMethod, styleTypeName");
	foreach ($rows_style_types as $row_style_type) {
		$style_type_map[(int)$row_style_type['id']] = array(
			"styleTypeBOS" => $row_style_type['styleTypeBOS'],
			"styleTypeBOSMethod" => (int)$row_style_type['styleTypeBOSMethod'],
			"styleTypeName" => $row_style_type['styleTypeName']
		);
	}

	$table_assignment_map = get_eval_tracker_table_assignment_map();

	$placeholders_uid = implode(",", array_fill(0, count($uids), "?"));
	$query_entrants = "SELECT b.uid, b.brewerFirstName, b.brewerLastName, b.brewerClubs, b.brewerJudge, COALESCE(s.staff_judge, 0) AS staff_judge
			FROM ".$prefix."brewer b
			LEFT JOIN ".$prefix."staff s ON s.uid = b.uid
			WHERE b.uid IN (".$placeholders_uid.")
			ORDER BY b.brewerLastName ASC, b.brewerFirstName ASC";
	$rows_entrants = $db_conn->rawQuery($query_entrants, $uids);

	$entrant_map = array();
	foreach ($rows_entrants as $row_entrant) {
		$uid = (int)$row_entrant['uid'];
		$name = trim($row_entrant['brewerFirstName']." ".$row_entrant['brewerLastName']);
		if ($name === "") $name = "Entrant #".$uid;
		$entrant_map[$uid] = array(
			"uid" => $uid,
			"name" => $name,
			"club" => (!empty($row_entrant['brewerClubs'])) ? $row_entrant['brewerClubs'] : "",
			"is_judge" => (($row_entrant['brewerJudge'] == "Y") || ((int)$row_entrant['staff_judge'] == 1)) ? 1 : 0,
			"status" => "clear",
			"has_gold" => 0,
			"has_bos_pull" => 0,
			"has_place" => 0,
			"has_pending" => 0,
			"entry_count" => 0,
			"placed_count" => 0,
			"pending_count" => 0,
			"entries" => array()
		);
	}

	if (empty($entrant_map)) return $data;

	$query_entries = "SELECT
				br.id, br.brewBrewerID, br.brewName, br.brewJudgingNumber, br.brewCategorySort, br.brewSubCategory, br.brewStyle, br.brewStyleType,
				js.id AS score_id, js.scoreEntry AS official_score, js.scorePlace AS official_place, js.scoreType AS official_style_type, js.scoreTable,
				jt.tableNumber, jt.tableName
			FROM ".$prefix."brewing br
			LEFT JOIN ".$prefix."judging_scores js ON js.eid = br.id
			LEFT JOIN ".$prefix."judging_tables jt ON jt.id = js.scoreTable
			WHERE br.brewReceived = '1' AND br.brewBrewerID IN (".$placeholders_uid.")
			ORDER BY br.brewBrewerID ASC, br.id ASC";
	$rows_entries = $db_conn->rawQuery($query_entries, $uids);

	$rows = array();
	$entry_ids = array();
	$seen_eids = array();
	foreach ($rows_entries as $row_entry) {
		$eid = (int) $row_entry['id'];
		// Guard against duplicate score rows for the same entry.
		if (isset($seen_eids[$eid])) continue;
		$seen_eids[$eid] = TRUE;
		$rows[] = $row_entry;
		$entry_ids[] = $eid;
	}

	$eval_place_by_eid = array();
	$eval_count_by_eid = array();
	$eval_consensus_by_eid = array();
	$eval_consensus_score_by_eid = array();
	if (!empty($entry_ids)) {
		$unique_entry_ids = array_values(array_unique($entry_ids));
		$placeholders_eid = implode(",", array_fill(0, count($unique_entry_ids), "?"));
		$eval_where = eval_draft_filter_clause(TRUE);
		$query_eval_progress = "SELECT
					eid,
					COUNT(*) AS eval_count,
					MAX(CASE WHEN evalPlace IS NOT NULL AND evalPlace > 0 THEN evalPlace ELSE NULL END) AS eval_place,
					MAX(CASE WHEN evalFinalScore IS NOT NULL AND evalFinalScore > 0 THEN 1 ELSE 0 END) AS has_consensus,
					MAX(CASE WHEN evalFinalScore IS NOT NULL AND evalFinalScore > 0 THEN evalFinalScore ELSE NULL END) AS consensus_score
				FROM ".$prefix."evaluation
				WHERE eid IN (".$placeholders_eid.")".$eval_where."
				GROUP BY eid";
		$rows_eval_progress = $db_conn->rawQuery($query_eval_progress, $unique_entry_ids);
		foreach ($rows_eval_progress as $row_eval_progress) {
			$eid = (int) $row_eval_progress['eid'];
			$eval_count_by_eid[$eid] = (int) $row_eval_progress['eval_count'];
			$eval_consensus_by_eid[$eid] = ((int) $row_eval_progress['has_consensus'] == 1) ? 1 : 0;
			if (!empty($row_eval_progress['consensus_score'])) {
				$eval_consensus_score_by_eid[$eid] = (float) $row_eval_progress['consensus_score'];
			}
			if (($include_eval_places) && (!empty($row_eval_progress['eval_place']))) {
				$eval_place_by_eid[$eid] = (int) $row_eval_progress['eval_place'];
			}
		}
	}

	foreach ($rows as $row) {

		$uid = (int) $row['brewBrewerID'];
		if ((!isset($uid_lookup[$uid])) || (!isset($entrant_map[$uid]))) continue;

		$eid = (int) $row['id'];
		$official_place_num = eval_entrant_tracker_place_to_int($row['official_place']);
		$eval_place_num = (isset($eval_place_by_eid[$eid])) ? (int)$eval_place_by_eid[$eid] : 0;
		$eval_count = (isset($eval_count_by_eid[$eid])) ? (int)$eval_count_by_eid[$eid] : 0;
		$has_consensus = (isset($eval_consensus_by_eid[$eid])) ? (int)$eval_consensus_by_eid[$eid] : 0;
		$has_official_score = ((!empty($row['score_id'])) && (($row['official_score'] !== NULL) && ($row['official_score'] !== "")));
		$official_score = ($has_official_score) ? (float)$row['official_score'] : NULL;
		$consensus_score = (isset($eval_consensus_score_by_eid[$eid])) ? (float)$eval_consensus_score_by_eid[$eid] : NULL;
		$display_score = NULL;
		$score_source = "none";
		if ($official_score !== NULL) {
			$display_score = $official_score;
			$score_source = "official";
		}
		elseif ($consensus_score !== NULL) {
			$display_score = $consensus_score;
			$score_source = "eval";
		}
		$place_num = 0;
		$place_source = "none";
		if ($official_place_num > 0) {
			$place_num = $official_place_num;
			$place_source = "official";
		}
		elseif (($include_eval_places) && ($eval_place_num > 0)) {
			$place_num = $eval_place_num;
			$place_source = "eval";
		}

		$style_type = 0;
		if (!empty($row['official_style_type'])) $style_type = (int) $row['official_style_type'];
		elseif (!empty($row['brewStyleType'])) $style_type = (int) $row['brewStyleType'];

		$bos_pull = eval_entrant_tracker_is_bos_pull($place_num, $style_type, $style_type_map);

		$bos_method = 0;
		if (($style_type > 0) && (isset($style_type_map[$style_type]))) {
			$bos_method = (int) $style_type_map[$style_type]['styleTypeBOSMethod'];
			if ($bos_method <= 0) $bos_method = 1;
		}

		$table_label = "";
		if (!empty($row['tableNumber']) || !empty($row['tableName'])) {
			$table_bits = array();
			if (!empty($row['tableNumber'])) $table_bits[] = $row['tableNumber'];
			if (!empty($row['tableName'])) $table_bits[] = $row['tableName'];
			$table_label = implode(" - ", $table_bits);
		}
		// No official score yet (so no judging_scores.scoreTable to join on) -
		// fall back to the setup-time table assignment from
		// judging_tables.tableStyles, so a still-judging entry shows which
		// table it's assigned to instead of a blank Table column.
		if ($table_label === "") {
			$style_key = $row['brewCategorySort']."|".$row['brewSubCategory'];
			if (!empty($table_assignment_map[$style_key])) $table_label = implode(", ", $table_assignment_map[$style_key]);
		}

		// Progress: once officially scored, treat as complete and show whether an official place exists.
		$progress = "not_started";
		$progress_pending = 1;
		if ($has_official_score) {
			$progress = ($official_place_num > 0) ? "placed_official" : "complete_no_place";
			$progress_pending = 0;
		}
		elseif ($place_num > 0) {
			$progress = ($place_source == "official") ? "placed_official" : "placed_pending";
			$progress_pending = ($place_source == "official") ? 0 : 1;
		}
		elseif ($eval_count <= 0) {
			$progress = "not_started";
			$progress_pending = 1;
		}
		elseif (($eval_count == 1) || ($has_consensus == 0)) {
			$progress = "in_progress";
			$progress_pending = 1;
		}
		else {
			// 2+ evals with consensus, but no place and not imported yet.
			$progress = "awaiting_place";
			$progress_pending = 1;
		}

		$entry = array(
			"eid" => $eid,
			"entry_name" => (!empty($row['brewName'])) ? $row['brewName'] : "",
			"judging_number" => (!empty($row['brewJudgingNumber'])) ? $row['brewJudgingNumber'] : "",
			"style" => (!empty($row['brewStyle'])) ? $row['brewStyle'] : "",
			"category" => (!empty($row['brewCategorySort'])) ? $row['brewCategorySort'] : "",
			"subcategory" => (!empty($row['brewSubCategory'])) ? $row['brewSubCategory'] : "",
			"table_label" => $table_label,
			"place" => ($place_num > 0) ? $place_num : NULL,
			"place_source" => $place_source,
			"official_place" => ($official_place_num > 0) ? $official_place_num : NULL,
			"eval_place" => ($eval_place_num > 0) ? $eval_place_num : NULL,
			"place_display" => ($place_num > 0) ? display_place((string)$place_num, "2") : "",
			"bos_pull" => $bos_pull ? 1 : 0,
			"style_type" => $style_type,
			"bos_method" => $bos_method,
			"eval_count" => $eval_count,
			"has_consensus" => $has_consensus,
			"has_official_score" => $has_official_score ? 1 : 0,
			"consensus_score" => $consensus_score,
			"official_score" => $official_score,
			"score" => $display_score,
			"score_source" => $score_source,
			"progress" => $progress,
			"progress_pending" => $progress_pending
		);

		$entrant_map[$uid]['entries'][] = $entry;
		$entrant_map[$uid]['entry_count'] += 1;

		if ($place_num > 0) {
			$entrant_map[$uid]['has_place'] = 1;
			$entrant_map[$uid]['placed_count'] += 1;
		}
		if ($place_num == 1) $entrant_map[$uid]['has_gold'] = 1;
		if ($bos_pull) $entrant_map[$uid]['has_bos_pull'] = 1;
		if ($progress_pending) {
			$entrant_map[$uid]['has_pending'] = 1;
			$entrant_map[$uid]['pending_count'] += 1;
		}
	}

	foreach ($uids as $uid) {
		if (!isset($entrant_map[$uid])) continue;
		if ($entrant_map[$uid]['has_gold']) $entrant_map[$uid]['status'] = "gold";
		elseif ($entrant_map[$uid]['has_bos_pull']) $entrant_map[$uid]['status'] = "bos_pull";
		elseif ($entrant_map[$uid]['has_pending']) $entrant_map[$uid]['status'] = "pending";
		elseif ($entrant_map[$uid]['has_place']) $entrant_map[$uid]['status'] = "has_place";
		else $entrant_map[$uid]['status'] = "clear";
		$data[] = $entrant_map[$uid];
	}

	return $data;
}

function get_category_tracker_status($categories, $include_eval_places = TRUE) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$categories = eval_entrant_tracker_normalize_category_ids($categories);
	$data = array();
	if (empty($categories)) return $data;

	$category_lookup = array();
	foreach ($categories as $category) $category_lookup[$category] = $category;

	$style_type_map = array();
	$rows_style_types = $db_conn->get($prefix."style_types", null, "id, styleTypeBOS, styleTypeBOSMethod, styleTypeName");
	foreach ($rows_style_types as $row_style_type) {
		$style_type_map[(int)$row_style_type['id']] = array(
			"styleTypeBOS" => $row_style_type['styleTypeBOS'],
			"styleTypeBOSMethod" => (int)$row_style_type['styleTypeBOSMethod'],
			"styleTypeName" => $row_style_type['styleTypeName']
		);
	}

	$table_assignment_map = get_eval_tracker_table_assignment_map();

	// Whole-category ids ("26", no "_" suffix) mean "every subcategory under
	// this category" - the "All of Category N" aggregate offered alongside
	// specific-subcategory tracking (e.g. "26_A"). See
	// get_category_tracker_search() for where these ids are offered, and
	// eval_entrant_tracker_category_composite_id()'s comment above for why
	// a specific-subcategory id still needs the composite, not
	// brewCategorySort alone.
	$whole_category_ids = array();
	$composite_category_ids = array();
	foreach ($categories as $category) {
		if (strpos($category, "_") !== FALSE) $composite_category_ids[] = $category;
		else $whole_category_ids[] = $category;
	}

	$category_names = (!empty($whole_category_ids)) ? get_eval_tracker_category_names() : array();

	$category_map = array();
	foreach ($categories as $category) {
		$name = "Category ".$category;
		// A single-subcategory category's only valid id IS its bare
		// brewCategorySort (no aggregate is ever offered for it - see
		// get_category_tracker_search()), so this label is provisional:
		// the per-row loop below overwrites it with the real style name
		// the first time a matching row is found, exactly like the
		// specific-subcategory case. It only survives as-is for a genuine
		// multi-subcategory aggregate, where it's the stable, correct name.
		if ((strpos($category, "_") === FALSE) && (!empty($category_names[$category]))) {
			$name = "All of Category ".$category." - ".$category_names[$category];
		}
		$category_map[$category] = array(
			"uid" => $category,
			"name" => $name,
			"club" => "",
			"is_judge" => 0,
			"status" => "clear",
			"has_gold" => 0,
			"has_bos_pull" => 0,
			"has_place" => 0,
			"has_pending" => 0,
			"entry_count" => 0,
			"placed_count" => 0,
			"pending_count" => 0,
			"entries" => array()
		);
	}

	$where_parts = array();
	$params_cat = array();

	if (!empty($composite_category_ids)) {
		$placeholders_composite = implode(",", array_fill(0, count($composite_category_ids), "?"));
		$where_parts[] = "CONCAT(br.brewCategorySort, IF(br.brewSubCategory IS NOT NULL AND br.brewSubCategory <> '', CONCAT('_', br.brewSubCategory), '')) IN (".$placeholders_composite.")";
		foreach ($composite_category_ids as $cid) $params_cat[] = $cid;
	}

	if (!empty($whole_category_ids)) {
		$placeholders_whole = implode(",", array_fill(0, count($whole_category_ids), "?"));
		$where_parts[] = "br.brewCategorySort IN (".$placeholders_whole.")";
		foreach ($whole_category_ids as $wid) $params_cat[] = $wid;
	}

	if (empty($where_parts)) return $data;

	$query_entries = "SELECT
				br.id, br.brewBrewerID, br.brewName, br.brewJudgingNumber, br.brewCategorySort, br.brewCategory, br.brewSubCategory, br.brewStyle, br.brewStyleType,
				js.id AS score_id, js.scoreEntry AS official_score, js.scorePlace AS official_place, js.scoreType AS official_style_type, js.scoreTable,
				jt.tableNumber, jt.tableName,
				b.brewerFirstName, b.brewerLastName
			FROM ".$prefix."brewing br
			LEFT JOIN ".$prefix."judging_scores js ON js.eid = br.id
			LEFT JOIN ".$prefix."judging_tables jt ON jt.id = js.scoreTable
			LEFT JOIN ".$prefix."brewer b ON b.uid = br.brewBrewerID
			WHERE br.brewReceived = '1' AND (".implode(" OR ", $where_parts).")
			ORDER BY CAST(br.brewCategorySort AS UNSIGNED) ASC, br.brewCategorySort ASC, br.brewSubCategory ASC, br.id ASC";
	$rows_entries = $db_conn->rawQuery($query_entries, $params_cat);

	$rows = array();
	$entry_ids = array();
	$seen_eids = array();
	foreach ($rows_entries as $row_entry) {
		$eid = (int) $row_entry['id'];
		if (isset($seen_eids[$eid])) continue;
		$seen_eids[$eid] = TRUE;
		$rows[] = $row_entry;
		$entry_ids[] = $eid;
	}

	$eval_place_by_eid = array();
	$eval_count_by_eid = array();
	$eval_consensus_by_eid = array();
	$eval_consensus_score_by_eid = array();
	if (!empty($entry_ids)) {
		$unique_entry_ids = array_values(array_unique($entry_ids));
		$placeholders_eid = implode(",", array_fill(0, count($unique_entry_ids), "?"));
		$eval_where = eval_draft_filter_clause(TRUE);
		$query_eval_progress = "SELECT
					eid,
					COUNT(*) AS eval_count,
					MAX(CASE WHEN evalPlace IS NOT NULL AND evalPlace > 0 THEN evalPlace ELSE NULL END) AS eval_place,
					MAX(CASE WHEN evalFinalScore IS NOT NULL AND evalFinalScore > 0 THEN 1 ELSE 0 END) AS has_consensus,
					MAX(CASE WHEN evalFinalScore IS NOT NULL AND evalFinalScore > 0 THEN evalFinalScore ELSE NULL END) AS consensus_score
				FROM ".$prefix."evaluation
				WHERE eid IN (".$placeholders_eid.")".$eval_where."
				GROUP BY eid";
		$rows_eval_progress = $db_conn->rawQuery($query_eval_progress, $unique_entry_ids);
		foreach ($rows_eval_progress as $row_eval_progress) {
			$eid = (int) $row_eval_progress['eid'];
			$eval_count_by_eid[$eid] = (int) $row_eval_progress['eval_count'];
			$eval_consensus_by_eid[$eid] = ((int) $row_eval_progress['has_consensus'] == 1) ? 1 : 0;
			if (!empty($row_eval_progress['consensus_score'])) {
				$eval_consensus_score_by_eid[$eid] = (float) $row_eval_progress['consensus_score'];
			}
			if (($include_eval_places) && (!empty($row_eval_progress['eval_place']))) {
				$eval_place_by_eid[$eid] = (int) $row_eval_progress['eval_place'];
			}
		}
	}

	foreach ($rows as $row) {

		// A row can belong to BOTH a specific-subcategory entity and a
		// whole-category aggregate at once, when the user is tracking both
		// side by side (e.g. "26_A" and "26") - attribute it to every
		// entity it matches, not just one.
		$composite_id = eval_entrant_tracker_category_composite_id($row['brewCategorySort'], $row['brewSubCategory']);
		$whole_id = preg_replace("/[^A-Za-z0-9_-]/", "", (string)$row['brewCategorySort']);

		$target_ids = array();
		if (($composite_id !== "") && (isset($category_lookup[$composite_id])) && (isset($category_map[$composite_id]))) {
			$target_ids[] = $composite_id;
		}
		if (($whole_id !== "") && ($whole_id !== $composite_id) && (isset($category_lookup[$whole_id])) && (isset($category_map[$whole_id]))) {
			$target_ids[] = $whole_id;
		}
		if (empty($target_ids)) continue;

		$eid = (int) $row['id'];
		$official_place_num = eval_entrant_tracker_place_to_int($row['official_place']);
		$eval_place_num = (isset($eval_place_by_eid[$eid])) ? (int)$eval_place_by_eid[$eid] : 0;
		$eval_count = (isset($eval_count_by_eid[$eid])) ? (int)$eval_count_by_eid[$eid] : 0;
		$has_consensus = (isset($eval_consensus_by_eid[$eid])) ? (int)$eval_consensus_by_eid[$eid] : 0;
		$has_official_score = ((!empty($row['score_id'])) && (($row['official_score'] !== NULL) && ($row['official_score'] !== "")));
		$official_score = ($has_official_score) ? (float)$row['official_score'] : NULL;
		$consensus_score = (isset($eval_consensus_score_by_eid[$eid])) ? (float)$eval_consensus_score_by_eid[$eid] : NULL;
		$display_score = NULL;
		$score_source = "none";
		if ($official_score !== NULL) {
			$display_score = $official_score;
			$score_source = "official";
		}
		elseif ($consensus_score !== NULL) {
			$display_score = $consensus_score;
			$score_source = "eval";
		}
		$place_num = 0;
		$place_source = "none";
		if ($official_place_num > 0) {
			$place_num = $official_place_num;
			$place_source = "official";
		}
		elseif (($include_eval_places) && ($eval_place_num > 0)) {
			$place_num = $eval_place_num;
			$place_source = "eval";
		}

		$style_type = 0;
		if (!empty($row['official_style_type'])) $style_type = (int) $row['official_style_type'];
		elseif (!empty($row['brewStyleType'])) $style_type = (int) $row['brewStyleType'];

		$bos_pull = eval_entrant_tracker_is_bos_pull($place_num, $style_type, $style_type_map);

		$bos_method = 0;
		if (($style_type > 0) && (isset($style_type_map[$style_type]))) {
			$bos_method = (int) $style_type_map[$style_type]['styleTypeBOSMethod'];
			if ($bos_method <= 0) $bos_method = 1;
		}

		$table_label = "";
		if (!empty($row['tableNumber']) || !empty($row['tableName'])) {
			$table_bits = array();
			if (!empty($row['tableNumber'])) $table_bits[] = $row['tableNumber'];
			if (!empty($row['tableName'])) $table_bits[] = $row['tableName'];
			$table_label = implode(" - ", $table_bits);
		}
		// No official score yet (so no judging_scores.scoreTable to join on) -
		// fall back to the setup-time table assignment from
		// judging_tables.tableStyles, so a still-judging entry shows which
		// table it's assigned to instead of a blank Table column.
		if ($table_label === "") {
			$style_key = $row['brewCategorySort']."|".$row['brewSubCategory'];
			if (!empty($table_assignment_map[$style_key])) $table_label = implode(", ", $table_assignment_map[$style_key]);
		}

		$progress = "not_started";
		$progress_pending = 1;
		if ($has_official_score) {
			$progress = ($official_place_num > 0) ? "placed_official" : "complete_no_place";
			$progress_pending = 0;
		}
		elseif ($place_num > 0) {
			$progress = ($place_source == "official") ? "placed_official" : "placed_pending";
			$progress_pending = ($place_source == "official") ? 0 : 1;
		}
		elseif ($eval_count <= 0) {
			$progress = "not_started";
			$progress_pending = 1;
		}
		elseif (($eval_count == 1) || ($has_consensus == 0)) {
			$progress = "in_progress";
			$progress_pending = 1;
		}
		else {
			$progress = "awaiting_place";
			$progress_pending = 1;
		}

		$entrant_name = trim((string)$row['brewerFirstName']." ".(string)$row['brewerLastName']);
		if ($entrant_name === "") $entrant_name = "Entrant #".(int)$row['brewBrewerID'];

		$entry = array(
			"eid" => $eid,
			"entry_name" => (!empty($row['brewName'])) ? $row['brewName'] : "",
			"entrant_name" => $entrant_name,
			"judging_number" => (!empty($row['brewJudgingNumber'])) ? $row['brewJudgingNumber'] : "",
			"style" => (!empty($row['brewStyle'])) ? $row['brewStyle'] : "",
			"category" => (!empty($row['brewCategorySort'])) ? $row['brewCategorySort'] : "",
			"subcategory" => (!empty($row['brewSubCategory'])) ? $row['brewSubCategory'] : "",
			"table_label" => $table_label,
			"place" => ($place_num > 0) ? $place_num : NULL,
			"place_source" => $place_source,
			"official_place" => ($official_place_num > 0) ? $official_place_num : NULL,
			"eval_place" => ($eval_place_num > 0) ? $eval_place_num : NULL,
			"place_display" => ($place_num > 0) ? display_place((string)$place_num, "2") : "",
			"bos_pull" => $bos_pull ? 1 : 0,
			"style_type" => $style_type,
			"bos_method" => $bos_method,
			"eval_count" => $eval_count,
			"has_consensus" => $has_consensus,
			"has_official_score" => $has_official_score ? 1 : 0,
			"consensus_score" => $consensus_score,
			"official_score" => $official_score,
			"score" => $display_score,
			"score_source" => $score_source,
			"progress" => $progress,
			"progress_pending" => $progress_pending
		);

		foreach ($target_ids as $category_id) {

			// Only the specific-subcategory entity's label tracks this
			// row's own style name - a whole-category aggregate's name
			// stays the stable "All of Category N - <name>" set above,
			// never overwritten per-row (that per-row overwrite on
			// brewCategorySort alone is exactly the bug the composite-id
			// scheme was introduced to fix).
			if ($category_id === $composite_id) {
				if (!empty($row['brewStyle'])) $category_map[$category_id]['name'] = trim((string)$row['brewStyle']);
				elseif (!empty($row['brewCategory'])) $category_map[$category_id]['name'] = trim((string)$row['brewCategory']);
			}

			$category_map[$category_id]['entries'][] = $entry;
			$category_map[$category_id]['entry_count'] += 1;

			if ($place_num > 0) {
				$category_map[$category_id]['has_place'] = 1;
				$category_map[$category_id]['placed_count'] += 1;
			}
			if ($place_num == 1) $category_map[$category_id]['has_gold'] = 1;
			if ($bos_pull) $category_map[$category_id]['has_bos_pull'] = 1;
			if ($progress_pending) {
				$category_map[$category_id]['has_pending'] = 1;
				$category_map[$category_id]['pending_count'] += 1;
			}
		}
	}

	foreach ($categories as $category) {
		if (!isset($category_map[$category])) continue;
		if ($category_map[$category]['has_gold']) $category_map[$category]['status'] = "gold";
		elseif ($category_map[$category]['has_bos_pull']) $category_map[$category]['status'] = "bos_pull";
		elseif ($category_map[$category]['has_pending']) $category_map[$category]['status'] = "pending";
		elseif ($category_map[$category]['has_place']) $category_map[$category]['status'] = "has_place";
		else $category_map[$category]['status'] = "clear";
		$data[] = $category_map[$category];
	}

	return $data;
}
