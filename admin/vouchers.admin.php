<?php
/**
 * Module:      vouchers.admin.php
 * Description: Admin management for Vouchers (entry-fee credit codes) -
 *              create a single code, bulk-import codes via CSV, toggle a
 *              code active/inactive, and view redemption/usage stats.
 *              Self-posts to this same page for every action (mirrors
 *              admin/styles_import.admin.php's self-post + is_valid_*_token()
 *              pattern), including the CSV import's two-phase parse ->
 *              validate -> session-staged preview -> explicit confirm flow,
 *              rather than a one-shot blind insert.
 *
 *              All SQL here uses $db_conn (MysqliDb)'s parameterized
 *              builder - no sprintf()-built query strings - and every
 *              value rendered into the page is escaped with h() at the
 *              point of output.
 */

// Redirect if directly accessed without authenticated session, or if the
// feature is disabled - this page self-guards rather than trusting the
// router (index.legacy.php) alone, so a direct hit behaves the same way.
if ((!isset($_SESSION['loginUsername'])) || ((isset($_SESSION['loginUsername'])) && ($_SESSION['userLevel'] > 0)) || (!session_pref_enabled('prefsVouchers', 1))) {
    if (function_exists('redirect_or_exit')) redirect_or_exit("../../403.php");
    else { header("Location: ../../403.php"); exit(); }
}

require_once (LIB.'vouchers.lib.php');

function is_valid_vouchers_token() {
    return (
        isset($_POST['user_session_token']) &&
        isset($_SESSION['user_session_token']) &&
        (hash_equals($_SESSION['user_session_token'], $_POST['user_session_token']))
    );
}

$vouchers_ext_allowed = array('.csv');
$vouchers_ext_denied = array('php', 'php3', 'php4', 'phtml', 'exe');
$vouchers_max_size = 1000000; // 1 MB - short code/credit rows, not media

$vouchers_upload_error = "";
$vouchers_create_error = "";
$vouchers_create_success = "";
$vouchers_import_report = null;

$voucher_codes_table_exists = table_exists($prefix."voucher_codes");

// --------------------------- Create a single code ------------------------------- //

if (($_SERVER['REQUEST_METHOD'] == "POST") && (isset($_POST['voucher_create'])) && ($voucher_codes_table_exists)) {

    if (!is_valid_vouchers_token()) {
        $vouchers_create_error = "Security token validation failed. Please refresh and try again.";
    }

    else {

        // trim(), not sterilize() - sterilize()'s HTML-entity-encoding step
        // would otherwise permanently corrupt any code containing
        // &/</>/"/' (e.g. "&" becoming the literal text "&amp;").
        $code = strtoupper(trim((string)($_POST['voucher_code'] ?? '')));
        if ($code === '') $code = strtoupper(bin2hex(random_bytes(4)));

        $credits_raw = trim((string)($_POST['voucher_credits'] ?? ''));
        $max_redemptions_raw = trim((string)($_POST['voucher_max_redemptions'] ?? ''));
        $expires_raw = trim((string)($_POST['voucher_expires_at'] ?? ''));

        if (!preg_match('/^[\x21-\x7E]{1,64}$/', $code)) {
            $vouchers_create_error = "Code must be 1-64 characters, no spaces.";
        }

        elseif ((!ctype_digit($credits_raw)) || ((int)$credits_raw < 1)) {
            $vouchers_create_error = "Credits must be a whole number of 1 or more.";
        }

        else {

            $max_redemptions = null;
            $expires_at = null;
            $parse_error = "";

            if ($max_redemptions_raw !== '') {
                if ((!ctype_digit($max_redemptions_raw)) || ((int)$max_redemptions_raw < 1)) $parse_error = "Max Redemptions must be a whole number of 1 or more, if given.";
                else $max_redemptions = (int)$max_redemptions_raw;
            }

            if (($parse_error === "") && ($expires_raw !== '')) {
                // No colon means no time was given (the date-time-picker-system
                // widget normally always includes one, but this field is still
                // plain text) - default to end of that date, not midnight, so
                // "expires 12/31/2026" reads as valid through Dec 31, not
                // already expired as Dec 31 begins.
                $expires_parse_input = (strpos($expires_raw, ':') === FALSE) ? $expires_raw." 23:59:59" : $expires_raw;
                // to_utc_epoch() (lib/date_time.lib.php), not strtotime() - the
                // picker submits wall time in the admin's configured
                // prefsTimeZone, and strtotime() has no timezone parameter of
                // its own, so it silently falls back to PHP's ambient default
                // timezone instead. That ambient default is supposed to already
                // match prefsTimeZone (bootstrap.php calls
                // date_default_timezone_set() for it), but to_utc_epoch() was
                // written specifically so this kind of admin-entered local
                // date/time never depends on that global state actually being
                // correct at the moment it runs - same reasoning as
                // getTimeZoneDateTime() using an explicit DateTimeZone to
                // render it back out.
                $expires_timestamp = to_utc_epoch($expires_parse_input, $_SESSION['prefsTimeZone']);
                if ($expires_timestamp === FALSE) $parse_error = "Expires At could not be parsed as a date.";
                else $expires_at = $expires_timestamp;
            }

            if ($parse_error !== "") {
                $vouchers_create_error = $parse_error;
            }

            else {

                $db_conn->where('code', $code);
                $row_duplicate = $db_conn->getOne($prefix."voucher_codes");

                if (!empty($row_duplicate)) {
                    $vouchers_create_error = "That code already exists. Please choose a different code.";
                }

                else {

                    $new_id = $db_conn->insert($prefix."voucher_codes", array(
                        'code' => $code,
                        'credits_granted' => (int)$credits_raw,
                        'max_redemptions' => $max_redemptions,
                        'expires_at' => $expires_at,
                        'is_active' => 1,
                        'created_at' => time()
                    ));

                    if (!$new_id) $vouchers_create_error = "The voucher code could not be saved. Please try again.";
                    else $vouchers_create_success = "Voucher code \"".$code."\" created.";

                }

            }

        }

    }

}

// --------------------------- Edit a code ------------------------------- //

// Admin navigates here via a plain GET action=edit&id=<id> link (the same
// convention admin/sponsors.admin.php and most other admin pages use for
// Edit), using the $action/$id globals every admin page already gets for
// free from includes/url_variables.inc.php - no extra router wiring was
// needed, only this save handler and the edit-view markup further down.
// Credits, Max Redemptions, and Expires At can always be changed; the code
// itself can only be changed while redeemed_count is still 0 - once a code
// has actually been redeemed, renaming it would desync it from the
// voucher_redemptions/voucher_entry_payments rows already recorded against
// it (those reference this row's id, not its code, so nothing would break,
// but a brewer who already redeemed/was shown the old code renaming out
// from under them serves no purpose and is just confusing).
if (($_SERVER['REQUEST_METHOD'] == "POST") && (isset($_POST['voucher_edit'])) && ($voucher_codes_table_exists)) {

    if (!is_valid_vouchers_token()) {
        $vouchers_create_error = "Security token validation failed. Please refresh and try again.";
    }

    else {

        $edit_id = (int)($_POST['voucher_edit_id'] ?? 0);
        $db_conn->where('id', $edit_id);
        $row_being_edited = $db_conn->getOne($prefix."voucher_codes");

        if (empty($row_being_edited)) {
            $vouchers_create_error = "That voucher code could not be found.";
        }

        else {

            $credits_raw = trim((string)($_POST['voucher_credits'] ?? ''));
            $max_redemptions_raw = trim((string)($_POST['voucher_max_redemptions'] ?? ''));
            $expires_raw = trim((string)($_POST['voucher_expires_at'] ?? ''));

            if ((!ctype_digit($credits_raw)) || ((int)$credits_raw < 1)) {
                $vouchers_create_error = "Credits must be a whole number of 1 or more.";
            }

            else {

                $max_redemptions = null;
                $expires_at = null;
                $parse_error = "";

                if ($max_redemptions_raw !== '') {
                    if ((!ctype_digit($max_redemptions_raw)) || ((int)$max_redemptions_raw < 1)) $parse_error = "Max Redemptions must be a whole number of 1 or more, if given.";
                    else $max_redemptions = (int)$max_redemptions_raw;
                }

                if (($parse_error === "") && ($expires_raw !== '')) {
                    $expires_parse_input = (strpos($expires_raw, ':') === FALSE) ? $expires_raw." 23:59:59" : $expires_raw;
                    $expires_timestamp = to_utc_epoch($expires_parse_input, $_SESSION['prefsTimeZone']);
                    if ($expires_timestamp === FALSE) $parse_error = "Expires At could not be parsed as a date.";
                    else $expires_at = $expires_timestamp;
                }

                // Left exactly as stored once redeemed_count > 0, regardless of
                // what was posted (a disabled field still submits its old value).
                $code = $row_being_edited['code'];
                if (($parse_error === "") && ((int)$row_being_edited['redeemed_count'] === 0)) {
                    $code_raw = strtoupper(trim((string)($_POST['voucher_code'] ?? '')));
                    if (!preg_match('/^[\x21-\x7E]{1,64}$/', $code_raw)) {
                        $parse_error = "Code must be 1-64 characters, no spaces.";
                    }
                    elseif ($code_raw !== $row_being_edited['code']) {
                        $db_conn->where('code', $code_raw);
                        $db_conn->where('id', $edit_id, '!=');
                        $row_duplicate = $db_conn->getOne($prefix."voucher_codes");
                        if (!empty($row_duplicate)) {
                            $parse_error = "That code already exists. Please choose a different code.";
                        }
                        else {
                            $code = $code_raw;
                        }
                    }
                }

                if ($parse_error !== "") {
                    $vouchers_create_error = $parse_error;
                }

                else {

                    $db_conn->where('id', $edit_id);
                    $db_conn->update($prefix."voucher_codes", array(
                        'code' => $code,
                        'credits_granted' => (int)$credits_raw,
                        'max_redemptions' => $max_redemptions,
                        'expires_at' => $expires_at,
                        'updated_at' => time()
                    ));

                    $vouchers_create_success = "Voucher code \"".$code."\" updated.";
                    $action = "default";

                }

            }

        }

    }

}

// --------------------------- Toggle a code active/inactive ------------------------------- //

// Token-protected self-post (not the bare-GET-icon-link convention this
// codebase otherwise uses for row actions, e.g. pub/brewer_entries.pub.php's
// $delete_link) - a GET request carries the admin's session cookie
// automatically, so a bare GET here would let a crafted link/image on any
// other page silently toggle a code while the admin is logged in elsewhere.
// One shared hidden form + confirm modal below (not a <form> per row)
// posts voucher_row_action/voucher_row_action_id for both this and the
// delete action next to it.
if (($_SERVER['REQUEST_METHOD'] == "POST") && (isset($_POST['voucher_row_action'])) && ($_POST['voucher_row_action'] === "toggle") && ($voucher_codes_table_exists)) {

    if (!is_valid_vouchers_token()) {
        $vouchers_create_error = "Security token validation failed. Please refresh and try again.";
    }
    else {

        $toggle_id = (int)($_POST['voucher_row_action_id'] ?? 0);
        $db_conn->where('id', $toggle_id);
        $row_toggle = $db_conn->getOne($prefix."voucher_codes");

        if (!empty($row_toggle)) {
            $db_conn->where('id', $toggle_id);
            $db_conn->update($prefix."voucher_codes", array('is_active' => ($row_toggle['is_active'] ? 0 : 1), 'updated_at' => time()));
        }

    }

}

// --------------------------- Delete a code ------------------------------- //

// Only allowed while redeemed_count is still 0 - once a code has ever
// granted credits, deleting the voucher_codes row would orphan the
// voucher_redemptions rows already made against it (voucher_available_credits()
// sums those independently of whether the code row still exists, so the
// credits already banked would survive regardless, but the audit trail of
// what they came from would not). Deactivate already covers taking a
// used code out of future circulation.
//
// Token-protected self-post, same reasoning as the toggle action above -
// shares the same hidden form/modal, distinguished by voucher_row_action.
if (($_SERVER['REQUEST_METHOD'] == "POST") && (isset($_POST['voucher_row_action'])) && ($_POST['voucher_row_action'] === "delete") && ($voucher_codes_table_exists)) {

    if (!is_valid_vouchers_token()) {
        $vouchers_create_error = "Security token validation failed. Please refresh and try again.";
    }
    else {

        $delete_id = (int)($_POST['voucher_row_action_id'] ?? 0);
        $db_conn->where('id', $delete_id);
        $row_delete = $db_conn->getOne($prefix."voucher_codes");

        if (!empty($row_delete)) {
            if ((int)$row_delete['redeemed_count'] > 0) {
                $vouchers_create_error = "That voucher code has already been redeemed and can no longer be deleted. Deactivate it instead.";
            }
            else {
                $db_conn->where('id', $delete_id);
                $db_conn->where('redeemed_count', 0);
                $db_conn->delete($prefix."voucher_codes");
                $vouchers_create_success = "Voucher code \"".$row_delete['code']."\" deleted.";
            }
        }

    }

}

// --------------------------- Delete ALL codes ------------------------------- //

// End-of-competition-cycle reset, not a per-code action - unlike the single
// delete above, this isn't blocked by redeemed_count since it isn't trying
// to preserve the audit trail; it wipes it on purpose. Clears all three
// Vouchers tables (codes, redemptions, and applied-credit records) so the
// ledger starts clean for the next cycle rather than leaving orphaned
// redemption/usage rows behind that voucher_available_credits() and the
// "Who Redeemed?" report would keep surfacing against codes that no longer
// exist.
//
// Token-protected self-post, not a bare GET - this is the highest-blast-
// radius action on the page (an irreversible full-ledger wipe), so unlike
// the per-row toggle/delete above it gets its own dedicated hidden form/
// modal rather than sharing the codebase's usual bare-GET-icon-link
// convention.
//
// Gated on $show_presentation (the same "results have been published"
// flag that drives the results_published JS var elsewhere, e.g.
// admin/sidebar.admin.php/eval/dashboard.eval.php - set TRUE once
// prefsDisplayWinners/prefsWinnerDelay say winners are visible) so this
// can't wipe the ledger mid-competition. Checked here too, not just on
// the button's visibility, in case the form is ever submitted directly.
if (($_SERVER['REQUEST_METHOD'] == "POST") && (isset($_POST['voucher_delete_all'])) && ($voucher_codes_table_exists)) {

    if (!is_valid_vouchers_token()) {
        $vouchers_create_error = "Security token validation failed. Please refresh and try again.";
    }
    elseif (!$show_presentation) {
        $vouchers_create_error = "Voucher codes can only be mass-deleted once results have been published.";
    }
    else {
        $db_conn->rawQuery(sprintf("TRUNCATE `%s`", $prefix."voucher_codes"));
        if (table_exists($prefix."voucher_redemptions")) $db_conn->rawQuery(sprintf("TRUNCATE `%s`", $prefix."voucher_redemptions"));
        if (table_exists($prefix."voucher_entry_payments")) $db_conn->rawQuery(sprintf("TRUNCATE `%s`", $prefix."voucher_entry_payments"));

        $vouchers_create_success = "All voucher codes, redemption history, and applied-credit records have been deleted.";
    }

}

// --------------------------- CSV bulk import: phase 1 - upload, parse, validate ------------------------------- //

if (($_SERVER['REQUEST_METHOD'] == "POST") && (isset($_POST['vouchers_import_upload'])) && ($voucher_codes_table_exists)) {

    if (!is_valid_vouchers_token()) {
        $vouchers_upload_error = "Security token validation failed. Please refresh and try again.";
    }

    else {

        if ((!isset($_FILES['vouchers_import_file'])) || (!is_array($_FILES['vouchers_import_file'])) || (!isset($_FILES['vouchers_import_file']['error']))) {
            $vouchers_upload_error = "Please choose a file to upload.";
        }

        elseif ($_FILES['vouchers_import_file']['error'] !== UPLOAD_ERR_OK) {
            $vouchers_upload_error = "The file upload failed. Please try again.";
        }

        elseif ($_FILES['vouchers_import_file']['size'] > $vouchers_max_size) {
            $vouchers_upload_error = "The uploaded file is too large. Maximum size is 1 MB.";
        }

        else {

            $orig_name = $_FILES['vouchers_import_file']['name'];
            $file_extension_array = explode('.', $orig_name);
            $file_extension_bare = strtolower(end($file_extension_array));
            $file_extension = "." . $file_extension_bare;

            $file_mime = mime_content_type($_FILES['vouchers_import_file']['tmp_name']);

            if (in_array($file_extension_bare, $vouchers_ext_denied)) {
                $vouchers_upload_error = "That file type is not allowed.";
            }

            elseif (!in_array($file_extension, $vouchers_ext_allowed)) {
                $vouchers_upload_error = "Please upload a .csv file.";
            }

            elseif ((stripos($file_mime, "text") === FALSE) && (stripos($file_mime, "csv") === FALSE)) {
                $vouchers_upload_error = "The uploaded file does not appear to be a valid CSV file.";
            }

            else {

                $file_contents = file_get_contents($_FILES['vouchers_import_file']['tmp_name']);
                $parsed = voucher_import_parse_csv($file_contents);

                if (!$parsed['ok']) {
                    $vouchers_upload_error = $parsed['error'];
                }

                else {

                    $validated_rows = voucher_import_validate($parsed['rows'], $_SESSION['prefsDateFormat'] ?? "1");

                    // Cross-check each still-valid row's code against codes already
                    // in the database - in-file duplicates are already caught by
                    // voucher_import_validate() above.
                    foreach ($validated_rows as &$validated_row) {
                        if (!$validated_row['valid']) continue;
                        $db_conn->where('code', $validated_row['code']);
                        $row_existing = $db_conn->getOne($prefix."voucher_codes");
                        if (!empty($row_existing)) {
                            $validated_row['valid'] = FALSE;
                            $validated_row['errors'][] = "A voucher with this code already exists.";
                        }
                    }
                    unset($validated_row);

                    $vouchers_import_report = array('rows' => $validated_rows);

                    $has_valid_rows = FALSE;
                    foreach ($validated_rows as $r) { if ($r['valid']) { $has_valid_rows = TRUE; break; } }

                    if ($has_valid_rows) {
                        $_SESSION['vouchers_import_staged'] = json_encode($vouchers_import_report);
                        $_SESSION['vouchers_import_staged_at'] = time();
                    }
                    else {
                        unset($_SESSION['vouchers_import_staged']);
                        unset($_SESSION['vouchers_import_staged_at']);
                    }

                    $staged_report_immediate = $vouchers_import_report;

                }

            }

        }

    }

}

// --------------------------- CSV bulk import: phase 2 - explicit confirm ------------------------------- //

if (($_SERVER['REQUEST_METHOD'] == "POST") && (isset($_POST['vouchers_import_confirm'])) && ($voucher_codes_table_exists)) {

    if ((is_valid_vouchers_token()) && (isset($_SESSION['vouchers_import_staged'])) && (isset($_SESSION['vouchers_import_staged_at'])) && ((time() - $_SESSION['vouchers_import_staged_at']) < 1800)) {

        $staged = json_decode($_SESSION['vouchers_import_staged'], true);
        $include_rows = (isset($_POST['include_row'])) && (is_array($_POST['include_row'])) ? array_map('intval', $_POST['include_row']) : array();

        $imported_count = 0;
        $skipped_count = 0;

        if (!empty($staged['rows'])) {
            foreach ($staged['rows'] as $i => $row) {

                if (!$row['valid']) continue;
                if (!in_array($i, $include_rows)) { $skipped_count++; continue; }

                // Duplicate codes could have appeared since the file was staged
                // (another admin importing/creating in the meantime) - re-check
                // right before writing, same reasoning as the single-create form.
                $db_conn->where('code', $row['code']);
                $row_existing = $db_conn->getOne($prefix."voucher_codes");
                if (!empty($row_existing)) { $skipped_count++; continue; }

                $new_id = $db_conn->insert($prefix."voucher_codes", array(
                    'code' => $row['code'],
                    'credits_granted' => (int)$row['credits'],
                    'max_redemptions' => $row['max_redemptions'],
                    'expires_at' => $row['expires_at'],
                    'is_active' => 1,
                    'created_at' => time()
                ));

                if ($new_id) $imported_count++;
                else $skipped_count++;

            }
        }

        unset($_SESSION['vouchers_import_staged']);
        unset($_SESSION['vouchers_import_staged_at']);

        $vouchers_create_success = $imported_count." voucher code(s) imported.".(($skipped_count > 0) ? " ".$skipped_count." row(s) skipped." : "");

    }

    else {
        unset($_SESSION['vouchers_import_staged']);
        unset($_SESSION['vouchers_import_staged_at']);
        $vouchers_upload_error = "That import could not be confirmed (it may have expired). Please upload the file again.";
    }

}

// --------------------------- CSV bulk import: abort ------------------------------- //

// A plain GET icon/button link, same convention (and same low stakes - this
// only clears the admin's own staged preview, no DB write) as the toggle/
// delete links above, and matching styles_import.admin.php's own Abort
// Import link exactly.
if (isset($_GET['vouchers_import_abort'])) {
    unset($_SESSION['vouchers_import_staged']);
    unset($_SESSION['vouchers_import_staged_at']);
}

// Prefer the report just computed above over whatever's staged in session,
// matching styles_import.admin.php's own reasoning (the meta-errors / all-
// rows-invalid cases are deliberately never persisted to session).
if (isset($staged_report_immediate)) {
    $vouchers_import_report = $staged_report_immediate;
}
elseif ((isset($_SESSION['vouchers_import_staged'])) && (isset($_SESSION['vouchers_import_staged_at'])) && ((time() - $_SESSION['vouchers_import_staged_at']) < 1800)) {
    $vouchers_import_report = json_decode($_SESSION['vouchers_import_staged'], true);
}
else {
    $vouchers_import_report = null;
}

$vouchers_import_confirmable = FALSE;
if ($vouchers_import_report !== null) {
    foreach ($vouchers_import_report['rows'] as $r) { if ($r['valid']) { $vouchers_import_confirmable = TRUE; break; } }
}

// Row being edited, if any - plain GET action=edit&id=<id> navigation
// (admin/sponsors.admin.php's own Edit-link convention), using the
// $action/$id globals every admin page already gets from
// includes/url_variables.inc.php.
$row_voucher_edit = null;
if (($action == "edit") && ($voucher_codes_table_exists)) {
    $db_conn->where('id', (int)$id);
    $row_voucher_edit = $db_conn->getOne($prefix."voucher_codes");
    if (empty($row_voucher_edit)) {
        $action = "default";
        if (empty($vouchers_create_error)) $vouchers_create_error = "That voucher code could not be found.";
    }
}

// Existing codes, for the management list.
$rows_voucher_codes = array();
$credits_used_by_code = array();
$redeemers_by_code = array();
if ($voucher_codes_table_exists) {
    $db_conn->orderBy("created_at", "DESC");
    $rows_voucher_codes = $db_conn->get($prefix."voucher_codes");
    if (!$rows_voucher_codes) $rows_voucher_codes = array();

    if (table_exists($prefix."voucher_entry_payments")) {
        $usage_sql = "SELECT vr.voucher_code_id AS code_id, COUNT(vep.id) AS credits_used
                       FROM ".$prefix."voucher_entry_payments vep
                       JOIN ".$prefix."voucher_redemptions vr ON vr.id = vep.redemption_id
                       GROUP BY vr.voucher_code_id";
        $usage_rows = $db_conn->rawQuery($usage_sql);
        if ($usage_rows) {
            foreach ($usage_rows as $usage_row) $credits_used_by_code[$usage_row['code_id']] = (int)$usage_row['credits_used'];
        }
    }

    // Who redeemed each code, for the "Who redeemed?" child-row toggle below.
    // brewer.uid is the same user_id voucher_redemptions.user_id stores
    // (both ultimately trace back to users.id - see includes/db/common.db.php's
    // own session-hydration JOIN). Not every user has a brewer row (e.g. an
    // admin-only account with no entries), so this falls back to the login
    // username when brewer name fields are empty.
    $redeemers_sql = "SELECT vr.voucher_code_id AS code_id, vr.redeemed_at,
                              b.brewerLastName AS last_name, b.brewerFirstName AS first_name,
                              u.user_name AS user_name
                       FROM ".$prefix."voucher_redemptions vr
                       LEFT JOIN ".$prefix."brewer b ON b.uid = vr.user_id
                       LEFT JOIN ".$prefix."users u ON u.id = vr.user_id
                       ORDER BY last_name ASC, first_name ASC";
    $redeemer_rows = $db_conn->rawQuery($redeemers_sql);
    if ($redeemer_rows) {
        foreach ($redeemer_rows as $redeemer_row) {
            if ((!empty($redeemer_row['last_name'])) || (!empty($redeemer_row['first_name']))) {
                $redeemer_name = trim($redeemer_row['last_name'].", ".$redeemer_row['first_name'], ", ");
            }
            else $redeemer_name = $redeemer_row['user_name'];
            $redeemers_by_code[$redeemer_row['code_id']][] = array(
                'name' => $redeemer_name,
                'redeemed_at' => getTimeZoneDateTime($_SESSION['prefsTimeZone'], $redeemer_row['redeemed_at'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time-no-gmt")
            );
        }
    }
}

// Table footer totals. The credits-applied dollar figure reuses
// total_fees_paid_vouchers() (lib/common.lib.php) rather than a flat
// credits x entry_fee estimate, so it stays consistent with the same
// discount-tier-aware figure shown on the admin dashboard sidebar - that
// math only makes sense once a credit is actually applied to a specific
// brewer's entry. Credits ISSUED have no brewer/discount context yet (a
// code isn't tied to anyone until redeemed), so their face value is just
// a flat credits x base entry fee - the simplest honest answer to "what
// are these worth if fully used."
$voucher_totals_credits_granted = 0;
$voucher_totals_redeemed_count = 0;
$voucher_totals_credits_used = 0;
foreach ($rows_voucher_codes as $row_code_total) {
    $voucher_totals_credits_granted += (int)$row_code_total['credits_granted'];
    $voucher_totals_redeemed_count += (int)$row_code_total['redeemed_count'];
    $voucher_totals_credits_used += isset($credits_used_by_code[$row_code_total['id']]) ? (int)$credits_used_by_code[$row_code_total['id']] : 0;
}
$voucher_totals_credits_granted_value = $voucher_totals_credits_granted * $_SESSION['contestEntryFee'];
$voucher_totals_credits_used_value = total_fees_paid_vouchers($_SESSION['contestEntryFee'], $_SESSION['contestEntryFee2'], $_SESSION['contestEntryFeeDiscount'], $_SESSION['contestEntryFeeDiscountNum'], $_SESSION['contestEntryCap'], $_SESSION['contestEntryFeePasswordNum']);

?>
<p class="lead">Issue voucher codes worth one or more entry-fee credits. Participants redeem codes on their Entries page, then spend one credit at a time to mark a single unpaid entry as paid.</p>

<?php if (!$voucher_codes_table_exists) { ?>
<div class="alert alert-warning">The Vouchers database tables haven't been created yet. Load the site's homepage once to run the pending update, then return to this page.</div>
<?php } else { ?>

<?php if (!empty($vouchers_create_error)) { ?>
<div class="alert alert-danger"><?php echo h($vouchers_create_error); ?></div>
<?php } ?>
<?php if (!empty($vouchers_create_success)) { ?>
<div class="alert alert-success"><i class="fa fa-lg fa-check-circle"></i> <?php echo h($vouchers_create_success); ?></div>
<?php } ?>
<?php if (!empty($vouchers_upload_error)) { ?>
<div class="alert alert-danger"><?php echo h($vouchers_upload_error); ?></div>
<?php } ?>

<?php if (($action == "edit") && ($row_voucher_edit !== null)) { ?>

<p><a class="btn btn-default" href="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers"><span class="fa fa-eye"></span> View All Voucher Codes</a></p>
<h3>Edit Voucher Code</h3>
<form class="form-horizontal" data-toggle="validator" role="form" method="post" action="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers&amp;action=edit&amp;id=<?php echo (int)$row_voucher_edit['id']; ?>" novalidate>
<input type="hidden" name="user_session_token" value="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
<input type="hidden" name="voucher_edit" value="1">
<input type="hidden" name="voucher_edit_id" value="<?php echo (int)$row_voucher_edit['id']; ?>">
<div class="form-group">
    <label for="voucher_code" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Code</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <?php if ((int)$row_voucher_edit['redeemed_count'] === 0) { ?>
        <input class="form-control" type="text" name="voucher_code" id="voucher_code" maxlength="64" pattern="[!-~]{1,64}" data-error="1-64 characters, no spaces" value="<?php echo h($row_voucher_edit['code']); ?>" required>
        <?php } else { ?>
        <input class="form-control" type="text" value="<?php echo h($row_voucher_edit['code']); ?>" disabled>
        <div class="help-block">This code has already been redeemed and can no longer be renamed.</div>
        <?php } ?>
    </div>
</div>
<div class="form-group">
    <label for="voucher_credits" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Credits</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input class="form-control" type="number" min="1" step="1" name="voucher_credits" id="voucher_credits" value="<?php echo (int)$row_voucher_edit['credits_granted']; ?>" required>
        <div class="help-block">How many entry fees this code covers once redeemed.</div>
    </div>
</div>
<div class="form-group">
    <label for="voucher_max_redemptions" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Max Redemptions</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input class="form-control" type="number" min="1" step="1" name="voucher_max_redemptions" id="voucher_max_redemptions" value="<?php if (!empty($row_voucher_edit['max_redemptions'])) echo (int)$row_voucher_edit['max_redemptions']; ?>">
        <div class="help-block">Leave blank for unlimited brewers to redeem this same code (each brewer may still redeem it only once).</div>
    </div>
</div>
<div class="form-group">
    <label for="voucher_expires_at" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Expires At</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input class="form-control date-time-picker-system" type="text" name="voucher_expires_at" id="voucher_expires_at" value="<?php if (!empty($row_voucher_edit['expires_at'])) echo h(getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_voucher_edit['expires_at'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "system", "date-time-system")); ?>">
        <div class="help-block">Leave blank for no expiration. Interpreted in this site's configured time zone (<?php echo h((new DateTime('now', new DateTimeZone(get_timezone($_SESSION['prefsTimeZone']))))->format('T')); ?>), not the browser's local time zone.</div>
    </div>
</div>
<div class="row">
    <div class="col-lg-2 col-md-3 col-sm-4 col-xs-12"></div>
    <div class="bcoem-admin-element hidden-print col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input type="submit" class="btn btn-primary" value="Save Changes">
    </div>
</div>
</form>

<?php } else { ?>

<div class="row">
    <div class="col-xs-6">
        <h3>Existing Voucher Codes</h3>
    </div>
    <?php if ((!empty($rows_voucher_codes)) && ($show_presentation)) { ?>
    <div class="col-xs-6">
        <p class="pull-right"><a class="btn btn-danger hide-loader" role="button" href="javascript:void(0);" data-toggle="modal" data-target="#voucherDeleteAllModal" data-tooltip="true" data-placement="top" title="Available now that results have been published"><span class="fa fa-fw fa-trash-o"></span> Delete All Voucher Codes</a></p>
    </div>
    <form id="voucherDeleteAllForm" method="post" action="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers" style="display:none;">
        <input type="hidden" name="user_session_token" value="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="voucher_delete_all" value="1">
    </form>
    <div class="modal fade" id="voucherDeleteAllModal" tabindex="-1" role="dialog" aria-labelledby="voucherDeleteAllModalLabel">
        <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="voucherDeleteAllModalLabel">Please Confirm</h4>
            </div>
            <div class="modal-body">
                <p>Delete ALL voucher codes? This will permanently delete every voucher code, all redemption history, and all applied-credit records for every competition. This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" data-dismiss="modal" onclick="document.getElementById('voucherDeleteAllForm').submit();">Yes</button>
            </div>
        </div>
        </div>
    </div>
    <?php } ?>
</div>
<?php if (empty($rows_voucher_codes)) { ?>
<p>No voucher codes have been created yet.</p>
<?php } else { ?>
<div class="table-responsive" style="margin-bottom:25px;">
    <table class="table table-bordered table-striped" id="sortable-voucher-codes">
    <thead>
        <tr>
            <th>Code</th>
            <th>Credits</th>
            <th>Redeemed</th>
            <th>Credits Applied</th>
            <th>Expires</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($rows_voucher_codes as $row_code) {
        $credits_used = isset($credits_used_by_code[$row_code['id']]) ? $credits_used_by_code[$row_code['id']] : 0;
        $max_redemptions_display = (!empty($row_code['max_redemptions'])) ? h($row_code['max_redemptions']) : "&infin;";
        $redeemers_for_code = isset($redeemers_by_code[$row_code['id']]) ? $redeemers_by_code[$row_code['id']] : array();
    ?>
    <tr>
        <td><code><?php echo h($row_code['code']); ?></code></td>
        <td><?php echo (int)$row_code['credits_granted']; ?></td>
        <td>
            <?php echo (int)$row_code['redeemed_count']; ?> / <?php echo $max_redemptions_display; ?>
            <?php if (!empty($redeemers_for_code)) { ?>
            <a style="margin-left: 5px;" class="voucher-redeemers-toggle hide-loader" href="javascript:void(0);" data-toggle="tooltip" data-placement="top" title="Who redeemed this voucher?" data-redeemers="<?php echo h(json_encode($redeemers_for_code)); ?>"><i class="fa fa-fw fa-users"></i></a>
            <?php } ?>
        </td>
        <td><?php echo (int)$credits_used; ?></td>
        <td><?php echo (!empty($row_code['expires_at'])) ? h(getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_code['expires_at'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time")) : "&mdash;"; ?></td>
        <td>
            <?php echo (!empty($row_code['is_active'])) ? "<span class=\"label label-success\">Active</span>" : "<span class=\"label label-default\">Inactive</span>"; ?>
            <?php if ((!empty($row_code['expires_at'])) && ((int)$row_code['expires_at'] < time())) { ?> <span style="color:#000;" class="label label-warning">Expired</span><?php } ?>
        </td>
        <td>
            <?php if (!empty($row_code['is_active'])) { ?>
            <a class="hide-loader voucher-row-action" href="javascript:void(0);" data-toggle="tooltip" data-placement="top" title="Deactivate" data-confirm-text="Deactivate voucher code &ldquo;<?php echo h($row_code['code']); ?>&rdquo;? It can no longer be redeemed until reactivated." data-voucher-action="toggle" data-voucher-id="<?php echo (int)$row_code['id']; ?>"><span class="fa fa-fw fa-lg fa-eye-slash"></span></a>
            <?php } else { ?>
            <a class="hide-loader voucher-row-action" href="javascript:void(0);" data-toggle="tooltip" data-placement="top" title="Activate" data-voucher-action="toggle" data-voucher-id="<?php echo (int)$row_code['id']; ?>"><span class="fa fa-fw fa-lg fa-eye"></span></a>
            <?php } ?>
            <a class="hide-loader" href="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers&amp;action=edit&amp;id=<?php echo (int)$row_code['id']; ?>" data-toggle="tooltip" data-placement="top" title="Edit"><span class="fa fa-fw fa-lg fa-pencil"></span></a>
            <?php if ((int)$row_code['redeemed_count'] === 0) { ?>
            <a class="hide-loader voucher-row-action" href="javascript:void(0);" data-toggle="tooltip" data-placement="top" title="Delete" data-confirm-text="Delete voucher code &ldquo;<?php echo h($row_code['code']); ?>&rdquo;? This cannot be undone." data-voucher-action="delete" data-voucher-id="<?php echo (int)$row_code['id']; ?>"><span class="fa fa-fw fa-lg fa-trash-o"></span></a>
            <?php } ?>
        </td>
    </tr>
    <?php } ?>
    </tbody>
    <tfoot>
        <tr>
            <th>Totals</th>
            <th><?php echo (int)$voucher_totals_credits_granted; ?> &bull; <span class="text-primary"><?php echo $currency_symbol.number_format($voucher_totals_credits_granted_value,2); ?></span> <span class="text-muted small">(minimum)</span></th>
            <th><?php echo (int)$voucher_totals_redeemed_count; ?></th>
            <th><?php echo (int)$voucher_totals_credits_used; ?> &bull; <span class="text-danger"><?php echo $currency_symbol.number_format($voucher_totals_credits_used_value['total'],2); ?></span></th>
            <th></th>
            <th></th>
            <th></th>
        </tr>
    </tfoot>
    </table>
</div>

<!-- Shared hidden form + confirm modal for the per-row toggle/delete actions
     above - a single POST target distinguished by voucher_row_action/
     voucher_row_action_id, rather than a separate <form> per row. -->
<form id="voucherRowActionForm" method="post" action="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers" style="display:none;">
    <input type="hidden" name="user_session_token" value="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="voucher_row_action" id="voucher_row_action_type" value="">
    <input type="hidden" name="voucher_row_action_id" id="voucher_row_action_id" value="">
</form>
<div class="modal fade" id="voucherRowActionModal" tabindex="-1" role="dialog" aria-labelledby="voucherRowActionModalLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="voucherRowActionModalLabel">Please Confirm</h4>
        </div>
        <div class="modal-body" id="voucherRowActionModalBody"></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" id="voucherRowActionModalYes" data-dismiss="modal">Yes</button>
        </div>
    </div>
    </div>
</div>

<script type="text/javascript" language="javascript">
$(document).ready(function() {
	$('#sortable-voucher-codes').dataTable({
		"bPaginate": false,
		"sDom": 'rt',
		"bStateSave": false,
		"bLengthChange": false,
		"aaSorting": [[0,'asc']],
		"aoColumns": [
			null,
			null,
			null,
			null,
			null,
			null,
			{ "asSorting": [  ] }
			]
	});

	// "Who redeemed?" child row - the redeemer list for each code is
	// embedded as a data-redeemers JSON attribute on the toggle link
	// (rendered server-side, no extra request), so this just builds/tears
	// down the child row via DataTables' own row().child() API - the
	// supported way to attach an extra row that survives a column sort,
	// unlike a plain inserted <tr> DataTables doesn't know about.
	var vouchersTable = $('#sortable-voucher-codes').DataTable();

	$('#sortable-voucher-codes tbody').on('click', 'a.voucher-redeemers-toggle', function(e) {
		e.preventDefault();
		var $toggle = $(this);
		var row = vouchersTable.row($toggle.closest('tr'));

		if (row.child.isShown()) {
			row.child.hide();
			return;
		}

		var redeemers = $toggle.data('redeemers') || [];
		var $list = $('<table class="table table-condensed table-bordered" style="margin:0;"><thead><tr style="background-color:#eaeaea"><th class="small" width="20%">Redeemed By</th><th class="small">Date/Time Redeemed</th></tr></thead></table>');
		var $tbody = $('<tbody></tbody>');

		redeemers.forEach(function(redeemer) {
			var $tr = $('<tr></tr>');
			$('<td class="small"></td>').text(redeemer.name).appendTo($tr);
			$('<td class="small"></td>').text(redeemer.redeemed_at).appendTo($tr);
			$tbody.append($tr);
		});

		$list.append($tbody);
		row.child($list).show();
	});

	// Per-row toggle/delete - posts to the shared hidden form above instead
	// of navigating via a bare GET href, so these state-changing actions
	// require this page's own CSRF token rather than being triggerable by
	// a crafted link/image while the admin is logged in elsewhere.
	$('#sortable-voucher-codes tbody').on('click', 'a.voucher-row-action', function(e) {
		e.preventDefault();
		var $link = $(this);
		var confirmText = $link.data('confirm-text');

		var doSubmit = function() {
			$('#voucher_row_action_type').val($link.data('voucher-action'));
			$('#voucher_row_action_id').val($link.data('voucher-id'));
			$('#voucherRowActionForm').trigger('submit');
		};

		if (!confirmText) {
			doSubmit();
			return;
		}

		$('#voucherRowActionModalBody').text(confirmText);
		$('#voucherRowActionModalYes').off('click').on('click', doSubmit);
		$('#voucherRowActionModal').modal('show');
	});
});
</script>
<?php } ?>

<button class="btn btn-dark" type="button" data-toggle="collapse" data-target="#create-voucher-code" aria-expanded="false" aria-controls="create-voucher-code">Create a Voucher Code</button>
<div style="margin-top:15px;" class="collapse" id="create-voucher-code">
<h3>Create a Voucher Code</h3>
<form class="form-horizontal" data-toggle="validator" role="form" method="post" action="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers" novalidate>
<input type="hidden" name="user_session_token" value="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
<input type="hidden" name="voucher_create" value="1">
<div class="form-group">
    <label for="voucher_code" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Code</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input class="form-control" type="text" name="voucher_code" id="voucher_code" maxlength="64" pattern="[!-~]{1,64}" data-error="1-64 characters, no spaces">
        <div class="help-block">Leave blank to generate a random code.</div>
    </div>
</div>
<div class="form-group">
    <label for="voucher_credits" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Credits</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input class="form-control" type="number" min="1" step="1" name="voucher_credits" id="voucher_credits" value="1" required>
        <div class="help-block">How many entry fees this code covers once redeemed.</div>
    </div>
</div>
<div class="form-group">
    <label for="voucher_max_redemptions" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Max Redemptions</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input class="form-control" type="number" min="1" step="1" name="voucher_max_redemptions" id="voucher_max_redemptions">
        <div class="help-block">Leave blank for unlimited brewers to redeem this same code (each brewer may still redeem it only once).</div>
    </div>
</div>
<div class="form-group">
    <label for="voucher_expires_at" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Expires At</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input class="form-control date-time-picker-system" type="text" name="voucher_expires_at" id="voucher_expires_at">
        <div class="help-block">Leave blank for no expiration. Interpreted in this site's configured time zone (<?php echo h((new DateTime('now', new DateTimeZone(get_timezone($_SESSION['prefsTimeZone']))))->format('T')); ?>), not the browser's local time zone.</div>
    </div>
</div>
<div class="row">
    <div class="col-lg-2 col-md-3 col-sm-4 col-xs-12"></div>
    <div class="bcoem-admin-element hidden-print col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input type="submit" class="btn btn-primary" value="Create">
    </div>
</div>
</form>
</div>

<?php if (!$vouchers_import_confirmable) { ?>
<?php
$vouchers_prefs_date_format_names = array("1" => "MM/DD/YYYY", "2" => "DD/MM/YYYY", "3" => "YYYY/MM/DD");
$vouchers_expected_date_format = isset($vouchers_prefs_date_format_names[$_SESSION['prefsDateFormat'] ?? "1"]) ? $vouchers_prefs_date_format_names[$_SESSION['prefsDateFormat'] ?? "1"] : "MM/DD/YYYY";
?>
<button class="btn btn-dark" type="button" data-toggle="collapse" data-target="#import-voucher-codes" aria-expanded="false" aria-controls="import-voucher-codes">Bulk Import Voucher Codes (CSV)</button>
<div style="margin-top:15px;" class="collapse" id="import-voucher-codes">
<h3>Bulk Import Voucher Codes (CSV)</h3>
<p class="alert alert-info" style="margin-top: 15px;"><i class="fa fa-lg fa-fw fa-info-circle"></i> <strong>To import a series of voucher codes,</strong> your CSV file should contain the following header columns: <code>code, credits</code> (required), <code>max_redemptions, expires_at</code> (optional). <code>expires_at</code> must be <code>YYYY-MM-DD</code> or this installation's configured date format, <code><?php echo h($vouchers_expected_date_format); ?></code>; an optional 24-hour time (<code>HH:MM</code>) may follow, interpreted in this site's configured time zone (<?php echo h((new DateTime('now', new DateTimeZone(get_timezone($_SESSION['prefsTimeZone']))))->format('T')); ?>). Maximum file size is 1 MB.</p>
<form class="form-horizontal hide-loader-form-submit" data-toggle="validator" role="form" method="post" action="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers" enctype="multipart/form-data" novalidate>
<input type="hidden" name="user_session_token" value="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
<input type="hidden" name="vouchers_import_upload" value="1">
<div class="form-group">
    <label for="vouchers_import_file" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">File</label>
    <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <div class="fileinput fileinput-new" data-provides="fileinput">
            <span class="btn btn-default btn-file"><span>Choose CSV File</span><input type="file" name="vouchers_import_file" id="vouchers_import_file" accept=".csv" required /></span>
            <span class="fileinput-filename text-success"></span> <span class="fileinput-new text-danger">No file chosen...</span>
        </div>
    </div>
</div>
<div class="row">
    <div class="col-lg-2 col-md-3 col-sm-4 col-xs-12"></div>
    <div class="bcoem-admin-element hidden-print col-lg-6 col-md-6 col-sm-8 col-xs-12">
        <input type="submit" class="btn btn-primary" value="Upload and Validate">
    </div>
</div>
</form>
</div>
<?php } ?>

<?php if ($vouchers_import_report !== null) {
    $valid_count = 0;
    $invalid_count = 0;
    foreach ($vouchers_import_report['rows'] as $r) { if ($r['valid']) $valid_count++; else $invalid_count++; }
?>
<h3>Import Validation</h3>
<p class="alert alert-info" style="margin-bottom: 15px;"><i class="fa fa-lg fa-fw fa-info-circle"></i> Select or deselect individual rows to import, then select Confirm or Abort below.</p>
<p><?php echo $valid_count; ?> row(s) valid, <?php echo $invalid_count; ?> row(s) with errors. Rows with errors will not be imported unless fixed and re-uploaded.</p>
<?php if ($valid_count > 0) { ?>
<form method="post" action="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers">
<input type="hidden" name="user_session_token" value="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
<input type="hidden" name="vouchers_import_confirm" value="1">
<?php } ?>
<table class="table table-bordered table-striped">
    <tr>
        <th width="1%"><?php if ($valid_count > 0) { ?><input type="checkbox" id="select-all-import-rows" checked title="Select/deselect all rows to import"><?php } ?></th>
        <th>Code</th>
        <th>Credits</th>
        <th>Max Redemptions</th>
        <th>Expires</th>
        <th>Errors</th>
    </tr>
<?php foreach ($vouchers_import_report['rows'] as $i => $r) { ?>
    <tr class="<?php echo $r['valid'] ? '' : 'danger'; ?>">
        <td><?php if ($r['valid']) { ?><input type="checkbox" name="include_row[]" value="<?php echo (int)$i; ?>" checked><?php } else { ?><span class="fa fa-fw fa-times text-danger"></span><?php } ?></td>
        <td><?php echo h($r['code']); ?></td>
        <td><?php echo h($r['credits']); ?></td>
        <td><?php echo (!empty($r['max_redemptions'])) ? h($r['max_redemptions']) : "&infin;"; ?></td>
        <td><?php echo (!empty($r['expires_at'])) ? h(getTimeZoneDateTime($_SESSION['prefsTimeZone'], $r['expires_at'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time")) : "&mdash;"; ?></td>
        <td><?php if (!empty($r['errors'])) echo h(implode(" ", $r['errors'])); ?></td>
    </tr>
<?php } ?>
</table>
<?php if ($valid_count > 0) { ?>
<script type="text/javascript" language="javascript">
$(document).ready(function () {
  const $selectAll = $('#select-all-import-rows');
  const $rowBoxes = $('input[name="include_row[]"]');
  $selectAll.on('change', function () { $rowBoxes.prop('checked', $selectAll.prop('checked')); });
  $rowBoxes.on('change', function () { $selectAll.prop('checked', $rowBoxes.length === $rowBoxes.filter(':checked').length); });
});
</script>
<div>
<input type="submit" class="btn btn-primary" value="Confirm Import">
</div>
</form>
<?php } ?>
<div style="margin-top: 5px;">
<a class="btn btn-danger hide-loader" href="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers&amp;vouchers_import_abort=1" data-confirm="Are you sure you want to abort this import? The uploaded data will be discarded and nothing will be saved.">Abort Import</a>
</div>
<?php } ?>

<?php } // end if (($action == "edit") && ($row_voucher_edit !== null)) ?>

<?php } // end if ($voucher_codes_table_exists) ?>
