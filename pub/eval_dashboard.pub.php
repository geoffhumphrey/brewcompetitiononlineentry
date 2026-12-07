<?php
/**
 * -------- User Judging/Evaluation Dashboard --------
 * 
 * Dashboard for judges to add/edit evaluations and scores
 * for entries they've judged. 
 * 
 * Updated for 3.0 public interface.
 * 
 * Hooks:
 *    - Judge info
 *    - Table assignments
 *    - Flight assignments (if non-queued judging)
 *
 * TO DO:
 *    - Dynamically check at interval to see if entry currently evaluating has score entered by another judge.
 *
 */

$judging_open = FALSE;
$queued = FALSE;
$admin = FALSE;
$head_judge = FALSE;
$assignment_display = "";
$table_assignment_entries = "";
$dt_js = "";
$assign_score_mismatch = "";
$jscore_disparity = "";
$assigned_score_mismatch = array();
$judge_score_disparity = array();
$table_places_alert = array();
$places_alert = "";
$dup_judge_evals_alert = "";
$duplicate_judge_evals_alert = array();
$entries_evaluated = array();
$mini_bos_mismatch = array();
$mini_bos_mismatch_alert = "";
$total_evals_alert = "";
$single_eval = "";
$single_evaluation = array();
$draft_in_progress_alert = "";
$judge_draft_evals = array();
$table_assignments_user = array();
$on_the_fly_display = "";
$on_the_fly_display_tbody = "";
$roles = "";
$latest_submitted = array();
$date_submitted = array();
$latest_updated = array();
$date_updated = array();
$diff = 600; // Differential of seconds (10 minutes)

function find_next($arr,$needle,$diff) {
	$last = 0;
	foreach ($arr as $key => $value) {
		if ($value > ($needle-$diff))  {
			return $value;
		}
	}
	return $last;
}

function count_past($arr,$needle,$diff) {
	$count = 0;
	foreach ($arr as $key => $value) {
		if ($value < ($needle-$diff))  {
			$count += 1;
		}
	}
	return $count;
}

function count_future($arr,$needle,$diff) {
	$count = 0;
	foreach ($arr as $key => $value) {
		if ($value > ($needle-$diff)) {
			$count += 1;
		}
	}
	return $count;
}

// Get last judging session end date/time (if any)
$db_conn->orderBy("judgingDateEnd", "DESC");
$row_session_end = $db_conn->getOne($prefix."judging_locations", "judgingDateEnd");
$totalRows_session_end = $db_conn->count;

if ((time() > $row_judging_prefs['jPrefsJudgingOpen']) && (time() < $row_judging_prefs['jPrefsJudgingClosed'])) $judging_open = TRUE;
if (($totalRows_session_end > 0) && (time() < $row_session_end['judgingDateEnd'])) $judging_open = TRUE;

if ($row_judging_prefs['jPrefsQueued'] == "Y") $queued = TRUE;

// If the judging window is not open, display the closed message
if (!$judging_open) $header = sprintf("<p class=\"lead\">%s <small>%s</small></p>",$evaluation_info_022,$evaluation_info_023);

// If the judging window is open, query db and display
else {
	$header = sprintf("<p class=\"lead\">%s <small>%s</small></p>",$evaluation_info_000,$evaluation_info_008);
	if ($queued) $header .= sprintf("<div class=\"mb-3 p-3 text-primary-emphasis bg-primary-subtle border border-primary-subtle rounded-2\"><p><i class=\"fa fa-sticky-note me-2\"></i><strong>%s:</strong> %s</p><p class=\"mb-0\">%s</p></div>",ucfirst(strtolower($label_please_note)),$evaluation_info_001,$evaluation_info_002); 
}
	
$query_table_assignments = "SELECT * FROM ".$prefix."judging_assignments"." a, ".$prefix."judging_tables"." b WHERE a.bid=? AND a.assignment=? AND a.assignTable = b.id ORDER BY b.tableNumber";
$rows_table_assignments = $db_conn->rawQuery($query_table_assignments, array($_SESSION['user_id'], "J"));
$row_table_assignments = ($rows_table_assignments && count($rows_table_assignments) > 0) ? $rows_table_assignments[0] : null;
$totalRows_table_assignments = $db_conn->count;

$eval_no_evaluations = array();

// Drafts (in-progress autosaves, never finalized) must never leak into this
// page's scoring tallies/consensus-mismatch detection - a judge still mid-scoring
// would otherwise look like another judge with a conflicting (blank) score.
require_once(LIB.'update.lib.php');
if (check_update("evalDraft", $prefix."evaluation")) $db_conn->where("(evalDraft <> '1' OR evalDraft IS NULL)");
$row_eval_sub = $db_conn->get($prefix."evaluation");
$totalRows_eval_sub = $db_conn->count;

$eval_scores = array();

if ($totalRows_eval_sub > 0) {

	foreach ($row_eval_sub as $row_eval_sub_row) {

		$judge_score = $row_eval_sub_row['evalAromaScore'] + $row_eval_sub_row['evalAppearanceScore'] + $row_eval_sub_row['evalFlavorScore'] + $row_eval_sub_row['evalMouthfeelScore'] + $row_eval_sub_row['evalOverallScore'];

		$eval_scores[] = array(
			"id" => $row_eval_sub_row['id'],
			"eid" => $row_eval_sub_row['eid'],
			"judge_id" => $row_eval_sub_row['evalJudgeInfo'],
			"judge_score" => $judge_score,
			"consensus_score" => $row_eval_sub_row['evalFinalScore'],
			"table" => $row_eval_sub_row['evalTable'],
			"place" => $row_eval_sub_row['evalPlace'],
			"ordinal_position" => $row_eval_sub_row['evalPosition'],
			"date_added" => $row_eval_sub_row['evalInitialDate'],
			"date_updated" => $row_eval_sub_row['evalUpdatedDate'],
			"scoresheet" => $row_eval_sub_row['evalScoresheet'],
			"mini_bos" => $row_eval_sub_row['evalMiniBOS']
		);

	}

}

if ($totalRows_table_assignments > 0) {

	$table_assignment_start = array();

	foreach ($rows_table_assignments as $row_table_assignments) {

		$table_places = array();
		$table_places_display = "";
		$disable_add_edit = FALSE;
		$table_entries_count = 0;
		$table_scored_entries_count = 0;
		$flight_entries_count = 0;
		$user_flight_entries_count = 0;
		$flight_scored_entries_count = 0;
		$user_flight_scored_entries_count = 0;
		$table_assignment_stats = "";
		$table_judges = array();
		
		$tbl_id = $row_table_assignments['assignTable'];
		$table_name = get_table_info(1,"basic",$tbl_id,"default","default");
		$table_name = explode("^", $table_name);
		$tbl_name_disp = $table_name[1];
		$tbl_loc_disp = $table_name[2];
		$tbl_num_disp = $table_name[0];
		$table_assignments_user[] = $tbl_id;
		
		$table_location = get_table_info($tbl_loc_disp,"location",$tbl_id,"default","default");
		$table_location = explode("^", $table_location);

		if (!empty($table_location[0])) $location_start_date = $table_location[0];
		else $location_start_date = time();

		$table_assignment_start[] = $location_start_date;

		// Per-table/session defense-in-depth signal: is THIS table's own judging session
		// currently active, independent of the global jPrefsJudgingOpen/jPrefsJudgingClosed
		// window? Protects against a misconfigured or stale global window when this specific
		// session's own dates say judging should be happening right now (see issue #1607).
		$table_session_open = TRUE;
		if ((!empty($table_location[0])) && (time() < $table_location[0])) $table_session_open = FALSE;
		if ((!empty($table_location[1])) && (time() > $table_location[1])) $table_session_open = FALSE;

		/**
		 * Open up for non-admins 10 minutes before the stated session start time.
		 * Useful when judging is in-person and judges wish to review their assigned
		 * entries prior to "officially" starting.
		 * Uses $diff var.
		 */

		if ((is_numeric($table_location[0])) && (time() > ($table_location[0] - $diff))) {

			if ((!empty($table_location[1]) && (time() > $table_location[1]))) $disable_add_edit = TRUE;

			$random = random_generator(7,2);
			$assigned_judges = assigned_judges($tbl_id,$dbTable,$judging_assignments_db_table,1);
			
			$table_start_time = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $location_start_date, $_SESSION['prefsDateFormat'],  $_SESSION['prefsTimeFormat'], "short", "date-time");

			if (isset($table_location[1])) {

				if (empty($table_location[1])) $table_assignment_entries .= sprintf("<a name=\"table".$tbl_id."\"></a><h3 class=\"mt-5\">%s %s - %s <br><small class=\"fs-5 fw-lighter text-body-secondary\">%s &#8226; %s</small></h3>",$label_table,$tbl_num_disp,$tbl_name_disp,$table_location[2],$table_start_time);
				
				else {
					$table_end_time = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $table_location[1], $_SESSION['prefsDateFormat'],  $_SESSION['prefsTimeFormat'], "short", "date-time");
					
					if (time() < $table_location[1]) $table_assignment_entries .= sprintf("<a name=\"table".$tbl_id."\"></a><h3 class=\"mt-5\">%s %s - %s<br><small class=\"fs-5 fw-lighter text-body-secondary\">%s &#8226; %s %s %s</small></h3>",$label_table,$tbl_num_disp,$tbl_name_disp,$table_location[2],$table_start_time,$entry_info_text_001,$table_end_time);

					else $table_assignment_entries .= sprintf("<a name=\"table".$tbl_id."\"></a><h3 class=\"mt-5\">%s %s - %s<br><small class=\"fs-5 fw-lighter text-body-secondary\">%s &#8226; %s %s <span class=\"text-danger-emphasis\">%s - %s</span></small></h3>",$label_table,$tbl_num_disp,$tbl_name_disp,$table_location[2],$table_start_time,$entry_info_text_001,$table_end_time,strtolower($evaluation_info_028));
				}

			}

			$table_assignment_pre = "";
			$table_assignment_data = "";
			$table_assignment_post = "";
			$table_assignment_pre .= "<div class=\"table-responsive-md\">"; 
			$table_assignment_pre .= "<table id=\"table-".$random."\" class=\"table table-condensed table-striped table-bordered border-dark-subtle\">";
			$table_assignment_pre .= "<thead>";
			$table_assignment_pre .= "<tr class=\"table-dark\">";
			$table_assignment_pre .= "<th scope=\"col\" width=\"5%\" nowrap>".$label_number."</th>";
			$table_assignment_pre .= "<th scope=\"col\" width=\"30%\">".$label_style." / ".$label_info."</th>";
			$table_assignment_pre .= "<th scope=\"col\" width=\"30%\">".$label_notes."</th>";
			$table_assignment_pre .= "<th>".$label_actions."</th>";
			$table_assignment_pre .= "</tr>";
			$table_assignment_pre .= "</thead>";
			$table_assignment_pre .= "<tbody>";

			$dt_js .= "
			$('#table-".$random."').dataTable({
				\"bPaginate\" : false,
				\"sDom\": 'rt',
				\"bStateSave\" : false,
				\"bLengthChange\" : false,
				\"aaSorting\": [[1,'asc'],[0,'asc']],
				\"bProcessing\" : false,
				\"aoColumns\": [
					null,
					null,
					null,
					null
					]
				});
			";
			
			
			$db_conn->where('id', $tbl_id);
			$row_tables = $db_conn->getOne($prefix."judging_tables", "tableStyles");
			$totalRows_tables = $db_conn->count;
			$a = explode(",", $row_tables['tableStyles']);
			
			sort($a);

			foreach (array_unique($a) as $value) {

				$score_style_data = score_style_data($value);

				if (!empty($score_style_data)) {

					$score_style_data = explode("^",$score_style_data);
			        
					$db_conn->where('brewCategorySort', $score_style_data[0]);
					$db_conn->where('brewSubCategory', $score_style_data[1]);
					$db_conn->where('brewReceived', '1');
					$rows_entries = $db_conn->get($prefix."brewing");
					$row_entries = ($rows_entries && count($rows_entries) > 0) ? $rows_entries[0] : null;
					$totalRows_entries = $db_conn->count;

			        if ($totalRows_entries > 0) {

			        	foreach ($rows_entries as $row_entries) {

			        		if ($_SESSION['prefsDisplaySpecial'] == "J") $number = sprintf("%06s",$row_entries['brewJudgingNumber']);
				    		else $number = sprintf("%06s",$row_entries['id']);

				    		// Store total entry count in array for use later
							$table_entries_count += 1;

			        		$notes = "";
			        		$score = "";
			        		$scored_by_user = FALSE;
			        		$add_disabled = FALSE;
			        		$score_previous = FALSE;
			        		$score_previous_other = FALSE;
			        		$actions = "";
			        		$eval_place_actions = "";
			        		$count_evals = 0;
			        		$assigned_score = array();
			        		$judge_score = array();
							$eval_places = array();
							$eval_place = "";
							$score_entry_data = score_entry_data($row_entries['id']);
							$score_entry_data = explode("^",$score_entry_data);
							$eval_all_judges = array();
							$ordinal_position = array();
							$ord_position = "";
							
							// Classic
							if ($row_judging_prefs['jPrefsScoresheet'] == 1) {
								$output_form = "full-scoresheet";
								$scoresheet_form = "eval_scoresheet_full.pub.php";
							}

							// Beer Checklist
							if ($row_judging_prefs['jPrefsScoresheet'] == 2) {

								if ($score_style_data[3] == 1) {
									$output_form = "checklist-scoresheet";
									$scoresheet_form = "eval_scoresheet_checklist.pub.php";
								}

								else  {
									$output_form = "full-scoresheet";
									$scoresheet_form = "eval_scoresheet_full.pub.php";
								}

							}

							// Structured (Includes NW Cider Cup)
							if (($row_judging_prefs['jPrefsScoresheet'] == 3) || ($row_judging_prefs['jPrefsScoresheet'] == 4)) {

								if ($score_style_data[3] <= 3) {
									$output_form = "structured-scoresheet";
									$scoresheet_form = "eval_scoresheet_structured.pub.php";
								}

								else {
									$output_form = "full-scoresheet";
									$scoresheet_form = "eval_scoresheet_full.pub.php";
								}
								
							}
			        		
							if ($_SESSION['style_set_no_numbering']) $style_display = $row_entries['brewStyle'];
							else {
								$style = style_number_const($row_entries['brewCategorySort'],$row_entries['brewSubCategory'],$_SESSION['style_set_display_separator'],1);
								$style_display = $style." ".$row_entries['brewStyle'];
							}

							$info_display = "";
							$allergen_display = "";
							$abv_display = "";
							$pouring_display = "";
							$pouring_arr = "";
							$juice_src_display = "";
							$carb_display = "";
							$sweetness_display = "";
							$sweetness_level_display = "";
							$strength_display = "";
							$additional_info = 0;
							
							if (!empty($row_entries['brewInfo'])) {
								$additional_info++;
								if ((($_SESSION['prefsStyleSet'] == "BJCP2021") || ($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) && ($row_entries['brewCategorySort'] == "02") && ($row_entries['brewSubCategory'] == "A")) $info_display .= "<strong>".$label_regional_variation;
								else $info_display .= "<strong>".$label_required_info;
								$info_display .= ":</strong> ".$row_entries['brewInfo'];
							}

							$missing_mead_info_dash = entry_missing_required_mead_info($row_entries, $_SESSION['prefsStyleSet']);

							if (!empty($row_entries['brewMead1'])) {
								$additional_info++;
								$carb_display .= "<strong>".$label_carbonation.":</strong> ".h(translate_mead_req_value($row_entries['brewMead1']));
							}
							elseif (in_array("carb",$missing_mead_info_dash)) {
								$additional_info++;
								$carb_display .= "<strong>".$label_carbonation.":</strong> <em>".$label_mead_info_not_recorded."</em>";
							}

							if (!empty($row_entries['brewMead2'])) {
								$additional_info++;
								$sweetness_display .= "<strong>".$label_sweetness.":</strong> ".h(translate_mead_req_value($row_entries['brewMead2']));
							}
							elseif (in_array("sweet",$missing_mead_info_dash)) {
								$additional_info++;
								$sweetness_display .= "<strong>".$label_sweetness.":</strong> <em>".$label_mead_info_not_recorded."</em>";
							}

							if (!empty($row_entries['brewSweetnessLevel'])) {

								$additional_info++;
								$sweetness_json = json_decode($row_entries['brewSweetnessLevel'],true);
								
								if (json_last_error() === JSON_ERROR_NONE) {

									if (!empty($sweetness_json['OG'])) $sweetness_level_display .= "<li><strong>".$label_original_gravity.":</strong> ".$sweetness_json['OG']."</li>";
									if (!empty($sweetness_json['FG'])) $sweetness_level_display .= "<li><strong>".$label_final_gravity.":</strong> ".$sweetness_json['FG']."</li>";

								}
								
								else {
									$sweetness_level_display .= "<strong>".$label_final_gravity.":</strong> ".$row_entries['brewSweetnessLevel'];
								}

							}

							if (!empty($row_entries['brewMead3'])) {
								$additional_info++;
								$strength_display .= "<strong>".$label_strength.":</strong> ".h(translate_mead_strength_value($row_entries['brewMead3']));
							}
							elseif (in_array("strength",$missing_mead_info_dash)) {
								$additional_info++;
								$strength_display .= "<strong>".$label_strength.":</strong> <em>".$label_mead_info_not_recorded."</em>";
							}

							if (!empty($row_entries['brewPossAllergens'])) {
								$additional_info++;
								$allergen_display .= "<strong>".$label_possible_allergens.":</strong> ".$row_entries['brewPossAllergens'];
							}
							
							if (!empty($row_entries['brewABV'])) {
								$additional_info++;
								$abv_display .= "<strong>".$label_abv.":</strong> ".number_format($row_entries['brewABV'],1);
							}

							if (!empty($row_entries['brewPouring'])) {
								$pouring_arr = json_decode($row_entries['brewPouring'],true);
								$pouring_display .= "<li><strong>".$label_pouring.":</strong> ".h(translate_pouring_value($pouring_arr['pouring']))."</li>";
								if ((isset($pouring_arr['pouring_notes'])) && (!empty($pouring_arr['pouring_notes']))) $pouring_display .= "<li><strong>".$label_pouring_notes.":</strong> ".$pouring_arr['pouring_notes']."</li>";
								$pouring_display .= "<li><strong>".$label_rouse_yeast.":</strong> ".h(translate_pouring_rouse_value($pouring_arr['pouring_rouse']))."</li>";
								unset($pouring_arr);
							}

							$add_link = $base_url."index.php?section=evaluation&amp;go=scoresheet&amp;action=add&amp;filter=".$tbl_id."&amp;id=".$row_entries['id'];
							
			        		include (PUB.'eval_judging_dashboard.pub.php');
				            
				            // Build table data
				            if (($judging_open) || ($table_session_open) || ($scored_by_user)) {
					            if ($add_disabled) $table_assignment_data .= "<tr class=\"text-muted\">";
					            elseif ((!$queued) && (!$add_disabled)) $table_assignment_data .= "<tr class=\"text-primary\">";
					            else $table_assignment_data .= "<tr>";
					        	$table_assignment_data .= "<td scope=\"col\"><a class=\"anchor\" name=\"".$number."\"></a>".$number."</td>";
					        	$table_assignment_data .= "<td scope=\"col\">";
					        	$table_assignment_data .= $style_display;
					        	
					        	if ($additional_info > 0) {
					        		$table_assignment_data .= "<div class=\"mt-2\"><small><ul class=\"list-unstyled\">";
					        		if (!empty($info_display)) $table_assignment_data .= "<li>".str_replace("^",", ",$info_display)."</li>";
					        		if (!empty($carb_display)) $table_assignment_data .= "<li>".$carb_display."</li>";
					        		if (!empty($sweetness_display)) $table_assignment_data .= "<li>".$sweetness_display."</li>";
					        		if (!empty($sweetness_level_display)) $table_assignment_data .= "<li>".$sweetness_level_display."</li>";
					        		if (!empty($allergen_display)) $table_assignment_data .= "<li>".$allergen_display."</li>";
					        		if (!empty($abv_display)) $table_assignment_data .= "<li>".$abv_display."%</li>";
					        		if (!empty($juice_src_display)) $table_assignment_data .= "<li>".$juice_src_display."</li>";
					        		if (!empty($strength_display)) $table_assignment_data .= "<li>".$strength_display."</li>";
					        		if (!empty($pouring_display)) $table_assignment_data .= $pouring_display;
					        		$table_assignment_data .= "</ul></small></div>";
					        	}
					        	$table_assignment_data .= "</td>";

					        	$table_assignment_data .= "<td scope=\"col\">".$notes."</td>";
					        	$table_assignment_data .= "<td scope=\"col\">".$eval_place_actions.$actions."</td>";
					            $table_assignment_data .= "</tr>";
					        }

					        // Check to see if any judges have more than one evaluation for this
					        // entry. If so, add to duplicate judges alert array.
					        if (!empty($eval_all_judges)) {
					        	$all_judges_count = array_count_values($eval_all_judges);
					        	foreach ($all_judges_count as $key => $value) {
					        		if ($value > 1) {
					        			$duplicate_judge_evals_alert[] = array(
					        				"table_id" => $tbl_id,
											"table_name" => $tbl_num_disp." - ".$tbl_name_disp,
											"id" => $row_entries['id'],
											"brewJudgingNumber" => $number,
											"brewCategorySort" => $row_entries['brewCategorySort'],
											"brewSubCategory" => $row_entries['brewSubCategory'],
											"brewStyle" => $row_entries['brewStyle']
					        			);
					        		}
					        	}
					        }

				        }

				    } // end if ($totalRows_entries > 0)

				} // end if (!empty($score_style_data)  

			} // end foreach

			if (empty($table_assignment_data)) $table_assignment_data .= "<tr><td colspan=\"4\">".$evaluation_info_016."</td></tr>";
			
			$table_assignment_post .= "</tbody>";
			$table_assignment_post .= "</table>";
			$table_assignment_post .= "</div>";

			$table_assignment_post .= "<p class=\"mt-2\"><a href=\"#top\"><i class=\"fa fa-sm fa-arrow-circle-up\"></i> Top</a></p>";

			// If places have been awarded at the table, but there are duplicates, list them for admins	

			if ((strpos($row_table_assignments['assignRoles'], "HJ") !== false) && ($table_entries_count == $table_scored_entries_count)) {
				$table_assignment_stats .= "<div class=\"alert alert-success\">";
				$table_assignment_stats .= sprintf("<i class=\"fa fa-lg fa-check-circle\"></i> <strong>%s</strong> %s",$evaluation_info_037,$evaluation_info_038);
				$table_assignment_stats .= "</div>";
			}
			
			$table_assignment_stats .= "<div class=\"row small bcoem-account-info\">";
		
			if ($judging_open) {
				
				$table_assignment_stats .= "<div class=\"col-12 col-sm-8\">";

				$table_assignment_stats .= "<section class=\"row\">";
				$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-7 col-lg-6\">";
				$table_assignment_stats .= "<strong>".$evaluation_info_025."</strong>";
				$table_assignment_stats .= "</div>";
				$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-5 col-lg-6\">";
				$table_assignment_stats .= $assigned_judges;
				$table_assignment_stats .= "</div>";
				$table_assignment_stats .= "</section>";

				$table_assignment_stats .= "<section class=\"row\">";
				$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-7 col-lg-6\">";
				$table_assignment_stats .= "<strong>".$evaluation_info_039."</strong>";
				$table_assignment_stats .= "</div>";
				$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-5 col-lg-6\">";
				$table_assignment_stats .= $table_entries_count;
				$table_assignment_stats .= "</div>";
				$table_assignment_stats .= "</section>";

				$table_assignment_stats .= "<section class=\"row\">";
				$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-7 col-lg-6\">";
				$table_assignment_stats .= "<strong>".$evaluation_info_040."</strong>";
				$table_assignment_stats .= "</div>";
				$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-5 col-lg-6\">";
				$table_assignment_stats .= $table_scored_entries_count;
				$table_assignment_stats .= "<span class=\"fs-6 text-lowercase\"> ".$label_of." </span>".$table_entries_count;
				$table_assignment_stats .= "</div>";
				$table_assignment_stats .= "</section>";

				if ($queued) {
					$table_assignment_stats .= "<section class=\"row\">";
					$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-7 col-lg-6\">";
					$table_assignment_stats .= "<strong>".$evaluation_info_042."</strong>";
					$table_assignment_stats .= "</div>";
					$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-5 col-lg-6\">";
					$table_assignment_stats .= $user_flight_scored_entries_count;
					$table_assignment_stats .= "</div>";
					$table_assignment_stats .= "</section>";
				}
				
				if (!$queued) {
					$table_assignment_stats .= "<section class=\"row\">";
					$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-7 col-lg-6\">";
					$table_assignment_stats .= "<strong>".$evaluation_info_041."</strong>";
					$table_assignment_stats .= "</div>";
					$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-5 col-lg-6\">";
					$table_assignment_stats .= $flight_scored_entries_count;
					$table_assignment_stats .= "<span class=\"fs-6 text-lowercase\"> ".$label_of." </span>".$user_flight_entries_count;
					$table_assignment_stats .= "</div>";
					$table_assignment_stats .= "</section>";

					$table_assignment_stats .= "<section class=\"row\">";
					$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-7 col-lg-6\">";
					$table_assignment_stats .= "<strong>".$evaluation_info_042."</strong>";
					$table_assignment_stats .= "</div>";
					$table_assignment_stats .= "<div class=\"col-12 col-sm-12 col-md-5 col-lg-6\">";
					$table_assignment_stats .= $user_flight_scored_entries_count;
					$table_assignment_stats .= "<span class=\"fs-6 text-lowercase ps-1 pe-1\">".$label_of."</span>".$user_flight_entries_count;
					$table_assignment_stats .= "</div>";
					$table_assignment_stats .= "</section>";

				}
				

				$table_assignment_stats .= "</div>";

			}
		
			if ($judging_open) $table_assignment_stats .= "<div class=\"col-12 col-sm-4\">";
			else $table_assignment_stats .= "<div class=\"col-12 col-sm-12\">";
			if (strpos($row_table_assignments['assignRoles'], "HJ") !== false) {
				$table_assignment_stats .= "<div class=\"text-end text-teal \"><i class=\"fa fa-gavel me-1\"></i>".$label_head_judge."</div>";
			}
			if (strpos($row_table_assignments['assignRoles'], "MBOS") !== false) {
				$table_assignment_stats .= "<div class=\"text-end text-teal \"><i class=\"fa fa-trophy me-1\"></i>".$label_mini_bos_judge."</div>";
			}
			if (strpos($row_table_assignments['assignRoles'], "TL") !== false) {
				$table_assignment_stats .= "<div class=\"text-end text-teal \"><i class=\"fa fa-star me-1\"></i>Team Lead</div>";
			}
			$table_assignment_stats .= "</div>";
			$table_assignment_stats .= "</div>";

			if ($judging_open) {
				$table_assignment_stats .= "<section class=\"row small mb-2\">";
				$table_assignment_stats .= "<div class=\"col col-xs-12\">";
				$table_assignment_stats .= sprintf("<em>%s</em>",$evaluation_info_007);
				$table_assignment_stats .= "</div>";
				$table_assignment_stats .= "</section>"; // end row
			}

			$table_assignment_entries .= $table_places_display.$table_assignment_stats.$table_assignment_pre.$table_assignment_data.$table_assignment_post;
			
		} // end if (time() > $table_location[0])

	}

	asort($table_assignment_start);
	//print_r($table_assignment_start);

	$next_date = find_next($table_assignment_start,time(),0);
	$next_judging_date_open = getTimeZoneDateTime($_SESSION['prefsTimeZone'], ($next_date - $diff) , "999",  $_SESSION['prefsTimeFormat'], "short", "date-no-gmt");
	$current_or_past_sessions = count_past($table_assignment_start,time(),0);
	$future_sessions = count_future($table_assignment_start,time(),0);

	// Display a summary of table(s) the judge is assigned.
	// Include the "on the fly" judging form so the judge can
	// add an evalation for any entry they are not assigned to.
	
	if ($totalRows_table_assignments > 0) $table_assign_judge = table_assignments($_SESSION['user_id'],"J",$_SESSION['prefsTimeZone'],$_SESSION['prefsDateFormat'],$_SESSION['prefsTimeFormat'],3,$label_table);
	
	$assignment_display .= "<h2>".$label_table_assignments."</h2>";

	if ($next_date-$diff > time()) {
		$assignment_display .= "<div class=\"bcoem-admin-element\">".$evaluation_info_095."<strong> <span id=\"next-session-open\"></span></strong><br><span class=\"small text-muted\">".$evaluation_info_096."</span></div>";
		$assignment_display .= "<div class=\"bcoem-admin-element text-success\" id=\"next-session-refresh-button\"><strong>".$evaluation_info_097."</strong> ".$evaluation_info_098." <button type=\"button\" class=\"btn btn-success btn-sm\" onClick=\"window.location.reload()\">".$label_refresh."</button></div>";
	}

	$assignment_display .= "<div class=\"bcoem-admin-element\">";
	$assignment_display .= $evaluation_info_024;
	$assignment_display .= sprintf("<br><span class=\"small text-muted\">%s %s &#8226; %s %s</span>",$evaluation_info_099,$current_or_past_sessions,$evaluation_info_100,$future_sessions);
	$assignment_display .= "</div>";
	
	$assignment_display .= "\n<table id=\"judge_assignments\" class=\"table table-condensed table-striped table-bordered table-responsive border-dark-subtle\">";
	$assignment_display .= "<thead>";
	$assignment_display .= "<tr class=\"table-dark\">";
	$assignment_display .= sprintf("<th>%s</th>",$label_session);
	$assignment_display .= sprintf("<th width=\"30%%\">%s</th>",$label_date);
	$assignment_display .= sprintf("<th width=\"30%%\">%s</th>",$label_table);
	$assignment_display .= "</tr>";
	$assignment_display .= "</thead>";
	$assignment_display .= "<tbody>";
	if (empty($table_assign_judge)) $assignment_display .= sprintf("<tr><td>%s</td><td>%s</td><td>%s</td></tr>",$label_na,$label_na,$label_na);
	else $assignment_display .= $table_assign_judge;
	$assignment_display .= "</tbody>";

	// On the fly form
	if ($judging_open) {
		$assignment_display .= "<tfoot>";
		$assignment_display .= "<tr>";
		$assignment_display .= sprintf("<td colspan=\"2\">%s<br><small><em>* %s</em></small></td>",$evaluation_info_011,$evaluation_info_012);
		$assignment_display .= "<td>";
		$assignment_display .= "<div class=\"d-grid mb-1\">";	
		$assignment_display .= sprintf("<a onclick=\"localStorage.clear();\" class=\"btn btn-sm btn-primary\" role=\"button\" href=\"#add-single-form\" data-bs-toggle=\"collapse\" aria-expanded=\"false\" aria-controls=\"add-single-form\">%s</a>",$label_add);
		$assignment_display .= "</div>";
		$assignment_display .= "<div class=\"collapse\" id=\"add-single-form\" style=\"margin-top:5px;\">";
		$assignment_display .= "<form class=\"hide-loader-form-submit needs-validation\"  name=\"form1\" role=\"form\" action=\"".$base_url."index.php?section=evaluation&amp;go=scoresheet&amp;action=add\" method=\"post\" novalidate>";
		$assignment_display .= "<div class=\"form-group small mt-2 text-teal\">";
		$assignment_display .= sprintf("<i class=\"fa fa-sm fa-star me-1\"></i><label class=\"form-label\" for=\"entry_number\">%s</label>",$label_entry_number);
		$assignment_display .= "<input id=\"entry-number-input\" name=\"entry_number\" type=\"text\" pattern=\".{6,6}\" maxlength=\"6\" class=\"form-control form-control-sm\" required>";
		$assignment_display .= "<div class=\"invalid-feedback text-danger\">".$evaluation_info_015."</div>";
		$assignment_display .= "</div>";
		$assignment_display .= "<div class=\"d-grid mb-1\">";
		$assignment_display .= sprintf("<button class=\"btn btn-sm btn-success btn-block\" style=\"margin-top:5px;\" type=\"submit\">%s</button>",$label_go);
		$assignment_display .= "</div>";
		$assignment_display .= "</form>";
		$assignment_display .= "</div>";
		$assignment_display .= "</td>";
		$assignment_display .= "</tr>";
		$assignment_display .= "</tfoot>";
	}
	
	$assignment_display .= "</table>";

	// Build judge score disparity alert

	//print_r($judge_score_disparity);
	
	if (!empty($judge_score_disparity)) {
		$jscore_disparity .= "<div class=\"alert alert-warning\">";
		$jscore_disparity .= sprintf("<p><strong><i class=\"fa fa-exclamation-circle\"></i> %s %s</strong></p><p> %s</p>",$label_attention,$evaluation_info_036,$evaluation_info_018);
		$jscore_disparity .= "<ul>";
		asort($assigned_score_mismatch);
		foreach ($judge_score_disparity as $key => $value) {
			$jscore_disparity .= "<li>";
			$jscore_disparity .= "<a href=\"#".$value['brewJudgingNumber']."\">".$value['brewJudgingNumber']."</a>";
			$jscore_disparity .= " - ".style_number_const($value['brewCategorySort'],$value['brewSubCategory'],$_SESSION['style_set_display_separator'],0)." ".$value['brewStyle'];
			if (empty($value['table_name'])) $jscore_disparity .= " (".$label_unassigned_eval.")";
			else $jscore_disparity .= " (".$label_table." ".$value['table_name'].")";
			$jscore_disparity .= "</li>";
		}
		$jscore_disparity .= "</ul>";
		$jscore_disparity .= "</div>";
	}

	// Build assigned score mismatch alert
	if (!empty($assigned_score_mismatch)) {
		$assign_score_mismatch .= "<div class=\"alert alert-warning\">";
		$assign_score_mismatch .= sprintf("<p><strong><i class=\"fa fa-exclamation-circle\"></i> %s %s</strong></p><p> %s</p>",$label_attention,$evaluation_info_017,$evaluation_info_018);
		$assign_score_mismatch .= "<ul>";
		asort($assigned_score_mismatch);
		foreach ($assigned_score_mismatch as $key => $value) {
			$assign_score_mismatch .= "<li>";
			$assign_score_mismatch .= "<a href=\"#".$value['brewJudgingNumber']."\">".$value['brewJudgingNumber']."</a>";
			$assign_score_mismatch .= " - ".style_number_const($value['brewCategorySort'],$value['brewSubCategory'],$_SESSION['style_set_display_separator'],0)." ".$value['brewStyle'];
			if (empty($value['table_name'])) $assign_score_mismatch .= " (".$label_unassigned_eval.")";
			else $assign_score_mismatch .= " (".$label_table." ".$value['table_name'].")";
			$assign_score_mismatch .= "</li>";
		}
		$assign_score_mismatch .= "</ul>";
		$assign_score_mismatch .= "</div>";
	}

	// Build assigned score mismatch alert
	if (!empty($duplicate_judge_evals_alert)) {
		$dup_judge_evals_alert .= "<div class=\"alert alert-warning\">";
		$dup_judge_evals_alert .= sprintf("<p><strong><i class=\"fa fa-exclamation-circle\"></i> %s %s</strong> %s</p><p> %s</p>",$label_attention,$evaluation_info_032,$evaluation_info_033,$evaluation_info_018);
		$dup_judge_evals_alert .= "<ul>";
		asort($duplicate_judge_evals_alert);
		foreach ($duplicate_judge_evals_alert as $key => $value) {
			$dup_judge_evals_alert .= "<li>";
			$dup_judge_evals_alert .= "<a href=\"#".$value['brewJudgingNumber']."\">".$value['brewJudgingNumber']."</a>";
			$dup_judge_evals_alert .= " - ".style_number_const($value['brewCategorySort'],$value['brewSubCategory'],$_SESSION['style_set_display_separator'],0)." ".$value['brewStyle'];
			if (empty($value['table_name'])) $dup_judge_evals_alert .= " (".$label_unassigned_eval.")";
			else $dup_judge_evals_alert .= " (".$label_table." ".$value['table_name'].")";
			$dup_judge_evals_alert .= "</li>";
		}
		$dup_judge_evals_alert .= "</ul>";
		$dup_judge_evals_alert .= "</div>";
	}

	// Build draft-in-progress alert (this judge's own unfinished autosave drafts)
	if (!empty($judge_draft_evals)) {
		$draft_in_progress_alert .= "<div class=\"alert alert-warning\">";
		$draft_in_progress_alert .= sprintf("<p><strong><i class=\"fa fa-pencil\"></i> %s %s</strong></p><p> %s</p>",$label_attention,$evaluation_info_106,$evaluation_info_107);
		$draft_in_progress_alert .= "<ul>";
		asort($judge_draft_evals);
		foreach ($judge_draft_evals as $key => $value) {
			$draft_in_progress_alert .= "<li>";
			$draft_in_progress_alert .= "<a href=\"#".$value['brewJudgingNumber']."\">".$value['brewJudgingNumber']."</a>";
			$draft_in_progress_alert .= " - ".style_number_const($value['brewCategorySort'],$value['brewSubCategory'],$_SESSION['style_set_display_separator'],0)." ".$value['brewStyle'];
			$draft_in_progress_alert .= " (".$label_table." ".$value['table_name'].")";
			$draft_in_progress_alert .= "</li>";
		}
		$draft_in_progress_alert .= "</ul>";
		$draft_in_progress_alert .= "</div>";
	}

	// Build single evaluation list alert
	if (!empty($single_evaluation)) {
		$single_eval .= "<div class=\"alert alert-warning\">";
		$single_eval .= sprintf("<p><strong><i class=\"fa fa-exclamation-circle\"></i> %s</strong></p><p>%s</p>",$label_attention,$evaluation_info_019);
		$single_eval .= "<ul>";
		asort($single_evaluation);
		foreach ($single_evaluation as $key => $value) {
			$single_eval .= "<li>";
			$single_eval .= "<a href=\"#".$value['brewJudgingNumber']."\">".$value['brewJudgingNumber']."</a>";
			$single_eval .= " - ".style_number_const($value['brewCategorySort'],$value['brewSubCategory'],$_SESSION['style_set_display_separator'],0)." ".$value['brewStyle'];
			$single_eval .= " (".$label_table." ".$value['table_name'].")";
			$single_eval .= "</li>";
		}
		$single_eval .= "</ul>";
		$single_eval .= "</div>";
	}

	// Build duplicate places at table alert
	if (!empty($table_places_alert)) {
		$places_alert .= "<div class=\"alert alert-danger\">";
		$places_alert .= sprintf("<p><strong><i class=\"fa fa-exclamation-circle\"></i> %s</strong></p><p>%s</p>",$label_attention,$evaluation_info_029);
		$places_alert .= "<ul>";
		asort($table_places_alert);
		foreach ($table_places_alert as $key => $value) {
			$places_alert .= "<li>";
			$places_alert .= "<a href=\"#table".$value['table_id']."\">".$label_table." ".$value['table_name']."</a>";
			$places_alert .= "</li>";
		}
		$places_alert .= "</ul>";
		$places_alert .= "</div>";
	}

	// Build mini-bos mismatch alert
	if (!empty($mini_bos_mismatch)) {
		$mini_bos_mismatch_alert .= "<div class=\"alert alert-info alert-dismissible\">";
		$mini_bos_mismatch_alert .= sprintf("<button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"alert\" aria-label=\"Close\"></button><p><strong><i class=\"fa fa-info-circle\"></i> %s</strong></p><p>%s</p>",$label_please_note,$evaluation_info_105);
		$mini_bos_mismatch_alert .= "<ul>";
		asort($mini_bos_mismatch);
		foreach ($mini_bos_mismatch as $key => $value) {
			$mini_bos_mismatch_alert .= "<li>";
			$mini_bos_mismatch_alert .= "<a href=\"#".$value['brewJudgingNumber']."\">".$value['brewJudgingNumber']."</a>";
			$mini_bos_mismatch_alert .= " - ".style_number_const($value['brewCategorySort'],$value['brewSubCategory'],$_SESSION['style_set_display_separator'],0)." ".$value['brewStyle'];
			$mini_bos_mismatch_alert .= " (".$label_table." ".$value['table_name'].")";
			$mini_bos_mismatch_alert .= "</li>";
		}
		$mini_bos_mismatch_alert .= "</ul>";
		$mini_bos_mismatch_alert .= "</div>";
	}

	// Build display datatable if judge has evaluated entries 
	// at any judging table besides their assigned ones (on-the-fly)
	include (PUB.'eval_judging_not_assigned.pub.php');

		$total_evals_alert .= "<div class=\"mb-3 p-3 text-dark bg-dark-subtle border border-dark-subtle rounded-2\">";

		$two_to_end_prefs = ($row_judging_prefs['jPrefsJudgingClosed'] - 172800);
		if ((!empty($row_session_end['judgingDateEnd'])) && (is_numeric($row_session_end['judgingDateEnd'])) && ($totalRows_session_end > 0)) $two_to_end_sess = ($row_session_end['judgingDateEnd'] - 172800);	
		else $two_to_end_sess = $two_to_end_prefs;

		if ($two_to_end_sess > $two_to_end_prefs) {
			$two_days = $two_to_end_sess;
			$judging_end = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_session_end['judgingDateEnd'], "999",  $_SESSION['prefsTimeFormat'], "short", "date-no-gmt");
		}
		else {
			$two_days = $two_to_end_prefs;
			$judging_end = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_judging_prefs['jPrefsJudgingClosed'], "999",  $_SESSION['prefsTimeFormat'], "short", "date-no-gmt");
		}

		$count_none = count($eval_no_evaluations);
		$count_unique = get_evaluation_count('unique');

		if ($judging_open) $total_evals_alert .= sprintf("<p class=\"mb-0\"><i class=\"fa fa-clock me-2\"></i><strong>%s:</strong> <span id=\"judging-ends\"></span></p>", $label_judging_close);

		$total_evals_alert .= "</div>";

?>
<script type="text/javascript" language="javascript">
	
	function update_place_display(number,element_id,table_id) {
		
		var value = $("#"+element_id).val();
		
		if ((value == 0) || (value == "")) {
			$("#place-display-"+number).hide();
		}

		if (value > 0) {
			$("#place-display-"+number).show();
			if (value == 1) disp_val = "1st";
			if (value == 2) disp_val = "2nd";
			if (value == 3) disp_val = "3rd";
			if (value == 4) disp_val = "4th";
			if (value == 5) disp_val = "HM";
			$("#place-display-num-"+number).html(disp_val);
		}

	}

	$(document).ready(function() {
		$("#next-session-refresh-button").hide();
		$('#judge_assignments').dataTable( {
			"bPaginate" : false,
			"sDom": 'rt',
			"bStateSave" : false,
			"bLengthChange" : false,
			"aaSorting": [[1,'asc']],
			"aoColumns": [
				null,
				null,
				null
				]
			});
			<?php echo $dt_js; ?>
		$('.dropdown').each(function (key, dropdown) {
	        var $dropdown = $(dropdown);
	        $dropdown.find('.dropdown-menu a').on('click', function () {
	            $dropdown.find('button').text($(this).text()).append(' <span class="caret"></span>');
	        });
	    });
	});

</script>
<script src="<?php echo $js_url; ?>admin_ajax.min.js<?php if (((DEBUG) || (TESTING)) && (strpos($base_url, 'test.brewingcompetitions.com') !== false)) echo "?t=".time(); ?>"></script>
<?php
} // end if ($totalRows_table_assignments > 0)


// "Just submitted" confirmation - folds the old standalone reconcile page
// directly into the dashboard the judge lands on after a fresh submit
// (eval/process.eval.php redirects here with id=<eid>), scoped to ONLY
// that one entry so we never spin up a live poller per scored entry on
// this page. Never shown in admin view - this is "your own" submission.
$just_submitted_id = ((!$admin) && (isset($id)) && (is_numeric($id)) && ((int)$id > 0)) ? (int)$id : 0;
$row_just_submitted = null;

if ($just_submitted_id > 0) {

	$query_just_submitted = "SELECT b.brewJudgingNumber, b.brewCategorySort, b.brewSubCategory, b.brewStyle, (e.evalAromaScore+e.evalAppearanceScore+e.evalFlavorScore+e.evalMouthfeelScore+e.evalOverallScore) AS total, e.evalFinalScore FROM ".$prefix."brewing b INNER JOIN ".$prefix."evaluation e ON e.eid=b.id WHERE b.id=? AND e.evalJudgeInfo=?".eval_draft_filter_clause(TRUE)." ORDER BY e.id DESC LIMIT 1";
	$row_just_submitted = $db_conn->rawQueryOne($query_just_submitted, array($just_submitted_id, $_SESSION['user_id']));

	if (!empty($row_just_submitted)) {
		if ($_SESSION['prefsDisplaySpecial'] == "J") $just_submitted_number = sprintf("%06s", $row_just_submitted['brewJudgingNumber']);
		else $just_submitted_number = sprintf("%06s", $just_submitted_id);
		$just_submitted_style = style_number_const($row_just_submitted['brewCategorySort'], $row_just_submitted['brewSubCategory'], $_SESSION['style_set_display_separator'], 0);
	}

}

echo $header;
if (($judging_open) && (empty($table_assign_judge))) echo sprintf("<p>%s</p>",$evaluation_info_009);

if (!empty($row_just_submitted)) {
	?>
	<div class="alert alert-success alert-dismissible" id="just-submitted-banner">
		<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
		<p><i class="fa fa-check-circle me-2"></i><strong><?php echo $evaluation_info_109; ?></strong> <a href="#<?php echo $just_submitted_number; ?>"><?php echo $just_submitted_number." &ndash; ".$just_submitted_style." ".h($row_just_submitted['brewStyle']); ?></a></p>
		<p class="mb-0"><?php echo $label_your_score; ?>: <strong><?php echo h($row_just_submitted['total']); ?></strong> &ndash; <?php echo $label_your_assigned_score; ?>: <strong><?php echo (!empty($row_just_submitted['evalFinalScore'])) ? h($row_just_submitted['evalFinalScore']) : $label_none; ?></strong></p>
		<p id="reconcile-waiting" class="text-muted small mt-2 mb-0"><i class="fa fa-spinner fa-spin me-1"></i><?php echo $label_waiting_for_judges; ?></p>
		<p id="reconcile-others-summary" class="small mt-2 mb-0" style="display:none;"><strong><?php echo $label_other_judges_scores; ?>:</strong> <span id="reconcile-others-values"></span></p>
		<p id="reconcile-consensus-wrap" class="small mb-0" style="display:none;"><strong><?php echo $label_computed_consensus; ?>:</strong> <span id="reconcile-consensus-value"></span><br><?php echo $evaluation_info_108; ?></p>
	</div>
	<script>
	try { if ($.fn.saveMyForm && $.fn.saveMyForm.clearStorage) $.fn.saveMyForm.clearStorage("scoresheet-form"); } catch (e) {}
	(function() {
		var endpoint = "<?php echo $base_url; ?>ajax/check_partner_eval.ajax.php?id=<?php echo $just_submitted_id; ?>";
		function renderOthers(data) {
			var others = data.other_judges || [];
			if (others.length === 0) return;
			var totals = [];
			for (var i = 0; i < others.length; i++) totals.push(others[i].total);
			$("#reconcile-waiting").hide();
			$("#reconcile-others-values").text(totals.join(", "));
			$("#reconcile-others-summary").show();
			if (data.computed_consensus) {
				$("#reconcile-consensus-value").text(data.computed_consensus);
				$("#reconcile-consensus-wrap").show();
			}
		}
		function poll() {
			$.getJSON(endpoint, function(data) {
				if (String(data.status) === "1") renderOthers(data);
			});
		}
		poll();
		setInterval(poll, 4000);
	})();
	</script>
	<?php
}

if (!empty($total_evals_alert)) {
	if ($judging_open) echo $total_evals_alert;
}

if (!empty($judge_draft_evals)) echo $draft_in_progress_alert;
if (!empty($places_alert)) echo $places_alert;
if (!empty($judge_score_disparity)) echo $jscore_disparity;
if (!empty($assign_score_mismatch)) echo $assign_score_mismatch;
if (!empty($dup_judge_evals_alert)) echo $dup_judge_evals_alert;
if (!empty($single_evaluation)) echo $single_eval;
if (!empty($mini_bos_mismatch_alert)) echo $mini_bos_mismatch_alert;

if ((!empty($latest_submitted_accordion)) || (!empty($latest_updated_accordion))) {
	echo "<div class=\"bcoem-admin-element\">";

	if (!empty($latest_submitted_accordion)) {
		echo "<a style=\"margin:0 10px 15px 0;\" class=\"btn btn-secondary\" role=\"button\" data-bs-toggle=\"collapse\" href=\"#latest-submitted\" aria-expanded=\"false\" aria-controls=\"latest-submitted\"><i class=\"fa fa-clock me-2\"></i>20 Latest Submitted</a>";
	}

	if (!empty($latest_updated_accordion)) {
		echo "<a style=\"margin:0 10px 15px 0;\" class=\"btn btn-secondary\" role=\"button\" data-bs-toggle=\"collapse\" href=\"#latest-updated\" aria-expanded=\"false\" aria-controls=\"latest-updated\"><i class=\"fa fa-clock me-2\"></i>20 Latest Updated</a>";
	}

}

if (!empty($latest_submitted_accordion)) {
	echo "<div id=\"latest-submitted\" class=\"collapse alert alert-teal\">";
	echo "<p><i class=\"fa fa-clock me-2\"></i>The <strong>20 most recently submitted</strong> evaluations:</p>";
	echo "<ul>";
	echo $latest_submitted_accordion;
	echo "</ul>";
	echo "</div>";
}

if (!empty($latest_updated_accordion)) {
	echo "<div id=\"latest-updated\" class=\"collapse alert alert-teal\">";
	echo "<p><i class=\"fa fa-clock me-2\"></i>The <strong>20 most recently updated</strong> evaluations:</p>";
	echo "<ul>";
	echo $latest_updated_accordion;
	echo "</ul>";
	echo "</div>";
}

echo $assignment_display;
if (!empty($on_the_fly_display)) echo $on_the_fly_display;
if (!empty($table_assign_judge)) echo $table_assignment_entries;
?>
<?php if (($action == "success") && ($view == "clear")) { ?>
<script type="text/javascript">
	localStorage.clear();
</script>
<?php } ?>
<!-- Modal -->
<div class="modal fade" id="noDupeModal" tabindex="-1" role="dialog" aria-labelledby="noDupeModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="noDupeModalLabel"><?php echo $label_place_previously_selected; ?></h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
      	<?php echo $evaluation_info_048; ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-dark" data-bs-dismiss="modal" aria-label="Close"><?php echo $label_close; ?></button>
      </div>
    </div>
  </div>
</div>
<!-- Modal: Next Session Open -->
<div class="modal fade" id="next-session-open-modal" tabindex="-1" role="dialog" aria-labelledby="next-session-open-modal-label">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="next-session-open-modal-label"><?php echo $label_please_note; ?></h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
      	<p><?php echo "<strong>".$evaluation_info_097."</strong> ".$evaluation_info_098; ?></p>
      </div>
      <div class="modal-footer">
      	<button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo $label_stay_here; ?></button>
        <button type="button" class="btn btn-dark" data-bs-dismiss="modal" onclick="window.location.reload()" aria-label="Close"><?php echo $label_refresh; ?></button>
      </div>
    </div>
  </div>
</div>