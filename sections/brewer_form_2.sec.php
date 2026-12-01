<?php

$show_partners_orgs = FALSE;

if ($_SESSION['prefsProEdition'] == 1) {
    
    $participant_orgs_label = $label_industry_affiliations;
    $show_partners_orgs = TRUE;

    $org_array_lower = array();
    foreach ($org_array as $value) {
        $org_array_lower[] = strtolower($value);
    }
    $org_array = implode(",",$org_array_lower);

}

else $participant_orgs_label = $label_brewing_partners;

$styles_selected = array();
$styles_selected = json_decode($_SESSION['prefsSelectedStyles'],true);

if (!empty($styles_selected)) {

    /**
     * The one-time migration that originally populated prefsSelectedStyles (v2.6.2.0,
     * update/run_update.php) never wrote an 'id' key into each entry's value - only
     * later code paths (adding a custom style; the "Accepted Styles" bulk resubmit
     * in admin/styles.admin.php) started doing that. Every entry's own array key has
     * always correctly been the style id in every format, though - backfill it into
     * the value here (before array_multisort() below re-indexes the array itself,
     * which would otherwise make the array key useless as a fallback) so the
     * isset($value['id']) check a few lines down doesn't silently skip every style
     * from that original migration format, which is exactly what made every Likes/
     * Non-Preferred style checkbox vanish for any install that had never since done a
     * full "Accepted Styles" resubmit.
     */
    foreach ($styles_selected as $style_key_pb => &$style_value_pb) {
        if ((!isset($style_value_pb['id'])) || ($style_value_pb['id'] === "")) $style_value_pb['id'] = $style_key_pb;
    }
    unset($style_value_pb);

    if ($_SESSION['style_set_no_numbering']) array_multisort(array_column($styles_selected, 'brewStyle'), SORT_ASC, array_column($styles_selected, 'brewStyleNum'), SORT_ASC, $styles_selected);
    else array_multisort(array_column($styles_selected, 'brewStyleGroup'), SORT_ASC, array_column($styles_selected, 'brewStyleNum'), SORT_ASC, $styles_selected);

    $j_likes_form_elements = "";
    $j_dislikes_form_elements = "";

    $a = array();
    $b = array();

    if (isset($row_brewer['brewerJudgeLikes'])) { 
        $a = explode(",", $row_brewer['brewerJudgeLikes']);
    }

    if (isset($row_brewer['brewerJudgeDislikes'])) { 
        $b = explode(",", $row_brewer['brewerJudgeDislikes']);
    }

    foreach($styles_selected as $key => $value) {

        if ((isset($value['id'])) && (!empty($value['id']))) {
            $style_display = "";
            $style_selected_likes = "";
            if (in_array($value['id'], $a)) $style_selected_likes = "CHECKED";

            $style_selected_dislikes = "";
            if (in_array($value['id'], $b)) $style_selected_dislikes = "CHECKED";

            if ($_SESSION['style_set_no_numbering']) {
                $style_display .= $value['brewStyle'];
            }
            
            else $style_display .= ltrim($value['brewStyleGroup'], "0").$value['brewStyleNum'].": ".$value['brewStyle'];

            $j_likes_form_elements .= "<div class=\"checkbox\">\n";
            $j_likes_form_elements .= "<label>\n";
            $j_likes_form_elements .= sprintf("<input name=\"brewerJudgeLikes[]\" type=\"checkbox\" value=\"%s\" %s>\n", $value['id'], $style_selected_likes);
            $j_likes_form_elements .= $style_display;
            $j_likes_form_elements .= "\n</label>\n";
            $j_likes_form_elements .= "</div>\n";

            $j_dislikes_form_elements .= "<div class=\"checkbox\">\n";
            $j_dislikes_form_elements .= "<label>\n";
            $j_dislikes_form_elements .= sprintf("<input name=\"brewerJudgeDislikes[]\" type=\"checkbox\" value=\"%s\" %s>\n", $value['id'], $style_selected_dislikes);
            $j_dislikes_form_elements .= $style_display;
            $j_dislikes_form_elements .= "\n</label>\n";
            $j_dislikes_form_elements .= "</div>\n";
        }
        
    }

}

if (!$entrant_type_brewery) { 
        
    $judge_checked = FALSE;
    if ((($action == "add") || ($action == "register")) && ($go == "judge")) $judge_checked = TRUE;
    if (($action == "edit") && ($row_brewer['brewerJudge'] == "Y")) $judge_checked = TRUE;

?>

<a name="judging"></a>
<section id="judge-preferences">
    <div class="form-group">
        <label for="brewerJudge" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_judging; ?></label>
        <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <div class="input-group">
                <label class="radio-inline">
                    <input type="radio" name="brewerJudge" value="Y" id="brewerJudge_0" <?php if ($judge_checked) echo "CHECKED"; ?>> <?php echo $label_yes; ?>
                </label>
                <label class="radio-inline">
                    <input type="radio" name="brewerJudge" value="N" id="brewerJudge_1" data-has-any-assignment="<?php echo (!empty($judge_has_any_assignment)) ? "1" : "0"; ?>" <?php if (!$judge_checked) echo "CHECKED"; ?>> <?php echo $label_no; ?>
                </label>
            </div>
            <span class="help-block"><?php echo $brewer_text_006; ?></span>
            <?php if (!empty($judge_has_any_assignment)) { ?>
            <!-- GitHub issue #1752: warn before a full judging opt-out orphans an existing table assignment - see the matching server-side check in process_brewer_info.inc.php -->
            <div class="alert alert-warning bcoem-deregister-warning" id="deregister-warning-judge-all" style="display:none;margin-top:5px;">
                <label class="checkbox-inline"><input type="checkbox" name="confirmDeregisterJudgeAll" value="1"> This user is currently assigned to judge at least one table. Check this box to opt out of judging entirely anyway.</label>
            </div>
            <?php } ?>
        </div>
    </div>
    <div id="bjcp-id" class="form-group">
        <label for="brewerJudgeID" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_bjcp_id; ?></label>
        <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            
            <input class="form-control" id="brewerJudgeID" name="brewerJudgeID" type="text" value="<?php if ($action == "edit") echo h($row_brewer['brewerJudgeID']); ?>" placeholder="" <?php if ($psort == "judge") echo "autofocus"; ?>>
        </div>
    </div>
    <div id="brewerJudgeFields">
        <?php if (($totalRows_judging > 0) || (($go == "admin") && ($filter != "default"))) { ?>
        <div class="form-group <?php if (($view == "all-availability") || ($view == "judging-availability")) echo "text-warning"; ?>">
            <?php if (!empty($judge_location_avail)) { ?>
            <label for="brewerJudgeLocation" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_judging_avail; ?></label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <?php echo $judge_location_avail; ?>
            </div>
            <?php } // end if (!empty($judge_location_avail))?>
        </div>
        <?php } // end if (($totalRows_judging > 1) || (($go == "admin") && ($filter != "default"))) } ?>
        <div class="form-group">
            <label for="brewerJudgeMead" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_bjcp_mead; ?></label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <div class="input-group">
                    <label class="radio-inline">
                        <input type="radio" name="brewerJudgeMead" value="Y" id="brewerJudgeMead_0" <?php if (($action == "edit") && ($row_brewer['brewerJudgeMead'] == "Y")) echo "CHECKED"; ?>> <?php echo $label_yes; ?>
                    </label>
                    <label class="radio-inline">
                        <input type="radio" name="brewerJudgeMead" value="N" id="brewerJudgeMead_1" <?php if (($action == "edit") && (($row_brewer['brewerJudgeMead'] == "N") || ($row_brewer['brewerJudgeMead'] == ""))) echo "CHECKED"; ?>> <?php echo $label_no; ?>
                    </label>
                </div>
                <span class="help-block"><?php echo $brewer_text_007; ?></span>
            </div>
        </div>
        <div class="form-group">
            <label for="brewerJudgeMead" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_bjcp_cider; ?></label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <div class="input-group">
                    <label class="radio-inline">
                        <input type="radio" name="brewerJudgeCider" value="Y" id="brewerJudgeCider_0" <?php if (($action == "edit") && ($row_brewer['brewerJudgeCider'] == "Y")) echo "CHECKED"; ?>> <?php echo $label_yes; ?>
                    </label>
                    <label class="radio-inline">
                        <input type="radio" name="brewerJudgeCider" value="N" id="brewerJudgeCider_1" <?php if (($action == "edit") && (($row_brewer['brewerJudgeCider'] == "N") || ($row_brewer['brewerJudgeCider'] == ""))) echo "CHECKED"; ?>> <?php echo $label_no; ?>
                    </label>
                </div>
                <span class="help-block"><?php echo $brewer_text_035; ?></span>
            </div>
        </div>
        <?php $judge_array = explode(",",$row_brewer['brewerJudgeRank']); ?>
        <div class="form-group"><!-- Form Group Radio STACKED -->
            <label for="brewerJudgeRank" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_bjcp_rank; ?></label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <div class="input-group">
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Non-BJCP" <?php if (($action == "edit") && (in_array("Non-BJCP",$judge_array) || in_array("Novice",$judge_array))) echo "CHECKED"; else echo "CHECKED" ?>> Non-BJCP *
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Rank Pending" <?php if (($action == "edit")  && in_array("Rank Pending",$judge_array)) echo "CHECKED"; ?>> Rank Pending
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                             <input type="radio" name="brewerJudgeRank[]" value="Mead/Cider Only" <?php if (($action == "edit") && in_array("Mead/Cider Only",$judge_array)) echo "CHECKED"; ?>> BJCP Certified Mead and/or Cider Only
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Recognized" <?php if (($action == "edit") && in_array("Recognized",$judge_array)) echo "CHECKED"; ?>> Recognized
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Certified" <?php if (($action == "edit") && in_array("Certified",$judge_array)) echo "CHECKED"; ?>> Certified
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Distinguished Certified" <?php if (($action == "edit") && in_array("Distinguished Certified",$judge_array)) echo "CHECKED"; ?>> Distinguished Certified
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="National" <?php if (($action == "edit") && in_array("National",$judge_array)) echo "CHECKED"; ?>> National
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Distinguished National" <?php if (($action == "edit") && in_array("Distinguished National",$judge_array)) echo "CHECKED"; ?>> Distinguished National
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                             <input type="radio" name="brewerJudgeRank[]" value="Master" <?php if (($action == "edit") && in_array("Master",$judge_array)) echo "CHECKED"; ?>> Master
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Honorary Master" <?php if (($action == "edit") && in_array("Honorary Master",$judge_array)) echo "CHECKED"; ?>> Honorary Master
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Grand Master" <?php if (($action == "edit") && in_array("Grand Master",$judge_array)) echo "CHECKED"; ?>> Grand Master
                        </label>
                    </div>
                    <div class="radio">
                        <label>
                            <input type="radio" name="brewerJudgeRank[]" value="Honorary Grand Master" <?php if (($action == "edit") && in_array("Honorary Grand Master",$judge_array)) echo "CHECKED"; ?>>Honorary Grand Master
                        </label>
                    </div>
                </div>
                <span class="help-block">
                    <p><?php echo $brewer_text_008; ?></p>
                    <p><?php echo $brewer_text_009; ?></p>
                    </p>
                </span>
            </div>
        </div>
        <div class="form-group">
            <label for="brewerJudgeRank" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_designations; ?></label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <div class="input-group">
                    <div class="checkbox">
                        <label>
                             <input type="checkbox" name="brewerJudgeRank[]" value="Judge with Sensory Training" <?php if (($action == "edit") && in_array("Judge with Sensory Training",$judge_array)) echo "CHECKED"; ?>> Judge with Sensory Training
                        </label>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="brewerJudgeRank[]" value="Professional Brewer" <?php if (($action == "edit") && in_array("Professional Brewer",$judge_array)) echo "CHECKED"; ?>> Professional Brewer
                        </label>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="brewerJudgeRank[]" value="Professional Mead Maker" <?php if (($action == "edit") && in_array("Professional Mead Maker",$judge_array)) echo "CHECKED"; ?>> Professional Mead Maker
                        </label>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="brewerJudgeRank[]" value="Professional Cider Maker" <?php if (($action == "edit") && in_array("Professional Cider Maker",$judge_array)) echo "CHECKED"; ?>> Professional Cider Maker
                        </label>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="brewerJudgeRank[]" value="Certified Cider Guide" <?php if (($action == "edit") && in_array("Certified Cider Guide",$judge_array)) echo "CHECKED"; ?>> Certified Cider Guide
                        </label>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="brewerJudgeRank[]" value="Certified Pommelier" <?php if (($action == "edit") && in_array("Certified Pommelier",$judge_array)) echo "CHECKED"; ?>> Certified Pommelier
                        </label>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="brewerJudgeRank[]" value="Certified Cicerone" <?php if (($action == "edit") && in_array("Certified Cicerone",$judge_array)) echo "CHECKED"; ?>> Certified Cicerone
                        </label>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="brewerJudgeRank[]" value="Advanced Cicerone" <?php if (($action == "edit") && in_array("Advanced Cicerone",$judge_array)) echo "CHECKED"; ?>> Advanced Cicerone
                        </label>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="brewerJudgeRank[]" value="Master Cicerone" <?php if (($action == "edit") && in_array("Master Cicerone",$judge_array)) echo "CHECKED"; ?>> Master Cicerone
                        </label>
                    </div>

                 </div>
                <span class="help-block"><?php echo $brewer_text_010; ?></span>
            </div>
        </div>
        <div class="form-group">
            <label for="brewerJudgeExp" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_judge_comps; ?></label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <select class="selectpicker" name="brewerJudgeExp" id="brewerJudgeExp" data-width="auto" required>
                <option value="0"<?php if (($action == "edit") && ($row_brewer['brewerJudgeExp'] == "0")) echo " SELECTED"; ?>>0</option>
                <option value="1-5"<?php if (($action == "edit") && ($row_brewer['brewerJudgeExp'] == "1-5")) echo " SELECTED"; ?>>1-5</option>
                <option value="6-10"<?php if (($action == "edit") && ($row_brewer['brewerJudgeExp'] == "6-10")) echo " SELECTED"; ?>>6-10</option>
                <option value="10+"<?php if (($action == "edit") && ($row_brewer['brewerJudgeExp'] == "10+")) echo " SELECTED"; ?>>10+</option>
            </select>
            <span class="help-block"><?php echo $brewer_text_011; ?></span>
            </div>
        </div>
        
        <?php if (!empty($styles_selected)) { ?>
        <div class="form-group">
            <label for="brewerJudgeLikes" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">&nbsp;</label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                <button class="btn btn-info btn-block" type="button" data-toggle="collapse" data-target="#collapsePref" aria-expanded="false" aria-controls="collapsePref"><?php echo $label_judge_preferred; ?></button>
                <span class="help-block"><?php echo $brewer_text_017; ?></span>
            </div>
        </div>
        <div class="collapse" id="collapsePref">
            <div class="form-group">
                <label for="brewerJudgeLikes" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_judge_preferred; ?></label>
                <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                    <p><strong class="text-danger"><?php echo $brewer_text_012; ?></strong></p>
                    <?php echo $j_likes_form_elements; ?>
                </div>
            </div>
        </div>
        <div class="form-group">
        <label for="brewerJudgeDislikes" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label">&nbsp;</label>
                <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                    <button class="btn btn-info btn-block" type="button" data-toggle="collapse" data-target="#collapseNonPref" aria-expanded="false" aria-controls="collapseNonPref"><?php echo $label_judge_non_preferred; ?></button>
                    <span class="help-block"><?php echo $brewer_text_013; ?></span>
                </div>
        </div>
        <div class="collapse" id="collapseNonPref">
            <div class="form-group">
                <label for="brewJudgeDislikes" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_judge_non_preferred; ?></label>
                <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
                    <p><strong class="text-danger"><?php echo $brewer_text_014; ?></strong></p>
                    <?php echo $j_dislikes_form_elements; ?>
                </div>
            </div>
        </div>
        <?php } ?>
    </div><!-- ./ brewerJudgeFields -->
</section><!-- ./ judge-preferences -->

<a name="stewarding"></a>
<section id="steward-preferences">
    <div class="form-group">
        <label for="brewerSteward" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_stewarding; ?></label>
        <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <div class="input-group">
                
                <label class="radio-inline">
                    <input type="radio" name="brewerSteward" value="Y" id="brewerSteward_0" <?php if (($action == "add") && ($go == "judge")) echo "CHECKED"; if (($action == "edit") && ($row_brewer['brewerSteward'] == "Y")) echo "checked"; ?>> <?php echo $label_yes; ?>
                </label>
                <label class="radio-inline">
                    <input type="radio" name="brewerSteward" value="N" id="brewerSteward_1" data-has-any-assignment="<?php echo (!empty($steward_has_any_assignment)) ? "1" : "0"; ?>" <?php if (($action == "add") && ($go == "default")) echo "CHECKED"; if (($action == "edit") && ($row_brewer['brewerSteward'] == "N")) echo "checked"; ?>> <?php echo $label_no; ?>
                </label>
            </div>
            <span class="help-block"><?php echo $brewer_text_015; ?></span>
            <?php if (!empty($steward_has_any_assignment)) { ?>
            <!-- GitHub issue #1752: warn before a full stewarding opt-out orphans an existing table assignment - see the matching server-side check in process_brewer_info.inc.php -->
            <div class="alert alert-warning bcoem-deregister-warning" id="deregister-warning-steward-all" style="display:none;margin-top:5px;">
                <label class="checkbox-inline"><input type="checkbox" name="confirmDeregisterStewardAll" value="1"> This user is currently assigned to steward at least one table. Check this box to opt out of stewarding entirely anyway.</label>
            </div>
            <?php } ?>
        </div>
    </div>
    <?php if (($totalRows_judging == 1) && (($go != "admin") && ($filter == "default"))) {?>
    <input name="brewerStewardLocation" type="hidden" value="<?php echo "Y-".$row_judging3['id']; ?>" />
    <?php } if (($totalRows_judging > 1) || (($go == "admin") && ($filter != "default"))) { ?>
    <div id="brewerStewardFields">
        <?php if (!empty($steward_location_avail)) { ?>
        <div class="form-group <?php if (($view == "all-availability") || ($view == "stewarding-availability")) echo "text-warning"; ?>"><!-- Form Group NOT REQUIRED Select -->
            <label for="brewerStewardLocation" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_stewarding_avail; ?></label>
            <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <?php echo $steward_location_avail; ?>
            </div>
        </div>
        <?php } ?>
    </div>
    <?php } // end if (($totalRows_judging > 1) || (($go == "admin") && ($filter != "default"))) ?>
</section><!-- ./ steward-preferences -->
<?php if ($show_partners_orgs) { ?>
<section id="participant-orgs">
    <div class="form-group">
        <label for="brewerAssignment" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $participant_orgs_label; ?></label>
        <div class="col-lg-9 col-md-6 col-sm-8 col-xs-12">  
        <select class="selectpicker" multiple name="brewerAssignment[]" id="brewerAssignment" data-live-search="true" data-size="10" data-width="auto" data-show-tick="true" data-header="<?php echo $participant_orgs_label." - ".$label_select_below; ?>" title="<?php echo $participant_orgs_label." - ".$label_select_below; ?>">
            <?php echo $org_options; ?>
        </select>
        <span class="help-block"><?php if ($_SESSION['prefsProEdition'] == 1) echo $brewer_text_051; else echo $brewer_text_055; ?></span>
        </div>
    </div>
    <input name="allOrgs" type="hidden" value="<?php echo h(html_entity_decode($org_array, ENT_QUOTES, 'UTF-8')); ?>">
    <div id="brewerAssignmentOther" class="form-group">
        <label for="brewerAssignmentOther" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $participant_orgs_label." &ndash; ".$label_other; ?></label>
        <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <input class="form-control" name="brewerAssignmentOther" type="text" value="<?php if (($action == "edit") && (!empty($org_other))) echo h(html_entity_decode(str_replace(",",", ",$org_other), ENT_QUOTES, 'UTF-8')); ?>" placeholder="" pattern="[^%\x22]+">
            <div class="help-block">
                <p><?php if ($_SESSION['prefsProEdition'] == 1) echo $brewer_text_052; else echo $brewer_text_054; ?></p>
            </div>
        </div>
    </div>
</section>
<section id="judge-steward-waiver">
    <div id="judge-waiver" class="form-group">
        <label for="brewerJudgeWaiver" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_waiver; ?></label>
        <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <div class="checkbox">
                <p><?php echo $brewer_text_016; ?></p>
                <label>
                    <input type="checkbox" name="brewerJudgeWaiver" value="Y" id="brewerJudgeWaiver_0" checked required /><?php echo $brewer_text_018; ?>
                </label>
            </div>
            <div class="help-block with-errors"></div>
        </div>
    </div>
</section>
<section id="judge-steward-notes">
    <div class="form-group">
        <label for="brewerJudgeNotes" class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_org_notes; ?></label>
        <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <input class="form-control" name="brewerJudgeNotes" type="text" value="<?php if ($action == "edit") echo h($row_brewer['brewerJudgeNotes']); ?>" placeholder="">
            <span class="help-block"><?php echo $brewer_text_004; ?></span>
        </div>
    </div>
</section>
<?php } // end if ($show_partners_orgs) ?>
<?php
// Independent of $show_partners_orgs (Pro Edition's unrelated industry-
// affiliations toggle) - visibility is owned entirely by app.js/user.js
// (same #judge-steward-notes pattern this section rides alongside: no
// PHP-side display:none here, every show()/hide() call on that id in
// those two files has a matching call on this one), not by anything
// rendered here.
$diet_restrictions_has_value = (($action == "edit") && (!empty($row_brewer['brewerDietRestrictions'])) && ($row_brewer['brewerDietRestrictions'] != "None"));
?>
<section id="judge-steward-diet">
    <div class="form-group">
        <label class="col-lg-2 col-md-3 col-sm-4 col-xs-12 control-label"><?php echo $label_diet_restrictions ?? "Dietary Restrictions"; ?></label>
        <div class="col-lg-6 col-md-6 col-sm-8 col-xs-12">
            <div class="radio">
                <label>
                    <input type="radio" name="brewerDietChoice" value="none" id="brewerDietChoice_0" onclick="toggleDietRestrictions(this)" <?php if (!$diet_restrictions_has_value) echo "CHECKED"; ?> /> <?php echo $label_none ?? "None"; ?>
                </label>
            </div>
            <div class="radio">
                <label>
                    <input type="radio" name="brewerDietChoice" value="yes" id="brewerDietChoice_1" onclick="toggleDietRestrictions(this)" <?php if ($diet_restrictions_has_value) echo "CHECKED"; ?> /> <?php echo $label_diet_yes ?? "I have dietary restrictions"; ?>
                </label>
            </div>
            <div id="diet-restrictions-text-group" style="margin-top:8px;<?php if (!$diet_restrictions_has_value) echo " display:none;"; ?>">
                <textarea class="form-control" name="brewerDietRestrictions" id="brewerDietRestrictions" rows="2" required><?php if ($diet_restrictions_has_value) echo h($row_brewer['brewerDietRestrictions']); ?></textarea>
            </div>
            <span class="help-block"><?php echo $brewer_text_059 ?? "Required for judges, stewards, and staff. Choose None if you have no dietary restrictions. Otherwise describe them (allergies, vegetarian, gluten-free, and so on) so the organizer can plan meals."; ?></span>
        </div>
    </div>
</section>
<?php } // end if (!$entrant_type_brewery) ?>
<script type="text/javascript">
function toggleDietRestrictions(radio) {
    if (radio.value === "yes") {
        $("#diet-restrictions-text-group").fadeIn();
    }
    else {
        $("#diet-restrictions-text-group").fadeOut();
        $("#brewerDietRestrictions").val("");
    }
}
/**
 * GitHub issue #1752: heads-up only - the authoritative check is server-side in
 * process_brewer_info.inc.php. This just warns before submit so a judge/steward isn't
 * surprised to learn (after the fact, via the error banner) that removing their
 * availability would have orphaned a table assignment, and surfaces the confirmation
 * control they'd otherwise have no way to know exists.
 */
$(document).ready(function() {

    function bcoemToggleLocationWarning() {
        var $select = $(this);
        var warningId = "#deregister-warning-" + ($select.hasClass("steward-location-avail") ? "steward" : "judge") + "-" + $select.data("location-id");
        var isNo = (String($select.val() || "").indexOf("N-") === 0);
        var $warning = $(warningId);
        if ((isNo) && ($select.data("currently-assigned") == 1)) {
            $warning.show();
        }
        else {
            $warning.hide();
            $warning.find("input[type=checkbox]").prop("checked", false);
        }
    }

    $(".judge-location-avail, .steward-location-avail")
        .on("change changed.bs.select", bcoemToggleLocationWarning)
        .each(bcoemToggleLocationWarning);

    function bcoemToggleAllWarning(radioId, warningId) {
        var $radio = $(radioId);
        if ($radio.length === 0) return;
        var $warning = $(warningId);
        if (($radio.is(":checked")) && ($radio.data("has-any-assignment") == 1)) $warning.show();
        else {
            $warning.hide();
            $warning.find("input[type=checkbox]").prop("checked", false);
        }
    }

    $("input[name='brewerJudge']").on("change", function() { bcoemToggleAllWarning("#brewerJudge_1", "#deregister-warning-judge-all"); });
    $("input[name='brewerSteward']").on("change", function() { bcoemToggleAllWarning("#brewerSteward_1", "#deregister-warning-steward-all"); });
    bcoemToggleAllWarning("#brewerJudge_1", "#deregister-warning-judge-all");
    bcoemToggleAllWarning("#brewerSteward_1", "#deregister-warning-steward-all");

});
</script>