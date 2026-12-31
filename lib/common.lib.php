<?php
/**
 * Module:      common.inc.php
 * Description: This module houses all site-wide function definitions. If a function
 *              or variable is called from multiple modules, it is housed here.
 *
 */


// Define the current version
include (LIB.'date_time.lib.php');
include (INCLUDES.'version.inc.php');

function csrf_token_generate($force_regenerate = false) {
	if ((!$force_regenerate) && (isset($_SESSION['user_session_token'])) && (is_string($_SESSION['user_session_token'])) &&	(preg_match('/^[a-f0-9]{64}$/i', $_SESSION['user_session_token']))) {
		return $_SESSION['user_session_token'];
	}

	if (function_exists('random_bytes')) $_SESSION['user_session_token'] = bin2hex(random_bytes(32));
	elseif (function_exists('mcrypt_create_iv')) $_SESSION['user_session_token'] = bin2hex(mcrypt_create_iv(32,MCRYPT_DEV_URANDOM));
	else $_SESSION['user_session_token'] = bin2hex(openssl_random_pseudo_bytes(32));

	return $_SESSION['user_session_token'];
}

/**
 * Escape a value for safe output in an HTML text node or attribute.
 * Centralizes htmlspecialchars() calls so DB-sourced/session values are
 * consistently encoded at the point of output.
 */
function h($value) {
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Escape a value for safe output in an XML text node (output/export.output.php's
 * BJCP XML export - the only XML this codebase generates). Unlike h(), this
 * deliberately leaves ' and " untouched: this document has no attributes to
 * protect, and ENT_QUOTES-style encoding (e.g. turning ' into &#039;) is what
 * previously left visible literal entities in names like "Ed O&#039;Neill"
 * instead of "Ed O'Neill" for consumers that don't decode them back.
 */
function x($value) {
	return htmlspecialchars((string) $value, ENT_XML1, 'UTF-8');
}

/**
 * Canonical normalization for an email address used as a login username.
 * Must produce byte-identical output everywhere a username is captured,
 * stored, or looked up (registration, login, password reset, archive/reset,
 * etc.) - matches the pipeline already used at registration (process_users_register.inc.php).
 * Using sterilize() (HTML-entity encoding, meant for values headed to HTML
 * output) instead of this anywhere in that chain makes the stored value and
 * the lookup value diverge for any address containing & < > " ' or non-ASCII
 * characters, or for capitalization differences - silently locking the
 * account out rather than raising a clear error.
 */
function normalize_email_username($value) {
	return strtolower(trim(filter_var((string) $value, FILTER_SANITIZE_EMAIL)));
}

/**
 * The fingerprint substrings that only ever result from the historical purify()-then-sterilize()
 * double/triple HTML-entity-encoding bug (e.g. "&amp;amp;") - a single, correct encoding pass
 * never produces them. Shared by has_double_encoded_data() (detection) and
 * fix_double_encoded_data() (remediation, admin/double_encoding.admin.php +
 * ajax/double_encoding.ajax.php) so the two can never drift apart on what counts as "affected".
 */
function double_encoding_fingerprints() {
	return array('&amp;amp;' => '&amp;', '&amp;quot;' => '&quot;', '&amp;#039;' => '&#039;', '&amp;apos;' => '&apos;', '&amp;lt;' => '&lt;', '&amp;gt;' => '&gt;');
}

/**
 * The table => affected-columns map the double-encoding bug touched, scoped to either the live
 * tables ($suffix omitted) or one archived competition's own suffixed tables ($suffix =
 * {prefix}archive.archiveSuffix). Every table is guarded with table_exists() rather than assumed
 * present - evaluation is only ever created once the scoresheet feature is used (true for live
 * installs too, not just old archives), and not every table below is necessarily carried into
 * every archive from every BCOEM version (e.g. preferences isn't archived at all) - skipping a
 * table that doesn't exist for a given target is the correct, safe behavior either way.
 */
function get_double_encoding_tables_columns($prefix, $suffix = null) {
	$s = empty($suffix) ? "" : "_".$suffix;

	$candidates = array(
		$prefix."brewer".$s => array('brewerJudgeID', 'brewerBreweryName', 'brewerJudgeNotes', 'brewerFirstName', 'brewerLastName', 'brewerAddress', 'brewerCity', 'brewerState', 'brewerBreweryInfo'),
		$prefix."brewing".$s => array('brewName', 'brewComments', 'brewCoBrewer', 'brewPossAllergens', 'brewAdminNotes', 'brewStaffNotes', 'brewBoxNum', 'brewPouring', 'brewInfo', 'brewInfoOptional'),
		$prefix."judging_tables".$s => array('tableName'),
		$prefix."style_types".$s => array('styleTypeName'),
		$prefix."preferences".$s => array('prefsBestBrewerTitle', 'prefsBestClubTitle'),
		$prefix."special_best_info".$s => array('sbi_name', 'sbi_description'),
		$prefix."special_best_data".$s => array('sbd_comments'),
		$prefix."mods".$s => array('mod_name', 'mod_description'),
		$prefix."sponsors".$s => array('sponsorName', 'sponsorText'),
		$prefix."evaluation".$s => array('evalSpecialIngredients', 'evalOtherNotes', 'evalAromaComments', 'evalAppearanceComments', 'evalFlavorComments', 'evalMouthfeelComments', 'evalOverallComments', 'evalBottleNotes'),
	);

	$tables_columns = array();
	foreach ($candidates as $table => $columns) {
		if (table_exists($table)) $tables_columns[$table] = $columns;
	}
	return $tables_columns;
}

/**
 * Checks whether any field affected by the historical double/triple HTML-entity-encoding bug
 * (see admin/double_encoding.admin.php) still holds un-cleaned data.
 *
 * This only checks the live/current tables, not archived competitions - checking archives too
 * would mean looping every archived competition's tables on every top-admin session (this
 * function's caller), which doesn't scale the way a once-per-session dashboard check needs to
 * for installs with many years of archives. A positive hit here is a reliable signal to go run
 * the full cleanup tool, which also covers archives - the absence of a hit here doesn't
 * guarantee archives are clean, only that the live tables are.
 */
function has_double_encoded_data($db_conn) {
	global $prefix;

	$fingerprints = array_keys(double_encoding_fingerprints());
	foreach ($fingerprints as &$fp) $fp = '%'.$fp.'%';

	$tables_columns = get_double_encoding_tables_columns($prefix);

	foreach ($tables_columns as $table => $columns) {
		$first = true;
		foreach ($columns as $column) {
			foreach ($fingerprints as $fingerprint) {
				if ($first) {
					$db_conn->where($column, $fingerprint, 'LIKE');
					$first = false;
				}
				else $db_conn->orWhere($column, $fingerprint, 'LIKE');
			}
		}
		$count = $db_conn->getValue($table, "COUNT(*)");
		if (!empty($count)) return true;
	}

	return false;
}

/**
 * Counts affected rows per column for one table - the "scan"/preview half of the cleanup tool.
 * Returns array(column => count), omitting columns with zero matches.
 */
function scan_double_encoded_table($db_conn, $table, $columns) {

	$fingerprints = array_keys(double_encoding_fingerprints());
	foreach ($fingerprints as &$fp) $fp = '%'.$fp.'%';

	$results = array();
	foreach ($columns as $column) {
		$first = true;
		foreach ($fingerprints as $fingerprint) {
			if ($first) { $db_conn->where($column, $fingerprint, 'LIKE'); $first = false; }
			else $db_conn->orWhere($column, $fingerprint, 'LIKE');
		}
		$count = (int)$db_conn->getValue($table, "COUNT(*)");
		if ($count > 0) $results[$column] = $count;
	}
	return $results;

}

/**
 * Fixes one table's affected columns in place - the "fix" half of the cleanup tool. Reduces each
 * fingerprinted column to its correct single-encoded form by looping the fingerprint replacements
 * until the value stops changing (handles double, triple, or deeper accidental encoding uniformly,
 * rather than assuming a fixed depth), then writes back only the rows that actually changed.
 * Row-by-row in PHP rather than nested SQL REPLACE() calls - this runs rarely, at admin discretion,
 * so clarity/correctness matter more than it being a single fast query, and looping until stable
 * is straightforward to verify is actually correct, unlike guessing a nesting depth in SQL.
 *
 * Returns the number of rows updated.
 */
function fix_double_encoded_table($db_conn, $table, $columns) {

	$fingerprint_map = double_encoding_fingerprints();
	$like_fingerprints = array_keys($fingerprint_map);
	foreach ($like_fingerprints as &$fp) $fp = '%'.$fp.'%';

	$first = true;
	foreach ($columns as $column) {
		foreach ($like_fingerprints as $fingerprint) {
			if ($first) { $db_conn->where($column, $fingerprint, 'LIKE'); $first = false; }
			else $db_conn->orWhere($column, $fingerprint, 'LIKE');
		}
	}

	$select_columns = array_merge(array('id'), $columns);
	$rows = $db_conn->get($table, null, implode(',', $select_columns));

	$updated = 0;
	if ($rows) {
		foreach ($rows as $row) {

			$data = array();
			foreach ($columns as $column) {

				if (!isset($row[$column]) || $row[$column] === '') continue;

				$value = $row[$column];
				$changed = false;

				do {
					$before = $value;
					foreach ($fingerprint_map as $encoded_twice => $encoded_once) {
						// Case-insensitive to match the scan's own SQL LIKE (case-insensitive
						// under this app's collation) - real imported data has turned up
						// uppercase entities (e.g. "&AMP;AMP;"), which str_replace() alone
						// would silently miss while the scan still (correctly) flagged it.
						// str_ireplace() also normalizes the result to $encoded_once's own
						// lowercase casing, which is the correct single-encoded form either way.
						$value = str_ireplace($encoded_twice, $encoded_once, $value);
					}
					if ($value !== $before) $changed = true;
				} while ($value !== $before);

				if ($changed) $data[$column] = $value;

			}

			if (!empty($data)) {
				$db_conn->where('id', $row['id']);
				$db_conn->update($table, $data);
				$updated++;
			}

		}
	}

	return $updated;

}

/**
 * Verifies a plaintext password against a stored hash, transparently
 * supporting both the current scheme (password_hash() over the raw
 * plaintext, "$2y$" prefix) and the legacy scheme used before this fix
 * (phpass HashPassword() over md5($plaintext), always "$2a$" prefix).
 * Returns 1 on match, 0 otherwise, matching this codebase's existing
 * $check convention.
 */
function password_verify_legacy($entered_password, $stored_hash) {
	if (empty($stored_hash)) return 0;
	if (password_verify($entered_password, $stored_hash)) return 1;
	if ((strpos($stored_hash, '$2a$') === 0) && (password_verify(md5($entered_password), $stored_hash))) return 1;
	return 0;
}

/**
 * A stored hash needs upgrading if it was produced by the legacy
 * md5-then-phpass scheme, identifiable by its "$2a$" prefix (phpass in
 * this codebase is always configured to produce "$2a$" bcrypt hashes,
 * never the portable "$P$" format). New hashes from password_hash()
 * use PASSWORD_BCRYPT, which produces a "$2y$" prefix.
 */
function password_needs_legacy_upgrade($stored_hash) {
	return (strpos($stored_hash, '$2a$') === 0);
}

/**
 * Replaces a legacy password hash with a freshly-computed one now that
 * the plaintext password is available (a successful login/verification
 * is the only time the plaintext is ever in hand). Called after
 * password_verify_legacy() succeeds via the legacy branch, so each
 * account is upgraded once, on its next successful login.
 */
function upgrade_legacy_password_hash($db_conn, $table, $id_column, $id_value, $plaintext_password) {
	$new_hash = password_hash($plaintext_password, PASSWORD_BCRYPT);
	$db_conn->where($id_column, $id_value);
	$db_conn->update($table, array('password' => $new_hash));
}

/**
 * Redirects to $location and halts execution - a drop-in replacement for
 * the repeated `header("Location: ...")); exit();` access-guard pattern used
 * throughout admin/*.admin.php, which fails silently (a PHP warning, no
 * actual redirect) whenever it runs after output has already started, e.g.
 * from load_cdn_libraries_admin.inc.php's CDN <link>/<script> tags loaded
 * earlier in the same page. Falls back to a JS redirect in that case, which
 * works regardless of how much of the page has already been flushed.
 */
function redirect_or_exit($location) {
	if (!headers_sent()) {
		header(sprintf("Location: %s", $location));
	} else {
		echo "<script>window.location.href=".json_encode($location).";</script>";
	}
	exit();
}

/**
 * The single source of truth for which language codes actually exist,
 * derived from the lang/ directory rather than a manually-maintained list -
 * so nothing needs to be kept in sync by hand when a language is added or
 * removed. Each locale's subfolder (e.g. lang/en/) holds three files per
 * code - "{code}.lang.php", "{code}_admin.lang.php", "{code}_help.lang.php" -
 * and a folder can hold more than one code (lang/en/ has both en-US and
 * en-GB), so this scans individual files rather than folder names, keeping
 * only each locale's base file and skipping its _admin/_help companions.
 *
 * Note: this only validates that a code is a real, available language - it
 * doesn't provide a display name (e.g. "English (US)"), which still comes
 * from $languages (includes/constants.inc.php) since that can't be derived
 * from a filename.
 */
function get_available_language_codes() {
	$codes = array();
	$files = glob(LANG.'*'.DIRECTORY_SEPARATOR.'*.lang.php');
	if ($files !== false) {
		foreach ($files as $file) {
			$basename = basename($file, '.lang.php');
			if (preg_match('/^[a-z]{2}-[A-Za-z0-9]+$/', $basename)) $codes[] = $basename;
		}
	}
	sort($codes);
	return $codes;
}

/** ------------------ VERSION CHECK ------------------
 * Change version in system table if does not match in DB
 * If there are NO database structure or data updates for the current version,
 * USE THIS FUNCTION ONLY IF THERE ARE *NOT* ANY DB TABLE OR DATA UPDATES
 * OTHERWISE, DEFINE/UPDATE THE VERSION VIA THE UPDATE PROCEDURE
 */

function version_check($version,$current_version,$current_version_date_display) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);;

	if ($version != $current_version) {

		if (check_setup($prefix."system",$database)) $update_table = $prefix."system";
		else $update_table = $prefix."bcoem_sys";
		$data = array(
			'version' => $current_version,
			'version_date' => $current_version_date_display
		);
		$db_conn->where ('id', 1);
		$db_conn->update ($update_table, $data);
    
	}

}

function search_array($array, $key, $value) { 
    // https://www.geeksforgeeks.org/how-to-search-by-keyvalue-in-a-multidimensional-array-in-php/?ref=rp
    // RecursiveArrayIterator to traverse an unknown amount of sub arrays within the outer array. 
    $arrIt = new RecursiveArrayIterator($array); 
   
    // RecursiveIteratorIterator used to iterate through recursive iterators 
    $it = new RecursiveIteratorIterator($arrIt); 
   
    foreach ($it as $sub) { 
        // Current active sub iterator 
        $subArray = $it->getSubIterator(); 
        if ($subArray[$key] === $value) { 
            $result[] = iterator_to_array($subArray); 
         } 
    } 
    return $result; 
}

function in_string($haystack,$needle) {
	if (strpos($haystack,$needle) !== false) return TRUE;
}

/**
 * Translate a stored mead/cider required-info value (brewMead1/brewMead2)
 * into its display-label decode. Unknown values pass through unchanged,
 * so legacy data and other style sets are unaffected.
 * Maps are defined in constants_post_lang.inc.php (after language load).
 */
function translate_mead_req_value($value) {

	global $mead_carb_translations, $mead_sweetness_translations;

	if (isset($mead_sweetness_translations[$value])) return $mead_sweetness_translations[$value];
	if (isset($mead_carb_translations[$value])) return $mead_carb_translations[$value];
	return $value;

}

/**
 * Translate a stored mead strength value (brewMead3:
 * Hydromel/Standard/Sack). Unknown values pass through unchanged.
 */
function translate_mead_strength_value($value) {

	global $mead_strength_translations;

	if (isset($mead_strength_translations[$value])) return $mead_strength_translations[$value];
	return $value;

}

/**
 * Translate a stored pouring-instruction value (brewPouring) into its
 * display-label decode. Unknown/legacy values (old translated-label
 * literals) pass through unchanged for backward compatibility.
 */
function translate_pouring_value($value) {

	global $pouring_translations;

	if (isset($pouring_translations[$value])) return $pouring_translations[$value];
	return $value;

}

function translate_pouring_rouse_value($value) {

	global $pouring_rouse_translations;

	if (isset($pouring_rouse_translations[$value])) return $pouring_rouse_translations[$value];
	return $value;

}

function designations($judge_array,$display) {
	$return = "";
	$rank1 = explode(",",$judge_array);
	foreach ($rank1 as $rank2) {
		 if ($rank2 != $display) $return .= "<br />".$rank2."";
	}
	return $return;
}

/**
 * Adds one participant (by brewer.uid) to the judge pool - {prefix}staff.
 * staff_judge=1, the flag admin/judging_locations.admin.php's Assign Judges
 * screen (action=assign&go=judging&filter=judges) reads to decide who's
 * available to assign to real judging tables. Creates the staff row if none
 * exists yet (mirroring the insert/update-if-stray-row-exists pattern
 * includes/process/process_users_register.inc.php already uses at
 * registration time), or flips just that one column if a row already exists,
 * leaving any existing staff_steward/staff_staff/staff_organizer/
 * staff_judge_bos value alone. Registration already grants pool membership
 * natively; this is for the two paths that didn't - self-edit and admin-edit
 * (includes/process/process_brewer.inc.php) - so saying Yes to judging there
 * doesn't require a separate manual admin step to reach the pool.
 */
function assign_judge_to_pool($db_conn, $prefix, $uid) {

	$errors = FALSE;
	$error_output = array();

	$db_conn->where('uid', $uid);
	$row_staff = $db_conn->getOne($prefix."staff", "id,staff_judge");

	if (empty($row_staff)) {

		$data = array(
			'uid' => $uid,
			'staff_judge' => 1,
			'staff_judge_bos' => 0,
			'staff_steward' => 0,
			'staff_organizer' => 0,
			'staff_staff' => 0
		);
		$result = $db_conn->insert($prefix."staff", $data);
		if (!$result) { $error_output[] = $db_conn->getLastError(); $errors = TRUE; }

	}

	elseif ($row_staff['staff_judge'] != 1) {

		$db_conn->where('uid', $uid);
		$result = $db_conn->update($prefix."staff", array('staff_judge' => 1));
		if (!$result) { $error_output[] = $db_conn->getLastError(); $errors = TRUE; }

	}

	return array('success' => !$errors, 'errors' => $error_output);

}

function build_action_link($icon,$base_url,$section,$go,$action,$filter,$id,$dbTable,$alt_title,$method=0,$tooltip_text="default") {

	$alt_title = h($alt_title);
	$tooltip_text = h($tooltip_text);

	$return = "";
	//$return .= "<a>";

	if (($method == 1) || ($method == 2)) {
		$return .= "<span class=\"fa fa-lg ".$icon."\"></span>";
		//$return .= "<img src='".$base_url."images/".$icon.".png' border='0' alt='".$alt_title."' title='".$alt_title."'>&nbsp;";
	}

	if ($icon == "fa-trash-o") {
		$return .= "<a class=\"hide-loader\" href=\"".$base_url."includes/process.inc.php?section=".$section."&amp;go=".$go."&amp;dbTable=".$dbTable."&amp;action=".$action."&amp;id=".$id."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"".$tooltip_text."\" data-confirm=\"".$alt_title."\">";
	}

	else {

		if ($method == 2) { // print form link
			$return .= "<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"".$base_url."includes/outpoutput.inc.php?section=entry-form-multi&amp;action=print&amp;";
			$return .= "id=".$id;
			$return .= "&amp;bid=".$section;
			$return .= "\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"".$tooltip_text."\">";
		}

		else {
			$return .= "<a href=\"".$base_url."index.php?section=".$section;
			if ($go != "default") $return .= "&amp;go=".$go;
			if ($action != "default") $return .= "&amp;action=".$action;
			if ($filter != "default") $return .= "&amp;filter=".$filter;
			if ($id != "default") $return .= "&amp;id=".$id;
			$return .= "\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"".$tooltip_text."\">";
		}
	}

	if (($method == 1) || ($method == 2)) {
		$return .= $tooltip_text;
	}

	else {
		//$return .= "<img src='".$base_url."images/".$icon.".png' border='0' alt='".$alt_title."' title='".$alt_title."'>";
		$return .= "<span class=\"fa fa-lg ".$icon."\"></span>";

	}

	//$return .= "</span>";
	$return .= "</a>";
	return $return;
}

function build_output_link($icon,$base_url,$filename,$section,$go,$action,$filter,$id,$dbTable,$alt_title,$modal_window) {

	$return = "";
	$alt_title = h($alt_title);

	$return .= "<a href=\"".$base_url."output/".$filename."?section=".$section;
	if ($go != "default") $return .= "&amp;go=".$go;
	if ($action != "default") $return .= "&amp;action=".$action;
	if ($filter != "default") $return .= "&amp;filter=".$filter;
	if ($id != "default") $return .= "&amp;id=".$id;
	$return .= "\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"".$alt_title."\"";
	if ($modal_window) $return .= " data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\"";
	$return .= ">";
	$return .= "<span class=\"fa ".$icon." text-primary\"></span>";
	$return .= "</span>";
	$return .= "</a>";
	return $return;
}

function build_form_action($base_url,$section,$go,$action,$filter,$id,$dbTable,$check_required) {

	$return = "";
	if (strpos($section, 'step') !== FALSE) $section = "setup"; else $section = $section;
	$return .= "<form class=\"form-horizontal\" method=\"post\" id=\"form1\" name=\"form1\" action=\"".$base_url."includes/process.inc.php?section=".$section."&amp;dbTable=".$dbTable;
	if ($go != "default") $return .= "&amp;go=".$go;
	if ($action != "default") $return .= "&amp;action=".$action;
	if ($filter != "default") $return .= "&amp;filter=".$filter;
	if ($id != "default") $return .= "&amp;id=".$id;
	$return .= "\"";
	if ($check_required) $return .= " data-toggle=\"validator\" role=\"form\"";
	$return .= ">";

	return $return;
}

function build_public_url($section="default",$go="default",$action="default",$id="default",$sef,$base_url,$view="default") {
	
	if ($_SESSION['prefsSEF'] == 'Y') {
		$url = $base_url."";
		if ($section != "default") $url .= $section."/";
		if ($go != "default") $url .= $go."/";
		if ($action != "default") $url .= $action."/";
		if ($view != "default") $url .= $view."/";
		if ($id != "default") $url .= $id."/";
		return rtrim($url,"/");
	}
	
	else {
		$url = $base_url."index.php?section=".$section;
		if ($go != "default") $url .= "&amp;go=".$go;
		if ($action != "default") $url .= "&amp;action=".$action;
		if ($view != "default") $url .= "&amp;view=".$view;
		if ($id != "default") $url .= "&amp;id=".$id;
		return $url;
	}
	
}

/*
function build_admin_url ($section="default",$go="default",$action="default",$id="default",$filter="default",$view="default",$sef="true",$base_url) {
	if ($sef == "true") {
		$url = $base_url."";
		if ($section != "default") $url .= $section."/";
		if ($go != "default") $url .= $go."/";
		if ($action != "default") $url .= $action."/";
		if ($id != "default") $url .= $id."/";
		if ($filter != "default") $url .= $filter."/";
		if ($view != "default") $url .= $view."/";
		return $url;
	}
	else {
		$url = $base_url."index.php?section=".$section;
		if ($go != "default") $url .= "&amp;go=".$go;
		if ($action != "default") $url .= "&amp;action=".$action;
		if ($id != "default") $url .= "&amp;id=".$id;
		if ($filter != "default") $url .= "&amp;filter=".$filter;
		if ($view != "default") $url .= "&amp;view=".$view."/";
		return $url;
	}
}
*/

function display_array_content($arrayname,$method) {
	$a = "";
	foreach ($arrayname as $key => $value) {
		if (is_array($value)) {
			$a .= display_array_content($value,'');
		}
		else $a .= "$value";
		if ($method == "1") $a .= "";
		if ($method == "2") $a .= ", ";
		if ($method == "3") $a .= ",";
	}
	$b = rtrim($a, ",&nbsp;");
	$b = rtrim($a, ", ");
	$b = rtrim($a, ",");
	return $b;
}

function addOrdinalNumberSuffix($num) {
	if (!is_numeric($num)) return $num;
	else {
		if (!in_array(($num % 100),array(11,12,13))) {
			switch ($num % 10) {
				// Handle 1st, 2nd, 3rd
				case 1:  return $num."st";
				case 2:  return $num."nd";
				case 3:  return $num."rd";
			}
		}
		return $num."th";
	}
}

function purge_entries($type, $interval) {

	$count = 0;

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	/*
	if (HOSTED) $styles_db_table = "bcoem_shared_styles";
	else
	*/
	$styles_db_table = $prefix."styles";

	if ($type == "unconfirmed") {

		$db_conn->where('brewConfirmed', '0');
		if ($interval > 0) $db_conn->where('brewUpdated < DATE_SUB( NOW(), INTERVAL 1 DAY)');
		$rows_check = $db_conn->get($prefix."brewing", null, "id");
		$totalRows_check = $db_conn->count;

		if ($totalRows_check == 0) $count += 1;

		if ($totalRows_check > 0) {

			foreach ($rows_check as $row_check) {

				$update_table = $prefix."brewing";
				$db_conn->where ('id', $row_check['id']);
				$result = $db_conn->delete ($update_table);
				if ($result) $count += 1;

			}

		}

	}

	if ($type == "special") {

		$params_check = array();
		if ($_SESSION['prefsStyleSet'] == "BJCP2025") $query_check = "SELECT a.id, a.brewUpdated, a.brewInfo, a.brewCategorySort, a.brewSubCategory FROM ".$prefix."brewing"." as a, ".$styles_db_table." as b WHERE a.brewCategorySort=b.brewStyleGroup AND a.brewSubCategory=b.brewStyleNum AND b.brewStyleReqSpec=1 AND (a.brewInfo IS NULL OR a.brewInfo='') AND (b.brewStyleVersion = 'BJCP2021' OR b.brewStyleVersion = 'BJCP2025')";
		elseif ($_SESSION['prefsStyleSet'] == "BJCP2026") $query_check = "SELECT a.id, a.brewUpdated, a.brewInfo, a.brewCategorySort, a.brewSubCategory FROM ".$prefix."brewing"." as a, ".$styles_db_table." as b WHERE a.brewCategorySort=b.brewStyleGroup AND a.brewSubCategory=b.brewStyleNum AND b.brewStyleReqSpec=1 AND (a.brewInfo IS NULL OR a.brewInfo='') AND (b.brewStyleVersion = 'BJCP2021' OR b.brewStyleVersion = 'BJCP2025' OR b.brewStyleVersion = 'BJCP2026')";
		elseif ($_SESSION['prefsStyleSet'] == "AABC2025") $query_check = "SELECT a.id, a.brewUpdated, a.brewInfo, a.brewCategorySort, a.brewSubCategory FROM ".$prefix."brewing"." as a, ".$styles_db_table." as b WHERE a.brewCategorySort=b.brewStyleGroup AND a.brewSubCategory=b.brewStyleNum AND b.brewStyleReqSpec=1 AND (a.brewInfo IS NULL OR a.brewInfo='') AND (b.brewStyleVersion = 'AABC2022' OR b.brewStyleVersion = 'AABC2025')";
		else { $query_check = "SELECT a.id, a.brewUpdated, a.brewInfo, a.brewCategorySort, a.brewSubCategory FROM ".$prefix."brewing"." as a, ".$styles_db_table." as b WHERE a.brewCategorySort=b.brewStyleGroup AND a.brewSubCategory=b.brewStyleNum AND b.brewStyleReqSpec=1 AND (a.brewInfo IS NULL OR a.brewInfo='') AND b.brewStyleVersion = ?"; $params_check[] = $_SESSION['prefsStyleSet']; }
		if ($interval > 0) $query_check .=" AND a.brewUpdated < DATE_SUB( NOW(), INTERVAL 1 DAY)";
		$rows_check = (!empty($params_check)) ? $db_conn->rawQuery($query_check, $params_check) : $db_conn->rawQuery($query_check);
		$totalRows_check = $db_conn->count;

		if ($totalRows_check == 0) $count += 1;

		if ($totalRows_check > 0) {

			foreach ($rows_check as $row_check) {

				$update_table = $prefix."brewing";
				$db_conn->where ('id', $row_check['id']);
				$result = $db_conn->delete ($update_table);
				if ($result) $count += 1;

			}

		}

	}

	if ($type == "unpaid") {

		$db_conn->where("(brewPaid='0' OR brewPaid IS NULL)");
		if ($interval > 0) $db_conn->where('brewUpdated < DATE_SUB( NOW(), INTERVAL 1 DAY)');
		$rows_check = $db_conn->get($prefix."brewing", null, "id");
		$totalRows_check = $db_conn->count;

		if ($totalRows_check == 0) $count += 1;

		if ($totalRows_check > 0) {

			foreach ($rows_check as $row_check) {

				$update_table = $prefix."brewing";
				$db_conn->where ('id', $row_check['id']);
				$result = $db_conn->delete ($update_table);
				if ($result) $count += 1;

			}

		}

	}

	if ($count > 0) return TRUE;
	else return FALSE;

}

// function to generate random number
function random_generator($digits,$method){
	srand ((float) microtime() * 10000000);

	//Array of alphabet
	if ($method == "1") $input = array ("a","b","c","d","e","f","g","h","i","j","k","l","m","n","o","p","q","t","d","y","u","b","w","x","y","z","A","B","C","D","E","F","G","H","I","J","K","L","M","N","O","P","Q","R","S","T","U","V","W","X","Y","Z","0","1","2","3","4","5","6","7","8","9");
	if ($method == "2") $input = array ("0","1","2","3","4","5","6","7","8","9");
	if ($method == "3") $input = array ("0","1","2","3","4");

	$random_generator = "";// Initialize the string to store random numbers

	for ($i=1;$i<$digits+1;$i++) { // Loop the number of times of required digits

		if(rand(1,2) == 1){ // to decide the digit should be numeric or alphabet
			// Add one random alphabet
			$rand_index = array_rand($input);
			$random_generator .=$input[$rand_index]; // One char is added
		}

		if ($method == "3") {
			// Add one numeric digit between 0 and 4
			$random_generator = rand(1,4); // one number is added
		}

		else {
			// Add one numeric digit between 0 and 9
			$random_generator .=rand(1,10); // one number is added
		} // end of if else

	} // end of for loop

	return $random_generator;
} // end of function

function relocate($referer,$page,$msg,$id,$keep_id="default") {

	include (CONFIG.'config.php');

	// Break URL into an array
	$parts = parse_url($referer);
	if (isset($parts['query'])) $referer = $parts['query'];

	// Remove $msg=X from query string
	$pattern = array("/[0-9]/", "/&msg=/");
	$referer = preg_replace($pattern, "", $referer);

	// Remove $id=X from query string
	$pattern = array("/[0-9]/", "/&id=/");
	$referer = preg_replace($pattern, "", $referer);

	if ($keep_id != "default") { // Add $id back in if specified
		$referer .= "&id=".$id;
	}

	// Remove $pg=X from query string
	$pattern = array("/[0-9]/", "/&pg=/");
	$referer = str_replace($pattern,"",$referer);

	// Add back $pg back in if present
	if ($page != "default") {
		$referer .= "&pg=".$page;
	}

	$pattern = array('\'', '"');
	$referer = str_replace($pattern,"",$referer);
	$referer = stripslashes($referer);

	// Reconstruct the URL
	$reconstruct = $base_url."index.php?".$referer;
	return $reconstruct;

}

function check_judging_numbers() {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewJudgingNumber IS NULL');
	$row_check = $db_conn->getOne($prefix."brewing", "COUNT(*) as count");

	if ($row_check['count'] == 0) return TRUE;
	else return FALSE;
}


// ---------------------------- Temperature, Weight, and Volume Conversion ----------------------------------

function temp_convert($temp,$t) { // $t = desired output, defined at function call
if ($t == "F") { // Celsius to F if source is C
	$tcon = (($temp - 32) / 1.8);
	return round ($tcon, 1);
	}

if ($t == "C") { // F to Celsius
	$tcon = (($temp - 32) * (5/9));
	return round ($tcon, 1);
	}
}

function weight_convert($weight,$w) { // $w = desired output, defined at function call
if ($w == "pounds") { // kilograms to pounds
	$wcon = ($weight * 2.2046);
	return round ($wcon, 2);
	}

if ($w == "ounces") { // grams to ounces
	$wcon = ($weight * 0.03527);
	return round ($wcon, 2);
	}

if ($w == "grams") { // ounces to grams
	$wcon = ($weight * 28.3495);
	return round ($wcon, 2);
	}

if ($w == "kilograms") { // pounds to kilograms
	$wcon = ($weight * 0.4535);
	return round ($wcon, 2);
	}
}

function volume_convert($volume,$v) {  // $v = desired output, defined at function call
if ($v == "gallons") { // liters to gallons
	$vcon = ($volume * 0.2641);
	return round ($vcon, 2);
	}

if ($v == "ounces") { // milliliters to ounces
	$vcon = ($volume * 29.573);
	return round ($vcon, 2);
	}

if ($v == "liters") { // gallons to liters
	$vcon = ($volume * 3.7854);
	return round ($vcon, 2);
	}

if ($v == "milliliters") { // fluid ounces to milliliters
	$vcon = ($volume * 29.5735) ;
	return round ($vcon, 2);
	}

}

function GetSQLValueString($theValue, $theType, $theDefinedValue = "", $theNotDefinedValue = "")  {

	$theValue = addslashes($theValue);

	require (INCLUDES.'scrubber.inc.php');

	switch ($theType) {
		case "text":
		  $theValue = ($theValue != "") ? "'" . $theValue . "'" : "NULL";
		  break;
		case "long":
		case "int":
		  $theValue = ($theValue != "") ? intval($theValue) : "NULL";
		  break;
		case "double":
		  $theValue = ($theValue != "") ? "'" . doubleval($theValue) . "'" : "NULL";
		  break;
		case "date":
		  $theValue = ($theValue != "") ? "'" . $theValue . "'" : "NULL";
		  break;
		case "defined":
		  $theValue = ($theValue != "") ? $theDefinedValue : $theNotDefinedValue;
		  break;
		case "scrubbed":
		  $theValue = ($theValue != "") ? "'" . strtr($theValue, $html_string) . "'" : "NULL";
	}
	
	return $theValue;
}

function currency_info($input,$method) {

	$currency_code = "";

	if ($method == 1) {

		switch ($input) {
			case "$": $currency_code = "$^USD"; break;
			case "R$": $currency_code = "R$^BRL"; break;
			case "pound": $currency_code = "&pound;^GBP"; break;
			case "czkoruna": $currency_code = "K&#269;^CZK"; break;
			case "euro": $currency_code = "&euro;^EUR"; break;
			case "A$": $currency_code = "$^AUD"; break;
			case "C$": $currency_code = "$^CAD"; break;
			case "H$": $currency_code = "$^HKD"; break;
			case "N$": $currency_code = "$^NZD"; break;
			case "S$": $currency_code = "$^SGD"; break;
			case "T$": $currency_code = "$^TWD"; break;
			case "Ft": $currency_code = "Ft^HUF"; break;
			case "shekel": $currency_code = "&#8362;^ILS"; break;
			case "yen": $currency_code = "&yen;^JPY"; break;
			case "nkr": $currency_code = "kr^NOK"; break;
			case "kr": $currency_code = "kr^DKK"; break;
			case "RM": $currency_code = "RM^MYR"; break;
			case "M$": $currency_code = "$^MXM"; break;
			case "phpeso": $currency_code = "&#8369;^PHP"; break;
			case "pol": $currency_code = "z&#322;^PLN"; break;
			case "p.": $currency_code = "p.^RUB"; break;
			case "skr": $currency_code = "kr^SEK"; break;
			case "sfranc": $currency_code = "&#8355;^CHF"; break;
			case "baht": $currency_code = "&#3647;^THB"; break;
			case "tlira": $currency_code = "&#8356;^TRY"; break;
			case "R": $currency_code = "R^ZAR"; break;
			case "rupee": $currency_code = "&#8360;^INR"; break;
			case "krw": $currency_code = "&#8361;^KRW"; break;
		}

	}

	if ($method == 2) {

	$currency_code = array(
			"$^$ Dollar - U.S.^USD",
			"R$^R$ Brazilian Real^BRL",
			"pound^&pound; British Pound^GBP",
			"czkoruna^K&#269; Czech Koruna^CZK",
			"euro^&euro; Euro^EUR",
			"A$^$ Dollar - Australian^AUD",
			"C$^$ Dollar - Canadian^CAD",
			"H$^$ Dollar - Hong Kong^HKD",
			"N$^$ Dollar - New Zealand^NZD",
			"S$^$ Dollar - Singapore^SGD",
			"T$^$ Dollar - Taiwan (New)^TWD",
			"Ft^Ft Hungarian Forint^HUF",
			"shekel^&#8362; Israeli New Shekel^ILS",
			"yen^&yen; Japanese Yen^JPY",
			"nkr^kr Krone - Norwegian^NOK",
			"kr^kr Krone - Danish^DKK",
			"RM^RM Malaysian Ringgit^MYR",
			"M$^$ Mexican Peso^MXM",
			"phpeso^&#8369; Philippine Peso^PHP",
			"pol^z&#322; Polish Zloty^PLN",
			"p.^p. Russian Ruble^RUB",
			"skr^kr Swedish Krona^SEK",
			"sfranc^&#8355; Swiss Franc^CHF",
			"baht^&#3647; Thai Baht^THB",
			"tlira^&#8356; Turkish Lira^TRY",
			" ^---------------------^-----------",
			"R^R South African Rand^ZAR",
			"rupee^&#8360; Rupee^INR",
			"krw^&#8361; Won^KRW"
		);

	}

	return $currency_code;

	/*

	PAYPAL accepted currencies:

	Canadian Dollar CAD
	Euro EUR
	British Pound GBP
	U.S. Dollar USD
	Japanese Yen JPY
	Australian Dollar AUD
	New Zealand Dollar NZD
	Swiss Franc CHF
	Hong Kong Dollar HKD
	Singapore Dollar SGD
	Swedish Krona SEK
	Danish Krone DKK
	Polish Zloty PLN
	Norwegian Krone NOK
	Hungarian Forint HUF
	Czech Koruna CZK
	Israeli New Shekel ILS
	Mexican Peso MXM
	Brazilian Real BRL
	Malaysian Ringgit MYR
	Philippine Peso PHP
	New Taiwan Dollar TWD
	Thai Baht THB
	Turkish Lira TRY
	Russian Ruble RUB

	World Currency Codes:

	Albania, Leke (ALL)
	America-USA, Dollars (USD)
	Afghanistan, Afghanis (AFN)
	Argentina, Pesos (ARS)
	Aruba, Guilders/Florins (AWG)
	Australia, Dollars (AUD)
	Azerbaijan, New Manats (AZN)
	Bahamas, Dollars (BSD)
	Barbados, Dollars (BBD)
	Belarus, Rubles (BYR)
	Belgium, Euro (EUR)
	Belize, Dollars (BZD)
	Bermuda, Dollars (BMD)
	Bolivia, Bolivianos (BOB)
	Bosnia and Herzegovina, Convertible Marka (BAM)
	Botswana, Pulas (BWP)
	Bulgaria, Leva (BGN)
	Brazil, Reais (BRL)
	Britain (UK), Pounds (GBP)
	Brunei Darussalam, Dollars (BND)
	Cambodia, Riels (KHR)
	Canada, Dollars (CAD)
	Cayman Islands, Dollars (KYD)
	Chile, Pesos (CLP)
	China, Yuan Renminbi (CNY)
	Colombia, Pesos (COP)
	Costa Rica, Colón (CRC)
	Croatia, Kuna (HRK)
	Cuba, Pesos (CUP)
	Cyprus, Euro (EUR)
	Czech Republic, Koruny (CZK)
	Denmark, Kroner (DKK)
	Dominican Republic, Pesos (DOP)
	East Caribbean, Dollars (XCD)
	Egypt, Pounds (EGP)
	El Salvador, Colones (SVC)
	England (United Kingdom), Pounds (GBP)
	Estonia, Krooni (EEK)
	Euro (EUR)
	Falkland Islands, Pounds (FKP)
	Fiji, Dollars (FJD)
	France, Euro (EUR)
	Ghana, Cedis (GHC)
	Gibraltar, Pounds (GIP)
	Greece, Euro (EUR)
	Guatemala, Quetzales (GTQ)
	Guernsey, Pounds (GGP)
	Guyana, Dollars (GYD)
	Holland (Netherlands), Euro (EUR)
	Honduras, Lempiras (HNL)
	Hong Kong, Dollars (HKD)
	Hungary, Forint (HUF)
	Iceland, Kronur (ISK)
	India, Rupees (INR)
	Indonesia, Rupiahs (IDR)
	Iran, Rials (IRR)
	Ireland, Euro (EUR)
	Isle of Man, Pounds (IMP)
	Israel, New Shekels (ILS)
	Italy, Euro (EUR)
	Jamaica, Dollars (JMD)
	Japan, Yen (JPY)
	Jersey, Pounds (JEP)
	Kazakhstan, Tenge (KZT)
	Korea (North), Won (KPW)
	Korea (South), Won (KRW)
	Kyrgyzstan, Soms (KGS)
	Laos, Kips (LAK)
	Latvia, Lati (LVL)
	Lebanon, Pounds (LBP)
	Liberia, Dollars (LRD)
	Liechtenstein, Switzerland Francs (CHF)
	Lithuania, Litai (LTL)
	Luxembourg, Euro (EUR)
	Macedonia, Denars (MKD)
	Malaysia, Ringgits (MYR)
	Malta, Euro (EUR)
	Mauritius, Rupees (MUR)
	Mexico, Pesos (MXM)
	Mongolia, Tugriks (MNT)
	Mozambique, Meticais (MZN)
	Namibia, Dollars (NAD)
	Nepal, Rupees (NPR)
	Netherlands Antilles, Guilders /Florins (ANG)
	Netherlands, Euro (EUR)
	New Zealand, Dollars (NZD)
	Nicaragua, Cordobas (NIO)
	Nigeria, Nairas (NGN)
	North Korea, Won (KPW)
	Norway, Krone (NOK)
	Oman, Rials (OMR)
	Pakistan, Rupees (PKR)
	Panama, Balboa (PAB)
	Paraguay, Guarani (PYG)
	Peru, Nuevos Soles (PEN)
	Philippines, Pesos (PHP)
	Poland, Zlotych (PLN)
	Qatar, Rials (QAR)
	Romania, New Lei (RON)
	Russia, Rubles (RUB)
	Saint Helena, Pounds (SHP)
	Saudi Arabia, Riyals (SAR)
	Serbia, Dinars (RSD)
	Seychelles, Rupees (SCR)
	Singapore, Dollars (SGD)
	Slovenia, Euro (EUR)
	Solomon Islands, Dollars (SBD)
	Somalia, Shillings (SOS)
	South Africa, Rand (ZAR)
	South Korea, Won (KRW)
	Spain, Euro (EUR)
	Sri Lanka, Rupees (LKR)
	Sweden, Kronor (SEK)
	Switzerland, Francs (CHF)
	Suriname, Dollars (SRD)
	Syria, Pounds (SYP)
	Taiwan, New Dollars (TWD)
	Thailand, Baht (THB)
	Trinidad and Tobago, Dollars (TTD)
	Turkey, Lira (TRY)
	Turkey, Liras (TRL)
	Tuvalu, Dollars (TVD)
	Ukraine, Hryvnia (UAH)
	United Kingdom, Pounds (GBP)
	United States of America, Dollars (USD)
	Uruguay, Pesos (UYU)
	Uzbekistan, Sums (UZS)
	Vatican City, Euro (EUR)
	Venezuela, Bolivares Fuertes (VEF)
	Vietnam, Dong (VND)
	Yemen, Rials (YER)
	Zimbabwe, Zimbabwe Dollars (ZWD)
	*/

}

function total_fees($entry_fee, $entry_fee_discount, $entry_discount, $entry_discount_number, $cap_no, $special_discount_number, $bid, $filter, $comp_id) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	// ----------------------------------------------------------------------
	if (($bid == "default") && ($filter == "default")) {

		$rows_users = $db_conn->get($prefix."users", null, "id,user_name");
		$totalRows_users = $db_conn->count;

		$user_id_1 = array();
		foreach ($rows_users as $row_users) { $user_id_1[] = $row_users['id']; }
		sort($user_id_1);

		// Batch what used to be 2 queries per user (entry count + brewer
		// discount flag) into 2 queries total, run once up front - this
		// function is called on every admin page load via admin_common.db.php.
		$entry_counts_by_user_1 = array();
		$discount_by_user_1 = array();
		if (!empty($user_id_1)) {
			$db_conn->where('brewBrewerID', $user_id_1, 'in');
			$db_conn->groupBy('brewBrewerID');
			$rows_entry_counts_1 = $db_conn->get($prefix."brewing", null, "brewBrewerID, COUNT(*) as count");
			foreach ($rows_entry_counts_1 as $row_ec_1) {
				$entry_counts_by_user_1[$row_ec_1['brewBrewerID']] = $row_ec_1['count'];
			}

			$db_conn->where('uid', $user_id_1, 'in');
			$rows_discounts_1 = $db_conn->get($prefix."brewer", null, "uid, brewerDiscount");
			foreach ($rows_discounts_1 as $row_d_1) {
				$discount_by_user_1[$row_d_1['uid']] = $row_d_1['brewerDiscount'];
			}
		}

		foreach ($user_id_1 as $id_1) {
			// Pulled from the batched fetch above instead of 2 fresh queries per user.
			// array_key_exists (not isset) - brewerDiscount is often NULL in the DB, and
			// isset() treats a NULL value as "not set", which would wrongly drop users
			// with no discount flag out of the fee calculation entirely.
			$totalRows_entries = $entry_counts_by_user_1[$id_1] ?? 0;
			$row_brewer = array_key_exists($id_1, $discount_by_user_1) ? array('brewerDiscount' => $discount_by_user_1[$id_1]) : null;

			if (($totalRows_entries > 0) && ($row_brewer)) {
				if (($row_brewer['brewerDiscount'] == "Y") && ($special_discount_number != "")) {
					if ($entry_discount == "Y") {
						$a = $entry_discount_number * $special_discount_number;
						if ($entry_fee_discount > $special_discount_number) $b = ($totalRows_entries - $entry_discount_number) * $special_discount_number;
						else $b = ($totalRows_entries - $entry_discount_number) * $entry_fee_discount;
						$c = $a + $b;
						$d = $totalRows_entries * $special_discount_number;
						if ($totalRows_entries <= $entry_discount_number) $total = $d;
						if ($totalRows_entries > $entry_discount_number) $total = $c;
					} // end if ($entry_discount == "Y")
					else $total = $totalRows_entries * $special_discount_number;
				} // end if ($row_brewer['brewerDiscount'] == "Y")
				if (($row_brewer['brewerDiscount'] != "Y") || ((($row_brewer['brewerDiscount'] == "Y")) && ($special_discount_number == ""))) {
					if ($entry_discount == "Y") {
						$a = $entry_discount_number * $entry_fee;
						$b = ($totalRows_entries - $entry_discount_number) * $entry_fee_discount;
						$c = $a + $b;
						$d = $totalRows_entries * $entry_fee;
						if ($totalRows_entries <= $entry_discount_number) $total = $d;
						if ($totalRows_entries > $entry_discount_number) $total = $c;
					}
					else $total = $totalRows_entries * $entry_fee;
				} // end if ($row_brewer['brewerDiscount'] != "Y")
				if ($cap_no > 0) {
					if ($total < $cap_no) $total_calc = $total;
					if ($total >= $cap_no) $total_calc = $cap_no;
					}
				else $total_calc = $total;
			} // endif ($totalRows_entries > 0)
			else $total_calc = 0;
			$total_array[] = $total_calc;
		} // end foreach
	$total_fees = array_sum($total_array);
	return $total_fees;
	} // end if (($bid == "default") && ($filter == "default"))
	// ----------------------------------------------------------------------

	// ----------------------------------------------------------------------
	if (($bid != "default") && ($filter == "default")) {
	// Get each entrant's number of entries
	$db_conn->where('brewBrewerID', $bid);
	$db_conn->where('brewConfirmed', '1');
	$row_entries = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");
		$totalRows_entries = $row_entries['count'];

		$db_conn->where('uid', $bid);
		$row_brewer = $db_conn->getOne($prefix."brewer", "brewerDiscount");

		if ($totalRows_entries > 0) {
				if (($row_brewer['brewerDiscount'] == "Y") && ($special_discount_number != "")) {
					if ($entry_discount == "Y") {
						$a = $entry_discount_number * $special_discount_number;
						if ($entry_fee_discount > $special_discount_number) $b = ($totalRows_entries - $entry_discount_number) * $special_discount_number;
						else $b = ($totalRows_entries - $entry_discount_number) * $entry_fee_discount;
						$c = $a + $b;
						$d = $totalRows_entries * $special_discount_number;
						if ($totalRows_entries <= $entry_discount_number) $total = $d;
						if ($totalRows_entries > $entry_discount_number) $total = $c;
					} // end if ($entry_discount == "Y")
					else $total = $totalRows_entries * $special_discount_number;
					//echo $total."<br>";
				} // end if ($row_brewer['brewerDiscount'] == "Y")
				if (($row_brewer['brewerDiscount'] != "Y") || ((($row_brewer['brewerDiscount'] == "Y")) && ($special_discount_number == ""))) {
					if ($entry_discount == "Y") {
						$a = $entry_discount_number * $entry_fee;
						$b = ($totalRows_entries - $entry_discount_number) * $entry_fee_discount;
						$c = $a + $b;
						$d = $totalRows_entries * $entry_fee;
						if ($totalRows_entries <= $entry_discount_number) $total = $d;
						if ($totalRows_entries > $entry_discount_number) $total = $c;
					}
					else $total = $totalRows_entries * $entry_fee;
				} // end if ($row_brewer['brewerDiscount'] != "Y")
				if ($cap_no > 0) {
					if ($total < $cap_no) $total_calc = $total;
					if ($total >= $cap_no) $total_calc = $cap_no;
					}
				else $total_calc = $total;
			} // endif ($totalRows_entries > 0)

			else $total_calc = 0;
			//echo $total_calc."<br>";
			$total_array[] = $total_calc;
	$total_fees = array_sum($total_array);
	return $total_fees;
	} // end if (($bid != "default") && ($filter == "default"))
	// ----------------------------------------------------------------------

	// ----------------------------------------------------------------------
	if (($bid == "default") && ($filter != "default")) {

		$rows_users = $db_conn->get($prefix."users", null, "id,user_name");
		$totalRows_users = $db_conn->count;

		$user_id_3 = array();
		foreach ($rows_users as $row_users) { $user_id_3[] = $row_users['id']; }
		sort($user_id_3);

		// Batch what used to be 2 queries per user (entry count filtered by
		// style + brewer discount flag) into 2 queries total, run once up
		// front - this function is called on every admin page load via
		// admin_common.db.php.
		$entry_counts_by_user_3 = array();
		$discount_by_user_3 = array();
		if (!empty($user_id_3)) {
			$db_conn->where('brewBrewerID', $user_id_3, 'in');
			$db_conn->where('brewCategorySort', $filter);
			$db_conn->groupBy('brewBrewerID');
			$rows_entry_counts_3 = $db_conn->get($prefix."brewing", null, "brewBrewerID, COUNT(*) as count");
			foreach ($rows_entry_counts_3 as $row_ec_3) {
				$entry_counts_by_user_3[$row_ec_3['brewBrewerID']] = $row_ec_3['count'];
			}

			$db_conn->where('uid', $user_id_3, 'in');
			$rows_discounts_3 = $db_conn->get($prefix."brewer", null, "uid, brewerDiscount");
			foreach ($rows_discounts_3 as $row_d_3) {
				$discount_by_user_3[$row_d_3['uid']] = $row_d_3['brewerDiscount'];
			}
		}

		foreach ($user_id_3 as $id_3) {
			// Pulled from the batched fetch above instead of 2 fresh queries per user.
			// array_key_exists (not isset) - brewerDiscount is often NULL in the DB, and
			// isset() treats a NULL value as "not set", which would wrongly drop users
			// with no discount flag out of the fee calculation entirely.
			$totalRows_entries = $entry_counts_by_user_3[$id_3] ?? 0;
			$row_brewer = array_key_exists($id_3, $discount_by_user_3) ? array('brewerDiscount' => $discount_by_user_3[$id_3]) : null;

			if ($totalRows_entries > 0) {
				if (($row_brewer['brewerDiscount'] == "Y") && ($special_discount_number != "")) {
					if ($entry_discount == "Y") {
						$a = $entry_discount_number * $special_discount_number;
						if ($entry_fee_discount > $special_discount_number) $b = ($totalRows_entries - $entry_discount_number) * $special_discount_number;
						else $b = ($totalRows_entries - $entry_discount_number) * $entry_fee_discount;
						$c = $a + $b;
						$d = $totalRows_entries * $special_discount_number;
						if ($totalRows_entries <= $entry_discount_number) $total = $d;
						if ($totalRows_entries > $entry_discount_number) $total = $c;
					} // end if ($entry_discount == "Y")
					else $total = $totalRows_entries * $special_discount_number;
				} // end if ($row_brewer['brewerDiscount'] == "Y")
				if (($row_brewer['brewerDiscount'] != "Y") || ((($row_brewer['brewerDiscount'] == "Y")) && ($special_discount_number == ""))) {
					if ($entry_discount == "Y") {
						$a = $entry_discount_number * $entry_fee;
						$b = ($totalRows_entries - $entry_discount_number) * $entry_fee_discount;
						$c = $a + $b;
						$d = $totalRows_entries * $entry_fee;
						if ($totalRows_entries <= $entry_discount_number) $total = $d;
						if ($totalRows_entries > $entry_discount_number) $total = $c;
					}
					else $total = $totalRows_entries * $entry_fee;
				} // end if ($row_brewer['brewerDiscount'] != "Y")
				if ($cap_no > 0) {
					if ($total < $cap_no) $total_calc = $total;
					if ($total >= $cap_no) $total_calc = $cap_no;
					}
				else $total_calc = $total;
			} // endif ($totalRows_entries > 0)
			else $total_calc = 0;
			$total_array[] = $total_calc;
		} // end foreach
	$total_fees = array_sum($total_array);
	return $total_fees;

	} // end if (($bid != "default") && ($filter == "default"))

}

function total_fees_paid($entry_fee, $entry_fee_discount, $entry_discount, $entry_discount_number, $cap_no, $special_discount_number, $bid, $filter, $comp_id) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);
	// echo "<br>entry_fee:".$entry_fee."<br>entry_fee_discount:".$entry_fee_discount."<br>entry_discount:".$entry_discount."<br>entry_discount_number:".$entry_discount_number."<br>cap_no:".$cap_no."<br>special_discount_amount:".$special_discount_number."<br>bid:".$bid."<br>filter:".$filter."<br>";
	// ----------------------------------------------------------------------
	if (($bid == "default") && ($filter == "default")) {
		$rows_users = $db_conn->get($prefix."users", null, "id,user_name");
		$totalRows_users = $db_conn->count;

		$user_id_2 = array();
		foreach ($rows_users as $row_users) { $user_id_2[] = $row_users['id']; }
		sort($user_id_2);

		// Batch what used to be 3 queries per user (entry count, paid-entry
		// count, brewer discount flag) into 3 queries total, run once up
		// front - this function is called on every admin page load via
		// admin_common.db.php.
		$entry_counts_by_user_2 = array();
		$paid_counts_by_user_2 = array();
		$discount_by_user_2 = array();
		if (!empty($user_id_2)) {
			$db_conn->where('brewBrewerID', $user_id_2, 'in');
			$db_conn->groupBy('brewBrewerID');
			$rows_entry_counts_2 = $db_conn->get($prefix."brewing", null, "brewBrewerID, COUNT(*) as count");
			foreach ($rows_entry_counts_2 as $row_ec_2) {
				$entry_counts_by_user_2[$row_ec_2['brewBrewerID']] = $row_ec_2['count'];
			}

			$db_conn->where('brewBrewerID', $user_id_2, 'in');
			$db_conn->where('brewPaid', '1');
			$db_conn->groupBy('brewBrewerID');
			$rows_paid_counts_2 = $db_conn->get($prefix."brewing", null, "brewBrewerID, COUNT(*) as count");
			foreach ($rows_paid_counts_2 as $row_pc_2) {
				$paid_counts_by_user_2[$row_pc_2['brewBrewerID']] = $row_pc_2['count'];
			}

			$db_conn->where('uid', $user_id_2, 'in');
			$rows_discounts_2 = $db_conn->get($prefix."brewer", null, "uid, brewerDiscount");
			foreach ($rows_discounts_2 as $row_d_2) {
				$discount_by_user_2[$row_d_2['uid']] = $row_d_2['brewerDiscount'];
			}
		}

		// Voucher-covered entries (brewPaid=1 set by apply_voucher_to_entry,
		// not by any real payment - see lib/vouchers.lib.php) are still
		// counted above by the brewPaid='1' query, same as a real PayPal
		// payment. Admin-facing "Total Fees Paid" is meant to be actual
		// revenue collected, so this count is subtracted out below before
		// the paid count drives the fee math - not just subtracted from the
		// final dollar total, since the discount tiers themselves are
		// count-based (entry_discount_number etc.), not flat-rate.
		$voucher_counts_by_user_2 = array();
		if ((!empty($user_id_2)) && (table_exists($prefix."voucher_entry_payments"))) {
			$db_conn->where('user_id', $user_id_2, 'in');
			$db_conn->groupBy('user_id');
			$rows_voucher_counts_2 = $db_conn->get($prefix."voucher_entry_payments", null, "user_id, COUNT(*) as count");
			foreach ($rows_voucher_counts_2 as $row_vc_2) {
				$voucher_counts_by_user_2[$row_vc_2['user_id']] = $row_vc_2['count'];
			}
		}

		foreach ($user_id_2 as $id_2) {
			// Pulled from the batched fetch above instead of 3 fresh queries per user.
			// array_key_exists (not isset) - brewerDiscount is often NULL in the DB, and
			// isset() treats a NULL value as "not set", which would wrongly drop users
			// with no discount flag out of the fee calculation entirely.
			$totalRows_entries = $entry_counts_by_user_2[$id_2] ?? 0;
			$totalRows_paid = ($paid_counts_by_user_2[$id_2] ?? 0) - ($voucher_counts_by_user_2[$id_2] ?? 0);
			if ($totalRows_paid < 0) $totalRows_paid = 0;
			$totalRows_not_paid = ($totalRows_entries - $totalRows_paid);
			$row_brewer = array_key_exists($id_2, $discount_by_user_2) ? array('brewerDiscount' => $discount_by_user_2[$id_2]) : null;

			if (($totalRows_entries > 0) && ($row_brewer)) {

				if (($row_brewer['brewerDiscount'] == "Y") && ($special_discount_number != "")) {
					if ($entry_discount == "Y") {
						// Determine if the amount paid is equal or less than the discount amount
						// If so, total paid is a simple calculation
						if ($totalRows_paid <= $entry_discount_number) $total_paid = $totalRows_paid * $special_discount_number;
						// If not...
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid < $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $special_discount_number;
							// Next, determine which discounted figure is more: the "member" discount or the "volume";
							if ($special_discount_number >= $entry_fee_discount) $discount_amount = $entry_fee_discount; else $discount_amount = $special_discount_number;
							// Determine how many paid entires are eligible for a discount
							$total_paid_discount = (($totalRows_paid - $entry_discount_number) * $discount_amount);
							$total_paid = $total_paid_regular + $total_paid_discount;
						}
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid == $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $special_discount_number;
							// Next, determine which discounted figure is more: the "member" discount or the "volume";
							if ($special_discount_number >= $entry_fee_discount) $discount_amount = $entry_fee_discount; else $discount_amount = $special_discount_number;
							// Calculate amount of discounted entries
							$total_paid_discount = (($totalRows_entries - $entry_discount_number) * $discount_amount);
							$total_paid = $total_paid_regular + $total_paid_discount;
						}
					} // end if ($entry_discount == "Y")
					else {
						$total_paid = $totalRows_paid * $special_discount_number;
					}
			} // end if ($row_brewer['brewerDiscount'] == "Y")


			if (($row_brewer['brewerDiscount'] != "Y") || ((($row_brewer['brewerDiscount'] == "Y")) && ($special_discount_number == ""))) {
				if ($entry_discount == "Y") {
						// Determine if the amount paid is equal or less than the discount amount
						// If so, total paid is a simple calculation
						if ($totalRows_paid <= $entry_discount_number) $total_paid = $totalRows_paid * $entry_fee;
						// If not...
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid < $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $entry_fee;
							// Determine how many paid entires are eligible for a discount
							$total_paid_discount = (($totalRows_paid - $entry_discount_number) * $entry_fee_discount);
							$total_paid = $total_paid_regular + $total_paid_discount;
							}
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid == $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $entry_fee;
							// Calculate amount of discounted entries
							$total_paid_discount = (($totalRows_entries - $entry_discount_number) * $entry_fee_discount);
							$total_paid = $total_paid_regular + $total_paid_discount;
							}
						} // end if ($entry_discount == "Y")
					else
						$total_paid = $totalRows_paid * $entry_fee;
						//echo $total_paid;
			} // end if ($row_brewer['brewerDiscount'] != "Y")

				if (($cap_no > 0) && ($cap_no != "")) {
					if ($total_paid < $cap_no) $total_calc_paid = $total_paid;
					if ($total_paid >= $cap_no) $total_calc_paid = $cap_no;
					}
				else $total_calc_paid = $total_paid;
			} // end if ($totalRows_entries > 0)
			else $total_calc_paid = 0;
			$total_array_paid[] = $total_calc_paid;
		} // end foreach
		$total_fees_paid = array_sum($total_array_paid);
		return $total_fees_paid;
	} // end if (($bid == "default") && ($filter == "default"))
	// ----------------------------------------------------------------------

	// ----------------------------------------------------------------------
	if (($bid != "default") && ($filter == "default")) {

	// Get the entrant's number of entries
	$db_conn->where('brewBrewerID', $bid);
	$row_entries = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");
	$totalRows_entries = $row_entries['count'];

	$db_conn->where('brewBrewerID', $bid);
	$db_conn->where('brewPaid', '1');
	$row_paid = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");
	$totalRows_paid = $row_paid['count'];
	$totalRows_not_paid = ($totalRows_entries - $totalRows_paid);

	$db_conn->where('uid', $bid);
	$row_brewer = $db_conn->getOne($prefix."brewer", "brewerDiscount");

	//echo "Discount? ".$row_brewer['brewerDiscount']."<br>";
		if ($totalRows_entries > 0) {
			if (($row_brewer['brewerDiscount'] == "Y") && ($special_discount_number != "")) {
					if ($entry_discount == "Y") {
						// Determine if the amount paid is equal or less than the discount amount
						// If so, total paid is a simple calculation
						if ($totalRows_paid <= $entry_discount_number) $total_paid = $totalRows_paid * $special_discount_number;
						// If not...
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid < $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $special_discount_number;
							// Next, determine which discounted figure is more: the "member" discount or the "volume";
							if ($special_discount_number >= $entry_fee_discount) $discount_amount = $entry_fee_discount; else $discount_amount = $special_discount_number;
							// Determine how many paid entires are eligible for a discount
							$total_paid_discount = (($totalRows_paid - $entry_discount_number) * $discount_amount);
							$total_paid = $total_paid_regular + $total_paid_discount;
						}
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid == $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $special_discount_number;
							// Next, determine which discounted figure is more: the "member" discount or the "volume";
							if ($special_discount_number >= $entry_fee_discount) $discount_amount = $entry_fee_discount; else $discount_amount = $special_discount_number;
							// Calculate amount of discounted entries
							$total_paid_discount = (($totalRows_entries - $entry_discount_number) * $discount_amount);
							$total_paid = $total_paid_regular + $total_paid_discount;
						}
					} // end if ($entry_discount == "Y")
					else {
						$total_paid = $totalRows_paid * $special_discount_number;
					}
			} // end if ($row_brewer['brewerDiscount'] == "Y")

			if (($row_brewer['brewerDiscount'] != "Y") || ((($row_brewer['brewerDiscount'] == "Y")) && ($special_discount_number == ""))) {
				if ($entry_discount == "Y") {
						// Determine if the amount paid is equal or less than the discount amount
						// If so, total paid is a simple calculation
						if ($totalRows_paid <= $entry_discount_number) $total_paid = $totalRows_paid * $entry_fee;
						// If not...
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid < $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $entry_fee;
							// Determine how many paid entires are eligible for a discount
							$total_paid_discount = (($totalRows_paid - $entry_discount_number) * $entry_fee_discount);
							$total_paid = $total_paid_regular + $total_paid_discount;
							}
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid == $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $entry_fee;
							// Calculate amount of discounted entries
							$total_paid_discount = (($totalRows_entries - $entry_discount_number) * $entry_fee_discount);
							$total_paid = $total_paid_regular + $total_paid_discount;
							}
						} // end if ($entry_discount == "Y")
					else
						$total_paid = $totalRows_paid * $entry_fee;
						//echo $total_paid;
			} // end if ($row_brewer['brewerDiscount'] != "Y")

			if ($cap_no > 0) {
				if ($total_paid < $cap_no) $total_calc_paid = $total_paid;
				if ($total_paid >= $cap_no) $total_calc_paid = $cap_no;
				}
			else $total_calc_paid = $total_paid;
		} // end if ($totalRows_entries > 0)
		else $total_calc_paid = 0;
		$total_array_paid[] = $total_calc_paid;
		//echo "Total Paid: ".$total_calc_paid."<br>";
		$total_fees_paid = array_sum($total_array_paid);
		return $total_fees_paid;

	} // end if (($bid != "default") && ($filter == "default"))
	// ----------------------------------------------------------------------

	if (($bid == "default") && ($filter != "default")) {

		$rows_users = $db_conn->get($prefix."users", null, "id,user_name");
		$totalRows_users = $db_conn->count;

		$user_id_3 = array();
		foreach ($rows_users as $row_users) { $user_id_3[] = $row_users['id']; }
		sort($user_id_3);

		// Batch what used to be 3 queries per user (entry count filtered by
		// style, paid-entry count filtered by style, brewer discount flag)
		// into 3 queries total, run once up front - this function is called
		// on every admin page load via admin_common.db.php.
		$entry_counts_by_user_3 = array();
		$paid_counts_by_user_3 = array();
		$discount_by_user_3 = array();
		if (!empty($user_id_3)) {
			$db_conn->where('brewBrewerID', $user_id_3, 'in');
			$db_conn->where('brewCategorySort', $filter);
			$db_conn->groupBy('brewBrewerID');
			$rows_entry_counts_3 = $db_conn->get($prefix."brewing", null, "brewBrewerID, COUNT(*) as count");
			foreach ($rows_entry_counts_3 as $row_ec_3) {
				$entry_counts_by_user_3[$row_ec_3['brewBrewerID']] = $row_ec_3['count'];
			}

			$db_conn->where('brewBrewerID', $user_id_3, 'in');
			$db_conn->where('brewPaid', '1');
			$db_conn->where('brewCategorySort', $filter);
			$db_conn->groupBy('brewBrewerID');
			$rows_paid_counts_3 = $db_conn->get($prefix."brewing", null, "brewBrewerID, COUNT(*) as count");
			foreach ($rows_paid_counts_3 as $row_pc_3) {
				$paid_counts_by_user_3[$row_pc_3['brewBrewerID']] = $row_pc_3['count'];
			}

			$db_conn->where('uid', $user_id_3, 'in');
			$rows_discounts_3 = $db_conn->get($prefix."brewer", null, "uid, brewerDiscount");
			foreach ($rows_discounts_3 as $row_d_3) {
				$discount_by_user_3[$row_d_3['uid']] = $row_d_3['brewerDiscount'];
			}
		}

		// Same admin-side "Total Fees Paid" correction as the unfiltered
		// branch above - voucher_entry_payments has no brewCategorySort of
		// its own, so this joins to brewing to apply the same style filter.
		$voucher_counts_by_user_3 = array();
		if ((!empty($user_id_3)) && (table_exists($prefix."voucher_entry_payments"))) {
			$voucher_sql_3 = "SELECT vep.user_id AS user_id, COUNT(*) AS count
                               FROM ".$prefix."voucher_entry_payments vep
                               JOIN ".$prefix."brewing b ON b.id = vep.entry_id
                               WHERE vep.user_id IN (".implode(',', array_fill(0, count($user_id_3), '?')).") AND b.brewCategorySort = ?
                               GROUP BY vep.user_id";
			$rows_voucher_counts_3 = $db_conn->rawQuery($voucher_sql_3, array_merge($user_id_3, array($filter)));
			if ($rows_voucher_counts_3) {
				foreach ($rows_voucher_counts_3 as $row_vc_3) {
					$voucher_counts_by_user_3[$row_vc_3['user_id']] = $row_vc_3['count'];
				}
			}
		}

		foreach ($user_id_3 as $id_3) {
			// Pulled from the batched fetch above instead of 3 fresh queries per user.
			// array_key_exists (not isset) - brewerDiscount is often NULL in the DB, and
			// isset() treats a NULL value as "not set", which would wrongly drop users
			// with no discount flag out of the fee calculation entirely.
			$totalRows_entries = $entry_counts_by_user_3[$id_3] ?? 0;
			$totalRows_paid = ($paid_counts_by_user_3[$id_3] ?? 0) - ($voucher_counts_by_user_3[$id_3] ?? 0);
			if ($totalRows_paid < 0) $totalRows_paid = 0;
			$totalRows_not_paid = ($totalRows_entries - $totalRows_paid);
			$row_brewer = array_key_exists($id_3, $discount_by_user_3) ? array('brewerDiscount' => $discount_by_user_3[$id_3]) : null;

			if ($totalRows_entries > 0) {
				if (($row_brewer['brewerDiscount'] == "Y") && ($special_discount_number != "")) {
					if ($entry_discount == "Y") {
						// Determine if the amount paid is equal or less than the discount amount
						// If so, total paid is a simple calculation
						if ($totalRows_paid <= $entry_discount_number) $total_paid = $totalRows_paid * $special_discount_number;
						// If not...
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid < $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $special_discount_number;
							// Next, determine which discounted figure is more: the "member" discount or the "volume";
							if ($special_discount_number >= $entry_fee_discount) $discount_amount = $entry_fee_discount; else $discount_amount = $special_discount_number;
							// Determine how many paid entires are eligible for a discount
							$total_paid_discount = (($totalRows_paid - $entry_discount_number) * $discount_amount);
							$total_paid = $total_paid_regular + $total_paid_discount;
						}
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid == $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $special_discount_number;
							// Next, determine which discounted figure is more: the "member" discount or the "volume";
							if ($special_discount_number >= $entry_fee_discount) $discount_amount = $entry_fee_discount; else $discount_amount = $special_discount_number;
							// Calculate amount of discounted entries
							$total_paid_discount = (($totalRows_entries - $entry_discount_number) * $discount_amount);
							$total_paid = $total_paid_regular + $total_paid_discount;
						}
					} // end if ($entry_discount == "Y")
					else {
						$total_paid = $totalRows_paid * $special_discount_number;
					}
			} // end if ($row_brewer['brewerDiscount'] == "Y")

			if (($row_brewer['brewerDiscount'] != "Y") || ((($row_brewer['brewerDiscount'] == "Y")) && ($special_discount_number == ""))) {
				if ($entry_discount == "Y") {
						// Determine if the amount paid is equal or less than the discount amount
						// If so, total paid is a simple calculation
						if ($totalRows_paid <= $entry_discount_number) $total_paid = $totalRows_paid * $entry_fee;
						// If not...
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid < $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $entry_fee;
							// Determine how many paid entires are eligible for a discount
							$total_paid_discount = (($totalRows_paid - $entry_discount_number) * $entry_fee_discount);
							$total_paid = $total_paid_regular + $total_paid_discount;
							}
						if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid == $totalRows_entries)) {
							// First, calculate all at the "regular" price
							$total_paid_regular = $entry_discount_number * $entry_fee;
							// Calculate amount of discounted entries
							$total_paid_discount = (($totalRows_entries - $entry_discount_number) * $entry_fee_discount);
							$total_paid = $total_paid_regular + $total_paid_discount;
							}
						} // end if ($entry_discount == "Y")
					else
						$total_paid = $totalRows_paid * $entry_fee;
						//echo $total_paid;
			} // end if ($row_brewer['brewerDiscount'] != "Y")

			if ($cap_no > 0) {
				if ($total_paid < $cap_no) $total_calc_paid = $total_paid;
				if ($total_paid >= $cap_no) $total_calc_paid = $cap_no;
				}
			else $total_calc_paid = $total_paid;


			} // end if ($totalRows_entries > 0)
			else $total_calc_paid = 0;
			$total_array_paid[] = $total_calc_paid;
		} // end foreach
		$total_fees_paid = array_sum($total_array_paid);
		return $total_fees_paid;

	} // end if (($bid == "default") && ($filter != "default"))
	// ----------------------------------------------------------------------
}

/**
 * One brewer's tiered/discount-adjusted paid-fee total, given how many of
 * their entries are being counted as "paid" - factored out of
 * total_fees_paid()'s own inline math (kept untouched there) so
 * total_fees_paid_vouchers() below can run this exact calculation twice per
 * brewer (once counting their voucher-covered entries, once without) and
 * diff the two, instead of a flat credits-applied x entry_fee estimate that
 * could disagree with what total_fees_paid() actually subtracted.
 */
function _bcoem_fee_tier_total($totalRows_entries, $totalRows_paid, $row_brewer, $entry_fee, $entry_fee_discount, $entry_discount, $entry_discount_number, $cap_no, $special_discount_number) {

	if (($totalRows_entries > 0) && ($row_brewer)) {

		if (($row_brewer['brewerDiscount'] == "Y") && ($special_discount_number != "")) {
			if ($entry_discount == "Y") {
				if ($totalRows_paid <= $entry_discount_number) $total_paid = $totalRows_paid * $special_discount_number;
				if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid < $totalRows_entries)) {
					$total_paid_regular = $entry_discount_number * $special_discount_number;
					if ($special_discount_number >= $entry_fee_discount) $discount_amount = $entry_fee_discount; else $discount_amount = $special_discount_number;
					$total_paid_discount = (($totalRows_paid - $entry_discount_number) * $discount_amount);
					$total_paid = $total_paid_regular + $total_paid_discount;
				}
				if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid == $totalRows_entries)) {
					$total_paid_regular = $entry_discount_number * $special_discount_number;
					if ($special_discount_number >= $entry_fee_discount) $discount_amount = $entry_fee_discount; else $discount_amount = $special_discount_number;
					$total_paid_discount = (($totalRows_entries - $entry_discount_number) * $discount_amount);
					$total_paid = $total_paid_regular + $total_paid_discount;
				}
			}
			else {
				$total_paid = $totalRows_paid * $special_discount_number;
			}
		}

		if (($row_brewer['brewerDiscount'] != "Y") || ((($row_brewer['brewerDiscount'] == "Y")) && ($special_discount_number == ""))) {
			if ($entry_discount == "Y") {
				if ($totalRows_paid <= $entry_discount_number) $total_paid = $totalRows_paid * $entry_fee;
				if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid < $totalRows_entries)) {
					$total_paid_regular = $entry_discount_number * $entry_fee;
					$total_paid_discount = (($totalRows_paid - $entry_discount_number) * $entry_fee_discount);
					$total_paid = $total_paid_regular + $total_paid_discount;
				}
				if (($totalRows_paid > $entry_discount_number) && ($totalRows_paid == $totalRows_entries)) {
					$total_paid_regular = $entry_discount_number * $entry_fee;
					$total_paid_discount = (($totalRows_entries - $entry_discount_number) * $entry_fee_discount);
					$total_paid = $total_paid_regular + $total_paid_discount;
				}
			}
			else {
				$total_paid = $totalRows_paid * $entry_fee;
			}
		}

		if (($cap_no > 0) && ($cap_no != "")) {
			if ($total_paid < $cap_no) $total_calc_paid = $total_paid;
			if ($total_paid >= $cap_no) $total_calc_paid = $cap_no;
		}
		else $total_calc_paid = $total_paid;

	}
	else $total_calc_paid = 0;

	return $total_calc_paid;

}

/**
 * Admin dashboard-wide "Vouchers Redeemed" figure - how many credits have
 * been spent on entries (voucher_entry_payments rows, not just codes
 * redeemed into an account), and the dollar amount those entries would
 * have cost at each brewer's own normal/discounted rate - i.e. exactly the
 * amount total_fees_paid() subtracts out of "Total Fees Paid" for the same
 * reason (see that function's own comment on this). Global/current-
 * competition only, matching total_fees_paid()'s own bid=="default" &&
 * filter=="default" case - this is a dashboard summary figure, not a
 * per-brewer or per-style one.
 *
 * Returns array('count' => int, 'total' => float).
 */
function total_fees_paid_vouchers($entry_fee, $entry_fee_discount, $entry_discount, $entry_discount_number, $cap_no, $special_discount_number) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	if (!table_exists($prefix."voucher_entry_payments")) return array('count' => 0, 'total' => 0);

	$row_count = $db_conn->getOne($prefix."voucher_entry_payments", "COUNT(*) as count");
	$vouchers_applied_count = (int)$row_count['count'];
	if ($vouchers_applied_count == 0) return array('count' => 0, 'total' => 0);

	$rows_users = $db_conn->get($prefix."users", null, "id,user_name");
	$user_id_v = array();
	foreach ($rows_users as $row_users) { $user_id_v[] = $row_users['id']; }
	sort($user_id_v);

	$entry_counts_by_user_v = array();
	$paid_counts_by_user_v = array();
	$discount_by_user_v = array();
	$voucher_counts_by_user_v = array();

	if (!empty($user_id_v)) {

		$db_conn->where('brewBrewerID', $user_id_v, 'in');
		$db_conn->groupBy('brewBrewerID');
		$rows_entry_counts_v = $db_conn->get($prefix."brewing", null, "brewBrewerID, COUNT(*) as count");
		foreach ($rows_entry_counts_v as $row_ec_v) { $entry_counts_by_user_v[$row_ec_v['brewBrewerID']] = $row_ec_v['count']; }

		$db_conn->where('brewBrewerID', $user_id_v, 'in');
		$db_conn->where('brewPaid', '1');
		$db_conn->groupBy('brewBrewerID');
		$rows_paid_counts_v = $db_conn->get($prefix."brewing", null, "brewBrewerID, COUNT(*) as count");
		foreach ($rows_paid_counts_v as $row_pc_v) { $paid_counts_by_user_v[$row_pc_v['brewBrewerID']] = $row_pc_v['count']; }

		$db_conn->where('uid', $user_id_v, 'in');
		$rows_discounts_v = $db_conn->get($prefix."brewer", null, "uid, brewerDiscount");
		foreach ($rows_discounts_v as $row_d_v) { $discount_by_user_v[$row_d_v['uid']] = $row_d_v['brewerDiscount']; }

		$db_conn->where('user_id', $user_id_v, 'in');
		$db_conn->groupBy('user_id');
		$rows_voucher_counts_v = $db_conn->get($prefix."voucher_entry_payments", null, "user_id, COUNT(*) as count");
		foreach ($rows_voucher_counts_v as $row_vc_v) { $voucher_counts_by_user_v[$row_vc_v['user_id']] = $row_vc_v['count']; }

	}

	$total_array_vouchers = array();

	foreach ($user_id_v as $id_v) {

		$voucher_count = $voucher_counts_by_user_v[$id_v] ?? 0;
		if ($voucher_count == 0) continue; // nothing to add for this brewer

		$totalRows_entries = $entry_counts_by_user_v[$id_v] ?? 0;
		$totalRows_paid_raw = $paid_counts_by_user_v[$id_v] ?? 0;
		$totalRows_paid_real = $totalRows_paid_raw - $voucher_count;
		if ($totalRows_paid_real < 0) $totalRows_paid_real = 0;
		$row_brewer = array_key_exists($id_v, $discount_by_user_v) ? array('brewerDiscount' => $discount_by_user_v[$id_v]) : null;

		$total_calc_raw = _bcoem_fee_tier_total($totalRows_entries, $totalRows_paid_raw, $row_brewer, $entry_fee, $entry_fee_discount, $entry_discount, $entry_discount_number, $cap_no, $special_discount_number);
		$total_calc_real = _bcoem_fee_tier_total($totalRows_entries, $totalRows_paid_real, $row_brewer, $entry_fee, $entry_fee_discount, $entry_discount, $entry_discount_number, $cap_no, $special_discount_number);

		$total_array_vouchers[] = ($total_calc_raw - $total_calc_real);

	}

	return array('count' => $vouchers_applied_count, 'total' => array_sum($total_array_vouchers));

}

function total_entries_brewer($bid) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewBrewerID', $bid);
	$row_all = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");

	return $row_all['count'];
}


function total_not_paid_brewer($bid) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewBrewerID', $bid);
	$db_conn->where('brewConfirmed', '1');
	$row_all = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");
	$totalRows_all = $row_all['count'];

	$db_conn->where('brewBrewerID', $bid);
	$db_conn->where('brewPaid', '1');
	$row_paid = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");
	$totalRows_paid = $row_paid['count'];

	$total_not_paid = ($totalRows_all - $totalRows_paid);
	return $total_not_paid;
}

function total_paid_received($go,$id,$archive="") {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$archive_suffix = "";
	// $archive is restricted to alphanumeric characters before use in a table-name identifier
	// (matching the pattern used elsewhere in the codebase, e.g. includes/db/winners.db.php's $filter_clean).
	if ((isset($archive)) && (!empty($archive)) && ($archive != "default")) {
		$archive_suffix = "_".preg_replace("/[^a-zA-Z0-9]+/", "", $archive);
	}

	$query_entry_count = "SELECT COUNT(*) as 'count' FROM ".$prefix."brewing".$archive_suffix;
	$params_entry_count = array();
	if (($go == "judging_scores") || ($go == "judging_tables")) $query_entry_count .= " WHERE brewPaid='1' AND brewReceived='1'";
	if (($id > 0) && ($id !="default")) { $query_entry_count .= " WHERE brewBrewerID=? AND brewPaid='1' AND brewReceived='1'"; $params_entry_count[] = $id; }
	$row = (!empty($params_entry_count)) ? $db_conn->rawQueryOne($query_entry_count, $params_entry_count) : $db_conn->rawQueryOne($query_entry_count);
	return $row['count'];
}

function total_paid() {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewPaid', '1');
	$row = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");
	return $row['count'];
}

function total_nopay_received($go, $id, $comp_id) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$query_entry_count = "SELECT COUNT(*) as 'count' FROM ".$prefix."brewing";
	$params_entry_count = array();
	if ($go == "entries") $query_entry_count .= " WHERE brewPaid='0' AND brewReceived='1'";
	if (($id != "default") && ($id > 0)) { $query_entry_count .= " WHERE brewBrewerID=? AND brewPaid='0' AND brewReceived='1'"; $params_entry_count[] = $id; }
	$row = (!empty($params_entry_count)) ? $db_conn->rawQueryOne($query_entry_count, $params_entry_count) : $db_conn->rawQueryOne($query_entry_count);
	return $row['count'];
}

/**
 * Whether a given style set's brewStyleGroup/brewStyleNum numbering is
 * purely this application's own internal bookkeeping (not part of the
 * style set's own official guidelines - e.g. Brewers Association styles,
 * which the BA itself does not number). Screens displaying a style should
 * show just the style name for these, rather than a group-num prefix.
 *
 * Takes the style set name explicitly (rather than reading
 * $_SESSION['prefsStyleSet']) so callers viewing an archived competition
 * (whose archiveStyleSet may differ from the live session's active style
 * set) get the correct answer for what they're actually displaying.
 */
function style_set_no_numbering($style_set_name) {
	include (INCLUDES.'styles.inc.php');
	foreach ($style_sets as $style_set_data) {
		if ((!empty($style_set_data)) && ($style_set_data['style_set_name'] === $style_set_name)) {
			return !empty($style_set_data['style_set_no_numbering']);
		}
	}
	return FALSE;
}

/**
 * Builds the "cascade" WHERE condition that resolves a composite/"latest"
 * style set (e.g. BJCP2026 = Beer 2021 + Mead 2026 + Cider 2025) to its
 * underlying brewStyleVersion rows, blended with any admin-uploaded custom
 * styles. Previously duplicated verbatim in includes/db/styles.db.php
 * (twice) and inline at the top of style_convert() - factored here so
 * every caller (including ajax/style_guidelines.ajax.php) stays in sync.
 *
 * Returns [whereSqlFragment, params] - the fragment is the condition
 * ALONE (no leading "WHERE"), meant to be wrapped in its own parens by
 * the caller, e.g. "SELECT * FROM styles WHERE (".$fragment.")".
 */
function style_set_cascade_where($style_set) {

	if ($style_set == "BJCP2025") {
		return array("(brewStyleVersion='BJCP2025' AND brewStyleType='2') OR (brewStyleVersion='BJCP2021' AND brewStyleType !='2') OR brewStyleOwn='custom'", array());
	}
	elseif ($style_set == "BJCP2026") {
		return array("(brewStyleVersion='BJCP2026' AND brewStyleType='3') OR (brewStyleVersion='BJCP2025' AND brewStyleType='2') OR (brewStyleVersion='BJCP2021' AND brewStyleType NOT IN ('2','3')) OR brewStyleOwn='custom'", array());
	}
	elseif ($style_set == "AABC2025") {
		return array("(brewStyleVersion='AABC2025' AND brewStyleType='2') OR (brewStyleVersion='AABC2022' AND brewStyleType !='2') OR brewStyleOwn='custom'", array());
	}
	else {
		return array("brewStyleVersion=? OR brewStyleOwn='custom'", array($style_set));
	}

}

/**
 * Whether the Style Guidelines Lookup panel has real guideline data to
 * show for this style set - deliberately restricted to the latest
 * version per body (BJCP2026, BA2026, AABC2025, NWCiderCup), not every
 * style set BCOEM supports. A competition on an older version (BJCP2021,
 * BJCP2025, BA, AABC, AABC2022) or a custom-imported set simply doesn't
 * get the panel, rather than risk showing wrong-vintage guideline text.
 */
function style_guidelines_lookup_supported($style_set) {
	return in_array($style_set, array("BJCP2026", "BA2026", "AABC2025", "NWCiderCup"));
}

function style_convert($number,$type,$base_url="",$archive="") {

	require(CONFIG.'config.php');
	require(LANG.'language.lang.php');
	$db_conn = new MysqliDb($connection);

	$styles_db_table = $prefix."styles";
	$style_set = $_SESSION['prefsStyleSet'];

	if ($style_set == "BJCP2025") {
		$first_character = mb_substr($number, 0, 1);
		$db_conn->where('brewStyleGroup', $number);
		if ($first_character == "C") $db_conn->where('brewStyleVersion', 'BJCP2025');
		else $db_conn->where('brewStyleVersion', 'BJCP2021');
		$row_style = $db_conn->getOne($styles_db_table, "brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleOwn");
	}
	elseif ($style_set == "BJCP2026") {
		$first_character = mb_substr($number, 0, 1);
		$db_conn->where('brewStyleGroup', $number);
		if ($first_character == "M") $db_conn->where('brewStyleVersion', 'BJCP2026');
		elseif ($first_character == "C") $db_conn->where('brewStyleVersion', 'BJCP2025');
		else $db_conn->where('brewStyleVersion', 'BJCP2021');
		$row_style = $db_conn->getOne($styles_db_table, "brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleOwn");
	}
	elseif ($style_set == "AABC2025") {
		$query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleOwn FROM ".$styles_db_table." WHERE brewStyleGroup=? AND ((brewStyleVersion='AABC2025' AND brewStyleType='2') OR (brewStyleVersion='AABC2022' AND brewStyleType !='2') OR brewStyleOwn='custom')";
		$row_style = $db_conn->rawQueryOne($query_style, array($number));
	}
	else {
		$query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleOwn FROM ".$styles_db_table." WHERE brewStyleGroup=? AND (brewStyleVersion=? OR brewStyleOwn='custom')";
		$row_style = $db_conn->rawQueryOne($query_style, array($number, $style_set));
	}

	if ((isset($archive)) && (!empty($archive)) && ($archive != "default")) {
		$db_conn->where('archiveSuffix', $archive);
		$row_archive_db = $db_conn->getOne($prefix."archive", "archiveStyleSet");
		if ($row_archive_db) $style_set = $row_archive_db['archiveStyleSet'];
	}

	$style_convert = "";

	switch ($type) {

		case "1":

		include (INCLUDES.'styles.inc.php');

		$custom = FALSE;
		$start_custom = ($_SESSION['style_set_category_end'] + 1);

		if ($row_style) {

			if ($row_style['brewStyleOwn'] == "custom") $custom = TRUE;

			// if numeric make two-digit by adding leading zero just in case
			if (is_numeric($number)) $number = sprintf('%02d', $number); 

			if ($custom) $style_convert = $row_style['brewStyle']." (Custom Style)";
			
			else {
				foreach ($style_sets as $style_set_data) {
					if (!empty($style_set_data)) {
						if ($style_set_data['style_set_name'] === $style_set) {
							$style_set_cat = $style_set_data['style_set_categories'];
							if (!empty($style_set_cat)) $style_convert = $style_set_cat[$number];
						}
					}
				}
			}

		}

		break;

		/*
		// Apparently unused. 2.6.2.
		case "2":

		if ($style_set == "BJCP2015") {
			switch ($number) {
				case "01": $style_convert = "1A,1B,1C,1D"; break;
				case "02": $style_convert = "2A,2B,2C"; break;
				case "03": $style_convert = "3A,3B,3C,3D"; break;
				case "04": $style_convert = "4A,4B,4C"; break;
				case "05": $style_convert = "5A,5B,5C,5D"; break;
				case "06": $style_convert = "6A,6B,6C"; break;
				case "07": $style_convert = "7A,7B,7C"; break;
				case "08": $style_convert = "8A,8B"; break;
				case "09": $style_convert = "9A,9B,9C"; break;
				case "10": $style_convert = "10A,10B,10C"; break;
				case "11": $style_convert = "11A,11B,11C"; break;
				case "12": $style_convert = "12A,12B,12C"; break;
				case "13": $style_convert = "13A,13B,13C"; break;
				case "14": $style_convert = "14A,14B"; break;
				case "15": $style_convert = "15A,15B,15C"; break;
				case "16": $style_convert = "16A,16B,16C,16D"; break;
				case "17": $style_convert = "17A,17B,17C,17D"; break;
				case "18": $style_convert = "18A,18B"; break;
				case "19": $style_convert = "19A,19B,19C,"; break;
				case "20": $style_convert = "20A,20B,20C"; break;
				case "21": $style_convert = "21A,21B"; break;
				case "22": $style_convert = "22A,22B"; break;
				case "23": $style_convert = "23A,23B,23C,23D,23E,23F"; break;
				case "24": $style_convert = "24A,24B,24C"; break;
				case "25": $style_convert = "25A,25B,25C"; break;
				case "26": $style_convert = "25A,25B,26C,26D"; break;
				case "27": $style_convert = "27A"; break;
				case "28": $style_convert = "28A,28B,28C"; break;
				case "29": $style_convert = "29A,29B,29C"; break;
				case "30": $style_convert = "30A,30B,30C"; break;
				case "31": $style_convert = "31A,31B"; break;
				case "32": $style_convert = "32A,32B"; break;
				case "33": $style_convert = "33A,33B"; break;
				case "34": $style_convert = "34A,34B,34C"; break;
				case "35": $style_convert = "35A,35B,35C"; break;
				case "36": $style_convert = "36A,36B,36C,36D,36E,36F"; break;
				case "37": $style_convert = "37A,37B"; break;
				case "38": $style_convert = "38A,38B,38C"; break;
				case "39": $style_convert = "39A,39B,39C,39D,39E"; break;
				case "40": $style_convert = "40A,40B,40C,40D,40E,40F"; break;
				case "PR": $style_convert = "X1,X2,X3,X4,X5"; break;
				default: $style_convert = "Custom Style"; break;
			}
		}

		if ($style_set == "BJCP2021") {
			switch ($number) {
				case "01": $style_convert = "1A,1B,1C,1D"; break;
				case "02": $style_convert = "2A,2B,2C"; break;
				case "03": $style_convert = "3A,3B,3C,3D"; break;
				case "04": $style_convert = "4A,4B,4C"; break;
				case "05": $style_convert = "5A,5B,5C,5D"; break;
				case "06": $style_convert = "6A,6B,6C"; break;
				case "07": $style_convert = "7A,7B"; break;
				case "08": $style_convert = "8A,8B"; break;
				case "09": $style_convert = "9A,9B,9C"; break;
				case "10": $style_convert = "10A,10B,10C"; break;
				case "11": $style_convert = "11A,11B,11C"; break;
				case "12": $style_convert = "12A,12B,12C"; break;
				case "13": $style_convert = "13A,13B,13C"; break;
				case "14": $style_convert = "14A,14B"; break;
				case "15": $style_convert = "15A,15B,15C"; break;
				case "16": $style_convert = "16A,16B,16C,16D"; break;
				case "17": $style_convert = "17A,17B,17C,17D"; break;
				case "18": $style_convert = "18A,18B"; break;
				case "19": $style_convert = "19A,19B,19C,"; break;
				case "20": $style_convert = "20A,20B,20C"; break;
				case "21": $style_convert = "21A,21B,21B1,21B2,21B3,21B4,21B5,21B6,21B7,21B8,21B9"; break;
				case "22": $style_convert = "22A,22B"; break;
				case "23": $style_convert = "23A,23B,23C,23D,23E,23F,23G"; break;
				case "24": $style_convert = "24A,24B,24C"; break;
				case "25": $style_convert = "25A,25B,25C"; break;
				case "26": $style_convert = "25A,25B,26C,26D"; break;
				case "27": $style_convert = "27A,27A1,27A2,27A3,27A4,27A5,27A6,27A7"; break;
				case "28": $style_convert = "28A,28B,28C"; break;
				case "29": $style_convert = "29A,29B,29C,29D"; break;
				case "30": $style_convert = "30A,30B,30C,30D"; break;
				case "31": $style_convert = "31A,31B"; break;
				case "32": $style_convert = "32A,32B"; break;
				case "33": $style_convert = "33A,33B"; break;
				case "34": $style_convert = "34A,34B,34C"; break;
				case "35": $style_convert = "35A,35B,35C"; break;
				case "36": $style_convert = "36A,36B,36C,36D,36E,36F"; break;
				case "37": $style_convert = "37A,37B"; break;
				case "38": $style_convert = "38A,38B,38C"; break;
				case "39": $style_convert = "39A,39B,39C,39D,39E"; break;
				case "40": $style_convert = "40A,40B,40C,40D,40E,40F"; break;
				case "LS": $style_convert = "X1,X2,X3,X4,X5"; break;
				default: $style_convert = "Custom Style"; break;
			}
		}

		break;

		// Apparently unused. 2.6.2.
		case "3":
		$n = preg_replace('/[^0-9]+/', '', $number);

		if (($style_set == "BJCP2015") || ($style_set == "BJCP2021")) {
			if ($n >= 29) $style_convert = TRUE;
			else {
				switch ($number) {
					case "21B": $style_convert = TRUE; break;
					case "23F": $style_convert = TRUE; break;
					case "27A": $style_convert = TRUE; break;
					case "28A": $style_convert = TRUE; break;
					case "28B": $style_convert = TRUE; break;
					case "28C": $style_convert = TRUE; break;
					case "29A": $style_convert = TRUE; break;
					case "29B": $style_convert = TRUE; break;
					case "29C": $style_convert = TRUE; break;
					case "29D": $style_convert = TRUE; break;
					case "30A": $style_convert = TRUE; break;
					case "30B": $style_convert = TRUE; break;
					case "30C": $style_convert = TRUE; break;
					case "30D": $style_convert = TRUE; break;
					case "31A": $style_convert = TRUE; break;
					case "31B": $style_convert = TRUE; break;
					case "32B": $style_convert = TRUE; break;
					case "33A": $style_convert = TRUE; break;
					case "33B": $style_convert = TRUE; break;
					case "34A": $style_convert = TRUE; break;
					case "34B": $style_convert = TRUE; break;
					case "34C": $style_convert = TRUE; break;
					case "36D": $style_convert = TRUE; break;
					case "36E": $style_convert = TRUE; break;
					case "37A": $style_convert = TRUE; break;
					case "37B": $style_convert = TRUE; break;
					case "38B": $style_convert = TRUE; break;
					case "38C": $style_convert = TRUE; break;
					case "40B": $style_convert = TRUE; break;
					case "40E": $style_convert = TRUE; break;
					case "40F": $style_convert = TRUE; break;
					default: $style_convert = FALSE; break;
				}
			}
		}

		break;

		*/

		// Used only on My Account page for judges.
		case "4":
		$replacement1 = array('Entry Instructions:','Commercial Examples:','must specify','may specify','MUST specify','MAY specify','must provide','must be specified','must declare','must either','must supply','may provide','MUST state');
		$replacement2 = array('<strong>Entry Instructions:</strong>','<strong>Commercial Examples:</strong>','<strong><u>MUST</u></strong> specify','<strong><u>MAY</u></strong> specify','<strong><u>MUST</u></strong> specify','<strong><u>MAY</u></strong> specify','<u>MUST</u> provide','<strong><u>MUST</u></strong> be specified','<strong><u>MUST</u></strong> declare','<strong><u>MUST</u></strong> either','<strong><u>MUST</u></strong> supply','<strong><u>MAY</u></strong> provide','<strong><u>MUST</u></strong> state');

		if ($style_set == "BA") $styleSet = "Brewers Association";
		else $styleSet = str_replace("2"," 2",$style_set);

		require(CONFIG.'config.php');

		$a = explode(",",$number);

		foreach ($a as $value) {

			$db_conn->where('id', $value);
			$row_style = $db_conn->getOne($styles_db_table);
			$trimmed = ltrim($row_style['brewStyleGroup'],"0");

			if ($row_style['brewStyleOwn'] == "custom") $styleSet = "Custom"; 
			else $styleSet = $_SESSION['style_set_short_name'];

			$info = str_replace($replacement1,$replacement2,"<p>".$row_style['brewStyleInfo']."</p>");

			if (!empty($row_style['brewStyleComEx'])) $info .= str_replace($replacement1,$replacement2,"<p>Commercial Examples: ".$row_style['brewStyleComEx']."</p>");
			if (!empty($row_style['brewStyleEntry'])) $info .= str_replace($replacement1,$replacement2,"<p>Entry Instructions: ".$row_style['brewStyleEntry']."</p>");

			if (empty($row_style['brewStyleOG'])) $styleOG = "Varies";
			else $styleOG = number_format((float)$row_style['brewStyleOG'], 3, '.', '')." &ndash; ".number_format((float)$row_style['brewStyleOGMax'], 3, '.', '');

			if (empty($row_style['brewStyleFG'])) $styleFG = "Varies";
			else $styleFG = number_format((float)$row_style['brewStyleFG'], 3, '.', '')." &ndash; ".number_format((float)$row_style['brewStyleFGMax'], 3, '.', '');

			if (empty($row_style['brewStyleABV'])) $styleABV = "Varies";
			else $styleABV = $row_style['brewStyleABV']." &ndash; ".$row_style['brewStyleABVMax'];

			if (empty($row_style['brewStyleIBU']))  $styleIBU = "Varies";
			elseif ($row_style['brewStyleIBU'] == "N/A") $styleIBU =  "N/A";
			elseif (!empty($row_style['brewStyleIBU'])) $styleIBU = ltrim($row_style['brewStyleIBU'], "0")." &ndash; ".ltrim($row_style['brewStyleIBUMax'], "0")." IBU";
			else $styleIBU = "&nbsp;";

			if (empty($row_style['brewStyleSRM'])) $styleColor = "Varies";
			elseif ($row_style['brewStyleSRM'] == "N/A") $styleColor = "N/A";
			elseif (!empty($row_style['brewStyleSRM'])) {
				$SRMmin = ltrim ($row_style['brewStyleSRM'], "0");
				$SRMmax = ltrim ($row_style['brewStyleSRMMax'], "0");
				if ($SRMmin >= "15") $color1 = "#ffffff"; else $color1 = "#000000";
				if ($SRMmax >= "15") $color2 = "#ffffff"; else $color2 = "#000000";

				$styleColor = "<span class=\"badge\" style=\"background-color: ".srm_color($SRMmin,"srm")."; color: ".$color1."\">&nbsp;".$SRMmin."&nbsp;</span>";
				$styleColor .= " &ndash; ";
				$styleColor .= "<span class=\"badge\" style=\"background-color: ".srm_color($SRMmax,"srm")."; color: ".$color2."\">&nbsp;".$SRMmax."&nbsp;</span> SRM";
			}
			else $styleColor = "&nbsp;";

			$info .= "
			<table class=\"table table-bordered table-striped\">
			<tr>
				<th class=\"dataLabel data bdr1B\">OG</th>
				<th class=\"dataLabel data bdr1B\">FG</th>
				<th class=\"dataLabel data bdr1B\">ABV</th>
				<th class=\"dataLabel data bdr1B\">".$label_bitterness."</th>
				<th class=\"dataLabel data bdr1B\">".$label_color."</th>
			</tr>
			<tr>
				<td nowrap>".$styleOG."</td>
				<td nowrap>".$styleFG."</td>
				<td nowrap>".$styleABV."</td>
				<td nowrap>".$styleIBU."</td>
				<td>".$styleColor."</td>
			</tr>
			</table>";

			// brewStyle is purify()-only (no sterilize()) - safe as text content ($modal_title
			// below, and the link text in each $style_convert_1 entry) but needs h() in the
			// title="..." attributes, or a literal " breaks the tag.
			if ($archive == "v3-public") {
				if (style_set_no_numbering($style_set)) {
					$style_convert_1[] = "\n<span title=\"".$label_info.": ".h($row_style['brewStyle'])."\" data-bs-toggle=\"tooltip\" data-bs-placement=\"top\"><a class=\"hide-loader\" data-bs-target=\"#s-".$value."\" data-bs-toggle=\"modal\" href=\"#\" >".$row_style['brewStyle']."</a></span>";
					$modal_title = $styleSet.": ".$row_style['brewStyle'];
				}
				else {
					$style_convert_1[] = "\n<span title=\"".h($row_style['brewStyle'])."\" data-bs-toggle=\"tooltip\" data-bs-placement=\"top\"><a class=\"hide-loader\" data-bs-target=\"#s-".$value."\" data-bs-toggle=\"modal\" href=\"#\" >".$trimmed.$row_style['brewStyleNum']."</a></span>";
					$modal_title = $styleSet." ".$trimmed.$row_style['brewStyleNum'].": ".$row_style['brewStyle'];
				}
				$style_modal[] = "
				<!-- Modal -->
				<div class=\"modal fade\" id=\"s-".$value."\" tabindex=\"-1\" role=\"dialog\" aria-labelledby=\"".$value."Label\">
				  <div class=\"modal-dialog modal-lg\">
					<div class=\"modal-content\">
					  <div class=\"modal-header\">
						<h4 class=\"modal-title\" id=\"".$value."Label\">".$modal_title."</h4>
						<button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"modal\" aria-label=\"".$label_close."\"></button>
					  </div>
					  <div class=\"modal-body\">".$info."</div>
					  <div class=\"modal-footer\">
						<button type=\"button\" class=\"btn btn-danger\" data-bs-dismiss=\"modal\">".$label_close."</button>
					  </div>
					</div>
				  </div>
				</div>";
			}

			else {
				// brewStyle is purify()-only (no sterilize()) - needs h() in this title= attribute.
				$style_convert_1[] = "<a href=\"#\" data-target=\"#s-".$value."\" data-toggle=\"modal\" data-tooltip=\"true\" title=\"".h($row_style['brewStyle'])."\">".$value."</a>";
				$style_modal[] = "
				<!-- Modal -->
				<div class=\"modal fade\" id=\"s-".$value."\" tabindex=\"-1\" role=\"dialog\" aria-labelledby=\"".$value."Label\">
				  <div class=\"modal-dialog modal-lg\" role=\"document\">
					<div class=\"modal-content\">
					  <div class=\"modal-header\">
						<button type=\"button\" class=\"close\" data-dismiss=\"modal\" aria-label=\"".$label_close."\"><span aria-hidden=\"true\">&times;</span></button>
						<h4 class=\"modal-title\" id=\"".$trimmed.$row_style['brewStyleNum']."Label\">".$styleSet." ".$trimmed.$row_style['brewStyleNum'].": ".$row_style['brewStyle']."</h4>
					  </div>
					  <div class=\"modal-body\">".$info."</div>
					  <div class=\"modal-footer\">
						<button type=\"button\" class=\"btn btn-danger\" data-dismiss=\"modal\">".$label_close."</button>
					  </div>
					</div>
				  </div>
				</div>";
			}

		} // end foreach

		$style_convert = rtrim(implode(", ",$style_convert_1),", ")."|".implode("^",$style_modal);
		break;

		/*
		// Apparently unused. 2.6.2.
		case "5":
		$n = preg_replace('/[^0-9]+/', '', $number);
		if ((($style_set == "BJCP2015") || (($style_set == "BJCP2021"))) && ($n >= 35)) $style_convert = TRUE;
		break;
		*/

		// Used primarily in export.output.php.
		case "6":
		$a = explode(",",$number);
		require(CONFIG.'config.php');

		$style_convert = "";
		$style_convert1 = array();

		foreach ($a as $value) {

			$db_conn->where('id', $value);
			$row_style = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum,brewStyle");
			if ($row_style) $style_convert1[] = ltrim($row_style['brewStyleGroup'],"0").$row_style['brewStyleNum'];

		}
		
		if (!empty($style_convert1)) $style_convert = rtrim(implode(", ",$style_convert1),", ");
		break;

		// Used primarily in entry_info.sec.php.
		case "7":
		
		$a = explode(",",$number);
		$style_convert = "";
		$style_convert .= "<ul class='list-inline'>";
		
		foreach ($a as $value) {

			$db_conn->where('id', $value);
			$row_style = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum,brewStyle,brewStyleOwn");

			if ($row_style) {

				if ($row_style['brewStyle'] == "Soured Fruit Beer") $style_name = "Wild Specialty Beer";
				else $style_name = $row_style['brewStyle'];

				if ($row_style['brewStyleOwn'] == "custom") $style_convert .= "<li class='list-inline-item me-3'><strong>".$label_custom_style.":</strong> ".$row_style['brewStyle']."</li>";

				else {
					// 'bcoe' and 'imported' both render with real group/num identifiers
					if (style_set_no_numbering($style_set)) $style_convert .= "<li class='list-inline-item me-3'>".$style_name."</li>";
					elseif ($style_set == "AABC") $style_convert .= "<li class='list-inline-item me-3'><strong>".ltrim($row_style['brewStyleGroup'],"0").".".ltrim($row_style['brewStyleNum'],"0").":</strong> ".$style_name."</li>";
					else $style_convert .= "<li class='list-inline-item me-3'><strong>".ltrim($row_style['brewStyleGroup'],"0").$row_style['brewStyleNum'].":</strong> ".$style_name."</li>";
				}

			}
				
		}

		$style_convert .= "</ul>";

		break;

		// Get Style Name
		// Primarily used in judging_flights.admin.php.
		case "8":

		$style_convert = "";
		$style_name = "";

		$db_conn->where('id', $number);
		$row_style = $db_conn->getOne($styles_db_table, "brewStyle,brewStyleNum,brewStyleGroup");

		if ($row_style) {
			if ($row_style['brewStyle'] == "Soured Fruit Beer") $style_name = "Wild Specialty Beer";
			else $style_name = $row_style['brewStyle'];
			$style_convert = $row_style['brewStyleGroup'].",".$row_style['brewStyleNum'].",".$style_name;
		}

		break;

		// Primarily used in pullsheets.output.php.
		case "9":
		$style_convert = "";
		$style_name = "";
		$number = explode("^",$number);
		
		if ($number[2] == "BJCP2025") {
			$first_character = mb_substr($number[0], 0, 1);
			if ($first_character == "C") $query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleStrength,brewStyleCarb,brewStyleSweet FROM ".$styles_db_table." WHERE brewStyleGroup=? AND brewStyleNum=? AND (brewStyleVersion='BJCP2025' OR brewStyleOwn='custom')";
			else $query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleStrength,brewStyleCarb,brewStyleSweet FROM ".$styles_db_table." WHERE brewStyleGroup=? AND brewStyleNum=? AND (brewStyleVersion='BJCP2021' OR brewStyleOwn='custom')";
			$row_style = $db_conn->rawQueryOne($query_style, array($number[0], $number[1]));
		}
		elseif ($number[2] == "BJCP2026") {
			$first_character = mb_substr($number[0], 0, 1);
			if ($first_character == "M") $query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleStrength,brewStyleCarb,brewStyleSweet FROM ".$styles_db_table." WHERE brewStyleGroup=? AND brewStyleNum=? AND (brewStyleVersion='BJCP2026' OR brewStyleOwn='custom')";
			elseif ($first_character == "C") $query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleStrength,brewStyleCarb,brewStyleSweet FROM ".$styles_db_table." WHERE brewStyleGroup=? AND brewStyleNum=? AND (brewStyleVersion='BJCP2025' OR brewStyleOwn='custom')";
			else $query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleStrength,brewStyleCarb,brewStyleSweet FROM ".$styles_db_table." WHERE brewStyleGroup=? AND brewStyleNum=? AND (brewStyleVersion='BJCP2021' OR brewStyleOwn='custom')";
			$row_style = $db_conn->rawQueryOne($query_style, array($number[0], $number[1]));
		}
		elseif ($number[2] == "AABC2025") {
			$query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleStrength,brewStyleCarb,brewStyleSweet FROM ".$styles_db_table." WHERE brewStyleGroup=? AND brewStyleNum=? AND ((brewStyleVersion='AABC2025' AND brewStyleType='2') OR (brewStyleVersion='AABC2022' AND brewStyleType !='2') OR brewStyleOwn='custom')";
			$row_style = $db_conn->rawQueryOne($query_style, array($number[0], $number[1]));
		}
		else {
			$query_style = "SELECT brewStyleNum,brewStyleGroup,brewStyle,brewStyleVersion,brewStyleReqSpec,brewStyleStrength,brewStyleCarb,brewStyleSweet FROM ".$styles_db_table." WHERE brewStyleGroup=? AND brewStyleNum=? AND (brewStyleVersion=? OR brewStyleOwn='custom')";
			$row_style = $db_conn->rawQueryOne($query_style, array($number[0], $number[1], $number[2]));
		}

		// Exception for BJCP2021 2A
		if (($number[0] == "02") && ($number[1] == "A") && ($number[2] == "BJCP2021")) $row_style['brewStyleReqSpec'] = 1;

		if ($row_style) {

			if ($row_style['brewStyle'] == "Soured Fruit Beer") $style_name = "Wild Specialty Beer";
			else $style_name = $row_style['brewStyle'];

			$style_convert = $row_style['brewStyleGroup']."^".$row_style['brewStyleNum']."^".$style_name."^".$row_style['brewStyleVersion']."^".$row_style['brewStyleReqSpec']."^".$row_style['brewStyleStrength']."^".$row_style['brewStyleCarb']."^".$row_style['brewStyleSweet'];

		}
		
		break;
	}
	return $style_convert;
}

/**
 * Builds the full render payload for one style's official guideline text,
 * for the Style Guidelines Lookup panel. Returns a clean associative array
 * (not style_convert()'s packed pipe/caret string - that convention is
 * kept only for its own existing caller, the My Account page, which calls
 * through to this function per id instead of duplicating this logic).
 *
 * Two data shapes, depending on whether brewStyleGuidelineSections has
 * been backfilled for this row:
 * - Populated (BJCP2026's Beer/Mead/Cider rows, NWCiderCup's rows): the
 *   full multi-section official text, rendered in the order each body's
 *   own published guideline uses.
 * - NULL (BA2026, and any AABC2025 row): falls back to the existing
 *   brewStyleInfo/ComEx/Entry columns - BA2026's own published format is
 *   one dense paragraph with no separate sections, so there's nothing
 *   else to show; AABC2025 first tries resolving through the bracketed
 *   BJCP cross-reference already present in its own brewStyle name (e.g.
 *   "American Light Lager [BJCP 1A]") before falling back the same way.
 *
 * Returns null if $id doesn't exist.
 */
/**
 * Resolves a style's "view official guideline" link. brewStyleLink alone
 * (still NULL for most BJCP2021/2025 and all AABC2025/NWCiderCup rows)
 * isn't the full picture - eval_scoresheet.pub.php/eval_scoresheet.eval.php
 * already construct real bjcp.org links for BJCP styles even without that
 * column populated, including hand-mapped exceptions for the "17A1"/"21Bx"/
 * "27Ax"/"LSXx" organizational sub-splits that have no guideline SECTION
 * data of their own (see backfill_guideline_sections.php's report) but do
 * have a real BJCP page. Ported here as its own function rather than
 * refactoring that existing, already-correct inline code, to keep this
 * addition from risking any regression on either scoresheet page.
 */
function resolve_style_official_link($row_style, $style_set) {

	if (!empty($row_style['brewStyleLink'])) return $row_style['brewStyleLink'];

	$bjcp2021_exceptions = array(
		"17A1" => "https://bjcp.org/beer-styles/17a-british-strong-ale-burton-ale/",
		"21B1" => "https://bjcp.org/style/2021/21/21B/specialty-ipa-belgian-ipa/",
		"21B2" => "https://bjcp.org/style/2021/21/21B/specialty-ipa-black-ipa/",
		"21B3" => "https://bjcp.org/style/2021/21/21B/specialty-ipa-brown-ipa/",
		"21B4" => "https://bjcp.org/style/2021/21/21B/specialty-ipa-red-ipa/",
		"21B5" => "https://bjcp.org/style/2021/21/21B/specialty-ipa-rye-ipa/",
		"21B6" => "https://bjcp.org/style/2021/21/21B/specialty-ipa-white-ipa/",
		"27A1" => "https://bjcp.org/style/2021/27/27A/historical-beer-kellerbier/",
		"27A2" => "https://bjcp.org/style/2021/27/27A/historical-beer-kentucky-common/",
		"27A3" => "https://bjcp.org/style/2021/27/27A/historical-beer-lichtenhainer/",
		"27A4" => "https://bjcp.org/style/2021/27/27A/historical-beer-london-brown-ale/",
		"27A5" => "https://bjcp.org/style/2021/27/27A/historical-beer-piwo-grodziskie/",
		"27A6" => "https://bjcp.org/style/2021/27/27A/historical-beer-pre-prohibition-lager/",
		"27A7" => "https://bjcp.org/style/2021/27/27A/historical-beer-pre-prohibition-porter/",
		"27A8" => "https://bjcp.org/style/2021/27/27A/historical-beer-roggenbier/",
		"27A9" => "https://bjcp.org/style/2021/27/27A/historical-beer-sahti/",
		"LSX1" => "https://bjcp.org/beer-styles/x1-dorada-pampeana/",
		"LSX2" => "https://bjcp.org/beer-styles/x2-ipa-argenta/",
		"LSX3" => "https://bjcp.org/beer-styles/x3-italian-grape-ale/",
		"LSX4" => "https://bjcp.org/beer-styles/x4-catharina-sour/",
		"LSX5" => "https://bjcp.org/beer-styles/x5-new-zealand-pilsner/"
	);

	$style_concat = ltrim($row_style['brewStyleGroup'], "0").strtoupper($row_style['brewStyleNum']);
	$style_link = "";

	if (($style_set == "BJCP2021") || ($style_set == "BJCP2025") || ($style_set == "BJCP2026")) {

		$first_character = mb_substr($row_style['brewStyleGroup'], 0, 1);

		if (array_key_exists($style_concat, $bjcp2021_exceptions)) $style_link = $bjcp2021_exceptions[$style_concat];
		elseif (is_numeric(ltrim($row_style['brewStyleGroup'], "0"))) $style_link = "https://bjcp.org/style/2021/".ltrim($row_style['brewStyleGroup'], "0")."/".$style_concat."/";
		elseif ((($style_set == "BJCP2025") || ($style_set == "BJCP2026")) && ($first_character == "C")) $style_link = "https://bjcp.org/style/2025/".ltrim($row_style['brewStyleGroup'], "0")."/".$style_concat."/";
		else $style_link = "https://bjcp.org/style/2015/".ltrim($row_style['brewStyleGroup'], "0")."/".$style_concat."/";

	}

	if (!empty($style_link)) return $style_link;

	if (($style_set == "BJCP2021") || ($style_set == "BJCP2025") || ($style_set == "BJCP2026")) return "https://www.bjcp.org/bjcp-style-guidelines";
	if (($style_set == "AABC") || ($style_set == "AABC2022") || ($style_set == "AABC2025")) return "https://aabc.asn.au/docs/AABC2025StyleGuidelines.pdf";
	if (style_set_no_numbering($style_set)) return "https://www.brewersassociation.org/edu/brewers-association-beer-style-guidelines/";

	return null;

}

function get_style_guideline_info($id, $active_style_set = null) {

	// Capture the parameter before the requires below - language.lang.php
	// (pulled in transitively from url_variables.inc.php-style route
	// defaults) sets $id = "default" as a side effect, and require()
	// inside a function shares that function's local scope, so it would
	// otherwise silently clobber the parameter itself.
	$style_id = $id;

	require(CONFIG.'config.php');
	require(LANG.'language.lang.php');
	$db_conn = new MysqliDb($connection);

	$styles_db_table = $prefix."styles";

	$db_conn->where('id', $style_id);
	$row_style = $db_conn->getOne($styles_db_table);

	if (!$row_style) return null;

	$no_numbering = style_set_no_numbering($row_style['brewStyleVersion']);
	// Same formatting the entry info box already uses (e.g. eval_scoresheet.pub.php's
	// own $style_num) - group/num glued together with no separator read as "1407"
	// instead of "14.07" for a style set like AABC2025 that defines one.
	$code = $no_numbering ? "" : style_number_const($row_style['brewStyleGroup'], $row_style['brewStyleNum'], isset($_SESSION['style_set_display_separator']) ? $_SESSION['style_set_display_separator'] : "", 0);

	$result = array(
		"id" => (int)$row_style['id'],
		"code" => $code,
		"name" => $row_style['brewStyle'],
		"category" => $row_style['brewStyleCategory'],
		"no_numbering" => $no_numbering,
		// Shown in the panel as "<category> • <style_set>". For every style set
		// except BJCP, show the competition's own configured set (e.g. an AABC2025
		// competition's non-cider entry still lives under the legacy AABC2022-tagged
		// row, but the judge chose "AABC2025" and shouldn't see that internal cascade
		// seam). BJCP is the deliberate exception: Beer/Cider/Mead each keep their own
		// true edition tag (BJCP2021/BJCP2025/BJCP2026) - confirmed useful attribution
		// per the user, not an implementation detail to hide.
		"style_set" => ((!empty($active_style_set)) && (strpos($row_style['brewStyleVersion'], "BJCP") !== 0)) ? $active_style_set : $row_style['brewStyleVersion'],
		"official_link" => resolve_style_official_link($row_style, $row_style['brewStyleVersion']),
		"vital_stats" => style_guideline_vital_stats($row_style),
		"sections" => array(), // ordered list of {label, text}
		"source" => "native"
	);

	$sections_json = $row_style['brewStyleGuidelineSections'];
	$sections_row = $row_style;

	// AABC cross-reference: its own guideline text is just BJCP's, repackaged
	// into AABC's categories - every row already carries the BJCP code in
	// brackets in its own brewStyle name (confirmed for every AABC2022/AABC2025
	// row checked during scoping, not just the 2025-tagged cider rows - a
	// non-cider AABC2025-competition entry resolves to its still-AABC2022-tagged
	// row via the cascade, and needs this same enrichment), so no hand-built
	// crosswalk table is needed, just a regex pull of that existing text.
	if ((empty($sections_json)) && (in_array($row_style['brewStyleVersion'], array("AABC2025", "AABC2022"))) && (preg_match('/\[BJCP\s+([A-Za-z0-9]+)\]/', $row_style['brewStyle'], $bjcp_match))) {

		$bjcp_code = $bjcp_match[1];
		if (preg_match('/^(M\d|C\d|\d{1,2})([A-Z]\d*)$/', $bjcp_code, $code_match)) {

			$bjcp_group = is_numeric($code_match[1]) ? sprintf('%02d', (int)$code_match[1]) : $code_match[1];
			$bjcp_num = $code_match[2];
			// Category-only references (e.g. "[BJCP 27]", no letter) have no
			// single matching sub-style - nothing to cross-reference against.
			if ($bjcp_num !== "") {
				foreach (array("BJCP2026", "BJCP2025", "BJCP2021") as $bjcp_version) {
					$db_conn->where('brewStyleVersion', $bjcp_version);
					$db_conn->where('brewStyleGroup', $bjcp_group);
					$db_conn->where('brewStyleNum', $bjcp_num);
					$row_bjcp = $db_conn->getOne($styles_db_table);
					if ((!empty($row_bjcp)) && (!empty($row_bjcp['brewStyleGuidelineSections']))) {
						$sections_json = $row_bjcp['brewStyleGuidelineSections'];
						$sections_row = $row_bjcp;
						$result['source'] = "bjcp_crossref";
						$result['vital_stats'] = style_guideline_vital_stats($row_bjcp);
						$result['official_link'] = resolve_style_official_link($row_bjcp, $bjcp_version);
						break;
					}
				}
			}
			// Unresolved (provisional/category-only code, or the matched BJCP
			// row itself has no sections) - fall through to AABC's own text.
		}
	}

	if (!empty($sections_json)) {

		$decoded = json_decode($sections_json, true);
		$sections = isset($decoded['sections']) ? $decoded['sections'] : array();

		// NW Cider Cup's own published order: Comments, Appearance, Aroma,
		// Palate (Flavor & Mouthfeel), Overall Impression. Detected by the
		// presence of its own distinctive key rather than a passed-in flag,
		// since that metadata wasn't kept on the row itself.
		if (isset($sections['palate_flavor_mouthfeel'])) {
			$order = array(
				"comments" => "Comments", "appearance" => "Appearance", "aroma" => "Aroma",
				"palate_flavor_mouthfeel" => "Palate (Flavor & Mouthfeel)", "overall_impression" => "Overall Impression"
			);
		}
		else {
			// BJCP's own published order (beer/cider/mead all share this shape,
			// mead simply omitting history/characteristic_ingredients/style_comparison/tags).
			$order = array(
				"overall_impression" => "Overall Impression", "aroma" => "Aroma", "appearance" => "Appearance",
				"flavor" => "Flavor", "mouthfeel" => "Mouthfeel", "ingredients" => "Ingredients",
				"characteristic_ingredients" => "Characteristic Ingredients", "comments" => "Comments",
				"history" => "History", "style_comparison" => "Style Comparison",
				"entry_instructions" => "Entry Instructions", "commercial_examples" => "Commercial Examples",
				"tags" => "Tags"
			);
		}

		if (!empty($decoded['category_description'])) {
			$result['sections'][] = array("label" => "Category", "text" => $decoded['category_description']);
		}
		if (!empty($decoded['description'])) {
			$result['sections'][] = array("label" => "Description", "text" => $decoded['description']);
		}
		foreach ($order as $key => $label) {
			if (!empty($sections[$key])) $result['sections'][] = array("label" => $label, "text" => $sections[$key]);
		}

	}
	else {

		// Fallback: today's existing brewStyleInfo/ComEx/Entry rendering,
		// unchanged from style_convert()'s own "case 4" (MUST/MAY highlighting
		// included) - this covers BA2026 (its published format is already one
		// dense paragraph, nothing else to extract) and anything else that
		// hasn't been backfilled.
		$replacement1 = array('Entry Instructions:','Commercial Examples:','must specify','may specify','MUST specify','MAY specify','must provide','must be specified','must declare','must either','must supply','may provide','MUST state');
		$replacement2 = array('<strong>Entry Instructions:</strong>','<strong>Commercial Examples:</strong>','<strong><u>MUST</u></strong> specify','<strong><u>MAY</u></strong> specify','<strong><u>MUST</u></strong> specify','<strong><u>MAY</u></strong> specify','<u>MUST</u> provide','<strong><u>MUST</u></strong> be specified','<strong><u>MUST</u></strong> declare','<strong><u>MUST</u></strong> either','<strong><u>MUST</u></strong> supply','<strong><u>MAY</u></strong> provide','<strong><u>MUST</u></strong> state');

		if (!empty($sections_row['brewStyleInfo'])) {
			// BA2026 publishes Color/Clarity/Aroma/Bitterness/Fermentation/Body
			// (and often Additional Notes) as one dense paragraph rather than
			// separate sections - split it the same way the other style sets
			// are already shown, instead of one "Overview" block. Scoped to
			// BA2026 only, per the user's call: this lookup only covers the
			// latest version of each body, so the old BA set never reaches here.
			$ba_split = ($sections_row['brewStyleVersion'] === "BA2026") ? style_guideline_split_ba_info($sections_row['brewStyleInfo']) : null;
			if (!empty($ba_split)) {
				foreach ($ba_split as $ba_section) {
					$result['sections'][] = array("label" => $ba_section['label'], "text" => str_replace($replacement1, $replacement2, $ba_section['text']));
				}
			}
			else {
				$result['sections'][] = array("label" => "Overview", "text" => str_replace($replacement1, $replacement2, $sections_row['brewStyleInfo']));
			}
		}
		if (!empty($sections_row['brewStyleComEx'])) {
			$result['sections'][] = array("label" => "Commercial Examples", "text" => str_replace($replacement1, $replacement2, $sections_row['brewStyleComEx']));
		}
		if (!empty($sections_row['brewStyleEntry'])) {
			$result['sections'][] = array("label" => "Entry Instructions", "text" => str_replace($replacement1, $replacement2, $sections_row['brewStyleEntry']));
		}

	}

	return $result;

}

/**
 * Splits a BA2026 style's brewStyleInfo paragraph into its own labeled
 * sections (Color, Clarity, Perceived Malt Aroma & Flavor, Perceived Hop
 * Aroma & Flavor, Perceived Bitterness, Fermentation Characteristics, Body,
 * and an optional trailing Additional Notes) instead of showing it as one
 * block - confirmed every one of BA2026's 169 styles starts with "Color:"
 * and uses these exact labels, in this exact order, with no other variation
 * (the only difference between styles is whether the trailing Additional
 * Notes field is present). Matched case-insensitively since the source
 * text's own casing isn't fully consistent ("Perceived bitterness" vs
 * Title Case everywhere else; "Additional notes" vs "Additional Notes").
 *
 * Returns null (caller falls back to showing the raw text as one "Overview"
 * section) if the text doesn't start with a recognized label - defends
 * against a future BA2026 catalog update changing this format rather than
 * silently mangling or dropping content.
 */
function style_guideline_split_ba_info($text) {

	$canonical_labels = array(
		"Color", "Clarity", "Perceived Malt Aroma & Flavor", "Perceived Hop Aroma & Flavor",
		"Perceived Bitterness", "Fermentation Characteristics", "Body", "Additional Notes"
	);

	$alt = implode("|", array_map(function($label){ return preg_quote($label, '/'); }, $canonical_labels));
	$parts = preg_split('/(?:^|\s)('.$alt.'):\s*/i', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

	if ((count($parts) < 3) || (trim($parts[0]) !== "")) return null;

	$sections = array();
	for ($i = 1; $i < count($parts); $i += 2) {

		$value = trim($parts[$i + 1]);
		if ($value === "") continue;

		$label = $parts[$i];
		foreach ($canonical_labels as $canonical_label) {
			if (strcasecmp($canonical_label, $label) === 0) { $label = $canonical_label; break; }
		}

		$sections[] = array("label" => $label, "text" => $value);

	}

	return empty($sections) ? null : $sections;

}

/**
 * Shared vital-stats formatting (OG/FG/ABV/Bitterness/Color with
 * srm_color() badges) - factored out of style_convert()'s "case 4" so
 * get_style_guideline_info() can reuse it exactly, including for a
 * cross-referenced BJCP row (AABC2025's own vital stats are its own, not
 * necessarily identical to the BJCP style it otherwise borrows text from).
 */
function style_guideline_vital_stats($row_style) {

	if (empty($row_style['brewStyleOG'])) $styleOG = "Varies";
	else $styleOG = number_format((float)$row_style['brewStyleOG'], 3, '.', '')." - ".number_format((float)$row_style['brewStyleOGMax'], 3, '.', '');

	if (empty($row_style['brewStyleFG'])) $styleFG = "Varies";
	else $styleFG = number_format((float)$row_style['brewStyleFG'], 3, '.', '')." - ".number_format((float)$row_style['brewStyleFGMax'], 3, '.', '');

	if (empty($row_style['brewStyleABV'])) $styleABV = "Varies";
	else $styleABV = $row_style['brewStyleABV']." - ".$row_style['brewStyleABVMax'];

	if (empty($row_style['brewStyleIBU'])) $styleIBU = "Varies";
	elseif ($row_style['brewStyleIBU'] == "N/A") $styleIBU = "N/A";
	elseif (!empty($row_style['brewStyleIBU'])) $styleIBU = ltrim($row_style['brewStyleIBU'], "0")." - ".ltrim($row_style['brewStyleIBUMax'], "0")." IBU";
	else $styleIBU = "";

	$styleColorHtml = "";
	if (empty($row_style['brewStyleSRM'])) $styleColor = "Varies";
	elseif ($row_style['brewStyleSRM'] == "N/A") $styleColor = "N/A";
	elseif (!empty($row_style['brewStyleSRM'])) {
		$SRMmin = ltrim($row_style['brewStyleSRM'], "0");
		$SRMmax = ltrim($row_style['brewStyleSRMMax'], "0");
		$color1 = ($SRMmin >= "15") ? "#ffffff" : "#000000";
		$color2 = ($SRMmax >= "15") ? "#ffffff" : "#000000";
		$styleColor = $SRMmin." - ".$SRMmax." SRM";
		$styleColorHtml = "<span class=\"badge\" style=\"background-color: ".srm_color($SRMmin,"srm")."; color: ".$color1."\">&nbsp;".$SRMmin."&nbsp;</span> - <span class=\"badge\" style=\"background-color: ".srm_color($SRMmax,"srm")."; color: ".$color2."\">&nbsp;".$SRMmax."&nbsp;</span> SRM";
	}
	else $styleColor = "";

	return array(
		"og" => $styleOG, "fg" => $styleFG, "abv" => $styleABV, "ibu" => $styleIBU,
		"color" => $styleColor, "color_html" => $styleColorHtml
	);

}

/**
 * Matches each extracted/ported style guideline JSON file (data/style_guidelines/*.json - the
 * raw source PDFs stay out of version control per the licensing notes, but these extracted
 * files are committed, so they ship with every release) to its row in {prefix}styles (by
 * brewStyleVersion + brewStyleGroup + brewStyleNum) and writes the full section data into
 * brewStyleGuidelineSections.
 *
 * Shared by update/run_update.php (runs this automatically, once, the moment the
 * brewStyleGuidelineSections column is first added during a real installation's upgrade - no
 * CLI/manual step needed) and data/style_guidelines/backfill_guideline_sections.php (a thin
 * wrapper kept as a standalone dev tool for re-running by hand, e.g. after adding a new body's
 * extraction). Keeping the matching logic in exactly one place means the two call sites can
 * never drift apart on what "backfilled" means.
 *
 * Safe to re-run: every matched row is simply overwritten with the same (or newer) JSON.
 *
 * Returns array('matched' => int, 'unmatched' => array of human-readable strings) - unmatched
 * entries are expected in some cases (BJCP's own "27A1"-style Historical Beer/regional-IPA/
 * "Local Styles" sub-splits have no official BJCP guideline text at all) and aren't failures.
 */
function backfill_style_guideline_sections($db_conn, $prefix) {

	$data_dir = ROOT.'data'.DIRECTORY_SEPARATOR.'style_guidelines'.DIRECTORY_SEPARATOR;
	$styles_table = $prefix.'styles';

	$sources = array(

		'BJCP Beer 2021' => array(
			'file' => $data_dir.'bjcp_2021_beer.json',
			'map' => function($code) {
				if (!preg_match('/^(\d{1,2})([A-Z]\d*)$/', $code, $m)) return null;
				return array('BJCP2021', sprintf('%02d', (int)$m[1]), $m[2]);
			}
		),

		'BJCP Cider 2025' => array(
			'file' => $data_dir.'bjcp_2025_cider.json',
			'map' => function($code) {
				if (!preg_match('/^(C\d)([A-Z]\d*)$/', $code, $m)) return null;
				return array('BJCP2025', $m[1], $m[2]);
			}
		),

		'BJCP Mead 2026' => array(
			'file' => $data_dir.'bjcp_2026_mead.json',
			'map' => function($code) {
				if (!preg_match('/^(M\d)([A-Z]\d*)$/', $code, $m)) return null;
				return array('BJCP2026', $m[1], $m[2]);
			}
		),

		'NW Cider Cup 2026' => array(
			'file' => $data_dir.'nwcc_2026.json',
			// This extraction keeps the PDF's own numbering (no "C" prefix, no invented
			// letter for single-style groups) - the "C" prefix and the "A" default for
			// letter-less groups are BCOEM's own internal convention, added back here.
			'map' => function($code) {
				if (!preg_match('/^(\d)([A-C]?)$/', $code, $m)) return null;
				$letter = $m[2] !== '' ? $m[2] : 'A';
				return array('NWCiderCup', 'C'.$m[1], $letter);
			}
		)

	);

	$total_matched = 0;
	$unmatched = array();

	foreach ($sources as $label => $source) {

		if (!file_exists($source['file'])) {
			$unmatched[] = "[$label] source file not found: ".$source['file'];
			continue;
		}

		$json = json_decode(file_get_contents($source['file']), true);
		if (($json === null) || (!isset($json['styles']))) {
			$unmatched[] = "[$label] failed to parse JSON";
			continue;
		}

		foreach ($json['styles'] as $code => $style) {

			$key = $source['map']($code);
			if ($key === null) {
				$unmatched[] = "[$label] $code (code did not parse)";
				continue;
			}
			list($version, $group, $num) = $key;

			$sections_payload = $style;
			unset($sections_payload['code'], $sections_payload['guide'], $sections_payload['type']);

			$db_conn->where('brewStyleVersion', $version);
			$db_conn->where('brewStyleGroup', $group);
			$db_conn->where('brewStyleNum', $num);
			$rows = $db_conn->get($styles_table, null, 'id');

			if (empty($rows)) {
				$unmatched[] = "[$label] $code -> $version/$group/$num (no matching DB row)";
				continue;
			}
			if (count($rows) > 1) {
				$unmatched[] = "[$label] $code -> $version/$group/$num (".count($rows)." DB rows matched - ambiguous, skipped)";
				continue;
			}

			$db_conn->where('id', $rows[0]['id']);
			$db_conn->update($styles_table, array(
				'brewStyleGuidelineSections' => json_encode($sections_payload, JSON_UNESCAPED_UNICODE)
			));
			$total_matched++;

		}

	}

	return array('matched' => $total_matched, 'unmatched' => $unmatched);

}

function get_table_info($input,$method,$table_id,$db_table,$param,$base_url="") {

	// Define Vars
	require(CONFIG.'config.php');
	require(LANG.'language.lang.php');
	$db_conn = new MysqliDb($connection);

	$styles_db_table = $prefix."styles";

	if (($db_table == "default") || ($db_table == "current")) {
		$judging_tables_db_table = $prefix."judging_tables";
		$judging_locations_db_table = $prefix."judging_locations";
		$judging_scores_db_table = $prefix."judging_scores";
		$judging_scores_bos_db_table = $prefix."judging_scores_bos";
		$brewing_db_table = $prefix."brewing";
		$styleSet = $_SESSION['prefsStyleSet'];
	}

	// Archives
	else {

		$suffix_1 = ltrim(get_suffix($db_table), "_");
		$suffix = "_".$suffix_1;
		$judging_tables_db_table = $prefix."judging_tables".$suffix;
		$judging_locations_db_table = $prefix."judging_locations".$suffix;
		$judging_scores_db_table = $prefix."judging_scores".$suffix;
		$judging_scores_bos_db_table = $prefix."judging_scores_bos".$suffix;
		$archive_db_table = $prefix."archive";
		$brewing_db_table = $prefix."brewing".$suffix;

		$db_conn->where('archiveSuffix', $suffix_1);
		$row_archive_db = $db_conn->getOne($archive_db_table);
		$styleSet = $row_archive_db['archiveStyleSet'];

	}

	// Get info about the table from the DB
	$query_table = "SELECT * FROM ".$judging_tables_db_table;
	$params_table = array();
	if ($table_id != "default") { $query_table .= " WHERE id=?"; $params_table[] = $table_id; }
	if ($param != "default") { $query_table .= " WHERE tableLocation=?"; $params_table[] = $param; }
	$rows_table = (!empty($params_table)) ? $db_conn->rawQuery($query_table, $params_table) : $db_conn->rawQuery($query_table);
	$row_table = ($rows_table && count($rows_table) > 0) ? $rows_table[0] : null;

	$return = "";

	if ($row_table) {
		// Only return basic info (table number, name, location, id)
		if ($method == "basic") {
			$return .= $row_table['tableNumber'];
			$return .= "^".$row_table['tableName'];
			$return .= "^".$row_table['tableLocation'];
			$return .= "^".$row_table['id'];
			$return .= "^".$row_table['tableStyles'];
			return $return;
		}
	}

	// Return the table's location
	if ($method == "location") { // used in output/assignments.php and output/pullsheets.php
		$db_conn->where('id', $input);
		$row_judging_location = $db_conn->getOne($prefix."judging_locations");

		$return = "";

		if ($row_judging_location) {
			$return = 
			$row_judging_location['judgingDate']."^".
			$row_judging_location['judgingDateEnd']."^".
			$row_judging_location['judgingLocName']."^".
			$row_judging_location['judgingLocation']."^".
			$row_judging_location['judgingLocType']."^".
			$row_judging_location['judgingLocNotes'];
		}
		
		return $return;
	}

	if ($method == "styles") {

		if ($table_id == "default") {
			$a = "";
			foreach ($rows_table as $row_table) {
				$a .= $row_table['tableStyles'].",";
			}
			$b = explode(",", $a);
			if (in_array($input,$b)) return TRUE;
			else return FALSE;
		}

		else {
			$a = explode(",", $row_table['tableStyles']);
			if (in_array($input,$a)) return TRUE;
			else return FALSE;
		}

	}

	// Display if style already assigned to a table
	if ($method == "assigned") {

		$rows_table_info = $db_conn->get($judging_tables_db_table, null, "id,tableNumber,tableName,tableStyles");
		$totalRows_table_info = $db_conn->count;

		if ($totalRows_table_info > 0) {

			foreach ($rows_table_info as $row_table_info) {

				$table_styles_array = explode(",",$row_table_info['tableStyles']);

				if (in_array($input,$table_styles_array)) return "<br><em>".$label_assigned_to_table." ".$row_table_info['tableNumber'].": <a href='index.php?section=admin&go=judging_tables&action=edit&id=".$row_table_info['id']."'>".$row_table_info['tableName']."</a></em>.";

			}

		}

	}

	// Get list of styles at table
	if ($method == "list") {

		if (!empty($row_table['tableStyles'])) {

			$a = explode(",", $row_table['tableStyles']);
			$b = array();

				foreach ($a as $value) {

					// NOTE: original HOSTED branch (UNION ALL across a shared styles table) was already dead/commented code
					$db_conn->where('id', $value);
					$row_styles = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum");

					if ($row_styles) $b[] = style_number_const($row_styles['brewStyleGroup'],$row_styles['brewStyleNum'],$_SESSION['style_set_display_separator'],0).",&nbsp;";

				}

			return $b;

		}

	}

	// Get count of entries
	if (($method == "count_total") && ($param == "default")) {

		$c = array();
		$debug = "";
		
		if (!empty($row_table)) {
			
			$a = explode(",", $row_table['tableStyles']);

			foreach ($a as $value) {

				$db_conn->where('id', $value);
				$row_styles = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum");

				if ($row_styles) {

					$db_conn->where('brewCategorySort', $row_styles['brewStyleGroup']);
					$db_conn->where('brewSubCategory', $row_styles['brewStyleNum']);
					if ($_SESSION['jPrefsTablePlanning'] != 1) $db_conn->where('brewReceived', '1');
					$row_style_count = $db_conn->getOne($brewing_db_table, "COUNT(*) as count");

					if ((isset($row_style_count['count'])) && ($row_style_count['count'] > 0)) $c[] = $row_style_count['count'];

				}

			}

		}

		$d = array_sum($c);
		return $d;

	}

	// Get total number of scored entries at table
	if (($method == "score_total") && ($param == "default")) {

		$db_conn->where('scoreTable', $table_id);
		$row_score_count = $db_conn->getOne($judging_scores_db_table, "COUNT(*) as 'count'");

		return $row_score_count['count'];
	}

	if (($method == "count_total") && ($param != "default")) {

		$c = array();

		if (!empty($row_table)) {

			foreach ($rows_table as $row_table) {

				$a = explode(",", $row_table['tableStyles']);

				foreach ($a as $value) {

					// NOTE: original HOSTED branch (UNION ALL across a shared styles table) was already dead/commented code
					$db_conn->where('id', $value);
					$row_styles = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum");

					if ($row_styles) {

						$db_conn->where('brewCategorySort', $row_styles['brewStyleGroup']);
						$db_conn->where('brewSubCategory', $row_styles['brewStyleNum']);
						if ($_SESSION['jPrefsTablePlanning'] != 1) $db_conn->where('brewReceived', '1');
						$row_style_count = $db_conn->getOne($brewing_db_table, "COUNT(*) as count");

						if ((isset($row_style_count['count'])) && ($row_style_count['count'] > 0)) $c[] = $row_style_count['count'];

					}

				}

			}

		}

		$d = array_sum($c);
		return $d;

	}

	if ($method == "count") {

		//$row_styles['brewStyleNum']."^".$row_styles['brewStyleGroup']
		$input = explode("^",$input);

		$db_conn->where('brewCategorySort', $input[1]);
		$db_conn->where('brewSubCategory', $input[0]);
		if ((!isset($_SESSION['jPrefsTablePlanning'])) || ($_SESSION['jPrefsTablePlanning'] != 1)) $db_conn->where('brewReceived', '1');
		$num_rows = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");

		return $num_rows['count'];

	}

	if ($method == "count_scores") {
		$a = explode(",", $row_table['tableStyles']);

		foreach ($a as $value) {

			// NOTE: original HOSTED branch (UNION ALL across a shared styles table) was already dead/commented code
			$db_conn->where('id', $value);
			$row_styles = $db_conn->getOne($styles_db_table, "brewStyleGroup,brewStyleNum");

			$db_conn->where('brewCategorySort', $row_styles['brewStyleGroup']);
			$db_conn->where('brewSubCategory', $row_styles['brewStyleNum']);
			$db_conn->where('brewReceived', '1');
			$row_style_count = $db_conn->getOne($brewing_db_table, "COUNT(*) as count");

			$c[] = $row_style_count['count'];

		}

		$e = array_sum($c);

		if ($e == $row_score_count['count']) return true;
	}

	if ($method == "count_single_table") {

		$db_conn->where('scoreTable', $input);
		$row_score_count = $db_conn->getOne($judging_scores_db_table, "COUNT(*) as 'count'");
		return $row_score_count['count'];

	}

} // end get_table_info()

function style_type($type,$method,$source) {
	if ($method == "1") {
		switch($type) {
			case "Mead": $type = "3"; break;
			case "Cider": $type = "2"; break;
			case "Mixed": $type = "1"; break;
			case "Ale": $type = "1"; break;
			case "Lager": $type = "1"; break;
			default: $type = $type; break;
		}
	}

	if (($method == "2") && ($source == "bcoe")) {
		switch($type) {
			case "3": $type = "Mead"; break;
			case "2": $type = "Cider"; break;
			case "1": $type = "Beer"; break;
			case "Lager": $type = "Beer"; break;
			case "Ale": $type = "Beer"; break;
			case "Mixed": $type = "Beer"; break;
			default: $type = $type; break;
		}
	}

	if (($method == "2") && ($source == "custom")) {
		require(CONFIG.'config.php');
		$db_conn = new MysqliDb($connection);

		$db_conn->where('id', $type);
		$row_style_type = $db_conn->getOne($prefix."style_types", "styleTypeName");
		if ($row_style_type) $type = $row_style_type['styleTypeName'];
	}

	if ($method == "3") {
		require(CONFIG.'config.php');
		$db_conn = new MysqliDb($connection);

		$db_conn->where('id', $type);
		$row_style_type = $db_conn->getOne($prefix."style_types", "styleTypeName");
		$type = $row_style_type['styleTypeName'];
	}
	return $type;
}

function table_location($table_id,$date_format,$time_zone,$time_format,$method) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$table_location = "";

	if ($method == "known-id") {
		$db_conn->where('id', $table_id);
	}

	if ($method == "default") {

		$db_conn->where('id', $table_id);
		$row_table = $db_conn->getOne($prefix."judging_tables", "tableLocation");

		if ($row_table) $db_conn->where('id', $row_table['tableLocation']);

	}

	$rows_location = $db_conn->get($prefix."judging_locations");
	$row_location = ($rows_location && count($rows_location) > 0) ? $rows_location[0] : null;
	$totalRows_location = $db_conn->count;

	if ($totalRows_location == 1) {
		$table_location = $row_location['judgingLocName'].", ".getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_location['judgingDate'], $_SESSION['prefsDateFormat'],  $_SESSION['prefsTimeFormat'], "long", "date-time-no-gmt");
	}

	return $table_location;
}

function score_count($table_id,$method,$dbTable) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$suffix = "";
	// $dbTable is used to build a table-name identifier, so it's sanitized to alphanumeric-only
	// (matching the pattern used elsewhere for this kind of suffix).
	if ($dbTable != "default") {
		$suffix = ltrim(get_suffix($dbTable), "_");
		$suffix = "_".preg_replace("/[^a-zA-Z0-9]+/", "", $dbTable);
	}

	$row_scores = null;
	if (table_exists($prefix."judging_scores".$suffix)) {
		$db_conn->where('scoreTable', $table_id);
		$row_scores = $db_conn->getOne($prefix."judging_scores".$suffix, "COUNT(*) as 'count'");
	}

	switch($method) {
		case "1": if ((isset($row_scores['count'])) && ($row_scores['count'] > 0)) return true; else return false;
		break;

		case "2": return isset($row_scores['count']) ? $row_scores['count'] : 0;
		break;
	}

}

function best_brewer_points($bid, $places, $entry_scores, $points_prefs, $tiebreaker, $method="0") {

	// Get number of entries for the user
	$user_number_of_entries = total_paid_received("",$bid);

	// Tie breakers
	$pts_tb_num_places = 0;
	$pts_tb_first_places = 0;
	$pts_tb_num_entries = 0;
	$pts_tb_min_score = 0;
	$pts_tb_max_score = 0;
	$pts_tb_avg_score = 0;
	$pts_tb_bos = 0;

	$power = 0;
	$points = 0;
	$imax = count($tiebreaker) - 1;

	// Default Method
	if ($method == 0) {

		// Main points
		$pts_first = $points_prefs[0]*$places[0]; // points for each first place position
		$pts_second = $points_prefs[1]*$places[1]; // points for each secon place position
		$pts_third = $points_prefs[2]*$places[2]; // points for each third place position
		$pts_fourth = $points_prefs[3]*$places[3]; // points for each fourth place position
		$pts_hm = $points_prefs[4]*$places[4]; // points for each honorable mention

		for ($i = 0; $i<= $imax; $i++) {
			switch ($tiebreaker[$i]) {
				// points for the number of 1st, 2nd, and 3rd places
				case "TBTotalPlaces" :
					$power  += 2;
					$pts_tb_num_places = array_sum(array_slice($places,0,3))/pow(10,$power);
					break;
				// points for the number of 1st, 2nd, 3rd, 4th, HM places
				case "TBTotalExtendedPlaces" :
					$power  += 2;
					$pts_tb_num_places = array_sum($places)/pow(10,$power);
					break;
				// points for number of first places
				case "TBFirstPlaces" :
					$power  += 2;
					$pts_tb_first_places = $places[0]/pow(10,$power);
					break;
				// points for the number of competing entries (the smallest the better, of course)
				case "TBNumEntries" :
					$power  += 4;
					if ($user_number_of_entries > 0) $pts_tb_num_entries = floor(100/$user_number_of_entries)/pow(10,$power);
					else $pts_tb_num_entries = 0;
					break;
				// points for the minimum score
				case "TBMinScore" :
					$power  += 4;
					$pts_tb_min_score = floor(10*min($entry_scores))/pow(10,$power);
					break;
				// points for the maximum score
				case "TBMaxScore" :
					$power  += 4;
					$pts_tb_max_score = floor(10*max($entry_scores))/pow(10,$power);
					break;
				// points for the average score
				case "TBAvgScore" :
					$power  += 4;
					if ($user_number_of_entries > 0) $pts_avg_score = floor(10*array_sum($entry_scores)/$user_number_of_entries)/pow(10,$power);
					else $pts_avg_score = 0;
					break;
			}

		}

		$points = $pts_first + $pts_second + $pts_third + $pts_fourth + $pts_hm + $pts_tb_num_places + $pts_tb_first_places + $pts_tb_num_entries + $pts_tb_min_score + $pts_tb_max_score + $pts_tb_avg_score;
	
	}

	// CoA Method
	if ($method == 1) {

		/**
		 * The $points_prefs var has the Winner Place 
		 * Distribution Method choice
		 *  - For table winner place distribution (1), 
		 *    this is the number of entries at the table
		 *  - For category winner place distribution (2), 
		 *    this is the number of entries in the overall category
		 *  - For sub-category winner place distribution (3), 
		 *    this is the number of entries in the sub-category
		 * 
		 * Also contains the number of total entries for the equation 
		 * (table, category/style, sub-category/style).
		 * 
		 * Formula: (($tc_number_of_entries - $user_place) / $tc_number_of_entries) cubed.
		 *  
		 */
		
		foreach ($places as $key => $value) {

			$tc_number_of_entries = $points_prefs[$key];
			$points += pow((($tc_number_of_entries - $value) / $tc_number_of_entries),3);
			//if ($points <= 0) $points = 0;
		
		}

	}

	return $points;

}

function bjcp_rank($rank,$method) {
	
	if ($method == "1") {
		
		switch($rank) {

			case "Experienced": 
			$return = "Level 0:"; 
			break;
			
			case "Apprentice":
			case "Provisional":
			case "Rank Pending":
			$return = "Level 1:"; 
			break;
			
			case "Recognized": 
			case "Professional Brewer":
			case "Beer Sommelier":
			case "Judge with Sensory Training":
			$return = "Level 2:"; 
			break;

			case "Certified": 
			case "Certified Cider Guide":
			case "Mead Judge":
			case "Cider Judge":
			case "Distinguished Certified":
			$return = "Level 3:"; 
			break;
			
			case "National":
			case "Certified Cicerone":
			case "Certified Pommelier":
			case "Distinguished National":
			$return = "Level 4:"; 
			break;
			
			case "Master":
			case "Honorary Master":
			case "Master Cicerone":
			$return = "Level 5:"; 
			break;
			
			case "Grand Master": 
			case "Honorary Grand Master":
			$return = "Level 6:"; 
			break;

			default: 
			$return = "Level 0:";
		
		}

		if (($rank != "None") && ($rank != "")) $return .= " ".$rank;
		else $return .= " Non-BJCP Judge";
	
	}

	if ($method == "2") {
		
		switch($rank) {
			case "None":
			case "":
			case "Novice";
			case "Non-BJCP";
			case "Experienced":
			$return = "Non-BJCP Judge"; 
			break;
			
			case "Professional Brewer":
			case "Beer Sommelier":
			case "Certified Cicerone":
			case "Master Cicerone":
			case "Judge with Sensory Training":
			$return = $rank; 
			break;
			
			default: 
			$return = "BJCP ".$rank." Judge";
		
		}

	}

	return $return;
}

function srm_color($srm,$method) {
	if ($method == "ebc") $srm = (1.97 * $srm); else $srm = $srm;

	if ($srm >= 1 && $srm < 2) $return = "#f3f993";
	elseif ($srm >= 2 && $srm < 3) $return = "#f5f75c";
	elseif ($srm >= 3 && $srm < 4) $return = "#f6f513";
	elseif ($srm >= 4 && $srm < 5) $return = "#eae615";
	elseif ($srm >= 5 && $srm < 6) $return = "#e0d01b";
	elseif ($srm >= 6 && $srm < 7) $return = "#d5bc26";
	elseif ($srm >= 7 && $srm < 8) $return = "#cdaa37";
	elseif ($srm >= 8 && $srm < 9) $return = "#c1963c";
	elseif ($srm >= 9 && $srm < 10) $return = "#be8c3a";
	elseif ($srm >= 10 && $srm < 11) $return = "#be823a";
	elseif ($srm >= 11 && $srm < 12) $return = "#c17a37";
	elseif ($srm >= 12 && $srm < 13) $return = "#bf7138";
	elseif ($srm >= 13 && $srm < 14) $return = "#bc6733";
	elseif ($srm >= 14 && $srm < 15) $return = "#b26033";
	elseif ($srm >= 15 && $srm < 16) $return = "#a85839";
	elseif ($srm >= 16 && $srm < 17) $return = "#985336";
	elseif ($srm >= 17 && $srm < 18) $return = "#8d4c32";
	elseif ($srm >= 18 && $srm < 19) $return = "#7c452d";
	elseif ($srm >= 19 && $srm < 20) $return = "#6b3a1e";
	elseif ($srm >= 20 && $srm < 21) $return = "#5d341a";
	elseif ($srm >= 21 && $srm < 22) $return = "#4e2a0c";
	elseif ($srm >= 22 && $srm < 23) $return = "#4a2727";
	elseif ($srm >= 23 && $srm < 24) $return = "#361f1b";
	elseif ($srm >= 24 && $srm < 25) $return = "#261716";
	elseif ($srm >= 25 && $srm < 26) $return = "#231716";
	elseif ($srm >= 26 && $srm < 27) $return = "#19100f";
	elseif ($srm >= 27 && $srm < 28) $return = "#16100f";
	elseif ($srm >= 28 && $srm < 29) $return = "#120d0c";
	elseif ($srm >= 29 && $srm < 30) $return = "#100b0a";
	elseif ($srm >= 30 && $srm < 31) $return = "#050b0a";
	elseif ($srm > 31) $return = "#000000";
	else $return = "#ffffff";
return $return;
}

function get_contact_count() {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);
	$row = $db_conn->getOne($prefix."contacts", "COUNT(*) as 'count'");
	$contactCount = $row['count'];
	return $contactCount;
}

function brewer_info($uid,$filter="default") {
	require(CONFIG.'config.php');
	$local_db_conn = new MysqliDb($connection);

	if ($filter == "default") $brewer_db_table = $prefix."brewer";
	else {
		$filter_clean = preg_replace("/[^a-zA-Z0-9]+/", "", $filter);
		$brewer_db_table = $prefix."brewer_".$filter_clean;
	}

	$row_brewer_info = null;

	if (table_exists($brewer_db_table)) {

		$local_db_conn->where("uid", $uid);
		$row_brewer_info = $local_db_conn->getOne($brewer_db_table);

		if (!$row_brewer_info) {
			$local_db_conn->where("id", $uid);
			$row_brewer_info = $local_db_conn->getOne($brewer_db_table);
		}

	}

	$tbb = array();

	if (($_SESSION['prefsProEdition'] == 1) && (!empty($row_brewer_info['brewerBreweryInfo']))) $ttb = json_decode($row_brewer_info['brewerBreweryInfo'],true);

	$r = "";
	$r .= $row_brewer_info['brewerFirstName']."^"; 		// 0
	$r .= $row_brewer_info['brewerLastName']."^"; 		// 1
	$r .= $row_brewer_info['brewerPhone1']."^"; 		// 2
	if (isset($row_brewer_info['brewerJudgeRank'])) {
		if (($row_brewer_info['brewerJudgeMead'] == "Y") && ($row_brewer_info['brewerJudgeRank'] == "Non-BJCP")) $r .= "Non-BJCP Beer^";
		else $r .= $row_brewer_info['brewerJudgeRank']."^";
	}
	else $r .= "Non-BJCP^"; 							// 3
	if (isset($row_brewer_info['brewerJudgeID'])) $r .= $row_brewer_info['brewerJudgeID']."^"; else $r .= "&nbsp;^"; // 4
	$r .= $row_brewer_info['brewerMHP']."^"; // 5 deprecated 2.1.14; changed to MHP for 3.0.0
	$r .= $row_brewer_info['brewerEmail']."^";			// 6
	$r .= $row_brewer_info['uid']."^";					// 7
	if (isset($row_brewer_info['brewerClubs'])) $r .= $row_brewer_info['brewerClubs']."^"; else $r .= "&nbsp;^"; // 8
	if (isset($row_brewer_info['brewerDiscount'])) $r .= $row_brewer_info['brewerDiscount']."^"; else $r .= "&nbsp;^"; // 9
	$r .= $row_brewer_info['brewerAddress']."^";		// 10
	$r .= $row_brewer_info['brewerCity']."^";			// 11
	$r .= $row_brewer_info['brewerState']."^";			// 12
	$r .= $row_brewer_info['brewerZip']."^";			// 13
	$r .= $row_brewer_info['brewerCountry']."^";		// 14
	if ($_SESSION['prefsProEdition'] == 1) $r .= $row_brewer_info['brewerBreweryName']."^"; else $r .= "&nbsp;^"; // 15
	if ($row_brewer_info['brewerJudgeMead'] == "Y") $r .= "Certified Mead Judge"; else $r .= "&nbsp;^"; // 16
	if (($_SESSION['prefsProEdition'] == 1) && (isset($ttb['TTB'])) && (!empty($ttb['TTB']))) $r .= $ttb['TTB']."^"; else $r .= "&nbsp;^";// 17
	if (($_SESSION['prefsProEdition'] == 1) && (isset($ttb['Production'])) && (!empty($ttb['Production']))) $r .= $ttb['Production']."^"; else $r .= "&nbsp;^";// 17
	return $r;
}

function get_entry_count($method,$filter="") {

	require(CONFIG.'config.php');
	$local_db_conn = new MysqliDb($connection);

	if (($filter == "default") || (empty($filter))) {
		$judging_scores_db_table = $prefix."judging_scores";
		$brewing_db_table = $prefix."brewing";
	}

	else {
		$filter_clean = preg_replace("/[^a-zA-Z0-9]+/", "", $filter);
		$judging_scores_db_table = $prefix."judging_scores_".$filter_clean;
		$brewing_db_table = $prefix."brewing_".$filter_clean;
	}

	$table = $brewing_db_table;
	if ($method == "paid") $local_db_conn->where("brewPaid", "1");
	if ($method == "received") $local_db_conn->where("brewReceived", "1");
	if ($method == "paid-received") { $local_db_conn->where("brewReceived", "1"); $local_db_conn->where("brewPaid", "1"); }
	if ($method == "unpaid-received") { $local_db_conn->where("brewReceived", "1"); $local_db_conn->where("brewPaid", "0"); }
	if ($method == "paid-not-received") { $local_db_conn->where("brewReceived", "0"); $local_db_conn->where("brewPaid", "1"); }
	if ($method == "unconfirmed") $local_db_conn->where("brewConfirmed", "1", "<>");
	if ($method == "placing-entries") { $local_db_conn->where("scorePlace IS NOT NULL"); $table = $judging_scores_db_table; }
	if ($method == "scored") $table = $judging_scores_db_table;
	// $table may point at an archived competition's table (via $filter), which may no longer
	// exist - rawQuery()-family calls throw rather than fail gracefully in that case.
	if (!table_exists($table)) return 0;
	$row_paid = $local_db_conn->getOne($table, "COUNT(*) as 'count'");
	$r = $row_paid['count'];
	return $r;
}

/**
 * BJCP's canonical "how many entries does this competition have" figure,
 * used for both the exported XML report and the BOS judge-points 30-entry
 * threshold: for the purposes of this app, judged entries take precedence 
 * if any exist, else received, else paid, else every entry on record.
 *
 * @return array{count: int, basis: string} basis is "judged"|"received"|"paid"|"total"
 */
function get_bjcp_entry_count($filter = "default") {

	$judged = get_entry_count("scored", $filter);
	if ($judged > 0) return array('count' => $judged, 'basis' => 'judged');

	$received = get_entry_count("received", $filter);
	if ($received > 0) return array('count' => $received, 'basis' => 'received');

	$paid = get_entry_count("paid", $filter);
	if ($paid > 0) return array('count' => $paid, 'basis' => 'paid');

	$total = get_entry_count("none", $filter);
	return array('count' => $total, 'basis' => 'total');

}

function get_evaluation_count($method,$table_id="default") {

	require(CONFIG.'config.php');
	require_once(LIB.'update.lib.php');
	$db_conn = new MysqliDb($connection);

	// Drafts (in-progress autosaves, never finalized) are not evaluations yet -
	// exclude them from every count this function returns.
	if (check_update("evalDraft", $prefix."evaluation")) $db_conn->where("(evalDraft <> '1' OR evalDraft IS NULL)");

	if ($method == "total") $row = $db_conn->getOne($prefix."evaluation", "COUNT(*) as 'count'");

	if ($method == "unique") $row = $db_conn->getOne($prefix."evaluation", "COUNT(DISTINCT `eid`) as 'count'");

	if ($method == "table") {
		if ($table_id != "default") $db_conn->where('evalTable', $table_id);
		$row = $db_conn->getOne($prefix."evaluation", "COUNT(*) as 'count'");
	}

	if ($method == "table-unique") {
		if ($table_id != "default") $db_conn->where('evalTable', $table_id);
		$row = $db_conn->getOne($prefix."evaluation", "COUNT(DISTINCT `eid`) as 'count'");
	}

	return $row['count'];
}

function get_participant_count($type,$filter="") {
	require(CONFIG.'config.php');
	$local_db_conn = new MysqliDb($connection);

	if (($filter == "default") || (empty($filter))) {
		$brewer_db_table = $prefix."brewer";
		$staff_db_table = $prefix."staff";
		$brewing_db_table = $prefix."brewing";
	}

	else {
		$filter_clean = preg_replace("/[^a-zA-Z0-9]+/", "", $filter);
		$brewer_db_table = $prefix."brewer_".$filter_clean;
		$staff_db_table = $prefix."staff_".$filter_clean;
		$brewing_db_table = $prefix."brewing_".$filter_clean;
	}

	$table = $brewer_db_table;
	$cols = "COUNT(*) as 'count'";

	if ($type == 'judge') $local_db_conn->where("brewerJudge", "Y");
	if ($type == 'judge-assigned') { $table = $staff_db_table; $local_db_conn->where("staff_judge", 1); }
	if ($type == 'steward-assigned') { $table = $staff_db_table; $local_db_conn->where("staff_steward", 1); }
	if ($type == 'steward') $local_db_conn->where("brewerSteward", "Y");
	if ($type == 'staff') $local_db_conn->where("brewerStaff", "Y");
	if ($type == 'staff-assigned') { $table = $staff_db_table; $local_db_conn->where("staff_staff", 1); }
	if ($type == 'received-entrant') { $table = $brewing_db_table; $cols = "COUNT(DISTINCT brewBrewerID) as 'count'"; $local_db_conn->where("brewReceived", "1"); }
	if ($type == 'with-entries') { $table = $prefix."brewing"; $cols = "COUNT(DISTINCT brewBrewerId) as 'count'"; }

	// The tables below may point at an archived competition (via $filter), which may no longer
	// exist - rawQuery()-family calls throw rather than fail gracefully in that case.
	if ($type == 'organizer-assigned') {
		if ((!table_exists($staff_db_table)) || (!table_exists($brewer_db_table))) $row_participant_count = null;
		else {
			$sql_participant_count = sprintf("SELECT a.uid, b.brewerFirstName, b.brewerLastName, b.uid FROM %s a, %s b WHERE a.staff_organizer=1 AND a.uid = b.uid LIMIT 1", $staff_db_table, $brewer_db_table);
			$row_participant_count = $local_db_conn->rawQueryOne($sql_participant_count);
		}
	}
	elseif ($type == 'received-club') {
		if ((!table_exists($brewing_db_table)) || (!table_exists($brewer_db_table))) $row_participant_count = null;
		else {
			$sql_participant_count = sprintf("SELECT COUNT(DISTINCT b.brewerClubs) as 'count' FROM %s a, %s b WHERE b.uid = a.brewBrewerID AND b.brewerClubs IS NOT NULL", $brewing_db_table, $brewer_db_table);
			$row_participant_count = $local_db_conn->rawQueryOne($sql_participant_count);
		}
	}
	else {
		if (!table_exists($table)) $row_participant_count = null;
		else $row_participant_count = $local_db_conn->getOne($table, $cols);
	}

	// Get sum total of participants. The following only aggregates, does not distinguish those that are both entrants AND have indicated
	// they would like to be a judge, steward, or staff
	// SELECT sum(count) AS total_count FROM ((SELECT COUNT(DISTINCT uid) as count FROM $brewer_db_table WHERE brewerJudge='Y' OR brewerSteward='Y' OR brewerStaff='Y') UNION ALL (SELECT COUNT(DISTINCT brewBrewerID) as count FROM $brewing_db_table))t;

	$return_arr = array();

	if ($row_participant_count) {
		
		if ($type == 'organizer-assigned') {
			$return_arr = array(
				'first_name' => $row_participant_count['brewerFirstName'],
				'last_name' => $row_participant_count['brewerLastName'],
				'uid' => $row_participant_count['uid']
			);

			return $return_arr;
		} 

		else return $row_participant_count['count'];
	}

		
}

function display_place($place,$method) {

	require(CONFIG.'config.php');

	if ($method == "0") {
		$place = addOrdinalNumberSuffix($place);
	}

	if ($method == "1") {
		switch($place){
			case "1": $place = addOrdinalNumberSuffix($place); break;
			case "2": $place = addOrdinalNumberSuffix($place); break;
			case "3": $place = addOrdinalNumberSuffix($place); break;
			case "4": $place = addOrdinalNumberSuffix($place); break;
			case "5":
			case "HM": $place = "HM"; break;
		default: $place = "N/A";
		}
	}

	if ($method == "2") {
		switch($place){
			case "1": $place = "<span class='fa fa-lg fa-trophy text-gold'></span> ".addOrdinalNumberSuffix($place); break;
			case "2": $place = "<span class='fa fa-lg fa-trophy text-silver'></span> ".addOrdinalNumberSuffix($place); break;
			case "3": $place = "<span class='fa fa-lg fa-trophy text-bronze'></span> ".addOrdinalNumberSuffix($place); break;
			case "4": $place = "<span class='fa fa-lg fa-trophy text-purple'></span> ".addOrdinalNumberSuffix($place); break;
			case "5":
			case "HM": $place = "<span class='fa fa-lg fa-trophy text-forest-green'></span> HM"; break;
			default: $place = "N/A";
			}
	}

	if ($method == "3") {
		switch($place){
			case "1": $place = "<span class='fa fa-lg fa-trophy text-gold'></span> ".addOrdinalNumberSuffix($place); break;
			case "2": $place = "<span class='fa fa-lg fa-trophy text-silver'></span> ".addOrdinalNumberSuffix($place); break;
			case "3": $place = "<span class='fa fa-lg fa-trophy text-bronze'></span> ".addOrdinalNumberSuffix($place); break;
			case "4": $place = "<span class='fa fa-lg fa-trophy text-purple'></span> ".addOrdinalNumberSuffix($place); break;
			case "5":
			case "HM": $place = "<span class='fa fa-lg fa-trophy text-forest-green'></span> HM"; break;
			default: $place = "<span class='fa fa-lg fa-trophy text-grey'></span> ".addOrdinalNumberSuffix($place);
			}
	}

	if ($method == "4") {
		switch($place){
			case "1": $place = "<span class='fa fa-lg fa-trophy text-gold'></span> ".addOrdinalNumberSuffix($place); break;
			case "2": $place = "<span class='fa fa-lg fa-trophy text-silver'></span> ".addOrdinalNumberSuffix($place); break;
			case "3": $place = "<span class='fa fa-lg fa-trophy text-bronze'></span> ".addOrdinalNumberSuffix($place); break;
			case "4": $place = "<span class='fa fa-lg fa-trophy text-purple'></span> ".addOrdinalNumberSuffix($place); break;
			case "4": $place = "<span class='fa fa-lg fa-trophy text-forest-green'></span> ".addOrdinalNumberSuffix($place); break;
			default: $place = "<span class='fa fa-lg fa-trophy text-grey'></span> ".addOrdinalNumberSuffix($place);
		}
	}

	return $place;
}

function entry_info($id) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);
	$db_conn->where('id', $id);
	$row_entry_info = $db_conn->getOne($prefix."brewing", "brewName,brewCategory,brewCategorySort,brewSubCategory,brewStyle,brewCoBrewer,brewJudgingNumber");
	$r = $row_entry_info['brewName']."^".$row_entry_info['brewCategorySort']."^".$row_entry_info['brewSubCategory']."^".$row_entry_info['brewStyle']."^".$row_entry_info['brewCoBrewer']."^".$row_entry_info['brewCategory']."^".$row_entry_info['brewJudgingNumber'];
	return $r;
}

function get_suffix($dbTable) {
	$suffix = strrchr($dbTable, "_");
	$suffix = ltrim($suffix, "_");
	return $suffix;
}

function score_check($id,$judging_scores_db_table) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('eid', $id);
	$row_scores = $db_conn->getOne($judging_scores_db_table, "scoreEntry");

	$r = "";
	if ($row_scores) $r = $row_scores['scoreEntry'];
	return $r;
}

function minibos_check($id,$judging_scores_db_table) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);
	$db_conn->where('eid', $id);
	$row_scores = $db_conn->getOne($judging_scores_db_table, "scoreMiniBOS");

	if (($row_scores) && ($row_scores['scoreMiniBOS'] == "1")) return TRUE;
	else return FALSE;
}

function winner_check($id,$judging_scores_db_table,$judging_tables_db_table,$brewing_db_table,$method) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	/*
	if (HOSTED) $styles_db_table = "bcoem_shared_styles";
	else
	*/
	$styles_db_table = $prefix."styles";

	if ($method == 6) { // reserved for NHC admin advance
		$r = "Administrative Advance";
	}

	if ($method < 6) {

		$db_conn->where('eid', $id);
		$row_scores = $db_conn->getOne($judging_scores_db_table, "eid,scorePlace,scoreTable");

		if (($row_scores) && ($row_scores['scorePlace'] >= "1")) {

			if ($method == "0") {  // Display by Table

				$db_conn->where('id', $row_scores['scoreTable']);
				$row_table = $db_conn->getOne($judging_tables_db_table, "tableName");
				$r = display_place($row_scores['scorePlace'],1).": ".$row_table['tableName'];

			}

			if ($method == "1") {  // Display by Category

				$db_conn->where('id', $row_scores['eid']);
				$row_entry = $db_conn->getOne($brewing_db_table, "brewCategorySort,brewSubCategory");

				if ($_SESSION['prefsStyleSet'] != "BA") $r = display_place($row_scores['scorePlace'],1).": ".style_convert($row_entry['brewCategorySort'],1);

				else {

						if (is_numeric($row_entry['brewSubCategory'])) {
							$style = $_SESSION['styles']['data'][$row_entry['brewSubCategory'] - 1]['category']['name'];
							if ($style == "Hybrid/mixed Beer") $style = "Hybrid/Mixed Beer";
							elseif ($style == "European-germanic Lager") $style = "European-Germanic Lager";
							else $style = ucwords($style);
						}

						else $style = "Custom Style";

					$r = display_place($row_scores['scorePlace'],1).": ".$style;
				}

			}

			if ($method == "2") {  // Display by Sub-Category

				$db_conn->where('id', $row_scores['eid']);
				$row_entry = $db_conn->getOne($brewing_db_table, "brewCategorySort,brewCategory,brewSubCategory");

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
					$query_style = "SELECT brewStyle FROM ".$styles_db_table." WHERE (".$cascade_where.") AND brewStyleGroup=? AND brewStyleNum=?";
					$row_style = $db_conn->rawQueryOne($query_style, array_merge($cascade_params, array($row_entry['brewCategorySort'], $row_entry['brewSubCategory'])));
				}
				else {
					$query_style = "SELECT brewStyle FROM ".$styles_db_table." WHERE (brewStyleVersion=? OR brewStyleOwn='custom') AND brewStyleGroup=? AND brewStyleNum=?";
					$row_style = $db_conn->rawQueryOne($query_style, array($chosen_style_set, $row_entry['brewCategorySort'], $row_entry['brewSubCategory']));
				}

				$r = display_place($row_scores['scorePlace'],1).": ".$row_style['brewStyle']." (".$row_entry['brewCategory'].$row_entry['brewSubCategory'].")";

			}

		}

		else $r = "";
	}
	return $r;
}

function brewer_assignment($user_id,$method,$id,$dbTable,$filter,$archive="default") {

	require(CONFIG.'config.php');
	require(LANG.'language.lang.php');
	$db_conn = new MysqliDb($connection);

	if ($archive != "default") $staff_db_table = $prefix."staff_".$archive;
	else $staff_db_table = $prefix."staff";

	$totalRows_staff_check = 0;
	$assignment = "";

	$db_conn->where('uid', $user_id);
	$row_staff_check = $db_conn->getOne($staff_db_table);
	$totalRows_staff_check = $db_conn->count;

	$assignment = "";
	
	if ($totalRows_staff_check > 0) {
		if ($row_staff_check['staff_judge'] == "1") $assignment = strtolower($label_judges);
		elseif ($row_staff_check['staff_steward'] == "1") $assignment = strtolower($label_stewards);

		$r[] = "";
			switch($method) {
				case "1": //
					if ($row_staff_check['staff_organizer'] == "1") $r[] = strtolower($label_organizer);
					if ($row_staff_check['staff_judge_bos'] == "1") $r[] = "BOS";
					if ($row_staff_check['staff_judge'] == "1") $r[] = $label_judge;
					if ($row_staff_check['staff_steward'] == "1") $r[] = $label_steward;
					if ($row_staff_check['staff_staff'] == "1") $r[] = $label_staff;
				break;
				case "staff_judge": // for $filter URL variable
					if ($row_staff_check['staff_judge'] == "1") $r = "CHECKED";
					elseif ($a == "stewards") $r = "S";
					elseif ($a == "staff") $r = "X";
					elseif ($a == "bos") $r = "Y";
					else $r = "";
				break;
			}
		if (!empty($r)) $r = implode(", ",$r);
		$r = rtrim($r,", ");
		$r = ltrim($r,", ");
	}

	else $r = "";

	if ($method == "3") {
		if ($filter == "judges") $r = $label_judges;
		elseif ($filter == "stewards") $r = $label_stewards;
		elseif ($filter == "staff") $r = $label_staff;
		elseif ($filter == "bos") $r = "BOS ".$label_judges;
		else $r = "";
	}

return $r;
}

function entries_unconfirmed($user_id) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);
	$db_conn->where('brewBrewerID', $user_id);
	$db_conn->where('brewConfirmed', '0');
	$rows_entry_check = $db_conn->get($prefix."brewing", null, "id");
	$totalRows_entry_check = $db_conn->count;

	if ($totalRows_entry_check > 0)	{

		foreach ($rows_entry_check as $row_entry_check) {
			$r[] = $row_entry_check['id'];
		}

	}
	else $r = array("0");
	return $r;
}

function check_special_ingredients($style,$style_version) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);
	$style_explodies = explode("-",$style);

	/*
	if (HOSTED) $styles_db_table = "bcoem_shared_styles";
	else
	*/
	$styles_db_table = $prefix."styles";

	if ($style_version == "BJCP2025") {
		$first_character = mb_substr($style, 0, 1);
		if ($first_character == "C") $chosen_style_version = "BJCP2025";
		else $chosen_style_version = $style_version;
	}
	elseif ($style_version == "BJCP2026") {
		$first_character = mb_substr($style, 0, 1);
		if ($first_character == "M") $chosen_style_version = "BJCP2026";
		elseif ($first_character == "C") $chosen_style_version = "BJCP2025";
		else $chosen_style_version = "BJCP2021";
	}
	else $chosen_style_version = $style_version;

	// AABC2025 ships only its 16 cider styles; beer/mead styles for that set remain under
	// brewStyleVersion='AABC2022' - the plain (version OR custom) predicate below would match
	// zero rows for those, same fix pattern already used correctly in
	// includes/db/styles_special.db.php.
	if ($style_version == "AABC2025") {
		$query_brews = "SELECT brewStyleReqSpec FROM ".$styles_db_table." WHERE ((brewStyleVersion='AABC2025' AND brewStyleType='2') OR (brewStyleVersion='AABC2022' AND brewStyleType !='2') OR brewStyleOwn='custom') AND brewStyleGroup=? AND brewStyleNum=?";
		$row_brews = $db_conn->rawQueryOne($query_brews, array($style_explodies[0], $style_explodies[1]));
	}
	else {
		$query_brews = "SELECT brewStyleReqSpec FROM ".$styles_db_table." WHERE (brewStyleVersion=? OR brewStyleOwn='custom') AND brewStyleGroup=? AND brewStyleNum=?";
		$row_brews = $db_conn->rawQueryOne($query_brews, array($chosen_style_version, $style_explodies[0], $style_explodies[1]));
	}

	if ((!empty($row_brews)) && ($row_brews['brewStyleReqSpec'] == 1)) {
		
		// Execptions for some selected 2025 cider styles - BJCP2026 reuses these
		// same cider styles unchanged, so it needs this exception too.
		if ((($style_version == "BJCP2025") || ($style_version == "BJCP2026")) && (($style == "C2-C") || ($style == "C2-D") || ($style == "C4-C"))) return FALSE;
		else return TRUE;
	
	}

	else return FALSE;

}

function entries_no_special($user_id) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('brewBrewerID', $user_id);
	$db_conn->where('brewInfo', NULL, 'IS');
	$rows_entry_check = $db_conn->get($prefix."brewing", null, "brewCategorySort, brewSubCategory");

	$totalRows_entry_check = 0;

	if (!empty($rows_entry_check)) {
		$brew_style = array();
		foreach ($rows_entry_check as $row_entry_check) {
			$brew_style[] = $row_entry_check['brewCategorySort']."-".$row_entry_check['brewSubCategory'];
		}

		foreach ($brew_style as $style) {
			if (check_special_ingredients($style,$_SESSION['prefsStyleSet'])) $totalRows_entry_check += 1;
		}
	}
	
	if ($totalRows_entry_check > 0)	return TRUE;
	else return FALSE;
}

/**
 * Given a brewing row (needs brewCategorySort, brewSubCategory, brewMead1/2/3),
 * returns an array of the missing-but-required mead field KEYS for this entry's
 * CURRENT style (e.g. array("sweet")), or an empty array if nothing's missing.
 * Returns stable, language-independent keys ("carb"/"sweet"/"strength"), not
 * display text - callers map these to $label_carbonation/$label_sweetness/
 * $label_strength (already translated in every lang/*.lang.php file) themselves,
 * since this function has no language context of its own.
 * Shared by the Admin Dashboard alert, Admin Entries list, brewer's My Account page,
 * and the judge scoresheet - one detection function, not duplicated per surface.
 * Purely a data-completeness check - never used to exclude an entry from judging.
 */
function entry_missing_required_mead_info($row_brew, $style_set) {

	require_once(LIB.'process.lib.php');

	if ((empty($row_brew['brewCategorySort'])) || (empty($row_brew['brewSubCategory']))) return array();

	$style = $row_brew['brewCategorySort']."-".$row_brew['brewSubCategory'];
	$missing = array();

	if ((check_carb($style,$style_set)) && (empty($row_brew['brewMead1']))) $missing[] = "carb";
	if ((check_sweetness($style,$style_set)) && (empty($row_brew['brewMead2']))) $missing[] = "sweet";
	if ((check_mead_strength($style,$style_set)) && (empty($row_brew['brewMead3']))) $missing[] = "strength";

	return $missing;

}

/**
 * Maps entry_missing_required_mead_info()'s stable keys ("carb"/"sweet"/"strength")
 * to their translated display labels, using the already-translated $label_carbonation/
 * $label_sweetness/$label_strength globals every lang/*.lang.php file defines. Returns
 * a "/"-joined string ready to drop into a "Missing %s" message, in the same order
 * entry_missing_required_mead_info() returns them.
 */
function mead_missing_label_list($missing_keys) {

	global $label_carbonation, $label_sweetness, $label_strength;

	$labels = array();

	foreach ($missing_keys as $missing_key) {
		if ($missing_key == "carb") $labels[] = $label_carbonation;
		elseif ($missing_key == "sweet") $labels[] = $label_sweetness;
		elseif ($missing_key == "strength") $labels[] = $label_strength;
	}

	return implode("/",$labels);

}

/**
 * Aggregate count of DISTINCT entries with at least one missing-but-required mead
 * field (e.g. an entry submitted before BJCP2026 made mead Sweetness required),
 * for the Admin Dashboard alert. Same naive per-entry scan as entries_no_special()
 * above - not optimized for very large entry counts, but consistent with this
 * file's existing convention for this kind of check.
 */
function count_entries_missing_required_mead_info() {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$rows_entry_check = $db_conn->get($prefix."brewing", null, "brewCategorySort, brewSubCategory, brewMead1, brewMead2, brewMead3");
	$totalRows_entry_check = $db_conn->count;

	$count = 0;

	if ($totalRows_entry_check > 0) {
		foreach ($rows_entry_check as $row_entry_check) {
			if (!empty(entry_missing_required_mead_info($row_entry_check, $_SESSION['prefsStyleSet']))) $count += 1;
		}
	}

	return $count;

}

function data_integrity_check() {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$errors = 0;
	
	$query_missing_emails = "UPDATE ".$prefix."brewer SET brewerEmail = ( SELECT user_name FROM ".$prefix."users WHERE ".$prefix."users.id = ".$prefix."brewer.uid ) WHERE brewerEmail IS NULL OR brewerEmail = ''";
	$missing_emails = $db_conn->rawQuery($query_missing_emails);

	// Match user emails against the record in the brewer table,
	// Compare user's id against uid,
	// If no match, replace uid with user's id

	$rows_user_check = $db_conn->get($prefix."users", null, "id,user_name");

	foreach ($rows_user_check as $row_user_check) {

		// Get Brewer Info
		$db_conn->where('brewerEmail', $row_user_check['user_name']);
		$row_brewer = $db_conn->getOne($prefix."brewer", "id,uid,brewerEmail,brewerFirstName,brewerLastname");
		$totalRows_brewer = $db_conn->count;

		// Check to see if info is matching up. If not...
		if (($row_brewer['brewerEmail'] == $row_user_check['user_name']) && ($row_brewer['uid'] != $row_user_check['id']) && ($totalRows_brewer == 1)) {

			// Update to the correct uid
			$update_table = $prefix."brewer";
			$data = array('uid' => $row_user_check['id']);
			$db_conn->where ('id', $row_brewer['id']);
			$result = $db_conn->update ($update_table, $data);
			if (!$result) $errors += 1;

			// Change all associated entries to the correct uid (brewBrewerID row) in the "brewing" table
			$db_conn->where('brewBrewerLastName', $row_brewer['brewerLastName']);
			$db_conn->where('brewBrewerFirstName', $row_brewer['brewerLastName']);
			$rows_brewer_entries = $db_conn->get($prefix."brewing", null, "id");
			$totalRows_brewer_entries = $db_conn->count;

			if ($totalRows_brewer_entries > 0) {

				foreach ($rows_brewer_entries as $row_brewer_entries) {

					$update_table = $prefix."brewing";
					$data = array('brewBrewerID' => $row_user_check['id']);
					$db_conn->where ('id', $row_brewer_entries['id']);
					$result = $db_conn->update ($update_table, $data);
					if (!$result) $errors += 1;

				}

			}

		} // end if (($row_brewer['brewerEmail'] == $row_user_check['user_name']) && ($row_brewer['uid'] != $row_user_check['id']) && ($totalRows_brewer == 1))


		// Delete user record if no record of the user's extended information is found in the "brewer" table
		if ($totalRows_brewer == 0) {

			$update_table = $prefix."users";
			$db_conn->where ('id', $row_user_check['id']);
			$result = $db_conn->delete ($update_table);
			if (!$result) $errors += 1;

			$update_table = $prefix."brewing";
			$db_conn->where ('brewBrewerID', $row_user_check['id']);
			$result = $db_conn->delete ($update_table);
			if (!$result) $errors += 1;

		} // end if ($totalRows_brewer == 0)

	}

	// Check if there are "blank" entries. If so, delete.
	$db_conn->where("(brewStyle IS NULL OR brewStyle = '')");
	$db_conn->where("(brewCategory IS NULL OR brewCategory = '')");
	$db_conn->where("(brewCategorySort IS NULL OR brewCategorySort = '')");
	$db_conn->where("(brewBrewerID IS NULL OR brewBrewerID = '')");
	$rows_blank = $db_conn->get($prefix."brewing", null, "id");
	$totalRows_blank = $db_conn->count;

	if ($totalRows_blank > 0) {

		foreach ($rows_blank as $row_blank) {

			$update_table = $prefix."brewing";
			$db_conn->where ('id', $row_blank['id']);
			$result = $db_conn->delete ($update_table);
			if (!$result) $errors += 1;

		}

	}

	// Check if there are "blanks" in the brewer table. If so, delete.
	$db_conn->where("(brewerFirstName IS NULL OR brewerFirstName = '')");
	$db_conn->where("(brewerLastName IS NULL OR brewerLastName = '')");
	$rows_blank1 = $db_conn->get($prefix."brewer", null, "id");
	$totalRows_blank1 = $db_conn->count;

	if ($totalRows_blank1 > 0) {

		foreach ($rows_blank1 as $row_blank1) {

			$update_table = $prefix."brewer";
			$db_conn->where ('id', $row_blank1['id']);
			$result = $db_conn->delete ($update_table);
			if (!$result) $errors += 1;

		}

	}

	// Look for duplicate entries in the judging_scores table
	$rows_judging_duplicates = $db_conn->get($prefix."judging_scores", null, "eid");
	$totalRows_judging_duplicates = $db_conn->count;

	if ($totalRows_judging_duplicates > 2) {

		foreach ($rows_judging_duplicates as $row_judging_duplicates) {
			$a[] = $row_judging_duplicates['eid'];
		}

		foreach ($a as $eid) {

			$db_conn->where('eid', $eid);
			$row_duplicates = $db_conn->getOne($prefix."judging_scores", "id");
			$totalRows_duplicates = $db_conn->count;

			if ($totalRows_duplicates > 1) {

				for($i=1; $i<$totalRows_duplicates; $i++) {

					$db_conn->where('eid', $eid);
					$row_duplicate = $db_conn->getOne($prefix."judging_scores", "id");

					$update_table = $prefix."judging_scores";
					$db_conn->where ('id', $row_duplicate['id']);
					$result = $db_conn->delete ($update_table);
					if (!$result) $errors += 1;

				}

			}

		}

	}

	if ($_SESSION['prefsAutoPurge'] == 1) {
		purge_entries("unconfirmed", 1);
		purge_entries("special", 1);
	}

	$update_table = $prefix."bcoem_sys";
	$data = array('data_check' => date('Y-m-d H:i:s', time()));
	$db_conn->where ('id', 1);
	$result = $db_conn->update ($update_table, $data);
	if (!$result) $errors += 1;

	if ($errors > 0) return FALSE;
	else return TRUE;

} // END function


function readable_number($a){

// http://www.iamcal.com/publish/articles/php/readable_numbers/

	$bits_a = array("thousand", "million", "billion", "trillion", "quadrillion");
	$bits_b = array("ten", "twenty", "thirty", "forty", "fifty", "sixty", "seventy", "eighty", "ninety");
	$bits_c = array("one", "two", "three", "four", "five", "six", "seven", "eight", "nine", "ten", "eleven", "twelve", "thirteen", "fourteen", "fifteen", "sixteen", "seventeen", "eighteen", "nineteen");

	if ($a == 0){
		return 'zero';
	}

	$out = ($a < 0) ? 'minus ' : '';

	$a = abs($a);

	for($i=count($bits_a); $i>0; $i--) {
		$p = pow(1000, $i);
		if ($a > $p){
			$b = floor($a/$p);
			$a -= $p * $b;
			$out .= readable_number($b).' '.$bits_a[$i-1];
			$out .= (($a)?', ':'');
		}
	}

	if ($a > 100){
		$b = floor($a/100);
		$a -= 100 * $b;
		$out .= readable_number($b).' hundred'.(($a)?' and ':' ');
	}

	if ($a >= 20){
		$b = floor($a/10);
		$a -= 10 * $b;
		$out .= $bits_b[$b-1].' ';
	}

	if ($a) {
		$out .= $bits_c[$a-1];
	}

	return $out;
}

function winner_method($type,$output_type) {

	require(LANG.'language.lang.php');

	$output = "";

	if ($output_type == 1) {
		switch ($type) {
			case 0: $output = $label_by_table; break;
			case 1: $output = $label_by_category; break;
			case 3: $output = $label_by_subcategory; break;
		}
	}

	if ($output_type == 2) {
		switch ($type) {
			case 0: $output = sprintf("<p>%s</p>",$winners_text_002); break;
			case 1: $output = sprintf("<p>%s</p>",$winners_text_003); break;
			case 3: $output = sprintf("<p>%s</p>",$winners_text_004); break;
		}
	}

	return $output;
}


function table_exists($table_name, $bypass_cache = false) {
	// Cached per request/table name - this function is called very heavily (once per
	// style per judging table on the results/winners pages, among others) and table
	// existence never changes within a request except immediately before a DROP TABLE,
	// which always checks-then-drops rather than re-checking afterward - or right after
	// a CREATE TABLE run earlier in the same request (e.g. run_update.php creating
	// {prefix}style_sets_imported and then re-checking it later in the same pass to
	// decide whether to ALTER it) - pass $bypass_cache=true there so the stale
	// "didn't exist yet" result isn't reused after the table's just been created.
	static $cache = array();

	require(CONFIG.'config.php');

	$cache_key = $database.'|'.$table_name;
	if ((!$bypass_cache) && (isset($cache[$cache_key]))) return $cache[$cache_key];

	$db_conn = new MysqliDb($connection);
	// Queries information_schema rather than SHOW TABLES - some MySQL/MariaDB
	// versions don't support preparing SHOW statements at all (bound params or
	// not), and MysqliDb always prepares queries, so a SHOW-based check can fail
	// outright on those servers.
	$db_conn->where('table_schema', $database);
	$db_conn->where('table_name', $table_name);
	$row_log = $db_conn->getOne('information_schema.tables', 'COUNT(*) AS count');
	$cache[$cache_key] = ($row_log['count'] > 0);
	return $cache[$cache_key];
}

function judge_assignment($uid, $loc_id) {
	// Get judge table assignments by locations
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$query_judge_assignment = "SELECT assignTable,assignRoles,assignFlight,assignRound,tableName,tableNumber FROM ".$prefix."judging_assignments"." a JOIN ".$prefix."judging_tables"." t on t.id = a.assignTable WHERE a.bid=? AND a.assignLocation=?";
	$row_judge_assignment = $db_conn->rawQueryOne($query_judge_assignment, array($uid, $loc_id));
	//$totalRows_table_assignments = mysqli_num_rows($table_assignments);

	return $row_judge_assignment;
}

/**
 * Returns the other judges sharing $uid's team (judging_assignments.assignTeam)
 * at a given table/round, excluding $uid. Empty array if $uid has no team set
 * there, or no one else shares it. Shared by eval/dashboard.eval.php (the
 * judge-facing "your teammate(s)" display) and table_assignments() below (the
 * table-assignment notification email) so the teammate lookup isn't duplicated.
 */
function get_teammates($uid, $assignTable, $round) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$teammates = array();

	$db_conn->where('bid', $uid);
	$db_conn->where('assignTable', $assignTable);
	$db_conn->where('assignRound', $round);
	$db_conn->where('assignment', 'J');
	$row_self = $db_conn->getOne($prefix."judging_assignments", "assignTeam");

	if ((!$row_self) || (empty($row_self['assignTeam']))) return $teammates;

	$query_teammates = "SELECT b.brewerFirstName, b.brewerLastName FROM ".$prefix."brewer"." b, ".$prefix."judging_assignments"." a WHERE a.assignTable = ? AND a.assignRound = ? AND a.assignTeam = ? AND a.assignment = 'J' AND a.bid != ? AND b.uid = a.bid ORDER BY b.brewerLastName ASC, b.brewerFirstName ASC";
	$teammates = $db_conn->rawQuery($query_teammates, array($assignTable, $round, $row_self['assignTeam'], $uid));

	return $teammates;

}

/**
 * Returns the print-legible, color/greyscale-distinguishable text-color class
 * (defined in css/common.css) for a given judging_assignments.assignTeam value,
 * or "" if $team doesn't map to one. Shared by output/table_cards.output.php
 * and output/assignments.output.php so the Team 1-10 -> color mapping lives in
 * one place.
 */
function team_color_class($team) {

	$colors = array(
		"1" => "text-grey",
		"2" => "text-purple",
		"3" => "text-team-blue",
		"4" => "text-team-crimson",
		"5" => "text-team-teal",
		"6" => "text-forest-green",
		"7" => "text-team-magenta",
		"8" => "text-orange",
		"9" => "text-amber",
		"10" => "text-yellow"
	);

	return $colors[$team] ?? "";

}

function table_assignments($uid,$method,$time_zone,$date_format,$time_format,$method2,$label_table="Table") {

	// $uid is clobbered to "default" below - require(LANG.'language.lang.php')
	// pulls in includes/url_variables.inc.php, which unconditionally sets
	// $uid = "default" (a URL-GET-derived default, not a real brewer id), and
	// require() inside a function shares that function's scope. Capture the
	// real parameter now so get_teammates() below gets the actual caller.
	$uid_param = $uid;

	// Gather and output the judging or stewarding assignments for a user
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	if ($method2 == 2) $output = array();
	else $output = "";

	$db_conn->where('bid', $uid);
	$db_conn->where('assignment', $method);
	$db_conn->orderBy('assignTable', 'ASC');
	$rows_table_assignments = $db_conn->get($prefix."judging_assignments", null, "assignTable,assignRoles,assignFlight,assignRound,assignTeam");
	$row_table_assignments = ($rows_table_assignments && count($rows_table_assignments) > 0) ? $rows_table_assignments[0] : null;
	$totalRows_table_assignments = $db_conn->count;

	if (($row_table_assignments) && ($totalRows_table_assignments > 0)) {

		require(LANG.'language.lang.php');

		foreach ($rows_table_assignments as $row_table_assignments) {
			
			$table_info = explode("^",get_table_info(1,"basic",$row_table_assignments['assignTable'],"default","default"));
			$location = "";
			if (isset($table_info[2])) $location = explode("^",get_table_info($table_info[2],"location",$row_table_assignments['assignTable'],"default","default"));

			// Make sure the location name is available.
			if ((!empty($location)) && (isset($location[2]))) {

				if (!empty($row_table_assignments['assignRoles'])) {
					$hj = "<span class=\"text-primary\"><i class=\"fa fa-gavel\"></i> ".$label_head_judge."</span>";
					$tl = "<span class=\"text-purple\"><i class=\"fa fa-star\"></i> Team Lead</span>";
					$mbos = "<span class=\"text-success\"><i class=\"fa fa-trophy\"></i> ".$label_mini_bos_judge."</span>";
					$role_replace1 = array("HJ","TL","MBOS",", ");
					$role_replace2 = array($hj,$tl,$mbos,"&nbsp;&nbsp;&nbsp;");
					$role = str_replace($role_replace1,$role_replace2,$row_table_assignments['assignRoles']);
				}

				if ($method2 == 0) {
				    $output .= "\t\t<tr>\n";
					$output .= "\t\t\t<td>".$location[2];
					if (!empty($location[3]) && ($location[4] == "1")) $output .= "<br><em><small>".$location[3]."</small></em>";
					$output .= "\t\t\t</td>\n";
					$output .= "\t\t\t<td>";
					$output .= getTimeZoneDateTime($time_zone, $location[0], $date_format,  $time_format, "short", "date-time");
					if (!empty($location[1])) $output .= " - ".getTimeZoneDateTime($time_zone, $location[1], $date_format,  $time_format, "short", "date-time");
					$output .= "</td>\n";
					$output .= "\t\t\t<td>";
					$output .= sprintf("%s %s - %s",$label_table,$table_info[0],$table_info[1]);
					if ($_SESSION['jPrefsQueued'] == "N") {
						$output .= "<br>".$label_round." ".$row_table_assignments['assignFlight'].", ".$label_flight." ".$row_table_assignments['assignFlight'];
					}
					if (!empty($row_table_assignments['assignRoles'])) $output .= "<br>".$role;
					if (($method == "J") && (!empty($row_table_assignments['assignTeam']))) {
						$teammates = get_teammates($uid_param, $row_table_assignments['assignTable'], $row_table_assignments['assignRound']);
						if (!empty($teammates)) {
							$teammate_names = array();
							foreach ($teammates as $row_teammate) {
								$teammate_names[] = $row_teammate['brewerFirstName']." ".$row_teammate['brewerLastName'];
							}
							$output .= "<br>Teammate(s): ".implode(", ", $teammate_names);
						}
					}
					$output .= "</td>\n";
					// $output .= "\t\t\t<td></td>\n";
					$output .= "\t\t</tr>\n";
				}

				elseif ($method2 == 1) {
					if ((isset($table_info[0])) && (isset($table_info[1])) && (isset($table_info[3]))) {
						if ($method == "J") $output .= $table_info[0]." - <a href='".$base_url."index.php?section=admin&amp;action=assign&amp;go=judging_tables&amp;filter=judges&id=".$table_info[3]."' data-toggle=\"tooltip\" title='Assign/Unassign Judges to Table ".$table_info[0]." - ".$table_info[1]."'>".$table_info[1]."</a>,&nbsp;";
						if ($method == "S") $output .= "<a href='".$base_url."index.php?section=admin&amp;action=assign&amp;go=judging_tables&amp;filter=stewards&id=".$table_info[3]."' data-toggle=\"tooltip\" title='Assign/Unassign Stewards to Table ".$table_info[0]." - ".$table_info[1]."'>".$table_info[0]." - ".$table_info[1]."</a>,&nbsp;";
					}
				}

				elseif ($method2 == 2) {
					if (isset($table_info[3])) $output[] = $table_info[3];
					else $output[] = "";
				}

				elseif ($method2 == 3) {
					$output .= "\t\t<tr>\n";
					$output .= "\t\t\t<td>".$location[2];
					if (!empty($location[3]) && ($location[4] == "1")) $output .= "<br><em><small>".$location[3]."</small></em>";
					$output .= "\t\t\t</td>";
					$output .= "\t\t\t<td>";
					$output .= getTimeZoneDateTime($time_zone, $location[0], $date_format,  $time_format, "short", "date-time");
					if (!empty($location[1])) $output .= " - ".getTimeZoneDateTime($time_zone, $location[1], $date_format,  $time_format, "short", "date-time");
					$output .= "</td>\n";
					$output .= "\t\t\t<td>";
					$output .= sprintf("<a href=\"#table%s\">%s %s - %s</a>",$table_info[3],$label_table,$table_info[0],$table_info[1]);
					if ($_SESSION['jPrefsQueued'] == "N") {
						$output .= "<br>".$label_round." ".$row_table_assignments['assignFlight'].", ".$label_flight." ".$row_table_assignments['assignFlight'];
					}
					if (!empty($row_table_assignments['assignRoles'])) $output .= "<br>".$role;
					$output .= "</td>\n";
					$output .= "\t\t</tr>\n";
				}

				else {
					if (!empty($location)) {
						$output .= "\t\t\t<td>".$location[2]."</td>\n";
						$output .= "\t\t\t<td>".getTimeZoneDateTime($time_zone, $location[0], $date_format,  $time_format, "long", "date-time")."</td>\n";
						$output .= sprintf("\t\t\t<td>%s %s - %s</td>\n",$label_table,$table_info[0],$table_info[1]);
						$output .= "\t\t</tr>\n";
					}
				}

			}

		}

	}

	//if (($totalRows_table_assignments == 0) && ($method2 == "1")) $output_extend = "No assignment(s)";
	if ($method2 == 2) $output = array_unique($output);
	return $output;

}

function available_at_location($location,$role,$round) {
	// Returns the number of judges available per location/date
	// Takes into account assignments in the judging_assignments table
	// and returns a total number available less those who have been
	// assigned to the location and round.
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	if ($role == "judges") {
		$db_conn->where('brewerJudgeLocation IS NOT NULL');
		$rows_available = $db_conn->get($prefix."brewer", null, "brewerJudgeLocation");
	}
	if ($role == "stewards") {
		$db_conn->where('brewerStewardLocation IS NOT NULL');
		$rows_available = $db_conn->get($prefix."brewer", null, "brewerStewardLocation");
	}
	$totalRows_available = $db_conn->count;

	$return = 0;

	if ($totalRows_available > 0) {

		foreach ($rows_available as $row_available) {
			if ($role == "judges") $available_location = explode(",",$row_available['brewerJudgeLocation']);
			if ($role == "stewards") $available_location =  explode(",",$row_available['brewerStewardLocation']);
			if (in_array("Y-".$location,$available_location)) $return += 1;
		}

	}

	return $return;
}

function str_osplit($string, $offset){
	return isset($string[$offset]) ? array(substr($string, 0, $offset), substr($string, $offset)) : false;
 }

function readable_judging_number($style,$number) {

	if (strlen($number) == 5) {
		$judging_number = str_osplit($number, 2);
		return sprintf("%06s",$judging_number[0]."-".$judging_number[1]);
	}

	if (strlen($number) == 4) {
		$judging_number = str_osplit($number, 1);
		return sprintf("%06s",$judging_number[0]."-".$judging_number[1]);
	}

	else {
		return sprintf("%06s",$number);
	}
}

function dropoff_location($input) {
	require(CONFIG.'config.php');
	require(LANG.'language.lang.php');
	$db_conn = new MysqliDb($connection);
	$db_conn->where('id', $input);
	$row_dropoff = $db_conn->getOne($prefix."drop_off", "dropLocationName");
	if ($input == 0) return $label_shipping_entries;
	elseif (($input > 0) && ($input < 999))	return $row_dropoff['dropLocationName'];
	else return $brewer_text_005;
}

function judge_steward_availability($input,$method,$prefix) {

	require(LANG.'language.lang.php');

	$return = "";

	if (($input == "Y-") || ($input == "")) {
		if ($method == "1") $return = strtolower(ucfirst($label_no_availability));
	}
	
	else {

		$a = explode(",",$input);

		foreach ($a as $value) {
			
			$b = explode("-",$value);

			if ($b[0] == "Y") {
			
				require(CONFIG.'config.php');
				$db_conn = new MysqliDb($connection);

				$db_conn->where('id', $b[1]);
				$row_location = $db_conn->getOne($prefix."judging_locations", "judgingLocName,judgingLocType");

				if ($method == "1") $location_name = $row_location['judgingLocName'];
				else $location_name = html_entity_decode($row_location['judgingLocName']);

				if ($method == 3) {

					if ((!empty($row_location['judgingLocName'])) && ($row_location['judgingLocType'] == 2)) {

						$return .= $location_name." ";
						$return .= "^";
					
					}

				}

				else {

					if ((!empty($row_location['judgingLocName'])) && ($row_location['judgingLocType'] < 2)) {

						$return .= $location_name." ";
						$return .= "^";
					
					}

				}

			}

		}

	}

	$return = rtrim($return,"^");

	if ($method == "1") $return = str_replace("^", "<br>", $return);
	if (($method == "2") || ($method == "3")) $return = str_replace("^", " | ", $return);
	else $return = str_replace("^", " ", $return);

	return $return;
}

function judge_entries($uid,$method) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);
	$db_conn->where('brewBrewerID', $uid);
	$db_conn->orderBy('brewCategorySort', 'ASC');
	$rows_judge_entries = $db_conn->get($prefix."brewing", null, "brewStyle, brewCategory, brewSubCategory, brewCategorySort");
	$totalRows_judge_entries = $db_conn->count;

	if ($totalRows_judge_entries > 0) {
		foreach ($rows_judge_entries as $row_judge_entries) {

			// brewStyle is purify()-only (no sterilize()) - safe as the link's text content
			// but needs h() in the title="..." attribute, or a literal " breaks the tag.
			if ($_SESSION['style_set_no_numbering']) {
				if ($method == 1) $entries[] = "<a href=\"".$base_url."index.php?section=admin&amp;go=entries&amp;filter=".$row_judge_entries['brewCategorySort']."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"View the ".h($row_judge_entries['brewStyle'])." Entries\">".$row_judge_entries['brewStyle']."</a>";
				else $entries[] = $row_judge_entries['brewStyle'];
			}

			else {
				if ($method == 1) $entries[] = "<a href=\"".$base_url."index.php?section=admin&amp;go=entries&amp;filter=".$row_judge_entries['brewCategorySort']."\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"View the ".h($row_judge_entries['brewStyle'])." Entries\">".$row_judge_entries['brewCategory'].$row_judge_entries['brewSubCategory']."</a>";
				else $entries[] = $row_judge_entries['brewCategory'].$row_judge_entries['brewSubCategory'];
			}

		}
		$return = implode(", ",$entries);
		$return = rtrim($return,", ");
	}
	else $return = "";
	return $return;
}

function judging_winner_display($display_date) {
	if (time() > $display_date) return TRUE;
	else return FALSE;
}

function format_phone_us($phone = '', $convert = true, $trim = true) {
	// If we have not entered a phone number just return empty
	if (empty($phone)) {
		return false;
	}

	// Strip out any extra characters that we do not need only keep letters and numbers
	$phone = preg_replace("/[^0-9A-Za-z]/", "", $phone);
	// Keep original phone in case of problems later on but without special characters
	$OriginalPhone = $phone;

	// If we have a number longer than 11 digits cut the string down to only 11
	// This is also only ran if we want to limit only to 11 characters
	if ($trim == true && strlen($phone)>11) {
		$phone = substr($phone, 0, 11);
	}

	// Do we want to convert phone numbers with letters to their number equivalent?
	// Samples are: 1-800-TERMINIX, 1-800-FLOWERS, 1-800-Petmeds
	if ($convert == true && !is_numeric($phone)) {
		$replace = array('2'=>array('a','b','c'),
						 '3'=>array('d','e','f'),
						 '4'=>array('g','h','i'),
						 '5'=>array('j','k','l'),
						 '6'=>array('m','n','o'),
						 '7'=>array('p','q','r','s'),
						 '8'=>array('t','u','v'),
						 '9'=>array('w','x','y','z'));

		// Replace each letter with a number
		// Notice this is case insensitive with the str_ireplace instead of str_replace
		foreach($replace as $digit=>$letters) {
			$phone = str_ireplace($letters, $digit, $phone);
		}
	}

	$length = strlen($phone);
	// Perform phone number formatting here
	switch ($length) {
		case 7:
			// Format: xxx-xxxx
			return preg_replace("/([0-9a-zA-Z]{3})([0-9a-zA-Z]{4})/", "$1-$2", $phone);
		case 10:
			// Format: (xxx) xxx-xxxx
			return preg_replace("/([0-9a-zA-Z]{3})([0-9a-zA-Z]{3})([0-9a-zA-Z]{4})/", "($1) $2-$3", $phone);
		case 11:
			// Format: x(xxx) xxx-xxxx
			return preg_replace("/([0-9a-zA-Z]{1})([0-9a-zA-Z]{3})([0-9a-zA-Z]{3})([0-9a-zA-Z]{4})/", "$1($2) $3-$4", $phone);
		default:
			// Return original phone if not 7, 10 or 11 digits long
			return $OriginalPhone;
	}

}

function check_judging_flights() {
	// Checks if the count of received entries is the same as the count in judging_flights table
	// If so, return TRUE
	// If not, return FALSE

	include (CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$row_check_tables = $db_conn->getOne($prefix."judging_tables", "COUNT(*) AS 'count'");

	$db_conn->where('brewReceived', '1');
	$row_check_received = $db_conn->getOne($prefix."brewing", "COUNT(*) AS 'count'");

	$row_check_flights = $db_conn->getOne($prefix."judging_flights", "COUNT(*) AS 'count'");

	if (($row_check_received['count'] > 0) && ($row_check_flights['count'] > 0) && ($row_check_tables['count'] > 0) && ($row_check_received['count'] == $row_check_flights['count'])) return TRUE;
	if (($row_check_received['count'] > 0) && ($row_check_flights['count'] > 0) && ($row_check_tables['count'] > 0) && ($row_check_received['count'] != $row_check_flights['count'])) return FALSE;

}

function get_archive_count($table) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);
	// $table is already fully prefixed by callers, so get()/getOne() can't be used here
	// (they'd prepend the table prefix a second time). COUNT(*) FROM a dynamic table name
	// also can't bind the identifier as a parameter, so it's allow-listed to word characters
	// since callers may pass request-derived values.
	$table = preg_replace("/[^a-zA-Z0-9_]+/", "", $table);
	// rawQueryOne() throws (rather than returning null) when the target table doesn't exist -
	// mysqli_prepare() fails at prepare time for an unknown table, before any row-level error
	// handling applies. Checked unconditionally here too, regardless of whether the caller
	// already did, so a stale/partially-cleaned-up archive can't crash the request.
	if (!table_exists($table)) return 0;
	$row_archive_count = $db_conn->rawQueryOne("SELECT COUNT(*) as 'count' FROM `$table`");
	return $row_archive_count['count'];
}

function number_pad($number,$n) {
	return str_pad((int) $number,$n,"0",STR_PAD_LEFT);
}

function open_or_closed($now,$date1,$date2) {

	$output = 0;

	if ((isset($date1)) && (isset($date2))) {

		// First date has not passed yet
		if ($now < $date1) $output = 0;

		// First date has passed, but second has not
		if (($now >= $date1) && ($now < $date2)) $output = 1;

		// Both dates have passed
		if ($now > $date2) $output = 2;

	}

	return $output;

}

/**
 * Earliest/latest dates across all real judging sessions (judgingLocType <= 1, excludes
 * type-2 non-judging/staff locations), used to keep the Judging Open/Close window
 * (jPrefsJudgingOpen/jPrefsJudgingClosed) in sync with actual session dates. Shared by
 * process_dates.inc.php and process_judging_preferences.inc.php so they can't diverge.
 * See issue #1607.
 */
function get_judging_session_date_range($prefix) {

	global $db_conn;

	$judging_dates = array();
	$db_conn->where('judgingLocType', '1', '<=');
	$rows = $db_conn->get($prefix."judging_locations", null, "id, judgingDate, judgingDateEnd");

	foreach ($rows as $row) {
		if (!empty($row['judgingDate'])) $judging_dates[] = $row['judgingDate'];
		if (!empty($row['judgingDateEnd'])) $judging_dates[] = $row['judgingDateEnd'];
	}

	if (empty($judging_dates)) return array('earliest' => "", 'latest' => "");

	$earliest = min($judging_dates);
	$latest_candidate = max($judging_dates);
	$latest = ($latest_candidate > $earliest) ? $latest_candidate : "";

	return array('earliest' => $earliest, 'latest' => $latest);

}

/**
 * Widens a posted Judging Open/Close window to encompass known judging session dates,
 * rather than saving a value that leaves a real session outside the window (see issue
 * #1607). $posted_open/$posted_close must already be converted to epoch (or "" if not
 * posted/blank) by the caller - this function only ever compares epoch ints, it never
 * reads $_POST itself, so it can't silently reintroduce the int-vs-formatted-date-string
 * comparison bug this replaced.
 */
function widen_judging_prefs_window($posted_open, $posted_close, $earliest, $latest, $timezone_prefs) {

	if ($posted_open !== "") {

		if (empty($earliest)) $jPrefsJudgingOpen = $posted_open;

		else {
			if ($earliest > $posted_open) $jPrefsJudgingOpen = $posted_open;
			else $jPrefsJudgingOpen = $earliest;
		}

	}

	else {

		if (empty($earliest)) {
			$date = new DateTime('today 00:00:00', new DateTimeZone($timezone_prefs));
			$jPrefsJudgingOpen = $date->getTimestamp();
		}

		else $jPrefsJudgingOpen = $earliest;

	}

	if ($posted_close !== "") {

		if (empty($latest)) $jPrefsJudgingClosed = $posted_close;

		else {
			if ($latest < $posted_close) $jPrefsJudgingClosed = $posted_close;
			else $jPrefsJudgingClosed = $latest;
		}

	}

	else {

		if (empty($latest)) {

			if ($posted_open !== "") $jPrefsJudgingClosed = $posted_open + 86400;
			elseif (!empty($earliest)) $jPrefsJudgingClosed = $earliest + 86400;

			else {
				$date = new DateTime('tomorrow 00:00:00', new DateTimeZone($timezone_prefs));
				$jPrefsJudgingClosed = $date->getTimestamp();
			}

		}

		else $jPrefsJudgingClosed = $latest;

	}

	return array($jPrefsJudgingOpen, $jPrefsJudgingClosed);

}

/**
 * Widens the saved Judging Open/Close window (if needed) to encompass one judging
 * session's own dates - called after a session is added/edited, so the window stays in
 * sync even when a session is created after the window was last saved (the gap issue
 * #1607 was actually about). Never invents an end date for a start-only session, matching
 * how open-ended sessions are already treated as "never closes" elsewhere in this app.
 */
function sync_judging_prefs_to_session($prefix, $session_start, $session_end) {

	global $db_conn;

	if ((empty($session_start)) && (empty($session_end))) return;

	$row_prefs = $db_conn->getOne($prefix."judging_preferences", "jPrefsJudgingOpen, jPrefsJudgingClosed");
	if (!$row_prefs) return;

	$data = array();

	if ((!empty($session_start)) && ((empty($row_prefs['jPrefsJudgingOpen'])) || ($session_start < $row_prefs['jPrefsJudgingOpen']))) {
		$data['jPrefsJudgingOpen'] = $session_start;
	}

	if ((!empty($session_end)) && ((empty($row_prefs['jPrefsJudgingClosed'])) || ($session_end > $row_prefs['jPrefsJudgingClosed']))) {
		$data['jPrefsJudgingClosed'] = $session_end;
	}

	if (!empty($data)) {
		$db_conn->where('id', 1);
		$db_conn->update($prefix."judging_preferences", $data);
		foreach ($data as $key => $value) $_SESSION[$key] = $value;
	}

}

function limit_subcategory($style,$pref_num,$pref_exception_sub_num,$pref_exception_sub_array,$uid) {

	/**
	 * @param $style = Style category and subcategory number
	 * @param $pref_num = Subcategory limit number from preferences
	 * @param $pref_exception_sub_num = The entry limit of EXCEPTED subcategories
	 * @param $pref_exception_sub_array = Array of EXCEPTED subcategories
	 */

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	/*
	if (HOSTED) $styles_db_table = "bcoem_shared_styles";
	else
	*/
	$styles_db_table = $prefix."styles";

	$limit_reached = FALSE;
	$style_break = explode("-",$style);
	$pref_exception_sub_array = explode(",",$pref_exception_sub_array);

	// Check if first character is "C", "M", or "P" for ciders, meads, and provisional styles
    if (preg_match("/[C,M,P,L]/", $style_break[0])) $style_num = $style_break[0];
	elseif ($style_break[0] <= 9) $style_num = sprintf('%02d',$style_break[0]);
	else $style_num = $style_break[0];

	if ($_SESSION['prefsStyleSet'] == "BJCP2025") {
	    $first_character = mb_substr($style_break[0], 0, 1);
	    if ($first_character == "C") $chosen_style_set = "BJCP2025";
	    else $chosen_style_set = "BJCP2021";
	}

	elseif ($_SESSION['prefsStyleSet'] == "BJCP2026") {
	    $first_character = mb_substr($style_break[0], 0, 1);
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
		$row_style = $db_conn->rawQueryOne($query_style, array_merge($cascade_params, array($style_num, $style_break[1])));
	}
	else {
		$query_style = "SELECT id FROM ".$styles_db_table." WHERE (brewStyleVersion=? OR brewStyleOwn='custom') AND brewStyleGroup=? AND brewStyleNum=?";
		$row_style = $db_conn->rawQueryOne($query_style, array($chosen_style_set, $style_num, $style_break[1]));
	}

	$style_id = "";
	if ($row_style) $style_id = $row_style['id'];

	// BA Styles
	if ($_SESSION['style_set_no_numbering']) {
		$db_conn->where('brewBrewerID', $uid);
		$db_conn->where('brewSubCategory', $style_break[1]);
		$row_check = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");
	}

	// Others
	else {
		$db_conn->where('brewBrewerID', $uid);
		$db_conn->where('brewCategorySort', $style_num);
		$db_conn->where('brewSubCategory', $style_break[1]);
		$row_check = $db_conn->getOne($prefix."brewing", "COUNT(*) as 'count'");
	}

	if ($row_check['count'] >= $pref_num) $limit_reached = TRUE;

	// Check for exceptions
	if (($limit_reached) && (!empty($pref_exception_sub_array))) {
		if (in_array($style_id,$pref_exception_sub_array)) {
			// if so, check if the amount in the DB is greater than or equal to the "excepted" limit number
			if ((!empty($pref_exception_sub_num)) && (($row_check['count'] >= $pref_exception_sub_num))) $limit_reached = TRUE;
			else $limit_reached = FALSE;
		}
	}

	return $limit_reached;
}

function user_check($user_name) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$return = "";

	$db_conn->where('user_name', $user_name);
	$row_userCheck = $db_conn->getOne($prefix."users");
	$totalRows_userCheck = $db_conn->count;

	if (!empty($row_userCheck)) $return = $totalRows_userCheck."^".$row_userCheck['userQuestion']."^".$row_userCheck['id'];

	return $return;

}

function judging_location_info($id) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('id', $id);
	$row_judging_loc3 = $db_conn->getOne($prefix."judging_locations");
	$totalRows_judging_loc3 = $db_conn->count;

	$return = array();
	
	if ($totalRows_judging_loc3 > 0) {
		
		$return[0] = $totalRows_judging_loc3;
		$return[1] = $row_judging_loc3['judgingLocName'];
		$return[2] = $row_judging_loc3['judgingDate'];
		$return[3] = $row_judging_loc3['judgingLocation'];
		$return[4] = $row_judging_loc3['judgingDateEnd'];
		$return[5] = $row_judging_loc3['judgingLocType'];
		$return[6] = $row_judging_loc3['judgingLocNotes'];

	}

	return $return;

}

function yes_no($input,$base_url,$method=0) {
	require(LANG.'language.lang.php');
	$output = "";

	if ($method == 3) {

		if (($input == "Y") || ($input == 1)) $output = $label_yes;
		else $output = $label_no;

	}

	else {

		if (($input == "Y") || ($input == 1)) {
			$output = "<span class=\"fa fa-lg fa-check text-success\"></span> ";
			if ($method == 0) $output = $label_yes;
			if ($method == 1) $output = "<span class=\"fa fa-check text-success\"></span> <small>".$label_yes."</small>";
			if ($method == 2) $output = "<span class=\"fa fa-lg fa-check text-success\"></span> ".$label_yes;
		}

		elseif ($input == 2) {
			$output = "<span class=\"fa fa-lg fa-times text-danger\"></span> ".$label_opt_out;
		}

		else {
			$output = "<span class=\"fa fa-lg fa-times text-danger\"></span> ";
			if ($method == 0) $output = $label_no;
			if ($method == 1) $output = "<span class=\"fa fa-times text-danger\"></span> <small>".$label_no."</small>";
			if ($method == 2) $output = "<span class=\"fa fa-lg fa-times text-danger\"></span> ".$label_no;
		}

	}

	return $output;
}

function styles_active($method,$archive="") {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	/*
	if (HOSTED) $styles_db_table = "bcoem_shared_styles";
	else
	*/
	$styles_db_table = $prefix."styles";

	if ((empty($archive)) || ($archive == "default")) {
		$style_set = $_SESSION['prefsStyleSet'];
		$style_types_db = $prefix."style_types";
		$archive = "";
	}

	if ((isset($archive)) && (!empty($archive)) && ($archive != "default")) {

		$archive_suffix = str_replace("_","",$archive);

		$db_conn->where('archiveSuffix', $archive_suffix);
		$row_archive_style_set = $db_conn->getOne($prefix."archive", "archiveStyleSet");

		if ($row_archive_style_set) {
			$style_set = $row_archive_style_set['archiveStyleSet'];	
			$style_types_db = $prefix."style_types_".$archive_suffix;
		}

		else {
			$style_set = $_SESSION['prefsStyleSet'];
		}
	
	}

	if ($method == 0) { // Active Styles

		$a = array();

		if ($style_set == "BJCP2025") {
			$query_styles = "SELECT DISTINCT brewStyleGroup FROM ".$styles_db_table." WHERE ((brewStyleVersion='BJCP2025' AND brewStyleType='2') OR (brewStyleVersion='BJCP2021' AND brewStyleType !='2') OR brewStyleOwn='custom')";
			$bind_params = array();
		}
		elseif ($style_set == "BJCP2026") {
			$query_styles = "SELECT DISTINCT brewStyleGroup FROM ".$styles_db_table." WHERE ((brewStyleVersion='BJCP2026' AND brewStyleType='3') OR (brewStyleVersion='BJCP2025' AND brewStyleType='2') OR (brewStyleVersion='BJCP2021' AND brewStyleType NOT IN ('2','3')) OR brewStyleOwn='custom')";
			$bind_params = array();
		}
		elseif ($style_set == "AABC2025") {
			$query_styles = "SELECT DISTINCT brewStyleGroup FROM ".$styles_db_table." WHERE ((brewStyleVersion='AABC2025' AND brewStyleType='2') OR (brewStyleVersion='AABC2022' AND brewStyleType !='2') OR brewStyleOwn='custom')";
			$bind_params = array();
		}
		else {
			$query_styles = "SELECT DISTINCT brewStyleGroup FROM ".$styles_db_table." WHERE (brewStyleVersion=? OR brewStyleOwn='custom')";
			$bind_params = array($style_set);
		}
		if ((empty($archive)) || ($archive == "default")) $query_styles .= " AND brewStyleActive='Y'";
		$query_styles .= " ORDER BY brewStyleGroup ASC";

		$rows_styles = $db_conn->rawQuery($query_styles, $bind_params);
		$totalRows_styles = $db_conn->count;

		if (!empty($rows_styles)) {
			foreach ($rows_styles as $row_styles) {
				$a[] = $row_styles['brewStyleGroup'];
			}
		}

		sort($a);
		return $a;

	}

	if ($method == 1) { // Style Types

		if (!table_exists($style_types_db.$archive)) return 0;
		$db_conn->where('styleTypeBOS', 'Y');
		$row_style_types_active = $db_conn->getOne($style_types_db.$archive, "COUNT(*) as 'count'");

		return $row_style_types_active['count'];

	}

	if ($method == 2) {
		
		/*
		if (HOSTED) $query_styles = sprintf("SELECT brewStyleGroup,brewStyleNum,brewStyle FROM %s WHERE (brewStyleVersion='%s' OR brewStyleOwn='custom') UNION ALL SELECT brewStyleGroup,brewStyleNum,brewStyle FROM %s WHERE (brewStyleVersion='%s' OR brewStyleOwn='custom')", $styles_db_table, $style_set, $prefix."styles", $style_set);
		else 
		*/
		if ($style_set == "BJCP2025") {
			$query_styles = "SELECT brewStyleGroup,brewStyleNum,brewStyle FROM ".$styles_db_table." WHERE ((brewStyleVersion='BJCP2025' AND brewStyleType='2') OR (brewStyleVersion='BJCP2021' AND brewStyleType !='2') OR brewStyleOwn='custom')";
			$bind_params = array();
		}
		elseif ($style_set == "BJCP2026") {
			$query_styles = "SELECT brewStyleGroup,brewStyleNum,brewStyle FROM ".$styles_db_table." WHERE ((brewStyleVersion='BJCP2026' AND brewStyleType='3') OR (brewStyleVersion='BJCP2025' AND brewStyleType='2') OR (brewStyleVersion='BJCP2021' AND brewStyleType NOT IN ('2','3')) OR brewStyleOwn='custom')";
			$bind_params = array();
		}
		elseif ($style_set == "AABC2025") {
			$query_styles = "SELECT brewStyleGroup,brewStyleNum,brewStyle FROM ".$styles_db_table." WHERE ((brewStyleVersion='AABC2025' AND brewStyleType='2') OR (brewStyleVersion='AABC2022' AND brewStyleType !='2') OR brewStyleOwn='custom')";
			$bind_params = array();
		}
		else {
			$query_styles = "SELECT brewStyleGroup,brewStyleNum,brewStyle FROM ".$styles_db_table." WHERE (brewStyleVersion=? OR brewStyleOwn='custom')";
			$bind_params = array($style_set);
		}
		if ((empty($archive)) || ($archive == "default")) $query_styles .= " AND brewStyleActive='Y'";
		$query_styles .= " ORDER BY brewStyleGroup,brewStyleNum ASC";

		$rows_styles = $db_conn->rawQuery($query_styles, $bind_params);
		$totalRows_styles = $db_conn->count;

		$a = array();
		foreach ($rows_styles as $row_styles) {
			$a[] = $row_styles['brewStyleGroup']."^".$row_styles['brewStyleNum']."^".$row_styles['brewStyle'];
		}

		return $a;

	}

}

function check_exension($file_ext) {

	switch($file_ext) {
		case "xml": return TRUE;
		break;

		case "":
		case NULL:
		return FALSE;
		break;

		default: return FALSE;
		break;
	}

}

function open_limit($total,$limit,$registration_open) {
	// Check to see if the limit of entries has been reached
	if ($limit != "") {
		if (($total >= $limit) && ($registration_open == "1")) return TRUE;
		else return FALSE;
	}
	else return FALSE;
}

/**
 * Simple encrypt and decrypt
 * Useful for URL passed strings that need to be obfuscated for *casual* users
 * Thanks to https://bhoover.com/using-php-openssl_encrypt-openssl_decrypt-encrypt-decrypt-data/
 * Thanks to http://markgoldsmith.me/blog/url-safe-php-encryption-and-decryption-script/
 */

function obfuscateURL($data,$key) {

	$dirty = array("+", "/", "=");
	$clean = array("_p_", "_s_", "_e_");

	// Remove the base64 encoding from our key
	$encryption_key = base64_decode($key);
	
	if (HOSTED) {
		// Generate an initialization vector
		$iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));

		// Encrypt the data using AES 256 encryption in CBC mode using our encryption key and initialization vector.
		$encrypted = openssl_encrypt($data, 'aes-256-cbc', $encryption_key, 0, $iv);

		// The $iv is just as important as the key for decrypting, so save it with our encrypted data using a unique separator (::)
		$encrypted_data = base64_encode($encrypted . '::' . $iv);

		// Do a little clean up of stuff we don't want in URLs - just in case
		return str_replace($dirty, $clean, $encrypted_data);
	}
	
	else {
	
		if (function_exists('openssl_encrypt')) {
			// Generate an initialization vector
			$iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));

			// Encrypt the data using AES 256 encryption in CBC mode using our encryption key and initialization vector.
			$encrypted = openssl_encrypt($data, 'aes-256-cbc', $encryption_key, 0, $iv);

			// The $iv is just as important as the key for decrypting, so save it with our encrypted data using a unique separator (::)
			$encrypted_data = base64_encode($encrypted . '::' . $iv);

			// Do a little clean up of stuff we don't want in URLs - just in case
			return str_replace($dirty, $clean, $encrypted_data);
		}

		// Use mcrypt if openssl not available; deprecated as of PHP 7.1
		elseif (function_exists('mcrypt_encrypt')) {
			$salt = "rdwhahb"; // should be the same as the $salt var in the deobfuscateURL function
			$encrypted = base64_encode(mcrypt_encrypt(MCRYPT_RIJNDAEL_256, md5($salt), str_replace($clean, $dirty, $data), MCRYPT_MODE_CBC, md5(md5($salt))));
			return $encrypted;
		}

		// Fallback is simple obfuscation with base64 if allowed by function call params
		else {
			return str_replace($dirty, $clean, base64_encode($data));
		}
	
	}

}

function deobfuscateURL($data,$key) {

	$dirty = array("+", "/", "=");
	$clean = array("_p_", "_s_", "_e_");

	// Remove the base64 encoding from our key
	$encryption_key = base64_decode($key);
	
	if (HOSTED) {
		// To decrypt, split the encrypted data from our IV - our unique separator used was "::"
		// Get the data "dirty" again and remove base64 encoding
		list($encrypted_data, $iv) = explode('::', base64_decode(str_replace($clean, $dirty, $data)), 2);
		return openssl_decrypt($encrypted_data, 'aes-256-cbc', $encryption_key, 0, $iv);
	}
	
	else {
		
		if (function_exists('openssl_encrypt')) {
			// To decrypt, split the encrypted data from our IV - our unique separator used was "::"
			// Get the data "dirty" again and remove base64 encoding
			list($encrypted_data, $iv) = explode('::', base64_decode(str_replace($clean, $dirty, $data)), 2);

			return openssl_decrypt($encrypted_data, 'aes-256-cbc', $encryption_key, 0, $iv);
		}

		elseif (function_exists('mcrypt_decrypt')) {
			$salt = "rdwhahb"; // should be the same as the $salt var in the encryptString function
			$decode = rtrim(mcrypt_decrypt(MCRYPT_RIJNDAEL_256, md5($salt), base64_decode(str_replace($clean, $dirty, $data)), MCRYPT_MODE_CBC, md5(md5($salt))), "\0");
			return $decode;
		}

		else {
			return base64_decode(str_replace($clean, $dirty, $data));
		}
	}

}

function get_ba_style_info($id) {

	$return = "";

	foreach ($_SESSION['styles'] as $styles => $stylesData) {

		if (is_array($stylesData) || is_object($stylesData)) {

			foreach ($stylesData as $key => $ba_style) {

				if ($ba_style['id'] === $id) {
					$return = $ba_style['name']."|";
					$return .= $ba_style['category']['id']."|";
					$return .= $ba_style['category']['name'];
					if (isset($ba_style['description'])) $return .= $ba_style['description']."|";
				}

			} // end foreach ($stylesData as $data => $ba_style)

		} // end if (is_array($stylesData) || is_object($stylesData))

	} // end foreach ($_SESSION['styles'] as $styles => $stylesData)

	return $return;
}

function verify_token($token,$time) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	// Token is not valid by default
	$return = 1;

	$db_conn->where('userToken', $token);
	$row_check_user = $db_conn->getOne($prefix."users", "userToken, userTokenTime");
	$totalRows_check_user = $db_conn->count;

	if ($totalRows_check_user == 1) {

		// Give the user 24 hours to reset their password
		if (isset($row_check_user['userTokenTime'])) $expired_time = ($row_check_user['userTokenTime'] + 86400);

		// If the token time wasn't recorded for some reason, default to 4 hours
		else $expired_time = ($time + 14400);

		// If within the prescribed timeframe, valid
		if ($time <= $expired_time) $return = 0;

		// Otherwise, expired
		else $return = 2;

	}

	return $return;

}

function tiebreak_rule($rule) {

	require (LANG.'language.lang.php');

	switch ($rule) {
		case "TBTotalPlaces" :
			$return = $best_brewer_text_006;
			break;
		case "TBTotalExtendedPlaces" :
			$return = $best_brewer_text_007;
			break;
		case "TBFirstPlaces" :
			$return = $best_brewer_text_008;
			break;
		case "TBNumEntries" :
			$return = $best_brewer_text_009;
			break;
		case "TBMinScore" :
			$return = $best_brewer_text_010;
			break;
		case "TBMaxScore" :
			$return = $best_brewer_text_011;
			break;
		case "TBAvgScore" :
			$return = $best_brewer_text_012;
			break;
		default:
			$return = $best_brewer_text_013;
			break;
	}

	return $return;
}

if (!function_exists('mime_content_type')) {

	function mime_content_type($filename) {

		$mime_types = array(
			'txt' => 'text/plain',
			'png' => 'image/png',
			'jpe' => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'jpg' => 'image/jpeg',
			'gif' => 'image/gif',
			'bmp' => 'image/bmp',
			'ico' => 'image/vnd.microsoft.icon',
			'tiff' => 'image/tiff',
			'tif' => 'image/tiff',
			'svg' => 'image/svg+xml',
			'svgz' => 'image/svg+xml',
			'pdf' => 'application/pdf',
			/*
			'doc' => 'application/msword',
			'docx' => 'application/msword',
			'rtf' => 'application/rtf',
			'xls' => 'application/vnd.ms-excel',
			'ppt' => 'application/vnd.ms-powerpoint',
			'odt' => 'application/vnd.oasis.opendocument.text',
			'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
			'zip' => 'application/zip',
			'rar' => 'application/x-rar-compressed',
			'exe' => 'application/x-msdownload',
			'msi' => 'application/x-msdownload',
			'cab' => 'application/vnd.ms-cab-compressed',
			'mp3' => 'audio/mpeg',
			'qt' => 'video/quicktime',
			'mov' => 'video/quicktime',
			'htm' => 'text/html',
			'html' => 'text/html',
			'php' => 'text/html',
			'css' => 'text/css',
			'js' => 'application/javascript',
			'json' => 'application/json',
			'xml' => 'application/xml',
			'swf' => 'application/x-shockwave-flash',
			'flv' => 'video/x-flv',
			'psd' => 'image/vnd.adobe.photoshop',
			'ai' => 'application/postscript',
			'eps' => 'application/postscript',
			'ps' => 'application/postscript',
			*/
		);

		$ext = strtolower(array_pop(explode('.',$filename)));

		if (array_key_exists($ext, $mime_types)) {
			return $mime_types[$ext];
		}

		elseif (function_exists('finfo_open')) {
			$finfo = finfo_open(FILEINFO_MIME);
			$mimetype = finfo_file($finfo, $filename);
			finfo_close($finfo);
			return $mimetype;
		}

		else {
			return 'application/octet-stream';
		}

	}

}

function is_dir_empty($dir) {
	foreach (new DirectoryIterator($dir) as $fileInfo) {
		if($fileInfo->isDot()) continue;
		return false;
	}
	return true;
}

function pro_am_check($uid) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('uid', $uid);
	$row_check_proam = $db_conn->getOne($prefix."brewer", "brewerProAm");

	return $row_check_proam['brewerProAm'];

}

function is_html($string) {
	return preg_match("/<[^<]+>/",$string) != 0;
}

function style_number_const($style_category_number,$style_sub,$style_set_display_separator,$method) {
	switch ($method) {
		case 0:
			if (isset($_SESSION['prefsStyleSet'])) {
				if ($_SESSION['style_set_no_numbering']) return "";
				elseif (($_SESSION['prefsStyleSet'] == "BJCP2021") || ($_SESSION['prefsStyleSet'] == "BJCP2025") || ($_SESSION['prefsStyleSet'] == "BJCP2026")) return ltrim($style_category_number,"0").$style_set_display_separator.ltrim($style_sub,"0");
				else return $style_category_number.$style_set_display_separator.$style_sub;
			}
			else return "";
		break;

		case 1:
			return $style_category_number.$style_set_display_separator.$style_sub;
		break;

		case 2:
			return ltrim($style_category_number,"0").$style_set_display_separator.ltrim($style_sub,"0");
		break;
		
		case 3:
		default:
			return ltrim($style_category_number,"0").$style_set_display_separator.$style_sub;
		break;
	}
}

// Check if user is assigned to the flight that a entry is part of.
function user_flight_assignment($uid,$table_id,$method=0) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('bid', $uid);
	$db_conn->where('assignTable', $table_id);
	$row_flight_assign = $db_conn->getOne($prefix."judging_assignments");

	if ($method == 0) return $row_flight_assign['assignFlight'];
	if ($method == 1) return $row_flight_assign['assignRoles'];
	if ($method == 2) return $row_flight_assign;

}

function entry_flight_assignment($eid,$table_id) {
	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$db_conn->where('flightEntryID', $eid);
	$db_conn->where('flightTable', $table_id);
	$db_conn->orderBy('id', 'DESC');
	$row_flight_assign = $db_conn->getOne($prefix."judging_flights", "flightNumber");

	return $row_flight_assign['flightNumber'];
}

function flight_count_info($eid,$method,$judge_id = null) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	// Defaults to the logged-in user for backward compatibility, but the
	// caller should always pass the judge actually filling out the
	// scoresheet - when an admin is adding/editing on a judge's behalf,
	// $_SESSION['user_id'] is the ADMIN, not that judge, and using it here
	// would count the admin's own (near-zero) progress instead.
	if ($judge_id === null) $judge_id = $_SESSION['user_id'];

	// Get the flight where entry is assigned
	$r = array(
		"total_flight_entries" => 0,
		"total_flight_evals" => 0
	);

	if ($method != 0) return $r;

	$db_conn->where('flightEntryID', $eid);
	$db_conn->orderBy('id', 'DESC');
	$row_flight_assign = $db_conn->getOne($prefix."judging_flights", "flightTable,flightRound");

	if (empty($row_flight_assign)) return $r;

	// Queued mode works the whole table as one continuous queue (no
	// meaningful round subdivision for this purpose), so the suggested
	// position is bounded by every entry at the table; non-queued mode
	// assigns a judge to one specific Round, so it's bounded to just that
	// round's entries instead - otherwise the count could (and did) run
	// higher than the entries the judge is actually working through.
	$queued = ((isset($_SESSION['jPrefsQueued'])) && ($_SESSION['jPrefsQueued'] == "Y"));

	$db_conn->where('flightTable', $row_flight_assign['flightTable']);
	if (!$queued) $db_conn->where('flightRound', $row_flight_assign['flightRound']);
	$rows_flight_entries = $db_conn->get($prefix."judging_flights", null, "DISTINCT flightEntryID");

	$flight_entry_ids = array();
	foreach ($rows_flight_entries as $row_flight_entry) {
		$flight_entry_ids[] = $row_flight_entry['flightEntryID'];
	}

	$total_flight_evals = 0;
	if (!empty($flight_entry_ids)) {
		$placeholders = implode(",", array_fill(0, count($flight_entry_ids), "?"));
		$params = $flight_entry_ids;
		$params[] = $judge_id;
		$query = "SELECT COUNT(DISTINCT eid) AS count FROM ".$prefix."evaluation WHERE eid IN (".$placeholders.") AND evalJudgeInfo=?".eval_draft_filter_clause(TRUE);
		$row_evals = $db_conn->rawQueryOne($query, $params);
		if (!empty($row_evals)) $total_flight_evals = (int)$row_evals['count'];
	}

	$r = array(
		"total_flight_entries" => count($flight_entry_ids),
		"total_flight_evals" => $total_flight_evals
	);

	return $r;

}

function user_submitted_eval($uid,$eid) {

	require(CONFIG.'config.php');
	require_once(LIB.'update.lib.php');
	$db_conn = new MysqliDb($connection);

	$eval_columns = "id, evalScoresheet, evalAromaScore, evalAppearanceScore, evalFlavorScore, evalMouthfeelScore, evalOverallScore, evalFinalScore, evalTable, evalMiniBOS";
	if ($uid == "admin") $db_conn->where('eid', $eid);
	else {
		$db_conn->where('evalJudgeInfo', $uid);
		$db_conn->where('eid', $eid);
	}
	// A draft (in-progress autosave, never finalized by the judge) is not a
	// submitted evaluation - exclude it so every caller's "has this judge
	// scored this entry" check stays correct without needing to know about evalDraft.
	if (check_update("evalDraft", $prefix."evaluation")) $db_conn->where("(evalDraft <> '1' OR evalDraft IS NULL)");
	$row_eval_sub = $db_conn->getOne($prefix."evaluation", $eval_columns);
	$totalRows_eval_sub = $db_conn->count;

	if ($totalRows_eval_sub > 0) return $row_eval_sub;
	else return "";

}

/**
 * Returns the current judge's own in-progress autosave draft for an entry
 * (if any), so the dashboard can distinguish "started but not yet submitted"
 * from "never started" - user_submitted_eval() deliberately excludes drafts,
 * so this is the only place that still looks for one.
 */
function user_eval_draft($uid,$eid) {

	require(CONFIG.'config.php');
	require_once(LIB.'update.lib.php');

	if (!check_update("evalDraft", $prefix."evaluation")) return "";

	$db_conn = new MysqliDb($connection);
	$db_conn->where('evalJudgeInfo', $uid);
	$db_conn->where('eid', $eid);
	$db_conn->where('evalDraft', '1');
	$db_conn->orderBy('id', 'DESC');
	$row_eval_draft = $db_conn->getOne($prefix."evaluation", "id, evalScoresheet, evalUpdatedDate");
	$totalRows_eval_draft = $db_conn->count;

	if ($totalRows_eval_draft > 0) return $row_eval_draft;
	else return "";

}

function eval_exits($eid="default",$method="default",$dbTable) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	if ($dbTable == "default") $dbTable = $prefix."evaluation";

	$evals = array();

	if ($eid == "default") $rows_eval_exists = $db_conn->get($dbTable, null, "DISTINCT eid");
	else {
		$db_conn->where('eid', $eid);
		$rows_eval_exists = $db_conn->get($dbTable);
	}
	$totalRows_eval_exists = $db_conn->count;

	if ($totalRows_eval_exists > 0) {

		foreach ($rows_eval_exists as $row_eval_exists) {
			if ($eid == "default") $evals[] = $row_eval_exists['eid'];

			else {

				// evalDraft rows (in-progress autosaves, never finalized by the judge) must
				// never leak into these comparison sets - a judge still mid-scoring would
				// otherwise show up as "another judge's score" on someone else's scoresheet.
				if ((isset($row_eval_exists['evalDraft'])) && ($row_eval_exists['evalDraft'] == 1)) continue;

				if ($method == "judge_scores") {
					$eval_score = $row_eval_exists['evalAromaScore'] + $row_eval_exists['evalAppearanceScore'] + $row_eval_exists['evalFlavorScore'] + $row_eval_exists['evalMouthfeelScore'] + $row_eval_exists['evalOverallScore'];
					$evals[] = (string)$eval_score;
				}

				elseif ($method == "consensus_scores") {
					$consensus = $row_eval_exists['evalFinalScore'];
					$evals[] = (string)$consensus;
				}

				else $evals[] = $row_eval_exists['eid'];

			}

		}

	}

	return $evals;

}

/**
 * Returns a single token usable to view every judge's evaluation of this entry
 * with no login session (see eval/db.eval.php's anonymous-access branch, which
 * checks a URL token against each evaluation row's own evalToken). An entry is
 * commonly judged by more than one judge, each with their own evaluation row -
 * this keeps all of those rows aligned onto ONE shared value instead of each
 * minting its own, so a single emailed link can cover all of an entry's
 * evaluations via view=all.
 *
 * Self-healing: if this entry's rows don't already agree (none have a token
 * yet, or - e.g. from before this alignment existed - they disagree), this
 * reconciles them on the spot by writing one canonical value to every row,
 * rather than only fixing brand-new entries going forward.
 *
 * Returns "" (and writes nothing) if this entry has no evaluations yet - there
 * is nothing to link to.
 *
 * @param mixed $dbTable Evaluation table to use; "default" (the usual case)
 *   resolves to the live evaluation table. Pass an archived evaluation_<suffix>
 *   table name to align an archived competition's data instead.
 */
function eval_token_for_entry($eid, $dbTable="default") {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	if ($dbTable == "default") $dbTable = $prefix."evaluation";

	$db_conn->where('eid', $eid);
	$db_conn->orderBy('id', 'ASC');
	$rows = $db_conn->get($dbTable, null, "id, evalToken");

	if (empty($rows)) return "";

	$canonical_token = "";
	$needs_reconcile = FALSE;

	foreach ($rows as $row) {

		if (empty($row['evalToken'])) {
			$needs_reconcile = TRUE;
			continue;
		}

		if ($canonical_token === "") $canonical_token = $row['evalToken'];
		elseif ($row['evalToken'] !== $canonical_token) $needs_reconcile = TRUE;

	}

	if (!$needs_reconcile) return $canonical_token;

	if ($canonical_token === "") $canonical_token = bin2hex(random_bytes(32));

	$db_conn->where('eid', $eid);
	$db_conn->update($dbTable, array('evalToken' => $canonical_token));

	return $canonical_token;

}

/**
 * Returns a SQL fragment excluding in-progress autosave drafts (evalDraft=1)
 * from an evaluation-table query - every query against real/finalized scoring
 * data should apply this. Degrades to an empty string if the evalDraft column
 * hasn't been migrated onto this install yet, so callers stay safe mid-upgrade.
 *
 * @param bool $prepend_and TRUE returns " AND (...)" to append to an existing
 *   WHERE; FALSE (default) returns a standalone " WHERE (...)".
 */
function eval_draft_filter_clause($prepend_and = FALSE) {

	require(CONFIG.'config.php');
	require_once(LIB.'update.lib.php');

	if (!check_update("evalDraft", $prefix."evaluation")) return "";

	if ($prepend_and) return " AND (evalDraft <> '1' OR evalDraft IS NULL)";
	return " WHERE (evalDraft <> '1' OR evalDraft IS NULL)";

}

/**
 * Averages the five criterion scores across every non-draft evaluation for an
 * entry, rounds to the nearest 0.5, and writes it into the NEW, informational
 * evalComputedConsensus column on every one of those rows.
 *
 * Deliberately does NOT touch evalFinalScore ("Assigned Score") - that field
 * is manually entered by each judge on the scoresheet (with its own existing
 * mismatch-warning UI via eval_exits()) and must never be silently overwritten.
 * This is a separate, additive signal for the Judging Progress/Entrant and Category
 * Placement Tracker dashboards only, kept intentionally easy to remove later 
 * if it's not useful in practice.
 *
 * No-ops (returns FALSE) if the entry has zero non-draft evaluations.
 */
function recompute_eval_computed_consensus($eid) {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$eid = (int)$eid;

	$query_evals = "SELECT evalAromaScore, evalAppearanceScore, evalFlavorScore, evalMouthfeelScore, evalOverallScore FROM ".$prefix."evaluation WHERE eid=?".eval_draft_filter_clause(TRUE);
	$rows_evals = $db_conn->rawQuery($query_evals, array($eid));
	$totalRows_evals = count($rows_evals);

	if ($totalRows_evals == 0) return FALSE;

	$total = 0;
	foreach ($rows_evals as $row_evals) {
		$total += ((int)$row_evals['evalAromaScore'] + (int)$row_evals['evalAppearanceScore'] + (int)$row_evals['evalFlavorScore'] + (int)$row_evals['evalMouthfeelScore'] + (int)$row_evals['evalOverallScore']);
	}

	$consensus = round(($total / $totalRows_evals) * 2) / 2; // nearest 0.5

	$query_update = "UPDATE ".$prefix."evaluation SET evalComputedConsensus=? WHERE eid=?".eval_draft_filter_clause(TRUE);
	$db_conn->rawQuery($query_update, array($consensus, $eid));

	return $consensus;

}

/**
 * Can $uid (at $user_level) view the evaluation(s) for entry $eid?
 *
 * Admin/organizer (userLevel<=1) is always allowed. Otherwise TRUE if any of:
 *  - $allow_entry_owner and $uid owns the entry, AND (if
 *    $require_scores_release_for_owner) scores/winners are actually released yet.
 *  - $uid is a judge who has already authored an evaluation for this entry.
 *  - $uid is a judge currently assigned to the entry's table (via
 *    judging_flights, falling back to an existing eval row's evalTable if the
 *    flight assignment can't be found).
 *
 * $archive_suffix lets this run against an archived competition's cloned
 * brewing/evaluation tables (e.g. "_2024") - no current caller passes one,
 * but it's here so archived-competition viewers aren't a special case later.
 */
function can_view_entry_evaluation($eid, $uid, $user_level, $allow_entry_owner = TRUE, $require_scores_release_for_owner = TRUE, $archive_suffix = "") {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	if ((int)$user_level <= 1) return TRUE;

	$uid = (int)$uid;
	$eid = (int)$eid;
	if (($uid <= 0) || ($eid <= 0)) return FALSE;

	$brewing_table = $prefix."brewing".$archive_suffix;
	$evaluation_table = $prefix."evaluation".$archive_suffix;

	$row_entry = $db_conn->rawQueryOne("SELECT brewBrewerID FROM ".$brewing_table." WHERE id=?", array($eid));
	if (empty($row_entry)) return FALSE;

	if (($allow_entry_owner) && ((int)$row_entry['brewBrewerID'] == $uid)) {

		if (!$require_scores_release_for_owner) return TRUE;

		$scores_released = FALSE;
		if ((isset($_SESSION['prefsDisplayScores'])) && ($_SESSION['prefsDisplayScores'] == "Y")) $scores_released = TRUE;
		if ((isset($_SESSION['prefsDisplayWinners'])) && ($_SESSION['prefsDisplayWinners'] == "Y") && (judging_winner_display($_SESSION['prefsWinnerDelay']))) $scores_released = TRUE;

		if ($scores_released) return TRUE;

	}

	// Judge who already authored an evaluation for this entry.
	$row_author = $db_conn->rawQueryOne("SELECT COUNT(*) AS count FROM ".$evaluation_table." WHERE eid=? AND evalJudgeInfo=?", array($eid, $uid));
	if ((!empty($row_author)) && ($row_author['count'] > 0)) return TRUE;

	// Judge assigned to the entry's table (current flight assignment, falling
	// back to an existing eval row's evalTable if no flight record is found).
	$entry_table_id = 0;
	$row_flight = $db_conn->rawQueryOne("SELECT flightTable FROM ".$prefix."judging_flights WHERE flightEntryID=? ORDER BY id ASC LIMIT 1", array($eid));
	if (!empty($row_flight)) $entry_table_id = (int)$row_flight['flightTable'];
	else {
		$row_eval_table = $db_conn->rawQueryOne("SELECT evalTable FROM ".$evaluation_table." WHERE eid=? AND evalTable IS NOT NULL ORDER BY id ASC LIMIT 1", array($eid));
		if (!empty($row_eval_table)) $entry_table_id = (int)$row_eval_table['evalTable'];
	}

	if ($entry_table_id > 0) {
		$row_assigned = $db_conn->rawQueryOne("SELECT COUNT(*) AS count FROM ".$prefix."judging_assignments WHERE bid=? AND assignTable=? AND assignment='J'", array($uid, $entry_table_id));
		if ((!empty($row_assigned)) && ($row_assigned['count'] > 0)) return TRUE;
	}

	return FALSE;

}

/**
 * Generic "is this session preference set to X" check - loosely compares as
 * strings so it works whether the preference is stored as an int, a
 * tinyint-as-string, or a char flag like "Y".
 */
function session_pref_enabled($key, $on_value = 1) {

	if ((!isset($_SESSION[$key])) || ($_SESSION[$key] === "") || (is_null($_SESSION[$key]))) return FALSE;
	return ((string)$_SESSION[$key] === (string)$on_value);

}

/**
 * Word-counts a single evaluation row's free-text comment fields - the
 * fields a judge actually composes themselves (the Classic form's five
 * criterion comment boxes, the Checklist form's "describe further" boxes,
 * and the Structured form's descriptor/flaw/notes fields) - never the
 * checkbox/dropdown selections stored alongside them (evalAromaChecklist,
 * evalDrinkability, etc.) or the entrant-supplied evalSpecialIngredients.
 * Used only by get_all_judges_analytics_stats() below, for the Judging
 * Analytics admin page.
 */
function evaluation_word_count($row) {

	$fields = array(
		'evalAromaComments', 'evalAppearanceComments', 'evalFlavorComments', 'evalMouthfeelComments', 'evalOverallComments',
		'evalAromaChecklistDesc', 'evalAppearanceChecklistDesc', 'evalFlavorChecklistDesc', 'evalMouthfeelChecklistDesc', 'evalOverallChecklistDesc',
		'evalDescriptors', 'evalFlaws', 'evalOtherNotes', 'evalBottleNotes'
	);

	$count = 0;
	foreach ($fields as $field) {
		if (empty($row[$field])) continue;
		$text = trim(strip_tags((string)$row[$field]));
		if ($text === "") continue;
		$count += count(preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY));
	}

	return $count;

}

/**
 * Per-judge comment-length/duration stats for the Judging Analytics admin
 * page. Iterates every non-draft evaluation (eval_draft_filter_clause()),
 * tallies each judge's average comment word count and average
 * evalDurationSec (only across rows where a duration was actually
 * captured - see eval/process.eval.php, fresh "add" submits only), plus
 * competition-wide averages for both, and flags any judge whose average is
 * 30%+ below the competition average on either metric. Purely
 * informational - no action/notification is wired beyond the flag itself.
 *
 * @return array {
 *   "judges": array of {uid, name, eval_count, avg_words, avg_duration_sec, flagged},
 *   "avg_words": float, "avg_duration_sec": float|null, "eval_count": int
 * }
 */
function get_all_judges_analytics_stats() {

	require(CONFIG.'config.php');
	$db_conn = new MysqliDb($connection);

	$result = array("judges" => array(), "avg_words" => 0, "avg_duration_sec" => null, "eval_count" => 0);

	$query = "SELECT e.evalJudgeInfo,
				e.evalAromaComments, e.evalAppearanceComments, e.evalFlavorComments, e.evalMouthfeelComments, e.evalOverallComments,
				e.evalAromaChecklistDesc, e.evalAppearanceChecklistDesc, e.evalFlavorChecklistDesc, e.evalMouthfeelChecklistDesc, e.evalOverallChecklistDesc,
				e.evalDescriptors, e.evalFlaws, e.evalOtherNotes, e.evalBottleNotes,
				e.evalDurationSec
			FROM ".$prefix."evaluation e".eval_draft_filter_clause();
	$rows = $db_conn->rawQuery($query);

	$by_judge = array();
	$total_words = 0;
	$total_eval_count = 0;
	$total_duration = 0;
	$total_duration_count = 0;

	foreach ($rows as $row) {

		$uid = (int)$row['evalJudgeInfo'];
		if ($uid <= 0) continue;

		if (!isset($by_judge[$uid])) {
			$by_judge[$uid] = array("eval_count" => 0, "word_total" => 0, "duration_total" => 0, "duration_count" => 0);
		}

		$words = evaluation_word_count($row);
		$by_judge[$uid]['eval_count'] += 1;
		$by_judge[$uid]['word_total'] += $words;
		$total_words += $words;
		$total_eval_count += 1;

		if ((($row['evalDurationSec'] !== NULL) && ($row['evalDurationSec'] !== "")) && ((int)$row['evalDurationSec'] > 0)) {
			$by_judge[$uid]['duration_total'] += (int)$row['evalDurationSec'];
			$by_judge[$uid]['duration_count'] += 1;
			$total_duration += (int)$row['evalDurationSec'];
			$total_duration_count += 1;
		}
	}

	if (empty($by_judge)) return $result;

	$avg_words = ($total_eval_count > 0) ? ($total_words / $total_eval_count) : 0;
	$avg_duration = ($total_duration_count > 0) ? ($total_duration / $total_duration_count) : null;

	$uids = array_keys($by_judge);
	$placeholders = implode(",", array_fill(0, count($uids), "?"));
	$rows_judges = $db_conn->rawQuery("SELECT uid, brewerFirstName, brewerLastName FROM ".$prefix."brewer WHERE uid IN (".$placeholders.")", $uids);
	$names = array();
	foreach ($rows_judges as $row_judge) {
		$last = trim((string)$row_judge['brewerLastName']);
		$first = trim((string)$row_judge['brewerFirstName']);
		$name = (($last !== "") && ($first !== "")) ? $last.", ".$first : trim($last.$first);
		$names[(int)$row_judge['uid']] = ($name !== "") ? $name : ("Judge #".(int)$row_judge['uid']);
	}

	foreach ($by_judge as $uid => $stats) {

		$judge_avg_words = ($stats['eval_count'] > 0) ? ($stats['word_total'] / $stats['eval_count']) : 0;
		$judge_avg_duration = ($stats['duration_count'] > 0) ? ($stats['duration_total'] / $stats['duration_count']) : null;

		// Percent difference from the competition average - matches the
		// fork's own get_all_judges_analytics_stats()/judging_analytics.admin.php
		// ("Words/Time Delta vs. Avg." columns): negative means below
		// average. Null (not just 0) when there's no competition average (or,
		// for duration, no judge average) to compare against at all.
		$words_delta_pct = ($avg_words > 0) ? round((($judge_avg_words - $avg_words) / $avg_words) * 100) : null;
		$duration_delta_pct = (($avg_duration !== null) && ($avg_duration > 0) && ($judge_avg_duration !== null)) ? round((($judge_avg_duration - $avg_duration) / $avg_duration) * 100) : null;

		// Same 30%-below-average threshold as the fork, computed per metric
		// so the page can highlight specifically which factor(s) triggered
		// the flag, not just that the row was flagged.
		$words_flagged = (($avg_words > 0) && ($judge_avg_words <= ($avg_words * 0.7)));
		$words_flagged_beyond = (($avg_words > 0) && ($judge_avg_words >= ($avg_words * 1.3)));
		$duration_flagged = (($avg_duration !== null) && ($judge_avg_duration !== null) && ($judge_avg_duration <= ($avg_duration * 0.7)));
		$duration_flagged_beyond = (($avg_duration !== null) && ($judge_avg_duration !== null) && ($judge_avg_duration >= ($avg_duration * 1.3)));

		$result['judges'][] = array(
			"uid" => $uid,
			"name" => (isset($names[$uid])) ? $names[$uid] : ("Judge #".$uid),
			"eval_count" => $stats['eval_count'],
			"avg_words" => round($judge_avg_words, 1),
			"words_delta_pct" => $words_delta_pct,
			"words_flagged" => $words_flagged,
			"words_flagged_beyond" => $words_flagged_beyond,
			"avg_duration_sec" => ($judge_avg_duration !== null) ? round($judge_avg_duration) : null,
			"duration_delta_pct" => $duration_delta_pct,
			"duration_flagged" => $duration_flagged,
			"duration_flagged_beyond" => $duration_flagged_beyond,
			"flagged" => ($words_flagged || $duration_flagged)
		);
	}

	usort($result['judges'], function($a, $b) { return strcmp($a['name'], $b['name']); });

	$result['avg_words'] = round($avg_words, 1);
	$result['avg_duration_sec'] = ($avg_duration !== null) ? round($avg_duration) : null;
	$result['eval_count'] = $total_eval_count;

	return $result;

}

// See https://core.trac.wordpress.org/browser/tags/4.1/src/wp-includes/formatting.php
function remove_accents($string) {

	// Converts all accent characters to ASCII characters.
	// If there are no accent characters, then the string given is just returned.

    if (!preg_match('/[\x80-\xff]/', $string)) return $string;

    $chars = array(
	    // Decompositions for Latin-1 Supplement
		chr(194).chr(170) => 'a', chr(194).chr(186) => 'o',
		chr(195).chr(128) => 'A', chr(195).chr(129) => 'A',
		chr(195).chr(130) => 'A', chr(195).chr(131) => 'A',
		chr(195).chr(132) => 'A', chr(195).chr(133) => 'A',
		chr(195).chr(134) => 'AE',chr(195).chr(135) => 'C',
		chr(195).chr(136) => 'E', chr(195).chr(137) => 'E',
		chr(195).chr(138) => 'E', chr(195).chr(139) => 'E',
		chr(195).chr(140) => 'I', chr(195).chr(141) => 'I',
		chr(195).chr(142) => 'I', chr(195).chr(143) => 'I',
		chr(195).chr(144) => 'D', chr(195).chr(145) => 'N',
		chr(195).chr(146) => 'O', chr(195).chr(147) => 'O',
		chr(195).chr(148) => 'O', chr(195).chr(149) => 'O',
		chr(195).chr(150) => 'O', chr(195).chr(153) => 'U',
		chr(195).chr(154) => 'U', chr(195).chr(155) => 'U',
		chr(195).chr(156) => 'U', chr(195).chr(157) => 'Y',
		chr(195).chr(158) => 'TH',chr(195).chr(159) => 's',
		chr(195).chr(160) => 'a', chr(195).chr(161) => 'a',
		chr(195).chr(162) => 'a', chr(195).chr(163) => 'a',
		chr(195).chr(164) => 'a', chr(195).chr(165) => 'a',
		chr(195).chr(166) => 'ae',chr(195).chr(167) => 'c',
		chr(195).chr(168) => 'e', chr(195).chr(169) => 'e',
		chr(195).chr(170) => 'e', chr(195).chr(171) => 'e',
		chr(195).chr(172) => 'i', chr(195).chr(173) => 'i',
		chr(195).chr(174) => 'i', chr(195).chr(175) => 'i',
		chr(195).chr(176) => 'd', chr(195).chr(177) => 'n',
		chr(195).chr(178) => 'o', chr(195).chr(179) => 'o',
		chr(195).chr(180) => 'o', chr(195).chr(181) => 'o',
		chr(195).chr(182) => 'o', chr(195).chr(184) => 'o',
		chr(195).chr(185) => 'u', chr(195).chr(186) => 'u',
		chr(195).chr(187) => 'u', chr(195).chr(188) => 'u',
		chr(195).chr(189) => 'y', chr(195).chr(190) => 'th',
		chr(195).chr(191) => 'y', chr(195).chr(152) => 'O',
		// Decompositions for Latin Extended-A
		chr(196).chr(128) => 'A', chr(196).chr(129) => 'a',
		chr(196).chr(130) => 'A', chr(196).chr(131) => 'a',
		chr(196).chr(132) => 'A', chr(196).chr(133) => 'a',
		chr(196).chr(134) => 'C', chr(196).chr(135) => 'c',
		chr(196).chr(136) => 'C', chr(196).chr(137) => 'c',
		chr(196).chr(138) => 'C', chr(196).chr(139) => 'c',
		chr(196).chr(140) => 'C', chr(196).chr(141) => 'c',
		chr(196).chr(142) => 'D', chr(196).chr(143) => 'd',
		chr(196).chr(144) => 'D', chr(196).chr(145) => 'd',
		chr(196).chr(146) => 'E', chr(196).chr(147) => 'e',
		chr(196).chr(148) => 'E', chr(196).chr(149) => 'e',
		chr(196).chr(150) => 'E', chr(196).chr(151) => 'e',
		chr(196).chr(152) => 'E', chr(196).chr(153) => 'e',
		chr(196).chr(154) => 'E', chr(196).chr(155) => 'e',
		chr(196).chr(156) => 'G', chr(196).chr(157) => 'g',
		chr(196).chr(158) => 'G', chr(196).chr(159) => 'g',
		chr(196).chr(160) => 'G', chr(196).chr(161) => 'g',
		chr(196).chr(162) => 'G', chr(196).chr(163) => 'g',
		chr(196).chr(164) => 'H', chr(196).chr(165) => 'h',
		chr(196).chr(166) => 'H', chr(196).chr(167) => 'h',
		chr(196).chr(168) => 'I', chr(196).chr(169) => 'i',
		chr(196).chr(170) => 'I', chr(196).chr(171) => 'i',
		chr(196).chr(172) => 'I', chr(196).chr(173) => 'i',
		chr(196).chr(174) => 'I', chr(196).chr(175) => 'i',
		chr(196).chr(176) => 'I', chr(196).chr(177) => 'i',
		chr(196).chr(178) => 'IJ',chr(196).chr(179) => 'ij',
		chr(196).chr(180) => 'J', chr(196).chr(181) => 'j',
		chr(196).chr(182) => 'K', chr(196).chr(183) => 'k',
		chr(196).chr(184) => 'k', chr(196).chr(185) => 'L',
		chr(196).chr(186) => 'l', chr(196).chr(187) => 'L',
		chr(196).chr(188) => 'l', chr(196).chr(189) => 'L',
		chr(196).chr(190) => 'l', chr(196).chr(191) => 'L',
		chr(197).chr(128) => 'l', chr(197).chr(129) => 'L',
		chr(197).chr(130) => 'l', chr(197).chr(131) => 'N',
		chr(197).chr(132) => 'n', chr(197).chr(133) => 'N',
		chr(197).chr(134) => 'n', chr(197).chr(135) => 'N',
		chr(197).chr(136) => 'n', chr(197).chr(137) => 'N',
		chr(197).chr(138) => 'n', chr(197).chr(139) => 'N',
		chr(197).chr(140) => 'O', chr(197).chr(141) => 'o',
		chr(197).chr(142) => 'O', chr(197).chr(143) => 'o',
		chr(197).chr(144) => 'O', chr(197).chr(145) => 'o',
		chr(197).chr(146) => 'OE',chr(197).chr(147) => 'oe',
		chr(197).chr(148) => 'R',chr(197).chr(149) => 'r',
		chr(197).chr(150) => 'R',chr(197).chr(151) => 'r',
		chr(197).chr(152) => 'R',chr(197).chr(153) => 'r',
		chr(197).chr(154) => 'S',chr(197).chr(155) => 's',
		chr(197).chr(156) => 'S',chr(197).chr(157) => 's',
		chr(197).chr(158) => 'S',chr(197).chr(159) => 's',
		chr(197).chr(160) => 'S', chr(197).chr(161) => 's',
		chr(197).chr(162) => 'T', chr(197).chr(163) => 't',
		chr(197).chr(164) => 'T', chr(197).chr(165) => 't',
		chr(197).chr(166) => 'T', chr(197).chr(167) => 't',
		chr(197).chr(168) => 'U', chr(197).chr(169) => 'u',
		chr(197).chr(170) => 'U', chr(197).chr(171) => 'u',
		chr(197).chr(172) => 'U', chr(197).chr(173) => 'u',
		chr(197).chr(174) => 'U', chr(197).chr(175) => 'u',
		chr(197).chr(176) => 'U', chr(197).chr(177) => 'u',
		chr(197).chr(178) => 'U', chr(197).chr(179) => 'u',
		chr(197).chr(180) => 'W', chr(197).chr(181) => 'w',
		chr(197).chr(182) => 'Y', chr(197).chr(183) => 'y',
		chr(197).chr(184) => 'Y', chr(197).chr(185) => 'Z',
		chr(197).chr(186) => 'z', chr(197).chr(187) => 'Z',
		chr(197).chr(188) => 'z', chr(197).chr(189) => 'Z',
		chr(197).chr(190) => 'z', chr(197).chr(191) => 's',
		// Decompositions for Latin Extended-B
		chr(200).chr(152) => 'S', chr(200).chr(153) => 's',
		chr(200).chr(154) => 'T', chr(200).chr(155) => 't',
		// Euro Sign
		chr(226).chr(130).chr(172) => 'E',
		// GBP (Pound) Sign
		chr(194).chr(163) => '',
		// Vowels with diacritic (Vietnamese)
		// unmarked
		chr(198).chr(160) => 'O', chr(198).chr(161) => 'o',
		chr(198).chr(175) => 'U', chr(198).chr(176) => 'u',
		// grave accent
		chr(225).chr(186).chr(166) => 'A', chr(225).chr(186).chr(167) => 'a',
		chr(225).chr(186).chr(176) => 'A', chr(225).chr(186).chr(177) => 'a',
		chr(225).chr(187).chr(128) => 'E', chr(225).chr(187).chr(129) => 'e',
		chr(225).chr(187).chr(146) => 'O', chr(225).chr(187).chr(147) => 'o',
		chr(225).chr(187).chr(156) => 'O', chr(225).chr(187).chr(157) => 'o',
		chr(225).chr(187).chr(170) => 'U', chr(225).chr(187).chr(171) => 'u',
		chr(225).chr(187).chr(178) => 'Y', chr(225).chr(187).chr(179) => 'y',
		// hook
		chr(225).chr(186).chr(162) => 'A', chr(225).chr(186).chr(163) => 'a',
		chr(225).chr(186).chr(168) => 'A', chr(225).chr(186).chr(169) => 'a',
		chr(225).chr(186).chr(178) => 'A', chr(225).chr(186).chr(179) => 'a',
		chr(225).chr(186).chr(186) => 'E', chr(225).chr(186).chr(187) => 'e',
		chr(225).chr(187).chr(130) => 'E', chr(225).chr(187).chr(131) => 'e',
		chr(225).chr(187).chr(136) => 'I', chr(225).chr(187).chr(137) => 'i',
		chr(225).chr(187).chr(142) => 'O', chr(225).chr(187).chr(143) => 'o',
		chr(225).chr(187).chr(148) => 'O', chr(225).chr(187).chr(149) => 'o',
		chr(225).chr(187).chr(158) => 'O', chr(225).chr(187).chr(159) => 'o',
		chr(225).chr(187).chr(166) => 'U', chr(225).chr(187).chr(167) => 'u',
		chr(225).chr(187).chr(172) => 'U', chr(225).chr(187).chr(173) => 'u',
		chr(225).chr(187).chr(182) => 'Y', chr(225).chr(187).chr(183) => 'y',
		// tilde
		chr(225).chr(186).chr(170) => 'A', chr(225).chr(186).chr(171) => 'a',
		chr(225).chr(186).chr(180) => 'A', chr(225).chr(186).chr(181) => 'a',
		chr(225).chr(186).chr(188) => 'E', chr(225).chr(186).chr(189) => 'e',
		chr(225).chr(187).chr(132) => 'E', chr(225).chr(187).chr(133) => 'e',
		chr(225).chr(187).chr(150) => 'O', chr(225).chr(187).chr(151) => 'o',
		chr(225).chr(187).chr(160) => 'O', chr(225).chr(187).chr(161) => 'o',
		chr(225).chr(187).chr(174) => 'U', chr(225).chr(187).chr(175) => 'u',
		chr(225).chr(187).chr(184) => 'Y', chr(225).chr(187).chr(185) => 'y',
		// acute accent
		chr(225).chr(186).chr(164) => 'A', chr(225).chr(186).chr(165) => 'a',
		chr(225).chr(186).chr(174) => 'A', chr(225).chr(186).chr(175) => 'a',
		chr(225).chr(186).chr(190) => 'E', chr(225).chr(186).chr(191) => 'e',
		chr(225).chr(187).chr(144) => 'O', chr(225).chr(187).chr(145) => 'o',
		chr(225).chr(187).chr(154) => 'O', chr(225).chr(187).chr(155) => 'o',
		chr(225).chr(187).chr(168) => 'U', chr(225).chr(187).chr(169) => 'u',
		// dot below
		chr(225).chr(186).chr(160) => 'A', chr(225).chr(186).chr(161) => 'a',
		chr(225).chr(186).chr(172) => 'A', chr(225).chr(186).chr(173) => 'a',
		chr(225).chr(186).chr(182) => 'A', chr(225).chr(186).chr(183) => 'a',
		chr(225).chr(186).chr(184) => 'E', chr(225).chr(186).chr(185) => 'e',
		chr(225).chr(187).chr(134) => 'E', chr(225).chr(187).chr(135) => 'e',
		chr(225).chr(187).chr(138) => 'I', chr(225).chr(187).chr(139) => 'i',
		chr(225).chr(187).chr(140) => 'O', chr(225).chr(187).chr(141) => 'o',
		chr(225).chr(187).chr(152) => 'O', chr(225).chr(187).chr(153) => 'o',
		chr(225).chr(187).chr(162) => 'O', chr(225).chr(187).chr(163) => 'o',
		chr(225).chr(187).chr(164) => 'U', chr(225).chr(187).chr(165) => 'u',
		chr(225).chr(187).chr(176) => 'U', chr(225).chr(187).chr(177) => 'u',
		chr(225).chr(187).chr(180) => 'Y', chr(225).chr(187).chr(181) => 'y',
		// Vowels with diacritic (Chinese, Hanyu Pinyin)
		chr(201).chr(145) => 'a',
		// macron
		chr(199).chr(149) => 'U', chr(199).chr(150) => 'u',
		// acute accent
		chr(199).chr(151) => 'U', chr(199).chr(152) => 'u',
		// caron
		chr(199).chr(141) => 'A', chr(199).chr(142) => 'a',
		chr(199).chr(143) => 'I', chr(199).chr(144) => 'i',
		chr(199).chr(145) => 'O', chr(199).chr(146) => 'o',
		chr(199).chr(147) => 'U', chr(199).chr(148) => 'u',
		chr(199).chr(153) => 'U', chr(199).chr(154) => 'u',
		// grave accent
		chr(199).chr(155) => 'U', chr(199).chr(156) => 'u',

		'ª' => 'a',
		'º' => 'o',
		'À' => 'A',
		'Á' => 'A',
		'Â' => 'A',
		'Ã' => 'A',
		'Ä' => 'A',
		'Å' => 'A',
		'Æ' => 'AE',
		'Ç' => 'C',
		'È' => 'E',
		'É' => 'E',
		'Ê' => 'E',
		'Ë' => 'E',
		'Ì' => 'I',
		'Í' => 'I',
		'Î' => 'I',
		'Ï' => 'I',
		'Ð' => 'D',
		'Ñ' => 'N',
		'Ò' => 'O',
		'Ó' => 'O',
		'Ô' => 'O',
		'Õ' => 'O',
		'Ö' => 'O',
		'Ù' => 'U',
		'Ú' => 'U',
		'Û' => 'U',
		'Ü' => 'U',
		'Ý' => 'Y',
		'Þ' => 'TH',
		'ß' => 's',
		'à' => 'a',
		'á' => 'a',
		'â' => 'a',
		'ã' => 'a',
		'ä' => 'a',
		'å' => 'a',
		'æ' => 'ae',
		'ç' => 'c',
		'è' => 'e',
		'é' => 'e',
		'ê' => 'e',
		'ë' => 'e',
		'ì' => 'i',
		'í' => 'i',
		'î' => 'i',
		'ï' => 'i',
		'ð' => 'd',
		'ñ' => 'n',
		'ò' => 'o',
		'ó' => 'o',
		'ô' => 'o',
		'õ' => 'o',
		'ö' => 'o',
		'ø' => 'o',
		'ù' => 'u',
		'ú' => 'u',
		'û' => 'u',
		'ü' => 'u',
		'ý' => 'y',
		'þ' => 'th',
		'ÿ' => 'y',
		'Ø' => 'O',
		// Decompositions for Latin Extended-A.
		'Ā' => 'A',
		'ā' => 'a',
		'Ă' => 'A',
		'ă' => 'a',
		'Ą' => 'A',
		'ą' => 'a',
		'Ć' => 'C',
		'ć' => 'c',
		'Ĉ' => 'C',
		'ĉ' => 'c',
		'Ċ' => 'C',
		'ċ' => 'c',
		'Č' => 'C',
		'č' => 'c',
		'Ď' => 'D',
		'ď' => 'd',
		'Đ' => 'D',
		'đ' => 'd',
		'Ē' => 'E',
		'ē' => 'e',
		'Ĕ' => 'E',
		'ĕ' => 'e',
		'Ė' => 'E',
		'ė' => 'e',
		'Ę' => 'E',
		'ę' => 'e',
		'Ě' => 'E',
		'ě' => 'e',
		'Ĝ' => 'G',
		'ĝ' => 'g',
		'Ğ' => 'G',
		'ğ' => 'g',
		'Ġ' => 'G',
		'ġ' => 'g',
		'Ģ' => 'G',
		'ģ' => 'g',
		'Ĥ' => 'H',
		'ĥ' => 'h',
		'Ħ' => 'H',
		'ħ' => 'h',
		'Ĩ' => 'I',
		'ĩ' => 'i',
		'Ī' => 'I',
		'ī' => 'i',
		'Ĭ' => 'I',
		'ĭ' => 'i',
		'Į' => 'I',
		'į' => 'i',
		'İ' => 'I',
		'ı' => 'i',
		'Ĳ' => 'IJ',
		'ĳ' => 'ij',
		'Ĵ' => 'J',
		'ĵ' => 'j',
		'Ķ' => 'K',
		'ķ' => 'k',
		'ĸ' => 'k',
		'Ĺ' => 'L',
		'ĺ' => 'l',
		'Ļ' => 'L',
		'ļ' => 'l',
		'Ľ' => 'L',
		'ľ' => 'l',
		'Ŀ' => 'L',
		'ŀ' => 'l',
		'Ł' => 'L',
		'ł' => 'l',
		'Ń' => 'N',
		'ń' => 'n',
		'Ņ' => 'N',
		'ņ' => 'n',
		'Ň' => 'N',
		'ň' => 'n',
		'ŉ' => 'n',
		'Ŋ' => 'N',
		'ŋ' => 'n',
		'Ō' => 'O',
		'ō' => 'o',
		'Ŏ' => 'O',
		'ŏ' => 'o',
		'Ő' => 'O',
		'ő' => 'o',
		'Œ' => 'OE',
		'œ' => 'oe',
		'Ŕ' => 'R',
		'ŕ' => 'r',
		'Ŗ' => 'R',
		'ŗ' => 'r',
		'Ř' => 'R',
		'ř' => 'r',
		'Ś' => 'S',
		'ś' => 's',
		'Ŝ' => 'S',
		'ŝ' => 's',
		'Ş' => 'S',
		'ş' => 's',
		'Š' => 'S',
		'š' => 's',
		'Ţ' => 'T',
		'ţ' => 't',
		'Ť' => 'T',
		'ť' => 't',
		'Ŧ' => 'T',
		'ŧ' => 't',
		'Ũ' => 'U',
		'ũ' => 'u',
		'Ū' => 'U',
		'ū' => 'u',
		'Ŭ' => 'U',
		'ŭ' => 'u',
		'Ů' => 'U',
		'ů' => 'u',
		'Ű' => 'U',
		'ű' => 'u',
		'Ų' => 'U',
		'ų' => 'u',
		'Ŵ' => 'W',
		'ŵ' => 'w',
		'Ŷ' => 'Y',
		'ŷ' => 'y',
		'Ÿ' => 'Y',
		'Ź' => 'Z',
		'ź' => 'z',
		'Ż' => 'Z',
		'ż' => 'z',
		'Ž' => 'Z',
		'ž' => 'z',
		'ſ' => 's',
		// Decompositions for Latin Extended-B.
		'Ə' => 'E',
		'ǝ' => 'e',
		'Ș' => 'S',
		'ș' => 's',
		'Ț' => 'T',
		'ț' => 't',
		// Euro sign.
		'€' => 'E',
		// GBP (Pound) sign.
		'£' => '',
		// Vowels with diacritic (Vietnamese). Unmarked.
		'Ơ' => 'O',
		'ơ' => 'o',
		'Ư' => 'U',
		'ư' => 'u',
		// Grave accent.
		'Ầ' => 'A',
		'ầ' => 'a',
		'Ằ' => 'A',
		'ằ' => 'a',
		'Ề' => 'E',
		'ề' => 'e',
		'Ồ' => 'O',
		'ồ' => 'o',
		'Ờ' => 'O',
		'ờ' => 'o',
		'Ừ' => 'U',
		'ừ' => 'u',
		'Ỳ' => 'Y',
		'ỳ' => 'y',
		// Hook.
		'Ả' => 'A',
		'ả' => 'a',
		'Ẩ' => 'A',
		'ẩ' => 'a',
		'Ẳ' => 'A',
		'ẳ' => 'a',
		'Ẻ' => 'E',
		'ẻ' => 'e',
		'Ể' => 'E',
		'ể' => 'e',
		'Ỉ' => 'I',
		'ỉ' => 'i',
		'Ỏ' => 'O',
		'ỏ' => 'o',
		'Ổ' => 'O',
		'ổ' => 'o',
		'Ở' => 'O',
		'ở' => 'o',
		'Ủ' => 'U',
		'ủ' => 'u',
		'Ử' => 'U',
		'ử' => 'u',
		'Ỷ' => 'Y',
		'ỷ' => 'y',
		// Tilde.
		'Ẫ' => 'A',
		'ẫ' => 'a',
		'Ẵ' => 'A',
		'ẵ' => 'a',
		'Ẽ' => 'E',
		'ẽ' => 'e',
		'Ễ' => 'E',
		'ễ' => 'e',
		'Ỗ' => 'O',
		'ỗ' => 'o',
		'Ỡ' => 'O',
		'ỡ' => 'o',
		'Ữ' => 'U',
		'ữ' => 'u',
		'Ỹ' => 'Y',
		'ỹ' => 'y',
		// Acute accent.
		'Ấ' => 'A',
		'ấ' => 'a',
		'Ắ' => 'A',
		'ắ' => 'a',
		'Ế' => 'E',
		'ế' => 'e',
		'Ố' => 'O',
		'ố' => 'o',
		'Ớ' => 'O',
		'ớ' => 'o',
		'Ứ' => 'U',
		'ứ' => 'u',
		// Dot below.
		'Ạ' => 'A',
		'ạ' => 'a',
		'Ậ' => 'A',
		'ậ' => 'a',
		'Ặ' => 'A',
		'ặ' => 'a',
		'Ẹ' => 'E',
		'ẹ' => 'e',
		'Ệ' => 'E',
		'ệ' => 'e',
		'Ị' => 'I',
		'ị' => 'i',
		'Ọ' => 'O',
		'ọ' => 'o',
		'Ộ' => 'O',
		'ộ' => 'o',
		'Ợ' => 'O',
		'ợ' => 'o',
		'Ụ' => 'U',
		'ụ' => 'u',
		'Ự' => 'U',
		'ự' => 'u',
		'Ỵ' => 'Y',
		'ỵ' => 'y',
		// Vowels with diacritic (Chinese, Hanyu Pinyin).
		'ɑ' => 'a',
		// Macron.
		'Ǖ' => 'U',
		'ǖ' => 'u',
		// Acute accent.
		'Ǘ' => 'U',
		'ǘ' => 'u',
		// Caron.
		'Ǎ' => 'A',
		'ǎ' => 'a',
		'Ǐ' => 'I',
		'ǐ' => 'i',
		'Ǒ' => 'O',
		'ǒ' => 'o',
		'Ǔ' => 'U',
		'ǔ' => 'u',
		'Ǚ' => 'U',
		'ǚ' => 'u',
		// Grave accent.
		'Ǜ' => 'U',
		'ǜ' => 'u',
		'Ä' => 'Ae',
		'ä' => 'ae',
		'Ö' => 'Oe',
		'ö' => 'oe',
		'Ü' => 'Ue',
		'ü' => 'ue',
		'ß' => 'ss',
		'Æ' => 'Ae',
		'æ' => 'ae',
		'Ø' => 'Oe',
		'ø' => 'oe',
		'Å' => 'Aa',
		'å' => 'aa',
		'l·l' => 'll',
		'Đ' => 'DJ',
		'đ' => 'dj',
	);

    $string = strtr($string, $chars);

    return $string;

}

function truncate_string($string, $limit, $break=".", $pad="...") {

	// return with no change if string is shorter than $limit
	if (strlen($string) <= $limit) return $string;

	// is $break present between $limit and the end of the string?
	if (false !== ($breakpoint = strpos($string, $break, $limit))) {
		if ($breakpoint < strlen($string) - 1) {
			$string = substr($string, 0, $breakpoint) . $pad;
		}
	}

	return $string;
}

function place_heirarchy($place) {
	switch ($place) {
		case "1": return "5";
			break;

		case "2": return "4";
			break;

		case "3": return "3";
			break;

		case "4": return "2";
			break;

		case "5": return "1";
			break;

		// Literal "HM" (see display_place()'s own "5"/"HM" case) reveals in the same
		// slide position legacy "5"-as-HM data already does.
		case "HM": return "1";
			break;
	}
}

function normalizeClubs($string) {
	$club = strtolower($string);
	$club = preg_replace( "/[^a-z0-9]/i", "", $club );
	$club = preg_replace( '/  +/', ' ', $club );
	return $club;
}

function clean_up_text($text) {
	$r = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	$r = preg_replace( "/\r|\n/", "", $r);
	$r = htmlspecialchars_decode($r);
	return $r;
}

function prep_redirect_link($link) {
	$pattern = array('\'', '"');
	$link = str_replace($pattern, "", $link);
	$link = sterilize($link);
	$link = stripslashes($link);
	$link = html_entity_decode($link);
	$link = htmlspecialchars_decode($link);
	return $link;
}

function display_array_content_style($arrayname,$method,$base_url) {
	include (LANG.'language.lang.php');
	$a = "";
	sort($arrayname);
	foreach ($arrayname as $key => $value) {

		if (is_array($value)) {
			$c = display_array_content($value,'');
			$d = ltrim($c,"0");
			$d = str_replace("-","",$c);
			$a .= "<a href=\"#\" data-toggle=\"modal\" data-target=\"#".$d."\">".$d."</a>";
		}

		else {
			$value = explode("|",$value);
			$e = str_replace("-","",$value[0]);
			$e = ltrim($e,"0");
			$a .= sprintf("<a href=\"#\" data-toggle=\"modal\" data-target=\"#".$value[0]."\" data-tooltip=\"true\" title=\"%s ".$e.": ".$value[1]."\">".$e."</a>",$brew_text_000);
		}
		if ($method == "1") $a .= "";
		if ($method == "2") $a .= "&nbsp;&nbsp;";
		if ($method == "3") $a .= ", ";
	}
	$b = rtrim($a, "&nbsp;&nbsp;");
	$b = rtrim($a, ", ;");
	$b = rtrim($b, "  ");

	return $b;
}

function admin_relocate($user_level,$go,$referrer) {
	$list = FALSE;
	if (strstr($referrer,"list")) $list = TRUE;
	if (($user_level <= 1) && ($go == "entries") && (!$list)) $output = "admin";
	elseif (($user_level <= 1) && ($go == "entries") && ($list)) $output = "list";
	else $output = "list";
	return $output;
}

function scrub_filename($filename) {
	$scrub_characters = array("&" => "", "?" => "", "=" => "", "%" => "", "\"" => "", "'" => "", "$" => "", "*" => "");
	$filename = strtr($filename, $scrub_characters);
	return $filename;
}

function clean_filename($filename) {

	// Get the file extension
	$file_extension = pathinfo($filename, PATHINFO_EXTENSION);

	// Get the file name without the extension 
	$file_name = pathinfo($filename, PATHINFO_FILENAME); 

	// Call function in common.lib.php to convert accented characters to ASCII
	$file_name = remove_accents($file_name);

	// Call function in common.lib.php to remove characters like &, $, etc.
	$file_name = scrub_filename($file_name);

	// Replace spaces with dashes
	$file_name = str_replace(' ', '-', $file_name);

	// Replace underscores with dashes
	$file_name = str_replace('_', '-', $file_name);

	// Remove any remaining special characters
	$file_name = preg_replace('/[^A-Za-z0-9\-\_]/', '', $file_name); 

	// Strip any html or php tags
	$file_name = strip_tags($file_name);

	// Strip any slashes
	$file_name = stripcslashes($file_name);
	$file_name = stripslashes($file_name);

	// Failsafe in case the remove_accents function missed something
	$file_name = filter_var($file_name, FILTER_UNSAFE_RAW, FILTER_FLAG_ENCODE_LOW | FILTER_FLAG_ENCODE_HIGH);

	// Replace two or more dashes together with a single dash
	$file_name = preg_replace('/-+/', '-', $file_name); 

	// Add extension back
	$cleaned_file = $file_name.".".$file_extension;

	return $cleaned_file;

}

/**
 * Version 3.0 Additions
 */

function create_bs_alert($alert_id,$alert_type,$alert_header="",$alert_body="",$alert_icon="",$alert_dismiss="",$alert_stacked=FALSE) {

    if ($alert_dismiss == "no-dismiss") $alert_dismissable = "";
    else $alert_dismissable = "alert-dismissible";

    if ($alert_stacked) $alert_added_classes = "alert-stacked";
    else $alert_added_classes = "d-flex align-items-center alert-full-width";

    $alert_output = sprintf("<div id=\"%s\" class=\"alert alert-%s %s %s fade show %s\" role=\"alert\">",$alert_id,$alert_type,$alert_dismiss,$alert_dismissable,$alert_added_classes);
    if (!empty($alert_header)) {
      $alert_output .= "<h5 class=\"alert-heading\">";
      if (!empty($alert_icon)) $alert_output .= sprintf("<i class=\"fa fa-lg fa-fw %s me-1\"></i>",$alert_icon);
      $alert_output .= "<strong>";
      $alert_output .= $alert_header;
      $alert_output .= "</strong>";
      $alert_output .= "</h5>";
      $alert_output .= "<hr>";
    }
    if ((!empty($alert_icon)) && (empty($alert_header))) $alert_output .= sprintf("<i class=\"fa fa-lg fa-fw %s me-1\"></i>",$alert_icon);
    if (!empty($alert_body)) $alert_output .= "<span>".$alert_body."</span>";
    if (!empty($alert_dismissable)) $alert_output .= "<button type=\"button\" class=\"small btn-close\" data-bs-dismiss=\"alert\" aria-label=\"Close\"></button>";
    // if (!$alert_stacked) $alert_output .= "<p><small><span id=\"alert-closing\">Closing in </span><span id=\"alert-countdown\">15</span></small></p>";
    $alert_output .= "</div>";

    return $alert_output;

}

function create_bs_popover($popover_id,$popover_class,$popover_type,$popover_title,$popover_body,$popover_trigger,$popover_icon,$popover_link_text) {

    // $popover_type can be "button" (typically on its own), "link" or "icon" (typically inline with text)  
    
    // Button
    if ($popover_type == "button") $popover_class .= " btn btn-primary"; 
    $popover_output = "<a class=\"".$popover_class."\" ";
    $popover_output .= "href=\"#\" ";
    $popover_output .= "role=\"button\" ";
    $popover_output .= "data-toggle=\"popover\" ";
    $popover_output .= "title=\"".$popover_title."\" ";
    $popover_output .= "data-trigger=\"".$popover_trigger."\" ";
    $popover_output .= "data-placement=\"auto\" ";
    $popover_output .= "data-html=\"true\" ";
    $popover_output .= "data-content=\"".$popover_body."\"";
    $popover_output .= ">";
    if ($popover_type == "icon") $popover_output .= "<i class=\"".$popover_icon."\"></i>";
    elseif (($popover_type == "button") && (!empty($popover_icon))) {
        $popover_output .= $popover_title." <i class=\"".$popover_icon."\"></i>";
    }
    else $popover_output .= $popover_link_text;
    $popover_output .= "</a>";

    return $popover_output;
}

function simpleEncrypt($data,$key,$salt) {

	$encryption_key = base64_decode($key);
	
	if (HOSTED) {
		$iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('AES-128-CBC'));
		$encrypted = openssl_encrypt($data, 'AES-128-CBC', $encryption_key, 0, $iv);
		$encrypted_data = base64_encode($encrypted . '::' . $iv);
	}

	else {

		if (function_exists('openssl_encrypt')) {
			$iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('AES-128-CBC'));
			$encrypted = openssl_encrypt($data, 'AES-128-CBC', $encryption_key, 0, $iv);
			$encrypted_data = base64_encode($encrypted . '::' . $iv);
		}

		// Use mcrypt if openssl not available; deprecated as of PHP 7.1
		elseif (function_exists('mcrypt_encrypt')) {
			$encrypted_data = base64_encode(mcrypt_encrypt(MCRYPT_RIJNDAEL_256, md5($salt), $data, MCRYPT_MODE_CBC, md5(md5($salt))));
		}

		// Fallback is simple obfuscation with base64 if allowed by function call params
		else {
			$encrypted_data = base64_encode($data);
		}

	}

	return $encrypted_data;
	
}

function simpleDecrypt($data,$key,$salt) {

	$encryption_key = base64_decode($key);
	
	if (HOSTED) {
		list($encrypted_data, $iv) = explode('::', base64_decode($data));
		$decrypted_data = openssl_decrypt($encrypted_data, 'AES-128-CBC', $encryption_key, 0, $iv);
	}
	
	else {
		
		if (function_exists('openssl_decrypt')) {
			list($encrypted_data, $iv) = explode('::', base64_decode($data));
			$decrypted_data = openssl_decrypt($encrypted_data, 'AES-128-CBC', $encryption_key, 0, $iv);
		}

		// Use mcrypt if openssl not available; deprecated as of PHP 7.1
		elseif (function_exists('mcrypt_decrypt')) {
			$decrypted_data = rtrim(mcrypt_decrypt(MCRYPT_RIJNDAEL_256, md5($salt), base64_decode($data), MCRYPT_MODE_CBC, md5(md5($salt))), "\0");
		}

		// Fallback is simple decoding with base64 if allowed by function call params
		else {
			$decrypted_data = base64_decode($data);
		}
	
	}

	return $decrypted_data;

}

/**
 * Moved here from lib/output.lib.php (report generation) so it's also reachable from the
 * process/*.inc.php handlers (which never load output.lib.php) - needed to validate a BJCP
 * Judge ID at entry time rather than only when a report later renders it.
 */
function validate_bjcp_id($input) {
	// BJCP also issues "TEMPDDDD" ids (judges who passed the online exam but not
	// yet the tasting exam) alongside the standard single-letter + 4-digit ids
	if (preg_match('/^TEMP\d{4}$/i', (string) $input)) return TRUE;
	$length = strlen($input);
	if ($length != 5) return FALSE;
	elseif (!preg_match('([a-zA-Z])',$input)) return FALSE;
	else return TRUE;
}

/**
 * Attach entries that have no judging table row to the table that owns their style.
 *
 * Rows in judging_flights were only ever created when a style was added to a
 * table (or when an entry's style was edited). An entry added, or marked as
 * received, AFTER its style was already at a table never got one, so it stayed
 * off that table until the style was removed from the table and added back.
 *
 * Eligible entries mirror what adding a style to a table picks up: every entry
 * in Tables Planning Mode, received entries otherwise. Entries that already
 * have a table are never touched.
 *
 * @param int|null $entry_id Limit the check to one entry; NULL checks all.
 * @return int Number of entries attached.
 */

function judging_flights_sync($entry_id = NULL) {

	require(CONFIG.'config.php');

	$attached = 0;
	$db_conn = NULL;
	$lock_name = $prefix."judging_flights_sync";
	$locked = FALSE;

	try {

		$db_conn = new MysqliDb($connection);
		$flights_table = $prefix."judging_flights";

		// One run at a time. There is no unique key on judging_flights, so two
		// overlapping runs could otherwise both add a row for the same entry.
		$row_lock = $db_conn->rawQueryOne("SELECT GET_LOCK(?, 10) AS got", array($lock_name));
		$locked = ((isset($row_lock['got'])) && ($row_lock['got'] == 1));

		$rows_tables = $db_conn->rawQuery(sprintf("SELECT id, tableStyles FROM `%s` ORDER BY id", $prefix."judging_tables"));

		// Which table owns each style id (the first table wins)
		$style_table = array();
		if (is_array($rows_tables)) foreach ($rows_tables as $row_table) {
			foreach (explode(",", (string) $row_table['tableStyles']) as $style_id) {
				$style_id = (int) trim($style_id);
				if (($style_id > 0) && (!isset($style_table[$style_id]))) $style_table[$style_id] = $row_table['id'];
			}
		}

		$rows_entries = array();
		$key_tables = array();

		if (!empty($style_table)) {

			// Several style sets can share a category and subcategory, so keep
			// every table style under its key along with the set it belongs to.
			$rows_styles = $db_conn->rawQuery(sprintf("SELECT id, brewStyleGroup, brewStyleNum, brewStyleVersion, brewStyleOwn FROM `%s` WHERE id IN (%s) ORDER BY id", $prefix."styles", implode(",", array_keys($style_table))));
			if (is_array($rows_styles)) foreach ($rows_styles as $row_style) {
				$key_tables[strtoupper($row_style['brewStyleGroup']."|".$row_style['brewStyleNum'])][] = array(
					'table' => $style_table[$row_style['id']],
					'version' => (string) $row_style['brewStyleVersion'],
					'custom' => ($row_style['brewStyleOwn'] == "custom")
				);
			}

		}

		if (!empty($key_tables)) {

			// Do not rely on session vars for the judging mode
			$row_prefs = $db_conn->rawQueryOne(sprintf("SELECT * FROM `%s` WHERE id=1", $prefix."judging_preferences"));
			$planning = ((isset($row_prefs['jPrefsTablePlanning'])) && ($row_prefs['jPrefsTablePlanning'] == 1));
			$queued = ((isset($row_prefs['jPrefsQueued'])) && ($row_prefs['jPrefsQueued'] == "Y"));

			$row_style_set = $db_conn->rawQueryOne(sprintf("SELECT prefsStyleSet FROM `%s` WHERE id=1", $prefix."preferences"));
			$style_set = (isset($row_style_set['prefsStyleSet'])) ? (string) $row_style_set['prefsStyleSet'] : "";

			$sql = sprintf("SELECT id, brewCategorySort, brewSubCategory FROM `%s` WHERE 1=1", $prefix."brewing");
			$params = array();
			if (!$planning) $sql .= " AND brewReceived='1'";
			if ($entry_id !== NULL) { $sql .= " AND id=?"; $params[] = (int) $entry_id; }
			$rows_entries = $db_conn->rawQuery($sql, $params);

		}

		if (!empty($rows_entries)) {

			// Entries that already have a table, and rows left with a blank table
			$sql = sprintf("SELECT id, flightEntryID, flightTable FROM `%s`", $flights_table);
			$params = array();
			if ($entry_id !== NULL) { $sql .= " WHERE flightEntryID=?"; $params[] = (int) $entry_id; }
			$rows_flights = $db_conn->rawQuery($sql, $params);

			$has_table = array();
			$blank_row = array();
			if (is_array($rows_flights)) foreach ($rows_flights as $row_flight) {
				if (!empty($row_flight['flightTable'])) $has_table[$row_flight['flightEntryID']] = TRUE;
				else $blank_row[$row_flight['flightEntryID']] = $row_flight['id'];
			}

			// Each table's flights and the round each flight is in (0 = no round yet)
			$table_flights = array();
			$rows_rounds = $db_conn->rawQuery(sprintf("SELECT flightTable, flightNumber, MAX(flightRound) AS flightRound FROM `%s` WHERE flightTable IS NOT NULL GROUP BY flightTable, flightNumber ORDER BY flightTable, flightNumber", $flights_table));
			if (is_array($rows_rounds)) foreach ($rows_rounds as $row_round) {
				if (empty($row_round['flightTable'])) continue;
				$table_flights[$row_round['flightTable']][(int) $row_round['flightNumber']] = (int) $row_round['flightRound'];
			}

			$rows_planning_col = $db_conn->rawQuery(sprintf("SHOW COLUMNS FROM `%s` LIKE 'flightPlanning'", $flights_table));
			$planning_col = (!empty($rows_planning_col));

			// Where a late entry goes at each table, worked out once per run so
			// that entries attached together share a flight.
			$table_target = array();

			foreach ($rows_entries as $row_entry) {

				if (isset($has_table[$row_entry['id']])) continue;

				$key = strtoupper($row_entry['brewCategorySort']."|".$row_entry['brewSubCategory']);
				if (!isset($key_tables[$key])) continue;

				// Prefer the table style from the entry's own style set (same
				// cascade as process_judging_flight_check.inc.php) or a custom style
				$first_character = mb_substr((string) $row_entry['brewCategorySort'], 0, 1);
				$wanted = array($style_set);
				if ($style_set == "BJCP2025") $wanted = array(($first_character == "C") ? "BJCP2025" : "BJCP2021");
				elseif ($style_set == "BJCP2026") {
					if ($first_character == "M") $wanted = array("BJCP2026");
					elseif ($first_character == "C") $wanted = array("BJCP2025");
					else $wanted = array("BJCP2021");
				}
				elseif ($style_set == "AABC2025") $wanted = array("AABC2025", "AABC2022");

				$table_id = NULL;
				foreach ($key_tables[$key] as $candidate) {
					if (($candidate['custom']) || (in_array($candidate['version'], $wanted, TRUE))) { $table_id = $candidate['table']; break; }
				}
				if ($table_id === NULL) {
					// No style of the current set at any table - fall back to the first table
					foreach ($key_tables[$key] as $candidate) {
						if (($table_id === NULL) || ($candidate['table'] < $table_id)) $table_id = $candidate['table'];
					}
				}

				if (isset($blank_row[$row_entry['id']])) {
					$db_conn->where('id', $blank_row[$row_entry['id']]);
					$result = $db_conn->update($flights_table, array('flightTable' => $table_id));
				}

				else {

					if (!isset($table_target[$table_id])) {

						$flights = (isset($table_flights[$table_id])) ? $table_flights[$table_id] : array();
						$last_flight = (!empty($flights)) ? max(array_keys($flights)) : 0;

						// Queued judging, or a table that is still one flight: join flight 1.
						// A table already split into flights gets a new flight after the
						// last one, as when a style is added to a table, so an arranged
						// flight is not changed without anyone deciding it.
						if (($queued) || ($last_flight <= 1)) $target_flight = 1;
						else $target_flight = $last_flight + 1;

						// Join the round of the flight being joined (or of the last flight
						// for a new one). If that flight has no round yet, leave the round
						// empty too. Only a table with no rows at all starts at round 1.
						if (empty($flights)) $target_round = 1;
						else {
							$source_flight = (isset($flights[$target_flight])) ? $target_flight : $last_flight;
							$target_round = ($flights[$source_flight] > 0) ? $flights[$source_flight] : NULL;
						}

						$table_target[$table_id] = array($target_flight, $target_round);

					}

					$data = array(
						'flightTable' => $table_id,
						'flightNumber' => $table_target[$table_id][0],
						'flightEntryID' => $row_entry['id'],
						'flightRound' => $table_target[$table_id][1]
					);
					if ($planning_col) $data['flightPlanning'] = ($planning) ? 1 : 0;
					$result = $db_conn->insert($flights_table, $data);

				}

				if ($result) $attached++;

			}

		}

	}

	catch (Exception $e) {
		// Fall through to release the lock
	}

	if (($locked) && ($db_conn)) {
		try { $db_conn->rawQueryOne("SELECT RELEASE_LOCK(?) AS released", array($lock_name)); }
		catch (Exception $e) { }
	}

	return $attached;

}

?>
