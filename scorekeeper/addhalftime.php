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
$pool = $lastGoal ? PoolInfo($game_result['pool']) : null;
$duration = (int) ($pool['halftime'] ?? 0) * 60;
$pendingHalftime = $lastGoal && (int) ($game_result['halftime_pending_goal'] ?? 0) === (int) $lastGoal['num'];
$canStartHalftime = $lastGoal && $lastGoal['time'] !== null && $duration > 0 && GameHalftimeSeconds($game_result) === null
    && (int) $lastGoal['homescore'] === (int) $game_result['homescore']
    && (int) $lastGoal['visitorscore'] === (int) $game_result['visitorscore'];

if (isset($_POST['starthalftime']) && $canStartHalftime
    && (int) ($_POST['goalnum'] ?? 0) === (int) $lastGoal['num']
    && (int) ($_POST['goaltime'] ?? -1) === (int) $lastGoal['time']) {
    GameSetHalftime($gameId, (int) $lastGoal['time'] + $duration, (int) $lastGoal['num']);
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

    header("location:?view=addscoresheet&game=" . $gameId);
    exit;
}

if (isset($_POST['clear'])) {
    GameSetHalftime($gameId, null);
    header("location:?view=addscoresheet&game=" . $gameId);
    exit;
}

if (!empty($game_result['halftime']) && !isset($_GET['endnow']) && !$pendingHalftime) {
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
$heading = $canStartHalftime && !isset($_GET['endnow']) ? _("Halftime") : _("Halftime ends");
$html .= "<h1>" . $heading . ": " . utf8entities($game_result['hometeamname']) . " - " . utf8entities($game_result['visitorteamname']) . "</h1>\n";
$html .= "</div><!-- /header -->\n\n";

$html .= "<div data-role='content'>\n";
if ($canStartHalftime && !isset($_GET['endnow'])) {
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
if (GameHalftimeSeconds($game_result) !== null) {
    $html .= "<input type='submit' name='clear' value='" . _("Clear") . "'/>";
}
$html .= "<a class='back-score-button' href='?view=addscoresheet&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Back to scoresheet") . "</a>";
$html .= "</form>";
$html .= "</div><!-- /content -->\n\n";

echo $html;
if ($showClock) {
    echo ScorekeeperClockScript($timerState);
}
