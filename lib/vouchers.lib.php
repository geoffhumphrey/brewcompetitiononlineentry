<?php
/*
 * Module:      vouchers.lib.php
 * Description: Entry-fee credit ledger ("Vouchers") - an admin issues codes
 *              worth N credits; a brewer redeems a code once into their
 *              account, then spends one credit at a time to mark a single
 *              unpaid entry fully paid (brewing.brewPaid = 1), bypassing
 *              the payment gateway for that entry. Credits are indivisible -
 *              one credit always covers exactly one entry, no proportional
 *              math. Entirely separate from the existing
 *              contestEntryFeePassword/brewerDiscount flat-discount
 *              mechanism (lib/common.lib.php's total_fees()/
 *              total_fees_paid()) - this never touches that code path.
 *
 *              All queries here use $db_conn (MysqliDb)'s parameterized
 *              builder - no sprintf()-built SQL strings, matching the
 *              security constraint this feature was built under.
 */

/**
 * Total credits a user has redeemed minus how many they've already spent
 * applying to entries. Never negative - a corrupt/raced state (shouldn't
 * happen given apply_voucher_to_entry()'s own re-check) surfaces as 0
 * credits available rather than a negative balance an admin would have to
 * explain.
 */
function voucher_available_credits($user_id, $prefix, $db_conn) {

	$db_conn->where('user_id', $user_id);
	$total_granted = (int)$db_conn->getValue($prefix."voucher_redemptions", "SUM(credits_granted)");

	$db_conn->where('user_id', $user_id);
	$total_consumed = (int)$db_conn->getValue($prefix."voucher_entry_payments", "COUNT(*)");

	$available = $total_granted - $total_consumed;
	return ($available > 0) ? $available : 0;

}

/**
 * The oldest redemption (FIFO) for this user that still has unspent
 * credits, or null if none. Callers check voucher_available_credits() > 0
 * first; this is still re-derived from the redemption/payment rows
 * themselves rather than trusted from that earlier count, so the two never
 * drift against each other.
 */
function voucher_next_available_redemption($user_id, $prefix, $db_conn) {

	$db_conn->where('user_id', $user_id);
	$db_conn->orderBy('redeemed_at', 'ASC');
	$rows_redemptions = $db_conn->get($prefix."voucher_redemptions");
	if (empty($rows_redemptions)) return null;

	foreach ($rows_redemptions as $row_redemption) {
		$db_conn->where('redemption_id', $row_redemption['id']);
		$consumed = (int)$db_conn->getValue($prefix."voucher_entry_payments", "COUNT(*)");
		if ($consumed < (int)$row_redemption['credits_granted']) return $row_redemption;
	}

	return null;

}

/**
 * Parses an uploaded voucher CSV into the common row shape. Modeled on
 * lib/styles_import.lib.php's two-phase parse -> validate shape
 * (array('ok'=>bool, 'rows'=>..., 'error'=>...)), not the fork's one-shot
 * blind insert.
 *
 * Expected columns: code, credits (required); max_redemptions, expires_at
 * (optional). Column order does not matter.
 */
function voucher_import_parse_csv($file_contents) {

	// Strip a leading UTF-8 BOM, matching styles_import.lib.php's own reasoning.
	if (substr($file_contents, 0, 3) === "\xEF\xBB\xBF") $file_contents = substr($file_contents, 3);

	$handle = fopen('php://temp', 'r+');
	fwrite($handle, $file_contents);
	rewind($handle);

	$header = fgetcsv($handle);
	if (!$header) {
		fclose($handle);
		return array('ok' => FALSE, 'error' => "The uploaded CSV file's header row could not be read.");
	}
	$header = array_map('trim', $header);

	$required_columns = array('code', 'credits');
	$missing_columns = array_diff($required_columns, $header);
	if (!empty($missing_columns)) {
		fclose($handle);
		return array('ok' => FALSE, 'error' => "The uploaded CSV file is missing required column(s): " . implode(", ", $missing_columns) . ".");
	}

	$rows = array();
	while (($csv_row = fgetcsv($handle)) !== FALSE) {
		if ((count($csv_row) == 1) && (trim((string)$csv_row[0]) === '')) continue; // skip blank lines
		$row = array();
		foreach ($header as $i => $col_name) {
			$row[$col_name] = isset($csv_row[$i]) ? trim((string)$csv_row[$i]) : '';
		}
		$rows[] = $row;
	}

	fclose($handle);

	if (empty($rows)) {
		fclose($handle);
		return array('ok' => FALSE, 'error' => "The uploaded CSV file has no data rows.");
	}

	return array('ok' => TRUE, 'rows' => $rows);

}

/**
 * Parses a free-text expires_at date from an uploaded voucher CSV. Unlike
 * the single-create admin form's expires_at field (a date-time-picker that
 * always submits a fixed, unambiguous format regardless of locale - see
 * js_source/app.js's date-time-picker-system), CSV dates are hand-typed
 * free text, so a naive strtotime() would silently assume US-style m/d/Y
 * for any slash-separated date - wrong whenever this installation's actual
 * prefsDateFormat preference is DD/MM/YYYY or YYYY/MM/DD.
 *
 * ISO YYYY-MM-DD (full 4-digit year) is accepted unconditionally
 * (unambiguous in any locale). Any other numeric date - slash- OR hyphen-
 * separated (MM/DD/YYYY, MM-DD-YYYY, DD/MM/YY, DD-MM-YY, etc.) - has its
 * component order interpreted per $prefs_date_format - "1"=MM/DD/YYYY,
 * "2"=DD/MM/YYYY, "3"=YYYY/MM/DD, matching the radio values in
 * admin/site_preferences.admin.php - rather than guessed. A 2-digit year in
 * that second form is expanded using the common pivot (00-68 -> 2000-2068,
 * 69-99 -> 1969-1999); YYYY/MM/DD itself always requires a full 4-digit
 * year, since a leading 2-digit number there isn't a format anyone uses
 * and would just reintroduce ambiguity with day-first short dates. An
 * optional 24-hour HH:MM(:SS) time may follow, separated by a space or "T".
 * When no time is given, defaults to 23:59:59 (end of that date) rather
 * than midnight - "expires 12/31/2026" with no time reads as "valid
 * through the end of Dec 31," not "already expired as Dec 31 begins."
 *
 * $timezone_offset is the prefsTimeZone float the resulting local date/time
 * is interpreted in (defaults to the session's own value) - mktime() has no
 * timezone parameter of its own and would otherwise silently fall back to
 * PHP's ambient default timezone, the same ambient-state fragility
 * to_utc_epoch() (lib/date_time.lib.php) exists to avoid for this exact kind
 * of admin-entered local date/time.
 *
 * Returns array('ok'=>bool, 'timestamp'=>int|null).
 */
function voucher_parse_expires_date($raw, $prefs_date_format, $timezone_offset = null) {

	$raw = trim((string)$raw);
	if ($raw === '') return array('ok' => TRUE, 'timestamp' => null);

	$time_part = '(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?';

	// ISO YYYY-MM-DD - always unambiguous, regardless of preference.
	if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})'.$time_part.'$/', $raw, $m)) {
		$y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3];
	}

	// YYYY/MM/DD preference - the year leads and must be a full 4 digits.
	elseif (($prefs_date_format == "3") && (preg_match('#^(\d{4})[/\-](\d{1,2})[/\-](\d{1,2})'.$time_part.'$#', $raw, $m))) {
		$y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3];
	}

	// MM/DD/YYYY or DD/MM/YYYY preference, year either 2 or 4 digits.
	elseif (preg_match('#^(\d{1,2})[/\-](\d{1,2})[/\-](\d{2}|\d{4})'.$time_part.'$#', $raw, $m)) {
		$first = (int)$m[1]; $second = (int)$m[2];
		$y = (strlen($m[3]) == 2) ? ((((int)$m[3]) < 69) ? 2000 + (int)$m[3] : 1900 + (int)$m[3]) : (int)$m[3];
		if ($prefs_date_format == "2") { $d = $first; $mo = $second; } // DD/MM/YY(YY)
		else { $mo = $first; $d = $second; } // MM/DD/YY(YY) - default/"1"
	}

	else {
		return array('ok' => FALSE, 'timestamp' => null);
	}

	$time_given = (isset($m[4])) && ($m[4] !== '');
	$h = $time_given ? (int)$m[4] : 23;
	$mi = $time_given ? (int)$m[5] : 59;
	$s = ((isset($m[6])) && ($m[6] !== '')) ? (int)$m[6] : ($time_given ? 0 : 59);

	if (!checkdate($mo, $d, $y)) return array('ok' => FALSE, 'timestamp' => null);

	if ($timezone_offset === null) $timezone_offset = isset($_SESSION['prefsTimeZone']) ? $_SESSION['prefsTimeZone'] : 0;
	$tz = get_timezone($timezone_offset);

	try {
		$dt = new DateTime(sprintf('%04d-%02d-%02d %02d:%02d:%02d', $y, $mo, $d, $h, $mi, $s), new DateTimeZone($tz));
	}
	catch (Exception $e) {
		return array('ok' => FALSE, 'timestamp' => null);
	}

	return array('ok' => TRUE, 'timestamp' => $dt->getTimestamp());

}

/**
 * Validates parsed voucher CSV rows against shape rules and against each
 * other (in-file duplicate codes). DB-level duplicate-code checking against
 * already-existing codes happens at confirm time (admin/vouchers.admin.php),
 * matching styles_import's own parse/validate-now, write-at-confirm split.
 *
 * $prefs_date_format and $timezone_offset drive voucher_parse_expires_date()
 * above; both default to this installation's own preferences when not
 * explicitly passed.
 *
 * Returns one row per input row: array('code','credits','max_redemptions',
 * 'expires_at','valid','errors').
 */
function voucher_import_validate($rows, $prefs_date_format = null, $timezone_offset = null) {

	if ($prefs_date_format === null) $prefs_date_format = isset($_SESSION['prefsDateFormat']) ? $_SESSION['prefsDateFormat'] : "1";
	if ($timezone_offset === null) $timezone_offset = isset($_SESSION['prefsTimeZone']) ? $_SESSION['prefsTimeZone'] : 0;
	$prefs_date_format_names = array("1" => "MM/DD/YYYY", "2" => "DD/MM/YYYY", "3" => "YYYY/MM/DD");
	$expected_date_formats = "YYYY-MM-DD or " . (isset($prefs_date_format_names[$prefs_date_format]) ? $prefs_date_format_names[$prefs_date_format] : "MM/DD/YYYY");

	$seen_codes = array();
	$validated = array();

	foreach ($rows as $row) {

		$errors = array();

		// trim(), not sterilize() - sterilize()'s HTML-entity-encoding step
		// would otherwise permanently corrupt any code containing
		// &/</>/"/' (e.g. "&" becoming the literal text "&amp;").
		$code = strtoupper(trim((string)($row['code'] ?? '')));
		$credits_raw = trim((string)($row['credits'] ?? ''));
		$max_redemptions_raw = trim((string)($row['max_redemptions'] ?? ''));
		$expires_raw = trim((string)($row['expires_at'] ?? ''));

		if ($code === '') $errors[] = "Missing code.";
		elseif (!preg_match('/^[\x21-\x7E]{1,64}$/', $code)) $errors[] = "Code must be 1-64 characters, no spaces.";

		if (($code !== '') && (isset($seen_codes[$code]))) $errors[] = "Duplicate code within this file.";
		if ($code !== '') $seen_codes[$code] = TRUE;

		if ($credits_raw === '') $errors[] = "Missing credits.";
		elseif ((!ctype_digit($credits_raw)) || ((int)$credits_raw < 1)) $errors[] = "Credits must be a whole number of 1 or more.";

		$max_redemptions = null;
		if ($max_redemptions_raw !== '') {
			if ((!ctype_digit($max_redemptions_raw)) || ((int)$max_redemptions_raw < 1)) $errors[] = "Max Redemptions must be a whole number of 1 or more, if given.";
			else $max_redemptions = (int)$max_redemptions_raw;
		}

		// Parsed via voucher_parse_expires_date() (not strtotime()'s
		// US-biased guess) into a Unix timestamp, matching this app's own
		// int(11) date-column convention (e.g. style_sets_imported.createdOn).
		$expires_at = null;
		if ($expires_raw !== '') {
			$parsed_date = voucher_parse_expires_date($expires_raw, $prefs_date_format, $timezone_offset);
			if (!$parsed_date['ok']) $errors[] = "Expires At could not be parsed as a date. Expected format: ".$expected_date_formats.".";
			else $expires_at = $parsed_date['timestamp'];
		}

		$validated[] = array(
			'code' => $code,
			'credits' => $credits_raw,
			'max_redemptions' => $max_redemptions,
			'expires_at' => $expires_at,
			'valid' => empty($errors),
			'errors' => $errors
		);

	}

	return $validated;

}
?>
