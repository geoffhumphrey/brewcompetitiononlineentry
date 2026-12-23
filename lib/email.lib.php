<?php
// Import PHPMailer classes into the global namespace
// These must be at the top
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once (CLASSES.'phpmailer/src/Exception.php');
require_once (CLASSES.'phpmailer/src/PHPMailer.php');
require_once (CLASSES.'phpmailer/src/SMTP.php');

/**
 * RFC 2047 MIME-encode a display name for use in a raw mail() header string
 * (e.g. "Name <email>"). PHPMailer's addAddress()/setFrom() already do this
 * internally for the SMTP path; the plain PHP mail() fallback does not, so
 * a non-ASCII name (accented characters, etc.) reaches the recipient's mail
 * server unencoded and can be rejected as a malformed header.
 *
 * Separately, RFC 5322 requires a display-name containing any "specials"
 * character (, ; : \ " ( ) < > @ [ ]) to be wrapped in a quoted-string - a
 * bare comma (e.g. a competition name like "Mile High Brew Off, Inc.") is
 * otherwise read as an address-list separator, producing a malformed header
 * strict receivers like Gmail reject outright. mb_encode_mimeheader() leaves
 * plain-ASCII input untouched, so that case is handled here explicitly; a
 * MIME encoded-word (the non-ASCII branch) is already a safe atom and never
 * needs this additional quoting.
 */
function mime_encode_header_name($name) {
    if (($name === null) || ($name === "")) return $name;
    $encoded = mb_encode_mimeheader($name, "UTF-8", "B", "\r\n");
    if (($encoded === $name) && (preg_match('/[,;:\\\\"()<>@\[\]]/', $name))) {
        $escaped = str_replace(array('\\', '"'), array('\\\\', '\\"'), $name);
        return '"'.$escaped.'"';
    }
    return $encoded;
}

/**
 * RFC 2047 MIME-encode an email Subject header for the plain PHP mail() fallback. PHPMailer's
 * send() already does this internally for the SMTP path; mail() does not, so a non-ASCII
 * Subject - e.g. a "TM" superscript or accented character carried over from the competition
 * name - reaches the recipient's mail server as raw, unencoded bytes. Some receivers reject
 * that outright as a malformed header (confirmed: Yahoo, error 554 "[299]" - GitHub issue
 * #1589). Unlike mime_encode_header_name()'s display-name case, Subject is free text rather
 * than an address list, so no RFC 5322 "specials" quoting applies - mb_encode_mimeheader()
 * alone is correct here, and is a no-op for plain-ASCII input.
 */
function mime_encode_header_subject($subject) {
    if (($subject === null) || ($subject === "")) return $subject;
    return mb_encode_mimeheader($subject, "UTF-8", "B", "\r\n");
}

/**
 * Decides which SMTP credentials a send should use. Own SMTP credentials (entered by the
 * admin, same fields as a self-hosted install) are preferred whenever they're fully present,
 * even on HOSTED - this is what lets a HOSTED account unlock the Communications Center, since
 * that feature must never run bulk volume through HOSTED's single shared default account.
 * Falls back to HOSTED's shared config.mail.php only when HOSTED and no own credentials exist.
 */
function mail_own_smtp_available() {
    return ((isset($_SESSION['prefsEmailSMTP'])) && ($_SESSION['prefsEmailSMTP'] == 1) && (!empty($_SESSION['prefsEmailHost'])) && (!empty($_SESSION['prefsEmailFrom'])) && (!empty($_SESSION['prefsEmailUsername'])) && (!empty($_SESSION['prefsEmailPassword'])) && (!empty($_SESSION['prefsEmailPort'])));
}

/**
 * Applies a small post-send side effect described by a mail_queue row's queue_meta JSON, once
 * the send it was attached to has actually gone out (immediately or after a deferred drain).
 * Currently only used to defer the password-reset token's expiration clock to the moment the
 * reset email actually sends rather than when it was requested - see ajax/account_checks.ajax.php.
 */
function apply_mail_queue_side_effect($queue_meta) {

    if (empty($queue_meta)) return;
    $meta = is_array($queue_meta) ? $queue_meta : json_decode($queue_meta, true);
    if ((!is_array($meta)) || (!isset($meta['action']))) return;

    require (CONFIG.'config.php');
    require (INCLUDES.'db_tables.inc.php');
    $db_conn = new MysqliDb($connection);

    if ($meta['action'] === 'set_user_token_time') {
        $db_conn->where('id', (int)$meta['user_id']);
        $db_conn->update($users_db_table, array('userTokenTime' => time()));
    }

}

/**
 * How many more sends fit in the account-wide budget right now, across BOTH the hourly and
 * daily windows (the smaller of the two headrooms). Returns null when the Communications Center
 * is disabled (no budget enforced at all). Used by a BCC Communications Center send - which is
 * one single SMTP transaction covering many real recipients at once, and so can't be partially
 * sent or deferred into mail_queue one row at a time the way an "individual" send can - to
 * decide up front whether the whole batch fits, rather than discovering a per-recipient budget
 * problem after mail_log only ever sees it as a single logical send.
 */
function mail_budget_remaining() {

    if ((!isset($_SESSION['prefsCommunications'])) || ($_SESSION['prefsCommunications'] != 1)) return null;

    require (CONFIG.'config.php');
    require (INCLUDES.'db_tables.inc.php');
    $db_conn = new MysqliDb($connection);

    $now = time();
    $hourly_limit = isset($_SESSION['prefsCommSendLimitHourly']) ? (int)$_SESSION['prefsCommSendLimitHourly'] : null;
    $daily_limit = isset($_SESSION['prefsCommSendLimitDaily']) ? (int)$_SESSION['prefsCommSendLimitDaily'] : null;

    $remaining = PHP_INT_MAX;

    if ($hourly_limit !== null) {
        $db_conn->where('mail_sent_at', $now - 3600, '>=');
        $row_hourly = $db_conn->getOne($mail_log_db_table, "COUNT(*) as 'count'");
        $remaining = min($remaining, $hourly_limit - (int)$row_hourly['count']);
    }
    if ($daily_limit !== null) {
        $db_conn->where('mail_sent_at', $now - 86400, '>=');
        $row_daily = $db_conn->getOne($mail_log_db_table, "COUNT(*) as 'count'");
        $remaining = min($remaining, $daily_limit - (int)$row_daily['count']);
    }

    return max(0, $remaining);

}

/**
 * When the account-wide send budget will next have at least one slot free, as a Unix timestamp -
 * or null if the Communications Center is disabled, or if nothing is currently blocking (there's
 * already headroom right now). Budget frees up as mail_log rows age out of the trailing hour/day
 * window, so the next available moment is whichever currently-exhausted window's OLDEST counted
 * row will age out of it - the admin's Manage view uses this to tell them when mail_queue rows
 * left behind by this hour/day's cap will resume draining, rather than leaving them guessing.
 */
function mail_budget_next_available_time() {

    if ((!isset($_SESSION['prefsCommunications'])) || ($_SESSION['prefsCommunications'] != 1)) return null;

    require (CONFIG.'config.php');
    require (INCLUDES.'db_tables.inc.php');
    $db_conn = new MysqliDb($connection);

    $now = time();
    $hourly_limit = isset($_SESSION['prefsCommSendLimitHourly']) ? (int)$_SESSION['prefsCommSendLimitHourly'] : null;
    $daily_limit = isset($_SESSION['prefsCommSendLimitDaily']) ? (int)$_SESSION['prefsCommSendLimitDaily'] : null;

    $next_available = null;

    if ($hourly_limit !== null) {
        $db_conn->where('mail_sent_at', $now - 3600, '>=');
        $row_hourly = $db_conn->getOne($mail_log_db_table, "COUNT(*) as 'count', MIN(mail_sent_at) as 'oldest'");
        if ((int)$row_hourly['count'] >= $hourly_limit) {
            $candidate = (int)$row_hourly['oldest'] + 3600;
            if (($next_available === null) || ($candidate > $next_available)) $next_available = $candidate;
        }
    }

    if ($daily_limit !== null) {
        $db_conn->where('mail_sent_at', $now - 86400, '>=');
        $row_daily = $db_conn->getOne($mail_log_db_table, "COUNT(*) as 'count', MIN(mail_sent_at) as 'oldest'");
        if ((int)$row_daily['count'] >= $daily_limit) {
            $candidate = (int)$row_daily['oldest'] + 86400;
            if (($next_available === null) || ($candidate > $next_available)) $next_available = $candidate;
        }
    }

    return $next_available;

}

/**
 * Logs $count sends at once against the account-wide budget (mail_log), for a single BCC
 * transaction that covers $count real recipients - see mail_budget_remaining() above.
 */
function log_mail_sends($count) {

    require (CONFIG.'config.php');
    require (INCLUDES.'db_tables.inc.php');
    $db_conn = new MysqliDb($connection);

    $now = time();
    for ($i = 0; $i < $count; $i++) {
        $db_conn->insert($mail_log_db_table, array('mail_sent_at' => $now));
    }

}

/**
 * The actual SMTP dispatch, with no budget/queue awareness - used both by
 * sendPHPMailerMessage() below when a send is clear to go out right now, and by
 * includes/process/process_mail_queue.inc.php to drain previously-queued rows.
 */
function sendPHPMailerMessageDirect($mail) {

    require (CONFIG.'config.php');

    if ((HOSTED) && (!mail_own_smtp_available())) {
        include(CONFIG.'config.mail.php');
    }

    else {
        if (!function_exists('simpleDecrypt')) include (LIB.'common.lib.php');
        $secretKey = base64_encode(bin2hex($password));
        $nacl = base64_encode(bin2hex($server_root));
        $smtp_password = simpleDecrypt($_SESSION['prefsEmailPassword'], $secretKey, $nacl);
        $smtp_host = $_SESSION['prefsEmailHost'];
        $smtp_username = $_SESSION['prefsEmailUsername'];
        $smtp_secure = $_SESSION['prefsEmailEncrypt'];
        $smtp_port = $_SESSION['prefsEmailPort'];
    }

    try {
        $mail->SMTPDebug  = 0;
        $mail->isSMTP();
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = TRUE;
        $mail->Username   = $smtp_username;
        $mail->Password   = $smtp_password;
        $mail->SMTPSecure = $smtp_secure;
        $mail->Port       = $smtp_port;
        $mail->isHTML(true);
        $mail->send();
        return TRUE;
    } catch (Exception $e) {
        echo "Message could not be sent. Mailer Error: {$mail->ErrorInfo}";
        return FALSE;
    }
}

/**
 * The application's single email choke point. Every call still goes through here.
 *
 * When the Communications Center is disabled (prefsCommunications != 1 - the default, and the
 * only state possible until an admin both enables it and has $mail_use_own_smtp available),
 * this behaves exactly as it always has: an unconditional, unlogged, unqueued send attempt.
 *
 * Once enabled, this becomes budget-aware for ALL outbound mail (not just Communications Center
 * sends) - scoped account-wide since the application only ever has one real SMTP account
 * in play at a time. A send within the trailing-hour/day budget (mail_log) goes out immediately;
 * one that would exceed it is written to mail_queue instead, to be drained later by
 * includes/process/process_mail_queue.inc.php, and this returns "queued" rather than "sent" so
 * the caller can adapt its user-facing message.
 *
 * $priority: 0 = password reset (always drains first), 10 = other transactional, 20 = bulk
 * (Communications Center). Purely a drain-order hint when queued - irrelevant to whether THIS
 * call sends immediately, which depends only on current budget headroom.
 * $comm_id: the owning communications.id for a bulk (priority 20) send, else null. Used only to
 * track comm_consecutive_failures/comm_flagged bookkeeping on failure.
 * $queue_meta: optional array describing a post-send side effect (see
 * apply_mail_queue_side_effect() above), applied once the send actually completes, whenever
 * that ends up being.
 *
 * Returns "sent", "queued", or "failed".
 */
function sendPHPMailerMessage($mail, $priority = 10, $comm_id = null, $queue_meta = null) {

    require (CONFIG.'config.php');
    if (!function_exists('simpleDecrypt')) include (LIB.'common.lib.php');

    $comm_enabled = ((isset($_SESSION['prefsCommunications'])) && ($_SESSION['prefsCommunications'] == 1));

    if (!$comm_enabled) {
        return (sendPHPMailerMessageDirect($mail)) ? "sent" : "failed";
    }

    require (INCLUDES.'db_tables.inc.php');
    $db_conn = new MysqliDb($connection);

    $now = time();

    // mail_log exists purely to answer "how many sent in the trailing window" - prune
    // opportunistically on every send attempt rather than via a dedicated maintenance task.
    $db_conn->where('mail_sent_at', $now - 90000, '<');
    $db_conn->delete($mail_log_db_table);

    $hourly_limit = isset($_SESSION['prefsCommSendLimitHourly']) ? (int)$_SESSION['prefsCommSendLimitHourly'] : null;
    $daily_limit = isset($_SESSION['prefsCommSendLimitDaily']) ? (int)$_SESSION['prefsCommSendLimitDaily'] : null;

    $under_budget = TRUE;
    if ($hourly_limit !== null) {
        $db_conn->where('mail_sent_at', $now - 3600, '>=');
        $row_hourly = $db_conn->getOne($mail_log_db_table, "COUNT(*) as 'count'");
        if ($row_hourly['count'] >= $hourly_limit) $under_budget = FALSE;
    }
    if (($under_budget) && ($daily_limit !== null)) {
        $db_conn->where('mail_sent_at', $now - 86400, '>=');
        $row_daily = $db_conn->getOne($mail_log_db_table, "COUNT(*) as 'count'");
        if ($row_daily['count'] >= $daily_limit) $under_budget = FALSE;
    }

    if (!$under_budget) {

        if (!function_exists('blank_to_null')) include (LIB.'process.lib.php');

        $to_addresses = $mail->getToAddresses();
        $recipient_email = isset($to_addresses[0][0]) ? $to_addresses[0][0] : '';
        $recipient_name = isset($to_addresses[0][1]) ? $to_addresses[0][1] : '';

        $reply_to_addresses = $mail->getReplyToAddresses();
        $reply_to_email = '';
        foreach ($reply_to_addresses as $reply_to_address) { $reply_to_email = $reply_to_address[0]; break; }

        $data = array(
            'queue_priority' => $priority,
            'queue_comm_id' => $comm_id,
            'queue_recipient_email' => $recipient_email,
            'queue_recipient_name' => blank_to_null($recipient_name),
            'queue_from_email' => $mail->From,
            'queue_from_name' => blank_to_null($mail->FromName),
            'queue_reply_to' => blank_to_null($reply_to_email),
            'queue_subject' => $mail->Subject,
            'queue_body' => $mail->Body,
            'queue_meta' => ($queue_meta !== null) ? json_encode($queue_meta) : null,
            'queue_status' => 'pending',
            'queue_created_at' => $now
        );
        $db_conn->insert($mail_queue_db_table, $data);
        return "queued";

    }

    $sent = sendPHPMailerMessageDirect($mail);

    if ($sent) {
        $db_conn->insert($mail_log_db_table, array('mail_sent_at' => $now));
        if ($queue_meta !== null) apply_mail_queue_side_effect($queue_meta);
    }

    return $sent ? "sent" : "failed";

}

?>