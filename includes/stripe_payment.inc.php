<?php

function stripe_api_request($secret_key, $endpoint, $parameters, $idempotency_key = NULL) {
	if (!function_exists('curl_init')) {
		throw new RuntimeException("The PHP cURL extension is required for Stripe payments.");
	}

	// Pinned so an account-level default-API-version upgrade in the Stripe
	// dashboard can't silently change a response/webhook field shape out from
	// under this code - matches the version already confirmed working
	// end-to-end against a real test Checkout session (2020-08-27). The
	// webhook endpoint's own configured API version is independent of this
	// header and doesn't need to match it: stripe_webhook.php only reads
	// long-stable Checkout Session fields that are unaffected by version drift.
	$headers = array(
		"Authorization: Bearer ".$secret_key,
		"Content-Type: application/x-www-form-urlencoded",
		"Stripe-Version: 2020-08-27"
	);
	if (!empty($idempotency_key)) $headers[] = "Idempotency-Key: ".$idempotency_key;

	$curl = curl_init("https://api.stripe.com/v1/".$endpoint);
	curl_setopt_array($curl, array(
		CURLOPT_POST => TRUE,
		CURLOPT_POSTFIELDS => http_build_query($parameters),
		CURLOPT_RETURNTRANSFER => TRUE,
		CURLOPT_CONNECTTIMEOUT => 10,
		CURLOPT_TIMEOUT => 30,
		CURLOPT_HTTPHEADER => $headers,
		// Explicit rather than relying on cURL's own defaults (already TRUE/2)
		// - a later edit or an unusual host build could otherwise weaken TLS
		// verification on this request without anyone noticing.
		CURLOPT_SSL_VERIFYPEER => TRUE,
		CURLOPT_SSL_VERIFYHOST => 2
	));

	$response = curl_exec($curl);
	$http_status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
	if ($response === FALSE) {
		$error = curl_error($curl);
		curl_close($curl);
		throw new RuntimeException("Stripe API request failed: ".$error);
	}
	curl_close($curl);

	$result = json_decode($response, TRUE);
	if (!is_array($result)) {
		throw new RuntimeException("Stripe API returned an invalid response.");
	}
	if ($http_status < 200 || $http_status >= 300) {
		$message = isset($result['error']['message']) ? $result['error']['message'] : "HTTP ".$http_status;
		throw new RuntimeException("Stripe API request failed: ".$message);
	}

	return $result;
}

function stripe_currency_code($currency_code) {
	$currency_code = strtoupper(trim($currency_code));
	// BCOE&M's legacy currency label uses MXM; Stripe uses MXN.
	if ($currency_code === "MXM") return "mxn";
	return strtolower($currency_code);
}

function stripe_amount_minor_units($amount, $currency_code) {
	if (!is_numeric($amount) || !is_finite((float) $amount) || (float) $amount <= 0) {
		throw new InvalidArgumentException("The Stripe payment amount must be greater than zero.");
	}

	$multiplier = stripe_currency_multiplier($currency_code);

	$raw_minor_units = (float) $amount * $multiplier;
	$rounded_minor_units = round($raw_minor_units, 0, PHP_ROUND_HALF_UP);
	if (abs($raw_minor_units - $rounded_minor_units) > 0.000001) {
		throw new InvalidArgumentException("The Stripe payment amount has too many decimal places for the selected currency.");
	}

	$minor_units = (int) $rounded_minor_units;
	if ($minor_units < 1) {
		throw new InvalidArgumentException("The Stripe payment amount is below the minimum supported amount.");
	}

	return $minor_units;
}

function stripe_currency_multiplier($currency_code) {
	$currency_code = strtoupper(trim($currency_code));
	$zero_decimal_currencies = array("BIF", "CLP", "DJF", "GNF", "ISK", "JPY", "KMF", "KRW", "MGA", "PYG", "RWF", "UGX", "VND", "VUV", "XAF", "XOF", "XPF");
	$three_decimal_currencies = array("BHD", "JOD", "KWD", "OMR", "TND");

	if (in_array($currency_code, $zero_decimal_currencies, TRUE)) $multiplier = 1;
	elseif (in_array($currency_code, $three_decimal_currencies, TRUE)) $multiplier = 1000;
	else $multiplier = 100;

	return $multiplier;
}

function stripe_verify_webhook_signature($payload, $signature_header, $signing_secret) {
	$timestamp = NULL;
	$signatures = array();

	foreach (explode(',', (string) $signature_header) as $part) {
		$signature_parts = explode('=', trim($part), 2);
		if (count($signature_parts) !== 2) continue;
		if ($signature_parts[0] === 't' && $timestamp === NULL && ctype_digit($signature_parts[1])) {
			$timestamp = (int) $signature_parts[1];
		}
		if ($signature_parts[0] === 'v1') $signatures[] = $signature_parts[1];
	}

	if ($timestamp === NULL || empty($signatures) || abs(time() - $timestamp) > 300) return FALSE;

	$expected_signature = hash_hmac('sha256', $timestamp.'.'.$payload, $signing_secret);
	foreach ($signatures as $signature) {
		if (hash_equals($expected_signature, $signature)) return TRUE;
	}

	return FALSE;
}

?>
