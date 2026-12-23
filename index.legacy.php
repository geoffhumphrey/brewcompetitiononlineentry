<body>

<a name="top"></a>

<!-- LOADER -->
<div id="loader-submit">
    <div class="center">
        <span class="fa fa-cog fa-spin fa-5x fa-fw"></span>
        <p><strong><?php echo $label_working; ?>.<br><?php echo $output_text_030." ".$output_text_031; ?></strong></p>
    </div>
</div>
<!-- ./LOADER -->

<!-- MAIN NAV -->
<div class="<?php echo $container_main; ?> hidden-print">
    <?php include (SECTIONS.'nav.sec.php'); ?>
</div><!-- container -->
<!-- ./MAIN NAV -->

<!-- ALERTS -->
<div class="<?php echo $container_main; ?> bcoem-warning-container">
 
<?php

$errors_display = "";

if ((!empty($_SESSION['error_output'])) || (!empty($error_output))) {
    
    $errors_display .= "<div class=\"bcoem-admin-element\">";
    $errors_display .= "<div class=\"alert alert-danger alert-dismissible hidden-print fade in\">";
    $errors_display .= "<p><span class=\"fa fa-lg fa-exclamation-circle\"></span> <strong>Error(s)</strong></p>";
    $errors_display .= "<p>The following errors were logged on the last MySQL server call:</p>";
    $errors_display .= "<ul>";
    
    if (!empty($error_output)) {
        foreach ($error_output as $key => $value) {
            $errors_display .= "<li>".$value."</li>";
        }
    }

    if (!empty($_SESSION['error_output'])) {
        foreach ($_SESSION['error_output'] as $key => $value) {
            $errors_display .= "<li>".$value."</li>";
        }
    }
        
    $errors_display .= "</ul>";
    $errors_display .= "</div>";
    $errors_display .= "</div>";
    
}

if (!empty($errors_display)) echo $errors_display;

include (SECTIONS.'alerts.sec.php'); 

?>

</div><!-- ./container -->
<!-- ./ALERTS -->

<!-- Top line JS -->
<script>
    $("#no-js-alert").hide();
    try {
        var ua = window.navigator.userAgent;
        var msie = ua.indexOf("MSIE ");
        if (msie > 0 || !!navigator.userAgent.match(/Trident.*rv\:11\./)) {
            alert(user_agent_msg)
        }
    } catch (error) {
        console.error('Error checking user agent.', error)
    }
</script>

<!-- DEBUG -->
<div class="<?php echo $container_main; ?> hidden-print">
<?php if (DEBUG_SESSION_VARS) include (DEBUGGING.'session_vars.debug.php'); ?>
</div>
<!-- ./DEBUG -->

<?php if ($_SESSION['prefsUseMods'] == "Y") { ?>
<!-- MODS TOP -->
<div class="<?php echo $container_main; ?> hidden-print">
<?php if (!HOSTED) include (INCLUDES.'mods_top.inc.php'); ?>
</div>
<!-- ./MODS TOP -->
<?php } ?>
<?php if (($section == "admin") && (($logged_in) && ($_SESSION['userLevel'] <= 1))) { ?>
<!-- Admin Pages (Fluid Layout) -->
<div class="<?php if (($go == "evaluation") && (($action == "add") || ($action == "edit"))) echo "container"; else echo $container_main; ?>">
    <?php if ($go == "default") { ?>
    <!-- Admin Dashboard - Has sidebar -->
    <div class="row">
        <div class="col col-lg-9 col-md-8 col-sm-12 col-xs-12">
            <div class="page-header">
                <h1><?php echo $header_output; ?></h1>
            </div>
            <?php include (ADMIN.'default.admin.php'); ?>
        </div><!-- ./left column -->
        <div class="sidebar col col-lg-3 col-md-4 col-sm-12 col-xs-12">
            <?php include (ADMIN.'sidebar.admin.php'); ?>
        </div><!-- ./sidebar -->
    </div><!-- ./row -->
    <?php } else { ?>
    <!-- Admin Page - full width of viewport -->
        <div class="page-header">
            <h1><?php echo $header_output; ?></h1>
        </div>
        <?php

            if ($go == "judging") include (ADMIN.'judging_locations.admin.php');
            if ($go == "non-judging") include (ADMIN.'non-judging_locations.admin.php');
            if ($go == "judging_preferences") include (ADMIN.'judging_preferences.admin.php');
            if ($go == "judging_tables") include (ADMIN.'judging_tables.admin.php');
            if ($go == "judging_flights") include (ADMIN.'judging_flights.admin.php');
            if ($go == "judging_scores") include (ADMIN.'judging_scores.admin.php');
            if ($go == "judging_scores_bos") include (ADMIN.'judging_scores_bos.admin.php');
            if ($go == "participants") include (ADMIN.'participants.admin.php');
            if ($go == "entries") {
                // V3 - use legacy add/edit entry builds for Admin
                if (($action == "edit") || ($action == "add")) include (SECTIONS.'brew.sec.php');
                else include (ADMIN.'entries.admin.php');
            }

            // V3 - use legacy register/edit user builds for Admin
            if ($go == "brewer") include (SECTIONS.'brewer.sec.php');

            if ($go == "contacts") include (ADMIN.'contacts.admin.php');
            if ($go == "dropoff") include (ADMIN.'dropoff.admin.php');
            if ($go == "checkin") include (ADMIN.'barcode_check-in.admin.php');
            if ($go == "count_by_style") include (ADMIN.'entries_by_style.admin.php');
            if ($go == "count_by_substyle") include (ADMIN.'entries_by_substyle.admin.php');
            if ($action == "register") include (SECTIONS.'register.sec.php');
            if ($go == "upload_scoresheets") include (ADMIN.'upload_scoresheets.admin.php');
            if ($go == "payments") include (ADMIN.'payments.admin.php');

            if (($_SESSION['prefsEval'] == 1) && ($go == "evaluation")) {
                if ($action == "default") include (EVALS.'dashboard.eval.php');
                if (($action == "add") || ($action == "edit")) include (EVALS.'scoresheet.eval.php');
                if (($action == "overview") && (session_pref_enabled('prefsEvalAdminTools', 1))) include (EVALS.'overview.eval.php');
                if (($action == "judge_view") && (session_pref_enabled('prefsEvalAdminTools', 1))) include (EVALS.'judge_view.eval.php');
                if (($action == "entrant_tracker") && (session_pref_enabled('prefsEvalAdminTools', 1))) include (EVALS.'entrant_tracker.eval.php');
            }

            if (($go == "judging_analytics") && (session_pref_enabled('jPrefsJudgeStats', 'Y'))) include (ADMIN.'judging_analytics.admin.php');

            if ($_SESSION['userLevel'] == "0") {

                // V3 - use legacy edit user name builds for Admin
                if ($go == "user") include (SECTIONS.'user.sec.php');
                if ($go == "styles") include (ADMIN.'styles.admin.php');
                if ($go == "styles_import") include (ADMIN.'styles_import.admin.php');
                if ($go == "archive") include (ADMIN.'archive.admin.php');
                if ($go == "double_encoding") include (ADMIN.'double_encoding.admin.php');
                if ($go == "make_admin") include (ADMIN.'make_admin.admin.php');
                if ($go == "contest_info") include (ADMIN.'competition_info.admin.php');
                if ($go == "preferences") include (ADMIN.'site_preferences.admin.php');
                if ($go == "hero_images") include (ADMIN.'hero_images.admin.php');
                if ($go == "sponsors") include (ADMIN.'sponsors.admin.php');
                if ($go == "style_types") include (ADMIN.'style_types.admin.php');
                if ($go == "special_best") include (ADMIN.'special_best.admin.php');
                if ($go == "special_best_data") include (ADMIN.'special_best_data.admin.php');
                if ($go == "mods") include (ADMIN.'mods.admin.php');
                if ($go == "upload") include (ADMIN.'upload.admin.php');
                if ($go == "change_user_password") include (ADMIN.'change_user_password.admin.php');
                if ($go == "dates") include (ADMIN.'all_dates.admin.php');
                if (($go == "vouchers") && (session_pref_enabled('prefsVouchers', 1))) include (ADMIN.'vouchers.admin.php');
                if (($go == "communications") && (session_pref_enabled('prefsCommunications', 1)) && ($mail_use_own_smtp)) include (ADMIN.'communications.admin.php');

            }

        } ?>
</div><!-- ./container-fluid -->
<!-- ./Admin Pages -->
<?php } elseif (($_SESSION['prefsEval'] == 1) && ($section == "evaluation") && ($logged_in)) { 
    if (($view == "admin") && ($filter == "default")) $container_eval = "container-fluid";
    else $container_eval = "container";
?>
<!-- Electronic Scoresheets Container -->
<div class="<?php echo $container_eval; ?>">
    <div class="page-header">
            <h1><?php echo $header_output; ?></h1>
        </div>
    <?php 
        if ($go == "default") include (EVALS.'dashboard.eval.php');
        if ($go == "scoresheet") include (EVALS.'scoresheet.eval.php');
    ?>
</div><!-- ./container-fluid -->
<?php } else { ?>
<!-- Public Pages (Fixed Layout with Sidebar) -->
<div id="main-content" class="container">
    <div class="row">
        <div class="col col-lg-9 col-md-8 col-sm-12 col-xs-12">
        <?php if ($section != "competition") { ?>
        <div class="page-header">
            <h1><?php echo $header_output; ?></h1>
        </div>
        <?php }

            if (ENABLE_MARKDOWN) {
                include (CLASSES.'parsedown/Parsedown.php');
                $Parsedown = new Parsedown();
            }

            if (SINGLE) include (SSO.'sections/default.sec.php');

            else {

                if (($section == "default") || ($section == "past-winners")) include (SECTIONS.'default.sec.php');
                if ($section == "entry") include (SECTIONS.'entry_info.sec.php');
                if ($section == "contact") include (SECTIONS.'contact.sec.php');
                if ($section == "volunteers") include (SECTIONS.'volunteers.sec.php');
                if ($section == "sponsors") include (SECTIONS.'sponsors.sec.php');
                if ($section == "register") include (SECTIONS.'register.sec.php');
                if ($section == "login") include (SECTIONS.'login.sec.php');
                // if ($section == "past_winners") include (SECTIONS.'past_winners.sec.php');
                if ($section == "competition") include (SECTIONS.'custom_competition_info.sec.php');

                if ($logged_in) {
                    // if ($section == "brewer") include (SECTIONS.'brewer.sec.php');
                    // if ($section == "list") include (SECTIONS.'list.sec.php');
                    // if ($section == "brew") include (SECTIONS.'brew.sec.php');
                    // if ($section == "pay") include (SECTIONS.'pay.sec.php');
                    // if ($section == "user") include (SECTIONS.'user.sec.php');
                }

            }

        ?>
        </div><!-- ./left column -->
        <div class="sidebar col col-lg-3 col-md-4 col-sm-12 col-xs-12">
            <?php include (SECTIONS.'sidebar.sec.php'); ?>
        </div><!-- ./sidebar -->
    </div><!-- ./row -->
    <!-- ./Public Pages -->
</div><!-- ./container -->
<!-- ./Public Pages -->
<?php } ?>

<?php if (DEBUG) { ?>
<div class="<?php echo $container_main; ?> hidden-print">
<?php
include(DEBUGGING.'query_count_end.debug.php');
echo $output_query_count;
?>
</div>
<?php } ?>

<?php if ($_SESSION['prefsUseMods'] == "Y") { ?>
<!-- Mods Bottom -->
<div class="<?php echo $container_main; ?> hidden-print">
<?php if (!HOSTED) include (INCLUDES.'mods_bottom.inc.php'); ?>
</div>
<!-- ./Mods Bottom -->
<?php } ?>
<!-- Footer -->
<footer class="footer hidden-xs">
    <div class="navbar <?php echo $nav_container; ?> navbar-fixed-bottom">
        <div class="<?php echo $container_main; ?> text-center">
            <p class="navbar-text col-md-12 col-sm-12 col-xs-12 text-muted small bcoem-footer"><?php include (SECTIONS.'footer.sec.php'); ?></p>
        </div>
    </div>
</footer><!-- ./footer -->
<!-- ./ Footer -->
<?php 
session_write_close();
if ($logged_in) {
// Re-check the override here (not just rely on paths.php's copy) - if the admin just saved a new
// prefsSessionTimeout this same request, paths.php's own check ran before
// includes/db/common.db.php refreshed $_SESSION with the new value, so $session_expire_after at
// that point was still the pre-save one. This is what actually renders the countdown, so it
// needs the freshest value available, not the request-start snapshot.
if ((isset($_SESSION['prefsSessionTimeout'])) && (!empty($_SESSION['prefsSessionTimeout']))) $session_expire_after = $_SESSION['prefsSessionTimeout'];
$session_end_seconds = (time() + ($session_expire_after * 60));
$session_end = date('Y-m-d H:i:s',$session_end_seconds);
if (!empty($error_output)) $_SESSION['error_output'] = $error_output;
?>
<!-- Session Expiring Modal: 2 Minute Warning -->
<div class="modal fade" id="session-expire-warning" tabindex="-1" role="dialog" aria-labelledby="session-expire-warning-label">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title" id="session-expire-warning-label"><?php echo $label_session_expire; ?></h4>
      </div>
      <div class="modal-body">
        <p><?php echo $alert_text_090; ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default" data-dismiss="modal" onclick="heartbeat(true)"><?php echo $label_stay_here; ?></button>
        <button type="button" class="btn btn-success" data-dismiss="modal" onclick="window.location.reload()"><?php echo $label_refresh; ?></button>
        <button type="button" class="btn btn-danger" data-dismiss="modal" onclick="window.location.replace('<?php echo $base_url; ?>includes/process.inc.php?section=logout&action=logout')"><?php echo $label_log_out; ?></button>
      </div>
    </div>
  </div>
</div>
<!-- Session Expiring Modal: 30 Second Warning -->
<div class="modal fade" id="session-expire-warning-30" tabindex="-1" role="dialog" aria-labelledby="session-expire-warning-30-label">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title" id="session-expire-warning-30-label"><?php echo $label_session_expire; ?></h4>
      </div>
      <div class="modal-body">
        <p><?php echo $alert_text_091; ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-success" data-dismiss="modal" onclick="window.location.reload()"><?php echo $label_refresh; ?></button>
        <button type="button" class="btn btn-danger" data-dismiss="modal" onclick="window.location.replace('<?php echo $base_url; ?>includes/process.inc.php?section=logout&action=logout')"><?php echo $label_log_out; ?></button>
      </div>
    </div>
  </div>
</div>
<?php //if ((!in_array($go,$datetime_load)) || ($go == "default") || (($section == "admin") && ($go == "evaluation"))) { ?>
<!-- Session Timer Displays and Auto Logout -->
<script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/moment-timezone/0.6.3/moment-timezone-with-data.min.js"></script>
<script>
var session_end = moment.tz("<?php echo $session_end; ?>","<?php echo get_timezone($_SESSION['prefsTimeZone']); ?>");
var session_end_min = "<?php echo $session_expire_after; ?>";
var session_end_seconds = "<?php echo $session_end_seconds; ?>";
var session_end_redirect = "<?php echo $base_url; ?>includes/process.inc.php?section=logout&action=logout";
</script>
<script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/jquery.countdown/2.2.0/jquery.countdown.min.js"></script>
<script type="text/javascript" src="<?php echo $js_url; ?>autologout.min.js"></script>
<?php //} ?>

<?php 
if (($_SESSION['prefsEval'] == 1) && ($section == "admin") && ($go == "evaluation")) include (EVALS.'warnings.eval.php'); 
?>

<?php 

    $brewery_ttb = "false";
    $brewery_prod = "false";

    if (isset($row_brewer['brewerBreweryInfo'])) { 
        $brewery_info = json_decode($row_brewer['brewerBreweryInfo'],true); 
        if (isset($brewery_info['TTB'])) $brewery_ttb = "true";
        if (isset($brewery_info['Production'])) $brewery_prod = "true";
    }

?>

<script type="text/javascript">
<?php if (($section == "brewer") || ($section == "admin")) { ?>
    var club_other = <?php if ((isset($club_other) && ($club_other))) echo "true"; else echo "false"; ?>;
<?php } ?>
    var brewer_country = "<?php if (isset($row_brewer['brewerCountry'])) echo $row_brewer['brewerCountry']; ?>";
    var brewer_judge = "<?php if (isset($row_brewer['brewerJudge'])) echo $row_brewer['brewerJudge']; ?>";
    var brewer_steward = "<?php if (isset($row_brewer['brewerSteward'])) echo $row_brewer['brewerSteward']; ?>";
    var brewer_staff = "<?php if (isset($row_brewer['brewerStaff'])) echo $row_brewer['brewerStaff']; ?>";
    var brewer_brewery_ttb = <?php echo $brewery_ttb; ?>;
    var brewer_brewery_prod = <?php echo $brewery_prod; ?>;
    // Deliberately always empty - only the bcrypt hash of the answer is ever
    // stored (see includes/process/process_users_register.inc.php), so
    // there is no plaintext to usefully pre-fill this field with, and
    // echoing the hash here would expose it to anyone viewing page source.
    var user_question_answer = "";
</script>

<?php } // end if ($logged_in) ?>

<script type="text/javascript">
    var section = "<?php echo $section; ?>";
    var action = "<?php echo $action; ?>";
    var go = "<?php echo $go; ?>";
    var edit_style = "<?php echo $action; ?>";
    var user_level = "<?php if ((isset($_SESSION['userLevel'])) && ($bid != "default")) echo $_SESSION['userLevel']; else echo "2"; ?>";
</script>

<?php if (($section == "admin") && ($go == "styles") && ($action != "default")) { ?>
<script>
    var specialty_ipa_subs = <?php echo json_encode($specialty_ipa_subs); ?>;
    var historical_subs = <?php echo json_encode($historical_subs); ?>;
    if (edit_style == "edit") {
        var req_special = "<?php echo $row_styles['brewStyleReqSpec']; ?>";
        var style_type = "<?php echo $row_styles['brewStyleType']; ?>";
    } else { 
        var req_special = "0";
        var style_type = "1";
    }
</script>
<?php } ?>

<?php if (($section == "brew") || (($section == "admin") && ($go == "entries"))) { ?>   
<script type="text/javascript">
    var style_set = "<?php echo $_SESSION['prefsStyleSet']; ?>";
    var req_pouring = <?php echo json_encode($req_pouring); ?>;
    var req_special_ing_styles = <?php echo json_encode($req_special_ing_styles); ?>;
    var req_strength_styles = <?php echo json_encode($req_strength_styles); ?>;
    var req_sweetness_styles = <?php echo json_encode($req_sweetness_styles); ?>;
    var req_carb_styles = <?php echo json_encode($req_carb_styles); ?>;
    var cider_sweetness_styles = <?php echo json_encode($cider_sweetness_styles); ?>;
    var mead_sweetness_styles = <?php echo json_encode($mead_sweetness_styles); ?>;
    var optional_info_styles = <?php echo json_encode($optional_info_styles); ?>;
    var edit_style = "<?php echo ltrim($view,"0"); ?>";
    var label_this_style = "<?php echo $label_this_style; ?>";
    var req_special_ing_style_info = <?php echo json_encode($styles_entry_text, JSON_UNESCAPED_SLASHES); ?>;
    <?php if (($action == "edit") && (!empty($row_log['brewPossAllergens']))) { ?>
    var possible_allergens = "<?php echo $row_log['brewPossAllergens']; ?>";
    <?php } else { ?>
    possible_allergens = null;
    <?php } ?>
    // Admin-only grandfather flags: true when this entry's Carbonation/Sweetness/Strength
    // was ALREADY empty before this edit (e.g. an entry submitted before BJCP2026 made mead
    // Sweetness required) - lets entry.js skip forcing the field required for an admin's
    // edit, without weakening the requirement on the brewer's own edit form (pub/brew.pub.php
    // never defines these, so they stay false there by entry.js's own default).
    var edit_missing_carb = <?php echo (($section == "admin") && ($action == "edit") && (empty($row_log['brewMead1']))) ? "true" : "false"; ?>;
    var edit_missing_sweet = <?php echo (($section == "admin") && ($action == "edit") && (empty($row_log['brewMead2']))) ? "true" : "false"; ?>;
    var edit_missing_strength = <?php echo (($section == "admin") && ($action == "edit") && (empty($row_log['brewMead3']))) ? "true" : "false"; ?>;
</script>

<?php } // end if ($section == "brew") 

if (($_SESSION['prefsEval'] == 1) && ($section == "evaluation")) include (EVALS.'warnings.eval.php'); 

// Perform version check if NOT going into setup
if (strpos($section, 'step') === FALSE)  {
    version_check($version,$current_version,$current_version_date_display);
}

?>
<script src="<?php echo $js_app_url; ?>"></script>
</body>