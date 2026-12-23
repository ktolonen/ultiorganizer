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
        echo "<div style='width:95%'>" . EmbeddedPlayoffTree($poolinfo, $isInternational) . "</div>";
    }
}

CloseConnection();
?>
</body>

</html>
