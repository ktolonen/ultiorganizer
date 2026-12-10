<?php

include_once __DIR__ . '/auth.php';
include_once 'lib/season.functions.php';
include_once 'lib/series.functions.php';
include_once 'lib/pool.functions.php';

$LAYOUT_ID = ADDSERIEFORMATS;

$title = _("Edit");
$html = "";

$poolId = 0;
//pool parameters
$pp = [
    "name" => "",
    "season_id" => "",
    "type" => "0",
    "ordering" => "A",
    "visible" => "0",
    "continuingpool" => "0",
    "alkupoolt" => "",
    "teams" => "0",
    "mvgames" => "1",
    "timeoutlen" => "0",
    "halftime" => "0",
    "winningscore" => "0",
    "timecap" => "0",
    "timeslot" => "0",
    "scorecap" => "0",
    "played" => "0",
    "addscore" => "0",
    "halftimescore" => "0",
    "timeouts" => "0",
    "timeoutsper" => "game",
    "timeoutsovertime" => "0",
    "timeoutstimecap" => "0",
    "betweenpointslen" => "0",
    "forfeitscore" => "0",
    "forfeitagainst" => "0",
    "drawsallowed" => "0",
];

if (isset($_GET["template"])) {
    $poolId = intval($_GET["template"]);
}
//process itself on submit
if (!empty($_POST['save']) || !empty($_POST['add'])) {
    $settings = PoolPlayingFormat($_POST) + [
        'name' => empty($_POST['name']) ? "no name" : $_POST['name'],
        'timeoutlen' => intval($_POST['timeoutlength']),
        'halftime' => intval($_POST['halftimelength']),
        'winningscore' => intval($_POST['gameto']),
        'timecap' => intval($_POST['timecap']),
        'timeslot' => intval($_POST['timeslot']),
        'scorecap' => intval($_POST['pointcap']),
        'addscore' => intval($_POST['extrapoint']),
        'halftimescore' => intval($_POST['halftimepoint']),
        'timeouts' => intval($_POST['timeouts']),
        'timeoutsper' => $_POST['timeoutsfor'],
        'timeoutsovertime' => intval($_POST['timeoutsOnOvertime']),
        'betweenpointslen' => intval($_POST['timebetweenPoints']),
        'drawsallowed' => empty($_POST['drawsallowed']) ? 0 : 1,
    ];
    $pp = $settings + $pp;

    if (!empty($_POST['mixed_ratio_rule']) && !$settings['mixed_ratio_rule']) {
        $html .= "<p class='warning'>" . _("Rule A requires 5 or 7 players per side.") . "</p>";
    } elseif (!empty($_POST['add'])) {
        $pp['timeoutstimecap'] = $settings['timeoutsovertime'];
        $poolId = AddPoolTemplate($pp);
    } else {
        SetPoolTemplate($poolId, $settings);
    }
}

//common page
pageTopHeadOpen($title);
include_once 'script/disable_enter.js.inc';
$html .= "<script type='text/javascript' src='script/translation-autocomplete.js'></script>";
pageTopHeadClose($title);
leftMenu($LAYOUT_ID);
contentStart();

if ($poolId) {
    $info = PoolTemplateInfo($poolId);
    $pp = PoolPlayingFormat($info) + $pp;
    $pp['name'] = $info['name'];
    $pp['type'] = $info['type'];
    $pp['teams'] = $info['teams'];
    $pp['timeoutlen'] = $info['timeoutlen'];
    $pp['halftime'] = $info['halftime'];
    $pp['winningscore'] = $info['winningscore'];
    $pp['timecap'] = $info['timecap'];
    $pp['timeslot'] = $info['timeslot'];
    $pp['scorecap'] = $info['scorecap'];
    $pp['addscore'] = $info['addscore'];
    $pp['halftimescore'] = $info['halftimescore'];
    $pp['timeouts'] = $info['timeouts'];
    $pp['timeoutsper'] = $info['timeoutsper'];
    $pp['timeoutsovertime'] = $info['timeoutsovertime'];
    $pp['timeoutstimecap'] = $info['timeoutstimecap'];
    $pp['betweenpointslen'] = $info['betweenpointslen'];
    $pp['continuingpool'] = $info['continuingpool'];
    $pp['mvgames'] = $info['mvgames'];
    $pp['forfeitagainst'] = $info['forfeitagainst'];
    $pp['forfeitscore'] = $info['forfeitscore'];
    $pp['drawsallowed'] = $info['drawsallowed'];

    $html .= "<h2>" . _("Edit rule template") . "</h2>\n";
    $html .= "<form method='post' action='?view=admin/addserieformats&amp;template=$poolId'>";
} else {
    $html .= "<h2>" . _("Add rule template") . "</h2>\n";
    $html .= "<form method='post' action='?view=admin/addserieformats'>";
}

$numberInput = static function (string $id, $value): string {
    return "<input class='input' size='12' id='$id' name='$id' value='" . utf8entities($value) . "'/>";
};

$html .= "<div class='settings-form'>\n";
$html .= "<fieldset class='settings-group'><legend>" . _("Playing format") . "</legend>\n";
$html .= SettingsRow(_("Name"), TranslatedField("name", $pp['name'], "150", "50"), "", "name");
$html .= PoolPlayingFormatFields($pp, settingsLayout: true);
$html .= "</fieldset>\n";

$html .= "<fieldset class='settings-group'><legend>" . _("Scoring and caps") . "</legend>\n";
$html .= SettingsRow(_("Game points"), $numberInput("gameto", $pp['winningscore']), "", "gameto");
$html .= SettingsRow(_("Halftime at point"), $numberInput("halftimepoint", $pp['halftimescore']), "", "halftimepoint");
$html .= SettingsRow(_("Time cap"), $numberInput("timecap", $pp['timecap']), _("minutes"), "timecap");
$html .= SettingsRow(_("Point cap"), $numberInput("pointcap", $pp['scorecap']), _("points"), "pointcap");
$html .= SettingsRow(_("Additional points after time cap"), $numberInput("extrapoint", $pp['addscore']), _("points"), "extrapoint");
$html .= SettingsCheckRow("drawsallowed", _("Draws allowed"), !empty($pp['drawsallowed']));
$html .= "</fieldset>\n";

$timeoutsSelect = "<select class='dropdown' id='timeoutsfor' name='timeoutsfor' aria-label='" . utf8entities(_("Timeouts")) . "'>";
foreach (["game" => _("per game"), "half" => _("per half")] as $value => $label) {
    $selected = $pp['timeoutsper'] === $value ? " selected='selected'" : "";
    $timeoutsSelect .= "<option value='$value'$selected>" . utf8entities($label) . "</option>";
}
$timeoutsSelect .= "</select>";

$html .= "<fieldset class='settings-group'><legend>" . _("Timing and timeouts") . "</legend>\n";
$html .= SettingsRow(_("Halftime"), $numberInput("halftimelength", $pp['halftime']), _("minutes"), "halftimelength");
$html .= SettingsRow(_("Time slot"), $numberInput("timeslot", $pp['timeslot']), _("minutes"), "timeslot");
$html .= SettingsRow(_("Time between points"), $numberInput("timebetweenPoints", $pp['betweenpointslen']), _("seconds"), "timebetweenPoints");
$html .= SettingsRow(_("Timeouts"), $numberInput("timeouts", $pp['timeouts']) . " " . $timeoutsSelect, "", "timeouts");
$html .= SettingsRow(_("Timeout duration"), $numberInput("timeoutlength", $pp['timeoutlen']), _("seconds"), "timeoutlength");
$html .= SettingsRow(_("Timeouts in overtime"), $numberInput("timeoutsOnOvertime", $pp['timeoutsovertime']), _("per team"), "timeoutsOnOvertime");
$html .= "</fieldset>\n</div>\n";

if ($poolId) {
    $html .= "<p><input class='button' name='save' type='submit' value='" . _("Save") . "'/>";
} else {
    $html .= "<p><input class='button' name='add' type='submit' value='" . _("Add") . "'/>";
}

$html .= "<input class='button' type='button' name='back'  value='" . _("Back") . "' onclick=\"window.location.href='?view=admin/serieformats'\"/></p>";
$html .= "</form>\n";
$html .= TranslationScript("name");

echo $html;
contentEnd();
pageEnd();
