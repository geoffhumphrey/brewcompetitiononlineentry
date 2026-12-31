<?php

ob_start();
require('../paths.php');
require(CONFIG.'bootstrap.php');
ini_set('display_errors', 0); // Change to 0 for prod; change to 1 for testing.
ini_set('display_startup_errors', 0); // Change to 0 for prod; change to 1 for testing.
error_reporting(0); // Change to error_reporting(0) for prod; change to E_ALL for testing.


/**
 * The action variable cooresponds to a table in the DB.
 *
 * @param $id varable will be used as an identifier - either as the 
 * record id in the table or a relational component (bid, eid).
 * 
 * @param $ridX variables are for other relational vars.
 */

$rid1 = "default";
$rid2 = "default";
$rid3 = "default";
$rid4 = "default";

if (isset($_GET['rid1'])) $rid1 = sterilize($_GET['rid1']);
if (isset($_GET['rid2'])) $rid2 = sterilize($_GET['rid2']);
if (isset($_GET['rid3'])) $rid3 = sterilize($_GET['rid3']);
if (isset($_GET['rid4'])) $rid4 = sterilize($_GET['rid4']);

$return_json = array();
$status = 0;
$process = FALSE;
$sql = "";
$input = "";
$post = 0;
$error_type = 0;
$saved_at = "";

$session_active = FALSE;
if ((isset($_SESSION['session_set_'.$prefix_session])) && (isset($_SESSION['loginUsername']))) $session_active = TRUE;

// CSRF: require a same-origin Referer for these session-authenticated write actions.
$referrer_ok = (isset($_SERVER['HTTP_REFERER'])) && (parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) === $_SERVER['SERVER_NAME']);

/**
 * CSRF check specific to the eval autosave endpoint (go=evalDraft), which is
 * hit both by normal async XHR and by navigator.sendBeacon() on tab close -
 * the latter doesn't reliably carry a Referer in every browser, so this
 * endpoint can't rely on $referrer_ok alone the way the rest of this file
 * does. Checks only the CURRENT session token (not a "previous token" grace
 * window) - this codebase never rotates user_session_token mid-session
 * (csrf_token_generate(false) only fills it in if missing; only login
 * force-regenerates it), so that race doesn't apply here.
 */
function eval_autosave_token_valid() {
	$posted = filter_input(INPUT_POST, 'user_session_token', FILTER_UNSAFE_RAW);
	$posted = is_string($posted) ? trim($posted) : '';
	if ($posted === '') return FALSE;
	if (!isset($_SESSION['user_session_token'])) return FALSE;
	return hash_equals($_SESSION['user_session_token'], $posted);
}

if (($session_active) && ($_SESSION['userLevel'] <= 2) && ($referrer_ok)) {

	if ($action == "evaluation") {

		// Server-side draft autosave for in-progress scoresheets. Deliberately
		// self-contained (resolves/writes its own target row) rather than
		// falling through to the shared eid-keyed update below, which isn't
		// the right shape for an insert-or-update-by-judge+entry operation.
		if ($go == "evalDraft") {

			if (!eval_autosave_token_valid()) {
				$error_type = 4; // invalid/missing CSRF token
			}

			else {

				$eval_eid = 0;
				if ((isset($_POST['eid'])) && (is_numeric($_POST['eid']))) $eval_eid = (int)sterilize($_POST['eid']);

				$eval_form_type = "";
				if (isset($_POST['evalScoresheet'])) $eval_form_type = sterilize($_POST['evalScoresheet']);

				if (($eval_eid <= 0) || (!in_array($eval_form_type, array("1","2","3","4")))) {
					$error_type = 1; // validation error
				}

				else {

					require (CLASSES.'htmlpurifier/HTMLPurifier.standalone.php');
					$config_html_purifier = HTMLPurifier_Config::createDefault();
					$purifier = new HTMLPurifier($config_html_purifier);

					// Ownership: a non-admin can only ever autosave their own draft -
					// never trust a posted evalJudgeInfo for anyone below admin.
					$eval_judge_id = (int)$_SESSION['user_id'];
					if (($_SESSION['userLevel'] <= 1) && (isset($_POST['evalJudgeInfo'])) && (is_numeric($_POST['evalJudgeInfo']))) $eval_judge_id = (int)sterilize($_POST['evalJudgeInfo']);

					$data = array(
						'eid' => $eval_eid,
						'evalJudgeInfo' => $eval_judge_id,
						'evalScoresheet' => $eval_form_type,
						'evalDraft' => 1,
						'evalUpdatedDate' => time()
					);

					if ((isset($_POST['uid'])) && (is_numeric($_POST['uid']))) $data['uid'] = sterilize($_POST['uid']);
					if ((isset($_POST['token'])) && ($_POST['token'] !== "")) $data['evalToken'] = sterilize($_POST['token']);
					if ((isset($_POST['evalTable'])) && (is_numeric($_POST['evalTable']))) $data['evalTable'] = sterilize($_POST['evalTable']);
					if ((isset($_POST['evalStyle'])) && (is_numeric($_POST['evalStyle']))) $data['evalStyle'] = sterilize($_POST['evalStyle']);
					if ((isset($_POST['evalSpecialIngredients'])) && ($_POST['evalSpecialIngredients'] !== "")) $data['evalSpecialIngredients'] = $purifier->purify(sterilize($_POST['evalSpecialIngredients']));
					if ((isset($_POST['evalOtherNotes'])) && ($_POST['evalOtherNotes'] !== "")) $data['evalOtherNotes'] = $purifier->purify(sterilize($_POST['evalOtherNotes']));
					if ((isset($_POST['evalBottle'])) && ($_POST['evalBottle'] !== "")) $data['evalBottle'] = sterilize($_POST['evalBottle']);
					if ((isset($_POST['evalBottleNotes'])) && ($_POST['evalBottleNotes'] !== "")) $data['evalBottleNotes'] = $purifier->purify(sterilize($_POST['evalBottleNotes']));
					if ((isset($_POST['evalMiniBOS'])) && ($_POST['evalMiniBOS'] !== "")) $data['evalMiniBOS'] = sterilize($_POST['evalMiniBOS']);
					// Running cumulative scoring-duration total (Part 4, Judging
					// Analytics) - carried forward on every autosave so a judge who
					// drafts, closes the tab, and resumes later doesn't have their
					// timer silently reset; see the scoresheet pages' own script for
					// how the client keeps this field "live".
					if ((session_pref_enabled('jPrefsJudgeStats', 'Y')) && (isset($_POST['evalDurationSec'])) && (is_numeric($_POST['evalDurationSec']))) $data['evalDurationSec'] = (int)sterilize($_POST['evalDurationSec']);
					if ((isset($_POST['evalOverallScore'])) && ($_POST['evalOverallScore'] !== "")) $data['evalOverallScore'] = sterilize($_POST['evalOverallScore']);
					if ((isset($_POST['evalFinalScore'])) && ($_POST['evalFinalScore'] !== "")) $data['evalFinalScore'] = sterilize($_POST['evalFinalScore']);
					if ((isset($_POST['evalStyleAccuracy'])) && ($_POST['evalStyleAccuracy'] !== "")) $data['evalStyleAccuracy'] = sterilize($_POST['evalStyleAccuracy']);
					if ((isset($_POST['evalTechMerit'])) && ($_POST['evalTechMerit'] !== "")) $data['evalTechMerit'] = sterilize($_POST['evalTechMerit']);
					if ((isset($_POST['evalDrinkability'])) && ($_POST['evalDrinkability'] !== "")) $data['evalDrinkability'] = sterilize($_POST['evalDrinkability']);

					if ((isset($_POST['evalPosition_0'])) && (is_numeric($_POST['evalPosition_0']))) {
						$eval_position = sterilize($_POST['evalPosition_0']);
						if ((isset($_POST['evalPosition_1'])) && (is_numeric($_POST['evalPosition_1']))) $eval_position .= ",".sterilize($_POST['evalPosition_1']);
						$data['evalPosition'] = $eval_position;
					}

					// Field buckets below mirror eval/process.eval.php's three real
					// submit paths (process-eval-full/-checklist/-structured) exactly,
					// keyed off the same evalScoresheet value (1/2/3-4) rather than a
					// separate form-type field, since that value is already posted by
					// every scoresheet form today.
					if ($eval_form_type == "1") { // Full scoresheet

						if ((isset($_POST['evalAromaScore'])) && ($_POST['evalAromaScore'] !== "")) $data['evalAromaScore'] = sterilize($_POST['evalAromaScore']);
						if ((isset($_POST['evalAromaComments'])) && ($_POST['evalAromaComments'] !== "")) $data['evalAromaComments'] = $purifier->purify(sterilize($_POST['evalAromaComments']));
						if ((isset($_POST['evalAppearanceScore'])) && ($_POST['evalAppearanceScore'] !== "")) $data['evalAppearanceScore'] = sterilize($_POST['evalAppearanceScore']);
						if ((isset($_POST['evalAppearanceComments'])) && ($_POST['evalAppearanceComments'] !== "")) $data['evalAppearanceComments'] = $purifier->purify(sterilize($_POST['evalAppearanceComments']));
						if ((isset($_POST['evalFlavorScore'])) && ($_POST['evalFlavorScore'] !== "")) $data['evalFlavorScore'] = sterilize($_POST['evalFlavorScore']);
						if ((isset($_POST['evalFlavorComments'])) && ($_POST['evalFlavorComments'] !== "")) $data['evalFlavorComments'] = $purifier->purify(sterilize($_POST['evalFlavorComments']));
						if ((isset($_POST['evalMouthfeelScore'])) && ($_POST['evalMouthfeelScore'] !== "")) $data['evalMouthfeelScore'] = sterilize($_POST['evalMouthfeelScore']);
						if ((isset($_POST['evalMouthfeelComments'])) && ($_POST['evalMouthfeelComments'] !== "")) $data['evalMouthfeelComments'] = $purifier->purify(sterilize($_POST['evalMouthfeelComments']));
						if ((isset($_POST['evalOverallComments'])) && ($_POST['evalOverallComments'] !== "")) $data['evalOverallComments'] = $purifier->purify(sterilize($_POST['evalOverallComments']));
						if ((isset($_POST['evalIntangibles'])) && ($_POST['evalIntangibles'] !== "")) $data['evalIntangibles'] = $purifier->purify(sterilize($_POST['evalIntangibles']));
						if ((isset($_POST['evalDescriptors'])) && (is_array($_POST['evalDescriptors']))) $data['evalDescriptors'] = implode(", ", array_map('sterilize', $_POST['evalDescriptors']));

					}

					elseif ($eval_form_type == "2") { // Checklist scoresheet

						if ((isset($_POST['evalAromaScore'])) && ($_POST['evalAromaScore'] !== "")) $data['evalAromaScore'] = sterilize($_POST['evalAromaScore']);
						if ((isset($_POST['evalAromaComments'])) && ($_POST['evalAromaComments'] !== "")) $data['evalAromaComments'] = $purifier->purify(sterilize($_POST['evalAromaComments']));
						if ((isset($_POST['evalAppearanceScore'])) && ($_POST['evalAppearanceScore'] !== "")) $data['evalAppearanceScore'] = sterilize($_POST['evalAppearanceScore']);
						if ((isset($_POST['evalAppearanceComments'])) && ($_POST['evalAppearanceComments'] !== "")) $data['evalAppearanceComments'] = $purifier->purify(sterilize($_POST['evalAppearanceComments']));
						if ((isset($_POST['evalFlavorScore'])) && ($_POST['evalFlavorScore'] !== "")) $data['evalFlavorScore'] = sterilize($_POST['evalFlavorScore']);
						if ((isset($_POST['evalFlavorComments'])) && ($_POST['evalFlavorComments'] !== "")) $data['evalFlavorComments'] = $purifier->purify(sterilize($_POST['evalFlavorComments']));
						if ((isset($_POST['evalMouthfeelScore'])) && ($_POST['evalMouthfeelScore'] !== "")) $data['evalMouthfeelScore'] = sterilize($_POST['evalMouthfeelScore']);
						if ((isset($_POST['evalMouthfeelComments'])) && ($_POST['evalMouthfeelComments'] !== "")) $data['evalMouthfeelComments'] = $purifier->purify(sterilize($_POST['evalMouthfeelComments']));
						if ((isset($_POST['evalOverallComments'])) && ($_POST['evalOverallComments'] !== "")) $data['evalOverallComments'] = $purifier->purify(sterilize($_POST['evalOverallComments']));
						if ((isset($_POST['evalIntangibles'])) && ($_POST['evalIntangibles'] !== "")) $data['evalIntangibles'] = $purifier->purify(sterilize($_POST['evalIntangibles']));

						$checklist_groups = array(
							'evalAromaChecklist' => array('evalAromaMalt','evalAromaHops','evalAromaEsters','evalAromaPhenols','evalAromaAlcohol','evalAromaSweetness','evalAromaAcidity'),
							'evalAppearanceChecklist' => array('evalAppearanceClarity','evalAppearanceHeadSize','evalAppearanceHeadRetention'),
							'evalFlavorChecklist' => array('evalFlavorMalt','evalFlavorHops','evalFlavorEsters','evalFlavorPhenols','evalFlavorSweetness','evalFlavorBitterness','evalFlavorAlcohol','evalFlavorAcidity','evalFlavorHarshness'),
							'evalMouthfeelChecklist' => array('evalMouthfeelBody','evalMouthfeelCarbonation','evalMouthfeelWarmth','evalMouthfeelCreaminess','evalMouthfeelAstringency')
						);
						foreach ($checklist_groups as $eval_column => $eval_fields) {
							$eval_values = array();
							foreach ($eval_fields as $eval_field) {
								if ((isset($_POST[$eval_field])) && ($_POST[$eval_field] !== "")) $eval_values[] = sterilize($_POST[$eval_field]);
							}
							if (!empty($eval_values)) $data[$eval_column] = implode(", ", $eval_values);
						}

						$desc_groups = array('evalAromaChecklistDesc','evalAppearanceChecklistDesc','evalFlavorChecklistDesc','evalMouthfeelChecklistDesc','evalOverallChecklistDesc');
						foreach ($desc_groups as $eval_field) {
							if ((isset($_POST[$eval_field])) && (is_array($_POST[$eval_field])) && (!empty($_POST[$eval_field]))) $data[$eval_field] = implode(", ", array_map('sterilize', $_POST[$eval_field]));
						}

						if ((isset($_POST['evalFlaws'])) && (is_array($_POST['evalFlaws'])) && (!empty($_POST['evalFlaws']))) $data['evalFlaws'] = implode(", ", array_map('sterilize', $_POST['evalFlaws']));

					}

					elseif (($eval_form_type == "3") || ($eval_form_type == "4")) { // Structured scoresheet (NW cider, etc.)

						// These criterion-score fields are listed in $eval_exceptions
						// below so the generic sub-criteria bucketing loop skips
						// them, but that loop is the only place that ever writes
						// into $data for this form type - they need their own
						// explicit capture here too (mirroring eval/process.eval.php's
						// real structured $data array), or they're silently dropped
						// from the draft entirely. Unlike the Full/Checklist form
						// types, structured scoresheets have no separate
						// evalAromaComments/evalAppearanceComments/evalFlavorComments/
						// evalMouthfeelComments fields of their own - their free-text
						// notes (evalAromaOther, etc.) are already covered by the
						// generic bucketing loop below - but evalOverallComments IS
						// a real field here (present on both the mead/cider-generic
						// and NW cider structured forms) and needs the same explicit
						// capture as the other form types.
						if ((isset($_POST['evalAromaScore'])) && ($_POST['evalAromaScore'] !== "")) $data['evalAromaScore'] = sterilize($_POST['evalAromaScore']);
						if ((isset($_POST['evalAppearanceScore'])) && ($_POST['evalAppearanceScore'] !== "")) $data['evalAppearanceScore'] = sterilize($_POST['evalAppearanceScore']);
						if ((isset($_POST['evalFlavorScore'])) && ($_POST['evalFlavorScore'] !== "")) $data['evalFlavorScore'] = sterilize($_POST['evalFlavorScore']);
						if ((isset($_POST['evalMouthfeelScore'])) && ($_POST['evalMouthfeelScore'] !== "")) $data['evalMouthfeelScore'] = sterilize($_POST['evalMouthfeelScore']);
						if ((isset($_POST['evalIntangibles'])) && ($_POST['evalIntangibles'] !== "")) $data['evalIntangibles'] = $purifier->purify(sterilize($_POST['evalIntangibles']));
						if ((isset($_POST['evalOverallComments'])) && ($_POST['evalOverallComments'] !== "")) $data['evalOverallComments'] = $purifier->purify(sterilize($_POST['evalOverallComments']));

						$eval_exceptions = array(
							"evalSpecialIngredients","evalOtherNotes","evalAromaScore","evalAromaComments",
							"evalAppearanceScore","evalAppearanceComments","evalFlavorScore","evalFlavorComments",
							"evalMouthfeelScore","evalMouthfeelComments","evalIntangibles","evalMiniBOS",
							"evalBottle","evalBottleNotes","evalPosition_0","evalPosition_1","evalDrinkability",
							"evalStyle","eid","uid","token","evalScoresheet","evalJudgeInfo","evalTable",
							"evalOverallScore","evalFinalScore","user_session_token","id"
						);

						$eval_aroma = array();
						$eval_appearance = array();
						$eval_flavor = array();
						$eval_mouthfeel = array();
						$eval_flaws = array();

						foreach ($_POST as $eval_key => $eval_value) {

							if (!empty($eval_value)) {
								if (is_numeric($eval_value)) $eval_value = sterilize($eval_value);
								elseif (is_array($eval_value)) {
									$eval_new_value = array();
									foreach ($eval_value as $eval_v) {
										if (is_numeric($eval_v)) $eval_v = sterilize($eval_v);
										else $eval_v = $purifier->purify(sterilize($eval_v));
										$eval_new_value[] = $eval_v;
									}
									$eval_value = implode(", ", $eval_new_value);
								}
								else $eval_value = $purifier->purify(sterilize($eval_value));
							}

							if ((strpos($eval_key, "evalAroma") !== FALSE) && (!in_array($eval_key, $eval_exceptions))) $eval_aroma[sterilize($eval_key)] = $eval_value;
							if ((strpos($eval_key, "evalAppearance") !== FALSE) && (!in_array($eval_key, $eval_exceptions))) {
								$eval_sanitized_key = sterilize($eval_key);
								if ($eval_sanitized_key == "evalAppearanceColorChoice") {
									$eval_sanitized_key = "evalAppearanceColor";
									if (($eval_value == "999") && (isset($_POST['evalAppearanceColorOther']))) $eval_value = $purifier->purify(sterilize($_POST['evalAppearanceColorOther']));
								}
								$eval_appearance[$eval_sanitized_key] = $eval_value;
							}
							if ((strpos($eval_key, "evalFlavor") !== FALSE) && (!in_array($eval_key, $eval_exceptions))) $eval_flavor[sterilize($eval_key)] = $eval_value;
							if ((strpos($eval_key, "evalMouthfeel") !== FALSE) && (!in_array($eval_key, $eval_exceptions))) $eval_mouthfeel[sterilize($eval_key)] = $eval_value;
							if (strpos($eval_key, "evalFlaws") !== FALSE) { if (!empty($eval_value)) $eval_flaws[] = $eval_value; }

						}

						if (!empty($eval_aroma)) $data['evalAromaChecklist'] = json_encode($eval_aroma);
						if (!empty($eval_appearance)) $data['evalAppearanceChecklist'] = json_encode($eval_appearance);
						if (!empty($eval_flavor)) $data['evalFlavorChecklist'] = json_encode($eval_flavor);
						if (!empty($eval_mouthfeel)) $data['evalMouthfeelChecklist'] = json_encode($eval_mouthfeel);
						if (!empty($eval_flaws)) $data['evalFlaws'] = implode(", ", $eval_flaws);

					}

					// Resolve the target row: reuse the posted id only if it's a real
					// row already owned by this judge for this entry; else reuse an
					// existing draft row for this judge+entry; else insert fresh.
					$target_id = 0;

					if ((is_numeric($id)) && ((int)$id > 0)) {
						$db_conn->where('id', (int)$id);
						$row_existing = $db_conn->getOne($prefix."evaluation", "id, evalJudgeInfo");
						if ((!empty($row_existing)) && ((int)$row_existing['evalJudgeInfo'] === $eval_judge_id)) $target_id = (int)$row_existing['id'];
					}

					if ($target_id == 0) {
						$db_conn->where('eid', $eval_eid);
						$db_conn->where('evalJudgeInfo', $eval_judge_id);
						$db_conn->where('evalDraft', 1);
						$db_conn->orderBy('id', 'DESC');
						$row_draft = $db_conn->getOne($prefix."evaluation", "id");
						if (!empty($row_draft)) $target_id = (int)$row_draft['id'];
					}

					if ($target_id > 0) {
						$db_conn->where('id', $target_id);
						if ($db_conn->update($prefix."evaluation", $data)) {
							$status = 1;
							$id = $target_id;
							$saved_at = time();
						}
						else $error_type = 3;
					}
					else {
						$data['evalInitialDate'] = time();
						$new_id = $db_conn->insert($prefix."evaluation", $data);
						if ($new_id) {
							$status = 1;
							$id = $new_id;
							$saved_at = time();
						}
						else $error_type = 3;
					}

				}

			}

		}

		if ($go == "evalPlace") {
			$input = sterilize($_POST['evalPlace']);
			if (empty($input)) $data = array($go => NULL);
			else {
				if ($input == "0") $data = array($go => NULL);
				else $data = array($go => $input);
			}
		}

		if ($go == "evalMiniBOS") {
			$input = sterilize($rid1);
			if (empty($input)) $data = array($go => 0);
			else $data = array($go => $input);
		}

		if (($go == "evalPlace") || ($go == "evalMiniBOS")) {

			// Both controls are rendered on the dashboard ONLY inside the "HJ" (Head
			// Judge)-gated block for the entry's OWN table (see
			// eval/judging_dashboard.eval.php) - that check is purely client-side, so
			// any judge/steward/staff (userLevel 2, already let into this whole
			// action=="evaluation" branch above) could otherwise hit this endpoint
			// directly for any eid and set medal placements for a table they don't
			// head-judge. Re-verify the same role here, exempting userLevel <= 1
			// (Top-Level Admin/Admin) the same way eval/db.eval.php's $eval_is_staff
			// exempts them from the analogous view-access check.
			$eval_place_authorized = ($_SESSION['userLevel'] <= 1);

			if (!$eval_place_authorized) {

				$db_conn->where('eid', $id);
				$db_conn->where('evalTable', NULL, 'IS NOT');
				$row_eval_table = $db_conn->getOne($prefix."evaluation", "evalTable");

				if (!empty($row_eval_table['evalTable'])) {
					$db_conn->where('bid', $_SESSION['user_id']);
					$db_conn->where('assignTable', $row_eval_table['evalTable']);
					$db_conn->where('assignment', 'J');
					$db_conn->where('assignRoles', '%HJ%', 'LIKE');
					$row_hj_check = $db_conn->getOne($prefix."judging_assignments", "id");
					$eval_place_authorized = !empty($row_hj_check);
				}

			}

			if (!$eval_place_authorized) {
				$error_type = 2; // not authorized
			}

			else {
				$update_table = $prefix.$action;
				$db_conn->where ('eid', $id);
				if ($db_conn->update ($update_table, $data)) $status = 1;
				else $error_type = 3; // SQL error
			}

		}

	} // end if ($action == "evaluation")

}

if (($session_active) && ($_SESSION['userLevel'] <= 1) && ($referrer_ok)) {

	if ($action == "brewing") {
		
		$eid = $id;
		if ($rid1 != "default") $brewBrewerID = $rid1;

		if ($go == "brewAdminNotes") {
			$input = sterilize($_POST['brewAdminNotes']);
		}

		if ($go == "brewStaffNotes") {
			$input = sterilize($_POST['brewStaffNotes']);
		}

		if ($go == "brewBoxNum") {
			$input = sterilize($_POST['brewBoxNum']);
		}

		if ($go == "brewBottlesCounted") {
			$input = sterilize($_POST['brewBottlesCounted']);
		}

		if ($go == "brewJudgingNumber") {
			$post = str_replace("^","-",$_POST['brewJudgingNumber']);
			$input = sterilize($post);
			$input = strtolower($input);
		}

		if ($go == "brewPaid") {
			$input = sterilize($_POST['brewPaid']);
		}

		if ($go == "brewReceived") {
			$input = sterilize($_POST['brewReceived']);
		}

		$update_table = $prefix."brewing";

		// brewBottlesCounted: 0 is a real, meaningful counted value (nothing
		// arrived) - the generic empty()/"0" handling below would otherwise treat
		// it the same as never having counted at all (empty("0") is true in PHP).
		// Same class of issue as #907 (brewerDropOff).
		if (($go == "brewBottlesCounted") && ($_POST['brewBottlesCounted'] !== "")) {
			$data = array($go => $input, 'brewUpdated' => date('Y-m-d H:i:s', time()));
		}

		elseif (empty($input)) {

			if ($rid2 == "text-col") {
				$data = array($go => '', 'brewUpdated' => date('Y-m-d H:i:s', time()));
			}

			else {
				$data = array($go => NULL, 'brewUpdated' => date('Y-m-d H:i:s', time()));
			}

		}

		else {

			if ($input == "0") {
				$data = array($go => NULL, 'brewUpdated' => date('Y-m-d H:i:s', time()));
			}

			else {
				$data = array($go => $input, 'brewUpdated' => date('Y-m-d H:i:s', time()));
			}

		}

		$db_conn->where ('id', $id);
		if ($db_conn->update ($update_table, $data)) $status = 1;
		else $error_type = 3; // SQL error

		// An entry just marked as received joins the table that has its style
		if (($go == "brewReceived") && ($status == 1)) judging_flights_sync($id);

	} // END if ($action == "brewing")

	if ($action == "styles") {

		$styles_db_table = $prefix."styles";

		if ($go == "brewStyleAtLimit") {

			$input = sterilize($_POST['brewStyleAtLimit']);
			$data = array('brewStyleAtLimit' => (!empty($input)) ? 1 : NULL);

			$db_conn->where ('id', $id);
			if ($db_conn->update ($styles_db_table, $data)) $status = 1;
			else $error_type = 3; // SQL error

		} // end if ($go == "brewStyleAtLimit")

		if ($go == "brewStyleActive") {

			$input = sterilize($_POST['brewStyleActive']);

			// "Accepted" styles aren't a column on the styles table itself -
			// they're a JSON map (id => style summary) on
			// {prefix}preferences.prefsSelectedStyles, the same one
			// includes/process/process_styles.inc.php's batch "update"
			// action (the Update Accepted Styles fallback form) maintains.
			//
			// A "select all" click fires this save for every visible style
			// at once, so a PHP-side read-decode-modify-encode-write here
			// (read the JSON, change one key, write the whole thing back)
			// would lose updates: many concurrent requests each read the
			// same starting snapshot, and whichever finishes last overwrites
			// the DB with a version that only reflects its own change, not
			// the others' - the exact "each row said Saved, but nothing
			// stuck" symptom. JSON_MERGE_PATCH (RFC 7396: a key set to null
			// in the patch removes that key; any other key is added/
			// replaced) pushes the single-key add/remove into one atomic
			// UPDATE that MySQL/MariaDB itself row-locks, so concurrent
			// saves for different styles can never clobber each other.
			// (JSON_SET/JSON_REMOVE would work too, but JSON_SET's non-JSON
			// argument needs CAST(... AS JSON) to be treated as a document
			// rather than a scalar string - syntax MariaDB doesn't support -
			// so JSON_MERGE_PATCH's whole-document patch argument, which
			// needs no such cast, is used for both directions instead.)
			if (!empty($input)) {

				$db_conn->where("id", $id);
				$row_style = $db_conn->getOne($styles_db_table, "id, brewStyle, brewStyleGroup, brewStyleNum, brewStyleVersion, brewStyleType");

				if ($row_style) {
					$patch = json_encode(array((string)$id => array(
						'id' => $row_style['id'],
						'brewStyle' => sterilize($row_style['brewStyle']),
						'brewStyleGroup' => sterilize($row_style['brewStyleGroup']),
						'brewStyleNum' => sterilize($row_style['brewStyleNum']),
						'brewStyleVersion' => sterilize($row_style['brewStyleVersion']),
						'brewStyleType' => $row_style['brewStyleType']
					)));
				}

			}

			else {
				$patch = json_encode(array((string)$id => null));
			}

			if (!empty($patch)) {
				$sql = "UPDATE ".$prefix."preferences SET prefsSelectedStyles = JSON_MERGE_PATCH(COALESCE(NULLIF(prefsSelectedStyles, ''), '{}'), ?) WHERE id = 1";
				$db_conn->rawQuery($sql, array($patch));
				if ($db_conn->getLastErrno() === 0) {
					$status = 1;
					// $_SESSION['prefsSelectedStyles'] (and every other
					// prefs* session var) is only ever reloaded from the DB
					// when $_SESSION['prefs'.$prefix_session] is unset -
					// includes/db/common.db.php's cache guard - so this
					// direct DB write would otherwise leave the admin's own
					// session showing stale (pre-save) checkbox state on
					// every page view until they log out, no matter how
					// many successful saves happen. Unsetting it here forces
					// exactly one fresh reload on the next page load, same
					// as the batch fallback in process_styles.inc.php
					// already does after its own save.
					unset($_SESSION['prefs'.$prefix_session]);
				}
				else $error_type = 3; // SQL error
			}

		} // end if ($go == "brewStyleActive")

		// Batched counterparts of the two handlers above, used by a
		// "select all" checkbox on index.php?section=admin&go=styles:
		// applying the SAME new value to every affected style as one SQL
		// statement instead of one request (and one MyISAM table-lock
		// acquisition - {prefix}styles and {prefix}preferences are both
		// MyISAM, table-level-locked on every write) per style. Confirmed
		// live: one row at a time, "select all" on a ~195-style set took
		// ~25 seconds and, sent concurrently instead of sequentially,
		// occasionally dropped a handful of saves outright once the DB's
		// max_connections was exceeded. Folding the whole batch into a
		// single statement removes both problems - there's only ever one
		// request and one lock acquisition, no matter how many rows.
		if (($go == "brewStyleAtLimitAll") || ($go == "brewStyleActiveAll")) {

			$ids = json_decode($_POST['ids'] ?? '[]', true);
			$ids = is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : array();

			if (!empty($ids)) {

				if ($go == "brewStyleAtLimitAll") {

					$input = sterilize($_POST['brewStyleAtLimit']);
					$data = array('brewStyleAtLimit' => (!empty($input)) ? 1 : NULL);

					$db_conn->where('id', $ids, 'IN');
					if ($db_conn->update($styles_db_table, $data)) $status = 1;
					else $error_type = 3; // SQL error

				}

				if ($go == "brewStyleActiveAll") {

					$input = sterilize($_POST['brewStyleActive']);

					// Confirmed live (2026-09-15): MariaDB 10.4.32's
					// JSON_MERGE_PATCH() intermittently drops one key
					// (observed at different positions in different runs,
					// not consistently "the first key") whenever the
					// removals it's asked to apply bring the resulting
					// document close to/exactly empty - reproduced
					// deterministically outside this app via a plain
					// SELECT JSON_MERGE_PATCH(doc, patch) against the real
					// prefsSelectedStyles document, including when chunked
					// into smaller per-call patches (the LAST chunk still
					// drains the document to near-empty, since the earlier
					// chunks already removed most of it) - an engine
					// limitation, not an application bug, and not one
					// avoidable by staying under some patch-size threshold.
					//
					// The single-style handler above still uses
					// JSON_MERGE_PATCH, because it genuinely needs
					// concurrency-safety against OTHER simultaneous single-
					// style saves (e.g. a second browser tab). This batch
					// endpoint doesn't have that problem to begin with -
					// it's already exactly one request for the whole
					// "select all" click, so there's nothing else to race
					// against - so it reads, modifies in PHP, and writes
					// back the whole document in one UPDATE instead,
					// sidestepping the buggy function entirely.
					$db_conn->where('id', 1);
					$row_prefs_selected_styles = $db_conn->getOne($prefix."preferences", "prefsSelectedStyles");
					$selected_styles = json_decode($row_prefs_selected_styles['prefsSelectedStyles'] ?? '', true);
					if (!is_array($selected_styles)) $selected_styles = array();

					if (!empty($input)) {

						$db_conn->where('id', $ids, 'IN');
						$rows_style_batch = $db_conn->get($styles_db_table, null, "id, brewStyle, brewStyleGroup, brewStyleNum, brewStyleVersion, brewStyleType");

						if ($rows_style_batch) {
							foreach ($rows_style_batch as $row_style_batch) {
								$selected_styles[$row_style_batch['id']] = array(
									'id' => $row_style_batch['id'],
									'brewStyle' => sterilize($row_style_batch['brewStyle']),
									'brewStyleGroup' => sterilize($row_style_batch['brewStyleGroup']),
									'brewStyleNum' => sterilize($row_style_batch['brewStyleNum']),
									'brewStyleVersion' => sterilize($row_style_batch['brewStyleVersion']),
									'brewStyleType' => $row_style_batch['brewStyleType']
								);
							}
						}

					}

					else {
						foreach ($ids as $batch_id) unset($selected_styles[$batch_id]);
					}

					$data = array('prefsSelectedStyles' => json_encode($selected_styles));
					$db_conn->where('id', 1);
					if ($db_conn->update($prefix."preferences", $data)) {
						$status = 1;
						// See the single-style brewStyleActive handler
						// above for why this is needed.
						unset($_SESSION['prefs'.$prefix_session]);
					}
					else $error_type = 3; // SQL error

				}

			}

		} // end if brewStyleAtLimitAll / brewStyleActiveAll

	} // END if ($action == "styles")

	if ($action == "sponsors") {

		if ($go == "sponsorEnable") {
			$input = sterilize($_POST['sponsorEnable']);
		}

		if ($go == "sponsorLevel") {
			$input = sterilize($_POST['sponsorLevel']);
		}

		if ($go == "sponsorText") {
			$input = sterilize($_POST['sponsorText']);
		}

		if ($go == "sponsorImage") {
			$input = sterilize($_POST['sponsorImage']);
		}

		if ($go == "sponsorImageURL") {
			// check_http() lives in process.lib.php, not loaded by this file's bootstrap chain
			// by default (only common.lib.php is) - require it explicitly, same as other
			// call sites that need a function from it outside the usual request path.
			require_once(LIB.'process.lib.php');
			$input = check_http(sterilize($_POST['sponsorImageURL']));
		}

		$update_table = $prefix."sponsors";

		if (empty($input)) {
			if ($rid2 == "text-col")  $data = array($go => '');
			else $data = array($go => NULL);
		}

		else {
			if ($input == "0") $data = array($go => NULL);
			else $data = array($go => $input);
		}

		// A sponsor's logo is either an uploaded file OR a hotlinked URL (issue #371), never
		// both - the list view shows only the one control matching the row's current mode
		// (see admin/sponsors.admin.php), but clear the sibling column here too as a second
		// line of defense, since this endpoint is the actual write path for both controls.
		if (($go == "sponsorImage") && (!empty($input))) $data['sponsorImageURL'] = NULL;
		if (($go == "sponsorImageURL") && (!empty($input))) $data['sponsorImage'] = NULL;

		$db_conn->where ('id', $id);
		if ($db_conn->update ($update_table, $data)) $status = 1;
		else $error_type = 3; // SQL error

	} // END if ($action == "sponsors")

	if ($action == "judging_staff") {

		$update_table = $prefix."staff";

		if ($go == "staff_judge") $post = sterilize($_POST['staff_judge']);
		if ($go == "staff_steward") $post = sterilize($_POST['staff_steward']);
		if ($go == "staff_staff") $post = sterilize($_POST['staff_staff']);
		if ($go == "staff_judge_bos") $post = sterilize($_POST['staff_judge_bos']);
		
		if ($go == "staff_organizer") {

			$uid = sterilize($_POST['staff_organizer']);

			if (!empty($uid)) {

				// Clear organizer from the staff table
				$data = array('staff_organizer' => 0);
				$result = $db_conn->update ($update_table, $data);

				$db_conn->where ("uid", $uid);
				$row_org = $db_conn->getOne ($update_table, null, "uid");
				$totalRows_org = $db_conn->count;
				
				if ($totalRows_org == 0) {
					
					$data = array(
						'staff_organizer' => 1,
						'staff_staff' => 0,
						'staff_judge' => 0,
						'staff_judge_bos' => 0,
						'staff_steward' => 0,
						'uid' => $uid
					);
					if ($db_conn->insert ($update_table, $data)) $status = 1;
					else $error_type = 3; // SQL error

				}

				else {

					if ($uid == $row_org['uid']) {

						$data = array(
							'staff_organizer' => 1,
							'staff_staff' => 0,
							'staff_judge' => 0,
							'staff_judge_bos' => 0,
							'staff_steward' => 0
						);
						$db_conn->where ('uid', $uid);
						if ($db_conn->update ($update_table, $data)) $status = 1;
						else $error_type = 3; // SQL error

					}

					else $error_type = 3; // SQL error
					
				}

			}

			else $error_type = 3;
			
		}

		else {

			if ((empty($post)) || ($post == 0)) $post = 0;
			else $post = 1;

			$staff_organizer = 0;
			$staff_staff = 0;
			$staff_judge = 0;
			$staff_judge_bos = 0;
			$staff_steward = 0;

			if ($go == "staff_staff") $staff_staff = $post;
			if ($go == "staff_judge") $staff_judge = $post;
			if ($go == "staff_steward") $staff_steward = $post;

			$db_conn->where ("uid", $id);
			$row_staff_assign = $db_conn->getOne ($update_table, null, "uid");
			$totalRows_staff_assign = $db_conn->count;

			if ($totalRows_staff_assign == 0) {

				$data = array(
					'staff_organizer' => $staff_organizer,
					'staff_staff' => $staff_staff,
					'staff_judge' => $staff_judge,
					'staff_judge_bos' => $staff_judge_bos,
					'staff_steward' => $staff_steward,
					'uid' => $id
				);
				if ($db_conn->insert ($update_table, $data)) $status = 1;
				else $error_type = 3; // SQL error

			}

			else {

				$data = array($go => $post);
				$db_conn->where ('uid', $id);
				if ($db_conn->update ($update_table, $data)) $status = 1;
				else $error_type = 3; // SQL error

			}
			
			if (($go == "staff_judge") || ($go == "staff_steward")) {

				// Unassign from any tables
				if ((empty($post)) || ($post == 0)) {

					$db_conn->where ("bid", $id);
					if ($go == "staff_judge") $db_conn->where ("assignment", "J");
					if ($go == "staff_steward") $db_conn->where ("assignment", "S");
					$rows_table_assign = $db_conn->get ($prefix."judging_assignments", null, "id");
					$totalRows_table_assign = $db_conn->count;

					if ($totalRows_table_assign > 0) {

						foreach ($rows_table_assign as $row_table_assign) {

							$update_table = $prefix."judging_assignments";
							$db_conn->where ('id', $row_table_assign['id']);
							$result = $db_conn->delete($update_table);

						}

					}

				}
			
			}

		}		

	}
	
	// judging_scores DB Table
	if (($action == "judging_scores") || ($action == "judging_scores_bos")) {

		$eid = $id;
		$bid = "";
		$scoreTable = "";
		$scoreType = "";
		$scoreEntry = NULL;
		$scorePlace = NULL;
		$scoreMiniBOS = NULL;
		
		if ($rid1 != "default") $bid = $rid1;
		if ($rid2 != "default") $scoreTable = $rid2;
		if ($rid3 != "default") $scoreType = $rid3;

		if ($go == "scoreEntry") $post = $_POST['scoreEntry'];
		if ($go == "scorePlace") $post = $_POST['scorePlace'];
		if (($go == "scoreMiniBOS") && (!empty($_POST['scoreMiniBOS']))) $post = $_POST['scoreMiniBOS'];

		if ((empty($post)) || ($post == "null")) $post = 0;

		if (is_numeric($post)) {

			// For scores, all ajax input will be an integer - filter as such
			$input = sterilize($post);

			// However, if that number is actually zero, make the value null instead for storage in DB
			if ($input == 0) $input = NULL;
			
			
			// First, query if there is a record with the eid
			$db_conn->where ("eid", $eid);
			$row_already_scored = $db_conn->getOne ($prefix.$action);
			$totalRows_already_scored = $db_conn->count;

			// If so, update the row
			if ($totalRows_already_scored == 1) {
				
				$process = TRUE;

				$update_table = $prefix.$action;
				$data = array($go => $input);

				if ($process) {
					$db_conn->where ('id', $row_already_scored['id']);
					if ($db_conn->update ($update_table, $data)) $status = 1;
				}
				else $error_type = 3; // SQL error

			}

			// If not, add a row
			else if ($totalRows_already_scored == 0) {

				if (($action == "judging_scores") && ($rid1 != "default") && ($rid2 != "default") && ($rid3 != "default")) $process = TRUE;
				if (($action == "judging_scores_bos") && ($rid1 != "default") && ($rid3 != "default")) $process = TRUE;
				if ($go == "scoreEntry") $scoreEntry = $input;	
				if ($go == "scorePlace") $scorePlace = $input;		
				if ($go == "scoreMiniBOS") $scoreMiniBOS = $input;

				$update_table = $prefix.$action;

				if ($action == "judging_scores") {

					$data = array(
						'eid' => $eid,
						'bid' => $bid,
						'scoreTable' => $scoreTable,
						'scoreEntry' => $scoreEntry,
						'scorePlace' => $scorePlace,
						'scoreType' => $scoreType,
						'scoreMiniBOS' => $scoreMiniBOS
					);

					if ($process) {
						if ($db_conn->insert ($update_table, $data)) $status = 1;
					}

					else $error_type = 3; // SQL error

				}

				if ($action == "judging_scores_bos") {

					$data = array(
						'eid' => $eid,
						'bid' => $bid,
						'scoreEntry' => $scoreEntry,
						'scorePlace' => $scorePlace,
						'scoreType' => $scoreType
					);

					if ($process) {
						if ($db_conn->insert ($update_table, $data)) $status = 1;
					}

					else $error_type = 3; // SQL error

				}

			}

			// If more than one in the DB, perform some functions
			else {
				if (($rid1 != "default") && ($rid2 != "default") && ($rid3 != "default")) $process = TRUE;
			}

		} // END if (is_numeric($post))

		else {
			$error_type = 1;
		}

	} // END if ($action == "scores")

}

if (!$session_active) $status = 9; // Session expired, not enabled, etc.

$return_json = array(
	"status" => "$status",
	"query" => "$sql",
	"post" => "$post",
	"input" => "$input",
	"id" => $id,
	"error_type" => "$error_type",
	"saved_at" => "$saved_at"
);

// Return the json
echo json_encode($return_json);

?>