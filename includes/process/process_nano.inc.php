<?php

require_once(INCLUDES.'nano_payment.inc.php');

$redirect_go_to = "Location: ".$base_url."index.php?section=pay";
$nano_lock_name = "nano_".substr(hash('sha256', $database.$prefix), 0, 56);
$nano_locked = FALSE;

try {
	if (strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST' || empty($_SESSION['user_id'])) {
		throw new RuntimeException("A signed-in entrant is required for a Nano payment.");
	}

	$db_conn->where('id', 1);
	$row_nano_prefs = $db_conn->getOne($prefix."preferences", "prefsNano,prefsNanoAddress,prefsNanoNode,prefsCurrency");
	if (($row_nano_prefs['prefsNano'] ?? "N") !== "Y") throw new RuntimeException("Nano payments are not enabled.");
	$nano_address = $row_nano_prefs['prefsNanoAddress'] ?? '';
	$nano_node = $row_nano_prefs['prefsNanoNode'] ?? '';
	if (!nano_address_format_ok($nano_address) || empty($nano_node)) {
		throw new RuntimeException("The Nano address and node must both be configured.");
	}

	$uid = (int) $_SESSION['user_id'];

	if ($action == "nano_checkout") {

		$fee_arguments = array(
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
		// The checkout fee surcharge is left out: it covers the card processor's
		// cut, and a Nano transfer has none.
		$amount_due = round((float) total_fees(...$fee_arguments) - (float) total_fees_paid(...$fee_arguments), 2);

		$db_conn->where('brewBrewerID', $uid);
		$db_conn->where('brewConfirmed', '1');
		$entry_ids = array();
		foreach (($db_conn->get($prefix."brewing", null, "id,brewPaid") ?: array()) as $row_nano_entry) {
			if ($row_nano_entry['brewPaid'] != "1") $entry_ids[] = (int) $row_nano_entry['id'];
		}
		if (empty($entry_ids) || $amount_due <= 0) throw new RuntimeException("There is no unpaid confirmed entry balance to pay.");

		$entry_ids_string = implode("-", $entry_ids);
		if (strlen($entry_ids_string) > 255) throw new RuntimeException("The unpaid entry list is too long to process as a single payment.");

		$currency_info = explode("^", currency_info($row_nano_prefs['prefsCurrency'], 1));
		if (empty($currency_info[1])) throw new RuntimeException("The configured payment currency is not supported.");
		$payment_gross = number_format($amount_due, 2, '.', '');

		// Show the same quote again while it is valid for the same entries and fee.
		$nano_open_quote = FALSE;
		foreach (nano_pending_quotes($db_conn, $prefix."payments", $uid) as $quote) {
			if ($quote['expires'] > time()
				&& $quote['payment_entries'] === $entry_ids_string
				&& number_format((float) $quote['payment_gross'], 2, '.', '') === $payment_gross
				&& $quote['currency_code'] === $currency_info[1]) $nano_open_quote = TRUE;
		}

		if (!$nano_open_quote) {

			// The node also verifies the checksum, which catches a mistyped address
			// before anyone sends money to it.
			$nano_valid = nano_node_request($nano_node, array('action' => 'validate_account_number', 'account' => $nano_address));
			if ((string) ($nano_valid['valid'] ?? '') !== '1') throw new RuntimeException("The configured Nano address is not valid.");

			$micro = nano_quote_micro($amount_due, nano_rate($currency_info[1]));

			$db_conn->where('uid', $uid);
			$row_brewer_nano = $db_conn->getOne($prefix."brewer", "brewerFirstName,brewerLastName");

			$nano_lock = $db_conn->rawQueryOne("SELECT GET_LOCK(?, 10) AS lock_acquired", array($nano_lock_name));
			if (!$nano_lock || (int) $nano_lock['lock_acquired'] !== 1) throw new RuntimeException("Another Nano payment is being processed.");
			$nano_locked = TRUE;

			// A payment is recognized by its amount, so no two open quotes may share one.
			while (TRUE) {
				$db_conn->where('txn_id', "nano_pending_".$micro);
				if (!$db_conn->getOne($prefix."payments", "id")) break;
				$micro++;
			}

			$inserted_payment = $db_conn->insert($prefix."payments", array(
				'uid' => $uid,
				'first_name' => $row_brewer_nano['brewerFirstName'] ?? '',
				'last_name' => $row_brewer_nano['brewerLastName'] ?? '',
				'item_name' => $_SESSION['contestName']." - Nano entry payment",
				'txn_id' => "nano_pending_".$micro,
				'payment_gross' => $payment_gross,
				'currency_code' => $currency_info[1],
				'payment_status' => 'Pending',
				'payment_entries' => $entry_ids_string,
				'payment_time' => time()
			));
			if (!$inserted_payment) throw new RuntimeException("The Nano payment could not be recorded: ".$db_conn->getLastError());

		}

		$redirect_go_to .= "#nano-payment";

	}

	if ($action == "nano_check") {

		$nano_lock = $db_conn->rawQueryOne("SELECT GET_LOCK(?, 10) AS lock_acquired", array($nano_lock_name));
		if (!$nano_lock || (int) $nano_lock['lock_acquired'] !== 1) throw new RuntimeException("Another Nano payment is being processed.");
		$nano_locked = TRUE;

		$quotes = nano_pending_quotes($db_conn, $prefix."payments", $uid);
		$nano_result = "waiting";

		if (!empty($quotes)) {

			$incoming = nano_incoming($nano_node, $nano_address, nano_raw(min(array_column($quotes, 'micro'))));

			foreach ($quotes as $quote) {
				foreach (array_keys($incoming, nano_raw($quote['micro']), TRUE) as $hash) {

					$hash = (string) $hash;
					if (!preg_match('/^[0-9A-F]{64}$/D', $hash)) continue;

					$db_conn->where('txn_id', "nano_".$hash);
					if ($db_conn->getOne($prefix."payments", "id")) continue;

					$block_time = nano_block_time($nano_node, $hash);
					if ($block_time < (int) $quote['payment_time'] - 120) continue;
					if ($block_time > $quote['expires'] + NANO_QUOTE_GRACE_SECONDS) {
						if ($nano_result == "waiting") $nano_result = "late";
						continue;
					}

					$db_conn->where('id', array_map('intval', explode('-', $quote['payment_entries'])), 'in');
					$db_conn->where('brewBrewerID', $uid);
					$updated_entries = $db_conn->update($prefix."brewing", array('brewPaid' => 1, 'brewUpdated' => date('Y-m-d H:i:s')));
					if ($updated_entries === FALSE) throw new RuntimeException("The paid entries could not be updated.");

					$db_conn->where('id', $quote['id']);
					$updated_payment = $db_conn->update($prefix."payments", array(
						'txn_id' => "nano_".$hash,
						'payment_status' => 'Completed Successfully',
						'payment_time' => time()
					));
					if ($updated_payment === FALSE) throw new RuntimeException("The payment could not be recorded.");

					$nano_result = "paid";
					break;

				}
			}

		}

		if ($nano_result == "paid") $_SESSION['nano_success'] = "Your Nano payment was received and your entries are marked as paid. Thank you!";
		elseif ($nano_result == "late") $_SESSION['nano_error'] = "Your Nano payment arrived after its time limit, so it was not applied automatically. Please contact the competition organizers.";
		else $_SESSION['nano_error'] = "Your Nano payment has not been found yet. If you just sent it, please try again in a few seconds.";

	}

}
catch (Exception $e) {
	error_log("Nano payment could not be processed: ".$e->getMessage());
	$_SESSION['nano_error'] = "The Nano payment could not be processed right now. Please try again, or contact the competition organizers.";
}
finally {
	if ($nano_locked) $db_conn->rawQuery("SELECT RELEASE_LOCK(?)", array($nano_lock_name));
}

?>
