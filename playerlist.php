<?php

require_once __DIR__ . '/lib/view.guard.php';
requireRoutedView('playerlist');

include_once 'lib/team.functions.php';
include_once 'lib/common.functions.php';
include_once 'lib/season.functions.php';
include_once 'lib/series.functions.php';
include_once 'lib/player.functions.php';
include_once 'lib/statistical.functions.php';

$teamId = intval(iget("team"));
$teaminfo = TeamInfo($teamId);

$html = "";

if (!$teaminfo) {
    $title = _("Roster");
    $html .= "<h1>" . _("Team not found") . "</h1>";
    showPage($title, $html);
    return;
}

$title = _("Roster") . ": " . utf8entities($teaminfo['name']);

$players = TeamPlayerList($teamId);

$html .= "<h1 id='roster-heading'>" . _("Roster") . "</h1>\n";
$html .= "<h2>" . utf8entities($teaminfo['name']) . " (" . utf8entities(U_($teaminfo['seriesname'])) . ")</h2>\n";

$html .= "<div class='roster-scroll' role='region' aria-labelledby='roster-heading' tabindex='0'>\n";
$html .= "<table class='roster-table' cellpadding='2'>\n";
$html .= ColumnLegend(['assists', 'goals', 'total', 'avg', 'callahans', 'wins']);
$avg = ColumnAbbrLabel('avg');
$html .= "<tr><th>" . _("Name") . "</th>
	<th class='center'>" . _("Events") . "</th>
	<th class='center'>" . _("Games") . "</th>
	<th class='center'>" . _("Assists") . "</th>
	<th class='center'>" . _("Goals") . "</th>
	<th class='center'>" . ColumnAbbrLabel('total') . "</th>\n";
foreach (['assists', 'goals', 'total'] as $column) {
    $html .= "<th class='center'>" . ColumnAbbrLabel($column) . " " . $avg . "</th>";
}
$html .= ColumnAbbrCell('callahans') . ColumnAbbrCell('wins') . "<th class='center'>" . _("Win-%") . "</th></tr>\n";

$stats = [];
$totals = ['seasons' => 0, 'played' => 0, 'passes' => 0, 'goals' => 0, 'total' => 0, 'callahans' => 0, 'wins' => 0];
foreach ($players as $player) {
    $playerinfo = PlayerInfo($player['player_id']);
    if (!$playerinfo) {
        continue;
    }
    $playerStat = $totals + [
        'name' => $playerinfo['firstname'] . " " . $playerinfo['lastname'],
        'id' => $player['player_id'],
        'profile' => !empty($playerinfo['profile_id']),
    ];
    $playerSeasons = $playerStat['profile'] ? PlayerStatistics($playerinfo['profile_id']) : [];

    foreach ($playerSeasons as $season) {
        if (!CanAccessSeason($season['season'])) {
            continue;
        }
        $playerStat['played'] += $season['games'];
        $playerStat['passes'] += $season['passes'];
        $playerStat['goals'] += $season['goals'];
        $playerStat['callahans'] += $season['callahans'];
        $playerStat['wins'] += $season['wins'];
        $playerStat['seasons']++;
    }
    $playerStat['total'] = $playerStat['passes'] + $playerStat['goals'];
    $stats[] = $playerStat;
}
mergesort($stats, function ($b, $a) {
    return strcmp($b['name'], $a['name']);
});
$renderStatCells = static function (array $stat): string {
    $games = $stat['played'];
    $cells = [
        $stat['seasons'],
        $games,
        $stat['passes'],
        $stat['goals'],
        $stat['total'],
        number_format(SafeDivide($stat['passes'], $games), 2),
        number_format(SafeDivide($stat['goals'], $games), 2),
        number_format(SafeDivide($stat['total'], $games), 2),
        $stat['callahans'],
        $stat['wins'],
        number_format(SafeDivide($stat['wins'], $games) * 100, 1) . "%",
    ];
    return "<td class='center'>" . implode("</td><td class='center'>", $cells) . "</td>";
};

foreach ($stats as $player) {
    $name = utf8entities($player['name']);
    if ($player['profile']) {
        $name = "<a href='?view=playercard&amp;series=0&amp;player=" . $player['id'] . "'>" . $name . "</a>";
    }
    $html .= "<tr><td>" . $name . "</td>" . $renderStatCells($player) . "</tr>\n";
    foreach (array_keys($totals) as $key) {
        $totals[$key] += $player[$key];
    }
}
if ($totals['seasons']) {
    $html .= "<tfoot><tr><td></td>" . $renderStatCells($totals) . "</tr></tfoot>\n";
}
$html .= "</table>\n</div>\n";

showPage($title, $html);
