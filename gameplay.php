<?php

require_once __DIR__ . '/lib/view.guard.php';
requireRoutedView('gameplay');

include_once 'lib/pool.functions.php';
include_once 'lib/game.functions.php';
include_once 'lib/common.functions.php';

function GameplayCaptainMarker($playerId, $captains, $spiritCaptains)
{
    $isCaptain = isset($captains[(int) $playerId]);
    $isSpiritCaptain = isset($spiritCaptains[(int) $playerId]);

    if ($isCaptain && $isSpiritCaptain) {
        return "&nbsp;" . _("(C, SC)");
    }
    if ($isCaptain) {
        return "&nbsp;" . _("(C)");
    }
    if ($isSpiritCaptain) {
        return "&nbsp;" . _("(SC)");
    }

    return "";
}

$html = "";

$gameId = intval(iget("game"));

$game_result = GameResult($gameId);
if (!$game_result) {
    $title = _("Gameplay");
    $html .= "<h1>" . _("Game not found") . "</h1>";
    showPage($title, $html);
    return;
}
$seasoninfo = SeasonInfo(GameSeason($gameId));
$hideTimeOnScoresheet = !empty($seasoninfo['hide_time_on_scoresheet']);
$halftime = GameHalftimeSeconds($game_result);
$homecaptains = array_flip(GameCaptains($gameId, $game_result['hometeam']));
$awaycaptains = array_flip(GameCaptains($gameId, $game_result['visitorteam']));
$homeSpiritCaptains = array_flip(GameSpiritCaptains($gameId, $game_result['hometeam']));
$awaySpiritCaptains = array_flip(GameSpiritCaptains($gameId, $game_result['visitorteam']));

$title = _("Gameplay") . ": " . utf8entities($game_result['hometeamname']) . " vs. " . utf8entities($game_result['visitorteamname']);

$home_team_score_board = GameTeamScoreBoardArray($gameId, $game_result['hometeam']);
$guest_team_score_board = GameTeamScoreBoardArray($gameId, $game_result['visitorteam']);

$poolinfo = PoolInfo($game_result['pool']);

$goals = GameGoals($gameId);
$mixedRatio = GameMixedRatio($game_result);
$pointMajorities = GameMixedRatioGoals($game_result, $goals, $mixedRatio);
$mixedRatioCoverage = "";
$completedPoints = (int) $game_result['homescore'] + (int) $game_result['visitorscore'];
if ($mixedRatio !== null && !$game_result['isongoing'] && count($pointMajorities) < $completedPoints) {
    $mixedRatioCoverage = "<p>" . sprintf(
        _("Prescribed ratio available for %1\$d of %2\$d completed points."),
        count($pointMajorities),
        $completedPoints,
    ) . "</p>\n";
}
$gameevents = GameEvents($gameId);
$mediaevents = GameMediaEvents($gameId);

$renderGameEvent = function ($event) use ($hideTimeOnScoresheet) {
    $gameevent = '';
    if ($event['type'] == "timeout") {
        $gameevent = _("Timeout");
    } elseif ($event['type'] == "spirit_timeout") {
        $gameevent = _("Spirit stoppage");
    } elseif ($event['type'] == "turnover") {
        $gameevent = _("Turnover");
    } elseif ($event['type'] == "offence") {
        $gameevent = _("Offence");
    } elseif (GameIsCapEventType($event['type'])) {
        // Caps carry their own time, so this renderer must not append one.
        $gameevent = GameCapEventText($event, !$hideTimeOnScoresheet);
    }

    /*
     * Timeouts stored at 0 carry no usable time: the free-text field in
     * user/addscoresheet.php accepts "0.0" for "a timeout was taken, time not
     * recorded", and TimeToSec() turns that into 0. Hide those rather than
     * claim they happened on the first pull.
     *
     * 60 used to be hidden here too, because the same free-text field reads a
     * bare "1" as one minute. The select-based scorekeeper page cannot produce
     * that mistake and 1:00 is an ordinary timeout time, so hiding it lost real
     * events instead of junk.
     */
    if ($event['type'] == "timeout" && $event['time'] == 0) {
        return '';
    }

    if (GameIsCapEventType($event['type'])) {
        //caps belong to neither team, so they carry no team class
        $eventClass = "";
    } elseif (intval($event['ishome']) > 0) {
        $eventClass = " class='home'";
    } else {
        $eventClass = " class='guest'";
    }

    $eventHtml = "<div" . $eventClass . ">" . $gameevent;
    if (!$hideTimeOnScoresheet && !GameIsCapEventType($event['type'])) {
        $eventHtml .= "&nbsp;" . SecToMin($event['time']);
    }
    $eventHtml .= "</div>";

    return $eventHtml;
};

if (GameHasStarted($game_result) > 0) {
    $html .= "<h1>" . utf8entities($game_result['hometeamname']);
    $html .= " - ";
    $html .= utf8entities($game_result['visitorteamname']);
    $html .= "&nbsp;&nbsp;&nbsp;&nbsp;";
    $html .= intval($game_result['homescore']);
    $html .= " - ";
    $html .= intval($game_result['visitorscore']);
    if (intval($game_result['isongoing'])) {
        $html .= " (" . _("ongoing") . ")";
    }
    if (!empty($game_result['forfeit'])) {
        $html .= " <span class='forfeit-mark'>(" . _("forfeit") . ")</span>";
    }
    $html .= "</h1>\n";

    if (count($goals) <= 0) {
        $html .= "<h2>" . _("No scores entered") . "</h2>
			  <p>" . _("Please check the status again later.") . "</p>";
        foreach ($gameevents as $event) {
            $html .= $renderGameEvent($event);
        }
        if ($mixedRatioCoverage !== '') {
            $html .= "<h2>" . _("Game statistics") . "</h2>\n" . $mixedRatioCoverage;
        }
    } else {

        //score board

        $html .= "<div class='gameplay-scoreboards'>\n";
        $html .= "<div class='gameplay-scoreboard'>\n";
        $html .= "<table cellspacing='0' cellpadding='3' border='0'>";
        $html .= "<caption>" . utf8entities($game_result['hometeamname']) . "</caption>\n";
        $html .= "<tr><th class='home'>#</th><th class='home'>" . _("Name") . "</th><th class='home center'>" . _("Assists") . "</th><th class='home center'>" . _("Goals") . "</th>
		 <th class='home center'>" . _("Tot.") . "</th></tr>\n";

        foreach ($home_team_score_board as $row) {
            $html .= "<tr>";
            $html .= "<td style='text-align:right'>" . $row['num'] . "</td>";
            $html .= "<td><a href='?view=playercard&amp;series=0&amp;player=" . $row['player_id'];
            $html .= "'>" . utf8entities($row['firstname']) . "&nbsp;";
            $html .= utf8entities($row['lastname']) . "</a>";
            $html .= GameplayCaptainMarker($row['player_id'], $homecaptains, $homeSpiritCaptains);
            $html .= "</td>";
            $html .= "<td class='center'>" . $row['fedin'] . "</td>";
            $html .= "<td class='center'>" . $row['done'] . "</td>";
            $html .= "<td class='center'>" . $row['total'] . "</td>";
            $html .= "</tr>";
        }
        $html .= "</table>\n</div>\n";
        $html .= "<div class='gameplay-scoreboard'>\n";
        $html .= "<table cellspacing='0' cellpadding='3' border='0'>";
        $html .= "<caption>" . utf8entities($game_result['visitorteamname']) . "</caption>\n";
        $html .= "<tr><th class='guest'>#</th><th class='guest'>" . _("Name") . "</th><th class='guest center'>";
        $html .= _("Assists") . "</th><th class='guest center'>" . _("Goals");
        $html .= "</th><th class='guest center'>" . _("Tot.") . "</th></tr>\n";
        foreach ($guest_team_score_board as $row) {
            $html .= "<tr>";
            $html .= "<td style='text-align:right'>" . $row['num'] . "</td>";
            $html .= "<td><a href='?view=playercard&amp;series=0&amp;player=" . $row['player_id'];
            $html .= "'>" . utf8entities($row['firstname']) . "&nbsp;";
            $html .= utf8entities($row['lastname']) . "</a>";
            $html .= GameplayCaptainMarker($row['player_id'], $awaycaptains, $awaySpiritCaptains);
            $html .= "</td>";
            $html .= "<td class='center'>" . $row['fedin'] . "</td>";
            $html .= "<td class='center'>" . $row['done'] . "</td>";
            $html .= "<td class='center'>" . $row['total'] . "</td>";
            $html .= "</tr>";
        }
        $html .= "</table>\n</div>\n</div>\n";

        //timeline
        //$points[50][7];
        $points = [[]];
        $i = 0;
        $lprev = 0;
        $htAt = intval($poolinfo['winningscore']);
        $htAt = intval(($htAt / 2) + 0.5);
        $bHt = false;
        $total = 0;

        foreach ($goals as $goal) {

            if (!$bHt && $halftime !== null && $goal['time'] > $halftime) {
                $points[$i][0] = ($halftime - $lprev);
                $points[$i][4] = $halftime;
                $lprev = $halftime;
                $points[$i][1] = -2;
                $total += $points[$i][0];
                $bHt = 1;
                $i++;
            }

            if (intval($goal['time']) > 0) {
                $ptLen = intval($goal['time']) - $lprev;
            } else {
                $ptLen = 1;
            }

            $points[$i][0] = $ptLen;
            $points[$i][1] = intval($goal['ishomegoal']);
            $points[$i][2] = utf8entities($goal['scorerlastname'] . " " . $goal['scorerfirstname']);
            $points[$i][3] = utf8entities($goal['assistlastname'] . " " . $goal['assistfirstname']);
            $points[$i][4] = intval($goal['time']);
            $points[$i][5] = $goal['homescore'];
            $points[$i][6] = $goal['visitorscore'];
            $points[$i][7] = isset($pointMajorities[(int) $goal['num']])
                ? GameMixedRatioText($mixedRatio['players'], $pointMajorities[(int) $goal['num']]) : "";

            $lprev = intval($goal['time']);
            $total += $points[$i][0];


            $i++;
        }

        $html .= "<table border='1' style='height: 15px; color: white; border-width: 1; border-color: white; width: 100%;'><tr>\n";

        $maxlength = 600;
        $latestHomeGoalTime = 0;
        $latestGuestGoalTime = 0;
        $offset = $maxlength / $total;
        for ($i = 0; $i < 50 && !empty($points[$i][0]); $i++) {
            if ($points[$i][1] == 1) {
                $color = "home";
                $latestHomeGoalTime = $points[$i][4];
            } elseif ($points[$i][1] == -2) {
                $color = "halftime";
            } else {
                $color = "guest";
                $latestGuestGoalTime = $points[$i][4];
            }

            $timeSinceLastGuestGoal = $points[$i][4] - $latestGuestGoalTime;
            $timeSinceLastHomeGoal = $points[$i][4] - $latestHomeGoalTime;

            $width_a = $points[$i][0] * $offset;

            if ($points[$i][1] == -2) {
                $pointTitle = $hideTimeOnScoresheet ? "halftime" : SecToMin($points[$i][4]) . " halftime";
            } else {
                if ($hideTimeOnScoresheet) {
                    $pointTitle = $points[$i][5] . "-" . $points[$i][6] . " " . $points[$i][3] . " -> " . $points[$i][2];
                } else {
                    $pointTitle = SecToMin($points[$i][4]) . " " . $points[$i][5] . "-" . $points[$i][6] . " " . $points[$i][3] . " -> " . $points[$i][2];
                }
            }
            if (!empty($points[$i][7])) {
                $pointTitle .= " | " . utf8entities($points[$i][7]);
            }
            $html .= "<td style='width:" . $width_a . "px' class='$color' title='$pointTitle'></td>\n";
        }
        $html .= "</tr></table>\n";

        $showGameEvents = $pointMajorities !== [] || $gameevents !== [] || $mediaevents !== [];
        $html .= "<table border='1' cellpadding='2' width='100%'>\n";
        $html .= "<tr><th>" . _("Scores") . "</th><th>" . _("Assist") . "</th><th>" . _("Goal") . "</th>";
        if (!$hideTimeOnScoresheet) {
            $html .= "<th>" . _("Time") . "</th><th>" . _("Dur.") . "</th>";
        }
        if ($showGameEvents) {
            $html .= "<th>" . _("Game events") . "</th>";
        }
        $html .= "</tr>\n";
        $goalTableColspan = ($hideTimeOnScoresheet ? 3 : 5) + ($showGameEvents ? 1 : 0);

        $bHt = false;

        $prevgoal = 0;
        // Events are listed in the cell of the goal that ends their window, so
        // the last goal's window has to stay open: an event recorded after it
        // (a cap called once the game was over, for instance) would otherwise
        // fall outside every window and never be rendered.
        $lastgoalindex = count($goals) - 1;
        foreach ($goals as $goalindex => $goal) {
            if (!$bHt && $halftime !== null && $goal['time'] > $halftime) {
                $html .= "<tr><td colspan='" . $goalTableColspan . "' class='halftime'>" . _("Halftime") . "</td></tr>";
                $bHt = 1;
                $prevgoal = $halftime;
            }

            $html .= "<tr><td style='width:45px;white-space: nowrap'";
            if (intval($goal['ishomegoal']) == 1) {
                $html .= " class='home'>";
            } else {
                $html .= " class='guest'>";
            }
            $html .= $goal['homescore'] . " - " . $goal['visitorscore'] . "</td>";

            if (intval($goal['iscallahan'])) {
                $html .= "<td class='callahan'>" . _("Callahan goal") . "&nbsp;</td>";
            } else {
                $html .= "<td>";
                if ($goal['assistnum'] > -1) { // prefix player's name with player's number
                    $html .= "#" . utf8entities($goal['assistnum']) . " ";
                }
                $html .= utf8entities($goal['assistfirstname']) . " " . utf8entities($goal['assistlastname']) . "&nbsp;</td>";
            }
            $html .= "<td>";
            if ($goal['scorernum'] > -1) { // prefix player's name with player's number
                $html .= "#" . utf8entities($goal['scorernum']) . " ";
            }
            $html .= utf8entities($goal['scorerfirstname']) . " " . utf8entities($goal['scorerlastname']) . "&nbsp;</td>";
            if (!$hideTimeOnScoresheet) {
                $html .= "<td>" . SecToMin($goal['time']) . "</td>";
                $duration = $goal['time'] - $prevgoal;
                $html .= "<td>" . SecToMin($duration) . "</td>";
            }

            if ($showGameEvents) {
                $html .= "<td>";
                $majority = $pointMajorities[(int) $goal['num']] ?? null;
                if ($majority !== null) {
                    $ratioText = GameMixedRatioText($mixedRatio['players'], $majority);
                    $ratioLabel = GameMixedRatioText($mixedRatio['players'], $majority, compact: true);
                    $html .= "<div><abbr title='" . utf8entities($ratioText) . "'>" . utf8entities($ratioLabel) . "</abbr></div>";
                }
                //gameevents
                foreach ($gameevents as $event) {
                    if ((intval($event['time']) >= $prevgoal) &&
                      ((intval($event['time']) < intval($goal['time'])) ||
                        ($goalindex === $lastgoalindex))
                    ) {
                        $html .= $renderGameEvent($event);
                    }
                }
                //mediaevents
                $tmphtml = "";
                foreach ($mediaevents as $event) {
                    if ((intval($event['time']) >= $prevgoal) &&
                      (intval($event['time']) < intval($goal['time']))
                    ) {
                        $tmphtml .= "<a style='color: #ffffff;' href='" . utf8entities($event['url']) . "'>";
                        $tmphtml .= "<img width='12' height='12' src='images/linkicons/" . utf8entities($event['type']) . ".png' alt='" . utf8entities($event['type']) . "'/></a>";
                    }
                }
                if (!empty($tmphtml)) {
                    $html .= "<div class='mediaevent'>" . $tmphtml . "</div>\n";
                }
                $html .= "</td>";
            }
            $html .= "</tr>";
            $prevgoal = intval($goal['time']);
        }
        if (intval($game_result['isongoing'])) {
            $html .= "<tr style='border-style:dashed;border-width:1px;'>";
            for ($i = 0; $i < $goalTableColspan; $i++) {
                $html .= "<td>&nbsp;</td>";
            }
            $html .= "</tr>";
        }
        $html .= "</table>\n";

        if (!empty($game_result['official'])) {
            $html .= "<p>" . _("Scorekeeper(s)") . ": " . utf8entities($game_result['official']) . "</p>";
        }

        $urls = GetMediaUrlList("game", $gameId);

        if (count($urls) > count($mediaevents)) {
            $html .= "<h2>" . _("Photos and Videos") . "</h2>\n";
            $html .= "<table>";
            foreach ($urls as $url) {
                //if time set those are shown as gameevent
                if (!empty($url['time'])) {
                    continue;
                }

                $html .=  "<tr>";
                $html .=  "<td colspan='2'><img width='16' height='16' src='images/linkicons/" . utf8entities($url['type']) . ".png' alt='" . utf8entities($url['type']) . "'/> ";
                $html .=  "</td><td>";
                if (!empty($url['name'])) {
                    $html .= "<a href='" . utf8entities($url['url']) . "'>" . utf8entities($url['name']) . "</a>";
                } else {
                    $html .= "<a href='" . utf8entities($url['url']) . "'>" . utf8entities($url['url']) . "</a>";
                }
                if (!empty($url['mediaowner'])) {
                    $html .= " " . _("from") . " " . utf8entities($url['mediaowner']);
                }

                $html .= "</td>";
                $html .= "</tr>";
            }
            $html .= "</table>";
        }

        if (!intval($game_result['isongoing'])) {
            //statistics
            $html .= "<h2>" . _("Game statistics") . "</h2>\n";

            $allgoals = GameAllGoals($gameId);

            $bHOffence = 0;
            $nHOffencePoint = 0;
            $nVOffencePoint = 0;
            $nHBreaks = 0;
            $nVBreaks = 0;
            $nHTotalTime = 0;
            $nVTotalTime = 0;
            $nHGoals = 0;
            $nVGoals = 0;
            $nClockTime = 0;
            $nDuration = 0;
            $bHStartTheGame = 0;
            $nHTO = 0;
            $nVTO = 0;
            $nHLosesDisc = 0;
            $nVLosesDisc = 0;

            $turnovers = GameTurnoversArray($gameId);

            $goal = $allgoals[0];
            $turnover = $turnovers[0] ?? null;

            //who start the game?
            $ishome = GameIsFirstOffenceHome($gameId);
            if ($ishome === 1) {
                $bHStartTheGame = true;
            } elseif ($ishome === 0) {
                $bHStartTheGame = false;
            } else {
                //make some wild guess
                if ($turnover) {
                    //If turnover before goal
                    if (intval($turnover['time']) < intval($goal['time'])) {
                        //If home lose disc Then home was starting the game
                        if (intval($turnover['ishome'])) {
                            $bHStartTheGame = true;
                            //visitor starts but loses the disc
                        } else {
                            $bHStartTheGame = false;
                        }
                        //no turnovers before goal, the team scored was starting the game
                    } else {
                        if (intval($goal['ishomegoal'])) {
                            $bHStartTheGame = true;
                        } else {
                            $bHStartTheGame = false;
                        }
                    }
                    //no turnovers in database
                } else {
                    //team scored was starting (just wild guess)
                    if (intval($goal['ishomegoal'])) {
                        $bHStartTheGame = true;
                    } else {
                        $bHStartTheGame = false;
                    }
                }
            }
            //whom start the game, starts offence
            $bHOffence = $bHStartTheGame;

            //loop all goals
            foreach ($allgoals as $goal) {
                //halftime passed
                if ($halftime !== null && ($nClockTime <= $halftime) && (intval($goal['time']) >= $halftime)) {
                    $nClockTime = $halftime;

                    if ($bHStartTheGame) {
                        $bHOffence = false;
                    } else {
                        $bHOffence = true;
                    }
                }

                //track offence turns
                if ($bHOffence) {
                    $nHOffencePoint++;
                } else {
                    $nVOffencePoint++;
                }
                //If turnovers before goal

                foreach ($turnovers as $turnover) {
                    if ((intval($turnover['time']) > $nClockTime) &&
                      (intval($turnover['time']) < intval($goal['time']))
                    ) {
                        if (intval($turnover['ishome'])) {
                            $nHLosesDisc++;
                            //$nDuration = intval($turnover['time']) - $nClockTime;
                            //$nClockTime = intval($turnover['time']);
                            //$nHTotalTime += $nDuration;
                        } else {
                            $nVLosesDisc++;
                            //$nDuration = intval($turnover['time']) - $nClockTime;
                            //$nClockTime = intval($turnover['time']);
                            //$nVTotalTime += $nDuration;
                        }
                    }
                }

                //If a break goal
                if (intval($goal['ishomegoal']) && $bHOffence == false) {
                    $nHBreaks++;
                } elseif (intval($goal['ishomegoal']) == 0 && $bHOffence == true) {
                    $nVBreaks++;
                }

                // Count a point only when its time advances the running clock. The
                // goals are ordered by point number, so the time is whatever was
                // recorded: it can be missing, stored as zero, or force-saved out of
                // sequence. Anything that does not move the clock forward is an
                // unusable reading, and subtracting it would charge the team a
                // negative duration. Such a point contributes nothing and leaves the
                // clock where the last usable reading put it.
                $nGoalTime = intval($goal['time']);
                if ($nGoalTime > $nClockTime) {
                    $nDuration = $nGoalTime - $nClockTime;
                    $nClockTime = $nGoalTime;
                } else {
                    $nDuration = 0;
                }

                if ($bHOffence) {
                    $nHTotalTime += $nDuration;
                } else {
                    $nVTotalTime += $nDuration;
                }
                //If home goal
                if (intval($goal['ishomegoal'])) {
                    $nHGoals++;
                    $bHOffence = false;
                } else {
                    $nVGoals++;
                    $bHOffence = true;
                }
            }

            //timeouts
            $timeouts = GameTimeouts($gameId);

            foreach ($timeouts as $timeout) {
                if (intval($timeout['ishome'])) {
                    $nHTO++;
                } else {
                    $nVTO++;
                }
            }
            $dblHAvg = 0.0;
            $dblVAvg = 0.0;

            //Build HTML-table
            $html .= "<table style='width:80%' border='1' cellpadding='2' cellspacing='0'><tr><th></th><th style='width:25%'>" . utf8entities($game_result['hometeamname']) .
              "</th><th style='width:25%'>" . utf8entities($game_result['visitorteamname']) . "</th></tr>";

            $html .= "<tr><td>" . _("Goals") . ":</td> <td class='home'>$nHGoals</td> <td class='guest'>$nVGoals</td></tr>\n";
            if ($pointMajorities !== []) {
                $counts = ['F' => [0, 0], 'M' => [0, 0]];
                foreach ($goals as $goal) {
                    $majority = $pointMajorities[(int) $goal['num']] ?? null;
                    if ($majority !== null) {
                        $counts[$majority][empty($goal['ishomegoal']) ? 1 : 0]++;
                    }
                }
                $pointsAbbr = ColumnAbbr('points');
                foreach ($counts as $majority => [$home, $away]) {
                    $html .= "<tr><td>" . utf8entities(GameMixedRatioText($mixedRatio['players'], $majority))
                        . " (" . ($home + $away) . "&nbsp;<abbr title='" . utf8entities($pointsAbbr['label']) . "'>"
                        . utf8entities($pointsAbbr['abbr']) . "</abbr>)</td>"
                        . "<td class='home'>$home</td><td class='guest'>$away</td></tr>";
                }
            }

            $dblHAvg = SafeDivide($nHTotalTime, ($nHTotalTime + $nVTotalTime)) * 100;
            $dblVAvg = SafeDivide($nVTotalTime, ($nHTotalTime + $nVTotalTime)) * 100;

            if (!$hideTimeOnScoresheet) {
                $html .= "<tr><td>" . _("Time on offence") . ":</td>
			<td class='home'>" . SecToMin($nHTotalTime) . " min (" . number_format($dblHAvg, 1) . " %)</td>
			<td class='guest'>" . SecToMin($nVTotalTime) . " min (" . number_format($dblVAvg, 1) . " %)</td></tr>\n";

                $html .= "<tr><td>" . _("Time on defence") . ":</td>
			<td class='home'>" . SecToMin($nVTotalTime) . " min (" . number_format($dblVAvg, 1) . " %)</td>
			<td class='guest'>" . SecToMin($nHTotalTime) . " min (" . number_format($dblHAvg, 1) . " %)</td></tr>\n";

                $html .= "<tr><td>" . _("Time on offence") . "/" . _("goal") . ":</td>
			<td class='home'>" . SecToMin(SafeDivide($nHTotalTime, $nHGoals)) . " min</td>
			<td class='guest'>" . SecToMin(SafeDivide($nVTotalTime, $nVGoals)) . " min</td></tr>\n";

                $html .= "<tr><td>" . _("Time on defence") . "/" . _("goal") . ":</td>
			<td class='home'>" . SecToMin(SafeDivide($nVTotalTime, $nVGoals)) . " min</td>
			<td class='guest'>" . SecToMin(SafeDivide($nHTotalTime, $nHGoals)) . " min</td></tr>\n";
            }

            $dblHAvg = SafeDivide(abs($nHGoals - $nHBreaks), $nHOffencePoint) * 100;
            $dblVAvg = SafeDivide(abs($nVGoals - $nVBreaks), $nVOffencePoint) * 100;

            $html .= "<tr><td>" . _("Goals from starting on offence") . ":</td>
			<td class='home'>" . abs($nHGoals - $nHBreaks) . "/" . $nHOffencePoint . " (" . number_format($dblHAvg, 1) . " %)</td>
			<td class='guest'>" . abs($nVGoals - $nVBreaks) . "/" . $nVOffencePoint . " (" . number_format($dblVAvg, 1) . " %)</td></tr>";

            $dblHAvg = SafeDivide($nHBreaks, $nVOffencePoint) * 100;
            $dblVAvg = SafeDivide($nVBreaks, $nHOffencePoint) * 100;

            $html .= "<tr><td>" . _("Goals from starting on defence") . ":</td>
			<td class='home'>" . $nHBreaks . "/" . $nVOffencePoint . " (" . number_format($dblHAvg, 1) . " %)</td>
			<td class='guest'>" . $nVBreaks . "/" . $nHOffencePoint . " (" . number_format($dblVAvg, 1) . " %)</td></tr>";

            if ($nHLosesDisc + $nVLosesDisc > 0) {
                $html .= "<tr><td>" . _("Turnovers") . ":</td>
				<td class='home'>" . $nHLosesDisc . "</td>
				<td class='guest'>" . $nVLosesDisc . "</td></tr>";
            }

            $html .= "<tr><td>" . _("Goals from turnovers") . ":</td>
			<td class='home'>" . $nHBreaks . "</td>
			<td class='guest'>" . $nVBreaks . "</td></tr>";

            $html .= "<tr><td>" . _("Timeouts") . ":</td>
			<td class='home'>" . $nHTO . "</td>
			<td class='guest'>" . $nVTO . "</td></tr>";

            if (CanViewSpiritScoresForGame($gameId, $seasoninfo)) {
                $html .= "<tr><td>" . _("Spirit score") . ":</td>";
                if (isset($game_result['homesotg']) && !is_null($game_result['homesotg'])) {
                    $html .= "<td class='home'>" . $game_result['homesotg'] . "</td>";
                } else {
                    $html .= "<td class='home'>-</td>";
                }
                if (isset($game_result['visitorsotg']) && !is_null($game_result['visitorsotg'])) {
                    $html .= "<td class='guest'>" . $game_result['visitorsotg'] . "</td></tr>";
                } else {
                    $html .= "<td class='guest'>-</td></tr>";
                }
            }
            $html .= "</table>" . $mixedRatioCoverage;
        }
        // spirit points
        if ((isset($seasoninfo['spiritmode']) && $seasoninfo['spiritmode'] > 0) && !intval($game_result['isongoing']) && CanViewSpiritScoresForGame($gameId, $seasoninfo)) {
            $html .= "<h2>" . _("Spirit scores") . "</h2>\n";
            $categories = SpiritCategories($seasoninfo['spiritmode']);
            $homepoints = GameGetSpiritPoints($gameId, $game_result['hometeam']);
            $visitorpoints = GameGetSpiritPoints($gameId, $game_result['visitorteam']);
            $html .= "<table style='width:80%' border='1' cellpadding='2' cellspacing='0'><tr><th></th><th style='width:25%'>" . utf8entities($game_result['hometeamname']) .
              "</th><th  style='width:25%'>" . utf8entities($game_result['visitorteamname']) . "</th></tr>";
            foreach ($categories as $cat) {
                if ($cat['index'] == 0) {
                    continue;
                }
                $id = $cat['category_id'];
                $html .= "<tr><td>";
                $html .= _($cat['text']);
                $html .= ":</td>";
                $html .= "<td class='home'>";
                if (isset($homepoints[$id]) && !is_null($homepoints[$id])) {
                    $html .= intval($homepoints[$id]);
                } else {
                    $html .= "-";
                }

                $html .= "</td>";
                $html .= "<td class='guest'>";
                if (isset($visitorpoints[$id]) && !is_null($visitorpoints[$id])) {
                    $html .= intval($visitorpoints[$id]);
                } else {
                    $html .= "-";
                }
                $html .= "</td></tr>";
            }
            $html .= "</table>";
        }
        $game_comment_html = CanViewGameComment($gameId, $seasoninfo) ? GameCommentHtml($gameId, COMMENT_TYPE_GAME) : "";
        $showSpiritComments = CanViewSpiritCommentsForGame($gameId, $seasoninfo);
        $home_spirit_comment_html = $showSpiritComments ? GameCommentHtml($gameId, COMMENT_TYPE_SPIRIT_HOME) : "";
        $visitor_spirit_comment_html = $showSpiritComments ? GameCommentHtml($gameId, COMMENT_TYPE_SPIRIT_VISITOR) : "";
        if (!empty($game_comment_html) || !empty($home_spirit_comment_html) || !empty($visitor_spirit_comment_html)) {
            $html .= "<h2>" . _("Comments") . "</h2>\n";
            if (!empty($game_comment_html)) {
                $html .= "<h3>" . _("Game note") . "</h3>\n";
                $html .= $game_comment_html;
            }
            if (!empty($home_spirit_comment_html)) {
                $html .= "<h3>" . _("Spirit note for") . " " . utf8entities($game_result['hometeamname']) . "</h3>\n";
                $html .= $home_spirit_comment_html;
            }
            if (!empty($visitor_spirit_comment_html)) {
                $html .= "<h3>" . _("Spirit note for") . " " . utf8entities($game_result['visitorteamname']) . "</h3>\n";
                $html .= $visitor_spirit_comment_html;
            }
        }
        $html .= "<p><a href='?view=gamecard&amp;team1=" . utf8entities($game_result['hometeam']) . "&amp;team2=" . utf8entities($game_result['visitorteam']) . "'>";
        $html .=  _("Game history") . "</a></p>\n";
        if ($_SESSION['uid'] != 'anonymous') {
            $html .= "<div style='float:left;'><hr/><a href='?view=user/addmedialink&amp;game=$gameId'>" . _("Add media") . "</a></div>";
        }

        //}
        //defense board
        if (ShowDefenseStats()) {
            $html .= "<br><br>";
            $html .= "<h3>" . _("Defensive plays") . "</h3>\n";
            $home_team_defense_board = GameTeamDefenseBoardArray($gameId, $game_result['hometeam']);
            $guest_team_defense_board = GameTeamDefenseBoardArray($gameId, $game_result['visitorteam']);
            $defenses = GameDefenses($gameId);
            $html .= "<table style='width:100%'><tr><td valign='top' style='width:45%'>\n";

            $html .= "<table width='100%' cellspacing='0' cellpadding='0' border='0'>\n";
            $html .= "<tr style='height=20'><td align='center'><b>";
            $html .= utf8entities($game_result['hometeamname']) . "</b></td></tr>\n";
            $html .= "</table><table width='100%' cellspacing='0' cellpadding='3' border='0'>";
            $html .= "<tr><th class='home'>#</th><th class='home'>" . _("Name") . "</th><th class='home center'>" . _("Defences") . "</th></tr>\n";

            foreach ($home_team_defense_board as $row) {
                $html .= "<tr>";
                $html .= "<td style='text-align:right'>" . $row['num'] . "</td>";
                $html .= "<td><a href='?view=playercard&amp;series=0&amp;player=" . $row['player_id'];
                $html .= "'>" . utf8entities($row['firstname']) . "&nbsp;";
                $html .= utf8entities($row['lastname']) . "</a>";
                $html .= GameplayCaptainMarker($row['player_id'], $homecaptains, $homeSpiritCaptains);
                $html .= "</td>";
                //$html .= "<td class='center'>". $row['fedin'] ."</td>";
                $html .= "<td class='center'>" . $row['done'] . "</td>";
                //$html .="<td class='center'>". $row['total'] ."</td>";
                $html .= "</tr>";
            }

            $html .= "</table></td>\n<td style='width:10%'>&nbsp;</td><td valign='top' style='width:45%'>";

            $html .= "<table width='100%' cellspacing='0' cellpadding='0' border='0'>";
            $html .= "<tr><td><b>";
            $html .= utf8entities($game_result['visitorteamname']) . "</b></td></tr>\n";
            $html .= "</table><table width='100%' cellspacing='0' cellpadding='3' border='0'>";
            $html .= "<tr><th class='guest'>#</th><th class='guest'>" . _("Name") . "</th><th class='guest center'>";
            $html .= _("Defences") . "</th></tr>\n";

            foreach ($guest_team_defense_board as $row) {
                $html .= "<tr>";
                $html .= "<td style='text-align:right'>" . $row['num'] . "</td>";
                $html .= "<td><a href='?view=playercard&amp;series=0&amp;player=" . $row['player_id'];
                $html .= "'>" . utf8entities($row['firstname']) . "&nbsp;";
                $html .= utf8entities($row['lastname']) . "</a>";
                $html .= GameplayCaptainMarker($row['player_id'], $awaycaptains, $awaySpiritCaptains);
                $html .= "</td>";
                //$html .= "<td class='center'>". $row['fedin'] ."</td>";
                $html .= "<td class='center'>" . $row['done'] . "</td>";
                //$html .="<td class='center'>". $row['total'] ."</td>";
                $html .= "</tr>";
            }

            $html .= "</table></td></tr></table>\n";

            $html .= "<table border='1' cellpadding='2' width='100%'>\n";
            if ($hideTimeOnScoresheet) {
                $html .= "<tr><th>" . _("Player") . "</th><th>" . _("Callahan defence") . "</th>";
            } else {
                $html .= "<tr><th>" . _("Time of defensive play") . "</th><th>" . _("Player") . "</th><th>" . _("Callahan defence") . "</th>";
            }
            $html .= "</tr>\n";

            //$bHt=false;

            foreach ($defenses as $defense) {
                // 		if (!$bHt && $game_result['halftime']>0 && $goal['time'] > $game_result['halftime']){
                // 			$html .= "<tr><td colspan='6' class='halftime'>"._("Half-time")."</td></tr>";
                // 			$bHt = 1;
                // 			$prevgoal = intval($game_result['halftime']);
                // 		}

                $html .= "<tr>";
                if (!$hideTimeOnScoresheet) {
                    $html .= "<td style='width:120px;white-space: nowrap'";
                    if (intval($defense['ishomedefense']) == 1) {
                        $html .= " class='home'>";
                    } else {
                        $html .= " class='guest'>";
                    }
                    $html .= SecToMin($defense['time']) . "</td>";
                }
                $html .= "<td>" . utf8entities($defense['defenderfirstname']) . " " . utf8entities($defense['defenderlastname']) . "&nbsp;</td>";

                if (intval($defense['iscallahan'])) {
                    $html .= "<td style='width:100px' class='callahan'>&nbsp;</td>";
                } else {
                    $html .= "<td style='width:100px'>&nbsp;</td>";
                }
                //$html .= "<td>". SecToMin($defense['time']) ."</td>";

                $html .= "</tr>";
            }
            $html .= "</table>\n";
        }
    }
} else {
    $game_result = GameInfo($gameId);

    if ($game_result['hometeam'] && $game_result['visitorteam']) {
        $html .= "<h1>";
        $html .= utf8entities($game_result['hometeamname']);
        $html .= " - ";
        $html .= utf8entities($game_result['visitorteamname']);
        $html .= "&nbsp;&nbsp;&nbsp;&nbsp;";
        $html .= "? - ?";
        $html .= "</h1>\n";
    } else {
        $html .= "<h1>";
        $html .= utf8entities(U_($game_result['gamename']));
        $html .= "</h1>\n";
        $html .= "<h2>";
        $html .= utf8entities(U_($game_result['phometeamname']));
        $html .= " - ";
        $html .= utf8entities(U_($game_result['pvisitorteamname']));
        $html .= "&nbsp;&nbsp;&nbsp;&nbsp;";
        $html .= "? - ?";
        $html .= "</h2>\n";
    }

    $html .= "<p>";
    $html .= ShortDate($game_result['time']) . " " . DefHourFormat($game_result['time']) . " ";
    if (!empty($game_result['fieldname'])) {
        $html .= _("on field") . " " . utf8entities($game_result['fieldname']);
    }
    $html .= "</p>";
}
showPage($title, $html);
