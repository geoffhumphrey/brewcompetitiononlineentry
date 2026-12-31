<?php
/**
 * Module:      preview_communication.admin.php
 * Description: Standalone preview of a Communications Center message, POSTed into a hidden
 *              named iframe from admin/communications.admin.php's Compose form and displayed
 *              via FancyBox - same "standalone page loaded into an iframe lightbox" shape as
 *              admin/send_test_email.admin.php, but rendering rather than sending.
 *
 *              Builds the exact subject/body the real send would produce, reusing
 *              comm_substitute_tags()/comm_compile_blocks()/comm_wrap_email_body() from
 *              lib/communications.lib.php, so the preview can't drift out of sync with what
 *              actually gets mailed. The rendered body is shown inside its own nested iframe
 *              (via srcdoc) rather than inline on this page, so it's fully isolated from this
 *              page's own Bootstrap/FontAwesome CSS - the point of the preview is to mimic an
 *              inbox's rendering, which has none of that.
 */

require_once ("../paths.php");
require_once (CONFIG.'bootstrap.php');
require_once (LIB.'communications.lib.php');
require_once (LIB.'email.lib.php');

// mail_own_smtp_available() (lib/email.lib.php), not the $mail_use_own_smtp global - that variable
// is only ever set inside includes/process.inc.php's bootstrap chain, which this standalone preview
// page (loaded directly into an iframe, like admin/send_test_email.admin.php) doesn't require.
$authorized = (isset($_SESSION['loginUsername'])) && ($_SESSION['userLevel'] <= 1) && (session_pref_enabled('prefsCommunications', 1)) && (mail_own_smtp_available());

$csrf_posted = isset($_POST['user_session_token']) ? (string)$_POST['user_session_token'] : '';
$csrf_session = isset($_SESSION['user_session_token']) ? (string)$_SESSION['user_session_token'] : '';
$csrf_valid = (($csrf_posted !== '') && ($csrf_session !== '') && (hash_equals($csrf_session, $csrf_posted)));

$error = null;
$subject = '';
$body = '';
$recipient_display = '';
$skipped_notice = FALSE;

if ((!$authorized) || (!$csrf_valid)) {
	$error = "Not authorized.";
}

else {

	require (CLASSES.'htmlpurifier/HTMLPurifier.standalone.php');
	$config_html_purifier = HTMLPurifier_Config::createDefault();
	$purifier = new HTMLPurifier($config_html_purifier);

	$comm_title = substr(sterilize(trim((string)($_POST['comm_title'] ?? ''))), 0, 250);
	$comm_reply_to = trim(sterilize((string)($_POST['comm_reply_to'] ?? '')));
	$comm_message = $purifier->purify((string)($_POST['comm_message'] ?? ''));
	$comm_signature = $purifier->purify((string)($_POST['comm_signature'] ?? ''));
	$comm_send_mode = (isset($_POST['comm_send_mode'])) && ($_POST['comm_send_mode'] == 'bcc') ? 'bcc' : 'individual';
	$comm_purpose = (isset($_POST['comm_purpose'])) && ($_POST['comm_purpose'] == 'promotional') ? 'promotional' : 'transactional';

	// Matches process_communications.inc.php's own from_email fallback, so the disclaimer's
	// contact address previews exactly what the real send would use.
	$url_domain = str_replace("www.", "", $_SERVER['SERVER_NAME']);
	$from_email = (!empty($_SESSION['prefsEmailFrom'])) ? $_SESSION['prefsEmailFrom'] : "noreply@".$url_domain;
	$contact_email = (!empty($comm_reply_to)) ? $comm_reply_to : $from_email;

	$post_blocks = array();
	if ((isset($_POST['comm_blocks'])) && (is_array($_POST['comm_blocks']))) {
		foreach ($_POST['comm_blocks'] as $block_key) {
			$block_key = sterilize($block_key);
			if (in_array($block_key, array("entries", "results", "table_assignments", "availability_judges", "availability_stewards"))) $post_blocks[] = $block_key;
		}
	}
	if ((in_array("results", $post_blocks)) && ((!isset($_SESSION['prefsDisplayWinners'])) || ($_SESSION['prefsDisplayWinners'] != 'Y'))) {
		$post_blocks = array_diff($post_blocks, array("results"));
	}

	if (empty($comm_title)) $error = "A title is required to preview.";

	elseif ($comm_send_mode == 'bcc') {
		$subject = $comm_title;
		$body = comm_wrap_email_body($comm_message.$comm_signature, $contact_email, $comm_purpose);
		$recipient_display = "All selected recipients (BCC &ndash; one shared, unpersonalized message)";
	}

	else {

		$recipient_id = isset($_POST['comm_preview_recipient_id']) ? (int)$_POST['comm_preview_recipient_id'] : 0;
		$recipients_lookup = ($recipient_id > 0) ? comm_resolve_audience(array(), array($recipient_id)) : array();
		$recipient = (!empty($recipients_lookup)) ? $recipients_lookup[0] : null;

		if (!$recipient) $error = "No recipient was selected to preview this as.";

		else {

			// Table Assignments only ever makes sense for a judge/steward recipient - gating on
			// this specific person's own resolved type is more precise here than the Compose
			// page's group-based gating (which this standalone POST doesn't carry), and gives
			// the same practical result.
			if ((in_array("table_assignments", $post_blocks)) && (!in_array($recipient['type'], array('judge', 'steward')))) {
				$post_blocks = array_diff($post_blocks, array("table_assignments"));
			}

			$personal_blocks = comm_compile_blocks($post_blocks, $recipient['id']);

			// Matches the real send's skip rule (a selected block that returned zero rows means
			// this recipient wouldn't actually be sent anything) - surfaced here as a notice
			// rather than silently previewing content that would never really go out.
			$skipped_notice = ($personal_blocks === FALSE);
			if ($skipped_notice) $personal_blocks = '';

			$personal_signature = ($comm_signature !== '') ? comm_substitute_tags($comm_signature, $recipient) : '';
			$personal_body = comm_substitute_tags($comm_message, $recipient).$personal_blocks.$personal_signature;

			$subject = comm_substitute_tags($comm_title, $recipient);
			$body = comm_wrap_email_body($personal_body, $contact_email, $comm_purpose);
			$recipient_display = h($recipient['name'])." &lt;".h($recipient['email'])."&gt;";

		}

	}

}

?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>Email Preview</title>
	<link rel="stylesheet" type="text/css" href="//maxcdn.bootstrapcdn.com/bootstrap/3.4.1/css/bootstrap.min.css">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" />
	<style>body { padding: 10px 15px 0; }</style>
</head>
<body>

<?php if ($error) { ?>

	<div class="alert alert-danger"><span class="fa fa-exclamation-triangle"></span> <?php echo h($error); ?></div>

<?php } else { ?>

	<p class="small text-muted" style="margin-bottom:2px;"><strong>Subject:</strong> <?php echo h($subject); ?></p>
	<p class="small text-muted" style="margin-bottom:10px;"><strong>To:</strong> <?php echo $recipient_display; ?></p>

	<?php if ($skipped_notice) {
		$block_labels = array("entries" => "Entries", "results" => "Results", "table_assignments" => "Table Assignments", "availability_judges" => "Availability - Judges", "availability_stewards" => "Availability - Stewards");
		$selected_block_labels = array();
		foreach ($post_blocks as $block_key) {
			if (isset($block_labels[$block_key])) $selected_block_labels[] = $block_labels[$block_key];
		}
	?>
	<div class="alert alert-warning"><span class="fa fa-exclamation-triangle"></span> This recipient's selected content (<?php echo h(implode("/", $selected_block_labels)); ?>) is currently empty - in a real send, they'd be skipped entirely rather than receiving this.</div>
	<?php } ?>

	<iframe style="width:100%; height:65vh; border:1px solid #ddd;" srcdoc="<?php echo htmlspecialchars($body, ENT_QUOTES, 'UTF-8'); ?>"></iframe>

<?php } ?>

</body>
</html>
