<?php

include_once __DIR__ . '/auth.php';
$html = "";

$gameId = scorekeeperRequestGameId();
$_SESSION['game'] = $gameId;

$game_result = GameResult($gameId);
$scores = GameGoals($gameId);

if (isset($_POST['delete'])) {
    if (count($scores) > 0) {
        $lastscore = $scores[count($scores) - 1];
        $halftimeEnd = GameHalftimeSeconds($game_result);
        $plannedHalftime = false;
        if ($halftimeEnd !== null && !empty($game_result['isongoing'])) {
            $timerState = GameTimerState($gameId);
            $pool = PoolInfo($game_result['pool']);
            $duration = (int) ($pool['halftime'] ?? 0) * 60;
            $plannedHalftime = $timerState['ongoing'] && $duration > 0
                && $halftimeEnd > $timerState['elapsed']
                && $halftimeEnd === (int) $lastscore['time'] + $duration;
        }
        GameRemoveScore($gameId, $lastscore['num']);
        GameSyncResultFromGoals($gameId, $lastscore['homescore'], $lastscore['visitorscore']);
        if ($plannedHalftime) {
            GameSetHalftime($gameId, null);
        }
        header("location:?view=addscoresheet&game=" . $gameId);
    }
}

$html .= "<div data-role='header'>\n";
$html .= "<h1>" . _("Delete last goal") . ": " . utf8entities($game_result['hometeamname']) . " - " . utf8entities($game_result['visitorteamname']) . "</h1>\n";
$html .= "</div><!-- /header -->\n\n";


$html .= "<div data-role='content'>\n";

$html .= "<form action='?view=deletescore&amp;game=" . $gameId . "' method='post' data-ajax='false'>\n";

//last score
if (count($scores) > 0) {
    $lastscore = $scores[count($scores) - 1];
    $html .= _("Delete goal") . " " . count($scores) . ": ";
    $html .= $lastscore['homescore'] . " - " . $lastscore['visitorscore'] . " ";
    $html .= "[" . SecToMin($lastscore['time']) . "] ";
    $goalText = GoalDisplayText($lastscore, $gameId, true);
    if ($goalText !== '') {
        $html .= utf8entities($goalText);
    }
} else {
    $html .= _("Score") . ": 0 - 0";
}

$html .= "<input type='submit' name='delete' data-ajax='false' value='" . _("Delete") . "'/>";
$html .= "<a class='back-score-button' href='?view=addscoresheet&amp;game=" . $gameId . "' data-role='button' data-ajax='false'>" . _("Back to scoresheet") . "</a>";
$html .= "</form>";
$html .= "</div><!-- /content -->\n\n";

echo $html;
