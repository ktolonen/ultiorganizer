<?php

/*
<!--
[CLASSIFICATION]
category=database
type=generator
format=json
security=superadmin
customization=all

[DESCRIPTION]
title = "Schedule data export"
description = "Download event data for schedule creation."
-->
*/
require_once __DIR__ . '/auth.php';
pluginRequireAdmin(__FILE__);

if (!isSuperAdmin()) {
    http_response_code(403);
    exit('Insufficient user rights');
}

require_once __DIR__ . '/../lib/season.functions.php';
require_once __DIR__ . '/../lib/series.functions.php';
require_once __DIR__ . '/../lib/pool.functions.php';
require_once __DIR__ . '/../lib/game.functions.php';

if (isset($_GET['export'])) {
    $seasonId = $_GET['season'] ?? '';
    if (!is_string($seasonId) || !SeasonExists($seasonId)) {
        http_response_code(404);
        exit('Event not found');
    }

    $event = SeasonInfo($seasonId);
    $data = [
        'version' => 1,
        'event' => $event,
        'divisions' => [],
        'reservations' => SeasonReservations($seasonId),
        'games' => [],
    ];

    foreach (SeasonSeries($seasonId) as $division) {
        $seriesId = $division['series_id'];
        $division['teams'] = SeriesTeams($seriesId, true);
        $division['enrolledTeams'] = [];
        foreach (SeriesEnrolledTeams($seriesId) as $entry) {
            $division['enrolledTeams'][] = array_intersect_key($entry, array_flip([
                'id', 'name', 'clubname', 'series', 'status', 'countryname',
            ]));
        }
        $division['pools'] = [];
        foreach (SeriesPools($seriesId) as $pool) {
            $poolId = $pool['pool_id'];
            $pool = PoolInfo($poolId);
            $pool['entries'] = PoolTeams($poolId, 'seed');
            $pool['advancement'] = PoolMovingsToPool($poolId);
            $pool['carryoverGames'] = array_column(PoolMovedGames($poolId), 'game_id');
            $division['pools'][] = $pool;
        }
        $data['divisions'][] = $division;
    }

    foreach (SeasonAllGames($seasonId) as $game) {
        $info = GameInfo($game['game_id']);
        $record = array_intersect_key($game, array_flip([
            'game_id', 'hometeam', 'visitorteam', 'homescore', 'visitorscore',
            'reservation', 'time', 'valid', 'respteam', 'isongoing',
            'scheduling_name_home', 'scheduling_name_visitor', 'name',
            'timeslot', 'hasstarted', 'forfeit',
        ]));
        $record['pool'] = $info['pool'];
        $record['homePlaceholder'] = $info['phometeamname'];
        $record['visitorPlaceholder'] = $info['pvisitorteamname'];
        $record['gameName'] = $info['gamename'];
        $record['effectiveTimeslot'] = $game['timeslot'] ?: $info['timeslot'];
        $data['games'][] = $record;
    }

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="schedule-data.json"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $json . "\n";
    exit();
}

$html = "<form method='get'>";
$html .= "<input type='hidden' name='view' value='plugins/export_schedule'/>";
$html .= "<p><label for='schedule-event'>Event</label> ";
$html .= "<select id='schedule-event' name='season' required>";
foreach (Seasons() as $event) {
    $html .= "<option value='" . utf8entities($event['season_id']) . "'>"
        . utf8entities($event['name']) . "</option>";
}
$html .= "</select></p>";
$html .= "<p><button class='button' type='submit' name='export' value='1'>Download JSON</button></p>";
$html .= "</form>";
showPage('Schedule data export', $html);
