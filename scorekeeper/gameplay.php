<?php

include_once __DIR__ . '/auth.php';
$html = "";

$gameId = scorekeeperRequestGameId();
$game_result = GameResult($gameId);
$seasoninfo = SeasonInfo(GameSeason($gameId));
$hideTimeOnScoresheet = !empty($seasoninfo['hide_time_on_scoresheet']);
$goals = GameGoals($gameId);
$mixedRatio = GameMixedRatio($game_result);
$pointMajorities = GameMixedRatioGoals($game_result, $goals, $mixedRatio);
$gameevents = GameEvents($gameId);
$halftime = GameHalftimeSeconds($game_result);

/**
 * One game event as a table row. Shared by the per-goal pass and the trailing
 * pass, so an event recorded after the last goal is rendered the same way.
 */
$renderGameEventRow = function ($event) use ($game_result, $hideTimeOnScoresheet) {
    $gameevent = '';
    if ($event['type'] == "timeout") {
        $gameevent = _("timeout");
    } elseif ($event['type'] == "spirit_timeout") {
        $gameevent = _("Spirit stoppage");
    } elseif ($event['type'] == "turnover") {
        $gameevent = _("turnover");
    } elseif ($event['type'] == "offence") {
        $gameevent = _("offence");
    } elseif (GameIsCapEventType($event['type'])) {
        // This row prints the time in front, so the cap text omits its own.
        $gameevent = GameCapEventText($event, false);
    }

    if (GameIsCapEventType($event['type'])) {
        $team = "";
        $rowClass = "gameplay-row gameplay-row--event";
    } elseif (intval($event['ishome']) > 0) {
        $team = utf8entities($game_result['hometeamname']);
        $rowClass = "gameplay-row gameplay-row--event gameplay-row--home";
    } else {
        $team = utf8entities($game_result['visitorteamname']);
        $rowClass = "gameplay-row gameplay-row--event gameplay-row--away";
    }

    $row = "<tr class='" . $rowClass . "'><td>\n";
    if (!$hideTimeOnScoresheet) {
        $row .= SecToMin($event['time']) . " ";
    }
    $row .= trim($team . " " . $gameevent);
    $row .= "</td></tr>\n";

    return $row;
};

$html .= "<div data-role='header'>\n";
$html .= "<h1>" . _("Gameplay") . ": " . utf8entities($game_result['hometeamname']) . " - " . utf8entities($game_result['visitorteamname']) . "</h1>\n";
$html .= "</div><!-- /header -->\n\n";

$html .= "<div data-role='content'>\n";

$html .= "<table class='gameplay-table'>\n";
$html .= "<tr><td>\n";
$html .= "<b>" . utf8entities($game_result['hometeamname']);
$html .= " - ";
$html .= utf8entities($game_result['visitorteamname']);
$html .= " " . intval($game_result['homescore']) . " - " . intval($game_result['visitorscore']) . "</b>";
$html .= "</td></tr>\n";
$prevgoal = 0;
if (count($goals) <= 0) {
    $html .= "<tr><td>" . _("No scores entered") . "</td></tr>\n";
    $html .= "<tr><td><a href='?view=addplayerlists&amp;game=" . $gameId . "&amp;team=" . $game_result['hometeam'] . "'>" . _("Fill in the scoresheet") . "</a></td></tr>\n";
} else {
    foreach ($goals as $goal) {

        if ($halftime !== null &&
            ($halftime >= $prevgoal) &&
            ($halftime < intval($goal['time']))
        ) {
            $html .= "<tr class='gameplay-row gameplay-row--halftime'><td>";
            $html .= _("Halftime");
            $html .= "</td></tr>\n";
        }
        if (count($gameevents)) {
            foreach ($gameevents as $event) {
                if ((intval($event['time']) >= $prevgoal) &&
                    (intval($event['time']) < intval($goal['time']))
                ) {
                    $html .= $renderGameEventRow($event);
                }
            }
        }
        if (intval($goal['ishomegoal']) == 1) {
            $rowClass = "gameplay-row gameplay-row--goal gameplay-row--home";
        } else {
            $rowClass = "gameplay-row gameplay-row--goal gameplay-row--away";
        }



        $html .= "<tr class='" . $rowClass . "'><td>\n";
        if (!$hideTimeOnScoresheet) {
            $html .= SecToMin($goal['time']) . " ";
        }
        $html .= $goal['homescore'] . " - " . $goal['visitorscore'] . " ";
        $goalText = GoalDisplayText($goal, $gameId);
        if ($goalText !== '') {
            $html .= utf8entities($goalText) . "&nbsp;";
        }
        if (isset($pointMajorities[(int) $goal['num']])) {
            $html .= "<br><small>" . utf8entities(GameMixedRatioText($mixedRatio['players'], $pointMajorities[(int) $goal['num']]))
                . "</small>";
        }

        $html .= "</td></tr>\n";

        $prevgoal = intval($goal['time']);
    }
}
// Game events after the last goal, or every event when no goal has been recorded.
foreach ($gameevents as $event) {
    if (intval($event['time']) >= $prevgoal) {
        $html .= $renderGameEventRow($event);
    }
}
if (count($goals) > 0) {
    $html .= "<tr><td>" . _("Scorekeeper(s)") . ": " . utf8entities($game_result['official']) . "</td></tr>\n";
}
$html .= "</table>\n";
$html .= "<div class='action-row action-row--half'>\n";
$html .= "<a href='?view=scoreboard&amp;game=$gameId&amp;team=" . $game_result['hometeam'] . "' data-role='button' data-ajax='false'>" . utf8entities($game_result['hometeamname']) . " " . _("Scoring leaders") . "</a>";
$html .= "<a href='?view=scoreboard&amp;game=$gameId&amp;team=" . $game_result['visitorteam'] . "' data-role='button' data-ajax='false'>" . utf8entities($game_result['visitorteamname']) . " " . _("Scoring leaders") . "</a>";
$html .= "</div>\n";
$html .= "<a class='back-resp-button' href='?view=respgames' data-role='button' data-ajax='false'>" . _("Back to game responsibilities") . "</a>";
$html .= "</div><!-- /content -->\n\n";

echo $html;
