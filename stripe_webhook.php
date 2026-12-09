<?php

require('paths.php');
require(CONFIG.'bootstrap.php');
require_once(LIB.'common.lib.php');
require_once(INCLUDES.'stripe_payment.inc.php');

function stripe_webhook_reply($status_code) {
	global $db_conn, $stripe_webhook_lock_name;
	if (!empty($stripe_webhook_lock_name)) {
		$db_conn->rawQuery("SELECT RELEASE_LOCK(?)", array($stripe_webhook_lock_name));
		$stripe_webhook_lock_name = NULL;
	}
	http_response_code($status_code);
	exit();
}

if (strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') stripe_webhook_reply(405);

$payload = file_get_contents('php://input');
$signature = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
$db_conn->where('id', 1);
$row_stripe_prefs = $db_conn->getOne($prefix."preferences", "prefsStripeSecretKey,prefsStripeWebhookSecret");

if (empty($row_stripe_prefs['prefsStripeSecretKey']) || empty($row_stripe_prefs['prefsStripeWebhookSecret'])) {
	error_log("Stripe webhook received but payment credentials are not configured.");
	stripe_webhook_reply(500);
}

$api_secret_key = simpleDecrypt(
	$row_stripe_prefs['prefsStripeSecretKey'],
	base64_encode(bin2hex($password)),
	base64_encode(bin2hex($server_root))
);
$signing_secret = simpleDecrypt(
	$row_stripe_prefs['prefsStripeWebhookSecret'],
	base64_encode(bin2hex($password)),
	base64_encode(bin2hex($server_root))
);
if (!is_string($api_secret_key) || !preg_match('/^(sk|rk)_(test|live)_/', $api_secret_key)
	|| !is_string($signing_secret) || $signing_secret === '') {
	error_log("Stripe webhook credentials could not be decrypted.");
	stripe_webhook_reply(500);
}
if (!stripe_verify_webhook_signature($payload, $signature, $signing_secret)) {
	error_log("Stripe webhook signature verification failed.");
	stripe_webhook_reply(400);
}

$event = json_decode($payload, TRUE);
if (!is_array($event) || empty($event['type'])) stripe_webhook_reply(400);
if ($event['type'] !== 'checkout.session.completed') stripe_webhook_reply(200);
if (!isset($event['livemode']) || (bool) $event['livemode'] !== (strpos($api_secret_key, '_live_') !== FALSE)) {
	error_log("Stripe webhook mode does not match the configured API key.");
	stripe_webhook_reply(400);
}

$checkout_session = $event['data']['object'] ?? NULL;
if (!is_array($checkout_session)) stripe_webhook_reply(400);
if (($checkout_session['mode'] ?? '') !== 'payment'
	|| ($checkout_session['status'] ?? '') !== 'complete'
	|| ($checkout_session['payment_status'] ?? '') !== 'paid') {
	stripe_webhook_reply(200);
}

$metadata = $checkout_session['metadata'] ?? array();
if (!is_array($metadata)) stripe_webhook_reply(400);
$uid = isset($metadata['uid']) ? (int) $metadata['uid'] : 0;
$entry_ids_string = $metadata['entries'] ?? '';
$currency_code = strtoupper((string) ($metadata['currency'] ?? ''));
$expected_amount = isset($metadata['amount']) ? (int) $metadata['amount'] : 0;
$session_currency = strtoupper((string) ($checkout_session['currency'] ?? ''));
$session_amount = isset($checkout_session['amount_total']) ? (int) $checkout_session['amount_total'] : 0;
$session_id = (string) ($checkout_session['id'] ?? '');

if ($uid < 1 || $session_id === '' || !is_string($entry_ids_string) || $entry_ids_string === ''
	|| !preg_match('/^[0-9]+(?:-[0-9]+)*$/', $entry_ids_string)
	|| $expected_amount < 1 || $session_amount !== $expected_amount
	|| $session_currency !== $currency_code
	|| (string) ($checkout_session['client_reference_id'] ?? '') !== (string) $uid) {
	error_log("Stripe Checkout session metadata validation failed.");
	stripe_webhook_reply(400);
}

$entry_ids = array_map('intval', explode('-', $entry_ids_string));
if (count($entry_ids) !== count(array_unique($entry_ids)) || in_array(0, $entry_ids, TRUE)) {
	error_log("Stripe Checkout session contains an invalid entry list.");
	stripe_webhook_reply(400);
}

$txn_id = "stripe_".$session_id;
$stripe_webhook_lock_name = "stripe_".substr(hash('sha256', $txn_id), 0, 56);
$stripe_webhook_lock = $db_conn->rawQueryOne("SELECT GET_LOCK(?, 10) AS lock_acquired", array($stripe_webhook_lock_name));
if (!$stripe_webhook_lock || (int) $stripe_webhook_lock['lock_acquired'] !== 1) {
	error_log("Stripe webhook could not acquire its payment processing lock.");
	stripe_webhook_reply(500);
}

$db_conn->where('txn_id', $txn_id);
$row_existing_payment = $db_conn->getOne($prefix."payments", "id,uid,payment_gross,currency_code,payment_status,payment_entries");
if (!$row_existing_payment) {
	error_log("Stripe Checkout session has no matching pending payment record.");
	stripe_webhook_reply(500);
}
if ($row_existing_payment['payment_status'] === 'Completed Successfully') stripe_webhook_reply(200);
if ($row_existing_payment['payment_status'] !== 'Pending'
	|| (int) $row_existing_payment['uid'] !== $uid
	|| $row_existing_payment['payment_entries'] !== $entry_ids_string
	|| strtoupper((string) $row_existing_payment['currency_code']) !== $currency_code
	|| stripe_amount_minor_units($row_existing_payment['payment_gross'], $currency_code) !== $expected_amount) {
	error_log("Stripe Checkout session does not match its pending payment record.");
	stripe_webhook_reply(500);
}

$db_conn->where('id', $entry_ids, 'in');
$db_conn->where('brewBrewerID', $uid);
$db_conn->where('brewConfirmed', '1');
$rows_paid_entries = $db_conn->get($prefix."brewing", null, "id");
if (!$rows_paid_entries || count($rows_paid_entries) !== count($entry_ids)) {
	error_log("Stripe Checkout session entries could not be matched to the entrant.");
	stripe_webhook_reply(500);
}

foreach ($entry_ids as $entry_id) {
	$db_conn->where('id', $entry_id);
	$db_conn->where('brewBrewerID', $uid);
	$db_conn->where('brewConfirmed', '1');
	$result = $db_conn->update($prefix."brewing", array(
		'brewPaid' => 1,
		'brewUpdated' => date('Y-m-d H:i:s')
	));
	if ($result === FALSE) {
		error_log("Stripe Checkout payment could not update entry ".$entry_id.".");
		stripe_webhook_reply(500);
	}
}

$amount_major = $session_amount / stripe_currency_multiplier($currency_code);
$db_conn->where('txn_id', $txn_id);
$updated_payment = $db_conn->update($prefix."payments", array(
	'payment_gross' => number_format($amount_major, 2, '.', ''),
	'payment_status' => 'Completed Successfully',
	'payment_time' => time()
));
if ($updated_payment === FALSE) {
	error_log("Stripe Checkout payment could not be recorded.");
	stripe_webhook_reply(500);
}

stripe_webhook_reply(200);
?>
