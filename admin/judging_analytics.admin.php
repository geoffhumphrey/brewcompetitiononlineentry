<?php

/**
 * Admin: Judging Analytics
 * Per-judge comment word count / scoring duration averages, with a judge
 * flagged whenever either of their own averages falls 30%+ below the
 * competition-wide average - purely informational, no action wired beyond
 * highlighting the row.
 * Gated on admin/organizer access AND the jPrefsJudgeStats preference, same
 * as the router (index.legacy.php) already checks before including this
 * file - re-checked here too since this page, unlike Overview/Judge
 * View/Entrant Tracker, is reachable at its own top-level $go value rather
 * than nested under the evaluation block.
 */

if ((!isset($_SESSION['loginUsername'])) || ($_SESSION['userLevel'] > 1) || (!session_pref_enabled('jPrefsJudgeStats', 'Y'))) {
	if (function_exists('redirect_or_exit')) redirect_or_exit("../../403.php");
	else { header("Location: ../../403.php"); exit(); }
}

$judging_analytics_stats = get_all_judges_analytics_stats();

function judging_analytics_format_duration($seconds) {
	if (($seconds === null) || ($seconds === "")) return "";
	$seconds = (int)$seconds;
	return sprintf("%d:%02d", intdiv($seconds, 60), $seconds % 60);
}

?>

<div class="bcoem-admin-element hidden-print" style="margin-bottom:15px;">
	<a role="button" class="btn btn-default" href="<?php echo $base_url; ?>index.php?section=admin&amp;go=evaluation&amp;filter=default&amp;view=admin"><i class="fa fa-list"></i> Administration: Entry Evaluations</a>
</div>

<?php if (empty($judging_analytics_stats['judges'])) { ?>

<div class="alert alert-info">No non-draft evaluations have been submitted yet.</div>

<?php } else { ?>

<div class="alert alert-info">
<p><i class="fa fa-fw fa-square-poll-vertical"></i> <strong>Overall Stats</strong></p>
	<ul>
		<li><strong><?php echo (int)$judging_analytics_stats['eval_count']; ?></strong> evaluations.</li>
		<li><strong><?php echo h($judging_analytics_stats['avg_words']); ?></strong> average words per evaluation.</li>
		<?php if ($judging_analytics_stats['avg_duration_sec'] !== null) { ?>
		<li><strong><?php echo h(judging_analytics_format_duration($judging_analytics_stats['avg_duration_sec'])); ?></strong> average scoring time (mm:ss).</li>
		<?php } ?>
	</ul>
</div>
<p class="text-muted small">A judge highlighted below is <strong>30%+ below</strong> the competition average on word count and/or scoring time - informational only but possibly worth a friendly check-in. The specific stat(s) causing the highlight are shown in <strong class="text-danger">bold red</strong>.</p>
<div style="margin-top: 35px;" class="table-responsive">
	<table class="table table-striped table-bordered" id="judging-analytics-table">
		<thead>
			<tr>
				<th>Judge</th>
				<th># Evaluations</th>
				<th>Avg. Words / Evaluation</th>
				<th>Words vs. Average</th>
				<th>Avg. Scoring Time (mm:ss)</th>
				<th>Time vs. Average</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($judging_analytics_stats['judges'] as $judge) { ?>
			<tr class="<?php if ($judge['flagged']) echo "warning"; ?>">
				<td><?php if (session_pref_enabled('prefsEvalAdminTools', 1)) echo "<a href=\"".$base_url."index.php?section=admin&amp;go=evaluation&amp;action=judge_view&amp;bid=".$judge['uid']."\" data-toggle=\"tooltip\" title=\"Review this judge's evaluations.\">".h($judge['name'])."</a>"; else echo h($judge['name']); if ($judge['flagged']) echo " <i class=\"fa fa-exclamation-triangle text-danger\" data-toggle=\"tooltip\" title=\"30%+ below the competition average on word count and/or scoring time.\"></i>"; ?></td>
				<td><?php echo (int)$judge['eval_count']; ?></td>
				<td<?php if ($judge['words_flagged']) echo " class=\"text-danger\" style=\"font-weight:bold;\""; elseif ($judge['words_flagged_beyond']) echo " class=\"text-success\" style=\"font-weight:bold;\""; ?>><?php echo h($judge['avg_words']); ?></td>
				<td<?php if ($judge['words_flagged']) echo " class=\"text-danger\" style=\"font-weight:bold;\""; elseif ($judge['words_flagged_beyond']) echo " class=\"text-success\" style=\"font-weight:bold;\""; ?>><?php echo ($judge['words_delta_pct'] !== null) ? h($judge['words_delta_pct'])."%" : "<span class=\"text-muted\">&mdash;</span>"; ?></td>
				<td<?php if ($judge['duration_flagged']) echo " class=\"text-danger\" style=\"font-weight:bold;\""; elseif ($judge['duration_flagged_beyond']) echo " class=\"text-success\" style=\"font-weight:bold;\""; ?>><?php echo ($judge['avg_duration_sec'] !== null) ? h(judging_analytics_format_duration($judge['avg_duration_sec'])) : "<span class=\"text-muted\">&mdash;</span>"; ?></td>
				<td<?php if ($judge['duration_flagged']) echo " class=\"text-danger\" style=\"font-weight:bold;\""; elseif ($judge['duration_flagged_beyond']) echo " class=\"text-success\" style=\"font-weight:bold;\""; ?>><?php echo ($judge['duration_delta_pct'] !== null) ? h($judge['duration_delta_pct'])."%" : "<span class=\"text-muted\">&mdash;</span>"; ?></td>
			</tr>
			<?php } ?>
		</tbody>
	</table>
</div>

<script>
$(document).ready(function() {
	$('#judging-analytics-table').dataTable({
		"bPaginate" : false,
		"sDom": 'rt',
		"bStateSave" : false,
		"bLengthChange" : false,
		"aaSorting": [[0,'asc']],
		"bProcessing" : false,
		"aoColumns": [
			null,
			null,
			null,
			null,
			null,
			null
			]
	});
});
</script>

<?php } ?>
