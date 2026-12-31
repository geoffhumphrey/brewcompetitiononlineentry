<?php
/**
 * Module:      process_brewing.inc.php
 * Description: This module does all the heavy lifting for adding entries to the DB
 */

/*
foreach ($_POST as $key => $value) {
	echo $key.": ".$value."<br>";
}
exit();
*/

$errors = FALSE;
$error_output = array();
$_SESSION['error_output'] = "";

if ((isset($_SERVER['HTTP_REFERER'])) && ((isset($_SESSION['loginUsername'])) && (isset($_SESSION['userLevel'])))) {

	include (DB.'entries.db.php');
	include (INCLUDES.'constants.inc.php');
	require_once (LIB.'styles_import.lib.php');

	$db_conn->where("user_name", $_SESSION['loginUsername']);
	$row_user = $db_conn->getOne($users_db_table, "id,userLevel");

	$process_allowed_entries = FALSE;

	/**
	 * Perform various checks
	 */

	// If non-admin, can only submit under their own brewer ID
	if (($row_user['userLevel'] > 1) && ($row_user['id'] == $_POST['brewBrewerID'])) $process_allowed_entries = TRUE;

	// Cannot submit if entry limits have been reached or exceeded
	if (!$comp_entry_limit) $process_allowed_entries = TRUE;
	if (!$comp_paid_entry_limit) $process_allowed_entries = TRUE;

	// Allow processing if admin
	if ($row_user['userLevel'] <= 1) $process_allowed_entries = TRUE;	

	if (($row_limits['prefsUserEntryLimit'] != "") && ($row_user['userLevel'] == 2) && ($action == "add")) {

		// Check if user has reached the limit of entries in a particular sub-category. If so, redirect.
		$db_conn->where("brewBrewerId", $_SESSION['user_id']);
		$row_brews = $db_conn->getOne($brewing_db_table, "COUNT(*) as 'count'");

			if ($row_brews['count'] >= $row_limits['prefsUserEntryLimit']) {
				$insertGoTo = $base_url."index.php?section=list&msg=8";
				$insertGoTo = prep_redirect_link($insertGoTo);
				$redirect_go_to = sprintf("Location: %s", $insertGoTo);
				header($redirect_go_to);
				exit();
			}

	}

	$subcat_limit = FALSE;

	if ((isset($_SESSION['prefsUserSubCatLimit'])) && (!empty($_SESSION['prefsUserSubCatLimit']))) {
		if (($action == "add") || (($action == "edit") && ($entry_window_open == 1) && ($_POST['brewStyle'] != $_POST['brewEditStyle']))) {
			$subcat_limit = limit_subcategory(sterilize($_POST['brewStyle']),$_SESSION['prefsUserSubCatLimit'],$_SESSION['prefsUSCLExLimit'],$_SESSION['prefsUSCLEx'],sterilize($_POST['brewBrewerID']));
		}
		
	}

	if (($subcat_limit) && ($row_user['userLevel'] == 2)) {
		$insertGoTo = $base_url."index.php?section=list&msg=9";
		$insertGoTo = prep_redirect_link($insertGoTo);
		$redirect_go_to = sprintf("Location: %s", $insertGoTo);
		header($redirect_go_to);
		exit();
	}

	if (!$process_allowed_entries) {
		session_unset();
		session_destroy();
		session_write_close();
		$redirect = $base_url."403.php";
		$redirect = prep_redirect_link($redirect);
		$redirect_go_to = sprintf("Location: %s", $redirect);
		header($redirect_go_to);
		exit();
	}

	// Instantiate HTMLPurifier
	require (CLASSES.'htmlpurifier/HTMLPurifier.standalone.php');
	$config_html_purifier = HTMLPurifier_Config::createDefault();
	$purifier = new HTMLPurifier($config_html_purifier);

	include (CLASSES.'capitalize_name/parser.php');
	$name_parser = new FullNameParser();

	// Do not rely on session var to determine if in tables planning mode
	$db_conn->where("id", 1);
	$row_table_planning = $db_conn->getOne($prefix."judging_preferences", "jPrefsTablePlanning");

	if (($action == "add") || ($action == "edit")) {

		if ($_SESSION['style_set_no_numbering']) include (INCLUDES.'ba_constants.inc.php');
		include (DB.'styles_special.db.php');

		// Set up vars
		$brewComments = "";
		$brewCoBrewer = "";
		$styleBreak = $purifier->purify(sterilize($_POST['brewStyle']));
		$styleName = "";
		$brewName = $purifier->purify(sterilize($_POST['brewName']));
		$brewInfo = "";
		$brewInfoOptional = "";
		$index = ""; // Defined with Style
		$brewMead1 = ""; // Carbonation
		$brewMead2 = ""; // Sweetness
		$brewMead3 = ""; // Strength
		$brewJudgingNumber = "";
		$brewPossAllergens = "";
		$brewAdminNotes = "";
		$brewStaffNotes = "";
		$brewBoxNum = "";
		$brewPaid = 0;
		$brewReceived = 0;
		$brewABV = "";
		$brewBottlesPromised = "";
		$brewSweetnessLevel = "";
		$brewJuiceSource = "";
		$brewPouring = "";
		$brewPackaging = "";
		$brewStyleType = "";
		$brewOriginalGravity = "";
		$brewFinalGravity = "";

		// Comments
		if ((isset($_POST['brewComments'])) && (!empty($_POST['brewComments']))) {
			$brewComments = $purifier->purify(sterilize($_POST['brewComments']));
		}

		// Co Brewer
		if ((isset($_POST['brewCoBrewer'])) && (!empty($_POST['brewCoBrewer']))) {

			$brewCoBrewer = $purifier->purify(sterilize($_POST['brewCoBrewer']));

			if ((isset($_SESSION['prefsLanguageFolder'])) && (in_array($_SESSION['prefsLanguageFolder'], $name_check_langs))) {
		    	
		    	$parsed_name = $name_parser->parse_name($brewCoBrewer);

		    	$first_name = "";
			    if (!empty($parsed_name['salutation'])) $first_name .= $parsed_name['salutation']." ";
			    $first_name .= $parsed_name['fname'];
			    if (!empty($parsed_name['initials'])) $first_name .= " ".$parsed_name['initials'];
			    
			    $last_name = "";
			    if (!empty($parsed_name['lname_compound'])) $last_name .= $parsed_name['lname_compound']." ";
			    if ((isset($_SESSION['prefsLanguageFolder'])) && (in_array($_SESSION['prefsLanguageFolder'], $last_name_exception_langs))) $last_name .= standardize_name($parsed_name['lname_base']);
			    else $last_name .= $parsed_name['lname_base']; 
			    if (!empty($parsed_name['suffix'])) $last_name .= " ".$parsed_name['suffix']; 

			    $brewCoBrewer = $first_name." ".$last_name;

			}

		}
		
		// Possible Allergens
		if ((isset($_POST['brewPossAllergens'])) && (!empty($_POST['brewPossAllergens']))) {
			$brewPossAllergens = $purifier->purify(sterilize($_POST['brewPossAllergens']));
		} 

		if ($_SESSION['userLevel'] <= 1) {

			// Admin and Staff Notes
			if ((isset($_POST['brewAdminNotes'])) && (!empty($_POST['brewAdminNotes']))) {
				$brewAdminNotes = $purifier->purify(sterilize($_POST['brewAdminNotes']));
			}

			if ((isset($_POST['brewStaffNotes'])) && (!empty($_POST['brewStaffNotes']))) {
				$brewStaffNotes = $purifier->purify(sterilize($_POST['brewStaffNotes']));
			}

			if ((isset($_POST['brewBoxNum'])) && (!empty($_POST['brewBoxNum']))) {
				$brewBoxNum = $purifier->purify(sterilize($_POST['brewBoxNum']));
			}

		}

		// ABV
		if ((isset($_POST['brewABV'])) && (!empty($_POST['brewABV']))) {
			$brewABV = $purifier->purify(sterilize($_POST['brewABV']));
		}

		// Bottles Promised - the entry form's "Are you submitting all bottles?"
		// Yes/No question always posts a value (Yes forces it to the competition's
		// required jPrefsBottleNum, No reveals a select up to that same limit), so
		// there's no "missing" case to reject here - just capture whatever posted.
		if ((isset($_POST['brewBottlesPromised'])) && (!empty($_POST['brewBottlesPromised']))) {
			$brewBottlesPromised = $purifier->purify(sterilize($_POST['brewBottlesPromised']));
		}

		// Server-side backstop for "Yes" - the select is only supposed to carry the
		// required count when Yes is chosen (enforced client-side), but don't trust
		// that alone (stale value from back/forward nav, JS disabled, etc.) - force it.
		if ((isset($_POST['submitting-all-bottles'])) && ($_POST['submitting-all-bottles'] == "1")) {
			$brewBottlesPromised = max(1, (int)($_SESSION['jPrefsBottleNum'] ?? 0));
		}

		if ((isset($_POST['brewOriginalGravity'])) && (!empty($_POST['brewOriginalGravity']))) {
			$brewOriginalGravity = $purifier->purify(sterilize($_POST['brewOriginalGravity']));
			$brewOriginalGravity = number_format($brewOriginalGravity,3);
		}

		if ((isset($_POST['brewFinalGravity'])) && (!empty($_POST['brewFinalGravity']))) {
			$brewFinalGravity = $purifier->purify(sterilize($_POST['brewFinalGravity']));
			$brewFinalGravity = number_format($brewFinalGravity,3);
		}

		if ((!empty($brewOriginalGravity)) || (!empty($brewFinalGravity))) {
			$brewSweetnessLevel = array();
			$brewSweetnessLevel['OG'] = $brewOriginalGravity;
			$brewSweetnessLevel['FG'] = $brewFinalGravity;
			$brewSweetnessLevel = json_encode($brewSweetnessLevel);
		}

		// Sweetness Level (Specific Gravity - POST var is only for NW Cider Cup styles)
		if ((isset($_POST['brewSweetnessLevel'])) && (!empty($_POST['brewSweetnessLevel']))) {
			$brewSweetnessLevel = $purifier->purify(sterilize($_POST['brewSweetnessLevel']));
			$brewSweetnessLevel = number_format($brewSweetnessLevel,3);
		}

		// Juice Source - From multi-select
		if ((isset($_POST['brewJuiceSource'])) && (!empty($_POST['brewJuiceSource']))) {
		    $juice_src = array("juice_src" => $_POST['brewJuiceSource']);
		}

		else $juice_src = array();

		if ((isset($_POST['brewJuiceSourceOther'])) && (!empty($_POST['brewJuiceSourceOther']))) {
		    $juice_src_other = array("juice_src_other" => $_POST['brewJuiceSourceOther']);
		}

		else $juice_src_other = array();

		if ((empty($juice_src)) && (empty($juice_src_other))) {
		    $brewJuiceSource = NULL;
		}

		else {
		    $brewJuiceSource = array();
		    $brewJuiceSource = array_merge($juice_src,$juice_src_other);
		    $brewJuiceSource = json_encode($brewJuiceSource);
		}

		$pouring_instructions = array();

		if ((isset($_POST['brewPouringInst'])) && (!empty($_POST['brewPouringInst']))) {
			$pouring_instructions['pouring'] = sterilize($_POST['brewPouringInst']);		
		}

		if ((isset($_POST['brewPouringRouse'])) && (!empty($_POST['brewPouringRouse']))) {
			$pouring_instructions['pouring_rouse'] = sterilize($_POST['brewPouringRouse']);		
		}

		if ((isset($_POST['brewPouringNotes'])) && (!empty($_POST['brewPouringNotes']))) {
			$brewPouringNotes = $purifier->purify(sterilize($_POST['brewPouringNotes']));
			$pouring_instructions['pouring_notes'] = $brewPouringNotes;
		}

		// On edit, if the pouring radios were absent from the POST (the stored
		// value was saved under a different locale, so none of the current
		// locale's radio values matched and nothing was pre-selected/submitted),
		// preserve the existing stored values instead of overwriting with empty.
		if (($action == "edit") && ((!isset($_POST['brewPouringInst'])) || (!isset($_POST['brewPouringRouse'])))) {

			$db_conn->where("id", $id);
			$row_existing_pouring = $db_conn->getOne($prefix."brewing", "brewPouring");

			if (!empty($row_existing_pouring['brewPouring'])) {

				$existing_pouring_arr = json_decode($row_existing_pouring['brewPouring'], true);

				if ((!isset($pouring_instructions['pouring'])) && (isset($existing_pouring_arr['pouring'])))
					$pouring_instructions['pouring'] = $existing_pouring_arr['pouring'];

				if ((!isset($pouring_instructions['pouring_rouse'])) && (isset($existing_pouring_arr['pouring_rouse'])))
					$pouring_instructions['pouring_rouse'] = $existing_pouring_arr['pouring_rouse'];

				if ((!isset($pouring_instructions['pouring_notes'])) && (isset($existing_pouring_arr['pouring_notes'])))
					$pouring_instructions['pouring_notes'] = $existing_pouring_arr['pouring_notes'];

			}

		}

		$brewPouring = json_encode($pouring_instructions);

		if (isset($_POST['brewPackaging'])) $brewPackaging = sterilize($_POST['brewPackaging']);

		// Record Paid and Received
		if ($action == "add") {

			if ($_SESSION['userLevel'] <= 1) {
				if (isset($_POST['brewPaid'])) $brewPaid = $_POST['brewPaid'];
				if (isset($_POST['brewReceived'])) $brewReceived = $_POST['brewReceived'];
			}

			else {
				$brewPaid = 0;
				$brewReceived = 0;
			}

		}

		if ($action == "edit") {

			if (($_SESSION['userLevel'] <= 1) && (isset($_POST['brewPaid']))) $brewPaid = $_POST['brewPaid'];
			if (($_SESSION['userLevel'] <= 1) && (isset($_POST['brewReceived']))) $brewReceived = $_POST['brewReceived'];
			if (($_SESSION['userLevel'] > 1) || ((!isset($_POST['brewPaid'])) || (!isset($_POST['brewReceived'])))) {

				$db_conn->where("id", $id);
				$row_entry_status = $db_conn->getOne($prefix."brewing", "brewPaid,brewReceived");

				$brewPaid = $row_entry_status['brewPaid'];
				$brewReceived = $row_entry_status['brewReceived'];

			}

		}

		// Style
		$style = explode('-', $styleBreak);
		if (preg_match("/^[[:digit:]]+$/",$style[0])) $index = sprintf('%02d',$style[0])."-".$style[1];
		else $index = $style[0]."-".$style[1];
		$styleReturn = $index;
		$styleTrim = ltrim($style[0], "0");
		if (($style [0] < 10) && (preg_match("/^[[:digit:]]+$/",$style [0]))) $styleFix = "0".$style[0];
		else $styleFix = $style[0];
		$styleID = $style[1];

		// $styleFix (and $style[0] itself) assume every style set pads its
		// group number to exactly 2 digits (true for the built-in BJCP/BA/
		// AABC sets this file was originally written for) - an admin-
		// uploaded set like GABF pads to however many digits its own
		// category range needs (GABF: 3, up to "205"), so an exact-string
		// match against $style[0] silently finds nothing for those sets.
		// For a purely numeric group, match by numeric value instead so it
		// works regardless of padding width; non-numeric groups (BJCP2025's
		// "C"-prefixed cider codes) keep the exact string match since they
		// were never zero-padded. Used by the style-name lookup right below,
		// which resolves the DB's own correctly-padded brewStyleGroup back
		// into $styleFix for the style-limit flagging further below.
		if (preg_match("/^[[:digit:]]+$/",$style[0])) { $group_where_clause = "CAST(brewStyleGroup AS UNSIGNED) = ?"; $group_where_param = (int)$style[0]; }
		else { $group_where_clause = "brewStyleGroup = ?"; $group_where_param = $styleFix; }

		// Style Name

		// Determine if the style chosen is a cider - if so, run a different query
		if ($_SESSION['prefsStyleSet'] == "BJCP2025") {
			$first_character = mb_substr($styleFix, 0, 1);
			if ($first_character == "C") $style_version = "BJCP2025";
			else $style_version = "BJCP2021";
		}

		// BJCP2026 is mead-only: mead resolves to BJCP2026's own rows, cider
		// still resolves to BJCP2025 (2026 didn't touch cider), beer still
		// resolves to BJCP2021 (2026 didn't touch beer either).
		elseif ($_SESSION['prefsStyleSet'] == "BJCP2026") {
			$first_character = mb_substr($styleFix, 0, 1);
			if ($first_character == "M") $style_version = "BJCP2026";
			elseif ($first_character == "C") $style_version = "BJCP2025";
			else $style_version = "BJCP2021";
		}

		else $style_version = $_SESSION['prefsStyleSet'];

		// AABC2025 ships only its 16 cider styles; beer/mead styles for that set remain under
		// brewStyleVersion='AABC2022' - the plain (version OR custom) predicate below would match
		// zero rows for those, same fix pattern already used correctly in
		// includes/db/styles_special.db.php.
		// $group_where_clause/$group_where_param computed earlier, right
		// after $style was parsed - shared with the style-limit flagging
		// below.
		if ($_SESSION['prefsStyleSet'] == "AABC2025") $db_conn->where("((brewStyleVersion='AABC2025' AND brewStyleType='2') OR (brewStyleVersion='AABC2022' AND brewStyleType !='2') OR brewStyleOwn='custom') AND ".$group_where_clause." AND brewStyleNum = ?", array($group_where_param, $style[1]));
		else $db_conn->where("(brewStyleVersion = ? OR brewStyleOwn = ?) AND ".$group_where_clause." AND brewStyleNum = ?", array($style_version, "custom", $group_where_param, $style[1]));
		$row_style_name = $db_conn->getOne($prefix."styles", "id, brewStyleGroup, brewStyleNum, brewStyle, brewStyleCarb, brewStyleSweet, brewStyleStrength, brewStyleType");

		$styleName = $row_style_name['brewStyle'];

		// Trust the DB's own zero-padding for brewCategorySort/brewStyleGroup
		// (used below and elsewhere) rather than the 2-digit guess computed
		// above - that guess is only ever right for 2-digit sets by
		// coincidence. This is also the key style_set_categories (and so
		// prefsStyleLimits) is actually stored under for an imported set
		// like GABF, whose group codes aren't 2-digit-padded.
		if (!empty($row_style_name['brewStyleGroup'])) $styleFix = $row_style_name['brewStyleGroup'];

		// Array from constants.inc.php
		// Check to see if there are any style limits
		// If so, check if the
		if ((is_array($style_limit_entry_count_display)) && (!empty($style_limit_entry_count_display))) {

			// Was $_SESSION['sprefsStyleSet'] (an extra leading "s" - never a real session key)
			// and $key (never defined in this function - $style[0] is the group number in
			// scope here, per the style-limit lookups just below). Together these meant the
			// BJCP2025 cider-only check below always fell through to an always-undefined
			// $chosen_style_set, so this brewStyleAtLimit flagging never matched any style
			// row, custom or not.
			if ($_SESSION['prefsStyleSet'] == "BJCP2025") {
				$first_character = mb_substr($style[0], 0, 1);
				if ($first_character == "C") $chosen_style_set = "BJCP2025";
				else $chosen_style_set = "BJCP2021";
			}

			elseif ($_SESSION['prefsStyleSet'] == "BJCP2026") {
				$first_character = mb_substr($style[0], 0, 1);
				if ($first_character == "M") $chosen_style_set = "BJCP2026";
				elseif ($first_character == "C") $chosen_style_set = "BJCP2025";
				else $chosen_style_set = "BJCP2021";
			}

			else $chosen_style_set = $_SESSION['prefsStyleSet'];

			$all_style_limits = json_decode($_SESSION['prefsStyleLimits'],true);

			// Keyed by $styleFix (the DB's own zero-padded brewStyleGroup,
			// just resolved above), not the raw, un-padded $style[0] - a
			// style_set_categories key (what prefsStyleLimits is actually
			// keyed by) is only ever guaranteed to equal $style[0] for a
			// 2-digit-padded set; an imported set like GABF pads to a
			// different width and would otherwise never match here.
			//
			// For a style set with style_set_overall_categories (GABF, etc.),
			// $styleFix is one individual style's own group code, but a
			// stored limit's key is the representative group code for the
			// whole rolled-up grouping it belongs to - expand via
			// style_group_limit_siblings() so an entry counted under any
			// sibling group is checked against, and can trip, the shared
			// limit. Unchanged (array($styleFix) only) for every set without
			// overall categories.
			$style_limit_siblings = style_group_limit_siblings($_SESSION['prefsStyleSet'], $styleFix);
			$style_limit_key = null;
			foreach ($style_limit_siblings as $sibling) {
				if (isset($all_style_limits[$sibling])) { $style_limit_key = $sibling; break; }
			}

			// A custom style is tagged with the literal active style set at creation time
			// (process_styles.inc.php), never with the cider-only BJCP2025 exception applied
			// above - so a custom (non-cider) style added while BJCP2025 was active never
			// matches $chosen_style_set here. Admit brewStyleOwn='custom' as a fallback, same
			// as the already-correct lookup a few hundred lines below in this same file.
			//
			// AABC2025 is itself a cascade: cider styles are tagged AABC2025, everything
			// else is still tagged AABC2022 (see constants.inc.php's own AABC2025 cascade
			// condition). Cider's group numbering was fully reused/renumbered for 2025 (the
			// same group that held the old AABC2022 cider styles also holds the new AABC2025
			// ones), so a plain version OR would flag BOTH the superseded AABC2022 cider rows
			// and the current AABC2025 ones in that group - disambiguate by brewStyleType via
			// style_set_cascade_where(), same as its own AABC2025 condition.
			if ($_SESSION['prefsStyleSet'] == "AABC2025") {
				list($cascade_where, $cascade_params) = style_set_cascade_where("AABC2025");
				$style_version_where = array("(".$cascade_where.")", $cascade_params);
			}
			else $style_version_where = array("(brewStyleVersion = ? OR brewStyleOwn = ?)", array($chosen_style_set, "custom"));

			if (($style_limit_key !== null) && ($all_style_limits[$style_limit_key] >= $style_limit_entry_count_display[$style_limit_key])) {

				$update_table_styles = $prefix."styles";
				$data = array('brewStyleAtLimit' => 1);
				$db_conn->where ($style_version_where[0], $style_version_where[1]);
				$db_conn->where ("brewStyleGroup", $style_limit_siblings, 'IN');
				$result = $db_conn->update ($update_table_styles, $data);

			}

			if (($style_limit_key !== null) && ($all_style_limits[$style_limit_key] < $style_limit_entry_count_display[$style_limit_key])) {

				$update_table_styles = $prefix."styles";
				$data = array('brewStyleAtLimit' => 0);
				$db_conn->where ($style_version_where[0], $style_version_where[1]);
				$db_conn->where ("brewStyleGroup", $style_limit_siblings, 'IN');
				$result = $db_conn->update ($update_table_styles, $data);

			}

		}

		// Mark as paid if free entry fee
		if ($_SESSION['contestEntryFee'] == 0) $brewPaid = 1;

		if (!empty($_POST['brewInfo'])) {
			$brewInfo = $purifier->purify(sterilize($_POST['brewInfo']));
		}

		// Specialized/Optional info
		if ((!empty($_POST['brewInfoOptional'])) && (in_array($styleBreak,$optional_info_styles))) {
			$brewInfoOptional = $purifier->purify(sterilize($_POST['brewInfoOptional']));		
		}

		// For BJCP 2025/2021/2026, process addtional info - beer codes/indices
		// are unchanged across all three (BJCP2026 didn't touch beer), so
		// this beer-specific field handling still applies under BJCP2026.
		if (($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2021") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) {

			// If BJCP 2021/5 and 2A, add optional regional variation if present
			if (($index == "02-A") && (!empty($_POST['regionalVar']))) {
				$brewInfo = $purifier->purify(sterilize($_POST['regionalVar']));
			}

			// IPA strength for 21B styles
			if (strlen(strstr($index,"21-B")) > 0) {
				if ($index == "21-B") $brewInfo .= "^".sterilize($_POST['strengthIPA']);
				else $brewInfo .= sterilize($_POST['strengthIPA']);
			}

			// Pale or Dark Variant
			if (($index == "09-A") || ($index == "10-C") || ($index == "07-C"))  $brewInfo = sterilize($_POST['darkLightColor']);

			// Fruit Lambic carb/sweetness
			if ($index == "23-F") $brewInfo .= "^".sterilize($_POST['sweetnessLambic'])."^".sterilize($_POST['carbLambic']);

			// Biere de Garde color
			if ($index == "24-C") $brewInfo = sterilize($_POST['BDGColor']);

			// Saison strength/color
			if ($index == "25-B") $brewInfo = sterilize($_POST['strengthSaison'])."^".sterilize($_POST['darkLightColor']);

		}

		if ($style[0] > 34) $styleID = $styleID; else $styleID = $style[1];

		if ($row_style_name) {

			if ((isset($_POST['brewMead1'])) && ($row_style_name['brewStyleCarb'] == 1)) $brewMead1 = sterilize($_POST['brewMead1']); // Carbonation
			if ((isset($_POST['brewMead2-cider'])) && ($row_style_name['brewStyleSweet'] == 1) && ($row_style_name['brewStyleType'] == 2)) $brewMead2 = sterilize($_POST['brewMead2-cider']); // Cider Sweetness
			if ((isset($_POST['brewMead2-mead'])) && ($row_style_name['brewStyleSweet'] == 1) && ($row_style_name['brewStyleType'] == 3)) $brewMead2 = sterilize($_POST['brewMead2-mead']); // Mead Sweetness	
			if ((isset($_POST['brewMead3'])) && ($row_style_name['brewStyleStrength'] == 1)) $brewMead3 = sterilize($_POST['brewMead3']); // Strength

		}

		/*
		// DEBUG
		echo "ID: ".$styleID."<br>";
		echo "Carb: ".$brewMead1."<br>";
		echo "Sweet: ".$brewMead2."<br>";
		echo "Strength: ".$brewMead3;
		exit();
		*/

	}

	if ($action == "add") {

		if ($row_user['userLevel'] <= 1) {

			$db_conn->where("uid", $_POST['brewBrewerID']);
			$row_brewer = $db_conn->getOne($brewer_db_table);

			$brewBrewerID = $row_brewer['uid'];
			$brewBrewerLastName = $row_brewer['brewerLastName'];
			$brewBrewerFirstName = $row_brewer['brewerFirstName'];

		}

		else {

			$brewBrewerID = sterilize($_POST['brewBrewerID']);
			$brewBrewerLastName = sterilize($_POST['brewBrewerLastName']);
			$brewBrewerFirstName = sterilize($_POST['brewBrewerFirstName']);

		}

		$files = is_dir(USER_DOCS) ? array_slice(scandir(USER_DOCS), 2) : array();
		$judging_number_looper = TRUE;

		while($judging_number_looper) {

			$generated_judging_number = generate_judging_num(1,$styleTrim);
			$scoresheet_file_name_judging = strtolower($generated_judging_number).".pdf";

			if (!in_array($scoresheet_file_name_judging,$files))  {
				$brewJudgingNumber = strtolower($generated_judging_number);
				$judging_number_looper = FALSE;
			}

			else {
				$judging_number_looper = TRUE;
			}

		}

		$update_table = $prefix."brewing";
		$data = array(
			'brewName' => blank_to_null($brewName),
			'brewStyle' => blank_to_null($styleName),
			'brewCategory' => blank_to_null($styleTrim),
			'brewCategorySort' => blank_to_null($styleFix),
			'brewSubCategory' => blank_to_null($style[1]),
			'brewInfo' => blank_to_null($brewInfo),
			'brewMead1' => blank_to_null($brewMead1),
			'brewMead2' => blank_to_null($brewMead2),
			'brewMead3' => blank_to_null($brewMead3),
			'brewComments' => blank_to_null($brewComments),
			'brewBrewerID' => blank_to_null($brewBrewerID),
			'brewBrewerFirstName' => blank_to_null($brewBrewerFirstName),
			'brewBrewerLastName' => blank_to_null($brewBrewerLastName),
			'brewPaid' => blank_to_null($brewPaid),
			'brewInfoOptional' => blank_to_null($brewInfoOptional),
			'brewAdminNotes' => blank_to_null($brewAdminNotes),
			'brewStaffNotes' => blank_to_null($brewStaffNotes),
			'brewPossAllergens' => blank_to_null($brewPossAllergens),
			'brewReceived' => blank_to_null($brewReceived),
			'brewCoBrewer' => blank_to_null($brewCoBrewer),
			'brewJudgingNumber' => blank_to_null($brewJudgingNumber),
			'brewUpdated' => date('Y-m-d H:i:s', time()),
			'brewConfirmed' => blank_to_null(sterilize($_POST['brewConfirmed'])),
			'brewBoxNum' => blank_to_null($brewBoxNum),
			'brewABV' => blank_to_null($brewABV),
			'brewBottlesPromised' => blank_to_null($brewBottlesPromised),
			'brewJuiceSource' => blank_to_null($brewJuiceSource),
			'brewSweetnessLevel' => blank_to_null($brewSweetnessLevel),
			'brewPouring' => blank_to_null($brewPouring),
			'brewStyleType' => blank_to_null($row_style_name['brewStyleType']),
			'brewPackaging' => blank_to_null(sterilize($brewPackaging))
		);

		$result = $db_conn->insert ($update_table, $data);

		// If inserted, use the table_limit function to check
		// if there's an entry limit imposed on the table.
		if ($result) {
			if ($row_table_planning['jPrefsTablePlanning'] == 1) table_limit($row_style_name['id'],1);
			// If the entry's style is already at a table, put the entry there too.
			// insert() returns the new id; fall back to checking every entry.
			judging_flights_sync((is_bool($result)) ? NULL : $result);
		}

		else {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		if ($id == "default") {

			$db_conn->where("brewBrewerID", $brewBrewerID);
			$db_conn->orderBy("id", "DESC");
			$row_brew_id = $db_conn->getOne($brewing_db_table, "id");
			$id = $row_brew_id['id'];

		}

		if ($section == "admin") {

			if ($_POST['brewStyle'] == "0-A") $insertGoTo = $base_url."index.php?section=admin&go=entries&action=edit&filter=".$brewBrewerID."&id=".$id."&view=0-A&msg=4";
			else {
				if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=admin&go=entries&action=add&filter=admin&msg=1";
				else $insertGoTo = $base_url."index.php?section=admin&go=entries&msg=1";
			}

		}

		elseif (($section != "admin") && ($_POST['brewStyle'] == "0-A")) {
			$insertGoTo = $base_url."index.php?section=brew&action=edit&id=".$id."&view=0-A&msg=4";
		}

		else {
			if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=brew&go=entries&action=add&msg=1";
			else $insertGoTo = $base_url."index.php?section=list&msg=1";
		}

		// Check if entry requires special ingredients or a classic style
		if (check_special_ingredients($styleBreak,$_SESSION['prefsStyleSet'])) {

			if (empty($brewInfo)) {

				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if (empty($brewInfo)) $insertGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					// The style-requirement checks below this one can each
					// overwrite $insertGoTo again on their own success branch,
					// silently discarding return-to-add every time - re-check
					// it here so it isn't lost whenever the submitted style
					// happens to need special-ingredient/carb/sweetness/
					// strength info.
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=admin&go=entries&action=add&filter=admin&msg=1";
					else $insertGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
				}
			}

			else {
				if (empty($brewInfo)) $insertGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=brew&go=entries&action=add&msg=1";
					else $insertGoTo = $base_url."index.php?section=list&msg=2";
				}
			}

		 }

		// $brewMead1 - Check if entry style requires carbonation
		if (check_carb($styleBreak,$_SESSION['prefsStyleSet'])) {

			if (empty($brewMead1)) {

				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if ((empty($brewMead1)) || (empty($brewMead2))) $insertGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					// The style-requirement checks below this one can each
					// overwrite $insertGoTo again on their own success branch,
					// silently discarding return-to-add every time - re-check
					// it here so it isn't lost whenever the submitted style
					// happens to need special-ingredient/carb/sweetness/
					// strength info.
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=admin&go=entries&action=add&filter=admin&msg=1";
					else $insertGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
				}
			}

			else {
				if (empty($brewMead1)) $insertGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=brew&go=entries&action=add&msg=1";
					else $insertGoTo = $base_url."index.php?section=list&msg=2";
				}
			}

		 }

		 // $brewMead2 - Check if entry style requires sweetness
		 if (check_sweetness($styleBreak,$_SESSION['prefsStyleSet'])) {

			if (empty($brewMead2)) {

				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if (empty($brewMead2)) $insertGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					// The style-requirement checks below this one can each
					// overwrite $insertGoTo again on their own success branch,
					// silently discarding return-to-add every time - re-check
					// it here so it isn't lost whenever the submitted style
					// happens to need special-ingredient/carb/sweetness/
					// strength info.
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=admin&go=entries&action=add&filter=admin&msg=1";
					else $insertGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
				}
			}

			else {
				if (empty($brewMead2)) $insertGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=brew&go=entries&action=add&msg=1";
					else $insertGoTo = $base_url."index.php?section=list&msg=2";
				}
			}

		 }

		// $brewMead3 - Check if entry style requires strength
		if (check_mead_strength($styleBreak,$_SESSION['prefsStyleSet'])) {

			if (empty($brewMead3)) {

				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if (empty($brewMead3)) $insertGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					// The style-requirement checks below this one can each
					// overwrite $insertGoTo again on their own success branch,
					// silently discarding return-to-add every time - re-check
					// it here so it isn't lost whenever the submitted style
					// happens to need special-ingredient/carb/sweetness/
					// strength info.
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=admin&go=entries&action=add&filter=admin&msg=1";
					else $insertGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
				}
			}

			else {
				if (empty($brewMead3)) $insertGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=brew&go=entries&action=add&msg=1";
					else $insertGoTo = $base_url."index.php?section=list&msg=2";
				}
			}
		}

		if ((check_carb($styleBreak,$_SESSION['prefsStyleSet'])) && (check_sweetness($styleBreak,$_SESSION['prefsStyleSet'])) && (check_mead_strength($styleBreak,$_SESSION['prefsStyleSet']))) {

			if ((empty($brewMead1)) || (empty($brewMead2)) || (empty($brewMead3))) {
				
				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if ((empty($brewMead1)) || (empty($brewMead2)) || (empty($brewMead3)))  $insertGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					// The style-requirement checks below this one can each
					// overwrite $insertGoTo again on their own success branch,
					// silently discarding return-to-add every time - re-check
					// it here so it isn't lost whenever the submitted style
					// happens to need special-ingredient/carb/sweetness/
					// strength info.
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=admin&go=entries&action=add&filter=admin&msg=1";
					else $insertGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
				}
			}

			else {
				if ((empty($brewMead1)) || (empty($brewMead2)) || (empty($brewMead3))) $insertGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else {
					if ((isset($_POST['return-to-add'])) && ($_POST['return-to-add'] == 1)) $insertGoTo = $base_url."index.php?section=brew&go=entries&action=add&msg=1";
					else $insertGoTo = $base_url."index.php?section=list&msg=2";
				}
			}

		 }

		if ($errors) {
			if ($section == "admin") $insertGoTo = $base_url."index.php?section=admin&msg=3";
			else $insertGoTo = $base_url."index.php?section=list&msg=3";
		}
		$insertGoTo = prep_redirect_link($insertGoTo);
		$redirect_go_to = sprintf("Location: %s", $insertGoTo);

		/*
		// DEBUG
		echo $styleTrim."<br>";
		echo $brewJudgingNumber."<br>";
		echo $_POST['brewStyle']."<br>";
		echo $insertSQL."<br>";
		echo $insertGoTo;
		exit;
		*/

	} // end if ($action == "add")

	if ($action == "edit") {

		// Before processing the edit, determine the style of the entry
		// as stored in the DB
		$db_conn->where("id", $id);
		$row_current_style = $db_conn->getOne($prefix."brewing", "brewCategorySort, brewSubCategory, brewMead1, brewMead2, brewMead3");

		// Determine if the style chosen is a cider - if so, run a different query
		if ($_SESSION['prefsStyleSet'] == "BJCP2025") {
			$first_character = mb_substr($row_current_style['brewCategorySort'], 0, 1);
			if ($first_character == "C") $style_version = "BJCP2025";
			else $style_version = "BJCP2021";
		}

		elseif ($_SESSION['prefsStyleSet'] == "BJCP2026") {
			$first_character = mb_substr($row_current_style['brewCategorySort'], 0, 1);
			if ($first_character == "M") $style_version = "BJCP2026";
			elseif ($first_character == "C") $style_version = "BJCP2025";
			else $style_version = "BJCP2021";
		}

		else $style_version = $_SESSION['prefsStyleSet'];

		// AABC2025 ships only its 16 cider styles; beer/mead styles for that set remain under
		// brewStyleVersion='AABC2022' - the plain (version OR custom) predicate below would match
		// zero rows for those, same fix pattern already used correctly in
		// includes/db/styles_special.db.php.
		if ($_SESSION['prefsStyleSet'] == "AABC2025") $db_conn->where("((brewStyleVersion='AABC2025' AND brewStyleType='2') OR (brewStyleVersion='AABC2022' AND brewStyleType !='2') OR brewStyleOwn='custom') AND brewStyleGroup = ? AND brewStyleNum = ?", array($row_current_style['brewCategorySort'], $row_current_style['brewSubCategory']));
		else $db_conn->where("(brewStyleVersion = ? OR brewStyleOwn = ?) AND brewStyleGroup = ? AND brewStyleNum = ?", array($style_version, "custom", $row_current_style['brewCategorySort'], $row_current_style['brewSubCategory']));
		$row_current_style_id = $db_conn->getOne($prefix."styles", "id");

		if ($row_user['userLevel'] <= 1) {

			$db_conn->where("uid", sterilize($_POST['brewBrewerID']));
			$row_brewer = $db_conn->getOne($brewer_db_table);
			
			$brewBrewerID = $row_brewer['uid'];
			$brewBrewerLastName = $row_brewer['brewerLastName'];
			$brewBrewerFirstName = $row_brewer['brewerFirstName'];

		}

		else {

			$brewBrewerID = sterilize($_POST['brewBrewerID']);
			$brewBrewerLastName = sterilize($_POST['brewBrewerLastName']);
			$brewBrewerFirstName = sterilize($_POST['brewBrewerFirstName']);

		}

		$brewJudgingNumber = strtolower($_POST['brewJudgingNumber']);

		$update_table = $prefix."brewing";
		$data = array(
			'brewName' => $brewName,
			'brewStyle' => $styleName,
			'brewCategory' => $styleTrim,
			'brewCategorySort' => $styleFix,
			'brewSubCategory' => $style[1],
			'brewInfo' => $brewInfo,
			'brewMead1' => $brewMead1,
			'brewMead2' => $brewMead2,
			'brewMead3' => $brewMead3,
			'brewComments' => $brewComments,
			'brewBrewerID' => $brewBrewerID,
			'brewBrewerFirstName' => $brewBrewerFirstName,
			'brewBrewerLastName' => $brewBrewerLastName,
			'brewPaid' => $brewPaid,
			'brewInfoOptional' => $brewInfoOptional,
			'brewAdminNotes' => $brewAdminNotes,
			'brewStaffNotes' => $brewStaffNotes,
			'brewPossAllergens' => $brewPossAllergens,
			'brewReceived' => $brewReceived,
			'brewCoBrewer' => $brewCoBrewer,
			'brewJudgingNumber' => $brewJudgingNumber,
			'brewUpdated' => date('Y-m-d H:i:s', time()),
			'brewConfirmed' => sterilize($_POST['brewConfirmed']),
			'brewBoxNum' => $brewBoxNum,
			'brewABV' => blank_to_null($brewABV),
			'brewBottlesPromised' => blank_to_null($brewBottlesPromised),
			'brewJuiceSource' => blank_to_null($brewJuiceSource),
			'brewSweetnessLevel' => blank_to_null($brewSweetnessLevel),
			'brewPouring' => blank_to_null($brewPouring),
			'brewStyleType' => blank_to_null($row_style_name['brewStyleType']),
			'brewPackaging' => blank_to_null(sterilize($brewPackaging))
		);
		
		$db_conn->where ('id', $id);
		$result = $db_conn->update ($update_table, $data);
		
		// When updated, use the table_limit function to check
		// if there's an entry limit imposed on the table for the
		// previous style and the current style. If so, adjust
		// each accordingly.
		if ($result) {
			if ($row_table_planning['jPrefsTablePlanning'] == 1) {
				table_limit($row_current_style_id['id'],1);
				table_limit($row_style_name['id'],1);
			}

			/**
			 * GitHub issue #1751: editing an entry's category here never touched
			 * judging_flights, judging_scores, or evaluation - so an entry already flighted
			 * to a table under its OLD category kept pointing at that table forever after
			 * being recategorized, with nothing to indicate the mismatch. It could go
			 * invisible on every pullsheet: no longer matched by its old table (which
			 * filters by CURRENT category) and never moved to its new (correct) table.
			 * flight_entry_info() - the one place an admin might have noticed via "Define
			 * Flights" - looked up by entry id alone with no table filter, so it showed the
			 * entry as already flighted using the stale row instead of flagging it as
			 * missing from the new table (see the companion fix in lib/admin.lib.php).
			 * Mirrors the style-added/removed handling already in
			 * process_judging_tables.inc.php's "edit" action, just keyed by one entry's
			 * old/new category instead of a table's whole style list.
			 */
			if (($row_current_style['brewCategorySort'] != $styleFix) || ($row_current_style['brewSubCategory'] != $style[1])) {

				$rows_all_tables_pb = $db_conn->get($prefix."judging_tables", null, "id,tableStyles");

				$find_table_for_style_pb = function($style_id_lookup, $bare_subcategory) use ($rows_all_tables_pb) {
					foreach ($rows_all_tables_pb as $row_table_pb) {
						$table_styles_pb = array_filter(explode(",", (string) $row_table_pb['tableStyles']), function($v) { return $v !== ""; });
						$needle_pb = ($_SESSION['style_set_no_numbering']) ? $bare_subcategory : $style_id_lookup;
						if (in_array((string) $needle_pb, $table_styles_pb, true)) return $row_table_pb['id'];
					}
					return null;
				};

				$old_table_id_pb = $find_table_for_style_pb($row_current_style_id['id'] ?? null, $row_current_style['brewSubCategory']);
				$new_table_id_pb = $find_table_for_style_pb($row_style_name['id'] ?? null, $style[1]);

				if (($old_table_id_pb) && ($old_table_id_pb != $new_table_id_pb)) {

					$db_conn->where('eid', $id);
					$db_conn->where('scoreTable', $old_table_id_pb);
					$db_conn->delete($prefix."judging_scores");

					$db_conn->where('flightEntryID', $id);
					$db_conn->where('flightTable', $old_table_id_pb);
					$db_conn->delete($prefix."judging_flights");

				}

				if (($new_table_id_pb) && ($old_table_id_pb != $new_table_id_pb) && (($row_table_planning['jPrefsTablePlanning'] == 1) || ($brewReceived == 1))) {

					$db_conn->where('eid', $id);
					$db_conn->update($prefix."judging_scores", array('scoreTable' => $new_table_id_pb));

					$db_conn->where('eid', $id);
					$db_conn->update($prefix."evaluation", array('evalTable' => $new_table_id_pb));

					$db_conn->where('flightEntryID', $id);
					$row_existing_flight_pb = $db_conn->getOne($prefix."judging_flights", "id");

					if ($row_existing_flight_pb) {
						$db_conn->where('id', $row_existing_flight_pb['id']);
						$db_conn->update($prefix."judging_flights", array('flightTable' => $new_table_id_pb));
					}

					else {

						$db_conn->where('flightTable', $new_table_id_pb);
						$db_conn->orderBy('flightNumber', 'DESC');
						$row_last_flight_pb = $db_conn->getOne($prefix."judging_flights", "flightNumber,flightRound");
						$next_flight_number_pb = (!empty($row_last_flight_pb['flightNumber'])) ? ((int) $row_last_flight_pb['flightNumber'] + 1) : 1;

						// Inherit the round already in use for the new table (its most recent
						// flight), falling back to round 1 if it has none yet - same
						// reasoning as the fix to process_judging_flights.inc.php's "edit"
						// action for this same issue.
						$new_flight_round_pb = (!empty($row_last_flight_pb['flightRound'])) ? $row_last_flight_pb['flightRound'] : 1;

						$db_conn->insert($prefix."judging_flights", array(
							'flightTable' => $new_table_id_pb,
							'flightNumber' => $next_flight_number_pb,
							'flightEntryID' => $id,
							'flightRound' => $new_flight_round_pb
						));

					}

				}

			}

			// Catches an entry just marked as received whose style is already at a table
			judging_flights_sync($id);

		}

		else {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		// Build updade url
		if ((check_special_ingredients($styleBreak,$_SESSION['prefsStyleSet'])) && ($_POST['brewInfo'] == "")) $updateGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&msg=4";
		elseif ($section == "admin") $updateGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
		else $updateGoTo = $base_url."index.php?section=list&msg=2";

		if ($_POST['brewStyle'] == "0-A") {

			$update_table = $prefix."brewing";
			$data = array('brewConfirmed' => '0');
			$db_conn->where ('id', $id);
			$result = $db_conn->update ($update_table, $data);
			if (!$result) {
				$error_output[] = $db_conn->getLastError();
				$errors = TRUE;
			}

			$updateGoTo = $base_url."index.php?section=brew&action=edit&id=".$id."&filter=".$brewBrewerID."&view=0-A&msg=4";

		}

		// Check if entry requires special ingredients or a classic style, if so, override the $updateGoTo variable with another and redirect
		if (check_special_ingredients($styleBreak,$_SESSION['prefsStyleSet'])) {

			if (empty($brewInfo)) {
				
				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if (empty($brewInfo)) $updateGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else $updateGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
			}

			else {
				if (empty($brewInfo)) $updateGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else $updateGoTo = $base_url."index.php?section=list&msg=2";
			}

		 }

		 // Check if mead/cider entry has carbonation and sweetness, if so, override the $updateGoTo variable with another and redirect.
		 // Admin-only grandfather: a field that was ALREADY empty before this edit (e.g. an
		 // entry submitted before BJCP2026 made mead Sweetness required) doesn't newly block
		 // an admin's save or flip brewConfirmed - only an admin actively clearing a
		 // previously-filled value still trips this. A brewer editing their own entry always
		 // gets the full check (client-side entry.js also keeps it required=true on that
		 // form, so this path is effectively unreachable for a brewer anyway, but the server
		 // enforces it independently rather than trusting the client).
		 if (check_carb($styleBreak,$_SESSION['prefsStyleSet'])) {

			$brewMead1_grandfathered = (($section == "admin") && (empty($brewMead1)) && (empty($row_current_style['brewMead1'])));

			if ((empty($brewMead1)) && (!$brewMead1_grandfathered)) {

				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if ((empty($brewMead1)) && (!$brewMead1_grandfathered)) $updateGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else $updateGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
			}

			else {
				if (empty($brewMead1)) $updateGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else $updateGoTo = $base_url."index.php?section=list&msg=2";
			}

		 }

		 if (check_sweetness($styleBreak,$_SESSION['prefsStyleSet'])) {

			$brewMead2_grandfathered = (($section == "admin") && (empty($brewMead2)) && (empty($row_current_style['brewMead2'])));

			if ((empty($brewMead2)) && (!$brewMead2_grandfathered)) {

				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if ((empty($brewMead2)) && (!$brewMead2_grandfathered)) $updateGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else $updateGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
			}

			else {
				if (empty($brewMead2)) $updateGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else $updateGoTo = $base_url."index.php?section=list&msg=2";
			}

		 }

		 if (check_mead_strength($styleBreak,$_SESSION['prefsStyleSet'])) {

			$brewMead3_grandfathered = (($section == "admin") && (empty($brewMead3)) && (empty($row_current_style['brewMead3'])));

			if ((empty($brewMead3)) && (!$brewMead3_grandfathered))  {

				$update_table = $prefix."brewing";
				$data = array('brewConfirmed' => '0');
				$db_conn->where ('id', $id);
				$result = $db_conn->update ($update_table, $data);
				if (!$result) {
					$error_output[] = $db_conn->getLastError();
					$errors = TRUE;
				}

			}

			if ($section == "admin") {
				if ((empty($brewMead3)) && (!$brewMead3_grandfathered)) $updateGoTo = $base_url."index.php?section=brew&go=entries&filter=$brewBrewerID&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else $updateGoTo = $base_url."index.php?section=admin&go=entries&msg=2";
			}

			else {
				if (empty($brewMead3)) $updateGoTo = $base_url."index.php?section=brew&action=edit&id=$id&view=$styleReturn&msg=1-".$styleReturn;
				else $updateGoTo = $base_url."index.php?section=list&msg=2";
			}
		}

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		if ($errors) {
			if ($section == "admin") $updateGoTo = $base_url."index.php?section=admin&msg=3";
			else $updateGoTo = $base_url."index.php?section=list&msg=3";
		}
		$updateGoTo = prep_redirect_link($updateGoTo);
		$redirect_go_to = sprintf("Location: %s", $updateGoTo);

		/*
		// DEBUG
		echo $updateGoTo."<br>";
		echo $style[0]."<br>";
		echo $styleTrim."<br>";
		echo $style[1]."<br>";
		echo $styleBreak."<br>";
		if (check_mead_strength($styleBreak,$_SESSION['prefsStyleSet'])) echo "YES strength<br>"; else echo "No strength<br>";
		if (check_carb($styleBreak,$_SESSION['prefsStyleSet'])) echo "YES carb<br>"; else echo "No carb<br>";
		if (check_sweetness($styleBreak,$_SESSION['prefsStyleSet'])) echo "YES sweetness<br>"; else echo "No sweeness<br>";
		if (check_special_ingredients($styleBreak,$_SESSION['prefsStyleSet']))  echo "YES special<br>"; else echo "No special<br>";
		if (!empty($brewMead1)) echo $brewMead1."<br>";
		if (!empty($brewMead2)) echo $brewMead2."<br>";
		if (!empty($brewMead3)) echo $brewMead3."<br>";
		echo $brewInfo."<br>";
		if (isset($updateSQL)) echo $updateSQL."<br>";
		if (isset($updateSQL1)) echo "Special: ".$updateSQL1."<br>";
		if (isset($updateSQL2)) echo "Carb: ".$updateSQL2."<br>";
		if (isset($updateSQL3)) echo "Sweetness: ".$updateSQL3."<br>";
		if (isset($updateSQL4)) echo "Strength: ".$updateSQL4."<br>";
		exit();
		*/

	} // end if ($action == "edit")

	if ($action == "update") {

		foreach($_POST['id'] as $id) {

			$brewBoxNum = "";
			$brewAdminNotes = "";
			$brewStaffNotes = "";
			$brewPaid = 0;
			$brewReceived = 0;
			$brewJudgingNumber = str_replace("^","-",$_POST['brewJudgingNumber'.$id]);

			if (isset($_POST['brewBoxNum'.$id])) {
				$brewBoxNum = $purifier->purify(sterilize($_POST['brewBoxNum'.$id]));
			}

			if (isset($_POST['brewAdminNotes'.$id])) {
				$brewAdminNotes = $purifier->purify(sterilize($_POST['brewAdminNotes'.$id]));
			}

			if (isset($_POST['brewStaffNotes'.$id])) {
				$brewStaffNotes = $purifier->purify(sterilize($_POST['brewStaffNotes'.$id]));
			}

			if ((isset($_POST['brewPaid'.$id])) && ($_POST['brewPaid'.$id] == 1)) $brewPaid = 1;
			if ((isset($_POST['brewReceived'.$id])) && ($_POST['brewReceived'.$id] == 1)) $brewReceived = 1;

			$update_table = $prefix."brewing";
			$data = array(
				'brewPaid' => $brewPaid,
				'brewReceived' => $brewReceived,
				'brewBoxNum' => $brewBoxNum,
				'brewJudgingNumber' => strtolower($brewJudgingNumber),
				'brewAdminNotes' => $brewAdminNotes,
				'brewStaffNotes' => $brewStaffNotes
			);			
			$db_conn->where ('id', $id);
			$result = $db_conn->update ($update_table, $data);
			if (!$result) {
				$error_output[] = $db_conn->getLastError();
				$errors = TRUE;
			}

		}

		// Entries just marked as received join the table that has their style
		judging_flights_sync();

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		if ($errors) $redirect = $base_url."index.php?section=admin&go=entries&msg=3";
		else $redirect = $base_url."index.php?section=admin&go=entries&msg=9";
		$redirect = prep_redirect_link($redirect);
		$redirect_go_to = sprintf("Location: %s", $redirect);

	} // end if ($action == "update")

	// Carries the current category/brewer/paid-status filter through the redirect below, back to
	// the same filtered view - otherwise an admin scoping "mark shown as paid" to one category
	// gets bounced to the unfiltered list and has to re-apply the filter before the next bulk
	// action (e.g. marking that same category as received right after).
	$bulk_action_redirect_qs = "";
	if ($filter != "default") $bulk_action_redirect_qs .= "&filter=".urlencode($filter);
	if ($bid != "default") $bulk_action_redirect_qs .= "&bid=".urlencode($bid);
	if ($view != "default") $bulk_action_redirect_qs .= "&view=".urlencode($view);

	if ($action == "paid") {

		$update_table = $prefix."brewing";
		$data = array('brewPaid' => '1');
		// Scope to whatever category/brewer/paid-status filter was showing on the entries list -
		// matches includes/db/entries.db.php's identical $filter/$bid/$view predicate, so "mark
		// shown as X" affects exactly what the admin was looking at. No filter applied (all
		// "default") leaves this a no-op, preserving the original "mark ALL" behavior.
		if ($filter != "default") $db_conn->where('brewCategorySort', $filter);
		if ($bid != "default") $db_conn->where('brewBrewerID', $bid);
		if ($view == "paid") $db_conn->where('brewPaid', '1');
		elseif ($view == "unpaid") $db_conn->where("(brewPaid = '' OR brewPaid = '0' OR brewPaid IS NULL)", array());
		$result = $db_conn->update ($update_table, $data);
		if (!$result) {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		if ($errors) $redirect = $base_url."index.php?section=admin&go=entries&msg=3".$bulk_action_redirect_qs;
		else $redirect = $base_url."index.php?section=admin&go=entries&msg=20".$bulk_action_redirect_qs;
		$redirect = prep_redirect_link($redirect);
		$redirect_go_to = sprintf("Location: %s", $redirect);

	}

	if ($action == "unpaid") {

		$update_table = $prefix."brewing";
		$data = array('brewPaid' => '0');
		if ($filter != "default") $db_conn->where('brewCategorySort', $filter);
		if ($bid != "default") $db_conn->where('brewBrewerID', $bid);
		if ($view == "paid") $db_conn->where('brewPaid', '1');
		elseif ($view == "unpaid") $db_conn->where("(brewPaid = '' OR brewPaid = '0' OR brewPaid IS NULL)", array());
		$result = $db_conn->update ($update_table, $data);
		if (!$result) {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		if ($errors) $redirect = $base_url."index.php?section=admin&go=entries&msg=3".$bulk_action_redirect_qs;
		else $redirect = $base_url."index.php?section=admin&go=entries&msg=34".$bulk_action_redirect_qs;
		$redirect = prep_redirect_link($redirect);
		$redirect_go_to = sprintf("Location: %s", $redirect);

	}

	if ($action == "received") {

		$update_table = $prefix."brewing";
		$data = array('brewReceived' => '1');
		if ($filter != "default") $db_conn->where('brewCategorySort', $filter);
		if ($bid != "default") $db_conn->where('brewBrewerID', $bid);
		if ($view == "paid") $db_conn->where('brewPaid', '1');
		elseif ($view == "unpaid") $db_conn->where("(brewPaid = '' OR brewPaid = '0' OR brewPaid IS NULL)", array());
		$result = $db_conn->update ($update_table, $data);
		if (!$result) {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		if ($errors) $redirect = $base_url."index.php?section=admin&go=entries&msg=3".$bulk_action_redirect_qs;
		else $redirect = $base_url."index.php?section=admin&go=entries&msg=21".$bulk_action_redirect_qs;

		// Entries just marked as received join the table that has their style
		judging_flights_sync();
		$redirect = prep_redirect_link($redirect);
		$redirect_go_to = sprintf("Location: %s", $redirect);

	}

	if ($action == "not-received") {

		$update_table = $prefix."brewing";
		$data = array('brewReceived' => '0');
		if ($filter != "default") $db_conn->where('brewCategorySort', $filter);
		if ($bid != "default") $db_conn->where('brewBrewerID', $bid);
		if ($view == "paid") $db_conn->where('brewPaid', '1');
		elseif ($view == "unpaid") $db_conn->where("(brewPaid = '' OR brewPaid = '0' OR brewPaid IS NULL)", array());
		$result = $db_conn->update ($update_table, $data);
		if (!$result) {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		if ($errors) $redirect = $base_url."index.php?section=admin&go=entries&msg=3".$bulk_action_redirect_qs;
		else $redirect = $base_url."index.php?section=admin&go=entries&msg=35".$bulk_action_redirect_qs;
		$redirect = prep_redirect_link($redirect);
		$redirect_go_to = sprintf("Location: %s", $redirect);

	}

	if ($action == "confirmed") {

		$update_table = $prefix."brewing";
		$data = array('brewConfirmed' => '1');
		if ($filter != "default") $db_conn->where('brewCategorySort', $filter);
		if ($bid != "default") $db_conn->where('brewBrewerID', $bid);
		if ($view == "paid") $db_conn->where('brewPaid', '1');
		elseif ($view == "unpaid") $db_conn->where("(brewPaid = '' OR brewPaid = '0' OR brewPaid IS NULL)", array());
		$result = $db_conn->update ($update_table, $data);
		if (!$result) {
			$error_output[] = $db_conn->getLastError();
			$errors = TRUE;
		}

		if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

		if ($errors) $redirect = $base_url."index.php?section=admin&go=entries&msg=3".$bulk_action_redirect_qs;
		else $redirect = $base_url."index.php?section=admin&go=entries&msg=22".$bulk_action_redirect_qs;
		$redirect = prep_redirect_link($redirect);
		$redirect_go_to = sprintf("Location: %s", $redirect);

	}

} else {

	$redirect = $base_url."index.php?msg=98";
	$redirect = prep_redirect_link($redirect);
	$redirect_go_to = sprintf("Location: %s", $redirect);

}
?>