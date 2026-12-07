<?php

/**
 * Admin: Entrant/Category Placement Tracker
 * Search-and-select entrants or categories and monitor Best of Show
 * placement/judging status with live AJAX updates.
 * Ported from the brewcompetitiononlineentry-plus fork's
 * eval/entrant_tracker.eval.php - Session mode was not ported (see
 * lib/eval_entrant_tracker.lib.php's file header for why), and the
 * "Gold Conflict"/"BoS Pull"/"Clear"/"Judging Incomplete" labels were
 * renamed/redesigned after review found them inaccurate or ambiguous
 * against real competition data.
 * Access gated the same way as Overview/Judge View - the router
 * (index.legacy.php) only includes this file for an already-admin-level
 * session with prefsEvalAdminTools on.
 */

include_once (LIB.'eval_entrant_tracker.lib.php');

$uids_raw = (isset($_GET['uids'])) ? sterilize($_GET['uids']) : "";
$selected_uids = eval_entrant_tracker_normalize_uids($uids_raw);
$cids_raw = (isset($_GET['cids'])) ? sterilize($_GET['cids']) : "";
$selected_cids = eval_entrant_tracker_normalize_category_ids($cids_raw);
$selected_mode = "entrant";
if (isset($_GET['mode'])) {
	$selected_mode = strtolower(trim((string)sterilize($_GET['mode'])));
	if (($selected_mode !== "entrant") && ($selected_mode !== "category")) $selected_mode = "entrant";
}

// Row-level status badge text (per entrant/category panel heading).
$status_labels = array(
	"clear" => "No Action Needed",
	"pending" => "Awaiting Scores",
	"has_place" => "Placed",
	"bos_pull" => "BOS Pull Eligible",
	"gold" => "Gold"
);

// Hover-legend text for the row-level status badges above.
$status_legend = array(
	"clear" => "Every entry for this entrant/category is fully scored and none received a place. Nothing further to review for Best of Show.",
	"pending" => "At least one entry has not yet received an official score from Import Scores.",
	"has_place" => "At least one entry has an official or pending place, but no Gold.",
	"bos_pull" => "At least one entry is eligible to be pulled for Best of Show judging, but did not place 1st.",
	"gold" => "At least one entry was awarded 1st place."
);

$progress_labels = array(
	"not_started" => "Not started",
	"in_progress" => "In progress",
	"awaiting_place" => "Awaiting place",
	"placed_pending" => "Place pending import",
	"complete_no_place" => "Complete - no place",
	"placed_official" => "Official place"
);

// Summary bar hover-legend text - explains exactly what each count measures,
// since "Gold Conflict"/"Clear"/"Judging Incomplete" were all found to be
// ambiguous or inaccurate on review (see the Plus-Integration tracker doc).
$summary_legend = array(
	"selected" => "Number of entrants/categories currently selected for tracking below.",
	"gold" => "Has at least one entry awarded 1st place.",
	"pending" => "Has at least one entry that has not yet received an official score from Import Scores.",
	"clear" => "Every entry is fully scored and none received a place - nothing further to review for Best of Show.",
	"bos_pull" => "Entries eligible to be pulled for Best of Show, broken out by style type and that style type's BOS Pull Method (e.g. 1st Place Only). Counted per entry, independently of the Gold/Awaiting Scores/No Action status above - an entry counts here even when its entrant/category also has a Gold."
);

?>

<style>
.eval-tracker-search-wrap { position: relative; }
.eval-tracker-search-results {
	position: absolute;
	z-index: 1000;
	top: 100%;
	left: 0;
	right: 0;
	background: #fff;
	border: 1px solid #ccc;
	border-top: 0;
	border-radius: 0 0 4px 4px;
	box-shadow: 0 3px 8px rgba(0, 0, 0, 0.08);
	max-height: 280px;
	overflow-y: auto;
	display: none;
}
.eval-tracker-search-result {
	display: block;
	padding: 9px 12px;
	border-bottom: 1px solid #eee;
	color: #333;
	text-decoration: none;
}
.eval-tracker-search-result:hover,
.eval-tracker-search-result:focus {
	background: #f9f9f9;
	text-decoration: none;
}
.eval-tracker-search-result:last-child { border-bottom: 0; }
.eval-tracker-search-result .small { margin-top: 2px; }
.eval-tracker-mode-group { display: block; margin-bottom: 18px; }
.eval-tracker-search-label { display: block; margin-top: 4px; margin-bottom: 5px; font-weight: 600; }
.eval-tracker-selected-wrap { margin-top: 5px; margin-bottom: 0; }
.eval-tracker-chip {
	display: inline-block;
	margin: 0 6px 6px 0;
	padding: 4px 8px;
	font-size: 11px;
	font-weight: normal;
}
.eval-tracker-chip .chip-label {
	color: inherit;
	cursor: pointer;
	text-decoration: none;
}
.eval-tracker-chip .chip-label:hover,
.eval-tracker-chip .chip-label:focus { color: inherit; text-decoration: underline; }
.eval-tracker-chip .remove-chip {
	margin-left: 6px;
	color: #777;
	cursor: pointer;
	text-decoration: none;
}
.eval-tracker-chip .remove-chip:hover { color: #333; }
.eval-tracker-panel { margin-bottom: 12px; }
.eval-tracker-panel .panel-heading { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.eval-tracker-panel-title { display: flex; align-items: center; gap: 8px; min-width: 0; }
.eval-tracker-panel-controls { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
.eval-tracker-drag-handle {
	cursor: grab;
	color: #999;
	padding: 2px 4px;
	line-height: 1;
}
.eval-tracker-drag-handle:hover,
.eval-tracker-drag-handle:focus { color: #555; outline: none; }
.eval-tracker-drag-handle:active { cursor: grabbing; }
.eval-tracker-reorder-btns { display: inline-flex; gap: 2px; }
.eval-tracker-reorder-btns .btn {
	padding: 1px 5px;
	line-height: 1.2;
	color: #777;
}
.eval-tracker-reorder-btns .btn[disabled] { opacity: 0.35; }
.eval-tracker-panel.is-dragging { opacity: 0.45; }
.eval-tracker-panel.drag-over-before {
	box-shadow: inset 0 3px 0 0 #5bc0de;
}
.eval-tracker-panel.drag-over-after {
	box-shadow: inset 0 -3px 0 0 #5bc0de;
}
.eval-tracker-reorder-hint { margin: 0 0 10px 0; }
.eval-tracker-table th, .eval-tracker-table td { vertical-align: middle !important; }
.eval-tracker-source { white-space: nowrap; }
.eval-tracker-empty { margin-top: 15px; }
.eval-tracker-actions .btn { margin-right: 8px; margin-bottom: 8px; }
.eval-tracker-summary { margin: 0; line-height: 1.6; }
.eval-tracker-summary-label { cursor: help; border-bottom: 1px dotted #999; }
.eval-tracker-status-text { font-size: 12px; white-space: nowrap; cursor: help; border-bottom: 1px dotted transparent; }
.eval-tracker-bos-breakdown { margin-top: 6px; }
.eval-tracker-bos-breakdown .label {
	margin: 0 4px 4px 0;
	cursor: help;
	font-size: 13px;
	font-weight: normal;
	padding: 4px 6px;
}
</style>

<a name="top"></a>
<div class="bcoem-admin-element hidden-print eval-tracker-actions">
	<a role="button" class="btn btn-default" href="<?php echo $base_url; ?>index.php?section=admin&amp;go=judging_scores_bos"><span class="fa fa-chevron-circle-left"></span> Manage BOS Entries and Places</a>
	<button type="button" class="btn btn-default" id="eval-entrant-tracker-refresh"><i class="fa fa-refresh" id="eval-entrant-tracker-sync-icon"></i> Update Now</button>
</div>

<div class="bcoem-admin-element">
	<div class="panel panel-default">
		<div class="panel-body">
			<div class="row">
				<div class="col-sm-6">
					<div class="btn-group btn-group-sm eval-tracker-mode-group" role="group" aria-label="Tracker mode">
						<button type="button" class="btn btn-default eval-tracker-mode-btn" data-mode="entrant">Entrants</button>
						<button type="button" class="btn btn-default eval-tracker-mode-btn" data-mode="category">Categories</button>
					</div>
				</div>
				<div class="col-sm-6 text-right">
					<p class="small text-muted eval-tracker-summary">
						<span class="eval-tracker-summary-label" data-toggle="tooltip" title="<?php echo h($summary_legend['selected']); ?>">Selected</span>: <strong id="eval-tracker-selected-count">0</strong>
						&nbsp;|&nbsp;
						<span class="eval-tracker-summary-label" data-toggle="tooltip" title="<?php echo h($summary_legend['gold']); ?>">Gold</span>: <strong id="eval-tracker-gold-count">0</strong>
						&nbsp;|&nbsp;
						<span class="eval-tracker-summary-label" data-toggle="tooltip" title="<?php echo h($summary_legend['pending']); ?>">Awaiting Scores</span>: <strong id="eval-tracker-pending-count">0</strong>
						&nbsp;|&nbsp;
						<span class="eval-tracker-summary-label" data-toggle="tooltip" title="<?php echo h($summary_legend['clear']); ?>">No Action Needed</span>: <strong id="eval-tracker-clear-count">0</strong>
					</p>
					<p class="small text-muted eval-tracker-summary eval-tracker-bos-breakdown">
						<span class="eval-tracker-summary-label" data-toggle="tooltip" title="<?php echo h($summary_legend['bos_pull']); ?>">BOS Pull</span>:
						<span id="eval-tracker-bos-breakdown-body">&mdash;</span>
					</p>
				</div>
			</div>
			<label for="eval-entrant-search" class="eval-tracker-search-label" id="eval-tracker-search-label">Search Entrants</label>
			<div class="eval-tracker-search-wrap">
				<input type="text" id="eval-entrant-search" class="form-control" autocomplete="off" placeholder="Type at least 2 letters to search entrants...">
				<div id="eval-entrant-search-results" class="eval-tracker-search-results"></div>
			</div>
			<p class="help-block" id="eval-tracker-help-text">Select entrants to track; results update every 30 seconds.</p>
			<hr style="margin:10px 0;">
			<div class="eval-tracker-selected-wrap">
				<div id="eval-tracker-selected-chips"></div>
				<button type="button" class="btn btn-link btn-sm" id="eval-tracker-clear-all" style="padding-left:0;">Clear All</button>
			</div>
		</div>
	</div>
</div>

<p class="text-muted small">
	<span>Updated:</span>
	<span id="eval-tracker-updated"><?php echo getTimeZoneDateTime($_SESSION['prefsTimeZone'], time(), $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time"); ?></span>
	<span class="text-muted"> (refreshes automatically every 30 seconds)</span>
</p>

<div id="eval-tracker-empty-state" class="alert alert-info eval-tracker-empty">
	<p><i class="fa fa-info-circle"></i> <span id="eval-tracker-empty-text">Search and add entrants to start tracking placements.</span></p>
</div>

<div id="eval-tracker-entrants"></div>

<script type="text/javascript">
(function() {
	var ajaxUrl = <?php echo json_encode($ajax_url); ?>;
	var styleSetSeparator = <?php echo json_encode((isset($_SESSION['style_set_display_separator'])) ? $_SESSION['style_set_display_separator'] : ""); ?>;
	var statusLabels = <?php echo json_encode($status_labels); ?>;
	var statusLegend = <?php echo json_encode($status_legend); ?>;
	var progressLabels = <?php echo json_encode($progress_labels); ?>;
	var selectedEntrantsFromUrl = <?php echo json_encode($selected_uids); ?>;
	var selectedCategoriesFromUrl = <?php echo json_encode($selected_cids); ?>;
	var selectedModeFromUrl = <?php echo json_encode($selected_mode); ?>;
	var selectedByMode = { entrant: [], category: [] };
	var selectedMetaByMode = { entrant: {}, category: {} };
	var lastEntrants = [];
	var lastCounts = {};
	var currentMode = "entrant";
	var pollMs = 30000;
	var pollTimer = null;
	var searchTimer = null;
	var requestInFlight = false;
	var searchInFlight = false;
	var searchRequestId = 0;
	var panelDragAllowed = false;
	var panelDragId = null;
	var storageKeys = {
		entrant: "evalEntrantTrackerSelectedEntrants",
		category: "evalEntrantTrackerSelectedCategories"
	};

	var modeText = {
		entrant: { searchLabel: "Search Entrants", placeholder: "Type at least 2 letters to search entrants...", help: "Select entrants to track; results update every 30 seconds.", empty: "Search and add entrants to start tracking placements." },
		category: { searchLabel: "Search Categories", placeholder: "Type at least 2 letters to search categories...", help: "Select categories to track; results update every 30 seconds.", empty: "Search and add categories to start tracking placements." }
	};

	function escapeHtml(str) {
		return $("<div/>").text(str == null ? "" : String(str)).html();
	}

	function entryIsComplete(entry) {
		var progress = entry.progress || "";
		if (progress === "complete_no_place" || progress === "placed_official") return true;
		if (parseInt(entry.has_official_score, 10) === 1) return true;
		return false;
	}

	function scoresheetLinkHtml(entry) {
		var eid = parseInt(entry.eid, 10) || 0;
		if (!eid) return "";
		if (!entryIsComplete(entry)) return "";
		if ((parseInt(entry.eval_count, 10) || 0) <= 0) return "";
		var href = <?php echo json_encode($base_url); ?> + "includes/output.inc.php?section=evaluation&go=default&view=all&id=" + eid;
		return '<a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="' + href + '" title="View or print judges\' scoresheets"><i class="fa fa-lg fa-file-text"><\/i><\/a>';
	}

	function normalizeIdArray(raw) {
		var out = [];
		var seen = {};
		if (!$.isArray(raw)) return out;
		$.each(raw, function(i, value) {
			var token = $.trim(String(value || ""));
			if (!token) return;
			if (!/^[A-Za-z0-9_-]+$/.test(token)) return;
			if (seen[token]) return;
			seen[token] = true;
			out.push(token);
		});
		return out;
	}

	function selectedIds() { return selectedByMode[currentMode] || []; }
	function selectedMeta() { return selectedMetaByMode[currentMode] || {}; }

	function orderEntrantsBySelection(entrants) {
		var byId = {};
		var ordered = [];
		var seen = {};
		$.each($.isArray(entrants) ? entrants : [], function(i, entrant) { byId[String(entrant.uid)] = entrant; });
		$.each(selectedIds(), function(i, id) {
			id = String(id);
			if (!byId[id] || seen[id]) return;
			seen[id] = true;
			ordered.push(byId[id]);
		});
		$.each(entrants, function(i, entrant) {
			var id = String(entrant.uid);
			if (seen[id]) return;
			seen[id] = true;
			ordered.push(entrant);
		});
		return ordered;
	}

	function applySelectedOrder(ids) {
		selectedByMode[currentMode] = normalizeIdArray(ids);
		persistSelected();
		lastEntrants = orderEntrantsBySelection(lastEntrants);
		renderSelectedChips();
		renderEntrants(lastEntrants, lastCounts);
	}

	function moveSelectedId(id, direction) {
		id = String(id || "");
		var ids = selectedIds().slice();
		var idx = -1;
		$.each(ids, function(i, value) { if (String(value) === id) idx = i; });
		if (idx < 0) return;
		var swap = idx + direction;
		if (swap < 0 || swap >= ids.length) return;
		var tmp = ids[idx];
		ids[idx] = ids[swap];
		ids[swap] = tmp;
		applySelectedOrder(ids);
	}

	function moveSelectedIdBefore(fromId, beforeId) {
		fromId = String(fromId || ""); beforeId = String(beforeId || "");
		if (!fromId || !beforeId || fromId === beforeId) return;
		var ids = []; var fromFound = false;
		$.each(selectedIds(), function(i, value) {
			value = String(value);
			if (value === fromId) { fromFound = true; return; }
			ids.push(value);
		});
		if (!fromFound) return;
		var insertAt = ids.length;
		$.each(ids, function(i, value) { if (String(value) === beforeId) { insertAt = i; return false; } });
		ids.splice(insertAt, 0, fromId);
		applySelectedOrder(ids);
	}

	function moveSelectedIdAfter(fromId, afterId) {
		fromId = String(fromId || ""); afterId = String(afterId || "");
		if (!fromId || !afterId || fromId === afterId) return;
		var ids = []; var fromFound = false;
		$.each(selectedIds(), function(i, value) {
			value = String(value);
			if (value === fromId) { fromFound = true; return; }
			ids.push(value);
		});
		if (!fromFound) return;
		var insertAt = ids.length;
		$.each(ids, function(i, value) { if (String(value) === afterId) { insertAt = i + 1; return false; } });
		ids.splice(insertAt, 0, fromId);
		applySelectedOrder(ids);
	}

	function loadSelectedForMode(mode, fromUrl) {
		if (fromUrl && fromUrl.length) { selectedByMode[mode] = normalizeIdArray(fromUrl); return; }
		try {
			var stored = window.localStorage.getItem(storageKeys[mode]);
			if (!stored) return;
			selectedByMode[mode] = normalizeIdArray(JSON.parse(stored));
		}
		catch (e) {}
	}

	function loadSelected() {
		loadSelectedForMode("entrant", selectedEntrantsFromUrl);
		loadSelectedForMode("category", selectedCategoriesFromUrl);
		if ((selectedModeFromUrl === "entrant") || (selectedModeFromUrl === "category")) currentMode = selectedModeFromUrl;
	}

	function persistSelected() {
		try { window.localStorage.setItem(storageKeys.entrant, JSON.stringify(selectedByMode.entrant)); } catch (e) {}
		try { window.localStorage.setItem(storageKeys.category, JSON.stringify(selectedByMode.category)); } catch (e) {}
		try {
			if (window.history && window.history.replaceState && typeof window.URL === "function") {
				var url = new URL(window.location.href);
				if (selectedByMode.entrant.length) url.searchParams.set("uids", selectedByMode.entrant.join(",")); else url.searchParams.delete("uids");
				if (selectedByMode.category.length) url.searchParams.set("cids", selectedByMode.category.join(",")); else url.searchParams.delete("cids");
				url.searchParams.set("mode", currentMode);
				window.history.replaceState({}, "", url.toString());
			}
		}
		catch (e) {}
	}

	function updateModeUi() {
		$(".eval-tracker-mode-btn").removeClass("btn-primary").addClass("btn-default");
		$('.eval-tracker-mode-btn[data-mode="' + currentMode + '"]').removeClass("btn-default").addClass("btn-primary");
		var text = modeText[currentMode];
		$("#eval-tracker-search-label").text(text.searchLabel);
		$("#eval-entrant-search").attr("placeholder", text.placeholder);
		$("#eval-tracker-help-text").text(text.help);
		$("#eval-tracker-empty-text").text(text.empty);
	}

	function statusTextClass(status) {
		if (status === "gold") return "text-danger";
		if (status === "bos_pull") return "text-warning";
		if (status === "pending") return "text-info";
		if (status === "has_place") return "text-primary";
		return "text-success";
	}

	function placeCellHtml(entry) {
		if (entry.place_display) return entry.place_display;
		if (entry.progress === "complete_no_place") return '<span class="text-success">No place<\/span>';
		if (entry.progress === "awaiting_place") return '<span class="text-warning">Awaiting place<\/span>';
		if (entry.progress === "in_progress") return '<span class="text-info">In progress<\/span>';
		return '<span class="text-muted">Not started<\/span>';
	}

	function placeSourceLabel(source) {
		// "none" means there's no place to attribute a source to at all - the
		// Place column already says so ("No place"/"Awaiting place"/etc.), so
		// leave this cell blank rather than repeating that as a confusing
		// "None" (which reads like a missing score/table, not "no place yet").
		if (source === "official") return "Official";
		if (source === "eval") return "Pending Eval";
		return "";
	}

	function renderSelectedChips() {
		var html = "";
		var ids = selectedIds();
		var meta = selectedMeta();
		$.each(ids, function(i, id) {
			var fallback = (currentMode === "category") ? ("Category " + id) : ("Entrant #" + id);
			var label = meta[id] ? meta[id] : fallback;
			html += '<span class="btn btn-default btn-xs eval-tracker-chip" data-id="' + escapeHtml(id) + '">' +
				'<a href="#eval-tracker-entrant-' + escapeHtml(id) + '" class="chip-label" data-scroll-id="' + escapeHtml(id) + '" title="Jump to this card">' + escapeHtml(label) + '<\/a>' +
				' <a href="#" class="remove-chip" data-remove-id="' + escapeHtml(id) + '" title="Remove"><span class="fa fa-times"><\/span><\/a><\/span>';
		});
		$("#eval-tracker-selected-chips").html(html);
		$("#eval-tracker-clear-all").toggle(ids.length > 0);
	}

	function renderBosBreakdown(breakdown) {
		if (!breakdown || !breakdown.length) {
			$("#eval-tracker-bos-breakdown-body").html('<span class="text-muted">0<\/span>');
			return;
		}
		var html = "";
		$.each(breakdown, function(i, row) {
			var methodText = (parseInt(row.method, 10) === 1) ? "1st Place Only" : ("1st-" + row.method + " Place");
			html += '<span class="label label-default" data-toggle="tooltip" title="' + escapeHtml(row.name) + ' (' + escapeHtml(methodText) + ')">' + escapeHtml(row.name) + ': ' + row.count + '<\/span>';
		});
		$("#eval-tracker-bos-breakdown-body").html(html);
		try { $('[data-toggle="tooltip"]', "#eval-tracker-bos-breakdown-body").tooltip(); } catch (e) {}
	}

	function renderEntrants(entrants, counts) {
		var ids = selectedIds();
		var isCategoryMode = (currentMode === "category");
		var canReorder = ids.length > 1;
		entrants = orderEntrantsBySelection(entrants);
		$("#eval-tracker-selected-count").text(ids.length || 0);
		$("#eval-tracker-gold-count").text(counts.gold || 0);
		$("#eval-tracker-pending-count").text(counts.pending || 0);
		$("#eval-tracker-clear-count").text(counts.clear || 0);

		if (!ids.length) {
			$("#eval-tracker-empty-state").show();
			$("#eval-tracker-entrants").html("");
			return;
		}

		$("#eval-tracker-empty-state").hide();

		var html = "";
		if (canReorder) html += '<p class="small text-muted eval-tracker-reorder-hint"><i class="fa fa-arrows-v"><\/i> Drag the grip, or use the arrows, to rearrange tracked items.<\/p>';
		$.each(entrants, function(i, entrant) {
			var entrantId = String(entrant.uid);
			selectedMetaByMode[currentMode][entrantId] = entrant.name;
			var club = (entrant.club && !isCategoryMode) ? (' <small class="text-muted">(' + escapeHtml(entrant.club) + ')<\/small>') : "";
			var judgeFlag = (entrant.is_judge && !isCategoryMode) ? ' <small class="text-muted">(Judge)<\/small>' : "";
			html += '<div class="panel panel-default eval-tracker-panel" id="eval-tracker-entrant-' + escapeHtml(entrantId) + '" data-id="' + escapeHtml(entrantId) + '"' + (canReorder ? ' draggable="true"' : '') + '>';
			html += '<div class="panel-heading">';
			html += '<div class="eval-tracker-panel-title">';
			if (canReorder) html += '<span class="eval-tracker-drag-handle" title="Drag to reorder" aria-label="Drag to reorder"><i class="fa fa-arrows-up-down-left-right"><\/i><\/span>';
			html += '<div><strong>' + escapeHtml(entrant.name) + '<\/strong>' + club + judgeFlag + '<\/div>';
			html += '<\/div>';
			html += '<div class="eval-tracker-panel-controls">';
			if (canReorder) {
				html += '<span class="eval-tracker-reorder-btns">';
				html += '<button type="button" class="btn btn-default btn-xs eval-tracker-move-up" data-id="' + escapeHtml(entrantId) + '" title="Move up"' + (i === 0 ? ' disabled' : '') + '><i class="fa fa-chevron-up"><\/i><\/button>';
				html += '<button type="button" class="btn btn-default btn-xs eval-tracker-move-down" data-id="' + escapeHtml(entrantId) + '" title="Move down"' + (i === entrants.length - 1 ? ' disabled' : '') + '><i class="fa fa-chevron-down"><\/i><\/button>';
				html += '<\/span>';
			}
			html += '<small class="eval-tracker-status-text ' + statusTextClass(entrant.status) + '" data-toggle="tooltip" title="' + escapeHtml(statusLegend[entrant.status] || "") + '">' + escapeHtml(statusLabels[entrant.status] || entrant.status) + '<\/small>';
			html += '<\/div><\/div>';
			html += '<div class="panel-body">';
			html += '<p class="small text-muted">' +
				entrant.placed_count + ' / ' + entrant.entry_count + ' entries have places' +
				((parseInt(entrant.pending_count, 10) > 0) ? (' — ' + entrant.pending_count + ' still judging') : '') +
				'.<\/p>';
			if (!entrant.entries || !entrant.entries.length) {
				html += '<p class="text-muted">No received entries found.<\/p>';
			}
			else {
				html += '<div class="table-responsive"><table class="table table-condensed table-striped eval-tracker-table">';
				html += '<thead><tr>';
				if (isCategoryMode) {
					html += '<th width="7%">Entry #<\/th>';
					html += '<th width="7%">Judging #<\/th>';
					html += '<th width="10%">Entrant<\/th>';
					html += '<th width="18%" class="hidden-xs hidden-sm hidden-md">Entry Name<\/th>';
					html += '<th width="11%">Style<\/th>';
					html += '<th width="9%">Table<\/th>';
					html += '<th width="9%">Progress<\/th>';
					html += '<th width="5%" class="hidden-xs hidden-sm hidden-md">Evals<\/th>';
					html += '<th width="7%">Score<\/th>';
					html += '<th width="7%">Place<\/th>';
					html += '<th width="6%" class="hidden-xs hidden-sm hidden-md">Source<\/th>';
					html += '<th width="4%">Scoresheet<\/th>';
				}
				else {
					html += '<th width="8%">Entry #<\/th>';
					html += '<th width="8%">Judging #<\/th>';
					html += '<th width="18%" class="hidden-xs hidden-sm hidden-md">Entry Name<\/th>';
					html += '<th width="12%">Style<\/th>';
					html += '<th width="10%">Table<\/th>';
					html += '<th width="10%">Progress<\/th>';
					html += '<th width="6%" class="hidden-xs hidden-sm hidden-md">Evals<\/th>';
					html += '<th width="8%">Score<\/th>';
					html += '<th width="8%">Place<\/th>';
					html += '<th width="7%" class="hidden-xs hidden-sm hidden-md">Source<\/th>';
					html += '<th width="5%">Scoresheet<\/th>';
				}
				html += '<\/tr><\/thead><tbody>';
				$.each(entrant.entries, function(j, entry) {
					var styleLabel = entry.style ? entry.style : (entry.category + styleSetSeparator + entry.subcategory);
					var progressKey = entry.progress || "not_started";
					var progressLabel = progressLabels[progressKey] || progressKey;
					var entryNumber = ("000000" + (parseInt(entry.eid, 10) || 0)).slice(-6);
					var isProgressComplete = (parseInt(entry.progress_pending, 10) !== 1);
					var progressIconHtml = isProgressComplete
						? '<i class="fa fa-circle-check text-success" data-toggle="tooltip" title="' + escapeHtml(progressLabel) + '"><\/i>'
						: '<i class="fa fa-circle-xmark text-danger" data-toggle="tooltip" title="' + escapeHtml(progressLabel) + '"><\/i>';
					var scoreHtml = '<span class="text-muted">None<\/span>';
					if (entry.score !== null && entry.score !== undefined && entry.score !== "") {
						scoreHtml = escapeHtml(String(entry.score));
						if (entry.score_source === "eval") scoreHtml += ' <small class="text-muted">(consensus)<\/small>';
					}
					html += '<tr>';
					html += '<td>' + entryNumber + '<\/td>';
					html += '<td>' + escapeHtml(entry.judging_number || "") + '<\/td>';
					if (isCategoryMode) html += '<td>' + escapeHtml(entry.entrant_name || "") + '<\/td>';
					html += '<td class="hidden-xs hidden-sm hidden-md">' + escapeHtml(entry.entry_name || "") + '<\/td>';
					html += '<td>' + escapeHtml(styleLabel) + '<\/td>';
					html += '<td>' + escapeHtml(entry.table_label || "") + '<\/td>';
					html += '<td>' + progressIconHtml + '<\/td>';
					html += '<td class="hidden-xs hidden-sm hidden-md">' + (parseInt(entry.eval_count, 10) || 0) + '<\/td>';
					html += '<td>' + scoreHtml + '<\/td>';
					html += '<td>' + placeCellHtml(entry) + '<\/td>';
					html += '<td class="eval-tracker-source hidden-xs hidden-sm hidden-md">' + (placeSourceLabel(entry.place_source) ? escapeHtml(placeSourceLabel(entry.place_source)) : '<span class="text-muted">—<\/span>') + '<\/td>';
					html += '<td>' + (scoresheetLinkHtml(entry) || '<span class="text-muted">—<\/span>') + '<\/td>';
					html += '<\/tr>';
				});
				html += '<\/tbody><\/table><\/div>';
			}
			html += '<p class="small"><a href="#top"><i class="fa fa-xs fa-arrow-circle-up"><\/i> Top<\/a><\/p>';
			html += '<\/div><\/div>';
		});
		$("#eval-tracker-entrants").html(html);
		renderSelectedChips();
		try { $('[data-toggle="tooltip"]', "#eval-tracker-entrants").tooltip(); } catch (e) {}
	}

	function setSyncing(on) {
		var $icon = $("#eval-entrant-tracker-sync-icon");
		if (on) $icon.addClass("fa-spin"); else $icon.removeClass("fa-spin");
	}

	function refreshStatus(force) {
		var ids = selectedIds();
		if (!ids.length) {
			lastEntrants = [];
			lastCounts = { selected: 0, clear: 0, pending: 0, has_place: 0, gold: 0 };
			renderEntrants([], lastCounts);
			renderBosBreakdown([]);
			return;
		}
		if (requestInFlight && !force) return;
		requestInFlight = true;
		setSyncing(true);

		var params = { mode: currentMode };
		if (currentMode === "category") params.cids = ids.join(","); else params.uids = ids.join(",");
		$.getJSON(ajaxUrl + "eval_entrant_tracker_status.ajax.php", params)
			.done(function(data) {
				if (!data || !data.success) return;
				if (data.updated) $("#eval-tracker-updated").text(data.updated);
				lastEntrants = $.isArray(data.entrants) ? data.entrants : [];
				lastCounts = data.counts || {};
				renderEntrants(lastEntrants, lastCounts);
				renderBosBreakdown(data.bos_pull_breakdown || []);
			})
			.always(function() { requestInFlight = false; setSyncing(false); });
	}

	function startPolling() {
		if (pollTimer) clearInterval(pollTimer);
		pollTimer = setInterval(function() { refreshStatus(false); }, pollMs);
	}

	function showSearchResults(results) {
		var html = "";
		if (!results || !results.length) { $("#eval-entrant-search-results").hide().empty(); return; }
		$.each(results, function(i, row) {
			var id = String((row.id !== undefined) ? row.id : row.uid);
			if (selectedIds().indexOf(id) !== -1) return;
			var metaText = row.meta ? String(row.meta) : (row.club ? String(row.club) : "");
			var countText = parseInt(row.entry_count, 10) || 0;
			html += '<a href="#" class="eval-tracker-search-result" data-id="' + escapeHtml(id) + '">' +
				'<strong>' + escapeHtml(row.name) + '<\/strong>' +
				' <span class="text-muted">(' + countText + ')<\/span>';
			if (metaText) html += '<div class="small text-muted">' + escapeHtml(metaText) + '<\/div>';
			html += '<\/a>';
		});
		if (!html) { $("#eval-entrant-search-results").hide().empty(); return; }
		$("#eval-entrant-search-results").html(html).show();
	}

	function runSearch() {
		var q = $.trim($("#eval-entrant-search").val());
		if (q.length < 2) { $("#eval-entrant-search-results").hide().empty(); return; }
		if (searchInFlight) return;

		searchInFlight = true;
		searchRequestId += 1;
		var requestId = searchRequestId;
		var requestedQuery = q;

		$.getJSON(ajaxUrl + "eval_entrant_search.ajax.php", { mode: currentMode, q: requestedQuery, limit: 20 })
			.done(function(data) {
				if (requestId !== searchRequestId) return;
				if (!data || !data.success) { $("#eval-entrant-search-results").hide().empty(); return; }
				if ($.trim($("#eval-entrant-search").val()) !== requestedQuery) return;
				showSearchResults(data.results || []);
			})
			.fail(function() {
				if (requestId !== searchRequestId) return;
				$("#eval-entrant-search-results").hide().empty();
			})
			.always(function() {
				if (requestId !== searchRequestId) return;
				searchInFlight = false;
				var latest = $.trim($("#eval-entrant-search").val());
				if (latest !== requestedQuery && latest.length >= 2) runSearch();
			});
	}

	function addId(id, label) {
		id = $.trim(String(id || ""));
		if (!id) return;
		if (!/^[A-Za-z0-9_-]+$/.test(id)) return;
		if (selectedIds().indexOf(id) !== -1) return;
		selectedByMode[currentMode].push(id);
		if (label) selectedMetaByMode[currentMode][id] = label;
		persistSelected();
		renderSelectedChips();
		refreshStatus(true);
	}

	function removeId(id) {
		id = $.trim(String(id || ""));
		selectedByMode[currentMode] = $.grep(selectedByMode[currentMode], function(v) { return String(v) !== id; });
		delete selectedMetaByMode[currentMode][id];
		persistSelected();
		renderSelectedChips();
		refreshStatus(true);
	}

	$(document).ready(function() {
		loadSelected();
		renderSelectedChips();
		refreshStatus(true);
		startPolling();
		updateModeUi();

		$("#eval-entrant-tracker-refresh").on("click", function(e) { e.preventDefault(); refreshStatus(true); });

		$(document).on("click", ".eval-tracker-mode-btn", function(e) {
			e.preventDefault();
			var mode = String($(this).data("mode") || "");
			if ((mode !== "entrant") && (mode !== "category")) return;
			if (mode === currentMode) return;
			currentMode = mode;
			persistSelected();
			updateModeUi();
			$("#eval-entrant-search").val("");
			$("#eval-entrant-search-results").hide().empty();
			renderSelectedChips();
			refreshStatus(true);
		});

		$("#eval-entrant-search").on("input", function() {
			if (searchTimer) clearTimeout(searchTimer);
			searchTimer = setTimeout(runSearch, 300);
		});

		$(document).on("click", ".eval-tracker-search-result", function(e) {
			e.preventDefault();
			var id = $(this).data("id");
			var name = $(this).find("strong").text();
			addId(id, name);
			$("#eval-entrant-search").val("");
			$("#eval-entrant-search-results").hide().empty();
		});

		$(document).on("click", ".chip-label", function(e) {
			e.preventDefault();
			var target = $("#eval-tracker-entrant-" + $(this).data("scroll-id"));
			if (target.length) $(window).scrollTop(target.offset().top - 70);
		});
		$(document).on("click", ".remove-chip", function(e) { e.preventDefault(); removeId($(this).data("remove-id")); });
		$(document).on("click", ".eval-tracker-move-up", function(e) { e.preventDefault(); moveSelectedId($(this).data("id"), -1); });
		$(document).on("click", ".eval-tracker-move-down", function(e) { e.preventDefault(); moveSelectedId($(this).data("id"), 1); });
		$(document).on("mousedown", ".eval-tracker-drag-handle", function() { panelDragAllowed = true; });
		$(document).on("mouseup", function() { panelDragAllowed = false; });

		$(document).on("dragstart", ".eval-tracker-panel", function(e) {
			if (!panelDragAllowed) { e.preventDefault(); return false; }
			panelDragId = String($(this).data("id") || "");
			$(this).addClass("is-dragging");
			if (e.originalEvent && e.originalEvent.dataTransfer) {
				e.originalEvent.dataTransfer.effectAllowed = "move";
				e.originalEvent.dataTransfer.setData("text/plain", panelDragId);
			}
		});

		$(document).on("dragend", ".eval-tracker-panel", function() {
			panelDragAllowed = false;
			panelDragId = null;
			$(".eval-tracker-panel").removeClass("is-dragging drag-over drag-over-before drag-over-after");
		});

		$(document).on("dragover", ".eval-tracker-panel", function(e) {
			e.preventDefault();
			if (!panelDragId) return;
			var targetId = String($(this).data("id") || "");
			if (!targetId || targetId === panelDragId) return;
			$(".eval-tracker-panel").removeClass("drag-over drag-over-before drag-over-after");
			var rect = this.getBoundingClientRect();
			var before = true;
			if (e.originalEvent && typeof e.originalEvent.clientY === "number") before = (e.originalEvent.clientY < (rect.top + (rect.height / 2)));
			$(this).addClass("drag-over").addClass(before ? "drag-over-before" : "drag-over-after").data("drop-before", before ? 1 : 0);
			if (e.originalEvent && e.originalEvent.dataTransfer) e.originalEvent.dataTransfer.dropEffect = "move";
		});

		$(document).on("dragleave", ".eval-tracker-panel", function() { $(this).removeClass("drag-over drag-over-before drag-over-after"); });

		$(document).on("drop", ".eval-tracker-panel", function(e) {
			e.preventDefault();
			var $target = $(this);
			var targetId = String($target.data("id") || "");
			var fromId = panelDragId;
			var dropBefore = parseInt($target.data("drop-before"), 10) !== 0;
			if ((!fromId) && e.originalEvent && e.originalEvent.dataTransfer) fromId = String(e.originalEvent.dataTransfer.getData("text/plain") || "");
			$(".eval-tracker-panel").removeClass("is-dragging drag-over drag-over-before drag-over-after");
			panelDragAllowed = false;
			panelDragId = null;
			if (!fromId || !targetId || fromId === targetId) return;
			if (dropBefore) moveSelectedIdBefore(fromId, targetId); else moveSelectedIdAfter(fromId, targetId);
		});

		$("#eval-tracker-clear-all").on("click", function(e) {
			e.preventDefault();
			selectedByMode[currentMode] = [];
			selectedMetaByMode[currentMode] = {};
			persistSelected();
			renderSelectedChips();
			refreshStatus(true);
		}).toggle(selectedIds().length > 0);

		$(document).on("click", function(e) {
			if (!$(e.target).closest(".eval-tracker-search-wrap").length) $("#eval-entrant-search-results").hide();
		});
	});
})();
</script>
