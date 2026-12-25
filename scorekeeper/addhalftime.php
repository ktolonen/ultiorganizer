<?php

include_once __DIR__ . '/auth.php';
$html = "";

$gameId = scorekeeperRequestGameId();
$_SESSION['game'] = $gameId;

$game_result = GameResult($gameId);
$seasoninfo = SeasonInfo(GameSeason($gameId));
$hideTimeOnScoresheet = !empty($seasoninfo['hide_time_on_scoresheet']);
$useGameClock = !$hideTimeOnScoresheet && !scorekeeperHasManualNoGameClock($gameId);
$timerState = $useGameClock ? GameTimerState($gameId) : ScorekeeperTimerStateDefaults();
$showClock = $useGameClock && ($timerState['ongoing'] || $timerState['mm'] > 0 || $timerState['ss'] > 0);
$timemm = "";
$timess = "";

$lastGoal = $timerState['ongoing'] ? GameLastGoal($gameId) : null;
$halftime = $lastGoal
    ? ScorekeeperHalftimeState($game_result, $lastGoal, GameCapEvent($gameId, 'half_cap'))
    : null;
$canStartHalftime = $halftime !== null && $halftime['end'] === null;

if (isset($_POST['starthalftime']) && $canStartHalftime
    && (int) ($_POST['goalnum'] ?? 0) === (int) $lastGoal['num']
    && (int) ($_POST['goaltime'] ?? -1) === (int) $lastGoal['time']) {
    $_SESSION['scorekeeper_halftime_goal'][$gameId] = $halftime['goal'];
    header("location:?view=addscoresheet&game=" . $gameId);
    exit;
}

if (isset($_POST['save'])) {
    $timemm = "0";
    $timess = "0";

    if (!empty($_POST['timemm'])) {
        $timemm = intval($_POST['timemm']);
    }
    if (!empty($_POST['timess'])) {
        $timess = intval($_POST['timess']);
    }
    $htime = TimeToSec($timemm . "." . $timess);
    GameSetHalftime($gameId, $htime);
    unset($_SESSION['scorekeeper_halftime_goal'][$gameId]);

    header("location:?view=addscoresheet&game=" . $gameId);
    exit;
}

if (isset($_POST['clear']) || isset($_POST['cancelhalftime'])) {
    if (isset($_POST['clear']) && GameHalftimeSeconds($game_result) !== null) {
        $shownHalftime = isset($_POST['shownhalftime']) ? (int) $_POST['shownhalftime'] : null;
        if ($shownHalftime !== GameHalftimeSeconds($game_result)) {
            header("location:?view=addscoresheet&game=" . $gameId);
            exit;
        }
        GameSetHalftime($gameId, null, $shownHalftime);
    }
    unset($_SESSION['scorekeeper_halftime_goal'][$gameId]);
    header("location:?view=addscoresheet&game=" . $gameId);
    exit;
}

if (!empty($game_result['halftime'])) {
    $time = explode(".", SecToMin($game_result['halftime']));
    $timemm = $time[0];
    $timess = $time[1];
} elseif ($useGameClock && $timerState['started']) {
    $timemm = $timerState['mm'];
    $timess = $timerState['rss'];
}

$html .= "<div data-role='header'>\n";
if ($showClock) {
    $html .= ScorekeeperClockHeader($timerState);
}
$heading = $canStartHalftime ? _("Halftime") : _("Halftime ends");
$html .= "<h1>" . $heading . ": " . utf8entities($game_result['hometeamname']) . " - " . utf8entities($game_result['visitorteamname']) . "</h1>\n";
$html .= "</div><!-- /header -->\n\n";

$html .= "<div data-role='content'>\n";
if ($canStartHalftime) {
    $html .= "<form action='?view=addhalftime&amp;game=" . $gameId . "' method='post' data-ajax='false'>\n";
    $html .= "<p>" . _("Goal time") . " " . str_replace(".", ":", SecToMin($lastGoal['time'])) . " ("
        . (int) $lastGoal['homescore'] . " - " . (int) $lastGoal['visitorscore'] . ")</p>";
    $html .= "<input type='hidden' name='goalnum' value='" . (int) $lastGoal['num'] . "'/>";
    $html .= "<input type='hidden' name='goaltime' value='" . (int) $lastGoal['time'] . "'/>";
    $html .= "<input type='submit' name='starthalftime' value='" . _("Start halftime from the last goal") . "'/>";
    $html .= "</form>\n";
}
$html .= "<form action='?view=addhalftime&amp;game=" . $gameId . "' method='post' data-ajax='false'>\n";
$html .= "<label for='timemm' class='select'>" . _("Halftime ends at") . " " . _("min") . ":" . _("sec") . "</label>";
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

$html .= "<input type='submit' name='save' data-ajax='false' value='" . _("Save") . "'/>";
if (GameHalftimeSeconds($game_result) !== null || !empty($halftime['manual'])) {
    $action = !empty($halftime['manual']) ? 'cancelhalftime' : 'clear';
    if ($action === 'clear') {
        $html .= "<input type='hidden' name='shownhalftime' value='" . GameHalftimeSeconds($game_result) . "'/>";
    }
    $html .= "<input type='submit' name='$action' value='" . _("Clear") . "'/>";
}
$html .= "<a class='back-score-button' href='?view=addscoresheet&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Back to scoresheet") . "</a>";
$html .= "</form>";
$html .= "</div><!-- /content -->\n\n";

echo $html;
if ($showClock) {
    echo ScorekeeperClockScript($timerState);
}
