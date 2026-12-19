<?php
include_once __DIR__ . '/localization.php';
include_once __DIR__ . '/../lib/common.functions.php';
include_once __DIR__ . '/../lib/season.functions.php';
include_once __DIR__ . '/../lib/series.functions.php';
include_once __DIR__ . '/../lib/team.functions.php';
include_once __DIR__ . '/../lib/game.functions.php';
include_once __DIR__ . '/../lib/timetable.functions.php';

$season = iget("season");
RequireSeasonPublicExternal($season);

$style = ValidStyleSheet(iget("style"), 'default.css');
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns='http://www.w3.org/1999/xhtml' xml:lang='fi' lang='fi'>

<head>
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
	<meta http-equiv="Pragma" content="no-cache" />
	<meta http-equiv="Expires" content="-1" />
	<?php

echo "<link rel='stylesheet' href='" . utf8entities($style) . "' type='text/css' />";
echo "<title>" . _("Ultiorganizer") . "</title>";
?>
</head>

<body>
	<?php
$seasoninfo = SeasonInfo($season);
$isInternational = !empty($seasoninfo) && !empty($seasoninfo['isinternational']);

$countryId = iget("country");

$prevdivision = "";
$allpools = CountryPools($season, $countryId);

foreach ($allpools as $pool) {
    $poolinfo = PoolInfo($pool['pool_id']);
    if ($poolinfo['seriesname'] != $prevdivision) {
        echo "<h1 class='pk_h1'>" . utf8entities($poolinfo['seriesname']) . "</h1>";
        $prevdivision = $poolinfo['seriesname'];
    }
    echo "<p><b>" . utf8entities($poolinfo['name']) . "</b></p>";
    if ($poolinfo['type'] == 1) {
        $columns = ['games', 'wins', 'losses', 'goalsfor', 'goalsagainst', 'goalsdiff'];
        echo "<table width='95%' class='pk_table'>\n";
        echo ColumnLegend($columns);
        echo "<tr><th style='width:5%' class='pk_ser_th'>#</th><th class='pk_ser_th'>" . _("Team") . "</th>";
        foreach ($columns as $column) {
            echo "<th style='width:8%' class='pk_ser_th'>" . ColumnAbbrLabel($column) . "</th>";
        }
        echo "</tr>\n";

        $standings = PoolTeams($poolinfo['pool_id'], "rank");

        foreach ($standings as $row) {
            $stats = TeamStatsByPool($poolinfo['pool_id'], $row['team_id']);
            $points = TeamPointsByPool($poolinfo['pool_id'], $row['team_id']);
            $flag = "";
            if ($isInternational) {
                $flag = "<img height='10' src='../images/flags/tiny/" . $row['flagfile'] . "' alt=''/> ";
            }
            echo "<tr><td class='pk_ser_td2'>" . $row['activerank'] . "</td>";
            echo "<td class='pk_ser_td1'>&nbsp;$flag", utf8entities(U_($row['name'])), "</td>";
            echo "<td class='pk_ser_td2'>" . intval($stats['games']) . "</td>";
            echo "<td class='pk_ser_td2'>" . intval($stats['wins']) . "</td>";
            echo "<td class='pk_ser_td2'>", intval($stats['games']) - intval($stats['wins']), "</td>";
            echo "<td class='pk_ser_td2'>" . intval($points['scores']) . "</td>";
            echo "<td class='pk_ser_td2'>" . intval($points['against']) . "</td>";
            echo "<td class='pk_ser_td2'>", (intval($points['scores']) - intval($points['against'])), "</td>";
            echo "</tr>\n";
        }
        echo "</table>\n";

        echo "<table width='95%'>\n";
        if ($poolinfo['mvgames'] == 0 || $poolinfo['mvgames'] == 2) {
            $mvgames = PoolMovedGames($poolinfo['pool_id']);
            foreach ($mvgames as $game) {
                if ($game['homecountryid'] == $countryId || $game['visitorcountryid'] == $countryId) {
                    echo "<tr>";
                    echo "<td style='border:none' class='pk_ser_td1'>" . utf8entities($game['hometeamname']) . "</td>\n";
                    echo "<td style='border:none' class='pk_ser_td1'>-</td>\n";
                    echo "<td style='border:none' class='pk_ser_td1'>" . utf8entities($game['visitorteamname']) . "</td>\n";
                    echo "<td style='border:none' class='pk_ser_td1'>" . intval($game['homescore']) . "</td>\n";
                    echo "<td style='border:none' class='pk_ser_td1'>-</td>\n";
                    echo "<td style='border:none' class='pk_ser_td1'>" . intval($game['visitorscore']) . "</td>\n";
                    echo "</tr>";
                }
            }
        }
        $games = TimetableGames($poolinfo['pool_id'], "pool", "all", "series");
        foreach ($games as $game) {
            if ($game['homecountryid'] == $countryId || $game['visitorcountryid'] == $countryId) {
                echo "<tr>";
                echo "<td style='width:35%;border:none' class='pk_ser_td1'>" . utf8entities($game['hometeamname']) . "</td>\n";
                echo "<td style='width:5%;border:none' class='pk_ser_td1'>-</td>\n";
                echo "<td style='width:35%;border:none' class='pk_ser_td1'>" . utf8entities($game['visitorteamname']) . "</td>\n";

                if (!GameHasStarted($game)) {
                    echo "<td style='width:10%;border:none' class='pk_ser_td1'>?</td>\n";
                    echo "<td style='width:5%;border:none' class='pk_ser_td1'>-</td>\n";
                    echo "<td style='width:10%;border:none' class='pk_ser_td1'>?</td>\n";
                } else {
                    echo "<td style='width:10%;border:none' class='pk_ser_td1'>" . intval($game['homescore']) . "</td>\n";
                    echo "<td style='width:5%;border:none' class='pk_ser_td1'>-</td>\n";
                    echo "<td style='width:10%;border:none' class='pk_ser_td1'>" . intval($game['visitorscore']) . "</td>\n";
                }
                echo "</tr>";
            }
        }
        echo "</table>\n";
    } elseif ($poolinfo['type'] == 2) {
        $pools = PlayoffPoolsForDisplay((int) $poolinfo['pool_id']);

        $totalteams = max(
            count(PoolTeams($poolinfo['pool_id'])),
            count(PoolSchedulingTeams($poolinfo['pool_id'])),
        );

        $html = "<div style='width:95%'>";

        $template = PlayoffTemplateForPool($poolinfo, $totalteams, $pools);
        if (empty($template)) {
            $template .= "<p>" . _("No playoff tree template found.") . "</p>\n";
        }
        $html .= $template;

        $round = 0;
        foreach ($pools as $poolId) {
            $pool = PoolInfo($poolId);
            $roundTeams = PoolTeams($poolId, "seed");
            $teams = array_column($roundTeams, null, 'Rank');
            $moves = array_column(PoolMovingsToPool($poolId), null, 'torank');

            switch (count($pools) - $round) {
                case 1:
                    $roundname = U_("Finals");
                    break;
                case 2:
                    $roundname = U_("Semifinals");
                    break;
                case 3:
                    $roundname = U_("Quarterfinals");
                    break;
                default:
                    $roundname = U_("Round") . " " . ($round + 1);
                    break;
            }
            $html = str_replace("[round " . ($round + 1) . "]", $roundname, $html);

            foreach (PlayoffSlotsForDisplay($roundTeams, $moves, $totalteams) as $index => $slot) {
                $i = $index + 1;
                $team = $teams[$slot] ?? null;
                $move = $moves[$slot] ?? null;
                $name = $team['name'] ?? $move['sname'] ?? "";
                $flag = $team['flagfile'] ?? null;
                $name = utf8entities($name);
                if ($team === null && $round > 0 && $move !== null) {
                    $fromTeam = PoolTeamFromStandings($move['frompool'], $move['fromplacing']);
                    if (isset($fromTeam['team_id']) && TeamPoolGamesLeft($fromTeam['team_id'], $move['frompool']) === []) {
                        $name = "<i>" . utf8entities($fromTeam['name']) . "</i>";
                        $flag = $fromTeam['flagfile'];
                    }
                }
                if ($isInternational && !empty($flag)) {
                    $name = "<img height='10' src='../images/flags/tiny/" . $flag . "' alt=''/> " . $name;
                }

                if ($round === 0) {
                    $html = str_replace("[team $i]", $name, $html);
                } elseif ($move !== null) {
                    $fromPlacing = (int) $move['fromplacing'];
                    $sourceGame = intdiv($fromPlacing + 1, 2);
                    $outcome = $fromPlacing % 2 === 1 ? 'winner' : 'loser';
                    $html = str_replace("[$outcome $round/$sourceGame]", $name, $html);
                }

                if ($i % 2 === 1) {
                    $game = "&nbsp;";
                    if (isset($team['team_id'])) {
                        $results = GameHomeTeamResults($team['team_id'], $poolId);
                        foreach ($results as $res) {
                            $game .= $res['homescore'] . "-" . $res['visitorscore'];
                        }
                    }
                    $gameNumber = intdiv($i + 1, 2);
                    $html = str_replace("[game " . ($round + 1) . "/$gameNumber]", $game, $html);
                }
            }
            $round++;
        }

        //placements
        $html = str_replace("[placement]", _("Placement"), $html);
        foreach (PlayoffPlacementRanksForDisplay($roundTeams, $totalteams) as $index => $rank) {
            $i = $index + 1;
            $placement = PoolPlacementString($pool['pool_id'], $i);
            $team = PoolTeamFromStandings($pool['pool_id'], $rank);
            $gamesleft = TeamPoolGamesLeft($team['team_id'], $pool['pool_id']);

            if (count($gamesleft) == 0) {
                $placementname = "";
                if ($isInternational && !empty($team['flagfile'])) {
                    $placementname .= "<img height='10' src='../images/flags/tiny/" . $team['flagfile'] . "' alt=''/> ";
                }
                $placementname .= "<b>" . U_($placement) . "</b> " . utf8entities($team['name']) . "";
            } else {
                $placementname = U_($placement);
            }
            $html = str_replace("[placement $i]", $placementname, $html);
        }
        $html = str_replace("<td", "<td class='pk_playoff_td1' ", $html);
        $html .= "</div>";
        echo $html;
    }
}

CloseConnection();
?>
</body>

</html>
