<?php
/*
 * Module:      process_judging_tables.inc.php
 * Description: This module does all the heavy lifting for adding/editing info in the "judging_tables" table
 *              Adds/moves/deletes corresponding entries to the judging_flights table
 */

/*
if (HOSTED) $styles_db_table = "bcoem_shared_styles";
else
*/
$styles_db_table = $prefix."styles";

if ((isset($_SERVER['HTTP_REFERER'])) && ((isset($_SESSION['loginUsername'])) && ($_SESSION['userLevel'] <= 1))) {

	$errors = FALSE;
	$error_output = array();
	$_SESSION['error_output'] = "";

	if ($_SESSION['jPrefsTablePlanning'] == 1) $flightPlanning = 1; 
	else $flightPlanning = 0;

	include (INCLUDES.'process/process_judging_flight_check.inc.php');

	// Instantiate HTMLPurifier
	require (CLASSES.'htmlpurifier/HTMLPurifier.standalone.php');
	$config_html_purifier = HTMLPurifier_Config::createDefault();
	$purifier = new HTMLPurifier($config_html_purifier);

	if ($_POST['tableStyles'] != "") $tableStyles = implode(",",$_POST['tableStyles']);
	else $tableStyles = $_POST['tableStyles'];
	$tableStyles = sterilize($tableStyles);

	/**
	 * Defense-in-depth against GitHub issue #1637: judging_tables.admin.php only disables an
	 * already-claimed style's checkbox at render time - a stale page, two admins editing
	 * concurrently, or a direct POST can still submit a style another table already owns.
	 * A style claimed by two tables lets the same entry appear on both tables' "Add/Edit
	 * Scores" forms (admin_judging_scores.db.php matches entries purely by current style, not
	 * by any table assignment), and whichever table's scores get saved/resaved last silently
	 * overwrites judging_scores.scoreTable for that entry - even if it was correctly judged at
	 * a different table. Strip any posted style already claimed by another table before saving.
	 */
	$tableStyles_posted_array = array_filter(explode(",", (string) $tableStyles), function($v) { return $v !== ""; });
	$tableStyles_conflicts = array();

	if (!empty($tableStyles_posted_array)) {

		$rows_other_table_styles = $db_conn->get($prefix."judging_tables", null, "id,tableStyles");

		foreach ($rows_other_table_styles as $row_other_table_styles) {

			if (($action == "edit") && ($row_other_table_styles['id'] == $id)) continue;

			$other_table_styles_array = array_filter(explode(",", (string) $row_other_table_styles['tableStyles']), function($v) { return $v !== ""; });

			foreach (array_intersect($tableStyles_posted_array, $other_table_styles_array) as $conflicting_style_id) {
				$tableStyles_conflicts[$conflicting_style_id] = TRUE;
			}

		}

	}

	if (!empty($tableStyles_conflicts)) {
		$tableStyles_posted_array = array_diff($tableStyles_posted_array, array_keys($tableStyles_conflicts));
		$tableStyles = implode(",", $tableStyles_posted_array);
		$error_output[] = "One or more selected styles are already assigned to another table and were not saved to this table. Remove the style from the other table first if you want to move it here.";
		$errors = TRUE;
	}

	$tableName = "";
	if (isset($_POST['tableName'])) {
		$tableName = trim(strip_tags($_POST['tableName']));
	}

	$tableNumber = sterilize($_POST['tableNumber']);
	$tableLocation = sterilize($_POST['tableLocation']);
	// The Total Entry Limit field only exists in the form when Tables Planning
	// Mode + per-table limits are both on (add form), or is rendered disabled
	// outside planning mode (edit form) - a disabled/absent field is never
	// submitted, so it's not always present in $_POST.
	$tableEntryLimit = isset($_POST['tableEntryLimit']) ? sterilize($_POST['tableEntryLimit']) : "";

	if ($action == "add") {

		$update_table = $prefix."judging_tables";
		$data = array(
			'tableName' => blank_to_null($tableName),
			'tableStyles' => blank_to_null($tableStyles),
			'tableNumber' => blank_to_null($tableNumber),
			'tableLocation' => blank_to_null($tableLocation),
			'tableEntryLimit' => blank_to_null($tableEntryLimit)
		);

		$result = $db_conn->insert ($update_table, $data);
		if (!$result) {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		$db_conn->orderBy("id", "DESC");
		$row_table = $db_conn->getOne($judging_tables_db_table, "id,tableLocation,tableEntryLimit");

		$db_conn->where('id', $row_table['tableLocation']);
		$row_table_rounds = $db_conn->getOne($judging_locations_db_table, "judgingRounds");
		/**
		 * GitHub issue #1751: a location with any round count other than exactly 1 (0, NULL,
		 * or more than 1) left $rounds as "" here, which this table's freshly-inserted
		 * judging_flights rows then took as their flightRound - MySQL silently coerces that
		 * blank string to 0 in the int column. 0 is not NULL, so it doesn't trip the
		 * round-lookup bug fixed in process_judging_flights.inc.php, but it still fails the
		 * "> 0" check in process_judging_assignments.inc.php, so no judge/steward assignment
		 * (new or role update) can ever be saved at that table until someone notices and
		 * assigns it a real round. Default to round 1 regardless of the location's round
		 * count - an admin can always move the table to a different round afterward via
		 * "Assign Tables to Rounds", but starting at an invalid 0 silently breaks assignment
		 * saving with no error shown.
		 */
		$rounds = "1";

		$a = explode(",",$tableStyles);

		if ((!empty($tableEntryLimit)) && (!empty($tableStyles))) {

			// Call established function to get total entry count of the 
			// table's defined styles.
			$total_table_entries = get_table_info(1,"count_total",$id,"current","default",$base_url);

			// If the total entries for that table are at or beyond limit,
			// designate each style at the table as "at limit" (true) in the styles
			// DB table.
			if ($total_table_entries >= $tableEntryLimit) {

				foreach (array_unique($a) as $value) {

					$update_table = $prefix."styles";
					$data = array(
						'brewStyleAtLimit' => 1
					);
					$db_conn->where ('id', $value);
					$result = $db_conn->update ($update_table, $data);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

				} // end foreach
			
			} // end if ($row_table_entry_limits['tableEntryLimit'] >= $total_table_entries)

			// If the total entries for that table is BELOW the limit,
			// designate each style at the table as "available" (false) 
			// in the styles DB table.
			if ($total_table_entries < $tableEntryLimit) {

				foreach (array_unique($a) as $value) {

					$update_table = $prefix."styles";
					$data = array(
						'brewStyleAtLimit' => 0
					);
					$db_conn->where ('id', $value);
					$result = $db_conn->update ($update_table, $data);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

				} // end foreach
			
			} // end if ($row_table_entry_limits['tableEntryLimit'] < $total_table_entries)

		} // end if (!empty($tableEntryLimit))

		foreach (array_unique($a) as $value) {

			// tableStyles always stores a styles-table id, regardless of the active
			// style set's style_set_no_numbering flag - that flag only suppresses the
			// "#" display column in admin/judging_tables.admin.php; the checkbox value
			// itself is always $row_styles['id']. Treating $value as a bare
			// brewSubCategory for no-numbering sets (as this used to) matched entries
			// by coincidental numeric overlap between a styles.id and an unrelated
			// style's brewSubCategory - e.g. under "BA", style id 145 ("Juicy or Hazy
			// Pale Ale") silently stole every entry whose real style's brewSubCategory
			// happened to also be "145" (here, id 288's "American-Style India Pale
			// Ale"), leaving id 288's own table with zero matched entries.
			$db_conn->where('id', $value);
			$row_styles = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum");

			if ($_SESSION['jPrefsTablePlanning'] == 1) {
				$db_conn->where('brewCategorySort', $row_styles['brewStyleGroup']);
				$db_conn->where('brewSubCategory', $row_styles['brewStyleNum']);
			}

			else {
				$db_conn->where('brewCategorySort', $row_styles['brewStyleGroup']);
				$db_conn->where('brewSubCategory', $row_styles['brewStyleNum']);
				$db_conn->where('brewReceived', '1');
			}

			$rows_entries = $db_conn->get($brewing_db_table, null, "id");

			foreach ($rows_entries as $row_entries) {

				$update_table = $prefix."judging_scores";
				$data = array('scoreTable' => $row_table['id']);
				$db_conn->where ('eid', $row_entries['id']);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

				// Keep any existing evaluation submissions' table association in
				// sync too - otherwise evalTable stays pinned to whatever table
				// the entry was at when a judge submitted, and the entry silently
				// drops out of its new table's "scored entries" count.
				$update_table = $prefix."evaluation";
				$data = array('evalTable' => $row_table['id']);
				$db_conn->where ('eid', $row_entries['id']);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

				// Check if entry is already in the judging_flights table
				$db_conn->where('flightEntryID', $row_entries['id']);
				$row_empty_count = $db_conn->getOne($judging_flights_db_table);
				$totalRows_empty_count = $db_conn->count;

				// if so, update the record with the new judging_table id
				if ($totalRows_empty_count > 0) {

					$update_table = $prefix."judging_flights";
					$data = array('flightTable' => $row_table['id']);
					$db_conn->where ('flightEntryID', $row_entries['id']);
					$result = $db_conn->update ($update_table, $data);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

				}

				// if not, add a new record to the judging_flights table
				else {

					$update_table = $prefix."judging_flights";
					$data = array(
						'flightTable' => $row_table['id'],
						'flightNumber' => 1,
						'flightEntryID' => $row_entries['id'],
						'flightRound' => $rounds
					);
					$result = $db_conn->insert ($update_table, $data);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

				} // end else

			}

			// Finally change the flightPlanning status for all records
			$update_table = $prefix."judging_flights";
			$data = array('flightPlanning' => blank_to_null($flightPlanning));
			$result = $db_conn->update ($update_table, $data);
			if (!$result) {
				$error_output[] = $db_conn->getLastError();
				$errors = TRUE;
			}

		}

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		// return-to-add-table is a checkbox - it's simply absent from $_POST
		// when unchecked, not "0", so presence (isset) is the right check.
		if (empty($_POST['tableStyles'])) $insertGoTo = $insertGoTo;
		elseif ((isset($_POST['return-to-add-table'])) && (!empty($_POST['tableStyles']))) $insertGoTo = $base_url."index.php?section=admin&go=judging_tables&action=add&msg=1";
		elseif ((!isset($_POST['return-to-add-table'])) && (!empty($_POST['tableStyles']))) $insertGoTo = $base_url."index.php?section=admin&go=judging_tables&msg=1";
		else $insertGoTo = $_POST['relocate']."&msg=13";
		if ($errors) $insertGoTo = $_POST['relocate']."&msg=3";

		// Carry the session-scoped table view (if any) back through, so adding a table from
		// within a scoped view lands back in that same view instead of the unfiltered list.
		if ((isset($view)) && ($view != "default")) $insertGoTo .= "&view=".$view;

		$insertGoTo = prep_redirect_link($insertGoTo);
		$redirect_go_to = sprintf("Location: %s", $insertGoTo);

	} // end if ($action == "add")

	if ($action == "edit") {

		// Check to see if table styles are different.
		$db_conn->where('id', $id);
		$row_table = $db_conn->getOne($judging_tables_db_table, "id,tableStyles,tableLocation");

		$a = explode(",",$tableStyles);

		// If so...
		if ($tableStyles != $row_table['tableStyles']) {

			// Only touch entries for styles that were actually added or
			// removed from this table. This used to delete every score and
			// flight assignment for the WHOLE table the moment any single
			// style changed - even just adding one more style - then
			// rebuilt everything from scratch with flightNumber hardcoded
			// to 1, silently discarding any flight distribution already
			// done for styles that hadn't changed at all.
			$old_styles = array_filter(explode(",", (string) ($row_table['tableStyles'] ?? "")), function($v) { return $v !== ""; });
			$new_styles = array_unique(array_filter($a, function($v) { return $v !== ""; }));

			$removed_styles = array_diff($old_styles, $new_styles);
			$added_styles = array_diff($new_styles, $old_styles);

			// Styles no longer on this table: their entries no longer belong
			// here, so clear their score/flight assignment to it outright.
			foreach ($removed_styles as $value) {

				// $value is always a styles-table id - see the matching comment in the
				// "add" action above for why the old no-numbering special case was wrong.
				$db_conn->where('id', $value);
				$row_styles = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum");

				$db_conn->where('brewCategorySort', $row_styles['brewStyleGroup']);
				$db_conn->where('brewSubCategory', $row_styles['brewStyleNum']);

				if ($_SESSION['jPrefsTablePlanning'] != 1) $db_conn->where('brewReceived', '1');
				$rows_entries = $db_conn->get($brewing_db_table, null, "id");

				foreach ($rows_entries as $row_entries) {

					$update_table = $prefix."judging_scores";
					$db_conn->where ('eid', $row_entries['id']);
					$db_conn->where ('scoreTable', $id);
					$result = $db_conn->delete ($update_table);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

					$update_table = $prefix."judging_flights";
					$db_conn->where ('flightEntryID', $row_entries['id']);
					$db_conn->where ('flightTable', $id);
					$result = $db_conn->delete ($update_table);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

				}

			}

			// Add back in
			$db_conn->where('id', $id);
			$row_table = $db_conn->getOne($judging_tables_db_table, "id,tableLocation");

			$db_conn->where('id', $row_table['tableLocation']);
			$row_table_rounds = $db_conn->getOne($judging_locations_db_table, "judgingRounds");
			// See GitHub issue #1751 / the matching comment in the "add" action above -
			// default to round 1 rather than leaving a blank round (which becomes an
			// invalid 0, silently breaking assignment saving) for any location whose
			// round count isn't exactly 1.
			$rounds = "1";

			// Newly added entries go into a fresh flight after any that
			// already exist for this table, rather than always flight 1 -
			// flight 1 may already be a deliberately organized judging
			// group, and dumping newly added styles' entries into it would
			// disrupt that. All styles added in this same edit share one
			// new flight together, so a further manual split stays a
			// separate, deliberate step rather than something assumed here.
			$db_conn->where('flightTable', $id);
			$db_conn->orderBy('flightNumber', 'DESC');
			$row_last_flight = $db_conn->getOne($judging_flights_db_table, "flightNumber");
			$next_flight_number = (!empty($row_last_flight['flightNumber'])) ? ((int) $row_last_flight['flightNumber'] + 1) : 1;

			// Styles newly added to this table: assign their entries to it.
			// Styles that were already on the table are untouched entirely -
			// their existing flight/score assignments stay exactly as-is.
			foreach ($added_styles as $value) {

				// $value is always a styles-table id - see the matching comment in the
				// "add" action above for why the old no-numbering special case was wrong.
				$db_conn->where('id', $value);
				$row_styles = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum");

				$db_conn->where('brewCategorySort', $row_styles['brewStyleGroup']);
				$db_conn->where('brewSubCategory', $row_styles['brewStyleNum']);

				if ($_SESSION['jPrefsTablePlanning'] != 1) $db_conn->where('brewReceived', '1');
				$rows_entries = $db_conn->get($brewing_db_table, null, "id");

				foreach ($rows_entries as $row_entries) {

					$update_table = $prefix."judging_scores";
					$data = array('scoreTable' => $row_table['id']);
					$db_conn->where ('eid', $row_entries['id']);
					$result = $db_conn->update ($update_table, $data);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

					// Keep any existing evaluation submissions' table association in
					// sync too - otherwise evalTable stays pinned to whatever table
					// the entry was at when a judge submitted, and the entry silently
					// drops out of its new table's "scored entries" count.
					$update_table = $prefix."evaluation";
					$data = array('evalTable' => $row_table['id']);
					$db_conn->where ('eid', $row_entries['id']);
					$result = $db_conn->update ($update_table, $data);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

					// Check if entry is already in the judging_flights table
					$db_conn->where('flightEntryID', $row_entries['id']);
					$row_empty_count = $db_conn->getOne($judging_flights_db_table, "id");
					$totalRows_empty_count = $db_conn->count;

					// if so, update the record with the new judging_table id
					if ($totalRows_empty_count > 0) {

						$update_table = $prefix."judging_flights";
						$data = array('flightTable' => $id);
						$db_conn->where ('flightEntryID', $row_entries['id']);
						$result = $db_conn->update ($update_table, $data);
						if (!$result) {
							$error_output[] = $db_conn->getLastError();
							$errors = TRUE;
						}

					}

					// if not, add a new record to the judging_flights table
					else {

						$update_table = $prefix."judging_flights";
						$data = array(
							'flightTable' => $id,
							'flightNumber' => $next_flight_number,
							'flightEntryID' => $row_entries['id'],
							'flightRound' => blank_to_null($rounds)
						);
						$result = $db_conn->insert ($update_table, $data);
						if (!$result) {
							$error_output[] = $db_conn->getLastError();
							$errors = TRUE;
						}

					}

				}

			}

			// Finally change the flightPlanning status for all records
			$update_table = $prefix."judging_flights";
			$data = array('flightPlanning' => blank_to_null($flightPlanning));
			$result = $db_conn->update ($update_table, $data);
			if (!$result) {
				$error_output[] = $db_conn->getLastError();
				$errors = TRUE;
			}

		} // End if ($tableStyles != $row_table['tableStyles'])

		$update_table = $prefix."judging_tables";
		$data = array(
			'tableName' => blank_to_null($tableName),
			'tableStyles' => blank_to_null($tableStyles),
			'tableNumber' => blank_to_null($tableNumber),
			'tableLocation' => blank_to_null($tableLocation),
			'tableEntryLimit' => blank_to_null($tableEntryLimit)
		);
		$db_conn->where ('id', $id);
		$result = $db_conn->update ($update_table, $data);
		if (!$result) {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		/**
		 * GitHub issue #1754: assignLocation on judging_assignments is a snapshot of
		 * this table's location taken when each assignment was made, not a live
		 * reference - so moving a table to a different location left every judge/
		 * steward already assigned to it stuck with a stale assignLocation, which
		 * unassign() (lib/admin.lib.php) depended on to find the right row to delete.
		 * That's fixed separately (unassign() now matches by assignTable instead),
		 * but assignLocation is also read elsewhere (unavailable()'s cross-table
		 * conflict check, in particular) where the stale value would still cause
		 * incorrect results. Keep it in sync with the table's current location
		 * whenever that location actually changes.
		 */
		if (((string) $row_table['tableLocation']) !== ((string) $tableLocation)) {
			$update_table = $prefix."judging_assignments";
			$data = array('assignLocation' => blank_to_null($tableLocation));
			$db_conn->where ('assignTable', $id);
			$result = $db_conn->update ($update_table, $data);
			if (!$result) {
				$error_output[] = $db_conn->getLastError();
				$errors = TRUE;
			}
		}

		if ((!empty($tableEntryLimit)) && (!empty($tableStyles))) {

			// Call established function to get total entry count of the 
			// table's defined styles.
			$total_table_entries = get_table_info(1,"count_total",$id,"current","default",$base_url);

			// If the total entries for that table are at or beyond limit,
			// designate each style at the table as "at limit" (true) in the styles
			// DB table.
			if ($total_table_entries >= $tableEntryLimit) {

				foreach (array_unique($a) as $value) {

					$update_table = $prefix."styles";
					$data = array(
						'brewStyleAtLimit' => 1
					);
					$db_conn->where ('id', $value);
					$result = $db_conn->update ($update_table, $data);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

				} // end foreach
			
			} // end if ($row_table_entry_limits['tableEntryLimit'] >= $total_table_entries)

			// If the total entries for that table is BELOW the limit,
			// designate each style at the table as "available" (false) 
			// in the styles DB table.
			if ($total_table_entries < $tableEntryLimit) {

				foreach (array_unique($a) as $value) {

					$update_table = $prefix."styles";
					$data = array(
						'brewStyleAtLimit' => 0
					);
					$db_conn->where ('id', $value);
					$result = $db_conn->update ($update_table, $data);
					if (!$result) {
						$error_output[] = $db_conn->getLastError();
						$errors = TRUE;
					}

				} // end foreach
			
			} // end if ($row_table_entry_limits['tableEntryLimit'] < $total_table_entries)

		} // end if (!empty($tableEntryLimit))

		// Check rows for "blank" flightTables in the judging_flights table
		$db_conn->where('flightTable', '');
		$db_conn->orWhere('flightTable', NULL, 'IS');
		$rows_empty_count = $db_conn->get($judging_flights_db_table, null, "flightEntryID");
		$totalRows_empty_count = $db_conn->count;

		// If so, match up the flightEntryID with the id in the brewing table,
		// Determine its style, and assign the row to the proper table

		if ($totalRows_empty_count > 0) {

			foreach ($rows_empty_count as $row_empty_count) { $z[] = $row_empty_count['flightEntryID']; }

			foreach ($z as $id) {

				$db_conn->where('id', $id);
				$row_entry = $db_conn->getOne($brewing_db_table, "brewCategorySort,brewSubCategory");

				// tableStyles always stores styles-table ids (see the matching comment
				// earlier in this file), so $style_id must always be resolved the same
				// way here too - using the entry's bare brewSubCategory for a
				// no-numbering style set (as this used to) checked it against
				// tableStyles via in_array() below, which matched by sheer numeric
				// coincidence against an unrelated style's id rather than this entry's
				// actual style.
				if ($_SESSION['prefsStyleSet'] == "BJCP2025") {
				    $first_character = mb_substr($row_entry['brewCategorySort'], 0, 1);
				    if ($first_character == "C") $chosen_style_set = "BJCP2025";
				    else $chosen_style_set = "BJCP2021";
				}

				elseif ($_SESSION['prefsStyleSet'] == "BJCP2026") {
				    $first_character = mb_substr($row_entry['brewCategorySort'], 0, 1);
				    if ($first_character == "M") $chosen_style_set = "BJCP2026";
				    elseif ($first_character == "C") $chosen_style_set = "BJCP2025";
				    else $chosen_style_set = "BJCP2021";
				}

				else $chosen_style_set = $_SESSION['prefsStyleSet'];

				// AABC2025 is itself a cascade: cider styles are tagged AABC2025, everything
				// else is still tagged AABC2022 (see constants.inc.php's own AABC2025 cascade
				// condition). Cider's numbering was fully reused/renumbered for 2025 (the same
				// group/num that held an old AABC2022 cider style can hold a different AABC2025
				// one), so a plain version OR can match the wrong, superseded row - disambiguate
				// by brewStyleType via style_set_cascade_where(), same as its own condition.
				if ($_SESSION['prefsStyleSet'] == "AABC2025") {
					list($cascade_where, $cascade_params) = style_set_cascade_where("AABC2025");
					$query_style = "SELECT id FROM ".$styles_db_table." WHERE (".$cascade_where.") AND brewStyleGroup=? AND brewStyleNum=?";
					$row_style = $db_conn->rawQueryOne($query_style, array_merge($cascade_params, array($row_entry['brewCategorySort'], $row_entry['brewSubCategory'])));
				}
				else {
					$query_style = "SELECT id FROM ".$styles_db_table." WHERE (brewStyleVersion=? OR brewStyleOwn='custom') AND brewStyleGroup=? AND brewStyleNum=?";
					$row_style = $db_conn->rawQueryOne($query_style, array($chosen_style_set, $row_entry['brewCategorySort'], $row_entry['brewSubCategory']));
				}

				$style_id = $row_style['id'];

				$rows_table_styles = $db_conn->get($judging_tables_db_table, null, "id,tableStyles");

				foreach ($rows_table_styles as $row_table_styles) {
					$style_array = explode(",",$row_table_styles['tableStyles']);

					if (in_array($style_id,$style_array)) {

						$update_table = $prefix."judging_flights";
						$data = array('flightTable' => $row_table_styles['id']);
						$db_conn->where ('flightEntryID', $id);
						$result = $db_conn->update ($update_table, $data);
						if (!$result) {
							$error_output[] = $db_conn->getLastError();
							$errors = TRUE;
						}

					}

				}

			}

		} // end if ($totalRows_empty_count > 0)

		$update_table = $prefix."judging_flights";
		$data = array('flightPlanning' => blank_to_null($flightPlanning));
		$result = $db_conn->update ($update_table, $data);
		if (!$result) {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		$updateGoTo = $base_url."index.php?section=admin&go=judging_tables&msg=2";
		if ($errors) $updateGoTo = $base_url."index.php?section=admin&go=judging_tables&msg=3";

		// Carry the session-scoped table view (if any) back through, so editing a table from
		// within a scoped view lands back in that same view instead of the unfiltered list.
		if ((isset($view)) && ($view != "default")) $updateGoTo .= "&view=".$view;

		$updateGoTo = prep_redirect_link($updateGoTo);
		$redirect_go_to = sprintf("Location: %s", $updateGoTo);

	} // end if ($action == "edit")

} else {

	$redirect = $base_url."index.php?msg=98";
	$redirect = prep_redirect_link($redirect);
	$redirect_go_to = sprintf("Location: %s", $redirect);

}
?>