<?php
/**
 * Module:      default.admin.php
 * Description: This module houses links to all administration functions.
 *
 */

// Redirect if directly accessed without authenticated session
if ((!isset($_SESSION['loginUsername'])) || ((isset($_SESSION['loginUsername'])) && ($_SESSION['userLevel'] > 1))) {
    if (function_exists('redirect_or_exit')) redirect_or_exit("../../403.php");
    else { header("Location: ../../403.php"); exit(); }
}

$server_environ_0 = "<p><strong>Reporting an issue?</strong> Here's your server environment information:</p>";
$server_environ_1 = "<ul>";
$server_environ_3 = "<ul class=\"list-inline\">";
$server_environ_3 .= "<li>Environment Info:</li>";
$server_environ_2 = "<li>PHP Version &ndash; ".$php_version."</li>";

if (!empty($db_version)) {
    if ($db_maria) $server_environ_2 .= "<li>MariaDB Version &ndash; ".$db_version."</li>";
    else $server_environ_2 .= "<li>MySQL Version &ndash; ".$db_version."</li>";
}

$server_environ_2 .= "</ul>";
$server_environ = $server_environ_0.$server_environ_1.$server_environ_2;
$server_environ_sidebar = $server_environ_3.$server_environ_2;

if ($_SESSION['prefsEval'] == 1) {
    include(EVALS.'admin_alert_empty_prefs.eval.php');
    include(EVALS.'import_scores.eval.php');
}

// There's no cron/background-task mechanism anywhere in this codebase, so the mail_queue
// drain (lib/email.lib.php's sendPHPMailerMessage()/includes/process/process_mail_queue.inc.php)
// is piggybacked here, on the admin dashboard every top-level/admin user already loads - a
// cheap no-op once the queue is empty. Also exposed as a repeat-safe endpoint
// (ajax/drain_mail_queue.ajax.php) for admins who do have real server/task-scheduler cron.
// Gated behind the stale-queue check below - a bulk Communications Center batch that's been
// sitting pending for 24h+ holds off the WHOLE drain (transactional rows included) until the
// admin either continues it (comm_drain_proceed, a one-shot bypass for this one request) or
// halts the stale communication, rather than letting it keep silently draining unattended.
$comm_stale_queue = array();
if (table_exists($prefix."mail_queue")) {
    include_once (PROCESS.'process_mail_queue.inc.php');
    if (!function_exists('comm_stale_pending_queue')) require_once (LIB.'communications.lib.php');
    $comm_stale_queue = (empty($_GET['comm_drain_proceed'])) ? comm_stale_pending_queue() : array();
    if (empty($comm_stale_queue)) drain_mail_queue();
}
$comm_process_url = $base_url."includes/process.inc.php?action=communications&dbTable=default";
$comm_csrf_token = isset($_SESSION['user_session_token']) ? htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8') : '';

$show_best = FALSE;
if (($row_limits['prefsShowBestBrewer'] != 0) || ($row_limits['prefsShowBestClub'] != 0)) {
    if ($judging_started) $show_best = TRUE;
    elseif (($_SESSION['prefsEval'] == 1) && (($judging_started) || ($judge_window_open > 0))) $show_best = TRUE;
}

$judge_assign_links = array();
$steward_assign_links = array();

// Judge Inventory
$ji_loc_entry = "";
$ji_loc_judging = "";

// Pullsheet
$ps_loc_entry = "";
$ps_loc_entry_mbos = "";
$ps_loc_judging = "";
$ps_loc_judging_mbos = "";

$cards_loc_rnd = "";

$organizer_assigned = get_participant_count('organizer-assigned');
$bjcp_entry_count = get_bjcp_entry_count();

if ($totalRows_judging > 0) {

    foreach ($rows_judging as $row_judging) {

        // $rows_judging (includes/db/judging_locations.db.php, $go=="default" branch) is
        // unfiltered by judgingLocType - it includes type-2 "non-judging" locations. Every
        // dropdown/link built in this loop (judges, stewards, table cards, pullsheets, judge
        // inventory) is scoped to real judging sessions only, so skip type-2 rows here, the
        // same way admin/judging_tables.admin.php's own loops over $rows_judging already do.
        if (($row_judging['judgingLocType'] ?? 0) >= 2) continue;

        $judge_assign_links[$row_judging['judgingLocName']] = $base_url."includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=judges&amp;location=".$row_judging['id'];
        $steward_assign_links[$row_judging['judgingLocName']] = $base_url."includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=stewards&amp;location=".$row_judging['id'];                                     
        for ($round=1; $round <= $row_judging['judgingRounds']; $round++) {
            
            $location_date = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_judging['judgingDate'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time-no-gmt");
            $location_name = sprintf("%s - %s, Round %s", h($row_judging['judgingLocName']), $location_date, $round);

            $ps_loc_j_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=judging_locations&amp;view=default&amp;location=".$row_judging['id']."&amp;round=".$round;

            $ps_loc_j_mbos_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=judging_locations&amp;view=default&amp;filter=mini_bos&amp;location=".$row_judging['id']."&amp;round=".$round;

            $ps_loc_e_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=judging_locations&amp;view=entry&amp;location=".$row_judging['id']."&amp;round=".$round;

            $ps_loc_e_mbos_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=judging_locations&amp;view=entry&amp;filter=mini_bos&amp;location=".$row_judging['id']."&amp;round=".$round;
            
            $ps_loc_judging .= sprintf("<li class=\"small\"><a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print Pullsheet for Session %s (Judging Numbers)\">%s</a></li>", $ps_loc_j_link, $location_name, $location_name);

            $ps_loc_judging_mbos .= sprintf("<li class=\"small\"><a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print Pullsheet for Session %s (Mini-BOS Judging Numbers)\">%s (Mini-BOS)</a></li>", $ps_loc_j_mbos_link, $location_name, $location_name);

            $ps_loc_entry .= sprintf("<li class=\"small\"><a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print Pullsheet for Session %s (Entry Numbers)\">%s</a></li>", $ps_loc_e_link, $location_name, $location_name);

            $ps_loc_entry_mbos .= sprintf("<li class=\"small\"><a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print Pullsheet for Session %s (Mini-BOS Entry Numbers)\">%s (Mini-BOS)</a></li>", $ps_loc_e_mbos_link, $location_name, $location_name);

            $cards_loc_rnd_link = $base_url."includes/output.inc.php?section=table-cards&amp;go=judging_locations&amp;location=".$row_judging['id']."&amp;round=".$round;

            $cards_loc_rnd .= sprintf("<li class=\"small\"><a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print Table Cards for %s\">%s</a></li>", $cards_loc_rnd_link, $location_name, $location_name);

        }

        $ji_link_entry = $base_url."includes/output.inc.php?section=pullsheets&amp;go=all_entry_info&amp;view=judge_inventory&amp;filter=J&amp;sort=entry&amp;location=".$row_judging['id'];
        $ji_loc_entry .= "<li class=\"small\">";
        $ji_loc_entry .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\">",$ji_link_entry);
        $ji_loc_entry .= h($row_judging['judgingLocName']);
        $ji_loc_entry .= "</a>";
        $ji_loc_entry .= "</li>";

        $ji_loc_judging_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=all_entry_info&amp;view=judge_inventory&amp;filter=J&amp;location=".$row_judging['id'];
        $ji_loc_judging .= "<li class=\"small\">";
        $ji_loc_judging .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\">",$ji_loc_judging_link);
        $ji_loc_judging .= h($row_judging['judgingLocName']);
        $ji_loc_judging .= "</a>";
        $ji_loc_judging .= "</li>";

    }
}

// BOS Pullsheets and Cup Mats for Individual Style Types
if ($totalRows_tables > 0) {
    
    $bos_pull_st_entry = "";
    $bos_pull_st_judging = "";
    $bos_pull_pro_am_st_entry = "";
    $bos_pull_pro_am_st_judging = "";
    $bos_cup_mat_st_entry = "";
    $bos_cup_mat_st_judging = "";
    $bos_cup_mat_pro_am_st_entry = "";
    $bos_cup_mat_pro_am_st_judging = "";

    foreach ($rows_style_type as $row_style_type) {

        if (($row_style_type) && ($row_style_type['styleTypeBOS'] == "Y")) {

            $bos_pull_entry_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=judging_scores_bos&amp;view=entry&amp;id=".$row_style_type['id'];
            $bos_pull_judging_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=judging_scores_bos&amp;id=".$row_style_type['id']; 

            $bos_pull_st_entry .= "<li>";
            $bos_pull_st_entry .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Pullsheet Using Entry Numbers\">%s</a>",$bos_pull_entry_link,h($row_style_type['styleTypeName']),h($row_style_type['styleTypeName']));
            $bos_pull_st_entry .= "</li>";

            $bos_pull_st_judging .= "<li>";
            $bos_pull_st_judging .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Pullsheet Using Judging Numbers\">%s</a>",$bos_pull_judging_link,h($row_style_type['styleTypeName']),h($row_style_type['styleTypeName']));
            $bos_pull_st_judging .= "</li>";


            for ($i=1; $i <= 3; $i++) {

                if ($i == 1) $pro_am_bos_method = "1st Place Only";
                if ($i == 2) $pro_am_bos_method = "1st and 2nd Places";
                if ($i == 3) $pro_am_bos_method = "1st, 2nd, and 3rd Places";

                $bos_pull_pro_am_entry_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=judging_scores_bos&amp;action=pro-am&amp;filter=".$i."&amp;view=entry&amp;id=".$row_style_type['id'];
                $bos_pull_pro_am_judging_link = $base_url."includes/output.inc.php?section=pullsheets&amp;go=judging_scores_bos&amp;action=pro-am&amp;filter=".$i."&amp;id=".$row_style_type['id']; 

                $bos_pull_pro_am_st_entry .= "<li>";
                $bos_pull_pro_am_st_entry .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Pullsheet Using Entry Numbers\">%s - %s</a>",$bos_pull_pro_am_entry_link,h($row_style_type['styleTypeName']),h($row_style_type['styleTypeName']),$pro_am_bos_method);
                $bos_pull_pro_am_st_entry .= "</li>";

                $bos_pull_pro_am_st_judging .= "<li>";
                $bos_pull_pro_am_st_judging .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Pullsheet Using Judging Numbers\">%s - %s</a>",$bos_pull_pro_am_judging_link,h($row_style_type['styleTypeName']),h($row_style_type['styleTypeName']),$pro_am_bos_method);
                $bos_pull_pro_am_st_judging .= "</li>";


                $bos_cup_mat_pro_am_entry_link = $base_url."includes/output.inc.php?section=bos-mat&amp;action=pro-am&amp;sort=".$i."&amp;filter=entry&amp;view=".$row_style_type['id'];
                $bos_cup_mat_pro_am_judging_link = $base_url."includes/output.inc.php?section=bos-mat&amp;action=pro-am&amp;sort=".$i."&amp;view=".$row_style_type['id'];

                $bos_cup_mat_pro_am_st_entry .= "<li>";
                $bos_cup_mat_pro_am_st_entry .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Pullsheet Using Entry Numbers\">%s - %s</a>",$bos_cup_mat_pro_am_entry_link,h($row_style_type['styleTypeName']),h($row_style_type['styleTypeName']),$pro_am_bos_method);
                $bos_cup_mat_pro_am_st_entry .= "</li>";

                $bos_cup_mat_pro_am_st_judging .= "<li>";
                $bos_cup_mat_pro_am_st_judging .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Pullsheet Using Judging Numbers\">%s - %s</a>",$bos_cup_mat_pro_am_judging_link,h($row_style_type['styleTypeName']),h($row_style_type['styleTypeName']),$pro_am_bos_method);
                $bos_cup_mat_pro_am_st_judging .= "</li>";

            
            }

            $bos_mat_entry = $base_url."includes/output.inc.php?section=bos-mat&amp;filter=entry&amp;view=".$row_style_type['id'];
            $bos_mat_judging = $base_url."includes/output.inc.php?section=bos-mat&amp;view=".$row_style_type['id'];

            $bos_cup_mat_st_entry .= "<li>";
            $bos_cup_mat_st_entry .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Cup Mat Using Entry Numbers\">%s</a>",$bos_mat_entry,h($row_style_type['styleTypeName']),h($row_style_type['styleTypeName']));
            $bos_cup_mat_st_entry .= "</li>";

            $bos_cup_mat_st_judging .= "<li>";
            $bos_cup_mat_st_judging .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Cup Mat Using Judging Numbers\">%s</a>",$bos_mat_judging,h($row_style_type['styleTypeName']),h($row_style_type['styleTypeName']));
            $bos_cup_mat_st_judging .= "</li>";

            

        }

    }

    $mini_bos_cup_mat_st_entry = "";
    $mini_bos_cup_mat_st_judging = "";

    foreach ($rows_tables as $row_tables) {

        $mini_bos_mat_entry = $base_url."includes/output.inc.php?section=bos-mat&amp;action=mini-bos&amp;filter=entry&amp;view=".$row_tables['id'];
        $mini_bos_mat_judging = $base_url."includes/output.inc.php?section=bos-mat&amp;action=mini-bos&amp;view=".$row_tables['id'];

        $mini_bos_cup_mat_st_entry .= "<li>";
        $mini_bos_cup_mat_st_entry .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s Mini-BOS Cup Mat Using Entry Numbers\">%s: %s</a>",$mini_bos_mat_entry,h($row_tables['tableName']),h($row_tables['tableNumber']),h($row_tables['tableName']));
        $mini_bos_cup_mat_st_entry .= "</li>";

        $mini_bos_cup_mat_st_judging .= "<li>";
        $mini_bos_cup_mat_st_judging .= sprintf("<a data-fancybox data-type=\"iframe\" class=\"modal-window-link hide-loader\" href=\"%s\" data-toggle=\"tooltip\" data-placement=\"top\" title=\"Print the %s BOS Cup Mat Using Judging Numbers\">%s: %s</a>",$mini_bos_mat_judging,h($row_tables['tableName']),h($row_tables['tableNumber']),h($row_tables['tableName']));
        $mini_bos_cup_mat_st_judging .= "</li>";


    }

}

if ($row_prefs['prefsEmailSMTP'] == 3) echo "<div class=\"alert alert-warning\"><p><i class=\"fa fa-lg fa-exclamation-circle\"></i> <strong>As of version 3.0.0, a valid email address and SMTP credentials are required to send emails via the BCOE&amp;M application.</strong> To keep the email sending functionality employed by this installation previously, expand the Preferences section below and select Email Sending to enable the associated functions by providing the necessary credentials. This message will appear here until the email sending functionality has been enabled or disabled.</p></div>";

?>

<?php if (!empty($comm_stale_queue)) { ?>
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
                                <form method="post" action="<?php echo h($comm_process_url); ?>&amp;filter=halt_stale" style="display:inline">
                                    <input type="hidden" name="user_session_token" value="<?php echo $comm_csrf_token; ?>">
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

<script src="https://cdn.jsdelivr.net/npm/driver.js@latest/dist/driver.js.iife.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/driver.js@latest/dist/driver.css"/>

<style>
    .row {
        padding-bottom: 8px;
    }
</style>

<script src="<?php echo $js_url; ?>admin_ajax.min.js"></script>

<script type="text/javascript">

var admin_function = "<?php echo $go; ?>";
var prefs_planning = "<?php echo $_SESSION['jPrefsTablePlanning']; ?>";
var ajax_url = "<?php echo $ajax_url; ?>";

$(document).ready(function(){

    $("#tables-competition-button").hide();
    $("#table-planning-button").hide();
    
    if (prefs_planning == 0) {

        $("#tables-mode-indicator").removeClass("text-primary");
        $("#tables-mode-indicator").removeClass("text-success");
        $("#tables-mode-indicator").addClass("text-primary");
        $("#tables-mode-indicator").html("*** Tables Competition Mode ***");
        $("#table-planning-button").show();
        $("#tables-planning-mode-help").show();
        $("#tables-competition-mode-help").hide();

        $("#tables-mode-indicator-sidebar").removeClass("text-success");
        $("#tables-mode-indicator-sidebar").removeClass("text-danger");
        $("#tables-mode-indicator-sidebar").addClass("text-danger");
        $("#tables-mode-indicator-sidebar-icon").removeClass("fa fa-sm fa-check-circle");
        $("#tables-mode-indicator-sidebar-icon").removeClass("fa fa-sm fa-times-circle");
        $("#tables-mode-indicator-sidebar-icon").addClass("fa fa-sm fa-times-circle");
        $("#tables-mode-indicator-sidebar-text").html("Disabled");

    }

    if (prefs_planning == 1) {
        $("#tables-mode-indicator").removeClass("text-primary");
        $("#tables-mode-indicator").removeClass("text-success");
        $("#tables-mode-indicator").addClass("text-success");
        $("#tables-mode-indicator").html("*** Tables Planning Mode ***");
        $("#tables-competition-button").show();
        $("#tables-planning-mode-help").hide(); 
        $("#tables-competition-mode-help").show();

        $("#tables-mode-indicator-sidebar").removeClass("text-success");
        $("#tables-mode-indicator-sidebar").removeClass("text-danger");
        $("#tables-mode-indicator-sidebar").addClass("text-success");
        $("#tables-mode-indicator-sidebar-icon").removeClass("fa fa-sm fa-check-circle");
        $("#tables-mode-indicator-sidebar-icon").removeClass("fa fa-sm fa-times-circle");
        $("#tables-mode-indicator-sidebar-icon").addClass("fa fa-sm fa-check-circle");
        $("#tables-mode-indicator-sidebar-text").html("Enabled"); 
    
    }

    $("#table-planning-button").click(function(){ 
        
        enable_planning_mode(ajax_url,admin_function);
        
        $("#table-planning-button").hide();
        $("#tables-competition-button").show();
        $("#tables-mode-indicator").removeClass("text-primary");
        $("#tables-mode-indicator").removeClass("text-success");
        $("#tables-mode-indicator").addClass("text-success");
        $("#tables-mode-indicator").html("*** Tables Planning Mode ***");
        $("#tables-planning-mode-help").hide();
        $("#tables-competition-mode-help").show();

        $("#tables-mode-indicator-sidebar").removeClass("text-success");
        $("#tables-mode-indicator-sidebar").removeClass("text-danger");
        $("#tables-mode-indicator-sidebar").addClass("text-success");
        $("#tables-mode-indicator-sidebar-icon").removeClass("fa fa-sm fa-check-circle");
        $("#tables-mode-indicator-sidebar-icon").removeClass("fa fa-sm fa-times-circle");
        $("#tables-mode-indicator-sidebar-icon").addClass("fa fa-sm fa-check-circle");
        $("#tables-mode-indicator-sidebar-text").html("Enabled"); 

    });

    $("#tables-competition-button").click(function(){
        $('#tables-competition-mode-modal').modal('show');       
    });

    $("#tables-competition-button-yes").click(function(){
        
        enable_competition_mode(ajax_url,admin_function);
        
        $('#tables-competition-mode-modal').modal('hide');
        $("#tables-competition-button").hide();
        $("#table-planning-button").show();
        $("#tables-mode-indicator").removeClass("text-primary");
        $("#tables-mode-indicator").removeClass("text-success");
        $("#tables-mode-indicator").addClass("text-primary");
        $("#tables-mode-indicator").html("*** Tables Competition Mode ***");
        $("#table-planning-button").show();
        $("#tables-planning-mode-help").show();
        $("#tables-competition-mode-help").hide();

        $("#tables-mode-indicator-sidebar").removeClass("text-success");
        $("#tables-mode-indicator-sidebar").removeClass("text-danger");
        $("#tables-mode-indicator-sidebar").addClass("text-danger");
        $("#tables-mode-indicator-sidebar-icon").removeClass("fa fa-sm fa-check-circle");
        $("#tables-mode-indicator-sidebar-icon").removeClass("fa fa-sm fa-times-circle");
        $("#tables-mode-indicator-sidebar-icon").addClass("fa fa-sm fa-times-circle");
        $("#tables-mode-indicator-sidebar-text").html("Disabled");

    });

});

const driver = window.driver.js.driver;
const driverObjDashTour = driver({
    popoverClass: 'driverjs-theme',
    showProgress: false,
    showButtons: ['next', 'previous', 'close'],
    nextBtnText: 'Next —›',
    prevBtnText: '‹— Previous',
    doneBtnText: 'Close ✕',
    steps: [

        {   
            popover: { 
                title: 'Admin Dashboard Tour', 
                description: 'The Admin Dashboard is organized into buckets of tasks and functions that are associated with the particular stages of a competition &ndash; pre-competition functions, pre-sort tasks, post-sort events, competition day functions, reporting, exporting, and data management.' , 
                side: "right", 
                align: 'start' 
            }
        },

        <?php if ($_SESSION['userLevel'] == 0) { ?>
        
        {   
            element: '#dashboard-competition-preparation', 
            popover: { 
                title: 'Competition Preparation', 
                description: 'Your competition\'s vital information is managed and maintained here. Manage all dates, contacts, custom categories, drop-off locations, judging and non-judging sessions, sponsors, and accepted styles and style types.' , 
                side: "right", 
                align: 'start' 
            }
        },

        <?php } ?>
        
        {   
            element: '#dashboard-entries-participants', 
            popover: { 
                title: 'Entries and Participants',
                <?php if ($_SESSION['userLevel'] == 0) { ?> 
                description: 'Everything to manage your competition entries and associated participants. Add, edit, or delete user accounts, register, designate, and assign judges, stewards, and staff.', 
                <?php } else { ?>
                description: 'Everything to manage your competition entries and associated participants. Register, designate, and assign judges, stewards, and staff.', 
                <?php } ?>
                side: "right", 
                align: 'start' 
            }
        },

        {   
            element: '#dashboard-entry-sorting', 
            popover: { 
                title: 'Entry Sorting', 
                <?php if ($_SESSION['userLevel'] == 0) { ?> 
                description: 'Everything you need to help you with sorting received entries from participants. Regenerate judging numbers and check-in entries. Print sorting sheets, box labels, and bottle labels in various sizes.',
                <?php } else { ?>
                description: 'Everything you need to help you with sorting received entries from participants. Check-in entries and print sorting sheets.', 
                <?php } ?>
                side: "right", 
                align: 'start' 
            }
        },

        {   
            element: '#dashboard-organizing', 
            popover: { 
                title: 'Organizing', 
                description: 'Post-sort vital functions like assigning personnel as judges, stewards, and/or staff, defining table/medal group configurations, assigning judges and stewards to tables/medal groups, and designating best of show judges.', 
                side: "right", 
                align: 'start' 
            }
        },

        {   
            element: '#dashboard-scoring', 
            popover: { 
                title: 'Scoring',
                <?php if ($_SESSION['userLevel'] == 0) { ?>
                description: 'Manage all functions related to evaluating and scoring participant entries for all stages of judging. Add, edit, or manage scores from paper-based scoresheet judging or import scores from the Electronic Scoresheet functions. Add, edit, or manage custom categories (useful if your competition features unique “best of show” categories, such as Pro-Am opportunities, Stewards’ Choice, Best Name, etc.).',
                <?php } else { ?>
                description: 'Upload and manage scoresheets.',
                <?php } ?>
                side: "right", 
                align: 'start' 
            }
        },

        {   
            element: '#dashboard-reports', 
            popover: { 
                title: 'Reports', 
                description: 'A wide range of reports is available for all stages of your competition – before, during, and after your designated judging sessions. Print or download pullsheets, judge/steward/staff assignments, table cards, cup mats, and results (among many others).', 
                side: "right", 
                align: 'start' 
            }
        },

        {   
            element: '#dashboard-data-exports', 
            popover: { 
                title: 'Data Exports', 
                description: 'Export participant and entry data collected by your installation to CSV files, including contact info of participants in addition to entry data in various configurations.', 
                side: "right", 
                align: 'start' 
            }
        },

        <?php if ($_SESSION['userLevel'] == 0) { ?>

        {   
            element: '#dashboard-data-management', 
            popover: { 
                title: 'Data Management', 
                description: 'Actions to help maintain the data collected by your installation including various archive and purge functions.', 
                side: "right", 
                align: 'start' 
            }
        },

        {   
            element: '#dashboard-preferences', 
            popover: { 
                title: 'Preferences<?php if (($_SESSION['prefsUseMods'] == "Y") && (!HOSTED)) { ?>/Customization<?php } ?>', 
                description: 'Define site-wide preferences for entries, email sending, currency and payment, best brewer, and judging/competition organization.<?php if (($_SESSION['prefsUseMods'] == "Y") && (!HOSTED)) { ?> Add, edit, and delete any custom modules.<?php } ?>', 
                side: "right", 
                align: 'start' 
            }
        },

        <?php } ?>

        {   
            element: '#dashboard-help', 
            popover: { 
                title: 'Help', 
                description: 'Get help with navigating the Administration functions at every stage of your competition. There are links to various guides housed on brewingcompetitions.com, strategies on how to customize your installation, and various “how do I do that” information.', 
                side: "right", 
                align: 'start' 
            }
        }
    ]
});

</script>

<p class="lead">Hello, <?php echo $_SESSION['brewerFirstName']; ?>. <span class="small">Select the headings or icons below to view the options available to you in each category.<?php if ($_SESSION['userLevel'] == 1) echo " Your user level features limited access to Administration functions."; ?> Help is available for each overall section by selecting the question mark icon.</span></p>
<div class="row bcoem-admin-element">
    <?php if ($hosted_setup) { ?>
    <div class="col col-lg-3 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <a class="btn btn-info btn-sm btn-block hide-loader" href="http://brewingcompetitions.com/customize-comp-info" target="_blank" data-toggle="popover" data-trigger="hover" data-placement="auto top" data-container="body" data-title="Reset Competition Information" data-content="Detailed instructions on how to customize your hosted BCOE&amp;M installation including defining registration dates, judging sessions, drop-off window and locations, shipping window and locations, sponsors, styles accepted, etc.">Customize Competition Info <span class="fa fa-lg fa-info-circle"></span></a>
    </div>
    <?php } elseif ($_SESSION['userLevel'] == 0) { ?>
    <div class="col col-lg-3 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <a class="btn btn-info btn-sm btn-block hide-loader" href="http://brewingcompetitions.com/reset-comp" target="_blank" data-toggle="popover" data-trigger="hover" data-placement="auto top" data-container="body" data-title="Reset Competition Information" data-content="Detailed instructions on how to reset the site information in preparation for an upcoming competition iteration.">Reset Competition Info <span class="fa fa-lg fa-info-circle"></span></a>
    </div>
    <?php } ?>
    <?php if (($judging_started) && ($_SESSION['userLevel'] == 0) && ((isset($_SESSION['prefsWinnerDelay'])) && (time() < $_SESSION['prefsWinnerDelay']))) { ?>
    <div class="col col-lg-3 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <a class="btn btn-info btn-sm btn-block hide-loader" href="<?php echo $base_url; ?>includes/process.inc.php?action=publish" data-toggle="popover" data-trigger="hover" data-placement="auto top" data-container="body" data-title="Publish Results" data-content="Immediately publish all results in the database to the home page." data-confirm="Are you sure you wish to publish the results now?">Publish Results Now <span class="fa fa-lg fa-bullhorn"></span></a>
    </div>
    <?php } elseif (($judging_past == 0) && ($_SESSION['userLevel'] == 0) && ((isset($_SESSION['prefsWinnerDelay'])) && (time() >= $_SESSION['prefsWinnerDelay']))) { ?>
        <div class="col col-lg-3 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <a class="btn btn-info btn-sm btn-block hide-loader" href="#" data-toggle="modal" data-target="#post-comp">Post-Competition Tasks <span class="fa fa-lg fa-clipboard-list"></span></a>
    </div>
    <div class="modal fade" id="post-comp" tabindex="-1" role="dialog" aria-labelledby="post-compLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h3 class="modal-title">Post-Competition Tasks</h3>
                    <p>Below is a list of common tasks that organizers typically complete after publishing competition results.</p>
                </div>
                <div class="modal-body">                  
                    <p><strong>If this competition is BJCP sanctioned</strong>, send or complete the BJCP Organizer's Report within 21 days of the conclusion of judging. You have two options when submitting your competition support to the BJCP:</p>
                        <ul>
                            <li><strong>Manual Data Entry</strong> &ndash; go to the BJCP's <a href="https://app.bjcp.org/competitions/report" target="_blank">Reporting Portal</a> to submit your competition report via their website's form.</li>
                            <li><strong>XML Document Upload</strong> &ndash; download the BJCP XML Points Report and upload the file to the <a href="https://app.bjcp.org/competitions/report" target="_blank">BJCP Reporting Portal</a>. You can generate the report by expanding the Reports header on the Administration Dashboard and selecting the BJCP Points &gt; XML link.</li>
                        </ul>
                    <p><strong>If this competition has entrants that are members of the Master Homebrewer Program</strong>, download the <a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=circuit&amp;filter=mhp">MHP Member Results report</a> and send to the MHP Secretary at <a href="mailto:mhpsecretary@gmail.com">mhpsecretary@gmail.com</a>. You can find this report under the Data Exports header on the Administration Dashboard.</p>
                    <p><strong>If this competition is part of a regional circuit</strong>, download the <a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=circuit">Winners: Circuit Data</a> report. You can find this report under the Data Exports header on the Administration Dashboard.</p>
                    <p><strong>If this competition is mailing physical scoresheets or awards to entrants</strong>, generate the appropriate Award/Medal Labels, Address Labels, and Participant Summaries by expanding the Reports header on the Administration Dashboard in the After Judging section.</p> 
                    <p><strong>Send thank you emails to judges, stewards, and staff.</strong> You can export email addresses by expanding the Data Exports header and selecting the appropriate exports in the Email Addresses and Associated Contact Data (CSV) list.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <?php }
    if (($judging_started) && ($_SESSION['userLevel'] == 0)) { 
        if ($_SESSION['prefsWinnerMethod'] == "0") { 
    ?>
    <div class="col col-lg-3 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <a class="btn btn-info btn-sm btn-block" href="#" data-toggle="modal" data-target="#presentationLaunch"><?php echo $label_launch_pres; ?> <span class="fa fa-lg fa-award"></span></a>
    </div>
    <div class="modal fade" id="presentationLaunch" tabindex="-1" role="dialog" aria-labelledby="presentationLaunchLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h3 class="modal-title"><?php echo $label_launch_pres; ?></h3>
                </div>
                <div class="modal-body">
                    <p>PowerPoint-style presentation of placing entries and Best of Show winner(s). Intended to be projected or screen-shared during your awards ceremony.</p>
                    <p><strong>Only Admin-level users can access the presentation before results are published.</strong></p>
                    <p>Choose a presentation display method and associated theme below.</p>
                    
                    <table class="table table-striped table-bordered">
                        <thead>
                            <tr>
                                <td width="60%"><strong>Method</strong></td>
                                <td><strong>Available Themes</strong></td>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>By Table Number</td>
                                <td>
                                    <a style="margin:0 10px 0 0; padding:0;" href="<?php echo $base_url; ?>awards.php" target="_blank">Light</a>
                                    <a style="margin:0 10px 0 0; padding:0;" href="<?php echo $base_url; ?>awards.php?view=black" target="_blank">Dark</a>
                                    <a style="margin:0; padding:0;" href="<?php echo $base_url; ?>awards.php?view=blue" target="_blank">Blue-Green</a>
                                </td>  
                            </tr>
                            <tr>
                                <td>By Table Number &ndash; Table/Medal Group Name Only</td>
                                <td>
                                    <a style="margin:0 10px 0 0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-name-only&amp;" target="_blank">Light</a>
                                    <a style="margin:0 10px 0 0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-name-only&amp;view=black" target="_blank">Dark</a>
                                    <a style="margin:0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-name-only&amp;view=blue" target="_blank">Blue-Green</a>
                                </td>  
                            </tr>
                            <tr>
                                <td>By Table/Medal Group Entry Count &ndash; Ascending</td>
                                <td>
                                    <a style="margin:0 10px 0 0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-entry-count-asc" target="_blank">Light</a>
                                    <a style="margin:0 10px 0 0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-entry-count-asc&amp;view=black" target="_blank">Dark</a>
                                    <a style="margin:0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-entry-count-asc&amp;view=blue" target="_blank">Blue-Green</a>
                                </td>  
                            </tr>
                            <tr>
                                <td>By Table/Medal Group Entry Count &ndash; Descending</td>
                                <td>
                                    <a style="margin:0 10px 0 0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-entry-count-desc" target="_blank">Light</a>
                                    <a style="margin:0 10px 0 0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-entry-count-desc&amp;view=black" target="_blank">Dark</a>
                                    <a style="margin:0; padding:0;" href="<?php echo $base_url; ?>awards.php?go=table-entry-count-desc&amp;view=blue" target="_blank">Blue-Green</a>
                                </td>  
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <?php } else { ?>
    <div class="col col-lg-3 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <a class="btn btn-info btn-sm btn-block" href="<?php echo $base_url; ?>awards.php" target="_blank" data-toggle="popover" data-trigger="hover" data-placement="auto top" data-container="body" data-title="Awards Presentation" data-html="true" data-content="<p>PowerPoint-style presentation of placing entries and Best of Show winner(s). Intended to be projected or screen-shared during your awards ceremony.</p><p><strong>Only Admin-level users can access the presentation before results are published.</strong></p>"><?php echo $label_launch_pres; ?> <i class="fa fa-lg fa-award"></i></span></a>
    </div>
    <?php } ?>
    <?php } if ($show_best) { ?>
    <div class="col col-lg-3 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <button type="button" class="btn btn-info btn-sm btn-block" data-toggle="modal" data-target="#previewBest">Best Brewer<?php if ($_SESSION['prefsProEdition'] == 0) echo "/Best Club"; ?> Results <span class="fa fa-lg fa-trophy"></span></button>
    </div>
    <div class="modal fade" id="previewBest" tabindex="-1" role="dialog" aria-labelledby="previewBestLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-body">
                    <?php include (SECTIONS.'bestbrewer.sec.php'); ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <?php } ?>
</div>

<?php 
$summary_button_errors = "";
$summary_button_icon = "";

if ($recently_updated) { 
    
    $summary_button_style = "btn btn-dark btn-block";
    $summary_button_icon = "fa fa-code";
    if (strpos($row_system['update_summary'], 'Warning: Errors') !== false)  {
        $summary_button_style = "btn btn-danger btn-block";
        $summary_button_icon = "fa fa-exclamation-circle";
        $summary_button_errors = " (Errors Present)";
    }
?>
<!--
<div class="row bcoem-admin-element">

    <div class="col col-lg-6 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <button id="dashboard-tour-button" onclick="driverObjDashTour.drive()" class="btn btn-dark btn-block">Take a Tour of the Admin Dashboard <i class="fa fa-directions"></i></button>
    </div>

    <?php if ((isset($_SESSION['update_summary'])) && (!empty($_SESSION['update_summary']))) { ?>
    <div class="col col-lg-6 col-md-12 col-sm-12 col-xs-12" style="padding-bottom: 5px;">
        <button type="button" class="<?php echo $summary_button_style; ?>" data-toggle="modal" data-target="#updateSummary"><?php echo $current_version_display; ?> Update Summary<?php echo $summary_button_errors; ?> <i class="<?php echo $summary_button_icon; ?>"></i></button>
    </div>
    <?php } ?>
</div>
-->
<?php } ?>

<div class="bcoem-admin-dashboard-accordion">
    <div class="row">
        <div class="col col-lg-6 col-md-12 col-sm-12 col-xs-12">
            <div class="panel-group" id="accordion">
                <?php if ($_SESSION['userLevel'] == "0") { ?>  
                <!-- Preparing Panel -->
                <div id="dashboard-competition-preparation" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion" href="#collapsePrep">Competition Preparation <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-comp-prep"><span class="fa fa-sm fa-question-circle text-primary"></span></a><span class="fa fa-wrench pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapsePrep" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row">
                                <div id="edit-all-comp-dates" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>All Competition Dates</strong>
                                </div>
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=dates" data-toggle="tooltip" data-placement="top" title="Edit all competition-related dates in one location.">Edit</a></li>
                                    </ul>
                                </div>
                                <!--
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 hidden-xs"><button id="comp-org-tour-button" class="btn btn-sm btn-dark btn-block"><i class="fa fa-lg fa-directions"></i> Tour This Section</button></div>
                                -->
                            </div>
                            <div class="row">
                                <div id="edit-comp-info" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Competition Info</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=contest_info&amp;action=edit">Edit</a></li>
                                        <li id="upload-comp-logo"><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=upload&amp;action=html" data-toggle="tooltip" data-placement="top" title="Upload your logo before editing your Competition Information">Upload Logo</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                               <div id="manage-contacts" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Contacts</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=contacts">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=contacts&amp;action=add">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                               <div id="manage-custom-cats" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Custom Categories</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=special_best">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=special_best&amp;action=add">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                               <div id="manage-drop-offs" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Drop-Off Locations</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=dropoff">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=dropoff&amp;action=add">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                               <div id="manage-judging-sessions" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Judging Sessions</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging&amp;action=add">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                               <div id="manage-non-judging-sessions" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Non-Judging Sessions</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=non-judging">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=non-judging&amp;action=add">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php if ($_SESSION['userLevel'] == "0") { ?>
                            <div class="row">
                               <div id="manage-sponsors" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Sponsors</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=sponsors">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=sponsors&amp;action=add">Add</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=upload" data-toggle="tooltip" data-placement="top" title="Upload sponsor logo images BEFORE adding sponsor information">Upload Logos</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                               <div id="manage-styles-accepted" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Styles Accepted</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=styles">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=styles&amp;action=add">Add</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=styles_import">Import or Export a Style Set</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                               <div id="manage-style-types" class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Style Types</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=style_types">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=style_types&amp;action=add">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } // end if ($_SESSION['userLevel'] == "0") ?>
                        </div>
                    </div>
                </div><!-- ./ Preparing Panel -->
                <?php } ?>
                <!-- Entries and Participants Panel -->
                <div id="dashboard-entries-participants" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion" href="#collapseEntry">Entries<?php if (($_SESSION['prefsPaypalIPN'] == 1) || (($_SESSION['prefsStripe'] ?? "N") == "Y") || (($_SESSION['prefsNano'] ?? "N") == "Y")) echo ", Payments,";?> and Participants <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-entries-participants"><span class="fa fa-sm fa-question-circle text-primary"></span></a><span class="fa fa-beer pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapseEntry" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Entries</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=entries">Manage</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php if (($_SESSION['prefsPaypalIPN'] == 1) || (($_SESSION['prefsStripe'] ?? "N") == "Y") || (($_SESSION['prefsNano'] ?? "N") == "Y")) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Payments</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=payments">Manage</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <?php if (session_pref_enabled('prefsVouchers', 1)) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Vouchers</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=vouchers">Manage</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <?php if ((session_pref_enabled('prefsCommunications', 1)) && ($mail_use_own_smtp)) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Communications</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=communications">Manage</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Participants</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=participants">Manage</a></li>
                                    </ul>
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging&amp;action=assign&amp;filter=judges">Assign/Unassign Judges</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging&amp;action=assign&amp;filter=stewards">Assign/Unassign Stewards</a></li>
                                        <?php if ($_SESSION['userLevel'] == "0") { ?>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging&amp;action=assign&amp;filter=staff">Assign/Unassign Staff</a></li>
                                        <?php } ?>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Register</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=entrant&amp;action=register">A Participant</a></li>
                                    </ul>
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judge&amp;action=register&amp;view=quick" data-toggle="tooltip" title="Add a judge or steward inputting only necessary registration data">A Judge (Quick)</a><li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judge&amp;action=register" data-toggle="tooltip" title="Add a judge or steward inputting all registration data">A Judge (Standard)</a><li>
                                    </ul>
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=steward&amp;action=register&amp;view=quick" data-toggle="tooltip" title="Add a steward inputting only necessary registration data">A Steward (Quick)</a><li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=steward&amp;action=register" data-toggle="tooltip" title="Add a steward inputting all registration data">A Steward (Standard)</a><li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div><!-- ./ Entry and Data Gathering Panel -->
                <!-- Sorting Panel -->
                <div id="dashboard-entry-sorting" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion" href="#collapseSorting">Entry Sorting <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-sorting"><span class="fa fa-sm fa-question-circle text-primary"></span></a><span class="fa fa-exchange pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapseSorting" class="panel-collapse collapse">
                        <div class="panel-body">
                        <?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Regenerate</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li>
                                            <a class="hide-loader"  href="#" data-toggle="modal" data-target="#jn-random-modal">Judging Numbers (Random)</a>
                                            <div>
                                                <span style="margin-bottom: 10px;" class="hidden" id="jn-random-status"></span>
                                                <span style="margin-bottom: 10px;" class="hidden" id="jn-random-status-msg"></span>
                                            </div>
                                        </li>
                                        <li>
                                            <a class="hide-loader"  href="#" data-toggle="modal" data-target="#jn-style-modal">Judging Numbers (With Style Number Prefix)</a>
                                            <div>
                                                <span style="margin-bottom: 10px;" class="hidden" id="jn-style-status"></span>
                                                <span style="margin-bottom: 10px;" class="hidden" id="jn-style-status-msg"></span>
                                            </div>
                                        </li>
                                        <li>
                                            <a class="hide-loader"  href="#" data-toggle="modal" data-target="#jn-entry-modal">Judging Numbers (Same as Entry Numbers)</a>
                                            <div>
                                                <span style="margin-bottom: 10px;" class="hidden" id="jn-entry-status"></span>
                                                <span style="margin-bottom: 10px;" class="hidden" id="jn-entry-status-msg"></span>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <?php if (in_array($_SESSION['prefsEntryForm'],$barcode_qrcode_array)) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Using Barcodes/QR Codes?</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a class="hide-loader" href="http://brewingcompetitions.com/barcode-labels" target="_blank">Download Barcode and Round Judging Number Labels <span class="fa fa-sm fa-external-link"></span></a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } // end if (in_array($_SESSION['prefsEntryForm'],$barcode_qrcode_array)) ?>
                        <?php } // end if ($_SESSION['userAdminObfuscate'] == 0) ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Entry Check-In</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=entries">Manually</a></li>
                                    <?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
                                        <?php if (in_array($_SESSION['prefsEntryForm'],$barcode_qrcode_array)) { ?>
                                        <li><a class="hide-loader" href="<?php echo $base_url; ?>qr.php" target="_blank">Via Mobile Devices <span class="fa fa-sm fa-external-link"></span></a></li>
                                        <?php } ?>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=checkin">Via Barcode Scanner (Entry/Judging Numbers Only)</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=checkin&amp;filter=box-paid">Via Barcode Scanner (Entry/Judging Numbers, Box, and Paid)</a></li>
                                    <?php } ?>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Sorting Sheets</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=table-cards&amp;go=judging_tables&amp;psort=sorting-placards&amp;view=master-list">Sorting Placards</a></li>
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=sorting&amp;go=default&amp;filter=default&amp;view=entry">Entry Numbers</a></li>
                                        <?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=sorting&amp;go=default&amp;filter=default">Judging Numbers</a></li>
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=sorting&amp;go=cheat&amp;filter=default">Cheat Sheets</a></li>
                                        <?php } ?>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Sorting Into Tables</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=table-cards&amp;go=judging_tables&amp;psort=sorting-tables&amp;view=master-list">Tables and Associated Styles Master List</a></li>
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=table-cards&amp;go=judging_tables&amp;psort=sorting-tables">Tables and Associated Styles Placards</a></li>
                                    </ul>
                                </div>
                            </div>
                        <?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
                            <div class="row" style="padding: 25px 0px 15px 0px;">
                                <div class="col col-lg-12 col-md-12 col-sm-12 col-xs-12">
                                    <strong>Print Bottle Labels (PDF)</strong>
                                </div>
                            </div>
                            <div id="bottleLabelsSection">
                            <div class="row" style="padding-bottom:10px;">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Sort Order</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <select class="selectpicker" title="Category/Style Order" id="bottle-labels-sort" data-with="fit" data-size="10">
                                        <option value="default" selected>Category/Style Order</option>
                                        <option value="entry">Entry Number Order</option>
                                    </select>
                                    <div style="margin-top: 10px"><i class="fa fa-fw fa-sm fa-star text-primary"></i> <span class="text-muted">Sort order only applies to the starred Entry Number labels below - Judging Number and Style/Sub-Style Only labels keep their style order.</span></div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <a class="hide-loader" href="https://www.avery.com/products/labels/5167" target="_blank" data-toggle="tooltip" data-placement="right" title="Avery 5167"><strong>Letter <span class="fa fa-sm fa-external-link"></span></strong></a>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a target="_blank" data-toggle="tooltip" title="Quicksort labels with 6 labels per entry (1-5 plus BOS)" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;view=quicksort&amp;psort=5167">Quicksort - 6 Labels per Entry</a> <a class="hide-loader" href="#" data-toggle="modal" data-target="#quicksortModal"><i class="fa fa-question-circle"></i></a></li>
                                        <li><a target="_blank" data-toggle="tooltip" title="Quicksort labels with 3 labels per entry (1 and 2 plus BOS)" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;view=quicksort&amp;psort=5167&amp;tb=short">Quicksort - 3 Labels per Entry</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <a class="hide-loader" href="https://www.avery.com/products/labels/5160" target="_blank" data-toggle="tooltip" data-placement="right" title="Avery 5160"><strong>Letter <span class="fa fa-sm fa-external-link"></span></strong></a>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a target="_blank" data-toggle="tooltip" title="6 entry numbers per label" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry&amp;filter=default&amp;psort=5160"><i class="fa fa-fw fa-sm fa-star text-primary"></i> Entry Numbers</a></li>
                                        <li><a target="_blank" data-toggle="tooltip" title="6 judging numbers per label" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;psort=5160">Judging Numbers</a></li>
                                    </ul>
                                    <ul class="list-unstyled">
                                        <li><i class="fa fa-fw fa-sm fa-star text-primary"></i> With Required Info - All Styles (Entry Numbers)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu1">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry&amp;filter=default&amp;view=all&amp;psort=5160&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li><i class="fa fa-fw fa-sm fa-star text-primary"></i> With Required Info - Only Styles Where Required (Entry Numbers)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu2">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry&amp;filter=default&amp;view=special&amp;psort=5160&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                    </ul>
                                    <ul class="list-unstyled">
                                        <li>With Required Info - All Styles (Judging Numbers)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu3" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu3">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;view=all&amp;&amp;psort=5160&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>With Required Info - Only Styles Where Required (Judging Numbers)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu4" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu4">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;view=special&amp;&amp;psort=5160&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                             </div>
                             <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <a class="hide-loader" href="https://www.avery.fi/product/multipurpose-labels-ultragrip-3422" target="_blank" data-toggle="tooltip" data-placement="right" title="Avery 3422"><strong>A4 <span class="fa fa-sm fa-external-link"></span></strong></a>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a target="_blank" data-toggle="tooltip" title="6 entry numbers per label" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry&amp;filter=default&amp;psort=3422"><i class="fa fa-fw fa-sm fa-star text-primary"></i> Entry Numbers</a></li>
                                        <li><a target="_blank" data-toggle="tooltip" title="6 judging numbers per label" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;psort=3422">Judging Numbers</a></li>
                                    </ul>
                                    <ul class="list-unstyled">
                                        <li><i class="fa fa-fw fa-sm fa-star text-primary"></i> With Required Info - All Styles (Entry Numbers)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu1">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry&amp;filter=default&amp;view=all&amp;psort=3422&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li><i class="fa fa-fw fa-sm fa-star text-primary"></i> With Required Info - Only Styles Where Required (Entry Numbers)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu2">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry&amp;filter=default&amp;view=special&amp;psort=3422&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                    </ul>
                                    <ul class="list-unstyled">
                                        <li>With Required Info - All Styles (Judging Numbers)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu3" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu3">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;view=all&amp;&amp;psort=3422&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>With Required Info - Only Styles Where Required (Judging Numbers)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu4" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu4">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;view=special&amp;&amp;psort=3422&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                             </div>
                             <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <a class="hide-loader" href="http://www.onlinelabels.com/Products/OL32.htm" target="_blank" data-toggle="tooltip" data-placement="auto" title="Online Lables OL32"><strong>0.50 in/13 mm Round <span class="fa fa-sm fa-external-link"></span></strong></a>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><i class="fa fa-fw fa-sm fa-star text-primary"></i> Entry Numbers
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu5" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu5">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry-round&amp;filter=default&amp;sort=<?php echo $i; ?>&amp;psort=OL32"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>Judging Numbers
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu6" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu6">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging-round&amp;filter=default&amp;sort=<?php echo $i; ?>&amp;psort=OL32"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>Style/Sub-Style Only
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu7" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu7">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-category-round&amp;filter=default&amp;sort=<?php echo $i; ?>&amp;psort=OL32"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li><i class="fa fa-fw fa-sm fa-star text-primary"></i> Entries Added By Admins
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu8" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu8">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry-round&amp;filter=recent&amp;sort=<?php echo $i; ?>&amp;psort=OL32"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <a class="hide-loader" href="http://www.onlinelabels.com/Products/OL5275WR.htm" target="_blank" data-toggle="tooltip" data-placement="auto" title="Online Lables OL5275WR"><strong>0.75 in/19 mm Round <span class="fa fa-sm fa-external-link"></span></strong></a>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><i class="fa fa-fw fa-sm fa-star text-primary"></i> Entry Numbers
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu9" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu9">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry-round&amp;filter=default&amp;sort=<?php echo $i; ?>&amp;psort=OL5275WR"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>Judging Numbers
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu10" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu10">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging-round&amp;filter=default&amp;sort=<?php echo $i; ?>&amp;psort=OL5275WR"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>Style/Sub-Style Only
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu11" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu11">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-category-round&amp;filter=default&amp;sort=<?php echo $i; ?>&amp;psort=OL5275WR"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>Entries Added By Admins
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="sortingMenu12" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="sortingMenu12">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging-round&amp;filter=recent&amp;sort=<?php echo $i; ?>&amp;psort=OL5275WR"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            </div><!-- #bottleLabelsSection -->
                            <div class="row" style="padding: 25px 0px 15px 0px;">
                                <div class="col col-lg-12 col-md-12 col-sm-12 col-xs-12">
                                    <strong>Print Box Labels (PDF)</strong>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-4 small">
                                    <strong><a class="hide-loader" href="https://www.avery.com/products/labels/5160" target="_blank" data-toggle="tooltip" data-placement="right" title="Avery 5160">Letter <span class="fa fa-sm fa-external-link"></span></a></strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-8 small">
                                    <ul class="list-unstyled">
                                        <li>Box Labels (by Table)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="boxLabelMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Table <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="boxLabelMenu1">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_tables&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>Virtual Judging Box Labels (by Judge Name)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="boxLabelMenu2" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Judge <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="boxLabelMenu2">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_tables&amp;filter=judges&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-4 small">
                                    <strong><a class="hide-loader" href="https://www.avery.fi/product/multipurpose-labels-ultragrip-3422" target="_blank" data-toggle="tooltip" data-placement="right" title="Avery 3422">A4 <span class="fa fa-sm fa-external-link"></span></a></strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-8 small">
                                    <ul class="list-unstyled">
                                        <li>Box Labels (by Table)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="boxLabelMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Table <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="boxLabelMenu1">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_tables&amp;psort=3422&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>Virtual Judging Box Labels (by Judge Name)
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="boxLabelMenu2" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Judge <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="boxLabelMenu2">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_tables&amp;filter=judges&amp;psort=3422&amp;&amp;sort=<?php echo $i; ?>"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        <?php } // end if ($_SESSION['userAdminObfuscate'] == 0) ?>
                        </div>
                    </div>
                </div>
                <!-- ./ Sorting Panel -->
                <!-- Organizing Panel -->
                <div id="dashboard-organizing" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion" href="#collapseOrg">Organizing <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-organizing"><span class="fa fa-sm fa-question-circle text-primary"></span></a><span class="fa fa-tasks pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapseOrg" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Assign/Unassign</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;action=assign&amp;go=judging&amp;filter=judges">Judges</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;action=assign&amp;go=judging&amp;filter=stewards">Stewards</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;action=assign&amp;go=judging&amp;filter=staff">Staff</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Tables</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_tables">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_tables&amp;action=add">Add</a></li>
                                        <?php if ($totalRows_tables > 1) { ?>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_tables&amp;action=assign">Assign Judges/Stewards</a></li>
                                        <?php } ?>
                                    </ul>
                                    <ul class="list-inline">
                                        <li><strong><span id="tables-mode-indicator" class=""></span></strong></li>
                                        <li><button id="tables-competition-button" class="btn btn-xs btn-success">Switch to Tables <strong>Competition</strong> Mode</button>
                                            <a id="tables-competition-mode-help" href="#" data-toggle="popover" title="Tables Competition Mode" data-content="<p>When the Tables Competition Mode function is enabled by an admin, it indicates to the system that the planning stage is over and <strong>all applicable entries have been marked as <u>received</u></strong>.</p><p>Table configurations and assignments can still be changed as necessary while in Competition Mode. Pullsheets will be available.</p>" data-trigger="hover click" data-placement="right" data-html="true" data-container="body"><i style="margin-left: 5px" class="fa fa-lg fa-question-circle"></i></a></li>
                                        <li><button id="table-planning-button" class="btn btn-xs btn-primary">Switch to Tables <strong>Planning</strong> Mode</button>
                                            <a id="tables-planning-mode-help" class="padding-left: 5px;" href="#" data-toggle="popover" title="Tables Planning Mode" data-content="<p>When the Tables Planning Mode function is enabled, Admins can define tables, flights, rounds, judge/steward assignments, and, as of version 3.0.0, associated entry limits <strong>prior</strong> to entries being marked as paid and/or received (i.e., prior to sorting).</p><p>Any table configurations and associated assignments <strong>will not be official</strong> until an Admin returns to Tables Competition Mode after entries have been sorted and marked as received in the system. Pullsheets will <strong>not</strong> be available.</p>" data-trigger="hover click" data-placement="right" data-html="true" data-container="body"><i style="margin-left: 5px" class="fa fa-lg fa-question-circle"></i></a></li> 
                                    </ul>
                                </div>
                            </div>
                            <?php if ($_SESSION['jPrefsQueued'] == "N") { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Flights</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_flights">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_flights">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <?php if ($totalRows_tables > 1) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>BOS Judges</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;action=assign&amp;go=judging&amp;filter=bos">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                        </div>
                    </div>
                </div><!-- ./ Organizing Panel -->
                <!-- Scoring Panel -->
                <div id="dashboard-scoring" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion" href="#collapseScoring">Scoring <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-scoring"><span class="fa fa-sm fa-question-circle text-primary"></span></a><span class="fa fa-trophy pull-right"></span></a>
                        </h4>
                    </div>

                    <div id="collapseScoring" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row">
                               <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Scoresheets and Docs</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=upload_scoresheets" data-toggle="tooltip" data-placement="top" title="Upload scoresheets for judged entries">Upload Multiple</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=upload_scoresheets&amp;action=html" data-toggle="tooltip" data-placement="top" title="Upload scoresheets for judged entries">Upload Individually</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php if ((session_pref_enabled('prefsEval', 1))  && (session_pref_enabled('userAdminObfuscate', 0))) { ?>
                            <div class="row">
                               <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Entry Evaluations</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=evaluation&amp;filter=default&amp;view=admin" data-toggle="tooltip" data-placement="top" title="Manage, View and edit judges' evaluations of received entries.">Manage</a></li>
                                        <?php if (session_pref_enabled('prefsEvalAdminTools', 1)) { ?>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=evaluation&amp;action=overview" data-toggle="tooltip" data-placement="top" title="Overview snapshot of judging session data.">Judging Progress</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=evaluation&amp;action=judge_view" data-toggle="tooltip" data-placement="top" title="Lists judges with electronic evaluations and loads evaluations for a selected judge.">Judge Evaluations</a></li>
                                        <?php } ?>
                                        <?php if (session_pref_enabled('jPrefsJudgeStats', 'Y')) { ?>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_analytics" data-toggle="tooltip" data-placement="top" title="Per-judge comment length and scoring time averages.">Judge Evaluation Analytics</a></li>
                                        <?php } ?>
                                        <?php if (session_pref_enabled('prefsEvalAdminTools', 1)) { ?>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=evaluation&amp;action=entrant_tracker" data-toggle="tooltip" data-placement="top" title="Search-and-select entrants or categories to monitor BOS placement and judging status with live updates.">Entrant/Category Placement Tracker</a></li>
                                        <?php } ?>
                                    </ul> 
                                </div>
                            </div>
                            <?php } ?>
                            <?php if (($_SESSION['userLevel'] == 0) || ($_SESSION['userAdminObfuscate'] == 0)) { ?>
                            <div class="row">
                               <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Scores</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_scores">Manage</a></li>
                                    <?php if ($_SESSION['prefsEval'] == 1) { ?>
                                        <li><?php echo $import_scores_display; ?></li>
                                    <?php } ?>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="scoresMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Add Scores to... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="scoresMenu1">
                                            <?php echo score_table_choose($dbTable,$judging_tables_db_table,$judging_scores_db_table); ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                               <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>BOS Entries and Places</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_scores_bos">Manage</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <?php if ($_SESSION['userLevel'] == "0") { ?>
                            <div class="row">
                               <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Custom Categories</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=special_best_data">Manage</a></li>
                                    </ul>

                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="scoresMenu2" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Add Entries to... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="scoresMenu2">
                                            <?php echo score_custom_winning_choose($special_best_info_db_table,$special_best_data_db_table); ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <?php } ?>
                        </div>
                    </div>
                </div><!-- ./ Scoring Panel -->
            </div><!-- ./ panel-group -->
        </div><!-- ./left column -->

        <!-- BEGIN Right column accordions -->
        <div class="col col-lg-6 col-md-12 col-sm-12 col-xs-12">
            <div class="panel-group" id="accordion2">
                <!-- Reports Panel -->
                <div id="dashboard-reports" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion2" href="#collapseReports">Reports <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-reports"><span class="fa fa-sm fa-question-circle text-primary"></span></a><span class="fa fa-file pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapseReports" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row" style="padding: 0px 0px 15px 0px;">
                                <div class="col col-lg-12 col-md-12 col-sm-12 col-xs-12">
                                    <strong>Before Judging</strong>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Staff Availability</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=staff&amp;view=name" data-toggle="tooltip" data-placement="top" title="Print staff location availability">By Last Name</a></li>
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=staff" data-toggle="tooltip" data-placement="top" title="Print staff location availability">By Non-Judging Session</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Notes</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=notes&amp;go=org_notes" data-toggle="tooltip" data-placement="top" title="A List of Notes Individual Judges Have Provided to the Organizer">Notes to Organizer / Dietary Restrictions</a></li>
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=notes&amp;go=admin" data-toggle="tooltip" data-placement="top" title="Notes attached to individual entries for Admin and Staff use.">Admin and Staff Notes</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Allergens</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=notes&amp;go=allergens" data-toggle="tooltip" data-placement="top" title="A List of Entries with Allergen Information">Possible Allergens in Entries</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Bottles/Cans</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=notes&amp;go=bottles" data-toggle="tooltip" data-placement="top" title="A list of entries where the specified bottle/can count doesn't match the competition's requirement (<?php echo $_SESSION['jPrefsBottleNum']; ?>).">Specified Bottle/Can Count Not Matching Requirement</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Drop-Off and Shipping</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=dropoff" data-toggle="tooltip" data-placement="top" title="Print Entry Totals for Each Drop-Off Location and Shipping Location">Entry Totals</a></li>
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=dropoff&amp;go=check" data-toggle="tooltip" data-placement="top" title="Print Entries By Drop-Off Location and Shipping Location">List of Entries</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php if (($totalRows_tables > 0) && ($_SESSION['userAdminObfuscate'] == 0)) { ?>
                            <div class="row">
                                <?php if ($_SESSION['jPrefsTablePlanning'] == 0) { ?>
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong><?php echo $label_additional_info; ?></strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=all_entry_info&amp;view=entry&amp;id=default" data-toggle="tooltip" data-placement="top" title="Print Entries with Addtional Info by Table">All By Table - Entry Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                    <button class="btn btn-default dropdown-toggle" type="button" id="additionalInfoMenu0" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="additionalInfoMenu0">
                                            <?php echo table_choose("pullsheets","all_entry_info",$action,$filter,"entry","includes/output.inc.php","thickbox"); ?>
                                        </ul>
                                    </div>
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=all_entry_info&amp;id=default" data-toggle="tooltip" data-placement="top" title="Print Entries with Addtional Info by Table">All By Table - Judging Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="additionalInfoMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="additionalInfoMenu1">
                                            <?php echo table_choose("pullsheets","all_entry_info",$action,$filter,"default","includes/output.inc.php","thickbox"); ?>
                                        </ul>
                                    </div>
                                </div>
                                <?php } ?>
                                <?php if ($_SESSION['jPrefsTablePlanning'] == 0) { ?>
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Pullsheets</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=judging_tables&amp;view=entry&amp;id=default" data-toggle="tooltip" data-placement="top" title="Print All Table Pullsheets with Entry Numbers">All By Table - Entry Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="pullsheetMenu3" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="pullsheetMenu3">
                                            <?php echo table_choose("pullsheets","judging_tables",$action,$filter,"entry","includes/output.inc.php","thickbox"); ?>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="pullsheetMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Session... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="dropdownMenu1">
                                            <?php if (!empty($ps_loc_entry)) echo $ps_loc_entry; ?>
                                        </ul>
                                    </div>
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=judging_tables&amp;id=default" data-toggle="tooltip" data-placement="top" title="Print All Table Pullsheets with Judging Numbers">All By Table - Judging Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="pullsheetMenu4" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="pullsheetnMenu4">
                                            <?php echo table_choose("pullsheets","judging_tables",$action,$filter,$view,"includes/output.inc.php","thickbox"); ?>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="pullsheetMenu2" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Session...<span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="pullsheetMenu2">
                                            <?php if (!empty($ps_loc_judging)) echo $ps_loc_judging; ?>
                                        </ul>
                                    </div>
                                </div>
                                <?php } ?>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Judge Inventories</strong> <a class="hide-loader" href="#" data-toggle="modal" data-target="#judgeInventoryModal"><i class="fa fa-question-circle"></i></a>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                    <button class="btn btn-default dropdown-toggle" type="button" id="judging-inv-ent" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Session...<span class="caret"></span>
                                        </button>
                                    <ul class="dropdown-menu" aria-labelledby="judging-inv-ent">
                                        <?php if (!empty($ji_loc_entry)) echo $ji_loc_entry; ?>
                                    </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                    <button class="btn btn-default dropdown-toggle" type="button" id="judging-inv-jnum" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Session...<span class="caret"></span>
                                        </button>
                                    <ul class="dropdown-menu" aria-labelledby="judging-inv-jnum">
                                        <?php if (!empty($ji_loc_judging)) echo $ji_loc_judging; ?>
                                    </ul>
                                    </div>
                                </div>
                            </div>
                            <?php } // end if (($totalRows_tables > 0) && ($_SESSION['userAdminObfuscate'] == 0)) ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Table Cards</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=table-cards&amp;go=judging_tables&amp;id=default" data-toggle="tooltip" data-placement="top" title="Print Table Cards">All Tables</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="cardsMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">For Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="cardsMenu1">
                                            <?php echo table_choose("table-cards","judging_tables",$action,$filter,$view,"includes/output.inc.php","thickbox"); ?>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="cardsMenu2" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">For Session... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="cardsMenu2">
                                            <?php if (!empty($cards_loc_rnd)) echo $cards_loc_rnd; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>    
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Sign In Sheets</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=judges&amp;view=sign-in" data-toggle="tooltip" data-placement="top" title="Print a Judge Sign-in Sheet">Judges</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=stewards&amp;view=sign-in" data-toggle="tooltip" data-placement="top" title="Print a Steward Sign-in Sheet">Stewards</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php if ($totalRows_tables > 0) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Assignments</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=judges&amp;view=name" data-toggle="tooltip" data-placement="top" title="Print Judge Assignments by Name">All Judges By Last Name</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=judges&amp;view=table" data-toggle="tooltip" data-placement="top" title="Print Judge Assignments by Table">All Judges By Table</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=judges&amp;view=location" data-toggle="tooltip" data-placement="top" title="Print Judge Assignments by Session">All Judges By Session</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=stewards&amp;view=name" data-toggle="tooltip" data-placement="top" title="Print Steward Assignments by Name">All Stewards Last Name</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=stewards&amp;view=table" data-toggle="tooltip" data-placement="top" title="Print Steward Assignments by Table">All Stewards By Table</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=assignments&amp;go=judging_assignments&amp;filter=stewards&amp;view=location" data-toggle="tooltip" data-placement="top" title="Print Steward Assignments by Session">All Stewards By Session</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="judgeAssignMenuLoc" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judges for Session... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="judgeAssignMenuLoc">
                                            <?php foreach($judge_assign_links as $key => $value) { ?>
                                                <li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $value."&amp;view=name"; ?>" data-toggle="tooltip" data-placement="top" title="Print Judge Assignments for <?php echo h($key); ?>"><?php echo h($key); ?> By Name</a></li>
                                            <?php } ?>
                                            <li role="separator" class="divider"></li>
                                            <?php foreach($judge_assign_links as $key => $value) { ?>
                                                <li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $value."&amp;view=table"; ?>" data-toggle="tooltip" data-placement="top" title="Print Judge Assignments for <?php echo h($key); ?>"><?php echo h($key); ?> By Table</a></li>
                                            <?php } ?>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="stewardAssignMenuLoc" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Stewards for Session... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="stewardAssignMenuLoc">
                                            <?php foreach($steward_assign_links as $key => $value) { ?>
                                                <li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $value."&amp;view=name"; ?>" data-toggle="tooltip" data-placement="top" title="Print Steward Assignments for <?php echo h($key); ?>"><?php echo h($key); ?> By Name</a></li>
                                            <?php } ?>
                                            <li role="separator" class="divider"></li>
                                            <?php foreach($steward_assign_links as $key => $value) { ?>
                                                <li class="small"><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $value."&amp;view=table"; ?>" data-toggle="tooltip" data-placement="top" title="Print Steward Assignments for <?php echo h($key); ?>"><?php echo h($key); ?> By Table</a></li>
                                            <?php } ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <?php } ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Judge Scoresheet Labels</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=participants&amp;action=judging_labels&amp;psort=5160" data-toggle="tooltip" data-placement="top" title="Avery 5160">Letter</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=participants&amp;action=judging_labels&amp;psort=3422" data-toggle="tooltip" data-placement="top" title="Avery 3422">A4</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Entry Required Info Scoresheet Labels (Received Entries Only)</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li>Letter - Entry Numbers by Style
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="reqLablesMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="reqLablesMenu1">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry&amp;filter=default&amp;view=special&amp;psort=5160&amp;sort=<?php echo $i; ?>&amp;tb=received"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>Letter - Judging Numbers by Style
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="reqLablesMenu2" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="reqLablesMenu2">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;view=special&amp;&amp;psort=5160&amp;sort=<?php echo $i; ?>&amp;tb=received"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>

                                        <li>A4 - Entry Numbers by Style
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="reqLablesMenu3reqLablesMenu4" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="reqLablesMenu3reqLablesMenu4">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-entry&amp;filter=default&amp;view=special&amp;psort=3422&amp;sort=<?php echo $i; ?>&amp;tb=received"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <li>A4 - Judging Numbers by Style
                                            <div class="dropdown bcoem-admin-dashboard-select">
                                                <button class="btn btn-default dropdown-toggle" type="button" id="reqLablesMenu4" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Number of Labels per Entry <span class="caret"></span>
                                                </button>
                                                <ul class="dropdown-menu" aria-labelledby="reqLablesMenu4">
                                                    <?php for($i=1; $i<=12; $i++) { ?>
                                                    <li class="small"><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=entries&amp;action=bottle-judging&amp;filter=default&amp;view=special&amp;&amp;psort=3422&amp;sort=<?php echo $i; ?>&amp;tb=received"><?php echo $i; ?></a></li>
                                                    <?php } ?>
                                                </ul>
                                            </div>
                                        </li>
                                        <?php $table_choose_info_labels = table_choose($section,$go,$action,$filter,$view,"none","form_select"); ?>
                                        <li><a id="label-table-letter-link" role="button" data-toggle="collapse" href="#label-table-collapse-letter" aria-expanded="false" aria-controls="label-table-collapse-letter">Letter - By Table <i id="label-table-letter-link-icon" class="fa fa-sm fa-chevron-down"></i></a>
                                            <section style="margin: 10px 0 10px 0; padding:0 0 0 15px;" id="label-table-collapse-letter" class="collapse">
                                                <form id="label-table-letter" name="label-table-letter" class="form-horizontal hide-loader-form-submit">
                                                    <div class="form-group">
                                                        <select class="selectpicker" title="For Table..." id="location-letter" name="location" data-with="fit" data-size="10">
                                                            <?php echo $table_choose_info_labels; ?>
                                                        </select>
                                                    </div>
                                                    <div class="form-group">
                                                        <select class="selectpicker" title="Number of Labels per Entry" id="sort-letter" name="sort" data-with="fit" data-size="10">
                                                            <?php for($i=1; $i<=12; $i++) { ?>
                                                            <option value="<?php echo $i; ?>"><?php echo $i; ?></option>
                                                            <?php } ?>
                                                        </select>
                                                    </div>
                                                    <div class="form-group">
                                                        <select class="selectpicker" title="Entry or Judging Numbers" id="action-letter" name="action" data-with="fit" data-size="10">
                                                            <option value="bottle-entry">Entry Numbers</option>
                                                            <option value="bottle-judging">Judging Numbers</option>
                                                        </select>
                                                    </div>
                                                    <div class="form-group">
                                                        <select class="selectpicker" title="Order (Entry Numbers only)" id="labelsort-letter" name="labelsort" data-with="fit" data-size="10">
                                                            <option value="default" selected>Category/Style Order</option>
                                                            <option value="entry">Entry Number Order</option>
                                                        </select>
                                                    </div>
                                                    <div class="form-group">
                                                        <button name="submit" type="submit" class="btn btn-sm btn-primary">Generate</button>
                                                        <div style="padding-top:10px" id="label-letter-msg" class="text-danger"></div>
                                                    </div>
                                                </form>
                                            </section>
                                        </li>
                                        <li><a id="label-table-a4-link" role="button" data-toggle="collapse" href="#label-table-collapse-a4" aria-expanded="false" aria-controls="label-table-collapse-a4">A4 - By Table <i id="label-table-a4-link-icon" class="fa fa-sm fa-chevron-down"></i></a>
                                            <section style="margin: 10px 0 10px 0; padding:0 0 0 15px;" id="label-table-collapse-a4" class="collapse">
                                                <form id="label-table-a4" name="label-table-a4" class="form-horizontal hide-loader-form-submit" action="">
                                                    <div class="form-group">
                                                        <select class="selectpicker" title="For Table..." id="location-a4" name="location" data-with="fit" data-size="10">
                                                            <?php echo $table_choose_info_labels; ?>
                                                        </select>
                                                    </div>
                                                    <div class="form-group">
                                                        <select class="selectpicker" title="Number of Labels per Entry" id="sort-a4" name="sort" data-with="fit" data-size="10">
                                                            <?php for($i=1; $i<=12; $i++) { ?>
                                                            <option value="<?php echo $i; ?>"><?php echo $i; ?></option>
                                                            <?php } ?>
                                                        </select>
                                                    </div>
                                                    <div class="form-group">
                                                        <select class="selectpicker" title="Entry or Judging Numbers" id="action-a4" name="action" data-with="fit" data-size="10">
                                                            <option value="bottle-entry">Entry Numbers</option>
                                                            <option value="bottle-judging">Judging Numbers</option>
                                                        </select>
                                                    </div>
                                                    <div class="form-group">
                                                        <select class="selectpicker" title="Order (Entry Numbers only)" id="labelsort-a4" name="labelsort" data-with="fit" data-size="10">
                                                            <option value="default" selected>Category/Style Order</option>
                                                            <option value="entry">Entry Number Order</option>
                                                        </select>
                                                    </div>
                                                    <div class="form-group">
                                                        <button name="submit" type="submit" class="btn btn-sm btn-primary">Generate</button>
                                                        <div style="padding-top:10px" id="label-a4-msg" class="text-danger"></div>
                                                    </div>
                                                    
                                                </form>
                                            </section>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Name Tags</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=participants&amp;action=judging_nametags&amp;psort=5395" data-toggle="tooltip" data-placement="top" title="Avery 5395">Letter</a></li>
                                    </ul>
                                </div>
                            </div>
                            
                            <?php if (($totalRows_tables > 0) && ($_SESSION['userAdminObfuscate'] == 0)) { ?>
                            <div class="row" style="padding: 25px 0px 15px 0px;">
                                <div class="col col-lg-12 col-md-12 col-sm-12 col-xs-12">
                                    <hr style="margin-bottom: 10px;">
                                    <strong>During Judging</strong>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Mini-BOS Pullsheets</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=mini_bos&amp;view=entry" data-toggle="tooltip" data-placement="top" title="Print a Mini-BOS Table Pullsheet with Judging Numbers">All - Entry Numbers</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=judging_tables&amp;view=entry&amp;filter=mini_bos&amp;id=default" data-toggle="tooltip" data-placement="top" title="Print All Mini-BOS Table Pullsheets with Entry Numbers">All By Table - Entry Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="pullsheetMenu3" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="pullsheetMenu3">
                                            <?php echo table_choose("pullsheets","judging_tables",$action,"mini_bos","entry","includes/output.inc.php","thickbox"); ?>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="pullsheetMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Session... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="dropdownMenu1">
                                            <?php if (!empty($ps_loc_entry_mbos)) echo $ps_loc_entry_mbos; ?>
                                        </ul>
                                    </div>
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=mini_bos" data-toggle="tooltip" data-placement="top" title="Print a Mini-BOS Table Pullsheet with Judging Numbers">All - Judging Numbers</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=judging_tables&amp;filter=mini_bos&amp;id=default" data-toggle="tooltip" data-placement="top" title="Print All Mini-BOS Table Pullsheets with Judging Numbers">All By Table - Judging Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="pullsheetMenu4" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="pullsheetnMenu4">
                                            <?php echo table_choose("pullsheets","judging_tables",$action,"mini_bos",$view,"includes/output.inc.php","thickbox"); ?>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="pullsheetMenu2" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Session...<span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="pullsheetMenu2">
                                            <?php if (!empty($ps_loc_judging_mbos)) echo $ps_loc_judging_mbos; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Mini-BOS Cup Mats</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=bos-mat&amp;action=blank&view=mini-bos" data-toggle="tooltip" data-placement="top" title="Print blank Mini-BOS Cup Mats">Blank</a></li>
                                    </ul>
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=bos-mat&amp;action=mini-bos&amp;filter=entry" data-toggle="tooltip" data-placement="top" title="Print all Mini-BOS Cup Mats with entry numbers only">All Tables - Entry Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $mini_bos_cup_mat_st_entry; ?>
                                        </ul>
                                    </div>
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=bos-mat&amp;action=mini-bos" data-toggle="tooltip" data-placement="top" title="Print all Mini-BOS Cup Mats with judging numbers only">All Tables - Judging Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Table... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $mini_bos_cup_mat_st_judging; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>BOS Pullsheets</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=judging_scores_bos&amp;view=entry" data-toggle="tooltip" data-placement="top" title="Print All BOS Pullsheets Using Entry Numbers">All Style Types - Entry Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Style Type... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $bos_pull_st_entry; ?>
                                        </ul>
                                    </div>
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=pullsheets&amp;go=judging_scores_bos" data-toggle="tooltip" data-placement="top" title="Print All BOS Pullsheets Using Judging Numbers">All Style Types - Judging Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Style Type... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $bos_pull_st_judging; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>BOS Cup Mats</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=bos-mat&amp;action=blank" data-toggle="tooltip" data-placement="top" title="Print blank BOS Cup Mats">Blank</a></li>
                                    </ul>
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=bos-mat&amp;filter=entry" data-toggle="tooltip" data-placement="top" title="Print all BOS Cup Mats with entry numbers only">All Style Types - Entry Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Style Type... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $bos_cup_mat_st_entry; ?>
                                        </ul>
                                    </div>
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=bos-mat" data-toggle="tooltip" data-placement="top" title="Print all BOS Cup Mats with judging numbers only">All Style Types - Judging Numbers</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Style Type... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $bos_cup_mat_st_judging; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Pro-Am/Scale-Up Pullsheets</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Style Type... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $bos_pull_pro_am_st_entry; ?>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Style Type... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $bos_pull_pro_am_st_judging; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Pro-Am/Scale-Up Cup Mats</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=bos-mat&amp;action=blank&view=pro-am" data-toggle="tooltip" data-placement="top" title="Print blank Pro-Am/Scale-Up Cup Mats">Blank</a></li>
                                    </ul>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Entry Numbers for Style Type... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $bos_cup_mat_pro_am_st_entry; ?>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Judging Numbers for Style Type... <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <?php echo $bos_cup_mat_pro_am_st_judging; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <?php } ?>

                    <?php if ($judging_started) { ?>
                            <!-- After Judging -->
                            <div class="row" style="padding: 25px 0px 15px 0px;">
                                <div class="col col-lg-12 col-md-12 col-sm-12 col-xs-12">
                                    <hr style="margin-bottom: 10px;">
                                    <strong>After Judging</strong>
                                </div>
                            </div>
                            <?php if ($totalRows_tables > 0) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>BOS Results</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores_bos&amp;action=print&amp;tb=bos&amp;view=default" title="BOS Round(s) Results Report">Print</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-results&amp;go=judging_scores_bos&amp;action=download&amp;filter=default&amp;view=pdf">PDF</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-results&amp;go=judging_scores_bos&amp;action=download&amp;filter=default&amp;view=html">HTML</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php if (($row_limits['prefsShowBestBrewer'] != 0) || ($row_limits['prefsShowBestClub'] != 0)) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Best Brewer<?php if ($_SESSION['prefsProEdition'] == 0) echo " and/or Club"; ?></strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=best&amp;action=print&amp;view=default" title="Best Brewer<?php if ($_SESSION['prefsProEdition'] == 0) echo " and/or Club Results Report"; ?>">Print</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Results (<?php echo $results_method[$_SESSION['prefsWinnerMethod']]; ?>)</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                <?php if ($_SESSION['prefsWinnerMethod'] == 0) { ?>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">All with Scores...<span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;tb=scores&amp;view=default">By Table Number</a></li>
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;tb=scores&amp;view=default&amp;psort=table-entry-count-asc">By Table/Medal Group Entry Count - Ascending</a></li>
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;tb=scores&amp;view=default&amp;psort=table-entry-count-desc">By Table/Medal Group Entry Count - Descending</a></li>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Winners Only with Scores...<span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;tb=scores&amp;view=winners">By Table Number</a></li>
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;tb=scores&amp;view=winners&amp;psort=table-entry-count-asc">By Table/Medal Group Entry Count - Ascending</a></li>
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;tb=scores&amp;view=winners&amp;psort=table-entry-count-desc">By Table/Medal Group Entry Count - Descending</a></li>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">All without Scores...<span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;view=default">By Table Number</a></li>
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;view=default&amp;psort=table-entry-count-asc">By Table/Medal Group Entry Count - Ascending</a></li>
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;view=default&amp;psort=table-entry-count-desc">By Table/Medal Group Entry Count - Descending</a></li>
                                        </ul>
                                    </div>
                                    <div class="dropdown bcoem-admin-dashboard-select">
                                        <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Winners Only without Scores...<span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;view=winners">By Table Number</a></li>
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;view=winners&amp;psort=table-entry-count-asc">By Table/Medal Group Entry Count - Ascending</a></li>
                                            <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;view=winners&amp;psort=table-entry-count-desc">By Table/Medal Group Entry Count - Descending</a></li>
                                        </ul>
                                    </div>
                                <?php } else { ?>
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;tb=scores&amp;view=default" data-toggle="tooltip" data-placement="top" title="Print all entry results with scores listed">All with Scores</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;tb=scores&amp;view=winners" data-toggle="tooltip" data-placement="top" title="Print winners only results with scores listed">Winners Only with Scores</a></li>
                                    </ul>
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;view=default" data-toggle="tooltip" data-placement="top" title="Print all entry results without scores listed">All without Scores</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=judging_scores&amp;action=print&amp;view=winners" data-toggle="tooltip" data-placement="top" title="Print winners only results without scores listed">Winners Only without Scores</a></li>
                                    </ul>
                                <?php } ?>
                                    <ul class="list-inline">
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-results&amp;go=judging_scores&amp;action=default&amp;tb=none&amp;view=pdf" data-toggle="tooltip" data-placement="top" title="Download a PDF report of results - winners only without scores">PDF</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-results&amp;go=judging_scores&amp;action=default&amp;tb=none&amp;view=html" data-toggle="tooltip" data-placement="top" title="Download a HTML report of results to copy/paste into another website - winners only without scores">HTML</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>All Results (<?php echo $results_method[$_SESSION['prefsWinnerMethod']]; ?> - Single Report)</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <?php if ($_SESSION['prefsWinnerMethod'] == 0) { ?>
                                        <div class="dropdown bcoem-admin-dashboard-select">
                                            <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">All with Scores...<span class="caret"></span>
                                            </button>
                                            <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;tb=scores&amp;view=default">By Table Number</a></li>
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;tb=scores&amp;view=default&amp;psort=table-entry-count-asc">By Table/Medal Group Entry Count - Ascending</a></li>
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;tb=scores&amp;view=default&amp;psort=table-entry-count-desc">By Table/Medal Group Entry Count - Descending</a></li>
                                            </ul>
                                        </div>
                                        <div class="dropdown bcoem-admin-dashboard-select">
                                            <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Winners Only with Scores...<span class="caret"></span>
                                            </button>
                                            <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;tb=scores&amp;view=winners">By Table Number</a></li>
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;tb=scores&amp;view=winners&amp;psort=table-entry-count-asc">By Table/Medal Group Entry Count - Ascending</a></li>
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;tb=scores&amp;view=winners&amp;psort=table-entry-count-desc">By Table/Medal Group Entry Count - Descending</a></li>
                                            </ul>
                                        </div>
                                        <div class="dropdown bcoem-admin-dashboard-select">
                                            <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">All without Scores...<span class="caret"></span>
                                            </button>
                                            <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;view=default">By Table Number</a></li>
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;view=default&amp;psort=table-entry-count-asc">By Table/Medal Group Entry Count - Ascending</a></li>
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;view=default&amp;psort=table-entry-count-desc">By Table/Medal Group Entry Count - Descending</a></li>
                                            </ul>
                                        </div>
                                        <div class="dropdown bcoem-admin-dashboard-select">
                                            <button class="btn btn-default dropdown-toggle" type="button" id="bos-pullsheet-menu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">Winners Only without Scores...<span class="caret"></span>
                                            </button>
                                            <ul class="dropdown-menu" aria-labelledby="bos-pullsheet-menu">
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;view=winners">By Table Number</a></li>
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;view=winners&amp;psort=table-entry-count-asc">By Table/Medal Group Entry Count - Ascending</a></li>
                                                <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;view=winners&amp;psort=table-entry-count-desc">By Table/Medal Group Entry Count - Descending</a></li>
                                            </ul>
                                        </div>
                                    <?php } else { ?>
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;tb=scores&amp;view=default" data-toggle="tooltip" data-placement="top" title="Print all entry results with scores listed">All with Scores</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;tb=scores&amp;view=winners" data-toggle="tooltip" data-placement="top" title="Print winners only results with scores listed">Winners Only with Scores</a></li>
                                    </ul>
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print" data-toggle="tooltip" data-placement="top" title="Print all entry results without scores listed">All without Scores</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=results&amp;go=all&amp;action=print&amp;view=winners" data-toggle="tooltip" data-placement="top" title="Print winners only results without scores listed">Winners Only without Scores</a></li>
                                    </ul>
                                    <?php } ?>
                                </div>
                            </div>
                            <?php } ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>BJCP Points</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=staff&amp;go=judging_assignments&amp;action=download&amp;filter=default&amp;view=default" data-toggle="tooltip" data-placement="top" title="Print the BJCP Points report for judges, stewards, and staff">Print</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-staff&amp;go=judging_assignments&amp;action=download&amp;filter=default&amp;view=pdf" data-toggle="tooltip" data-placement="top" title="Download a PDF of the BJCP points report for judges, stewards, and staff">PDF</a></li>
                                        <li><a href="#" data-toggle="modal" data-target="#BJCPCompIDModal" title="Download a fully compliant XML version of the points report to submit to the BJCP">XML</a></li>
                                    </ul>
                                </div>
                            </div>
                            
                            
                            <?php if ($totalRows_tables > 0) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Award Labels</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_scores&amp;action=awards&amp;filter=default&amp;psort=5160" data-toggle="tooltip" data-placement="top" title="Avery 5160">Letter</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_scores&amp;action=awards&amp;filter=default&amp;psort=3422" data-toggle="tooltip" data-placement="top" title="Avery 3422">A4</a></li>
                                    </ul>
                                </div>
                            </div>
                            <!-- 
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Medal Labels (Round)</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_scores&amp;action=awards&amp;filter=round&amp;psort=5293" data-toggle="tooltip" data-placement="top" title="1 2/3 inch Round Avery 5293">Letter</a></li>
                                    </ul>
                                </div>
                            </div>
                            -->
                            <?php } ?>

                            
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Address Labels</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li>Winners</li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_scores&amp;action=awards&amp;filter=address&amp;psort=5160" data-toggle="tooltip" data-placement="top" title="Avery 5160">Letter</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=judging_scores&amp;action=awards&amp;filter=address&amp;psort=3422" data-toggle="tooltip" data-placement="top" title="Avery 3422">A4</a></li>
                                    </ul>
                                    <ul class="list-inline">
                                        <li>All Participants</li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=participants&amp;action=address_labels&amp;filter=default&amp;psort=5160" data-toggle="tooltip" data-placement="top" title="Avery 5160">Letter</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=participants&amp;action=address_labels&amp;filter=default&amp;psort=3422" data-toggle="tooltip" data-placement="top" title="Avery 3422">A4</a></li>
                                    </ul>
                                    <ul class="list-inline">
                                        <li>All Participants with Entries
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=participants&amp;action=address_labels&amp;filter=with_entries&psort=5160" data-toggle="tooltip" data-placement="top" title="Avery 5160">Letter</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&amp;go=participants&amp;action=address_labels&amp;filter=with_entries&psort=3422" data-toggle="tooltip" data-placement="top" title="Avery 3422">A4</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Summaries</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=summary" data-toggle="tooltip" data-placement="top" title="Print participant summaries - each on a separate sheet of paper. Useful as a cover sheet for mailing entry scoresheets to participants.">All Participants with Entries</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=particpant-entries" data-toggle="tooltip" data-placement="top" title="Print a list of all participants with entries and associated judging numbers as assigned in the system. Useful for distributing scoresheets that are physically sorted by entry or judging numbers.">All Entries by Particpant</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Inventory</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=inventory&amp;go=scores" data-toggle="tooltip" data-placement="top" title="Print an inventory of entry bottles remaining after judging - with scores">With Scores</a></li>
                                        <li><a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $base_url; ?>includes/output.inc.php?section=inventory" data-toggle="tooltip" data-placement="top" title="Print an inventory of entry bottles remaining after judging - without scores">Without Scores</a></li>
                                    </ul>
                                </div>
                            </div>
                        <?php } ?>
                        </div>
                    </div>
                </div>
                <!-- ./ Reports Panel -->
                <!-- Data Exports Panel -->
                <div id="dashboard-data-exports" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion2" href="#collapseExports">Data Exports <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-data-exports"><span class="fa fa-sm fa-question-circle text-primary"></span></a><span class="fa fa-download pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapseExports" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Email Addresses and Associated Contact Data (CSV)</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-emails">All Participants</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-emails&amp;go=csv&amp;filter=avail_judges&amp;action=email">Available Judges</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-emails&amp;go=csv&amp;filter=avail_stewards&amp;action=email">Available Stewards</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-emails&amp;go=csv&amp;filter=judges&amp;action=email">Assigned Judges</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-emails&amp;go=csv&amp;filter=stewards&amp;action=email">Assigned Stewards</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-emails&amp;go=csv&amp;filter=staff&amp;action=email">Available and Assigned Staff</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Participant Data (CSV)</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-participants&amp;go=csv">All Participants</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=winners">Winners: Limited Data</a> <em class="small text-muted">for generating award labels, etc.</em></li>
                                        <?php if ($_SESSION['prefsProEdition'] == 0) { ?>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=circuit">Winners: Circuit Data</a> <em class="small text-muted">suitable for local/regional circuits</em></li>
                                        <?php if ($row_prefs['prefsMHPDisplay'] == 1) { ?>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=circuit&amp;filter=mhp">Winners: Master Homebrewer Program Member Data</a></li>
                                        <?php } ?>
                                        <?php } ?>
                                    </ul>
                                </div>
                            </div>
                            <?php if ($_SESSION['userAdminObfuscate'] == 0) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Entries and Associated Data (CSV)</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;action=all&amp;tb=all">All Entries: All Data</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv">All Entries: Limited Data</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=brewer_contact_info">All Entries: Limited Data with Participant Contact Info</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=paid&amp;view=all">Paid Entries</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=paid">Paid &amp; Received Entries</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=paid&amp;view=not_received">Paid Entries Not Received</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=nopay&amp;view=all">Non-Paid Entries</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;tb=nopay">Non-Paid &amp; Received Entries</a></li>
                                        <li><a target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-entries&amp;go=csv&amp;action=required&amp;tb=required">Entries with Required &amp; Optional Info</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            
                        </div>
                    </div>
                </div>
                <!-- ./ Data Exports Panel -->
                <?php if ($_SESSION['userLevel'] == "0") { ?>
                <!-- Data Management Panel -->
                <div id="dashboard-data-management" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion2" href="#collapseMaint">Data Management <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-data-mgmt"><span class="fa fa-sm fa-question-circle text-primary"></span></a><span class="fa fa-archive pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapseMaint" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Integrity</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#cleanUp">Clean-Up Data</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="clean-up-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="clean-up-status-msg"></span>
                                        </div>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Entries</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#confirmAll">Confirm All Unconfirmed</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="conf-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="conf-status-msg"></span>
                                        </div>
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeUnconfirmed">Purge All Unconfirmed</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-un-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-un-status-msg"></span>
                                        </div>
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeUnpaid">Purge All Unpaid</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-unpaid-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-unpaid-status-msg"></span>
                                        </div>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                            <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                <strong>Purge</strong>
                            </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        
                                        <li><a href="#" data-toggle="modal" data-target="#purgeEntries">Entries</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-ent-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-ent-status-msg"></span>
                                        </div>
                                        <?php if (check_setup($prefix."payments",$database)) { ?>
                                        
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgePayments">Payments</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-pay-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-pay-status-msg"></span>
                                        </div>
                                        <?php } ?> 
                                        
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeParticipants">Participants</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-part-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-part-status-msg"></span>
                                        </div>
                                        
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeTables">Judging Tables</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-table-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-table-status-msg"></span>
                                        </div>                            
                                        
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeScores">Scores</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-score-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-score-status-msg"></span>
                                        </div>
                                        
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeCustom">Custom Categories</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-cust-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-cust-status-msg"></span>
                                        </div>

                                        <?php if (table_exists($prefix."voucher_redemptions")) { ?>
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeVoucherData" data-tooltip="true" data-placement="top" title="Wipes voucher data only, not codes.">Voucher Data</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-voucher-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-voucher-status-msg"></span>
                                        </div>
                                        <?php } ?>

                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeAvailabilty">Entrant Availability</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-avail-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-avail-status-msg"></span>
                                        </div>
                                        
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeScoresheets">Entry Evaluations</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-sheets-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-sheets-status-msg"></span>
                                        </div>

                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeUploadedScoresheets">Uploaded Scoresheets</a></li>
                                        <div>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-uploaded-sheets-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-uploaded-sheets-status-msg"></span>
                                        </div>
                                        
                                        <li><a class="hide-loader" href="#" data-toggle="modal" data-target="#purgeAll">All Purge Functions</a> <span class="fa fa-hand-o-up small"></span></li>
                                        <div>
                                            <span class="hidden" id="purge-total-status"></span>
                                            <span style="margin-bottom: 10px;" class="hidden" id="purge-total-status-msg"></span>
                                        </div>

                                    </ul>
                                </div>
                            </div>
                            <?php if ($_SESSION['userLevel'] == "0") { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Archives</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=archive">Manage</a></li>
                                        <?php if (!HOSTED) { ?>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=archive&amp;action=add">Archive Current Data</a></li>
                                        <?php } ?>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                        </div>
                    </div>
                </div><!-- ./ Database Maintenance Panel -->
                <!-- Preferences Panel -->
                <div id="dashboard-preferences" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion2" href="#collapsePrefs">Preferences<?php if (($_SESSION['prefsUseMods'] == "Y") && (!HOSTED)) { ?>/Customization<?php } ?> <a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-preferences"><span class="fa fa-sm fa-question-circle text-primary"></span></a> <span class="fa fa-cog pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapsePrefs" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row">
                            <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                <strong>Preferences</strong>
                            </div>
                            <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                <ul class="list-unstyled">
                                    <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=preferences">General</a></li>
                                    <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=preferences&amp;action=entries">Entry</a></li>
                                    <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=hero_images">Banner Images</a></li>
                                    <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=preferences&amp;action=email">Email Sending / Contact Display</a></li>
                                    <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=preferences&amp;action=payment">Currency and Payment</a></li>
                                    <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=preferences&amp;action=best">Best Brewer<?php if ($_SESSION['prefsProEdition'] == 0) echo " and/or Club"; ?></a></li>
                                    <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_preferences">Judging/Competition Organization</a></li>
                                </ul>
                            </div>
                            </div>
                            <?php if (($_SESSION['prefsUseMods'] == "Y") && (!HOSTED)) { ?>
                             <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Custom Modules</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-inline">
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=mods">Manage</a></li>
                                        <li><a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=mods&amp;action=add">Add</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
                <!-- ./ Preferences Panel -->
                <?php } ?>
                <!-- Help Panel -->
                <div id="dashboard-help" class="panel panel-default">
                    <div class="panel-heading">
                        <h4 class="panel-title">
                            <a data-toggle="collapse" data-parent="#accordion2" href="#collapseHelp">More Help<span class="fa fa-question-circle pull-right"></span></a>
                        </h4>
                    </div>
                    <div id="collapseHelp" class="panel-collapse collapse">
                        <div class="panel-body">
                            <?php 
                            if (!$recently_updated) {

                                $update_errors_msg = "";

                                if (isset($_SESSION['update_summary'])) {
                                    if (strpos($_SESSION['update_summary'], 'Warning: Errors') !== false) $update_errors_msg = " <span class=\"text-danger\"><i class=\"fa fa-exclamation-circle\"></i> Errors Present</span>";
                                }                                
                                
                                else {
                                   if (strpos($row_system['update_summary'], 'Warning: Errors') !== false) $update_errors_msg = " <span class=\"text-danger\"><i class=\"fa fa-exclamation-circle\"></i> Errors Present</span>"; 
                                } 
                                if ((isset($_SESSION['update_summary'])) && (!empty($_SESSION['update_summary']))) {
                            ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Version Updates</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <a href="#" data-toggle="modal" data-target="#updateSummary"><?php echo $current_version_display; ?> Update Summary<?php echo $update_errors_msg; ?></a>
                                </div>
                            </div>
                            <?php } } ?>
                            <?php if ($hosted_setup) { ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Customize</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a href="http://brewingcompetitions.com/customize-comp-info" target="_blank">Competition Information</a></li>
                                    </ul>
                                </div>
                            </div>
                            <?php } ?>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Version Information</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <li><a href="https://brewingcompetitions.com/release-notes" target="_blank">Release Notes, New Features, and Bug Fixes</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Guides</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <?php if (HOSTED) { ?>
                                        <li><a href="https://brewingcompetitions.com/customize-competition-info" target="_blank">Customize Competition Information Guide</a></li>
                                        <?php } ?>
                                        <li><a href="https://brewingcompetitions.com/comp-org" target="_blank">Competition Organizer's Guide</a></li>
                                        <li><a href="https://brewingcompetitions.com/reset-comp" target="_blank">Reset Competition Information Guide</a></li>
                                        <li><a href="https://brewingcompetitions.com/paypal-ipn" target="_blank">Implement PayPal Instant Payment Notifications Guide</a></li>
                                        <li><a href="https://brewingcompetitions.com/upload-scoresheets" target="_blank">Upload Scanned Judges’ Scoresheets Guide</a></li>
                                        <li><a href="https://brewingcompetitions.com/barcode-check-in" target="_blank">Barcode or QR Code Entry Check-In Guide</a></li>
                                        <?php if ($_SESSION['prefsEval'] == 1) { ?>
                                        <li><a href="https://brewingcompetitions.com/setup-electronic-scoresheets" target="_blank">Setup BCOE&M Electronic Scoresheets Guide</a></li>
                                        <li><a href="https://brewingcompetitions.com/judging-with-electronic-scoresheets" target="_blank">Judging with BCOE&M Electronic Scoresheets Guide</a></li>
                                        <li><a href="https://brewingcompetitions.com/virtual-judging" target="_blank">Virtual Judging Guide</a></li>
                                        <li><a href="https://brewingcompetitions.com/virtual-judging/tips" target="_blank">Virtual Judging - Tips for Judges</a></li>
                                        <?php } ?>
                                    </ul>
                                </div>
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>Customize Installation</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <?php if ($_SESSION['userLevel'] == 0) { ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-comp-prep">Competition Preparation</a></li>
                                        <?php } ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-entries-participants">Entries and Participants</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-sorting">Entry Sorting</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-organizing">Organizing</a></li>
                                        <?php if ($_SESSION['userAdminObfuscate'] == 0)  { ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-scoring">Scoring</a></li>
                                        <?php } if ($_SESSION['userLevel'] == 0) { ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-preferences">Preferences</a></li>
                                        <?php } ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-reports">Reports</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-data-exports">Data Exports</a></li>
                                        <?php if ($_SESSION['userLevel'] == 0) { ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-data-mgmt">Data Management</a></li>
                                        <?php } ?>
                                    </ul>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col col-lg-4 col-md-4 col-sm-4 col-xs-12 small">
                                    <strong>How Do I...</strong>
                                </div>
                                <div class="col col-lg-8 col-md-8 col-sm-8 col-xs-12 small">
                                    <ul class="list-unstyled">
                                        <?php if ($_SESSION['userLevel'] == 0) { ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-comp-logo">Display the Competition Logo?</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-sponsor-logo">Display Sponsors with Logos?</a></li>
                                        <?php } ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-check-in">Check In Received Entries?</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-tables">Set Up Judging Tables?</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-assign-tables">Assign Judges/Stewards to Tables?</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-materials">Print Judging Day Materials?</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-bos-judges">Assign Best of Show Judges?</a></li>
                                        <?php if ($_SESSION['userLevel'] == 0) { ?>
                                        <?php if ($_SESSION['userAdminObfuscate'] == 0)  { ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-bos-results">Enter Scores and BOS Results?</a></li>
                                        <?php } ?>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-winning">Display Winning Entries?</a></li>
                                        <li><a href="#" role="button" data-toggle="modal" data-target="#dashboard-help-modal-pro-am">Display Pro-Am Winner(s)?</a></li>
                                        <?php } ?>
                                        <li><a class="hide-loader" href="https://github.com/geoffhumphrey/brewcompetitiononlineentry/issues/new/choose" target="_blank">Report an Issue?</a></li>
                                    </ul>
                                    <div class="alert alert-info small">
                                        <?php echo $server_environ; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- ./ Help Panel -->
            </div><!--./ panel-group" -->
        </div><!-- ./ right column -->
    </div>
</div><!-- end bcoem-admin-dashboard-accordion -->

<!-- Dashboard Modals -->
<div class="modal fade" id="updateSummary" tabindex="-1" role="dialog" aria-labelledby="updateSummaryLabel">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h3 class="modal-title"><?php echo $current_version_display; ?> Update Summary</h3>
            </div>
            <div class="modal-body">
                <p><a class="btn btn-success btn-block" href="https://brewingcompetitions.com/release-notes" target="_blank">Check Here for Release Notes, New Features, and Bug Fixes</a></p>
                <p>Your installation was updated to <strong>BCOE&amp;M <?php echo $current_version_display; ?></strong> on <?php echo getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_system['update_date'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "long", "date-time"); ?>. The following is a list of updates that were performed.</p>
                <?php if (isset($_SESSION['update_summary'])) echo $_SESSION['update_summary']; else echo $row_system['update_summary']; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="quicksortModal" tabindex="-1" role="dialog" aria-labelledby="quicksortModalLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="quicksortModalLabel">What are Quicksort Labels?</h4>
        </div>
        <div class="modal-body">
            <p>Quicksort labels are intended to be used with the Quicksort entry sorting method employed by some larger competitions. Essentially, the Quicksort method is:</p>
            <ol>
                <li>All entries are assumed received. Admins mark all entries as received via the Admin Dashboard > Manage Entries screen.</li>
                <li>Entries are moved from received boxes to staged areas labeled by category number.</li>
                <li>Staff members affix the Quicksort labels (Avery 5167) to entry bottles/cans, making sure to keep the paper entry labels attached.</li>
                <li>A second sorting staff member then crosschecks each entry and removes all paper entry labels.</li>
                <li>Initial round bottles/cans are placed into their appropriate boxes.</li>
                <li>Second/BOS round bottles/cans are placed into boxes by category numbers.</li>
                <li>After sorting, admins review which entry labels were <strong>not</strong> applied, marking those entries as not received via the Admin Dashboard > Manage Entries screen.</li>
            </ol>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
        </div>
        </div>
    </div>
</div>

<div class="modal fade" id="judgeInventoryModal" tabindex="-1" role="dialog" aria-labelledby="judgeInventoryModalLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="judgeInventoryModalLabel">What are Judge Inventories?</h4>
        </div>
        <div class="modal-body">
            <p>A Judge Inventory is a list of all entries assigned to each judge for evaluation. Useful for judging sessions employing the distributed methodology where individual judges receive all of their assigned entries to evaluate at once.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
        </div>
        </div>
    </div>
</div>

<!-- Purge Modals -->
<div class="modal fade" id="cleanUp" tabindex="-1" role="dialog" aria-labelledby="cleanUpLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="cleanUpLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure? This will check the database for duplicate entries, duplicate scores for a single entry, users without associated personal data (no first name, no last name), etc.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','cleanup','cleanup','admin-dashboard','clean-up');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="confirmAll" tabindex="-1" role="dialog" aria-labelledby="confirmAllLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="confirmAllLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure? This will mark ALL entries as confirmed even if the entry is incomplete. It could be a large pain to undo.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','confirmed','confirmed','admin-dashboard','conf');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeUnpaid" tabindex="-1" role="dialog" aria-labelledby="purgeUnpaid">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeUnpaid">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure? This will delete ALL entries that are marked as unpaid on the <a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=entries">Administration: Entries</a> list. This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','purge','unpaid','admin-dashboard','purge-unpaid');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeUnconfirmed" tabindex="-1" role="dialog" aria-labelledby="purgeUnconConfirm">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeUnconConfirm">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure? This will delete ALL unconfirmed entries and/or entries without special ingredients/classic style info that require them from the database - even those that are less than 24 hours old. This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','unconfirmed','admin-dashboard','purge-un');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeParticipants" tabindex="-1" role="dialog" aria-labelledby="previewBestLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="previewBestLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete non-admin participants and associated data (including each user's entries, as well as their judge, steward, and staff assignments)? This cannot be undone.</p>
            <p>Optionally, choose a date threshold. User accounts and associated data will not be purged <strong>if they were <em>updated</em> on or after</strong> the date you choose.</p>
            <p>Leave the field blank to purge all non-admin participants.</p>
            <div class="input-group">
                <input class="form-control date-time-picker-system" id="purge-part-participants-value" name="dateThreshold" type="text" value="" placeholder="">
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','participants','admin-dashboard','purge-part');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgePayments" tabindex="-1" role="dialog" aria-labelledby="purgePaymentsLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgePaymentsLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete payments and associated data? This cannot be undone.</p>
            <p>Optionally, choose a date threshold. Payments and associated data will not be purged <strong>if they were <em>updated</em> on or after</strong> the date you choose.</p>
            <p>Leave the field blank to purge all payment data.</p>
            <div class="input-group">
                <input class="form-control date-time-picker-system" id="purge-pay-payments-value" name="dateThreshold" type="text" value="" placeholder="">
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','payments','admin-dashboard','purge-pay');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeEntries" tabindex="-1" role="dialog" aria-labelledby="purgeEntriesLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeEntriesLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete entries and associated data, including scores, BOS scores, and associated <?php if ($_SESSION['prefsEval'] == 1) echo "entry evaluations recorded by judges"; else echo "scoresheets"; ?> (if present)? This cannot be undone.</p>
            <p>Optionally, choose a date threshold. Entries and associated data will not be purged <strong>if they were <em>updated</em> on or after</strong> the date you choose.</p>
            <p>Leave the field blank to purge all entries.</p>
            <div class="input-group">
                <input class="form-control date-time-picker-system" id="purge-ent-entries-value" name="dateThreshold" type="text" value="" placeholder="">
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','entries','admin-dashboard','purge-ent');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeScoresheets" tabindex="-1" role="dialog" aria-labelledby="purgeScoresheetsLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeScoresheetsLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete all recorded entry evaluations? This cannot be undone. </p>
            <?php if (!HOSTED) { ?><p>Use the archive function if you wish to retain any evaluations recorded for past competition iterations.</p><?php } ?> 
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','evaluation','admin-dashboard','purge-sheets');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeUploadedScoresheets" tabindex="-1" role="dialog" aria-labelledby="purgeUploadedScoresheetsLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeUploadedScoresheetsLabel">Please Confirm</h4>
        </div>
        <div class="modal-body"> 
            <p>Are you sure you want to delete all uploaded scoresheets in the root of the user_docs directory? This cannot be undone.</p>
            <?php if (!HOSTED) { ?><p>Use the archive function if you wish to retain any uploaded scoresheets contained in the user_docs directory.</p><?php } ?> 
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','scoresheets','admin-dashboard','purge-uploaded-sheets');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeAvailabilty" tabindex="-1" role="dialog" aria-labelledby="purgeAvailabiltyLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeAvailabiltyLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to reset all entrant availability? This cannot be undone.
            <p>All current judge, steward, and staff assignments will be cleared, judge/steward availability will be set to &ldquo;No,&rdquo; location preferences will be set to to &ldquo;No,&rdquo; and entrant staff interest will be set to &ldquo;No&rdquo; for all entrants.
            <p>This is useful for sites that are carrying over user data to another competition instance, however, it is critical that all entrants be notified to update their judge, steward, and staff availability. </p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','availability','admin-dashboard','purge-avail');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeCustom" tabindex="-1" role="dialog" aria-labelledby="purgeCustomLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeCustomLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete all custom categories and associated data? This cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','custom','admin-dashboard','purge-cust');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeVoucherData" tabindex="-1" role="dialog" aria-labelledby="purgeVoucherDataLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeVoucherDataLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete all voucher redemption and applied-credit history? This cannot be undone.</p>
            <p>Voucher codes themselves are not affected - only redemption history and the record of which entries used a credit.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','voucher','admin-dashboard','purge-voucher');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeScores" tabindex="-1" role="dialog" aria-labelledby="purgeScoresLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeScoresLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete all scoring data from the database including best of show? This cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','scores','admin-dashboard','purge-score');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeTables" tabindex="-1" role="dialog" aria-labelledby="purgeTablesLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeTablesLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete all judging tables and associated data including judging/stewarding table assignments and scores? This cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','tables','admin-dashboard','purge-table');">Yes</button>
        </div>
        </div>
    </div>
</div>
<div class="modal fade" id="purgeAll" tabindex="-1" role="dialog" aria-labelledby="purgeAllLabel">
    <div class="modal-dialog" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="purgeAllLabel">Please Confirm</h4>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete <strong>ALL</strong> entry, participant, judging table, score, and custom category data, <?php if ($_SESSION['prefsEval'] == 1) echo "including all entry evaluations recorded by judges?"; else echo "including any scoresheets?"; ?></p>
            <p>This cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" data-dismiss="modal" onclick="purge_data('<?php echo $ajax_url; ?>','','purge-all','admin-dashboard','purge-total');">Yes</button>
        </div>
        </div>
    </div>
</div>
<!-- END Purge Modals -->

<div class="modal fade" id="jn-entry-modal" tabindex="-1" role="dialog" aria-labelledby="jn-entry-modal-label">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="jn-entry-modal-label">Please Confirm</h4>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to regenerate judging numbers for all entries?</p>
                <p>This action will over-write each entry's assigned judging number with one that matches its entry number, <strong>including any that have been assigned via the barcode or QR Code scanning function</strong>.</p>
                <p>The process may take a while depending upon the number of entires in your database.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger " data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" data-dismiss="modal" onclick="regenerate_judging_numbers('<?php echo $ajax_url; ?>','identical','admin-dashboard','jn-entry');">Yes</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="jn-style-modal" tabindex="-1" role="dialog" aria-labelledby="jn-style-modal-label">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="jn-style-modal-label">Please Confirm</h4>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to regenerate judging numbers for all entries?</p>
                <p>This action will over-write all current judging numbers with those with style number prefixes, <strong>including any that have been assigned via the barcode or QR Code scanning function</strong>. Judging numbers will be in the following format: XX-123 (where XX is the 2-character category number or name).</p>
                <p>The process may take a while depending upon the number of entires in your database.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger " data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" data-dismiss="modal" onclick="regenerate_judging_numbers('<?php echo $ajax_url; ?>','legacy','admin-dashboard','jn-style');">Yes</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="jn-random-modal" tabindex="-1" role="dialog" aria-labelledby="jn-random-modal-label">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="jn-random-modal-label">Please Confirm</h4>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to regenerate judging numbers for all entries?</p>
                <p>This action will over-write all current judging numbers with randomly generated ones, <strong>including any that have been assigned via the barcode or QR Code scanning function</strong>.</p>
                <p>The process may take a while depending upon the number of entires in your database.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger " data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" data-dismiss="modal" onclick="regenerate_judging_numbers('<?php echo $ajax_url; ?>','default','admin-dashboard','jn-random');">Yes</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="BJCPCompIDModal" tabindex="-1" role="dialog" aria-labelledby="BJCPCompIDModalLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bcoem-admin-modal">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="BJCPCompIDModalLabel">Generate the BJCP XML Competition Report</h4>
            </div>
            <div class="modal-body">
                <?php if (empty($_SESSION['contestID'])) { ?>
                    <p><strong>An XML Report cannot be generated at this time</strong> - a BJCP Competition ID has not been entered via the competition info screen.</p>
                    <p>You should have received a competition ID from the BJCP when you <a class="hide-loader" href="https://app.bjcp.org/competitions/register" target="_blank">registered your competition</a>. If so, go to the Admin Dashboard > Competition Preparation > <a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=contest_info&amp;action=edit">Edit Competition Info</a> function and enter it in the appropriate field. The BJCP will <em>not</em> accept an XML competition report without a competition ID.</p>
                <?php } else { ?>
                    <div style="font-size:1.1em; margin-bottom: 10px;"><strong>Competition ID</strong></div>
                    <p>Before generating your XML Report, <strong>double-check that your BJCP Competition ID is correct, <span class="text-primary">especially if you entered an ID for any previous competition iterations</span></strong>.</p>
                    <p>You should have received a competition ID from the BJCP when you <a class="hide-loader" href="https://app.bjcp.org/competitions/register" target="_blank">registered your competition</a>.
                    <p><strong>The BJCP Competition ID that is currently entered is: <span class="text-danger"><?php echo h($_SESSION['contestID']); ?></span>.</strong> If this is incorrect, go to the Admin Dashboard > Competition Preparation > <a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=contest_info&amp;action=edit">Edit Competition Info</a> function and update the ID <strong>before</strong> generating the report.</p>
                <?php } ?>
                
                <?php if (empty($organizer_assigned)) { ?>
                    <div style="font-size:1.1em; margin-bottom: 10px;"><strong>Organizer</strong></div>
                    <p><strong>A competition organizer has not been designiated in the system.</strong> The report cannot be generated without one. Go to the Admin Dashboard > Entries and Participants > <a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging&amp;action=assign&amp;filter=staff">Assign Staff</a> function and choose the Organizer's name from the drop-down list near the top of the screen. If the Organizer's name is not present in the drop-down, an account will need to be created for them.</p>
                <?php } else { ?>
                    <div style="font-size:1.1em; margin-bottom: 10px;"><strong>Organizer</strong></div>
                    <p><strong>The competition Organizer designated in the system is <span class="text-danger"><?php echo $organizer_assigned['first_name']."  ".$organizer_assigned['last_name']; ?></span>.</strong> If this is incorrect, go to the Admin Dashboard > Entries and Participants > <a href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging&amp;action=assign&amp;filter=staff">Assign Staff</a> function and choose the current Organizer's name from the drop-down list near the top of the screen. If the Organizer's name is not present in the drop-down, an account will need to be created for them.</p>
                    <div style="font-size:1.1em; margin-bottom: 10px;"><strong>Submittal</strong></div>
                    <p>Once your XML report is generated, you can submit it via the <a class="hide-loader" href="https://app.bjcp.org/competitions/report" target="_blank">BJCP's Competition Report site</a>.</p>
                <?php } ?>

                <div style="font-size:1.1em; margin-bottom: 10px;"><strong>Entries Reported</strong></div>
                <?php if ($bjcp_entry_count['basis'] == "judged") { ?>
                    <p>This report will show <strong><?php echo $bjcp_entry_count['count']; ?> entries</strong>, based on entries that have been judged. This is what the BJCP expects to see.</p>
                <?php } elseif ($bjcp_entry_count['basis'] == "received") { ?>
                    <p class="text-danger">This report will show <strong><?php echo $bjcp_entry_count['count']; ?> entries</strong>, based on entries marked as received - no entries have been scored yet. Consider waiting until judging is complete so the report reflects judged entries instead.</p>
                <?php } elseif ($bjcp_entry_count['basis'] == "paid") { ?>
                    <p class="text-danger">This report will show <strong><?php echo $bjcp_entry_count['count']; ?> entries</strong>, based on paid entries - no entries have been marked as received or judged yet. This report should not be generated until judging is complete.</p>
                <?php } else { ?>
                    <p class="text-danger">This report will show <strong><?php echo $bjcp_entry_count['count']; ?> entries</strong> - the total entries on record, since none are marked as paid, received, or judged yet. This report should not be generated until judging is complete.</p>
                <?php } ?>
            </div>
            <div class="modal-footer">
                <?php if ((!empty($_SESSION['contestID'])) && (!empty($organizer_assigned))) { ?>
                <a role="button" class="btn btn-success" target="_blank" href="<?php echo $base_url; ?>includes/output.inc.php?section=export-staff&amp;go=judging_assignments&amp;action=download&amp;filter=default&amp;view=xml">Generate XML Report</a>
                <?php } ?>
                <button type="button" class="btn btn-danger" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div><!-- ./modal -->

<div class="modal fade" id="tables-competition-mode-modal" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title">Please Confirm</h4>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to switch to Tables Competition Mode? This should only be done after <strong>all</strong> entries have been sorted and those present are <strong>marked as <u>received</u> in the system</strong>.</p>
                <p>Before you do, take note that, after switching to Tables Competition Mode:</p>
                <ul>
                    <li>Table entry counts will only reflect entries marked as <strong>received</strong>.</li>
                    <li>Non-received entries' flight designations will be reset to 1 (default) should any be marked as received after switching to Competition Mode. Flight positions and associated rounds should be reviewed prior to judging.</li>
                    <li>If there are no entries marked as received for a particular sub-style, the <strong>sub-style will be removed</strong> from the table's styles list.</li>
                    <li>If there are no entries marked as received for <strong>all</strong> sub-styles defined for a table, <strong>that table will be deleted</strong>.</li>
                    <li>Judges and stewards that have entries at a table where they are assigned will be un-assigned from that table as a failsafe.</li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">Cancel</button>
                <button id="tables-competition-button-yes" type="button" class="btn btn-success">Yes</button>
            </div>
        </div>
    </div>
</div>

<?php 

foreach ($bcoem_dashboard_help_array as $content)  {
    echo bcoem_dashboard_help($content);
}
?>

<script type="text/javascript">

    $("#label-letter-msg").hide();
    $("#label-a4-msg").hide();

    $("#label-table-letter-link").click(function() {
        $("#label-table-letter-link-icon").toggleClass("fa-chevron-down fa-chevron-up");
    });

    $("#label-table-a4-link").click(function() {
        $("#label-table-a4-link-icon").toggleClass("fa-chevron-down fa-chevron-up");
    });
    
    $("#label-table-letter").on("submit", function(e) {
        
        e.preventDefault();
        $("#label-letter-msg").hide();

        if (($("#action-letter").val().length > 0) && ($("#sort-letter").val().length > 0) && ($("#location-letter").val().length > 0)) {
            
            $('#loader-submit').stop();

            var serialize = $(this).serialize();
            var new_url = "<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&go=entries&filter=default&view=special&psort=5160&tb=received&"+serialize;
            
            $("#action-letter").val("").trigger("change");
            $("#sort-letter").val("").trigger("change");
            $("#location-letter").val("").trigger("change");

            $("#action-letter option:selected").removeAttr("selected");
            $("#sort-letter option:selected").removeAttr("selected");
            $("#location-letter option:selected").removeAttr("selected");

            window.location.replace(new_url);
        }

        else {
            $("#label-letter-msg").html("Please make a choice from all the above drop-down lists.");
            $("#label-letter-msg").show(400).delay(8000).hide(400);
        }

    });

    $("#label-table-a4").on("submit", function(e) {
        
        e.preventDefault();
        $("#label-a4-msg").hide();

        if (($("#action-a4").val().length > 0) && ($("#sort-a4").val().length > 0) && ($("#location-a4").val().length > 0)) {
            $('#loader-submit').stop();
            var serialize = $(this).serialize();
            var new_url = "<?php echo $base_url; ?>includes/output.inc.php?section=labels-admin&go=entries&filter=default&view=special&psort=3422&tb=received&"+serialize;

            $("#action-a4").val("").trigger("change");
            $("#sort-a4").val("").trigger("change");
            $("#location-a4").val("").trigger("change");

            $("#action-a4 option:selected").removeAttr("selected");
            $("#sort-a4 option:selected").removeAttr("selected");
            $("#location-a4 option:selected").removeAttr("selected");

            window.location.replace(new_url);
        }

        else {
            $("#label-a4-msg").html("Please make a choice from all the above drop-down lists.");
            $("#label-a4-msg").show(400).delay(8000).hide(400);
        }
    });

    // Issue #1778: let the admin choose entry-number order instead of the
    // default style/category order for the Entry Number bottle-cap sticker
    // links above (action=bottle-entry[-round]). Judging Number links
    // (action=bottle-judging[-round]) print an anonymized judging number,
    // not an entry number, so they're deliberately left out here - toggling
    // this would desync the printed numbers from the order they come off
    // the printer, which is more confusing than useful. These are plain GET
    // links (not a form), so the toggle just rewrites each matching link's
    // href in place rather than changing navigation.
    function bcoem_set_url_param(url, key, value) {
        var re = new RegExp("([?&])" + key + "=[^&]*");
        if (re.test(url)) return url.replace(re, "$1" + key + "=" + value);
        return url + (url.indexOf("?") === -1 ? "?" : "&") + key + "=" + value;
    }

    function bcoem_remove_url_param(url, key) {
        return url.replace(new RegExp("[?&]" + key + "=[^&]*"), "");
    }

    $("#bottle-labels-sort").on("change", function() {
        var mode = $(this).val();
        $("#bottleLabelsSection a[href*='action=bottle-entry']").each(function() {
            var href = $(this).attr("href");
            if (mode == "entry") href = bcoem_set_url_param(href, "labelsort", "entry");
            else href = bcoem_remove_url_param(href, "labelsort");
            $(this).attr("href", href);
        });
    });

    // Issue #1778, "By Table" forms: Entry Number Order only means anything
    // when the Entry Numbers action is also chosen - disable it (and fall
    // back to Category/Style Order if it was already selected) whenever
    // Judging Numbers is picked instead, same reasoning as the link-wall
    // toggle above. This fires as a side effect of the existing submit
    // handlers' post-submit reset (#action-letter/#action-a4 get
    // .val("").trigger("change") right before window.location.replace), so
    // it's wrapped in try/catch - a cosmetic sync helper must never be able
    // to throw and abort that reset sequence before the redirect runs.
    function bcoem_sync_labelsort_option(actionVal, labelsortId) {
        try {
            var disable = (actionVal == "bottle-judging");
            var $labelsort = $("#" + labelsortId);
            $labelsort.find("option[value='entry']").prop("disabled", disable);
            if (disable && ($labelsort.val() == "entry")) $labelsort.val("default");
            $labelsort.selectpicker("refresh");
        } catch (e) {
            console.warn("bcoem_sync_labelsort_option failed for #" + labelsortId, e);
        }
    }

    $("#action-letter").on("change", function() {
        bcoem_sync_labelsort_option($(this).val(), "labelsort-letter");
    });

    $("#action-a4").on("change", function() {
        bcoem_sync_labelsort_option($(this).val(), "labelsort-a4");
    });

    bcoem_sync_labelsort_option($("#action-letter").val(), "labelsort-letter");
    bcoem_sync_labelsort_option($("#action-a4").val(), "labelsort-a4");
</script>