<?php

// How long an entrant has to send the quoted amount, and how much later than
// that the node may have seen the payment for it to still count.
define('NANO_QUOTE_SECONDS', 3600);
define('NANO_QUOTE_GRACE_SECONDS', 600);
// How far back "Check My Payment" looks for quotes that were not credited yet.
define('NANO_CHECK_SECONDS', 30 * 86400);

function nano_http_request($url, $body = NULL) {
	if (!function_exists('curl_init')) {
		throw new RuntimeException("The PHP cURL extension is required for Nano payments.");
	}

	$curl = curl_init($url);
	$options = array(
		CURLOPT_RETURNTRANSFER => TRUE,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_TIMEOUT => 15,
		CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
		CURLOPT_SSL_VERIFYPEER => TRUE,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_HTTPHEADER => array("Accept: application/json", "Content-Type: application/json"),
		CURLOPT_USERAGENT => "BCOEM"
	);
	if ($body !== NULL) {
		$options[CURLOPT_POST] = TRUE;
		$options[CURLOPT_POSTFIELDS] = json_encode($body);
	}
	curl_setopt_array($curl, $options);

	$response = curl_exec($curl);
	$http_status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
	$error = curl_error($curl);
	curl_close($curl);

	if ($response === FALSE) throw new RuntimeException("Request failed: ".$error);
	if ($http_status < 200 || $http_status >= 300) throw new RuntimeException("Request failed: HTTP ".$http_status);

	$result = json_decode($response, TRUE);
	if (!is_array($result)) throw new RuntimeException("The response is not valid JSON.");
	return $result;
}

function nano_node_request($node_url, $parameters) {
	$result = nano_http_request($node_url, $parameters);
	if (isset($result['error'])) {
		// An account that was never used has no blocks. That is not a failure.
		if ($result['error'] === "Account not found") return array();
		throw new RuntimeException("Nano node error: ".(is_string($result['error']) ? $result['error'] : "unknown"));
	}
	return $result;
}

function nano_address_format_ok($address) {
	return is_string($address) && preg_match('/^(?:nano|xrb)_[13][13-9a-km-uw-z]{59}$/D', $address) === 1;
}

/**
 * Amounts are handled as whole millionths of an XNO, which fit in an integer.
 * The network counts in raw (1 XNO = 10^30 raw), which does not, so raw
 * amounts are only ever built and compared as strings.
 */
function nano_raw($micro) {
	return $micro."000000000000000000000000";
}

function nano_display($micro) {
	return sprintf("%d.%06d", intdiv($micro, 1000000), $micro % 1000000);
}

function nano_quote_micro($amount, $rate) {
	if (!is_numeric($rate) || !is_finite((float) $rate) || (float) $rate <= 0) {
		throw new RuntimeException("The Nano exchange rate is not usable.");
	}
	$micro = ceil(((float) $amount / (float) $rate) * 1000000);
	if ($micro < 1 || $micro > 1e15) throw new RuntimeException("The Nano amount is out of range.");
	return (int) $micro;
}

function nano_rate($currency_code) {
	$currency_code = strtolower(trim($currency_code));
	// BCOE&M's legacy currency label uses MXM for the Mexican peso.
	if ($currency_code === "mxm") $currency_code = "mxn";
	$result = nano_http_request("https://api.coingecko.com/api/v3/simple/price?ids=nano&vs_currencies=".urlencode($currency_code));
	if (!isset($result['nano'][$currency_code])) throw new RuntimeException("There is no Nano exchange rate for the competition's currency.");
	return $result['nano'][$currency_code];
}

/**
 * A quote waiting for its payment is stored in the payments table with the
 * transaction ID nano_pending_[amount]. Once paid, the ID becomes
 * nano_[hash of the block that sent the payment].
 */
function nano_pending_micro($txn_id) {
	return preg_match('/^nano_pending_([1-9][0-9]{0,15})$/D', (string) $txn_id, $match) ? (int) $match[1] : 0;
}

function nano_pending_quotes($db_conn, $payments_table, $uid) {
	$db_conn->where('uid', $uid);
	$db_conn->where('payment_status', 'Pending');
	$db_conn->where('txn_id', 'nano_pending_%', 'LIKE');
	$db_conn->orderBy('id', 'DESC');
	$quotes = array();
	foreach (($db_conn->get($payments_table) ?: array()) as $row) {
		$row['micro'] = nano_pending_micro($row['txn_id']);
		$row['expires'] = (int) $row['payment_time'] + NANO_QUOTE_SECONDS;
		if ($row['micro'] > 0 && (int) $row['payment_time'] > time() - NANO_CHECK_SECONDS) $quotes[] = $row;
	}
	return $quotes;
}

/**
 * Payments sent to the address, as array(hash of the send block => raw amount).
 * A wallet may or may not have received them already, so both lists are read.
 */
function nano_incoming($node_url, $address, $minimum_raw) {
	$incoming = array();

	$receivable = nano_node_request($node_url, array(
		'action' => 'receivable',
		'account' => $address,
		'count' => '500',
		'threshold' => $minimum_raw,
		'include_only_confirmed' => 'true'
	));
	// An empty list comes back as an empty string.
	if (!empty($receivable['blocks']) && is_array($receivable['blocks'])) {
		foreach ($receivable['blocks'] as $hash => $amount) {
			$incoming[strtoupper((string) $hash)] = (string) (is_array($amount) ? ($amount['amount'] ?? '') : $amount);
		}
	}

	$history = nano_node_request($node_url, array(
		'action' => 'account_history',
		'account' => $address,
		'count' => '500',
		'raw' => 'true'
	));
	if (!empty($history['history']) && is_array($history['history'])) {
		foreach ($history['history'] as $block) {
			if (($block['subtype'] ?? '') !== 'receive' && ($block['subtype'] ?? '') !== 'open') continue;
			if (empty($block['link']) || empty($block['amount'])) continue;
			$incoming[strtoupper((string) $block['link'])] = (string) $block['amount'];
		}
	}

	return $incoming;
}

// When the node first saw a confirmed send block, or 0 if it is not confirmed.
function nano_block_time($node_url, $hash) {
	$block = nano_node_request($node_url, array('action' => 'block_info', 'json_block' => 'true', 'hash' => $hash));
	if ((string) ($block['confirmed'] ?? '') !== 'true') return 0;
	return (int) ($block['local_timestamp'] ?? 0);
}

?>
