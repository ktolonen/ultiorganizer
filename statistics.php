<?php

require_once __DIR__ . '/lib/view.guard.php';
requireRoutedView('statistics');

include_once 'lib/common.functions.php';
include_once 'lib/season.functions.php';
include_once 'lib/team.functions.php';
include_once 'lib/statistical.functions.php';

$title = _("Statistics");
$html = "";
$list = "teamstandings";
$sort = "";

if (iget("list")) {
    $list = iget("list");
}
if (iget("sort")) {
    $sort = iget("sort");
}

//content
$menutabs[_("Standings")] = "?view=statistics&list=teamstandings";
$menutabs[_("Spirit Standings")] = "?view=statistics&list=spiritstandings";
$menutabs[_("Scoring leaders")] = "?view=statistics&list=playerscoreboard";
$menutabs[_("All-time scoring leaders")] = "?view=statistics&list=playerscoresall";
$menutabs[_("All-time scoring pairs")] = "?view=statistics&list=playerpairsall";
$menutabs[_("Marathon")] = "?view=statistics&list=marathon";
$html .= pageMenu($menutabs, "", false);

if ($list == "teamstandings") {
    $html .= "<h1>" . _("Team Standings") . "</h1>\n";
    $seasontypes = SeasonTypes();
    $serietypes = SeriesTypes();
    $countall = 0;

    foreach ($seasontypes as $seasontype) {
        $seasons = SeasonsByType($seasontype);
        if (count($seasons) < 1) {
            continue;
        }
        $html .= "<h2>" . U_($seasontype) . "</h2>\n";

        foreach ($serietypes as $seriestype) {
            $serstats = SeriesStatisticsByType($seriestype, $seasontype);
            if (count($serstats) < 1) {
                continue;
            }
            $html .= "<h3>" . U_($seriestype) . "</h3>\n";
            $html .= "<table style='width:100%' border='1'><tr>
				<th>" . _("Event") . "</th><th>" . _("Gold") . "</th><th>" . _("Silver") . "</th><th>" . _("Bronze") . "</th></tr>\n";

            foreach ($seasons as $season) {
                $standings = TeamStandings($season['season_id'], $seriestype);
                $standings = array_values(array_filter($standings, function ($row) {
                    return (int) $row['standing'] !== 0;
                }));
                if (!count($standings)) {
                    continue;
                }
                ++$countall;
                $html .= "<tr>";
                $html .= "<td style='width:16%'><a href='?view=teams&amp;season=" . urlencode($season['season_id']) .
                  "&amp;list=bystandings'>" . utf8entities(U_($season['name'])) . "</a></td>";

                for ($i = 0; $i < 3; $i++) {
                    $html .= "<td style='width:28%'>";
                    if (isset($standings[$i])) {
                        if (intval($standings[$i]['country']) > 0) {
                            $html .= "&nbsp;<img height='10' src='images/flags/tiny/" . $standings[$i]['flagfile'] . "' alt=''/>&nbsp;";
                        }
                        $html .= "<a href='?view=teamcard&amp;team=" . $standings[$i]['team_id'] . "'>" . utf8entities($standings[$i]['teamname']) . "</a>";
                    }
                    $html .= "</td>";
                }
                $html .= "</tr>\n";
            }
            $html .= "</table>\n";
        }
    }
    if ($countall == 0) {
        $html .= "<p>" . _("Event statistics have not yet been computed") . "</p>";
    }
} elseif ($list == "playerscoreboard") {
    $html .= "<h1>" . _("Scoring leaders") . "</h1>\n";
    $seasontypes = SeasonTypes();
    $serietypes = SeriesTypes();

    foreach ($seasontypes as $seasontype) {
        $seasons = SeasonsByType($seasontype);
        if (count($seasons) < 1) {
            continue;
        }
        $html .= "<h2>" . U_($seasontype) . "</h2>\n";

        foreach ($serietypes as $seriestype) {
            $serstats = SeriesStatisticsByType($seriestype, $seasontype);
            if (count($serstats) < 1) {
                continue;
            }
            $html .= "<h3>" . U_($seriestype) . "</h3>\n";
            $html .= "<table border='1' width='100%'>";
            $html .= ColumnLegend(['assists', 'goals', 'total']);
            $html .= "<tr><th>" . _("Event") . "</th><th>" . _("First") . "</th>";
            $html .= "<th>" . _("Second") . "</th><th>" . _("Third") . "</th></tr>\n";

            foreach ($seasons as $season) {
                $scores = AlltimeScoreboard($season['season_id'], $seriestype);
                if (!count($scores)) {
                    continue;
                }
                $html .= "<tr>";
                $html .= "<td style='width:16%%'><a href='?view=scorestatus&series=" . $scores[0]['series'] . "'>" . utf8entities(U_($season['name'])) . "</a></td>";

                for ($i = 0; $i < count($scores) && $i < 3; $i++) {
                    $html .= "<td style='width:28%'>";
                    $html .= "<a href='?view=playercard&amp;player=" . $scores[$i]['player_id'] . "'>";
                    $html .= utf8entities($scores[$i]['firstname'] . " " . $scores[$i]['lastname']) . "</a>";
                    $html .= "<br/>";
                    //$html .= "<a href='?view=teamcard&amp;team=".$scores[$i]['team']."'>".utf8entities($scores[$i]['teamname'])."</a>";
                    $html .= utf8entities($scores[$i]['teamname']);
                    $html .= "<br/>";
                    $html .= ColumnAbbrLabel('assists') . " " . $scores[$i]['passes'];
                    $html .= " + " . ColumnAbbrLabel('goals') . " " . $scores[$i]['goals'];
                    $html .= " = " . ColumnAbbrLabel('total') . " " . $scores[$i]['total'];
                    $html .= "</td>";
                }
                $html .= "</tr>\n";
            }
            $html .= "</table>\n";
        }
    }
} elseif ($list == "playerscoresall") {
    $viewUrl = "?view=statistics&list=playerscoresall&amp;";
    $html .= "<h1>" . _("All-time scoring leaders") . "</h1>\n";
    $scores = ScoreboardAllTime(100, "", "", "", $sort);
    $html .= "<table border='1' width='100%'>";
    $html .= ColumnLegend(['games', 'assists', 'goals', 'total']);
    $html .= "<tr><th>#</th><th>" . _("Name") . "</th><th>" . _("Latest event / team") . "</th>";
    $html .= "<th class='center'><a class='thsort' href='" . $viewUrl . "sort=games'>" . ColumnAbbrLabel('games') . "</a></th>";
    $html .= "<th class='center'><a class='thsort' href='" . $viewUrl . "sort=pass'>" . ColumnAbbrLabel('assists') . "</a></th>";
    $html .= "<th class='center'><a class='thsort' href='" . $viewUrl . "sort=goal'>" . ColumnAbbrLabel('goals') . "</a></th>";
    $html .= "<th class='center'><a class='thsort' href='" . $viewUrl . "sort=total'>" . ColumnAbbrLabel('total') . "</a></th></tr>\n";
    $i = 1;
    foreach ($scores as $row) {
        $html .= "<tr>\n";
        $html .= "<td>" . $i++ . ".</td>";
        $html .= "<td>";
        $html .= "<a href='?view=playercard&amp;profile=" . $row['profile_id'] . "'>";
        $player = PlayerProfile($row['profile_id']);
        $html .= utf8entities($player['firstname'] . " " . $player['lastname']) . "</a>";
        $html .= "</td>";
        $html .= "<td>" . utf8entities(SeriesSeasonName($row['last_series'])) . " / " . utf8entities(TeamName($row['last_team'])) . "</td>";
        $html .= "<td class='center'>" . $row['gamestotal'] . "</td>";
        $html .= "<td class='center'>" . $row['passestotal'] . "</td>";
        $html .= "<td class='center'>" . $row['goalstotal'] . "</td>";
        $html .= "<td class='center'>" . $row['total'] . "</td>";
        $html .= "</tr>\n";
    }

    $html .= "</table>\n";

    $html .= "<h1 id='callahan-top-20'>" . _("Callahan TOP 20") . "</h1>\n";
    $callahanScores = ScoreboardAllTime(20, "", "", "", "callahan");
    $html .= "<table border='1' width='100%'>";
    $html .= ColumnLegend(['games', 'callahans']);
    $html .= "<tr><th>#</th><th>" . _("Name") . "</th><th>" . _("Latest event / team") . "</th>";
    $html .= "<th class='center'>" . ColumnAbbrLabel('games') . "</th>";
    $html .= "<th class='center'>" . ColumnAbbrLabel('callahans') . "</th></tr>\n";
    $i = 1;
    foreach ($callahanScores as $row) {
        if (intval($row['callahanstotal']) <= 0) {
            continue;
        }
        $html .= "<tr>\n";
        $html .= "<td>" . $i++ . ".</td>";
        $html .= "<td>";
        $html .= "<a href='?view=playercard&amp;profile=" . $row['profile_id'] . "'>";
        $player = PlayerProfile($row['profile_id']);
        $html .= utf8entities($player['firstname'] . " " . $player['lastname']) . "</a>";
        $html .= "</td>";
        $html .= "<td>" . utf8entities(SeriesSeasonName($row['last_series'])) . " / " . utf8entities(TeamName($row['last_team'])) . "</td>";
        $html .= "<td class='center'>" . $row['gamestotal'] . "</td>";
        $html .= "<td class='center'>" . $row['callahanstotal'] . "</td>";
        $html .= "</tr>\n";
    }
    $html .= "</table>\n";

    $seasontypes = SeasonTypes();
    $serietypes = SeriesTypes();


    foreach ($seasontypes as $seasontype) {
        $seasons = SeasonsByType($seasontype);
        if (count($seasons) < 1) {
            continue;
        }
        $html .= "<h2>" . U_($seasontype) . "</h2>\n";

        foreach ($serietypes as $seriestype) {
            $serstats = SeriesStatisticsByType($seriestype, $seasontype);
            if (count($serstats) < 1) {
                continue;
            }
            $html .= "<h3>" . U_($seriestype) . "</h3>\n";

            $scores = ScoreboardAllTime(30, $seasontype, $seriestype, "", $sort);
            $html .= "<table border='1' width='100%'>";
            $html .= ColumnLegend(['games', 'assists', 'goals', 'total']);
            $html .= "<tr><th>#</th><th>" . _("Name") . "</th><th>" . _("Latest event / team") . "</th>";
            $html .= "<th class='center'>" . ColumnAbbrLabel('games') . "</th>";
            $html .= "<th class='center'>" . ColumnAbbrLabel('assists') . "</th>";
            $html .= "<th class='center'>" . ColumnAbbrLabel('goals') . "</th>";
            $html .= "<th class='center'>" . ColumnAbbrLabel('total') . "</th></tr>\n";
            $i = 1;
            foreach ($scores as $row) {
                $html .= "<tr>\n";
                $html .= "<td>" . $i++ . ".</td>";
                $html .= "<td>";
                $html .= "<a href='?view=playercard&amp;profile=" . $row['profile_id'] . "'>";
                $player = PlayerProfile($row['profile_id']);
                $html .= utf8entities($player['firstname'] . " " . $player['lastname']) . "</a>";
                $html .= "</td>";
                $html .= "<td>" . utf8entities(SeriesSeasonName($row['last_series'])) . " / " . utf8entities(TeamName($row['last_team'])) . "</td>";
                $html .= "<td class='center'>" . $row['gamestotal'] . "</td>";
                $html .= "<td class='center'>" . $row['passestotal'] . "</td>";
                $html .= "<td class='center'>" . $row['goalstotal'] . "</td>";
                $html .= "<td class='center'>" . $row['total'] . "</td>";
                $html .= "</tr>\n";
            }
            $html .= "</table>\n";
        }
    }
} elseif ($list == "playerpairsall") {
    $html .= "<h1>" . _("All-time scoring pairs") . "</h1>\n";
    $pairs = ScoringPairsAllTime(100, includeGames: true);
    if (!$pairs) {
        $html .= "<p>" . _("No scoring pairs are available") . "</p>";
    } else {
        $html .= "<h2>" . _("Overall") . "</h2>\n" . ScoringPairsTable($pairs);
        $groups = [];
        foreach (ScoringPairsAllTime(30, byType: true, includeGames: true) as $row) {
            $groups[$row['season_type'] ?? ''][$row['series_type'] ?? ''][] = $row;
        }
        foreach ($groups as $eventType => $divisions) {
            $html .= "<h2>" . utf8entities($eventType === '' ? _("Not specified") : U_($eventType)) . "</h2>\n";
            foreach ($divisions as $divisionType => $rows) {
                $html .= "<h3>" . utf8entities($divisionType === '' ? _("Not specified") : U_($divisionType)) . "</h3>\n";
                $html .= ScoringPairsTable($rows);
            }
        }
    }
} elseif ($list === "marathon") {
    $html .= "<h1>" . _("Marathon") . "</h1>\n";
    $html .= "<p>" . _("Games are counted from archived event statistics.") . "</p>\n";
    $players = MarathonAllTime(100);
    if (!$players) {
        $html .= "<p>" . _("No games") . "</p>\n";
    } else {
        $renderMarathonTable = static function (array $rows): string {
            $table = "<table class='statistics-table' border='1' width='100%'>";
            $table .= ColumnLegend(['games']);
            $table .= "<tr><th>#</th><th class='left'>" . _("Name") . "</th>";
            $table .= "<th class='left'>" . _("First event / team") . "</th>";
            $table .= "<th class='left'>" . _("Latest event / team") . "</th>" . ColumnAbbrCell('games') . "</tr>\n";
            foreach ($rows as $index => $row) {
                $profileId = (int) $row['profile_id'];
                $name = utf8entities($row['player_name']);
                $table .= "<tr><td>" . ($index + 1) . ".</td>";
                $table .= "<td class='left'><a href='?view=playercard&amp;profile=$profileId'>$name</a></td>";
                foreach (['first', 'last'] as $participation) {
                    $event = utf8entities(U_($row[$participation . '_event']));
                    $team = utf8entities($row[$participation . '_team'] ?? _("Not specified"));
                    $table .= "<td class='left'>$event / $team</td>";
                }
                $table .= "<td class='center'>" . (int) $row['gamestotal'] . "</td></tr>\n";
            }
            return $table . "</table>\n";
        };

        $html .= "<h2>" . _("Overall") . "</h2>\n" . $renderMarathonTable($players);
        $groups = [];
        foreach (MarathonAllTime(30, true) as $row) {
            $groups[$row['season_type']][$row['series_type']][] = $row;
        }
        foreach ($groups as $eventType => $divisions) {
            $html .= "<h2>" . utf8entities($eventType === '' ? _("Not specified") : U_($eventType)) . "</h2>\n";
            foreach ($divisions as $divisionType => $rows) {
                $html .= "<h3>" . utf8entities($divisionType === '' ? _("Not specified") : U_($divisionType)) . "</h3>\n";
                $html .= $renderMarathonTable($rows);
            }
        }
    }
} elseif ($list == "spiritstandings") {
    $html .= "<h1>" . _("Spirit Standings") . "</h1>\n";
    $seasontypes = SeasonTypes();
    $serietypes = SeriesTypes();
    $countall = 0;

    foreach ($seasontypes as $seasontype) {
        $seasons = SeasonsByType($seasontype);
        if (count($seasons) < 1) {
            continue;
        }
        $html .= "<h2>" . U_($seasontype) . "</h2>\n";

        foreach ($serietypes as $seriestype) {
            $serstats = SeriesStatisticsByType($seriestype, $seasontype);
            if (count($serstats) < 1) {
                continue;
            }

            $rows = [];
            foreach ($seasons as $season) {
                $spirit = SeasonSpiritTopTeamsBySeriesType($season['season_id'], $seriestype, 3);
                if (!count($spirit)) {
                    continue;
                }
                $rows[] = [
                    'season' => $season,
                    'teams' => $spirit,
                ];
            }

            if (!count($rows)) {
                continue;
            }
            $html .= "<h3>" . U_($seriestype) . "</h3>\n";
            $html .= "<table style='width:100%' border='1'><tr>
				<th>" . _("Event") . "</th><th>" . _("Gold") . "</th><th>" . _("Silver") . "</th><th>" . _("Bronze") . "</th></tr>\n";

            foreach ($rows as $row) {
                ++$countall;
                $html .= "<tr>";
                $html .= "<td style='width:16%'><a href='?view=teams&amp;season=" . urlencode($row['season']['season_id']) .
                  "&amp;list=byspirit'>" . utf8entities(U_($row['season']['name'])) . "</a></td>";

                $teams = $row['teams'];
                for ($i = 0; $i < count($teams) && $i < 3; $i++) {
                    $html .= "<td style='width:28%'>";
                    if (intval($teams[$i]['country']) > 0) {
                        $html .= "&nbsp;<img height='10' src='images/flags/tiny/" . $teams[$i]['flagfile'] . "' alt=''/>&nbsp;";
                    }
                    $html .= "<a href='?view=teamcard&amp;team=" . $teams[$i]['team_id'] . "'>" . utf8entities($teams[$i]['teamname']) . "</a></td>";
                }
                $html .= "</tr>\n";
            }
            $html .= "</table>\n";
        }
    }

    if ($countall == 0) {
        $html .= "<p>" . _("Event statistics have not yet been computed") . "</p>";
    }
}

showPage($title, $html);
