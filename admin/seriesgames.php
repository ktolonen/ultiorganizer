<?php

include_once __DIR__ . '/auth.php';
include_once 'lib/database.php';
include_once 'lib/series.functions.php';
include_once 'lib/pool.functions.php';
include_once 'lib/reservation.functions.php';
include_once 'lib/location.functions.php';
include_once 'lib/common.functions.php';
include_once 'lib/team.functions.php';
include_once 'lib/game.functions.php';
include_once 'lib/reservation.functions.php';

$LAYOUT_ID = POOLGAMES;
$season = "";
$seriesId = 0;

if (!empty($_GET["season"])) {
    $season = $_GET["season"];
    $seriesId = CurrentSeries($season);
}

if (!empty($_GET["series"])) {
    $seriesId = (int) $_GET["series"];
    if (empty($season)) {
        $season = SeriesSeasonId($seriesId);
    }
}

if ($seriesId <= 0) {
    showPage(_("Games"), "<p>" . _("No divisions defined. Define at least one division first.") . "</p>");
    return;
}

$seriesinfo = SeriesInfo($seriesId);
$rounds = 1;
$nomutual = 0;
$matches = 1;
$homeresp = isset($_POST["homeresp"]);

$title = utf8entities(U_($seriesinfo['name'])) . ": " . _("Games");
$html = "";

if (!empty($_POST['generate'])) {
    if (!empty($_POST['rounds'])) {
        $rounds = $_POST['rounds'];
    }
    if (!empty($_POST['matches'])) {
        $matches = $_POST['matches'];
    }
    $nomutual = isset($_POST["nomutual"]);

    $pools = SeriesPools($seriesId);

    foreach ($pools as $pool) {
        if ($pool['type'] == 2) {
            if ((int) PoolPlayoffRoot($pool['pool_id']) === (int) $pool['pool_id']
                && PlayoffGenerationTemplate(PoolInfo($pool['pool_id']))['needsTemplate']) {
                $html .= "<p class='warning'>" . utf8entities(U_($pool['name'])) . " &ndash; "
                    . _("A playoff template is required for this number of teams.") . "</p>";
                continue;
            }
            GeneratePlayoffGames((int) $pool['pool_id'], (int) $matches);
            continue;
        }
        if (!CanGenerateGames($pool['pool_id'])) {
            continue;
        }
        $info = PoolInfo($pool['pool_id']);
        if ($info['type'] == 1) {

            if ($info['mvgames'] == 2) {
                GenerateGames($pool['pool_id'], $rounds, true, $nomutual, $homeresp);
            } else {
                GenerateGames($pool['pool_id'], $rounds, true, false, $homeresp);
            }
        } elseif ($info['type'] == 4) {
            GenerateGames($pool['pool_id'], $rounds, true, false, $homeresp);
        }
    }
    if ($html === "") {
        header("location:?view=admin/seasonpools&season=$season&series=$seriesId", true, 303);
        exit();
    }
}

//common page
pageTopHeadOpen($title);
pageTopHeadClose($title);
leftMenu($LAYOUT_ID);
contentStart();

$html .= "<form method='post' action='?view=admin/seriesgames&amp;season=$season&amp;series=$seriesId'>";

$html .= "<h2>" . _("Creation of games") . "</h2>\n";
$html .= "<p><b>" . _("Round Robin-type of pool") . "</b></p>\n";
$html .= "<p>" . _("Game rounds") . ": <input class='input' size='2' name='rounds' value='$rounds'/></p>\n";
$html .= "<p><input class='input' type='checkbox' name='nomutual'";
if ($nomutual) {
    $html .= "checked='checked'";
}
$html .= "/> " . _("Do not generate mutual games for teams moved from the same pool if the pool format includes mutual games") . ".</p>";
$html .= "<p><b>" . _("Playoff-type of pool") . "</b></p>\n";
$html .= "<p>" . _("best") . " <input class='input' size='2' name='matches' value='$matches'/> " . _("matches") . "</p>\n";
$html .= "<p>" . _("Home team has rights to edit game scoresheet") . ":<input class='input' type='checkbox' name='homeresp'";
if (isRespTeamHomeTeam()) {
    $html .= "checked='checked'";
}
$html .= "/></p>";
$html .= "<p><input type='submit' name='generate' value='" . _("Generate all games") . "'/></p>";
$html .= "</form>\n";

echo $html;
contentEnd();
pageEnd();
