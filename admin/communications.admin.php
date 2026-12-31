<?php
/**
 * Module:      communications.admin.php
 * Description: Admin UI for the Communications Center - a Manage view (list
 *              drafts/sent/flagged communications; duplicate/edit/delete/
 *              unflag) and a Compose view (title, audience, message,
 *              auto-appended content blocks, send mode; save as draft or
 *              send). Actual processing happens in
 *              includes/process/process_communications.inc.php, dispatched
 *              via includes/process.inc.php?action=communications - this
 *              page only renders and self-posts there, matching
 *              admin/all_dates.admin.php's form-to-process.inc.php
 *              convention.
 *
 *              This page self-guards rather than trusting the router
 *              (index.legacy.php) alone, so a direct hit behaves the same
 *              way - matching admin/vouchers.admin.php's precedent.
 */

if ((!isset($_SESSION['loginUsername'])) || ((isset($_SESSION['loginUsername'])) && ($_SESSION['userLevel'] > 1)) || (!session_pref_enabled('prefsCommunications', 1)) || (!$mail_use_own_smtp)) {
    if (function_exists('redirect_or_exit')) redirect_or_exit("../../403.php");
    else { header("Location: ../../403.php"); exit(); }
}

require_once (LIB.'communications.lib.php');

$process_url = $base_url."includes/process.inc.php?action=communications&dbTable=default";
$csrf_token = isset($_SESSION['user_session_token']) ? htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8') : '';

// Piggybacked here too, same as admin/default.admin.php's Dashboard hook - an admin who only
// ever visits this page (never the Dashboard) would otherwise never trigger a drain at all.
// Gated behind the stale-queue check below - a bulk batch that's been sitting pending for 24h+
// holds off the WHOLE drain (transactional rows included) until the admin either continues it
// (comm_drain_proceed, a one-shot bypass for this one request) or halts the stale communication,
// rather than letting it keep silently draining unattended in the background.
$comm_stale_queue = array();
if (table_exists($prefix."mail_queue")) {
    include_once (PROCESS.'process_mail_queue.inc.php');
    $comm_stale_queue = (empty($_GET['comm_drain_proceed'])) ? comm_stale_pending_queue() : array();
    if (empty($comm_stale_queue)) drain_mail_queue();
}

// comm_in_process_remaining only tracks recipients never attempted in the one synchronous pass a
// send runs in - it's always 0 once that pass finishes, even when plenty of its recipients are
// still sitting in mail_queue waiting on the account-wide send budget. Both the Manage list's
// Status column and the Edit view's editability check need that queue reality instead, so pull
// it once here, up front, for both to share.
$db_conn->where('queue_status', 'pending');
$db_conn->where('queue_comm_id', 0, '>');
$db_conn->groupBy('queue_comm_id');
$rows_pending_queue = $db_conn->get($mail_queue_db_table, null, "queue_comm_id, COUNT(*) as pending_count");
$pending_queue_by_comm = array();
foreach ($rows_pending_queue as $row_pending_queue) $pending_queue_by_comm[(int)$row_pending_queue['queue_comm_id']] = (int)$row_pending_queue['pending_count'];

$comm_row = null;
$comm_groups_selected = array();
$comm_individuals_selected = array();
$comm_blocks_selected = array();
$comm_is_queued = FALSE;
$comm_is_locked = FALSE;

if (($action == "edit") && ($id > 0)) {
    $db_conn->where('id', (int)$id);
    $comm_row = $db_conn->getOne($communications_db_table);
    if ($comm_row) {
        $audience = json_decode((string)$comm_row['comm_audience'], true);
        $comm_groups_selected = (is_array($audience)) && (isset($audience['groups'])) ? $audience['groups'] : array();
        $comm_individuals_selected = (is_array($audience)) && (isset($audience['individuals'])) ? $audience['individuals'] : array();
        $comm_blocks_selected = json_decode((string)$comm_row['comm_blocks'], true);
        if (!is_array($comm_blocks_selected)) $comm_blocks_selected = array();
        // A Halted communication has its own separate Unflag-and-Resume recovery path (which
        // itself re-sends) - this editability check is only for the plain "still draining" case,
        // and drives the "still queued" banner's wording specifically, which doesn't apply once
        // Halted (that case gets its own red banner above instead).
        $comm_is_queued = (!empty($pending_queue_by_comm[(int)$comm_row['id']])) && ($comm_row['comm_flagged'] != 1);
        // Same "Sent" condition the Manage list's Status column uses (its final else branch) -
        // a communication that fully went out is done, not editable/re-sendable, same spirit as
        // the Halted/Queued locks just below.
        $comm_is_sent = ($comm_row['comm_flagged'] != 1) && ($comm_row['comm_draft'] != 1) && ($comm_row['comm_in_process'] != 1) && (empty($pending_queue_by_comm[(int)$comm_row['id']])) && ($comm_row['comm_cancelled'] != 1);
        // The Compose form itself must stay locked for BOTH cases though - a Halted communication
        // left editable would let Send Now bypass Unflag-and-Resume, re-resolving the audience
        // fresh while the original halted batch's never-attempted recipients stay sitting in
        // mail_queue, now unflagged and eligible to drain on their own - any recipient in both
        // sets would then be emailed twice.
        $comm_is_locked = ($comm_is_queued) || ($comm_row['comm_flagged'] == 1) || ($comm_is_sent);
    }
}

// Only a brand-new compose gets the default signature - once comm_signature has actually been
// saved (even as an intentionally-cleared empty string), that saved value always wins, so an
// admin who clears their signature on purpose doesn't have it silently reappear.
$comm_signature_value = ($comm_row) && ($comm_row['comm_signature'] !== null) ? $comm_row['comm_signature'] : comm_default_signature();

$group_labels = array(
    "judges" => "Available Judges",
    "stewards" => "Available Stewards",
    "staff" => "Available Staff",
    "assigned_judges" => "Assigned Judges",
    "assigned_stewards" => "Assigned Stewards",
    "assigned_staff" => "Assigned Staff",
    "participants" => "All Participants",
    "participants_with_entries" => "Participants with Entries",
    "participants_non_paid" => "Participants with Non-Paid Entries"
);

$top_level_only_groups = array("participants", "participants_non_paid");

$db_conn->where('uid', 1, '>');
$db_conn->orderBy('brewerLastName', 'ASC');
$all_participants_for_picker = $db_conn->get($brewer_db_table, null, "uid, brewerFirstName, brewerLastName, brewerEmail");

// Known group sizes as of page load, for the client-side recipient-count estimate below (JS
// sums these with the Individuals picker's selection count as the admin fills out the form, so
// a BCC-impossible audience is flagged before they ever reach Send Now, not after). Reuses
// comm_resolve_group() itself rather than re-deriving each group's criteria, so this always
// matches what an actual send would resolve. The estimate can overcount when groups/individuals
// overlap (dedup only happens at send time) - that's the safe direction for a warning, never
// the reverse.
$group_counts = array();
foreach ($group_labels as $group_key => $group_label) {
    if ((in_array($group_key, $top_level_only_groups)) && ($_SESSION['userLevel'] > 0)) continue;
    $group_counts[$group_key] = count(comm_resolve_group($group_key));
}

$comm_send_limit_hourly = isset($_SESSION['prefsCommSendLimitHourly']) ? (int)$_SESSION['prefsCommSendLimitHourly'] : null;
$comm_send_limit_daily = isset($_SESSION['prefsCommSendLimitDaily']) ? (int)$_SESSION['prefsCommSendLimitDaily'] : null;
$comm_mailing_address_configured = !empty($_SESSION['prefsCommMailingAddress']);

// comm_created_by/comm_sent_by store chc_users.id, not a display name - one lookup query here
// (shared by both the Edit view and the Manage list below) instead of one per row. Every admin
// account has a 1:1 chc_brewer row keyed by uid == chc_users.id (confirmed via
// includes/logincheck.inc.php, which keeps brewerEmail in sync with user_name on every login),
// so the brewer record's First/Last name is used for display rather than the admin's user_name
// (which is actually just their login email). Falls back to that email if a brewer row exists
// but has no name on file, or is simply skipped (isset() checks below) if no brewer row exists
// at all for an older/edge-case account.
$comm_admin_names = array();
$rows_users = $db_conn->get($users_db_table, null, "id");
if ($rows_users) {
    $comm_admin_ids = array();
    foreach ($rows_users as $row_user) $comm_admin_ids[] = (int)$row_user['id'];
    if (!empty($comm_admin_ids)) {
        $db_conn->where('uid', $comm_admin_ids, 'in');
        $rows_brewer = $db_conn->get($brewer_db_table, null, "uid, brewerFirstName, brewerLastName, brewerEmail");
        if ($rows_brewer) {
            foreach ($rows_brewer as $row_brewer) {
                $admin_display_name = trim(($row_brewer['brewerFirstName'] ?? '').' '.($row_brewer['brewerLastName'] ?? ''));
                $comm_admin_names[(int)$row_brewer['uid']] = ($admin_display_name !== '') ? $admin_display_name : $row_brewer['brewerEmail'];
            }
        }
    }
}

?>

<?php // Only on the Manage (default) list - the Compose/Edit view (action=edit, which also
// covers "add" via id=0) gets its own dedicated locked/queued banners instead, so this modal
// would otherwise pop up on top of someone actively composing or editing a message. ?>
<?php if ((!empty($comm_stale_queue)) && ($action != "edit")) { ?>
<div class="modal fade" id="staleQueueModal" tabindex="-1" role="dialog" aria-labelledby="staleQueueModalLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="staleQueueModalLabel"><span class="fa fa-exclamation-triangle text-warning"></span> Communications Waiting Over 24 Hours</h4>
            </div>
            <div class="modal-body">
                <p>The communication(s) below still have recipients waiting in the send queue from more than 24 hours ago - the account-wide send budget has been holding them back the whole time. Review each one: halt it if it shouldn't go out anymore, or continue to keep draining it as budget allows.</p>
                <table class="table table-condensed">
                    <thead><tr><th>Communication</th><th>Waiting</th><th>Recipients</th><th></th></tr></thead>
                    <tbody>
                    <?php
                    $send_queue_count = 0;
                    foreach ($comm_stale_queue as $stale) {
                    $send_queue_count++;
                    ?>
                        <tr>
                            <td><?php echo h($stale['comm_title']); ?></td>
                            <td><?php echo (int)floor((time() - $stale['oldest_created_at']) / 3600); ?> hours</td>
                            <td><?php echo (int)$stale['pending_count']; ?></td>
                            <td>
                                <form method="post" action="<?php echo h($process_url); ?>&amp;filter=halt_stale" style="display:inline">
                                    <input type="hidden" name="user_session_token" value="<?php echo $csrf_token; ?>">
                                    <input type="hidden" name="comm_id" value="<?php echo (int)$stale['comm_id']; ?>">
                                    <button type="button" class="btn btn-xs btn-danger" data-confirm="Stop &ldquo;<?php echo h($stale['comm_title']); ?>&rdquo;? Its remaining <?php echo (int)$stale['pending_count']; ?> queued recipient(s) will NOT be sent until you unflag it.">Stop</button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Review <?php if ($send_queue_count > 1) echo "All Messages"; ?> Later</button>
                <a href="<?php echo h($_SERVER['REQUEST_URI'].((strpos($_SERVER['REQUEST_URI'], '?') !== false) ? '&' : '?').'comm_drain_proceed=1'); ?>" class="btn btn-primary">Continue <?php if ($send_queue_count > 1) echo "(Send All Messages)"; else echo "Sending"; ?></a>
            </div>
        </div>
    </div>
</div>
<script>$(function() { $('#staleQueueModal').modal({show: true}); });</script>
<?php } ?>

<?php if ($action == "edit") { ?>

    <div class="bcoem-admin-element"><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=communications" class="btn btn-default"><span class="fa fa-arrow-circle-left"></span> Communications Center</a></div>

    <h2><?php echo ($comm_row) ? "Edit Communication" : "Compose"; ?></h2>

    <?php if ($comm_row) { ?>
    <p class="text-muted">
        <?php if (isset($comm_admin_names[(int)$comm_row['comm_created_by']])) { ?>Created by <?php echo h($comm_admin_names[(int)$comm_row['comm_created_by']]); ?><?php } ?>
        <?php if ((isset($comm_admin_names[(int)$comm_row['comm_sent_by']])) && ((int)$comm_row['comm_sent_by'] !== (int)$comm_row['comm_created_by'])) { ?> &middot; Last sent by <?php echo h($comm_admin_names[(int)$comm_row['comm_sent_by']]); ?><?php } ?>
        &middot; <?php echo ($comm_row['comm_purpose'] == 'promotional') ? "Promotional" : "Transactional"; ?>
    </p>
    <?php } ?>

    <?php if (isset($_GET['confirm_count'])) { ?>
    <div class="alert alert-warning">
        <span class="fa fa-exclamation-triangle"></span> This communication was saved as a draft. You are about to email <strong><?php echo (int)$_GET['confirm_count']; ?> people</strong> - review the audience below, then click <strong>Send Now</strong> again to confirm.
    </div>
    <?php } ?>

    <?php if (($comm_row) && ($comm_row['comm_flagged'] == 1)) { ?>
    <div class="alert alert-danger">
        <span class="fa fa-ban"></span> This communication was halted after <?php echo COMM_CONSECUTIVE_FAILURE_LIMIT; ?> consecutive send failures. Review your SMTP settings, then unflag it below to resume sending the remaining recipients.
        <form method="post" action="<?php echo h($process_url); ?>&amp;filter=unflag" style="display:inline">
            <input type="hidden" name="user_session_token" value="<?php echo $csrf_token; ?>">
            <input type="hidden" name="comm_id" value="<?php echo (int)$comm_row['id']; ?>">
            <button type="submit" class="btn btn-xs btn-danger">Unflag and Resume</button>
        </form>
    </div>
    <?php } ?>

    <?php if ($comm_is_queued) { ?>
    <div class="alert alert-warning">
        <span class="fa fa-clock"></span> <strong><?php echo (int)$pending_queue_by_comm[(int)$comm_row['id']]; ?> recipient(s)</strong> from this communication's last send are still waiting in the queue (held back by your account-wide send budget). It can't be edited or sent again until that queue finishes draining - editing wouldn't change what's already queued, and sending again would email some recipients twice. You can still view it below, or cancel the queued recipients so they won't receive it and this communication becomes editable again.
        <form method="post" action="<?php echo h($process_url); ?>&amp;filter=cancel_queued" style="display:inline">
            <input type="hidden" name="user_session_token" value="<?php echo $csrf_token; ?>">
            <input type="hidden" name="comm_id" value="<?php echo (int)$comm_row['id']; ?>">
            <button type="button" class="btn btn-xs btn-danger" data-confirm="Cancel sending to the <?php echo (int)$pending_queue_by_comm[(int)$comm_row['id']]; ?> recipient(s) still waiting in the queue for this communication? They will NOT receive this email.">Cancel Queued Recipients</button>
        </form>
    </div>
    <?php } ?>

    <?php if (($comm_row) && ($comm_is_sent)) { ?>
    <div class="alert alert-info">
        <span class="fa fa-check-circle"></span> This communication has already been sent and can no longer be edited. Use <strong>Duplicate</strong> from the Communications Center list to send a similar message.
    </div>
    <?php } ?>

    <form data-toggle="validator" role="form" class="form-horizontal" method="post" action="<?php echo h($process_url); ?>&amp;filter=save_draft" novalidate>
        <input type="hidden" name="user_session_token" value="<?php echo $csrf_token; ?>">
        <input type="hidden" name="comm_id" value="<?php echo ($comm_row) ? (int)$comm_row['id'] : 0; ?>">
        <input type="hidden" name="comm_confirmed" value="<?php echo (isset($_GET['confirm_count'])) ? '1' : '0'; ?>">

        <fieldset <?php if ($comm_is_locked) echo "disabled"; ?>>

        <div class="form-group">
            <label for="comm_title" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Title</label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <input class="form-control" id="comm_title" name="comm_title" type="text" maxlength="250" required value="<?php echo ($comm_row) ? h($comm_row['comm_title']) : ''; ?>" placeholder="e.g., Judging Assignments, Results Posted">
                <div class="help-block">Also used as the email's subject line - accepts the same tags as the Message below (Individual sending mode only).</div>
            </div>
        </div>

        <div class="form-group">
            <label for="comm_reply_to" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Reply-To</label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <input class="form-control" id="comm_reply_to" name="comm_reply_to" type="email" maxlength="255" value="<?php echo ($comm_row) ? h((string)$comm_row['comm_reply_to']) : ''; ?>" placeholder="Leave blank to use the sending address">
                <div class="help-block">Optional. Replies go here <strong>instead</strong> of the originating address as entered in your site preferences (<?php echo $_SESSION['prefsEmailFrom']; ?>).</div>
            </div>
        </div>

        <div class="form-group">
            <label class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Purpose</label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <div class="input-group">
                    <label class="radio-inline">
                        <input type="radio" name="comm_purpose" value="transactional" <?php if ((!$comm_row) || ($comm_row['comm_purpose'] != "promotional")) echo "checked"; ?>> Transactional
                    </label>
                    <label class="radio-inline">
                        <input type="radio" name="comm_purpose" value="promotional" <?php if (($comm_row) && ($comm_row['comm_purpose'] == "promotional")) echo "checked"; ?>> Promotional
                    </label>
                </div>
                <div class="help-block">Choose <strong>Transactional</strong> for service messages tied to this competition (judging assignments, results, entry confirmations, schedule changes). Choose <strong>Promotional</strong> for marketing, sponsor content, or solicitations.</div>
                <div class="alert alert-warning" id="comm_promo_address_warning" style="display:none; margin-top:10px; margin-bottom:0;">
                    <span class="fa fa-exclamation-triangle"></span> A mailing address must be configured in <a href="<?php echo h($base_url); ?>index.php?section=admin&amp;go=preferences&amp;action=email#comm-center-section">Site Preferences</a> before this can be sent as a Promotional communication.
                </div>
            </div>
        </div>

        <div class="form-group">
            <label class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Audience</label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <?php foreach ($group_labels as $group_key => $group_label) { ?>
                    <?php if ((in_array($group_key, $top_level_only_groups)) && ($_SESSION['userLevel'] > 0)) continue; ?>
                <div class="checkbox">
                    <label>
                        <input type="checkbox" name="comm_groups[]" class="comm-group-checkbox" data-count="<?php echo (int)$group_counts[$group_key]; ?>" value="<?php echo h($group_key); ?>" <?php if (in_array($group_key, $comm_groups_selected)) echo "checked"; ?>> <?php echo h($group_label); ?> <span class="text-muted">(<?php echo (int)$group_counts[$group_key]; ?>)</span>
                    </label>
                </div>
                <?php } ?>
                <div class="help-block">Groups are resolved fresh at send time, not when a draft is saved. <strong>Available Judges/Stewards/Staff</strong> reaches anyone who indicated they're willing to serve in that role. <strong>Assigned Judges/Stewards/Staff</strong> reaches only the narrower, already-vetted pool that actual judge or stewards table assignments are made from.</div>
            </div>
        </div>

        <div class="form-group">
            <label for="comm_individuals_picker" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Individuals</label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <select class="selectpicker" id="comm_individuals_picker" multiple data-live-search="true" data-actions-box="true" data-selected-text-format="count > 3" data-width="100%">
                    <?php foreach ($all_participants_for_picker as $participant) { ?>
                        <?php if (empty($participant['brewerEmail'])) continue; ?>
                    <option value="<?php echo (int)$participant['uid']; ?>" <?php if (in_array((int)$participant['uid'], $comm_individuals_selected)) echo "selected"; ?>><?php echo h(trim($participant['brewerLastName'].', '.$participant['brewerFirstName'])); ?> &lt;<?php echo h($participant['brewerEmail']); ?>&gt;</option>
                    <?php } ?>
                </select>
                <input type="hidden" id="comm_individuals" name="comm_individuals" value="<?php echo h(implode(',', $comm_individuals_selected)); ?>">
                <div class="help-block">Select multiple people individually, in addition to or instead of the groups above.</div>
                <div class="well well-sm small" id="comm_individuals_well" style="margin-top:10px; max-height:220px; overflow-y:auto;">
                    <span class="text-muted" id="comm_individuals_well_empty"<?php if (!empty($comm_individuals_selected)) echo ' style="display:none"'; ?>>No individuals selected yet.</span>
                    <ul class="list-inline" id="comm_individuals_well_list" style="margin-bottom:0;">
                        <?php foreach ($all_participants_for_picker as $participant) { ?>
                            <?php if (empty($participant['brewerEmail'])) continue; ?>
                            <?php if (!in_array((int)$participant['uid'], $comm_individuals_selected)) continue; ?>
                        <li><?php echo h(trim($participant['brewerLastName'].', '.$participant['brewerFirstName'])); ?> &lt;<?php echo h($participant['brewerEmail']); ?>&gt;</li>
                        <?php } ?>
                    </ul>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label for="comm_message" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Message Body</label>
            <div class="col-lg-8 col-md-8 col-sm-8 col-xs-12">
                <textarea class="form-control" id="comm_message" name="comm_message" rows="10"><?php echo ($comm_row) ? $comm_row['comm_message'] : ''; ?></textarea>
                <div class="help-block">
                    <p>The following Merge Tags are available in Individual sending mode only: <code>[first-name]</code>, <code>[last-name]</code>, <code>[email]</code>, <code>[phone]</code>, <code>[address]</code>, <code>[club]</code> (if declared), <code>[competition-name]</code>, <code>[competition-link]</code>, <code>[dropoff-locations]</code>, <code>[judging-sessions]</code>, <code>[non-judging-sessions]</code>, <code>[logo]</code> (your competition's logo, inserted as an image wherever you place the tag).</p>
                    <p>Merge tags are unique, text-based identifiers that correspond to competition-wide or individual recipient account data such as first name, last name, email, etc.</p>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label for="comm_signature" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Sign-off and Signature</label>
            <div class="col-lg-8 col-md-8 col-sm-8 col-xs-12">
                <textarea class="form-control" id="comm_signature" name="comm_signature" rows="4"><?php echo $comm_signature_value; ?></textarea>
                <div class="help-block">Appended as the last item in the email; this will appear <strong>after</strong> any auto-appended content you choose below.</div>
            </div>
        </div>

        <div class="form-group">
            <label class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Sending Mode</label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <div class="input-group">
                    <label class="radio-inline">
                        <input type="radio" name="comm_send_mode" value="individual" <?php if ((!$comm_row) || ($comm_row['comm_send_mode'] == "individual")) echo "checked"; ?>> Individual
                    </label>
                    <label class="radio-inline">
                        <input type="radio" name="comm_send_mode" value="bcc" <?php if (($comm_row) && ($comm_row['comm_send_mode'] == "bcc")) echo "checked"; ?>> BCC (one shared message)
                    </label>
                </div>
                <div class="help-block"><p>Choose <strong>Individual</strong> to send a separately-addressed, personalized email to each recipient (required for the tags above and the auto-append content blocks below) &ndash; automatically queues the remainder if their number exceeds send limits.</p><p>Choose <strong>BCC</strong> to send one single email to all chosen recipients at once &ndash; the email either goes out immediately to all recipients, or not at all if it would exceed the send limits.</p></div>
                <div class="alert alert-warning" id="comm_bcc_limit_warning" style="display:none"></div>
            </div>
        </div>

        <div class="form-group" id="comm-blocks-group">
            <label class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">Auto-Appended Content</label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <div class="checkbox">
                    <label><input type="checkbox" name="comm_blocks[]" value="entries" <?php if (in_array("entries", $comm_blocks_selected)) echo "checked"; ?>> Each recipient's own Entries</label>
                </div>
                <?php if ((isset($_SESSION['prefsDisplayWinners'])) && ($_SESSION['prefsDisplayWinners'] == 'Y')) { ?>
                <div class="checkbox">
                    <label><input type="checkbox" name="comm_blocks[]" value="results" <?php if (in_array("results", $comm_blocks_selected)) echo "checked"; ?>> Each recipient's own Results</label>
                </div>
                <?php } ?>
                <div class="checkbox">
                    <label><input type="checkbox" name="comm_blocks[]" value="table_assignments" <?php if (in_array("table_assignments", $comm_blocks_selected)) echo "checked"; ?>> Each recipient's own Table Assignment(s) <small>(only applies to Judges or Stewards)</small></label>
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" name="comm_blocks[]" value="availability_judges" <?php if (in_array("availability_judges", $comm_blocks_selected)) echo "checked"; ?>> Each recipient's own Availability &ndash; Judges <small>(only applies to participants who indicated they're available to serve as a Judge)</small></label>
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" name="comm_blocks[]" value="availability_stewards" <?php if (in_array("availability_stewards", $comm_blocks_selected)) echo "checked"; ?>> Each recipient's own Availability &ndash; Stewards <small>(only applies to participants who indicated they're available to serve as a Steward)</small></label>
                </div>
                <div class="help-block">Compiled per-recipient and appended below your message. Not available in BCC mode.</div>
            </div>
        </div>

        </fieldset>

        <div class="form-group">
            <div class="col-lg-offset-2 col-lg-6 col-md-offset-3 col-md-6 col-sm-offset-4 col-sm-8 col-xs-12">
                <button type="submit" formaction="<?php echo h($process_url); ?>&amp;filter=save_draft" class="btn btn-default" <?php if ($comm_is_locked) echo "disabled"; ?>>Save Draft</button>
                <button type="button" id="comm_preview_btn" class="btn btn-default"><span class="fa fa-eye"></span> Preview Email</button>
                <button type="button" id="comm_send_now_btn" class="btn btn-primary" data-toggle="modal" data-target="#comm-send-confirm" <?php if ($comm_is_locked) echo "disabled"; ?>>Send Now</button>
                <button type="submit" id="comm_send_submit" formaction="<?php echo h($process_url); ?>&amp;filter=send" style="display:none" aria-hidden="true" tabindex="-1" <?php if ($comm_is_locked) echo "disabled"; ?>>Send Now</button>
                <a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=communications" class="btn btn-link">Cancel</a>
                <span class="text-danger" id="comm_preview_error" style="display:none; margin-left:10px;"></span>
            </div>
        </div>

    </form>

    <?php if ($comm_is_locked) { ?>
    <script>
    // <fieldset disabled> above covers every plain form control, but TinyMCE replaces
    // comm_message/comm_signature with its own iframe-based editor outside that fieldset's
    // native disabled-state propagation, so it has to be set read-only separately, once each
    // editor finishes initializing (tinymce.init() runs asynchronously - see
    // js_includes/tinymce-init.min.js).
    (function() {
        var ids = ['comm_message', 'comm_signature'];
        function setReadonly() {
            var remaining = [];
            ids.forEach(function(id) {
                if (typeof tinymce === 'undefined') { remaining.push(id); return; }
                var editor = tinymce.get(id);
                if (editor) editor.setMode('readonly'); else remaining.push(id);
            });
            if (remaining.length > 0) { ids = remaining; setTimeout(setReadonly, 200); }
        }
        setReadonly();
    })();
    </script>
    <?php } ?>

    <!-- Preview plumbing: a hidden form POSTs the live (unsaved) Compose fields into a hidden
         named iframe - admin/preview_communication.admin.php renders the real email HTML there,
         then that same iframe is handed to FancyBox as inline content. Kept outside #comm-form
         so it never submits along with the real Save Draft/Send Now actions. -->
    <div style="display:none">
        <form id="comm_preview_form" method="post" action="<?php echo h($base_url); ?>admin/preview_communication.admin.php" target="comm_preview_frame">
            <input type="hidden" name="user_session_token" value="<?php echo $csrf_token; ?>">
            <input type="hidden" name="comm_title" id="comm_preview_field_title">
            <input type="hidden" name="comm_reply_to" id="comm_preview_field_reply_to">
            <input type="hidden" name="comm_message" id="comm_preview_field_message">
            <input type="hidden" name="comm_signature" id="comm_preview_field_signature">
            <input type="hidden" name="comm_send_mode" id="comm_preview_field_send_mode">
            <input type="hidden" name="comm_purpose" id="comm_preview_field_purpose">
            <input type="hidden" name="comm_preview_recipient_id" id="comm_preview_field_recipient_id">
            <span id="comm_preview_field_blocks_container"></span>
        </form>
    </div>

    <div id="comm_preview_wrapper" style="display:none; width:100%; box-sizing:border-box;">
        <div id="comm_preview_recipient_bar" style="margin-bottom:10px; display:none;">
            <label for="comm_preview_recipient_select" style="font-weight:normal;">Preview as:</label>
            <select id="comm_preview_recipient_select" class="form-control" style="display:inline-block; width:auto; max-width:100%;"></select>
        </div>
        <iframe id="comm_preview_frame" name="comm_preview_frame" style="width:100%; height:70vh; border:0;"></iframe>
    </div>

    <!-- Send confirmation modal - see admin/archive.admin.php for the same convention -->
    <div class="modal fade" id="comm-send-confirm" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title"><?php echo $label_please_confirm; ?></h4>
                </div>
                <div class="modal-body">
                    Send this communication now?
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-dismiss="modal"><?php echo $label_cancel; ?></button>
                    <a href="#" id="comm_send_confirm_yes" class="btn btn-success success" data-dismiss="modal"><?php echo $label_yes; ?></a>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var confirmYes = document.getElementById('comm_send_confirm_yes');
        var realSubmit = document.getElementById('comm_send_submit');
        if (!confirmYes || !realSubmit) return;
        confirmYes.addEventListener('click', function(e) {
            e.preventDefault();
            // A real click on the actual submit button (rather than form.submit()) so its
            // formaction override is honored - the form's default action is filter=save_draft.
            realSubmit.click();
        });
    })();
    </script>

    <script>
    (function() {
        var picker = document.getElementById('comm_individuals_picker');
        var hidden = document.getElementById('comm_individuals');
        var wellList = document.getElementById('comm_individuals_well_list');
        var wellEmpty = document.getElementById('comm_individuals_well_empty');
        var selectedIndividualsCount = 0;
        if (picker && hidden) {
            function syncIndividuals() {
                var selected = [];
                var items = '';
                for (var i = 0; i < picker.options.length; i++) {
                    if (picker.options[i].selected) {
                        selected.push(picker.options[i].value);
                        var li = document.createElement('li');
                        li.textContent = picker.options[i].text;
                        items += li.outerHTML;
                    }
                }
                hidden.value = selected.join(',');
                selectedIndividualsCount = selected.length;
                if (wellList) wellList.innerHTML = items;
                if (wellEmpty) { if (selected.length) $(wellEmpty).fadeOut('fast'); else $(wellEmpty).fadeIn('fast'); }
                updateBccLimitWarning(true);
            }
            picker.addEventListener('change', syncIndividuals);
            // Picks up whatever's pre-selected on an edit load, so the initial recipient count
            // below starts accurate instead of assuming zero individuals until the next change.
            selectedIndividualsCount = hidden.value ? hidden.value.split(',').filter(Boolean).length : 0;
        }

        // BCC is one shared body with no single recipient to personalize against, so the
        // per-recipient auto-append content blocks don't apply there - hide them and clear any
        // checked values so they can't be submitted while BCC is selected.
        var sendModeRadios = document.getElementsByName('comm_send_mode');
        var blocksGroup = document.getElementById('comm-blocks-group');
        // animate=false only on the initial page-load call below, so the form renders in its
        // already-correct state instantly rather than visibly fading on first paint - every
        // later call is a real user change (send mode flipped), so it animates, matching the
        // fadeIn('fast')/fadeOut('fast') convention used throughout the Admin codebase (e.g.
        // admin/sidebar.admin.php) for DOM elements toggling in/out.
        function updateBlocksVisibility(animate) {
            if (!blocksGroup) return;
            var isBcc = false;
            for (var i = 0; i < sendModeRadios.length; i++) {
                if (sendModeRadios[i].checked && sendModeRadios[i].value === 'bcc') isBcc = true;
            }
            if (isBcc) {
                var checkboxes = blocksGroup.querySelectorAll('input[type=checkbox]');
                for (var j = 0; j < checkboxes.length; j++) checkboxes[j].checked = false;
                if (animate) $(blocksGroup).fadeOut('fast'); else $(blocksGroup).hide();
            }
            else {
                if (animate) $(blocksGroup).fadeIn('fast'); else $(blocksGroup).show();
            }
        }
        for (var k = 0; k < sendModeRadios.length; k++) sendModeRadios[k].addEventListener('change', function() { updateBlocksVisibility(true); });
        updateBlocksVisibility(false);

        // Mirrors the server-side hard-cap check in process_communications.inc.php - a BCC send
        // is one all-or-nothing transaction, so if the chosen audience already exceeds the
        // hourly/daily limit there's no point letting the admin reach Send Now at all. Recomputed
        // from scratch on every change (group checkboxes, individuals, send mode) rather than
        // tracked incrementally, so there's no running tally that can ever drift out of sync with
        // what's actually checked.
        // This script re-syncs comm_send_now_btn's disabled state from scratch on every change,
        // which would otherwise silently clear the server-rendered disabled attribute the
        // $comm_is_locked check (PHP, above) sets for a communication that's still queued or
        // Halted - that lock has to be folded in here too, not just left to the initial page render.
        var commIsLocked = <?php echo json_encode((bool)$comm_is_locked); ?>;
        var commSendLimitHourly = <?php echo json_encode($comm_send_limit_hourly); ?>;
        var commSendLimitDaily = <?php echo json_encode($comm_send_limit_daily); ?>;
        var hardCap = null;
        if (commSendLimitHourly !== null) hardCap = commSendLimitHourly;
        if (commSendLimitDaily !== null) hardCap = (hardCap === null) ? commSendLimitDaily : Math.min(hardCap, commSendLimitDaily);
        var hardCapLabel = (hardCap !== null) && (hardCap === commSendLimitHourly) ? "hourly" : "daily";

        // Mirrors the server-side Promotional-without-an-address block in
        // process_communications.inc.php - same reasoning as the BCC hard-cap mirror above, so
        // the admin finds out the moment they pick Promotional rather than only after clicking
        // Send Now.
        var commMailingAddressConfigured = <?php echo json_encode($comm_mailing_address_configured); ?>;
        var purposeRadios = document.getElementsByName('comm_purpose');
        var promoAddressWarningBox = document.getElementById('comm_promo_address_warning');

        var groupCheckboxes = document.querySelectorAll('.comm-group-checkbox');
        var warningBox = document.getElementById('comm_bcc_limit_warning');
        var sendNowBtn = document.getElementById('comm_send_now_btn');
        var sendSubmitBtn = document.getElementById('comm_send_submit');

        // Same animate=false-on-initial-load/true-on-user-change split as updateBlocksVisibility
        // above - the warning should only ever fade, never pop in/out, so it has to know whether
        // this call is the first-paint sync or a response to something the admin just changed.
        function updateBccLimitWarning(animate) {

            var isBcc = false;
            for (var i = 0; i < sendModeRadios.length; i++) {
                if (sendModeRadios[i].checked && sendModeRadios[i].value === 'bcc') isBcc = true;
            }

            var total = selectedIndividualsCount;
            for (var g = 0; g < groupCheckboxes.length; g++) {
                if (groupCheckboxes[g].checked) total += parseInt(groupCheckboxes[g].getAttribute('data-count'), 10) || 0;
            }

            var exceeds = isBcc && (hardCap !== null) && (total > hardCap);

            if (warningBox) {
                if (exceeds) warningBox.innerHTML = "<span class=\"fa fa-exclamation-triangle\"></span> Your chosen audience is approximately <strong>" + total + " recipients</strong>, which exceeds the " + hardCapLabel + " send limit (" + hardCap + "). A BCC send can't be partially sent or queued, so this can't go out as-is &ndash; switch Sending Mode to Individual, or reduce the audience.";
                if (exceeds) { if (animate) $(warningBox).fadeIn('fast'); else $(warningBox).show(); }
                else { if (animate) $(warningBox).fadeOut('fast'); else $(warningBox).hide(); }
            }

            var isPromotional = false;
            for (var p = 0; p < purposeRadios.length; p++) {
                if (purposeRadios[p].checked && purposeRadios[p].value === 'promotional') isPromotional = true;
            }
            var needsAddress = isPromotional && !commMailingAddressConfigured;

            if (promoAddressWarningBox) {
                if (needsAddress) { if (animate) $(promoAddressWarningBox).fadeIn('fast'); else $(promoAddressWarningBox).show(); }
                else { if (animate) $(promoAddressWarningBox).fadeOut('fast'); else $(promoAddressWarningBox).hide(); }
            }

            // Both gates are folded into one assignment so neither can clobber the other's
            // disabled state (same reasoning as the commIsLocked comment above).
            var isDisabled = commIsLocked || exceeds || needsAddress;
            if (sendNowBtn) sendNowBtn.disabled = isDisabled;
            if (sendSubmitBtn) sendSubmitBtn.disabled = isDisabled;

        }

        for (var m = 0; m < groupCheckboxes.length; m++) groupCheckboxes[m].addEventListener('change', function() { updateBccLimitWarning(true); });
        for (var n = 0; n < sendModeRadios.length; n++) sendModeRadios[n].addEventListener('change', function() { updateBccLimitWarning(true); });
        for (var q = 0; q < purposeRadios.length; q++) purposeRadios[q].addEventListener('change', function() { updateBccLimitWarning(true); });
        updateBccLimitWarning(false);
    })();
    </script>

    <script>
    (function() {
        var previewBtn = document.getElementById('comm_preview_btn');
        var previewError = document.getElementById('comm_preview_error');
        var previewForm = document.getElementById('comm_preview_form');
        var recipientBar = document.getElementById('comm_preview_recipient_bar');
        var recipientSelect = document.getElementById('comm_preview_recipient_select');
        var blocksContainer = document.getElementById('comm_preview_field_blocks_container');
        var sendModeRadios = document.getElementsByName('comm_send_mode');
        var purposeRadios = document.getElementsByName('comm_purpose');
        if (!previewBtn || !previewForm) return;

        var csrfToken = <?php echo json_encode($csrf_token); ?>;
        var resolveAudienceUrl = <?php echo json_encode($base_url); ?> + 'ajax/communications_resolve_audience.ajax.php';
        var fancyboxOpened = false;

        function showPreviewError(message) {
            if (!previewError) return;
            previewError.textContent = message;
            previewError.style.display = message ? '' : 'none';
        }

        // Pushes the live, unsaved Compose fields into the hidden iframe-targeted form and
        // submits it - comm_resolve_recipient_id is only meaningful in Individual mode.
        function submitPreview(recipientId) {

            if (typeof tinymce !== 'undefined') tinymce.triggerSave();

            document.getElementById('comm_preview_field_title').value = document.getElementById('comm_title').value;
            document.getElementById('comm_preview_field_reply_to').value = document.getElementById('comm_reply_to').value;
            document.getElementById('comm_preview_field_message').value = document.getElementById('comm_message').value;
            document.getElementById('comm_preview_field_signature').value = document.getElementById('comm_signature').value;

            var isBcc = false;
            for (var i = 0; i < sendModeRadios.length; i++) {
                if (sendModeRadios[i].checked && sendModeRadios[i].value === 'bcc') isBcc = true;
            }
            document.getElementById('comm_preview_field_send_mode').value = isBcc ? 'bcc' : 'individual';

            var isPromotional = false;
            for (var p = 0; p < purposeRadios.length; p++) {
                if (purposeRadios[p].checked && purposeRadios[p].value === 'promotional') isPromotional = true;
            }
            document.getElementById('comm_preview_field_purpose').value = isPromotional ? 'promotional' : 'transactional';

            document.getElementById('comm_preview_field_recipient_id').value = recipientId || '';

            if (blocksContainer) {
                blocksContainer.innerHTML = '';
                var blockCheckboxes = document.querySelectorAll('#comm-blocks-group input[type=checkbox]');
                for (var b = 0; b < blockCheckboxes.length; b++) {
                    if (blockCheckboxes[b].checked) {
                        var blockInput = document.createElement('input');
                        blockInput.type = 'hidden';
                        blockInput.name = 'comm_blocks[]';
                        blockInput.value = blockCheckboxes[b].value;
                        blocksContainer.appendChild(blockInput);
                    }
                }
            }

            previewForm.submit();

        }

        // Opens the lightbox and submits the preview form only once FancyBox's afterShow fires -
        // type:'inline' moves #comm_preview_wrapper (iframe included) into FancyBox's own DOM
        // location, and that move itself happens on FancyBox's own animation timing, not
        // synchronously inside this call. Submitting before the move is fully complete reparents
        // the iframe mid-navigation, which silently cancels it in every major browser (no console
        // error, no Network entry) - exactly what a blank-but-correctly-sized lightbox looks like.
        // If the lightbox is already open (a recipient-dropdown switch), the move already
        // happened, so it's safe to submit immediately instead of waiting on another afterShow.
        function openPreviewFancybox(recipientId) {
            if (fancyboxOpened) {
                submitPreview(recipientId);
                return;
            }
            fancyboxOpened = true;
            $.fancybox.open({
                src: '#comm_preview_wrapper',
                type: 'inline',
                opts: {
                    touch: false,
                    width: '90%',
                    height: '90%',
                    afterShow: function() { submitPreview(recipientId); },
                    afterClose: function() { fancyboxOpened = false; }
                }
            });
        }

        if (recipientSelect) {
            recipientSelect.addEventListener('change', function() {
                submitPreview(recipientSelect.value);
            });
        }

        previewBtn.addEventListener('click', function() {

            showPreviewError('');

            var isBcc = false;
            for (var i = 0; i < sendModeRadios.length; i++) {
                if (sendModeRadios[i].checked && sendModeRadios[i].value === 'bcc') isBcc = true;
            }

            if (isBcc) {
                if (recipientBar) recipientBar.style.display = 'none';
                openPreviewFancybox(null);
                return;
            }

            // Individual mode needs a real recipient to personalize against - resolve the
            // currently-selected audience first so the dropdown offers real people, the same
            // ones an actual send would reach.
            var fd = new FormData();
            fd.append('user_session_token', csrfToken);
            var groupBoxes = document.querySelectorAll('.comm-group-checkbox');
            for (var g = 0; g < groupBoxes.length; g++) {
                if (groupBoxes[g].checked) fd.append('comm_groups[]', groupBoxes[g].value);
            }
            var individualsHidden = document.getElementById('comm_individuals');
            fd.append('comm_individuals', individualsHidden ? individualsHidden.value : '');

            fetch(resolveAudienceUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(response) { return response.json(); })
                .then(function(data) {

                    if ((!data.success) || (!data.recipients) || (data.recipients.length === 0)) {
                        showPreviewError('No valid recipients yet - select an audience first.');
                        return;
                    }

                    if (recipientSelect) {
                        recipientSelect.innerHTML = '';
                        for (var r = 0; r < data.recipients.length; r++) {
                            var option = document.createElement('option');
                            option.value = data.recipients[r].id;
                            option.textContent = data.recipients[r].name + ' <' + data.recipients[r].email + '>';
                            recipientSelect.appendChild(option);
                        }
                    }
                    if (recipientBar) recipientBar.style.display = '';

                    openPreviewFancybox(data.recipients[0].id);

                })
                .catch(function() { showPreviewError('Could not resolve the audience - try again.'); });

        });
    })();
    </script>

<?php } else { ?>


    <?php

    $db_conn->orderBy('comm_date', 'DESC');
    $all_comms = $db_conn->get($communications_db_table);

    // $pending_queue_by_comm was already pulled up top, shared with the Edit view's
    // editability check.

    if (isset($_GET['msg']) && ($_GET['msg'] == 1)) {

        $sent_n = (int)($_GET['sent'] ?? 0);
        $queued_n = (int)($_GET['queued'] ?? 0);
        $failed_n = (int)($_GET['failed'] ?? 0);
        $skipped_n = (int)($_GET['skipped'] ?? 0);
        $next_available_n = (int)($_GET['next_available'] ?? 0);

        // The "Message status" banner only makes sense once something actually sent - when
        // sent=0, claiming "success" is misleading no matter how the rest of the counts break
        // down, so those cases (all failed / all deferred / all skipped) get their own banner
        // below instead of this one.
        if ($sent_n > 0) {
            $status_alert_class = ($failed_n > 0) ? "alert alert-warning" : "alert alert-success";
            $status_icon = ($failed_n > 0) ? "fa-exclamation-triangle" : "fa-check-circle";
            echo "<div class=\"".$status_alert_class."\"><p><span class=\"fa fa-lg ".$status_icon."\"></span> <strong>Message status</strong></p><ul class='list-inline'><li>Sent: ".$sent_n.".</li><li>Failed: ".$failed_n.".</li><li>Skipped: ".$skipped_n.".</li></ul></div>";
        }
        elseif (($queued_n == 0) && ($failed_n > 0)) {
            echo "<div class=\"alert alert-danger\"><span class=\"fa fa-lg fa-times-circle\"></span> <strong>Sending failed for all ".$failed_n." recipient(s).</strong> Check your SMTP settings (Site Preferences &rarr; Email Sending / Contact Display Preferences) and try again.</div>";
        }
        elseif (($queued_n == 0) && ($skipped_n > 0)) {
            echo "<div class=\"alert alert-warning\"><span class=\"fa fa-lg fa-exclamation-triangle\"></span> <strong>No emails were sent.</strong> Every recipient's selected content (Entries/Results/Table Assignments/Availability) was empty, so sending was skipped for all ".$skipped_n." of them.</div>";
        }

        if ($queued_n > 0) {
            $queued_message = "<span class=\"fa fa-lg fa-clock\"></span> ";
            // Nothing sent at all yet (case above was suppressed) - this banner is the only one
            // the admin sees, so it needs to read as the whole story on its own rather than
            // assuming a "Sent: 0" line already set that context.
            if ($sent_n == 0) $queued_message .= "<strong>No emails were sent yet - all ".$queued_n." were queued</strong> because your account-wide send budget was already reached";
            else $queued_message .= "<strong>Queued for later: ".$queued_n.".</strong> Your account-wide send budget was reached";
            if ($next_available_n > 0) $queued_message .= " and resets around <strong>".h(getTimeZoneDateTime($_SESSION['prefsTimeZone'], $next_available_n, $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "long", "date-time"))."</strong> - that's when it's worth checking back";
            $queued_message .= ".";
            if (($sent_n == 0) && ($skipped_n > 0)) $queued_message .= " ".$skipped_n." recipient(s) were also skipped because their selected content was empty.";
            $queued_message .= " Queued emails are sent automatically the next time a Top-Level Admin or Admin loads the Dashboard or this Communications Center page (so simply logging back in and opening either page after that time will resume sending). Each page load sends up to ".COMM_DRAIN_BATCH_MAX." queued emails at a time to keep the page fast, so a larger backlog may take a few page loads to fully clear - reloading this page again will send the next batch right away if your budget allows. For continuous draining without needing to load a page, point your host's scheduled tasks/cron at the drain URL shown under Site Preferences &rarr; Email Sending / Contact Display Preferences &rarr; Communications Center.";
            echo "<div class=\"alert alert-warning\">".$queued_message."</div>";
        }

    }

    ?>

    <div class="bcoem-admin-element"><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=communications&amp;action=edit&amp;id=0" class="btn btn-primary"><span class="fa fa-plus"></span> Compose a New Communication</a></div>

    <?php if (!empty($all_comms)) { ?>
    <script type="text/javascript" language="javascript">
         $(document).ready(function() {
            $('#sortable').dataTable( {
                "bPaginate" : true,
                "sPaginationType" : "full_numbers",
                "bLengthChange" : true,
                "iDisplayLength" : <?php echo round($_SESSION['prefsRecordPaging']); ?>,
                "sDom": 'rtp',
                "bStateSave" : false,
                "aaSorting": [[3,'desc']],
                "bProcessing" : true,
                "aoColumns": [
                    null,
                    null,
                    null,
                    null,
                    null,
                    { "asSorting": [  ] }
                    ]
                } );
            } );
    </script>
    <table class="table table-responsive table-striped table-bordered" id="sortable">
        <thead>
            <tr>
                <th>Title</th>
                <th>Status</th>
                <th>Recipients</th>
                <th>Date</th>
                <th>Initiated By</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($all_comms as $comm) { ?>
            <?php
                // Same "Sent" condition as the Status column's own final else branch below -
                // computed once here so the Actions column can gate the Edit link on it too.
                $comm_is_sent = ($comm['comm_flagged'] != 1) && ($comm['comm_draft'] != 1) && ($comm['comm_in_process'] != 1) && (empty($pending_queue_by_comm[(int)$comm['id']])) && ($comm['comm_cancelled'] != 1);
            ?>
            <tr>
                <td><?php echo h($comm['comm_title']); ?></td>
                <td>
                    <?php if ($comm['comm_flagged'] == 1) { ?><span class="text-danger"><span class="fa fa-ban"></span> Stopped</span>
                    <?php } elseif ($comm['comm_draft'] == 1) { ?><span class="text-muted"><span class="fa fas fa-pen-to-square"></span> Draft</span>
                    <?php } elseif ($comm['comm_in_process'] == 1) { ?><span class="text-info"><span class="fa fa-spinner fa-spin"></span> Sending</span>
                    <?php } elseif (!empty($pending_queue_by_comm[(int)$comm['id']])) { ?><span class="text-primary"><span class="fa fa-clock"></span> Queued</span>
                        <form method="post" action="<?php echo h($process_url); ?>&amp;filter=cancel_queued" style="display:inline">
                            <input type="hidden" name="user_session_token" value="<?php echo $csrf_token; ?>">
                            <input type="hidden" name="comm_id" value="<?php echo (int)$comm['id']; ?>">
                            <button type="button" class="btn btn-xs btn-danger" style="margin-left:5px;" data-confirm="Cancel sending to the <?php echo (int)$pending_queue_by_comm[(int)$comm['id']]; ?> recipient(s) still waiting in the queue for this communication? They will NOT receive this email.">Cancel Queue</button>
                        </form>
                    <?php } elseif ($comm['comm_cancelled'] == 1) { ?><span class="text-muted"><span class="fa fa-times-circle"></span> Cancelled</span>
                    <?php } else { ?><span class="text-success"><span class="fa fa-check-circle"></span> Sent</span>
                    <?php } ?>
                    <br><small class="text-muted"><?php echo ($comm['comm_purpose'] == 'promotional') ? "Promotional" : "Transactional"; ?></small>
                </td>
                <td><?php echo (int)$comm['comm_in_process_count']; ?> / <?php echo (int)$comm['comm_in_process_last']; ?></td>
                <td><?php echo h(getTimeZoneDateTime($_SESSION['prefsTimeZone'], $comm['comm_date'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time")); ?></td>
                <td>
                    <?php if ((!empty($comm['comm_created_by'])) && (isset($comm_admin_names[(int)$comm['comm_created_by']]))) { ?><?php echo h($comm_admin_names[(int)$comm['comm_created_by']]); ?>
                    <?php } elseif ((!empty($comm['comm_sent_by'])) && (isset($comm_admin_names[(int)$comm['comm_sent_by']]))) { ?><?php echo h($comm_admin_names[(int)$comm['comm_sent_by']]); ?>
                    <?php } else { ?><span class="text-muted">&mdash;</span>
                    <?php } ?>
                </td>
                <td>
                    <?php if ($comm_is_sent) { ?><span class="fa fa-fw fa-lg fa-pencil text-muted" data-toggle="tooltip" data-placement="top" title="This communication has already been sent and can no longer be edited."></span>
                    <?php } else { ?><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=communications&amp;action=edit&amp;id=<?php echo (int)$comm['id']; ?>" data-toggle="tooltip" data-placement="top" title="Edit <?php echo h($comm['comm_title']); ?>"><span class="fa fa-fw fa-lg fa-pencil"></span></a>
                    <?php } ?>
                    <a class="hide-loader" href="<?php echo h($process_url); ?>&amp;filter=duplicate&amp;id=<?php echo (int)$comm['id']; ?>" data-toggle="tooltip" data-placement="top" title="Duplicate <?php echo h($comm['comm_title']); ?>"><span class="fa fa-fw fa-lg fa-copy"></span></a>
                    <a class="hide-loader" href="<?php echo h($process_url); ?>&amp;filter=delete&amp;id=<?php echo (int)$comm['id']; ?>" data-toggle="tooltip" data-placement="top" title="Delete <?php echo h($comm['comm_title']); ?>" data-confirm="Are you sure you want to delete <?php echo h($comm['comm_title']); ?>? This cannot be undone."><span class="fa fa-fw fa-lg fa-trash-o"></span></a>
                </td>
            </tr>
            <?php } ?>
        </tbody>
    </table>
    <?php } else { ?>
    <p>No communications yet.</p>
    <?php } ?>

<?php } ?>
