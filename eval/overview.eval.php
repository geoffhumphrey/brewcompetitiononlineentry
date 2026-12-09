<?php

/**
 * Admin: Judging Progress
 * Session-scoped progress dashboard with per-table progress bars, issue
 * summaries, gated import, and AJAX refresh. Complements (never replaces)
 * the existing Admin: Entry Evaluations screen - every "View Details"/
 * "Manage Entry Details" link routes straight into it.
 * Ported from the brewcompetitiononlineentry-plus fork's eval/overview.eval.php.
 */

include_once (LIB.'eval_overview.lib.php');

$overview_session_id = 0;
$overview_session_label = "";
$overview_sessions = array();
$overview_sections = array();
$overview_view_all = FALSE;

// Sorted oldest-first by date AND time - also what the dropdown below lists
// them in, and where the default session (first by date/time) comes from.
// judgingDate is a varchar-stored unix timestamp (date+time together, down
// to the second), not a bare date - CAST to numeric so this is a true
// chronological sort rather than a lexicographic string sort (same fix
// applied to assignTeam sorting elsewhere - see output_table_cards.db.php).
$db_conn->where('judgingLocType', 2, '<');
$db_conn->orderBy('CAST(judgingDate AS UNSIGNED)', 'ASC');
$overview_sessions = $db_conn->get($prefix."judging_locations", null, "id, judgingLocName, judgingDate, judgingDateEnd");
$session_count = count($overview_sessions);

// Resolve selected session from ?session= - "all" views every session's
// tables on one screen; anything else not explicitly numeric (including no
// param at all) defaults to the earliest-dated session, full stop - no
// "prefer the currently open session" guessing.
$overview_session_filter = (isset($_GET['session'])) ? sterilize($_GET['session']) : "default";

if ($overview_session_filter == "all") {
	$overview_view_all = TRUE;
}
elseif ((is_numeric($overview_session_filter)) && ($overview_session_filter > 0)) {
	$overview_session_id = (int)$overview_session_filter;
}
elseif ($session_count > 0) {
	$overview_session_id = (int)$overview_sessions[0]['id'];
}

foreach ($overview_sessions as $sess) {
	if ((int)$sess['id'] == $overview_session_id) {
		$overview_session_label = $sess['judgingLocName']." (".getTimeZoneDateTime($_SESSION['prefsTimeZone'], $sess['judgingDate'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time").")";
		break;
	}
}

if ($overview_view_all) {
	foreach ($overview_sessions as $sess) {
		$sess_tables = get_eval_overview_tables((int)$sess['id']);
		if (empty($sess_tables)) continue;
		$overview_sections[] = array(
			"session_id" => (int)$sess['id'],
			"label" => $sess['judgingLocName']." (".getTimeZoneDateTime($_SESSION['prefsTimeZone'], $sess['judgingDate'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time").")",
			"tables" => $sess_tables
		);
	}
}
elseif ($overview_session_id > 0) {
	$overview_sections[] = array(
		"session_id" => $overview_session_id,
		"label" => $overview_session_label,
		"tables" => get_eval_overview_tables($overview_session_id)
	);
}

// Unlike the "all sessions" loop above - which only pushes a section once it
// already knows that session has tables, so an empty $overview_sections
// there genuinely means "nothing anywhere" - the single-session branch
// always pushes one section for the selected session, tables or not (it
// needs to keep the session's own label even when empty). So the "no
// tables" check below can't just test empty($overview_sections); it has to
// total up the tables actually found, across however many sections exist.
$overview_total_tables = 0;
foreach ($overview_sections as $overview_section_count_check) $overview_total_tables += count($overview_section_count_check['tables']);

$detail_url = $base_url."index.php?section=admin&amp;go=evaluation&amp;filter=default&amp;view=admin";

$status_labels = array(
	"in_progress" => "In Progress",
	"issues" => "Issues",
	"ready" => "Ready to Import",
	"imported" => "Imported"
);

// $drafts is only passed so "No issues" doesn't show alongside the drafts
// chip below (a draft in progress IS why the table shows "Issues" status,
// per get_eval_overview_tables() - "No issues" would be a contradiction)
// - it's never folded into $issue_total's count or rendered as a chip here,
// that's eval_overview_render_drafts_html()'s own job.
function eval_overview_render_issues_html($issues, $drafts = 0) {
	$parts = array();
	if (!empty($issues['score_disparity'])) $parts[] = "<span class=\"label label-warning\">".$issues['score_disparity']." score range</span>";
	if (!empty($issues['single_eval'])) $parts[] = "<span class=\"label label-warning\">".$issues['single_eval']." single eval</span>";
	if (!empty($issues['duplicate_judge_evals'])) $parts[] = "<span class=\"label label-warning\">".$issues['duplicate_judge_evals']." duplicate eval</span>";
	if (!empty($issues['duplicate_places'])) $parts[] = "<span class=\"label label-danger\">duplicate places</span>";
	if (!empty($issues['mini_bos_mismatch'])) $parts[] = "<span class=\"label label-info\">".$issues['mini_bos_mismatch']." Mini-BOS</span>";
	if ((empty($parts)) && (empty($drafts))) return "<span class=\"text-muted small\">No issues</span>";
	if (empty($parts)) return "";
	return implode(" ", $parts);
}

// Deliberately separate from the issue chips above - a draft in progress
// gets its own distinct chip/wording (and is accounted for by
// eval_overview_render_issues_html()'s own $drafts param above, so "No
// issues" doesn't show alongside it), but blocks "Ready to Import" the same
// way a real issue would - see get_eval_overview_tables()'s has_issues
// calculation. Plain text, not a link - the lazy-loaded Entry Evaluations
// page can't reliably be jumped to a specific table's anchor (tried and
// reverted; the page's own background loading kept fighting the scroll
// position), so this no longer attempts it.
function eval_overview_render_drafts_html($drafts, $table_id, $detail_url) {
	if (empty($drafts)) return "";
	$word = ($drafts == 1) ? "draft" : "drafts";
	return "<span class=\"label label-default\" title=\"Judge(s) still working on a draft scoresheet for this table - not yet submitted.\">".(int)$drafts." ".$word." in progress</span>";
}

function eval_overview_status_badge($status, $status_labels) {
	$map = array(
		"in_progress" => "default",
		"issues" => "warning",
		"ready" => "success",
		"imported" => "primary"
	);
	$cls = (isset($map[$status])) ? $map[$status] : "label-default";
	$label = (isset($status_labels[$status])) ? $status_labels[$status] : $status;
	if ($cls == "warning") $icon = "fa-exclamation-circle";
	elseif ($cls == "success") $icon = "fa-check-circle";
	elseif ($cls == "primary") $icon = "fa-floppy-disk";
	else $icon = "fa-clock";
	return "<span class=\"eval-overview-status-badge\"><i class=\"fa fa-fw ".$icon." text-".$cls."\"></i> <span class=\"label label-".$cls."\">".h($label)."</span></span>";
}

?>

<!-- Defines the shared import_scores() helper this page's own script below
     calls into (see the #import-scores click handler) - every other admin
     page that uses the Import Score Data modal loads this the same way. -->
<script src="<?php echo $js_url; ?>admin_ajax.min.js"></script>

<style>
.eval-overview-table-card { margin-bottom: 15px; }
.eval-overview-table-card .panel-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
.eval-overview-progress { margin: 10px 0 5px 0; }
.eval-overview-progress .progress { margin-bottom: 5px; height: 22px; }
.eval-overview-progress .progress-bar { line-height: 22px; font-size: 12px; }
.eval-overview-actions { margin-top: 10px; }
.eval-overview-meta { margin-top: 5px; }
#eval-overview-sync-icon.hidden { display: none !important; }
</style>

<div class="bcoem-admin-element hidden-print">
	<div class="btn-group" role="group">
		<a role="button" class="btn btn-default" href="<?php echo $detail_url; ?>"><i class="fa fa-list"></i> Administration: Entry Evaluations</a>
		<button type="button" class="btn btn-default" id="eval-overview-refresh-now"><i class="fa fa-refresh" id="eval-overview-sync-icon"></i> Update Now</button>
	</div>
	<span style="margin-left:10px;"><i id="eval-overview-refresh-now-status" class="fa fa-lg fa-check text-success"></i> <span id="eval-overview-refresh-now-status-msg" class="text-success small">Updated at <?php echo getTimeZoneDateTime($_SESSION['prefsTimeZone'], time(), $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time"); ?></span> <span style="margin-left:10px;" class="text-muted small">Table status refreshes automatically every 2 minutes.</span></span>
</div>

<?php include (EVALS.'import_scores.eval.php'); ?>

<?php if ($session_count > 0) { ?>
<div class="bcoem-admin-element hidden-print" style="margin-bottom:15px;">
	<form class="form-inline" method="get" action="<?php echo $base_url; ?>index.php">
		<input type="hidden" name="section" value="admin">
		<input type="hidden" name="go" value="evaluation">
		<input type="hidden" name="action" value="overview">
		<div class="form-group">
			<label for="judging-session-filter" style="margin-right:8px;">Judging Session</label>
			<select id="judging-session-filter" name="session" class="form-control" onchange="this.form.submit();">
				<?php foreach ($overview_sessions as $sess) {
					$opt_label = $sess['judgingLocName']." (".getTimeZoneDateTime($_SESSION['prefsTimeZone'], $sess['judgingDate'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time").")";
					$selected = ((!$overview_view_all) && ((int)$sess['id'] == $overview_session_id)) ? " selected" : "";
					echo "<option value=\"".$sess['id']."\"".$selected.">".h($opt_label)."</option>";
				} ?>
				<option value="all"<?php if ($overview_view_all) echo " selected"; ?>>All Sessions</option>
			</select>
		</div>
	</form>
</div>
<?php } ?>

<?php if ($session_count == 0) { ?>
	<div class="alert alert-warning">
		<p><i class="fa fa-exclamation-circle"></i> No judging sessions have been defined yet.</p>
	</div>
<?php } elseif ($overview_total_tables == 0) { ?>
	<div class="alert alert-warning">
		<p><i class="fa fa-exclamation-circle"></i> No tables are assigned to <?php echo $overview_view_all ? "any judging session" : "this judging session"; ?>.</p>
	</div>
<?php } else { ?>

<?php foreach ($overview_sections as $overview_section) { ?>

<?php if ($overview_view_all) { ?>
<h4><?php echo h($overview_section['label']); ?></h4>
<?php } ?>

<div id="eval-overview-tables-<?php echo $overview_section['session_id']; ?>" class="row eval-overview-tables">
<?php foreach ($overview_section['tables'] as $tbl) {
	$bar_class = "progress-bar-info";
	if ($tbl['status'] == "issues") $bar_class = "progress-bar-warning";
	elseif ($tbl['status'] == "ready") $bar_class = "progress-bar-success";
	elseif ($tbl['status'] == "imported") $bar_class = "progress-bar-primary";
?>
	<div class="col-lg-4 col-md-6 col-sm-12">
	<div class="panel panel-default eval-overview-table-card" id="eval-overview-table-<?php echo $tbl['table_id']; ?>" data-table-id="<?php echo $tbl['table_id']; ?>">
		<div class="panel-heading">
			<div>
				<strong><?php echo $label_table; ?> <?php echo h($tbl['table_label']); ?></strong>
			</div>
			<div class="eval-overview-count">
				<span class="eval-overview-scored"><?php echo (int)$tbl['scored']; ?></span>
				/
				<span class="eval-overview-entries"><?php echo (int)$tbl['entries']; ?></span>
			</div>
		</div>
		<div class="panel-body">
			<div>
				<span class="eval-overview-status"><?php echo eval_overview_status_badge($tbl['status'], $status_labels); ?></span>
			</div>
			<div class="eval-overview-progress">
				<div class="progress">
					<div class="progress-bar <?php echo $bar_class; ?> eval-overview-bar" role="progressbar" aria-valuenow="<?php echo (int)$tbl['percent']; ?>" aria-valuemin="0" aria-valuemax="100" style="width: <?php echo (int)$tbl['percent']; ?>%;">
						<span class="eval-overview-percent"><?php echo (int)$tbl['percent']; ?>%</span>
					</div>
				</div>
			</div>
			<div class="eval-overview-issues"><?php echo eval_overview_render_issues_html($tbl['issues'], $tbl['drafts']); ?> <?php echo eval_overview_render_drafts_html($tbl['drafts'], $tbl['table_id'], $detail_url); ?></div>
			<div class="eval-overview-meta small text-muted">
				<span class="eval-overview-imported-count"><?php echo (int)$tbl['imported']; ?></span> scores already imported
			</div>
			<div class="eval-overview-actions">
				<a class="btn btn-default btn-sm" href="<?php echo $detail_url; ?>"><i class="fa fa-list"></i> View Details</a>
				<?php if (!empty($tbl['import_ready'])) { ?>
				<button type="button" class="btn btn-success btn-sm import-scores-scoped-btn eval-overview-import-btn" data-toggle="modal" data-target="#eval-import-modal" data-scope="table" data-table-id="<?php echo $tbl['table_id']; ?>" data-table-label="<?php echo h($tbl['table_label']); ?>"><i class="fa fa-file-import"></i> Import This Table</button>
				<?php } else { ?>
				<button type="button" class="btn btn-default btn-sm eval-overview-import-btn" disabled title="Import is available when the table is complete and has no issues."><i class="fa fa-file-import"></i> Import This Table</button>
				<?php } ?>
			</div>
		</div>
	</div>
	</div>
<?php } ?>
</div>

<?php } // end foreach ($overview_sections as $overview_section) ?>

<?php } ?>

<script type="text/javascript">
(function() {
	var ajax_url = <?php echo json_encode($ajax_url); ?>;
	var sessionId = <?php echo $overview_view_all ? json_encode("all") : (int)$overview_session_id; ?>;
	var pollMs = 120000; // matches this codebase's other polling conventions (e.g. admin/sidebar.admin.php's entry/eval counters) - paired with the manual "Update Now" button above for anyone who wants a fresher read sooner.
	var pollTimer = null;
	var pollingPaused = false;
	var requestInFlight = false;

	var statusLabels = <?php echo json_encode($status_labels); ?>;
	var detailBaseUrl = <?php echo json_encode(html_entity_decode($detail_url, ENT_QUOTES, "UTF-8")); ?>;

	// Viewing "All Sessions" - the unscoped Import Score Data button should
	// mean the whole competition, not any one session.
	var evalImportSessionId = <?php echo ((!$overview_view_all) && ($overview_session_id > 0)) ? json_encode((string)$overview_session_id) : "null"; ?>;
	var evalImportSessionLabel = <?php echo json_encode($overview_session_label); ?>;
	var evalImportScope = evalImportSessionId ? 'session' : 'all';
	var evalImportTableId = null;

	function escapeHtml(str) {
		return $("<div/>").text(str == null ? "" : String(str)).html();
	}

	// Kept in exact lockstep with eval_overview_status_badge() (PHP) below -
	// this is what redraws the badge after every 30s AJAX refresh, so any
	// markup/icon change made there needs the same change made here too.
	function statusBadge(status) {
		var map = { in_progress: "default", issues: "warning", ready: "success", imported: "primary" };
		var cls = map[status] || "default";
		var label = statusLabels[status] || status;
		var icon;
		if (cls === "warning") icon = "fa-exclamation-circle";
		else if (cls === "success") icon = "fa-check-circle";
		else if (cls === "primary") icon = "fa-floppy-disk";
		else icon = "fa-clock";
		return '<span class="eval-overview-status-badge"><i class="fa fa-fw ' + icon + ' text-' + cls + '"></i> <span class="label label-' + cls + '">' + escapeHtml(label) + '</span></span>';
	}

	function barClass(status) {
		if (status === "issues") return "progress-bar-warning";
		if (status === "ready") return "progress-bar-success";
		if (status === "imported") return "progress-bar-primary";
		return "progress-bar-info";
	}

	// drafts param mirrors eval_overview_render_issues_html() (PHP) - only
	// shows "No issues" when there's genuinely nothing to report, not when a
	// draft is the only reason this table isn't "Ready to Import".
	function issuesHtml(issues, drafts) {
		var parts = [];
		if (issues.score_disparity) parts.push('<span class="label label-warning">' + issues.score_disparity + ' score range</span>');
		if (issues.single_eval) parts.push('<span class="label label-warning">' + issues.single_eval + ' single eval</span>');
		if (issues.duplicate_judge_evals) parts.push('<span class="label label-warning">' + issues.duplicate_judge_evals + ' duplicate eval</span>');
		if (issues.duplicate_places) parts.push('<span class="label label-danger">duplicate places</span>');
		if (issues.mini_bos_mismatch) parts.push('<span class="label label-info">' + issues.mini_bos_mismatch + ' Mini-BOS</span>');
		if ((!parts.length) && (!drafts)) return '<span class="text-muted small">No issues</span>';
		return parts.join(" ");
	}

	// Kept in lockstep with eval_overview_render_drafts_html() (PHP) - plain
	// text, not a link; see that function's comment for why.
	function draftsHtml(tbl) {
		if (!tbl.drafts) return "";
		var word = (tbl.drafts === 1) ? "draft" : "drafts";
		return '<span class="label label-default" title="Judge(s) still working on a draft scoresheet for this table - not yet submitted.">' + tbl.drafts + ' ' + word + ' in progress</span>';
	}

	function importButtonHtml(tbl) {
		if (parseInt(tbl.import_ready, 10) === 1) {
			return '<button type="button" class="btn btn-success btn-sm import-scores-scoped-btn eval-overview-import-btn" data-toggle="modal" data-target="#eval-import-modal" data-scope="table" data-table-id="' + tbl.table_id + '" data-table-label="' + escapeHtml(tbl.table_label) + '"><i class="fa fa-file-import"></i> Import This Table</button>';
		}
		return '<button type="button" class="btn btn-default btn-sm eval-overview-import-btn" disabled title="Import is available when the table is complete and has no issues."><i class="fa fa-file-import"></i> Import This Table</button>';
	}

	function updateTableCard(tbl) {
		var $card = $("#eval-overview-table-" + tbl.table_id);
		if (!$card.length) return;

		$card.find(".eval-overview-status").html(statusBadge(tbl.status));
		$card.find(".eval-overview-scored").text(tbl.scored);
		$card.find(".eval-overview-entries").text(tbl.entries);
		$card.find(".eval-overview-imported-count").text(tbl.imported);
		$card.find(".eval-overview-issues").html(issuesHtml(tbl.issues, tbl.drafts) + " " + draftsHtml(tbl));

		var $bar = $card.find(".eval-overview-bar");
		$bar.attr("class", "progress-bar " + barClass(tbl.status) + " eval-overview-bar");
		$bar.css("width", tbl.percent + "%").attr("aria-valuenow", tbl.percent);
		$card.find(".eval-overview-percent").text(tbl.percent + "%");

		var $actions = $card.find(".eval-overview-actions");
		$actions.html(
			'<a class="btn btn-default btn-sm" href="' + detailBaseUrl + '"><i class="fa fa-list"></i> View Details</a> ' +
			importButtonHtml(tbl)
		);
	}

	function setSyncing(on) {
		var $icon = $("#eval-overview-sync-icon");
		if (on) $icon.addClass("fa-spin");
		else $icon.removeClass("fa-spin");
	}

	function refreshOverview(force) {
		if (!sessionId) return;
		if (requestInFlight) return;
		if (pollingPaused && !force) return;

		requestInFlight = true;
		setSyncing(true);

		$.getJSON(ajax_url + "eval_overview_status.ajax.php", { session_id: sessionId })
			.done(function(data) {
				if (!data || !data.success) {
					generic_failure("eval-overview-refresh-now", 0, "Update failed - please try again.");
					return;
				}
				if ($.isArray(data.tables)) {
					$.each(data.tables, function(i, tbl) { updateTableCard(tbl); });
				}
				generic_success("eval-overview-refresh-now", 0, "Updated at " + (data.updated || ""));
			})
			.fail(function() {
				generic_failure("eval-overview-refresh-now", 0, "Update failed - please check your connection and try again.");
			})
			.always(function() {
				requestInFlight = false;
				setSyncing(false);
			});
	}

	function startPolling() {
		if (pollTimer) clearInterval(pollTimer);
		if (!sessionId) return;
		pollTimer = setInterval(function() { refreshOverview(false); }, pollMs);
	}

	$(document).ready(function() {
		$("#eval-overview-refresh-now").on("click", function(e) {
			e.preventDefault();
			refreshOverview(true);
		});

		$('#eval-import-modal').on('show.bs.modal', function(event) {
			pollingPaused = true;
			var $trigger = $(event.relatedTarget);
			var scopeText = "";

			if (($trigger.length) && ($trigger.data('scope') == 'table')) {
				evalImportScope = 'table';
				evalImportTableId = $trigger.data('table-id');
				scopeText = 'Table ' + $trigger.data('table-label') + ' only';
			}
			else {
				evalImportTableId = null;
				if (evalImportSessionId) {
					evalImportScope = 'session';
					scopeText = evalImportSessionLabel;
				}
				else evalImportScope = 'all';
			}

			if (scopeText) {
				$('#eval-import-modal-scope').text(scopeText);
				$('#eval-import-modal-scope-wrap').show();
			}
			else {
				$('#eval-import-modal-scope-wrap').hide();
			}
		});

		$('#eval-import-modal').on('hidden.bs.modal', function() {
			pollingPaused = false;
		});

		// The real import logic (including the full discrepancy table, HM
		// relabeling, cross-links, etc.) already lives in the shared
		// import_scores() helper (js_includes/admin_ajax.min.js), used
		// as-is by Manage Scores/Manage Entry Evaluations/Manage Tables -
		// reuse it here too instead of a second, divergent implementation.
		// Its own $(document).ready() already binds a parameterless click
		// handler to #import-scores; override that with one that also
		// passes this card's/session's scope, then resumes polling once
		// the shared function's own success/error branch finishes.
		$('#import-scores').off('click').on('click', function() {
			pollingPaused = true;

			// admin_ajax.min.js's own default click handler (unbound above so this
			// override can pass table/session scoping through) is what normally
			// un-hides this status area and sets its "Loading..." state before
			// calling import_scores() - that function itself never calls .show()
			// on it, only toggles its class/text, so skipping this step means the
			// result never becomes visible even though the import still runs.
			$("#score-import-status").hide();
			$("#import-scores-status-div").show();
			$("#import-scores-status").html("Loading...");
			$("#import-scores-status-div").attr("class", "alert alert-grey");
			$("#import-scores-status-icon").attr("class", "fa fa-cog fa-spin text-grey");
			$("#import-scores-status").attr("class", "text-grey small");

			var extra_params = {};
			if ((evalImportScope == 'table') && (evalImportTableId)) extra_params.table_id = evalImportTableId;
			else if ((evalImportScope == 'session') && (evalImportSessionId)) extra_params.session_id = evalImportSessionId;

			import_scores(base_url, ajax_url, section, extra_params, function() {
				pollingPaused = false;
				refreshOverview(true);
			});
		});

		startPolling();
	});
})();
</script>
