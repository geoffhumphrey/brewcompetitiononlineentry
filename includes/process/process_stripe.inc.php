<?php

require_once(INCLUDES.'stripe_payment.inc.php');

try {
	if (strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST' || empty($_SESSION['user_id'])) {
		throw new RuntimeException("A signed-in entrant is required to start Stripe Checkout.");
	}
	if (($_SESSION['prefsStripe'] ?? "N") !== "Y") {
		throw new RuntimeException("Stripe payments are not enabled.");
	}

	$db_conn->where('id', 1);
	$row_stripe_prefs = $db_conn->getOne($prefix."preferences", "prefsStripeSecretKey,prefsStripeWebhookSecret,prefsCurrency");
	if (empty($row_stripe_prefs['prefsStripeSecretKey']) || empty($row_stripe_prefs['prefsStripeWebhookSecret'])) {
		throw new RuntimeException("Stripe API and webhook keys must both be configured.");
	}

	$secret_key = simpleDecrypt(
		$row_stripe_prefs['prefsStripeSecretKey'],
		base64_encode(bin2hex($password)),
		base64_encode(bin2hex($server_root))
	);
	if (!is_string($secret_key) || $secret_key === '') {
		throw new RuntimeException("The saved Stripe API key could not be decrypted.");
	}

	$uid = (int) $_SESSION['user_id'];
	$entry_fee = total_fees(
		$_SESSION['contestEntryFee'],
		$_SESSION['contestEntryFee2'],
		$_SESSION['contestEntryFeeDiscount'],
		$_SESSION['contestEntryFeeDiscountNum'],
		$_SESSION['contestEntryCap'],
		$_SESSION['contestEntryFeePasswordNum'],
		$uid,
		"default",
		$_SESSION['comp_id']
	);
	$paid_entry_fee = total_fees_paid(
		$_SESSION['contestEntryFee'],
		$_SESSION['contestEntryFee2'],
		$_SESSION['contestEntryFeeDiscount'],
		$_SESSION['contestEntryFeeDiscountNum'],
		$_SESSION['contestEntryCap'],
		$_SESSION['contestEntryFeePasswordNum'],
		$uid,
		"default",
		$_SESSION['comp_id']
	);
	$amount_due = round((float) $entry_fee - (float) $paid_entry_fee, 2);

	$db_conn->where('brewBrewerID', $uid);
	$db_conn->where('brewConfirmed', '1');
	$rows_stripe_entries = $db_conn->get($prefix."brewing", null, "id,brewPaid");
	$entry_ids = array();
	if ($rows_stripe_entries) {
		foreach ($rows_stripe_entries as $row_stripe_entry) {
			if ($row_stripe_entry['brewPaid'] != "1") $entry_ids[] = (int) $row_stripe_entry['id'];
		}
	}
	if (empty($entry_ids) || $amount_due <= 0) {
		throw new RuntimeException("There is no unpaid confirmed entry balance to pay.");
	}

	// Shared with PayPal's own surcharge in pub/pay.pub.php - when enabled, the
	// entrant is charged the entry balance grossed up so the competition still
	// nets the full amount after Stripe's own cut. brewPaid is still a flat
	// paid/unpaid flag (same as PayPal's own confirmation path in
	// includes/db/entries.db.php), so charging the grossed-up amount here
	// doesn't need any corresponding change to how entries get marked paid.
	$amount_charged = $amount_due;
	if (($_SESSION['prefsTransFee'] ?? "N") == "Y") {
		$trans_fee_percentage = ((float) ($_SESSION['prefsTransFeePercentage'] ?? 3.49)) / 100;
		$trans_fee_fixed = (float) ($_SESSION['prefsTransFeeFixed'] ?? 0.49);
		$amount_charged = round(($amount_due + $trans_fee_fixed) / (1 - $trans_fee_percentage), 2);
	}

	$entry_ids_string = implode("-", $entry_ids);
	if (strlen($entry_ids_string) > 255) {
		throw new RuntimeException("The unpaid entry list is too long to process as a single Stripe payment.");
	}

	$currency_info = explode("^", currency_info($row_stripe_prefs['prefsCurrency'], 1));
	if (count($currency_info) < 2 || empty($currency_info[1])) {
		throw new RuntimeException("The configured payment currency is not supported.");
	}
	$currency_code = stripe_currency_code($currency_info[1]);
	$amount_minor = stripe_amount_minor_units($amount_charged, $currency_code);

	$db_conn->where('uid', $uid);
	$row_brewer_stripe = $db_conn->getOne($prefix."brewer", "brewerEmail,brewerFirstName,brewerLastName");
	$checkout_parameters = array(
		'mode' => 'payment',
		'success_url' => $base_url."index.php?section=list&msg=13",
		'cancel_url' => $base_url."index.php?section=list&msg=14",
		'client_reference_id' => (string) $uid,
		'line_items[0][price_data][currency]' => $currency_code,
		'line_items[0][price_data][unit_amount]' => $amount_minor,
		'line_items[0][price_data][product_data][name]' => "Entry fees - ".$_SESSION['contestName'],
		'line_items[0][quantity]' => 1,
		'metadata[uid]' => (string) $uid,
		'metadata[entries]' => $entry_ids_string,
		'metadata[amount]' => (string) $amount_minor,
		'metadata[currency]' => $currency_code
	);
	if (!empty($row_brewer_stripe['brewerEmail']) && filter_var($row_brewer_stripe['brewerEmail'], FILTER_VALIDATE_EMAIL)) {
		$checkout_parameters['customer_email'] = $row_brewer_stripe['brewerEmail'];
	}

	$idempotency_key = "bcoem_".hash('sha256', http_build_query($checkout_parameters)."|".floor(time() / 1800));
	$checkout_session = stripe_api_request($secret_key, "checkout/sessions", $checkout_parameters, $idempotency_key);

	if (empty($checkout_session['id']) || empty($checkout_session['url']) || strpos($checkout_session['url'], 'https://checkout.stripe.com/') !== 0) {
		throw new RuntimeException("Stripe did not return a valid Checkout URL.");
	}

	$txn_id = "stripe_".$checkout_session['id'];
	$payment_data = array(
		'uid' => $uid,
		'first_name' => $row_brewer_stripe['brewerFirstName'] ?? '',
		'last_name' => $row_brewer_stripe['brewerLastName'] ?? '',
		'item_name' => $_SESSION['contestName']." - Stripe entry payment",
		'txn_id' => $txn_id,
		'payment_gross' => number_format($amount_charged, 2, '.', ''),
		'currency_code' => strtoupper($currency_code),
		'payment_status' => 'Pending',
		'payment_entries' => $entry_ids_string,
		'payment_time' => time()
	);

	$payment_lock_name = "stripe_".substr(hash('sha256', $txn_id), 0, 56);
	$payment_lock = $db_conn->rawQueryOne("SELECT GET_LOCK(?, 10) AS lock_acquired", array($payment_lock_name));
	if (!$payment_lock || (int) $payment_lock['lock_acquired'] !== 1) {
		throw new RuntimeException("The Stripe Checkout payment record is being processed.");
	}

	try {
		$db_conn->where('txn_id', $txn_id);
		$row_existing_payment = $db_conn->getOne($prefix."payments", "id,uid,payment_gross,currency_code,payment_status,payment_entries");
		if ($row_existing_payment) {
			$existing_amount = stripe_amount_minor_units($row_existing_payment['payment_gross'], $currency_code);
			if ((int) $row_existing_payment['uid'] !== $uid
				|| $existing_amount !== $amount_minor
				|| strtoupper($row_existing_payment['currency_code']) !== strtoupper($currency_code)
				|| $row_existing_payment['payment_entries'] !== $entry_ids_string) {
				throw new RuntimeException("The existing Stripe Checkout payment record does not match.");
			}
		}
		else {
			$inserted_payment = $db_conn->insert($prefix."payments", $payment_data);
			if (!$inserted_payment) {
				error_log("Stripe Checkout session could not be recorded: ".$db_conn->getLastError());
				try {
					stripe_api_request($secret_key, "checkout/sessions/".$checkout_session['id']."/expire", array());
				}
				catch (Exception $expire_error) {
					error_log("Unrecorded Stripe Checkout session could not be expired: ".$expire_error->getMessage());
				}
				throw new RuntimeException("The Stripe Checkout session could not be recorded.");
			}
		}
	}
	finally {
		$db_conn->rawQuery("SELECT RELEASE_LOCK(?)", array($payment_lock_name));
	}

	$redirect_go_to = "Location: ".$checkout_session['url'];
}
catch (Exception $e) {
	error_log("Stripe Checkout could not be started: ".$e->getMessage());
	$_SESSION['stripe_error'] = "Stripe Checkout could not be started. Please contact the competition organizers.";
	$redirect_go_to = "Location: ".$base_url."index.php?section=pay";
}

?>
