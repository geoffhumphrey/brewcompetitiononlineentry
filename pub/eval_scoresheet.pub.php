<?php

include(LIB.'output.lib.php');

$eid = "";
$uid = "";
$style = "";
$entry_info_html = "";
$judge_info_html = "";
$scoresheet_version = "";
$entry_not_found = "";
$header_elements = "";
$sticky_score_tally = "";
$guidelines_toggle_btn = "";
$guidelines_offcanvas_html = "";
$eval_nav_buttons = "";
$eval_score = 0;
$eval_prevent_edit = FALSE;
$entry_found = FALSE;
$mead_cider = FALSE;
$beer = FALSE;
$cider = FALSE;
$mead = FALSE;
$nw_cider = FALSE;
$scored_previously = FALSE;
$consensus_match = FALSE;
$auto_logout_extension = FALSE;
$evals = array();
$judge_scores = array();
$consensus_scores = array();
$other_judge_scores = "";
$other_judge_consensus_scores = "";
$other_judge_previous_consensus = array();
$my_consensus_score = "";
$evalPosition = "";

/*
if (HOSTED) $styles_db_table = "bcoem_shared_styles";
else
*/
$styles_db_table = $prefix."styles";

/**
 * Default judge range is 7 points, a commonly accepted
 * range. 
 */

if (isset($_SESSION['jPrefsScoreDispMax'])) $score_range = $_SESSION['jPrefsScoreDispMax'];
else $score_range = 7;

/**
 * BJCP 2015 and BJCP 2021 exceptions.
 * BJCP 2021 will be integrated when the BJCP website is updated
 * with the 2021 guidelines. See coding below.
 */

$bjcp2015_exceptions = array(
  "27A1" => "//bjcp.org/style/2015/27/27A/historical-beer-gose/",
  "27A2" => "//bjcp.org/style/2015/27/27A/historical-beer-piwo-grodziskie/",
  "27A3" => "//bjcp.org/style/2015/27/27A/historical-beer-lichtenhainer/",
  "27A4" => "//bjcp.org/style/2015/27/27A/historical-beer-roggenbier/",
  "27A5" => "//bjcp.org/style/2015/27/27A/historical-beer-sahti/",
  "27A6" => "//bjcp.org/style/2015/27/27A/historical-beer-kentucky-common/",
  "27A7" => "//bjcp.org/style/2015/27/27A/historical-beer-pre-prohibition-lager/",
  "27A8" => "//bjcp.org/style/2015/27/27A/historical-beer-pre-prohibition-porter/",
  "27A9" => "//bjcp.org/style/2015/27/27A/historical-beer-london-brown-ale/",
  "21B1" => "//bjcp.org/style/2015/21/21B/specialty-ipa-belgian-ipa/",
  "21B2" => "//bjcp.org/style/2015/21/21B/specialty-ipa-black-ipa/",
  "21B3" => "//bjcp.org/style/2015/21/21B/specialty-ipa-brown-ipa/",
  "21B4" => "//bjcp.org/style/2015/21/21B/specialty-ipa-red-ipa/",
  "21B5" => "//bjcp.org/style/2015/21/21B/specialty-ipa-rye-ipa/",
  "21B6" => "//bjcp.org/style/2015/21/21B/specialty-ipa-white-ipa/",
  "21B7" => "//bjcp.org/beer-styles/21b-specialty-ipa-new-england-ipa/",
  "17A1" => "//bjcp.org/beer-styles/17a-british-strong-ale-burton-ale/",
  "PRX1" => "//bjcp.org/beer-styles/x1-dorada-pampeana/",
  "PRX2" => "//bjcp.org/beer-styles/x2-ipa-argenta/",
  "PRX3" => "//bjcp.org/beer-styles/x3-italian-grape-ale/",
  "PRX4" => "//bjcp.org/beer-styles/x4-catharina-sour/",
  "PRX5" => "//bjcp.org/beer-styles/x5-new-zealand-pilsner/"
);

$bjcp2021_exceptions = array(
  "17A1" => "//bjcp.org/beer-styles/17a-british-strong-ale-burton-ale/",
  "21B1" => "//bjcp.org/style/2021/21/21B/specialty-ipa-belgian-ipa/",
  "21B2" => "//bjcp.org/style/2021/21/21B/specialty-ipa-black-ipa/",
  "21B3" => "//bjcp.org/style/2021/21/21B/specialty-ipa-brown-ipa/",
  "21B4" => "//bjcp.org/style/2021/21/21B/specialty-ipa-red-ipa/",
  "21B5" => "//bjcp.org/style/2021/21/21B/specialty-ipa-rye-ipa/",
  "21B6" => "//bjcp.org/style/2021/21/21B/specialty-ipa-white-ipa/",
  "27A1" => "//bjcp.org/style/2021/27/27A/historical-beer-kellerbier/",
  "27A2" => "//bjcp.org/style/2021/27/27A/historical-beer-kentucky-common/",
  "27A3" => "//bjcp.org/style/2021/27/27A/historical-beer-lichtenhainer/",
  "27A4" => "//bjcp.org/style/2021/27/27A/historical-beer-london-brown-ale/",
  "27A5" => "//bjcp.org/style/2021/27/27A/historical-beer-piwo-grodziskie/",
  "27A6" => "//bjcp.org/style/2021/27/27A/historical-beer-pre-prohibition-lager/",
  "27A7" => "//bjcp.org/style/2021/27/27A/historical-beer-pre-prohibition-porter/",
  "27A8" => "//bjcp.org/style/2021/27/27A/historical-beer-roggenbier/",
  "27A9" => "//bjcp.org/style/2021/27/27A/historical-beer-sahti/",
  "LSX1" => "//bjcp.org/beer-styles/x1-dorada-pampeana/",
  "LSX2" => "//bjcp.org/beer-styles/x2-ipa-argenta/",
  "LSX3" => "//bjcp.org/beer-styles/x3-italian-grape-ale/",
  "LSX4" => "//bjcp.org/beer-styles/x4-catharina-sour/",
  "LSX5" => "//bjcp.org/beer-styles/x5-new-zealand-pilsner/"
);

/**
 * When admins edit a scoresheet, the $bid var will be in the URL.
 * $bid is judge's user id.
 */

if ($bid == "default") {
  $judge_id = $_SESSION['user_id'];
  $eval_source = 1; // From user judging dashboard
}

else {
  $judge_id = $bid;
  $eval_source = 0; // From Admin
}

if (isset($_POST['participants'])) $eval_source = 0;

// If a draft (autosaved, not yet submitted) already exists for this judge
// on this entry, its own evalScoresheet - not the session's current default
// or an incoming sort param - decides which template renders below;
// otherwise re-entering a draft after the competition's scoresheet
// preference changed (or, in TESTING mode, after choosing a different type
// than today's default) would silently load the wrong form.
if ($action == "add") {
  $db_conn->where('eid', $id);
  $db_conn->where('evalJudgeInfo', $judge_id);
  $db_conn->where('evalDraft', '1');
  $db_conn->orderBy('id', 'DESC');
  $row_eval_draft_type = $db_conn->getOne($prefix."evaluation", "evalScoresheet");
  if (!empty($row_eval_draft_type)) $sort = $row_eval_draft_type['evalScoresheet'];
}

if (empty($row_judging_prefs['jPrefsScoresheet'])) $judging_scoresheet = 1;
elseif (!isset($_SESSION['jPrefsScoresheet'])) $judging_scoresheet = 1;
else $judging_scoresheet = $_SESSION['jPrefsScoresheet'];

if (is_numeric($sort)) $judging_scoresheet = $sort;

if ($judging_scoresheet == 1) {
  $output_form = "full_output.eval.php";
  $scoresheet_form = "eval_scoresheet_full.pub.php";
  $process_type = "process-eval-full";
  $scoresheet_version = $label_classic_version;
}

if ($judging_scoresheet == 2) {
  $output_form = "checklist_output.eval.php";
  $scoresheet_form = "eval_scoresheet_checklist.pub.php";
  $process_type = "process-eval-checklist";
  $scoresheet_version = $label_checklist_version;
}

if (($judging_scoresheet == 3) || ($judging_scoresheet == 4)) {
  $output_form = "structured_output.eval.php";
  $scoresheet_form = "eval_scoresheet_structured.pub.php";
  $process_type = "process-eval-structured";
  $scoresheet_version = $label_structured_version;
}

/** 
 * When a user is adding a new evaluation.
 * If there's an entry_number $_POST var, indicates
 * that the scoresheet is being added by a non-admin
 * on-the-fly.
 */

$query_style = "";
$style_table = "";

if ($action == "add") {

  $submit_button_text = $label_submit_evaluation;

  if (isset($_POST['entry_number'])) {

    $id = ltrim(sterilize($_POST['entry_number']),"0");
    
    if ($_SESSION['prefsDisplaySpecial'] == "E") {
      $db_conn->where("id", $id);
    }

    if ($_SESSION['prefsDisplaySpecial'] == "J") {
      $judging_number = sterilize($_POST['entry_number']);
      $db_conn->where("brewJudgingNumber", $judging_number);
    }

  }

  else $db_conn->where("id", $id);
  $row_entry_info = $db_conn->getOne($prefix."brewing");
  $totalRows_entry_info = $db_conn->count;

  if ($totalRows_entry_info > 0) {
    
    if (($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) {
        // Mead and Cider are each resolvable by their own group-code prefix
        // regardless of which of these two composite names is currently
        // configured - BJCP2026 is a strict superset of BJCP2025 plus mead,
        // so an existing mead entry shouldn't lose its mead-ness just because
        // the competition's style-set preference was reverted/left at
        // BJCP2025. See GitHub issue #1787.
        $first_character = mb_substr($row_entry_info['brewCategorySort'], 0, 1);
        if ($first_character == "M") $chosen_style_set = "BJCP2026";
        elseif ($first_character == "C") $chosen_style_set = "BJCP2025";
        else $chosen_style_set = "BJCP2021";
    }

    else $chosen_style_set = $_SESSION['prefsStyleSet'];

    if ($_SESSION['prefsStyleSet'] == "AABC2025") {
      // AABC2025 is itself a cascade, same idea as BJCP2025/BJCP2026 above, but
      // split by style type rather than category letter: cider styles are tagged
      // AABC2025, everything else is still tagged AABC2022 (see constants.inc.php's
      // own AABC2025 cascade condition). Unlike BJCP's cascades, brewStyleGroup/
      // brewStyleNum CAN collide between the two versions here - cider was fully
      // renumbered for 2025 and reuses the same group/num space the old AABC2022
      // cider styles used (e.g. group 20 num 01 is "New World Cider" under AABC2022
      // but "Common Cider" under AABC2025) - so this must disambiguate by
      // brewStyleType, same as style_set_cascade_where()'s own AABC2025 condition,
      // not just OR the two version strings together.
      list($cascade_where, $cascade_params) = style_set_cascade_where("AABC2025");
      $db_conn->where("(".$cascade_where.") AND brewStyleGroup = ? AND brewStyleNum = ?", array_merge($cascade_params, array($row_entry_info['brewCategorySort'], $row_entry_info['brewSubCategory'])));
    }
    else {
      // A custom style is tagged with the literal active style set at creation time
      // (process_styles.inc.php), never with the cider-only BJCP2025 exception applied
      // above - so a custom (non-cider) style added while BJCP2025 was active never
      // matches $chosen_style_set here. Admit brewStyleOwn='custom' as a fallback, same
      // as the already-correct lookup in process_brewing.inc.php.
      $db_conn->where("(brewStyleVersion = ? OR brewStyleOwn = ?) AND brewStyleGroup = ? AND brewStyleNum = ?", array($chosen_style_set, "custom", $row_entry_info['brewCategorySort'], $row_entry_info['brewSubCategory']));
    }
    $style_table = $prefix."styles";
    $query_style = TRUE;
  }

}

/**
 * When a user is editing an evaluation.
 * Checks are in place to determine whether the 
 * current user is associated with the original
 * eval add.
 */
if ($action == "edit") {

  $submit_button_text = $label_edit_evaluation;
 
  if ($id == "default") {
    $db_conn->where("evalToken", $token);
    $row_eval = $db_conn->getOne($prefix."evaluation");
  }
  else {
    $db_conn->where("id", $id);
    $row_eval = $db_conn->getOne($prefix."evaluation");
  }
  $totalRows_eval = $db_conn->count;

  if ($totalRows_eval > 0) {

    // The row's own stored evalScoresheet is authoritative for which form
    // template to render - never the session's current default or an
    // incoming sort param (both already applied above), which may differ
    // from whatever was in effect (or chosen in TESTING mode) when this
    // evaluation was originally submitted.
    $judging_scoresheet = $row_eval['evalScoresheet'];
    if ($judging_scoresheet == 1) {
      $output_form = "full_output.eval.php";
      $scoresheet_form = "eval_scoresheet_full.pub.php";
      $process_type = "process-eval-full";
      $scoresheet_version = $label_classic_version;
    }
    if ($judging_scoresheet == 2) {
      $output_form = "checklist_output.eval.php";
      $scoresheet_form = "eval_scoresheet_checklist.pub.php";
      $process_type = "process-eval-checklist";
      $scoresheet_version = $label_checklist_version;
    }
    if (($judging_scoresheet == 3) || ($judging_scoresheet == 4)) {
      $output_form = "structured_output.eval.php";
      $scoresheet_form = "eval_scoresheet_structured.pub.php";
      $process_type = "process-eval-structured";
      $scoresheet_version = $label_structured_version;
    }

    $evals = eval_exits($row_eval['eid'],"default",$dbTable);
    $evals_json = json_encode($evals);
 
    $eval_score = $row_eval['evalAromaScore'] + $row_eval['evalAppearanceScore'] + $row_eval['evalFlavorScore'] + $row_eval['evalMouthfeelScore'] + $row_eval['evalOverallScore']; 
    $eid = $row_eval['eid'];
    $uid = $row_eval['uid'];
    $style = $row_eval['evalStyle'];
    if (($_SESSION['userLevel'] > 1) && ($row_eval['evalJudgeInfo'] != $_SESSION['user_id'])) $eval_prevent_edit = TRUE;
    
    $db_conn->where("id", $eid);
    $row_entry_info = $db_conn->getOne($prefix."brewing");
    $totalRows_entry_info = $db_conn->count;
    
    if ($totalRows_entry_info > 0) {
      /*
      if (HOSTED) $query_style = sprintf("SELECT * FROM %s WHERE id='%s' UNION ALL SELECT * FROM %s WHERE id='%s'", $styles_db_table, $style, $prefix."styles", $style);
      else 
      */
      $db_conn->where("id", $style);
      $style_table = $prefix."styles";
      $query_style = TRUE;
    }

  }

}

if (!empty($query_style)) {
  $row_style = $db_conn->getOne($style_table);
  $totalRows_style = $db_conn->count;
}

if ($totalRows_entry_info > 0) {
  $judge_scores = eval_exits($row_entry_info['id'],"judge_scores",$dbTable);
  if ($action == "add") $flight_count_info = flight_count_info($id,0,$judge_id);
  if ($action == "edit") $flight_count_info = flight_count_info($eid,0,$row_eval['evalJudgeInfo']);

  if (!empty($judge_scores)) {
    $scored_previously = TRUE;
    $consensus_scores = eval_exits($row_entry_info['id'],"consensus_scores",$dbTable);
    if (count(array_unique($consensus_scores)) === 1) $consensus_match = TRUE;
    $other_judge_scores .= sprintf("%s: ".rtrim(display_array_content($judge_scores,2),", "),$label_judge_score);
    $other_judge_consensus_scores .= sprintf("%s: ".rtrim(display_array_content($consensus_scores,2),", "),$label_judge_consensus_scores);
    if (isset($row_eval['evalFinalScore'])) $my_consensus_score .= sprintf("%s: <span id=\"my-consensus-score\">".$row_eval['evalFinalScore']."</span>",$label_your_consensus_score);
  }

  // Always exclude this judge's own already-saved score from the comparison set while editing -
  // not just when it currently disagrees with the others. Previously, a lone judge (or one whose
  // score already matched everyone else's) kept seeing their own prior value in this set, so
  // typing a different consensus score triggered a false "doesn't match the other judge" warning
  // against themselves. See GitHub issue #1469.
  if ($action == "edit") $consensus_scores = array_diff($consensus_scores,array($row_eval['evalFinalScore']));

  if (isset($_POST['entry_number'])) {
    
    // Get table info
    $db_conn->where("flightEntryID", $row_entry_info['id']);
    $db_conn->orderBy('id', 'DESC');
    $row_flight_info = $db_conn->getOne($prefix."judging_flights", "flightTable");

    if ($row_flight_info) $filter = $row_flight_info['flightTable'];

  }

}


/**
 * Included Descriptors are used by multiple functions.
 * Depends upon query of style db table.
 */
include (EVALS.'descriptors.eval.php');

if ($totalRows_entry_info > 0) $entry_found = TRUE;

if ($entry_found) {

  if ($row_style['brewStyleType'] == 2) $cider = TRUE;
  elseif ($row_style['brewStyleType'] == 3) $mead = TRUE;
  else $beer = TRUE;

  if ($judging_scoresheet == 4) {
    $cider = TRUE;
    $nw_cider = TRUE;
    if ($sort == 4) $scoresheet_version .= " &ndash; Northwest Cider Cup";
    else $scoresheet_version .= " &ndash; ".$_SESSION['style_set_long_name'];
  }

  // If style is Cider (2) or Mead (3), only use full scoresheet instad of checklist
  if ((($judging_scoresheet == 1) || ($judging_scoresheet == 2)) && (($cider) || ($mead))) {
    $output_form = "full_output.eval.php";
    $scoresheet_form = "eval_scoresheet_full.pub.php";
    $process_type = "process-eval-full";
    $mead_cider = TRUE;
    $scoresheet_version = $label_classic_version;
  }

  if ($action == "add") {
    $eid = $id;
    if (isset($_POST['entry_number'])) {
      $eid = $row_entry_info['id'];
    }
    $uid = $row_entry_info['brewBrewerID'];
    $style = $row_style['id'];
  }

  // Standardize entry identifier to 6-digits
  if ($_SESSION['prefsDisplaySpecial'] == "J") $number = sprintf("%06s",$row_entry_info['brewJudgingNumber']);
  else $number = sprintf("%06s",$row_entry_info['id']);

  // Standardize style number display
  $style_num = style_number_const($row_style['brewStyleGroup'],$row_style['brewStyleNum'],$_SESSION['style_set_display_separator'],0);

  // Build auto logout extended display
  if ($auto_logout_extension) {
    $entry_info_html .= sprintf("<div class=\"alert alert-info\"><strong><i class=\"fa fa-info-circle\"></i> %s:</strong> %s</div>",$label_please_note,$evaluation_info_072);
  }

  // Build entry info display
  //$entry_info_html .= "<h3>".$label_info." <a id=\"show-hide-entry-info-btn\" data-bs-toggle=\"collapse\" href=\"#scoresheet-entry-info\" aria-controls=\"scoresheet-entry-info\"><i id=\"toggle-icon-entry-info\" class=\"fa fa-chevron-circle-up\"></i></a></h3>";

  $entry_info_html .= "<h3>".$label_info."</h3>";
  $entry_info_html .= "<section class=\"row mb-3\">";
  $entry_info_html .= "<div class=\"col-12 ps-0\">";

  $entry_info_html .= "<section class=\"alert alert-teal\">";

  $entry_info_html .= "<div class=\"row mb-3\">";
  $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_number."</strong></div>";
  $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$number."</div>";
  $entry_info_html .= "</div>";

  $entry_info_html .= "<div class=\"row mb-3\">";
  if ($nw_cider) $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$_SESSION['style_set_short_name']." ".$label_category."</strong></div>";
  else $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$_SESSION['style_set_short_name']." ".$label_style."</strong></div>";
  $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">";

  // Style Links
  $style_link = "";
  $style_concat = ltrim($row_style['brewStyleGroup'],"0").strtoupper($row_style['brewStyleNum']);

  if (!empty($row_style['brewStyleLink'])) {
    
    if ($_SESSION['prefsStyleSet'] == "BJCP2015") {

      if (array_key_exists($style_concat, $bjcp2015_exceptions)) $style_link = $bjcp2015_exceptions[$style_concat];
      else $style_link = "//bjcp.org/style/2015/".ltrim($row_style['brewStyleGroup'],"0")."/".$style_concat."/";
      
    }
    
    else $style_link = $row_style['brewStyleLink'];

  }

  elseif (($_SESSION['prefsStyleSet'] == "BJCP2021") || ($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) {

    $first_character = mb_substr($row_style['brewStyleGroup'], 0, 1);

    // Exceptions
    if (array_key_exists($style_concat, $bjcp2021_exceptions)) $style_link = $bjcp2021_exceptions[$style_concat];

    // 2021 update was beer only; find numbered styles
    elseif (is_numeric(ltrim($row_style['brewStyleGroup'],"0"))) $style_link = "//bjcp.org/style/2021/".ltrim($row_style['brewStyleGroup'],"0")."/".$style_concat."/";

    // 2025 update was cider only; find styles that begin with C - BJCP2026
    // reuses these same cider styles unchanged, so it needs this link too.
    elseif ((($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) && ($first_character == "C")) $style_link = "//bjcp.org/style/2025/".ltrim($row_style['brewStyleGroup'],"0")."/".$style_concat."/";

    // If mead, use 2015 link
    else $style_link = "//bjcp.org/style/2015/".ltrim($row_style['brewStyleGroup'],"0")."/".$style_concat."/";

  }

  if (empty($style_link)) {

    $entry_info_html .= $style_num." ".$row_style['brewStyle'];
    if (($_SESSION['prefsStyleSet'] == "BJCP2021") || ($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) $entry_info_html .= "<a style=\"margin-left:10px;\" href=\"https://www.bjcp.org/bjcp-style-guidelines\" target=\"_blank\"><i class=\"small fa fa-external-link\"></i></a>";
    if (($_SESSION['prefsStyleSet'] == "AABC") || ($_SESSION['prefsStyleSet'] == "AABC2022") || ($_SESSION['prefsStyleSet'] == "AABC2025")) $entry_info_html .= "<a style=\"margin-left:10px;\" href=\"https://aabc.asn.au/docs/AABC2025StyleGuidelines.pdf\" target=\"_blank\"><i class=\"small fa fa-external-link\"></i></a>";
    if ($_SESSION['style_set_no_numbering']) $entry_info_html .= "<a style=\"margin-left:10px;\" href=\"https://www.brewersassociation.org/edu/brewers-association-beer-style-guidelines/\" target=\"_blank\"><i class=\"small fa fa-external-link\"></i></a>";

  }

  else {

    $entry_info_html .= "<a href=\"".$style_link."\" target=\"_blank\">";
    $entry_info_html .= $style_num." ".$row_style['brewStyle'];
    $entry_info_html .= "<i style=\"margin-left:10px;\" class=\"small fa fa-external-link\"></i></a>";

  }

  $entry_info_html .= "</div>";
  $entry_info_html .= "</div>";

  // Style Guidelines Flyout - mirrors the fork's own pub/eval_scoresheet.pub.php
  // implementation (fixed side tab -> push-aside offcanvas on desktop, FAB ->
  // bottom sheet on mobile, Tom Select rendered to body with its own
  // positioning/scroll-lock/centering), adapted only where our data shape
  // differs: lookup by id (not a BJCP-style code string - our index spans 4
  // bodies, not just BJCP), sections as an ordered [{label,text}] list (not a
  // fixed keyed object), and already-formatted vital stats (no run-on
  // sentence to parse).
  if (style_guidelines_lookup_supported($_SESSION['prefsStyleSet'])) {

    // The tooltip trigger lives on an inner <span>, not the button itself -
    // the button already uses data-bs-toggle="offcanvas" for its click
    // behavior, and an element can only carry one data-bs-toggle value.
    // This reuses invoke.js's existing generic [data-bs-toggle="tooltip"]
    // auto-init (js_source/invoke.js) rather than a bespoke init call.
    $guidelines_toggle_btn = '<button id="guidelines-tab-btn" type="button" class="btn d-print-none" data-bs-toggle="offcanvas" data-bs-target="#style-guidelines-offcanvas" aria-controls="style-guidelines-offcanvas" aria-label="'.h($label_style_guide).'"><span data-bs-toggle="tooltip" data-bs-placement="right" title="'.h($label_style_guide).'" style="display:inline-flex;align-items:center;justify-content:center;width:100%;height:100%;"><i class="fa fa-book fa-lg p-2"></i></span></button>';

    $guidelines_offcanvas_html  = "\n<!-- Style Guidelines Offcanvas -->\n";
    $guidelines_offcanvas_html .= '<div class="offcanvas offcanvas-start d-print-none" data-bs-scroll="true" data-bs-backdrop="false" tabindex="-1" id="style-guidelines-offcanvas" aria-labelledby="style-guidelines-offcanvas-label">';
    $guidelines_offcanvas_html .= '<button type="button" id="guidelines-collapse-tab" class="guidelines-collapse-tab" data-bs-dismiss="offcanvas" title="'.h($label_style_guide).'" aria-label="'.h($label_style_guide).'"><i class="fa fa-chevron-left guidelines-collapse-icon-side"></i><i class="fa fa-chevron-down guidelines-collapse-icon-bottom"></i></button>';
    $guidelines_offcanvas_html .= '<div class="offcanvas-header border-bottom">';
    $guidelines_offcanvas_html .= '<div class="w-100">';
    $guidelines_offcanvas_html .= '<h5 class="offcanvas-title mb-2" id="style-guidelines-offcanvas-label"><i class="fa fa-book me-2 text-teal"></i>'.$label_style_guide.'</h5>';
    $guidelines_offcanvas_html .= '<div class="d-flex gap-2 align-items-center">';
    $guidelines_offcanvas_html .= '<div class="flex-grow-1">';
    $guidelines_offcanvas_html .= '<select id="guidelines-style-select" placeholder="'.h($label_search).'&hellip;"></select>';
    $guidelines_offcanvas_html .= '</div>';
    $guidelines_offcanvas_html .= '<button id="guidelines-reset-btn" type="button" class="btn btn-sm btn-outline-teal flex-shrink-0" title="'.h($label_reset_to_this_entry).'"><i class="fa fa-undo"></i></button>';
    $guidelines_offcanvas_html .= '</div>';
    $guidelines_offcanvas_html .= '</div>';
    $guidelines_offcanvas_html .= '</div>';
    $guidelines_offcanvas_html .= '<div class="offcanvas-body" id="guidelines-offcanvas-body">';
    $guidelines_offcanvas_html .= '<div id="guidelines-loading" class="text-center py-5"><i class="fa fa-spinner fa-spin fa-2x text-secondary"></i></div>';
    $guidelines_offcanvas_html .= '<div id="guidelines-content" class="d-none"></div>';
    $guidelines_offcanvas_html .= '<div id="guidelines-error" class="d-none alert alert-warning"><i class="fa fa-exclamation-triangle me-2"></i>'.$label_guidelines_not_available.'</div>';
    $guidelines_offcanvas_html .= '</div>';
    $guidelines_offcanvas_html .= '</div>';
    $guidelines_offcanvas_html .= '<script>';
    $guidelines_offcanvas_html .= 'var guidelinesEntryStyleId = '.(int)$row_style['id'].';';
    $guidelines_offcanvas_html .= 'var guidelinesAjaxUrl = "'.htmlspecialchars($base_url, ENT_QUOTES, 'UTF-8').'ajax/style_guidelines.ajax.php";';
    $guidelines_offcanvas_html .= 'var guidelinesLabelOfficialLink = "'.htmlspecialchars($label_view_official_guideline, ENT_QUOTES, 'UTF-8').'";';
    $guidelines_offcanvas_html .= 'var guidelinesLabelCategoryIntro = "'.htmlspecialchars($label_category_introduction, ENT_QUOTES, 'UTF-8').'";';
    $guidelines_offcanvas_html .= 'var guidelinesLabelVitalStats = "'.htmlspecialchars($label_vital_statistics, ENT_QUOTES, 'UTF-8').'";';
    $guidelines_offcanvas_html .= 'var guidelinesLabelColor = "'.htmlspecialchars($label_color, ENT_QUOTES, 'UTF-8').'";';
    $guidelines_offcanvas_html .= 'var guidelinesLabelSearchPlaceholder = "'.htmlspecialchars($label_search_or_select_style, ENT_QUOTES, 'UTF-8').'";';
    $guidelines_offcanvas_html .= '</script>';

  }

  if (!empty($row_entry_info['brewInfo'])) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    if ((($_SESSION['prefsStyleSet'] == "BJCP2021") || ($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) && ($style_num == "2A")) $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_regional_variation."</strong></div>";
    else $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_required_info."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".str_replace("^", " - ", $row_entry_info['brewInfo'])."</div>";
    $entry_info_html .= "</div>";
  }

  if (!empty($row_entry_info['brewInfoOptional'])) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_optional_info."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$row_entry_info['brewInfoOptional']."</div>";
    $entry_info_html .= "</div>";
  }

  if (!empty($row_entry_info['brewComments'])) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_brewer_specifics."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$row_entry_info['brewComments']."</div>";
    $entry_info_html .= "</div>";
  }

  // Missing = required by this entry's CURRENT style but never recorded by the entrant (e.g.
  // an entry submitted before BJCP2026 made mead Sweetness required) - shown as an explicit
  // "Not recorded by entrant" notice instead of silently omitting the row, so a judge can't
  // mistake it for the entrant simply having left the row's own write-up incomplete.
  $missing_mead_info = entry_missing_required_mead_info($row_entry_info, $_SESSION['prefsStyleSet']);

  if ((!empty($row_entry_info['brewMead1'])) || (in_array("carb",$missing_mead_info))) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_carbonation."</strong></div>";
    if (!empty($row_entry_info['brewMead1'])) $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".h(translate_mead_req_value($row_entry_info['brewMead1']))."</div>";
    else $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\"><span class=\"text-danger\"><i class=\"fa fa-exclamation-triangle\"></i> ".$label_mead_info_not_recorded."</span></div>";
    $entry_info_html .= "</div>";
  }

  if ((!empty($row_entry_info['brewMead3'])) || (in_array("strength",$missing_mead_info))) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_strength."</strong></div>";
    if (!empty($row_entry_info['brewMead3'])) $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".h(translate_mead_strength_value($row_entry_info['brewMead3']))."</div>";
    else $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\"><span class=\"text-danger\"><i class=\"fa fa-exclamation-triangle\"></i> ".$label_mead_info_not_recorded."</span></div>";
    $entry_info_html .= "</div>";
  }

  if ((!empty($row_entry_info['brewMead2'])) || (in_array("sweet",$missing_mead_info))) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_sweetness."</strong></div>";
    if (!empty($row_entry_info['brewMead2'])) $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".h(translate_mead_req_value($row_entry_info['brewMead2']))."</div>";
    else $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\"><span class=\"text-danger\"><i class=\"fa fa-exclamation-triangle\"></i> ".$label_mead_info_not_recorded."</span></div>";
    $entry_info_html .= "</div>";
  }

  if (($_SESSION['prefsStyleSet'] == "NWCiderCup") && (!empty($row_entry_info['brewSweetnessLevel']))) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_final_gravity."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$row_entry_info['brewSweetnessLevel']."</div>";
    $entry_info_html .= "</div>";
  }

  if (($_SESSION['prefsStyleSet'] != "NWCiderCup") && (!empty($row_entry_info['brewSweetnessLevel']))) {

    $sweetness_json = json_decode($row_entry_info['brewSweetnessLevel'],true);
    
    if (json_last_error() === JSON_ERROR_NONE) {

      if (!empty($sweetness_json['OG'])) {
        $entry_info_html .= "<div class=\"row bcoem-admin-element\">";
        $entry_info_html .= "<div class=\"col col-lg-3 col-md-4 col-sm-4 col-xs-12\"><strong>".$label_original_gravity."</strong></div>";
        $entry_info_html .= "<div class=\"col col-lg-9 col-md-8 col-sm-8 col-xs-12\">".$sweetness_json['OG']."</div>";
        $entry_info_html .= "</div>";
      }

      if (!empty($sweetness_json['FG'])) {
        $entry_info_html .= "<div class=\"row bcoem-admin-element\">";
        $entry_info_html .= "<div class=\"col col-lg-3 col-md-4 col-sm-4 col-xs-12\"><strong>".$label_final_gravity."</strong></div>";
        $entry_info_html .= "<div class=\"col col-lg-9 col-md-8 col-sm-8 col-xs-12\">".$sweetness_json['FG']."</div>";
        $entry_info_html .= "</div>";
      }

    }
    
    else {

      $entry_info_html .= "<div class=\"row bcoem-admin-element\">";
      $entry_info_html .= "<div class=\"col col-lg-3 col-md-4 col-sm-4 col-xs-12\"><strong>".$label_final_gravity."</strong></div>";
      $entry_info_html .= "<div class=\"col col-lg-9 col-md-8 col-sm-8 col-xs-12\">".$row_entry_info['brewSweetnessLevel']."</div>";
      $entry_info_html .= "</div>";

      $sweetness_level_display .= "<strong>".$label_final_gravity.":</strong> ".$row_entries['brewSweetnessLevel'];
    }

  }

  if (!empty($row_entry_info['brewABV'])) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_abv."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".number_format($row_entry_info['brewABV'],1)."&#37;</div>";
    $entry_info_html .= "</div>";
  }

  if (!empty($row_entry_info['brewPossAllergens'])) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_possible_allergens."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$row_entry_info['brewPossAllergens']."</div>";
    $entry_info_html .= "</div>";
  }

  if ((!empty($row_entry_info['brewPouring'])) && ((!empty($row_entry_info['brewStyleType'])) && ($row_entry_info['brewStyleType'] == 1))) {
    
    $pouring_arr = json_decode($row_entry_info['brewPouring'],true);

    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_pouring."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".h(translate_pouring_value($pouring_arr['pouring']))."</div>";
    $entry_info_html .= "</div>";

    if ((isset($pouring_arr['pouring_notes'])) && (!empty($pouring_arr['pouring_notes'])))  {
      $entry_info_html .= "<div class=\"row mb-3\">";
      $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_pouring_notes."</strong></div>";
      $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$pouring_arr['pouring_notes']."</div>";
      $entry_info_html .= "</div>";
    }

    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_rouse_yeast."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".h(translate_pouring_rouse_value($pouring_arr['pouring_rouse']))."</div>";
    $entry_info_html .= "</div>";

  }

  if (!empty($row_entry_info['brewStaffNotes'])) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_notes." &ndash; ".$label_staff."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$row_entry_info['brewStaffNotes']."</div>";
    $entry_info_html .= "</div>";
  }

  if (!empty($row_entry_info['brewAdminNotes'])) {
    $entry_info_html .= "<div class=\"row mb-3\">";
    $entry_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_notes." &ndash; ".$label_admin_short."</strong></div>";
    $entry_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$row_entry_info['brewAdminNotes']."</div>";
    $entry_info_html .= "</div>";
  }


  $entry_info_html .= "</section>"; // end alert-teal

  if ((isset($_POST['participants'])) || ($bid != "default")) {
    
    $eval_source = 0;

    if (isset($_POST['participants'])) {
      $judge_id = $_POST['participants'];
      $eval_judge = brewer_info($_POST['participants']);
      $view = "admin";
    }

    else {
      $judge_id = $bid;
      $eval_judge = brewer_info($bid);
    }

    

    $eval_judge = explode("^",$eval_judge);

    if (strpos($eval_judge[3], ",") !== false) {
        $judge_rank = explode(",",$eval_judge[3]);
        $judge_rank_display = $judge_rank[0];
    }

    else $judge_rank_display = $eval_judge[3];

    $judge_info_html .= "<section class=\"alert alert-info\">";
    $judge_info_html .= "<div class=\"row mb-3\">";
    $judge_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\"><strong>".$label_judge."</strong></div>";
    $judge_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">".$eval_judge[0]." ".$eval_judge[1]."</div>";
    $judge_info_html .= "</div>"; // end row
    $judge_info_html .= "<div class=\"row mb-3\">";
    $judge_info_html .= "<div class=\"col-12 col-lg-3 col-md-4 col-sm-4\">";
    $judge_info_html .= "<strong>".$label_bjcp_rank;
    if (($eval_judge[4] != "&nbsp;") && ((isset($judge_rank)) && ($judge_rank[0] != "Non-BJCP"))) $judge_info_html .= " (".$label_bjcp_id.")";
    $judge_info_html .= "</strong>";
    $judge_info_html .= "</div>";
    $judge_info_html .= "<div class=\"col-12 col-lg-9 col-md-8 col-sm-8\">";
    $judge_info_html .= $judge_rank_display;
    if (($eval_judge[4] != "&nbsp;") && ((isset($judge_rank)) && ($judge_rank[0] != "Non-BJCP"))) $judge_info_html .= " (".$eval_judge[4].")";
    if ((isset($judge_rank)) && (is_array($judge_rank))) {
      $judge_credentials = "<br>";
      foreach ($judge_rank as $key => $value) {
        if ($key != 0) $judge_credentials .= $value.", ";
      }
      $judge_credentials = rtrim($judge_credentials, ", ");
      $judge_info_html .= $judge_credentials;
    }
    $judge_info_html .= "</div>";
    $judge_info_html .= "</div>"; // end row
    $judge_info_html .= "</section>"; // end alert-info
  
  }

  if (!empty($judge_info_html)) $entry_info_html .= $judge_info_html;

  $entry_info_html .= "</div>"; // end col-12 ps-0

  $entry_info_html .= "</section>"; // end row mb-3

  
  
  
  // If admin is adding eval on behalf of a judge, or if editing a judge's evaluation, display their judge's info
  
  
  // Sticky score
  $sticky_score_tally = "\n\n<div id=\"sticky-score\" class=\"float-end\">";

  $sticky_score_tally .= "<div class=\"float-end mb-3 pt-2 pb-2\">";
  $sticky_score_tally .= "<i id=\"warning-indicator-icon\" class=\"fa fa-lg fa-exclamation-triangle text-warning-emphasis mt-2 mb-2 me-1\"></i>";
  $sticky_score_tally .= "<a class=\"mt-2 mb-2\" role=\"button\" id=\"show-hide-status-btn\" data-bs-toggle=\"collapse\" href=\"#scoring-guide-status\" aria-controls=\"scoring-guide-status\"><i id=\"toggle-icon\" class=\"fa fa-lg fa-chevron-circle-up\"></i></a>";
  $sticky_score_tally .= "</div>";

  if (!$nw_cider) { 
    $sticky_score_tally .= "<section class=\"mb-3\">";
    $sticky_score_tally .= "<div class=\"fs-4\">";
    $sticky_score_tally .= "<span id=\"scoring-guide-badge\" class=\"badge text-bg-dark shadow\">".$label_score.": <span id=\"judge-score\" class=\"pe-2\">".$eval_score."</span> <span id=\"scoring-guide\" class=\"fw-light small\"></span></span>";
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "</section>";
  }

  $sticky_score_tally .= "<section id=\"scoring-guide-status\" class=\"p-3 w-100 border border-secondary-subtle bg-secondary-subtle shadow rounded-3 collapse show\">";

  if (!$nw_cider) {
    
    $sticky_score_tally .= "<p class=\"mb-0 pb-1\"><i class=\"fa fa-info-circle\"></i> <strong>".$label_status." &ndash; ".$label_admin_scores."</strong></p>";
    $sticky_score_tally .= "<section class=\"row small\">";
    $sticky_score_tally .= "<div class=\"col-10\">";
    $sticky_score_tally .= "<i id=\"score-icon-aroma-status\" class=\"fa fa-fw text-danger fa-times-circle me-1\"></i>".truncate($label_aroma,"10","");
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "<div class=\"col-2 text-end\">";
    $sticky_score_tally .= "<span id=\"score-aroma-status\"></span>";
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "</section>";

    $sticky_score_tally .= "<section class=\"row small\">";
    $sticky_score_tally .= "<div class=\"col-10\">";
    $sticky_score_tally .= "<i id=\"score-icon-appearance-status\" class=\"fa fa-fw text-danger fa-times-circle me-1\"></i>".truncate($label_appearance,"10","");
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "<div class=\"col-2 text-end\">";
    $sticky_score_tally .= "<span id=\"score-appearance-status\"></span>";
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "</section>";

    $sticky_score_tally .= "<section class=\"row small\">";
    $sticky_score_tally .= "<div class=\"col-10\">";
    $sticky_score_tally .= "<i id=\"score-icon-flavor-status\" class=\"fa fa-fw text-danger fa-times-circle me-1\"></i>".truncate($label_flavor,"10","");
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "<div class=\"col-2 text-end\">";
    $sticky_score_tally .= "<span id=\"score-flavor-status\"></span>";
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "</section>";

    if ($beer) {
      $sticky_score_tally .= "<section class=\"row small\">";
      $sticky_score_tally .= "<div class=\"col-10\">";
      $sticky_score_tally .= "<i id=\"score-icon-mouthfeel-status\" class=\"fa fa-fw text-danger fa-times-circle me-1\"></i>".truncate($label_mouthfeel,"10","");
      $sticky_score_tally .= "</div>";
      $sticky_score_tally .= "<div class=\"col-2 text-end\">";
      $sticky_score_tally .= "<span id=\"score-mouthfeel-status\"></span>";
      $sticky_score_tally .= "</div>";
      $sticky_score_tally .= "</section>";
    }

    $sticky_score_tally .= "<section class=\"row small\">";
    $sticky_score_tally .= "<div class=\"col-10\">";
    $sticky_score_tally .= "<i id=\"score-icon-overall-status\" class=\"fa fa-fw text-danger fa-times-circle me-1\"></i>".truncate($label_overall_impression,"10","");
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "<div class=\"col-2 text-end\">";
    $sticky_score_tally .= "<span id=\"score-overall-status\"></span>";
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "</section>";

    $sticky_score_tally .= "<section class=\"row small\">";
    $sticky_score_tally .= "<div class=\"col-10\">";
    $sticky_score_tally .= "<i id=\"score-icon-consensus-status\" class=\"fa fa-fw text-danger fa-times-circle me-1\"></i>".truncate($label_assigned_score,"10","");
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "<div class=\"col-2 text-end\">";
    $sticky_score_tally .= "<span id=\"score-consensus-status\"></span>";
    $sticky_score_tally .= "</div>";
    $sticky_score_tally .= "</section>";

  }

  // Elapsed time
  $sticky_score_tally .= "<p class=\"mt-3 mb-0 pb-1\"><span id=\"elapsed-time-p\"><i class=\"fa fa-clock\"></i> <strong>".$label_elapsed_time.": <span id=\"elapsed-time\"></span></strong></span><br><small id=\"session-end-eval-p\">".$label_auto_log_out." <span id=\"session-end-eval\"></span></small>";
  $sticky_score_tally .= "</p>";
  // Same condition as $eval_autosave_enabled further down in this file
  // (computed too late to reuse here directly) - autosave also runs when
  // editing a row that's still a draft, not just on a fresh add.
  if (($action == "add") || (($action == "edit") && (!empty($row_eval['evalDraft'])))) $sticky_score_tally .= "<p class=\"mt-3 mb-0 pb-1\" id=\"eval-autosave-status-wrap\" style=\"display:none;\"><i class=\"fa fa-floppy-disk\"></i> <span id=\"eval-autosave-status\"></span></p>";

  // 15-minute courtesy warning.
  $sticky_score_tally .= "<p class=\"mt-3 mb-0 pb-1\" id=\"courtesy-alert-warning-15\">";
  $sticky_score_tally .= "<span id=\"courtesy-alert-warning-15-header\"><i class=\"fa fa-exclamation-circle\"></i> <strong>".$label_please_note."<span id=\"elapsed-time\"></strong></span>";
  $sticky_score_tally .= "<br>";
  $sticky_score_tally .= "<small>";
  $sticky_score_tally .= $evaluation_info_071;
  $sticky_score_tally .= "</small>";
  $sticky_score_tally .= "</p>";

  // Show score range and consensus statuses if scored previously
  if ($scored_previously) {
    $sticky_score_tally .= "<p class=\"mt-3 mb-0 pb-1 lh-sm\">";
    $sticky_score_tally .= "<i id=\"scoring-guide-status-icon\" class=\"fa fa-chevron-circle-right\"></i> <span id=\"scoring-guide-status-msg\"><strong>".$label_score_range_status."</strong></span>";
    if (!empty($other_judge_scores)) $sticky_score_tally .= "<br><small>".$other_judge_scores."</small>";
    // if (!empty($other_judge_consensus_scores)) $sticky_score_tally .= "<br><small>".$other_judge_consensus_scores."</small>";
    // if (!empty($my_consensus_score)) $sticky_score_tally .= "<br><small>".$my_consensus_score."</small>";
    $sticky_score_tally .= "</p>";
    $sticky_score_tally .= "<p class=\"mt-3 mb-0 pb-1 lh-sm\">";
    $sticky_score_tally .= sprintf("<i id=\"consensus-status-icon\" class=\"fa fa-chevron-circle-right\"></i> <span id=\"consensus-status-msg\"><strong>%s</strong></span>",$label_consensus_status);
    if (!empty($my_consensus_score)) $sticky_score_tally .= "<br><small>".$my_consensus_score."</small>";
    if (!empty($other_judge_consensus_scores)) $sticky_score_tally .= "<br><small>".$other_judge_consensus_scores."</small>";
    $sticky_score_tally .= "</p>";
  }


  $sticky_score_tally .= "</section>"; // end scoring-guide-status

  $sticky_score_tally .= "</div>\n\n"; // end sticky-score

  

}

else {
  $header_elements .= sprintf("<p class=\"alert alert-danger\"><strong><i class=\"fa fa-exclamation-triangle\"></i> %s</strong> %s</p>",$evaluation_info_013,$evaluation_info_014); 
  $entry_info_html .= "<form class=\"hide-loader-form-submit form-horizontal needs-validation\" name=\"form1\" role=\"form\" action=\"".$base_url."index.php?section=evaluation&amp;go=scoresheet&amp;action=add\" method=\"post\" novalidate>";
  $entry_info_html .= "<div class=\"mb-3 row\">";
  $entry_info_html .= "<div class=\"col-3\">";
  $entry_info_html .= sprintf("<label for=\"entry_number\" class=\"form-label\"><strong>%s</strong></label>",$label_entry_number);
  $entry_info_html .= "</div>";
  $entry_info_html .= "<div class=\"col-4\">";
  $entry_info_html .= "<input id=\"entry-number-input\" name=\"entry_number\" type=\"text\" pattern=\".{6,6}\" maxlength=\"6\" class=\"form-control small\" data-error=\"".$evaluation_info_015."\" required>";
  $entry_info_html .= "<div class=\"help-block small invalid-feedback text-danger\">".$evaluation_info_015."</div>";
  $entry_info_html .= "</div>";
  $entry_info_html .= "<div class=\"col-3\">";
  $entry_info_html .= sprintf("<button class=\"btn btn-sm btn-success\" type=\"submit\">%s</button>",$label_go);
  $entry_info_html .= "</div>";
  $entry_info_html .= "</div>";
  if (isset($_POST['participants'])) $entry_info_html .= "<input type=\"hidden\" name=\"participants\" value=\"".$_POST['participants']."\">";
  $entry_info_html .= "</form>";
  $scoresheet_version = "";
}

// Sub-nav Buttons
$eval_nav_buttons .= "<div class=\"d-print-none mb-3\">";
if ($eval_source == 0) $eval_nav_buttons .= "<a class=\"btn btn-dark me-2\" href=\"".$base_url."index.php?section=admin&amp;go=evaluation&amp;filter=default&amp;view=admin\"><i class=\"fa fa-chevron-circle-left me-2\"></i>".$label_admin.": ".$label_evaluations."</a>";
else $eval_nav_buttons .= "<button class=\"btn btn-dark\" data-bs-toggle=\"modal\" data-bs-target=\"#unsaved-modal\"><i class=\"fa fa-chevron-circle-left me-2\"></i>".$label_judging_dashboard."</button>";
$eval_nav_buttons .= "</div>";
if ($eval_prevent_edit) $header_elements .= sprintf("<p>%s</p>",$header_text_104);
?>
<!-- Unsaved Data Modal -->
<div id="unsaved-modal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="unsaved-modal-label">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="unsaved-modal-label">Leave Without Submitting?</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <?php echo sprintf("<p>%s</p><p>%s</p><p>%s</p>",$evaluation_info_073,$evaluation_info_074,$evaluation_info_075); ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-dark" data-bs-dismiss="modal"><?php echo $label_close; ?></button>
        <a class="btn btn-primary" onclick="localStorage.clear();" href="<?php echo build_public_url("evaluation","default","default","default",$sef,$base_url,"default"); ?>"><?php echo $label_judging_dashboard; ?></a>
      </div>
    </div><!-- /.modal-content -->
  </div><!-- /.modal-dialog modal-lg -->
</div><!-- /.modal -->
<!-- Load Bootstrap Slider -->
<!-- https://github.com/seiyria/bootstrap-slider -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-slider/11.0.2/bootstrap-slider.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-slider/11.0.2/css/bootstrap-slider.min.css" />
<script>
var judgeScores = <?php echo json_encode($judge_scores); ?>;
var consensusScores = <?php echo json_encode($consensus_scores); ?>;
var score_range = <?php echo $score_range; ?>;
var consensus_caution = "<?php echo $label_consensus_caution; ?>";
var consensus_caution_text = "<?php echo $evaluation_info_044; ?>";
var consensus_caution_output = "<span><strong class=\"text-danger\">" + consensus_caution + "</strong><br><small><strong class=\"text-danger-emphasis\">" +consensus_caution_text + "</strong></small></span>";
var consensus_match = "<?php echo $label_consensus_match; ?>";
var consensus_match_text = "<?php echo $evaluation_info_045; ?>";
var consensus_match_output = "<span><strong class=\"text-success\">" + consensus_match + "</strong><br><small><strong class=\"text-success-emphasis\">" +consensus_match_text + "</strong></small></span>";
var score_problematic = "<?php echo $label_problematic; ?>";
var score_fair = "<?php echo $label_fair; ?>";
var score_good = "<?php echo $label_good; ?>";
var score_very_good = "<?php echo $label_very_good; ?>";
var score_excellent = "<?php echo $label_excellent; ?>";
var score_outstanding = "<?php echo $label_outstanding; ?>";
var score_range_caution = "<?php echo $label_score_range_caution; ?>";
var score_range_caution_text = "<?php echo $evaluation_info_046; ?>";
var score_range_caution_output = "<span class=\"text-danger\"><strong>" + score_range_caution + "</strong><br><small><strong>" + score_range_caution_text + " " + score_range + ".</strong></small></span>";
var score_range_ok = "<?php echo $label_score_range_ok; ?>";
var score_range_ok_text = "<?php echo $evaluation_info_047; ?>";
var score_range_ok_output = "<span><strong class=\"text-success\">" + score_range_ok + "</strong><br><small><strong class=\"text-success-emphasis\">" + score_range_ok_text + "</strong></small></span>";
</script>
<script src="<?php echo $js_eval_url; ?>"></script>
<script>
$(document).ready(function() {

  $("#courtesy-alert-warning-15").hide();
  $("#warning-indicator-icon").hide();
  $("#score-icon-aroma").hide();
  $("#score-icon-appearance").hide();
  $("#score-icon-flavor").hide();
  $("#score-icon-mouthfeel").hide();
  $("#score-icon-overall").hide();
  $("#appearance-icon-aroma").hide();
  $("#flavor-icon-aroma").hide();
  $("#mouthfeel-icon-aroma").hide();
  $("#overall-icon-aroma").hide();
  
  <?php if ($action == "edit") { ?>
  displayCalc(<?php echo $eval_score; ?>);
  checkScoreRange(<?php echo $eval_score; ?>,judgeScores,score_range,0);
  checkConsensus(consensusScores);
  <?php }?>
  
  $('#show-hide-status-btn').click(function(){
      $('#toggle-icon').toggleClass('fa-chevron-circle-up fa-chevron-circle-down');
  });

  $('#show-hide-aroma-btn').click(function(){
      $('#toggle-icon-aroma').toggleClass('fa-chevron-circle-up fa-chevron-circle-down');
  });

  $('#show-hide-appearance-btn').click(function(){
      $('#toggle-icon-appearance').toggleClass('fa-chevron-circle-up fa-chevron-circle-down');
  });

  $('#show-hide-flavor-btn').click(function(){
      $('#toggle-icon-flavor').toggleClass('fa-chevron-circle-up fa-chevron-circle-down');
  });

  $('#show-hide-mouthfeel-btn').click(function(){
      $('#toggle-icon-mouthfeel').toggleClass('fa-chevron-circle-up fa-chevron-circle-down');
  });

  $('#show-hide-overall-btn').click(function(){
      $('#toggle-icon-overall').toggleClass('fa-chevron-circle-up fa-chevron-circle-down');
  });

  $('#show-hide-flaws-btn').click(function(){
      $('#toggle-icon-flaws').toggleClass('fa-chevron-circle-up fa-chevron-circle-down');
  });

  $('#show-hide-entry-info-btn').click(function(){
      $('#toggle-icon-entry-info').toggleClass('fa-chevron-circle-up fa-chevron-circle-down');
  });

  $("#evalAromaScore").change(function() {

    if ($(this).val() == "") {
      $('#score-icon-aroma-status').attr('class', 'fa fa-fw fa-times-circle text-danger me-1');
      $("#score-icon-aroma").fadeOut('fast');
      $("#score-aroma-status").html("");
    }

    if ($(this).val() > 0) {
      $('#score-icon-aroma-status').attr('class', 'fa fa-fw fa-check-circle text-success me-1');
      $("#score-icon-aroma").fadeIn('fast');
      $("#score-aroma-status").html($(this).val());
    }   

  });

  $("#evalAppearanceScore").change(function() {

    if ($(this).val() == "") {
      $('#score-icon-appearance-status').attr('class', 'fa fa-fw fa-times-circle text-danger me-1');
      $("#score-icon-appearance").fadeOut('fast');
      $("#score-appearance-status").html("");
    }

    if ($(this).val() > 0) {
      $('#score-icon-appearance-status').attr('class', 'fa fa-fw fa-check-circle text-success me-1');
      $("#score-icon-appearance").fadeIn('fast');
      $("#score-appearance-status").html($(this).val());
    }

  });

  $("#evalFlavorScore").change(function() {

    if ($(this).val() == "") {
      $('#score-icon-flavor-status').attr('class', 'fa fa-fw fa-times-circle text-danger me-1');
      $("#score-icon-flavor").fadeOut('fast');
      $("#score-flavor-status").html("");
    }

    if ($(this).val() > 0) {
      $('#score-icon-flavor-status').attr('class', 'fa fa-fw fa-check-circle text-success me-1');
      $("#score-icon-flavor").fadeIn('fast');
      $("#score-flavor-status").html($(this).val());
    }

  });

  $("#evalMouthfeelScore").change(function() {

    if ($(this).val() == "") {
      $('#score-icon-mouthfeel-status').attr('class', 'fa fa-fw fa-times-circle text-danger me-1');
      $("#score-icon-mouthfeel").fadeOut('fast');
      $("#score-mouthfeel-status").html("");
    }

    if ($(this).val() > 0) {
      $('#score-icon-mouthfeel-status').attr('class', 'fa fa-fw fa-check-circle text-success me-1');
      $("#score-icon-mouthfeel").fadeIn('fast');
      $("#score-mouthfeel-status").html($(this).val());
    }

  });

  $("#evalOverallScore").change(function() {

    if ($(this).val() == "") {
      $('#score-icon-overall-status').attr('class', 'fa fa-fw fa-times-circle text-danger me-1');
      $("#score-icon-overall").fadeOut('fast');
      $("#score-overall-status").html("");
    }

    if ($(this).val() > 0) {
      $('#score-icon-overall-status').attr('class', 'fa fa-fw fa-check-circle text-success me-1');
      $("#score-icon-overall").fadeIn('fast');
      $("#score-overall-status").html($(this).val());
    }

  });

  $('#evalFinalScore').on('change input keyup keydown click onmouseout oninput', function() {

    var currentLength = $(this).val().length;
    if (currentLength >= 2) {
      $('#score-icon-consensus-status').attr('class', 'fa fa-fw fa-check-circle text-success me-1');
      $("#score-consensus-status").html($(this).val());
    } else {
      $('#score-icon-consensus-status').attr('class', 'fa fa-fw fa-times-circle text-danger me-1');
      $("#score-consensus-status").html("");
    }

  });

});
</script>

<style type="text/css">

.scoring-guide-bottom-text {
  font-weight: bold;
}

#sticky-score {
  position: -webkit-sticky;
  position: sticky;
  top: 70px;
  z-index: 999;
  width: 250px;
  min-width: 250px;
  max-width: 300px;
  /* font-family: initial !important; */
  font-size: .9em;
}

.section-heading {
  padding-top: 35px;
  margin-top: 35px;
  border-top: 3px solid #cccccc;
}

</style>

<?php
$evalPos = FALSE;
if ((isset($row_eval['evalPosition'])) && (!empty($row_eval['evalPosition']))) {
  $evalPosition = explode(",", $row_eval['evalPosition']);
  $evalPos = TRUE;
}

// Autosave's draft-restore-on-load only applies to a fresh ("add")
// scoresheet - editing an already-submitted row renders straight from
// $row_eval server-side, so there's nothing to restore via JS. Autosave's
// SAVING side, further below, is a separate question - see
// $eval_autosave_enabled.
$eval_draft = null;
$eval_draft_id = 0;
$has_eval_draft = FALSE;
if ($action == "add") {
  $db_conn->where('eid', $eid);
  $db_conn->where('evalJudgeInfo', $judge_id);
  $db_conn->where('evalDraft', '1');
  $db_conn->orderBy('id', 'DESC');
  $row_eval_draft = $db_conn->getOne($prefix."evaluation");
  if (!empty($row_eval_draft)) {
    $eval_draft = $row_eval_draft;
    $eval_draft_id = $row_eval_draft['id'];
    $has_eval_draft = TRUE;
  }
}
// Editing a row that's STILL a draft (e.g. an admin completing a judge's
// in-progress draft via the Edit icon on Entry Evaluations) - point
// autosave's target id at this same row so it keeps updating it in place
// instead of inserting a new draft row alongside it.
elseif (($action == "edit") && (!empty($row_eval['evalDraft']))) {
  $eval_draft_id = $row_eval['id'];
}

// Autosave is also safe (and desirable) when editing a row that's still a
// draft - it stays evalDraft=1 the whole time either way, so none of the
// "already real/counted, visible to others" concerns that keep autosave off
// for a genuine edit of a submitted evaluation actually apply here.
$eval_autosave_enabled = (($action == "add") || (($action == "edit") && (!empty($row_eval['evalDraft']))));

echo $header_elements;
if (!empty($scoresheet_version)) echo "<h2>".$scoresheet_version."</h2>"; 
echo $eval_nav_buttons;
if ($entry_found) echo $sticky_score_tally;
if ($entry_found && !empty($guidelines_toggle_btn)) echo $guidelines_toggle_btn;
echo $entry_info_html;
if ($entry_found && !empty($guidelines_offcanvas_html)) echo $guidelines_offcanvas_html;
if ($entry_found) {
?>

<form class="hide-loader-form-submit needs-validation" id="scoresheet-form" name="scoresheet-form" role="form" data-toggle="validator" action="<?php echo $base_url; ?>includes/process.inc.php?section=<?php echo $process_type; ?>&action=<?php echo $action; ?>&view=<?php echo $view; ?>&dbTable=<?php echo $prefix."evaluation"; if ($action == "edit") echo "&id=".$id; ?>" method="post" novalidate>
<input type="hidden" name="user_session_token" value ="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
<!-- Provide information about the judge -->
<input type="hidden" name="evalJudgeInfo" value="<?php if ($action == "add") echo $judge_id; else echo $row_eval['evalJudgeInfo']; ?>">
<!-- Type of scoresheet -->
<input type="hidden" name="evalScoresheet" value="<?php echo $judging_scoresheet; ?>">
<!-- User and Entry IDs, if applicable -->
<input type="hidden" name="uid" value="<?php echo $uid; ?>">
<input type="hidden" name="bid" value="<?php echo $uid; ?>">
<input type="hidden" name="eid" value="<?php echo $eid; ?>">
<input type="hidden" name="evalTable" value="<?php echo $filter; ?>">
<!-- Brewer entered special ingredients, etc. -->
<input type="hidden" name="evalSpecialIngredients" value="<?php echo $row_entry_info['brewInfo']; ?>">
<input type="hidden" name="evalStyle" value="<?php echo $row_style['id']; ?>">
<!-- Source of eval form (judge user=1 or admin=0) -->
<input type="hidden" name="evalSource" value="<?php echo $eval_source; ?>">
<!-- Server-side draft autosave target row (0 = no draft saved yet) -->
<input type="hidden" name="evalAutosaveId" id="evalAutosaveId" value="<?php echo isset($eval_draft_id) ? $eval_draft_id : 0; ?>">
<!-- Scoring duration capture - Judging Analytics, fresh "add" submissions only. Cumulative tracking is wired up further below, once eval_draft_data is known. -->
<input type="hidden" name="evalDurationSec" id="evalDurationSec" value="">
<div class="mb-3">
    <label class="form-label" for="evalPosition_0"><strong><?php echo $label_ordinal_position; ?></strong></label>
    <div class="row">
      <div class="col-12 col-sm-12 col-md-4 ms-0 ps-0"><input type="number" class="form-control" name="evalPosition_0" min="1" id="evalPosition_0" maxlength="3" size="30" placeholder="<?php echo $label_suggested.": ".($flight_count_info['total_flight_evals']+1); ?>" value="<?php if (($action == "edit") && ($evalPos)) { if (is_numeric($evalPosition[0])) echo $evalPosition[0]; else echo ($flight_count_info['total_flight_evals']+1); } ?>">
        <div id="ordinal-help-position" class="help-block small text-danger"><?php echo $evaluation_info_050; ?></div>
      </div> 
      <div class="col-12 col-sm-12 col-md-1 text-center text-lowercase ps-0 pe-0"><?php echo $label_of; ?></div>
      <div class="col-12 col-sm-12 col-md-4 ms-0 ps-0">
        <input type="number" class="form-control" name="evalPosition_1" min="1" id="evalPosition_1" maxlength="3" size="30" placeholder="<?php echo $label_suggested.": ".$flight_count_info['total_flight_entries']; ?>" value="<?php if (($action == "edit") && ($evalPos)) { if (is_numeric($evalPosition[1])) echo $evalPosition[1]; } ?>">
        <div id="ordinal-help-total" class="help-block small text-danger"><?php echo $evaluation_info_051; ?></div>
      </div>
    </div>
</div>

<?php if (!$nw_cider) { ?>
<div class="mb-3">
  <label class="form-label" for="evalBottle"><strong><?php echo $label_bottle_inspection; ?></strong></label>
  <div class="checkbox">
      <input class="form-check-input" type="checkbox" name="evalBottle" id="evalBottle" value="1" <?php if (($action == "edit") && ($row_eval['evalBottle'] == 1)) echo "checked"; ?>> <?php echo $evaluation_info_052; ?>
  </div>
</div>
<div class="mb-3">
  <label class="form-label" for="evalBottleNotes"><strong><?php echo $label_bottle_inspection_comments; ?></strong></label>
  <input type="text" class="form-control" name="evalBottleNotes" id="evalBottleNotes" maxlength="255" placeholder="" value="<?php if ($action == "edit") echo $row_eval['evalBottleNotes']; ?>">
</div>
<?php } ?>

<?php include (PUB.$scoresheet_form); ?>

<h3 class="section-heading mt-4 pt-4"><?php echo $label_score; ?></h3>

<?php if ((($_SESSION['jPrefsScoresheet'] == 4) || ($sort == 4)) && ($cider)) { ?>
<div class="mb-3">
  <label class="form-label" for="evalOverallScore"><strong><?php echo $label_your_score; ?></strong></label>
  <input type="number" min="5" max="50" name="evalOverallScore" id="evalOverallScore" class="form-control" placeholder="" data-error="<?php echo $evaluation_info_103; ?>" value="<?php if ($action == "edit") echo $row_eval['evalOverallScore']; ?>"required>
  <div class="help-block small"><?php echo $evaluation_info_102; ?></div>
  <div class="help-block small invalid-feedback text-danger"></div>
</div>
<?php } ?>

<div class="mb-3">
  <label class="form-label" for="evalFinalScore"><strong><?php echo $label_assigned_score; ?></strong></label>
  <input type="number" min="5" max="50" name="evalFinalScore" id="evalFinalScore" class="form-control" placeholder="" data-error="<?php echo $evaluation_info_068; ?>" value="<?php if ($action == "edit") echo $row_eval['evalFinalScore']; ?>" onblur="checkConsensus(consensusScores)" required>
  <div class="help-block small"><?php echo $evaluation_info_053; ?></div>
  <div class="help-block small invalid-feedback text-danger"></div>
</div>

<!-- Scoring Guide -->
<label class="form-check-label mb-2" for="evalMiniBOS"><strong>Scoring Guide</strong></label>
<section class="alert bg-secondary-subtle mb-3">
  <div class="row small">
    <div class="col-12 col-sm-12 col-md-6">
        <div id="scoring-guide-bottom-outstanding" class="row">
              <div class="col-12 col-md-5 col-lg-4">
                <strong><?php echo $label_outstanding; ?> (45-50)</strong>
              </div>
              <div class="col-12 col-md-7 col-lg-8">
                <?php echo $descr_outstanding; ?>
              </div>
          </div>
          <div id="scoring-guide-bottom-excellent" class="row">
              <div class="col-12 col-md-5 col-lg-4">
                <strong><?php echo $label_excellent; ?> (38-44)</strong>
              </div>
              <div class="col-12 col-md-7 col-lg-8">
                <?php echo $descr_excellent; ?>
              </div>
          </div>
          <div id="scoring-guide-bottom-v-good" class="row">
              <div class="col-12 col-md-5 col-lg-4">
                <strong><?php echo $label_very_good; ?> (30-37)</strong>
              </div>
              <div class="col-12 col-md-7 col-lg-8">
                <?php echo $descr_very_good; ?>
              </div>
          </div>
      </div>
      <div class="col-12 col-sm-12 col-md-6">
        <div id="scoring-guide-bottom-good" class="row">
              <div class="col-12 col-md-5 col-lg-4">
                <strong><?php echo $label_good; ?> (21-29)</strong>
              </div>
              <div class="col-12 col-md-7 col-lg-8">
                <?php echo $descr_good; ?>
              </div>
          </div>
          <div id="scoring-guide-bottom-fair" class="row">
              <div class="col-12 col-md-5 col-lg-4">
                <strong><?php echo $label_fair; ?> (14-20)</strong>
              </div>
              <div class="col-12 col-md-7 col-lg-8">
                <?php echo $descr_fair; ?>
              </div>
          </div>
          <div id="scoring-guide-bottom-prob" class="row">
              <div class="col-12 col-md-5 col-lg-4">
                <strong><?php echo $label_problematic; ?> (00-13)</strong>
              </div>
              <div class="col-12 col-md-7 col-lg-8">
                <?php echo $descr_problematic; ?>
              </div>
          </div>
      </div>
  </div>
</section>

<!-- Mini-BOS -->
<div class="mb-3">
  <label class="form-check-label" for="evalMiniBOS"><strong><?php echo $label_mini_bos; ?></strong></label>
  <div class="form-check">
    <input class="form-check-input" type="checkbox" name="evalMiniBOS" id="evalMiniBOS" value="1" <?php if (($action == "edit") && ($row_eval['evalMiniBOS'] == 1)) echo "checked"; ?>> <?php echo $evaluation_info_054; ?>
  </div>
</div>

<!-- Minimum Words Warning -->
<div class="mb-3">
    <p class="text-danger" id="min-words-message"></p>
</div>

<!-- Submit -->
<div class="d-grid mb-3">
    <button id="submitForm" class="btn btn-lg btn-primary" type="submit"><?php echo $submit_button_text; ?></button>
</div>

</form>

<!-- Modals -->
<div class="modal fade" id="score-disparity-modal" tabindex="-1" role="dialog" aria-labelledby="score-disparity-modal-label">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="score-disparity-modal-label"><?php echo $label_consensus_no_match; ?></h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p><?php echo $evaluation_info_055; ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-success" data-bs-dismiss="modal"><?php echo $label_ok; ?></button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="score-disparity-submit-modal" tabindex="-1" role="dialog" aria-labelledby="score-disparity-submit-modal-label">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="score-disparity-modal-submit-label"><?php echo $label_consensus_no_match; ?></h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div></h4>
      </div>
      <div class="modal-body">
        <p><?php echo $evaluation_info_055; ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-warning" data-bs-dismiss="modal"><?php echo $label_understand; ?></button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="score-floor-modal" tabindex="-1" role="dialog" aria-labelledby="score-floor-modal-label">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="score-floor-modal-label"><?php echo $label_score_below_courtesy; ?></h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p><?php echo $evaluation_info_056; ?></p>
        <p><?php echo $evaluation_info_057; ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-warning" data-bs-dismiss="modal"><?php echo $label_understand; ?></button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="score-ceiling-modal" tabindex="-1" role="dialog" aria-labelledby="score-ceiling-modal-label">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="score-ceiling-modal-label"><?php echo $label_score_greater_50; ?></h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p><?php echo $evaluation_info_058; ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-warning" data-bs-dismiss="modal"><?php echo $label_understand; ?></button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="score-disparity-judges-modal" tabindex="-1" role="dialog" aria-labelledby="score-disparity-judges-modal-label">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h4 class="modal-title" id="score-disparity-judges-modal-label"><?php echo $label_score_out_range; ?></h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p><?php echo $evaluation_info_059; ?></p>
        <p><?php echo "<strong>".$label_score_range.":</strong> ".$score_range; ?></p>
      </div>
      <div class="modal-footer">
        <button id="disparity-button-submit" type="button" class="btn btn-primary" data-bs-dismiss="modal"><?php echo $label_submit; ?></button>
        <button type="button" class="btn btn-dark" data-bs-dismiss="modal"><?php echo $label_cancel; ?></button>
      </div>
    </div>
  </div>
</div>

<?php } ?>

<script src="<?php echo $js_url; ?>save_my_form.min.js"></script>
<script src="<?php echo $js_url; ?>eval_autosave.min.js"></script>

<script type="text/javascript">
var style_type = <?php echo isset($row_style['brewStyleType']) ? $row_style['brewStyleType'] : 'null'; ?>;
var edit = <?php if ($action == "edit") echo "true"; else echo "false"; ?>;

$(function() {
  $('#scoresheet-form').saveMyForm();
});

<?php if (($action == "add") && ($has_eval_draft)) { ?>
var eval_draft_data = <?php echo json_encode($eval_draft); ?>;
<?php } else { ?>
var eval_draft_data = null;
<?php } ?>

<?php if ($action == "add") { ?>
(function() {
    // Cumulative scoring duration (Judging Analytics) - a judge who drafts,
    // closes the tab, and resumes later should not have their timer reset
    // to zero on each reopen. evalDraft_data.evalDurationSec (when a draft
    // already exists) is the running total accumulated through every prior
    // visit; this visit's own elapsed time is added on top of it.
    var evalDurationBaselineSec = (eval_draft_data && eval_draft_data.evalDurationSec) ? (parseInt(eval_draft_data.evalDurationSec, 10) || 0) : 0;
    var evalPageLoadTs = Math.floor(Date.now() / 1000);
    var evalDurationField = document.getElementById("evalDurationSec");

    function evalCurrentDurationSec() {
        return evalDurationBaselineSec + Math.max(0, Math.floor(Date.now() / 1000) - evalPageLoadTs);
    }

    if (evalDurationField) {
        // Keeps the hidden field "live" so autosave's existing
        // form.serialize()/FormData payload (debounced save, 30s safety
        // net, and the beacon-on-close save) always carries a fresh
        // cumulative total through to the evalDraft row - no changes
        // needed to eval_autosave.min.js itself.
        window.setInterval(function() { evalDurationField.value = evalCurrentDurationSec(); }, 5000);
        var evalDurationForm = document.getElementById("scoresheet-form");
        if (evalDurationForm) evalDurationForm.addEventListener("submit", function() { evalDurationField.value = evalCurrentDurationSec(); });
    }
})();
<?php } ?>

if (<?php echo $eval_autosave_enabled ? "true" : "false"; ?>) {

  var eval_autosave_config = {
    endpoint: "<?php echo $base_url; ?>ajax/save.ajax.php?action=evaluation&go=evalDraft",
    statusSaving: "<?php echo $label_draft_saving ?? 'Saving draft...'; ?>",
    statusSaved: "<?php echo $label_draft_saved ?? 'Draft saved at'; ?>",
    statusError: "<?php echo $label_draft_save_error ?? 'Draft could not be saved - will retry.'; ?>"
  };

  $(function() {

    // Deferred to DOM ready, and registered after the handlers bound above
    // (jQuery fires ready callbacks in registration order) - so the restored
    // values' .trigger("change") below actually reaches the status-icon
    // handlers and bootstrap-slider widgets, instead of firing before
    // they exist.
    if (eval_draft_data) {
      // Only restore from the server draft if it's not older than whatever's
      // already reflected locally (saved_at/dirty_at) - avoids clobbering
      // unsent edits on this same browser with a stale server copy.
      var local_meta = getEvalLocalDraftMeta("scoresheet-form", eval_draft_data.eid, eval_draft_data.evalJudgeInfo);
      var local_newest = Math.max(local_meta.saved_at, local_meta.dirty_at);
      if (parseInt(eval_draft_data.evalUpdatedDate, 10) >= local_newest) {
        applyEvalDraftToForm(eval_draft_data);
        try {
          // save_my_form's own local state is now stale relative to what we
          // just restored from the server - clear it so the two don't fight
          // on the next keystroke.
          if ($.fn.saveMyForm && $.fn.saveMyForm.clearStorage) $.fn.saveMyForm.clearStorage("scoresheet-form");
        } catch (e) {}
      }
    }

    initEvalAutosave(eval_autosave_config);

  });

}

if (edit) {
  localStorage.clear();
  <?php
  // Reflect each field's actual value, not a blanket "done" - a resumed draft
  // (continued via this same edit path) can legitimately still have blank fields.
  $status_fields = array(
    "aroma" => "evalAromaScore",
    "appearance" => "evalAppearanceScore",
    "flavor" => "evalFlavorScore",
    "mouthfeel" => "evalMouthfeelScore",
    "overall" => "evalOverallScore",
    "consensus" => "evalFinalScore"
  );
  foreach ($status_fields as $status_id => $eval_field) {
    if (!empty($row_eval[$eval_field])) {
      echo "  $('#score-icon-".$status_id."-status').attr('class', 'fa fa-fw fa-check-circle text-success me-1');\n";
      echo "  $(\"#score-".$status_id."-status\").html(\"".h($row_eval[$eval_field])."\");\n";
    }
    else {
      echo "  $('#score-icon-".$status_id."-status').attr('class', 'fa fa-fw fa-times-circle text-danger me-1');\n";
      echo "  $(\"#score-".$status_id."-status\").html(\"\");\n";
    }
  }
  ?>
}

// Keep the Status box's Auto Log Out readout in sync with the one in the
// account dropdown (#session-end) instead of maintaining a second, separate
// countdown - this element is otherwise never updated.
(function() {
  var $sessionEndEval = $("#session-end-eval");
  if ($sessionEndEval.length === 0) return;
  setInterval(function() {
    $sessionEndEval.text($("#session-end").text());
  }, 1000);
})();

</script>

<?php if ((isset($_SESSION['jPrefsMinWords'])) && ($_SESSION['jPrefsMinWords'] > 0)) { ?>
<script type="text/javascript">
var min_words = <?php echo $_SESSION['jPrefsMinWords']; ?>;
var min_wordcount_reached = '<strong class="text-success"><?php echo $evaluation_info_089; ?></strong> <?php echo $evaluation_info_090; ?>';
var min_wordcount_not = '<?php echo $evaluation_info_091; ?>';
var word_count_so_far = '<?php echo $evaluation_info_092; ?>';
</script>

<?php if (($judging_scoresheet == 3) || ($judging_scoresheet == 4)) { ?>
<script type="text/javascript">
    var min_words_overall_ok = false;
    function min_words_ok() {
        $('#submitForm').attr('disabled','disabled');
        if (min_words_overall_ok) {
            $('#submitForm').removeAttr('disabled');
            $('#min-words-message').hide();
        } else {
          $('#min-words-message').show();
          $('#min-words-message').html('<i class="fa fa-lg fa-exclamation-circle me-2"></i><strong><?php echo $evaluation_info_093; ?></strong>');
        }
    }

    $(document).ready(function() {

        $('#min-words-message').hide();

        // Named so it can both run once immediately below (reading whatever
        // text is already in the field - server-rendered on edit, or
        // restored from a draft on add) and be bound as the live handler -
        // relying only on the "edit" flag here left a continued draft whose
        // comments already met the minimum stuck showing the "not reached"
        // message until the judge typed into the field themselves.
        function checkMinWordsOverall() {

            var currentWordCount = ($('#evalOverallComments').val().match(/\S+/g) || []).length;
            if (currentWordCount >= min_words) {
                min_words_overall_ok = true;
                $('#evalOverallComments-words').html(min_wordcount_reached + currentWordCount);
            }

            else {
               min_words_overall_ok = false;
               $('#evalOverallComments-words').html('<strong> ' + min_wordcount_not + min_words + '</strong>');
               if (currentWordCount > 1) $('#evalOverallComments-words').html('<strong>' + min_wordcount_not + min_words + '</strong>. <strong class="text-danger">' + word_count_so_far + currentWordCount + '</strong>');
            }

            min_words_ok();

        }

        $('#evalOverallComments').on('keyup keydown click onmouseout oninput', checkMinWordsOverall);
        checkMinWordsOverall();

    });
</script>
<?php } // end if (($judging_scoresheet == 3) || ($judging_scoresheet == 4)) ?>

<?php if ((($judging_scoresheet == 1) || ($judging_scoresheet == 2)) && ((isset($_SESSION['jPrefsMinWords'])) && ($_SESSION['jPrefsMinWords'] > 0))) { 

    if (($cider) || ($mead)) {
      $comment_fields = array(
        "aroma" => "#evalAromaComments",
        "appearance" => "#evalAppearanceComments",
        "flavor" => "#evalFlavorComments",
        "overall" => "#evalOverallComments"
      );
    } else {
      $comment_fields = array(
          "aroma" => "#evalAromaComments",
          "appearance" => "#evalAppearanceComments",
          "flavor" => "#evalFlavorComments",
          "mouthfeel" => "#evalMouthfeelComments",
          "overall" => "#evalOverallComments"
      );
    }

?>
<script type="text/javascript">

    var min_words_aroma_ok = false;
    var min_words_appearance_ok = false;
    var min_words_flavor_ok = false;
    // Cider/mead have no gated Mouthfeel comment field at all (see
    // $comment_fields above), so there's nothing to check it against -
    // pre-satisfied regardless of edit/add. Every style type otherwise
    // starts false here and gets its real value from the immediate check
    // below, run once for whichever fields actually exist in the loop.
    if ((style_type == 2) || (style_type == 3)) var min_words_mouthfeel_ok = true;
    else var min_words_mouthfeel_ok = false;
    var min_words_overall_ok = false;

    function min_words_ok() {
        $('#submitForm').attr('disabled','disabled');
        if ((min_words_aroma_ok) && (min_words_appearance_ok) && (min_words_flavor_ok) && (min_words_mouthfeel_ok) && (min_words_overall_ok)) {
            $('#submitForm').removeAttr('disabled');
            $('#min-words-message').hide();
        } else {
          $('#min-words-message').show();
          $('#min-words-message').html('<i class="fa fa-lg fa-exclamation-circle"></i> <strong><?php echo $evaluation_info_094; ?></strong>');
        }

    }

    $(document).ready(function() {

        $('#min-words-message').hide();

        <?php foreach ($comment_fields as $key => $value) { 
            $value_words = $value."-words";
            $key_ok = "min_words_".$key."_ok";
        ?>

        // Named so it can both run once immediately below (reading whatever
        // text is already in the field - server-rendered on edit, or
        // restored from a draft on add) and be bound as the live handler -
        // relying only on the "edit" flag here left a continued draft whose
        // comments already met the minimum stuck showing the "not reached"
        // message until the judge typed into the field themselves.
        function checkMinWords_<?php echo $key; ?>() { //evalFinalScore

            var currentWordCount_<?php echo $key; ?> = ($('<?php echo $value; ?>').val().match(/\S+/g) || []).length;

            if (currentWordCount_<?php echo $key; ?> >= min_words) {
                <?php echo $key_ok; ?> = true;
                $('<?php echo $value_words; ?>').html(min_wordcount_reached + currentWordCount_<?php echo $key; ?>);
            }

            else {
               <?php echo $key_ok; ?> = false;
               $('<?php echo $value_words; ?>').html('<strong> ' + min_wordcount_not + min_words + '</strong>');
               if (currentWordCount_<?php echo $key; ?> > 1) $('<?php echo $value_words; ?>').html('<strong>' + min_wordcount_not +  min_words + '</strong>. <strong class="text-danger">' + word_count_so_far + currentWordCount_<?php echo $key; ?> + '</strong>.');
            }

            min_words_ok();

        }

        $('<?php echo $value; ?>').on('keyup keydown click onmouseout oninput', checkMinWords_<?php echo $key; ?>);
        checkMinWords_<?php echo $key; ?>();

        <?php } // end foreach ?>

    });
</script>
<?php } // end if ((($judging_scoresheet == 1) || ($judging_scoresheet == 2)) && ((isset($_SESSION['jPrefsMinWords'])) && ($_SESSION['jPrefsMinWords'] > 0))) ?>
<?php } // End if ((isset($_SESSION['jPrefsMinWords'])) && ($_SESSION['jPrefsMinWords'] > 0)) ?>

<script>
  $(document).ready(function() {
    initCollapseStateManager({
      collapseElementId: "scoring-guide-status",
      toggleButtonId: "show-hide-status-btn",
      toggleIconId: "toggle-icon",
      iconClassExpanded: "fa-chevron-circle-up",
      iconClassCollapsed: "fa-chevron-circle-down"
    });
  });
</script>

<?php if (style_guidelines_lookup_supported($_SESSION['prefsStyleSet'])) { ?>
<script>
  /* ---- Style Guidelines Flyout ---- */
  if (typeof guidelinesAjaxUrl !== 'undefined') {

    // Reserve left gutter for the open tab so it never covers the scoresheet
    document.body.classList.add('guidelines-flyout-available');

    var guidelinesTomSelect = null;
    var guidelinesIndexLoaded = false;
    // Style currently shown in the guidelines panel (starts as the entry being judged)
    var guidelinesCurrentId = guidelinesEntryStyleId;
    var guidelinesMobileMq = window.matchMedia('(max-width: 991.98px)');

    function syncGuidelinesOffcanvasPlacement() {
      var el = document.getElementById('style-guidelines-offcanvas');
      if (!el || el.classList.contains('show')) return; // don't swap while open
      var mobile = guidelinesMobileMq.matches;
      el.classList.toggle('offcanvas-start', !mobile);
      el.classList.toggle('offcanvas-bottom', mobile);
      el.setAttribute('data-bs-backdrop', mobile ? 'true' : 'false');
      document.body.classList.toggle('guidelines-flyout-mobile', mobile);
    }
    syncGuidelinesOffcanvasPlacement();
    if (guidelinesMobileMq.addEventListener) guidelinesMobileMq.addEventListener('change', syncGuidelinesOffcanvasPlacement);
    else if (guidelinesMobileMq.addListener) guidelinesMobileMq.addListener(syncGuidelinesOffcanvasPlacement);

    function guidelinesEscapeHtml(str) {
      if (!str) return '';
      return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    // official_link is DB-sourced (brewStyleLink) for most rows - restrict to http(s)
    // before ever rendering it as an href, on top of escaping it like any other
    // attribute value. Blocks a javascript: URI even if the column's own value were
    // ever corrupted, which quote-escaping alone wouldn't catch.
    function guidelinesIsSafeUrl(url) {
      return /^https?:\/\//i.test(url);
    }

    function renderGuidelineStyle(data) {
      var html = '';
      var titlePrefix = (!data.no_numbering && data.code) ? guidelinesEscapeHtml(data.code) + ' – ' : '';
      html += '<div class="guidelines-style-title">' + titlePrefix + guidelinesEscapeHtml(data.name) + '</div>';
      html += '<div class="guidelines-category-label">' + guidelinesEscapeHtml(data.category) + (data.style_set ? ' &bull; ' + guidelinesEscapeHtml(data.style_set) : '') + '</div>';

      // The "Category" entry (when present) is BCOEM's own category/style-set
      // intro paragraph - render it the same way the fork renders its
      // category_description: a collapsible toggle, not a plain section.
      $.each(data.sections, function(i, section) {
        if (section.label === 'Category') {
          html += '<div class="mb-2">';
          html += '<a class="guidelines-intro-toggle text-decoration-none small" data-bs-toggle="collapse" href="#guidelines-category-intro" role="button" aria-expanded="false" aria-controls="guidelines-category-intro">';
          html += '<i class="fa fa-chevron-right me-1 guidelines-intro-chevron"></i>' + guidelinesEscapeHtml(guidelinesLabelCategoryIntro);
          html += '</a>';
          html += '<div class="collapse" id="guidelines-category-intro">';
          html += '<div class="alert alert-teal py-2 px-3 mt-2 mb-0" style="font-size:.82rem;">' + section.text + '</div>';
          html += '</div>';
          html += '</div>';
        }
        else if (section.label === 'Commercial Examples') {
          html += '<div class="guidelines-section-heading">' + guidelinesEscapeHtml(section.label) + '</div>';
          html += '<div class="guidelines-examples guidelines-section-text">' + section.text + '</div>';
        }
        else if (section.label === 'Tags') {
          html += '<div class="guidelines-tags mt-2"><i class="fa fa-tag me-1"></i>' + section.text + '</div>';
        }
        else {
          html += '<div class="guidelines-section-heading">' + guidelinesEscapeHtml(section.label) + '</div>';
          html += '<div class="guidelines-section-text">' + section.text + '</div>';
        }
      });

      var vs = data.vital_stats;
      if (vs) {
        html += '<div class="guidelines-section-heading">' + guidelinesEscapeHtml(guidelinesLabelVitalStats) + '</div>';
        html += '<dl class="guidelines-vitals-grid mb-0">';
        html += '<dt>OG</dt><dd>' + vs.og + '</dd>';
        html += '<dt>FG</dt><dd>' + vs.fg + '</dd>';
        html += '<dt>ABV</dt><dd>' + vs.abv + '</dd>';
        html += '<dt>IBU</dt><dd>' + vs.ibu + '</dd>';
        html += '<dt>' + guidelinesEscapeHtml(guidelinesLabelColor) + '</dt><dd>' + (vs.color_html || vs.color) + '</dd>';
        html += '</dl>';
      }

      if (data.official_link && guidelinesIsSafeUrl(data.official_link)) {
        html += '<p class="mt-3"><a href="' + guidelinesEscapeHtml(data.official_link) + '" target="_blank" rel="noopener">' + guidelinesEscapeHtml(guidelinesLabelOfficialLink) + ' <i class="fa fa-external-link"></i></a></p>';
      }

      return html;
    }

    function showGuidelinesLoading() {
      $('#guidelines-loading').removeClass('d-none');
      $('#guidelines-content').addClass('d-none').html('');
      $('#guidelines-error').addClass('d-none');
    }

    function showGuidelinesContent(html) {
      $('#guidelines-loading').addClass('d-none');
      $('#guidelines-content').removeClass('d-none').html(html);
      $('#guidelines-error').addClass('d-none');
    }

    function showGuidelinesError() {
      $('#guidelines-loading').addClass('d-none');
      $('#guidelines-content').addClass('d-none').html('');
      $('#guidelines-error').removeClass('d-none');
    }

    function loadGuidelinesStyle(id) {
      showGuidelinesLoading();
      $.ajax({
        url: guidelinesAjaxUrl,
        method: 'GET',
        data: { action: 'style', id: id },
        dataType: 'json',
        success: function(resp) {
          if (resp && resp.status == 1 && resp.data) showGuidelinesContent(renderGuidelineStyle(resp.data));
          else showGuidelinesError();
        },
        error: function() { showGuidelinesError(); }
      });
    }

    function initGuidelinesSelect(indexData) {
      var byCategory = {};
      $.each(indexData, function(i, item) {
        if (!byCategory[item.category]) byCategory[item.category] = [];
        byCategory[item.category].push(item);
      });

      var optGroups = [];
      var options = [];
      $.each(byCategory, function(category, items) {
        optGroups.push({ value: category, label: category });
        $.each(items, function(i, item) {
          options.push({ value: item.id, text: (item.code ? item.code + ' – ' : '') + item.name, optgroup: category });
        });
      });

      // TomSelect is already loaded on the public/judge template this page
      // uses - upgrade to it if present, but degrade gracefully to the
      // plain <option>s already on the <select> if this page is ever
      // reached from a template that doesn't load it (e.g. an admin
      // filling in a scoresheet on a judge's behalf).
      if (typeof TomSelect === 'undefined') {
        var $select = $('#guidelines-style-select');
        $.each(byCategory, function(category, items) {
          var $group = $('<optgroup>').attr('label', category);
          $.each(items, function(i, item) {
            $group.append($('<option>').val(item.id).text((item.code ? item.code + ' – ' : '') + item.name));
          });
          $select.append($group);
        });
        $select.val(guidelinesEntryStyleId);
        return;
      }

      if (!guidelinesCurrentId) guidelinesCurrentId = guidelinesEntryStyleId;
      var guidelinesBlurTimer = null;

      function clearGuidelinesSearchBox(ts) {
        if (!ts) return;
        if (guidelinesBlurTimer) {
          clearTimeout(guidelinesBlurTimer);
          guidelinesBlurTimer = null;
        }
        if (ts.items.length) {
          guidelinesCurrentId = ts.getValue() || guidelinesCurrentId;
          ts.clear(true);
        }
        ts.setTextboxValue('');
        ts.refreshOptions(false);
      }

      function positionGuidelinesDropdown(ts) {
        if (!ts || !ts.dropdown || !ts.control) return;
        var rect = ts.control.getBoundingClientRect();
        var available = window.innerHeight - rect.bottom - 12;
        var maxH = Math.min(320, Math.max(180, available));

        ts.dropdown.classList.add('guidelines-style-dropdown');
        ts.dropdown.style.position = 'fixed';
        ts.dropdown.style.top = Math.round(rect.bottom) + 'px';
        ts.dropdown.style.left = Math.round(rect.left) + 'px';
        ts.dropdown.style.width = Math.round(rect.width) + 'px';
        ts.dropdown.style.height = maxH + 'px';
        ts.dropdown.style.maxHeight = maxH + 'px';
        ts.dropdown.style.overflow = 'hidden';
        ts.dropdown.style.zIndex = '1060';
        ts.dropdown.style.display = 'flex';
        ts.dropdown.style.flexDirection = 'column';

        var content = ts.dropdown_content || ts.dropdown.querySelector('.ts-dropdown-content');
        if (content) {
          content.style.flex = '1 1 auto';
          content.style.height = maxH + 'px';
          content.style.maxHeight = maxH + 'px';
          content.style.overflowY = 'scroll';
          content.style.overflowX = 'hidden';
          content.style.webkitOverflowScrolling = 'touch';
        }
      }

      function getGuidelinesDropdownScroller(ts) {
        return ts.dropdown_content || (ts.dropdown && ts.dropdown.querySelector('.ts-dropdown-content')) || ts.dropdown;
      }

      function scrollGuidelinesDropdownToCurrent(ts) {
        var id = guidelinesCurrentId || guidelinesEntryStyleId;
        if (!ts || !id) return;
        if (ts.control_input && ts.control_input.value) return;

        var opt = ts.getOption(id);
        if (!opt) return;

        ts._guidelinesIgnoreScrollClose = true;
        try { ts.setActiveOption(opt, false); } catch (e) { ts.setActiveOption(opt); }

        var scroller = getGuidelinesDropdownScroller(ts);
        if (scroller) {
          var optRect = opt.getBoundingClientRect();
          var scrollerRect = scroller.getBoundingClientRect();
          var currentOffset = optRect.top - scrollerRect.top + scroller.scrollTop;
          var target = currentOffset - (scroller.clientHeight / 2) + (opt.offsetHeight / 2);
          scroller.scrollTop = Math.max(0, Math.min(target, scroller.scrollHeight - scroller.clientHeight));
        }

        var prev = ts.dropdown.querySelectorAll('.guidelines-current-option');
        for (var i = 0; i < prev.length; i++) prev[i].classList.remove('guidelines-current-option');
        opt.classList.add('guidelines-current-option');

        setTimeout(function() { ts._guidelinesIgnoreScrollClose = false; }, 50);
      }

      function bindGuidelinesDropdownScrollLock(ts) {
        if (ts._guidelinesWheelTrap) return;

        ts._guidelinesWheelTrap = function(e) {
          var scroller = getGuidelinesDropdownScroller(ts);
          if (scroller) scroller.scrollTop += e.deltaY;
          e.preventDefault();
          e.stopPropagation();
        };
        ts._guidelinesOutsideScrollClose = function(e) {
          if (!ts.isOpen) return;
          if (ts._guidelinesIgnoreScrollClose) return;
          if (ts.dropdown && (ts.dropdown === e.target || ts.dropdown.contains(e.target))) return;
          if (ts.control && (ts.control === e.target || ts.control.contains(e.target))) return;
          ts.close();
        };

        ts.dropdown.addEventListener('wheel', ts._guidelinesWheelTrap, { passive: false });
        window.addEventListener('wheel', ts._guidelinesOutsideScrollClose, { capture: true, passive: true });
        window.addEventListener('touchmove', ts._guidelinesOutsideScrollClose, { capture: true, passive: true });
        window.addEventListener('scroll', ts._guidelinesOutsideScrollClose, { capture: true, passive: true });
      }

      function unbindGuidelinesDropdownScrollLock(ts) {
        if (!ts) return;
        if (ts._guidelinesWheelTrap && ts.dropdown) ts.dropdown.removeEventListener('wheel', ts._guidelinesWheelTrap);
        if (ts._guidelinesOutsideScrollClose) {
          window.removeEventListener('wheel', ts._guidelinesOutsideScrollClose, { capture: true });
          window.removeEventListener('touchmove', ts._guidelinesOutsideScrollClose, { capture: true });
          window.removeEventListener('scroll', ts._guidelinesOutsideScrollClose, { capture: true });
        }
        ts._guidelinesWheelTrap = null;
        ts._guidelinesOutsideScrollClose = null;
      }

      guidelinesTomSelect = new TomSelect('#guidelines-style-select', {
        options: options,
        optgroups: optGroups,
        optgroupField: 'optgroup',
        searchField: ['text'],
        maxItems: 1,
        maxOptions: null,
        placeholder: guidelinesLabelSearchPlaceholder,
        allowEmptyOption: false,
        selectOnTab: true,
        closeAfterSelect: true,
        hideSelected: false,
        dropdownParent: 'body',
        onChange: function(val) {
          if (val) {
            guidelinesCurrentId = val;
            loadGuidelinesStyle(val);
          }
        },
        onFocus: function() { clearGuidelinesSearchBox(this); },
        onDropdownOpen: function() {
          var self = this;
          clearGuidelinesSearchBox(self);
          positionGuidelinesDropdown(self);
          bindGuidelinesDropdownScrollLock(self);
          requestAnimationFrame(function() {
            positionGuidelinesDropdown(self);
            scrollGuidelinesDropdownToCurrent(self);
            requestAnimationFrame(function() { scrollGuidelinesDropdownToCurrent(self); });
          });
        },
        onDropdownClose: function() { unbindGuidelinesDropdownScrollLock(this); },
        onType: function() {
          positionGuidelinesDropdown(this);
          if (!this.control_input.value) scrollGuidelinesDropdownToCurrent(this);
        },
        onBlur: function() {
          var self = this;
          if (guidelinesBlurTimer) clearTimeout(guidelinesBlurTimer);
          guidelinesBlurTimer = setTimeout(function() {
            guidelinesBlurTimer = null;
            if (self.isFocused || self.isOpen) return;
            if (!self.getValue() && guidelinesCurrentId) self.setValue(guidelinesCurrentId, true);
          }, 150);
        },
        render: {
          option: function(data, escape) { return '<div>' + escape(data.text) + '</div>'; },
          item: function(data, escape) { return '<div>' + escape(data.text) + '</div>'; }
        }
      });

      guidelinesTomSelect.setValue(guidelinesEntryStyleId, true);

      window.addEventListener('resize', function() {
        if (guidelinesTomSelect && guidelinesTomSelect.isOpen) positionGuidelinesDropdown(guidelinesTomSelect);
      });
    }

    var guidelinesOffcanvasEl = document.getElementById('style-guidelines-offcanvas');
    if (guidelinesOffcanvasEl) {
      guidelinesOffcanvasEl.addEventListener('show.bs.offcanvas', function() {
        document.body.classList.add('guidelines-panel-open');
        if (!guidelinesIndexLoaded) {
          guidelinesIndexLoaded = true;
          $.ajax({
            url: guidelinesAjaxUrl,
            method: 'GET',
            data: { action: 'index' },
            dataType: 'json',
            success: function(resp) {
              if (resp && resp.status == 1 && resp.data) {
                initGuidelinesSelect(resp.data);
                loadGuidelinesStyle(guidelinesEntryStyleId);
              } else showGuidelinesError();
            },
            error: function() { showGuidelinesError(); }
          });
        }
      });
      guidelinesOffcanvasEl.addEventListener('hide.bs.offcanvas', function() {
        document.body.classList.remove('guidelines-panel-open');
      });
    }

    $('#guidelines-reset-btn').on('click', function() {
      guidelinesCurrentId = guidelinesEntryStyleId;
      if (guidelinesTomSelect) guidelinesTomSelect.setValue(guidelinesEntryStyleId, true);
      loadGuidelinesStyle(guidelinesEntryStyleId);
    });

  } /* end guidelines flyout */
</script>

<style type="text/css">
/* Style Guidelines Flyout */
:root {
  --guidelines-panel-width: 400px;
  --guidelines-tab-width: 46px;
  --guidelines-tab-gutter: 12px;
  --guidelines-collapse-tab-width: 28px;
  --guidelines-panel-buffer: 12px;
  --guidelines-nav-offset: 56px;
  --guidelines-footer-offset: 56px;
}

/* #main-content is a .container-xxl - it stays fluid (edge to edge, no
   centering margin) through the whole lg/xl range and only gains its own
   natural side margins at xxl (1400px+). The open panel's reserved gutter
   is sized to match the panel's own width exactly (no overlap either way),
   so narrowing the panel here is what actually shrinks the gutter - at
   xxl and up there's width to spare, so the panel stays full size there. */
@media (min-width: 992px) and (max-width: 1399.98px) {
  :root {
    --guidelines-panel-width: 320px;
  }
}

body.guidelines-flyout-available #main-content {
  transition: padding-left .3s ease;
}
body.guidelines-flyout-available #sticky-home {
  transition: margin-left .3s ease;
}

#guidelines-tab-btn {
  position: fixed;
  left: 0;
  top: 50%;
  transform: translateY(-50%);
  z-index: 2000;
  background: #004D40;
  color: #fff;
  border-radius: 0 6px 6px 0;
  padding: 14px 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  width: var(--guidelines-tab-width);
  box-shadow: 2px 0 8px rgba(0,0,0,.25);
  border: none;
}
#guidelines-tab-btn:hover,
#guidelines-tab-btn:focus {
  background: #00695C;
  color: #fff;
}
/* Bootstrap's own .tooltip default z-index (1080) sits below the tab
   button's 2000 - raise it so the tooltip always draws on top of its
   own trigger. */
.tooltip {
  z-index: 2010;
}
.guidelines-collapse-icon-bottom {
  display: none;
}

#style-guidelines-offcanvas {
  top: var(--guidelines-nav-offset);
  bottom: var(--guidelines-footer-offset);
  height: auto;
  width: var(--guidelines-panel-width);
  max-width: 92vw;
  border-right: 1px solid rgba(0,0,0,.12);
  border-top: 1px solid rgba(0,0,0,.08);
  border-bottom: 1px solid rgba(0,0,0,.08);
  box-shadow: 2px 0 12px rgba(0,0,0,.08);
  overflow: visible;
}
#style-guidelines-offcanvas .offcanvas-header {
  overflow: visible;
}
#style-guidelines-offcanvas .offcanvas-body {
  overflow-x: hidden;
  overflow-y: auto;
  max-height: none;
}
body > .ts-dropdown.guidelines-style-dropdown {
  z-index: 1060;
  overflow: hidden !important;
}
body > .ts-dropdown.guidelines-style-dropdown .ts-dropdown-content {
  overflow-y: scroll !important;
  overscroll-behavior: contain;
}
body > .ts-dropdown .option.guidelines-current-option {
  font-weight: 600;
  background-color: #E0F2F1;
  color: #004D40;
}

.guidelines-collapse-tab {
  position: absolute;
  top: 50%;
  right: -28px;
  transform: translateY(-50%);
  z-index: 1046;
  width: 28px;
  height: 64px;
  padding: 0;
  border: 1px solid rgba(0,0,0,.12);
  border-left: none;
  border-radius: 0 6px 6px 0;
  background: #004D40;
  color: #fff;
  box-shadow: 2px 0 8px rgba(0,0,0,.18);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}
.guidelines-collapse-tab:hover,
.guidelines-collapse-tab:focus {
  background: #00695C;
  color: #fff;
  outline: none;
}

@media (min-width: 992px) {
  body.guidelines-panel-open #guidelines-tab-btn {
    display: none;
  }
  body.guidelines-panel-open #sticky-home {
    margin-left: calc(var(--guidelines-panel-width) + var(--guidelines-collapse-tab-width) + var(--guidelines-panel-buffer));
  }
}

/* #main-content/#salutation>section are .container-xxl, which is edge to
   edge (no centering margin) through this whole range - reserve the
   panel's full footprint as padding, plus a small buffer so the collapse
   tab (which itself peeks past the panel's own right edge) never clips
   the container. */
@media (min-width: 992px) and (max-width: 1399.98px) {
  body.guidelines-panel-open #main-content,
  body.guidelines-panel-open #salutation > section {
    padding-left: calc(var(--guidelines-panel-width) + var(--guidelines-collapse-tab-width) + var(--guidelines-panel-buffer));
    transition: padding-left .3s ease;
  }
}

/* >=1400px: .container-xxl caps at 1320px and centers itself via
   margin-left:auto, so it already carries (100vw - 1320px) / 2 of left
   margin before this rule ever runs. Adding the panel's full width as
   padding on top of that double-reserves space (that's what produced a
   much bigger combined offset than intended at wide viewports) - only
   add whatever's left over beyond the margin Bootstrap already gives it,
   plus the same small buffer for the collapse tab. */
@media (min-width: 1400px) {
  body.guidelines-panel-open #main-content,
  body.guidelines-panel-open #salutation > section {
    padding-left: max(0px, calc(var(--guidelines-panel-width) + var(--guidelines-collapse-tab-width) + var(--guidelines-panel-buffer) - ((100vw - 1320px) / 2)));
    transition: padding-left .3s ease;
  }
}

@media (max-width: 991.98px) {
  body.guidelines-panel-open #main-content,
  body.guidelines-panel-open #sticky-home {
    padding-left: 0;
    margin-left: 0;
  }

  #guidelines-tab-btn {
    left: auto;
    right: 22px;
    top: auto;
    bottom: calc(100px + 2.75rem + 10px);
    transform: none;
    width: 56px;
    height: 56px;
    border-radius: 50%;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    box-shadow: 0 4px 14px rgba(0,0,0,.28);
  }
  body.guidelines-panel-open #guidelines-tab-btn {
    display: none;
  }

  #style-guidelines-offcanvas.offcanvas-bottom {
    top: auto;
    bottom: var(--guidelines-footer-offset);
    left: 0;
    right: 0;
    height: min(85vh, calc(100vh - var(--guidelines-nav-offset) - var(--guidelines-footer-offset) - 8px));
    max-height: min(85vh, calc(100vh - var(--guidelines-nav-offset) - var(--guidelines-footer-offset) - 8px));
    width: 100%;
    max-width: 100%;
    border-right: none;
    border-bottom: none;
    border-top: 1px solid rgba(0,0,0,.1);
    border-radius: 16px 16px 0 0;
    box-shadow: 0 -6px 24px rgba(0,0,0,.18);
    overflow: visible;
  }

  .guidelines-collapse-tab {
    top: 8px;
    left: 50%;
    right: auto;
    transform: translateX(-50%);
    width: 48px;
    height: 28px;
    border: none;
    border-radius: 999px;
    background: #E0F2F1;
    color: #004D40;
    box-shadow: none;
  }
  .guidelines-collapse-tab:hover,
  .guidelines-collapse-tab:focus {
    background: #B2DFDB;
    color: #004D40;
  }
  .guidelines-collapse-icon-side {
    display: none;
  }
  .guidelines-collapse-icon-bottom {
    display: inline-block;
    font-size: .85rem;
  }
  #style-guidelines-offcanvas .offcanvas-header {
    padding-top: 1.75rem;
  }
}
.btn-outline-teal {
  color: #004D40;
  border-color: #004D40;
}
.btn-outline-teal:hover {
  background: #004D40;
  color: #fff;
}
.guidelines-section-heading {
  font-size: .8rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .06em;
  color: #004D40;
  border-bottom: 1px solid #B2DFDB;
  padding-bottom: 4px;
  margin-top: 1.25rem;
  margin-bottom: .4rem;
}
.guidelines-section-text {
  font-size: .88rem;
  line-height: 1.55;
  color: #212529;
}
.guidelines-vitals-grid {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 12px;
  font-size: .82rem;
  margin-top: .35rem;
}
.guidelines-vitals-grid dt {
  font-weight: 600;
  color: #004D40;
}
.guidelines-vitals-grid dd {
  margin: 0;
}
.guidelines-style-title {
  font-size: 1rem;
  font-weight: 700;
  color: #004D40;
}
.guidelines-category-label {
  font-size: .78rem;
  color: #555;
  margin-bottom: .6rem;
}
.guidelines-intro-toggle {
  color: #004D40;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
}
.guidelines-intro-toggle:hover {
  color: #00695C;
}
.guidelines-intro-toggle .guidelines-intro-chevron {
  transition: transform .15s ease;
  width: 1em;
  text-align: center;
}
.guidelines-intro-toggle[aria-expanded="true"] .guidelines-intro-chevron {
  transform: rotate(90deg);
}
.guidelines-tags {
  font-size: .75rem;
  color: #666;
  margin-top: .5rem;
}
.guidelines-examples {
  font-size: .8rem;
  font-style: italic;
}
#style-guidelines-offcanvas .offcanvas-header .flex-grow-1 {
  min-width: 0;
}
#style-guidelines-offcanvas .ts-wrapper {
  min-width: 0;
  width: 100%;
}
#style-guidelines-offcanvas .ts-control {
  font-size: .85rem;
  flex-wrap: nowrap !important;
  overflow: hidden;
  align-items: center;
}
#style-guidelines-offcanvas .ts-control .item {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 100%;
  line-height: 1.4;
}
</style>
<?php } ?>