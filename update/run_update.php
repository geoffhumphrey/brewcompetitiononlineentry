<?php
/*
if (HOSTED) $styles_db_table = "bcoem_shared_styles";
else
*/
$styles_db_table = $prefix."styles";

$query_pv = sprintf("SELECT version FROM %s WHERE id='1'",$prefix."bcoem_sys");
$row_pv = $db_conn->rawQueryOne($query_pv);

unset($_SESSION['update_previous_version']);
unset($_SESSION['update_version']);
$_SESSION['update_previous_version'] = $row_pv['version'];
$_SESSION['update_version'] = $current_version;

if (!check_update("update_summary", $prefix."bcoem_sys")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `update_summary` MEDIUMTEXT CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;",$prefix."bcoem_sys");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() !== 0) {
		echo "There was an error. The update_summary column in the ".$prefix."bcoem_sys table could not be added. Please add it manually as MEDIUMTEXT.";
		exit();
	}

}

// Clear the version_date and data_check to not throw error.
$update_table = $prefix."bcoem_sys";
$data = array(
	'version_date' => NULL,
	'data_check' => date('Y-m-d H:i:s', time()),
	'update_summary' => NULL
);
$db_conn->where ('id', 1);
$db_conn->update ($update_table, $data);

$versions = array(
	"1.3.0.4" => 0,
	"1.3.1.0" => 0,
	"1.3.2.0" => 0,
	"2.0.0.0" => 0,
	"2.0.1.0" => 0,
	"2.1.1.0" => 0,
	"2.1.2.0" => 0,
	"2.1.3.0" => 0,
	"2.1.4.0" => 0,
	"2.1.5.0" => 1,
	"2.1.6.0" => 2,
	"2.1.7.0" => 3,
	"2.1.8.0" => 4,
	"2.1.9.0" => 5,
	"2.1.10.0" => 6,
	"2.1.11.0" => 7,
	"2.1.12.0" => 8,
	"2.1.13.0" => 9,
	"2.1.14.0" => 10,
	"2.1.15.0" => 11,
	"2.1.16.0" => 12,
	"2.1.17.0" => 13,
	"2.1.18.0" => 14,
	"2.1.19.0" => 15,
	"2.2.0.0" => 16,
	"2.3.0.0" => 17,
	"2.3.1.0" => 18,
	"2.3.2.0" => 19,
	"2.4.0.0" => 20,
	"2.5.0.0" => 21,
	"2.6.0.0" => 22,
	"2.6.1.0" => 23,
	"2.6.2.0" => 24,
	"2.7.0.0" => 25,
	"2.7.1.0" => 26,
	"2.7.2.0" => 27,
	"2.8.0.0" => 28,
	"2.8.1.0" => 29,
	"2.8.2.0" => 30,
	"3.0.0.0" => 31,
	"3.0.1.0" => 32,
	"3.0.2.0" => 33,
	"3.0.3.0" => 34,
	"3.0.4.0" => 35,
	"3.1.0.0" => 36,
	"3.2.0.0" => 37,
	"3.2.1.0" => 38,
	"3.3.0.0" => 39
);

$pre_update_version_index = $versions[$row_pv['version']];
$post_update_version_index = $versions[$current_version];

$setup_running = FALSE;
if (!isset($update_running)) $update_running = FALSE;
if (isset($output)) $setup_running = TRUE;
else $output = "";

// Only flush for live progress display on the dedicated setup/update admin
// page (identified by $output already being set by the caller before this
// file was included). site/bootstrap.php also includes this file inline on
// ordinary page loads whenever a version bump makes $force_update true, and
// flushing there commits the response headers before common.db.php gets a
// chance to call session_start(), breaking the session for that request.
if ($setup_running) flush();

if ($update_running) $setup_running = FALSE;

if (!isset($output_run_update)) $output_run_update = "";

$error_count = 0;

require_once (LANG.'language.lang.php');
require_once (CLASSES.'phpass/PasswordHash.php');

/**
 * ---------------------------------------------- 2.3.2 ----------------------------------------------
 * SYSTEM is a reserved word in MySQL 8.
 * Check to see if 'system' DB table is present.
 * If so, change its name to 'bcoem_system'.
 * This is at the top due to cascading changes below.
 * ---------------------------------------------------------------------------------------------------
 */

$system_db_table = $prefix."bcoem_sys";

if (check_setup($prefix."system",$database)) {

	$sql = sprintf("RENAME TABLE %s TO %s",$prefix."system",$prefix."bcoem_sys");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $output_run_update .= "<li>System table named changed successfully.</li>";
	else {
		$output_run_update .= "<li class=\"text-danger\">System table named change failed.</li>";
		$system_db_table = $prefix."system";
		$error_count++;
	}

}

/**
 * Get actual preferences from DB. Don't rely on
 * session vars since unexpected results may occur.
 */

$query_current_prefs = sprintf("SELECT * FROM %s WHERE id='1'",$prefix."preferences");
$row_current_prefs = $db_conn->rawQueryOne($query_current_prefs);

/**
 * ---------------------------------------------- 2.1.5 ----------------------------------------------
 * Make sure all items are present from last "official" update
 * ---------------------------------------------------------------------------------------------------
 */


$error_count_before_v2150 = $error_count;
$v2150_update = "";

if (!$setup_running) $v2150_update .= "<ul>";

if (!check_update("prefsLanguage", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsLanguage` VARCHAR(25) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Language preferences added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of language preferences failed.</li>";
		$error_count++;
	}

}

if (!check_update("prefsSpecific", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsSpecific` TINYINT(1) NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Hide/show Brewer's Specific field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the hide/show Brewer's Specific field failed.</strong></li>";
		$error_count++;
	}

}

if (!check_update("prefsEntryLimitPaid", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsEntryLimitPaid` INT(4) NULL DEFAULT NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Paid entry limit field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the paid entry limit field failed.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEmailRegConfirm", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsEmailRegConfirm` TINYINT(1) NULL DEFAULT NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Registration email confirmation field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the registration email confirmation field failed.</li>";
		$error_count++;
	}
}

if (!check_update("jPrefsCapJudges", $prefix."judging_preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `jPrefsCapJudges` INT(3) NULL DEFAULT NULL;", $prefix."judging_preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Cap judges field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the cap judges field failed.</li>";
		$error_count++;
	}

}

if (!check_update("jPrefsCapStewards", $prefix."judging_preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `jPrefsCapStewards` INT(3) NULL DEFAULT NULL;", $prefix."judging_preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Cap stewards field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the cap stewards field failed.</li>";
		$error_count++;
	}

}

if (!check_update("jPrefsBottleNum", $prefix."judging_preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `jPrefsBottleNum` INT(3) NULL DEFAULT NULL;",$prefix."judging_preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Number of bottles required field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the number of bottles required field failed.</li>";
		$error_count++;
	}

}

if (!check_update("contestCheckInPassword", $prefix."contest_info")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `contestCheckInPassword` VARCHAR(255) NULL CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;",$prefix."contest_info");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Mobile device check-in password field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the mobile device check-in password field failed.</li>";
		$error_count++;
	}

}

if (!check_update("brewStyleEntry", $styles_db_table)) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewStyleEntry` TEXT CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;",$styles_db_table);
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Style entry information field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the style entry information field failed.</li>";
		$error_count++;
	}

}

if (!check_update("brewStyleComEx", $styles_db_table)) {

	$sql = sprintf("ALTER TABLE  `%s` ADD `brewStyleComEx` TEXT CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;",$styles_db_table);
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2150_update .= "<li>Style commercial examples field added successfully.</li>";
	else {
		$v2150_update .= "<li class=\"text-danger\">Addition of the style commercial examples field failed.</li>";
		$error_count++;
	}

}

if (!$setup_running) $v2150_update .= "</ul>";

$this_update_version_block = $versions['2.1.5.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2150)) $output_run_update .= $v2150_update;

/**
 * ----------------------------------------------- 2.1.8 -----------------------------------------------
 * Check for setup_last_step and add
 * Also add "example" sub-styles for BJCP2015 21A (Specialty IPA) and 27A (Historical Beer)
 * -----------------------------------------------------------------------------------------------------
 */

$error_count_before_v2180 = $error_count;
$v2180_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2180_update .= "<p>";
	$v2180_update .= "<strong>Version 2.1.8.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.7.0") $v2180_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v2180_update .= "</p>";
}

// Begin version unordered list
if (!$setup_running) $v2180_update .= "<ul>";

if (!check_update("setup_last_step", $prefix."bcoem_sys")) {

	$v2180_update .= "<li>System table updates.";
	$v2180_update .= "<ul>";

	// Add setup_last_step column to system table

	$sql = sprintf("ALTER TABLE `%s` ADD `setup_last_step` INT(3) NULL DEFAULT NULL;",$prefix."bcoem_sys");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Setup last step field added successfully.</li>";
	else {
		$v2180_update .= "<li class=\"text-danger\">Addition of the setup last step field failed.</li>";
		$error_count++;
	}

	$update_table = $prefix."bcoem_sys";
	$data = array('setup_last_step' => 8);
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v2180_update .= "<li>Setup last step value updated.</li>";
	else {
		$v2180_update .= "<li>Setup last step value not updated. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

	$v2180_update .= "</ul>";
	$v2180_update .= "</li>";

}

// Queries information_schema rather than SHOW INDEX - some MySQL/MariaDB
// versions don't support preparing SHOW statements at all, and MysqliDb
// always prepares queries, so a SHOW-based check can fail outright on those servers.
$db_conn->where('table_schema', $database);
$db_conn->where('table_name', $styles_db_table);
$db_conn->where('index_name', 'PRIMARY');
$row_primary_sys = $db_conn->getOne('information_schema.statistics');

$style_primary_key = FALSE;
if ($row_primary_sys) $style_primary_key = TRUE;

if (!$style_primary_key) {

	// Make sure styles table is auto increment
	$sql = sprintf("ALTER TABLE `%s` ADD PRIMARY KEY (`id`);",$styles_db_table);
	$result = $db_conn->rawQuery($sql);

}

// Make sure styles table is auto increment
// Queries information_schema rather than SHOW FULL COLUMNS - some MySQL/MariaDB
// versions don't support preparing SHOW statements at all, and MysqliDb
// always prepares queries, so a SHOW-based check can fail outright on those servers.
$db_conn->where('table_schema', $database);
$db_conn->where('table_name', $styles_db_table);
$db_conn->where('column_name', 'id');
$row_id_column = $db_conn->getOne('information_schema.columns', 'extra');
$style_id_auto_increment = ((isset($row_id_column['extra'])) && (stripos($row_id_column['extra'], 'auto_increment') !== FALSE));

if (!$style_id_auto_increment) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `id` `id` INT(11) NOT NULL AUTO_INCREMENT;",$styles_db_table);
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Styles table set to auto increment.</li>";
	else {
		$v2180_update .= "<li class=\"text-danger\">Styles table was not set to auto increment.</li>";
		$error_count++;
	}

}

$v2180_update .= "<li>Updating styles table with current sub-style information.";
$v2180_update .= "<ul>";

$update_table = $styles_db_table;

if (!$style_id_auto_increment) {

	$data = array(
		'brewStyle' => 'Historical Beer',
		'brewStyleTags' => 'standard-strength, pale-color, top-fermented, central-europe, historical-style, wheat-beer-family, sour, spice, amber-color, north-america, historical-style, balanced, smoke, dark-color, british-isles, brown-ale-family, malty, sweet, bottom-fermented',
		'brewStyleEntry' => 'Catch-all category for other historical beers that have NOT been defined by the BJCP. The entrant must provide a description for the judges of the historical style that is NOT one of the currently defined historical style examples provided by the BJCP. Currently defined examples are: Gose, Piwo Grodziskie, Lichtenhainer, Roggenbier, Sahti, Kentucky Common, Pre-Prohibition Lager, Pre-Prohibition Porter, London Brown Ale. If a beer is entered with just a style name and no description, it is very unlikely that judges will understand how to judge it.'
	);
	$db_conn->where ('id', 184);
	$db_conn->update ($update_table,$data);

	$data = array(
		'brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%%, standard: 5.0-7.5%%, double: 7.5-9.5%%); if no strength is specified, standard will be assumed. This subcategory is a catch-all for entries that DO NOT fit into one of the defined BJCP Specialty IPA types: Black IPA, Brown IPA, White IPA, Rye IPA, Belgian IPA, or Red IPA. Entrant must describe the type of Specialty IPA and its key characteristics in comment form so judges will know what to expect. Entrants may specify specific hop varieties used, if entrants feel that judges may not recognize the varietal characteristics of newer hops. Entrants may specify a combination of defined IPA types (e.g., Black Rye IPA) without providing additional descriptions. Entrants may use this category for a different strength version of an IPA defined by its own BJCP subcategory (e.g., session-strength American or English IPA) - except where an existing BJCP subcategory already exists for that style (e.g., double [American] IPA). If the entry falls into one of the currently defined types (Black IPA, Brown IPA, White IPA, Rye IPA, Belgian IPA, Red IPA), it should be entered into that salient subcategory type.'
	);
	$db_conn->where ('id', 163);
	$db_conn->update ($update_table,$data);

}

// Add new specialty IPA and historical styles to styles table if not present
if (!check_new_style("27","A1","Gose","BJCP2015")) {
	
	$data = array('brewStyleGroup' => '27',	'brewStyleNum' => 'A1',	'brewStyle' => 'Gose', 'brewStyleCategory' => 'Historical Beer', 'brewStyleVersion' => 'BJCP2015', 'brewStyleOG' => '1.036', 'brewStyleOGMax' => '1.056', 'brewStyleFG' => '1.006', 'brewStyleFGMax' => '1.010', 'brewStyleABV' => '4.2', 'brewStyleABVMax' => '4.8', 'brewStyleIBU' => '5', 'brewStyleIBUMax' => '12', 'brewStyleSRM' => '3', 'brewStyleSRMMax' => '4', 'brewStyleType' => '1', 'brewStyleInfo' => 'A highly-carbonated, tart and fruity wheat ale with a restrained coriander and salt character and low bitterness. Very refreshing, with bright flavors and high attenuation.', 'brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/', 'brewStyleActive' => 'Y', 'brewStyleOwn' => 'bcoe', 'brewStyleReqSpec' => '0', 'brewStyleStrength' => '0', 'brewStyleCarb' => '0', 'brewStyleSweet' => '0', 'brewStyleTags' => 'standard-strength, pale-color, top-fermented, centraleurope, historical-style, wheat-beer-family, sour, spice','brewStyleComEx' => 'Anderson Valley Gose, Bayerisch Bahnhof Leipziger Gose, Dollnitzer Ritterguts Gose', 'brewStyleEntry' => NULL
	);
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Gose style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Gose style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("27","A2","Piwo Grodziskie","BJCP2015")) {

	$data =  array('brewStyleGroup' => '27','brewStyleNum' => 'A2','brewStyle' => 'Piwo Grodziskie','brewStyleCategory' => 'Historical Beer','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.028','brewStyleOGMax' => '1.032','brewStyleFG' => '1.010','brewStyleFGMax' => '1.015','brewStyleABV' => '4.5','brewStyleABVMax' => '6.0','brewStyleIBU' => '25','brewStyleIBUMax' => '40','brewStyleSRM' => '3','brewStyleSRMMax' => '6','brewStyleType' => '1','brewStyleInfo' => 'A low-gravity, highly-carbonated, light bodied ale combining an oak-smoked flavor with a clean hop bitterness. Highly sessionable.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'standard-strength, pale-color, bottom-fermented,lagered, north-america, historical-style, pilsner-family, bitter, hoppy','brewStyleComEx' => NULL,'brewStyleEntry' => NULL);
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Piwo Grodziskie style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Piwo Grodziskie style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("27","A3","Lichtenhainer","BJCP2015")) {

	$data = array('brewStyleGroup' => '27','brewStyleNum' => 'A3','brewStyle' => 'Lichtenhainer','brewStyleCategory' => 'Historical Beer','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.032','brewStyleOGMax' => '1.040','brewStyleFG' => '1.004','brewStyleFGMax' => '1.008','brewStyleABV' => '3.5','brewStyleABVMax' => '4.7','brewStyleIBU' => '5','brewStyleIBUMax' => '12','brewStyleSRM' => '3','brewStyleSRMMax' => '6','brewStyleType' => '1','brewStyleInfo' => 'A sour, smoked, lower-gravity historical German wheat beer. Complex yet refreshing character due to high attenuation and carbonation, along with low bitterness and moderate sourness. ','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'standard-strength, pale-color, top-fermented, centraleurope, historical-style, wheat-beer-family, sour, smoke','brewStyleComEx' => NULL,'brewStyleEntry' => NULL);
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Lichtenhainer style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Lichtenhainer style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("27","A4","Roggenbier","BJCP2015")) {

	$data = array('brewStyleGroup' => '27','brewStyleNum' => 'A4','brewStyle' => 'Roggenbier','brewStyleCategory' => 'Historical Beer','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.046','brewStyleOGMax' => '1.056','brewStyleFG' => '1.010','brewStyleFGMax' => '1.014','brewStyleABV' => '4.5','brewStyleABVMax' => '6.0','brewStyleIBU' => '10','brewStyleIBUMax' => '20','brewStyleSRM' => '14','brewStyleSRMMax' => '19','brewStyleType' => '1','brewStyleInfo' => 'A dunkelweizen made with rye rather than wheat, but with a greater body and light finishing hops.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'standard-strength, amber-color, top-fermenting, central-europe, historical-style, wheat-beer-family','brewStyleComEx' => 'Thurn und Taxis Roggen','brewStyleEntry' => NULL);
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Roggenbier style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Roggenbier style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("27","A5","Sahti","BJCP2015")) {

	$data = array('brewStyleGroup' => '27','brewStyleNum' => 'A5','brewStyle' => 'Sahti','brewStyleCategory' => 'Historical Beer','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.076','brewStyleOGMax' => '1.120','brewStyleFG' => '1.016','brewStyleFGMax' => '1.020','brewStyleABV' => '7.0','brewStyleABVMax' => '11.0','brewStyleIBU' => '7','brewStyleIBUMax' => '15','brewStyleSRM' => '4','brewStyleSRMMax' => '22','brewStyleType' => '1','brewStyleInfo' => 'A sweet, heavy, strong traditional Finnish beer with a rye, juniper, and juniper berry flavor and a strong banana-clove yeast character.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'high-strength, amber-color, top-fermented, centraleurope, historical-style, spice','brewStyleComEx' => NULL,'brewStyleEntry' => NULL);
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Sahti style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Sahti style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("27","A6","Kentucky Common","BJCP2015")) {

	$data = array('brewStyleGroup' => '27','brewStyleNum' => 'A6','brewStyle' => 'Kentucky Common','brewStyleCategory' => 'Historical Beer','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.044','brewStyleOGMax' => '1.055','brewStyleFG' => '1.010','brewStyleFGMax' => '1.018','brewStyleABV' => '4.0','brewStyleABVMax' => '5.5','brewStyleIBU' => '15','brewStyleIBUMax' => '30','brewStyleSRM' => '11','brewStyleSRMMax' => '20','brewStyleType' => '1','brewStyleInfo' => 'A darker-colored, light-flavored, malt-accented beer with a dry finish and interesting character malt flavors. Refreshing due to its high carbonation and mild flavors, and highly  sessionable due to being served very fresh and with restrained alcohol levels.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'standard-strength, amber-color, top-fermented, north america,historical-style, balanced','brewStyleComEx' => 'Apocalypse Brew Works Ortel\'s 1912','brewStyleEntry' => NULL);
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Kentucky Common style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Kentucky Common style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("27","A7","Pre-Prohibition Lager","BJCP2015")) {

	$data =  array('brewStyleGroup' => '27','brewStyleNum' => 'A7','brewStyle' => 'Pre-Prohibition Lager','brewStyleCategory' => 'Historical Beer','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.044','brewStyleOGMax' => '1.060','brewStyleFG' => '1.010','brewStyleFGMax' => '1.015','brewStyleABV' => '4.5','brewStyleABVMax' => '6.0','brewStyleIBU' => '25','brewStyleIBUMax' => '40','brewStyleSRM' => '3','brewStyleSRMMax' => '6','brewStyleType' => '1','brewStyleInfo' => 'A clean, refreshing, but bitter pale lager, often showcasing a grainy-sweet corn flavor. All malt or rice-based versions have a crisper, more neutral character. The higher bitterness level is the largest differentiator between this style and most modern mass-market pale lagers, but the more robust flavor profile also sets it apart.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'standard-strength, pale-color, bottom-fermented, lagered, north-america, historical-style, pilsner-family, bitter, hoppy','brewStyleComEx' => 'Anchor California Lager, Coors Batch 19, Little Harpeth Chicken Scratch','brewStyleEntry' => NULL);
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Pre-Prohibition Lager style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Pre-Prohibition Lager style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("27","A8","Pre-Prohibition Porter","BJCP2015")) {

	$data = array('brewStyleGroup' => '27','brewStyleNum' => 'A8','brewStyle' => 'Pre-Prohibition Porter','brewStyleCategory' => 'Historical Beer','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.046','brewStyleOGMax' => '1.060','brewStyleFG' => '1.010','brewStyleFGMax' => '1.016','brewStyleABV' => '4.5','brewStyleABVMax' => '6.0','brewStyleIBU' => '20','brewStyleIBUMax' => '30','brewStyleSRM' => '18','brewStyleSRMMax' => '30','brewStyleType' => '1','brewStyleInfo' => 'An American adaptation of English Porter using American ingredients, including adjuncts.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'standard-strength, dark-color, any-fermentation, northamerica, historical-style, porter-family, malty','brewStyleComEx' => 'Stegmaier Porter, Yuengling Porter','brewStyleEntry' => NULL);
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Pre-Prohibition Porter style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Pre-Prohibition Porter style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("27","A9","London Brown Ale","BJCP2015")) {

	$data = array('brewStyleGroup' => '27','brewStyleNum' => 'A9','brewStyle' => 'London Brown Ale','brewStyleCategory' => 'Historical Beer','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.033','brewStyleOGMax' => '1.038','brewStyleFG' => '1.012','brewStyleFGMax' => '1.015','brewStyleABV' => '2.8','brewStyleABVMax' => '3.6','brewStyleIBU' => '15','brewStyleIBUMax' => '20','brewStyleSRM' => '22','brewStyleSRMMax' => '35','brewStyleType' => '1','brewStyleInfo' => 'A luscious, sweet, malt-oriented dark brown ale, with caramel and toffee malt complexity and a sweet finish.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'session-strength, dark-color, top-fermented, britishisles, historical-style, brown-ale-family, malty, sweet','brewStyleComEx' => 'Harveys Bloomsbury Brown Ale, Mann\'s Brown Ale','brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%, standard: 5.0-7.5%, double: 7.5-9.5%).');
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>London Brown Ale style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>London Brown Ale style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("21","B1","Belgian IPA","BJCP2015")) {

	$data = array('brewStyleGroup' => '21','brewStyleNum' => 'B1','brewStyle' => 'Belgian IPA','brewStyleCategory' => 'Specialty IPA','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.058','brewStyleOGMax' => '1.080','brewStyleFG' => '1.008','brewStyleFGMax' => '1.016','brewStyleABV' => '6.2','brewStyleABVMax' => '9.5','brewStyleIBU' => '50','brewStyleIBUMax' => '100','brewStyleSRM' => '5','brewStyleSRMMax' => '15','brewStyleType' => '1','brewStyleInfo' => 'An IPA with the fruitiness and spiciness derived from the use of Belgian yeast. The examples from Belgium tend to be lighter in color and more attenuated, similar to a tripel that has been brewed with more hops. This beer has a more complex flavor profile and may be higher in alcohol than a typical IPA.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'high-strength, pale-color, top-fermented, north-america, craft-style, ipa-family, specialty-family, bitter, hoppy','brewStyleComEx' => 'Brewery Vivant Triomphe, Houblon Chouffe, Epic Brainless IPA, Green Flash Le Freak, Stone Cali-Belgique, Urthel Hop It','brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%, standard: 5.0-7.5%, double: 7.5-9.5%).');
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Belgian IPA style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Belgian IPA style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("21","B2","Black IPA","BJCP2015")) {

	$data = array('brewStyleGroup' => '21','brewStyleNum' => 'B2','brewStyle' => 'Black IPA','brewStyleCategory' => 'Specialty IPA','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.050','brewStyleOGMax' => '1.085','brewStyleFG' => '1.010','brewStyleFGMax' => '1.018','brewStyleABV' => '5.5','brewStyleABVMax' => '9.0','brewStyleIBU' => '50','brewStyleIBUMax' => '90','brewStyleSRM' => '25','brewStyleSRMMax' => '40','brewStyleType' => '1','brewStyleInfo' => 'A beer with the dryness, hop-forward balance, and flavor characteristics of an American IPA, only darker in color – but without strongly roasted or burnt flavors. The flavor of darker malts is gentle and supportive, not a major flavor component. Drinkability is a key characteristic.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'high-strength, dark-color, top-fermented, north-america, craft-style, ipa-family, specialty-family, bitter, hoppy','brewStyleComEx' => '21st Amendment Back in Black (standard), Deschutes Hop in the Dark CDA (standard), Rogue Dad’s Little Helper (standard), Southern Tier Iniquity (double), Widmer Pitch Black IPA (standard)','brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%, standard: 5.0-7.5%, double: 7.5-9.5%).');
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Black IPA style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Black IPA style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("21","B3","Brown IPA","BJCP2015")) {

	$data = array('brewStyleGroup' => '21','brewStyleNum' => 'B3','brewStyle' => 'Brown IPA','brewStyleCategory' => 'Specialty IPA','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.056','brewStyleOGMax' => '1.070','brewStyleFG' => '1.008','brewStyleFGMax' => '1.016','brewStyleABV' => '5.5','brewStyleABVMax' => '7.5','brewStyleIBU' => '40','brewStyleIBUMax' => '70','brewStyleSRM' => '11','brewStyleSRMMax' => '19','brewStyleType' => '1','brewStyleInfo' => 'Hoppy, bitter, and moderately strong like an American IPA, but with some caramel, chocolate, toffee, and/or dark fruit malt character as in an American Brown Ale. Retaining the dryish finish and lean body that makes IPAs so drinkable, a Brown IPA is a little more flavorful and malty than an American IPA without being sweet or heavy.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'high-strength, dark-color, top-fermented, north-america, craft-style, ipa-family, specialty-family, bitter, hoppy','brewStyleComEx' => 'Dogfish Head Indian Brown Ale, Grand Teton Bitch Creek, Harpoon Brown IPA, Russian River Janet’s Brown Ale','brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%, standard: 5.0-7.5%, double: 7.5-9.5%).');
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Brown IPA style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Brown IPA style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("21","B4","Red IPA","BJCP2015")) {

	$data = array('brewStyleGroup' => '21','brewStyleNum' => 'B4','brewStyle' => 'Red IPA','brewStyleCategory' => 'Specialty IPA','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.056','brewStyleOGMax' => '1.070','brewStyleFG' => '1.008','brewStyleFGMax' => '1.016','brewStyleABV' => '5.5','brewStyleABVMax' => '7.5','brewStyleIBU' => '40','brewStyleIBUMax' => '70','brewStyleSRM' => '11','brewStyleSRMMax' => '19','brewStyleType' => '1','brewStyleInfo' => 'Hoppy, bitter, and moderately strong like an American IPA, but with some caramel, toffee, and/or dark fruit malt character. Retaining the dryish finish and lean body that makes IPAs so drinkable, a Red IPA is a little more flavorful and malty than an American IPA without being sweet or heavy.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'high-strength, amber-color, top-fermented, north-america, craft-style, ipa-family, specialty-family, bitter, hoppy','brewStyleComEx' => 'Green Flash Hop Head Red Double Red IPA (double), Midnight Sun Sockeye Red, Sierra Nevada Flipside Red IPA, Summit Horizon Red IPA, Odell Runoff Red IPA','brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%, standard: 5.0-7.5%, double: 7.5-9.5%).');
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Red IPA style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Red IPA style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("21","B5","Rye IPA","BJCP2015")) {

	$data = array('brewStyleGroup' => '21','brewStyleNum' => 'B5','brewStyle' => 'Rye IPA','brewStyleCategory' => 'Specialty IPA','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.056','brewStyleOGMax' => '1.075','brewStyleFG' => '1.008','brewStyleFGMax' => '1.014','brewStyleABV' => '5.5','brewStyleABVMax' => '8.0','brewStyleIBU' => '50','brewStyleIBUMax' => '75','brewStyleSRM' => '6','brewStyleSRMMax' => '14','brewStyleType' => '1','brewStyleInfo' => 'A decidedly hoppy and bitter, moderately strong American pale ale, showcasing modern American and New World hop varieties and rye malt. The balance is hop-forward, with a clean fermentation profile, dry finish, and clean, supporting malt allowing a creative range of hop character to shine through.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'high-strength, amber-color, top-fermented, north-america, craft-style, ipa-family, specialty-family, bitter, hoppy','brewStyleComEx' => 'Arcadia Sky High Rye, Bear Republic Hop Rod Rye, Founders Reds Rye, Great Lakes Rye of the Tiger, Sierra Nevada Ruthless Rye','brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%, standard: 5.0-7.5%, double: 7.5-9.5%).');
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>Rye IPA style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>Rye IPA style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("21","B6","White IPA","BJCP2015")) {

	$data = array('brewStyleGroup' => '21','brewStyleNum' => 'B6','brewStyle' => 'White IPA','brewStyleCategory' => 'Specialty IPA','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.056','brewStyleOGMax' => '1.065','brewStyleFG' => '1.010','brewStyleFGMax' => '1.016','brewStyleABV' => '5.5','brewStyleABVMax' => '7.0','brewStyleIBU' => '40','brewStyleIBUMax' => '70','brewStyleSRM' => '5','brewStyleSRMMax' => '8','brewStyleType' => '1','brewStyleInfo' => 'A fruity, spicy, refreshing version of an American IPA, but with a lighter color, less body, and featuring either the distinctive yeast and/or spice additions typical of a Belgian witbier.','brewStyleLink' => 'https://www.bjcp.org/bjcp-style-guidelines/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'high-strength, pale-color, top-fermented, north-america, craft-style, ipa-family, specialty-family, bitter, hoppy, spice','brewStyleComEx' => 'Blue Point White IPA, Deschutes Chainbreaker IPA, Harpoon The Long Thaw, New Belgium Accumulation','brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%, standard: 5.0-7.5%, double: 7.5-9.5%).');
	$result = $db_conn->insert ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2180_update .= "<li>White IPA style added to BJCP 2015 styles.</li>";
	else {
		$v2180_update .= "<li>White IPA style NOT added to BJCP 2015 styles. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}
$v2180_update .= "</ul>";
$v2180_update .= "</li>";
if (!$setup_running) $v2180_update .= "</ul>";

$this_update_version_block = $versions['2.1.8.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2180)) $output_run_update .= $v2180_update;

/**
 * ----------------------------------------------- 2.1.9 -----------------------------------------------
 * Correct the problem with new BJCP "example" substyles not being saved correctly
 * -----------------------------------------------------------------------------------------------------
 */

$error_count_before_v2190 = $error_count;
$v2190_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2190_update .= "<p>";
	$v2190_update .= "<strong>Version 2.1.9.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.8.0") $v2190_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v2190_update .= "</p>";
}

elseif ($update_running) {
	$v2190_update .= "<h4>Version 2.1.9</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2190_update .= "<ul>";

if (check_update("brewerNickname", $prefix."brewer")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewerNickname` `brewerStaff` CHAR(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."brewer");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2190_update .= "<li>Participant staff opt in added to the brewer table.</li>";
	else {
		$v2190_update .= "<li class=\"text-danger\">Participant staff opt in NOT added to the brewer table.</li>";
		$error_count++;
	}

}

if ((!check_update("brewerNickname", $prefix."brewer")) && (!check_update("brewerStaff", $prefix."brewer"))) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewerStaff` CHAR(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."brewer");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2190_update .= "<li>Participant staff opt in added to the brewer table.</li>";
	else {
		$v2190_update .= "<li class=\"text-danger\">Participant staff opt in NOT added to the brewer table.</li>";
		$error_count++;
	}

}

$sql = sprintf("ALTER TABLE `%s` CHANGE `brewCategory` `brewCategory` VARCHAR(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL, CHANGE `brewCategorySort` `brewCategorySort` VARCHAR(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL, CHANGE `brewSubCategory` `brewSubCategory` VARCHAR(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."brewing");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v2190_update .= "<li>Brewing table updated to correct style saving bug.</li>";
else {
	$v2190_update .= "<li class=\"text-danger\">Brewing table NOT updated to correct style saving bug.</li>";
	$error_count++;
}

if (!check_update("assignRoles", $prefix."judging_assignments")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `assignRoles` VARCHAR(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."judging_assignments");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2190_update .= "<li>Judging Roles column added to the judging_assignments table.</li>";
	else {
		$v2190_update .= "<li class=\"text-danger\">Judging Roles column NOT added to the judging_assignments table.</li>";
		$error_count++;
	}

}

if (!$setup_running) $v2190_update .= "</ul>";

$this_update_version_block = $versions['2.1.9.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2190)) $output_run_update .= $v2190_update;

/**
 * ----------------------------------------------- 2.1.10 ----------------------------------------------
 * Add db columns to store Pro Edition data such as Brewery Name and TTB Number
 * Add db columns to allow for PayPal IPN use
 * Add db columns for best brewer preferences
 * Alter prefsStyleSet to accommodate BA style data and BreweryDB key
 * Update archive db tables to accommodate Pro Edition and BA Styles
 * -----------------------------------------------------------------------------------------------------
 */

$error_count_before_v21100 = $error_count;
$v21100_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v21100_update .= "<p>";
	$v21100_update .= "<strong>Version 2.1.10.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.9.0") $v21100_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v21100_update .= "</p>";
}

elseif ($update_running) {
	$v21100_update .= "<h4>Version 2.1.10</h4>";
}

// Begin version unordered list
if (!$setup_running) $v21100_update .= "<ul>";


if (!check_update("brewerBreweryName", $prefix."brewer")) {
	
	$sql = sprintf("ALTER TABLE `%s` ADD `brewerBreweryName` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL, ADD `brewerBreweryTTB` VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."brewer");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Pro Edition brewery and TTB columns added to the brewer table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Pro Edition brewery and TTB columns NOT added to the brewer table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsShowBestBrewer", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s`
		ADD `prefsShowBestBrewer` int(1) DEFAULT NULL,
		ADD `prefsBestBrewerTitle` varchar(255) DEFAULT NULL,
		ADD `prefsShowBestClub` int(1) DEFAULT NULL,
		ADD `prefsBestClubTitle` varchar(255) DEFAULT NULL,
		ADD `prefsFirstPlacePts` int(1) DEFAULT 0,
		ADD `prefsSecondPlacePts` int(1) DEFAULT 0,
		ADD `prefsThirdPlacePts` int(1) DEFAULT 0,
		ADD `prefsFourthPlacePts` int(1) DEFAULT 0,
		ADD `prefsHMPts` int(1) DEFAULT 0,
		ADD `prefsTieBreakRule1` varchar(255) DEFAULT NULL,
		ADD `prefsTieBreakRule2` varchar(255) DEFAULT NULL,
		ADD `prefsTieBreakRule3` varchar(255) DEFAULT NULL,
		ADD `prefsTieBreakRule4` varchar(255) DEFAULT NULL,
		ADD `prefsTieBreakRule5` varchar(255) DEFAULT NULL,
		ADD `prefsTieBreakRule6` varchar(255) DEFAULT NULL;",
		$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Best Brewer and Best Club columns added to preferences table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Best Brewer and Best Club columns NOT added to preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsCAPTCHA", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsCAPTCHA` tinyint(1) COLLATE utf8mb4_unicode_ci DEFAULT NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>CAPTCHA column added to preferences table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">CAPTCHA column NOT added to preferences table.</li>";	
		$error_count++;
	}

	if (check_update("prefsCAPTCHA", $prefix."preferences")) {
		$update_table = $prefix."preferences";
		$data = array('prefsCAPTCHA' => 0);
		$db_conn->where ('id', 1);
		if ($db_conn->update ($update_table, $data)) $v21100_update .= "<li>CAPTCHA column value updated in the preferences table.</li>";
		else {
			$v21100_update .= "<li>CAPTCHA column value NOT updated in the preferences table.</li>";
			$error_count++;
		}
	}
	
	else {
		$v21100_update .= "<li class\"text-danger\">CAPTCHA column missing in the preferences table.</li>";
		$error_count++;
	}
		
}

if (!check_update("prefsPaypalIPN", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsPaypalIPN` TINYINT(1) NULL DEFAULT NULL AFTER `prefsPaypalAccount`;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>PayPal IPN column added to preferences table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Paypal IPN column NOT added to preferences table.</li>";
		$error_count++;
	}

}

if (check_update("prefsPaypalIPN", $prefix."preferences")) {
	$update_table = $prefix."preferences";
	$data = array('prefsPaypalIPN' => 0);
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v21100_update .= "<li>Paypal IPN column value updated in the preferences table.</li>";
	else {
		$v21100_update .= "<li>Paypal IPN column value NOT updated in the preferences table. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}
}

else {
	$v21100_update .= "<li class=\"text-danger\">PayPal IPN column missing in the preferences table.</li>";
	$error_count++;
}

if (check_update("prefsCompOrg", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsCompOrg` `prefsProEdition` TINYINT(1) NULL DEFAULT NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Pro Edition column added to preferences table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Pro Edition column NOT added to preferences table.</li>";
		$error_count++;
	}

	$update_table = $prefix."preferences";
	$data = array('prefsProEdition' => 0);
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v21100_update .= "<li>Pro Edition column value updated in the preferences table.</li>";
	else {
		$v21100_update .= "<li>Pro Edition column value NOT updated in the preferences table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if ((!check_update("prefsCompOrg", $prefix."preferences")) && (!check_update("prefsProEdition", $prefix."preferences"))) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsProEdition` TINYINT(1) NULL DEFAULT NULL AFTER `prefsPaypalAccount`;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Pro Edition column added to preferences table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Pro Edition column NOT added to preferences table.</li>";
		$error_count++;
	}

	$update_table = $prefix."preferences";
	$data = array('prefsProEdition' => 0);
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v21100_update .= "<li>Pro Edition column value updated in the preferences table.</li>";
	else {
		$v21100_update .= "<li>Pro Edition column value NOT updated in the preferences table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsStyleSet` `prefsStyleSet` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."preferences");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Style Set column changed to text in the preferences table.</li>";
else {
	$v21100_update .= "<li class=\"text-danger\">Style Set column NOT changed to text in the preferences table.</li>";
	$error_count++;
}

if (check_update("archiveUserTableName", $prefix."archive")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `archiveUserTableName` `archiveProEdition` TINYINT(1) NULL DEFAULT NULL;",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Archive Pro Edition column added to archive table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Archive Pro Edition column NOT added to archive table.</li>";
		$error_count++;
	}

}

if ((!check_update("archiveUserTableName", $prefix."archive")) && (!check_update("archiveProEdition", $prefix."archive"))) {

	$sql = sprintf("ALTER TABLE `%s` ADD `archiveProEdition` TINYINT(1) NULL DEFAULT NULL;",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Archive Pro Edition column added to archive table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Archive Pro Edition column NOT added to archive table.</li>";
		$error_count++;
	}

}

if (check_update("archiveBrewerTableName", $prefix."archive")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `archiveBrewerTableName` `archiveStyleSet` VARCHAR(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Archive Style Set column added to archive table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Archive Style Set column NOT added to archive table.</li>";
		$error_count++;
	}

}

if ((!check_update("archiveBrewerTableName", $prefix."archive")) && (!check_update("archiveStyleSet", $prefix."archive"))) {

	$sql = sprintf("ALTER TABLE `%s` ADD `archiveStyleSet` VARCHAR(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Archive Style Set column added to archive table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Archive Style Set column NOT added to archive table.</li>";
		$error_count++;
	}

}


if (HOSTED) {

	$sql = sprintf("TRUNCATE TABLE `%s`;",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Archive table truncated.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Archive table not truncated.</li>";
		$error_count++;
	}

}

else {

	// Update all archive "brewer" and "brewing" tables (only for non-hosted installations)
	$query_archive = sprintf("SELECT archiveSuffix FROM %s",$prefix."archive");
	$rows_archive = $db_conn->rawQuery($query_archive);
	$totalRows_archive = count($rows_archive);

	if ($totalRows_archive > 0) {

		foreach ($rows_archive as $row_archive) {

			// Sanitize before splicing into table identifiers below - archiveSuffix is admin-entered free text.
			$row_archive['archiveSuffix'] = preg_replace("/[^a-zA-Z0-9]+/", "", $row_archive['archiveSuffix']);

			if ((check_setup($prefix."brewer_".$row_archive['archiveSuffix'],$database)) && (!check_update("brewerBreweryName", $prefix."brewer_".$row_archive['archiveSuffix']))) {

				$sql = sprintf("ALTER TABLE `%s` ADD `brewerBreweryName` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL, ADD `brewerBreweryTTB` VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."brewer_".$row_archive['archiveSuffix']);
				$result = $db_conn->rawQuery($sql);
				if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Brewery Name added to ".$prefix."brewer_".$row_archive['archiveSuffix']." archive table.</li>";
				else {
					$v21100_update .= "<li class=\"text-danger\">Brewery Name NOT added to ".$prefix."brewer_".$row_archive['archiveSuffix']." archive table.</li>";
					$error_count++;
				}

			}

			if (check_setup($prefix."brewing_".$row_archive['archiveSuffix'],$database)) {

				if (check_update("brewWinnerSubCat", $prefix."brewing_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` CHANGE `brewWinnerSubCat` `brewInfoOptional` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."brewing_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Brew Info Optional column added to ".$prefix."brewing_".$row_archive['archiveSuffix']." archive table.</li>";
					else {
						$v21100_update .= "<li class=\"text-danger\">Brew Info Optional column NOT added to ".$prefix."brewing_".$row_archive['archiveSuffix']." archive table.</li>";
						$error_count++;
					}

				}

				if ((!check_update("brewWinnerSubCat", $prefix."brewing_".$row_archive['archiveSuffix'])) && (!check_update("brewInfoOptional", $prefix."brewing_".$row_archive['archiveSuffix']))) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewInfoOptional` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."brewing_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Brew Info Optional column added to ".$prefix."brewing_".$row_archive['archiveSuffix']." archive table.</li>";
					else {
						$v21100_update .= "<li class=\"text-danger\">Brew Info Optional column NOT added to ".$prefix."brewing_".$row_archive['archiveSuffix']." archive table.</li>";
						$error_count++;
					}

				}

			}

		}

	}

}

if (check_update("brewWinnerSubCat", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewWinnerSubCat` `brewInfoOptional` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Optional Info column added to the brewing table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Optional Info column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if ((!check_update("brewWinnerSubCat", $prefix."brewing")) && (!check_update("brewInfoOptional", $prefix."brewing")))  {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewWinnerSubCat` `brewInfoOptional` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Optional Info column added to the brewing table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Optional Info column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (!check_update("userToken", $prefix."users")) {

	$sql = sprintf("
		ALTER TABLE `%s` ADD `userToken` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL, 
		ADD `userTokenTime` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL, 
		ADD `userFailedLogins` INT(11) NULL DEFAULT NULL, 
		ADD `userFailedLoginTime` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",
		$prefix."users");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Fogot password token columns added to the users table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Fogot password token columns NOT added to the users table.</li>";
		$error_count++;
	}

	$update_table = $prefix."users";
	$data = array('userFailedLogins' => 0);
	if ($db_conn->update ($update_table, $data)) $v21100_update .= "<li>Set failed logins column to 0 for all records in the users table.</li>";
	else {
		$v21100_update .= "<li class=\"text-danger\">Failed logins columns were NOT set to 0 for any records in the users table.</li>";
		$error_count++;
	}

}

$sql = sprintf("ALTER TABLE `%s` CHANGE `contestEntryFee` `contestEntryFee` FLOAT(6,2) NULL DEFAULT NULL, CHANGE `contestEntryFee2` `contestEntryFee2` FLOAT(6,2) NULL DEFAULT NULL, CHANGE `contestEntryFeePasswordNum` `contestEntryFeePasswordNum` FLOAT(6,2) NULL DEFAULT NULL;",$prefix."contest_info");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Altered entry fee columns to allow for decimals in the contest_info table.</li>";
else {
	$v21100_update .= "<li class=\"text-danger\">Entry fee columns to allow for decimals in the contest_info table NOT altered.</li>";
	$error_count++;
}

$sql = sprintf("ALTER TABLE `%s` CHANGE `scorePlace` `scorePlace` VARCHAR(3) NULL DEFAULT NULL;",$prefix."judging_scores_bos");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Altered place columns to allow for variable characters in the judging_scores_bos table.</li>";
else {
	$v21100_update .= "<li class=\"text-danger\">Allow for variable characters in place columns in the judging_scores_bos table NOT successful.</li>";
	$error_count++;
}

$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsWinnerDelay` `prefsWinnerDelay` VARCHAR(15) NULL DEFAULT NULL COMMENT 'Unix timestamp to display winners';",$prefix."preferences");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v21100_update .= "<li>Altered winner delay column to allow for UNIX timestamp in the preferences table.</li>";
else {
	$v21100_update .= "<li class=\"text-danger\">Allow for UNIX timestamp in winner delay column in the preferences table NOT successful.</li>";
	$error_count++;
}

// Get the delay value from DB
$query_delay = sprintf("SELECT prefsWinnerDelay FROM %s WHERE id='1'", $prefix."preferences");
$row_delay = $db_conn->rawQueryOne($query_delay);

// Check if the length is less than 10 (Unix timestamp is 10)
// If so, convert to timestamp
if ((!empty($row_delay)) && ((strlen($row_delay['prefsWinnerDelay'])) < 10)) {

	$query_check = sprintf("SELECT judgingDate FROM %s ORDER BY judgingDate DESC LIMIT 1", $prefix."judging_locations");
	$row_check = $db_conn->rawQueryOne($query_check);

	// Add the hour delay to the latest judging date
	$new_timestamp = ($row_delay['prefsWinnerDelay'] * 3600) + $row_check['judgingDate'];

	/*
	$updateSQL = sprintf("UPDATE `%s` SET prefsWinnerDelay='%s';",$prefix."preferences",$new_timestamp);
	$result = $db_conn->rawQuery($updateSQL);
	*/

	$update_table = $prefix."preferences";
	$data = array('prefsWinnerDelay' => $new_timestamp);
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v21100_update .= "<li>Winner display date updated in the preferences table.</li>";
	else {
		$v21100_update .= "<li>Winner display date NOT updated in the preferences table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

	// Update the session variable
	$_SESSION['prefsWinnerDelay'] = $new_timestamp;

}

if (!$setup_running) $v21100_update .= "</ul>";

// Instantiate HTMLPurifier
require (LIB.'process.lib.php');
require (CLASSES.'htmlpurifier/HTMLPurifier.standalone.php');
$config_html_purifier = HTMLPurifier_Config::createDefault();
$purifier = new HTMLPurifier($config_html_purifier);

include (CLASSES.'capitalize_name/parser.php');
$name_parser = new FullNameParser();

// Standardize the proper names of entrants and locations
$query_names = sprintf("SELECT * FROM %s",$prefix."brewer");
$rows_names = $db_conn->rawQuery($query_names);
$totalRows_names = count($rows_names);

$update_table = $prefix."brewer";

if ($totalRows_names > 0) {

	$v21100_update .= "<div style=\"padding-bottom:5px;\"><button class=\"btn btn-primary btn-sm\" type=\"button\" data-toggle=\"collapse\" data-target=\"#users-name-standard\" aria-expanded=\"false\" aria-controls=\"users-name-standard\">Name Standardization for Users (Expand for Details)</button></div>";
	$v21100_update .= "<div class=\"collapse\" id=\"users-name-standard\">";
	$v21100_update .= "<ul>";

	foreach ($rows_names as $row_names) {

		$brewerJudgeID = "";
		$brewerClubs = "";
		$brewerJudgeNotes = "";
		$fname = $purifier->purify($row_names['brewerFirstName']);
		$lname = $purifier->purify($row_names['brewerLastName']);

		/**
		 * Use PHP Name Parser class if using Latin-based languages in the array in /lib/process.lib.php
		 * https://github.com/joshfraser/PHP-Name-Parser
		 * Class requires a string with the entire name - concat from form post after purification.
		 * Returns an array with the following keys: "salutation", "fname", "initials", "lname", "suffix"
		 * So, if the user inputs "Dr JOHN B" in the first name field and "MacKay III" the class will 
		 * parse it out and return the individual parts with proper upper-lower case relationships
		 * to read "Dr. John B. MacKay III"
		 */

		if ((isset($row_current_prefs['prefsLanguageFolder'])) && (in_array($row_current_prefs['prefsLanguageFolder'], $name_check_langs))) {

		    $name_to_parse = $fname." ".$lname;
		    $parsed_name = $name_parser->parse_name($name_to_parse);
		    
		    $first_name = "";
		    if (!empty($parsed_name['salutation'])) $first_name .= $parsed_name['salutation']." ";
		    $first_name .= $parsed_name['fname'];
		    if (!empty($parsed_name['initials'])) $first_name .= " ".$parsed_name['initials'];
		    
		    $last_name = "";
		    if (!empty($parsed_name['lname_compound'])) $last_name .= $parsed_name['lname_compound']." ";
		    if ((isset($row_current_prefs['prefsLanguageFolder'])) && (in_array($row_current_prefs['prefsLanguageFolder'], $last_name_exception_langs))) $last_name .= standardize_name($parsed_name['lname_base']);
		    else $last_name .= $parsed_name['lname_base']; 
		    if (!empty($parsed_name['suffix'])) $last_name .= " ".$parsed_name['suffix'];
		}

		else {
		    $first_name = $fname;
		    $last_name = $lname;
		}

		$first_name = sterilize($first_name);
		$last_name = sterilize($last_name);  
		$address = standardize_name($purifier->purify(sterilize($row_names['brewerAddress'])));
		$city = standardize_name($purifier->purify(sterilize($row_names['brewerCity'])));
		$state_province = $purifier->purify(sterilize($row_names['brewerState']));
		if (strlen($state_province) > 2) $state_province = standardize_name($state_province);
		else $state_province = strtoupper($state_province);
		$brewerEmail = filter_var($row_names['brewerEmail'],FILTER_SANITIZE_EMAIL);
		
		if (!empty($row_names['brewerJudgeID'])) {
			$brewerJudgeID = sterilize($row_names['brewerJudgeID']);
			$brewerJudgeID = strtoupper($brewerJudgeID);
		}

		if (!empty($row_names['brewerClubs'])) {
			$brewerClubs = $purifier->purify(sterilize($row_names['brewerClubs']));
		}

		if (!empty($row_names['brewerJudgeNotes'])) {
			$brewerJudgeNotes = $purifier->purify(sterilize($row_names['brewerJudgeNotes']));
		}

		$data = array(
			'brewerFirstName' => $first_name,
			'brewerLastName' => $last_name,
			'brewerAddress' => $address,
			'brewerCity' => $city,
			'brewerState' => $state_province,
			'brewerClubs' => $brewerClubs,
			'brewerEmail' => $brewerEmail,
			'brewerJudgeID' => $brewerJudgeID,
			'brewerJudgeNotes' => $brewerJudgeNotes
		);

		$db_conn->where ('id', $row_names['id']);
		if ($db_conn->update ($update_table, $data)) $v21100_update .= "<li>Brewer name and associated data cleanup/standardization complete for ".$last_name.", ".$first_name."</li>";
		else {
			$v21100_update .= "<li class=\"text-danger\">Brewer name and associated data cleanup/standardization NOT complete for ".$last_name.", ".$first_name."</li>";
			$error_count++;
		}

	}

	$v21100_update .= "</ul>";
	$v21100_update .= "</div>";

}

// Standardize the names of entries
$query_entry_names = sprintf("SELECT id,brewName,brewInfo,brewComments,brewCoBrewer,brewJudgingNumber FROM %s",$prefix."brewing");
$rows_entry_names = $db_conn->rawQuery($query_entry_names);
$totalRows_entry_names = count($rows_entry_names);

$update_table = $prefix."brewing";

if ($totalRows_entry_names > 0) {

	$v21100_update .= "<div style=\"padding-bottom:5px;\"><button class=\"btn btn-primary btn-sm\" type=\"button\" data-toggle=\"collapse\" data-target=\"#entries-name-standard\" aria-expanded=\"false\" aria-controls=\"entries-name-standard\">Name Standardization for Entries (Expand for Details)</button></div>";
	$v21100_update .= "<div class=\"collapse\" id=\"entries-name-standard\">";
	$v21100_update .= "<ul>";

	foreach ($rows_entry_names as $row_entry_names) {

		$brewComments = "";
		$brewCoBrewer = "";
		$brewInfo = "";
		$brewName = standardize_name($purifier->purify(sterilize($row_entry_names['brewName'])));

		if (isset($row_entry_names['brewComments'])) $brewComments = $purifier->purify($row_entry_names['brewComments']);

		if (isset($row_entry_names['brewCoBrewer'])) {

			if ((isset($row_current_prefs['prefsLanguageFolder'])) && (in_array($row_current_prefs['prefsLanguageFolder'], $name_check_langs))) {
		    	
		    	$parsed_name = $name_parser->parse_name($brewCoBrewer);

		    	$first_name = "";
			    if (!empty($parsed_name['salutation'])) $first_name .= $parsed_name['salutation']." ";
			    $first_name .= $parsed_name['fname'];
			    if (!empty($parsed_name['initials'])) $first_name .= " ".$parsed_name['initials'];
			    
			    $last_name = "";
			    if (!empty($parsed_name['lname_compound'])) $last_name .= $parsed_name['lname_compound']." ";
			    if ((isset($row_current_prefs['prefsLanguageFolder'])) && (in_array($row_current_prefs['prefsLanguageFolder'], $last_name_exception_langs))) $last_name .= standardize_name($parsed_name['lname_base']);
			    else $last_name .= $parsed_name['lname_base']; 
			    if (!empty($parsed_name['suffix'])) $last_name .= " ".$parsed_name['suffix']; 

			    $brewCoBrewer = $first_name." ".$last_name;

			}

			$brewCoBrewer = $purifier->purify(sterilize($row_entry_names['brewCoBrewer']));

		}

		if (isset($row_entry_names['brewInfo'])) {
			$brewInfo = $purifier->purify(sterilize($row_entry_names['brewInfo']));
		}

		$data = array(
			'brewJudgingNumber' => strtolower($row_entry_names['brewJudgingNumber']),
			'brewComments' => $brewComments,
			'brewCoBrewer' => $brewCoBrewer,
			'brewInfo' => $brewInfo,
			'brewName' => $brewName
		);

		$db_conn->where ('id', $row_entry_names['id']);
		if ($db_conn->update ($update_table, $data)) $v21100_update .= "<li>Entry name and associated data cleanup/standardization complete for ".$brewName."</li>";
		else {
			$v21100_update .= "<li class=\"text-danger\">Entry name and associated data cleanup/standardization NOT complete for ".$brewName."</li>";
			$error_count++;
		}

	}

	$v21100_update .= "</ul>";
	$v21100_update .= "</div>";

}

$this_update_version_block = $versions['2.1.10.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v21100)) $output_run_update .= $v21100_update;

/**
 * ----------------------------------------------- 2.1.11 ----------------------------------------------
 * All PDF files in the user_docs directory must be converted to all lowercase (including extension)
 * -----------------------------------------------------------------------------------------------------
 */

$error_count_before_v21110 = $error_count;
$v21110_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v21110_update .= "<p>";
	$v21110_update .= "<strong>Version 2.1.11.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.10.0") $v21110_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v21110_update .= "</p>";
}

elseif ($update_running) {
	$v21110_update .= "<h4>Version 2.1.11</h4>";
}

// Begin version unordered list
if (!$setup_running) $v21110_update .= "<ul>";

if (is_dir(USER_DOCS)) {

	$files = new FilesystemIterator(USER_DOCS);

	foreach($files as $file) {

		$mime = mime_content_type($file->getPathname());

		if (stripos($mime, "pdf") !== false) {
			$file_name_current = $file->getFilename();
			$file_name_new = strtolower($file->getFilename());
			rename(USER_DOCS.$file_name_current, USER_DOCS.$file_name_new);
		}

	}

}

$v21110_update .= "<li>PDF file names in the user_docs directory converted to lowercase (including extension).</li>";
if (!$setup_running) $v21110_update .= "</ul>";

$this_update_version_block = $versions['2.1.11.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v21110)) $output_run_update .= $v21110_update;

/**
 * ----------------------------------------------- 2.1.12 ----------------------------------------------
 * Add Certified Cider Judge designation
 * Change unused archive column to archiveScoresheet
 * Saves the preference from current when archiving for correct display of archived scoresheets
 */

$error_count_before_v21120 = $error_count;
$v21120_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v21120_update .= "<p>";
	$v21120_update .= "<strong>Version 2.1.12.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.11.0") $v21120_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v21120_update .= "</p>";
}

elseif ($update_running) {
	$v21120_update .= "<h4>Version 2.1.12</h4>";
}

// Begin version unordered list
if (!$setup_running) $v21120_update .= "<ul>";

$update_counter = 0;

if (!check_update("brewerJudgeCider", $prefix."brewer")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` ADD `brewerJudgeCider` CHAR(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `brewerJudgeMead`;",$prefix."brewer");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21120_update .= "<li>Certified Cider Judge designation added to brewer table.</li>";
	else {
		$v21120_update .= "<li class=\"text-danger\">Certified Cider Judge designation NOT added to brewer table.</li>";
		$error_count++;
	}

	if (check_update("brewerJudgeCider", $prefix."brewer")) {
		$update_table = $prefix."brewer";
		$data = array('brewerJudgeCider' => 'N');
		if ($db_conn->update ($update_table, $data)) $v21120_update .= "<li>Certified Cider Judge designation values entered.</li>";
		else {
			$v21120_update .= "<li>Certified Cider Judge designation values NOT entered. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
			$error_count++;
		}
	}

}

if (!check_update("archiveScoresheet", $prefix."archive")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` CHANGE `archiveBrewingTableName` `archiveScoresheet` CHAR(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21120_update .= "<li>Archive table updated for proper access of archived scoresheets.</li>";
	else {
		$v21120_update .= "<li class=\"text-danger\">Archive table NOT updated for proper access of archived scoresheets.</li>";
		$error_count++;
	}

	if (check_update("archiveScoresheet", $prefix."archive")) {
		$update_table = $prefix."archive";
		$data = array('archiveScoresheet' => 'J');
		if ($db_conn->update ($update_table, $data)) $v21120_update .= "<li>Archive table scoresheet values updated.</li>";
		else {
			$v21120_update .= "<li>Archive table scoresheet values NOT updated. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
			$error_count++;
		}
	}

}

if (($update_counter == 0) && (!$setup_running)) $v21120_update .= "<li>No updates necessary.</li>";
if (!$setup_running) $v21120_update .= "</ul>";

$this_update_version_block = $versions['2.1.12.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v21120)) $output_run_update .= $v21120_update;

/**
 * ----------------------------------------------- 2.1.13 ----------------------------------------------
 * Add BA styles to styles DB table
 * As of April 2018, BreweryDB not issuing API keys; installations not able to use BA styles
 * -----------------------------------------------------------------------------------------------------
 */

$error_count_before_v21130 = $error_count;
$v21130_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v21130_update .= "<p>";
	$v21130_update .= "<strong>Version 2.1.13.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.12.0") $v21130_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v21130_update .= "</p>";
}

elseif ($update_running) {
	$v21130_update .= "<h4>Version 2.1.13</h4>";
}

// Begin version unordered list
if (!$setup_running) $v21130_update .= "<ul>";

if (!check_new_style("08","077","American-Style Pilsener","BA")) include (UPDATE.'styles_ba_update.php');

/**
 * ----------------------------------------------- 2.1.13 ----------------------------------------------
 * Add toggle to allow users to specify whether to use BOS in "Best of" calculations
 * Change unused brewWinnerPlace field to brewAdminNotes field
 * Change unused brewBOSRound field to brewStaffNotes field
 * Change unused brewBOSPlace field to brewPossAllergens field
 * Make sure prefsLanguage is set to en-US - it is now a choice in preferences
 * -----------------------------------------------------------------------------------------------------
 */

if (!check_update("prefsBestUseBOS", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsBestUseBOS` TINYINT(1) NULL DEFAULT NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21130_update .= "<li>Toggle to preferences added to allow users to specify whether to use BOS in \"Best of\" calculations.</li>";
	else {
		$v21130_update .= "<li class=\"text-danger\">Toggle to preferences NOT added to allow users to specify whether to use BOS in \"Best of\" calculations.</li>";
		$error_count++;
	}

	if (check_update("prefsBestUseBOS", $prefix."preferences")) {
		$update_table = $prefix."preferences";
		$data = array('prefsBestUseBOS' => 1);
		$db_conn->where ('id', 1);
		if ($db_conn->update ($update_table, $data)) $v21130_update .= "<li>Toggle to preferences value added to allow users to specify whether to use BOS in \"Best of\" calculations.</li>";
		else {
			$v21130_update .= "<li>Toggle to preferences value NOT added to allow users to specify whether to use BOS in \"Best of\" calculations. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
			$error_count++;
		}
	}
}

$query_mead_cider_present = sprintf("SELECT COUNT(*) AS 'count' FROM %s WHERE styleTypeName = 'Mead/Cider'",$prefix."style_types");
$row_mead_cider_present = $db_conn->rawQueryOne($query_mead_cider_present);

if ($row_mead_cider_present['count'] == 0) {

	$update_table = $prefix."style_types";
	$data = array(
		'styleTypeName' => 'Mead/Cider',
		'styleTypeOwn' => 'bcoe',
		'styleTypeBOS' => 'N',
		'styleTypeBOSMethod' => '1'
	);
	if ($db_conn->insert ($update_table, $data)) $v21130_update .= "<li>Mead/Cider style type added.</li>";
	else {
		$v21130_update .= "<li>Mead/Cider style type NOT added. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

else {

	$update_table = $prefix."style_types";
	$data = array('styleTypeOwn' => 'bcoe');
	$db_conn->where ('styleTypeName', 'Mead/Cider');
	if ($db_conn->update ($update_table, $data)) $v21130_update .= "<li>Mead/Cider style type updated.</li>";
	else {
		$v21130_update .= "<li>Mead/Cider style type NOT updated. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (check_update("brewWinnerPlace", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewWinnerPlace` `brewAdminNotes` TINYTEXT NULL DEFAULT NULL COMMENT 'Notes about the entry for Admin use';",$prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21130_update .= "<li>Admin notes column added to the brewing table.</li>";
	else {
		$v21130_update .= "<li class=\"text-danger\">Admin notes column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (check_update("brewBOSRound", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewBOSRound` `brewStaffNotes` TINYTEXT NULL DEFAULT NULL COMMENT 'Notes about the entry for Staff use';",$prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21130_update .= "<li>Admin staff notes column added to the brewing table.</li>";
	else {
		$v21130_update .= "<li class=\"text-danger\">Admin staff notes column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (check_update("brewBOSPlace", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewBOSPlace` `brewPossAllergens` TINYTEXT NULL DEFAULT NULL COMMENT 'Notes about the entry from entrant about possible allergens';",$prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21130_update .= "<li>Possible Allergens column added to the brewing table.</li>";
	else {
		$v21130_update .= "<li class=\"text-danger\">Possible Allergens column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsLanguage` `prefsLanguage` VARCHAR(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",$prefix."preferences");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v21130_update .= "<li>Language column updated in the preferences table.</li>";
else {
	$v21130_update .= "<li class=\"text-danger\">Language column NOT updated in the preferences table.</li>";
	$error_count++;
}

$update_table = $prefix."preferences";
$data = array('prefsLanguage' => 'en-US');
$db_conn->where ('id', 1);
if ($db_conn->update ($update_table, $data))  $v21130_update .= "<li>Language column value updated in the preferences table.</li>";
else {
	$v21130_update .= "<li>Language column value NOT updated in the preferences table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

/**
 * ----------------------------------------------- 2.1.13 ----------------------------------------------
 * Check for BJCP 2015 Provisional Styles as of July 4, 2018
 * Provisional Styles:
 *  17A1 - British Strong Ale: Burton Ale
 *  21B7 - Specialty IPA: New England IPA
 * Also adding "Provisional Styles" - adding PR prefix for use in system:
 *  PRX1 - Dorada Pampeana
 *  PRX2 - IPA Argenta
 *  PRX3 - Italian Grape Ale
 *  PRX4 - Catharina Sour
 *  PRX5 - New Zealand Pilsner
 * Finally, convert legacy/outdated brewStyleType values to numerical values
 * -----------------------------------------------------------------------------------------------------
 */

$update_table = $styles_db_table;

if (!check_new_style("17","A1","Burton Ale","BJCP2015")) {

	$data = array('brewStyleGroup' => '17','brewStyleNum' => 'A1','brewStyle' => 'Burton Ale','brewStyleCategory' => 'British Strong Ale','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.055','brewStyleOGMax' => '1.075','brewStyleFG' => '1.018','brewStyleFGMax' => '1.024','brewStyleABV' => '5.0','brewStyleABVMax' => '7.5','brewStyleIBU' => '40','brewStyleIBUMax' => '50','brewStyleSRM' => '14','brewStyleSRMMax' => '22','brewStyleType' => '1','brewStyleInfo' => 'A rich, malty, sweet, and bitter dark ale of moderately strong alcohol. Full bodied and chewy with a balanced hoppy finish and complex malty and hoppy aroma. Fruity notes accentuate the malt richness, while the hops help balance the sweeter finish. Has some similarity in malt flavor to Wee Heavy, but with substantially more bitterness. Less strong than an English Barleywine.','brewStyleLink' => 'http://dev.bjcp.org/beer-styles/17a-british-strong-ale-burton-ale/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'high-strength, traditional-style, balanced, strong-ale-family, british-isles, brown-color, top-fermented','brewStyleComEx' => 'The Laboratory Brewery Gone for a Burton','brewStyleEntry' => NULL);
	if ($db_conn->insert ($update_table, $data)) $v21130_update .= "<li>Burton Ale style added.</li>";
	else {
		$v21130_update .= "<li>Burton Ale style NOT added. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("21","B7","New England IPA","BJCP2015")) {

	$data = array('brewStyleGroup' => '21','brewStyleNum' => 'B7','brewStyle' => 'New England IPA','brewStyleCategory' => 'Specialty IPA','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.060','brewStyleOGMax' => '1.085','brewStyleFG' => '1.010','brewStyleFGMax' => '1.015','brewStyleABV' => '6.0','brewStyleABVMax' => '9.0','brewStyleIBU' => '25','brewStyleIBUMax' => '60','brewStyleSRM' => '3','brewStyleSRMMax' => '7','brewStyleType' => '1','brewStyleInfo' => 'An American IPA with intense fruit flavors and aromas, a soft body, and smooth mouthfeel, and often opaque with substantial haze. Less perceived bitterness than traditional IPAs but always massively hop forward. This emphasis on late hopping, especially dry hopping, with hops with tropical fruit qualities lends the specific \'juicy\' character for which this style is known. The style is still evolving, but this style is essentially a smoother, hazier, juicier American IPA. In this context, ‘juicy’ refers to a mental impression of fruit juice or eating fresh, fully ripe fruit. Heavy examples suggestive of milkshakes, creamsicles, or fruit smoothies are beyond this range; IPAs should always be drinkable. Haziness comes from the dry hopping regime, not suspended yeast, starch haze, set pectins, or other techniques; a hazy shine is desirable, not a cloudy, murky mess.','brewStyleLink' => 'http://dev.bjcp.org/beer-styles/21b-specialty-ipa-new-england-ipa/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'bitter, craft-style, pale-color, high-strength, hoppy, ipa-family, north-america, specialty-family, top-fermented','brewStyleComEx' => 'Hill Farmstead Susan, Other Half Green Diamonds Double IPA, Tired Hands Alien Church, Tree House Julius, Trillium Congress Street, WeldWerks Juicy Bits','brewStyleEntry' => 'Entrant MUST specify a strength (session: 3.0-5.0%, standard: 5.0-7.5%, double: 7.5-9.5%).');
	if ($db_conn->insert ($update_table, $data)) $v21130_update .= "<li>New England IPA style added.</li>";
	else {
		$v21130_update .= "<li>New England IPA style NOT added. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("PR","X1","Dorada Pampeana","BJCP2015")) {

	$data = array('brewStyleGroup' => 'PR','brewStyleNum' => 'X1','brewStyle' => 'Dorada Pampeana','brewStyleCategory' => 'Provisional Styles','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.042','brewStyleOGMax' => '1.054','brewStyleFG' => '1.009','brewStyleFGMax' => '1.013','brewStyleABV' => '4.3','brewStyleABVMax' => '5.5','brewStyleIBU' => '15','brewStyleIBUMax' => '22','brewStyleSRM' => '3','brewStyleSRMMax' => '5','brewStyleType' => '1','brewStyleInfo' => 'At the beginning argentine homebrewers were very limited: there wasn\'t extract - they could use only pils malt, Cascade hops and dry yeast, commonly Nottingham, Windsor or Safale. With these ingredients, Argentine brewers developed a specific version of Blond Ale, named Dorada Pampeana. Ingredients: usually only pale or pils malt, although may include low rates of caramelized malt. Commonly Cascade hops. Clean American yeast, slightly fruity British or Kölsch, usually packaged in cold.','brewStyleLink' => 'http://dev.bjcp.org/beer-styles/x1-dorada-pampeana/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => NULL,'brewStyleComEx' => NULL,'brewStyleEntry' => NULL);
	if ($db_conn->insert ($update_table, $data)) $v21130_update .= "<li>Dorada Pampeana style added.</li>";
	else {
		$v21130_update .= "<li>Dorada Pampeana style NOT added. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("PR","X2","IPA Argenta","BJCP2015")) {

	$data = array('brewStyleGroup' => 'PR','brewStyleNum' => 'X2','brewStyle' => 'IPA Argenta','brewStyleCategory' => 'Provisional Styles','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.055','brewStyleOGMax' => '1.065','brewStyleFG' => '1.008','brewStyleFGMax' => '1.015','brewStyleABV' => '5.0','brewStyleABVMax' => '6.5','brewStyleIBU' => '35','brewStyleIBUMax' => '60','brewStyleSRM' => '6','brewStyleSRMMax' => '15','brewStyleType' => '1','brewStyleInfo' => 'A decidedly hoppy and bitter, refreshing, and moderately strong Argentine pale ale. The clue is drinkability without harshness and best balance. An Argentine version of the historical English style, developed in 2013 from Somos Cerveceros Association meetings, when its distinctive characteristics were defined. Different from an American IPA in that it is brewed with wheat and using Argentine hops (Cascade, Mapuche and Nugget are typical, although Spalt, Victoria or Bullion may be used to add complexity), with its unique flavor and aroma characteristics. Based on a citrus (from Argetine hops) and wheat pairing idea, like in a Witbier. Low amounts of wheat are similar to a Kölsch grist, as is some fruitiness from fermentation.','brewStyleLink' => 'http://dev.bjcp.org/beer-styles/x2-ipa-argenta/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => NULL,'brewStyleComEx' => 'Antares Ipa Argenta, Kerze Ipa Argenta.','brewStyleEntry' => NULL);
	if ($db_conn->insert ($update_table, $data)) $v21130_update .= "<li>IPA Argenta style added.</li>";
	else {
		$v21130_update .= "<li>IPA Argenta style NOT added. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("PR","X3","Italian Grape Ale","BJCP2015")) {

	$data = array('brewStyleGroup' => 'PR','brewStyleNum' => 'X3','brewStyle' => 'Italian Grape Ale','brewStyleCategory' => 'Provisional Styles','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.043','brewStyleOGMax' => '1.090','brewStyleFG' => '1.007','brewStyleFGMax' => '1.015','brewStyleABV' => '4.8','brewStyleABVMax' => '10','brewStyleIBU' => '10','brewStyleIBUMax' => '30','brewStyleSRM' => '5','brewStyleSRMMax' => '30','brewStyleType' => '1','brewStyleInfo' => 'A sometimes refreshing, sometimes more complex Italian ale characterized by different varieties of grapes.','brewStyleLink' => 'http://dev.bjcp.org/beer-styles/x3-italian-grape-ale/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => NULL,'brewStyleComEx' => 'Montegioco Tibir, Montegioco Open Mind, Birranova Moscata, LoverBeer BeerBera, Loverbeer D\'uvaBeer, Birra del Borgo Equilibrista, Barley BB10, Barley BBevò, Cudera, Pasturana Filare!, Gedeone PerBacco! Toccalmatto Jadis, Rocca dei Conti Tarì Giacchè','brewStyleEntry' => NULL);
	if ($db_conn->insert ($update_table, $data)) $v21130_update .= "<li>Italian Grape Ale style added.</li>";
	else {
		$v21130_update .= "<li>Italian Grape Ale style NOT added. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("PR","X4","Catharina Sour","BJCP2015")) {

	$data = array('brewStyleGroup' => 'PR','brewStyleNum' => 'X4','brewStyle' => 'Catharina Sour','brewStyleCategory' => 'Provisional Styles','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.039','brewStyleOGMax' => '1.048','brewStyleFG' => '1.002','brewStyleFGMax' => '1.008','brewStyleABV' => '4.0','brewStyleABVMax' => '5.5','brewStyleIBU' => '2','brewStyleIBUMax' => '68','brewStyleSRM' => '2','brewStyleSRMMax' => '7','brewStyleType' => '1','brewStyleInfo' => 'A light and refreshing wheat ale with a clean lactic sourness that is balanced by a fresh fruit addition. The low bitterness, light body, moderate alcohol content, and moderately high carbonation allow the flavor and aroma of the fruit to be the primary focus of the beer. The fruit is often, but not always, tropical in nature. This beer is stronger than a Berliner Weiss and typically features fresh fruit. The kettle souring method allows for fast production of the beer, so this is typically a present-use style. It may be bottled or canned, but it should be consumed while fresh.','brewStyleLink' => 'http://dev.bjcp.org/beer-styles/x4-catharina-sour/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '1','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'craft-style, fruit, sour, specialty-beer','brewStyleComEx' => 'Itajahy Catharina Araca Sour, Blumenau Catharina Sour Sun of a Peach, Lohn Bier Catharina Sour Jaboticaba, Liffey Coroa Real, UNIKA Tangerina, Armada Daenerys.','brewStyleEntry' => 'Entrant must specify the types of fresh fruit(s) used.');
	if ($db_conn->insert ($update_table, $data)) $v21130_update .= "<li>Catharina Sour style added.</li>";
	else {
		$v21130_update .= "<li>Catharina Sour style NOT added. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_new_style("PR","X5","New Zealand Pilsner","BJCP2015")) {

	$data = array('brewStyleGroup' => 'PR','brewStyleNum' => 'X5','brewStyle' => 'New Zealand Pilsner','brewStyleCategory' => 'Provisional Styles','brewStyleVersion' => 'BJCP2015','brewStyleOG' => '1.044','brewStyleOGMax' => '1.046','brewStyleFG' => '1.009','brewStyleFGMax' => '1.014','brewStyleABV' => '4.5','brewStyleABVMax' => '5.8','brewStyleIBU' => '25','brewStyleIBUMax' => '45','brewStyleSRM' => '2','brewStyleSRMMax' => '7','brewStyleType' => '1','brewStyleInfo' => 'A pale, dry, golden-colored, cleanly-fermented beer showcasing the characteristic tropical, citrusy, fruity, grassy New Zealand-type hops. Medium body, soft mouthfeel, and smooth palate and finish, with a neutral to bready malt base provide the support for this very drinkable, refreshing, hop-forward beer.','brewStyleLink' => 'http://dev.bjcp.org/beer-styles/x5-new-zealand-pilsner/','brewStyleActive' => 'Y','brewStyleOwn' => 'bcoe','brewStyleReqSpec' => '0','brewStyleStrength' => '0','brewStyleCarb' => '0','brewStyleSweet' => '0','brewStyleTags' => 'bitter, pale-color, standard-strength, bottom-fermented, hoppy, pilsner-family, lagered, craft-style, pacific','brewStyleComEx' => 'Croucher New Zealand Pilsner, Emerson’s Pilsner, Liberty Halo Pilsner, Panhead Port Road Pilsner, Sawmill Pilsner, Tuatara Mot Eureka','brewStyleEntry' => NULL); 
	if ($db_conn->insert ($update_table, $data)) $v21130_update .= "<li>New Zealand Pilsner style added.</li>";
	else {
		$v21130_update .= "<li>New Zealand Pilsner style NOT added. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

$update_table = $styles_db_table;
$style_type_convert = array(
	'Lager' => 1,
	'Ale' => 1,
	'Mixed' => 1,
	'Cider' => 2,
	'Mead' => 3
);

foreach ($style_type_convert as $key => $value) {

	$data = array('brewStyleType' => $value);
	$db_conn->where ('brewStyleType', $key);
	if ($db_conn->update ($update_table, $data)) $v21130_update .= "<li>Style type ".$key." updated.</li>";
	else {
		$v21130_update .= "<li>Style type ".$key." NOT updated. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!$setup_running) $v21130_update .= "</ul>";

$this_update_version_block = $versions['2.1.13.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v21130)) $output_run_update .= $v21130_update;

/**
 * ----------------------------------------------- 2.1.14 ----------------------------------------------
 * Pro-Am indication. Change brewerJudgeBOS to brewerProAm
 * -----------------------------------------------------------------------------------------------------
 */

$error_count_before_v21140 = $error_count;
$v21140_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v21140_update .= "<p>";
	$v21140_update .= "<strong>Version 2.1.14.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.13.0") $v21140_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v21140_update .= "</p>";
}

elseif ($update_running) {
	$v21140_update .= "<h4>Version 2.1.14</h4>";
}

// Begin version unordered list
if (!$setup_running) $v21140_update .= "<ul>";

$update_counter = 0;

if (check_update("brewerJudgeBOS", $prefix."brewer")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewerJudgeBOS` `brewerProAm` TINYINT(2) NULL DEFAULT NULL",$prefix."brewer");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v21140_update .= "<li>Previous pro-am column added in the brewer table.</li>";
	else {
		$v21140_update .= "<li class=\"text-danger\">Previous pro-am indicator column NOT added in the brewer table.</li>";
		$error_count++;
	}

}

if (isset($row_current_prefs['prefsStyleSet'])) {

	$update_counter += 1;

	$update_table = $styles_db_table;
	$data = array('brewStyleVersion' => $row_current_prefs['prefsStyleSet']);
	$db_conn->where ('brewStyleOwn', 'custom');
	if ($db_conn->update ($update_table, $data)) $v21140_update .= "<li>Custom styles updated to currently chosen style set.</li>";
	else {
		$v21140_update .= "<li>Custom styles NOT updated to currently chosen style set. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (($update_counter == 0) && (!$setup_running)) $v21140_update .= "<li>No updates necessary.</li>";
if (!$setup_running) $v21140_update .= "</ul>";

$this_update_version_block = $versions['2.1.14.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v21140)) $output_run_update .= $v21140_update;


/**
 * ----------------------------------------------- 2.1.15 ----------------------------------------------
 * Make sure that the Scoresheet Upload File Names preference is set to J if not set.
 * Change incorrect BJCP name for style 17A (from English Strong Ale to British Strong Ale)
 * -----------------------------------------------------------------------------------------------------
 */

$error_count_before_v21150 = $error_count;
$v21150_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v21150_update .= "<p>";
	$v21150_update .= "<strong>Version 2.1.15.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.14.0") $v21150_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v21150_update .= "</p>";
}

elseif ($update_running) {
	$v21150_update .= "<h4>Version 2.1.15</h4>";
}

// Begin version unordered list
if (!$setup_running) $v21150_update .= "<ul>";

if ((empty($row_current_prefs['prefsDisplaySpecial'])) || (!isset($row_current_prefs['prefsDisplaySpecial']))) {
	
	$update_table = $prefix."preferences";
	$data = array('prefsDisplaySpecial' => 'J');
	if ($db_conn->update ($update_table, $data)) $v21150_update .= "<li>Uploaded scoresheet preferences updated (were not set).</li>";
	else {
		$v21150_update .= "<li>Uploaded scoresheet preferences NOT updated. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

$update_table = $styles_db_table;
$data = array('brewStyle' => 'British Strong Ale');
$db_conn->where ('brewStyle', 'English Strong Ale');
$db_conn->where ('brewStyleVersion', 'BJCP2015');
if ($db_conn->update ($update_table, $data)) $v21150_update .= "<li>British Strong Ale name corrected in styles table.</li>";
else {
	$v21150_update .= "<li>British Strong Ale name NOT corrected in styles table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

if (!$setup_running) $v21150_update .= "</ul>";

$this_update_version_block = $versions['2.1.15.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v21150)) $output_run_update .= $v21150_update;

/**
 * ----------------------------------------------- 2.1.19 ----------------------------------------------
 * Change mis-spelled BJCP name for Speciality Fruit Beer style
 * -----------------------------------------------------------------------------------------------------
 */

$error_count_before_v21190 = $error_count;
$v21190_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v21190_update .= "<p>";
	$v21190_update .= "<strong>Version 2.1.19.0 Updates</strong>";
	if (($row_pv['version'] == "2.1.15.0") || ($row_pv['version'] == "2.1.16.0") || ($row_pv['version'] == "2.1.17.0") || ($row_pv['version'] == "2.1.18.0")) $v21190_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v21190_update .= "</p>";
}

elseif ($update_running) {
	$v21190_update .= "<h4>Version 2.1.19</h4>";
}

// Begin version unordered list
if (!$setup_running) $v21190_update .= "<ul>";

$update_table = $styles_db_table;
$data = array('brewStyle' => 'Specialty Fruit Beer');
$db_conn->where ('brewStyle', 'Speciality Fruit Beer');
$db_conn->where ('brewStyleVersion', 'BJCP2015');
if ($db_conn->update ($update_table, $data)) $v21190_update .= "<li>Specialty Fruit Beer name corrected in styles table.</li>";
else {
	$v21190_update .= "<li>Specialty Fruit Beer name NOT corrected in styles table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

$update_table = $prefix."brewing";
$data = array('brewStyle' => 'Specialty Fruit Beer');
$db_conn->where ('brewStyle', 'Speciality Fruit Beer');
if ($db_conn->update ($update_table, $data)) $v21190_update .= "<li>All Specialty Fruit Beer names corrected in brewing table.</li>";
else {
	$v21190_update .= "<li>All Specialty Fruit Beer names NOT corrected in brewing table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

/**
 * ----------------------------------------------- 2.1.19 ----------------------------------------------
 * Change prefsTimeZone column to FLOAT to accomodate fractional time zone numbers
 * Reported to GitHub https://github.com/geoffhumphrey/brewcompetitiononlineentry/issues/1150
 * -----------------------------------------------------------------------------------------------------
 */

$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsTimeZone` `prefsTimeZone` FLOAT NULL DEFAULT NULL;", $prefix."preferences");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v21190_update .= "<li>prefsTimeZone DB column altered to FLOAT to accommodate fractional time zone numbers.</li>";
else {
	$v21190_update .= "<li class=\"text-danger\">prefsTimeZone DB column NOT altered to FLOAT to accomodate fractional time zone numbers.</li>";
	$error_count++;
}

/**
 * ----------------------------------------------- 2.1.19 ----------------------------------------------
 * Add Australian Amateur Brewing Championship (AABC) styles to DB.
 * AABC Styles are largely based upon BJCP 2015, but are categorized differently.
 * As such, much of the following are duplicates of BJCP 2015.
 * In a future release, only add the AABC-specific styles and reference BJCP 2015 already in place.
 * Requested via GitHub 
 * @see https://github.com/geoffhumphrey/brewcompetitiononlineentry/issues/1153
 * -----------------------------------------------------------------------------------------------------
 */

$aabc_styles_present = FALSE;
if (!check_new_style("01","01","Light Australian Lager [AABC]","AABC")) include (UPDATE.'styles_aabc_update.php');

/**
 * ----------------------------------------------- 2.1.19 ----------------------------------------------
 * Update BA Styles for 2019 and 2020
 * -----------------------------------------------------------------------------------------------------
 */

if (!check_new_style("11","174","Experimental India Pale Ale","BA")) include (UPDATE.'styles_ba_2020_update.php');

/**
 * Update all custom style brewStyleGroup columns to 35 or above 
 * (if not already).
 * First, search DB for custom styles with brewStyleGroup column 
 * values under 35,
 * Then, loop through the results to a) change the number in the 
 * styles table to the next available if over 35 and b) change 
 * any style numbers in the entries table to the new style number.
 */

/*
if (HOSTED) $query_cust_st = sprintf("SELECT id,brewStyleGroup FROM %s WHERE brewStyleOwn='custom' AND brewStyleGroup < 35 ORDER BY brewStyleGroup ASC", $prefix."styles");
else 
*/
$query_cust_st = sprintf("SELECT id,brewStyleGroup FROM %s WHERE brewStyleOwn='custom' AND brewStyleGroup < 35 ORDER BY brewStyleGroup ASC", $styles_db_table);
$rows_cust_st = $db_conn->rawQuery($query_cust_st);
$totalRows_cust_st = count($rows_cust_st);

if ($totalRows_cust_st > 0) {

	// Get the last custom style number if it's 35 or over
	/*
	if (HOSTED) $query_st_num = sprintf("SELECT brewStyleGroup FROM %s WHERE brewStyleOwn='custom' AND brewStyleGroup >= 35 ORDER BY brewStyleGroup DESC LIMIT 1", $prefix."styles");
	else
	*/
	$query_st_num = sprintf("SELECT brewStyleGroup FROM %s WHERE brewStyleOwn='custom' AND brewStyleGroup >= 35 ORDER BY brewStyleGroup DESC LIMIT 1", $styles_db_table);
	$row_st_num = $db_conn->rawQueryOne($query_st_num);

	if ($row_st_num !== null) $new_style_number = $row_st_num['brewStyleGroup'];
	else $new_style_number = 35;

	foreach ($rows_cust_st as $row_cust_st) {

		/*
		if (HOSTED) $update_table = $prefix."styles";
		else
		*/
		$update_table = $styles_db_table;
		$data = array('brewStyleGroup' => $new_style_number);
		$db_conn->where ('id', $row_cust_st['id']);
		if ($db_conn->update ($update_table, $data)) $new_style_number++;

	}

}
	
/**
 * Update all custom style types ids to greater than 15 (if not already)
 * This reserves 1-15 for system use.
 */

$old_style_types = array(
    "Beer" => "1",
    "Cider" => "2",
    "Mead" => "3",
    "Mead/Cider" => "4"
);

$new_style_types = array(
    "Wine" => "5",
    "Rice Wine" => "6",
    "Spirits" => "7",
    "Kombucha" => "8",
    "Pulque" => "9"
);

$all_style_types = array_merge($old_style_types,$new_style_types);

// First, gather current state of the style types table into an array to use later
$query_current_st = sprintf("SELECT * FROM %s ORDER BY id ASC",$prefix."style_types");
$rows_current_st = $db_conn->rawQuery($query_current_st);

$sql = sprintf("TRUNCATE %s",$prefix."style_types");
$result = $db_conn->rawQuery($sql);

$update_table = $prefix."style_types";
$data = array(
	array(
		'id' => 1,
		'styleTypeName' => 'Beer',
		'styleTypeOwn' => 'bcoe',
		'styleTypeBOS' => 'N',
		'styleTypeBOSMethod' => 1
	),
	array(
		'id' => 2,
		'styleTypeName' => 'Cider',
		'styleTypeOwn' => 'bcoe',
		'styleTypeBOS' => 'N',
		'styleTypeBOSMethod' => 1
	),
	array(
		'id' => 3,
		'styleTypeName' => 'Mead',
		'styleTypeOwn' => 'bcoe',
		'styleTypeBOS' => 'N',
		'styleTypeBOSMethod' => 1
	),
	array(
		'id' => 4,
		'styleTypeName' => 'Mead/Cider',
		'styleTypeOwn' => 'bcoe',
		'styleTypeBOS' => 'N',
		'styleTypeBOSMethod' => 1
	)
);
if ($db_conn->insertMulti($update_table, $data)) $v21190_update .= "<li>Legacy core style types reconstructed.</li>";
else $v21190_update .= "<li>Legacy core style types NOT reconstructed. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";

// Add the new style types by looping through the array
foreach ($new_style_types as $key => $value) {

    $update_table = $prefix."style_types";
    $data = array(
    	'id' => $value,
    	'styleTypeName' => $key,
		'styleTypeOwn' => 'bcoe',
		'styleTypeBOS' => 'N',
		'styleTypeBOSMethod' => 1
    );
    if ($db_conn->insert ($update_table, $data)) $v21190_update .= "<li>".$key." style type added.</li>";
	else {
		$v21190_update .= "<li>".$key." style type NOT added. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

$sql = sprintf("ALTER TABLE %s AUTO_INCREMENT = 16;", $prefix."style_types");
$result = $db_conn->rawQuery($sql);

/**
 * Finally, add the remaining custom styles to the table.
 * If one matches a core style type, update the styles table 
 * with the new relational id.
 * If it does not match, add it to the table, query the table
 * for the new id and update the corresponding relational id 
 * in the styles table.
 */

foreach ($rows_current_st as $row_current_st) {

    // Check against new style types array that was just added
    // If the key exists, update the styles table with the new id
    if (array_key_exists($row_current_st['styleTypeName'], $all_style_types)) {

        // Only worry about any style types that were custom in the "old state"
        if ($row_current_st['id'] > 4) {

            /*
            if (HOSTED) $update_table = $prefix."styles";
            else 
            */
            $update_table = $styles_db_table;
			$data = array('brewStyleType' => $all_style_types[$row_current_st['styleTypeName']]);
			$db_conn->where ('brewStyleType', $row_current_st['id']);
			if ($db_conn->update ($update_table, $data)) $v21190_update .= "<li>".$all_style_types[$row_current_st['styleTypeName']]." Style Type reassigned in Styles table.</li>";
			else {
				$v21190_update .= "<li>".$all_style_types[$row_current_st['styleTypeName']]." Style Type NOT reassigned in Styles table. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
				$error_count++;
			}

        }

        $update_table = $prefix."style_types";
		$data = array('styleTypeBOS' => $row_current_st['styleTypeBOS'], 'styleTypeBOSMethod' => $row_current_st['styleTypeBOSMethod']);
		$db_conn->where ('styleTypeName', $row_current_st['styleTypeName']);
		if ($db_conn->update ($update_table, $data)) $v21190_update .= "<li>".$row_current_st['styleTypeName']." Style Type reassigned.</li>";
		else {
			$v21190_update .= "<li>".$row_current_st['styleTypeName']." Style Type NOT reassigned. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
			$error_count++;
		}

    }

    // If not, add the style type to table
    // Then, query the table for the new id
    // Finally, update the styles table with the new relational id
    else {

    	$update_table = $prefix."style_types";
		$data = array(
			'styleTypeName' => $row_current_st['styleTypeName'],
			'styleTypeOwn' => 'custom',
			'styleTypeBOS' => $row_current_st['styleTypeBOS'], 
			'styleTypeBOSMethod' => $row_current_st['styleTypeBOSMethod']
		);
		if ($db_conn->insert ($update_table, $data)) $v21190_update .= "<li>".$row_current_st['styleTypeName']." Style Type reassigned.</li>";
		else {
			$v21190_update .= "<li>".$row_current_st['styleTypeName']." Style Type NOT reassigned. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
			$error_count++;
		}

        $query_new_st = sprintf("SELECT id FROM %s ORDER BY id DESC LIMIT 1",$prefix."style_types");
        $row_new_st = $db_conn->rawQueryOne($query_new_st);

        /*
        if (HOSTED) $update_table = $prefix."styles";
        else 
        */
        $update_table = $styles_db_table;
		$data = array('brewStyleType' => $row_new_st['id']);
		$db_conn->where ('brewStyleType', $row_current_st['styleTypeName']);
		if ($db_conn->update ($update_table, $data)) $v21190_update .= "<li>".$row_current_st['styleTypeName']." Style Type relational id updated in styles table.</li>";
		else {
			$v21190_update .= "<li>".$row_current_st['styleTypeName']." Style Type relational id NOT updated in styles table. <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></li>";
			$error_count++;
		}

    }

}

/**
 * ----------------------------------------------- 2.1.19 ----------------------------------------------
 * Make sure all judging numbers are converted to lower case. Report from GitHub:
 * @see https://github.com/geoffhumphrey/brewcompetitiononlineentry/issues/1145
 * Makes sure all judging numbers that employ alpha characters can be matched up with 
 * corresponding uploaded scoresheets.
 * -----------------------------------------------------------------------------------------------------
 */

$sql = sprintf("UPDATE %s SET brewJudgingNumber = LOWER(brewJudgingNumber)", $prefix."brewing");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v21190_update .= "<li>All alpha-numeric judging numbers converted to lower case.</li>";
else {
	$v21190_update .= "<li class=\"text-danger\">All alpha-numeric judging numbers NOT converted to lower case.</li>";
	$error_count++;
}

if (!$setup_running) $v21190_update .= "</ul>";

$this_update_version_block = $versions['2.1.19.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v21190)) $output_run_update .= $v21190_update;

/**
 * ----------------------------------------------- 2.2.0 ---------------------------------------------
 * Provide options for judging session type and end date. Rename current unused 
 * column judgingTime.
 * Helpful for comps that want to hold virtual or distributed judging sessions 
 * over a period of days.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2200 = $error_count;
$v2200_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2200_update .= "<p>";
	$v2200_update .= "<strong>Version 2.2.0.0 Updates</strong>";
	if ($row_pv['version'] == "2.1.19.0") $v2200_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v2200_update .= "</p>";
}

elseif ($update_running) {
	$v2200_update .= "<h4>Version 2.2.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2200_update .= "<ul>";

$update_counter = 0;

if (check_update("judgingTime", $prefix."judging_locations")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` CHANGE `judgingTime` `judgingDateEnd` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."judging_locations");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2200_update .= "<li>The judgingDateEnd column was added to the judging_locations table.</li>";
	else {
		$v2200_update .= "<li class=\"text-danger\">The judgingDateEnd column was NOT added to the judging_locations table.</li>";
		$error_count++;
	}

	$update_table = $prefix."judging_locations";
	$data = array('judgingDateEnd' => NULL);
	if ($db_conn->update ($update_table, $data)) $v2200_update .= "<li>The judgingDateEnd value was set.</li>";
	else {
		$v2200_update .= "<li>The judgingDateEnd value was NOT set. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_update("judgingLocType", $prefix."judging_locations")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` ADD `judgingLocType` TINYINT(2) NULL DEFAULT NULL AFTER `id`;", $prefix."judging_locations");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2200_update .= "<li>The judgingLocType column was added to the judging_locations table.</li>";
	else {
		$v2200_update .= "<li class=\"text-danger\">The judgingLocType column was NOT added to the judging_locations table.</li>";
		$error_count++;
	}

	$update_table = $prefix."judging_locations";
	$data = array('judgingLocType' => 0);
	if ($db_conn->update ($update_table, $data)) $v2200_update .= "<li>The judgingLocType value was set for all judging locations.</li>";
	else {
		$v2200_update .= "<li>The judgingLocType value was NOT set for all judging locations. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

/**
 * ----------------------------------------------- 2.2.0 ---------------------------------------------
 * Provide new columns to enable the use of Tables Planning Mode.
 * Helpful for admins who wish to plan tables and assignments prior to 
 * entry sorting.
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_update("assignPlanning", $prefix."judging_assignments")) {

	$update_counter += 1;
	
	$sql = sprintf("ALTER TABLE `%s` ADD `assignPlanning` TINYINT(1) NULL;",$prefix."judging_assignments");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2200_update .= "<li>The assignPlanning column was added to the judging_assignments table.</li>";
	else {
		$v2200_update .= "<li class=\"text-danger\">The assignPlanning column was NOT added to the judging_assignments table.</li>";
		$error_count++;
	}

}

if (!check_update("flightPlanning", $prefix."judging_flights")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` ADD `flightPlanning` TINYINT(1) NULL;",$prefix."judging_flights");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2200_update .= "<li>The flightPlanning column was added to the judging_flights table.</li>";
	else {
		$v2200_update .= "<li class=\"text-danger\">The flightPlanning column was NOT added to the judging_flights table.</li>";
		$error_count++;
	}

}

if (!check_update("jPrefsTablePlanning", $prefix."judging_preferences")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` ADD `jPrefsTablePlanning` TINYINT(1) NULL;",$prefix."judging_preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2200_update .= "<li>The jPrefsTablePlanning column was added to the judging_preferences table.</li>";
	else {
		$v2200_update .= "<li class=\"text-danger\">The jPrefsTablePlanning column was NOT added to the judging_preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEmailCC", $prefix."preferences")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsEmailCC` TINYINT(1) NULL DEFAULT NULL AFTER `prefsEmailRegConfirm`;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2200_update .= "<li>The prefsEmailCC column was added to the preferences table.</li>";
	else {
		$v2200_update .= "<li class=\"text-danger\">The prefsEmailCC column was NOT added to the preferences table.</li>";
		$error_count++;
	}

	$update_table = $prefix."preferences";
	$data = array('prefsEmailCC' => 0);
	if ($db_conn->update ($update_table, $data)) $v2200_update .= "<li>The prefsEmailCC value was set to 0 (disabled).</li>";
	else {
		$v2200_update .= "<li>The prefsEmailCC value was NOT set to 0. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

/**
 * ----------------------------------------------- 2.2.0 ---------------------------------------------
 * Add the winner display method for Archives.
 * Add display winners on past winners list toggle preference for Archives.
 * -- Both allow for display of past winners from archived db tables.
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_update("archiveWinnerMethod", $prefix."archive")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` ADD `archiveWinnerMethod` tinyint(1) NULL DEFAULT NULL COMMENT 'Method comp uses to choose winners: 0=by table; 1=by category; 2=by sub-category';",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2200_update .= "<li>The archiveWinnerMethod column was added to the archive table.</li>";
	else {
		$v2200_update .= "<li class=\"text-danger\">The archiveWinnerMethod column was NOT added to the archive table.</li>";
		$error_count++;
	}

	$update_table = $prefix."archive";
	$data = array('archiveWinnerMethod' => 0);
	if ($db_conn->update ($update_table, $data)) $v2200_update .= "<li>The archiveWinnerMethod value was set to 0.</li>";
	else {
		$v2200_update .= "<li>The archiveWinnerMethod value was NOT set to 0. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

if (!check_update("archiveDisplayWinners", $prefix."archive")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` ADD `archiveDisplayWinners` char(1) NULL DEFAULT NULL;",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2200_update .= "<li>The archiveDisplayWinners column was added to the archive table.</li>";
	else {
		$v2200_update .= "<li class=\"text-danger\">The archiveDisplayWinners column was NOT added to the archive table.</li>";
		$error_count++;
	}

	$update_table = $prefix."archive";
	$data = array('archiveDisplayWinners' => 'N');
	if ($db_conn->update ($update_table, $data)) $v2200_update .= "<li>The archiveDisplayWinners value was set to No.</li>";
	else {
		$v2200_update .= "<li>The archiveDisplayWinners value was NOT set to No. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

}

/** 
 * Get all of the archive suffix records.
 * Check if all necessary DB tables are present for each suffix.
 * If not, add them.
 */

$query_archive = sprintf("SELECT archiveSuffix FROM %s",$prefix."archive");
$rows_archive = $db_conn->rawQuery($query_archive);
$totalRows_archive = count($rows_archive);

$tables_array = array(
	$prefix."brewing", 
	$prefix."judging_assignments", 
	$prefix."judging_flights", 
	$prefix."judging_scores", 
	$prefix."judging_scores_bos", 
	$prefix."judging_tables", 
	$prefix."staff",
	$prefix."brewer",
	$prefix."special_best_data",
	$prefix."special_best_info",
	$prefix."style_types",
	$prefix."users"
);

$archive_suffixes = array();

if ($totalRows_archive > 0) {

	foreach ($rows_archive as $row_archive) {

		// Sanitize before splicing into table identifiers below - archiveSuffix is admin-entered free text.
		$row_archive['archiveSuffix'] = preg_replace("/[^a-zA-Z0-9]+/", "", $row_archive['archiveSuffix']);

		$archive_suffixes[] = $row_archive['archiveSuffix'];

		foreach ($tables_array as $table) {

			$table_archive = $table."_".$row_archive['archiveSuffix'];

			if (!check_setup($table_archive,$database)) {

				$sql = sprintf("CREATE TABLE %s LIKE %s;",$table_archive,$table);
				$result = $db_conn->rawQuery($sql);
				if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>Archive table %s created.</li>",$table_archive);
				else {
					$v2200_update .= sprintf("<li class=\"text-danger\">Archive table %s NOT created.</li>",$table_archive);
					$error_count++;
				}

				$sql = sprintf("TRUNCATE TABLE %s;",$table_archive);
				$result = $db_conn->rawQuery($sql);
				if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>Archive table %s truncated.</li>",$table_archive);
				else {
					$v2200_update .= sprintf("<li class=\"text-danger\">Archive table %s NOT truncated.</li>",$table_archive);
					$error_count++;
				}

			}

			if ($table_archive == $brewer_db_table."_".$row_archive['archiveSuffix']) {

				if (!check_update("brewerJudgeMead",$brewer_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewerJudgeMead` char(1) NULL DEFAULT NULL;",$brewer_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewerJudgeMead column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewerJudgeMead column NOT added to the %s archive table.</li>",$table_archive);
						$error_count++;
					}

				}

				if (!check_update("brewerBreweryName",$brewer_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewerBreweryName` varchar(255) NULL DEFAULT NULL;",$brewer_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
						if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewerBreweryName column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewerBreweryName column NOT added to the %s archive table. </li>",$table_archive);
						$error_count++;
					}

				}

				if (!check_update("brewerProAm",$brewer_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewerProAm` tinyint(1) NULL DEFAULT NULL;",$brewer_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewerProAm column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewerProAm column NOT added to the %s archive table.</li>",$table_archive);
						$error_count++;
					}

				}

				if (!check_update("brewerDiscount",$brewer_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewerDiscount` char(1) NULL DEFAULT NULL;",$brewer_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewerDiscount column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewerDiscount column NOT added to the %s archive table.</li>",$table_archive);
						$error_count++;
					}

				}

			}

			if ($table_archive == $brewing_db_table."_".$row_archive['archiveSuffix']) {

				$update_table = $brewing_db_table."_".$row_archive['archiveSuffix'];
				$data = array('brewStyle' => 'Czech Premium Pale Lager');
				$db_conn->where ('brewStyle', 'Czech Premimum Pale Lager');
				if ($db_conn->update ($update_table, $data)) $v2200_update .= "<li>Corrected Czech Premium Pale Lager name in brewing table.</li>";
				else {
					$v2200_update .= "<li>Correction of Czech Premium Pale Lager failed in brewing table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
					$error_count++;
				}

				$update_table = $brewing_db_table."_".$row_archive['archiveSuffix'];
				$data = array('brewStyle' => 'British Golden Ale');
				$db_conn->where ('brewStyle', 'English Golden Ale');
				if ($db_conn->update ($update_table, $data)) $v2200_update .= "<li>Corrected British Golden Ale name in archive ".$row_archive['archiveSuffix']." brewing table.</li>";
				else {
					$v2200_update .= "<li>Correction of British Golden Ale failed in archive ".$row_archive['archiveSuffix']." brewing table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
					$error_count++;
				}

				if (!check_update("brewJudgingNumber",$brewing_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewJudgingNumber` char(1) NULL DEFAULT NULL;",$brewing_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewJudgingNumber column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewJudgingNumber column NOT added to the %s archive table.</li>",$table_archive);
						$error_count++;
					}

				}

				if (!check_update("brewStaffNotes",$brewing_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewStaffNotes` char(1) NULL DEFAULT NULL;",$brewing_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewStaffNotes column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewStaffNotes column NOT added to the %s archive table.</li>",$table_archive);
						$error_count++;
					}

				}

				if (!check_update("brewAdminNotes",$brewing_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewAdminNotes` char(1) NULL DEFAULT NULL;",$brewing_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewAdminNotes column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewAdminNotes column NOT added to the %s archive table.</li>",$table_archive);
						$error_count++;
					}

				}

				if (!check_update("brewPossAllergens",$brewing_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewPossAllergens` char(1) NULL DEFAULT NULL;",$brewing_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewPossAllergens column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewPossAllergens column NOT added to the %s archive table.</li>",$table_archive);
						$error_count++;
					}

				}

				if (!check_update("brewJudgingNumber",$brewing_db_table."_".$row_archive['archiveSuffix'])) {

					$sql = sprintf("ALTER TABLE `%s` ADD `brewJudgingNumber` char(1) NULL DEFAULT NULL;",$brewing_db_table."_".$row_archive['archiveSuffix']);
					$result = $db_conn->rawQuery($sql);
					if ($db_conn->getLastErrno() === 0) $v2200_update .= sprintf("<li>The brewJudgingNumber column added to the %s archive table.</li>",$table_archive);
					else {
						$v2200_update .= sprintf("<li class=\"text-danger\">The brewJudgingNumber column NOT added to the %s archive table.</li>",$table_archive);
						$error_count++;
					}

				}

			}

		}

		if (check_setup($prefix."judging_scores_".$row_archive['archiveSuffix'],$database)) {
			
			if (get_archive_count($prefix."judging_scores_".$row_archive['archiveSuffix']) > 0) {

				$sql = sprintf("UPDATE `%s` SET archiveDisplayWinners='Y' WHERE archiveSuffix='%s';", $prefix."archive",$row_archive['archiveSuffix']);

				$update_table = $prefix."archive";
				$data = array('archiveDisplayWinners' => 'Y');
				$db_conn->where ('archiveSuffix', $row_archive['archiveSuffix']);
				if ($db_conn->update ($update_table, $data)) $v2200_update .= "<li>Winner display for all archives set to Yes.</li>";
				else {
					$v2200_update .= "<li class=\"text-danger\">Winner display for all archives NOT set to Yes.</li>";
					$error_count++;
				}

        	}
		}

	}

	$v2200_update .= "<li>Cleaned up archive tables as necessary.</li>";

}

if (($update_counter == 0) && (!$setup_running)) $v2200_update .= "<li>No updates necessary.</li>";
if (!$setup_running) $v2200_update .= "</ul>";

$this_update_version_block = $versions['2.2.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2200)) $output_run_update .= $v2200_update;

/**
 * ----------------------------------------------- 2.3.0 ---------------------------------------------
 * Electronic scoresheets added to core.
 * Add a boolean preference to enable or disable them.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2300 = $error_count;
$v2300_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2300_update .= "<p>";
	$v2300_update .= "<strong>Version 2.3.0.0 Updates</strong>";
	if ($row_pv['version'] == "2.2.0.0") $v2300_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v2300_update .= "</p>";
}

elseif ($update_running) {
	$v2300_update .= "<h4>Version 2.3.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2300_update .= "<ul>";

$update_counter = 0;

if (!check_update("prefsEval", $prefix."preferences")) {

	$update_counter += 1;

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsEval` TINYINT(1) NULL DEFAULT NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2300_update .= "<li>The prefsEval column was added to the preferences table.</li>";
	else {
		$v2300_update .= "<li class=\"text-danger\">The prefsEval column was NOT added to the preferences table.</li>";
		$error_count++;
	}

	$update_table = $prefix."preferences";
	
	if (EVALUATION) $data = array('prefsEval' => 1);
	else $data = array('prefsEval' => 0);
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v2300_update .= "<li>The prefsEval column value was set.</li>";
	else {
		$v2300_update .= "<li>The prefsEval column value was NOT set. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

	if (EVALUATION) $_SESSION['prefsEval'] = 1;
	else $_SESSION['prefsEval'] = 0;

}

if (($update_counter == 0) && (!$setup_running)) $v2300_update .= "<li>No updates necessary.</li>";
if (!$setup_running) $v2300_update .= "</ul>";

$this_update_version_block = $versions['2.3.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2300)) $output_run_update .= $v2300_update;

/**
 * ----------------------------------------------- 2.3.2 ---------------------------------------------
 * Require more info for Italian Grape Ale.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2320 = $error_count;
$v2320_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2320_update .= "<p>";
	$v2320_update .= "<strong>Version 2.3.2.0 Updates</strong>";
	if (($row_pv['version'] == "2.3.0.0") || ($row_pv['version'] == "2.3.1.0")) $v2320_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v2320_update .= "</p>";
}

elseif ($update_running) {
	$v2320_update .= "<h4>Version 2.3.2</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2320_update .= "<ul>";

$update_table = $styles_db_table;
$data = array('brewStyleReqSpec' => 1);
$db_conn->where ('brewStyleGroup', 'PR');
$db_conn->where ('brewStyleNum', 'X3');
$db_conn->where ('brewStyleVersion', 'BJCP2015');
if ($db_conn->update ($update_table, $data)) $v2320_update .= "<li>Added more information requirement for Italian Grape Ale (PRX3).</li>";
else {
	$v2320_update .= "<li>More information requirement for Italian Grape Ale (PRX3) failed. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

if (!$setup_running) $v2320_update .= "</ul>";

$this_update_version_block = $versions['2.3.2.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2320)) $output_run_update .= $v2320_update;

/**
 * ----------------------------------------------- 2.4.0 ---------------------------------------------
 * Add BJCP 2021 Styles to styles table. 
 * Remove BJCP 2008 as an option, but first check to see if prefs are set to 2008.
 * If so, run conversion script to BJCP 2015.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2400 = $error_count;
$v2400_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2400_update .= "<p>";
	$v2400_update .= "<strong>Version 2.4.0.0 Updates</strong>";
	if ($row_pv['version'] == "2.3.2.0") $v2400_update .= "<br><em><span class=\"text-primary\">Your previous version was ".$row_pv['version'].". Your installation's updates begin here.</span></em>";
	$v2400_update .= "</p>";
}

elseif ($update_running) {
	$v2400_update .= "<h4>Version 2.4.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2400_update .= "<ul>";
	
/**
 * ----------------------------------------------- 2.4.0 ---------------------------------------------
 * Deprecate BJCP 2008 Styles
 * First, check to see what the current style set is. If it's BJCP 2008, 
 * run 2015 conversion scripts, change preferences to 2015.
 * ---------------------------------------------------------------------------------------------------
 */

if ((!empty($row_current_prefs)) && ($row_current_prefs['prefsStyleSet'] == "BJCP2008")) {
	
	include (LIB.'convert.lib.php');
	include (INCLUDES.'convert/convert_bjcp_2015.inc.php');

	$update_table = $prefix."preferences";
	$data = array('prefsStyleSet' => 'BJCP2015');
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v2400_update .= "<li>Changed style set to BJCP 2015 from BJCP 2008.</li>";

	$v2400_update .= "<li>The BJCP 2008 styles are deprecated and no longer valid for BJCP-sanctioned competions. All entries, judge preferences, etc. were converted to BJCP 2015.</li>";

}

/**
 * ----------------------------------------------- 2.4.0 --------------------------------------------- 
 * Remove BJCP 2008 Guidelines for hosted installations (no archiving available).
 * For proper display of archived data, the styles should be retained.
 * ---------------------------------------------------------------------------------------------------
 */

if (HOSTED) {
	$update_table = $styles_db_table;
	$db_conn->where ('brewStyleVersion', 'BJCP2008');
	$db_conn->where ('brewStyleOwn', 'bcoe');
	$result = $db_conn->delete ($update_table);
	if ($db_conn->getLastErrno() === 0) $v2400_update .= "<li>BJCP 2008 Styles were removed from the database.</li>";
	else {
		$v2400_update .= "<li class=\"text-danger\">The BJCP 2008 Styles were NOT removed.</li>";
		$error_count++;
	}
}

if (($section == "setup") || (!check_new_style("28","D","Straight Sour Beer","BJCP2021"))) include (UPDATE.'styles_bjcp_2021_update.php');

$sql = sprintf("ALTER TABLE `%s` MODIFY COLUMN `brewStyleGroup` VARCHAR(3) AFTER `id`;",$styles_db_table);
$result = $db_conn->rawQuery($sql);

if ($db_conn->getLastErrno() === 0) $v2400_update .= "<li>The brewStyleGroup column was moved after id in the styles table.</li>";
else {
	$v2400_update .= "<li class=\"text-danger\">The brewStyleGroup column was NOT moved after id in the styles table.</li>";
	$error_count++;
}

if (HOSTED) {
	$sql = sprintf("ALTER TABLE `%s` MODIFY COLUMN `brewStyleGroup` VARCHAR(3) AFTER `id`;", $prefix."styles");
	$result = $db_conn->rawQuery($sql);
}

$sql = sprintf("ALTER TABLE `%s` MODIFY COLUMN `brewStyleVersion` VARCHAR(20) AFTER `brewStyleCategory`;",$styles_db_table);
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v2400_update .= "<li>The brewStyleVersion column was moved after brewStyleCategory in the styles table.</li>";
else {
	$v2400_update .= "<li class=\"text-danger\">The brewStyleVersion column was NOT moved after brewStyleCategory in the styles table.</li>";
	$error_count++;
}

if (HOSTED) {
	$sql = sprintf("ALTER TABLE `%s` MODIFY COLUMN `brewStyleVersion` VARCHAR(20) AFTER `brewStyleCategory`;", $prefix."styles");
	$result = $db_conn->rawQuery($sql);
}

// Make sure evaluation table is present in the DB
require_once (EVALS.'install_eval_db.eval.php');

$v2400_update .= "<li>Added evaluation DB table - for use with Electronic Scoresheets.</li>";

/**
 * ----------------------------------------------- 2.4.0 ---------------------------------------------
 * Change incorrect English Golden Ale name to British Golden Ale style
 * Also added to archive update scripting above.
 * ---------------------------------------------------------------------------------------------------
 */

$update_table = $styles_db_table;
$data = array('brewStyle' => 'British Golden Ale');
$db_conn->where ('brewStyle', 'English Golden Ale');
$db_conn->where ('brewStyleVersion', 'BJCP2015');
if ($db_conn->update ($update_table, $data)) $v2400_update .= "<li>Corrected British Golden Ale name in styles table.</li>";
else {
	$v2400_update .= "<li>Correction of British Golden Ale failed in styles table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

$update_table = $prefix."brewing";
$data = array('brewStyle' => 'British Golden Ale');
$db_conn->where ('brewStyle', 'English Golden Ale');
if ($db_conn->update ($update_table, $data)) $v2400_update .= "<li>Corrected British Golden Ale name in brewing table.</li>";
else {
	$v2400_update .= "<li>Correction of British Golden Ale failed in brewing table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

if (!$setup_running) $v2400_update .= "</ul>";

$this_update_version_block = $versions['2.4.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2400)) $output_run_update .= $v2400_update;

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Hash security question responses for all users.
 * @see https://github.com/geoffhumphrey/brewcompetitiononlineentry/issues/1208
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2500 = $error_count;
$v2500_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2500_update .= "<p>";
	$v2500_update .= "<strong>Version 2.5.0.0 Updates</strong>";
	$v2500_update .= "</p>";
}

elseif ($update_running) {
	$v2500_update .= "<h4>Version 2.5.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2500_update .= "<ul>";

$query_security_resp = sprintf("SELECT id, userQuestionAnswer FROM `%s`",$prefix."users");
$rows_security_resp = $db_conn->rawQuery($query_security_resp);
$totalRows_security_resp = count($rows_security_resp);

$total_encrypted = 0;
$total_not_encrypted = 0;

if ($totalRows_security_resp > 0) {

	foreach ($rows_security_resp as $row_security_resp) {

		/**
		 * Fail safe to prevent double hashing of question
		 * response strings.
		 * Check if string length is less than 60 characters.
		 * If so, it is expected that the response string has 
		 * NOT been hashed.
		 */

		if (strlen($row_security_resp['userQuestionAnswer']) < 60) {

			$hasher_question = new PasswordHash(8, false);
			$hash_question = $hasher_question->HashPassword($row_security_resp['userQuestionAnswer']);

			$update_table = $prefix."users";
			$data = array('userQuestionAnswer' => $hash_question);
			$db_conn->where ('id', $row_security_resp['id']);
			if ($db_conn->update ($update_table, $data)) $total_encrypted += 1;
			else $total_not_encrypted += 1;

		}

	}

}

if ($total_encrypted > 0) $v2500_update .= "<li>".$total_encrypted." plain-text security question responses were hashed.</li>";
if ($total_not_encrypted > 0) $v2500_update .= "<li>".$total_not_encrypted." plain-text security question responses were NOT hashed.</li>";

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Entry recipe fields deprecated.
 * Remove admin ability to enable via UI.
 * Look for deprecated entry/bottle label printed forms in preferences.
 * If one is specified, change to bottle-label-only equivalent.
 * ---------------------------------------------------------------------------------------------------
 */

$v2500_update .= "<li>Recipe-related data collection is now deprecated. Removed entry recipe fields from UI.</li>";
// "3"/"4" were dropped from this list - they meant deprecated recipe forms only in this
// 2.5.0-era numbering, but the 3.0.3 bottle-label expansion later reused those exact
// numeric codes for legitimate, currently-supported options ("Anonymous - Larger Printed
// Random Number [with Barcode/QR Code]"). Since this block has no version gate and runs
// unconditionally on every update, leaving them in would silently overwrite a modern
// install's deliberately-chosen preference every time a same-version hotfix forces this
// file to re-run. Only the letter codes below were never reused for anything else.
$deprecated_entry_forms = array("B","N","M","U");

if ((isset($row_current_prefs['prefsEntryForm'])) && (in_array($row_current_prefs['prefsEntryForm'],$deprecated_entry_forms))) {

	if (($row_current_prefs['prefsEntryForm'] == "B") || ($row_current_prefs['prefsEntryForm'] == "M") || ($row_current_prefs['prefsEntryForm'] == "U")) $entry_form = 1;
	else $entry_form = 2;

	$update_table = $prefix."preferences";
	$data = array('prefsEntryForm' => $entry_form);
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v2500_update .= "<li>Since recipe-related data collection is now deprecated, printed recipe forms are as well. Changed to Printed Entry Bottle Labels only.</li>";
	else {
		$v2500_update .= "<li>Printed recipe forms are now deprecated. However, change Printed Entry Bottle Labels only failed. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}

	$_SESSION['prefsEntryForm'] = $entry_form;

}

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Add update_summary column to the bcoem_sys table.
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_update("update_summary", $prefix."bcoem_sys")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `update_summary` MEDIUMTEXT CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;",$prefix."bcoem_sys");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2500_update .= "<li>The update_summary column was added to the bcoem_sys table.</li>";
	else {
		$v2500_update .= "<li class=\"text-danger\">The update_summary column was NOT added to the bcoem_sys table.</li>";
		$error_count++;
	}
}

if (!check_update("update_date", $prefix."bcoem_sys")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `update_date` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;",$prefix."bcoem_sys");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2500_update .= "<li>The update_date column was added to the bcoem_sys table.</li>";
	else {
		$v2500_update .= "<li class=\"text-danger\">The update_date column was NOT added to the bcoem_sys table.</li>";
		$error_count++;
	}
}

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Add 2021 and 2022 BA styles. 
 * 2022 BA styles update.
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_new_style("11","181","Kentucky Common","BA")) include (UPDATE.'styles_ba_2022_update.php');

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Add 2022 AABC styles.
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_new_style("01","04","American Light Lager [BJCP 1A]","AABC2022")) include (UPDATE.'styles_aabc_2022_update.php');

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Correct Czech Premium Pale Lager mispelling.
 * Also added to archive update scripting above.
 * Added after Beta release.
 * ---------------------------------------------------------------------------------------------------
 */

$update_table = $styles_db_table;
$data = array('brewStyle' => 'Czech Premium Pale Lager');
$db_conn->where ('brewStyle', 'Czech Premimum Pale Lager');
if ($db_conn->update ($update_table, $data)) $v2500_update .= "<li>Corrected Czech Premium Pale Lager name in styles table.</li>";
else {
	$v2500_update .= "<li>Correction of Czech Premium Pale Lager failed in styles table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

$update_table = $prefix."brewing";
$data = array('brewStyle' => 'Czech Premium Pale Lager');
$db_conn->where ('brewStyle', 'Czech Premimum Pale Lager');
if ($db_conn->update ($update_table, $data)) $v2500_update .= "<li>Corrected Czech Premium Pale Lager name in brewing table.</li>";
else {
	$v2500_update .= "<li>Correction of Czech Premium Pale Lager failed in brewing table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Correct New Zealand Pilsner miscategorization - the AABC 2022 seed data
 * filed it under group 04 (Pale Ale); per the AABC style categories (2022
 * and unchanged in 2025) it belongs under group 02 (Pale Lager). Fixed in
 * update/styles_aabc_2022_update.php for fresh installs; this corrects
 * existing installs that already seeded the old group/category.
 * Added after Beta release.
 * ---------------------------------------------------------------------------------------------------
 */

$update_table = $styles_db_table;
$data = array('brewStyleGroup' => '02', 'brewStyleNum' => '09', 'brewStyleCategory' => 'Pale Lager');
$db_conn->where ('brewStyleGroup', '04');
$db_conn->where ('brewStyleNum', '07');
$db_conn->where ('brewStyle', 'New Zealand Pilsner [BJCP X5]');
$db_conn->where ('brewStyleVersion', 'AABC2022');
if ($db_conn->update ($update_table, $data)) $v2500_update .= "<li>Corrected New Zealand Pilsner group/category (Pale Ale to Pale Lager) in styles table.</li>";
else {
	$v2500_update .= "<li>Correction of New Zealand Pilsner group/category failed in styles table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

// Only re-tag existing entries if this install is actually using an AABC
// style set - brewCategorySort/brewSubCategory codes are only meaningful
// relative to whichever style set is active, and group 04/num 07 means
// something entirely different under other style sets.
if ((!empty($row_current_prefs)) && (in_array($row_current_prefs['prefsStyleSet'], array('AABC2022','AABC2025')))) {
	$update_table = $prefix."brewing";
	$data = array('brewCategorySort' => '02', 'brewSubCategory' => '09');
	$db_conn->where ('brewCategorySort', '04');
	$db_conn->where ('brewSubCategory', '07');
	if ($db_conn->update ($update_table, $data)) $v2500_update .= "<li>Corrected New Zealand Pilsner entries' category in brewing table.</li>";
	else {
		$v2500_update .= "<li>Correction of New Zealand Pilsner entries' category failed in brewing table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}
}

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Correct character limit bug in judging_scores and judging_scores_bos table.
 * Added after Beta release.
 * ---------------------------------------------------------------------------------------------------
 */

$sql = sprintf("ALTER TABLE `%s` CHANGE `scoreType` `scoreType` INT(3) NULL DEFAULT NULL COMMENT 'Relational to id in style_types table';",$prefix."judging_scores");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v2500_update .= "<li>The scoreType column was converted to INT(3) in the judging_scores table.</li>";
else {
	$v2500_update .= "<li class=\"text-danger\">The scoreType column was NOT converted to INT(3) in the judging_scores table.</li>";
	$error_count++;
}

$sql = sprintf("ALTER TABLE `%s` CHANGE `scoreType` `scoreType` INT(3) NULL DEFAULT NULL COMMENT 'Relational to id in style_types table';",$prefix."judging_scores_bos");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v2500_update .= "<li>The scoreType column was converted to INT(3) in the judging_scores_bos table.</li>";
else {
	$v2500_update .= "<li class=\"text-danger\">The scoreType column was NOT converted to INT(3) in the judging_scores_bos table.</li>";
	$error_count++;
}

/**
 * ----------------------------------------------- 2.5.0 ---------------------------------------------
 * Add option to force minimum word count for selected scoresheet fields.
 * By request.
 * @see https://github.com/geoffhumphrey/brewcompetitiononlineentry/issues/1370#issuecomment-1324015942
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_update("jPrefsMinWords", $prefix."judging_preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `jPrefsMinWords` INT(3) NULL DEFAULT NULL AFTER `jPrefsScoresheet`",$prefix."judging_preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2500_update .= "<li>The jPrefsMinWords column was added to the judging preferences table.</li>";
	else {
		$v2500_update .= "<li class=\"text-danger\">The jPrefsMinWords column was NOT added to the judging preferences table.</li>";
		$error_count++;
	}

}

if (!$setup_running) $v2500_update .= "</ul>";

$this_update_version_block = $versions['2.5.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2500)) $output_run_update .= $v2500_update;

/**
 * ----------------------------------------------- 2.6.0 ---------------------------------------------
 * Remove recipe-related columns from the brewing table.
 * Columns will not be removed from archived tables.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2600 = $error_count;
$v2600_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2600_update .= "<p>";
	$v2600_update .= "<strong>Version 2.6.0.0 Updates</strong>";
	$v2600_update .= "</p>";
}

elseif ($update_running) {
	$v2600_update .= "<h4>Version 2.6.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2600_update .= "<ul>";

$drop_db = $prefix."brewing";

if (check_update("brewExtract1", $drop_db)) {

	$sql = sprintf("ALTER TABLE `%s` ",$drop_db);

	for ($i=1; $i <= 5; $i++) {

		$drop_col_1 = "brewExtract".$i;
		$drop_col_2 = "brewExtract".$i."Weight";
		$drop_col_3 = "brewExtract".$i."Use";

		$sql .= sprintf("DROP `%s`, ",$drop_col_1);
		$sql .= sprintf("DROP `%s`, ",$drop_col_2);
		$sql .= sprintf("DROP `%s`, ",$drop_col_3);
	
	}

	$sql = trim($sql);
	$sql = rtrim($sql,",");
	$sql .= ";";
	$result = $db_conn->rawQuery($sql);

}

if (check_update("brewGrain1", $drop_db)) {

	$sql = sprintf("ALTER TABLE `%s` ",$drop_db);

	for ($i=1; $i <= 20; $i++) {

		$drop_col_1 = "brewGrain".$i;
		$drop_col_2 = "brewGrain".$i."Weight";
		$drop_col_3 = "brewGrain".$i."Use";

		$sql .= sprintf("DROP `%s`, ",$drop_col_1);
		$sql .= sprintf("DROP `%s`, ",$drop_col_2);
		$sql .= sprintf("DROP `%s`, ",$drop_col_3);
	
	}

	$sql = trim($sql);
	$sql = rtrim($sql,",");
	$sql .= ";";
	$result = $db_conn->rawQuery($sql);
	
}

if (check_update("brewAddition1", $drop_db)) {

	$sql = sprintf("ALTER TABLE `%s` ",$drop_db);

	for ($i=1; $i <= 20; $i++) {

		$drop_col_1 = "brewAddition".$i;
		$drop_col_2 = "brewAddition".$i."Amt";
		$drop_col_3 = "brewAddition".$i."Use";

		$sql .= sprintf("DROP `%s`, ",$drop_col_1);
		$sql .= sprintf("DROP `%s`, ",$drop_col_2);
		$sql .= sprintf("DROP `%s`, ",$drop_col_3);
	
	}

	$sql = trim($sql);
	$sql = rtrim($sql,",");
	$sql .= ";";
	$result = $db_conn->rawQuery($sql);
	
}

if (check_update("brewHops1", $drop_db)) {

	$sql = sprintf("ALTER TABLE `%s` ",$drop_db);

	for ($i=1; $i <= 20; $i++) {

		$drop_col_1 = "brewHops".$i;
		$drop_col_2 = "brewHops".$i."Weight";
		$drop_col_3 = "brewHops".$i."IBU";
		$drop_col_4 = "brewHops".$i."Use";
		$drop_col_5 = "brewHops".$i."Time";
		$drop_col_6 = "brewHops".$i."Type";
		$drop_col_7 = "brewHops".$i."Form";

		$sql .= sprintf("DROP `%s`, ",$drop_col_1);
		$sql .= sprintf("DROP `%s`, ",$drop_col_2);
		$sql .= sprintf("DROP `%s`, ",$drop_col_3);
		$sql .= sprintf("DROP `%s`, ",$drop_col_4);
		$sql .= sprintf("DROP `%s`, ",$drop_col_5);
		$sql .= sprintf("DROP `%s`, ",$drop_col_6);
		$sql .= sprintf("DROP `%s`, ",$drop_col_7);

	
	}

	$sql = trim($sql);
	$sql = rtrim($sql,",");
	$sql .= ";";
	$result = $db_conn->rawQuery($sql);
	
}

if (check_update("brewMashStep1Name", $drop_db)) {

	$sql = sprintf("ALTER TABLE `%s` ",$drop_db);

	for ($i=1; $i <= 10; $i++) {

		$drop_col_1 = "brewMashStep".$i."Name";
		$drop_col_2 = "brewMashStep".$i."Temp";
		$drop_col_3 = "brewMashStep".$i."Time";

		$sql .= sprintf("DROP `%s`, ",$drop_col_1);
		$sql .= sprintf("DROP `%s`, ",$drop_col_2);
		$sql .= sprintf("DROP `%s`, ",$drop_col_3);
	
	}

	$sql = trim($sql);
	$sql = rtrim($sql,",");
	$sql .= ";";
	$result = $db_conn->rawQuery($sql);
	
}

if (check_update("brewYeast", $drop_db)) {

	$sql = sprintf("ALTER TABLE `%s` ",$drop_db);
	$sql .= "DROP `brewBottleDate`, ";
	$sql .= "DROP `brewDate`, ";
	$sql .= "DROP `brewYield`, ";
	$sql .= "DROP `brewYeast`, ";
  	$sql .= "DROP `brewYeastMan`, ";
  	$sql .= "DROP `brewYeastForm`, ";
  	$sql .= "DROP `brewYeastType`, ";
  	$sql .= "DROP `brewYeastAmount`, ";
  	$sql .= "DROP `brewYeastStarter`, ";
  	$sql .= "DROP `brewYeastNutrients`, ";
  	$sql .= "DROP `brewOG`, ";
  	$sql .= "DROP `brewFG`, ";
  	$sql .= "DROP `brewPrimary`, ";
  	$sql .= "DROP `brewPrimaryTemp`, ";
  	$sql .= "DROP `brewSecondary`, ";
  	$sql .= "DROP `brewSecondaryTemp`, ";
  	$sql .= "DROP `brewOther`, ";
  	$sql .= "DROP `brewOtherTemp`, ";
  	$sql .= "DROP `brewFinings`, ";
  	$sql .= "DROP `brewWaterNotes`, ";
  	$sql .= "DROP `brewCarbonationMethod`, ";
  	$sql .= "DROP `brewCarbonationVol`, ";
  	$sql .= "DROP `brewCarbonationNotes`, ";
  	$sql .= "DROP `brewBoilHours`, ";
  	$sql .= "DROP `brewBoilMins`, ";
  	$sql .= "DROP `brewWinnerCat`; ";
  	$result = $db_conn->rawQuery($sql);
	
}

$v2600_update .= "<li>All deprecated recipe-related columns were removed from the brewing table.</li>";

/**
 * ----------------------------------------------- 2.6.0 ---------------------------------------------
 * Fix missing style type for Juicy or Hazy Imperial or Double India Pale Ale and Specialty Spice Beer.
 * 2.5.0 - fixed Specialty Spice Beer in installation scripting, but did not include in updates.
 * ---------------------------------------------------------------------------------------------------
 */

$sql = sprintf("UPDATE `%s` SET brewStyleType = '1' WHERE brewStyle='Specialty Spice Beer' AND brewStyleGroup='30' AND brewStyleNum='D'", $styles_db_table);
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v2600_update .= "<li>Updated the Style Type of BJCP 2021 30D - Specialty Spice Beer.</li>";
else {
	$v2600_update .= "<li class=\"text-danger\">Style Type of BJCP 2021 30D - Specialty Spice Beer was NOT updated.</li>";
	$error_count++;
}

$sql = sprintf("UPDATE `%s` SET brewStyleType = '1' WHERE brewStyleGroup='03' AND brewStyleNum='004'",$styles_db_table);
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v2600_update .= "<li>Updated the Style Type of BA style - Juicy or Hazy Imperial or Double India Pale Ale.</li>";
else {
	$v2600_update .= "<li class=\"text-danger\">Style Type of BA style - Juicy or Hazy Imperial or Double India Pale Ale was NOT updated.</li>";
	$error_count++;
}

/**
 * ----------------------------------------------- 2.6.0 ---------------------------------------------
 * Leverage unused DB row in the brewer table to store industry affiliations of judges/stewards while
 * using the Professional Edition.
 * ---------------------------------------------------------------------------------------------------
 */

$sql = sprintf("ALTER TABLE `%s` CHANGE `brewerAssignment` `brewerAssignment` MEDIUMTEXT NULL DEFAULT NULL",$prefix."brewer");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v2600_update .= "<li>Changed brewerAssignment row type to MEDIUMTEXT - used store judge/steward industry affiliations while using the Professional Edition.</li>";
else {
	$v2600_update .= "<li class=\"text-danger\">The brewerAssignment row type was NOT changed to MEDIUMTEXT. It should be done manually to effectively store judge/steward industry affiliations while using the Professional Edition.</li>";
	$error_count++;
}

/**
 * ----------------------------------------------- 2.6.0 ---------------------------------------------
 * Leverage JSON data to store competition rules and provide admins the ability to
 * customize shipping and packaging rules (previously hard-coded).
 * ---------------------------------------------------------------------------------------------------
 */

$query_comp_rules = sprintf("SELECT * FROM `%s` WHERE id='1'",$prefix."contest_info");
$row_comp_rules = $db_conn->rawQueryOne($query_comp_rules);

if ($row_comp_rules) {

	$is_rules_json = json_decode($row_comp_rules['contestRules']);
	if (json_last_error() === JSON_ERROR_NONE) $rules_json_data = TRUE;
	else $rules_json_data = FALSE;

	if (!$rules_json_data) {

		$sql = sprintf("ALTER TABLE `%s` ADD `contestJSON` MEDIUMTEXT NULL DEFAULT NULL;",$prefix."contest_info");
		$db_conn->rawQuery($sql);

		$current_shipping  = sprintf("<p>%s</p>",$entry_info_text_038);
		$current_shipping .= sprintf("<p>%s</p>",$entry_info_text_039);
		$current_shipping .= sprintf("<p>%s</p>",$entry_info_text_040);
		$current_shipping .= sprintf("<p>%s</p>",$entry_info_text_041);

		$rules_json = array(
			"competition_rules" => $row_comp_rules['contestRules'],
			"competition_packing_shipping" => $current_shipping,
		);

		$rules_json = json_encode($rules_json);

		// Update the data in contestRules to JSON
		$update_table = $prefix."contest_info";
		$data = array('contestJSON' => $rules_json);
		$db_conn->where ('id', 1);
		if ($db_conn->update ($update_table, $data)) $v2600_update .= "<li>Current contest rules and packing/shipping rules converted to accept JSON data for storage.</li>";
		else {
			$v2600_update .= "<li>Error in converting and/or recording current contestRules to accept JSON data. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
			$error_count++;
		}

		$sql = sprintf("ALTER TABLE `%s` DROP `contestRules`;",$prefix."contest_info");
		$db_conn->rawQuery($sql);

		$sql = sprintf("ALTER TABLE `%s` CHANGE `contestJSON` `contestRules` MEDIUMTEXT NULL DEFAULT NULL;",$prefix."contest_info");
		$db_conn->rawQuery($sql);

		$query_updated_comp_rules = sprintf("SELECT contestRules FROM `%s` WHERE id='1'",$prefix."contest_info");
		$row_updated_comp_rules = $db_conn->rawQueryOne($query_updated_comp_rules);

		$is_rules_json = json_decode($row_updated_comp_rules['contestRules']);
		if (json_last_error() === JSON_ERROR_NONE) {
			$v2600_update .= "<li>Changed contestRules row type to accept JSON data; this allows for storage and display of competition rules, packing/shipping rules, etc.</li>";
		}
		else {
			$v2600_update .= "<li class=\"text-danger\">The contestRules row type was NOT changed to accept JSON data. Data type should be changed manually to MEDIUMTEXT to effectively store and display competition rules, packing/shipping suggestions, etc.</li>";
			$error_count++;
		}

	}

}

/**
 * ----------------------------------------------- 2.6.0 ---------------------------------------------
 * Leverage JSON in MySQL to store user-added clubs.
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_update("contestClubs", $prefix."contest_info")) {
	
	$sql = sprintf("ALTER TABLE `%s` ADD `contestClubs` MEDIUMTEXT NULL DEFAULT NULL;",$prefix."contest_info");
	$result = $db_conn->rawQuery($sql);
	
	if (check_update("contestClubs", $prefix."contest_info")) $v2600_update .= "<li>The contestClubs column was added to the competition information table.</li>";
	else {
		$v2600_update .= "<li class=\"text-danger\">The contestClubs column was NOT added to the competition information table.</li>";
		$error_count++;
	}

}

/**
 * ----------------------------------------------- 2.6.0 --------------------------------------------- 
 * Add Northwest Cider Cup Guidelines
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_new_style("C1","A","Low-Tannin Ciders Dry","NWCiderCup")) include (UPDATE.'styles_nw_cider_cup_2023.php');

/**
 * ----------------------------------------------- 2.6.0 ---------------------------------------------
 * 2023 BA styles update.
 * ---------------------------------------------------------------------------------------------------
 */

if (!check_new_style("03","184","West Coast-Style India Pale Ale","BA")) include (UPDATE.'styles_ba_2023_update.php');

/**
 * ----------------------------------------------- 2.6.0 ---------------------------------------------
 * Deprecate BJCP 2015 Styles
 * First, check to see what the current style set is. If it's BJCP 2015, 
 * run 2021 conversion scripts, change preferences to 2021.
 * ---------------------------------------------------------------------------------------------------
 */

if ((!empty($row_current_prefs)) && ($row_current_prefs['prefsStyleSet'] == "BJCP2015")) {
	
	include (LIB.'convert.lib.php');
	include (INCLUDES.'convert/convert_bjcp_2021.inc.php');

	$update_table = $prefix."preferences";
	$data = array('prefsStyleSet' => 'BJCP2021');
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v2600_update .= "<li>Changed style set to BJCP 2021 from BJCP 2015.</li>";

	$v2600_update .= "<li>The BJCP 2015 styles are deprecated and no longer valid for BJCP-sanctioned competions. All entries, judge preferences, etc. were converted to BJCP 2021.</li>";

}

/**
 * ----------------------------------------------- 2.6.0 --------------------------------------------- 
 * Remove BJCP 2015 Guidelines for hosted installations.
 * Styles should be retained for proper display of archived data for non-hosted installs.
 * ---------------------------------------------------------------------------------------------------
 */

if (HOSTED) {
	$update_table = $styles_db_table;
	$db_conn->where ('brewStyleVersion', 'BJCP2015');
	$db_conn->where ('brewStyleOwn', 'bcoe');
	$result = $db_conn->delete ($update_table);
	if ($db_conn->getLastErrno() === 0) $v2600_update .= "<li>BJCP 2015 Styles were removed from the database.</li>";
	else {
		$v2600_update .= "<li class=\"text-danger\">The BJCP 2015 Styles were NOT removed.</li>";
		$error_count++;
	}
}
	
/**
 * ----------------------------------------------- 2.6.0 --------------------------------------------- 
 * Convert Custom Style Numbers
 * New numbering scheme starts ALL custom styles for any style set at 50.
 * ---------------------------------------------------------------------------------------------------
 */

// Need to get style set since it may have changed in scripting above.
$query_current_styleset = sprintf("SELECT prefsStyleSet FROM %s WHERE id='1'",$prefix."preferences");
$row_current_styleset = $db_conn->rawQueryOne($query_current_styleset);

if ($row_current_styleset) {

	$style_id = 50;
	$style_set_num_method = 0;

	include(INCLUDES.'styles.inc.php');

	foreach ($style_sets as $key) {
		if ($key['style_set_name'] == $row_current_styleset['prefsStyleSet']) {
			$style_set_num_method = $key['style_set_sub_style_method'];
		}
	}

	// If style set substyle method is successive numbering, get the last substyle number
	if ($style_set_num_method == 1) {
		
		/*
		if (HOSTED) $query_style_number = sprintf("SELECT brewStyleNum FROM %s WHERE brewStyleVersion='%s' ORDER BY brewStyleNum DESC LIMIT 1", $prefix."styles", $row_current_styleset['prefsStyleSet']);
		else
		*/
		$db_conn->where('brewStyleVersion', $row_current_styleset['prefsStyleSet']);
		$db_conn->orderBy('brewStyleNum', 'DESC');
		$row_style_number = $db_conn->getOne($styles_db_table, "brewStyleNum");
		
		if (is_numeric($row_style_number['brewStyleNum'])) $sub_style_id = $row_style_number['brewStyleNum'] + 1;

	}

	else $sub_style_id = "A";

	/**
	 * Get the first style number of any custom style.
	 * If that number is less than 50, proceed with renumbering.
	 * Loop through the dataset, first changing the style's 
	 * record to the new number/substyle identifier and currently
	 * chosen style set and then changing all records in the 
	 * brewing table with the style to match.
	 */

	/*
	if (HOSTED) $query_style_num = sprintf("SELECT id,brewStyleGroup,brewStyleNum FROM %s WHERE brewStyleOwn='custom' ORDER BY brewStyleNum ASC LIMIT 1", $prefix."styles");
	else 
	*/
	$query_style_num = sprintf("SELECT id,brewStyleGroup,brewStyleNum FROM %s WHERE brewStyleOwn='custom' ORDER BY brewStyleNum ASC LIMIT 1", $styles_db_table);
	$row_style_num = $db_conn->rawQueryOne($query_style_num);

	if ((isset($row_style_num['brewStyleGroup']) && ($row_style_num['brewStyleGroup'] < 50))) {
		
		/*
		if (HOSTED) $query_style_name = sprintf("SELECT id,brewStyle,brewStyleGroup,brewStyleNum FROM %s 
			WHERE brewStyleOwn='custom' ORDER BY id", $prefix."styles");
		else 
		*/
		$query_style_name = sprintf("SELECT id,brewStyle,brewStyleGroup,brewStyleNum FROM %s WHERE brewStyleOwn='custom' ORDER BY id", $styles_db_table);
		$rows_style_name = $db_conn->rawQuery($query_style_name);

		foreach ($rows_style_name as $row_style_name) {

			// Update styles table
			/*
			if (HOSTED) $update_table = $prefix."styles";
			else 
			*/
			$update_table = $styles_db_table;
			$data = array(
				'brewStyleGroup' => $style_id,
				'brewStyleNum' => $sub_style_id,
				'brewStyleVersion' => $row_current_styleset['prefsStyleSet'],
			);
			$db_conn->where ('id', $row_style_name['id']);
			$result = $db_conn->update ($update_table, $data);

			// Update all entries in brewing table with the style
			$update_table = $prefix."brewing";
			$data = array(
				'brewCategory' => $style_id,
				'brewCategorySort' => $style_id,
				'brewSubCategory' => $sub_style_id
			);
			$db_conn->where ('brewStyle', $row_style_name['brewStyle']);
			$result = $db_conn->update ($update_table, $data);

			$style_id += 1;
			if ($style_set_num_method == 1) $sub_style_id += 1;

		}

	}

}

if (!$setup_running) $v2600_update .= "</ul>";

$this_update_version_block = $versions['2.6.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2600)) $output_run_update .= $v2600_update;

/**
 * ----------------------------------------------- 2.6.1 ---------------------------------------------
 * Add userAdminObfuscate flag to users table.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2610 = $error_count;
$v2610_update = "";

if (!check_update("userAdminObfuscate", $prefix."users")) {

	if ((!$setup_running) && (!$update_running)) {
		$v2610_update .= "<p>";
		$v2610_update .= "<strong>Version 2.6.1.0 Updates</strong>";
		$v2610_update .= "</p>";
	}

	elseif ($update_running) {
		$v2610_update .= "<h4>Version 2.6.1</h4>";
	}

	// Begin version unordered list
	if (!$setup_running) $v2610_update .= "<ul>";
	
	$sql = sprintf("ALTER TABLE `%s` ADD `userAdminObfuscate` tinyint(1) NULL DEFAULT NULL;",$prefix."users");
	$result = $db_conn->rawQuery($sql);
	
	if (check_update("userAdminObfuscate", $prefix."users")) {
		$v2610_update .= "<li>The userAdminObfuscate column was added to the users table.</li>";

		$update_table = $prefix."users";
		$data = array(
			'userAdminObfuscate' => 1,
		);
		$result = $db_conn->update ($update_table, $data);
		
		$data = array(
			'userAdminObfuscate' => 0,
		);
		$db_conn->where ('userLevel', 0);
		$result = $db_conn->update ($update_table, $data);
	
	}

	else {
		$v2610_update .= "<li class=\"text-danger\">The userAdminObfuscate column was NOT added to the users table.</li>";
		$error_count++;
	}

	if (!$setup_running) $v2610_update .= "</ul>";

}

// Change contestRules column to MEDIUMTEXT
$sql = sprintf("ALTER TABLE `%s` CHANGE `contestRules` `contestRules` MEDIUMTEXT NULL DEFAULT NULL;",$prefix."contest_info");
$db_conn->rawQuery($sql);

if (check_update("contestClubs", $prefix."contest_info")) {
	
	$sql = sprintf("ALTER TABLE `%s` CHANGE `contestClubs` `contestClubs` MEDIUMTEXT NULL DEFAULT NULL;",$prefix."contest_info");
	$db_conn->rawQuery($sql);

}

$this_update_version_block = $versions['2.6.1.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2610)) $output_run_update .= $v2610_update;

/**
 * ----------------------------------------------- 2.6.2 ---------------------------------------------
 * Add ability to specify Circuit of America scoring to Best 
 * Brewer or Best Club Awards. If enabled, will override any 
 * points calcs specified in prefs for Best Brewer and Best Club.
 * @see https://www.masterhomebrewerprogram.com/circuit-of-america/2023-circuit-of-america
 * 
 * Add column to house a user's Master Homebrewer Program number.
 * 
 * Leverage unused prefsSponsorLogoSize row to house the 
 * active styles for the competition. Change name. JSON array 
 * of selected data from the styles table. Enables future use 
 * of a single Styles for all hosted installations. Loop through 
 * current active styles; generate the JSON data and insert into 
 * the preferences table.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2620 = $error_count;
$v2620_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2620_update .= "<p>";
	$v2620_update .= "<strong>Version 2.6.2.0 Updates</strong>";
	$v2620_update .= "</p>";
}

elseif ($update_running) {
	$v2620_update .= "<h4>Version 2.6.2</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2620_update .= "<ul>";

if (!check_update("prefsScoringCOA", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsScoringCOA` tinyint(1) NULL DEFAULT NULL;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
}

if (check_update("prefsScoringCOA", $prefix."preferences")) {
	$v2620_update .= "<li>The prefsScoringCOA column was added to the preferences table.</li>";
	$update_table = $prefix."preferences";
	$data = array(
		'prefsScoringCOA' => 0,
	);
	$result = $db_conn->update ($update_table, $data);
}

else {
	$v2620_update .= "<li class=\"text-danger\">The prefsScoringCOA column was NOT added to the preferences table.</li>";
	$error_count++;
}

if (!check_update("brewerMHP", $prefix."brewer")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `brewerMHP` int(11) NULL DEFAULT NULL;",$prefix."brewer");
	$db_conn->rawQuery($sql);
}

if (check_update("brewerMHP", $prefix."brewer")) {
	$v2620_update .= "<li>The brewerMHP column was added to the brewer table.</li>";
}

else {
	$v2620_update .= "<li class=\"text-danger\">The brewerMHP column was NOT added to the brewer table.</li>";
	$error_count++;
}

if (check_update("prefsSelectedStyles", $prefix."preferences")) {
	
	// Change the data type (252 is TEXT/BLOB).
	// Change to MEDIUMTEXT to avoid compatiblity issues with MariaDB.
	if ((check_mysql_data_type("prefsSelectedStyles",$prefix."preferences")) != 252) {
		$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsSelectedStyles` `prefsSelectedStyles` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT 'Changed in 2.6.2 to house active styles. JSON data.';",$prefix."preferences");
		$db_conn->rawQuery($sql);
	}
	
}

if (!check_update("prefsSelectedStyles", $prefix."preferences")) {
	
	if (check_update("prefsSponsorLogoSize",$prefix."preferences")) {
		$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsSponsorLogoSize` `prefsSelectedStyles` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT 'Changed in 2.6.2 to house active styles. Will contain JSON data.';",$prefix."preferences");
		$db_conn->rawQuery($sql);
		$v2620_update .= "<li>The unused prefsSponsorLogoSize column in the preferences table was renamed to prefsSelectedStyles and set to MEDIUMTEXT.</li>";
	}

	else {
		$sql = sprintf("ALTER TABLE `%s` ADD `prefsSelectedStyles` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT 'Changed in 2.6.2 to house active styles. Will contain JSON data.';",$prefix."preferences");
		$db_conn->rawQuery($sql);
		$v2620_update .= "<li>The prefsSelectedStyles column was added to the preferences table.</li>";
	}

	$query_styles_default = sprintf("SELECT id, brewStyle, brewStyleGroup, brewStyleNum, brewStyleVersion FROM %s WHERE brewStyleActive='Y' ORDER BY id ASC", $prefix."styles");
	$rows_styles_default = $db_conn->rawQuery($query_styles_default);

	/*
	// Get current style set. Fail safe.
	$query_style_set = sprintf("SELECT prefsStyleSet FROM %s WHERE id='1'", $prefix."preferences");
	$row_style_set = $db_conn->rawQueryOne($query_style_set);

	$style_match_up = array();
	*/

	foreach ($rows_styles_default as $row_styles_default) {

		$styles_selected[$row_styles_default['id']] = array(
			'brewStyle' => $row_styles_default['brewStyle'],
			'brewStyleGroup' => $row_styles_default['brewStyleGroup'],
			'brewStyleNum' => $row_styles_default['brewStyleNum'],
			'brewStyleVersion' => $row_styles_default['brewStyleVersion']
		);
		
		/*
		if (HOSTED) {
			// Retaining the following code for a future implementation to migrate
			// HOSTED styles tables to a shared one.

			// Need to compare the ids of each style against the shared styles table
			$query_style_match = sprintf("SELECT id FROM %s WHERE brewStyleGroup = '%s'	AND brewStyleNum = '%s' AND brewStyle = '%s' AND brewStyleVersion = '%s'", $styles_db_table, $row_styles_default['brewStyleGroup'], $row_styles_default['brewStyleNum'], $row_styles_default['brewStyle'], $row_style_set['prefsStyleSet']);
			$row_style_match = $db_conn->rawQueryOne($query_style_match);

			$style_match_up[$row_styles_default['id']] = $row_style_match['id'];

			// Standard styles
			if ($row_style_match) {
				$styles_selected[$row_style_match['id']] = array(
					'brewStyle' => $row_styles_default['brewStyle'],
					'brewStyleGroup' => $row_styles_default['brewStyleGroup'],
					'brewStyleNum' => $row_styles_default['brewStyleNum'],
					'brewStyleVersion' => $row_styles_default['brewStyleVersion']
				);
			}

			// Any custom Custom styles
			else {
				$styles_selected[$row_styles_default['id']] = array(
					'brewStyle' => $row_styles_default['brewStyle'],
					'brewStyleGroup' => $row_styles_default['brewStyleGroup'],
					'brewStyleNum' => $row_styles_default['brewStyleNum'],
					'brewStyleVersion' => $row_styles_default['brewStyleVersion']
				);
			}
		}
		*/

	}

	/*

	// Retaining the following code to compare the current styles table
	// ids against the shared styles table. Convert any table styles.

	if (HOSTED) {
		$query_table_styles = sprintf("SELECT id,tableStyles FROM %s ORDER BY id ASC",$prefix."judging_tables");
		$rows_table_styles = $db_conn->rawQuery($query_table_styles);

		if (count($rows_table_styles) > 0) {

			$update_table = $prefix."judging_tables";

			foreach ($rows_table_styles as $row_table_styles) {

				$a = explode(",", $row_table_styles['tableStyles']);
				$b = array();

				foreach ($a as $value) {

					if (array_key_exists($value,$style_match_up)) {
						$b[] = $style_match_up[$value];
					}

				}

				$c = implode(",",$b);

				$data = array(
					"tableStyles" => $c
				);
				$db_conn->where ('id', 1);
				$result = $db_conn->update ($update_table, $data);


			}

		}
	}

	*/

	$styles_selected_update = json_encode($styles_selected);

	$update_table = $prefix."preferences";
	$data = array('prefsSelectedStyles' => $styles_selected_update);
	$db_conn->where ('id', 1);
	$result = $db_conn->update ($update_table, $data);

	if ($db_conn->getLastErrno() === 0) {
		$v2620_update .= "<li>Selected styles data was added to the prefsSelectedStyles row.</li>";
	}

	else {
		$v2620_update .= "<li class=\"text-danger\">Selected styles data was NOT added to the prefsSelectedStyles row.</li>";
		$error_count++;
	}

	/**
	 * Clean up. Delete any duplicate styles. 
	 * Do not perform for regular installations. 
	 * Deleting records may affect display of archived data.
	 */

	/*
	$sql = sprintf("DELETE a1 FROM %s a1 INNER JOIN %s a2 WHERE a1.id > a2.id AND a1.brewStyle = a2.brewStyle AND a1.brewStyleGroup = a2.brewStyleGroup AND a1.brewStyleNum = a2.brewStyleNum AND a1.brewStyleVersion = a2.brewStyleVersion;",$prefix."styles",$prefix."styles");
	$db_conn->rawQuery($sql);
	*/

	// Clear the table's overhead.
	$sql = sprintf("OPTIMIZE TABLE %s",$prefix."styles");
	$db_conn->rawQuery($sql);

}

if (!$setup_running) $v2620_update .= "</ul>";

$this_update_version_block = $versions['2.6.2.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2620)) $output_run_update .= $v2620_update;

/**
 * ----------------------------------------------- 2.7.0 ---------------------------------------------
 * Leverage unused brewWinner and brewJudgingLocation columns to house ABV and Sweetness Level.
 * Update selected NW Cider Cup styles.
 * Add brewPouring column.
 * Add the contestEntryEditDeadline column.
 * Add the styleTypeEntryLimit column.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2700 = $error_count;
$v2700_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2700_update .= "<p>";
	$v2700_update .= "<strong>Version 2.7.0.0 Updates</strong>";
	$v2700_update .= "</p>";
}

elseif ($update_running) {
	$v2700_update .= "<h4>Version 2.7.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2700_update .= "<ul>";

if (check_update("brewWinner", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewWinner` `brewABV` FLOAT NULL DEFAULT NULL COMMENT 'Expressed as a decimal.';", $prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>ABV column added to the brewing table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">ABV column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (check_update("brewJudgingLocation", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewJudgingLocation` `brewSweetnessLevel` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT 'Only for NW Cider Cup style set.';", $prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Sweetness Level column added to the brewing table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Sweetness Level column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (!check_update("brewJuiceSource", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewJuiceSource` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT 'Only for NW Cider Cup style set.';", $prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Juice Source column added to the brewing table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Juice Source column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (!check_update("brewPackaging", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewPackaging` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT 'Allow entrants to specify packaging size.';", $prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Packaging column added to the brewing table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Packaging column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (!check_update("brewPouring", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewPouring` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT 'Houses pouring instructions.';", $prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Pouring instructions column added to the brewing table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Pouring instructions column NOT added to the brewing table.</li>";
		$error_count++;
	}

	// Provide baseline pouring instructions for all entries currently in the DB
	$update_table = $prefix."brewing";
	$data = array(
		'brewPouring' => '{"pouring":"Normal","pouring_rouse":"No"}'
	);
	$result = $db_conn->update ($update_table, $data);

}

if (!check_update("brewStyleType", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewStyleType` TINYINT(3) NULL DEFAULT NULL", $prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Style type column added to the brewing table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Style type column NOT added to the brewing table.</li>";
		$error_count++;
	}

	// Loop through the brewing table and provide a value for the new brewStyleType column
	$query_entry_style_types = sprintf("SELECT DISTINCT a.id, a.brewCategorySort, a.brewSubCategory, b.brewStyleGroup, b.brewStyleNum, b.brewStyleType FROM %s a, %s b WHERE a.brewCategorySort = b.brewStyleGroup AND a.brewSubCategory = b.brewStyleNum ORDER BY a.id ASC", $prefix."brewing", $prefix."styles");
	$rows_entry_style_types = $db_conn->rawQuery($query_entry_style_types);
	$totalRows_entry_style_types = count($rows_entry_style_types);

	if ($totalRows_entry_style_types > 0) {

		foreach ($rows_entry_style_types as $row_entry_style_types) {

			$update_table = $prefix."brewing";
			$data = array(
				'brewStyleType' => $row_entry_style_types['brewStyleType']
			);
			$db_conn->where ('id', $row_entry_style_types['id']);
			$result = $db_conn->update ($update_table, $data);

		}

	}

}

if (!check_update("contestEntryEditDeadline", $prefix."contest_info")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `contestEntryEditDeadline` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;", $prefix."contest_info");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Entry edit deadline column added to the competition info table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Entry edit deadline column NOT added to the competition info table.</li>";
		$error_count++;
	}

}

if (!check_update("contestWinnerLink", $prefix."contest_info")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `contestWinnerLink` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;", $prefix."contest_info");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Winner link column added to the competition info table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Winner link column NOT added to the competition info table.</li>";
		$error_count++;
	}

}

if (!check_update("styleTypeEntryLimit", $prefix."style_types")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `styleTypeEntryLimit` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;", $prefix."style_types");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Entry limit column added to the style types table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Entry limit column NOT added to the style types table.</li>";
		$error_count++;
	}

}

if (check_update("brewerBreweryTTB", $prefix."brewer")) {

	$sql = sprintf("ALTER TABLE `%s` CHANGE `brewerBreweryTTB` `brewerBreweryInfo` TEXT NULL DEFAULT NULL COMMENT 'Store various info about the organization.';", $prefix."brewer");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>Organization info column added to the brewer table.</li>";
	else {
		$v2700_update .= "<li class=\"text-danger\">Organization info column NOT added to the brewer table.</li>";
		$error_count++;
	}

	$query_ttb = sprintf("SELECT id,brewerBreweryInfo FROM %s WHERE brewerBreweryInfo IS NOT NULL", $prefix."brewer");
	$rows_ttb = $db_conn->rawQuery($query_ttb);
	$totalRows_ttb = count($rows_ttb);

	$update_table = $prefix."brewer";

	if ($totalRows_ttb > 0) {

		foreach ($rows_ttb as $row_ttb) {

			$is_json = FALSE;
			$decoded = json_decode($row_ttb['brewerBreweryInfo']);
			if (json_last_error() === JSON_ERROR_NONE) $is_json = TRUE;

			if (!$is_json) {
				$brewerBreweryInfo = array();
				$brewerBreweryInfo['TTB'] = $row_ttb['brewerBreweryInfo'];
				$brewerBreweryInfo = json_encode($brewerBreweryInfo);

				$data = array(
					'brewerBreweryInfo' => $brewerBreweryInfo
				);
				$db_conn->where ('id', $row_ttb['id']);
				$result = $db_conn->update ($update_table, $data);
			}

		}

	}

}

// Add the new columns to their corresponding archive table
foreach ($archive_suffixes as $suffix) {

	if (!check_update("brewerBreweryInfo", $prefix."brewer_".$suffix)) {
		
		$sql = sprintf("ALTER TABLE `%s` CHANGE `brewerBreweryTTB` `brewerBreweryInfo` TEXT NULL DEFAULT NULL COMMENT 'Store various info about the organization.';", $prefix."brewer_".$suffix);
		$db_conn->rawQuery($sql);

		$query_ttb = sprintf("SELECT id,brewerBreweryInfo FROM %s WHERE brewerBreweryInfo IS NOT NULL", $prefix."brewer_".$suffix);
		$rows_ttb = $db_conn->rawQuery($query_ttb);
		$totalRows_ttb = count($rows_ttb);

		$update_table = $prefix."brewer_".$suffix;

		if ($totalRows_ttb > 0) {

			foreach ($rows_ttb as $row_ttb) {

				$is_json = FALSE;
				$decoded = json_decode($row_ttb['brewerBreweryInfo']);
				if (json_last_error() === JSON_ERROR_NONE) $is_json = TRUE;

				if (!$is_json) {
					$brewerBreweryInfo = array();
					$brewerBreweryInfo['TTB'] = $row_ttb['brewerBreweryInfo'];
					$brewerBreweryInfo = json_encode($brewerBreweryInfo);

					$data = array(
						'brewerBreweryInfo' => $brewerBreweryInfo
					);
					$db_conn->where ('id', $row_ttb['id']);
					$result = $db_conn->update ($update_table, $data);
				}

			}

		}

	}

	if (!check_update("brewABV", $prefix."brewing_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `brewABV` FLOAT NULL DEFAULT NULL COMMENT 'Expressed as a decimal.';", $prefix."brewing_".$suffix);
		$db_conn->rawQuery($sql);
	}

	if (!check_update("brewSweetnessLevel", $prefix."brewing_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `brewSweetnessLevel` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT 'Only for NW Cider Cup style set.';", $prefix."brewing_".$suffix);
		$db_conn->rawQuery($sql);
	}

	if (!check_update("brewJuiceSource", $prefix."brewing_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `brewJuiceSource` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT 'Only for NW Cider Cup style set.';", $prefix."brewing_".$suffix);
		$db_conn->rawQuery($sql);
	}

	if (!check_update("brewPackaging", $prefix."brewing_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `brewPackaging` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT 'Allow entrants to specify packaging size.';", $prefix."brewing_".$suffix);
		$db_conn->rawQuery($sql);
	}

	if (!check_update("brewPouring", $prefix."brewing_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `brewPouring` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL COMMENT 'Houses pouring instructions.';", $prefix."brewing_".$suffix);
		$db_conn->rawQuery($sql);

		// Provide baseline pouring instructions for all entries currently in the DB
		$update_table = $prefix."brewing_".$suffix;
		$data = array(
			'brewPouring' => '{"pouring":"Normal","pouring_rouse":"No"}'
		);
		$result = $db_conn->update ($update_table, $data);
	}

	if (!check_update("brewStyleType", $prefix."brewing_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `brewStyleType` TINYINT(3) NULL DEFAULT NULL", $prefix."brewing_".$suffix);
		$db_conn->rawQuery($sql);
	}

	if (!check_update("brewBottlesPromised", $prefix."brewing_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `brewBottlesPromised` TINYINT(3) UNSIGNED NULL DEFAULT NULL COMMENT 'Number of bottles the brewer states they are sending for this entry.';", $prefix."brewing_".$suffix);
		$db_conn->rawQuery($sql);
	}

	if (!check_update("brewBottlesCounted", $prefix."brewing_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `brewBottlesCounted` TINYINT(3) UNSIGNED NULL DEFAULT NULL COMMENT 'Number of bottles actually counted for this entry at check-in.';", $prefix."brewing_".$suffix);
		$db_conn->rawQuery($sql);
	}

	if (!check_update("styleTypeEntryLimit", $prefix."style_types_".$suffix)) {
		$sql = sprintf("ALTER TABLE `%s` ADD `styleTypeEntryLimit` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;", $prefix."style_types_".$suffix);
		$db_conn->rawQuery($sql);
	}

}

$nw_cider_update_errors = 0;
$nw_cider_update_output = "";

$update_table = $prefix."styles";

$data = array('brewStyleEntry' => NULL);
$db_conn->where ('brewStyleGroup', 'C1');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C1 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => NULL);
$db_conn->where ('brewStyleGroup', 'C1');
$db_conn->where ('brewStyleNum', 'B');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C1 B was NOT updated.</li>";
}

$data = array('brewStyleEntry' => NULL);
$db_conn->where ('brewStyleGroup', 'C2');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C2 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => NULL);
$db_conn->where ('brewStyleGroup', 'C2');
$db_conn->where ('brewStyleNum', 'B');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C2 B was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify apples used.</p>');
$db_conn->where ('brewStyleGroup', 'C3');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C3 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify apples used.</p>');
$db_conn->where ('brewStyleGroup', 'C3');
$db_conn->where ('brewStyleNum', 'B');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C1 B was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MAY</u></strong> specify pears used.</p>');
$db_conn->where ('brewStyleGroup', 'C4');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C4 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MAY</u></strong> specify pears used.</p>');
$db_conn->where ('brewStyleGroup', 'C4');
$db_conn->where ('brewStyleNum', 'B');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C4 B was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong>  specify wood used, including the type of wine, beer or spirits barrel, if applicable.</p><p>Entrants <strong><u>MAY</u></strong>  specify apples and process used.</p>');
$db_conn->where ('brewStyleGroup', 'C5');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C5 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong>  specify apple or pear variety used.</p>');
$db_conn->where ('brewStyleGroup', 'C6');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C6 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify all fruits used.</p><p>Entrants <strong><u>MUST</u></strong> specify primary fruit.</p>');
$db_conn->where ('brewStyleGroup', 'C7');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C7 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify all fruits used.</p><p>Entrants <strong><u>MUST</u></strong> specify primary fruit. FG > 1.007 (> 1.8 Brix).</p>');
$db_conn->where ('brewStyleGroup', 'C7');
$db_conn->where ('brewStyleNum', 'B');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C7 B was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify all fruits used.</p><p>Entrants <strong><u>MUST</u></strong> specify primary fruit. FG < 1.007 (< 1.8 Brix).</p>');
$db_conn->where ('brewStyleGroup', 'C7');
$db_conn->where ('brewStyleNum', 'C');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C7 C was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify hop variety or varieties.</p><p>Entrants MAY specify apples or pears used.</p>');
$db_conn->where ('brewStyleGroup', 'C8');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C8 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify herbs and and/or spices used.</p><p>Entrants <strong><u>MAY</u></strong>  specify apples or pears used.</p>');
$db_conn->where ('brewStyleGroup', 'C8');
$db_conn->where ('brewStyleNum', 'B');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C8 B was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify spices and/or herbs used.</p><p>Entrants <strong><u>MAY</u></strong>  specify apples or pears used.</p>');
$db_conn->where ('brewStyleGroup', 'C8');
$db_conn->where ('brewStyleNum', 'C');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C8 C was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify the process used.</p><p>Entrants MAY specify apples or pears used.</p>');
$db_conn->where ('brewStyleGroup', 'C9');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C9 A was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify process used (i.e., alcohol removed or ciderkin production).</p><p>Entrants <strong><u>MAY</u></strong>  specify apples or pears used.</p><p>ABV range: 0.5% - 4.5%.</p>');
$db_conn->where ('brewStyleGroup', 'C9');
$db_conn->where ('brewStyleNum', 'B');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C9 B was NOT updated.</li>";
}

$data = array('brewStyleEntry' => '<p>Entrants <strong><u>MUST</u></strong> specify processes and ingredients that make the cider not suitable for any other category.</p><p>Entrants <strong><u>MUST</u></strong> specify commercial yeast cultures or wild yeast processes (i.e., wild ferment, brettanomyces, or lactobacillus). <p>Entrants <strong><u>MUST</u></strong> note additions such as added sweeteners (i.e., honey or molasses).</p><p>Entrants MAY specify apples or pears used.</p>');
$db_conn->where ('brewStyleGroup', 'C9');
$db_conn->where ('brewStyleNum', 'C');
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() !== 0) {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li>NW Cider Cup Style C9 C was NOT updated.</li>";
}

$data = array(
	'brewStyleReqSpec' => 0
);
$db_conn->where ('brewStyleVersion', 'NWCiderCup');
$db_conn->where ('brewStyleGroup', 'C1');
$db_conn->orWhere ('brewStyleGroup', 'C2');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() === 0) $v2700_update .= "<li>NW Cider Cup C1 and C2 styles updated to remove additional info input requirement.</li>";
else {
	$nw_cider_update_errors++;
	$nw_cider_update_output .= "<li class=\"text-danger\">NW Cider Cup C1 and C2 styles styles NOT updated to remove additional info input requirement.</li>";
}

if ($nw_cider_update_errors > 0) {
	$v2700_update .= $nw_cider_update_output;
	$error_count++;
}

if (!$setup_running) $v2700_update .= "</ul>";

$this_update_version_block = $versions['2.7.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2700)) $output_run_update .= $v2700_update;

/**
 * ----------------------------------------------- 2.7.1 ---------------------------------------------
 * Change brewerAHA column to VARCHAR to accomodate alpha-numeric input.
 * Update BJCP 2021 Styles C2B, C2E, and C2F to require special ingredient input.
 * Get current entry form preference and change to analagous multi-label option.
 * Get current theme and change if it is one of the two deprecated themes.
 * ---------------------------------------------------------------------------------------------------
 */

$error_count_before_v2710 = $error_count;
$v2710_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v2710_update .= "<p>";
	$v2710_update .= "<strong>Version 2.7.1.0 Updates</strong>";
	$v2710_update .= "</p>";
}

elseif ($update_running) {
	$v2710_update .= "<h4>Version 2.7.1</h4>";
}

// Begin version unordered list
if (!$setup_running) $v2710_update .= "<ul>";

$sql = sprintf("ALTER TABLE `%s` CHANGE `brewerAHA` `brewerAHA` VARCHAR(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL;",$prefix."brewer");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v2710_update .= "<li>The brewerAHA column was converted to VARCHAR in the brewer table to allow for alpha-numeric input.</li>";
else {
	$v2710_update .= "<li class=\"text-danger\">The brewerAHA column was NOT converted to VARCHAR in the brewer table.</li>";
	$error_count++;
}

$update_table = $prefix."styles";
$data = array('brewStyleReqSpec' => '1');
$db_conn->where ('brewStyleGroup', 'C2');
$db_conn->where ('brewStyleNum', 'A');
$db_conn->where ('brewStyleVersion', 'BJCP2021');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() === 0) $v2710_update .= "<li>BJCP 2021 Style C2A updated.</li>";
else {
	$v2710_update .= "<li class=\"text-danger\">BJCP 2021 Style C2A NOT updated. The brewStyleReqSpec column value could not be changed to 1.</li>";
	$error_count++;
}

$update_table = $prefix."styles";
$data = array('brewStyleReqSpec' => '1');
$db_conn->where ('brewStyleGroup', 'C2');
$db_conn->where ('brewStyleNum', 'B');
$db_conn->where ('brewStyleVersion', 'BJCP2021');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() === 0) $v2710_update .= "<li>BJCP 2021 Style C2B updated.</li>";
else {
	$v2710_update .= "<li class=\"text-danger\">BJCP 2021 Style C2B NOT updated. The brewStyleReqSpec column value could not be changed to 1.</li>";
	$error_count++;
}

$update_table = $prefix."styles";
$data = array('brewStyleReqSpec' => '1');
$db_conn->where ('brewStyleGroup', 'C2');
$db_conn->where ('brewStyleNum', 'D');
$db_conn->where ('brewStyleVersion', 'BJCP2021');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() === 0) $v2710_update .= "<li>BJCP 2021 Style C2D updated.</li>";
else {
	$v2710_update .= "<li class=\"text-danger\">BJCP 2021 Style C2D NOT updated. The brewStyleReqSpec column value could not be changed to 1.</li>";
	$error_count++;
}

$update_table = $prefix."styles";
$data = array('brewStyleReqSpec' => '1');
$db_conn->where ('brewStyleGroup', 'C2');
$db_conn->where ('brewStyleNum', 'E');
$db_conn->where ('brewStyleVersion', 'BJCP2021');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() === 0) $v2710_update .= "<li>BJCP 2021 Style C2E updated.</li>";
else {
	$v2710_update .= "<li class=\"text-danger\">BJCP 2021 Style C2E NOT updated. The brewStyleReqSpec column value could not be changed to 1.</li>";
	$error_count++;
}

$update_table = $prefix."styles";
$data = array('brewStyleReqSpec' => '1');
$db_conn->where ('brewStyleGroup', 'C2');
$db_conn->where ('brewStyleNum', 'F');
$db_conn->where ('brewStyleVersion', 'BJCP2021');
$result = $db_conn->update ($update_table, $data);
if ($db_conn->getLastErrno() === 0) $v2710_update .= "<li>BJCP 2021 Style C2F updated.</li>";
else {
	$v2710_update .= "<li class=\"text-danger\">BJCP 2021 Style C2F NOT updated. The brewStyleReqSpec column value could not be changed to 1.</li>";
	$error_count++;
}

// This block predates the 3.0.3 bottle-label expansion, which densely reused the whole
// 0-11 numeric range for new, legitimate options - so "0", "1", and "2" (checked below)
// no longer uniquely identify an old/deprecated form the way they did when this was
// written. With no version gate, this runs unconditionally on every update, so treating
// any numeric value as something to remap would silently overwrite a modern install's
// deliberately-chosen preference (e.g. "3" = Anonymous - Larger Printed Random Number
// with Barcode/QR Code) every time a same-version hotfix forces this file to re-run.
// Only the non-numeric legacy letter codes ("C","E") are unambiguous leftovers here.
if ((isset($row_current_prefs['prefsEntryForm'])) && (!is_numeric($row_current_prefs['prefsEntryForm'])) && ($row_current_prefs['prefsEntryForm'] !== "")) {

	if ($row_current_prefs['prefsEntryForm'] == "C") $data = array('prefsEntryForm' => "5");
	elseif ($row_current_prefs['prefsEntryForm'] == "E") $data = array('prefsEntryForm' => "7");
	else $data = array('prefsEntryForm' => "5");

	$update_table = $prefix."preferences";
	$db_conn->where ('id', 1);
	if ($db_conn->update ($update_table, $data)) $v2710_update .= "<li>Printed Entry Bottle/Can Label updated in the preferences table.</li>";
	else {
		$v2710_update .= "<li>Printed Entry Bottle/Can Label NOT updated in the preferences table. Go to site preferences and select an entry form for users to attach to bottles/cans.</li>";
		$error_count++;
	}

}

if (!check_update("prefsUserEntryLimitDates", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsUserEntryLimitDates` MEDIUMTEXT NULL DEFAULT NULL AFTER `prefsUSCLExLimit`;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v2710_update .= "<li>User incremental entry limit dates column added to preferences table.</li>";
	else {
		$v2710_update .= "<li>User incremental entry limit dates column NOT added to preferences table.</li>";
		$error_count++;
	}
}

if (($row_current_prefs['prefsTheme'] == "claussenii") || ($row_current_prefs['prefsTheme'] == "naardenensis")) {

	$update_table = $prefix."preferences";
	$data = array('prefsTheme' => 'default');
	$db_conn->where ('id', 1);
	$result = $db_conn->update ($update_table, $data);
	if ($db_conn->getLastErrno() === 0) $v2710_update .= "<li>Deprecated theme updated to BCOE&amp;M Default. To change, update your site preferences.</li>";
	else {
		$v2710_update .= "<li class=\"text-danger\">Theme NOT updated. You'll need to update it manually. To change, update your site preferences.</li>";
		$error_count++;
	}

}

$v2710_update .= "<li>Claussenii and Naardenensis themes are deprecated and were removed due to accessibility issues.</li>";

if (!$setup_running) $v2710_update .= "</ul>";

$this_update_version_block = $versions['2.7.1.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v2710)) $output_run_update .= $v2710_update;

/**
 * ----------------------------------------------- 3.0.0 ----------------------------------------------
 * Add ability to store email SMTP variables.
 * Remove temperature, weight, and volume measurement.
 * Add column to prefs table to house style-based entry limits.
 * Add BJCP 2025 Cider Styles.
 * Look at current cider entries and map to new style.
 * Update Doppelbock entry instructions to "The entrant must specify whether the entry is a pale or a dark variant."
 */

$error_count_before_v3000 = $error_count;
$v3000_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3000_update .= "<p>";
	$v3000_update .= "<strong>Version 3.0.0.0 Updates</strong>";
	$v3000_update .= "</p>";
}

elseif ($update_running) {
	$v3000_update .= "<h4>Version 3.0.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3000_update .= "<ul>";

if (!check_update("prefsMHPDisplay", $prefix."preferences")) {
	
	if (check_update("prefsGoogle", $prefix."preferences"))	$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsGoogle` `prefsMHPDisplay` TINYINT(1) NULL;", $prefix."preferences");
	else $sql = sprintf("ALTER TABLE `%s` ADD `prefsMHPDisplay` TINYINT(1) NULL;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>Enable/Disable MHP Display column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>Enable/Disable MHP Display column NOT added to preferences table.</li>";
		$error_count++;
	}

	if ((isset($row_current_prefs['prefsProEdition'])) && ($row_current_prefs['prefsProEdition'] == 1)) $prefsMHPDisplay = 0;
	else $prefsMHPDisplay = 1;

	$update_table = $prefix."preferences";
	$data = array(
		'prefsMHPDisplay' => $prefsMHPDisplay,
	);

	$db_conn->where ('id', 1);
	$result = $db_conn->update ($update_table, $data);

}

if (!check_update("prefsEmailSMTP", $prefix."preferences")) {
	
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsEmailSMTP` TINYINT(1) NULL AFTER `id`;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>SMTP Email Enable column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>SMTP Email Enable column NOT added to preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEmailHost", $prefix."preferences")) {
	
	if (check_update("prefsTemp", $prefix."preferences")) $sql = sprintf("ALTER TABLE `%s` CHANGE `prefsTemp` `prefsEmailHost` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."preferences");
	else $sql = sprintf("ALTER TABLE `%s` ADD `prefsEmailHost` TINYINT(1) NULL AFTER `id`;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>SMTP Email Host column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>SMTP Email Host column NOT added to preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEmailFrom", $prefix."preferences")) {
	
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsEmailFrom` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `prefsEmailHost`;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>SMTP \"From\" email column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>SMTP \"From\" email column NOT added to preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEmailUsername", $prefix."preferences")) {
	
	$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsWeight1` `prefsEmailUsername` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>SMTP Email Username column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>SMTP Email Username column NOT added to preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEmailPassword", $prefix."preferences")) {
	
	$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsWeight2` `prefsEmailPassword` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>SMTP Email Password column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>SMTP Email Password column NOT added to preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEmailEncrypt", $prefix."preferences")) {
	
	$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsLiquid1` `prefsEmailEncrypt` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>SMTP Email Encrypt column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>SMTP Email Encrypt column NOT added to preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEmailPort", $prefix."preferences")) {
	
	$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsLiquid2` `prefsEmailPort` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>SMTP Email Port column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>SMTP Email Port column NOT added to preferences table.</li>";
		$error_count++;
	}

	/**
	 * If the installation already has SMTP credentials input into the config.mail.php
	 * file, grab the var values and add to the newly updated DB columns.
	 * Otherwise, update with null or values already defined from preferences.
	 */

	$mail_default_from = "";
	$smtp_host = "";
	$smtp_username = "";
	$smtp_password = "";
	$smtp_secure = "";
	$smtp_port = "";
	$smtp_enable = 0;
	// $row_current_prefs was captured before this version's own schema changes ran, so
	// columns added earlier in this same update pass (e.g. prefsEmailCC, added above) may
	// not exist in it yet on installs upgrading from before that point.
	$prefsEmailRegConfirm = isset($row_current_prefs['prefsEmailRegConfirm']) ? $row_current_prefs['prefsEmailRegConfirm'] : 0;
	$prefsEmailCC = isset($row_current_prefs['prefsEmailCC']) ? $row_current_prefs['prefsEmailCC'] : 0;
	$prefsContact = isset($row_current_prefs['prefsContact']) ? $row_current_prefs['prefsContact'] : "N";

	$secretKey = base64_encode(bin2hex($password));
	$nacl = base64_encode(bin2hex($server_root));

	if (file_exists(CONFIG.'config.mail.php')) {

		include (CONFIG.'config.mail.php');
		if (!empty($mail_default_from)) $mail_default_from = sterilize($mail_default_from);
		if (!empty($smtp_host)) $smtp_host = sterilize($smtp_host);
		// Credential fields (username, password) are used verbatim for SMTP auth, never
		// rendered as HTML - sterilize() would HTML-encode special characters like &
		// into "&amp;", corrupting the actual username/password once decrypted.
		if (!empty($smtp_username)) $smtp_username = trim($smtp_username);
		if (!empty($smtp_secure)) $smtp_secure = sterilize($smtp_secure);
		if (!empty($smtp_port)) $smtp_port = sterilize($smtp_port);

		// Need to encrypt the password for storage in DB
		if (!empty($smtp_password)) {
			$smtp_password = trim($smtp_password);
			$smtp_password = simpleEncrypt($smtp_password, $secretKey, $nacl);
		}

	}

	// Also, if prefsEmailPort is not present, encrypt contestEntryFeePassword if presents
	if (!empty($row_comp_rules['contestEntryFeePassword'])) {

		$entry_fee_password = simpleEncrypt($row_comp_rules['contestEntryFeePassword'], $secretKey, $nacl);
		$data = array(
			'contestEntryFeePassword' => $entry_fee_password
		);
		$db_conn->where ('id', 1);
		$result = $db_conn->update ($prefix."contest_info", $data);

		if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>The Member Discount Password was encrypted in the competition information table.</li>";
		else {
			$v3000_update .= "<li>The Member Discount Password was NOT encrypted in the competition information table.</li>";
			$error_count++;
		}

	}

	if ((!empty($mail_default_from)) && (!empty($smtp_host)) && (!empty($smtp_username)) && (!empty($smtp_password)) && (!empty($smtp_secure)) && (!empty($smtp_port))) $smtp_enable = 1;

	/**
	 * If the current prefs indicate that the install was set up to send emails, 
	 * but did not have phpMailer set up, make the $smtp_enable var value 3. 
	 * This will trigger an alert in the Admin Dashboard.
	 */

	if (($smtp_enable == 0) && (($prefsEmailRegConfirm == 1) || ($prefsContact == "Y"))) $smtp_enable = 3;

	if (($smtp_enable == 0) || ($smtp_enable == 3)) {
		$prefsEmailRegConfirm = 0;
		$prefsEmailCC = 0;
		$prefsContact = "N";
	}

	$update_table = $prefix."preferences";
	$data = array(
		'prefsEmailSMTP' => $smtp_enable,
		'prefsEmailFrom' => blank_to_null($mail_default_from),
		'prefsEmailHost' => blank_to_null($smtp_host),
		'prefsEmailUsername' => blank_to_null($smtp_username),
		'prefsEmailPassword' => blank_to_null($smtp_password),
		'prefsEmailEncrypt' => blank_to_null($smtp_secure),
		'prefsEmailPort' => blank_to_null($smtp_port),
		'prefsEmailRegConfirm' => $prefsEmailRegConfirm,
		'prefsEmailCC' => $prefsEmailCC,
		'prefsContact' => $prefsContact
	);

	$db_conn->where ('id', 1);
	$result = $db_conn->update ($update_table, $data);

}

if (!check_update("prefsStyleLimits", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsStyleLimits` TEXT NULL DEFAULT NULL COMMENT 'JSON array of entry limits for the selected style set';", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>Entry limits by style column added to preferences table.</li>";
	else {
		$v3000_update .= "<li>Entry limits by style column NOT added to preferences table.</li>";
		$error_count++;
	}
}

if (!check_update("tableEntryLimit", $prefix."judging_tables")) {
	if (check_update("tableJudges", $prefix."judging_tables")) $sql = sprintf("ALTER TABLE `%s` CHANGE `tableJudges` `tableEntryLimit` INT(11) NULL DEFAULT NULL;", $prefix."judging_tables");
	else $sql = sprintf("ALTER TABLE `%s` ADD `tableEntryLimit` INT(11) NULL DEFAULT NULL;", $prefix."judging_tables");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>Table entry limit column added to judging preferences table.</li>";
	else {
		$v3000_update .= "<li>Table entry limit column NOT added to judging preferences table.</li>";
		$error_count++;
	}
}

if (!check_update("brewStyleAtLimit", $prefix."styles")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `brewStyleAtLimit` INT(1) NULL DEFAULT NULL;", $prefix."styles");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>At entry limit column added to the styles table.</li>";
	else {
		$v3000_update .= "<li>At entry limit column NOT added to the styles table.</li>";
		$error_count++;
	}
}

if (!check_update("judgingLocNotes", $prefix."judging_locations")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `judgingLocNotes` MEDIUMTEXT NULL DEFAULT NULL ;", $prefix."judging_locations");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3000_update .= "<li>Notes column added to the judging locations table.</li>";
	else {
		$v3000_update .= "<li>Notes column NOT added to the judging locations table.</li>";
		$error_count++;
	}
}

// Add BJCP 2025 Cider Updates
if (($section == "setup") || (!check_new_style("C1","E","Spanish Cider","BJCP2025"))) include (UPDATE.'styles_bjcp_2025_update.php');

// Add AABC 2025 Cider Updates
if (($section == "setup") || (!check_new_style("20","05","Spanish Cider [BJCP C1E]","AABC2025"))) include (UPDATE.'styles_aabc_2025_update.php');

// Update NW Cider Cup Styles
include (UPDATE.'styles_nw_cider_cup_2025.php');

if (!$setup_running) $v3000_update .= "</ul>";

$this_update_version_block = $versions['3.0.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3000)) $output_run_update .= $v3000_update;

/**
 * ----------------------------------------------- 3.0.1 ----------------------------------------------
 * 
 */

$error_count_before_v3010 = $error_count;
$v3010_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3010_update .= "<p>";
	$v3010_update .= "<strong>Version 3.0.1.0 Updates</strong>";
	$v3010_update .= "</p>";
}

elseif ($update_running) {
	$v3010_update .= "<h4>Version 3.0.1</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3010_update .= "<ul>";

$v3010_update .= "<li>Added winners only address label download option.</li>";
$v3010_update .= "<li>Added entry limit per overall style option.</li>";$v3010_update .= "<li>Fixed club name freeform bug to address silent fails of accounting editing for selected users when club had \"illegal\" characters in it.</li>";
$v3010_update .= "<li>Fixed bug preventing Admins from setting table entry limits prior to entry registration.</li>";
$v3010_update .= "<li>Fixed BJCP reporting of BOS Judge points.</li>";
$v3010_update .= "<li>Fixed display bug where non-judging sessions were showing with judging sessions. They are now separated.</li>";

if (!$setup_running) $v3010_update .= "</ul>";

$this_update_version_block = $versions['3.0.1.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3010)) $output_run_update .= $v3010_update;


/**
 * ----------------------------------------------- 3.0.2 ----------------------------------------------
 * 
 */

$error_count_before_v3020 = $error_count;
$v3020_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3020_update .= "<p>";
	$v3020_update .= "<strong>Version 3.0.2.0 Updates</strong>";
	$v3020_update .= "</p>";
}

elseif ($update_running) {
	$v3020_update .= "<h4>Version 3.0.2</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3020_update .= "<ul>";
$v3020_update .= "<li>Moved clubs master list to primary and secondary CDN sources with local redundancies should those fail to load.</li>";

// Updates Below

if (!$setup_running) $v3020_update .= "</ul>";

$this_update_version_block = $versions['3.0.2.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3020)) $output_run_update .= $v3020_update;


/**
 * ----------------------------------------------- 3.0.3 ----------------------------------------------
 * Extend prefsEntryForm to utilize INT(2) so that a value greater than 9 can be entered.
 * Parallel to the expansion of bottle label options.
 */

$error_count_before_v3030 = $error_count;
$v3030_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3030_update .= "<p>";
	$v3030_update .= "<strong>Version 3.0.3.0 Updates</strong>";
	$v3030_update .= "</p>";
}

elseif ($update_running) {
	$v3030_update .= "<h4>Version 3.0.3</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3030_update .= "<ul>";

// Updates Below
$sql = sprintf("ALTER TABLE `%s` CHANGE `prefsEntryForm` `prefsEntryForm` INT(2) NULL DEFAULT NULL;", $prefix."preferences");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v3030_update .= "<li>prefsEntryForm column changed to INT(2).</li>";
else {
	$v3030_update .= "<li>prefsEntryForm column NOT changed to INT(2)</li>";
	$error_count++;
}

$v3030_update .= "<li>Expanded bottle label options to include seven anonymous and four standard choices.</li>";
$v3030_update .= "<li>Added BJCP Certified Cider and/or Mead Only (for those judges that do not have a beer rank), Distinguished Certified, and Distinguished National ranks.</li>";
$v3030_update .= "<li>Corrected bug where shipping information was showing when shipping info display is disabled.</li>";
$v3030_update .= "<li>Corrected bug where Admins were not able to switch to the AABC 2025 style set.</li>";
$v3030_update .= "<li>Corrected minor security issues.</li>";

if (!$setup_running) $v3030_update .= "</ul>";

$this_update_version_block = $versions['3.0.3.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3030)) $output_run_update .= $v3030_update;


/**
 * ----------------------------------------------- 3.0.4 ----------------------------------------------
 * Unreleased version.
 * 
 * Corrects existing data affected by a double/triple HTML-entity-encoding bug: several plain-text
 * fields were run through HTMLPurifier and sterilize() in an order that encoded characters like "&"
 * more than once before storage, so they later displayed literally as "&amp;" instead of "&". The
 * code paths that caused this have already been fixed; this one-time pass normalizes existing rows
 * to match, by fully unwinding however many encoding layers accumulated on a given row (handles rows
 * with an inconsistent history correctly, without needing to know how many layers each one has) and
 * reapplying exactly the sanitization the fixed code now uses.
 */

$error_count_before_v3040 = $error_count;
$v3040_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3040_update .= "<p>";
	$v3040_update .= "<strong>Version 3.0.4.0 Updates (Unreleased Working Version)</strong>";
	$v3040_update .= "</p>";
}

elseif ($update_running) {
	$v3040_update .= "<h4>Version 3.0.4 (Unreleased Working Version)</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3040_update .= "<ul>";

// Updates Below

$v304_fully_decode = function ($value) {
	if ($value === null || $value === '') return $value;
	$prev = null;
	$current = (string) $value;
	$i = 0;
	while ($current !== $prev && $i < 6) {
		$prev = $current;
		$current = html_entity_decode($prev, ENT_QUOTES, 'UTF-8');
		$i++;
	}
	return $current;
};

$v304_cleanup_field_set = function ($db_conn, $table, $columns, $normalize) use ($v304_fully_decode) {
	$changed = 0;
	$rows = $db_conn->get($table);
	foreach ($rows as $row) {
		$updates = array();
		foreach ($columns as $col) {
			if (!array_key_exists($col, $row) || $row[$col] === null || $row[$col] === '') continue;
			$normalized = $normalize($v304_fully_decode($row[$col]));
			if ($normalized !== $row[$col]) $updates[$col] = $normalized;
		}
		if (!empty($updates)) {
			$changed++;
			$db_conn->where('id', $row['id']);
			$db_conn->update($table, $updates);
		}
	}
	return $changed;
};

$v304_purify_normalize = function ($raw) use ($purifier) { return $purifier->purify($raw); };
$v304_plain_normalize = function ($raw) { return trim(strip_tags($raw)); };

$v304_changed_brewer = $v304_cleanup_field_set(
	$db_conn,
	$prefix."brewer",
	array('brewerJudgeID', 'brewerBreweryName', 'brewerJudgeNotes', 'brewerFirstName', 'brewerLastName', 'brewerAddress', 'brewerCity', 'brewerState'),
	$v304_purify_normalize
);

// brewerBreweryInfo is a JSON column; only its 'TTB' key was affected.
$v304_rows_brewer_ttb = $db_conn->get($prefix."brewer");
foreach ($v304_rows_brewer_ttb as $v304_row_brewer_ttb) {
	if (empty($v304_row_brewer_ttb['brewerBreweryInfo'])) continue;
	$v304_info = json_decode($v304_row_brewer_ttb['brewerBreweryInfo'], true);
	if ((!is_array($v304_info)) || (!isset($v304_info['TTB'])) || ($v304_info['TTB'] === '')) continue;
	$v304_normalized_ttb = strtoupper($purifier->purify($v304_fully_decode($v304_info['TTB'])));
	if ($v304_normalized_ttb !== $v304_info['TTB']) {
		$v304_info['TTB'] = $v304_normalized_ttb;
		$db_conn->where('id', $v304_row_brewer_ttb['id']);
		$db_conn->update($prefix."brewer", array('brewerBreweryInfo' => json_encode($v304_info)));
		$v304_changed_brewer++;
	}
}

$v304_changed_tables = $v304_cleanup_field_set($db_conn, $prefix."judging_tables", array('tableName'), $v304_plain_normalize);
$v304_changed_styles = $v304_cleanup_field_set($db_conn, $prefix."style_types", array('styleTypeName'), $v304_plain_normalize);
$v304_changed_prefs = $v304_cleanup_field_set($db_conn, $prefix."preferences", array('prefsBestBrewerTitle', 'prefsBestClubTitle'), $v304_purify_normalize);

$v304_total_changed = $v304_changed_brewer + $v304_changed_tables + $v304_changed_styles + $v304_changed_prefs;

if ($v304_total_changed > 0) $v3040_update .= "<li>Corrected data affected by a double/triple HTML-entity-encoding bug (".$v304_total_changed." row(s) normalized).</li>";

if (!$setup_running) $v3040_update .= "</ul>";

$this_update_version_block = $versions['3.0.4.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3040)) $output_run_update .= $v3040_update;


/**
 * ----------------------------------------------- 3.1.0 ----------------------------------------------
 * Extends the 3.0.4 double/triple HTML-entity-encoding cleanup to additional tables, closes gaps
 * found in the archive process, corrects several notice-level and logic bugs surfaced during a full
 * QA pass, and widens the entry fee columns to better support foreign currencies (#1714).
 */

$error_count_before_v3100 = $error_count;
$v3100_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3100_update .= "<p>";
	$v3100_update .= "<strong>Version 3.1.0.0 Updates</strong>";
	$v3100_update .= "</p>";
}

elseif ($update_running) {
	$v3100_update .= "<h4>Version 3.1.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3100_update .= "<ul>";

// Updates Below
$v3100_update .= "<li>Fixed a bug that could cause special characters in Custom Categories comments to display incorrectly.</li>";
$v3100_update .= "<li>Fixed an issue where files with apostrophes or special characters in the name would fail to upload with no error shown.</li>";
$v3100_update .= "<li>Fixed a bug that could produce incorrect results when using the BJCP 2025 or AABC 2025 style sets.</li>";
$v3100_update .= "<li>Fixed minor display issues on archived judging tables and scores pages.</li>";
$v3100_update .= "<li>Fixed BJCP entry-count reporting to follow BJCP's official judged, received, paid, total precedence.</li>";
$v3100_update .= "<li>Fixed the BJCP export incorrectly counting ribbon winners as Best of Show entries when no BOS panel was held.</li>";
$v3100_update .= "<li>Fixed judge ID validation to accept the newer BJCP TEMP#### ID format.</li>";
$v3100_update .= "<li>Fixed several errors in BJCP judge point calculations, including sessions being counted more than once, the daily point cap not always applying correctly, and BOS-only judges not receiving credit for their session.</li>";
$v3100_update .= "<li>Judges and Regular Admins can now use several judging/scoring pages that previously failed to load correctly for them.</li>";
$v3100_update .= "<li>Fixed missing checklist items on some structured judging scoresheets, including the Northwest Cider Cup form, when editing a previously saved evaluation.</li>";
$v3100_update .= "<li>Fixed a display bug that prevented descriptors from showing on the full scoresheet display and download.</li>";
$v3100_update .= "<li>Minor bug fixes and security hardening.</li>";

/**
 * ----------------------------------------------- 3.1.0 ----------------------------------------------
 * Extends the 3.0.4 double/triple HTML-entity-encoding cleanup (above) to the tables and archives it
 * missed. The 3.0.4 pass only covered brewer, judging_tables, style_types, and preferences on the
 * live tables. Reuses the same fully_decode()/cleanup_field_set() logic defined there; only the
 * table/column list and the archive loop are new here.
 */
$v3100_dbl_enc_cleanup_ttb = function ($db_conn, $table) use ($v304_fully_decode, $purifier) {
	$changed = 0;
	$rows = $db_conn->get($table);
	foreach ($rows as $row) {
		if (empty($row['brewerBreweryInfo'])) continue;
		$info = json_decode($row['brewerBreweryInfo'], true);
		if ((!is_array($info)) || (!isset($info['TTB'])) || ($info['TTB'] === '')) continue;
		$normalized = strtoupper($purifier->purify($v304_fully_decode($info['TTB'])));
		if ($normalized !== $info['TTB']) {
			$changed++;
			$info['TTB'] = $normalized;
			$db_conn->where('id', $row['id']);
			$db_conn->update($table, array('brewerBreweryInfo' => json_encode($info)));
		}
	}
	return $changed;
};

$v3100_dbl_enc_changed = 0;

// --- live tables the 3.0.4 pass missed ---
$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $prefix."brewing", array('brewName', 'brewComments', 'brewCoBrewer', 'brewPossAllergens', 'brewAdminNotes', 'brewStaffNotes', 'brewBoxNum', 'brewPouring', 'brewInfo', 'brewInfoOptional'), $v304_purify_normalize);
$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $prefix."mods", array('mod_name', 'mod_description'), $v304_plain_normalize);
$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $prefix."sponsors", array('sponsorName', 'sponsorText'), $v304_purify_normalize);
$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $prefix."special_best_info", array('sbi_name', 'sbi_description'), $v304_plain_normalize);
$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $prefix."special_best_data", array('sbd_comments'), $v304_plain_normalize);

$v3100_dbl_enc_evaluation_table = $prefix."evaluation";
if (table_exists($v3100_dbl_enc_evaluation_table)) {
	$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $v3100_dbl_enc_evaluation_table, array('evalSpecialIngredients', 'evalOtherNotes', 'evalAromaComments', 'evalAppearanceComments', 'evalFlavorComments', 'evalMouthfeelComments', 'evalOverallComments', 'evalBottleNotes'), $v304_purify_normalize);
}

// --- archived competitions: preferences, mods, and sponsors are never archived (only one live copy
// of each ever exists, already covered above), but brewer, brewing, judging_tables, style_types,
// special_best_info, special_best_data, and evaluation each get a per-archive suffixed table. Not
// every archive necessarily has every one of these (older archives predate some features, and
// evaluation is only archived if that installation had the evaluation feature in use at the time),
// so each is checked with table_exists() first and skipped if absent.
foreach ($archive_suffixes as $v3100_dbl_enc_suffix) {

	$v3100_dbl_enc_archived_brewer = $prefix."brewer_".$v3100_dbl_enc_suffix;
	if (table_exists($v3100_dbl_enc_archived_brewer)) {
		$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $v3100_dbl_enc_archived_brewer, array('brewerJudgeID', 'brewerBreweryName', 'brewerJudgeNotes', 'brewerFirstName', 'brewerLastName', 'brewerAddress', 'brewerCity', 'brewerState'), $v304_purify_normalize);
		$v3100_dbl_enc_changed += $v3100_dbl_enc_cleanup_ttb($db_conn, $v3100_dbl_enc_archived_brewer);
	}

	$v3100_dbl_enc_archived_brewing = $prefix."brewing_".$v3100_dbl_enc_suffix;
	if (table_exists($v3100_dbl_enc_archived_brewing)) {
		$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $v3100_dbl_enc_archived_brewing, array('brewName', 'brewComments', 'brewCoBrewer', 'brewPossAllergens', 'brewAdminNotes', 'brewStaffNotes', 'brewBoxNum', 'brewPouring', 'brewInfo', 'brewInfoOptional'), $v304_purify_normalize);
	}

	$v3100_dbl_enc_archived_judging_tables = $prefix."judging_tables_".$v3100_dbl_enc_suffix;
	if (table_exists($v3100_dbl_enc_archived_judging_tables)) {
		$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $v3100_dbl_enc_archived_judging_tables, array('tableName'), $v304_plain_normalize);
	}

	$v3100_dbl_enc_archived_style_types = $prefix."style_types_".$v3100_dbl_enc_suffix;
	if (table_exists($v3100_dbl_enc_archived_style_types)) {
		$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $v3100_dbl_enc_archived_style_types, array('styleTypeName'), $v304_plain_normalize);
	}

	$v3100_dbl_enc_archived_sbi = $prefix."special_best_info_".$v3100_dbl_enc_suffix;
	if (table_exists($v3100_dbl_enc_archived_sbi)) {
		$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $v3100_dbl_enc_archived_sbi, array('sbi_name', 'sbi_description'), $v304_plain_normalize);
	}

	$v3100_dbl_enc_archived_sbd = $prefix."special_best_data_".$v3100_dbl_enc_suffix;
	if (table_exists($v3100_dbl_enc_archived_sbd)) {
		$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $v3100_dbl_enc_archived_sbd, array('sbd_comments'), $v304_plain_normalize);
	}

	$v3100_dbl_enc_archived_evaluation = $prefix."evaluation_".$v3100_dbl_enc_suffix;
	if (table_exists($v3100_dbl_enc_archived_evaluation)) {
		$v3100_dbl_enc_changed += $v304_cleanup_field_set($db_conn, $v3100_dbl_enc_archived_evaluation, array('evalSpecialIngredients', 'evalOtherNotes', 'evalAromaComments', 'evalAppearanceComments', 'evalFlavorComments', 'evalMouthfeelComments', 'evalOverallComments', 'evalBottleNotes'), $v304_purify_normalize);
	}

}

if ($v3100_dbl_enc_changed > 0) $v3100_update .= "<li>Fixed garbled special characters (like curly quotes turning into strange symbols) showing up in more places: entry names and comments, Custom Categories, Mods, Sponsors, and judge evaluation data, including in archived competitions (".$v3100_dbl_enc_changed." field(s) normalized).</li>";

if ((check_mysql_data_type("contestEntryFee",$prefix."contest_info")) != 246) {

	// Change the data type (246 is DECIMAL/NEWDECIMAL).
	// Widened from float(6,2)/int(11) to decimal(9,2) to better support foreign currencies. #1714
	$sql = sprintf("ALTER TABLE `%s`
		CHANGE `contestEntryFee` `contestEntryFee` DECIMAL(9,2) DEFAULT NULL,
		CHANGE `contestEntryFee2` `contestEntryFee2` DECIMAL(9,2) DEFAULT NULL,
		CHANGE `contestEntryFeePasswordNum` `contestEntryFeePasswordNum` DECIMAL(9,2) DEFAULT NULL;",
		$prefix."contest_info");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3100_update .= "<li>Entry fee amounts now support more foreign currency formats without being cut off.</li>";
	else {
		$v3100_update .= "<li class=\"text-danger\">Entry fee amounts were NOT updated to support more foreign currency formats. Please contact support.</li>";
		$error_count++;
	}

}
/**
 * ----------------------------------------------- 3.1.0 ----------------------------------------------
 * Normalize competition timestamps saved before the to_utc_epoch() fix.
 *
 * Prior to 3.1.0, competition date fields were stored via bare strtotime()
 * which interpreted form input in the PHP server's default timezone rather
 * than the admin's prefsTimeZone. New saves (3.1.0+) use to_utc_epoch() and
 * store a true UTC Unix epoch. This one-time backfill re-interprets each
 * previously stored epoch as wall time in the admin's prefsTimeZone and
 * re-stores the correct UTC epoch, so old and new records agree.
 *
 * Only live tables are migrated; archived competitions are frozen snapshots
 * and are intentionally left untouched. Values that are empty, zero, or not
 * a 10-digit Unix epoch (e.g. the prefsWinnerDelay "never" sentinel
 * 2145916800) are skipped.
 */

$v310_timezone_raw = 0.0;
$v310_row_prefs = $db_conn->rawQueryOne(sprintf("SELECT prefsTimeZone FROM %s WHERE id='1'", $prefix."preferences"));
if ((is_array($v310_row_prefs)) && (isset($v310_row_prefs['prefsTimeZone'])) && ($v310_row_prefs['prefsTimeZone'] !== '') && ($v310_row_prefs['prefsTimeZone'] !== null)) {
	$v310_timezone_raw = (float) $v310_row_prefs['prefsTimeZone'];
}

$v310_normalize_ts = function ($value) use ($v310_timezone_raw) {
	return normalize_competition_ts($value, $v310_timezone_raw);
};

$v310_ts_migrate = function ($db_conn, $table, $columns) use ($v310_normalize_ts) {
	$changed = 0;
	$rows = $db_conn->get($table);
	foreach ($rows as $row) {
		$updates = array();
		foreach ($columns as $col) {
			if (!array_key_exists($col, $row)) continue;
			$normalized = $v310_normalize_ts($row[$col]);
			if ($normalized !== $row[$col]) $updates[$col] = $normalized;
		}
		if (!empty($updates)) {
			$changed++;
			$db_conn->where('id', $row['id']);
			$db_conn->update($table, $updates);
		}
	}
	return $changed;
};

$v310_changed = 0;
$v310_changed += $v310_ts_migrate($db_conn, $prefix."contest_info", array(
	'contestRegistrationOpen', 'contestRegistrationDeadline',
	'contestEntryOpen', 'contestEntryDeadline', 'contestEntryEditDeadline',
	'contestJudgeOpen', 'contestJudgeDeadline', 'contestAwardsLocDate',
	'contestShippingOpen', 'contestShippingDeadline',
	'contestDropoffOpen', 'contestDropoffDeadline'
));
$v310_changed += $v310_ts_migrate($db_conn, $prefix."judging_preferences", array(
	'jPrefsJudgingOpen', 'jPrefsJudgingClosed'
));
$v310_changed += $v310_ts_migrate($db_conn, $prefix."judging_locations", array(
	'judgingDate', 'judgingDateEnd'
));
$v310_changed += $v310_ts_migrate($db_conn, $prefix."preferences", array(
	'prefsWinnerDelay'
));

if ($v310_changed > 0) $v3100_update .= "<li>Corrected ".$v310_changed." competition date/time value(s) that could have displayed incorrectly due to a timezone bug.</li>";

if (!check_update("prefsHeroImages", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsHeroImages` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT 'JSON map of hero banner image filename to active flag';",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3100_update .= "<li>Added the ability to manage hero banner images for your competition's homepage.</li>";
	else {
		$v3100_update .= "<li class=\"text-danger\">Hero banner image management could NOT be enabled. Please contact support.</li>";
		$error_count++;
	}

}

if (!check_update("prefsLanguageToggle", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s`
		ADD `prefsLanguageToggle` CHAR(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT 'Allow visitors to switch their own display language at runtime',
		ADD `prefsLanguageOptions` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT 'JSON array of language codes selectable via the runtime language toggle';",
		$prefix."preferences");
	$result = $db_conn->rawQuery($sql);

	if ($db_conn->getLastErrno() === 0) {

		$v3100_update .= "<li>Added a language toggle so visitors can switch the site's display language.</li>";

		// Carry forward any existing config.php-based settings, so installs that
		// already turned this on via $enable_language_toggle don't silently lose
		// it on upgrade.
		$v310_lang_toggle = ((isset($enable_language_toggle)) && ($enable_language_toggle)) ? 'Y' : 'N';

		if ((isset($override_languages)) && (is_array($override_languages)) && (!empty($override_languages))) {
			$v310_lang_options = json_encode(array_keys($override_languages));
		}
		else {
			$v310_lang_options = json_encode(array("pt-BR","cs-CZ","en-GB","en-US","fr-FR","hu-HU","es-419"));
		}

		$update_table = $prefix."preferences";
		$data = array(
			'prefsLanguageToggle' => $v310_lang_toggle,
			'prefsLanguageOptions' => $v310_lang_options
		);
		$db_conn->where ('id', 1);
		$result = $db_conn->update ($update_table, $data);

		if ($db_conn->getLastErrno() === 0) {
			$v3100_update .= "<li>Language toggle settings were set up".(($v310_lang_toggle == 'Y') ? ", carrying over your existing default language" : "").".</li>";
		}
		else {
			$v3100_update .= "<li class=\"text-danger\">The language toggle could NOT be fully set up. Please contact support.</li>";
			$error_count++;
		}

	}
	else {
		$v3100_update .= "<li class=\"text-danger\">The language toggle feature could NOT be enabled. Please contact support.</li>";
		$error_count++;
	}

}

/**
 * ----------------------------------------------- 3.1.0 ----------------------------------------------
 * The brewCoBrewer column (added 1.1.6.0) and brewMead1/brewMead2/brewMead3
 * columns were never backfilled onto archived brewing_<suffix> tables the way
 * later columns (brewABV, brewStyleType, etc.) were. Archives created before
 * those columns existed on the live table are missing them entirely, which
 * throws a fatal "Unknown column" error when the admin entries list query
 * selects them by name against an old archive.
 */
$v310_missing_archive_cols = array(
	'brewCoBrewer' => "VARCHAR(255) NULL DEFAULT NULL",
	'brewMead1' => "VARCHAR(25) NULL DEFAULT NULL",
	'brewMead2' => "VARCHAR(25) NULL DEFAULT NULL",
	'brewMead3' => "VARCHAR(25) NULL DEFAULT NULL",
);

$v310_archive_tables_fixed = array();
$v310_archive_col_errors = 0;

foreach ($archive_suffixes as $suffix) {

	$archive_brewing_table = $prefix."brewing_".$suffix;

	foreach ($v310_missing_archive_cols as $v310_col => $v310_col_def) {

		if (!check_update($v310_col, $archive_brewing_table)) {

			$sql = sprintf("ALTER TABLE `%s` ADD `%s` %s;", $archive_brewing_table, $v310_col, $v310_col_def);
			$result = $db_conn->rawQuery($sql);
			if ($db_conn->getLastErrno() === 0) $v310_archive_tables_fixed[$suffix] = TRUE;
			else $v310_archive_col_errors++;

		}

	}

}

if (count($v310_archive_tables_fixed) > 0) $v3100_update .= "<li>Fixed a crash that could happen when viewing entry lists from ".count($v310_archive_tables_fixed)." older archived competition(s).</li>";
if ($v310_archive_col_errors > 0) {
	$v3100_update .= "<li class=\"text-danger\">Some older archived competitions could NOT be fixed. Please contact support.</li>";
	$error_count++;
}

/**
 * ----------------------------------------------- 3.1.0 ----------------------------------------------
 * Data hygiene: userAdminObfuscate allows NULL (rows inserted before this
 * column existed, or via any write path that didn't explicitly set it), and
 * NULL was being treated inconsistently rather than defaulting to the safe
 * "obfuscated" value. Separately, a bug in the make_admin form handler could
 * leave a Top-Level Admin (userLevel 0) obfuscated if the "Obfuscate Judging
 * Numbers?" checkbox was left checked, hiding judging numbers - and
 * therefore Pullsheets - from their own dashboard (GitHub issue #1744).
 */
$v310_obfuscate_fixed = 0;

$sql = sprintf("UPDATE `%s` SET `userAdminObfuscate` = 1 WHERE `userAdminObfuscate` IS NULL;", $prefix."users");
$db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v310_obfuscate_fixed += $db_conn->mysqli()->affected_rows;
else $error_count++;

$sql = sprintf("UPDATE `%s` SET `userAdminObfuscate` = 0 WHERE `userLevel` = 0 AND `userAdminObfuscate` <> 0;", $prefix."users");
$db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v310_obfuscate_fixed += $db_conn->mysqli()->affected_rows;
else $error_count++;

if ($v310_obfuscate_fixed > 0) $v3100_update .= "<li>Fixed a setting that could incorrectly hide judging numbers from ".$v310_obfuscate_fixed." account(s), including Top-Level Admins.</li>";

$sql = sprintf("UPDATE `%s` SET `brewStyleGroup` = '11' WHERE `brewStyleVersion` = 'BA2026' AND `brewStyleGroup` = '10';", $prefix."styles");
$result = $db_conn->rawQuery($sql);
if (($db_conn->getLastErrno() === 0) && ($db_conn->count > 0)) $v3100_update .= "<li>Fixed ".$db_conn->count." BA 2026 style(s) that were listed under the wrong category.</li>";

// Add BA 2026 Style Updates
if (($section == "setup") || (!check_new_style("01","01","Ordinary Bitter","BA2026"))) include (UPDATE.'styles_ba_2026_update.php');

/**
 * Backfill brewStyle/brewStyleType for AABC 2025 beer/mead entries saved blank by a
 * since-fixed bug: process_brewing.inc.php (and its check_carb()/check_sweetness()/
 * check_mead_strength()/check_special_ingredients() dependencies) only special-cased
 * BJCP2025's cider/non-cider split, not AABC2025's - so under an AABC2025 competition,
 * any entry whose style was a beer or mead (not a cider) resolved zero rows against
 * brewStyleVersion='AABC2025' alone (those styles remain under brewStyleVersion=
 * 'AABC2022'), leaving brewStyle/brewStyleType permanently NULL from the moment of
 * submission. Uses the same mixed-version predicate already proven correct in
 * includes/db/styles_special.db.php. Scoped to installs currently on AABC2025, for the
 * same reason as the New Zealand Pilsner re-tag above - brewCategorySort/brewSubCategory
 * codes are only meaningful relative to whichever style set is active. Safe to run more
 * than once: only ever touches rows where brewStyle is still blank.
 * See GitHub issue #1677.
 */
if ((!empty($row_current_prefs)) && ($row_current_prefs['prefsStyleSet'] == "AABC2025")) {
	$sql = sprintf("UPDATE `%s` b JOIN `%s` s ON b.brewCategorySort = s.brewStyleGroup AND b.brewSubCategory = s.brewStyleNum SET b.brewStyle = s.brewStyle, b.brewStyleType = s.brewStyleType WHERE (b.brewStyle IS NULL OR b.brewStyle = '') AND ((s.brewStyleVersion='AABC2025' AND s.brewStyleType='2') OR (s.brewStyleVersion='AABC2022' AND s.brewStyleType !='2') OR s.brewStyleOwn='custom');", $prefix."brewing", $prefix."styles");
	$db_conn->rawQuery($sql);
	if (($db_conn->getLastErrno() === 0) && ($db_conn->count > 0)) $v3100_update .= "<li>Backfilled the style name for ".$db_conn->count." AABC 2025 beer/mead entries that were saved with a blank style due to a since-fixed bug.</li>";
	elseif ($db_conn->getLastErrno() !== 0) {
		$v3100_update .= "<li>Backfill of AABC 2025 beer/mead entry style names failed. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
		$error_count++;
	}
}

/**
 * eval/scoresheet.eval.php and pub/eval_scoresheet.pub.php resolved an entry's style
 * via brewStyleGroup+brewStyleNum+brewStyleVersion, but never special-cased custom
 * styles the way process_brewing.inc.php's own entry-registration lookups already
 * did - so a judge scoresheet for an entry under a custom (non-cider) style,
 * submitted while the competition's active style set was BJCP2025, resolved zero
 * rows (custom styles are always tagged with the literal active prefsStyleSet at
 * creation time, but the scoresheet lookup re-derives 'BJCP2021' for anything not
 * starting with "C"). This left evalStyle NULL on the judge's evaluation row, which
 * cascades into judging_scores.scoreType being saved as 0 once that score is
 * imported (ajax/import_scores.ajax.php derives scoreType from evalStyle) - hiding
 * the entry from every scoreType-filtered screen (Best of Show entry/place
 * management, in particular) despite it having a real, valid scorePlace. Backfill
 * evalStyle first: import_scores.ajax.php's own scoreType computation is otherwise
 * correct, so leaving evalStyle NULL would let a future score re-import silently
 * revert the scoreType correction below. Safe to run more than once: only touches
 * rows still NULL.
 */
$sql = sprintf("UPDATE `%s` e JOIN `%s` b ON b.id = e.eid JOIN `%s` s ON s.brewStyleGroup = b.brewCategorySort AND s.brewStyleNum = b.brewSubCategory AND s.brewStyleOwn = 'custom' SET e.evalStyle = s.id WHERE e.evalStyle IS NULL;", $prefix."evaluation", $prefix."brewing", $prefix."styles");
$db_conn->rawQuery($sql);
if (($db_conn->getLastErrno() === 0) && ($db_conn->count > 0)) $v3100_update .= "<li>Backfilled the recorded style for ".$db_conn->count." judge evaluation(s) under a custom style that were saved without one due to a since-fixed bug.</li>";
elseif ($db_conn->getLastErrno() !== 0) {
	$v3100_update .= "<li>Could not check judge evaluations for a since-fixed custom-style bug. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

/**
 * Companion fix to the evalStyle backfill immediately above - corrects the
 * downstream judging_scores.scoreType values already saved as 0 by the same bug.
 * scoreType=0 is never a legitimate value (it's always a real style_types.id, 1 or
 * higher), so any row still at 0 that matches a real custom style unambiguously is
 * safe to correct. Safe to run more than once: only touches rows still at
 * scoreType=0.
 */
$sql = sprintf("UPDATE `%s` js JOIN `%s` b ON b.id = js.eid JOIN `%s` s ON s.brewStyleGroup = b.brewCategorySort AND s.brewStyleNum = b.brewSubCategory AND s.brewStyleOwn = 'custom' SET js.scoreType = s.brewStyleType WHERE (js.scoreType = 0 OR js.scoreType IS NULL) AND s.brewStyleType IS NOT NULL AND s.brewStyleType <> '';", $prefix."judging_scores", $prefix."brewing", $prefix."styles");
$db_conn->rawQuery($sql);
if (($db_conn->getLastErrno() === 0) && ($db_conn->count > 0)) $v3100_update .= "<li>Corrected the Best of Show category for ".$db_conn->count." entr(y/ies) under a custom style that were incorrectly hidden from Best of Show due to a since-fixed bug.</li>";
elseif ($db_conn->getLastErrno() !== 0) {
	$v3100_update .= "<li>Could not check for entries hidden from Best of Show by a since-fixed custom-style bug. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

/**
 * GitHub issue #1754: judging_assignments.assignLocation is a snapshot of a table's
 * location taken when each assignment was made, not a live reference - editing a
 * table's location afterward (process_judging_tables.inc.php) never retroactively
 * updated it on judges/stewards already assigned there (now fixed). Left stale, it
 * broke unassign() (lib/admin.lib.php, also now fixed to match by assignTable
 * instead) - the id needed to remove that person from the table never resolved, so
 * they appeared permanently stuck no matter how many times an admin tried to remove
 * them - and it could still cause incorrect cross-table conflict detection elsewhere
 * (unavailable()) even after that fix. Re-sync every assignment's assignLocation to
 * its table's current location. Safe to run more than once: only touches rows that
 * still differ.
 */
$sql = sprintf("UPDATE `%s` ja JOIN `%s` jt ON jt.id = ja.assignTable SET ja.assignLocation = jt.tableLocation WHERE NOT (ja.assignLocation <=> jt.tableLocation);", $prefix."judging_assignments", $prefix."judging_tables");
$db_conn->rawQuery($sql);
if (($db_conn->getLastErrno() === 0) && ($db_conn->count > 0)) $v3100_update .= "<li>Corrected ".$db_conn->count." judge/steward table assignment(s) with an outdated session location, which could have prevented removing that person from a table due to a since-fixed bug.</li>";
elseif ($db_conn->getLastErrno() !== 0) {
	$v3100_update .= "<li>Could not check judge/steward table assignments for an outdated session location. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

if (!check_update("prefsSessionTimeout", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsSessionTimeout` INT(4) NULL DEFAULT NULL COMMENT 'Minutes of inactivity before auto-logout; NULL falls back to \$session_expire_after in config.php';",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3100_update .= "<li>Added the ability to set a custom session (auto-logout) timeout for your competition.</li>";
	else {
		$v3100_update .= "<li class=\"text-danger\">Custom session timeout could NOT be enabled. Please contact support.</li>";
		$error_count++;
	}

}

// Queries information_schema rather than SHOW INDEX - some MySQL/MariaDB versions don't
// support preparing SHOW statements at all, and MysqliDb always prepares queries, so a
// SHOW-based check can fail outright on those servers. Matches the styles-table PRIMARY KEY
// check earlier in this file.
$db_conn->where('table_schema', $database);
$db_conn->where('table_name', $prefix."judging_flights");
$db_conn->where('index_name', 'flightEntryID');
$row_flight_entry_unique = $db_conn->getOne('information_schema.statistics');

if (!$row_flight_entry_unique) {

	/**
	 * GitHub issues #1641, #1415, #1041: judging_flights never enforced one row per entry,
	 * and the "Define Flights" add-action (process_judging_flights.inc.php) would blindly
	 * INSERT a row for an entry without checking whether it already had one from a previous
	 * table assignment (e.g. its style/category was later moved to a different, not-yet-
	 * flighted table). The result: some entries end up with two judging_flights rows - one
	 * stale, one current - and every report that looks up "this entry's table" with no
	 * ORDER BY can non-deterministically return either one, so different reports (pullsheets
	 * vs. the CSV export, for example) can disagree about which table an entry is on. Clean
	 * up any duplicates already on disk (keeping the highest id - the most recently created
	 * row, i.e. the last assignment actually made) before adding a constraint that prevents
	 * this from ever happening again.
	 */

	$sql = sprintf("DELETE jf1 FROM `%s` jf1 INNER JOIN `%s` jf2 ON jf1.flightEntryID = jf2.flightEntryID AND jf1.id < jf2.id WHERE jf1.flightEntryID IS NOT NULL;",$prefix."judging_flights",$prefix."judging_flights");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() !== 0) {
		$v3100_update .= "<li class=\"text-danger\">Could not check for duplicate judging table assignment records. Please contact support.</li>";
		$error_count++;
	}
	elseif ($db_conn->count > 0) $v3100_update .= "<li>Resolved ".$db_conn->count." duplicate judging table assignment record(s) that could have caused an entry to show an incorrect table on some reports.</li>";

	/**
	 * GitHub issue #1765: flightEntryID is a mediumtext column on installs whose
	 * judging_flights table predates 2.1.10 (it only ever holds one sterilized numeric
	 * entry id - see process_judging_flights.inc.php - but was never typed as an int on
	 * those installs), and MySQL/MariaDB has always required an explicit key length when
	 * indexing a BLOB/TEXT column. 20 characters comfortably covers any real entry id.
	 *
	 * GitHub issue #1781: that key length is only valid on a string column, though. Every
	 * install since 2.1.10 has had flightEntryID as int(11) instead (setup/install_db.
	 * setup.php), on which a key length is rejected outright (error 1089, "Incorrect
	 * prefix key; the used key part isn't a string") - so this ALTER has never actually
	 * succeeded for the vast majority of installs (anyone upgrading from a 2.x release),
	 * on PHP < 8.1 failing quietly (mysqli's old default report mode swallows the error
	 * into getLastErrno(), which is what the "could not be strengthened" message below was
	 * for) and on PHP 8.1+ as an uncaught mysqli_sql_exception that crashes every page
	 * load. Only use a key length when the column actually still needs one.
	 */
	$db_conn->where('table_schema', $database);
	$db_conn->where('table_name', $prefix."judging_flights");
	$db_conn->where('column_name', 'flightEntryID');
	$row_flight_entry_type = $db_conn->getOne('information_schema.columns', 'data_type AS col_type');

	$flight_entry_key_length = "(20)";
	if ((isset($row_flight_entry_type['col_type'])) && (!preg_match('/text|blob|char/i', $row_flight_entry_type['col_type']))) $flight_entry_key_length = "";

	$sql = sprintf("ALTER TABLE `%s` ADD UNIQUE KEY `flightEntryID` (`flightEntryID`%s);",$prefix."judging_flights",$flight_entry_key_length);
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3100_update .= "<li>Strengthened judging table assignments to prevent an entry from ever being recorded on two tables at once.</li>";
	else {
		$v3100_update .= "<li class=\"text-danger\">Judging table assignments could NOT be strengthened against duplicate records. Please contact support. <strong class=\"text-warning\">Error: ".htmlspecialchars($db_conn->getLastError())."</strong></li>";
		$error_count++;
	}

}

/**
 * GitHub issue #1751: two separate bugs left judging_flights.flightRound unusable.
 * (1) process_judging_flights.inc.php's "edit flights" action never set flightRound when
 * inserting a brand-new row for an entry that wasn't flighted anywhere yet (e.g. a
 * late-arriving entry added into an already-running table), leaving it NULL. (2)
 * process_judging_tables.inc.php's table add/edit actions only auto-assigned round 1 when
 * the table's location had EXACTLY one judging round configured - any other round count
 * (0, NULL, or more than 1) left it blank, which MySQL silently coerces to 0 in this int
 * column. Every round-scoped lookup on the judge/steward assignment screen (table_round(),
 * unassign(), already_assigned(), judge_alert()) does an exact WHERE ...Round = ?
 * comparison: NULL never matches anything, so a table with even one such row gets broken
 * judge-conflict shading and an "already assigned" state that always shows unchecked; 0 is
 * a real value so those lookups still match, but it fails the "> 0" check in
 * process_judging_assignments.inc.php, so assignments/role updates silently never save
 * either way. Backfill from another flighted round already in use for the same
 * table/flight, falling back to any other flighted round for the same table, and finally
 * to round 1 if the table has no other flighted round at all. Safe to run more than once:
 * only ever touches rows that are still NULL/0 after the previous pass.
 */
$sql = sprintf("UPDATE `%s` jf JOIN (SELECT flightTable, flightNumber, MAX(flightRound) AS round FROM `%s` WHERE flightRound IS NOT NULL AND flightRound != 0 GROUP BY flightTable, flightNumber) same_flight ON same_flight.flightTable = jf.flightTable AND same_flight.flightNumber = jf.flightNumber SET jf.flightRound = same_flight.round WHERE jf.flightRound IS NULL OR jf.flightRound = 0;",$prefix."judging_flights",$prefix."judging_flights");
$result = $db_conn->rawQuery($sql);
$flight_round_backfill_count = 0;
if ($db_conn->getLastErrno() === 0) $flight_round_backfill_count += $db_conn->count;
else {
	$v3100_update .= "<li class=\"text-danger\">Could not backfill missing judging round assignments (same-flight pass). <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

$sql = sprintf("UPDATE `%s` jf JOIN (SELECT flightTable, MAX(flightRound) AS round FROM `%s` WHERE flightRound IS NOT NULL AND flightRound != 0 GROUP BY flightTable) same_table ON same_table.flightTable = jf.flightTable SET jf.flightRound = same_table.round WHERE jf.flightRound IS NULL OR jf.flightRound = 0;",$prefix."judging_flights",$prefix."judging_flights");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $flight_round_backfill_count += $db_conn->count;
else {
	$v3100_update .= "<li class=\"text-danger\">Could not backfill missing judging round assignments (same-table pass). <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

$sql = sprintf("UPDATE `%s` SET flightRound = 1 WHERE flightRound IS NULL OR flightRound = 0;",$prefix."judging_flights");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $flight_round_backfill_count += $db_conn->count;
else {
	$v3100_update .= "<li class=\"text-danger\">Could not backfill missing judging round assignments (default-round pass). <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

if ($flight_round_backfill_count > 0) $v3100_update .= "<li>Resolved ".$flight_round_backfill_count." judging table assignment record(s) that were missing a judging round, which could have prevented judges/stewards from being assigned or their roles saved at that table.</li>";

/**
 * GitHub issue #1751: a blank/missing entry id in a "Define Flights" form submission used
 * to insert a judging_flights row with no flightEntryID rather than being rejected or
 * matched against an existing row - the dedup check there compares with `WHERE
 * flightEntryID = ?`, and MysqliDb renders a null value as the literal `= NULL`, which
 * never matches any row (not even other NULL rows) under standard SQL, so every occurrence
 * inserted a fresh phantom row instead of ever finding one already created. These
 * entry-less rows still count toward flight_entry_count()'s "N entries in this flight"
 * display, inflating it with entries that don't exist. The save-time code now skips a
 * blank id instead of inserting one; this just removes the junk rows already on disk.
 */
$sql = sprintf("DELETE FROM `%s` WHERE flightEntryID IS NULL;",$prefix."judging_flights");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) {
	if ($db_conn->count > 0) $v3100_update .= "<li>Removed ".$db_conn->count." judging table flight record(s) that had no entry attached, which could have inflated an \"entries in this flight\" count.</li>";
}
else {
	$v3100_update .= "<li class=\"text-danger\">Could not remove entry-less judging table flight records. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

/**
 * GitHub issue #1751: deleting a judging table used to try to clear its judge/steward
 * assignments by fetching judging_scores.id for that table (an unrelated table's row id)
 * and deleting judging_assignments WHERE id = <that score id> - deleting by the wrong
 * table's primary key instead of by assignTable, so the table's real assignments were
 * left behind pointing at a table id that no longer exists (and, if the id happened to
 * coincide, could have deleted a completely unrelated assignment elsewhere instead). Any
 * table ever deleted before the fix (see process_delete.inc.php) could have left orphaned
 * rows behind - clean up every judging_assignments row whose assignTable no longer exists.
 */
$sql = sprintf("DELETE ja FROM `%s` ja LEFT JOIN `%s` jt ON jt.id = ja.assignTable WHERE jt.id IS NULL;",$prefix."judging_assignments",$prefix."judging_tables");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) {
	if ($db_conn->count > 0) $v3100_update .= "<li>Removed ".$db_conn->count." judge/steward assignment record(s) left over from a previously-deleted table.</li>";
}
else {
	$v3100_update .= "<li class=\"text-danger\">Could not remove judge/steward assignments orphaned by a previously-deleted table. <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
	$error_count++;
}

/**
 * GitHub issue #1751: process_judging_locations.inc.php ran judgingLocName, judgingLocation,
 * and judgingLocNotes through sterilize() before saving, which HTML-entity-encodes non-numeric
 * strings (e.g. "Dan's Garage" -> "Dan&#39;s Garage"). Every display of these columns then
 * encodes them again via h(), so a location name/venue/notes containing any of & < > " ' shows
 * up on-screen as visibly broken entity text instead of the character the admin typed. The
 * save-time code is now fixed to store plain text, but rows saved before that fix still have
 * the entity-encoded text baked into the database and need a one-time decode back to plain
 * characters. html_entity_decode() only touches rows that actually contain an encoded
 * character, so it's a no-op (and safe to run again) for any row that was never affected.
 */
$db_conn->orderBy('id', 'ASC');
$rows_location_encoding = $db_conn->get($prefix."judging_locations", null, "id,judgingLocName,judgingLocation,judgingLocNotes");
$location_encoding_fix_count = 0;

if (!empty($rows_location_encoding)) {

	foreach ($rows_location_encoding as $row_location_encoding) {

		$data = array();

		foreach (array('judgingLocName','judgingLocation','judgingLocNotes') as $col) {
			if ($row_location_encoding[$col] === null) continue;
			$decoded = html_entity_decode($row_location_encoding[$col], ENT_QUOTES, 'UTF-8');
			if ($decoded !== $row_location_encoding[$col]) $data[$col] = $decoded;
		}

		if (!empty($data)) {

			$db_conn->where('id', $row_location_encoding['id']);
			$result = $db_conn->update($prefix."judging_locations", $data);
			if (!$result) {
				$v3100_update .= "<li class=\"text-danger\">Could not repair double-encoded text for judging location #".$row_location_encoding['id'].". <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
				$error_count++;
			}
			else $location_encoding_fix_count++;

		}

	}

}

if ($location_encoding_fix_count > 0) $v3100_update .= "<li>Repaired ".$location_encoding_fix_count." judging location(s) whose name, venue, or notes were saved with visibly broken double-encoded text (e.g. \"Dan&amp;#39;s Garage\" instead of \"Dan's Garage\").</li>";

if (!check_setup($prefix."payments", $database)) {

	/**
	 * GitHub issue #1523: the payments log table was previously only ever created at the moment
	 * an admin submitted the Payment Preferences form (or initial setup step 3) with PayPal IPN
	 * turned on - includes/process/process_prefs.inc.php. Any install where prefsPaypalIPN ended
	 * up "1" some other way (a value already set before that safety net existed, a restored
	 * backup, etc.) never got the table, and nothing in the version-upgrade path ever created it
	 * either - so ppv.php's IPN handler fatal errors on every payment notification. That fatal
	 * happens before the script can send PayPal its required 200 OK acknowledgment, so PayPal
	 * retries the same notification for days, and each retry re-sends a duplicate confirmation
	 * email before hitting the same fatal again. Now created unconditionally, like any other core
	 * table, regardless of whether PayPal IPN is currently enabled.
	 */

	$sql = sprintf("CREATE TABLE IF NOT EXISTS `%s` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`uid` int(11) DEFAULT NULL,
		`item_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`first_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`last_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`txn_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`payment_gross` float(10,2) DEFAULT NULL,
		`currency_code` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`payment_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`payment_entries` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`payment_time` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		PRIMARY KEY (`id`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",$prefix."payments");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3100_update .= "<li>Added the payments log table, needed for PayPal payment notifications to be recorded correctly.</li>";
	else {
		$v3100_update .= "<li class=\"text-danger\">The payments log table could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

/**
 * Corrects a data bug in the official BA style catalog: "New Zealand-Style India Pale Ale" was seeded
 * with brewStyleNum='182', identical to "New Zealand-Style Pale Ale" - the two should never have shared
 * a code (the style was originally seeded at brewStyleNum='183' by styles_ba_2022_update.php, and
 * lib/convert.lib.php's ba_map_2026() still expects '183' for this style; '182' is a later corruption
 * that also made it into the shipped baseline seed data). Wherever both rows exist under the same
 * group/num, any style lookup keyed on group+num+version (there is no other unique identifier on the
 * brewing table for an entry's style) can't tell them apart and getOne()'s lack of an ORDER BY makes it
 * silently resolve to whichever row sorts first - in practice, consistently the lower id ("Pale Ale")
 * - even for entries actually saved as "India Pale Ale". See includes/process/process_brewing.inc.php's
 * style-name resolution (~line 357-360) for where this silently writes the wrong style name onto an
 * entry's own brewStyle column at save time, not just at display/print time.
 */

// Loop over every matching row rather than assuming exactly one - a dev/test install
// that re-ran style-update scripts multiple times was found with three duplicate
// "New Zealand-Style India Pale Ale" rows all miscoded to 182, not just the expected two.
$db_conn->where('brewStyleVersion', 'BA');
$db_conn->where('brewStyleOwn', 'bcoe');
$db_conn->where('brewStyleGroup', '06');
$db_conn->where('brewStyleNum', '182');
$db_conn->where('brewStyle', 'New Zealand-Style India Pale Ale');
$rows_nz_ipa_miscoded = $db_conn->get($styles_db_table, null, "id");

if (!empty($rows_nz_ipa_miscoded)) {

	$fixed_count = 0;

	foreach ($rows_nz_ipa_miscoded as $row_nz_ipa_miscoded) {

		$update_table = $styles_db_table;
		$data = array('brewStyleNum' => '183');
		$db_conn->where ('id', $row_nz_ipa_miscoded['id']);
		$result = $db_conn->update ($update_table, $data);
		if ($db_conn->getLastErrno() === 0) $fixed_count++;
		else {
			$v3100_update .= "<li class=\"text-danger\">Could not correct the \"New Zealand-Style India Pale Ale\" style code (id ".$row_nz_ipa_miscoded['id']."). <strong class=\"text-warning\">Error: ".$db_conn->getLastError()."</strong></li>";
			$error_count++;
		}

	}

	if ($fixed_count > 0) $v3100_update .= "<li>Corrected the \"New Zealand-Style India Pale Ale\" style, which was sharing a category code with a different style (\"New Zealand-Style Pale Ale\") and could cause an entry saved as one to display or print as the other.</li>";

}

if (!$setup_running) $v3100_update .= "</ul>";

$this_update_version_block = $versions['3.1.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3100)) $output_run_update .= $v3100_update;

/**
 * ----------------------------------------------- 3.2.0 ----------------------------------------------
 * Adds the ability to release scoresheets to entrants before official results/winners are published,
 * via a new admin-defined date independent of the existing Results Display date (#694).
 */

$error_count_before_v3200 = $error_count;
$v3200_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3200_update .= "<p>";
	$v3200_update .= "<strong>Version 3.2.0.0 Updates</strong>";
	$v3200_update .= "</p>";
}

elseif ($update_running) {
	$v3200_update .= "<h4>Version 3.2.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3200_update .= "<ul>";

if (!check_update("prefsScoresheetDelay", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsDisplayScoresheets` CHAR(1) NULL DEFAULT 'N', ADD `prefsScoresheetDelay` VARCHAR(15) NULL DEFAULT NULL COMMENT 'Unix timestamp to display scoresheets to entrants early, ahead of the Results Display date';",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3200_update .= "<li>Added the ability to release scoresheets to entrants before official results are published.</li>";
	else {
		$v3200_update .= "<li class=\"text-danger\">Early scoresheet release could NOT be enabled. Please contact support.</li>";
		$error_count++;
	}

}

if (!table_exists($prefix."style_sets_imported")) {

	$sql = sprintf("
		CREATE TABLE IF NOT EXISTS `%s` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`style_set_name` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
		`style_set_long_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`style_set_short_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`style_set_description` mediumtext COLLATE utf8mb4_unicode_ci,
		`style_set_display_separator` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT '',
		`style_set_system_separator` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT '-',
		`style_set_sub_style_method` char(1) COLLATE utf8mb4_unicode_ci DEFAULT '0',
		`style_set_categories` mediumtext COLLATE utf8mb4_unicode_ci,
		`style_set_beer_end` varchar(3) COLLATE utf8mb4_unicode_ci DEFAULT '00',
		`style_set_mead` mediumtext COLLATE utf8mb4_unicode_ci,
		`style_set_cider` mediumtext COLLATE utf8mb4_unicode_ci,
		`style_set_category_end` varchar(3) COLLATE utf8mb4_unicode_ci DEFAULT '49',
		`style_set_no_numbering` tinyint(1) NOT NULL DEFAULT 0,
		`createdBy` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`createdOn` int(11) DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `style_set_name` (`style_set_name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci;
		", $prefix."style_sets_imported");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3200_update .= "<li>Added support for admin-uploaded (imported) style sets.</li>";
	else {
		$v3200_update .= "<li class=\"text-danger\">The imported style sets table could NOT be created. Please contact support.</li>";
		$error_count++;
	}

}

if ((table_exists($prefix."style_sets_imported", true)) && (!check_update("style_set_overall_categories", $prefix."style_sets_imported"))) {

	$sql = sprintf("ALTER TABLE `%s` ADD `style_set_overall_categories` mediumtext COLLATE utf8mb4_unicode_ci;", $prefix."style_sets_imported");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3200_update .= "<li>Added support for a broader \"Overall Category\" grouping on admin-uploaded style sets.</li>";
	else {
		$v3200_update .= "<li class=\"text-danger\">The Overall Category column could NOT be added to imported style sets. Please contact support.</li>";
		$error_count++;
	}

}

// Add BJCP 2026 Mead Style Updates - mead-only, mirroring the BJCP2025
// cider-only rollout's shape. "M2","E","Other Fruit Mead" is a
// collision-free sentinel: that exact group+num+name never existed under
// any older mead version (old M2E was named "Melomel"), unlike 8 of the
// 17 new mead style names which are unchanged from BJCP2021's rows and so
// can't safely be used as a check_new_style() sentinel here.
if (($section == "setup") || (!check_new_style("M2","E","Other Fruit Mead","BJCP2026"))) include (UPDATE.'styles_bjcp_2026_update.php');

if (!check_update("prefsDisplayTableAwards", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsDisplayTableAwards` tinyint(1) NOT NULL DEFAULT 1;",$prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3200_update .= "<li>Added the ability to suppress individual table/category placement displays while keeping Best of Show results visible (\"Winner Take All\").</li>";
	else {
		$v3200_update .= "<li class=\"text-danger\">The \"Winner Take All\" preference could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

if (!check_update("archiveDisplayTableAwards", $prefix."archive")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `archiveDisplayTableAwards` tinyint(1) NULL DEFAULT NULL;",$prefix."archive");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) {

		$v3200_update .= "<li>Added the ability to suppress individual table/category placement displays on archived (past winners) pages.</li>";

		// Every archive that exists today only ever displayed individual placements
		// (this setting didn't exist yet), so backfill every existing row to "enabled"
		// rather than leave it NULL/unconfigured - matches archiveWinnerMethod's own
		// unconditional post-add backfill.
		$update_table = $prefix."archive";
		$data = array('archiveDisplayTableAwards' => 1);
		if (!$db_conn->update($update_table, $data)) {
			$v3200_update .= "<li class=\"text-danger\">Existing archives' Winner Take All setting could NOT be backfilled. Please contact support.</li>";
			$error_count++;
		}

	}
	else {
		$v3200_update .= "<li class=\"text-danger\">The archived \"Winner Take All\" column could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

if (!check_update("sponsorImageURL", $prefix."sponsors")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `sponsorImageURL` varchar(255) COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;",$prefix."sponsors");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3200_update .= "<li>Added the ability to hotlink a sponsor's logo from an external URL instead of only uploading a file.</li>";
	else {
		$v3200_update .= "<li class=\"text-danger\">The sponsor logo hotlink column could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

// Remediation: archiveProEdition and archiveWinnerMethod have always been captured via
// blank_to_null(), which treats the string "0" as blank (PHP's empty("0") === true) and
// silently nulls it out - corrupting every archive created while the competition was
// Amateur Edition (0) or using the "by table" winner method (0), the two most common
// values for each. Re-runs harmlessly once every affected row is already corrected
// (WHERE ... IS NULL then matches nothing, so $db_conn->count is 0 and nothing is logged).
$update_table = $prefix."archive";

$db_conn->where('archiveProEdition', NULL, 'IS');
if (!$db_conn->update($update_table, array('archiveProEdition' => 0))) {
	$v3200_update .= "<li class=\"text-danger\">Archive Edition Type correction could NOT be applied. Please contact support.</li>";
	$error_count++;
}
elseif ($db_conn->count > 0) $v3200_update .= sprintf("<li>Corrected %s archive record(s) with a missing Edition Type (defaulted to Amateur).</li>",$db_conn->count);

$db_conn->where('archiveWinnerMethod', NULL, 'IS');
if (!$db_conn->update($update_table, array('archiveWinnerMethod' => 0))) {
	$v3200_update .= "<li class=\"text-danger\">Archive Winner Place Distribution Method correction could NOT be applied. Please contact support.</li>";
	$error_count++;
}
elseif ($db_conn->count > 0) $v3200_update .= sprintf("<li>Corrected %s archive record(s) with a missing Winner Place Distribution Method (defaulted to By Table).</li>",$db_conn->count);

// Remediation: every Markdown/TinyMCE-eligible free-text field on the Competition Info
// admin screen (the two contestRules JSON keys, plus contestAwards/contestBottles/
// contestBOSAward/contestCircuit/contestVolunteers) could carry stray leading/trailing
// whitespace saved before trim() was added to their save path - most visibly, Markdown
// mode (ENABLE_MARKDOWN) misreads 4+ leading spaces on a line as an indented code block,
// rendering the paragraph wrapped in <pre><code> instead of normally. One specific source
// (the Packaging and Shipping Rules textarea's opening-tag/PHP-block whitespace leak) is
// already fixed at the markup level; this pass, and the trim() fix itself, cover both that
// and any other source (e.g. pasted content) uniformly, for every field in the group.
// Re-runs harmlessly - an already-trimmed value never differs from its own trim()'d self,
// so nothing gets logged as corrected the second time through.
$contest_info_table = $prefix."contest_info";
$contest_info_trim_flat_columns = array('contestAwards','contestBottles','contestBOSAward','contestCircuit','contestVolunteers');
$rows_contest_info_trim = $db_conn->get($contest_info_table, null, "id,contestRules,".implode(",",$contest_info_trim_flat_columns));
$totalRows_contest_info_trim = $db_conn->count;
$contest_info_trim_fields_corrected = 0;
$contest_info_trim_rows_corrected = 0;

if ($totalRows_contest_info_trim > 0) {

	foreach ($rows_contest_info_trim as $row_contest_info_trim) {

		$contest_info_trim_row_changed = FALSE;
		$contest_info_trim_data = array();

		$contest_rules_decoded = json_decode($row_contest_info_trim['contestRules'], true);

		if (is_array($contest_rules_decoded)) {

			foreach (array('competition_rules','competition_packing_shipping') as $contest_rules_json_key) {
				if ((isset($contest_rules_decoded[$contest_rules_json_key])) && ($contest_rules_decoded[$contest_rules_json_key] != trim($contest_rules_decoded[$contest_rules_json_key]))) {
					$contest_rules_decoded[$contest_rules_json_key] = trim($contest_rules_decoded[$contest_rules_json_key]);
					$contest_info_trim_row_changed = TRUE;
					$contest_info_trim_fields_corrected++;
				}
			}

			if ($contest_info_trim_row_changed) $contest_info_trim_data['contestRules'] = json_encode($contest_rules_decoded);

		}

		foreach ($contest_info_trim_flat_columns as $contest_info_trim_column) {
			if ((isset($row_contest_info_trim[$contest_info_trim_column])) && ($row_contest_info_trim[$contest_info_trim_column] != trim($row_contest_info_trim[$contest_info_trim_column]))) {
				$contest_info_trim_data[$contest_info_trim_column] = trim($row_contest_info_trim[$contest_info_trim_column]);
				$contest_info_trim_row_changed = TRUE;
				$contest_info_trim_fields_corrected++;
			}
		}

		if ($contest_info_trim_row_changed) {

			$db_conn->where('id', $row_contest_info_trim['id']);
			if ($db_conn->update($contest_info_table, $contest_info_trim_data)) $contest_info_trim_rows_corrected++;
			else {
				$v3200_update .= "<li class=\"text-danger\">Stray-whitespace correction could NOT be applied to one or more competition text fields. Please contact support.</li>";
				$error_count++;
			}

		}

	}

}

if ($contest_info_trim_fields_corrected > 0) $v3200_update .= sprintf("<li>Trimmed stray leading/trailing whitespace from %s Markdown-eligible text field(s) across %s competition record(s) (Rules, Packaging and Shipping Rules, Awards, Bottles, Best of Show Award, Circuit, and/or Volunteers text).</li>",$contest_info_trim_fields_corrected,$contest_info_trim_rows_corrected);

// Remediation: the entry form's pouring-instruction radios used to submit the active
// UI language's translated label text as the value, so brewPouring's 'pouring'/
// 'pouring_rouse' keys can hold locale-dependent text (e.g. French "Rapide") instead of
// a stable key - fixed at the source as of this version, which now submits/stores
// locale-neutral keys ("fast"/"normal"/"slow", "yes"/"no") and translates only at
// display time. This pass converts any already-stored legacy translated value back to
// its canonical key wherever it exactly matches one of the app's supported languages'
// label text, so existing entries display correctly for every viewer regardless of
// their own locale, same as newly-submitted entries. Scoped to the live brewing table
// only - archived competitions carry the same column, but nothing displays pouring
// instructions for an archived entry, so there's no reader for that data to correct.
// Re-runs harmlessly - a value already converted to (or submitted as) a canonical key
// matches neither map and is left alone.
$pouring_remediation_legacy_pouring = array(
	// English (en-US / en-GB share identical values for these labels)
	"Fast" => "fast", "Normal" => "normal", "Slow" => "slow",
	// Czech
	"Rychle" => "fast", "Normálně" => "normal", "Pomalu" => "slow",
	// Spanish (es-419) / Portuguese (pt-BR) share identical text for these three
	"Rápido" => "fast", "Lento" => "slow",
	// French
	"Rapide" => "fast", "Lent" => "slow",
	// Hungarian
	"Gyors" => "fast", "Normál" => "normal", "Lassú" => "slow",
);
$pouring_remediation_legacy_rouse = array(
	// English
	"Yes" => "yes", "No" => "no",
	// Czech
	"Ano" => "yes", "Ne" => "no",
	// Spanish
	"Si" => "yes",
	// French
	"Oui" => "yes", "Non" => "no",
	// Hungarian
	"Igen" => "yes", "Nem" => "no",
	// Portuguese
	"Sim" => "yes", "Não" => "no",
);

$pouring_remediation_table = $prefix."brewing";
$db_conn->where('brewPouring', NULL, 'IS NOT');
$rows_pouring_remediation = $db_conn->get($pouring_remediation_table, null, "id,brewPouring");
$totalRows_pouring_remediation = $db_conn->count;
$pouring_remediation_fields_corrected = 0;
$pouring_remediation_rows_corrected = 0;

if ($totalRows_pouring_remediation > 0) {

	foreach ($rows_pouring_remediation as $row_pouring_remediation) {

		$pouring_remediation_decoded = json_decode($row_pouring_remediation['brewPouring'], true);
		if (!is_array($pouring_remediation_decoded)) continue;

		$pouring_remediation_row_changed = FALSE;

		if ((isset($pouring_remediation_decoded['pouring'])) && (isset($pouring_remediation_legacy_pouring[$pouring_remediation_decoded['pouring']]))) {
			$pouring_remediation_decoded['pouring'] = $pouring_remediation_legacy_pouring[$pouring_remediation_decoded['pouring']];
			$pouring_remediation_row_changed = TRUE;
			$pouring_remediation_fields_corrected++;
		}

		if ((isset($pouring_remediation_decoded['pouring_rouse'])) && (isset($pouring_remediation_legacy_rouse[$pouring_remediation_decoded['pouring_rouse']]))) {
			$pouring_remediation_decoded['pouring_rouse'] = $pouring_remediation_legacy_rouse[$pouring_remediation_decoded['pouring_rouse']];
			$pouring_remediation_row_changed = TRUE;
			$pouring_remediation_fields_corrected++;
		}

		if ($pouring_remediation_row_changed) {

			$db_conn->where('id', $row_pouring_remediation['id']);
			if ($db_conn->update($pouring_remediation_table, array('brewPouring' => json_encode($pouring_remediation_decoded)))) $pouring_remediation_rows_corrected++;
			else {
				$v3200_update .= "<li class=\"text-danger\">Pouring instruction language correction could NOT be applied to one or more entries. Please contact support.</li>";
				$error_count++;
			}

		}

	}

}

if ($pouring_remediation_fields_corrected > 0) $v3200_update .= sprintf("<li>Converted %s translated pouring-instruction value(s) back to their locale-neutral form across %s entry record(s), so they display correctly regardless of viewer language.</li>",$pouring_remediation_fields_corrected,$pouring_remediation_rows_corrected);

if (!$setup_running) $v3200_update .= "</ul>";

$this_update_version_block = $versions['3.2.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3200)) $output_run_update .= $v3200_update;

/**
 * ----------------------------------------------- 3.2.1 ----------------------------------------------
 * Bug-fix release. No new schema in this version - every item below is an application-code fix or a
 * small UI enhancement; nothing here needs a migration.
 */

$error_count_before_v3210 = $error_count;
$v3210_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3210_update .= "<p>";
	$v3210_update .= "<strong>Version 3.2.1.0 Updates</strong>";
	$v3210_update .= "</p>";
}

elseif ($update_running) {
	$v3210_update .= "<h4>Version 3.2.1</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3210_update .= "<ul>";

$v3210_update .= "<li>Fixed the drop-off location info icon on the public Entry Info page being trapped behind its own modal backdrop, which left the page frozen until it was refreshed.</li>";
$v3210_update .= "<li>Fixed the Admin &gt; Participants assignment modal showing raw, unclickable HTML instead of working links.</li>";
$v3210_update .= "<li>Fixed the Entry Info page's drop-off map-marker link showing for signed-out visitors even though it led nowhere.</li>";
$v3210_update .= "<li>Fixed judges being unable to be assigned to a table under the BA/BA2026 style sets, which could silently route entries to the wrong table.</li>";
$v3210_update .= "<li>Fixed the printed bottle/can label format silently reverting to \"Standard\" after certain update deployments.</li>";
$v3210_update .= "<li>Added the ability for an admin to batch-reprint bottle labels for one or more selected participants at once, from Admin &gt; Entries.</li>";
$v3210_update .= "<li>Fixed a Best of Show management issue that could hide a table's 1st-place entry from Manage BoS when that table was scored entirely through electronic scoresheets.</li>";
$v3210_update .= "<li>Fixed required entry information being silently reverted to a previous value when editing certain BJCP 2021/2025/2026 and AABC 2022/2025 styles, plus a related issue where an admin editing another entrant's entry could have that entry reassigned to the admin's own account.</li>";
$v3210_update .= "<li>Added a judging-table indicator to the QR check-in scan screen, so sorters no longer mistake a style/category code for a table number.</li>";
$v3210_update .= "<li>Replaced the checkmark icon on the Entry Info page's accepted styles list (used to flag styles needing additional entry information) with an asterisk, and added a plainly visible explanation above the list instead of relying solely on a hover tooltip, which could easily be missed.</li>";
$v3210_update .= "<li>Fixed the Bull Pen report incorrectly showing every judge/steward as available for every judging session regardless of what they signed up for, and redesigned the Admin &gt; Judging Tables Bull Pen to break unassigned judges/stewards down by session instead of one competition-wide list.</li>";
$v3210_update .= "<li>Fixed Administration Dashboard dropdowns for judges, stewards, table cards, sign-in sheets, and pullsheets listing non-judging locations alongside real judging sessions.</li>";

if (!$setup_running) $v3210_update .= "</ul>";

$this_update_version_block = $versions['3.2.1.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3210)) $output_run_update .= $v3210_update;

/**
 * ----------------------------------------------- 3.3.0 ----------------------------------------------
 * Judging Teams: lets an admin group the judges assigned to a table into teams (A-F) so judges can
 * see who their teammate(s) are, and so Table Cards/the Judge Assignments Report can show the grouping.
 */

$error_count_before_v3300 = $error_count;
$v3300_update = "";

if ((!$setup_running) && (!$update_running)) {
	$v3300_update .= "<p>";
	$v3300_update .= "<strong>Version 3.3.0.0 Updates</strong>";
	$v3300_update .= "</p>";
}

elseif ($update_running) {
	$v3300_update .= "<h4>Version 3.3.0</h4>";
}

// Begin version unordered list
if (!$setup_running) $v3300_update .= "<ul>";

if (!check_update("assignTeam", $prefix."judging_assignments")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `assignTeam` CHAR(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;", $prefix."judging_assignments");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the ability for an admin to group judges assigned to the same table into teams (Admin &gt; Judging Tables), surfaced to judges on their own dashboard, assignment email, Table Cards, and the Judge Assignments Report.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Judging Teams column NOT added to the judging_assignments table.</li>";
		$error_count++;
	}

}

if (!check_update("brewBottlesPromised", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewBottlesPromised` TINYINT(3) UNSIGNED NULL DEFAULT NULL COMMENT 'Number of bottles the brewer states they are sending for this entry.';", $prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the ability for brewers to specify how many bottles they are sending for each entry.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Bottles Promised column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (!check_update("brewBottlesCounted", $prefix."brewing")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewBottlesCounted` TINYINT(3) UNSIGNED NULL DEFAULT NULL COMMENT 'Number of bottles actually counted for this entry at check-in.';", $prefix."brewing");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the ability for admins or staff to record the actual bottle count at check-in, flagging entries where it doesn't match what the brewer promised or what's required (Admin &gt; Entries).</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Bottles Counted column NOT added to the brewing table.</li>";
		$error_count++;
	}

}

if (!check_update("brewerDietRestrictions", $prefix."brewer")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewerDietRestrictions` varchar(255) NULL DEFAULT NULL COMMENT 'Judge/steward/staff dietary restrictions for meal planning - \"None\" or a free-text description.';", $prefix."brewer");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added a dedicated Dietary Restrictions field for judges, stewards, and staff.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Dietary Restrictions column NOT added to the brewer table.</li>";
		$error_count++;
	}

}

if (!check_update("brewStyleGuidelineSections", $prefix."styles")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `brewStyleGuidelineSections` TEXT NULL DEFAULT NULL COMMENT 'JSON-encoded full official guideline sections (keys vary by body); NULL falls back to brewStyleInfo/ComEx/Entry.';", $prefix."styles");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) {

		$v3300_update .= "<li>Added support for full official style guidelines. With a click of a button on any scoresheet, judges can now reference the full guideline text without leaving the app. Only applies to the latest BJCP, AABC, BA, and NW Cider Cup styles.</li>";

		// Populate the column immediately, in the same pass - this is the only time this
		// ever needs to run (the column only gets added once), and doing it here means
		// every installation gets the actual guideline text the moment they update, with
		// no separate manual/CLI step. See backfill_style_guideline_sections()'s own
		// comment for why this one function backs both this and the standalone dev tool.
		$backfill_result = backfill_style_guideline_sections($db_conn, $prefix);
		$v3300_update .= "<li>Populated style guideline text for ".$backfill_result['matched']." styles.</li>";

	}
	else {
		$v3300_update .= "<li class=\"text-danger\">Style Guideline Sections column NOT added to the styles table.</li>";
		$error_count++;
	}

}

if (!check_update("evalDraft", $prefix."evaluation")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `evalDraft` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'draft/autosave flag - excluded from scoring tallies.';", $prefix."evaluation");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added server-side draft autosave support for in-progress judge scoresheets.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Evaluation draft column NOT added to the evaluation table.</li>";
		$error_count++;
	}

}

// Informational only - a system-computed average of judges' scores, kept entirely separate
// from the judge-entered evalFinalScore ("Assigned Score") so the existing manual
// consensus-entry/mismatch-warning workflow is never touched. May be removed later
// if this turns out superfluous once the new dashboards are in real use.
if (!check_update("evalComputedConsensus", $prefix."evaluation")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `evalComputedConsensus` DECIMAL(4,1) NULL DEFAULT NULL COMMENT 'System-computed average of judges scores - informational only, never overwrites evalFinalScore.';", $prefix."evaluation");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added a system-computed consensus indicator for the new Judging Progress dashboard.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Evaluation computed-consensus column NOT added to the evaluation table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsEvalAdminTools", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsEvalAdminTools` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Enable eval progress/tracker/judge-view admin tools.';", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Judging Progress, Entrant and Category Tracker, and Judge Evaluation admin tools preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Eval admin tools preference column NOT added to the preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("prefsVouchers", $prefix."preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `prefsVouchers` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Enable voucher/entry-credit features.';", $prefix."preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Vouchers preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Vouchers preference column NOT added to the preferences table.</li>";
		$error_count++;
	}

}

if (!check_setup($prefix."voucher_codes", $database)) {

	$sql = sprintf("CREATE TABLE IF NOT EXISTS `%s` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`code` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
		`credits_granted` int(11) NOT NULL DEFAULT 1,
		`max_redemptions` int(11) DEFAULT NULL,
		`redeemed_count` int(11) NOT NULL DEFAULT 0,
		`expires_at` int(11) DEFAULT NULL,
		`is_active` tinyint(1) NOT NULL DEFAULT 1,
		`created_at` int(11) NOT NULL,
		`updated_at` int(11) DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_voucher_code` (`code`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;", $prefix."voucher_codes");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Voucher Codes table.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">The Voucher Codes table could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

if (!check_setup($prefix."voucher_redemptions", $database)) {

	$sql = sprintf("CREATE TABLE IF NOT EXISTS `%s` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`voucher_code_id` int(11) NOT NULL,
		`user_id` int(11) NOT NULL,
		`credits_granted` int(11) NOT NULL DEFAULT 1,
		`redeemed_at` int(11) NOT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_voucher_user_once` (`voucher_code_id`,`user_id`),
		KEY `idx_redemptions_user` (`user_id`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;", $prefix."voucher_redemptions");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Voucher Redemptions table.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">The Voucher Redemptions table could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

if (!check_setup($prefix."voucher_entry_payments", $database)) {

	$sql = sprintf("CREATE TABLE IF NOT EXISTS `%s` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`entry_id` int(11) NOT NULL,
		`user_id` int(11) NOT NULL,
		`redemption_id` int(11) DEFAULT NULL,
		`created_at` int(11) NOT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_voucher_entry_once` (`entry_id`),
		KEY `idx_voucher_entry_user` (`user_id`),
		KEY `idx_voucher_entry_redemption` (`redemption_id`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;", $prefix."voucher_entry_payments");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Voucher Entry Payments table.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">The Voucher Entry Payments table could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

if (!check_update("jPrefsJudgeStats", $prefix."judging_preferences")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `jPrefsJudgeStats` CHAR(1) NULL DEFAULT 'Y';", $prefix."judging_preferences");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the ability to track judge analytics (average comment length and scoring duration) on the new Judging Analytics admin report.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Judge analytics preference column NOT added to the judging_preferences table.</li>";
		$error_count++;
	}

}

if (!check_update("evalDurationSec", $prefix."evaluation")) {

	$sql = sprintf("ALTER TABLE `%s` ADD `evalDurationSec` INT(10) NULL DEFAULT NULL COMMENT 'Seconds spent on initial scoresheet submission.';", $prefix."evaluation");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added scoring-duration tracking to evaluations, feeding the new Judging Analytics admin report.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Evaluation duration column NOT added to the evaluation table.</li>";
		$error_count++;
	}

}

// sbd_place was int(11), which can only ever hold a number - widened to match
// judging_scores.scorePlace's own varchar(3) exactly so a Custom Category winner
// can be tagged the literal "HM" for Honorable Mention, same as the main scoring
// system already allows. Unconditional (not check_update()-gated, which only
// checks column existence, not type) - MODIFY COLUMN is harmless to re-run,
// matching the brewStyleGroup/brewStyleVersion precedent above (v2.4.0).
$sql = sprintf("ALTER TABLE `%s` MODIFY COLUMN `sbd_place` VARCHAR(3) COLLATE utf8mb4_unicode_ci DEFAULT NULL;", $prefix."special_best_data");
$result = $db_conn->rawQuery($sql);
if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Custom Category winners can now be designated &ldquo;HM&rdquo; (Honorable Mention) as their place, instead of only a number.</li>";
else {
	$v3300_update .= "<li class=\"text-danger\">The sbd_place column in the special_best_data table was NOT widened to allow &ldquo;HM&rdquo;.</li>";
	$error_count++;
}

if (!check_update("prefsStripe", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsStripe` CHAR(1) NULL DEFAULT 'N' AFTER `prefsPaypalIPN`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Stripe payment preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Stripe payment preference NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("prefsStripeSecretKey", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsStripeSecretKey` VARCHAR(2048) NULL DEFAULT NULL AFTER `prefsStripe`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added secure storage for the Stripe API key.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Stripe API key storage NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("prefsStripeWebhookSecret", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsStripeWebhookSecret` VARCHAR(2048) NULL DEFAULT NULL AFTER `prefsStripeSecretKey`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added secure storage for the Stripe webhook signing secret.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Stripe webhook signing secret storage NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("prefsNano", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsNano` CHAR(1) NULL DEFAULT 'N' AFTER `prefsStripeWebhookSecret`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Nano payment preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Nano payment preference NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("prefsNanoAddress", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsNanoAddress` VARCHAR(65) NULL DEFAULT NULL AFTER `prefsNano`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Nano receiving address.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Nano receiving address NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("prefsNanoNode", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsNanoNode` VARCHAR(255) NULL DEFAULT NULL AFTER `prefsNanoAddress`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Nano node address.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Nano node address NOT added.</li>";
		$error_count++;
	}
}

// Seeded with PayPal's own previous USD-table rate (3.49% + $0.49) so an
// upgrading install's entrant-facing surcharge amount doesn't silently
// change the moment prefsTransFeePercentage/Fixed replace the old
// per-currency $pp_fees_arr lookup - admins on another currency still need
// to revisit Site Preferences and set their own rate.
if (!check_update("prefsTransFeePercentage", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsTransFeePercentage` DECIMAL(5,2) NULL DEFAULT '3.49' AFTER `prefsTransFee`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the checkout processing-fee percentage preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Checkout processing-fee percentage preference NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("prefsTransFeeFixed", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsTransFeeFixed` DECIMAL(9,2) NULL DEFAULT '0.49' AFTER `prefsTransFeePercentage`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the checkout processing-fee fixed amount preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Checkout processing-fee fixed amount preference NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("prefsCommunications", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsCommunications` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Enable the Communications Center. Requires the admin''s own SMTP credentials; never usable on HOSTED''s shared default account.' AFTER `prefsVouchers`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications Center preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications Center preference column NOT added to the preferences table.</li>";
		$error_count++;
	}
}

if (!check_update("prefsCommSendLimitHourly", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsCommSendLimitHourly` INT(11) NULL DEFAULT NULL COMMENT 'Account-wide outbound email cap per rolling hour, clamped to COMM_SEND_LIMIT_HOURLY_MAX. NULL = Communications Center unavailable.' AFTER `prefsCommunications`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications Center hourly send-limit preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications Center hourly send-limit column NOT added to the preferences table.</li>";
		$error_count++;
	}
}

if (!check_update("prefsCommSendLimitDaily", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsCommSendLimitDaily` INT(11) NULL DEFAULT NULL COMMENT 'Account-wide outbound email cap per rolling day, clamped to COMM_SEND_LIMIT_DAILY_MAX. NULL = Communications Center unavailable.' AFTER `prefsCommSendLimitHourly`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications Center daily send-limit preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications Center daily send-limit column NOT added to the preferences table.</li>";
		$error_count++;
	}
}

if (!check_update("prefsCommMailingAddress", $prefix."preferences")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `prefsCommMailingAddress` TEXT NULL DEFAULT NULL COMMENT 'Physical postal address appended to Promotional Communications Center sends (CAN-SPAM); required before a Promotional send is allowed.' AFTER `prefsCommSendLimitDaily`;", $prefix."preferences");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications Center mailing address preference.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications Center mailing address column NOT added to the preferences table.</li>";
		$error_count++;
	}
}

if (!check_update("brewerCommOptOut", $prefix."brewer")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `brewerCommOptOut` CHAR(1) NULL DEFAULT NULL COMMENT 'Y = opted out of all Communications Center messages' AFTER `brewerStaff`;", $prefix."brewer");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications Center opt-out column to the Participants table.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications Center opt-out column NOT added to the Participants table.</li>";
		$error_count++;
	}
}

if (!check_setup($prefix."communications", $database)) {

	$sql = sprintf("CREATE TABLE IF NOT EXISTS `%s` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`comm_title` varchar(250) COLLATE utf8mb4_unicode_ci NOT NULL,
		`comm_reply_to` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Optional Reply-To override email address; falls back to the From address when blank',
		`comm_audience` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON: draft-stage selection criteria (group keys / individual ids), not yet resolved',
		`comm_recipients` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON: [{id,name,email,type}] frozen snapshot, written only at Send time',
		`comm_message` text COLLATE utf8mb4_unicode_ci COMMENT 'HTMLPurifier-sanitized TinyMCE body',
		`comm_signature` text COLLATE utf8mb4_unicode_ci COMMENT 'HTMLPurifier-sanitized TinyMCE signature; appended last, after all auto-append content blocks',
		`comm_blocks` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON array of selected auto-append block keys, e.g. [\"entries\",\"results\"]',
		`comm_send_mode` enum('individual','bcc') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'individual',
		`comm_draft` tinyint(1) NOT NULL DEFAULT 1,
		`comm_date` int(11) NOT NULL COMMENT 'Created/last-edited timestamp',
		`comm_in_process` tinyint(1) NOT NULL DEFAULT 0,
		`comm_in_process_count` int(11) NOT NULL DEFAULT 0 COMMENT 'Cumulative sent',
		`comm_in_process_remaining` int(11) NOT NULL DEFAULT 0,
		`comm_in_process_last` int(11) NOT NULL DEFAULT 0 COMMENT 'Recipients in most recent batch',
		`comm_in_process_date` int(11) DEFAULT NULL COMMENT 'Timestamp of last batch run',
		`comm_consecutive_failures` int(11) NOT NULL DEFAULT 0,
		`comm_flagged` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Set true after COMM_CONSECUTIVE_FAILURE_LIMIT consecutive failures; halts further processing until an admin reviews',
		`comm_cancelled` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Set true when an admin cancels this communication''s remaining queued/failed mail_queue rows via cancel_queued',
		`comm_created_by` int(8) DEFAULT NULL COMMENT 'chc_users.id of the admin who first created this communication (draft or send)',
		`comm_sent_by` int(8) DEFAULT NULL COMMENT 'chc_users.id of the admin who most recently triggered a real send of this communication',
		`comm_purpose` enum('transactional','promotional') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'transactional' COMMENT 'CAN-SPAM classification - Promotional requires prefsCommMailingAddress to be configured and gets it appended to the email footer',
		PRIMARY KEY (`id`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;", $prefix."communications");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications table.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">The Communications table could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

// The four columns below were added to the Communications table after its initial release
// within this same 3.3.0 cycle - the CREATE TABLE above already includes them for a brand-new
// table, but an install that already ran the block above on an earlier build needs these
// backfilled via ALTER instead.
if (!check_update("comm_cancelled", $prefix."communications")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `comm_cancelled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Set true when an admin cancels this communication''s remaining queued/failed mail_queue rows via cancel_queued' AFTER `comm_flagged`;", $prefix."communications");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications cancelled flag.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications cancelled flag column NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("comm_created_by", $prefix."communications")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `comm_created_by` INT(8) NULL DEFAULT NULL COMMENT 'chc_users.id of the admin who first created this communication (draft or send)' AFTER `comm_cancelled`;", $prefix."communications");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications created-by attribution column.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications created-by column NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("comm_sent_by", $prefix."communications")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `comm_sent_by` INT(8) NULL DEFAULT NULL COMMENT 'chc_users.id of the admin who most recently triggered a real send of this communication' AFTER `comm_created_by`;", $prefix."communications");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications sent-by attribution column.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications sent-by column NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("comm_purpose", $prefix."communications")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `comm_purpose` ENUM('transactional','promotional') NOT NULL DEFAULT 'transactional' COMMENT 'CAN-SPAM classification - Promotional requires prefsCommMailingAddress to be configured and gets it appended to the email footer' AFTER `comm_sent_by`;", $prefix."communications");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications purpose classification column.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications purpose classification column NOT added.</li>";
		$error_count++;
	}
}

// Aligns the scoresheet-viewing token (evalToken) across every judge's evaluation
// row for the same entry, including archived competitions - needed because, before
// this version, each judge's row could end up with its own separate (or missing)
// token instead of sharing one per entry. eval_token_for_entry() (lib/common.lib.php)
// is the same function the live Comms Center link-building and scoresheet-submission
// paths call going forward, so this one-time pass and that ongoing lazy path share
// one reconciliation rule rather than risking two definitions drifting apart.
$v3300_eval_token_aligned = 0;

$v3300_eval_token_tables = array($prefix."evaluation");
foreach ($archive_suffixes as $v3300_eval_token_suffix) {
	$v3300_eval_token_archived = $prefix."evaluation_".$v3300_eval_token_suffix;
	if (table_exists($v3300_eval_token_archived)) $v3300_eval_token_tables[] = $v3300_eval_token_archived;
}

foreach ($v3300_eval_token_tables as $v3300_eval_token_table) {

	if (!table_exists($v3300_eval_token_table)) continue;

	$sql = sprintf("SELECT eid, COUNT(*) AS n, COUNT(DISTINCT NULLIF(evalToken,'')) AS distinct_tokens, SUM(evalToken IS NULL OR evalToken = '') AS blanks FROM `%s` WHERE eid IS NOT NULL GROUP BY eid HAVING (distinct_tokens > 1) OR ((blanks > 0) AND (blanks < n));", $v3300_eval_token_table);
	$rows_eval_token_mismatch = $db_conn->rawQuery($sql);

	if (!empty($rows_eval_token_mismatch)) {
		foreach ($rows_eval_token_mismatch as $row_eval_token_mismatch) {
			eval_token_for_entry($row_eval_token_mismatch['eid'], $v3300_eval_token_table);
			$v3300_eval_token_aligned++;
		}
	}

}

if ($v3300_eval_token_aligned > 0) $v3300_update .= "<li>Aligned the scoresheet-viewing token across every judge's evaluation of the same entry for ".$v3300_eval_token_aligned." entr".(($v3300_eval_token_aligned == 1) ? "y" : "ies")." (including archived competitions where applicable).</li>";

if (!check_setup($prefix."mail_queue", $database)) {

	$sql = sprintf("CREATE TABLE IF NOT EXISTS `%s` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`queue_priority` tinyint(3) NOT NULL COMMENT '0=password reset, 10=other transactional, 20=bulk (Communications Center)',
		`queue_comm_id` int(11) DEFAULT NULL COMMENT 'FK back to communications.id for bulk rows; NULL for transactional',
		`queue_recipient_email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
		`queue_recipient_name` varchar(250) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`queue_from_email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
		`queue_from_name` varchar(250) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
		`queue_reply_to` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Optional Reply-To override email address carried through to a deferred drain',
		`queue_subject` varchar(250) COLLATE utf8mb4_unicode_ci NOT NULL,
		`queue_body` text COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Fully-resolved final HTML - the drain step is a dumb sender',
		`queue_meta` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON: optional post-send side effect descriptor, e.g. {\"action\":\"set_user_token_time\",\"user_id\":123}',
		`queue_status` enum('pending','sent','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
		`queue_created_at` int(11) NOT NULL,
		PRIMARY KEY (`id`),
		KEY `idx_queue_status_priority` (`queue_status`,`queue_priority`,`queue_created_at`),
		KEY `idx_queue_comm_id` (`queue_comm_id`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;", $prefix."mail_queue");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Mail Queue table.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">The Mail Queue table could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

if (!check_setup($prefix."mail_log", $database)) {

	$sql = sprintf("CREATE TABLE IF NOT EXISTS `%s` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`mail_sent_at` int(11) NOT NULL,
		PRIMARY KEY (`id`),
		KEY `idx_mail_sent_at` (`mail_sent_at`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;", $prefix."mail_log");
	$result = $db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Mail Log table.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">The Mail Log table could NOT be added. Please contact support.</li>";
		$error_count++;
	}

}

if (!check_update("comm_reply_to", $prefix."communications")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `comm_reply_to` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Optional Reply-To override email address; falls back to the From address when blank' AFTER `comm_title`;", $prefix."communications");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications Reply-To column.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications Reply-To column NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("comm_signature", $prefix."communications")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `comm_signature` TEXT NULL COMMENT 'HTMLPurifier-sanitized TinyMCE signature; appended last, after all auto-append content blocks' AFTER `comm_message`;", $prefix."communications");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Communications signature column.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Communications signature column NOT added.</li>";
		$error_count++;
	}
}

if (!check_update("queue_reply_to", $prefix."mail_queue")) {
	$sql = sprintf("ALTER TABLE `%s` ADD `queue_reply_to` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Optional Reply-To override email address carried through to a deferred drain' AFTER `queue_from_name`;", $prefix."mail_queue");
	$db_conn->rawQuery($sql);
	if ($db_conn->getLastErrno() === 0) $v3300_update .= "<li>Added the Mail Queue Reply-To column.</li>";
	else {
		$v3300_update .= "<li class=\"text-danger\">Mail Queue Reply-To column NOT added.</li>";
		$error_count++;
	}
}

if (!$setup_running) $v3300_update .= "</ul>";

$this_update_version_block = $versions['3.3.0.0'];
if (($pre_update_version_index < $this_update_version_block) || ($error_count > $error_count_before_v3300)) $output_run_update .= $v3300_update;


/**
 * ---------------------------------------------------------------------------------------------------
 * End all unordered lists
 * ---------------------------------------------------------------------------------------------------
 */
if (!$setup_running) $output_run_update .= "</ul>";

/**
 * ---------------------------------------------------------------------------------------------------
 * Optimize selected tables.
 * ---------------------------------------------------------------------------------------------------
 */

$optimize_db_tables = array(
	$prefix."brewer",
	$prefix."brewing",
	$prefix."evaluation",
	$prefix."judging_assignments", 
	$prefix."judging_flights", 
	$prefix."judging_scores", 
	$prefix."judging_scores_bos", 
	$prefix."judging_tables",
	$prefix."sponsors", 
	$prefix."staff",
	$prefix."styles",
	$prefix."users"
);

/*
if (HOSTED) {
	$optimize_db_tables[] = "bcoem_shared_styles";
}
*/

foreach ($optimize_db_tables as $table) {
	$sql = sprintf("OPTIMIZE TABLE %s", $table);
	$db_conn->rawQuery($sql);
}

/**
 * ---------------------------------------------------------------------------------------------------
 * Change the version number and date.
 * ALWAYS the final script.
 * ---------------------------------------------------------------------------------------------------
 */

$update_table = $prefix."bcoem_sys";
$data = array(
	'version' => $current_version,
	'version_date' => $current_version_date_display,
	'data_check' => date('Y-m-d H:i:s', time()),
	'update_date' => time()
);
$db_conn->where ('id', 1);

if ($db_conn->update ($update_table, $data)) {
	if (!$setup_running) $output_run_update .= "<p><strong class=\"text-primary\">Update to latest version complete.</strong></p>";
}

else {
	if (!$setup_running) $output_run_update .= "<p><strong class=\"text-primary\">Recording of version in bcoem_sys table failed.</strong> <strong class=\"text-danger\">Error: ".$db_conn->getLastError()."</strong></p>";
	$error_count++;
}

$output_errors = "";
$db_version = $connection -> server_info;

if ($error_count > 0) {
	$output_errors .= "<section style=\"margin-top: 15px; margin-bottom: 15px;\" class=\"alert alert-danger\">";
	$output_errors .= "<p><strong>Warning: Errors</strong></p>";
	$output_errors .= "<p>One or more errors occurred during the update process, which may result in unexpected behavior of your BCOE&amp;M installation. All errors are described in the list(s) below - look for the <strong>red</strong> text.";
	$output_errors .= "<p>Search the <a href=\"https://github.com/geoffhumphrey/brewcompetitiononlineentry/issues\" target=\"_blank\">BCOE&amp;M Project Issues list on GitHub</a> for possible resolutions. Please, only post your error as an issue if you cannot find any previous reports or resolutions. Your PHP version is ".$php_version." and your MySQL version is ".$db_version.".</p>";
	$output_errors .= "</section>";
	
}

$output .= $output_errors;
$output .= "<p class=\"text-teal\"><strong>Previous version: ".$row_pv['version']."</strong></p>";
$output .= $output_run_update;

/**
 * ---------------------------------------------------------------------------------------------------
 * If updating, insert HTML-formatted data into the 
 * bcoem_sys table, update_summary column, at row 1.
 * ---------------------------------------------------------------------------------------------------
 */

if (!$setup_running) {
	$update_table = $prefix."bcoem_sys";
	if ($update_running) $data = array('update_summary' => $output);
	else $data = array('update_summary' => $output_errors.$output_run_update);
	$db_conn->where ('id', 1);
	$db_conn->update ($update_table, $data);
}

// Force reset of session data
unset($_SESSION['prefs'.$prefix_session]);
unset($_SESSION['contest_info_general'.$prefix_session]);
unset($_SESSION['prefsLang'.$prefix_session]);
unset($_SESSION['prefsLanguageFolder'.$prefix_session]);
unset($_SESSION['update_complete']);
unset($_SESSION['update_summary']);
unset($_SESSION['update_errors']);

if (!$setup_running) {
	$_SESSION['update_complete'] = 1;
	if ($update_running) $_SESSION['update_summary'] = $output;
	else $_SESSION['update_summary'] = $output_errors.$output_run_update;
	if ($error_count == 0) $_SESSION['update_errors'] = 0;
	else $_SESSION['update_errors'] = 1;
}

else $_SESSION['update_complete'] = 0;
?>