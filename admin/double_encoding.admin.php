<?php

/**
 * Module:      double_encoding.admin.php
 * Description: First-class admin version of the historical, never-committed
 *              root-level cleanup_double_encoding.php tool - corrects data
 *              left over from the old purify()-then-sterilize() double/
 *              triple HTML-entity-encoding bug. Organizer-only, matching the
 *              existing dashboard alert's own gate.
 *
 *              Scans/fixes one target at a time (the live tables, or one
 *              archived competition's own suffixed tables) via
 *              ajax/double_encoding.ajax.php, so a long run across many
 *              years of archives never risks a single blocking page load
 *              timing out.
 */

// Redirect if directly accessed without authenticated session
if ((!isset($_SESSION['loginUsername'])) || ((isset($_SESSION['loginUsername'])) && ($_SESSION['userLevel'] > 0))) {
	if (function_exists('redirect_or_exit')) redirect_or_exit("../../403.php");
	else { header("Location: ../../403.php"); exit(); }
}

?>

<div class="page-header">
	<h1><?php echo $label_double_encoding_cleanup; ?></h1>
</div>

<p class="lead"><?php echo $double_encoding_text_001; ?></p>

<button id="double-encoding-scan-btn" type="button" class="btn btn-default"><i class="fa fa-search"></i> <?php echo $label_scan_for_affected_data; ?></button>
<button id="double-encoding-fix-btn" type="button" class="btn btn-warning" style="display:none;"><i class="fa fa-wrench"></i> <?php echo $label_run_cleanup_tool; ?></button>

<div id="double-encoding-progress" class="text-muted" style="margin-top:15px;display:none;"><i class="fa fa-spinner fa-spin"></i> <span id="double-encoding-progress-text"></span></div>

<div id="double-encoding-report" style="margin-top:15px;"></div>

<script>
var doubleEncodingAjaxUrl = "<?php echo htmlspecialchars($base_url, ENT_QUOTES, 'UTF-8'); ?>ajax/double_encoding.ajax.php";
var doubleEncodingLabelLive = "<?php echo htmlspecialchars($label_live_competition_data, ENT_QUOTES, 'UTF-8'); ?>";
var doubleEncodingLabelNoneFound = "<?php echo htmlspecialchars($double_encoding_text_002, ENT_QUOTES, 'UTF-8'); ?>";
var doubleEncodingLabelScanning = "<?php echo htmlspecialchars($double_encoding_text_003, ENT_QUOTES, 'UTF-8'); ?>";
var doubleEncodingLabelFixing = "<?php echo htmlspecialchars($double_encoding_text_004, ENT_QUOTES, 'UTF-8'); ?>";
var doubleEncodingLabelDone = "<?php echo htmlspecialchars($double_encoding_text_005, ENT_QUOTES, 'UTF-8'); ?>";
var doubleEncodingLabelRowsFixed = "<?php echo htmlspecialchars($label_rows_fixed, ENT_QUOTES, 'UTF-8'); ?>";
// The fix action bulk-mutates every affected table, live and every archive,
// in one click - require the CSRF token (not just the referrer check every
// other ajax action here relies on) given how much it touches at once.
var doubleEncodingToken = "<?php echo htmlspecialchars(csrf_token_generate(false), ENT_QUOTES, 'UTF-8'); ?>";

$(document).ready(function() {

	var doubleEncodingTargets = [];
	var doubleEncodingScanResults = [];

	function doubleEncodingEscapeHtml(str) {
		if (!str) return '';
		return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	function doubleEncodingLoadTargets(callback) {
		$.getJSON(doubleEncodingAjaxUrl, { action: 'list_targets' }, function(resp) {
			if (resp.status == 1) doubleEncodingTargets = resp.data;
			callback();
		}).fail(callback);
	}

	// Runs one ajax call per target in sequence (not in parallel) - this is
	// a bulk, write-heavy maintenance operation, and running every archived
	// competition's fix concurrently against the same DB connection pool
	// isn't worth the added load for a tool that's run rarely, at an
	// admin's own discretion.
	function doubleEncodingRunSequentially(action, onEachResult, onComplete) {
		var i = 0;
		function next() {
			if (i >= doubleEncodingTargets.length) { onComplete(); return; }
			var target = doubleEncodingTargets[i];
			i++;
			var data = { action: action };
			if (target.suffix) data.suffix = target.suffix;
			// fix is the only action that writes - POST it with the CSRF
			// token rather than the GET the read-only scan/list use.
			var ajaxOptions = (action === 'fix')
				? { url: doubleEncodingAjaxUrl, method: 'POST', data: $.extend({ token: doubleEncodingToken }, data), dataType: 'json' }
				: { url: doubleEncodingAjaxUrl, method: 'GET', data: data, dataType: 'json' };
			$.ajax(ajaxOptions).done(function(resp) {
				if (resp.status == 1) onEachResult(target, resp.data);
				next();
			}).fail(next);
		}
		next();
	}

	function doubleEncodingRenderReport(scanResults) {
		var totalAll = 0;
		var html = '<table class="table table-bordered table-striped"><thead><tr><th>' + 'Target' + '</th><th>' + 'Table' + '</th><th>' + doubleEncodingLabelRowsFixed + '</th></tr></thead><tbody>';
		$.each(scanResults, function(i, item) {
			if (!item.data.tables.length) return;
			totalAll += item.data.total;
			// item.target.label is an admin-entered archiveSuffix - only pattern-restricted
			// client-side on the form that creates it, so escape it here rather than trust
			// that restriction held server-side too.
			var targetLabel = item.target.suffix ? doubleEncodingEscapeHtml(item.target.label) : doubleEncodingLabelLive;
			$.each(item.data.tables, function(j, t) {
				html += '<tr><td>' + targetLabel + '</td><td>' + t.table + '</td><td>' + t.count + '</td></tr>';
			});
		});
		html += '</tbody></table>';
		if (totalAll === 0) html = '<p class="text-success"><i class="fa fa-check-circle"></i> ' + doubleEncodingLabelNoneFound + '</p>';
		$('#double-encoding-report').html(html);
		return totalAll;
	}

	$('#double-encoding-scan-btn').on('click', function() {
		$('#double-encoding-fix-btn').hide();
		$('#double-encoding-report').html('');
		$('#double-encoding-progress-text').text(doubleEncodingLabelScanning);
		$('#double-encoding-progress').show();
		doubleEncodingScanResults = [];

		doubleEncodingLoadTargets(function() {
			doubleEncodingRunSequentially('scan', function(target, data) {
				doubleEncodingScanResults.push({ target: target, data: data });
			}, function() {
				$('#double-encoding-progress').hide();
				var total = doubleEncodingRenderReport(doubleEncodingScanResults);
				if (total > 0) $('#double-encoding-fix-btn').show();
			});
		});
	});

	$('#double-encoding-fix-btn').on('click', function() {
		$('#double-encoding-fix-btn').hide();
		$('#double-encoding-scan-btn').prop('disabled', true);
		$('#double-encoding-progress-text').text(doubleEncodingLabelFixing);
		$('#double-encoding-progress').show();
		var fixResults = [];

		doubleEncodingRunSequentially('fix', function(target, data) {
			fixResults.push({ target: target, data: data });
		}, function() {
			$('#double-encoding-progress').hide();
			$('#double-encoding-scan-btn').prop('disabled', false);
			doubleEncodingRenderReport(fixResults);
			$('#double-encoding-progress-text').text(doubleEncodingLabelDone);
		});
	});

});
</script>
