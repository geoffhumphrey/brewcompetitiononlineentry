<?php

/**
 * Admin: Judge Evaluations View
 * Select a judge and review every electronic evaluation they've worked on -
 * drafts included, so an admin can see a judge's full activity, not just
 * what's been finalized.
 * Ported from the brewcompetitiononlineentry-plus fork's eval/judge_view.eval.php.
 * Access gated the same way as Overview - the router (index.legacy.php) only
 * includes this file for an already-admin-level ($_SESSION['userLevel'] <= 1)
 * session with prefsEvalAdminTools on, matching how Overview itself has no
 * redundant in-file check either.
 */

include_once (LIB.'eval_judge_view.lib.php');

$judge_view_judges = get_eval_judge_view_judges();
$judge_count = count($judge_view_judges);
$selected_judge_uid = 0;
$selected_judge_label = "";
$judge_view_evals = array();

if (($bid != "default") && (is_numeric($bid))) {
	$selected_judge_uid = (int)$bid;
}

foreach ($judge_view_judges as $j) {
	if ((int)$j['uid'] == $selected_judge_uid) {
		$selected_judge_label = trim($j['first_name']." ".$j['last_name']);
		if (!empty($j['judge_id'])) $selected_judge_label .= " (".strtoupper($j['judge_id']).")";
		break;
	}
}

if (($selected_judge_uid > 0) && (!empty($selected_judge_label))) {
	$judge_view_evals = get_eval_judge_view_evaluations($selected_judge_uid);
}

$detail_url = $base_url."index.php?section=admin&amp;go=evaluation&amp;filter=default&amp;view=admin";

?>

<style>
.eval-judge-view-table th,
.eval-judge-view-table td { vertical-align: middle !important; }
.eval-judge-view-actions a { margin-right: 4px; }
.eval-judge-view-meta { margin-top: 5px; margin-bottom: 15px; }
</style>

<div class="bcoem-admin-element hidden-print">
	<div class="btn-group" role="group">
		<a role="button" class="btn btn-default" href="<?php echo $base_url."index.php?section=admin&amp;go=judging_scores"; ?>"><i class="fa fa-award"></i> Manage Scores</a>
		<a role="button" class="btn btn-default" href="<?php echo $base_url."index.php?section=admin&amp;go=evaluation&amp;action=overview"; ?>"><i class="fa fa-chart-simple"></i> Administration: Judging Progress</a>
		<a role="button" class="btn btn-default" href="<?php echo $detail_url; ?>"><i class="fa fa-list"></i> Administration: Entry Evaluations</a>
	</div>
</div>

<?php if ($judge_count > 0) { ?>
<div class="bcoem-admin-element hidden-print" style="margin-bottom:15px;">
	<form class="form-inline" method="get" action="<?php echo $base_url; ?>index.php">
		<input type="hidden" name="section" value="admin">
		<input type="hidden" name="go" value="evaluation">
		<input type="hidden" name="action" value="judge_view">
		<div class="form-group">
			<label for="judge-view-filter" style="margin-right:8px;"><?php echo $label_judge; ?></label>
			<select id="judge-view-filter" name="bid" class="form-control" onchange="this.form.submit();">
				<option value="default"<?php if ($selected_judge_uid == 0) echo " selected"; ?>><?php echo $label_select_a_judge; ?></option>
				<?php foreach ($judge_view_judges as $j) {
					$opt_label = trim($j['first_name']." ".$j['last_name']);
					if (!empty($j['judge_id'])) $opt_label .= " (".strtoupper($j['judge_id']).")";
					$selected = ((int)$j['uid'] == $selected_judge_uid) ? " selected" : "";
					echo "<option value=\"".$j['uid']."\"".$selected.">".h($opt_label)."</option>";
				} ?>
			</select>
		</div>
	</form>
</div>
<?php } ?>

<?php if ($judge_count == 0) { ?>
	<div class="alert alert-warning">
		<p><i class="fa fa-exclamation-circle"></i> <?php echo $evaluation_info_110; ?></p>
	</div>
<?php } elseif ($selected_judge_uid == 0) { ?>
	<div class="alert alert-info">
		<p><i class="fa fa-info-circle"></i> <?php echo $evaluation_info_111; ?></p>
	</div>
<?php } elseif ((empty($selected_judge_label)) || (empty($judge_view_evals))) { ?>
	<div class="alert alert-warning">
		<p><i class="fa fa-exclamation-circle"></i> <?php echo $evaluation_info_112; ?></p>
	</div>
<?php } else { ?>

<p class="text-muted small eval-judge-view-meta">
	<strong><?php echo h($selected_judge_label); ?></strong>
	&mdash;
	<?php echo count($judge_view_evals); ?> Evaluations
</p>

<div class="table-responsive">
	<table id="judge-view-table" class="table table-striped table-bordered eval-judge-view-table">
		<thead>
			<tr>
				<th><?php echo $label_entry_number; ?></th>
				<th><?php echo $label_judging_number; ?></th>
				<th><?php echo $label_category; ?></th>
				<th class="hidden-xs hidden-sm hidden-md"><?php echo $label_style; ?></th>
				<th><?php echo $label_judge_score; ?></th>
				<th><?php echo $label_consensus; ?></th>
				<th class="hidden-xs hidden-sm hidden-md"><?php echo $label_submitted; ?></th>
				<th class="hidden-xs hidden-sm hidden-md"><?php echo $label_updated; ?></th>
				<th class="hidden-print"><?php echo $label_actions; ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($judge_view_evals as $row) {

			$entry_number = sprintf("%06s", $row['eid']);
			$judging_number = sprintf("%06s", $row['brewJudgingNumber']);

			$style_num = style_number_const($row['brewCategorySort'], $row['brewSubCategory'], $_SESSION['style_set_display_separator'], 0);

			$submitted = "";
			if (!empty($row['date_added'])) $submitted = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row['date_added'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time");

			$updated = "";
			if (!empty($row['date_updated'])) $updated = getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row['date_updated'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time");

			$view_link = $base_url."includes/output.inc.php?section=evaluation&amp;go=default&amp;id=".$row['id']."&amp;tb=1";
			$print_link = $base_url."includes/output.inc.php?section=evaluation&amp;go=default&amp;id=".$row['id'];
			$edit_link = $base_url."index.php?section=evaluation&amp;go=scoresheet&amp;action=edit&amp;filter=".$row['table']."&amp;bid=".$selected_judge_uid."&amp;view=admin&amp;sort=".$row['scoresheet']."&amp;id=".$row['id'];
			$judge_name_esc = h($selected_judge_label);

		?>
			<tr>
				<td><?php echo h($entry_number); ?></td>
				<td><?php echo h($judging_number); ?></td>
				<td><?php echo h($style_num); ?></td>
				<td class="hidden-xs hidden-sm hidden-md"><?php echo h($row['brewStyle']); ?></td>
				<td><?php echo h((string)$row['judge_score']); ?><?php if ($row['is_draft']) { ?><span style="margin-left: 5px;" class="label label-danger">Draft</span><?php } ?></td>
				<td><?php echo ((!empty($row['consensus_score'])) || ($row['consensus_score'] === "0") || ($row['consensus_score'] === 0)) ? h((string)$row['consensus_score']) : "&mdash;"; ?></td>
				<td class="hidden-xs hidden-sm hidden-md"><?php echo h($submitted); ?></td>
				<td class="hidden-xs hidden-sm hidden-md"><?php echo h($updated); ?></td>
				<td class="hidden-print eval-judge-view-actions">
					<a data-fancybox data-type="iframe" class="modal-window-link hide-loader" href="<?php echo $view_link; ?>" data-toggle="tooltip" title="View the generated scoresheet from the evaluation completed by <?php echo $judge_name_esc; ?>."><span class="fa-stack"><i class="fa fa-fw fa-square fa-stack-2x"></i><i class="fa fa-stack-1x fa-file-text fa-inverse"></i></span></a>
					<a target="_blank" class="hide-loader" href="<?php echo $print_link; ?>" data-toggle="tooltip" title="Print the generated scoresheet from the evaluation completed by <?php echo $judge_name_esc; ?>."><i class="fa fa-fw fa-lg fa-file-text"></i></a>
					<?php if ($row['is_draft']) { ?><a href="<?php echo $edit_link; ?>" data-toggle="tooltip" title="Continue/edit this draft evaluation for <?php echo $judge_name_esc; ?>."><i class="fa fa-fw fa-lg fa-pencil"></i></a><?php } ?>
				</td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
</div>

<script>
$(document).ready(function() {
	$('#judge-view-table').dataTable({
		"bPaginate" : false,
		"sDom": 'rt',
		"bStateSave" : false,
		"bLengthChange" : false,
		"aaSorting": [[2,'asc'],[0,'asc']],
		"bProcessing" : false,
		"aoColumns": [
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			{ "bSortable": false }
			]
	});
});
</script>

<?php } ?>
