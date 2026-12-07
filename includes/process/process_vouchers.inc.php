<?php
/*
 * Module:      process_vouchers.inc.php
 * Description: Brewer-facing voucher actions - redeem_voucher (redeem a
 *              code into the logged-in brewer's own account) and
 *              apply_voucher_to_entry (spend one banked credit to mark one
 *              of the brewer's own unpaid entries paid). Both are real POST
 *              actions, so both are already covered by
 *              includes/process.inc.php's blanket CSRF token check before
 *              this file is included - apply_voucher_to_entry originally
 *              shipped as a bare GET icon link with no CSRF protection at
 *              all; converted to POST (pub/brewer_entries.pub.php's shared
 *              hidden form) specifically to close that gap, since it's a
 *              financial state change (spends a credit, flips brewPaid).
 *
 *              All DB access uses $db_conn (MysqliDb)'s parameterized
 *              builder - no sprintf()-built SQL strings. Every lookup here
 *              is explicitly scoped to $_SESSION['user_id'], never trusting
 *              a request parameter alone, so one brewer can never redeem/
 *              apply against another brewer's entries or credits.
 */

require_once (LIB.'vouchers.lib.php');

$voucher_errors = array();
$voucher_message = "";

$redirect_target = (isset($_SERVER['HTTP_REFERER'])) ? clean_up_url($_SERVER['HTTP_REFERER']) : $base_url."index.php?section=list";

// userLevel > 2 (not just != 2) - this app's own convention is that admin
// levels (0, 1) can always do what a brewer (2) can, e.g.
// process_brewing.inc.php:41's identical "userLevel <= 1 => allowed"
// override for adding/editing entries. The strict != 2 check wrongly
// locked an admin testing/using their own account out of redeeming.
if ((!isset($_SESSION['loginUsername'])) || (!isset($_SESSION['userLevel'])) || ($_SESSION['userLevel'] > 2)) {
	$voucher_errors[] = "Not authorized.";
}

elseif (!session_pref_enabled('prefsVouchers', 1)) {
	$voucher_errors[] = "Vouchers are not enabled for this competition.";
}

// --------------------------- Redeem a code into the brewer's own account ------------------------------- //

elseif ($action == "redeem_voucher") {

	// trim(), not sterilize() - sterilize()'s HTML-entity-encoding step
	// would otherwise permanently corrupt any code containing
	// &/</>/"/' (e.g. "&" becoming the literal text "&amp;").
	$voucher_code = strtoupper(trim((string)($_POST['voucher_code'] ?? '')));

	if (($voucher_code === '') || (!preg_match('/^[\x21-\x7E]{1,64}$/', $voucher_code))) {
		$voucher_errors[] = "Please enter a valid voucher code.";
	}

	else {

		$db_conn->where('code', $voucher_code);
		$row_voucher = $db_conn->getOne($prefix."voucher_codes");

		if (empty($row_voucher)) {
			$voucher_errors[] = "That voucher code was not found.";
		}

		elseif (empty($row_voucher['is_active'])) {
			$voucher_errors[] = "That voucher code is no longer active.";
		}

		elseif ((!empty($row_voucher['expires_at'])) && ((int)$row_voucher['expires_at'] < time())) {
			$voucher_errors[] = "That voucher code has expired.";
		}

		elseif ((!empty($row_voucher['max_redemptions'])) && ((int)$row_voucher['redeemed_count'] >= (int)$row_voucher['max_redemptions'])) {
			$voucher_errors[] = "That voucher code has already reached its maximum number of redemptions.";
		}

		else {

			$db_conn->where('voucher_code_id', $row_voucher['id']);
			$db_conn->where('user_id', $_SESSION['user_id']);
			$row_already_redeemed = $db_conn->getOne($prefix."voucher_redemptions");

			if (!empty($row_already_redeemed)) {
				$voucher_errors[] = "You have already redeemed that voucher code.";
			}

			else {

				// No real transactions available on this schema (MyISAM, matching
				// every other table in this app) - insert the redemption first,
				// then conditionally bump redeemed_count, and roll back the
				// redemption insert if that update loses a last-second race
				// against the voucher's own redemption cap. Mirrors the fork's
				// own insert-then-conditional-update-then-compensating-delete
				// pattern, which is the correct approach here, not a shortcut.
				$redemption_id = $db_conn->insert($prefix."voucher_redemptions", array(
					'voucher_code_id' => $row_voucher['id'],
					'user_id' => $_SESSION['user_id'],
					'credits_granted' => $row_voucher['credits_granted'],
					'redeemed_at' => time()
				));

				if (!$redemption_id) {
					$voucher_errors[] = "Your redemption could not be saved. Please try again.";
				}

				else {

					$db_conn->where('id', $row_voucher['id']);
					if (!empty($row_voucher['max_redemptions'])) $db_conn->where('redeemed_count', (int)$row_voucher['max_redemptions'], '<');
					$update_result = $db_conn->update($prefix."voucher_codes", array('redeemed_count' => $row_voucher['redeemed_count'] + 1, 'updated_at' => time()));

					if ((!$update_result) || ($db_conn->count == 0)) {
						$db_conn->where('id', $redemption_id);
						$db_conn->delete($prefix."voucher_redemptions");
						$voucher_errors[] = "That voucher code just reached its maximum number of redemptions. Please try a different code.";
					}

					else {
						$voucher_message = "Voucher redeemed! " . (int)$row_voucher['credits_granted'] . " credit(s) added to your account.";
					}

				}

			}

		}

	}

}

// --------------------------- Spend one credit on one of the brewer's own unpaid entries ------------------------------- //

elseif ($action == "apply_voucher_to_entry") {

	// Posted, not read from $_GET - this is now a real POST (see this
	// file's own header comment), so the entry id travels as a hidden
	// form field rather than a query-string param.
	$apply_entry_id = (int)($_POST['id'] ?? 0);
	$db_conn->where('id', $apply_entry_id);
	$db_conn->where('brewBrewerId', $_SESSION['user_id']);
	$row_entry = $db_conn->getOne($prefix."brewing", "id,brewPaid");

	if (empty($row_entry)) {
		$voucher_errors[] = "Entry not found.";
	}

	elseif ($row_entry['brewPaid'] == 1) {
		$voucher_errors[] = "That entry is already marked paid.";
	}

	else {

		$available_credits = voucher_available_credits($_SESSION['user_id'], $prefix, $db_conn);

		if ($available_credits < 1) {
			$voucher_errors[] = "You don't have any available voucher credits.";
		}

		else {

			// Guard against a duplicate apply landing twice on the same entry
			// (double submit, back-button resubmit, etc.) - the unique key on
			// entry_id also enforces this at the DB level as a second layer.
			$db_conn->where('entry_id', $row_entry['id']);
			$row_existing_payment = $db_conn->getOne($prefix."voucher_entry_payments");

			if (!empty($row_existing_payment)) {
				$voucher_errors[] = "A voucher credit has already been applied to that entry.";
			}

			else {

				$row_redemption = voucher_next_available_redemption($_SESSION['user_id'], $prefix, $db_conn);

				$payment_id = $db_conn->insert($prefix."voucher_entry_payments", array(
					'entry_id' => $row_entry['id'],
					'user_id' => $_SESSION['user_id'],
					'redemption_id' => (!empty($row_redemption)) ? $row_redemption['id'] : null,
					'created_at' => time()
				));

				if (!$payment_id) {
					$voucher_errors[] = "Your voucher credit could not be applied. Please try again.";
				}

				else {

					$db_conn->where('id', $row_entry['id']);
					$db_conn->where('brewBrewerId', $_SESSION['user_id']);
					// Not just "= 0" - brewing.brewPaid is a nullable tinyint, and
					// plenty of still-unpaid entries (anything never explicitly
					// marked either way) sit at NULL rather than 0. This is the
					// same "unpaid" condition process_brewing.inc.php's own
					// $view=="unpaid" filters already use, not a new convention.
					// Getting this wrong doesn't throw - it just makes this race
					// guard match 0 rows, so the apply silently rolls back as if
					// something failed, with no real explanation of why.
					$db_conn->where("(brewPaid = '' OR brewPaid = '0' OR brewPaid IS NULL)", array());
					$update_result = $db_conn->update($prefix."brewing", array('brewPaid' => 1));

					if ((!$update_result) || ($db_conn->count == 0)) {
						$db_conn->where('id', $payment_id);
						$db_conn->delete($prefix."voucher_entry_payments");
						$voucher_errors[] = "Your voucher credit could not be applied. Please try again.";
					}

					else {
						$voucher_message = "Voucher credit applied - this entry is now marked paid.";
					}

				}

			}

		}

	}

}

// A dedicated session key, not the shared $_SESSION['error_output'] bucket -
// headers.inc.php's own "list" case (msg 17/18) reads these two keys
// directly and unsets them, the same way every other numbered message on
// this page is rendered by pub/alerts.pub.php near the top of the page,
// instead of a bespoke inline alert lower down on the Vouchers panel.
if (!empty($voucher_errors)) $_SESSION['voucher_errors'] = $voucher_errors;
if (!empty($voucher_message)) $_SESSION['voucher_message'] = $voucher_message;

// clean_up_url() already strips any pre-existing &msg=X from the referrer's
// own query string, so this is always the only msg param on the redirect.
if (!empty($voucher_errors)) $redirect_target .= "&msg=18";
elseif (!empty($voucher_message)) $redirect_target .= "&msg=17";

$redirect_target = prep_redirect_link($redirect_target);
$redirect_go_to = sprintf("Location: %s", $redirect_target);
?>
