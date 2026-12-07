<?php
/**
 * Module:      list.pub.php
 * Description: This module displays user-related data including personal information,
 *              judging/stewarding information, and the participant's associated entries.
 *
 */

require_once (LIB.'practice_session.lib.php');

function pay_to_print($prefs_pay,$entry_paid) {
	if (($prefs_pay == "Y") && ($entry_paid == "1")) return TRUE;
	elseif (($prefs_pay == "Y") && ($entry_paid == "0")) return FALSE;
	elseif ($prefs_pay == "N") return TRUE;
}

$pay_button_disable = "";
$add_entry_button_disable = "";

$judging_date = $judging_past;
$total_not_paid = total_not_paid_brewer($_SESSION['user_id']);

// Determine whether the user actually has a scoresheet on any of their own
// entries (typed evaluation or admin-uploaded PDF) before showing the button
// below - mirrors the per-entry checks in brewer_entries.pub.php (included
// further down, and reusing this same flag to skip its own per-entry checks
// when nothing exists), just scoped to "does at least one exist" rather than
// building display links. Also covers "no entries at all", since the loop
// below can't set this TRUE without at least one row in $rows_log. Skipped
// entirely when $show_scoresheets is already FALSE, since nothing downstream
// consults this flag unless that's also TRUE.
$user_has_scoresheet = FALSE;

if (($show_scoresheets) && ($totalRows_log > 0)) {

	$evals_check = array();

	if ($_SESSION['prefsEval'] == 1) {
		$rows_eval_exists_check = $db_conn->get($prefix."evaluation", null, "DISTINCT eid");
		if ($db_conn->count > 0) {
			foreach ($rows_eval_exists_check as $row_eval_exists_check) $evals_check[] = $row_eval_exists_check['eid'];
		}
	}

	foreach ($rows_log as $row_log_check) {

		if ((!empty($evals_check)) && (in_array($row_log_check['id'], $evals_check))) {
			$user_has_scoresheet = TRUE;
			break;
		}

		$entry_number_check = sprintf("%06s", $row_log_check['id']);
		$judging_number_check = sprintf("%06s", $row_log_check['brewJudgingNumber']);

		if ((($_SESSION['prefsDisplaySpecial'] == "E") && (file_exists(USER_DOCS.$entry_number_check.".pdf"))) || (($_SESSION['prefsDisplaySpecial'] == "J") && (file_exists(USER_DOCS.strtolower($judging_number_check).".pdf")))) {
			$user_has_scoresheet = TRUE;
			break;
		}

	}

}

$user_edit_links = "<div class=\"d-grid gap-2 mb-5 d-print-none\">";

if (($remaining_entries == 0) && ($show_entries) && (!$show_scores)) $user_edit_links .= sprintf("<div style=\"padding: .6em\" class=\"badge text-dark bg-warning fw-semibold lh-sm text-wrap \"><i class=\"fa fa-lg fa-exclamation-circle text-danger pe-1\"></i>%s (%s: %s).</div>",rtrim($alert_text_031,"."),strtolower($label_limit),$row_limits['prefsUserEntryLimit']);

// $show_scoresheets already covers "scoresheet gate passed OR results gate
// passed" for a logged-in user (includes/constants.inc.php) - it's TRUE
// once either prefsScoresheetDelay or prefsWinnerDelay has passed.
if (($show_scoresheets) && ($user_has_scoresheet)) $user_edit_links .= sprintf("<a class=\"btn btn-info\" href=\"#entries\"><i class=\"fa fa-download me-2\"></i>%s</a>",$label_scoresheets_available);

if (($show_entries) && ($totalRows_log > 0)) $user_edit_links .= sprintf("<a class=\"btn btn-primary\" href=\"#entries\"><i class=\"fa fa-list me-2\"></i>%s</a>",$label_entries);

if (($show_entries) && (session_pref_enabled('prefsVouchers', 1))) $user_edit_links .= sprintf("<a class=\"btn btn-primary\" href=\"#vouchers\"><i class=\"fa fa-ticket me-2\"></i>%s</a>",$label_vouchers);

if (!$add_entry_link_show) $add_entry_button_disable = "disabled";

if (($show_entries) && (!$show_scores)) $user_edit_links .= sprintf("<a class=\"btn btn-primary %s\" href=\"%s\"><i class=\"fa fa-plus-circle me-2\"></i>%s</a>",$add_entry_button_disable,$add_entry_link,$label_add_entry);

if (($total_to_pay == 0) || ($disable_pay)) $pay_button_disable = "disabled";
if (($show_entries) && (!$show_scores)) $user_edit_links .= sprintf("<a class=\"btn btn-primary hide-loader %s\" href=\"#pay-fees\"><i class=\"fa fa-lg fa-money-bill me-2\"></i>%s</a>", $pay_button_disable, $label_pay);

$user_edit_links .= sprintf("<a class=\"btn btn-dark\" href=\"%s\"><i class=\"fa fa-user me-2\"></i>%s</a>",$edit_user_info_link,$label_edit_account);
$user_edit_links .= sprintf("<a class=\"btn btn-dark\" href=\"".$edit_user_email_link."\"><i class=\"fa fa-envelope me-2\"></i>%s</a>",$label_change_email);
$user_edit_links .= sprintf("<a class=\"btn btn-dark\" href=\"%s\"><i class=\"fa fa-key me-2\"></i>%s</a>",$edit_user_password_link,$label_change_password);
// A judge assigned only to the practice session (not yet the real competition)
// should still reach the dashboard - its own judging_locations row is always
// open immediately, independent of jPrefsJudgingOpen.
if ((isset($assignment_array)) && (in_array($label_judge,$assignment_array)) && ($_SESSION['brewerJudge'] == "Y") && ((time() >= $row_judging_prefs['jPrefsJudgingOpen']) || (judge_has_practice_assignment($db_conn, $prefix, $_SESSION['user_id'])))) {
	$user_edit_links .= sprintf("<a class=\"btn btn-primary\" href=\"%s\"><i class=\"fa fa-gavel me-2\"></i>%s</a>",build_public_url("evaluation","default","default","default",$sef,$base_url,"default"),$label_judging_dashboard);
}
//  $user_edit_links .= sprintf("<a class=\"btn btn-dark\"><i class=\"fa fa-chevron-circle-down me-2\"></i>%s</a>","Expand/Collapse Status");
$user_edit_links .= "</div>";

?>
<a name="my-account"></a>
<div class="row">
	<div class="col-12 col-md-8 col-lg-9 mb-3"> 
		<?php include (PUB.'brewer_info.pub.php'); ?>
	</div>
	<div class="col-12 col-md-4 col-lg-3 mb-3">
		<section class="d-none d-sm-none d-md-block d-lg-block d-xl-block d-xxl-block d-print-none">
		<?php
		echo $user_edit_links;
		include (PUB.'at-a-glance.pub.php');
		?>
		</section>
	</div>
</div>
<?php 
if (session_pref_enabled('prefsVouchers', 1)) include (PUB.'vouchers.pub.php');
if ($show_entries) include (PUB.'brewer_entries.pub.php');
if (!$disable_pay) include (PUB.'pay.pub.php');
?>

<script type="text/javascript" language="javascript">

$("#entry-table").hide();
$("#toggle-entry-cards").prop("disabled", true);

$(document).ready(function() {
    /**
     * Toggle State Manager
     * A generic jQuery solution for toggling between two states and remembering the selection
     * 
     * @param {Object} config Configuration object with the following properties:
     * - cookieName: Name of the cookie to store the state
     * - states: Array of state objects, each containing:
     *   - name: Unique identifier for this state
     *   - element: jQuery selector for the element to show when this state is active
     *   - button: jQuery selector for the button that activates this state
     *   - isDefault: Boolean indicating if this is the default state
     * - fadeSpeed: (Optional) Speed for fade transitions in milliseconds
     * - fadeDelay: (Optional) Delay before showing the new element in milliseconds
     */
    $.toggleStateManager = function(config) {
        // Set default values if not provided
        config = $.extend({
            fadeSpeed: 'slow',
            fadeDelay: 500
        }, config);

        // Function to set a session cookie (expires when browser closes)
        $.setCookie = function(name, value) {
            document.cookie = name + "=" + value + "; path=/";
        };

        // Function to get cookie value by name
        $.getCookie = function(name) {
            const cookieName = name + "=";
            const cookies = document.cookie.split(';');
            let cookieValue = "";
            
            $.each(cookies, function(i, cookie) {
                cookie = $.trim(cookie);
                if (cookie.indexOf(cookieName) === 0) {
                    cookieValue = cookie.substring(cookieName.length);
                    return false; // Break the loop
                }
            });
            
            return cookieValue;
        };

        // Function to set the active state
        function setActiveState(stateName) {
            // Find the active state
            let activeState = null;
            let inactiveStates = [];
            
            $.each(config.states, function(i, state) {
                if (state.name === stateName) {
                    activeState = state;
                } else {
                    inactiveStates.push(state);
                }
            });
            
            if (!activeState) return;

            // Hide all inactive elements
            $.each(inactiveStates, function(i, state) {
                $(state.element).fadeOut(config.fadeSpeed);
                $(state.button).prop("disabled", false);
            });

            // Show active element after delay
            setTimeout(function() {
                $(activeState.element).fadeIn(config.fadeSpeed);
                $(activeState.button).prop("disabled", true);
            }, config.fadeDelay);

            // Save state to cookie
            $.setCookie(config.cookieName, stateName);
        }

        // Initialize event handlers for all buttons
        $.each(config.states, function(i, state) {
            $(state.button).on('click', function() {
                setActiveState(state.name);
            });
        });

        // Find the default state
        let defaultState = null;
        $.each(config.states, function(i, state) {
            if (state.isDefault) {
                defaultState = state;
                return false; // Break the loop
            }
        });
        
        // If no default is specified, use the first state
        if (!defaultState && config.states.length > 0) {
            defaultState = config.states[0];
        }

        // Set initial state based on cookie or default
        const savedState = $.getCookie(config.cookieName);
        let initialState = null;
        
        if (savedState) {
            $.each(config.states, function(i, state) {
                if (state.name === savedState) {
                    initialState = state;
                    return false; // Break the loop
                }
            });
        }
        
        // If no saved state or invalid state, use default
        if (!initialState) {
            initialState = defaultState;
        }
        
        // Apply initial state immediately without animation on page load
        $.each(config.states, function(i, state) {
            if (state.name !== initialState.name) {
                $(state.element).hide();
                $(state.button).prop("disabled", false);
            } else {
                $(state.element).show();
                $(state.button).prop("disabled", true);
            }
        });
    };

    // Initialize the toggle state manager for the entry view
    $.toggleStateManager({
        cookieName: "entryViewType",
        states: [
            {
                name: "cards",
                element: "#entry-cards",
                button: "#toggle-entry-cards",
                isDefault: true
            },
            {
                name: "table",
                element: "#entry-table",
                button: "#toggle-entry-table",
                isDefault: false
            }
        ],
        fadeSpeed: "slow",
        fadeDelay: 500
    });


    /*
    $("#toggle-entry-cards").click(function() {
    	$("#entry-table").fadeOut("slow");
        $("#entry-cards").delay(500).fadeIn("slow");
        $("#toggle-entry-cards").prop("disabled", true);
        $("#toggle-entry-table").prop("disabled", false);
    });

    $("#toggle-entry-table").click(function() {
    	$("#entry-cards").fadeOut("slow");
        $("#entry-table").delay(500).fadeIn("slow");
        $("#toggle-entry-cards").prop("disabled", false);
        $("#toggle-entry-table").prop("disabled", true);
    });
    */


	// Swaps the "Print Selected Entry Labels" button's popover text between its
	// disabled reason (nothing checked yet) and its enabled/ready-to-print content.
	// The popover trigger lives on the #btn-tooltip wrapper span, not the button
	// itself - Bootstrap's own CSS sets pointer-events:none on disabled buttons,
	// so a disabled <button> never receives the hover/focus events a popover
	// trigger needs; wrapping it in an always-hoverable span is Bootstrap's own
	// documented pattern for tooltips/popovers on disabled controls. Also, a
	// Popover instance caches its content at construction time, so changing the
	// data-bs-content attribute alone wouldn't update an already-initialized one.
	function updatePrintButtonTooltip(enabled) {
		var wrapper = document.getElementById('btn-tooltip');
		if (!wrapper || typeof bootstrap === "undefined") return;
		var content = wrapper.getAttribute(enabled ? 'data-content-enabled' : 'data-content-disabled');
		var instance = bootstrap.Popover.getOrCreateInstance(wrapper);
		instance.setContent({ '.popover-body': content });
	}

	// Shared by every place that needs to recompute the print button's enabled state
	// and tooltip after a checkbox change, so the logic isn't duplicated per handler.
	function updatePrintButtonState() {
		if ($(".entry-print:checked").length > 0) {
			$('#btn').prop('disabled', false);
			updatePrintButtonTooltip(true);
		}

		else {
			$('#btn').prop('disabled', true);
			updatePrintButtonTooltip(false);
		}
	}

	$(".entry-print").change(function() {

		// Each entry has two checkboxes - one in the table view, one in the card
		// view - sharing the same value (the entry id) but otherwise independent
		// DOM elements. Mirror this change onto the sibling in the other view.
		// .prop() never fires "change", so this can't cascade/loop.
		var val = $.escapeSelector(String($(this).val()));
		$(".entry-print[value='" + val + "']").not(this).prop("checked", $(this).prop("checked"));

	    //uncheck "select all", if one of the listed checkbox item is unchecked
	    if (false == $(this).prop("checked")) {
	        $("#select_all").prop('checked', false);
	    }

	    //check "select all" if all checkbox items are checked
	    if ($('.entry-print:checked').length == $('.entry-print').length) {
	        $("#select_all").prop('checked', true);
	    }

		updatePrintButtonState();

	});

	$("#select_all").change(function() {

		$("input:checkbox").prop('checked', $(this).prop("checked"));

		updatePrintButtonState();

	});

	$('#sortable').dataTable( {
	"bPaginate" : false,
	"sDom": 'rt',
	"bStateSave" : false,
	"bLengthChange" : false,
	"aaSorting": [[2,'asc']],
	"aoColumns": [
		null,
		<?php if ($show_scores) { ?>
		null,
		<?php } ?>
		null,
		null,
		<?php if (!$show_scores) { ?>
			null,
		null,
		null,
		null,
		<?php if ((!empty($print_bottle_labels)) && (!$judging_started) && ($registration_open < 2)) { ?>{ "asSorting": [  ] },<?php } ?>
		<?php } ?>
		<?php if ($show_scores) { ?>
		null,
		<?php if ($_SESSION['prefsDisplayTableAwards'] == 1) { ?>
		{ "asSorting": [  ] },
		null,
		<?php } ?>
		<?php } ?>
		<?php if ($action != "print") { ?>
		{ "asSorting": [  ] }
		<?php } ?>
		]
	} );

	$('#sortable_judge').dataTable( {
		"bPaginate" : false,
		"sDom": 'rt',
		"bStateSave" : false,
		"bLengthChange" : false,
		"aaSorting": [[2,'asc']],
		"aoColumns": [
			null,
			null,
			null,
			null
			]
		} );

	$('#judge_assignments').dataTable( {
		"bPaginate" : false,
		"sDom": 'rt',
		"bStateSave" : false,
		"bLengthChange" : false,
		"aaSorting": [[1,'asc']],
		"aoColumns": [
			null,
			null,
			null
			]
		} );

	$('#sortable_steward').dataTable( {
		"bPaginate" : false,
		"sDom": 'rt',
		"bStateSave" : false,
		"bLengthChange" : false,
		"aaSorting": [[2,'asc']],
		"aoColumns": [
			null,
			null,
			null,
			null
			]
		} );

	$('#sortable_staff').dataTable( {
		"bPaginate" : false,
		"sDom": 'rt',
		"bStateSave" : false,
		"bLengthChange" : false,
		"aaSorting": [[2,'asc']],
		"aoColumns": [
			null,
			null,
			null,
			null
			]
		} );

	$('#steward_assignments').dataTable( {
		"bPaginate" : false,
		"sDom": 'rt',
		"bStateSave" : false,
		"bLengthChange" : false,
		"aaSorting": [[0,'asc']],
		"aoColumns": [
			null,
			null,
			null,
			null
			]
		});
	
});
</script>
