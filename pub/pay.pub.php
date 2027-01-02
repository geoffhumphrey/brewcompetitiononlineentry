<?php
/**
 * Module:      pay.sec.php
 * Description: This module dispays payment information based upon the competition-
                specific payment preferences.
 *
 */


if (TESTING) {
	if ((isset($_SESSION['prefsPaypalIPN'])) && ($_SESSION['prefsPaypalIPN'] == 1)) $paypal_env = $base_url."includes/process.inc.php?section=paypal&action=paypal";
	else $paypal_env = "https://www.sandbox.paypal.com/cgi-bin/webscr";
}

else {
	if ((isset($_SESSION['prefsPaypalIPN'])) && ($_SESSION['prefsPaypalIPN'] == 1)) $paypal_env = $base_url."includes/process.inc.php?section=paypal&action=paypal";
	else $paypal_env = "https://www.paypal.com/cgi-bin/webscr";
}

$bid = $_SESSION['user_id'];
include (DB.'entries.db.php');

$total_paid_entry_fees_user = total_fees_paid($_SESSION['contestEntryFee'], $_SESSION['contestEntryFee2'], $_SESSION['contestEntryFeeDiscount'], $_SESSION['contestEntryFeeDiscountNum'], $_SESSION['contestEntryCap'], $_SESSION['contestEntryFeePasswordNum'], $bid, $filter, $_SESSION['comp_id']);
$total_entry_fees_user = total_fees($_SESSION['contestEntryFee'], $_SESSION['contestEntryFee2'], $_SESSION['contestEntryFeeDiscount'], $_SESSION['contestEntryFeeDiscountNum'], $_SESSION['contestEntryCap'], $_SESSION['contestEntryFeePasswordNum'], $bid, $filter, $_SESSION['comp_id']);
$total_to_pay_user = $total_entry_fees_user - $total_paid_entry_fees_user;
$total_not_paid = total_not_paid_brewer($_SESSION['user_id']);
$unconfirmed = array_sum(entries_unconfirmed($_SESSION['user_id']));

$warning1 = "";
$warning2 = "";
$warning3 = "";
$primary_page_info = "";
$header1_0 = "";
$header1_1 = "";
$page_info1 = "";
$header1_2 = "";
$page_info2 = "";
$header1_3 = "";
$page_info3 = "";
$header2_4 = "";
$page_info4 = "";
$header2_5 = "";
$page_info5 = "";
$page_info6 = "";
$header1_7 = "";
$page_info7 = "";
$header2_8 = "";
$page_info8 = "";
$return_entries = "";
$entries = "";

if (!empty($_SESSION['stripe_error'])) {
	echo "<div class=\"alert alert-danger\">".h($_SESSION['stripe_error'])."</div>";
	unset($_SESSION['stripe_error']);
}

if (!empty($_SESSION['nano_success'])) {
	echo "<div class=\"alert alert-success\">".h($_SESSION['nano_success'])."</div>";
	unset($_SESSION['nano_success']);
}

if (!empty($_SESSION['nano_error'])) {
	echo "<div class=\"alert alert-warning\">".h($_SESSION['nano_error'])."</div>";
	unset($_SESSION['nano_error']);
}

$header1_0 .= "<a name=\"pay-fees\"></a><h2>".$label_pay."</h2>";

$link_contacts = $base_url."#contact";

if ($disable_pay) {
	$primary_page_info .= sprintf("<p>%s, %s <a href=\"%s\">%s</a></p>",$_SESSION['brewerFirstName'],strtolower($pay_text_000),$link_contacts,$pay_text_001);
	echo $primary_page_info;
}

elseif ($comp_paid_entry_limit) {
	$primary_page_info .= sprintf("<p>%s <a href=\"%s\">%s</a></p>",$pay_text_034,$link_contacts,$pay_text_001);
	echo $primary_page_info;
}

// If payment options are not disabled...

else {

	// Build top of page info: total entry fees, list of unpaid entries, etc.
	$primary_page_info .= sprintf("<p class=\"lead\">%s, %s</p>",$_SESSION['brewerFirstName'],$pay_text_002);
	$primary_page_info .= "<p class=\"lead\"><small>";
	$primary_page_info .= sprintf("<span class=\"me-1 fa fa-fw fa-lg fa-money-bill text-success-emphasis\"></span> %s <strong class=\"text-success-emphasis\">%s</strong> %s.",$pay_text_003,$currency_symbol.number_format($_SESSION['contestEntryFee'],2),$pay_text_004);

	if ($_SESSION['contestEntryFeeDiscount'] == "Y") $primary_page_info .= sprintf(" %s %s %s %s. ",$currency_symbol.number_format($_SESSION['contestEntryFee2'], 2), $pay_text_005,addOrdinalNumberSuffix($_SESSION['contestEntryFeeDiscountNum']), strtolower($label_entry));
	if ($_SESSION['contestEntryCap'] > 0) $primary_page_info .= sprintf(" %s %s. ",$currency_symbol.number_format($_SESSION['contestEntryCap'], 2),$pay_text_006);
	$primary_page_info .= "</small></p>";
	if (($row_brewer['brewerDiscount'] == "Y") && (isset($_SESSION['contestEntryFeePasswordNum']))) {
		$primary_page_info .= sprintf("<p class=\"lead\"><small><span class=\"me-1 fa fa-fw fa-lg fa-tag text-primary-emphasis\"></span> %s <strong class=\"text-primary-emphasis\">%s</strong> %s.</small></p>",$pay_text_007,$currency_symbol.number_format($_SESSION['contestEntryFeePasswordNum'], 2),$pay_text_004);
	}
	$primary_page_info .= "<p class=\"lead\">";
	if ($total_to_pay_user == 0) $primary_page_info .= sprintf("<small><span class=\"me-1 fa fa-fw fa-lg fa-check-circle text-success-emphasis\"></span> %s <strong class=\"text-success-emphasis\">%s</strong>.",$pay_text_008,$currency_symbol.number_format($total_entry_fees_user,2));
	else $primary_page_info .= sprintf("<small><span class=\"me-2 fa fa-fw fa-lg fa-info-circle text-primary-emphasis\"></span>%s <strong class=\"text-primary-emphasis\">%s</strong>.",$pay_text_008,$currency_symbol.number_format($total_entry_fees_user,2));
	if ($total_to_pay_user == 0) $primary_page_info .= sprintf(" %s <strong class=\"text-success-emphasis\">%s</strong>",$pay_text_009,$currency_symbol.number_format($total_to_pay_user,2));
	else $primary_page_info .= sprintf(" %s <strong class=\"text-primary-emphasis\">%s</strong>",$pay_text_009,$currency_symbol.number_format($total_to_pay_user,2));
	if ((($_SESSION['prefsPaypal'] == "Y") || (($_SESSION['prefsStripe'] ?? "N") == "Y")) && ($_SESSION['prefsTransFee'] == "Y") && ($total_to_pay_user > 0)) $primary_page_info .= "<strong><span class=\"text-primary-emphasis\">*</span></strong>";
	$primary_page_info .= ".</small></p>";

	if (($total_not_paid == 0) || ($total_to_pay_user == 0)) $primary_page_info .= sprintf("<p class=\"lead\"><small><span class=\"me-1 fa fa-fw fa-lg fa-check-circle text-success-emphasis\"></span> %s</p></small></p>",$pay_text_010);


	else {
		$primary_page_info .= "<p class=\"lead\"><small>";
		$primary_page_info .= sprintf("<i class=\"me-1 fa fa-fw fa-lg fa-exclamation-circle text-danger-emphasis\"></i>  %s <strong class=\" text-danger-emphasis\">%s %s ",$pay_text_011,$total_not_paid,$pay_text_012);
		if ($total_not_paid == "1") $primary_page_info .= sprintf("%s</strong>:",strtolower($label_entry)); else $primary_page_info .= sprintf("%s</strong>:",strtolower($label_entries));
		$primary_page_info .= "</small></p>";
		$primary_page_info .= "<ul class=\"ms-5 list-unstyled\">";
			foreach ($rows_log_confirmed as $row_log_confirmed) {
				if ($row_log_confirmed['brewPaid'] != "1") {
					$entry_name = html_entity_decode($row_log_confirmed['brewName'],ENT_QUOTES|ENT_XML1,"UTF-8");
    				$entry_name = htmlentities($entry_name,ENT_QUOTES|ENT_SUBSTITUTE|ENT_HTML5,"UTF-8");
					if ($_SESSION['style_set_no_numbering']) $style = $row_log_confirmed['brewStyle'];
					else $style = sprintf("%s%s &ndash; %s",$row_log_confirmed['brewCategory'],$row_log_confirmed['brewSubCategory'],$row_log_confirmed['brewStyle']);
					$entry_no = sprintf("%06s",$row_log_confirmed['id']);
					$primary_page_info .= sprintf("<li class=\"mb-1\">%s #%s: <strong>%s</strong><small class=\"ms-2 text-muted\"><em>%s</em></small></li>",$label_entry,$entry_no,$entry_name,$style);
					$entries .= sprintf("%06s",$row_log_confirmed['id']).", ";
					$return_entries .= $row_log_confirmed['id']."-";
				}
			}
		$primary_page_info .= "</ul>";
	}

	if ((isset($_SESSION['prefsPaypalIPN'])) && ($_SESSION['prefsPaypalIPN'] == 1))  $return = $base_url."index.php?section=list&msg=13";
	else $return = $base_url."index.php?section=list&msg=13&view=".rtrim($return_entries,'-');
	if (($total_to_pay_user > 0) && ($view == "default")) {

		// Cash Payment
		if ($_SESSION['prefsCash'] == "Y") {
			$header1_1 .= sprintf("<h3>%s</h3>",$label_cash);
			$page_info1 .= sprintf("<p>%s</p>",$pay_text_015);
		}

		if ($_SESSION['prefsCheck'] == "Y") {
			// Check Payment
			$header1_2 .= sprintf("<h3>%s</h3>",$label_check);
			$page_info2 .= sprintf("<p>%s <strong>%s</strong>.</p>",$pay_text_013,$_SESSION['prefsCheckPayee']);
		}

		/**
		 * Checkout processing-fee surcharge, shared by both PayPal and Stripe.
		 * Previously this was a $pp_fees_arr lookup table keyed by currency,
		 * approximating each currency's PayPal rate - inherently unreliable
		 * (several entries were admittedly unverified) and PayPal-only, so it
		 * couldn't cover Stripe's differently-structured, account-country-
		 * dependent rate either. An install only ever runs one currency at a
		 * time, so a single admin-entered rate (Site Preferences > Currency
		 * and Payment Preferences) is sufficient and lets the admin correct
		 * it from their own PayPal/Stripe dashboard rather than trust a
		 * hardcoded guess.
		 */
		if ($_SESSION['prefsTransFee'] == "Y") {
			$trans_fee_percentage = ((float) ($_SESSION['prefsTransFeePercentage'] ?? 3.49)) / 100;
			$trans_fee_fixed = (float) ($_SESSION['prefsTransFeeFixed'] ?? 0.49);
			$payment_amount = (($total_to_pay_user + $trans_fee_fixed) / (1 - $trans_fee_percentage));
			$fee = number_format($payment_amount - $total_to_pay_user, 2, '.', '');
		} else {
			$payment_amount = $total_to_pay_user;
		}

		if ($_SESSION['prefsPaypal'] == "Y")  {

			// Online
			$header1_3 .= "<h3>PayPal</h3>";
			$header1_3 .= "<h4 class=\"text-primary-emphasis\"><i class=\"fa-brands fa-paypal me-2\"></i><i class=\"fa fa-credit-card me-2\"></i><i class=\"fa fa-money-check me-2\"></i><i class=\"fa-brands fa-cc-visa me-2\"></i><i class=\"fa-brands fa-cc-mastercard me-2\"></i><i class=\"fa-brands fa-cc-discover me-2\"></i><i class=\"fa-brands fa-cc-amex me-2\"></i></h4>";
			
			$page_info4 .= "<form role=\"form\" id=\"formfield\" name=\"PayPal\" action=\"".$paypal_env."\" method=\"post\">\n";
			$page_info4 .= "<input type=\"hidden\" name=\"action\" value=\"add_form\" />\n";
			$page_info4 .= "<input type=\"hidden\" name=\"cmd\" value=\"_xclick\">\n";
			$page_info4 .= sprintf("<input type=\"hidden\" name=\"business\" value=\"%s\">\n",$_SESSION['prefsPaypalAccount']);
			// brewerBreweryName, brewerLastName, brewerFirstName, and contestName are all
			// purify()-only (no sterilize()) - each needs h() here, or a literal " in any of
			// them breaks this hidden field's value="...".
			if ($_SESSION['prefsProEdition'] == 1) $page_info4 .= sprintf("<input type=\"hidden\" name=\"item_name\" value=\"%s - %s - %s\">\n",h($_SESSION['brewerBreweryName']),h(remove_accents($_SESSION['contestName'])),$paypal_response_text_009);
			else $page_info4 .= sprintf("<input type=\"hidden\" name=\"item_name\" value=\"%s, %s - %s - %s\">\n",h($_SESSION['brewerLastName']),h($_SESSION['brewerFirstName']),h(remove_accents($_SESSION['contestName'])),$paypal_response_text_009);
			$page_info4 .= sprintf("<input type=\"hidden\" name=\"amount\" value=\"%s\">\n",$payment_amount);
			$page_info4 .= sprintf("<input type=\"hidden\" name=\"currency_code\" value=\"%s\">\n",$currency_code);
			$page_info4 .= "<input type=\"hidden\" name=\"button_subtype\" value=\"services\">\n";
			$page_info4 .= "<input type=\"hidden\" name=\"no_note\" value=\"0\">\n";
			$page_info4 .= "<input type=\"hidden\" name=\"cn\" value=\"Add special instructions\">\n";
			$page_info4 .= "<input type=\"hidden\" name=\"no_shipping\" value=\"1\">\n";
			$page_info4 .= "<input type=\"hidden\" name=\"rm\" value=\"1\">\n";
			$page_info4 .= sprintf("<input type=\"hidden\" name=\"custom\" value=\"%s|%s\">\n",$_SESSION['user_id'],rtrim($return_entries, '-'));
			$page_info4 .= sprintf("<input type=\"hidden\" name=\"return\" value=\"%s\">\n",rtrim($return, '-'));
			$page_info4 .= sprintf("<input type=\"hidden\" name=\"cancel_return\" value=\"%s\">\n",$base_url."index.php?section=list&msg=14");
			if ((isset($_SESSION['prefsPaypalIPN'])) && ($_SESSION['prefsPaypalIPN'] == 1) && (TESTING)) $page_info4 .= "<input type=\"hidden\" name=\"test_ipn\" value=\"1\">\n";
			$page_info4 .= "<div class=\"row mb-3\">";
			$page_info4 .= "<div class=\"col-sm-12 col-md-4\">";
			$page_info4 .= "<div class=\"d-grid\">";
			$page_info4 .= "<input type=\"hidden\" name=\"bn\" value=\"PP-BuyNowBF:btn_paynowCC_LG.gif:NonHosted\">\n";
			$page_info4 .= "<button type=\"button\" name=\"btn\" id=\"submitBtn\" data-bs-toggle=\"modal\" data-bs-target=\"#confirm-submit\" class=\"btn btn-primary\"/><i class=\"fa-brands fa-paypal me-2\"></i>".$label_pay_with_paypal."</button>\n";
			$page_info4 .= "</div>";
			$page_info4 .= "</div>";
			$page_info4 .= "<div class=\"col-sm-12 col-md-8\">";
			if ($_SESSION['prefsTransFee'] == "Y") $page_info4 .= sprintf("<small><strong class=\"text-primary-emphasis\">* %s %s %s</strong></small>",$pay_text_019,$currency_symbol.$fee,$pay_text_020);
			$page_info4 .= "</div>";
			$page_info4 .= "</div>";
			$page_info4 .= "</form>\n";

		} // end if ($_SESSION['prefsPaypal'] == "Y")

		if (($_SESSION['prefsStripe'] ?? "N") == "Y") {
			$header2_5 .= "<h3>Stripe</h3>";
			$header2_5 .= "<h4 class=\"text-primary-emphasis\"><i class=\"fa fa-credit-card me-2\"></i><i class=\"fa-brands fa-cc-visa me-2\"></i><i class=\"fa-brands fa-cc-mastercard me-2\"></i><i class=\"fa-brands fa-cc-discover me-2\"></i><i class=\"fa-brands fa-cc-amex me-2\"></i></h4>";
			
			$page_info5 .= "<form role=\"form\" action=\"".$base_url."includes/process.inc.php?section=pay&amp;action=stripe_checkout\" method=\"post\">";
			$page_info5 .= "<input type=\"hidden\" name=\"user_session_token\" value=\"".h($_SESSION['user_session_token'] ?? '')."\">";
			$page_info5 .= "<div class=\"row mb-3\">";
			$page_info5 .= "<div class=\"col-sm-12 col-md-4\">";
			$page_info5 .= "<div class=\"d-grid\">";
			$page_info5 .= "<button type=\"submit\" class=\"btn btn-primary\"><span class=\"fa fa-cc-stripe me-2\"></span> ".$label_pay_with_stripe."</button>";
			$page_info5 .= "</div>";
			$page_info5 .= "</div>";
			$page_info5 .= "<div class=\"col-sm-12 col-md-8\">";
			if ($_SESSION['prefsTransFee'] == "Y") $page_info5 .= sprintf("<small><strong class=\"text-primary-emphasis\">* %s %s %s</strong></small>",$pay_text_019,$currency_symbol.$fee,$pay_text_020);
			$page_info5 .= "</div>";
			$page_info5 .= "</div>";
			$page_info5 .= "</form>";
		}

		if (($_SESSION['prefsNano'] ?? "N") == "Y") {

			require_once (INCLUDES.'nano_payment.inc.php');
			$nano_quotes = nano_pending_quotes($db_conn, $prefix."payments", (int) $_SESSION['user_id']);
			$nano_quote = NULL;
			foreach ($nano_quotes as $quote) {
				if ($quote['expires'] > time()
					&& $quote['payment_entries'] === rtrim($return_entries,'-')
					&& number_format((float) $quote['payment_gross'],2,'.','') === number_format($total_to_pay_user,2,'.','')) {
					$nano_quote = $quote;
					break;
				}
			}

			$nano_form = "<form role=\"form\" class=\"mb-3\" action=\"".$base_url."includes/process.inc.php?section=pay&amp;action=%s\" method=\"post\">";
			$nano_form .= "<input type=\"hidden\" name=\"user_session_token\" value=\"".h($_SESSION['user_session_token'] ?? '')."\">";
			$nano_form .= "<button type=\"submit\" class=\"btn btn-primary\">%s</button>";
			$nano_form .= "</form>";

			$header2_8 .= "<a name=\"nano-payment\"></a><h3>Nano (XNO)</h3>";

			if ($nano_quote) {
				$nano_address = $_SESSION['prefsNanoAddress'];
				$nano_uri = "nano:".$nano_address."?amount=".nano_raw($nano_quote['micro']);
				$page_info8 .= sprintf("<p>%s</p>",$pay_text_035);
				$page_info8 .= "<div class=\"d-inline-block bg-white p-3 mb-3\" id=\"nano-qr\" data-uri=\"".h($nano_uri)."\"></div>";
				$page_info8 .= "<p><strong class=\"text-primary-emphasis\">".nano_display($nano_quote['micro'])." XNO</strong> (".$currency_symbol.number_format($total_to_pay_user,2).")<br><code class=\"text-break\">".h($nano_address)."</code></p>";
				$page_info8 .= sprintf("<p>%s %s.</p>",$pay_text_036,getTimeZoneDateTime($_SESSION['prefsTimeZone'],$nano_quote['expires'],$_SESSION['prefsDateFormat'],$_SESSION['prefsTimeFormat'],"short","date-time-no-gmt"));
				$page_info8 .= "<p><a class=\"btn btn-primary hide-loader\" href=\"".h($nano_uri)."\">".$label_pay_with_nano."</a></p>";
				$page_info8 .= sprintf("<p>%s</p>",$pay_text_037);
				$page_info8 .= "<script src=\"https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js\" integrity=\"sha512-CNgIRecGo7nphbeZ04Sc13ka07paqdeTu0WR1IM4kNcpmBAUSHSQX0FslNhTDadL4O5SAGapGt4FodqL8My0mA==\" crossorigin=\"anonymous\" referrerpolicy=\"no-referrer\"></script>";
				$page_info8 .= "<script>(function () { var box = document.getElementById('nano-qr'); if (window.QRCode) new QRCode(box, { text: box.dataset.uri, width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M }); })();</script>";
			}

			else $page_info8 .= sprintf($nano_form,"nano_checkout",$label_pay_with_nano);

			if (!empty($nano_quotes)) $page_info8 .= sprintf($nano_form,"nano_check",$label_check_payment);

		}

	}

	if (($row_brewer['brewerDiscount'] != "Y") && ($_SESSION['contestEntryFeePassword'] != "") && ((($total_entry_fees_user > 0) && ($total_entry_fees_user != $total_paid_entry_fees_user)))) {
		$header1_7 .= sprintf("<a name=\"pay-verify\"></a><h3>%s</h3>",$label_fee_discount);
		$page_info7 .= sprintf("<p>%s</p>",$pay_text_023);
		$page_info7 .= sprintf("<form action=\"%sincludes/process.inc.php?action=check_discount&amp;dbTable=%s&amp;id=%s\" method=\"POST\" name=\"form1\" id=\"form1\">",$base_url,$brewer_db_table,$row_brewer['uid']);
		$page_info7 .= "<input type=\"hidden\" name=\"user_session_token\" value =\"";
		if (isset($_SESSION['user_session_token'])) $page_info7 .= $_SESSION['user_session_token'];
		$page_info7 .= "\">";
		$page_info7 .= "<div class=\"row\">";
		$page_info7 .= "<div class=\"col-sm-12 col-md-6\">";
		$page_info7 .= sprintf("<div class=\"mb-3\"><label for=\"brewerDiscount\" class=\"form-label sr-only\">%s</label><input class=\"form-control\" name=\"brewerDiscount\" type=\"text\" value=\"\" placeholder=\"\"></div>",$label_discount_code);
		$page_info7 .= "</div>";
		$page_info7 .= "<div class=\"col-sm-12 col-md-6\">";
		$page_info7 .= sprintf("<input type=\"submit\" class=\"btn btn-primary\" value=\"%s\">",$label_verify);
		$page_info7 .= "</div>";
		$page_info7 .= "</form>";
	}

	if (($_SESSION['prefsPayToPrint'] == "Y") && ($unconfirmed > 0)) $warning1 .= sprintf("<div class=\"alert alert-danger\"><span class=\"fa fa-lg fa-exclamation-circle\"></span> <strong>%s</strong></div>",$pay_text_026);

	/**
	 * --------------------------------------------------------------
	 * Display
	 * --------------------------------------------------------------
	 */

	if ($total_entry_fees_user > 0) {

		if (($_SESSION['prefsPayToPrint'] == "N") && (($totalRows_log - $totalRows_log_confirmed) > 0)) $warning2 .= sprintf("<div class=\"alert alert-warning\"><span class=\"fa fa-lg fa-exclamation-triangle\"></span> <strong>%s</strong> %s</div>",$pay_text_028,$pay_text_029);
		echo "<div class=\"row reveal-element\">";
		echo $header1_0;
		echo $warning1;
		echo $warning2;
		echo $primary_page_info;
		echo "<div class=\"d-print-none\">";
		echo $header1_7;
		echo $page_info7;
		echo $header1_3;
		echo $page_info3;
		echo $header2_4;
		echo $page_info4;
		echo $header2_5;
		echo $page_info5;
		echo $header2_8;
		echo $page_info8;
		echo $header1_1;
		echo $page_info1;
		echo $header1_2;
		echo $page_info2;
		echo "</div>";
		
	} // end if ($total_entry_fees_user > 0)


} // end if payment options are not disabled
?>