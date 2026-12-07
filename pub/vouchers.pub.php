<?php
/**
 * Module:      vouchers.pub.php
 * Description: Brewer-facing Vouchers panel - credit balance, redeem-code
 *              form, and redemption history. Included from pub/list.pub.php,
 *              gated on prefsVouchers (and self-guarded here too, matching
 *              admin/vouchers.admin.php's own defense-in-depth guard).
 */

if (!session_pref_enabled('prefsVouchers', 1)) return;

require_once (LIB.'vouchers.lib.php');

// Redeem/apply confirmation and error messages render at the top of the
// page via the site's own &msg=N convention (includes/headers.inc.php's
// "list" case, codes 17/18, consumed from these same two session keys;
// rendered by pub/alerts.pub.php) - not a bespoke inline alert here.

$voucher_available = voucher_available_credits($_SESSION['user_id'], $prefix, $db_conn);

// Raw JOIN (not the $db_conn->where()/get() builder) to also pull the
// originating code's expires_at for display - matching
// admin/vouchers.admin.php's own rawQuery() usage for its redemption-usage
// JOIN. Table names are server config ($prefix), not user input; the only
// user-controlled value (user_id) is bound as a placeholder.
$redemptions_sql = "SELECT vr.*, vc.expires_at AS code_expires_at
                     FROM ".$prefix."voucher_redemptions vr
                     JOIN ".$prefix."voucher_codes vc ON vc.id = vr.voucher_code_id
                     WHERE vr.user_id = ?
                     ORDER BY vr.redeemed_at DESC";
$rows_voucher_redemptions = $db_conn->rawQuery($redemptions_sql, array($_SESSION['user_id']));
if (!$rows_voucher_redemptions) $rows_voucher_redemptions = array();

?>
<a name="vouchers"></a>
<section class="reveal-element active-element mb-3">
	<h2 class="card-title"><?php echo $label_vouchers; ?></h2>
	<p class="lead">
		<small>
			<i class="fa fa-fw fa-lg fa-wallet text-success-emphasis me-1"></i>
			<?php echo $voucher_text_001; ?> <strong class="text-success-emphasis"><?php echo (int)$voucher_available; ?></strong>
		</small>
	</p>
	<p class="small text-muted"><?php echo $voucher_text_002; ?></p>

	<form class="form-inline" method="post" action="<?php echo $base_url; ?>includes/process.inc.php?section=list&amp;go=vouchers&amp;action=redeem_voucher">
		<input type="hidden" name="user_session_token" value="<?php if (isset($_SESSION['user_session_token'])) echo htmlspecialchars($_SESSION['user_session_token'], ENT_QUOTES, 'UTF-8'); ?>">
		<div class="input-group mb-2">
			<input type="text" class="form-control" name="voucher_code" maxlength="64" pattern="[!-~]{1,64}" placeholder="<?php echo h($voucher_text_003); ?>" required>
			<button type="submit" class="btn btn-primary"><?php echo $label_redeem; ?></button>
		</div>
	</form>

	<?php if (!empty($rows_voucher_redemptions)) { ?>
	<h5 class="mt-3"><?php echo $label_redemption_history; ?></h5>
	<div style="overflow-x:auto;">
	<table class="table table-sm table-striped">
		<thead>
			<tr>
				<th><?php echo $label_date; ?></th>
				<th><?php echo $label_credits; ?></th>
				<th>Expires</th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($rows_voucher_redemptions as $row_redemption) { ?>
			<tr>
				<td><?php echo h(getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_redemption['redeemed_at'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-no-gmt")); ?></td>
				<td><?php echo (int)$row_redemption['credits_granted']; ?></td>
				<td><?php echo (!empty($row_redemption['code_expires_at'])) ? h(getTimeZoneDateTime($_SESSION['prefsTimeZone'], $row_redemption['code_expires_at'], $_SESSION['prefsDateFormat'], $_SESSION['prefsTimeFormat'], "short", "date-time")) : "&mdash;"; ?></td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
	</div>
	<?php } ?>
</section>