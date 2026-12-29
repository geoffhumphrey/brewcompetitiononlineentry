<?php

/**
 * Module:      process_contacts.inc.php
 * Description: This module does all the heavy lifting for adding/editing info in the "contacts" table
 */

use PHPMailer\PHPMailer\PHPMailer;
require(LIB.'email.lib.php');
require (CLASSES.'htmlpurifier/HTMLPurifier.standalone.php');
require (CLASSES.'is_email/is_email.php');
$config_html_purifier = HTMLPurifier_Config::createDefault();
$purifier = new HTMLPurifier($config_html_purifier);

$captcha_success = FALSE;

define('MIN_SUBMISSION_TIME', 5); // Minimum seconds to fill form (bots are faster)
define('MAX_SUBMISSION_TIME', 1200); // Maximum seconds (20 minutes)
define('MIN_MOUSE_MOVEMENTS', 5); // Minimum mouse movements expected
define('MIN_KEY_PRESSES', 15); // Minimum key presses expected

if (isset($_SERVER['HTTP_REFERER'])) {

	$errors = FALSE;
	$error_output = array();
	$_SESSION['error_output'] = "";

	if ($action == "email") {

		// Check if post, otherwise, redirect
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

			$redirect = $base_url."index.php?msg=98";
			$redirect = prep_redirect_link($redirect);
			$redirect_go_to = sprintf("Location: %s", $redirect);
			header($redirect_go_to);
			exit();

		}

		$ip_address = $_SERVER['REMOTE_ADDR'];
		$rate_limit_file = sys_get_temp_dir() . '/contact_form_' . md5($ip_address) . '.txt';

		if (file_exists($rate_limit_file)) {
		    $last_submission = file_get_contents($rate_limit_file);
		    if (time() - $last_submission < 60) { // 60 seconds cooldown
		        $redirect = $base_url."index.php?msg=98";
		        $redirect = prep_redirect_link($redirect);
		        $redirect_go_to = sprintf("Location: %s", $redirect);
		        header($redirect_go_to);
		        exit();
		    }
		}

		// Honeypot check - if filled, it's a bot (silently fail)
		if (!empty($_POST['fax_number'])) {
		    error_log("Contact form anti-spam: honeypot field filled, blocked submission from ".$ip_address);
		    $redirect = $base_url."index.php?view=your+mom&msg=19";
		    $redirect = prep_redirect_link($redirect);
		    $redirect_go_to = sprintf("Location: %s", $redirect);
		    header($redirect_go_to);
		    exit();
		}

		// Timing analysis - check if form was filled too quickly or slowly
		if (empty($_POST['form_loaded_time'])) {
		    $redirect = $base_url."index.php?msg=98";
		   	$redirect = prep_redirect_link($redirect);
		    $redirect_go_to = sprintf("Location: %s", $redirect);
		    header($redirect_go_to);
		    exit();
		}

		else {

			$form_loaded_time = intval($_POST['form_loaded_time']) / 1000; // Convert to seconds
			$current_time = time();
			$time_taken = $current_time - $form_loaded_time;

			// Too fast - likely a bot; silently fail
			if ($time_taken < MIN_SUBMISSION_TIME) {
			    error_log("Contact form anti-spam: submitted in ".$time_taken."s (min ".MIN_SUBMISSION_TIME."s), blocked submission from ".$ip_address);
			    $redirect = $base_url."index.php?view=your+mom&msg=19";
			    $redirect = prep_redirect_link($redirect);
			    $redirect_go_to = sprintf("Location: %s", $redirect);
			    header($redirect_go_to);
			    exit();
			}

			if ($time_taken > MAX_SUBMISSION_TIME) {
			    $redirect = $base_url."index.php?msg=3";
			    $redirect = prep_redirect_link($redirect);
			    $redirect_go_to = sprintf("Location: %s", $redirect);
			    header($redirect_go_to);
			    exit();
			}

		}

		// Check for spam patterns
		$spam_patterns = [
		    '/\b(viagra|cialis|pharmacy|casino|poker|lottery)\b/i',
		    '/(http|https|www\.)\S+\.(com|net|org|ru|cn)\S*/i', // Multiple URLs
		    '/\b\d{10,}\b/', // Long number sequences
		    '/[A-Z]{10,}/', // Excessive caps
		];

		$spam_count = 0;

		foreach ($spam_patterns as $pattern) {
		    if (preg_match($pattern, $_POST['message'])) {
		        $spam_count++;
		    }
		}

		if ($spam_count > 0) {
			error_log("Contact form anti-spam: spam pattern matched (".$spam_count." pattern(s)), blocked submission from ".$ip_address);
			$redirect = $base_url."index.php?view=your+mom&msg=19";
			$redirect = prep_redirect_link($redirect);
			$redirect_go_to = sprintf("Location: %s", $redirect);
			header($redirect_go_to);
			exit();
		}

		// Human interaction checks
		$mouse_movements = isset($_POST['mouse_movements']) ? intval($_POST['mouse_movements']) : 0;
		$key_presses = isset($_POST['key_presses']) ? intval($_POST['key_presses']) : 0;

		// Suspicious behavior - likely a bot
		if ($mouse_movements < MIN_MOUSE_MOVEMENTS || $key_presses < MIN_KEY_PRESSES) {
		    error_log("Contact form anti-spam: ".$mouse_movements." mouse move(s) / ".$key_presses." keypress(es) (min ".MIN_MOUSE_MOVEMENTS."/".MIN_KEY_PRESSES."), blocked submission from ".$ip_address);
		    $redirect = $base_url."index.php?view=your+mom&msg=19";
		    $redirect = prep_redirect_link($redirect);
		    $redirect_go_to = sprintf("Location: %s", $redirect);
		    header($redirect_go_to);
		    exit();
		}

		// Validate email
		$from_email = strtolower(filter_var($_POST['from_email'], FILTER_SANITIZE_EMAIL));
		
		if (!empty($from_email)) {
			if (!is_email($from_email)) {
				$redirect = $base_url."index.php?msg=98";
		    	$redirect = prep_redirect_link($redirect);
		    	$redirect_go_to = sprintf("Location: %s", $redirect);
		    	header($redirect_go_to);
		    	exit();
			}
		}

		if ($_SESSION['prefsCAPTCHA'] == 1) {

			$captcha_response = FALSE;

			if ((isset($_POST['g-recaptcha-response'])) && (!empty($_POST['g-recaptcha-response']))) $captcha_response = TRUE;
			if ((isset($_POST['h-captcha-response'])) && (!empty($_POST['h-captcha-response']))) $captcha_response = TRUE;

			if ($captcha_response) {

				if (HOSTED) $captcha_type = 2;

				else {

					if (!empty($_SESSION['prefsGoogleAccount'])) {
						$captcha_key = explode("|", $_SESSION['prefsGoogleAccount']);
						$private_captcha_key = $captcha_key[1];
						if (isset($captcha_key[2])) $captcha_type = $captcha_key[2];
						else $captcha_type = 1; // default to reCAPTCHA
					}

				}

				// Verify reCAPTCHA response
				if ($captcha_type == 1) {

					$recaptcha_data = array(
						'secret' => $private_captcha_key,
						'response' => $_POST['g-recaptcha-response']
					);

					$verify = curl_init();
					curl_setopt($verify, CURLOPT_URL, "https://www.google.com/recaptcha/api/siteverify");
					curl_setopt($verify, CURLOPT_POST, true);
					curl_setopt($verify, CURLOPT_POSTFIELDS, http_build_query($recaptcha_data));
					curl_setopt($verify, CURLOPT_RETURNTRANSFER, true);

					$response = curl_exec($verify);
					curl_close($verify);
					$response_data = json_decode($response);

					if ((!empty($response_data)) && ($_SERVER['SERVER_NAME'] == $response_data->hostname) && ($response_data->success)) $captcha_success = TRUE;
				}

				// Verify hCAPTCHA response
				if ($captcha_type == 2) {

					$hCAPTCHA_data = array(
						'secret' => $private_captcha_key,
						'response' => $_POST['h-captcha-response']
					);
					
					$verify = curl_init();
					curl_setopt($verify, CURLOPT_URL, "https://hcaptcha.com/siteverify");
					curl_setopt($verify, CURLOPT_POST, true);
					curl_setopt($verify, CURLOPT_POSTFIELDS, http_build_query($hCAPTCHA_data));
					curl_setopt($verify, CURLOPT_RETURNTRANSFER, true);
					
					$response = curl_exec($verify);
					$response_data = json_decode($response);
					
					if ($response_data->success) $captcha_success = TRUE;
				
				}

			}

		}

		if ($_SESSION['prefsCAPTCHA'] == 0) $captcha_success = TRUE;

		if (!$captcha_success) {

			setcookie("to", $_POST['to'], 0, "/"); // $id of contact record in contacts table
			setcookie("from_email", strtolower(filter_var($_POST['from_email'], FILTER_SANITIZE_EMAIL)), 0, "/");
			setcookie("from_name", sterilize(ucwords($_POST['from_name'])), 0, "/");
			setcookie("subject", sterilize(ucwords($_POST['subject'])), 0, "/");
			setcookie("message", sterilize($_POST['message']), 0, "/");
			
			$redirect = $base_url."index.php?msg=20";
			$redirect = prep_redirect_link($redirect);
			$redirect_go_to = sprintf("Location: %s", $redirect);
			header($redirect_go_to);
			exit();

		}

		if ($mail_use_smtp) {

			$db_conn->where("id", sterilize($_POST['to']));
			$row_contact = $db_conn->getOne($contacts_db_table);

			$to_name = $row_contact['contactFirstName']." ".$row_contact['contactLastName'];
			$to_name = html_entity_decode($to_name);
			$to_name = mb_convert_encoding($to_name, "UTF-8");

			$to_email = $row_contact['contactEmail'];
			$to_email = mb_convert_encoding($to_email, "UTF-8");

			$from_email = mb_convert_encoding($from_email, "UTF-8");

			$from_name = sterilize(ucwords($_POST['from_name']));
			$from_name = html_entity_decode($from_name);
			$from_name = mb_convert_encoding($from_name, "UTF-8");
			
			$subject = sterilize(ucwords($_POST['subject']));
			$subject = html_entity_decode($subject);
			$subject = mb_convert_encoding($subject, "UTF-8");

			$message_post = sterilize($_POST['message']);
				
			$from_competition_email = mb_convert_encoding(filter_var($_SESSION['prefsEmailFrom'], FILTER_SANITIZE_EMAIL), "UTF-8");
			
			$comp_name = mb_convert_encoding($_SESSION['contestName'], "UTF-8");

			// Build the message
			$message = "<html>" . "\r\n";
			$message .= "<body>";
			$message .= "<p><small>------------- Begin Sender's Message -------------</small></p>";
			$message .= "<p>".$message_post."</p>";
			$message .= "<p><small>-------------- End Sender's Message --------------</small></p>";
			
			$message .= "<p>The following information is provided by the BCOE&M processing script. Significant effort has been applied to prevent SPAM, and appropriate security measures have been taken to validate and sanitize the sender's input.</p>";
			$message .= "<p><strong>Sender's Contact Info</strong><br>Name: " . $from_name . "<br>Email: ". $from_email . "<br><em><small>Use if you try to reply and the email address contains &quot;noreply&quot; in it. Common with web-based mail services such as Gmail.</small></em></p>";
				
			if (HOSTED) {
				$message .= "<p>*** Since this email originated from the ".$comp_name." website, a <a href='https://info.brewingcompetitions.com/hosting'>hosted BCOE&M installation</a> where you are <a href='".$base_url."#contact'>listed as a contact</a>, please <strong>DO NOT report this email as SPAM</strong> via your email client or other means &ndash; even if it does appear to be. Doing so may flag the originating email address (noreply@brewingcompetitions.com) as &quot;abusive,&quot; which will prevent any other system-generated emails from being sent for ALL hosted installations housed on brewingcompetitions.com. ***</p>";
				$message .= "<p>If you have any questions, please <a href='mailto:admin@brewingcompetitions.com'>contact Geoff Humphrey</a>, developer of BCOE&M.</p>";
			}

			if (DEBUG || TESTING) $message .= "<p><small>Sent using phpMailer.</small></p>";
			$message .= "</body>" . "\r\n";
			$message .= "</html>";

			/*
			// Debug
			echo $to_email."<br>";
			echo $to_name."<br>";
			echo "To: ".$to_name." ".$to_email."<br>";
			echo "From: ".$comp_name." ".$from_competition_email."<br>";
			echo "Reply-To: ".$from_name." ".$from_email."<br>";
			if ($_SESSION['prefsEmailCC'] == 1) echo "Bcc: ".$from_name." ".$from_email."<br>";
			echo $message;
			exit();
			*/
			
			// addAddress()/setFrom()/addReplyTo()/addBCC() validate their arguments and
			// throw on a malformed address; sendPHPMailerMessage() only guards send()
			// itself, so an invalid address here would otherwise be an uncaught fatal
			// error.
			try {
				$mail = new PHPMailer(true);
				$mail->CharSet = 'UTF-8';
				$mail->Encoding = 'base64';
				$mail->addAddress($to_email, $to_name);
				$mail->setFrom($from_competition_email, $comp_name);
				$mail->addReplyTo($from_email, $from_name);
				if ((!HOSTED) && ($_SESSION['prefsEmailCC'] == 1)) $mail->addBCC($from_email, $from_name);
				$mail->Subject = $subject;
				$mail->Body = $message;
				sendPHPMailerMessage($mail);
			} catch (\Exception $e) {
				error_log("Email not sent: ".$e->getMessage());
			}

			$redirect = $base_url."index.php?view=".str_replace(" ", "+", $to_name)."&msg=19";
			$redirect = prep_redirect_link($redirect);
			$redirect_go_to = sprintf("Location: %s", $redirect);

		}

		else {
			$redirect = $base_url."index.php?&msg=3";
			$redirect = prep_redirect_link($redirect);
			$redirect_go_to = sprintf("Location: %s", $redirect);
		}

	} // end if ($action == "email")

	elseif ((isset($_SESSION['loginUsername'])) && (isset($_SESSION['userLevel'])) && ($_SESSION['userLevel'] <= 1)) {

		$contactFirstName = sterilize($_POST['contactFirstName']);
		$contactFirstName = standardize_name($purifier->purify($contactFirstName));
		$contactLastName = sterilize(ucwords($_POST['contactLastName']));
		$contactLastName = standardize_name($purifier->purify($contactLastName));
		$contactPosition = sterilize(ucwords($_POST['contactPosition']));
		$contactPosition = $purifier->purify($contactPosition);
		$contactEmail = strtolower(filter_var($_POST['contactEmail'], FILTER_SANITIZE_EMAIL));
		$contactEmail = $purifier->purify($contactEmail);

		if ($action == "add") {

			$update_table = $prefix."contacts";
			$data = array(
				'contactFirstName' => blank_to_null($contactFirstName),
				'contactLastName' => blank_to_null($contactLastName),
				'contactPosition' => blank_to_null($contactPosition),
				'contactEmail' => blank_to_null($contactEmail)
			);
			$result = $db_conn->insert ($update_table, $data);
			if (!$result) {
				$error_output[] = $db_conn->getLastError();
				$insertGoTo = $_POST['relocate']."&msg=3";
			}

			if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

			$insertGoTo = prep_redirect_link($insertGoTo);
			$redirect_go_to = sprintf("Location: %s", $insertGoTo);

		}

		if ($action == "edit") {

			$update_table = $prefix."contacts";
			$data = array(
				'contactFirstName' => blank_to_null($contactFirstName),
				'contactLastName' => blank_to_null($contactLastName),
				'contactPosition' => blank_to_null($contactPosition),
				'contactEmail' => blank_to_null($contactEmail)
			);			
			$db_conn->where ('id', $id);
			$result = $db_conn->update ($update_table, $data);
			if (!$result) {
				$error_output[] = $db_conn->getLastError();
				$updateGoTo = $_POST['relocate']."&msg=3";
			}
			
			if (!empty($error_output)) $_SESSION['error_output'] = $error_output;

			$updateGoTo = prep_redirect_link($updateGoTo);
			$redirect_go_to = sprintf("Location: %s", $updateGoTo);

		}

	}

} else {
	$redirect = $base_url."index.php?msg=98";
	$redirect = prep_redirect_link($redirect);
	$redirect_go_to = sprintf("Location: %s", $redirect);
}


?>