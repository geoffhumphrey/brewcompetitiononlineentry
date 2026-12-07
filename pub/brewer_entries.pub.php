<?php
/**
 * Module:      brewer_entries.sec.php
 * Description: This module displays the user's entries and related data
 *
 */

$header1_1 = "";
$page_info1 = "";
$discount_fee_message = "";
$pay_button = "";
$entry_output = "";
$entry_output_cards = "";
$print_bottle_labels = FALSE;
$multiple_bottle_ids = TRUE;
$discount = FALSE;
$entry_editing = FALSE;

if ((isset($_SESSION['loginUsername'])) && ($_SESSION['brewerDiscount'] == "Y") && (!empty($_SESSION['contestEntryFeePasswordNum']))) $discount = TRUE;
if ((time() < $entry_edit_deadline)) $entry_editing = TRUE;

/**
 * Updating logic to permit printing of entry labels.
 * @see https://github.com/geoffhumphrey/brewcompetitiononlineentry/issues/1691
 * Request was to allow entrants to print labels prior to dropoff or shipping 
 * open. The refactored logic will allow for that only if the entry window is
 * open and/or the entry editing deadline has not passed [current date/time must 
 * be 1) prior to the dropoff window close or shipping window close - AND 2) 
 * fall within the entry window or 3) prior to the entry editing deadline].
 */
if ((($dropoff_window_open < 2) || ($shipping_window_open < 2)) && (($entry_window_open == 1) || ($entry_editing))) $print_bottle_labels = TRUE;

$pay_button .= sprintf("<a class=\"btn btn-primary hide-loader %s\" href=\"#pay-fees\"><i class=\"fa fa-lg fa-money-bill me-2\"></i>%s</a>", $pay_button_disable, $label_pay);

// Build Header
$header1_1 .= sprintf("<a class=\"anchor-offset\" name=\"entries\"></a><h2>%s</h2>",$label_entries);
$total_not_paid = total_not_paid_brewer($_SESSION['user_id']);

$page_info1 .= "<div class=\"row g-2 mb-3\">";
$page_info1 .= "<div class=\"col-12 col-lg-6\">";
$page_info1 .= "<div class=\"card h-100 sponsor-card-bg bg-light-subtle border-secondary-subtle\">";
$page_info1 .= "<div class=\"card-body\"><small>";
$page_info1 .= "<ul class=\"list-unstyled m-0 p-0\">";
if (!empty($_SESSION['jPrefsBottleNum'])) $page_info1 .= sprintf("<li><strong>%s:</strong> %s</li>", $label_number_bottles, $_SESSION['jPrefsBottleNum']);
$page_info1 .= sprintf("<li><strong>%s:</strong> %s</li>",$label_entry_edit_deadline,$entry_edit_deadline_date);
if (((!empty($row_limits['prefsUserEntryLimit'])) || (!empty($row_limits['prefsUserEntryLimitDates']))) && (!$comp_entry_limit) && (!$comp_paid_entry_limit) && (!$disable_pay)) {

	if ($remaining_entries == 0) $page_info1 .= sprintf("<li class=\"text-danger-emphasis\"><strong>%s:</strong> %s <div style=\"padding: .6em\" class=\"badge bg-warning text-dark fw-semibold lh-sm text-wrap\">%s</div></li>",$label_entries_remaining,$remaining_entries,$alert_text_031);
	else {
		if ($remaining_entries_list_show) $page_info1 .= sprintf("<li class=\"text-warning-emphasis\"><strong>%s:</strong> %s</li>",$label_entries_remaining,$remaining_entries);
	}

	if ($incremental) {

		// Default to overall entry deadline
		$enforce_date = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $_SESSION['contestEntryDeadline'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time");

		if (time() < $limit_date_1) $enforce_date = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $limit_date_1, $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time");
		
		if (!empty($limit_date_2)) {
			if ((time() > $limit_date_1) && (time() < $limit_date_2)) $enforce_date = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $limit_date_2, $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time");
		}

		if (!empty($limit_date_3)) {
			if ((time() > $limit_date_2) && (time() < $limit_date_3)) $enforce_date = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $limit_date_3, $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time");
		}

		if (!empty($limit_date_4)) {
			if ((time() > $limit_date_3) && (time() < $limit_date_4)) $enforce_date = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $limit_date_4, $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time");
		}

		if ($remaining_entries_list_show) $page_info1 .= sprintf("<li><strong>%s:</strong> %s</li>",$label_entry_limit_enforced,$enforce_date);
		
	}

}
$page_info1 .= "</ul>";
$page_info1 .= "</small></div>";
$page_info1 .= "</div>";
$page_info1 .= "</div>";

$page_info1 .= "<div class=\"col-12 col-lg-6\">";
$page_info1 .= "<div class=\"card h-100 sponsor-card-bg bg-light-subtle text-dark border-secondary-subtle\">";
$page_info1 .= "<div class=\"card-body\"><small>";
$page_info1 .= "<ul class=\"list-unstyled m-0 p-0\">";
$page_info1 .= sprintf("<li><strong>%s:</strong> %s</li>",$label_confirmed_entries,$totalRows_log_confirmed);
if (($totalRows_log - $totalRows_log_confirmed) > 0) $page_info1 .= sprintf("<li class=\"text-danger-emphasis\"><strong>%s:</strong> %s<i class=\"fa fa-exclamation-circle ms-1\"></i></li>",$label_unconfirmed_entries,$totalRows_log - $totalRows_log_confirmed);
if (!$comp_paid_entry_limit) $page_info1 .= sprintf("<li><strong>%s:</strong> %s</li>",$label_unpaid_confirmed_entries,$total_not_paid);
$page_info1 .= sprintf("<li><strong>%s:</strong> %s%s</li>",$label_entry_fees_to_pay,$currency_symbol,number_format($total_to_pay,2));
if ($discount) $page_info1 .= sprintf("<li><strong>%s:</strong> %s%s</li>",ucwords($pay_text_007),$currency_symbol,number_format($_SESSION['contestEntryFeePasswordNum'],2));
$page_info1 .= "</ul>";
$page_info1 .= "</small></div>";
$page_info1 .= "</div>";
$page_info1 .= "</div>";

$page_info1 .= "</div>";

// Build Warnings
$warnings = "";
if (($totalRows_log > 0) && ($action != "print")) {

	$entries_unconfirmed = entries_unconfirmed($_SESSION['user_id']);
	$entries_unconfirmed_sum = array_sum($entries_unconfirmed);

	if (($totalRows_log - $totalRows_log_confirmed) > 0) {
		$warnings .= "<div class=\"alert alert-warning\">";
		$warnings .= sprintf("<span class=\"fa fa-lg fa-exclamation-triangle\"></span> <strong>%s</strong> %s",$brewer_entries_text_001,$brewer_entries_text_002);
		if ($_SESSION['prefsPayToPrint'] == "Y") $warnings .= sprintf(" %s",$brewer_entries_text_003);
		$warnings .= "</div>";
	}

	if (entries_no_special($_SESSION['user_id'])) {
		$warnings .= sprintf("<div class=\"alert alert-warning\"><span class=\"fa fa-lg fa-exclamation-triangle\"></span> <strong>%s</strong> %s</div>",$brewer_entries_text_004,$brewer_entries_text_005);
	}

	if (($_SESSION['prefsPayToPrint'] == "Y") && ($judging_past > 0) && ($registration_open < 2) && (!$disable_pay) && (!$comp_paid_entry_limit)) {
		$warnings .= sprintf("<div class=\"alert alert-warning\"><span class=\"fa fa-lg fa-exclamation-triangle\"></span> <strong>%s!</strong> %s</div>",$label_please_note, $alert_text_085);
	}

}

// Build user's entry information
if ($_SESSION['prefsEval'] == 1) {

	$evals = array();
	// Check which evaluations exist
	$rows_eval_exists = $db_conn->get($prefix."evaluation", null, "DISTINCT eid");
	$totalRows_eval_exists = $db_conn->count;

	if ($totalRows_eval_exists > 0) {
		foreach ($rows_eval_exists as $row_eval_exists) {
			$evals[] = $row_eval_exists['eid'];
		}
	}
		 
}

$disable_label_print = FALSE;
$disable_label_print_count = 0;

// One-time credit balance lookup (not per-row) for the per-row Apply Voucher
// icon below - same balance applies to every entry on this page.
$voucher_apply_available_credits = 0;
if (session_pref_enabled('prefsVouchers', 1)) {
	require_once (LIB.'vouchers.lib.php');
	$voucher_apply_available_credits = voucher_available_credits($_SESSION['user_id'], $prefix, $db_conn);
}

if ($totalRows_log > 0) {

	foreach ($rows_log as $row_log) {

		// include (DB.'styles.db.php');
		$print_forms_link = "";
		$edit_link = "";
		$voucher_apply_link = "";
		$required_info = "";
		$bottles_cans_li = "";
		$collapse_info = "";
		$entry_update_date = "";
		$allergen_info = "";
		$style_disp = "";
		
		if (!empty($row_log['brewUpdated'])) $entry_update_date = getTimeZoneDateTime($_SESSION['prefsTimeZone'], strtotime($row_log['brewUpdated']), $_SESSION['prefsDateFormat'],  $_SESSION['prefsTimeFormat'], "short", "date-time-no-gmt");

		$st_disp_list = style_number_const($row_log['brewCategorySort'],$row_log['brewSubCategory'],$_SESSION['style_set_display_separator'],0);
		if (!empty($st_disp_list)) $style_disp .= $st_disp_list.": ";
		$style_disp .= $row_log['brewStyle'];

		$brewInfo = "";
		if (!empty($row_log['brewInfo'])) {
			if ((($_SESSION['prefsStyleSet'] == "BJCP2021") || ($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) && ($row_log['brewCategorySort'] == "02") && ($row_log['brewSubCategory'] == "A")) $brewInfo .= "<li><strong>".$label_regional_variation.":</strong> ".str_replace("^", " | ", $row_log['brewInfo'])."</li>";
			else $brewInfo .= "<li><strong>".$label_required_info.":</strong> ".str_replace("^", " | ", $row_log['brewInfo'])."</li>";
		}

		if (!empty($brewInfo)) $required_info .= $brewInfo;

		if (!empty($row_log['brewInfoOptional'])) {
			$required_info .= "<li><strong>".$label_optional_info.":</strong> ".$row_log['brewInfoOptional']."</li>";
		}

		$cider_mead_req_info = "";
		if (!empty($row_log['brewMead1'])) $cider_mead_req_info .= "<li><strong>".$label_carbonation.":</strong> ".h(translate_mead_req_value($row_log['brewMead1']))."</li>";
		if (!empty($row_log['brewMead2'])) $cider_mead_req_info .= "<li><strong>".$label_sweetness.":</strong> ".h(translate_mead_req_value($row_log['brewMead2']))."</li>";
		
		if (!empty($row_log['brewSweetnessLevel'])) {

			$sweetness_json = json_decode($row_log['brewSweetnessLevel'],true);
			
			if (json_last_error() === JSON_ERROR_NONE) {

				if (!empty($sweetness_json['OG'])) $cider_mead_req_info .= "<li><strong>".$label_original_gravity.":</strong> ".$sweetness_json['OG']."</li>";
				if (!empty($sweetness_json['FG'])) $cider_mead_req_info .= "<li><strong>".$label_final_gravity.":</strong> ".$sweetness_json['FG']."</li>";

			}
			
			else {
				$cider_mead_req_info .= "<li><strong>".$label_final_gravity.":</strong> ".$row_log['brewSweetnessLevel']."</li>";
			}
		
		}
		
		if (!empty($row_log['brewMead3'])) $cider_mead_req_info .= "<li><strong>".$label_strength.":</strong> ".h(translate_mead_strength_value($row_log['brewMead3']))."</li>";
		if (!empty($cider_mead_req_info)) $required_info .= $cider_mead_req_info;
		if (!empty($row_log['brewABV'])) $required_info .= "<li><strong>".$label_abv.":</strong> ".$row_log['brewABV']."%</li>";

		if (($_SESSION['prefsStyleSet'] == "NWCiderCup") && (!empty($row_log['brewJuiceSource']))) {
		  
			$juice_src_arr = json_decode($row_log['brewJuiceSource'],true);
			$juice_src_disp = "";
			$juice_src_disp_other = "";

			if (is_array($juice_src_arr['juice_src'])) {
				$juice_src_disp .= implode(", ",$juice_src_arr['juice_src']);
				$juice_src_disp .= ", ";
			}

			if ((isset($juice_src_arr['juice_src_other'])) && (is_array($juice_src_arr['juice_src_other']))) {
				$juice_src_disp_other .= implode(", ",$juice_src_arr['juice_src_other']);
				$juice_src_disp_other .= ", ";
			}

			$juice_src_disp = rtrim($juice_src_disp,",");
			$juice_src_disp = rtrim($juice_src_disp,", ");
			$juice_src_disp_other = rtrim($juice_src_disp_other,",");
			$juice_src_disp_other = rtrim($juice_src_disp_other,", ");

			$required_info .= "<li><strong>".$label_juice_source."</strong>: ".$juice_src_disp."</li>";
			$required_info .= "<li><strong>".$label_fruit_add_source."</strong>: ".$juice_src_disp_other."</li>";
		
		}

		if ((!empty($row_log['brewPouring'])) && ((!empty($row_log['brewStyleType'])) && ($row_log['brewStyleType'] == 1))) {
			$pouring_arr = json_decode($row_log['brewPouring'],true);
			$required_info .= "<li><strong>".$label_pouring.":</strong> ".h(translate_pouring_value($pouring_arr['pouring']))."</li>";
			if ((isset($pouring_arr['pouring_notes'])) && (!empty($pouring_arr['pouring_notes']))) $required_info .= "<li><strong>".$label_pouring_notes.":</strong> ".$pouring_arr['pouring_notes']."</li>";
			$required_info .= "<li><strong>".$label_rouse_yeast.":</strong> ".h(translate_pouring_rouse_value($pouring_arr['pouring_rouse']))."</li>";
		}

		$bottle_num_required = max(1, (int)($_SESSION['jPrefsBottleNum'] ?? 0));

		if (!empty($row_log['brewBottlesPromised'])) {
			if ($row_log['brewBottlesPromised'] == $_SESSION['jPrefsBottleNum']) $bottles_cans_li = sprintf("<li><strong>%s:</strong> %s<i class=\"fa fa-fw fa-lg fa-check text-success ms-1\"></i></li>", $label_bottles_cans, $row_log['brewBottlesPromised']);
			else  $bottles_cans_li = sprintf("<li><strong>%s:</strong> %s<a class=\"hide-loader\" href=\"#entries\" data-bs-toggle=\"tooltip\" data-bs-title=\"".sprintf($label_bottles_required_help, $bottle_num_required)."\"><i class=\"fa fa-fw fa-exclamation-circle text-danger ms-1\"></i></a></li>", $label_bottles_cans, $row_log['brewBottlesPromised']);
		}

		if (!empty($row_log['brewPossAllergens'])) {
			$allergen_info .= $label_possible_allergens.": ".$row_log['brewPossAllergens'];
		}

		if (!empty($row_log['brewPackaging'])) $required_info .= "<li><strong>".$label_packaging.":</strong> ".$packaging_display[$row_log['brewPackaging']]."</li>";

		$entry_number = sprintf("%06s",$row_log['id']);
		$judging_number = sprintf("%06s",$row_log['brewJudgingNumber']);

		$entry_style = $row_log['brewCategorySort']."-".$row_log['brewSubCategory'];
		$entry_name = html_entity_decode($row_log['brewName'],ENT_QUOTES|ENT_XML1,"UTF-8");
	    $entry_name = htmlentities($entry_name,ENT_QUOTES|ENT_SUBSTITUTE|ENT_HTML5,"UTF-8");

		// Build Entry Table Body and Cards
	    $entry_tr_style = "";
		if ((check_special_ingredients($entry_style,$_SESSION['prefsStyleSet'])) && ($row_log['brewInfo'] == "") && ($action != "print")) $entry_tr_style = "warning";
		if ((is_array($entries_unconfirmed)) && (in_array($row_log['id'],$entries_unconfirmed))) $entry_tr_style = "warning";

		// Data-completeness flag, not a judging-eligibility one - e.g. an entry submitted
		// before BJCP2026 made mead Sweetness required. Shared with admin/entries.admin.php,
		// eval/scoresheet.eval.php, and pub/eval_scoresheet.pub.php via one helper function.
		$missing_mead_info = entry_missing_required_mead_info($row_log, $_SESSION['prefsStyleSet']);

		$entry_output .= "<tr class=\"bg-".$entry_tr_style."\">";
		$entry_output .= "<td class=\"\">";
		$entry_output .= $entry_number;
		$entry_output .= "</td>";
		
		$scoresheet = FALSE;
		$scoresheet_es = FALSE;
		$scoresheet_pdf = FALSE;
		$scoresheet_link = "";
		$scoresheet_link_eval = "";

		// $user_has_scoresheet (computed once in list.pub.php, which is the only
		// place this file is ever included from) is FALSE only when none of the
		// user's entries have a scoresheet at all - skips the in_array()/
		// file_exists() checks below for every row in that case, with no change
		// in what renders, since they'd all come up empty anyway.
		if (($show_scoresheets) && ($user_has_scoresheet)) {

			if ($_SESSION['prefsEval'] == 1) {
						
				if (in_array($row_log['id'], $evals)) {

					if ($_SESSION['prefsStyleSet'] == "BJCP2025") {
					    $first_character = mb_substr($row_log['brewCategorySort'], 0, 1);
					    if ($first_character == "C") $chosen_style_set = "BJCP2025";
					    else $chosen_style_set = "BJCP2021";
					}

					elseif ($_SESSION['prefsStyleSet'] == "BJCP2026") {
					    $first_character = mb_substr($row_log['brewCategorySort'], 0, 1);
					    if ($first_character == "M") $chosen_style_set = "BJCP2026";
					    elseif ($first_character == "C") $chosen_style_set = "BJCP2025";
					    else $chosen_style_set = "BJCP2021";
					}

					else $chosen_style_set = $_SESSION['prefsStyleSet'];

					// A custom style is tagged with the literal active style set at creation time
					// (process_styles.inc.php), never with the cider-only BJCP2025 exception applied
					// above - so a custom (non-cider) style added while BJCP2025 was active never
					// matches $chosen_style_set here. Admit brewStyleOwn='custom' as a fallback, same
					// as the already-correct lookup in process_brewing.inc.php.
					//
					// AABC2025 is itself a cascade: cider styles are tagged AABC2025, everything
					// else is still tagged AABC2022 (see constants.inc.php's own AABC2025 cascade
					// condition). Cider's numbering was fully reused/renumbered for 2025 (the same
					// group/num that held an old AABC2022 cider style can hold a different AABC2025
					// one), so a plain version OR can match the wrong, superseded row - disambiguate
					// by brewStyleType via style_set_cascade_where(), same as its own condition.
					if ($_SESSION['prefsStyleSet'] == "AABC2025") {
						list($cascade_where, $cascade_params) = style_set_cascade_where("AABC2025");
						$db_conn->where("(".$cascade_where.") AND brewStyleGroup = ? AND brewStyleNum = ?", array_merge($cascade_params, array($row_log['brewCategorySort'], $row_log['brewSubCategory'])));
					}
					else $db_conn->where("(brewStyleVersion = ? OR brewStyleOwn = ?) AND brewStyleGroup = ? AND brewStyleNum = ?", array($chosen_style_set, "custom", $row_log['brewCategorySort'], $row_log['brewSubCategory']));
					$row_style = $db_conn->getOne($prefix."styles", "id,brewStyleType");

					$scoresheet = TRUE;
					$scoresheet_es = TRUE;
					$print_link = $base_url."includes/output.inc.php?section=evaluation&amp;go=default&amp;view=all&amp;id=".$row_log['id'];
					$scoresheet_link_eval = "<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"".$print_link."\" data-bs-toggle=\"tooltip\" data-bs-placement=\"top\" title=\"".$brewer_entries_text_025." &ndash; &ldquo;".$entry_name.".&rdquo;\"><i class=\"fa fa-lg fa-file-text me-1\"></i></a>&nbsp;&nbsp;";
				
				}
			
			}
			
			// Check whether scoresheet file exists, and, if so, provide link.
			$scoresheet_file_name_entry = sprintf("%06s",$entry_number).".pdf";
			$scoresheet_file_name_judging = strtolower($judging_number).".pdf";
			$scoresheetfile_entry = USER_DOCS.$scoresheet_file_name_entry;
			$scoresheetfile_judging = USER_DOCS.$scoresheet_file_name_judging;

			if ((file_exists($scoresheetfile_entry)) && ($_SESSION['prefsDisplaySpecial'] == "E")) $scoresheet_file_name = $scoresheet_file_name_entry;
			elseif ((file_exists($scoresheetfile_judging)) && ($_SESSION['prefsDisplaySpecial'] == "J")) $scoresheet_file_name = $scoresheet_file_name_judging;
			else $scoresheet_file_name = "";

			if (!empty($scoresheet_file_name)) {

				/**
				 * The pseudo-random number and the corresponding name of the 
				 * temporary file are defined each time. The temporary file is created
				 * only when the user selects the icon to access the scoresheet.
				 */

				$scoresheet = TRUE;
				$random_num_str = random_generator(8,2);
				$random_file_name = $random_num_str.".pdf";
				$scoresheet_random_file_relative = "user_temp/".$random_file_name;
				$scoresheet_random_file = USER_TEMP.$random_file_name;
				$scoresheet_random_file_html = $base_url.$scoresheet_random_file_relative;

				if (($scoresheet) && (!empty($scoresheet_file_name))) {
					$scoresheet_link .= "<a target=\"_blank\" class=\"hide-loader\" href=\"".$base_url."includes/output.inc.php?section=scoresheet";
					$scoresheet_link .= "&amp;scoresheetfilename=".urlencode(obfuscateURL($scoresheet_file_name,$_SESSION['encryption_key']));
					$scoresheet_link .= "&amp;randomfilename=".urlencode(obfuscateURL($random_file_name,$_SESSION['encryption_key']))."&amp;download=true";
					$scoresheet_link .= sprintf("\" data-bs-toggle=\"tooltip\" title=\"%s &ldquo;".$entry_name."&rdquo;.\" data-download=\"true\">",$brewer_entries_text_006);
					$scoresheet_link .= "<span class=\"fa fa-lg fa-file-pdf me-1\"></a>&nbsp;&nbsp;";
				}
			
			}

			/**
			 * Clean up temporary scoresheets created for other brewers, 
			 * when they are at least 1 minute old (just to avoid 
			 * problems when two entrants try accessing their scoresheets 
			 * at practically the same time, and clean up previously 
			 * created scoresheets for the same brewer, regardless of 
			 * how old they are.
			 */

			$tempfiles = is_dir(USER_TEMP) ? array_diff(scandir(USER_TEMP), array('..', '.', '.gitkeep')) : array();
			
			foreach ($tempfiles as $file) {
				
				// file_exists() guards against a file already removed by the other block below -
				// both check "older than a minute" independently, so an old file satisfies both.
				if (!empty($scoresheet_file_name_judging)) {
					if ((file_exists(USER_TEMP.$file)) && ((filectime(USER_TEMP.$file) < time() - 1*60) || ((strpos($file, $scoresheet_file_name_judging) !== FALSE)))) {
						unlink(USER_TEMP.$file);
					}
				}

				if (!empty($scoresheet_file_name_entry)) {
					if ((file_exists(USER_TEMP.$file)) && ((filectime(USER_TEMP.$file) < time() - 1*60) || ((strpos($file, $scoresheet_file_name_entry) !== FALSE)))) {
						unlink(USER_TEMP.$file);
					}
				}

			}
		
		}

		if ($show_scores) {
			$entry_output .= "<td class=\"\">";
			$entry_output .= $judging_number;
			$entry_output .= "</td>";
		}

		// Brew Name
		$entry_output .= "<td>";
		$entry_output .= "<div class=\"mb-2\">";
		$entry_output .= $entry_name;
		

		if ((!empty($required_info)) || (!empty($bottles_cans_li))) {
			$entry_output .= " <a class=\"hide-loader d-print-none\" role=\"button\" data-bs-toggle=\"collapse\" href=\"#collapseEntryInfo".$row_log['id']."\" aria-expanded=\"false\" aria-controls=\"collapseEntryInfo".$row_log['id']."\"><span class=\"fa fa-info-circle\"></span></a> ";
			$entry_output .= "<div class=\"mt-2 mb-0 collapse d-print-none\" id=\"collapseEntryInfo".$row_log['id']."\">";
			$entry_output .= "<div class=\"small border-info bg-info-subtle text-info-emphasis card card-body pb-0 mb-0\">";
			$entry_output .= "<ul class='list-unstyled'>";
	    	$entry_output .= $required_info . $bottles_cans_li;
	    	$entry_output .= "</ul>";
	    	$entry_output .= "</div>";
	    	$entry_output .= "</div>";
		}

		if (!empty($row_log['brewCoBrewer'])) $entry_output .= sprintf("<div class=\"m-0 p-0\"><em class=\"small\">%s: %s</em></div>",$label_cobrewer,$row_log['brewCoBrewer']);

		$entry_output .= "</div>";

		if (!empty($allergen_info)) {
			$entry_output .= "<div style=\"padding: .6em\" class=\"badge text-bg-danger fw-semibold lh-sm text-wrap\">";
			$entry_output .= $allergen_info;
	    	$entry_output .= "</div>";
		}

		if (!empty($missing_mead_info)) {
			$entry_output .= "<div style=\"padding: .6em\" class=\"mt-1 badge text-bg-warning fw-semibold lh-sm text-wrap\">";
			$entry_output .= sprintf($label_mead_info_missing, mead_missing_label_list($missing_mead_info));
	    	$entry_output .= "</div>";
		}

		/*
		$entry_output .= "<div class=\"d-lg-none card card-body mt-2 d-print-none\">";
		$entry_output .= "<p class=\"small\">";
		$entry_output .= $label_entry_number.": ".$entry_number."<br>";

		if ($show_scores) {
			$entry_output .= $label_judging_number.": ".$judging_number."<br>";
			if (minibos_check($row_log['id'],$judging_scores_db_table)) $entry_output .= "<br>".$label_mini_bos." <i class=\"fa fa-sm fa-check text-success\"></i>";
		}

		else {
			if ($row_log['brewConfirmed'] == 0) $entry_output .= "<br><span class=\"text-danger\">".$label_confirmed." <i class=\"fa fa-sm fa-times\"></i></span>";
			else $entry_output .= "<br><span class=\"text-success\">".$label_confirmed." <i class=\"fa fa-fw fa-check\"></i></span>";
			if ($row_log['brewPaid'] == 0) $entry_output .= "<br><span class=\"text-danger\">".$label_paid." <i class=\"fa fa-sm fa-times\"></i></span>";
			else $entry_output .= "<br><span class=\"text-success\">".$label_paid." <i class=\"fa fa-sm fa-fw fa-check\"></i></span>";
			if ($row_log['brewReceived'] == 0) $entry_output .= "<br><span class=\"text-danger\">".$label_received." <i class=\"fa fa-sm fa-times\"></i></span>";
			else $entry_output .= "<br><span class=\"text-success\">".$label_received." <i class=\"fa fa-sm fa-fw fa-check\"></i></span>";
		}
		
		if (!empty($row_log['brewUpdated'])) $entry_output .= "<br>".$label_updated." ".$entry_update_date;
		$entry_output .= "</p>";
		$entry_output .= "</div>";
		*/
		$entry_output .= "</td>";

		// Style
		$entry_output .= "<td class=\"\">";

		$entry_output .= "<span class=\"visually-hidden\">".$entry_style."</span>";
		$entry_output .= $style_disp;
		
		if (empty($row_log['brewCategorySort'])) $entry_output .= sprintf("<strong class=\"text-danger\">%s</strong>",$brewer_entries_text_007);

		$entry_output .= "</td>";

		if (!$show_scores) {
			$entry_output .= "<td class=\"\" nowrap>";
			if ($row_log['brewConfirmed'] == "0")  $entry_output .= "<span class=\"fa fa-lg fa-exclamation-circle text-danger\"></span>";
			elseif ((check_special_ingredients($entry_style,$_SESSION['prefsStyleSet'])) && ($row_log['brewInfo'] == "")) $entry_output .= "<span class=\"fa fa-lg fa-exclamation-circle text-danger\"></span>";
			else $entry_output .= yes_no($row_log['brewConfirmed'],$base_url,1);
			$entry_output .= "</td>";

			$entry_output .= "<td class=\"\" nowrap>";
			$entry_output .= yes_no($row_log['brewPaid'],$base_url,1);
			$entry_output .= "</td>";

			$entry_output .= "<td class=\"\" nowrap>";
			$entry_output .= yes_no($row_log['brewReceived'],$base_url,1);
			$entry_output .= "</td>";

			$entry_output .= "<td class=\"\" nowrap>";
			if (!empty($row_log['brewUpdated'])) $entry_output .= "<span class=\"visually-hidden\">".strtotime($row_log['brewUpdated'])."</span>".$entry_update_date; else $entry_output .= "&nbsp;";
			$entry_output .= "</td>";


			$multi_print_link = "";

			if (($print_bottle_labels) && (!$judging_started) && ($registration_open < 2)) {
				$entry_output .= "<td class=\"d-print-none\">";
				
				if (((pay_to_print($_SESSION['prefsPayToPrint'],$row_log['brewPaid'])) && (!$comp_paid_entry_limit)) || (($comp_paid_entry_limit) && ($row_log['brewPaid'] == 1))) {
					$multi_print_link .= "<input class=\"form-check-input entry-print\" name=\"id[]\" type=\"checkbox\" value=\"".$row_log['id']."\">";
				}

				else {
					$multi_print_link .= "<input class=\"form-check-input\" type=\"checkbox\" value=\"\" disabled>";
					$disable_label_print_count += 1;
				}

				$entry_output .= "<div class=\"form-check form-check-inline\">";
				$entry_output .= $multi_print_link;
				//$entry_output .= "<label class=\"form-check-label\" ></label></div>";
				$entry_output .= "</td>";
			}

		}

		// Display if Closed, Judging Dates have passed, winner display is enabled, and the winner display delay time period has passed
		if ($show_scores) {

			$score = score_check($row_log['id'],$judging_scores_db_table);

			if ($_SESSION['prefsDisplayTableAwards'] == 1) {

				$medal_winner = winner_check($row_log['id'],$judging_scores_db_table,$judging_tables_db_table,$brewing_db_table,$_SESSION['prefsWinnerMethod']);

				$winner_place = strpos($medal_winner, ':');
				$winner_place = substr($medal_winner, 0, $winner_place);
				if (preg_match("~[0-9]+~", $medal_winner)) {
					$winner_place = preg_replace("/[^0-9\s.-]/", "", $winner_place);
				}

				$entry_mini_bos = FALSE;
				if (minibos_check($row_log['id'],$judging_scores_db_table)) $entry_mini_bos = TRUE;

			}
			else {
				$medal_winner = "";
				$winner_place = "";
				$entry_mini_bos = FALSE;
			}

			$entry_output .= "<td>";
			$entry_output .= $score;
			$entry_output .= "</td>";

			if ($_SESSION['prefsDisplayTableAwards'] == 1) {

				$entry_output .= "<td>";
				if ($entry_mini_bos) {
					if ($action != "print") $entry_output .= "<span class =\"fa fa-lg fa-check text-success\"></span>";
					else $entry_output .= $label_yes;
				}
				else $entry_output .= "&nbsp;";
				$entry_output .= "</td>";

				$entry_output .= "<td>";
				$entry_output .= $medal_winner;
				$entry_output .= "</td>";

			}

		}

		// Build Actions Links
		// Edit
		if (($row_log['brewCategory'] < 10) && (preg_match("/^[[:digit:]]+$/",$row_log['brewCategory']))) $brewCategory = "0".$row_log['brewCategory'];
		else $brewCategory = $row_log['brewCategory'];

		// Use the calendar-only entry window state here, not $entry_window_open - that global gets
		// forced to "closed" (2) once the competition-wide entry cap is reached, which is meant to
		// stop new submissions, not demote an existing entry's edit eligibility to the (often
		// earlier) drop-off/shipping-based edit deadline. See includes/constants.inc.php.
		if ((($entry_window_open_calendar == 1) && ($row_log['brewReceived'] == 0)) || (($entry_window_open_calendar != 1) && ($row_log['brewReceived'] == 0) && (time() < $entry_edit_deadline))) {

			$edit_link .= "<a role=\"button\" href=\"".$base_url."index.php?section=brew&amp;action=edit&amp;id=".$row_log['id'];
			if ($row_log['brewConfirmed'] == 0) $edit_link .= "&amp;msg=1-".$brewCategory."-".$row_log['brewSubCategory'];
			$edit_link .= "&amp;view=".$brewCategory."-".$row_log['brewSubCategory'];
			$edit_link .= "\" data-bs-toggle=\"tooltip\" title=\"Edit ".$entry_name."\">";
			$edit_link .= "<i class=\"fa fa-fw fa-lg fa-pencil\"></i>";
			$edit_link .= "</a>";

		}

		else $edit_link .= "<a class=\"hide-loader\" role=\"button\" data-bs-toggle=\"tooltip\" data-bs-title=\"".$brewer_entries_text_020."\" data-bs-placement=\"top\" data-bs-container=\"body\"><i class=\"fa fa-fw fa-lg fa-pencil text-muted\"></i></a>";

		// Print Forms
		$alt_title = "";
		$alt_title .= "Print ";
		if ((!NHC) && (($_SESSION['prefsEntryForm'] == "B") || ($_SESSION['prefsEntryForm'] == "M") || ($_SESSION['prefsEntryForm'] == "U") || ($_SESSION['prefsEntryForm'] == "N"))) $alt_title .= sprintf("%s ",$brewer_entries_text_008);
		$alt_title .= sprintf("%s ",$brewer_entries_text_009);
		$alt_title .= "for ".$entry_name;

		if (($print_bottle_labels) && (!$judging_started)) {

			if (((pay_to_print($_SESSION['prefsPayToPrint'],$row_log['brewPaid'])) && (!$comp_paid_entry_limit)) || (($comp_paid_entry_limit) && ($row_log['brewPaid'] == 1))) {
					
					$print_forms_link .= "<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"".$base_url."includes/output.inc.php?section=entry-form&amp;action=print&amp;";
					$print_forms_link .= "id=".$row_log['id'];
					$print_forms_link .= "&amp;bid=".$_SESSION['user_id'];
					$print_forms_link .= "\" data-bs-toggle=\"tooltip\" title=\"".$alt_title."\">";
					$print_forms_link .= "<span class=\"fa fa-lg fa-print\"></span></a>&nbsp;&nbsp;";

			}

			else {
					$print_forms_link .= "<a class=\"hide-loader\" role=\"button\" data-bs-toggle=\"tooltip\" data-bs-title=\"";
					if ($comp_paid_entry_limit) $print_forms_link .= $brewer_entries_text_019." ".$pay_text_034;
					else $print_forms_link .= $brewer_entries_text_018;
					$print_forms_link .= "\" data-bs-placement=\"top\" data-bs-container=\"body\"><i class=\"fa fa-lg fa-print text-muted me-1\"></i></a>";
				
			
			}

		}

		if ($comp_entry_limit) $warning_append = sprintf("\n%s",$brewer_entries_text_011); else $warning_append = "";

		$delete_alt_title = sprintf("%s %s",$label_delete, $entry_name);
		$delete_warning = sprintf("%s %s? %s.",$label_delete, $entry_name, $label_undone);
		
		// Calendar-only state, same reasoning as the edit link above - a reached entry-limit cap
		// shouldn't demote an existing entry's delete eligibility to the edit deadline.
		if ((($entry_window_open_calendar == 1) && ($row_log['brewReceived'] == 0)) || (($entry_window_open_calendar != 1) && ($row_log['brewReceived'] == 0) && (time() < $entry_edit_deadline))) {
			$delete_link = sprintf("<a class=\"hide-loader\" role=\"button\" data-bs-toggle=\"tooltip\" title=\"%s\" data-confirm-title=\"%s\" data-confirm-cancel=\"%s\" data-confirm-proceed=\"%s\" href=\"%s\" data-confirm=\"%s.\"><i class=\"fa fa-fw fa-lg fa-trash-can\"></i></a>",$delete_alt_title,$label_please_confirm,$label_cancel,$label_delete,$base_url."includes/process.inc.php?section=".$section."&amp;go=".$go."&amp;dbTable=".$brewing_db_table."&amp;action=delete&amp;id=".$row_log['id'],$delete_warning);
		}

		else {
			$delete_link = sprintf("<a class=\"hide-loader\" role=\"button\" data-bs-toggle=\"tooltip\" data-bs-placement=\"top\" data-bs-title=\"%s\"><i class=\"fa fa-fw fa-lg fa-trash-can text-muted\"></i></a>",$brewer_entries_text_015);
		}

		// Apply Voucher - spends one banked credit to mark this single unpaid
		// entry paid. Posts to a shared hidden form (added once below the
		// entries table/cards) instead of navigating via a bare GET href -
		// this spends a credit and flips brewPaid, so it needs this page's
		// own CSRF token the same way every other state-changing action
		// here already gets one, rather than the bare-GET-icon-link
		// convention this originally shipped with (which carried no CSRF
		// protection at all, since process.inc.php's token check only runs
		// for POST). Not wired through js_source/app.pub.js's shared
		// a[data-confirm] handler, since that handler only ever navigates
		// via the link's own href and has no support for submitting a form.
		if (($voucher_apply_available_credits > 0) && ($row_log['brewPaid'] != 1)) {
			$voucher_apply_warning = sprintf("%s %s", sprintf($voucher_text_004, $entry_name), $label_undone);
			$voucher_apply_link = sprintf("<a class=\"hide-loader me-1 voucher-apply-trigger\" role=\"button\" href=\"javascript:void(0);\" data-bs-toggle=\"tooltip\" title=\"%s\" data-voucher-entry-id=\"%d\" data-voucher-confirm=\"%s\"><i class=\"fa fa-fw fa-lg fa-ticket\"></i></a>", $label_apply_voucher." - ".$entry_name, (int)$row_log['id'], $voucher_apply_warning);
		}

		$entry_output .= "<td nowrap class=\"d-print-none\">";

		if ($scoresheet) {
			if (!empty($scoresheet_link_eval)) $entry_output .= $scoresheet_link_eval;
			if (!empty($scoresheet_link)) $entry_output .= $scoresheet_link;
		}

		// If no judging date specified or if a judging start date/time has not past
		// Suspend edit and delete as it may affect judging

		if ($judging_started) {
			$edit_link = "<a class=\"hide-loader\" role=\"button\" data-bs-toggle=\"tooltip\" data-bs-title=\"".$brewer_entries_text_020."\" data-bs-placement=\"top\" data-bs-container=\"body\"><i class=\"fa fa-lg fa-pencil text-muted\"></i></a>";
			$entry_output .= "<span class=\"me-1\">".$edit_link."</span>";
			
			$delete_link = sprintf("<a class=\"hide-loader\" role=\"button\" data-bs-toggle=\"tooltip\" data-bs-placement=\"top\" title=\"%s\"><i class=\"fa fa-lg fa-trash-can text-muted\"></i></a>",$brewer_entries_text_015);
			$entry_output .= "<span class=\"me-1\">".$delete_link."</span>";
		}

		// If a judging date has not passed yet
		else {

			if (!$show_scores) {
				$entry_output .= "<span class=\"me-1\">".$edit_link."</span>";
				if (!$judging_started) $entry_output .= "<span class=\"me-1\">".$print_forms_link."</span>";
			}

			// A paid entry (where there's an entry fee) can't be deleted by the brewer - reassign
			// $delete_link itself, not just $entry_output, since the card view below reuses
			// $delete_link too. Applies whenever deletion is otherwise being considered, not just
			// while the entry window is open - a paid entry shouldn't become self-deletable just
			// because it's now being evaluated against the edit-deadline fallback above instead.
			if (($row_log['brewPaid'] == 1) && ($_SESSION['contestEntryFee'] > 0)) {
				$delete_link = sprintf("<a class=\"hide-loader\" role=\"button\" data-bs-toggle=\"tooltip\" data-bs-placement=\"top\" title=\"%s\"><i class=\"fa fa-lg fa-trash-can text-muted\"></i></a>",$brewer_entries_text_015);
			}

			if (!empty($voucher_apply_link)) $entry_output .= "<span class=\"me-1\">".$voucher_apply_link."</span>";
			$entry_output .= "<span class=\"me-1\">".$delete_link."</span>";			

		}

		$scoresheet_mixed = "";
		if (($scoresheet_es) && ($scoresheet_pdf)) { 
			$scoresheet_mixed .= sprintf("<a class=\"hide-loader\" role=\"button\" data-bs-toggle=\"tooltip\" data-bs-placement=\"top\" data-bs-title=\"%s\"><i class=\"fa fa-question-circle text-muted\"></i></a>",$brewer_entries_text_026);
			$entry_output .= $scoresheet_mixed;
		}


		$entry_output .= "</td>";
		$entry_output .= "</tr>";

		// Card Output
		$entry_output_cards .= "<div class=\"col\">";
		$entry_output_cards .= "<div class=\"card h-100 sponsor-card-bg bg-light-subtle border-secondary-subtle reveal-element\">";
		$entry_output_cards .= "<div class=\"card-header bg-dark border-dark pt-3 pb-3\">";

		if (!empty($medal_winner)) $entry_output_cards .= "<div class=\"position-absolute top-0 start-50 translate-middle badge bg-black border border-secondary text-white rounded-pill winner-place-pill\"><span class=\"fw-normal\"> ".display_place($winner_place,2)."</span></div>";

		if (empty($row_log['brewCategorySort'])) $style_disp = sprintf("<span class=\"text-danger\">%s</span>", $brewer_entries_text_007);
		
		//if (!empty($required_info)) $entry_output_cards .= "<a class=\"hide-loader small\" role=\"button\" data-bs-toggle=\"collapse\" href=\"#collapseEntryInfo".$row_log['id']."-card\" aria-expanded=\"false\" aria-controls=\"collapseEntryInfo".$row_log['id']."\"><i class=\"fa fa-info-circle me-2\"></i></a>";
		$entry_output_cards .= "<span class=\"text-white m-0 ps-0 pe-0 pt-2 py-2 fs-5 fw-bolder\">".$entry_name."</span>";
		$entry_output_cards .= "</div>";
		$entry_output_cards .= "<div class=\"card-header bg-secondary-subtle pt-2 pb-2\">";
		$entry_output_cards .= "<span class=\"m-0 ps-0 pe-0 fs-6 fw-bold text-secondary-emphasis\">".$style_disp."</span>";
		$entry_output_cards .= "</div>";
		
		$entry_output_cards .= "<div class=\"card-body\">";
		//$entry_output_cards .= "<header class=\"sponsor-header\"><small>".$style_disp."</small></header>";

		/*
		$entry_output_cards .= "<div class=\"mt-2 collapse\" id=\"collapseEntryInfo".$row_log['id']."-card\">";
		$entry_output_cards .= "<div class=\"small border-info bg-info-subtle text-info-emphasis card card-body \">";
		$entry_output_cards .= "<small>";
		$entry_output_cards .= "<ul class=\"list-unstyled\">";
    	$entry_output_cards .= $required_info;
    	$entry_output_cards .= "</ul>";
    	$entry_output_cards .= "</small>";
    	$entry_output_cards .= "</div>";
    	$entry_output_cards .= "</div>";
    	*/

		// Entry Info
		$entry_output_cards .= "<small>";
		$entry_output_cards .= "<ul class=\"list-unstyled\">";
		$entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>", $label_entry_number, $entry_number);
		if (!empty($row_log['brewCoBrewer'])) $entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>",$label_cobrewer,$row_log['brewCoBrewer']);

		if (($scoresheet) || ($show_scores)) $entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>",$label_judging_number, $judging_number);

		if ($show_scores) {
			if (!empty($medal_winner)) $entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>",str_replace("?", "", $label_winner), str_replace(":", " -", $medal_winner));
			// $entry_output_cards .= "<li><hr class=\"mt-1 mb-1\"></li>";
		}

		// Scoresheet availability is gated independently of $show_scores (it can release
		// before official results/scores), so this can't rely on $score above, which is
		// only ever computed inside if ($show_scores) - look it up fresh here instead.
		if ($scoresheet) {
			$scoresheet_score = score_check($row_log['id'],$judging_scores_db_table);
			$entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>",$label_score, $scoresheet_score);
			if (minibos_check($row_log['id'],$judging_scores_db_table)) $entry_output_cards .= sprintf("<li><strong>%s:</strong> <i class=\"fa fa-sm fa-check text-success\"></i></li>",$label_mini_bos);
			$entry_output_cards .= sprintf("<li><strong>%s:</strong> %s%s %s</li>", $label_scoresheet, $scoresheet_link_eval, $scoresheet_link, $scoresheet_mixed);
		}

		$entry_output_cards .= $required_info;

		if (!$show_scores) {
			$entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>", $label_updated, $entry_update_date);
			if ((is_array($entries_unconfirmed)) && (in_array($row_log['id'],$entries_unconfirmed))) $entry_output_cards .= sprintf("<li class=\"text-danger\"><strong>%s:</strong> %s</li>", $label_confirmed, yes_no($row_log['brewConfirmed'],$base_url,4));
			else $entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>", $label_confirmed, yes_no($row_log['brewConfirmed'],$base_url,4));
			$entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>", $label_paid, yes_no($row_log['brewPaid'],$base_url,4));
			$entry_output_cards .= sprintf("<li><strong>%s:</strong> %s</li>", $label_received, yes_no($row_log['brewReceived'],$base_url,4));
			$entry_output_cards .= $bottles_cans_li;
			if (!empty($allergen_info)) {
				$entry_output_cards .= "<div style=\"padding: .6em\" class=\"mt-2 badge text-bg-danger text-wrap\">";
				$entry_output_cards .= $allergen_info;
		    	$entry_output_cards .= "</div>";
			}
		}

		// Unlike the allergen notice above (pre-results only), a missing-required-mead-info
		// gap is a data-completeness issue relevant to the brewer whether or not results have
		// been released yet, so this renders unconditionally rather than nested in !$show_scores.
		if (!empty($missing_mead_info)) {
			// text-wrap added (missing from the allergen badge above, which this was modeled
			// on) - a Bootstrap 5 .badge defaults to white-space:nowrap, and this message
			// runs noticeably longer than the allergen badge's typical content, so without it
			// the badge overflows the card instead of wrapping onto multiple lines.
			$entry_output_cards .= "<div style=\"padding: .6em\" class=\"mt-2 badge text-bg-warning text-wrap\">";
			$entry_output_cards .= sprintf($label_mead_info_missing, mead_missing_label_list($missing_mead_info));
	    	$entry_output_cards .= "</div>";
		}
		
		$entry_output_cards .= "</ul>";
		$entry_output_cards .= "</small>";

		$entry_output_cards .= "</div>"; // End of card-body

		if (!$show_scores) {

			// Buttons in Footer
			$entry_output_cards .= "<div class=\"card-footer\" style=\"border:none; background-color: inherit;\">";
			$entry_output_cards .= "<div class=\"row\">";

			// Edit Button
			$entry_output_cards .= "<div class=\"col-4\">";
			$entry_output_cards .= sprintf("<div class=\"text-center\">%s</div>", $edit_link);
			$entry_output_cards .= "</div>";

			// -- Print Button
			$entry_output_cards .= "<div class=\"col-4\">";
			if (!$judging_started) {
				if ($print_bottle_labels) $entry_output_cards .= sprintf("<div class=\"text-center\"><i class=\"fa fa-fw fa-lg fa-print me-1\"></i>%s</div>", $multi_print_link);
				else $entry_output_cards .= sprintf("<div class=\"text-center\">%s</div>", $print_forms_link);
			}
			$entry_output_cards .= "</div>";

			// -- Delete Button
			$entry_output_cards .= "<div class=\"col-4\">";
			$entry_output_cards .= sprintf("<div class=\"text-center\">%s%s</div>", (!empty($voucher_apply_link)) ? " ".$voucher_apply_link : "", $delete_link);
			$entry_output_cards .= "</div>";
								
			$entry_output_cards .= "</div>"; // end row
			$entry_output_cards .= "</div>"; // end of footer

		}

		$entry_output_cards .= "</div>"; // end card
		$entry_output_cards .= "</div>"; // end col

	}

	if ($disable_label_print_count > 0) $disable_label_print = TRUE;

} // end if ($totalRows_log > 0)

// --------------------------------------------------------------
// Display
// --------------------------------------------------------------
echo $header1_1;

// Display Warnings and Entry Message
if (($totalRows_log > 0) && ($action != "print")) {
	echo $warnings;
}

// Display links and other information
if (($action != "print") && ($entry_window_open > 0)) {
	if (($totalRows_log == 0) && ($entry_window_open >= 1)) echo sprintf("<p>%s</p>",$brewer_entries_text_014);
	if (!$show_scores) echo $page_info1; 
}
	
if (($totalRows_log > 0) && ($entry_window_open >= 1)) {

?>

<form name="form1" method="post" action="<?php echo $base_url; ?>includes/output.inc.php?section=entry-form-multi" target="_blank" class="hide-loader-form-submit">

	<div class="row g-2 d-print-none mb-3 reveal-element">
		<div class="col-sm-12 col-md-3">
			<div class="d-grid mb-1">
				<?php 
				
				if (($show_scores) && ($totalRows_log > 0)) {
					$link_results_export = $base_url."includes/output.inc.php?section=export-personal-results&amp;id=".$_SESSION['user_id'];
					echo sprintf("<a href=\"%s\" class=\"btn btn-success\" target=\"_blank\"><i class=\"fa fa-lg fa-file-csv me-2\"></i>%s</a>",$link_results_export, $label_results_export_personal);
				}  

				if (!$show_scores) { ?>
				<a class="btn btn-primary <?php echo $add_entry_button_disable; ?>" href="<?php echo $add_entry_link; ?>"><i class="fa fa-plus-circle me-2"></i><?php echo $label_add_entry; ?></a>
				<?php } ?>
			</div>
		</div>
		<?php if (!$show_scores) { ?>
		<div class="col-sm-12 col-md-3">
			<div class="d-grid mb-1">
				<?php echo $pay_button; ?>
			</div>
		</div>
		<div class="col-sm-12 col-md-3">
			<div class="d-grid mb-1">
			<?php if (!$show_scores) { ?>
				<span id="btn-tooltip" class="d-block" tabindex="0" data-bs-toggle="popover" data-bs-container="body" data-bs-trigger="hover focus" data-bs-placement="auto" data-bs-title="<?php echo $brewer_entries_text_024; ?>" data-bs-html="true" data-bs-content="<?php echo $brewer_entries_text_027; ?>" data-content-disabled="<?php echo htmlspecialchars($brewer_entries_text_027, ENT_QUOTES, 'UTF-8'); ?>" data-content-enabled="<?php echo htmlspecialchars(sprintf("%s %s",$brewer_entries_text_023,$bottle_labels_008), ENT_QUOTES, 'UTF-8'); ?>">
					<button type="submit" id="btn" class="btn btn-primary w-100" disabled><i class='fa fa-print me-2'></i><?php echo $brewer_entries_text_024; ?></button>
				</span>
			<?php } ?>
			</div>
		</div>
		<?php } ?>
		<div class="col-sm-12 col-md-3 ms-auto">
			<div class="d-grid mb-1">
				<div class="btn-group" role="group"><button id="toggle-entry-cards" class="btn btn-primary" type="button"><i class="fa fa-lg fa-th-large"></i></button><button id="toggle-entry-table" class="btn btn-primary" type="button"><i class="fa fa-lg fa-list"></i></button>
				</div>
			</div>
		</div>
	</div>

	
	<div id="entry-cards" class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-4 g-2 mb-4 d-print-none">
		<?php echo $entry_output_cards; ?>
	</div>
	<div id="entry-table" class="mt-2 table-responsive d-print-block reveal-element">
		<table class="table table-bordered table-striped border-dark-subtle" id="sortable">
			<thead class="table-dark">
				<tr>
				  	<th width="5%"><?php if ($show_scores) echo $label_entry ?>#</th>
				    <?php if ($show_scores) { ?>
				    <th width="5%"><?php echo $label_judging; ?>#</th>
				    <?php } ?>
				  	<th width="25%">Name</th>
				  	<th width="25%"><?php echo $label_style; ?></th>
				    <?php if (!$show_scores) { ?>
				  	<th width="5%"><?php echo $label_confirmed; ?></th>
				  	<th width="5%"><?php echo $label_paid; ?></th>
				    <th width="5%" nowrap><?php echo $label_received; ?> <a role="button" class="hide-loader d-print-none" data-bs-container="body" data-bs-toggle="popover" data-bs-placement="auto" data-bs-trigger="hover focus" data-bs-title="<?php echo $label_received." ".$label_entries." ".$label_info; ?>" data-bs-content="<?php echo $brewer_entries_text_017; ?>"><i class="fa fa-question-circle ml-1"></i></a></th>
				    <th width="10%" class=""><?php echo $label_updated; ?></th>
				    <?php } ?>
				  	<?php if ($show_scores) { ?>
				  	<th width="5%"><?php echo $label_score; ?></th>
				    <?php if ($_SESSION['prefsDisplayTableAwards'] == 1) { ?>
				    <th width="5%" nowrap><?php echo $label_mini_bos; ?></th>
				  	<th width="5%"><?php echo $label_winner; ?></th>
				  	<?php } ?>
				  	<?php } ?>
				  	<?php if ((!$show_scores) && ($print_bottle_labels)) { ?>
				  	<?php if ((!$judging_started) && ($registration_open < 2)) { ?>
				    <th class="d-print-none" width="7%" nowrap>
				    	<input class="form-check-input d-print-none" type="checkbox" id="select_all" <?php if ($disable_label_print) echo "disabled"; ?>>
				    	<a class="hide-loader d-print-none" style="cursor: pointer;" data-bs-toggle="popover" data-bs-container="body" data-bs-trigger="hover focus" data-bs-placement="auto" data-bs-title="<?php echo $brewer_entries_text_024; ?>" data-bs-content="<?php echo $brewer_entries_text_021; if ($disable_label_print) echo " ".$alert_text_085; ?>"><i class="fa fa-question-circle hide-loader ms-1"></i></a>
				    </th>
				    <?php } ?>
					<?php } ?>
				    <th class="d-print-none"><?php echo $label_actions; ?></th>
				</tr>
			</thead>
			<tbody class="table-group-divider">
				<?php echo $entry_output; ?>
			</tbody>
		</table>
	</div>
</form>
<?php } // end if (($totalRows_log > 0) && ($entry_window_open >= 1))
if ($entry_window_open == 0) echo sprintf("<p>%s %s.</p>",$brewer_entries_text_013, $entry_open);
?>

<?php if ($voucher_apply_available_credits > 0) { ?>
<!-- Shared hidden form + confirm modal for every "Apply Voucher" icon above
     (table rows and cards both reuse the same $voucher_apply_link markup) -
     a single POST target distinguished by the posted entry id, rather than
     a separate <form> per row. -->
<form id="voucherApplyForm" method="post" action="<?php echo $base_url; ?>includes/process.inc.php?section=<?php echo $section; ?>&amp;go=<?php echo $go; ?>&amp;action=apply_voucher_to_entry" style="display:none;">
    <input type="hidden" name="user_session_token" value="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="id" id="voucher_apply_entry_id" value="">
</form>
<div class="modal fade" id="voucherApplyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title"><?php echo h($label_please_confirm); ?></h4>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="voucherApplyModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-bs-dismiss="modal"><?php echo h($label_cancel); ?></button>
                <button type="button" class="btn btn-primary" id="voucherApplyModalYes" data-bs-dismiss="modal"><?php echo h($label_yes); ?></button>
            </div>
        </div>
    </div>
</div>
<script type="text/javascript" language="javascript">
$(document).ready(function() {
	// Apply Voucher now posts a token-protected form instead of navigating
	// via a bare GET href, so this spend-a-credit action requires this
	// page's own CSRF token rather than being triggerable by a crafted
	// link/image while the brewer is logged in elsewhere.
	$(document).on('click', 'a.voucher-apply-trigger', function(e) {
		e.preventDefault();
		var $link = $(this);
		$('#voucher_apply_entry_id').val($link.data('voucher-entry-id'));
		$('#voucherApplyModalBody').text($link.data('voucher-confirm'));
		$('#voucherApplyModalYes').off('click').on('click', function() {
			$('#voucherApplyForm').trigger('submit');
		});
		$('#voucherApplyModal').modal('show');
	});
});
</script>
<?php } ?>