<?php

ob_start();
error_reporting(E_ALL ^ E_NOTICE);
ini_set('display_errors', '0');
require('../paths.php');
require_once (CONFIG.'bootstrap.php');

use PHPMailer\PHPMailer\PHPMailer;
require (LIB.'email.lib.php');
require (CLASSES.'is_email/is_email.php');

// Instantiate HTMLPurifier
require (CLASSES.'htmlpurifier/HTMLPurifier.standalone.php');
$config_html_purifier = HTMLPurifier_Config::createDefault();
$purifier = new HTMLPurifier($config_html_purifier);

$error_output = "";

if (isset($_SESSION['session_set_'.$prefix_session])) {

	if ($action == "username") {
		
		if (isset($_POST['user_name'])) {
			
			$user_name_entered = filter_var($_POST['user_name'],FILTER_SANITIZE_EMAIL);
			$user_name_entered = $purifier->purify($user_name_entered);

			$cols = array("user_name","userQuestion");
			$db_conn->where ("user_name", $user_name_entered);
			$row_user_name = $db_conn->getOne ($prefix."users", null, $cols);

			if ($go == "forgot") {
				
				if ($row_user_name) {

					if (is_email($user_name_entered)) {
						$_SESSION['user_name_entered'] = $user_name_entered;
						$display_security_question = sprintf("<em>%s</em>",$row_user_name['userQuestion']);
						$display_security_question .= "<div class=\"form-inline\" id=\"forgot-password-security-question\">";
						$display_security_question .= "<input type=\"hidden\" name=\"email\" value=\"".$user_name_entered."\">";
						$display_security_question .= "<input type=\"text\" class=\"form-control mb-2 me-sm-2\" id=\"security-question-answer\" placeholder=\"".$label_security_answer."\">";
						$display_security_question .= "<div class=\"help-block mt-1 mb-3 small\">";
						$display_security_question .= $pwd_email_reset_text_002;
						$display_security_question .= "</div>";
						$display_security_question .= "<div class=\"d-grid mx-auto\"><button class=\"btn btn-lg btn-primary mb-2\" id=\"forgot-password-security-question-button\" onclick=\"check_security_question_answer('".$ajax_url."','security-question-answer','security-question-response-status')\" disabled>".$label_submit."</button></div>";
						$display_security_question .= "</div>";
					}

					else $display_security_question = $login_text_030;
					
					echo sprintf("<p class=\"text-success\"><i class=\"fas fa-check-circle pe-2\"></i><strong>%s</strong>. %s</p><p class=\"alert alert-primary\">%s</p>",$label_verified,$login_text_011,$display_security_question);
				}

				else echo sprintf("<p class=\"text-danger\"><i class=\"fas fa-exclamation-triangle pe-2\"></i><strong>%s</strong></p><p>%s</p>",$login_text_028,$login_text_029); 
			}

			if ($go == "change") {
				
				$user_name_found = 0;
				if ($row_user_name) $user_name_found = 1;
				if (!is_email($user_name_entered)) $user_name_found = 2;

				$change_email_array = array(
					"user_name_entered" => $user_name_entered,
					"user_name_found" => $user_name_found
				);

				echo json_encode($change_email_array);
			}
			
			if ($go == "default") {
				if ($row_user_name) echo sprintf("<p class=\"text-danger\"><i class=\"fas fa-exclamation-triangle pe-2\"></i><strong>%s</strong></p>",$alert_email_in_use);
				else echo sprintf("<p class=\"text-success\"><i class=\"fas fa-check-circle pe-2\"></i><strong>%s</strong></p>",$alert_email_not_in_use);
			}
			
		}
		
	} // end if ($action == "username")

	if ($action == "email") {
		
		$email = filter_var($_POST['email'],FILTER_SANITIZE_EMAIL);
		$email = $purifier->purify($email);
		
		if (is_email($email)) echo sprintf("<p class=\"text-success\"><i class=\"fas fa-check-circle pe-2\"></i><strong>%s</strong></p>",$alert_email_valid);
		else echo sprintf("<p class=\"text-danger\"><i class=\"fas fa-exclamation-triangle pe-2\"></i><strong>%s</strong></p>",$alert_email_not_valid);
		
	} // end if ($action == "email")

	if ($action == "check_answer") {

		$email = filter_var($_SESSION['user_name_entered'],FILTER_SANITIZE_EMAIL);
		$email = $purifier->purify($email);
		
		$answer = sterilize($_POST['user_question_answer']);
		$answer = $purifier->purify($answer);

		require (CLASSES.'phpass/PasswordHash.php');
		$hasher = new PasswordHash(8, false);

		$sql = sprintf("SELECT a.id, a.user_name, a.userQuestion, a.userQuestionAnswer, b.brewerFirstName, b.brewerLastName FROM %s a, %s b WHERE a.user_name=? AND a.id = b.uid;",$prefix."users",$prefix."brewer");
		$row_user_question = $db_conn->rawQuery($sql, array($email));
		$totalRows_user_question = $db_conn->count;

		// MysqliDB returns a multi-dimentional array for rawQuery calls
		$stored_hash = $row_user_question[0]['userQuestionAnswer'];
		
		$check = 0;
		if ($totalRows_user_question > 0) $check = $hasher->CheckPassword($answer, $stored_hash);

		// If matched up, send the password reset email and let the user know.
		if ($check == 1) {

			// Generate unique token by first getting a random string
			// and onvert the binary data into hexadecimal representation
			$token = openssl_random_pseudo_bytes(16);
			$token = bin2hex($token);
			
			// Update the users table with the token. userTokenTime is deliberately NOT set here -
			// if the Communications Center's send budget later defers this email, starting the
			// 24-hour expiry clock now would hand the user an already-expired link by the time it
			// arrives. It's set instead at the moment the email actually sends, below (verify_token()
			// in lib/common.lib.php already treats a NULL userTokenTime as "not yet expired").
			$update_table = $prefix."users";
			$data = array(
				'userToken' => $token
			);
			$db_conn->where ('id', $row_user_question[0]['id']);
			$result = $db_conn->update ($update_table, $data);

			// But only if token data is successfully inserted			
			if ($result) {

				// Build vars
				$first_name = $row_user_question[0]['brewerFirstName'];
				$last_name = $row_user_question[0]['brewerLastName'];
				$reset_url = $base_url."index.php?section=login&go=password&action=reset-password&token=".$token;

				$url = str_replace("www.","",$_SERVER['SERVER_NAME']);
				
				if (HOSTED) {
					include (CONFIG.'config.mail.php');
					if ((!isset($mail_default_from)) || (trim($mail_default_from) === '')) $from_email = $_SESSION['prefsEmailFrom'];
					else $from_email = $mail_default_from;
				}

				else {
					if ($mail_use_smtp) $from_email = $_SESSION['prefsEmailFrom'];
					else $from_email = "noreply@".$url;
				}
				
				$from_email = mb_convert_encoding($from_email, "UTF-8");

				$contestName = $_SESSION['contestName'];
				$from_name = $_SESSION['contestName']." Server";
				$from_name = html_entity_decode($from_name);
				$from_name = mb_convert_encoding($from_name, "UTF-8");

				$to_email = filter_var($row_user_question[0]['user_name'],FILTER_SANITIZE_EMAIL);
				$to_email = mb_convert_encoding($to_email, "UTF-8");

				$to_name = $first_name." ".$last_name;
				$to_name = html_entity_decode($to_name);
				$to_name = mb_convert_encoding($to_name, "UTF-8");
				$to_email_formatted = mime_encode_header_name($to_name)." <".$to_email.">";
				
				$subject = sprintf("%s: %s",$contestName,"Password Reset Request");
				$subject = html_entity_decode($subject);
				$subject = mb_convert_encoding($subject, "UTF-8");

				$message = "<html>" . "\r\n";
				$message .= "<body>" . "\r\n";

				// contestLogo is purify()-only (no sterilize()) - needs h() in src='...'.
				if ((!empty($_SESSION['contestLogo'])) && (file_exists(USER_IMAGES.$_SESSION['contestLogo']))) $message .= "<p><img src='".h($base_url."user_images/".$_SESSION['contestLogo'])."' height='150'></p>" . "\r\n";

				$message .= sprintf("<p>%s,</p>",$first_name) . "\r\n";
				$message .= sprintf("<p>%s %s %s</p>",$pwd_email_reset_text_003,$_SESSION['contestName'],$pwd_email_reset_text_004) . "\r\n";
				$message .= sprintf("<p>%s</p>",$pwd_email_reset_text_005) . "\r\n";
				$message .= sprintf("<p><a href=\"%s\">%s</a></p>", $reset_url, $reset_url) . "\r\n";
				$message .= ucwords($_SESSION['contestName'])." Server" . "\r\n";
				$message .= "<p><small>".$paypal_response_text_003."</small></p>" . "\r\n";
				if ((DEBUG || TESTING) && ($mail_use_smtp)) $message .= "<p><small>Sent using phpMailer.</small></p>" . "\r\n";
				$message .= "</body>" . "\r\n";
				$message .= "</html>";

				$headers  = "MIME-Version: 1.0"."\r\n";
				$headers .= "Content-type: text/html; charset=utf-8"."\r\n";
				$headers .= "From: ".mime_encode_header_name($from_name)." <".$from_email.">"."\r\n";
				$headers .= "Reply-To: ".mime_encode_header_name($from_name)." <".$from_email.">"."\r\n";

				/*
				echo "<pre>".htmlspecialchars($headers)."</pre>";
				echo $message;
				exit();
				*/

				$reset_mail_result = "sent";

				if ($mail_use_smtp) {

					// addAddress()/setFrom() validate their arguments and throw on a malformed
					// address; sendPHPMailerMessage() only guards send() itself, so an invalid
					// address here would otherwise be an uncaught fatal error.
					try {
						$mail = new PHPMailer(true);
						$mail->CharSet = 'UTF-8';
						$mail->Encoding = 'base64';
						$mail->addAddress($to_email, $to_name);
						$mail->setFrom($from_email, $from_name);
						$mail->Subject = $subject;
						$mail->Body = $message;
						$reset_mail_result = sendPHPMailerMessage($mail, 0, null, array('action' => 'set_user_token_time', 'user_id' => $row_user_question[0]['id']));
					} catch (\Exception $e) {
						error_log("Email not sent: ".$e->getMessage());
						$reset_mail_result = "failed";
					}

				}

				// Fallback for password recovery only - attempt to email using mail() function.
				// There's no queue to defer into here, so the token clock starts immediately.
				else {

					$fallback_mail = mail($to_email_formatted, mime_encode_header_subject($subject), $message, $headers);
					if (!$fallback_mail) {
						$error_output .= "Sending email via the PHP mail() function failed. Contact the competition officials to reset your password.";
						$reset_mail_result = "failed";
					}
					else {
						$db_conn->where ('id', $row_user_question[0]['id']);
						$db_conn->update ($prefix."users", array('userTokenTime' => time()));
					}

				}

				if ($reset_mail_result == "queued") echo sprintf("<p class=\"text-success\"><i class=\"fas fa-check-circle pe-2\"></i><strong>%s</strong>. %s</p>",$label_verified,$header_text_120);
				else echo sprintf("<p class=\"text-success\"><i class=\"fas fa-check-circle pe-2\"></i><strong>%s</strong>. %s %s</p>",$label_verified,$header_text_034,$header_text_116);

				unset($_SESSION['user_name_entered']);

			}

			else {
				$error_output .= $db_conn->getLastError();
			}

		}

		else {
			echo sprintf("<p class=\"text-danger\"><i class=\"fa fas fa-exclamation-triangle pe-2\"></i><strong>%s</strong> %s</p>",$header_text_038, $header_text_008);
		}

		if (!empty($error_output)) echo sprintf("<p class=\"text-danger\"><i class=\"fa fas fa-exclamation-triangle pe-2\"></i><strong>Errors:</strong> %s</p>",$error_output);

	}

} // end if (isset($_SESSION['session_set_'.$prefix_session]))

?>