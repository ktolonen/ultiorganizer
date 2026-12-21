<?php
include_once __DIR__ . '/auth.php';

function ScorekeeperPlayedPlayerIdMap($players)
{
    $playerIds = [];
    foreach ($players as $player) {
        $playerIds[(int) $player['player_id']] = true;
    }

    return $playerIds;
}

/**
 * Option markup for the assist and scorer dropdowns, swapped in client side
 * when the scoring team changes.
 */
function ScorekeeperPlayerOptions($players, $withCallahan)
{
    $options = "<option value='0'>-</option>";
    foreach ($players as $player) {
        $options .= "<option value='" . utf8entities($player['player_id']) . "'>#" . $player['num']
            . " " . utf8entities($player['firstname'] . " " . $player['lastname']) . "</option>";
    }
    if ($withCallahan) {
        $options .= "<option value='xx'>XX " . _("Callahan goal") . "</option>";
    }

    return $options;
}

function ScorekeeperRosterPlayerId($playerId, $playedPlayerIds)
{
    $playerId = (int) $playerId;
    if ($playerId > 0 && !empty($playedPlayerIds[$playerId])) {
        return $playerId;
    }

    return 0;
}

$html = "";
$errors = "";
$gameId = scorekeeperRequestGameId();
$_SESSION['game'] = $gameId;

$seasoninfo = SeasonInfo(GameSeason($gameId));
$hideTimeOnScoresheet = !empty($seasoninfo['hide_time_on_scoresheet']);
if (!isset($_SESSION['scorekeeper_no_game_clock'])) {
    $_SESSION['scorekeeper_no_game_clock'] = [];
}

if (!$hideTimeOnScoresheet && isset($_POST['nogameclock'])) {
    $_SESSION['scorekeeper_no_game_clock'][$gameId] = 1;
    header("location:?view=addscoresheet&game=" . $gameId);
    exit;
}

if (!$hideTimeOnScoresheet && isset($_POST['usegameclock'])) {
    unset($_SESSION['scorekeeper_no_game_clock'][$gameId]);
    header("location:?view=addscoresheet&game=" . $gameId);
    exit;
}

$manualNoGameClock = !$hideTimeOnScoresheet && scorekeeperHasManualNoGameClock($gameId);
// A final result is filled in afterwards with typed times; starting the clock
// would reopen the game.
$storedResult = GameResult($gameId);
$isFinal = GameHasStarted($storedResult) && !$storedResult['isongoing'];
$useGameClock = !$hideTimeOnScoresheet && !$manualNoGameClock && !$isFinal;

if ($useGameClock) {
    ScorekeeperHandleClockPost($gameId, 'addscoresheet');
}

$game_result = GameResult($gameId);
$homePlayers = GamePlayers($gameId, $game_result['hometeam']);
$awayPlayers = GamePlayers($gameId, $game_result['visitorteam']);
$scores = GameGoals($gameId);
$lastscore = count($scores) ? $scores[count($scores) - 1] : null;
$timerState = $useGameClock ? GameTimerState($gameId) : ScorekeeperTimerStateDefaults();
$showClock = $useGameClock && ($timerState['ongoing'] || $timerState['mm'] > 0 || $timerState['ss'] > 0);
$capEventTime = $useGameClock
    ? ((int) $timerState['mm'] * 60) + (int) $timerState['rss']
    : (int) ($lastscore['time'] ?? 0);
$capEvents = GameCapEvents($gameId);
$halfCapEvent = $capEvents['half_cap'] ?? null;
$timeCapEvent = $capEvents['time_cap'] ?? null;

$uo_goal = [
    "game" => $gameId,
    "num" => 1,
    "assist" => 0,
    "scorer" => 0,
    "time" => "",
    "homescore" => 0,
    "visitorscore" => 0,
    "ishomegoal" => 0,
    "iscallahan" => 0,
];
$timemm = "";
$timess = "";
$pass = "";
$goal = "";
$team = "";

if (isset($_POST['add']) || isset($_POST['forceadd'])) {
    if ($useGameClock && !$timerState['ongoing']) {
        $errors .= "<p class='warning'>" . _("Start the game clock before adding goals.") . "</p>\n";
    } else {
        $prevtime = 0;
        $timemm = "0";
        $timess = "0";

        if ($lastscore) {
            $prevtime = $lastscore['time'];
            $uo_goal['num'] = $lastscore['num'] + 1;
            $uo_goal['homescore'] = $lastscore['homescore'];
            $uo_goal['visitorscore'] = $lastscore['visitorscore'];
        }

        if (!empty($_POST['team'])) {
            $team = $_POST['team'];
        }
        if (!empty($_POST['pass'])) {
            $uo_goal['assist'] = $_POST['pass'];
            $pass = $_POST['pass'];
        }
        if (!empty($_POST['goal'])) {
            $uo_goal['scorer'] = $_POST['goal'];
            $goal = $_POST['goal'];
        }

        if ($hideTimeOnScoresheet) {
            $uo_goal['time'] = $prevtime + 1;
        } else {
            if (isset($_POST['timemm']) && $_POST['timemm'] !== '') {
                $timemm = intval($_POST['timemm']);
            }
            if (isset($_POST['timess']) && $_POST['timess'] !== '') {
                $timess = intval($_POST['timess']);
            }

            $uo_goal['time'] = TimeToSec($timemm . "." . $timess);

            if ($uo_goal['time'] <= $prevtime) {
                $errors .= "<p class='warning'>" . _("Time cannot be the same as or earlier than the previous point.") . "</p>\n";
            }
        }

        if (strcasecmp($uo_goal['assist'], 'xx') == 0 || strcasecmp($uo_goal['assist'], 'x') == 0) {
            $uo_goal['iscallahan'] = 1;
            $uo_goal['assist'] = -1;
        }

        if (strcasecmp($uo_goal['scorer'], 'xx') == 0 || strcasecmp($uo_goal['scorer'], 'x') == 0) {
            $uo_goal['iscallahan'] = 1;
            $uo_goal['scorer'] = -1;
        }

        $scoringPlayers = null;
        if ($team == 'H') {
            $scoringPlayers = $homePlayers;
        } elseif ($team == 'A') {
            $scoringPlayers = $awayPlayers;
        }

        if ($scoringPlayers !== null) {
            $playedPlayerIds = ScorekeeperPlayedPlayerIdMap($scoringPlayers);
            if ($uo_goal['assist'] !== -1) {
                $uo_goal['assist'] = ScorekeeperRosterPlayerId($uo_goal['assist'], $playedPlayerIds);
            }
            if ($uo_goal['scorer'] !== -1) {
                $uo_goal['scorer'] = ScorekeeperRosterPlayerId($uo_goal['scorer'], $playedPlayerIds);
            }
        }

        if (!empty($team) && $team == 'H') {
            $uo_goal['homescore']++;
            $uo_goal['ishomegoal'] = 1;

            if ($uo_goal['assist'] == 0 && !$uo_goal['iscallahan']) {
                $errors .= "<p class='warning'>" . _("Assisting player not on the roster") . "!</p>\n";
            }

            if ($uo_goal['scorer'] == 0) {
                $errors .= "<p class='warning'>" . _("Scoring player not on the roster.") . "</p>\n";
            }
        } elseif (!empty($team) && $team == 'A') {
            $uo_goal['visitorscore']++;
            $uo_goal['ishomegoal'] = 0;

            if ($uo_goal['assist'] == 0 && !$uo_goal['iscallahan']) {
                $errors .= "<p class='warning'>" . _("Assisting player not on the roster") . "!</p>\n";
            }

            if ($uo_goal['scorer'] == 0) {
                $errors .= "<p class='warning'>" . _("Scoring player not on the roster.") . "</p>\n";
            }
        }

        if (($uo_goal['assist'] != -1 || $uo_goal['scorer'] != -1) && $uo_goal['assist'] == $uo_goal['scorer']) {
            $errors .= "<p class='warning'>" . _("Scorer and assist are the same player!") . "</p>\n";
        }
        if (empty($team)) {
            $errors .= "<p class='warning'>" . _("Select the team that scored.") . "</p>\n";
        }

        if (empty($errors) || isset($_POST['forceadd'])) {
            GameAddScoreEntry($uo_goal);
            $result = GameResult($gameId);
            // Per team, so a point tapped on the Result page for the other
            // team is kept rather than lowered to its goal-row count.
            $home = max($uo_goal['homescore'], intval($result['homescore']));
            $away = max($uo_goal['visitorscore'], intval($result['visitorscore']));
            if (!$isFinal && ($home > intval($result['homescore']) || $away > intval($result['visitorscore']))) {
                GameUpdateResult($gameId, $home, $away, false);
            }
            header("location:?view=addscoresheet&game=" . $gameId);
            exit;
        }
    }
}

if (!$hideTimeOnScoresheet) {
    if (isset($_POST['timemm']) && $_POST['timemm'] !== '') {
        $timemm = intval($_POST['timemm']);
    } elseif ($useGameClock && $timerState['ongoing']) {
        $timemm = $timerState['mm'];
    } elseif ($lastscore) {
        $time = explode(".", SecToMin($lastscore['time']));
        $timemm = $time[0];
    }

    if (isset($_POST['timess']) && $_POST['timess'] !== '') {
        $timess = intval($_POST['timess']);
    } elseif ($useGameClock && $timerState['ongoing']) {
        $timess = $timerState['rss'];
    } elseif ($lastscore) {
        $time = explode(".", SecToMin($lastscore['time']));
        $timess = $time[1];
    }
}

$showGoalForm = !$useGameClock || $timerState['ongoing'];
$canShowTimedActions = !$hideTimeOnScoresheet && (!$useGameClock || $timerState['started']);

$halftimeEnd = null;
if ($showClock && $timerState['ongoing'] && $lastscore && !ScorekeeperScoresheetBehindResult($scores, $game_result)) {
    $pool = PoolInfo($game_result['pool']);
    $duration = (int) ($pool['halftime'] ?? 0) * 60;
    $recordedEnd = GameHalftimeSeconds($game_result);
    if ($recordedEnd !== null) {
        if ($recordedEnd > $timerState['elapsed'] && (int) $lastscore['time'] < $recordedEnd) {
            $halftimeEnd = $recordedEnd;
        }
    } elseif ($duration > 0) {
        $target = (int) ($pool['halftimescore'] ?? 0);
        foreach ($scores as $score) {
            if ($halfCapEvent && (int) $score['time'] >= (int) $halfCapEvent['time']) {
                $capTarget = (int) $halfCapEvent['info'];
                $target = $target > 0 ? min($target, $capTarget) : $capTarget;
            }
            if ($target > 0 && max((int) $score['homescore'], (int) $score['visitorscore']) >= $target) {
                if ($score['num'] === $lastscore['num'] && $score['time'] !== null) {
                    $halftimeEnd = (int) $score['time'] + $duration;
                }
                break;
            }
        }
    }
}

$html .= "<div data-role='header'>\n";
if ($showClock) {
    $html .= ScorekeeperClockHeader($timerState);
}
$html .= "<h1>" . _("Scoresheet") . ": " . utf8entities($game_result['hometeamname']) . " - " . utf8entities($game_result['visitorteamname']) . "</h1>\n";
$html .= "</div><!-- /header -->\n\n";

$html .= "<div data-role='content'>\n";

if ($halftimeEnd !== null) {
    $remaining = max(0, $halftimeEnd - $timerState['elapsed']);
    $html .= "<h2>" . _("Halftime") . " <span id='halftime-countdown'>"
        . sprintf("%02d:%02d", intdiv($remaining, 60), $remaining % 60) . "</span></h2>";
    $html .= "<a href='?view=addhalftime&amp;game=" . $gameId . "&amp;endnow=1' data-role='button' data-ajax='false'>" . _("Halftime ends") . "</a>";
}

// The stored result can differ from the goals below: the Result page keeps
// it without a scoresheet.
$homeScore = (int) $game_result['homescore'];
$awayScore = (int) $game_result['visitorscore'];
$storedScore = $homeScore . " - " . $awayScore;
$hasStarted = GameHasStarted($game_result);
if ($isFinal) {
    $html .= "<p class='sk-result-status'>" . _("Final result") . ": " . $storedScore . "</p>";
} elseif ($hasStarted) {
    $html .= "<p class='sk-result-status sk-result-status--ongoing'>" . _("Game ongoing") . ": " . $storedScore . "</p>";
}
if (!$isFinal && ($hasStarted || $timerState['started'] || $lastscore !== null)) {
    if (ScorekeeperScoresheetBehindResult($scores, $game_result)) {
        $saveLabel = _("Save final result");
        $confirmation = utf8entities(json_encode($saveLabel . " " . $storedScore . "?"));
        $html .= "<form action='?view=addresult&amp;game=" . $gameId . "' method='post' data-ajax='false'>";
        $html .= "<input type='hidden' name='home' value='$homeScore'/><input type='hidden' name='away' value='$awayScore'/>";
        $html .= "<input type='hidden' name='shownhome' value='" . ($game_result['homescore'] === null ? "" : $homeScore) . "'/>";
        $html .= "<input type='hidden' name='shownaway' value='" . ($game_result['visitorscore'] === null ? "" : $awayScore) . "'/>";
        $html .= "<input type='submit' name='save' value='" . utf8entities($saveLabel)
            . "' onclick='return confirm(" . $confirmation . ");'/></form>";
    } else {
        $html .= "<a href='?view=endgame&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("End game") . "</a>";
    }
}
if ($lastscore) {
    $html .= "#" . count($scores) . " " . _("Score") . ": " . $lastscore['homescore'] . " - " . $lastscore['visitorscore'] . " ";
    if (!$hideTimeOnScoresheet) {
        $html .= "[" . SecToMin($lastscore['time']) . "] ";
    }
    $goalText = GoalDisplayText($lastscore, $gameId, true);
    if ($goalText !== '') {
        $html .= utf8entities($goalText);
    }
    $html .= " <a href='?view=deletescore&amp;game=" . $gameId . "' data-ajax='false'>" . _("Delete goal") . "</a>";
} elseif (!$hasStarted) {
    $html .= _("Score") . ": 0 - 0";
}

$html .= ScorekeeperMixedRatioHint($game_result);
$html .= "<form action='?view=addscoresheet&amp;game=" . $gameId . "' method='post' data-ajax='false'>\n";

if ($useGameClock) {
    $noGameClock = "<input type='submit' name='nogameclock' data-ajax='false' value='" . _("No game clock") . "'/>";
    $scoreless = $lastscore === null && intval($game_result['homescore']) === 0 && intval($game_result['visitorscore']) === 0;
    $html .= ScorekeeperClockControls($timerState, $noGameClock, $scoreless);
} elseif ($manualNoGameClock && !$isFinal) {
    $html .= "<h3>" . _("Game clock") . "</h3>";
    $html .= "<p><strong>" . _("Status") . ":</strong> " . _("Manual time entry") . "</p>";
    $html .= "<input type='submit' name='usegameclock' data-ajax='false' value='" . _("Use game clock") . "'/>";
}

if (!$showGoalForm && $useGameClock) {
    $message = $timerState['elapsed'] > 0 ? _("Restart the game clock to continue timed scoring.") : _("Start the game clock before adding goals.");
    $html .= "<p class='warning'>" . $message . "</p>";
}

// An empty roster leaves the assist and scorer dropdowns empty, which is a
// common surprise for scorekeepers who did not check the players in.
$rosters = [
    [$game_result['hometeam'], $game_result['hometeamname'], $homePlayers],
    [$game_result['visitorteam'], $game_result['visitorteamname'], $awayPlayers],
];
foreach ($rosters as $roster) {
    if (count($roster[2]) > 0) {
        continue;
    }
    $html .= "<p class='warning'>" . sprintf(_("No players given for team %s."), utf8entities($roster[1]))
        . " <a href='?view=addplayerlists&amp;game=" . $gameId . "&amp;team=" . $roster[0] . "' data-ajax='false'>" . _("Enter the players for this game.") . "</a></p>\n";
}

if ($errors && !$showGoalForm) {
    $html .= $errors;
}

if ($showGoalForm) {
    $vgoal = "";
    $hgoal = "";
    if ($team == 'H') {
        $hgoal = "checked='checked'";
    } elseif ($team == 'A') {
        $vgoal = "checked='checked'";
    }

    $html .= "<h3>" . _("New goal") . "</h3>";
    $html .= "<div id='radiot' name='radiot'>";
    $html .= "<fieldset data-role='controlgroup' id='teamselection'>";
    $html .= "<div class='control-option'>";
    $html .= "<input type='radio' name='team' id='hteam' value='H' $hgoal />";
    $html .= "<label for='hteam'>" . utf8entities($game_result['hometeamname']) . "</label>";
    $html .= "</div>";
    $html .= "<div class='control-option'>";
    $html .= "<input type='radio' name='team' id='ateam' value='A' $vgoal  />";
    $html .= "<label for='ateam'>" . utf8entities($game_result['visitorteamname']) . "</label>";
    $html .= "</div>";
    $html .= "</fieldset>";
    $html .= "</div>";

    $played_players = [];
    if ($team == 'H') {
        $played_players = $homePlayers;
    } elseif ($team == 'A') {
        $played_players = $awayPlayers;
    }

    // Hidden until the scoring team is picked, because the player lists are
    // empty until then and an empty dropdown confuses new scorekeepers. The
    // hint and the toggling are applied client side, so the page still works
    // without JavaScript.
    $html .= "<p id='teamfirsthint' class='goal-players-hint'>" . _("Select the team that scored.") . "</p>";
    $html .= "<div id='goalplayers'>";

    // A Callahan is picked in the assist dropdown but stored as assist -1, so
    // the marker has to be mapped back onto its option or the re-render below
    // silently drops it.
    $assistValue = ($uo_goal['iscallahan'] && (int) $uo_goal['assist'] === -1)
        ? "xx"
        : (string) $uo_goal['assist'];
    $scorerValue = (string) $uo_goal['scorer'];

    $html .= "<label for='pass' class='select'>" . _("Assist") . "</label>";
    $html .= "<select id='pass' name='pass' >";
    $html .= "<option value='0'" . ($assistValue === "0" ? " selected='selected'" : "") . ">-</option>";
    foreach ($played_players as $player) {
        $selected = ((string) $player['player_id'] === $assistValue) ? " selected='selected'" : "";
        $html .= "<option value='" . utf8entities($player['player_id']) . "'$selected>#" . $player['num'] . " " . utf8entities($player['firstname'] . " " . $player['lastname']) . "</option>";
    }
    $html .= "<option value='xx'" . ($assistValue === "xx" ? " selected='selected'" : "") . ">XX " . _("Callahan goal") . "</option>";
    $html .= "</select>";

    $html .= "<label for='goal' class='select'>" . _("Scorer") . "</label>";
    $html .= "<select id='goal' name='goal' >";
    $html .= "<option value='0'" . ($scorerValue === "0" ? " selected='selected'" : "") . ">-</option>";
    foreach ($played_players as $player) {
        $selected = ((string) $player['player_id'] === $scorerValue) ? " selected='selected'" : "";
        $html .= "<option value='" . utf8entities($player['player_id']) . "'$selected>#" . $player['num'] . " " . utf8entities($player['firstname'] . " " . $player['lastname']) . "</option>";
    }
    $html .= "</select>";
    $html .= "</div>";

    if (!$hideTimeOnScoresheet) {
        $html .= "<label for='timemm' class='select'>" . _("Goal time") . " " . _("min") . ":" . _("sec") . "</label>";
        $html .= "<div class='ui-grid-b'>";
        $html .= "<div class='ui-block-a'>\n";
        $html .= "<select id='timemm' name='timemm' >";
        for ($i = 0; $i <= 180; $i++) {
            if ((string) $i === (string) $timemm) {
                $html .= "<option value='" . $i . "' selected='selected'>" . $i . "</option>";
            } else {
                $html .= "<option value='" . $i . "'>" . $i . "</option>";
            }
        }
        $html .= "</select>";
        $html .= "</div>";
        $html .= "<div class='ui-block-b'>\n";
        $html .= "<select id='timess' name='timess' >";
        for ($i = 0; $i <= 55; $i = $i + 5) {
            if ((string) $i === (string) $timess) {
                $html .= "<option value='" . $i . "' selected='selected'>" . $i . "</option>";
            } else {
                $html .= "<option value='" . $i . "'>" . $i . "</option>";
            }
        }
        $html .= "</select>";
        $html .= "</div>";
        $html .= "</div>";
    }

    if (empty($errors)) {
        $html .= "<input type='submit' name='add' data-ajax='false' value='" . _("Save goal") . "'/>";
    } else {
        $html .= $errors;
        $html .= _("Correct the errors or save the goal with errors.");
        $html .= "<input class='button' type='submit' name='forceadd' value='" . _("Save goal with errors") . "'/>";
        $html .= "<input class='button' type='submit' name='cancel' value='" . _("Cancel") . "'/>";
    }
}

$html .= "<h3>" . _("Additional game data") . "</h3>";
$html .= "<div class='action-row action-row--even'>\n";
if ($canShowTimedActions) {
    $html .= "<a href='?view=addtimeouts&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Timeouts") . "</a>";
    if (intval($seasoninfo['spiritmode']) > 0) {
        $html .= "<a href='?view=addspirittimeouts&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Spirit stoppages") . "</a>";
    }
    $html .= "<a href='?view=addhalftime&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Halftime") . "</a>";
    $html .= "<a class='score-cap-button' href='?view=addscorecap&amp;game=" . $gameId . "&amp;cap=half_cap&amp;time=" . $capEventTime . "' data-role='button' data-ajax='false'>" . _("Halftime cap") . "</a>";
    $html .= "<a class='score-cap-button' href='?view=addscorecap&amp;game=" . $gameId . "&amp;cap=time_cap&amp;time=" . $capEventTime . "' data-role='button' data-ajax='false'>" . _("Time cap") . "</a>";
}
$html .= "<a href='?view=addfirstoffence&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("First offence") . "</a>";
$html .= "<a href='?view=addofficial&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Scorekeeper(s)") . "</a>";
$html .= "<a href='?view=addcomment&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Game note") . "</a>";
$html .= "<a href='?view=addplayerlists&amp;game=" . $gameId . "&amp;team=" . $game_result['hometeam'] . "' data-role='button' data-ajax='false'>" . _("Roster") . "</a>";
$html .= "</div>\n";
if ($halfCapEvent || $timeCapEvent) {
    $html .= "<ul>\n";
    foreach ([$halfCapEvent, $timeCapEvent] as $capEvent) {
        if (!$capEvent) {
            continue;
        }
        $html .= "<li>" . GameCapEventText($capEvent, !$hideTimeOnScoresheet) . "</li>\n";
    }
    $html .= "</ul>\n";
}

$html .= "<a class='back-resp-button' href='?view=respgames' data-role='button' data-ajax='false'>" . _("Back to game responsibilities") . "</a>";
$html .= "</form>";
$html .= "</div><!-- /content -->\n\n";

echo $html;
if ($showClock) {
    echo ScorekeeperClockScript($timerState, $halftimeEnd);
}
if ($useGameClock) {
    echo ScorekeeperClockControlScript();
}
?>
<script type="text/javascript">
  var homeAssistList = <?php echo json_encode(ScorekeeperPlayerOptions($homePlayers, true)); ?>;

  var awayAssistList = <?php echo json_encode(ScorekeeperPlayerOptions($awayPlayers, true)); ?>;

  var homeScorerList = <?php echo json_encode(ScorekeeperPlayerOptions($homePlayers, false)); ?>;

  var awayScorerList = <?php echo json_encode(ScorekeeperPlayerOptions($awayPlayers, false)); ?>;

  function showPlayerSelects(visible) {
    var players = document.getElementById('goalplayers');
    var hint = document.getElementById('teamfirsthint');
    if (players) {
      players.style.display = visible ? '' : 'none';
    }
    if (hint) {
      hint.style.display = visible ? 'none' : '';
    }
  }

  function swapTeamLists(teamValue) {
    var passSelect = document.getElementById('pass');
    var goalSelect = document.getElementById('goal');
    if (!passSelect || !goalSelect) {
      return;
    }
    if (teamValue === "H") {
      passSelect.innerHTML = homeAssistList;
      goalSelect.innerHTML = homeScorerList;
    } else {
      passSelect.innerHTML = awayAssistList;
      goalSelect.innerHTML = awayScorerList;
    }
    showPlayerSelects(true);
  }

  function setGoalTimeFromClock() {
    var minuteSelect = document.getElementById('timemm');
    var secondSelect = document.getElementById('timess');
    if (!minuteSelect || !secondSelect || !window.scorekeeperClock || !window.scorekeeperClock.isActive()) {
      return;
    }

    var rounded = window.scorekeeperClock.roundedTime();
    minuteSelect.value = String(rounded.mm);
    secondSelect.value = String(rounded.ss);
  }

  var teamRadios = document.querySelectorAll('input[name="team"]');
  teamRadios.forEach(function(radio) {
    radio.addEventListener('change', function() {
      swapTeamLists(this.value);
      setGoalTimeFromClock();
    });
  });

  var checkedTeam = document.querySelector('input[name="team"]:checked');
  if (checkedTeam) {
    // Only reveal them. A team is already selected here on the error
    // re-render, and PHP has rendered that team's players with the submitted
    // assist and scorer marked; rebuilding the lists would drop that choice.
    showPlayerSelects(true);
  } else {
    showPlayerSelects(false);
  }

  // The cap pages stamp the time carried in the link, so refresh it from the
  // live clock at click time instead of the value rendered with the page.
  var capButtons = document.querySelectorAll('.score-cap-button');
  capButtons.forEach(function(button) {
    button.addEventListener('click', function() {
      if (!window.scorekeeperClock || !window.scorekeeperClock.isActive()) {
        return;
      }

      var rounded = window.scorekeeperClock.roundedTime();
      this.href = this.href.replace(/([?&])time=\d+/, '$1time=' + ((rounded.mm * 60) + rounded.ss));
    });
  });
</script>
