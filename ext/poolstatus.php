<?php
include_once __DIR__ . '/localization.php';
include_once __DIR__ . '/../lib/common.functions.php';
include_once __DIR__ . '/../lib/season.functions.php';
include_once __DIR__ . '/../lib/series.functions.php';
include_once __DIR__ . '/../lib/team.functions.php';
include_once __DIR__ . '/../lib/game.functions.php';
include_once __DIR__ . '/../lib/pool.functions.php';

$poolId = intval(iget("pool"));
$poolinfo = PoolInfo($poolId);
if ($poolinfo) {
    $seasonId = $poolinfo['season'];
    RequireSeasonPublicExternal($seasonId);
}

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
if (!$poolinfo) {
    echo "<p>" . _("Invalid pool.") . "</p>";
    CloseConnection();
    return;
}

$seasonId = $poolinfo['season'];
$seasoninfo = SeasonInfo($seasonId);
$isInternational = !empty($seasoninfo) && !empty($seasoninfo['isinternational']);

if ($poolinfo['type'] == 1) {
    $columns = ['games', 'wins', 'losses', 'goalsfor', 'goalsagainst', 'goalsdiff'];
    echo "<table class='pk_table'>\n";
    echo ColumnLegend($columns);
    echo "<tr><th class='pk_ser_th'>#</th><th class='pk_ser_th'>" . _("Team") . "</th>";
    foreach ($columns as $column) {
        echo ColumnAbbrCell($column, null, 'pk_ser_th');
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
} elseif ($poolinfo['type'] == 2) {
    echo EmbeddedPlayoffTree($poolinfo, $isInternational);
}

CloseConnection();
?>
</body>

</html>
