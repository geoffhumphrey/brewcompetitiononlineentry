<?php

// Redirect if directly accessed without authenticated session
if ((!isset($_SESSION['loginUsername'])) || ((isset($_SESSION['loginUsername'])) && ($_SESSION['userLevel'] > 1))) {
    if (function_exists('redirect_or_exit')) redirect_or_exit("../../403.php");
    else { header("Location: ../../403.php"); exit(); }
}

include (DB.'styles.db.php');
include (DB.'styles_special.db.php');
if ($_SESSION['style_set_no_numbering']) include (INCLUDES.'ba_constants.inc.php');
$eval_db_table = FALSE;

$header1_1 = "";
$header1_2 = "";
$sidebar_extension = "";
$sidebar_paid_entries = "";
$sidebar_unpaid_entries = "";
$tbody_rows = "";
$copy_paste_all_emails = array();
$copy_paste_paid_emails = array();
$copy_paste_unpaid_emails = array();
$style_set = $_SESSION['prefsStyleSet'];
$pro_edition = $_SESSION['prefsProEdition'];
$hidden_md = "";
$hidden_sm = "";
if ($action != "print") {
	$hidden_md = "hidden-xs hidden-sm hidden-md ";
	$hidden_sm = "hidden-xs hidden-sm ";
}

if ($dbTable != "default") {
	$archive_suffix = get_suffix($dbTable);
	$style_set = $row_archive_prefs['archiveStyleSet'];
	$pro_edition = $row_archive_prefs['archiveProEdition'];
} 

if ($pro_edition == 0) $edition = $label_amateur." ".$label_edition;
if ($pro_edition == 1) $edition = $label_pro." ".$label_edition;

if ($dbTable != "default") $header1_1 .= "<p>".$edition."</p>";

if ($view == "paid") $header1_1 = "Paid ";
if ($view == "unpaid") $header1_1 = "Unpaid ";
if ($dbTable != "default") $header1_2 = " (Archive ".$archive_suffix.")";

$header = $_SESSION['contestName'].": ";
if ($view == "paid") $header .= "Paid";
elseif ($view == "unpaid") $header .=  "Unpaid";
else $header .=  "All";
$header .= " Entries ".$header1_2;

if (($filter == "default") && ($bid == "default") && ($view == "default")) $entries_unconfirmed = ($totalRows_entry_count - $totalRows_log_confirmed); 
else $entries_unconfirmed = ($totalRows_log - $totalRows_log_confirmed);
if ($filter != "default") $sidebar_extension .= " in this Category";
if ($bid != "default") $sidebar_extension .= " for this Participant";

if (($filter == "default") && ($bid == "default")) {
  	if ($totalRows_log_paid > 0) $sidebar_paid_entries .= "<a href=\"index.php?section=".$section."&amp;go=".$go."&amp;view=paid\" title=\"View All Paid Entries\">".$totalRows_log_paid."</a>";
 	else $sidebar_paid_entries .= $totalRows_log_paid;

	if (($totalRows_entry_count - $totalRows_log_paid) > 0) $sidebar_unpaid_entries .= "<a href=\"index.php?section=".$section."&amp;go=".$go."&amp;view=unpaid\" title=\"View All Unpaid Entries\">".($totalRows_entry_count - $totalRows_log_paid)."</a>";
	else $sidebar_unpaid_entries .=  ($totalRows_entry_count - $totalRows_log_paid);
	}
else {
	$sidebar_paid_entries .= $totalRows_log_paid." (".$currency_symbol.$total_fees_paid.")";
	$sidebar_unpaid_entries .= ($totalRows_log_confirmed - $totalRows_log_paid);
}
// Build table body and associated arrays


if ($dbTable == "default") {
	if ($_SESSION['prefsEval'] == 1) {
		$eval_db_table = TRUE;
		$evals = eval_exits("default","default",$prefix."evaluation");
	}
}

else {
	if (check_setup($prefix."evaluation_".$archive_suffix,$database)) {
		$eval_db_table = TRUE;
		$evals = eval_exits("default","default",$prefix."evaluation_".$archive_suffix);
	}
}

if ($totalRows_log > 0) {

	foreach ($rows_log as $row_log) {

		$saving_random_num = random_generator(8,2);

		$entry_style_system = style_number_const($row_log['brewCategorySort'],$row_log['brewSubCategory'],$_SESSION['style_set_system_separator'],0);

		$entry_style_display = "";
		$entry_brewer_display = "";
		$entry_updated_display = "";
		$entry_judging_num_display = "";
		$entry_paid_display = "";
		$entry_received_display = "";
		$entry_box_num_display = "";
		$entry_bottles_counted_display = "";
		$entry_dropoff_display = "";
		$entry_actions = "";
		$entry_unconfirmed_row = "";
		$entry_allergen_row = "";
		$entry_judging_num = "";
		$entry_judging_num_hidden = "";
		$required_info = "";
		$entry_judging_num = "";
		$entry_judging_num_display = "";
		$entry_admin_notes_display = "";
		$entry_staff_notes_display = "";
		$entry_allergens_display = "";
		$entry_unconfirmed_display = "";

		$scoresheet = FALSE;
		$scoresheet_eval = FALSE;
		$scoresheet_entry = FALSE;
		$scoresheet_judging = FALSE;

		$entry_confirmed = FALSE;
		if ($row_log['brewConfirmed'] == 1) $entry_confirmed = TRUE;

		// Data-completeness flag, not a judging-eligibility one - e.g. an entry submitted
		// before BJCP2026 made mead Sweetness required. Shared with pub/brewer_entries.pub.php,
		// eval/scoresheet.eval.php, and pub/eval_scoresheet.pub.php via one helper function.
		$missing_mead_info = entry_missing_required_mead_info($row_log, $_SESSION['prefsStyleSet']);

		$entry_allergens = FALSE;
		if ((isset($row_log['brewPossAllergens'])) && (!empty($row_log['brewPossAllergens']))) $entry_allergens = TRUE;

		$co_brewer = FALSE;
		if ((isset($row_log['brewCoBrewer'])) && (!empty($row_log['brewCoBrewer']))) $co_brewer = TRUE;

		$entry_number = sprintf("%06s",$row_log['id']);
		$entry_name = html_entity_decode($row_log['brewName'],ENT_QUOTES|ENT_XML1,"UTF-8");
		$entry_name = htmlentities($entry_name,ENT_QUOTES|ENT_SUBSTITUTE|ENT_HTML5,"UTF-8");

		$judging_number = "";
		if ((isset($row_log['brewJudgingNumber'])) && (!empty($row_log['brewJudgingNumber']))) $judging_number = sprintf("%06s",$row_log['brewJudgingNumber']);

		// If using electronic scoresheets, build links
		if ($eval_db_table) {

			if (in_array($row_log['id'], $evals)) {

				$scoresheet_eval = TRUE;				
				$view_link = $base_url."includes/output.inc.php?section=evaluation&amp;go=default&amp;view=all&amp;id=".$row_log['id']."&amp;tb=1";
				if ($dbTable != "default") $view_link .= "&amp;dbTable=".$prefix."evaluation_".$archive_suffix;
				$print_link = $base_url."includes/output.inc.php?section=evaluation&amp;go=default&amp;view=all&amp;id=".$row_log['id'];
				if ($dbTable != "default") $print_link .= "&amp;dbTable=".$prefix."evaluation_".$archive_suffix;

			}
		
		}
			
		// Check whether scoresheet file exists, and, if so, provide link.
		$scoresheet_file_name_entry = sprintf("%06s",$entry_number).".pdf";
		$scoresheet_file_name_judging = strtolower($judging_number).".pdf"; // upon upload via the UI, filename is converted to lowercase

		if ($dbTable == "default") {
			$scoresheetfile_entry = USER_DOCS.$scoresheet_file_name_entry;
			$scoresheetfile_judging = USER_DOCS.$scoresheet_file_name_judging;
			$scoresheet_prefs = $_SESSION['prefsDisplaySpecial'];
		}

		else {
			$scoresheetfile_entry = USER_DOCS.DIRECTORY_SEPARATOR.$archive_suffix.DIRECTORY_SEPARATOR.$scoresheet_file_name_entry;
			$scoresheetfile_judging = USER_DOCS.DIRECTORY_SEPARATOR.$archive_suffix.DIRECTORY_SEPARATOR.$scoresheet_file_name_judging;
			$scoresheet_prefs = $row_archive_prefs['archiveScoresheet'];
		}

		if ((file_exists($scoresheetfile_entry)) && ($scoresheet_prefs == "E")) {
			$scoresheet = TRUE;
			$scoresheet_entry = TRUE;
		}

		elseif ((file_exists($scoresheetfile_judging)) && ($scoresheet_prefs == "J")) {
			$scoresheet = TRUE;
			$scoresheet_judging = TRUE;
		}

		$scoresheet_file_name_1 = "";
		$scoresheet_file_name_2 = "";
		if ($scoresheet_entry) $scoresheet_file_name_1 = $scoresheet_file_name_entry;
		if ($scoresheet_judging) $scoresheet_file_name_2 = $scoresheet_file_name_judging;

		// Required Info
		$brewInfo = "";
		if (!empty($row_log['brewInfo'])) {
			if ((($_SESSION['prefsStyleSet'] == "BJCP2021") || ($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) && ($row_log['brewCategorySort'] == "02") && ($row_log['brewSubCategory'] == "A")) $brewInfo .= "<li><strong>".$label_regional_variation.":</strong> ".str_replace("^", " | ", $row_log['brewInfo'])."</li>";
			else $brewInfo .= "<li><strong>".$label_required_info.":</strong> ".str_replace("^", " | ", $row_log['brewInfo'])."</li>";
		}

		if (!empty($brewInfo)) $required_info .= $brewInfo;

		// Optional Info (Brewer's Specifics)
		if (!empty($row_log['brewInfoOptional'])) {
			$required_info .= "<li><strong>".$label_optional_info.":</strong> ".$row_log['brewInfoOptional']."</li>";
		}

		// Required Info for Cider / Mead (Strength, Carb, Sweetness)
		$cider_mead_req_info = "";
		if (!empty($row_log['brewMead1'])) $cider_mead_req_info .= "<li><strong>".$label_carbonation.":</strong> ".h(translate_mead_req_value($row_log['brewMead1']))."</li>";
		if (!empty($row_log['brewMead2'])) $cider_mead_req_info .= "<li><strong>".$label_sweetness.":</strong> ".h(translate_mead_req_value($row_log['brewMead2']))."</li>";

		if (!empty($row_log['brewSweetnessLevel'])) {

			$sweetness_json = json_decode($row_log['brewSweetnessLevel'],true);

			if (json_last_error() === JSON_ERROR_NONE) {

				if (!empty($sweetness_json['OG'])) $cider_mead_req_info .= "<li><strong>".$label_original_gravity.":</strong> ".h($sweetness_json['OG'])."</li>";
				if (!empty($sweetness_json['FG'])) $cider_mead_req_info .= "<li><strong>".$label_final_gravity.":</strong> ".h($sweetness_json['FG'])."</li>";

			}

			else {
				$cider_mead_req_info .= "<li><strong>".$label_final_gravity.":</strong> ".h($row_log['brewSweetnessLevel'])."</li>";
			}

		}

		if (!empty($row_log['brewMead3'])) $cider_mead_req_info .= "<li><strong>".$label_strength.":</strong> ".h(translate_mead_strength_value($row_log['brewMead3']))."</li>";

		if (!empty($cider_mead_req_info)) $required_info .= $cider_mead_req_info;

		if (!empty($row_log['brewABV'])) $required_info .= "<li><strong>".$label_abv.":</strong> ".h($row_log['brewABV'])."%</li>";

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

			$required_info .= "<li><strong>".$label_juice_source."</strong>: ".h($juice_src_disp)."</li>";
			$required_info .= "<li><strong>".$label_fruit_add_source."</strong>: ".h($juice_src_disp_other)."</li>";

		}

		if (!empty($row_log['brewPackaging'])) $required_info .= "<li><strong>".$label_packaging.":</strong> ".h($packaging_display[$row_log['brewPackaging']])."</li>";

		if ((!empty($row_log['brewPouring'])) && ((!empty($row_log['brewStyleType'])) && ($row_log['brewStyleType'] == 1))) {
			$pouring_arr = json_decode($row_log['brewPouring'],true);
			$required_info .= "<li><strong>".$label_pouring.":</strong> ".h(translate_pouring_value($pouring_arr['pouring']))."</li>";
			if ((isset($pouring_arr['pouring_notes'])) && (!empty($pouring_arr['pouring_notes']))) $required_info .= "<li><strong>".$label_pouring_notes.":</strong> ".$pouring_arr['pouring_notes']."</li>";
			if ((isset($pouring_arr['pouring_rouse'])) && (!empty($pouring_arr['pouring_rouse']))) $required_info .= "<li><strong>".$label_rouse_yeast.":</strong> ".h(translate_pouring_rouse_value($pouring_arr['pouring_rouse']))."</li>";
		}

		// Allergens
		if ($entry_allergens) {
			$entry_allergens_display .= "<p><strong class=\"text-danger small\">".$label_possible_allergens.": ".$row_log['brewPossAllergens']."</strong></p>";
			$entry_allergen_row = "bg-warning";
		}

		// Judging Number
		if (isset($row_log['brewJudgingNumber'])) {
			$entry_judging_num_hidden .= "<span class=\"hidden visible-print-inline\">".$judging_number."</span>";
			$entry_judging_num .= $judging_number;
		}

		if (($action != "print") && ($dbTable == "default") && ($_SESSION['userAdminObfuscate'] == 0)) {
			$entry_judging_num_display .= "<div class=\"form-group\" id=\"judging-number-ajax-".$saving_random_num."-brewJudgingNumber-form-group\">";
			$entry_judging_num_display .= $entry_judging_num_hidden;
			$entry_judging_num_display .= "<input class=\"form-control input-sm hidden-print\" id=\"judging-number-ajax-".$saving_random_num."\" name=\"brewJudgingNumber".$row_log['id']."\" type=\"text\" pattern=\".{6,}\" title=\"Judging numbers must be six characters and cannot include the ^ character. The ^ character will be converted to a dash (-) upon submit. Use leading zeroes (e.g., 000123 or 01-001, etc.). Alpha characters will be converted to lower case for consistency and system use.\" size=\"8\" maxlength=\"6\" value=\"".$entry_judging_num."\" onblur=\"save_column('".$ajax_url."','brewJudgingNumber','brewing','".$row_log['id']."','".$row_log['brewBrewerID']."','default','default','default','judging-number-ajax-".$saving_random_num."')\" /> ";
			$entry_judging_num_display .= "</div>";
			$entry_judging_num_display .= "<div>";
			$entry_judging_num_display .= "<span id=\"judging-number-ajax-".$saving_random_num."-brewJudgingNumber-status\"></span>";
			$entry_judging_num_display .= "<span id=\"judging-number-ajax-".$saving_random_num."-brewJudgingNumber-status-msg\"></span>";
			$entry_judging_num_display .= "</div>";
		}
		else {
			if ($_SESSION['userAdminObfuscate'] == 0) $entry_judging_num_display = $entry_judging_num;
			else $entry_judging_num_display = "<i class=\"fa fa-sm fa-eye-slash\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Your user level settings do not allow viewing of judging numbers.\"></i>";
		}

		// Entry Style
		if (style_set_no_numbering($style_set)) {
			if ($row_log['brewCategory'] <= 14) $entry_style_display .= h($row_log['brewStyle']);
			else $entry_style_display .= "Custom: ".h($row_log['brewStyle']);
		}

		else {

			if ((!empty($row_log['brewCategorySort'])) && ($filter == "default") && ($bid == "default") && ($dbTable == "default"))
			$entry_style_display .= "<span class=\"hidden\">".h($row_log['brewCategorySort'])."</span><a href=\"".$base_url."index.php?section=admin&amp;go=entries&amp;filter=".h($row_log['brewCategorySort'])."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"See only the category ".h(ltrim($row_log['brewCategorySort'],"0"))." entries\" >";

			if ((!empty($row_log['brewCategorySort'])) && ($row_log['brewCategorySort'] != "00")) {
				$entry_style_display .= style_number_const($row_log['brewCategorySort'],$row_log['brewSubCategory'],$_SESSION['style_set_display_separator'],0);
				$entry_style_display .= ": ".h($row_log['brewStyle']);
			}

			else $entry_style_display .= "<span class=\"text-danger\"><strong>Style NOT Specified</strong></span>";
			if ((!empty($row_log['brewCategorySort'])) && ($filter == "default") && ($bid == "default") && ($dbTable == "default")) $entry_style_display .= "</a>";

		}

		if (!empty($missing_mead_info)) {
			$missing_mead_labels = mead_missing_label_list($missing_mead_info);
			$entry_style_display .= " <span class=\"label label-danger\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Missing required ".h($missing_mead_labels)." - most likely submitted before this style required it.\">Missing ".h($missing_mead_labels)."</span>";
		}

		// Brewer Info
		if (($row_log['brewerFirstName'] != "") && ($row_log['brewerLastName'] != "") && ($pro_edition == 0)) {

			if (($bid == "default") && ($dbTable == "default")) {
				$entry_brewer_display .= "<a href=\"".$base_url."index.php?section=admin&amp;go=entries&amp;bid=".$row_log['brewBrewerID']."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"See entires for ".h($row_log['brewerFirstName'])." ".h($row_log['brewerLastName'])." only.\">";
			}

			$entry_brewer_display .=  $row_log['brewerLastName'].", ".$row_log['brewerFirstName'];
			if (($bid == "default") && ($dbTable == "default")) $entry_brewer_display .= "</a>";
			$entry_brewer_display .= "<br><small>";
			$entry_brewer_display .= rtrim($row_log['brewerCity']).", ".$row_log['brewerState'];

			if ($row_log['brewerCountry'] == "United States") {
				$entry_brewer_display .= "<br>";
				$entry_brewer_display .= h(format_phone_us($row_log['brewerPhone1']));
			}

			else {
				$entry_brewer_display .= ", ".h($row_log['brewerCountry']);
				$entry_brewer_display .= "<br>";
				$entry_brewer_display .= h($row_log['brewerPhone1']);
			}

			if ($co_brewer) {
				$entry_brewer_display .= "<br>Co-Brewer: ";
				$entry_brewer_display .= "<span style=\"white-space: normal; word-break: break-word;\">".$row_log['brewCoBrewer']."</span>";
			}

			$entry_brewer_display .= "</small>";

		}

		elseif (($row_log['brewerBreweryName'] != "&nbsp;") && ($pro_edition == 1)) {

			if (($bid == "default") && ($dbTable == "default")) {
				$entry_brewer_display .= "<a href=\"".$base_url."index.php?section=admin&amp;go=entries&amp;bid=".$row_log['brewBrewerID']."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"See only ".h($row_log['brewerBreweryName'])."&rsquo;s entries\">";
			}

			$entry_brewer_display .=  $row_log['brewerBreweryName'];
			if (($bid == "default") && ($dbTable == "default")) $entry_brewer_display .= "</a>";
			$entry_brewer_display .= "<br><small>";
			$entry_brewer_display .= rtrim($row_log['brewerCity']).", ".$row_log['brewerState'];
			if ($row_log['brewerCountry'] != "United States") {
				$entry_brewer_display .= ", ".h($row_log['brewerCountry']);
				$entry_brewer_display .= "<br>";
				$entry_brewer_display .= h($row_log['brewerPhone1']);
				$entry_brewer_display .= "</small>";
			}
			else {
				$entry_brewer_display .= "<br>";
				$entry_brewer_display .= h(format_phone_us($row_log['brewerPhone1']));
				$entry_brewer_display .= "</small>";
			}

		}

		else $entry_brewer_display .= "&nbsp;";

		// Updated
		if ($row_log['brewUpdated'] != "") $entry_updated_display .= "<span class=\"hidden\">".strtotime($row_log['brewUpdated'])."</span>".getTimeZoneDateTime($_SESSION['prefsTimeZone'], strtotime($row_log['brewUpdated']), $_SESSION['prefsDateFormat'],  $_SESSION['prefsTimeFormat'], "short", "date-time-no-gmt");
		else $entry_updated_display .= "&nbsp;";

		// Paid
		if (($action != "print") && ($dbTable == "default")) {
			
			$entry_paid_display .= "<span class=\"hidden\">".h($row_log['brewPaid'])."</span>";
			$entry_paid_display .= "<span class=\"visible-xs-inline visible-sm-inline\">Paid</span>";
			$entry_paid_display .= "<div class=\"form-group\" id=\"paid-ajax-".$saving_random_num."-brewPaid-form-group\">";
			$entry_paid_display .= "<div class=\"checkbox\"><label>";
			$entry_paid_display .= "<input type=\"checkbox\" value=\"1\" id=\"paid-ajax-".$saving_random_num."\" name=\"brewPaid".$row_log['id']."\" type=\"text\" size=\"5\" maxlength=\"10\" value=\"".h($row_log['brewPaid'])."\" onclick=\"$(this).attr('value', this.checked ? 1 : 0);save_column('".$ajax_url."','brewPaid','brewing','".$row_log['id']."','".$row_log['brewBrewerID']."','default','default','default','paid-ajax-".$saving_random_num."','value')\"";
			if ($row_log['brewPaid'] == "1") $entry_paid_display .= " checked>";
			else $entry_paid_display .= ">";
			$entry_paid_display .= "</label></div>";
			if ($row_log['brewerDiscount'] == "Y") $entry_paid_display .= "&nbsp;<a tabindex=\"0\" role=\"button\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"This entry has been discounted to ".$currency_symbol.number_format($_SESSION['contestEntryFeePasswordNum'], 2).".\"><span class=\"fa fa-lg fa-star\"></span></a>";
			$entry_paid_display .= "</div>";
			$entry_paid_display .= "<div>";
			$entry_paid_display .= "<span id=\"paid-ajax-".$saving_random_num."-brewPaid-status\"></span>";
			$entry_paid_display .= "<span id=\"paid-ajax-".$saving_random_num."-brewPaid-status-msg\"></span>";
			$entry_paid_display .= "</div>";

		}

		else {
			if ($row_log['brewPaid'] == "1") $entry_paid_display .= "<span class=\"fa fa-lg fa-check text-success\"></span>";
			else $entry_paid_display .= "<span class=\"fa fa-lg fa-times text-danger\"></span>";
		}

		// Received
		if (($action != "print") && ($dbTable == "default")) {
			$entry_received_display .= "<span class=\"visible-xs-inline visible-sm-inline\">Received</span>";
			$entry_received_display .= "<span class=\"hidden\">".h($row_log['brewReceived'])."</span>";
			$entry_received_display .= "<div class=\"form-group\" id=\"received-ajax-".$saving_random_num."-brewReceived-form-group\">";
			$entry_received_display .= "<div class=\"checkbox\"><label><input name=\"brewReceived".$row_log['id']."\" type=\"checkbox\" value=\"1\" id=\"received-ajax-".$saving_random_num."\" name=\"brewReceived".$row_log['id']."\" type=\"text\" size=\"5\" maxlength=\"10\" value=\"".h($row_log['brewReceived'])."\" onclick=\"$(this).attr('value', this.checked ? 1 : 0);save_column('".$ajax_url."','brewReceived','brewing','".$row_log['id']."','".$row_log['brewBrewerID']."','default','default','default','received-ajax-".$saving_random_num."','value')\"";
			if ($row_log['brewReceived'] == "1") $entry_received_display .= " checked>";
			else $entry_received_display .= ">";
			$entry_received_display .= "</label></div>";
			$entry_received_display .= "</div>";
			$entry_received_display .= "<div>";
			$entry_received_display .= "<span id=\"received-ajax-".$saving_random_num."-brewReceived-status\"></span>";
			$entry_received_display .= "<span id=\"received-ajax-".$saving_random_num."-brewReceived-status-msg\"></span>";
			$entry_received_display .= "</div>";
		}

		else {
			if ($row_log['brewReceived'] == "1") $entry_received_display .= "<span class=\"fa fa-lg fa-check text-success\"></span>";
			else $entry_received_display .= "<span class=\"fa fa-lg fa-times text-danger\"></span>";
		}

		// Box Number
		if (($action != "print") && ($dbTable == "default")) {
			$entry_box_num_display .= "<div class=\"form-group\" id=\"box-num-ajax-".$saving_random_num."-brewBoxNum-form-group\">";
			$entry_box_num_display .= "<span class=\"hidden visible-print-inline\">".$row_log['brewBoxNum']."</span>";
			// brewBoxNum is sterilize()+purify()'d at save time - safe in the plain-text
			// <span> above with no further escaping, but needs h() here since it's landing
			// inside a value="..." attribute, which purify() alone doesn't guarantee is safe.
			$entry_box_num_display .= "<span class=\"visible-sm-inline visible-xs-inline\">Box: </span><input class=\"form-control input-sm hidden-print\" id=\"box-num-ajax-".$saving_random_num."\" name=\"brewBoxNum".$row_log['id']."\" type=\"text\" size=\"5\" maxlength=\"10\" value=\"".h($row_log['brewBoxNum'])."\" onblur=\"save_column('".$ajax_url."','brewBoxNum','brewing','".$row_log['id']."','".$row_log['brewBrewerID']."','default','default','default','box-num-ajax-".$saving_random_num."','html')\"/>";
			$entry_box_num_display .= "</div>";
			$entry_box_num_display .= "<div>";
			$entry_box_num_display .= "<span id=\"box-num-ajax-".$saving_random_num."-brewBoxNum-status\"></span>";
			$entry_box_num_display .= "<span id=\"box-num-ajax-".$saving_random_num."-brewBoxNum-status-msg\"></span>";
			$entry_box_num_display .= "</div>";
		}
		else $entry_box_num_display = $row_log['brewBoxNum'];

		// Bottles Received - the actual count taken at check-in (barcode scanner/QR),
		// reconciled against brewBottlesPromised (what the brewer said they'd send)
		// and $_SESSION['jPrefsBottleNum'] (what the competition requires). Not
		// empty()/isset() alone for the mismatch check below - 0 is a real, meaningful
		// counted value (nothing arrived), same class of issue as #907 (brewerDropOff).
		if (($action != "print") && ($dbTable == "default")) {
			$entry_bottles_counted_display .= "<div class=\"form-group\" id=\"bottles-counted-ajax-".$saving_random_num."-brewBottlesCounted-form-group\">";
			$entry_bottles_counted_display .= "<span class=\"hidden visible-print-inline\">".$row_log['brewBottlesCounted']."</span>";
			$entry_bottles_counted_display .= "<input class=\"form-control input-sm hidden-print\" id=\"bottles-counted-ajax-".$saving_random_num."\" name=\"brewBottlesCounted".$row_log['id']."\" type=\"text\" pattern=\"[0-9]*\" size=\"5\" maxlength=\"3\" value=\"".h($row_log['brewBottlesCounted'])."\" onblur=\"save_column('".$ajax_url."','brewBottlesCounted','brewing','".$row_log['id']."','".$row_log['brewBrewerID']."','default','default','default','bottles-counted-ajax-".$saving_random_num."','html')\"/>";

			// Flags on either reason: the brewer's own promise never matched what the
			// competition requires (stays flagged even after check-in, not just before),
			// OR what actually got counted doesn't match what the brewer promised.
			if ((!empty($row_log['brewBottlesPromised'])) && (
					((int)$row_log['brewBottlesPromised'] != (int)$_SESSION['jPrefsBottleNum'])
					|| ((($row_log['brewBottlesCounted'] !== null) && ($row_log['brewBottlesCounted'] !== "")) && ((int)$row_log['brewBottlesCounted'] != (int)$row_log['brewBottlesPromised']))
				)) {
				$entry_bottles_counted_display .= "<div class=\"text-warning\" style=\"margin-top: 5px\"><small><i class=\"fa fa-lg fa-exclamation-triangle\" title=\"Brewer specified ".h($row_log['brewBottlesPromised'])."\"></i> Specified: ".h($row_log['brewBottlesPromised'])."</small></div>";
			}

			if ((($row_log['brewBottlesCounted'] !== null) && ($row_log['brewBottlesCounted'] !== "")) && ((int)$row_log['brewBottlesCounted'] < (int)$_SESSION['jPrefsBottleNum'])) {
				$entry_bottles_counted_display .= "<div class=\"text-orange\" style=\"margin-top: 5px\"><small><i class=\"fa fa-lg fa-exclamation-triangle\" title=\"Competition requires ".h($_SESSION['jPrefsBottleNum'])."\"></i> Required: ".h($_SESSION['jPrefsBottleNum'])."</small></div>";
			}

			$entry_bottles_counted_display .= "</div>";
			$entry_bottles_counted_display .= "<div>";
			$entry_bottles_counted_display .= "<span id=\"bottles-counted-ajax-".$saving_random_num."-brewBottlesCounted-status\"></span>";
			$entry_bottles_counted_display .= "<span id=\"bottles-counted-ajax-".$saving_random_num."-brewBottlesCounted-status-msg\"></span>";
			$entry_bottles_counted_display .= "</div>";
			//if (($row_log['brewBottlesCounted'] !== null) && ($row_log['brewBottlesCounted'] !== "")) $entry_bottles_counted_display .= "<p><strong>Bottles Specified:</strong> ".$row_log['brewBottlesPromised']."</p>";
		}
		else $entry_bottles_counted_display = $row_log['brewBottlesCounted'];

		// Drop-off location - see issue #907. brewerDropOff is nullable and 0 is a real,
		// meaningful value ("shipping"), so this can't use empty()/isset() alone - only
		// call dropoff_location() when a value was actually recorded.
		if (($row_log['brewerDropOff'] !== null) && ($row_log['brewerDropOff'] !== "")) $entry_dropoff_display = dropoff_location($row_log['brewerDropOff']);

		// Notes to Staff
		if (($action != "print") && ($dbTable == "default")) {
			$entry_staff_notes_display .= "<span class=\"hidden visible-print-inline\">".$row_log['brewStaffNotes']."</span>";
			$entry_staff_notes_display .= "<div class=\"form-group\" id=\"staff-notes-ajax-".$saving_random_num."-brewStaffNotes-form-group\">";
			$entry_staff_notes_display .= "<span class=\"visible-sm-inline visible-xs-inline\">Staff Notes: </span><textarea class=\"form-control input-sm hidden-print\" id=\"staff-notes-ajax-".$saving_random_num."\" name=\"brewStaffNotes".$row_log['id']."\" rows=\"2\" cols=\"15\" maxlength=\"255\" placeholder=\"\" onblur=\"save_column('".$ajax_url."','brewStaffNotes','brewing','".$row_log['id']."','".$row_log['brewBrewerID']."','text-col','default','default','staff-notes-ajax-".$saving_random_num."','html')\"  />".$row_log['brewStaffNotes']."</textarea>";
			$entry_staff_notes_display .= "</div>";
			$entry_staff_notes_display .= "<div>";
			$entry_staff_notes_display .= "<span id=\"staff-notes-ajax-".$saving_random_num."-brewStaffNotes-status\"></span>";
			$entry_staff_notes_display .= "<span id=\"staff-notes-ajax-".$saving_random_num."-brewStaffNotes-status-msg\"></span>";
			$entry_staff_notes_display .= "</div>";

		}
		else {
			if (isset($row_log['brewStaffNotes'])) $entry_staff_notes_display = $row_log['brewStaffNotes'];
		}

		// Notes to Admin
		if (($action != "print") && ($dbTable == "default")) {
			$entry_admin_notes_display.= "<span class=\"hidden visible-print-inline\">".$row_log['brewAdminNotes']."</span>";
			$entry_admin_notes_display .= "<div class=\"form-group\" id=\"admin-notes-ajax-".$saving_random_num."-brewAdminNotes-form-group\">";
			$entry_admin_notes_display .= "<span class=\"visible-sm-inline visible-xs-inline\">Admin Notes: </span><textarea class=\"form-control input-sm hidden-print\" id=\"admin-notes-ajax-".$saving_random_num."\" name=\"brewAdminNotes".$row_log['id']."\" rows=\"2\" cols=\"15\" maxlength=\"255\" placeholder=\"\" onblur=\"save_column('".$ajax_url."','brewAdminNotes','brewing','".$row_log['id']."','".$row_log['brewBrewerID']."','text-col','default','default','admin-notes-ajax-".$saving_random_num."','html')\" />".$row_log['brewAdminNotes']."</textarea>";
			$entry_admin_notes_display .= "</div>";
			$entry_admin_notes_display .= "<div>";
			$entry_admin_notes_display .= "<span id=\"admin-notes-ajax-".$saving_random_num."-brewAdminNotes-status\"></span>";
			$entry_admin_notes_display .= "<span id=\"admin-notes-ajax-".$saving_random_num."-brewAdminNotes-status-msg\"></span>";
			$entry_admin_notes_display .= "</div>";
		}
		else {
			if (isset($row_log['brewAdminNotes'])) $entry_admin_notes_display = $row_log['brewAdminNotes'];
		}

		if (($action != "print") && ($dbTable == "default")) {
			$entry_actions .= "<a href=\"".$base_url."index.php?section=admin&amp;go=".$go."&amp;action=edit&amp;bid=".$row_log['uid']."&amp;id=".$row_log['id'];
			if ($row_log['brewConfirmed'] == 0) $entry_actions .= "&amp;msg=1-".$row_log['brewCategorySort']."-".$row_log['brewSubCategory'];
			else $entry_actions .= "&amp;view=".$row_log['brewCategorySort']."-".$row_log['brewSubCategory'];
			$entry_actions .= "\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Edit &ldquo;".$entry_name."&rdquo;\">";
			$entry_actions .= "<span class=\"fa fa-lg fa-pencil\"></span>";
			$entry_actions .= "</a> ";
			$entry_actions .= "<a class=\"hide-loader\" href=\"".$base_url."includes/process.inc.php?section=".$section."&amp;go=".$go."&amp;filter=".$filter."&amp;dbTable=".$brewing_db_table."&amp;action=delete&amp;id=".$row_log['id']."\" data-toggle=\"tooltip\" title=\"Delete &ldquo;".$entry_name."&rdquo;\" data-confirm=\"Are you sure you want to delete the entry called &ldquo;".$entry_name."?&rdquo; This cannot be undone.\"><span class=\"fa fa-lg fa-trash-o\"></a> ";
			$entry_actions .= "<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"".$base_url."includes/output.inc.php?section=entry-form-multi&amp;action=print&amp;id=".$row_log['id']."&amp;bid=".$row_log['uid']."&amp;filter=admin\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the Entry Forms for &ldquo;".$entry_name."&rdquo;\"><span class=\"fa fa-lg fa-print ".$hidden_sm."\"></a> ";
			$entry_actions .= "<a class=\"hide-loader\" href=\"mailto:".h($row_log['brewerEmail'])."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Email the entry&rsquo;s owner, ".h($row_log['brewerFirstName'])." ".h($row_log['brewerLastName']).", at ".h($row_log['brewerEmail'])."\"><span class=\"fa fa-lg fa-envelope\"></span></a> ";
		}

		if ($eval_db_table) {
			if ($scoresheet_eval) {
				$entry_actions .= "<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"".$print_link."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the Scoresheets for &ldquo;".$entry_name."&rdquo;\"><i class=\"fa fa-lg fa-file-text\"></i></a> ";
				$entry_actions .= "<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"".$view_link."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"View the Scoresheets for &ldquo;".$entry_name."&rdquo;\"><span class=\"fa-stack\"><i class=\"fa fa-square fa-stack-2x\"></i><i class=\"fa fa-stack-1x fa-file-text fa-inverse\"></i></span></a> ";
			}
		}

		$scoresheet_link_1 = "";
		$scoresheet_link_2 = "";

		if (($scoresheet) && ($action != "print")) {

			if ((!empty($scoresheet_file_name_1)) && ($scoresheet_entry)) {

				/**
				 * The pseudo-random number and the corresponding name of the 
				 * temporary file are defined each time. The temporary file is created
				 * only when the user selects the icon to access the scoresheet.
				 */

				$random_num_str_1 = random_generator(8,2);
				$random_file_name_1 = $random_num_str_1.".pdf";
				$scoresheet_random_file_relative_1 = "user_temp/".$random_file_name_1;
				$scoresheet_random_file_1 = USER_TEMP.$random_file_name_1;
				$scoresheet_random_file_html_1 = $base_url.$scoresheet_random_file_relative_1;
				$scoresheet_link_1 .= "<a target=\"_blank\" class=\"hide-loader\" href=\"".$base_url."includes/output.inc.php?section=scoresheet";

				$scoresheet_link_1 .= "&amp;scoresheetfilename=".urlencode(obfuscateURL($scoresheet_file_name_1,$_SESSION['encryption_key']));
				$scoresheet_link_1 .= "&amp;randomfilename=".urlencode(obfuscateURL($random_file_name_1,$_SESSION['encryption_key']))."&amp;download=true";

				if ($dbTable != "default") $scoresheet_link_1 .= "&amp;view=".$archive_suffix;
				$scoresheet_link_1 .= sprintf("\" data-toggle=\"tooltip\" title=\"%s '".$entry_name."'' (by Entry Number).\" data-download=\"true\">",$brewer_entries_text_006);
				$scoresheet_link_1 .= "<span class=\"fa fa-lg fa-file-pdf-o\"></a>&nbsp;&nbsp;";
			}

			if ((!empty($scoresheet_file_name_2)) && ($scoresheet_judging)) {

				/**
				 * The pseudo-random number and the corresponding name of the 
				 * temporary file are defined each time. The temporary file is created
				 * only when the user selects the icon to access the scoresheet.
				 */

				$random_num_str_2 = random_generator(8,2);
				$random_file_name_2 = $random_num_str_2.".pdf";
				$scoresheet_random_file_relative_2 = "user_temp/".$random_file_name_2;
				$scoresheet_random_file_2 = USER_TEMP.$random_file_name_2;
				$scoresheet_random_file_html_2 = $base_url.$scoresheet_random_file_relative_2;

				$scoresheet_link_2 .= "<a target=\"_blank\" class=\"hide-loader\" href=\"".$base_url."includes/output.inc.php?section=scoresheet";

				$scoresheet_link_2 .= "&amp;scoresheetfilename=".urlencode(obfuscateURL($scoresheet_file_name_2,$_SESSION['encryption_key']));
				$scoresheet_link_2 .= "&amp;randomfilename=".urlencode(obfuscateURL($random_file_name_2,$_SESSION['encryption_key']))."&amp;download=true";
				if ($dbTable != "default") $scoresheet_link_2 .= "&amp;view=".$archive_suffix;
				$scoresheet_link_2 .= sprintf("\" data-toggle=\"tooltip\" title=\"%s '".$entry_name."' (by Judging Number).\" data-download=\"true\">",$brewer_entries_text_006);
				$scoresheet_link_2 .= "<span class=\"fa fa-lg fa-file-pdf-o\"></a>&nbsp;&nbsp;";
			
			}

			if ((($dbTable == "default") && ($_SESSION['prefsDisplaySpecial'] == "E")) || ($dbTable != "default")) $entry_actions .= $scoresheet_link_1;
			if ((($dbTable == "default") && ($_SESSION['prefsDisplaySpecial'] == "J")) || ($dbTable != "default")) $entry_actions .= $scoresheet_link_2;
		}

		if (!$entry_confirmed) $entry_unconfirmed_row = "bg-danger";
		if ((!$entry_allergens) && (!$entry_confirmed)) $entry_row_color = $entry_unconfirmed_row;
		elseif (($entry_allergens) && ($entry_confirmed)) $entry_row_color = $entry_allergen_row;
		elseif (($entry_allergens) && (!$entry_confirmed)) $entry_row_color = $entry_unconfirmed_row;
		else $entry_row_color = "";

		$tbody_rows .= "\n<tr class=\"".$entry_row_color."\">";
		$tbody_rows .= "\n\t<td>";
		$tbody_rows .= "<input type=\"hidden\" name=\"id[]\" value=\"".$row_log['id']."\" />";
		$tbody_rows .= sprintf("%06s",$row_log['id']);
		$tbody_rows .= "</td>";
		$tbody_rows .= "\n\t<td nowrap=\"nowrap\">".$entry_judging_num_display."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_md."\">";
		$tbody_rows .= $entry_name;
		if (!empty($required_info)) {
			$tbody_rows .= " <a class=\"hide-loader hidden-print\" role=\"button\" data-toggle=\"collapse\" data-target=\"#collapseEntryInfo".$row_log['id']."\" aria-expanded=\"false\" aria-controls=\"collapseEntryInfo".$row_log['id']."\"><span class=\"fa fa-lg fa-info-circle ".$hidden_sm."\"></span></a> ";
			$tbody_rows .= "<div class=\"visible-xs visible-sm hidden-print\" style=\"margin: 5px 0 5px 0\"><button class=\"btn btn-primary btn-block btn-xs\" type=\"button\" data-toggle=\"collapse\" data-target=\"#collapseEntryInfo".$row_log['id']."\" aria-expanded=\"false\" aria-controls=\"collapseEntryInfo".$row_log['id']."\">Entry Info <span class=\"fa fa-lg fa-info-circle\"></span></button></div>";
			
			$tbody_rows .= "<div class=\"collapse small alert alert-info\" style=\"margin-top:5px;margin-bottom:5px;\" id=\"collapseEntryInfo".$row_log['id']."\">";
			$tbody_rows .= "<ul class='list-unstyled'>";
		    $tbody_rows .= $required_info;
		    $tbody_rows .= "</ul>";
		    $tbody_rows .= "</div>";
		}
		$tbody_rows .= "</td>";
		$tbody_rows .= "\n\t<td>";

		$tbody_rows .= "<span class=\"hidden\">".$row_log['brewCategorySort'].$row_log['brewSubCategory']."</span>";

		if (!$entry_confirmed) {
			$unconfirmed_entry_link = $base_url."index.php?section=admin&amp;go=".$go."&amp;bid=".$row_log['uid']."&amp;action=edit&amp;id=".$row_log['id']."&amp;view=".$row_log['brewCategory']."-".$row_log['brewSubCategory'];
			$entry_unconfirmed_display .= "<br><a href=\"".$unconfirmed_entry_link."\" data-toggle=\"tooltip\" title=\"Unconfirmed Entry - Select to Edit\">";
			$entry_unconfirmed_display .= "<span class=\"fa fa-exclamation-triangle text-danger\"></span>";
			$entry_unconfirmed_display .= "</a>&nbsp;";
			$entry_unconfirmed_display .= "<span class=\"text-danger small\"><strong>Unconfirmed entry.</strong> <a href=\"".$unconfirmed_entry_link."\">Edit</a> or contact the participant to confirm.";
		}		

		$tbody_rows .= $entry_style_display;
	    $tbody_rows .= $entry_unconfirmed_display;
		$tbody_rows .= $entry_allergens_display;
		
	    $tbody_rows .= "<section class=\"visible-sm visible-xs hidden-print\">";
		$tbody_rows .= "<div style=\"margin: 5px 0 5px 0\"><button class=\"btn btn-default btn-block btn-xs\" type=\"button\" data-toggle=\"collapse\" data-target=\"#collapseAdminMenu".$row_log['id']."\" aria-expanded=\"false\" aria-controls=\"collapseAdminMenu".$row_log['id']."\">Admin Info <span class=\"fa fa-lg fa-info-circle\"></span></button></div>";

	    $tbody_rows .= "<div class=\"collapse small well\" id=\"collapseAdminMenu".$row_log['id']."\">";
	    $tbody_rows .= "<p><strong>".$label_brewer.": </strong>".$entry_brewer_display."</p>";
	    $tbody_rows .= "<p><strong>".$label_paid.":</strong> ".yes_no($row_log['brewPaid'],$base_url)."</p>";
	    $tbody_rows .= "<p><strong>".$label_received.":</strong> ".yes_no($row_log['brewReceived'],$base_url)."</p>";
	    if (!empty($row_log['brewAdminNotes'])) $tbody_rows .= "<p><strong>Administration ".$label_notes.":</strong> ".$row_log['brewAdminNotes']."</p>";
	    if (!empty($row_log['brewStaffNotes'])) $tbody_rows .= "<p><strong>".$label_staff." ".$label_notes.":</strong> ".$row_log['brewStaffNotes']."</p>";
	    if (!empty($entry_dropoff_display)) $tbody_rows .= "<p><strong>".$label_drop_off.":</strong> ".$entry_dropoff_display."</p>";
	    if (!empty($row_log['brewBoxNum'])) $tbody_rows .= "<p><strong>".$label_box."/".$label_location.":</strong> ".$row_log['brewBoxNum']."</p>";
	    if (($row_log['brewBottlesCounted'] !== null) && ($row_log['brewBottlesCounted'] !== "")) $tbody_rows .= "<p><strong>Bottles Rec'd:</strong> ".$row_log['brewBottlesCounted']."</p>";
	    $tbody_rows .= "<p><strong>Actions:</strong> ".$entry_actions."</p>";
	    $tbody_rows .= "</div>";
	    $tbody_rows .= "</section>";

		if ($row_log['brewerProAm'] >= 1) $tbody_rows .= "<p><span class=\"label label-info hidden-print ".$hidden_sm."\">NOT PRO-AM ELIGIBLE</span><span class=\"label label-info visible-xs visible-sm\">NO PRO-AM</span></p>";
		$tbody_rows .= "</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_sm."\">".$entry_brewer_display."</td>";
		if ($pro_edition == 0) $tbody_rows .= "<td class=\"".$hidden_md." hidden-print\">".h($row_log['brewerClubs'])."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_md." hidden-print\">".$entry_updated_display."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_sm."\">".$entry_dropoff_display."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_sm."\">".$entry_paid_display."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_sm."\">".$entry_received_display."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_md." \">".$entry_admin_notes_display."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_md." \">".$entry_staff_notes_display."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_sm."\">".$entry_box_num_display."</td>";
		$tbody_rows .= "\n\t<td class=\"".$hidden_sm."\">".$entry_bottles_counted_display."</td>";
		if ($action != "print") $tbody_rows .= "<td class=\"".$hidden_sm."\" nowrap>".$entry_actions."</td>";
		$tbody_rows .= "\n</tr>";

		// Build all brewer email array
		if (!empty($row_log['brewerEmail'])) $copy_paste_all_emails[] = $row_log['brewerEmail'];

	}
}

if ($totalRows_log_paid > 0) {
	foreach ($rows_log_paid as $row_log_paid) {
		// Pre-existing bug (predates this conversion): references the stale $row_log from the
		// loop above instead of $row_log_paid, so every iteration pushes the same email.
		if (!empty($row_log['brewerEmail'])) $copy_paste_paid_emails[] = $row_log['brewerEmail'];
	}
}

$sql = sprintf("SELECT a.brewerEmail, a.uid, b.brewBrewerID FROM %s a, %s b WHERE a.uid = b.brewBrewerID AND (b.brewPaid <> 1 OR b.brewPaid IS NULL)", $prefix."brewer", $prefix."brewing");
$db_conn->returnType = "array";
$row_log_unpaid = $db_conn->rawQuery($sql);
$totalRows_log_unpaid = $db_conn->count;

if ($totalRows_log_unpaid > 0) {
	foreach ($row_log_unpaid as $row_log_unpaid) {
		$copy_paste_unpaid_emails [] = $row_log_unpaid['brewerEmail'];
	}
}

if ($action != "print") { ?>
	<?php
    if (($dbTable == "default") && ($totalRows_entry_count > $_SESSION['prefsRecordLimit']))	{
        $of = $start + $totalRows_log;
        echo "<div id=\"sortable_info\" class=\"dataTables_info\">Showing ".$start_display." to ".$of;
        if ($bid != "default") echo " of ".$totalRows_log." entries</div>";
        if ($bid == "default") echo " of ".$totalRows_entry_count." entries</div>";
        }
    ?>
	<script type="text/javascript" language="javascript">

	/**
	 * https://datatables.net/examples/plug-ins/dom_sort.html
	 * Create an array with the values of all the input boxes in a column, parsed as numbers
	 */

	$.fn.dataTable.ext.order['dom-text-numeric'] = function (settings, col) {
	    return this.api().column(col, {order:'index'}).nodes().map(function (td, i) {
	        return $('input', td).val() * 1;
	    });
	}

	/* Create an array with the values of all the input boxes in a column */
	$.fn.dataTable.ext.order['dom-text'] = function (settings, col) {
	    return this.api().column(col, {order:'index'}).nodes().map( function ( td, i ) {
	        return $('input', td).val();
	    });
	}

	/* Create an array with the values of all the checkboxes in a column */
	$.fn.dataTable.ext.order['dom-checkbox'] = function (settings, col)	{
	    return this.api().column(col, {order:'index'}).nodes().map( function (td, i) {
	        return $('input', td).prop('checked') ? '1' : '0';
	    });
	}

	$(document).ready(function() {
		$('#sortable').dataTable( {
			<?php if (($totalRows_entry_count <= $_SESSION['prefsRecordLimit']) || ((($section == "admin") && ($go == "entries") && ($filter == "default")  && ($dbTable != "default")))) { ?>
			"bPaginate" : true,
			"sPaginationType" : "full_numbers",
			"bLengthChange" : false,
			"iDisplayLength" :  <?php echo round($_SESSION['prefsRecordPaging']); ?>,
			"sDom": 'fprtp',
			"bStateSave" : false,
			<?php } else { ?>
			"bPaginate" : false,
			"sDom": 'rt',
			"bStateSave" : false,
			"bLengthChange" : false,
			<?php } ?>
			"aaSorting": [[3,'asc']],
			"bProcessing" : true,
			"bAutoWidth" : false,
			"aoColumns": [
				null,
				{ "orderDataType": "dom-text-numeric" },
				null,
				null,
				null,
				<?php if ($pro_edition == 0) { ?>null,<?php } ?>
				null,
				null,
				{ "orderDataType": "dom-checkbox" },
				{ "orderDataType": "dom-checkbox" },
				null,
				null,
				{ "orderDataType": "dom-text", type: 'string', "sWidth": "6%" },
				{ "orderDataType": "dom-text-numeric", "sWidth": "6%" },
				{ "asSorting": [  ] }
				]
			} );
		} );
	</script>
	<?php } ?>
	<?php if ($action == "print") { ?>
	<script type="text/javascript" language="javascript">
	 $(document).ready(function() {
		$('#sortable').dataTable( {
			"bPaginate" : false,
			"sDom": 'rt',
			"bStateSave": false,
			"bLengthChange" : false,

			<?php if ($psort == "entry_number") { ?>"aaSorting": [[0,'asc']],<?php } ?>
			<?php if ($psort == "judging_number") { ?>"aaSorting": [[1,'asc']],<?php } ?>
			<?php if ($psort == "entry_name") { ?>"aaSorting": [[2,'asc']],<?php } ?>
			<?php if ($psort == "category") { ?>"aaSorting": [[3,'asc']],<?php } ?>
			<?php if ($psort == "brewer_name") { ?>"aaSorting": [[4,'asc']],<?php } ?>

			"aoColumns": [
				null,
				null,
				null,
				null,
				null,
				null,
				null,
				null,
				null,
				null,
				null,
				null,
				null<?php if ($pro_edition == 0) { ?>,
				null<?php } ?>
				]
			} );
		} );
	</script>
<?php } ?>
<?php if ($action == "print") { ?>
<h1><?php echo $header; ?></h1>
<?php } else { ?>
<p class="lead"><?php echo $header; ?></p>
<?php } ?>
<script>
$(document).ready(function () {
    disable_update_button('brewing');
});
</script>
<script src="<?php echo $js_url; ?>admin_ajax.min.js"></script>
<form name="form1" method="post" action="<?php echo $base_url; ?>includes/process.inc.php?action=update&amp;dbTable=<?php echo $brewing_db_table; ?>&amp;filter=<?php echo $filter; ?>">
<input type="hidden" name="user_session_token" value ="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
<?php if ($action != "print") { ?>
<?php if ($dbTable != "default") { ?>
<div class="btn-group" role="group" aria-label="...">
	<a class="btn btn-default" href="<?php echo $base_url; ?>index.php?section=admin&amp;go=archive"><span class="fa fa-arrow-circle-left"></span> Archives</a>
</div><!-- ./button group -->
<?php } ?>
<?php if ($dbTable == "default") { ?>
<div class="bcoem-admin-element hidden-print row">
	<div class="col-md-12">
		<?php if (($filter != "default") || ($bid != "default") || ($view != "default")) { ?>
		<div class="btn-group" role="group" aria-label="allEntriesNav">
			<a class="btn btn-default" href="<?php echo $base_url; ?>index.php?section=admin&amp;go=entries"><span class="fa fa-arrow-circle-left"></span> <?php if ($filter != "default") echo "All Styles"; if ($bid != "default") echo "All Entries"; if ($view != "default") echo "All Entries"; ?></a>
		</div><!-- ./button group -->
		<?php } // end if (($filter != "default") || ($bid != "default") || ($view != "default")) ?>
		<?php if ($totalRows_log > 0) { ?>
		<!-- View Entries Dropdown -->
		<div class="btn-group" role="group">
			<button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
			<span class="fa fa-eye"></span> View...
			<span class="caret"></span>
			</button>
			<ul class="dropdown-menu">
				<?php if ($view != "default") { ?>
				<li class="small"><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=entries">All Entries</a></li>
				<?php } ?>
				<?php if ($view != "paid") {  ?>
				<li class="small"><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=entries&amp;view=paid">Paid Entries</a><li>
				<?php } ?>
				<?php if (($view != "unpaid") && ($totalRows_log_paid < $row_total_count['count'])) { ?>
				<li class="small"><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=entries&amp;view=unpaid">Unpaid Entries</a><li>
				<?php } ?>
			</ul>
		</div><!-- ./button group -->
		<?php } ?>
		<div class="btn-group" role="group" aria-label="chooseParticipants">
			<?php echo participant_choose($brewer_db_table,$pro_edition,0); ?>
		</div><!-- ./button group -->
		<?php if ($totalRows_log > 0) { ?>
		<div class="btn-group <?php echo $hidden_sm; ?>" role="group" aria-label="printCurrent">
			<div class="btn-group" role="group">
				<button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
				<span class="fa fa-print"></span> Print Current View...
				<span class="caret"></span>
				</button>
				<ul class="dropdown-menu">
					<li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;psort=entry_number">By Entry Number</a></li>
					<?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
					<li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;psort=judging_number">By Judging Number</a></li>
					<?php } ?>
					<li class="small"><a data-fancybox data-type="iframe" class="hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;psort=category">By Style</a></li>
					<li class="small"><a data-fancybox data-type="iframe" class="hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;psort=brewer_name"><?php if ($pro_edition == 0) echo "By Brewer Last Name"; else echo "By Organization Name"; ?></a></li>
					<li class="small"><a data-fancybox data-type="iframe" class="hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;psort=entry_name">By Entry Name</a></li>
				</ul>
			</div>
			<?php if (($totalRows_entry_count > $limit) && ($filter == "default")) { ?>
				<div class="btn-group" role="group">
				<button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
				<span class="fa fa-print"></span> Print All...
				<span class="caret"></span>
				</button>
				<ul class="dropdown-menu">
					<li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;view=all&amp;psort=entry_number">By Entry Number</a></li>
					<li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;view=all&amp;psort=judging_number">By Judging Number</a></li>
					<li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;view=all&amp;psort=category">By Style</a></li>
					<li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;view=all&amp;psort=brewer_name">By Brewer Last Name</a></li>
					<li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=admin&amp;go=entries&amp;action=print&amp;view=all&amp;psort=entry_name">By Entry Name</a></li>
				</ul>
			</div>
			<?php } ?>
		</div><!-- ./button group -->
		<?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
		<div class="btn-group <?php echo $hidden_sm; ?>" role="group" aria-label="batchReprintLabels">
			<button type="button" class="btn btn-default" data-toggle="modal" data-target="#batchLabelReprintModal">
			<span class="fa fa-print"></span> Print Participant Bottle Labels
			</button>
		</div><!-- ./button group -->
		<?php } ?>
		<?php } ?>
		<?php if ($totalRows_log > 0) {

			// Whenever a category/brewer/paid-status filter is applied, scope the bulk actions
			// below to just what's currently shown instead of the whole entries table - see
			// process_brewing.inc.php's matching where() scoping for action=paid/unpaid/received/
			// not-received/confirmed, which mirrors this same $filter/$bid/$view combination.
			$bulk_action_filtered = (($filter != "default") || ($bid != "default") || ($view != "default"));
			$bulk_action_qs = "";
			if ($filter != "default") $bulk_action_qs .= "&amp;filter=".urlencode($filter);
			if ($bid != "default") $bulk_action_qs .= "&amp;bid=".urlencode($bid);
			if ($view != "default") $bulk_action_qs .= "&amp;view=".urlencode($view);
			$bulk_action_scope_label = $bulk_action_filtered ? "the ".$totalRows_log." entries shown" : "ALL entries";
		?>
		<div class="btn-group" role="group" aria-label="markEntriesAs">
			<div class="btn-group" role="group">
				<button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
				<span class="fa fa-check-circle"></span> Admin Actions
				<span class="caret"></span>
				</button>
				<ul class="dropdown-menu">
					<li class="small"><a class="hide-loader" href="<?php echo $base_url; ?>includes/process.inc.php?action=paid&amp;dbTable=<?php echo $brewing_db_table.$bulk_action_qs; ?>" data-confirm="Are you sure? This will mark <?php echo $bulk_action_scope_label; ?> as paid and could be a large pain to undo."><?php echo $bulk_action_filtered ? "Mark Shown as Paid" : "Mark All as Paid"; ?></a></li>
					<li class="small"><a class="hide-loader" href="<?php echo $base_url; ?>includes/process.inc.php?action=unpaid&amp;dbTable=<?php echo $brewing_db_table.$bulk_action_qs; ?>" data-confirm="Are you sure? This will mark <?php echo $bulk_action_scope_label; ?> as unpaid and could be a large pain to undo."><?php echo $bulk_action_filtered ? "Un-Mark Shown as Paid" : "Un-Mark All as Paid"; ?></a></li>
					<li class="small"><a class="hide-loader" href="<?php echo $base_url; ?>includes/process.inc.php?action=received&amp;dbTable=<?php echo $brewing_db_table.$bulk_action_qs; ?>" data-confirm="Are you sure? This will mark <?php echo $bulk_action_scope_label; ?> as received and could be a large pain to undo."><?php echo $bulk_action_filtered ? "Mark Shown as Received" : "Mark All as Received"; ?></a></li>
					<li class="small"><a class="hide-loader" href="<?php echo $base_url; ?>includes/process.inc.php?action=not-received&amp;dbTable=<?php echo $brewing_db_table.$bulk_action_qs; ?>" data-confirm="Are you sure? This will mark <?php echo $bulk_action_scope_label; ?> as NOT received and could be a large pain to undo."><?php echo $bulk_action_filtered ? "Un-Mark Shown as Received" : "Un-Mark All as Received"; ?></a></li>
					<li class="small"><a class="hide-loader" href="<?php echo $base_url; ?>includes/process.inc.php?action=confirmed&amp;dbTable=<?php echo $brewing_db_table.$bulk_action_qs; ?>" data-confirm="Are you sure? This will mark <?php echo $bulk_action_scope_label; ?> as confirmed and could be a large pain to undo."><?php echo $bulk_action_filtered ? "Confirm Shown Entries" : "Confirm All Entries"; ?></a></li>
					<?php if (!$bulk_action_filtered) { ?>
					<li class="small"><a class="hide-loader" href="<?php echo $base_url; ?>includes/process.inc.php?action=purge&amp;go=unconfirmed" data-confirm="Are you sure? This will delete ALL unconfirmed entries and/or entries without special ingredients/classic style info that require them from the database - even those that are less than 24 hours old. This cannot be undone.">Purge All Unconfirmed Entries</a></li>
					<li class="small"><a class="hide-loader" href="<?php echo $base_url; ?>includes/process.inc.php?action=purge&amp;go=unpaid" data-confirm="Are you sure? This will delete ALL unpaid entries from the database and cannot be undone.">Purge All Unpaid Entries</a></li>
					<?php } ?>
					<?php if ((!$bulk_action_filtered) && ($_SESSION['userAdminObfuscate'] == 0)) { ?>
					<li class="small"><a class="hide-loader" data-confirm="Are you sure you want to regenerate judging numbers for all entries? This will over-write all judging numbers, including those that have been assigned via the barcode or QR Code scanning function. The process may take a while depending upon the number of entires in your database." href="<?php echo $base_url; ?>includes/process.inc.php?section=admin&amp;go=<?php echo $go; ?>&amp;action=generate_judging_numbers&amp;sort=default">Regenerate Judging Numbers (Random)</a></li>
					<li class="small"><a class="hide-loader" data-confirm="Are you sure you want to regenerate judging numbers for all entries? This will over-write all judging numbers, including those that have been assigned via the barcode or QR Code scanning function. The process may take a while depending upon the number of entires in your database. PLEASE NOTE that judging numbers will be in the following format: XX-123 (where XX is the category number or name)." href="<?php echo $base_url; ?>includes/process.inc.php?section=admin&amp;go=<?php echo $go; ?>&amp;action=generate_judging_numbers&amp;sort=legacy">Regenerate Judging Numbers (With Style Number Prefix)</a></li>
					<li class="small"><a class="hide-loader" data-confirm="Are you sure you want to regenerate judging numbers for all entries? This will over-write all judging numbers, including those that have been assigned via the barcode or QR Code scanning function. The process may take a while depending upon the number of entires in your database." href="<?php echo $base_url; ?>includes/process.inc.php?section=admin&amp;go=<?php echo $go; ?>&amp;action=generate_judging_numbers&amp;sort=identical">Regenerate Judging Numbers (Same as Entry Numbers)</a></li>
					<?php } ?>
				</ul>
				</ul>
			</div>
		</div><!-- ./button group -->
		<?php } ?>
		<div class="btn-group pull-right <?php echo $hidden_sm; ?>" role="group" aria-label="entryStatus">
	        <div class="btn-group" role="group">
	            <button type="button" class="btn btn-success" data-toggle="modal" data-target="#entryStatusModal">
	              <?php if ($view == "paid") echo "Paid"; elseif ($view == "unpaid") echo "Unpaid"; else echo "All" ?> Entry Status
	            </button>
	        </div>
	    </div>
	</div>
</div>
<div class="bcoem-admin-element hidden-print row hidden-xs">
	<?php $all_email_display = implode(", ",array_unique($copy_paste_all_emails));
	if (!empty($all_email_display))	{ ?>
	<div class="col-md-12">
	<!-- All Participant Email Addresses Modal -->
	   <div class="btn-group hidden-xs hidden-sm" role="group" aria-label="All Participants with Entries Email Addresses">
			<button type="button" class="btn btn-info" data-toggle="modal" data-target="#allEmailModal">
				  All Participants with Entries Email Addresses
				</button>
		</div><!-- ./button group -->
		<!-- Modal -->
		<div class="modal fade" id="allEmailModal" tabindex="-1" role="dialog" aria-labelledby="allEmailModalLabel">
			<div class="modal-dialog" role="document">
				<div class="modal-content">
					<div class="modal-header bcoem-admin-modal">
						<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<h4 class="modal-title" id="allEmailModalLabel">All Participants with Entries Email Addresses</h4>
					</div>
					<div class="modal-body">
						<p>Copy and paste the list below into your favorite email program to contact all participants with entries.</p>
						<textarea class="form-control" rows="8"><?php echo h(ltrim($all_email_display," "))
						?></textarea>
					</div>
					<div class="modal-footer">
					<button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
				</div>
				</div>
			</div>
		</div><!-- ./modal -->
		<?php }
		$paid_email_display = implode(", ",array_unique($copy_paste_paid_emails));
		if (!empty($paid_email_display)) { ?>
		<!-- All Participants with Paid Entries Email Addresses Modal -->
		<div class="btn-group hidden-xs hidden-sm" role="group" aria-label="...">
			<button type="button" class="btn btn-info" data-toggle="modal" data-target="#paidEmailModal">
				  All Participants with Paid Entries Email Addresses
				</button>
		</div><!-- ./button group -->
		<!-- Modal -->
		<div class="modal fade" id="paidEmailModal" tabindex="-1" role="dialog" aria-labelledby="paidEmailModalLabel">
			<div class="modal-dialog" role="document">
				<div class="modal-content">
					<div class="modal-header bcoem-admin-modal">
						<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<h4 class="modal-title" id="paidEmailModalLabel">All Participants with Paid Entries Email Addresses</h4>
					</div>
					<div class="modal-body">
						<p>Copy and paste the list below into your favorite email program to contact participants with <strong>PAID</strong> entries.</p>
						<textarea class="form-control" rows="8"><?php echo h(ltrim($paid_email_display)); ?></textarea>
					</div>
					<div class="modal-footer">
					<button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
				</div>
				</div>
			</div>
		</div><!-- ./modal -->
		<?php }
		$unpaid_email_display = implode(", ",array_unique($copy_paste_unpaid_emails));
		if (!empty($unpaid_email_display)) { ?>
		<div class="btn-group hidden-xs hidden-sm" role="group" aria-label="...">
			<button type="button" class="btn btn-info" data-toggle="modal" data-target="#unpaidEmailModal">
				  All Participants with Unpaid Entries Email Addresses
				</button>
		</div><!-- ./button group -->
		<!-- All Participants with Unpaid Entries Email Addresses Modal -->
		<div class="modal fade" id="unpaidEmailModal" tabindex="-1" role="dialog" aria-labelledby="unpaidEmailModalLabel">
			<div class="modal-dialog" role="document">
				<div class="modal-content">
					<div class="modal-header bcoem-admin-modal">
						<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<h4 class="modal-title" id="unpaidEmailModalLabel">All Participants with Unpaid Entries Email Addresses</h4>
					</div>
					<div class="modal-body">
						<p>Copy and paste the list below into your favorite email program to contact participants with <strong>UNPAID</strong> entries.</p>
						<textarea class="form-control" rows="8"><?php echo h(ltrim($unpaid_email_display)); ?></textarea>
					</div>
					<div class="modal-footer">
					<button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
				</div>
				</div>
			</div>
		</div><!-- ./modal -->
		<?php } ?>
		<!-- Entry status modal -->
    <!-- Modal -->
    <div class="modal fade" id="entryStatusModal" tabindex="-1" role="dialog" aria-labelledby="entryStatusModalLabel">
      	<div class="modal-dialog" role="document">
        	<div class="modal-content">
          		<div class="modal-header bcoem-admin-modal">
            		<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            		<h4 class="modal-title" id="entryStatusModalLabel"><?php if ($view == "paid") echo "Paid"; elseif ($view == "unpaid") echo "Unpaid"; else echo "All" ?> Entry Status</h4>
          		</div>
                <div class="modal-body">
                    <div class="bcoem-sidebar-panel">
                        <strong class="text-info">Confirmed Entries<?php echo $sidebar_extension; ?></strong><span class="pull-right"><?php echo $totalRows_log_confirmed; if ((!empty($row_limits['prefsEntryLimit'])) && ($view == "default")) echo " of ".$row_limits['prefsEntryLimit']; ?></span>
                    </div>
                    <div class="bcoem-sidebar-panel">
                        <strong class="text-info">Unconfirmed Entries<?php echo $sidebar_extension; ?></strong><span class="pull-right"><?php echo $entries_unconfirmed; ?></span>
                    </div>
                    <?php if (($filter == "default") && ($bid == "default") && ($view == "default")) { ?>
                    <div class="bcoem-sidebar-panel">
                        <strong class="text-info">Paid Confirmed Entries<?php echo $sidebar_extension; ?></strong><span class="pull-right"><?php echo $sidebar_paid_entries; ?></span>
                    </div>
                    <div class="bcoem-sidebar-panel">
                        <strong class="text-info">Unpaid Confirmed Entries<?php echo $sidebar_extension; ?></strong><span class="pull-right"><?php echo $sidebar_unpaid_entries; ?></span>
                    </div>
                    <div class="bcoem-sidebar-panel">
                        <strong class="text-info">Received Entries</strong><span class="pull-right"><?php echo $total_nopay_received; ?></span>
                    </div>
                    <div class="bcoem-sidebar-panel">
                        <strong class="text-info">Total Fees<?php echo $sidebar_extension; ?></strong><span class="pull-right"><?php echo $currency_symbol.number_format($total_fees,2); ?></span>
                    </div>
                    <?php } ?>
                    <?php if (($view == "paid") || ($view == "default")) { ?>
                    <div class="bcoem-sidebar-panel">
                        <strong class="text-info">Total Fees Paid<?php echo $sidebar_extension; ?></strong> <?php if (session_pref_enabled('prefsVouchers', 1)) { ?><small>(Less Vouchers)</small><?php } ?><span class="pull-right"><?php echo $currency_symbol.number_format($total_fees_paid,2); ?></span>
                    </div>
                    <?php } ?>
                    <?php if (($view == "unpaid") || ($view == "default")) { ?>
                    <div class="bcoem-sidebar-panel">
                        <strong class="text-info">Total Fees Unpaid <?php echo $sidebar_extension; ?></strong><span class="pull-right"><?php echo $currency_symbol.number_format($total_fees_unpaid,2); ?></span>
                    </div>
                    <?php } ?>
                </div>
                <div class="modal-footer">
            	<button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
            </div>
        	</div>
      	</div>
    </div><!-- ./modal -->
	</div>
</div>
<?php } // end if ($dbTable == "default") ?>

<?php } // end if ($action != "print") ?>

<?php if ($totalRows_log > 0) { ?>
<?php
	// DataTables (1.10.12 on this page) ignores aoColumns' sWidth for these two
	// columns regardless of bAutoWidth - force it with CSS instead, which wins
	// over whatever inline width DataTables itself sets on the th/td.
	$loc_box_col = ($pro_edition == 0) ? 13 : 12;
	$bottles_col = ($pro_edition == 0) ? 14 : 13;
?>
<style>
#sortable th:nth-child(<?php echo $loc_box_col; ?>),
#sortable td:nth-child(<?php echo $loc_box_col; ?>),
#sortable th:nth-child(<?php echo $bottles_col; ?>),
#sortable td:nth-child(<?php echo $bottles_col; ?>) {
	width: 90px !important;
	max-width: 90px !important;
}
</style>
<table class="table table-responsive table-bordered" id="sortable">
<thead>
    <tr>
        <th nowrap>Entry</th>
        <th nowrap>Judging <?php if (($action != "print") && ($dbTable == "default") && ($_SESSION['userAdminObfuscate'] == 0)) { ?><a href="#" tabindex="0" role="button" data-toggle="popover" data-trigger="hover" data-placement="auto top" data-container="body" title="Judging Numbers" data-content="Judging numbers are random six-digit numbers that are automatically assigned by the system. You can override each judging number when scanning in barcodes, QR Codes, or by entering it in the field provided. Judging numbers must be six characters and cannot include the ^ character. The ^ character will be converted to a dash (-) upon submit. Use leading zeroes (e.g., 000123 or 01-001, etc.). Alpha characters will be converted to lower case for consistency and system use."><span class="<?php echo $hidden_md; ?> hidden-print fa fa-question-circle"></span></a><?php } ?></th>
        <th class="<?php echo $hidden_md; ?>">Name</th>
        <th>Style</th>
        <th class="<?php echo $hidden_sm; ?>" width="12%"><?php if ($pro_edition == 1) echo "Organization"; else echo "Brewer"; ?></th>
        <?php if ($pro_edition == 0) { ?>
        <th class="<?php echo $hidden_md; ?> hidden-print">Club</th>
        <?php } ?>
        <th class="<?php echo $hidden_md; ?> hidden-print">Updated</th>
		<th class="<?php echo $hidden_sm; ?>"><?php echo $label_drop_off; ?></th>
        <th class="<?php echo $hidden_sm; ?>" width="3%">P<span class="hidden-md">aid?</span></th>
        <th class="<?php echo $hidden_sm; ?>" width="3%">R<span class="hidden-md">ec'd?</span></th>
        <th class="<?php echo $hidden_md; ?> " width="10%">Admin Notes <?php if (($action != "print") &&  ($dbTable == "default")) { ?><a href="#" tabindex="0" role="button" data-toggle="popover" data-trigger="hover" data-placement="auto top" data-container="body" data-html="true" title="Admin Notes" data-content="Catch-all for any information Admins may need for individual entries such as &quot;received damaged,&quot; &quot;maybe mis-categorized,&quot; etc. 255 character limit."><span class="<?php echo $hidden_md; ?> hidden-print fa fa-question-circle"></span></a><?php } ?></th>
        <th class="<?php echo $hidden_md; ?> " width="10%">Staff Notes <?php if (($action != "print") &&  ($dbTable == "default")) { ?><a href="#" tabindex="0" role="button" data-toggle="popover" data-trigger="hover" data-placement="auto top" data-container="body" data-html="true" title="Staff Notes" data-content="Catch-all for any information staff may need to know about individual entries such as &quot;single 750ml bottle,&quot; &quot;missing MBOS bottle,&quot; etc. Notes entered here are printed on pullsheets. 255 character limit."><span class="<?php echo $hidden_md; ?> hidden-print fa fa-question-circle"></span></a><?php } ?></th>
        <th class="<?php echo $hidden_sm; ?>">Loc<span class="hidden-md">/Box</span></th>
        <th class="<?php echo $hidden_sm; ?>">Bottles<span class="hidden-md"> Rec'd</span> <a href="#" tabindex="0" role="button" data-toggle="popover" data-trigger="hover" data-placement="auto top" data-container="body" title="Bottles Received" data-content="Actual bottle count taken at check-in. A warning icon appears if it doesn't match what the brewer promised or what this competition requires."><span class="<?php echo $hidden_md; ?> hidden-print fa fa-question-circle"></span></a></th>
        <?php if ($action != "print") { ?><th class="hidden-xs hidden-sm hidden-print">Actions</th><?php } ?>
    </tr>
</thead>
<tbody>
<?php echo $tbody_rows; ?>
</tbody>
</table>
<?php if ($action != "print") {
	if (($dbTable == "default") && ($totalRows_entry_count >= $_SESSION['prefsRecordLimit']))	{
	if (($filter == "default") && ($bid == "default")) $total_paginate = $totalRows_entry_count;
	else $total_paginate = $totalRows_log;
	}
?>
<?php if ($dbTable == "default") { ?>
<div class="bcoem-admin-element hidden-print">
	<input type="submit" name="Submit" id="brewing-submit" class="btn btn-primary" aria-describedby="helpBlock" value="Update Entries" disabled />
	<span id="brewing-update-button-enabled" class="help-block">Select "Update Entries" <em>before</em> paging through records.</span>
    <span id="brewing-update-button-disabled" class="help-block">The "Update Entries" button has been disabled since data is being saved successfully as it is being entered.</span>
</div>
<?php } ?>
<input type="hidden" name="relocate" value="<?php echo relocate($base_url."index.php?section=admin&go=entries","default",$msg,$id); ?>">
</form>
<?php } ?>
<?php } else echo "<div class=\"container-fluid\"><div class=\"row\"><div class=\"col-md-12\"><p>No entries have been added to the database yet.</p></div></div></div>"; ?>
<?php if (($totalRows_log > 0) && ($_SESSION['userAdminObfuscate'] == 0)) { ?>
<!-- Modal - deliberately placed outside <form name="form1"> above: a <form> cannot be
     nested inside another <form>, and this modal needs its own form to POST bid[] to a
     different action/target than form1's bulk-update submit. -->
<div class="modal fade" id="batchLabelReprintModal" tabindex="-1" role="dialog" aria-labelledby="batchLabelReprintModalLabel">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <form name="batchReprintForm" id="batchReprintForm" method="post" action="<?php echo $base_url; ?>includes/output.inc.php?section=entry-form-batch" target="_blank" class="hide-loader-form-submit">
        <div class="modal-header">
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
          <h4 class="modal-title" id="batchLabelReprintModalLabel">Print Bottle Labels for Participants</h4>
        </div>
        <div class="modal-body">
          <p>Select one or more participants from the dropdown below. All bottle labels for the selected particpants' entries will be housed in a single print job.</p>
          <?php echo participant_choose_batch_reprint($brewer_db_table,$brewing_db_table,$pro_edition); ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
          <button type="submit" id="batchReprintPrintBtn" class="btn btn-primary" disabled>Print</button>
        </div>
      </form>
    </div>
  </div>
</div><!-- ./modal -->
<script type="text/javascript">
$(document).ready(function() {

	function batchReprintUpdatePrintButton() {
		var selected = $('#batchReprintBid').val();
		$('#batchReprintPrintBtn').prop('disabled', !selected || selected.length === 0);
	}

	$('#batchReprintBid').on('change', batchReprintUpdatePrintButton);

	// Clear the selection (and re-disable Print) whenever the modal closes,
	// whether by Cancel/X/backdrop/Esc or because the Print button just
	// submitted - so it always reopens in a clean, empty state.
	$('#batchLabelReprintModal').on('hidden.bs.modal', function () {
		$('#batchReprintBid').selectpicker('val', []);
		batchReprintUpdatePrintButton();
	});

	// Dismiss the modal once the print job's new tab has been requested -
	// target="_blank" means this page never navigates away, so it's safe to
	// hide immediately in the same submit handler.
	$('#batchReprintForm').on('submit', function () {
		$('#batchLabelReprintModal').modal('hide');
	});

});
</script>
<?php } ?>