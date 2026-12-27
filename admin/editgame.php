<?php

include_once __DIR__ . '/auth.php';
include_once 'lib/season.functions.php';
include_once 'lib/game.functions.php';
include_once 'lib/reservation.functions.php';
include_once 'lib/series.functions.php';
include_once 'lib/common.functions.php';

$LAYOUT_ID = EDITGAME;
$backurl = SafeRedirectUrl($_SERVER['HTTP_REFERER'] ?? "", "");
$gameId = (int) ($_GET["game"] ?? 0);
$info = GameResult($gameId);
if (!$info) {
    showPage(_("Edit game"), "<p class='warning'>" . _("Game not found") . ".</p>");
    return;
}
$season = "";

if (!empty($_GET["season"])) {
    $season = $_GET["season"];
} elseif (!empty($info['pool'])) {
    $gamePoolInfo = PoolInfo($info['pool']);
    if (!empty($gamePoolInfo['season'])) {
        $season = $gamePoolInfo['season'];
    }
}

$title = _("Game") . " $gameId";


//game parameters
$gp = [
    "hometeam" => "",
    "visitorteam" => "",
    "scheduling_name_home" => "",
    "scheduling_name_visitor" => "",
    "reservation" => "",
    "time" => "",
    "pool" => $info['pool'],
    "valid" => 1,
    "respteam" => 0,
    "name" => "",
    "islive" => 0,
    "liveurl" => "",
];

//process itself on submit
$timeError = "";
$startTime = DefHourFormat($info['time']);
$reservationId = (int) $info['reservation'];
if (!empty($_POST['save'])) {
    $backurl = SafeRedirectUrl($_POST['backurl'] ?? '', "");
    $startTime = trim($_POST['time'] ?? "");
    $reservationId = (int) $_POST['place'];
    $gp['reservation'] = $reservationId;
    if ($startTime !== "") {
        if ($reservationId === 0 || ($reservationId === (int) $info['reservation'] && !isEmptyDate($info['time']))) {
            $date = $info['time'];
        } else {
            $date = ReservationInfo($reservationId)['starttime'] ?? null;
        }
        if (!preg_match('/^([01]?[0-9]|2[0-3]):([0-5][0-9])$/D', $startTime, $timeParts)) {
            $timeError = _("The start time is not in a valid format.");
        } elseif (isEmptyDate($date)) {
            $timeError = _("Select a field reservation to set a starting time.");
        } else {
            $gp['time'] = sprintf('%s %02d:%02d:00', ShortEnDate($date), (int) $timeParts[1], (int) $timeParts[2]);
        }
    }
}

if (!empty($_POST['save']) && $timeError === "") {
    if (empty($_POST['pseudo'])) {
        $gp['hometeam'] = $_POST['home'];
        $gp['visitorteam'] = $_POST['away'];
    } else {
        $gp['scheduling_name_home'] = $_POST['home'];
        $gp['scheduling_name_visitor'] = $_POST['away'];
    }
    $gp['pool'] = $_POST['pool'];

    if (!empty($_POST['valid'])) {
        $gp['valid'] = 1;
    } else {
        $gp['valid'] = 0;
    }

    if (!empty($_POST['respteam'])) {
        $gp['respteam'] = $_POST['respteam'];
    }

    if (!empty($_POST['name'])) {
        $gp['name'] = $_POST['name'];
    }

    if (!empty($_POST['islive'])) {
        $gp['islive'] = filter_input(INPUT_POST, 'islive', FILTER_VALIDATE_INT);
    }

    if (!empty($_POST['liveurl'])) {
        $gp['liveurl'] = filter_input(INPUT_POST, 'liveurl', FILTER_VALIDATE_URL);
    }

    SetGame($gameId, $gp);

    $info = GameResult($gameId);
    if (intval($info['hasstarted']) == 2 && !empty($_POST['forfeit_shown'])) {
        GameSetForfeit($gameId, intval($_POST['forfeit']));
    }

    $userid = $_POST['userid'];
    if (empty($userid)) {
        $userid = UserIdForMail($_POST['email']);
    }
    if (IsRegistered($userid)) {
        // Scope the role to the event that actually owns the game rather than
        // the season carried in the query string, which is only the page's
        // browsing context and need not match.
        $gameSeason = GameSeason($gameId);
        AddSeasonUserRole($userid, 'gameadmin:' . $gameId, empty($gameSeason) ? $season : $gameSeason);
    }
    if (!empty($backurl)) {
        session_write_close();
        header("location:$backurl");
    }
}

//common page
pageTopHeadOpen($title);
include_once 'script/disable_enter.js.inc';
echo "<script type='text/javascript' src='script/translation-autocomplete.js'></script>";


pageTopHeadClose($title);
leftMenu($LAYOUT_ID);
contentStart();


//echo "<form method='post' action='" . $_SERVER[ 'PHP_SELF' ]. "'>";

echo "<h2>" . _("Edit game") . "</h2>\n";
if ($timeError !== "") {
    echo "<p class='warning'>" . utf8entities($timeError) . "</p>";
}
echo "<form method='post' action='?view=admin/editgame&amp;season=$season&amp;game=$gameId'>";
$info = GameResult($gameId);
$pool_info = PoolInfo($info['pool']);
$seriesId = $pool_info['series'];
$poolId = $info['pool'];
$form = [
    'home' => $info['hometeam'],
    'away' => $info['visitorteam'],
    'pool' => $info['pool'],
    'respteam' => $info['respteam'],
    'userid' => '',
    'email' => '',
    'name' => $info['gamename'],
    'valid' => $info['valid'],
    'forfeit' => $info['forfeit'],
    'islive' => isGameLive($gameId),
    'liveurl' => GameLiveURL($gameId),
];
$schedulingHome = $info['scheduling_name_home'];
$schedulingAway = $info['scheduling_name_visitor'];
if ($timeError !== "") {
    $form = array_replace($form, array_intersect_key(array_filter($_POST, 'is_string'), $form));
    $form['valid'] = !empty($_POST['valid']);
    if (!empty($_POST['pseudo'])) {
        $schedulingHome = $form['home'];
        $schedulingAway = $form['away'];
    }
}

if (GameHasStarted($info)) {
    echo "<p>" . _("Game played") . ". " . _("Final scores") . ": " . $info['homescore'] . " - " . $info['visitorscore'] . "</p>";
}
echo "<table>";
echo "<tr><td><a href='?view=user/addresult&amp;game=" . $gameId . "'>" . _("Change game result") . "</a></td></tr>";
echo "<tr><td><a href='?view=user/addplayerlists&amp;game=" . $gameId . "'>" . _("Change game roster") . "</a></td></tr>";
echo "<tr><td><a href='?view=user/addscoresheet&amp;game=" . $gameId . "'>" . _("Change game scoresheet") . " </a></td></tr>";
if (ShowDefenseStats()) {
    echo "<tr><td><a href='?view=user/adddefensesheet&amp;game=" . $gameId . "'>" . _("Change game defence sheet") . " </a></td></tr>";
}

echo "<tr><td><a href='?view=user/pdfscoresheet&amp;game=" . $gameId . "' target='_blank' rel='noopener'>" . _("Print scoresheet") . " </a></td></tr>";
echo "<tr><td><a href='?view=user/addmedialink&amp;game=$gameId'>" . _("Add media") . "</a></td></tr>";
echo "</table>\n";

echo "<table cellpadding='2px'>";


echo "<tr><td class='infocell'>" . _("Home team") . ":</td><td>";
//TeamSelectionList('home', $info['hometeam'], $seriesId);
TeamSelectionListNew('home', $form['home'], $schedulingHome, $poolId);
echo "</td></tr>\n";

echo "<tr><td class='infocell'>" . _("Guest team") . ":</td><td>";
//TeamSelectionList('away', $info['visitorteam'], $seriesId);
TeamSelectionListNew('away', $form['away'], $schedulingAway, $poolId);
echo "</td></tr>\n";


echo "<tr><td class='infocell'>" . _("Location") . ":</td><td><select class='dropdown' name='place'>\n";


echo "<option class='dropdown' value='0'></option>";

// places
$places = SeasonReservations($season);

foreach ($places as $row) {
    $placeLabel = ReservationPlaceText(U_($row['name']), U_($row['fieldname']));
    if ((int) $row['id'] === $reservationId) {
        echo "<option class='dropdown' selected='selected' value='" . utf8entities($row['id']) . "'>";
        echo utf8entities($row['reservationgroup']) . " " . utf8entities($placeLabel) . " (" . JustDate($row['starttime']) . ")";
        echo "</option>";
    } else {
        echo "<option class='dropdown' value='" . utf8entities($row['id']) . "'>";
        echo utf8entities($row['reservationgroup']) . " " . utf8entities($placeLabel) . " (" . JustDate($row['starttime']) . ")";
        echo "</option>";
    }
}
echo "</select></td></tr>\n";

echo "<tr><td class='infocell'>" . _("Starting time") . " (hh:mm):</td>
<td><input class='input' id='time' name='time' value='" . utf8entities($startTime) . "'/></td></tr>\n";


echo "<tr><td class='infocell'>" . _("Division") . ":</td><td><select class='dropdown' name='pool'>\n";

$pools = SeasonPools($season);
foreach ($pools as $row) {
    if ($row['pool_id'] == $form['pool']) {
        echo "<option class='dropdown' selected='selected' value='" . utf8entities($row['pool_id']) . "'>" . utf8entities(U_($row['seriesname'])) . ", " . utf8entities(U_($row['poolname'])) . "</option>";
    } else {
        echo "<option class='dropdown' value='" . utf8entities($row['pool_id']) . "'>" . utf8entities(U_($row['seriesname'])) . ", " . utf8entities(U_($row['poolname'])) . "</option>";
    }
}
echo "</select></td></tr>\n";

echo "<tr><td class='infocell'>" . _("Responsible team") . ":</td><td>";
//TeamSelectionList('respteam', $info['respteam'], $seriesId);
TeamSelectionListNew('respteam', $form['respteam'], $form['respteam'], $poolId);
echo "</td></tr>";
echo "<tr><td class='infocell' style='vertical-align:text-top;'>" . _("Responsible person") . ":</td><td>";
$users = GameAdmins($gameId);
foreach ($users as $user) {
    echo utf8entities($user['name']) . "<br/>";
}
echo _("User ID") . " <input class='input' size='20' name='userid' value='" . utf8entities($form['userid']) . "'/> " . _("or") . " ";
echo _("Email") . " <input class='input' size='20' name='email' value='" . utf8entities($form['email']) . "'/>\n";
echo "</td></tr>";

echo "<tr><td class='infocell'>" . _("Name") . ":</td>";
echo "<td>" . TranslatedField("name", $form['name']);
echo TranslationScript("name");
echo "</td></tr>\n";

$validChecked = !empty($form['valid']) ? " checked='checked'" : "";
echo "<tr><td class='infocell'>" . _("Valid") . ":</td>
	<td><input class='input' type='checkbox' id='valid' name='valid' value='1'" . $validChecked . "/></td></tr>";
if (intval($info['hasstarted']) == 2) {
    $forfeit = (int) $form['forfeit'];
    $forfeitOptions = [
        0 => _("None"),
        1 => _("Home team forfeited"),
        2 => _("Away team forfeited"),
        3 => _("Both teams forfeited"),
    ];
    $forfeitSelect = "<select class='input' name='forfeit'>";
    foreach ($forfeitOptions as $value => $label) {
        $selected = $value === $forfeit ? " selected='selected'" : "";
        $forfeitSelect .= "<option value='" . $value . "'" . $selected . ">" . $label . "</option>";
    }
    $forfeitSelect .= "</select>";
    echo "<tr><td class='infocell'>" . _("Forfeit") . ":</td>
		<td>" . $forfeitSelect . "
		<input type='hidden' name='forfeit_shown' value='1'/></td></tr>";
}

// live stream
echo "<tr><td class='infocell'>" . _("Live Stream Number") . ":</td>
  <td><input class='input' size='2' name='islive' value='" . utf8entities($form['islive']) . "' />" . _(" (enter '0' if not live)") . "</td>";
echo "<tr><td class='infocell'>" . _("Live Stream URL") . ":</td>
  <td><input class='input' size='50' name='liveurl' value='" . utf8entities($form['liveurl']) . "' /></td>";

echo "</table>";

echo "<div><input type='hidden' name='backurl' value='" . utf8entities($backurl) . "'/></div>";
echo "<p><input class='button' name='save' type='submit' value='" . _("Save") . "'/>";
if (!empty($backurl)) {
    echo "<input class='button' type='button' name='return'  value='" . _("Return") . "' data-href='" . utf8entities($backurl) . "' onclick='navigateBack(this)'/>";
}
echo "</p></form>\n";

contentEnd();
pageEnd();

function TeamSelectionListNew($name, $selected, $schedule_selected, $poolId)
{
    echo "<select class='dropdown' name='$name'>";
    echo "<option class='dropdown' value='0'></option>";

    $pseudoteams = false;
    $teams = PoolTeams($poolId);
    if (count($teams) == 0) {
        $teams = PoolSchedulingTeams($poolId);
        $pseudoteams = true;
    }

    $teamlist = "";
    foreach ($teams as $row) {
        if ($pseudoteams) {
            if ($row['scheduling_id'] == $schedule_selected) {
                $teamlist .= "<option class='dropdown' selected='selected' value='" . utf8entities($row['scheduling_id']) . "'>" . utf8entities($row['name']) . "</option>\n";
            } else {
                $teamlist .= "<option class='dropdown' value='" . utf8entities($row['scheduling_id']) . "'>" . utf8entities($row['name']) . "</option>\n";
            }
        } else {
            if ($row['team_id'] == $selected) {
                $teamlist .= "<option class='dropdown' selected='selected' value='" . utf8entities($row['team_id']) . "'>" . utf8entities($row['name']) . "</option>\n";
            } else {
                $teamlist .= "<option class='dropdown' value='" . utf8entities($row['team_id']) . "'>" . utf8entities($row['name']) . "</option>\n";
            }
        }
    }
    echo $teamlist;
    echo "</select>";

    if ($pseudoteams) {
        echo "<div><input type='hidden' name='pseudo' value='1' /></div>";
    }
}

function TeamSelectionList($name, $selected, $seriesId)
{

    echo "<select class='dropdown' name='$name'>";
    echo "<option class='dropdown' value='0'></option>";

    // teams from series
    $teams = SeriesTeams($seriesId);
    foreach ($teams as $team) {
        if ($team['team_id'] == $selected) {
            echo "<option class='dropdown' selected='selected' value='" . utf8entities($team['team_id']) . "'>" . utf8entities($team['name']) . "</option>";
        } else {
            echo "<option class='dropdown' value='" . utf8entities($team['team_id']) . "'>" . utf8entities($team['name']) . "</option>";
        }
    }
    echo "</select>";
}
