<?php

require_once __DIR__ . '/include_only.guard.php';
denyDirectLibAccess(__FILE__);

require_once __DIR__ . '/cache.functions.php';
require_once __DIR__ . '/season.functions.php';
require_once __DIR__ . '/standings.functions.php';
require_once __DIR__ . '/player.functions.php';
require_once __DIR__ . '/series.functions.php';
require_once __DIR__ . '/spirit.functions.php';
require_once __DIR__ . '/debug.functions.php';

function IsSeasonStatsCalculated($season)
{
    $query = sprintf(
        "SELECT 1 FROM uo_season_stats WHERE season='%s' LIMIT 1",
        DBEscapeString($season),
    );
    return DBQueryToValue($query) !== null;
}

function IsStatsDataAvailable()
{
    return CacheRemember('stats_data_available', 'default', function () {
        return DBQueryToValue("SELECT 1 FROM uo_season_stats LIMIT 1");
    });
}

function DeleteSeasonStats($season)
{
    if (isSeasonAdmin($season)) {
        $season_safe = DBEscapeString($season);
        DBQuery(sprintf("DELETE FROM uo_season_stats WHERE season='%s'", $season_safe));
        DBQuery(sprintf("DELETE FROM uo_series_stats WHERE season='%s'", $season_safe));
        DBQuery(sprintf("DELETE FROM uo_team_stats WHERE season='%s'", $season_safe));
        DBQuery(sprintf("DELETE FROM uo_team_spirit_stats WHERE season='%s'", $season_safe));
        DBQuery(sprintf("DELETE FROM uo_player_stats WHERE season='%s'", $season_safe));
        CacheForgetNamespace('stats_data_available');
    } else {
        die('Insufficient rights to archive season');
    }
}

function SeriesStatistics($season)
{
    $query = sprintf(
        "SELECT ss.*, ser.name AS seriesname FROM uo_series_stats ss 
		LEFT JOIN uo_series ser ON(ser.series_id=ss.series_id)
		WHERE ss.season='%s'
		ORDER BY ss.season, ss.series_id",
        DBEscapeString($season),
    );
    return DBQueryToArray($query);
}

function SeriesStatisticsByType($seriestype, $seasontype)
{
    $query = sprintf(
        "SELECT ss.*, ser.name AS seriesname FROM uo_series_stats ss 
		LEFT JOIN uo_series ser ON(ser.series_id=ss.series_id)
		LEFT JOIN uo_season se ON(ss.season=se.season_id)
		WHERE ser.type='%s' AND se.type='%s'
		ORDER BY ss.season, ss.series_id",
        DBEscapeString($seriestype),
        DBEscapeString($seasontype),
    );
    return DBQueryToArray($query);
}

function ALLSeriesStatistics()
{
    $query = sprintf("SELECT ss.*, ser.name AS seriesname, 
		ser.type AS seriestype, s.name AS seasonname, s.type AS seasontype 
		FROM uo_series_stats ss 
		LEFT JOIN uo_series ser ON(ser.series_id=ss.series_id)
		LEFT JOIN uo_season s ON(ser.season=s.season_id)
		ORDER BY ser.type, s.type, ss.series_id");
    return DBQueryToArray($query);
}

function SeasonStatistics($season)
{
    $query = sprintf(
        "SELECT ss.*, s.name AS seasonname, s.type AS seasontype 
		FROM uo_season_stats ss 
		LEFT JOIN uo_season s ON(s.season_id=ss.season)
		WHERE ss.season='%s'
		ORDER BY ss.season",
        DBEscapeString($season),
    );
    return DBQueryToRow($query);
}

function AllSeasonStatistics()
{
    $query = sprintf("SELECT ss.*, s.name AS seasonname, s.type AS seasontype 
		FROM uo_season_stats ss 
		LEFT JOIN uo_season s ON(s.season_id=ss.season)
		ORDER BY s.type, s.name");
    return DBQueryToArray($query);
}

function SeasonTeamStatistics($season)
{
    $query = sprintf(
        "SELECT ts.*, ser.name AS seriesname, t.name AS teamname,
		s.name AS seasonname, s.type AS seasontype, ser.type AS seriestype 
		FROM uo_team_stats ts 
		LEFT JOIN uo_series ser ON(ser.series_id=ts.series)
		LEFT JOIN uo_season s ON(s.season_id=ts.season)
		LEFT JOIN uo_team t ON(t.team_id=ts.team_id)
		WHERE ts.season='%s'
		ORDER BY ts.series,(ts.standing=0),ts.standing",
        DBEscapeString($season),
    );
    return DBQueryToArray($query);
}

function TeamStatistics($team)
{
    $query = sprintf(
        "SELECT ts.*, ser.name AS seriesname, t.name AS teamname,
		s.name AS seasonname, s.type AS seasontype, ser.type AS seriestype
		FROM uo_team_stats ts 
		LEFT JOIN uo_series ser ON(ser.series_id=ts.series)
		LEFT JOIN uo_season s ON(s.season_id=ts.season)
		LEFT JOIN uo_team t ON(t.team_id=ts.team_id)
		WHERE ts.team_id='%s'
		ORDER BY ts.series,(ts.standing=0),ts.standing",
        DBEscapeString($team),
    );
    return DBQueryToArray($query);
}

function TeamStandings($season, $seriestype)
{
    $query = sprintf(
        "SELECT ts.*, ser.name AS seriesname, t.name AS teamname,
		s.name AS seasonname, s.type AS seasontype, ser.type AS seriestype,
		t.country, c.flagfile
		FROM uo_team_stats ts 
		LEFT JOIN uo_series ser ON(ser.series_id=ts.series)
		LEFT JOIN uo_season s ON(s.season_id=ts.season)
		LEFT JOIN uo_team t ON(t.team_id=ts.team_id)
		LEFT JOIN uo_country c ON(t.country=c.country_id)
		WHERE ts.season='%s' AND ser.type='%s'
		ORDER BY ts.series,(ts.standing=0),ts.standing",
        DBEscapeString($season),
        DBEscapeString($seriestype),
    );
    return DBQueryToArray($query);
}

function TeamStatisticsByName($teamname, $seriestype)
{
    $query = sprintf(
        "SELECT ts.*, ser.name AS seriesname, t.name AS teamname,
		s.name AS seasonname, s.type AS seasontype, ser.type AS seriestype
		FROM uo_team_stats ts 
		LEFT JOIN uo_series ser ON(ser.series_id=ts.series)
		LEFT JOIN uo_season s ON(s.season_id=ts.season)
		LEFT JOIN uo_team t ON(t.team_id=ts.team_id)
		WHERE t.name='%s' AND ser.type='%s' AND ts.season IN (%s)
		ORDER BY s.starttime DESC, ts.series,(ts.standing=0),ts.standing",
        DBEscapeString($teamname),
        DBEscapeString($seriestype),
        AccessibleSeasonIdListSql(),
    );
    return DBQueryToArray($query);
}

function PlayerStatistics($profile_id)
{
    $query = sprintf(
        "SELECT ps.*, ser.name AS seriesname, t.name AS teamname,
		s.name AS seasonname, s.type AS seasontype, ser.type AS seriestype
		FROM uo_player_stats ps 
		LEFT JOIN uo_series ser ON(ser.series_id=ps.series)
		LEFT JOIN uo_season s ON(s.season_id=ps.season)
		LEFT JOIN uo_team t ON(t.team_id=ps.team)
		WHERE ps.profile_id='%s'
		ORDER BY s.starttime DESC, ps.season,ps.series",
        DBEscapeString($profile_id),
    );
    return DBQueryToArray($query);
}

function AlltimeScoreboard($season, $seriestype)
{
    $query = sprintf(
        "SELECT ps.*, ser.name AS seriesname, t.name AS teamname,
		(COALESCE(ps.goals,0) + COALESCE(ps.passes,0)) AS total,
		p.firstname, p.lastname,
		s.name AS seasonname, s.type AS seasontype, ser.type AS seriestype
		FROM uo_player_stats ps 
		LEFT JOIN uo_series ser ON(ser.series_id=ps.series)
		LEFT JOIN uo_season s ON(s.season_id=ps.season)
		LEFT JOIN uo_team t ON(t.team_id=ps.team)
		LEFT JOIN uo_player p ON(p.player_id=ps.player_id)
		WHERE ps.season='%s' AND ser.type='%s'
		ORDER BY total DESC, ps.games ASC, lastname ASC LIMIT 5",
        DBEscapeString($season),
        DBEscapeString($seriestype),
    );
    return DBQueryToArray($query);
}

/** Qualifying goals for live team cards and the event statistics calculation. */
function ScoringPairGoalsSql(bool $roster): string
{
    $players = $roster ? 'uo_player' : 'uo_player_stats';
    $query = "FROM uo_goal goal
        INNER JOIN uo_game g ON g.game_id = goal.game
        INNER JOIN $players a ON a.player_id = goal.assist
        INNER JOIN $players b ON b.player_id = goal.scorer AND b.team = a.team
        INNER JOIN uo_team t ON t.team_id = a.team
        INNER JOIN uo_series ser ON ser.series_id = t.series
        INNER JOIN uo_season se ON se.season_id = ser.season
        INNER JOIN uo_played pa ON pa.game = goal.game AND pa.player = goal.assist
        INNER JOIN uo_played pb ON pb.game = goal.game AND pb.player = goal.scorer
        WHERE g.hasstarted > 0 AND g.isongoing = 0
        AND goal.iscallahan = 0 AND goal.assist <> goal.scorer
        AND a.team = IF(goal.ishomegoal, g.hometeam, g.visitorteam)
        AND EXISTS (SELECT 1 FROM uo_game_pool gp
            INNER JOIN uo_pool pool ON pool.pool_id = gp.pool
            WHERE gp.game = g.game_id AND gp.timetable = 1 AND pool.series = ser.series_id)";
    if ($roster) {
        return $query . " AND (a.profile_id IS NULL OR b.profile_id IS NULL OR a.profile_id <> b.profile_id)";
    }
    return $query . " AND a.profile_id > 0 AND b.profile_id > 0 AND a.profile_id <> b.profile_id
        AND a.season = ser.season AND b.season = ser.season";
}

/** One row per assist direction and event roster pair. The upgrade backfills all archived events. */
function ScoringPairSnapshotSql(?string $season = null): string
{
    $query = "SELECT goal.assist, goal.scorer, COUNT(*), MAX(COALESCE(g.time, se.starttime)),
            SUBSTRING_INDEX(GROUP_CONCAT(g.game_id ORDER BY COALESCE(g.time, se.starttime) DESC, g.game_id DESC), ',', 1)
        " . ScoringPairGoalsSql(false);
    if ($season !== null) {
        $query .= sprintf(" AND a.season='%s'", DBEscapeString($season));
    }
    return $query . " GROUP BY goal.assist, goal.scorer";
}

/** Count both directions across archived profiles or live event roster entries. */
function ScoringPairCountsSql(array $teamIds, bool $byType, bool $roster): string
{
    $id = $roster ? 'player_id' : 'profile_id';
    $weight = $roster ? '1' : 'pair.connections';
    $types = $byType ? ', se.type AS season_type, ser.type AS series_type' : '';
    $query = "SELECT LEAST(a.$id, b.$id) AS a_id, GREATEST(a.$id, b.$id) AS b_id,
            SUM(IF(a.$id < b.$id, $weight, 0)) AS a_to_b,
            SUM(IF(a.$id > b.$id, $weight, 0)) AS b_to_a, SUM($weight) AS total$types ";
    if ($roster) {
        $query .= ScoringPairGoalsSql(true);
    } else {
        $query .= ", SUBSTRING_INDEX(GROUP_CONCAT(a.team
                ORDER BY pair.last_time DESC, pair.last_game DESC), ',', 1) AS last_team
            FROM uo_scoring_pair_stats pair
            INNER JOIN uo_player_stats a ON a.player_id = pair.assist
            INNER JOIN uo_player_stats b ON b.player_id = pair.scorer AND b.team = a.team
            INNER JOIN uo_series ser ON ser.series_id = a.series
            INNER JOIN uo_season se ON se.season_id = a.season
            WHERE a.profile_id <> b.profile_id AND b.season = a.season";
    }
    $query .= " AND se.season_id IN (" . AccessibleSeasonIdListSql() . ")";
    if ($teamIds) {
        $query .= " AND a.team IN (" . implode(',', array_map('intval', $teamIds)) . ")";
    }
    return $query . " GROUP BY a_id, b_id" . ($byType ? ", se.type, ser.type" : "");
}

/** Put the more frequent assister first, retaining ID order when the counts are tied. */
function ScoringPairByAssists(array $pair): array
{
    if ($pair['b_to_a'] > $pair['a_to_b']) {
        [$pair['a_to_b'], $pair['b_to_a']] = [$pair['b_to_a'], $pair['a_to_b']];
        [$pair['a_id'], $pair['b_id']] = [$pair['b_id'], $pair['a_id']];
        [$pair['a_name'], $pair['b_name']] = [$pair['b_name'], $pair['a_name']];
        if (array_key_exists('a_profile', $pair)) {
            [$pair['a_profile'], $pair['b_profile']] = [$pair['b_profile'], $pair['a_profile']];
        }
    }
    return $pair;
}

/** Count completed games where both members of a ranked pair played for the same team. */
function ScoringPairSharedGamesSql(bool $roster, array $teamIds = [], bool $byType = false): string
{
    $players = $roster ? 'uo_player' : 'uo_player_stats';
    $id = $roster ? 'player_id' : 'profile_id';
    $series = $roster ? 'shared_team.series' : 'first_player.series';
    $season = $roster ? 'shared_division.season' : 'first_player.season';
    $sameSeason = $roster ? '' : 'AND second_player.season = first_player.season';
    $scope = '';
    if (!$roster) {
        $scope = " AND first_player.season IN (" . AccessibleSeasonIdListSql() . ")";
        if ($teamIds) {
            $scope .= " AND first_player.team IN (" . implode(',', array_map('intval', $teamIds)) . ")";
        }
        if ($byType) {
            $scope .= " AND shared_event.type <=> pairs.season_type AND shared_division.type <=> pairs.series_type";
        }
    }

    // Match archived teammates before expanding their game rosters.
    $select = $roster ? 'SELECT' : 'SELECT STRAIGHT_JOIN';
    return "$select COUNT(DISTINCT first_roster.game)
        FROM $players first_player
        INNER JOIN uo_team shared_team ON shared_team.team_id = first_player.team
        INNER JOIN uo_series shared_division ON shared_division.series_id = $series
        INNER JOIN uo_season shared_event ON shared_event.season_id = $season
        INNER JOIN $players second_player ON second_player.team = first_player.team
            AND second_player.$id = pairs.b_id $sameSeason
        INNER JOIN uo_played first_roster ON first_roster.player = first_player.player_id
        INNER JOIN uo_played second_roster ON second_roster.player = second_player.player_id
            AND second_roster.game = first_roster.game
        INNER JOIN uo_game g ON g.game_id = first_roster.game
        WHERE first_player.$id = pairs.a_id AND g.hasstarted > 0 AND g.isongoing = 0 AND g.forfeit = 0
        AND first_player.team IN (g.hometeam, g.visitorteam)
        AND EXISTS (SELECT 1 FROM uo_game_pool gp
            INNER JOIN uo_pool pool ON pool.pool_id = gp.pool
            WHERE gp.game = g.game_id AND gp.timetable = 1 AND pool.series = shared_division.series_id)
        $scope";
}

/** Rank profile pairs across the selected teams, optionally within each event and division type. */
function ScoringPairsAllTime(int $limit, array $teamIds = [], bool $byType = false, bool $includeGames = false): array
{
    if ($limit < 1) {
        return [];
    }
    $counts = ScoringPairCountsSql($teamIds, $byType, false);
    $order = "total DESC, a_id, b_id";
    if ($byType) {
        $ranked = "SELECT counts.*, ROW_NUMBER() OVER (
            PARTITION BY season_type, series_type ORDER BY $order) AS pair_rank
            FROM ($counts) counts";
        $selection = "WHERE pairs.pair_rank <= $limit ORDER BY season_type, series_type, pair_rank";
    } else {
        $ranked = "$counts ORDER BY $order LIMIT $limit";
        $selection = "ORDER BY $order";
    }
    $gameColumn = $includeGames ? ", (" . ScoringPairSharedGamesSql(false, $teamIds, $byType) . ") AS shared_games" : "";
    // Start with the top-ranked pairs, including when ranks are partitioned by type.
    $rows = DBQueryToArray("SELECT STRAIGHT_JOIN pairs.*$gameColumn, se.name AS event_name, t.name AS team_name,
            COALESCE(NULLIF(TRIM(CONCAT_WS(' ', a.firstname, a.lastname)), ''), CONCAT('#', a.profile_id)) AS a_name,
            COALESCE(NULLIF(TRIM(CONCAT_WS(' ', b.firstname, b.lastname)), ''), CONCAT('#', b.profile_id)) AS b_name
        FROM ($ranked) pairs
        INNER JOIN uo_player_profile a ON a.profile_id = pairs.a_id
        INNER JOIN uo_player_profile b ON b.profile_id = pairs.b_id
        INNER JOIN uo_team t ON t.team_id = pairs.last_team
        INNER JOIN uo_series ser ON ser.series_id = t.series
        INNER JOIN uo_season se ON se.season_id = ser.season
        $selection");
    return array_map('ScoringPairByAssists', $rows);
}

/** Include event roster players even when they have no profile or archived statistics. */
function TeamScoringPairs(int $teamId): array
{
    $counts = ScoringPairCountsSql([$teamId], false, true);
    $sharedGames = ScoringPairSharedGamesSql(true);
    $rows = DBQueryToArray("SELECT pairs.*, ($sharedGames) AS shared_games, a.profile_id AS a_profile, b.profile_id AS b_profile,
            TRIM(CONCAT_WS(' ', a.firstname, a.lastname)) AS a_name,
            TRIM(CONCAT_WS(' ', b.firstname, b.lastname)) AS b_name
        FROM ($counts) pairs
        INNER JOIN uo_player a ON a.player_id = pairs.a_id
        INNER JOIN uo_player b ON b.player_id = pairs.b_id
        ORDER BY total DESC, a_id, b_id");
    return array_map('ScoringPairByAssists', $rows);
}

function ScoreboardAllTime($limit, $seasontype = "", $seriestype = "", $club = "", $sorting = "")
{

    // The latest division and team come from one row, the most recent event by
    // start time, so they always belong together.
    $query = "SELECT ps.profile_id,
			SUM(ps.goals) as goalstotal, SUM(passes) as passestotal, SUM(ps.callahans) as callahanstotal,
			SUM(ps.games) as gamestotal,
			SUBSTRING_INDEX(GROUP_CONCAT(CONCAT(ser.series_id, ':', t.team_id)
				ORDER BY s.starttime DESC, ser.series_id DESC, t.team_id DESC), ',', 1) AS last_participation,
			SUM(COALESCE(ps.goals,0) + COALESCE(ps.passes,0)) AS total
			FROM uo_player_stats ps 
			LEFT JOIN uo_series ser ON(ser.series_id=ps.series)
			LEFT JOIN uo_season s ON(s.season_id=ps.season)
			LEFT JOIN uo_team t ON(t.team_id=ps.team)
			LEFT JOIN uo_player p ON(p.player_id=ps.player_id)
			LEFT JOIN uo_player_profile pp ON(pp.profile_id=ps.profile_id) ";

    $query .= "WHERE ps.season IN (" . AccessibleSeasonIdListSql() . ") ";

    if (!empty($seasontype) && !empty($seriestype)) {
        $query .= sprintf(
            "AND s.type='%s' AND ser.type='%s' ",
            DBEscapeString($seasontype),
            DBEscapeString($seriestype),
        );
    } elseif (!empty($seasontype)) {
        $query .= sprintf(
            "AND s.type='%s' ",
            DBEscapeString($seasontype),
        );
    } elseif (!empty($seriestype)) {
        $query .= sprintf(
            "AND ser.type='%s' ",
            DBEscapeString($seriestype),
        );
    } elseif (!empty($club)) {
        $query .= sprintf(
            "AND t.team_id IN %s ",
            $club,
        );
        debugMsg($query);
    }

    $query .= sprintf("GROUP BY ps.profile_id ");

    switch ($sorting) {
        case "total":
            $query .= "ORDER BY total DESC, gamestotal ASC, ps.profile_id ASC ";
            break;

        case "goal":
            $query .= "ORDER BY goalstotal DESC, gamestotal ASC, ps.profile_id ASC ";
            break;

        case "pass":
            $query .= "ORDER BY passestotal DESC, gamestotal ASC, ps.profile_id ASC ";
            break;

        case "callahan":
            $query .= "ORDER BY callahanstotal DESC, gamestotal ASC, ps.profile_id ASC ";
            break;

        case "games":
            $query .= "ORDER BY gamestotal DESC, gamestotal ASC, ps.profile_id ASC ";
            break;

        default:
            $query .= "ORDER BY total DESC, gamestotal ASC, ps.profile_id ASC ";
            break;
    }
    $query .= sprintf(" LIMIT %d", (int) $limit);

    $rows = DBQueryToArray($query);
    foreach ($rows as &$row) {
        $parts = explode(':', (string) $row['last_participation']);
        $row['last_series'] = $parts[0] !== '' ? $parts[0] : null;
        $row['last_team'] = $parts[1] ?? null;
        unset($row['last_participation']);
    }
    unset($row);
    return $rows;
}

/** Rank archived game appearances overall or within each event and division type. */
function MarathonAllTime(int $limit, bool $byType = false): array
{
    $types = $byType ? ", COALESCE(s.type, '') AS season_type, COALESCE(ser.type, '') AS series_type" : "";
    $group = $byType ? ", season_type, series_type" : "";
    $counts = "SELECT ps.profile_id, SUM(ps.games) AS gamestotal,
            SUBSTRING_INDEX(GROUP_CONCAT(ps.player_id ORDER BY s.starttime IS NULL, s.starttime,
                ps.series, ps.team, ps.player_id), ',', 1) AS first_player,
            SUBSTRING_INDEX(GROUP_CONCAT(ps.player_id ORDER BY s.starttime IS NULL, s.starttime DESC,
                ps.series DESC, ps.team DESC, ps.player_id DESC), ',', 1) AS last_player
            $types
        FROM uo_player_stats ps
        INNER JOIN uo_season s ON s.season_id = ps.season
        LEFT JOIN uo_series ser ON ser.series_id = ps.series
        WHERE ps.games > 0 AND ps.season IN (" . AccessibleSeasonIdListSql() . ")
        GROUP BY ps.profile_id$group";
    $order = "gamestotal DESC, profile_id";
    if ($byType) {
        $ranked = "SELECT counts.*, ROW_NUMBER() OVER (
            PARTITION BY season_type, series_type ORDER BY $order) AS player_rank
            FROM ($counts) counts";
        $selection = "WHERE ranks.player_rank <= $limit ORDER BY ranks.season_type, ranks.series_type, ranks.player_rank";
    } else {
        $ranked = "$counts ORDER BY $order LIMIT $limit";
        $selection = "ORDER BY ranks.gamestotal DESC, ranks.profile_id";
    }

    return DBQueryToArray("SELECT ranks.*,
            TRIM(CONCAT_WS(' ', p.firstname, p.lastname)) AS player_name,
            first_event.name AS first_event, first_team.name AS first_team,
            last_event.name AS last_event, last_team.name AS last_team
        FROM ($ranked) ranks
        INNER JOIN uo_player_profile p ON p.profile_id = ranks.profile_id
        INNER JOIN uo_player_stats first_stats ON first_stats.player_id = ranks.first_player
        INNER JOIN uo_player_stats last_stats ON last_stats.player_id = ranks.last_player
        INNER JOIN uo_season first_event ON first_event.season_id = first_stats.season
        INNER JOIN uo_season last_event ON last_event.season_id = last_stats.season
        LEFT JOIN uo_team first_team ON first_team.team_id = first_stats.team
        LEFT JOIN uo_team last_team ON last_team.team_id = last_stats.team
        $selection");
}

function SeasonSpiritTopTeamsBySeriesType($seasonId, $seriesType, $limit = 3)
{
    if (!ShowSpiritScoresForSeason($seasonId)) {
        return [];
    }
    $query = sprintf(
        "SELECT t.team_id, t.name AS teamname, t.country, c.flagfile,
			SUM(ts.average * sct.factor) AS spirit_total
		FROM uo_team_spirit_stats ts
		LEFT JOIN uo_spirit_category sct ON (sct.category_id = ts.category_id)
		LEFT JOIN uo_team t ON (t.team_id = ts.team_id)
		LEFT JOIN uo_series ser ON (ser.series_id = ts.series)
		LEFT JOIN uo_country c ON (t.country = c.country_id)
		WHERE ts.season='%s' AND ser.type='%s'
		GROUP BY ts.team_id, ser.series_id
		ORDER BY spirit_total DESC, t.name ASC
		LIMIT %d",
        DBEscapeString($seasonId),
        DBEscapeString($seriesType),
        (int) $limit,
    );

    return DBQueryToArray($query);
}


function SetTeamSeasonStanding($teamId, $standing)
{
    $teaminfo = TeamInfo($teamId);
    if (isSeasonAdmin($teaminfo['season'])) {
        $query = sprintf(
            "UPDATE uo_team_stats SET
						standing='%d' 
						WHERE team_id='%d'",
            (int) ($standing),
            (int) ($teamId),
        );

        DBQuery($query);
    } else {
        die('Insufficient rights to archive season');
    }
}


/**
 * Counts players with a recorded game in the event, grouped by their division.
 */
function SeasonPlayedPlayerCounts($season)
{
    $query = sprintf(
        "SELECT t.series, COUNT(DISTINCT p.player_id) AS players
        FROM uo_player p
        INNER JOIN uo_team t ON (t.team_id=p.team)
        INNER JOIN uo_series ser ON (ser.series_id=t.series)
        INNER JOIN uo_played played ON (played.player=p.player_id)
        WHERE ser.season='%s' AND played.game IN (%s)
        GROUP BY t.series",
        DBEscapeString($season),
        SeasonCompletedGamesSql($season),
    );
    $counts = [];
    foreach (DBQueryToArray($query) as $row) {
        $counts[(int) $row['series']] = (int) $row['players'];
    }
    return $counts;
}

function CalcSeasonStats($season)
{
    if (isSeasonAdmin($season)) {
        $season_info = SeasonInfo($season);
        $teams = SeasonTeams($season);
        $teams_total = count($teams);
        // Only completed games count: a scheduled game has no result yet and an
        // ongoing one only a provisional score.
        $allgames = array_filter(
            SeasonAllGames($season),
            static fn($game) => $game['hasstarted'] > 0 && !$game['isongoing'],
        );
        $games_total = count($allgames);
        $goals_total = 0;
        $defenses_total = 0;
        $home_wins = 0;
        $home_draws = 0;
        $home_losses = 0;

        $played_players = array_sum(SeasonPlayedPlayerCounts($season));

        foreach ($allgames as $game_info) {
            $goals_total += $game_info['homescore'] + $game_info['visitorscore'];
            if ($game_info['homescore'] > $game_info['visitorscore']) {
                $home_wins++;
            } elseif ($game_info['homescore'] == $game_info['visitorscore']) {
                $home_draws++;
            } elseif ($game_info['homescore'] < $game_info['visitorscore']) {
                $home_losses++;
            }

            if (ShowDefenseStats()) {
                $defenses_total += $game_info['homedefenses'] + $game_info['visitordefenses'];
            }
        }
        //save season stats
        $query = sprintf(
            "INSERT IGNORE INTO uo_season_stats (season) VALUES ('%s')",
            DBEscapeString($season),
        );

        DBQuery($query);
        $defense_str = " ";
        if (ShowDefenseStats()) {
            $defense_str = ",defenses_total=$defenses_total ";
        }
        // FIXME update draws, losses
        $query = "UPDATE uo_season_stats SET
				teams=$teams_total, 
				games=$games_total, 
				goals_total=$goals_total, 
				home_wins=$home_wins, 
				players=$played_players" . $defense_str .
            "WHERE season='" . $season_info['season_id'] . "'";
        DBQuery($query);
        CacheForgetNamespace('stats_data_available');
    } else {
        die('Insufficient rights to archive season');
    }
}

function CalcSeriesStats($season)
{
    if (isSeasonAdmin($season)) {
        $season_info = SeasonInfo($season);
        $series_info = SeasonSeries($season);
        $playedPlayerCounts = SeasonPlayedPlayerCounts($season);
        $gamesBySeries = [];
        foreach (DBQueryToArray(sprintf(
            "SELECT g.*, pool.series FROM uo_game g
            INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
            INNER JOIN uo_pool pool ON (pool.pool_id=gp.pool)
            INNER JOIN uo_series ser ON (ser.series_id=pool.series)
            WHERE ser.season='%s' AND g.hasstarted>0 AND COALESCE(g.isongoing,0)=0
            ORDER BY g.game_id",
            DBEscapeString($season),
        )) as $game) {
            $gamesBySeries[(int) $game['series']][] = $game;
        }

        foreach ($series_info as $series) {

            $teams = SeriesTeams($series['series_id']);
            $teams_total = count($teams);
            $allgames = $gamesBySeries[(int) $series['series_id']] ?? [];
            $games_total = 0;
            $goals_total = 0;
            $home_wins = 0;
            $defenses_total = 0;

            $played_players = $playedPlayerCounts[(int) $series['series_id']] ?? 0;

            foreach ($allgames as $game_info) {
                $games_total++;
                $goals_total += $game_info['homescore'] + $game_info['visitorscore'];
                if ($game_info['homescore'] > $game_info['visitorscore']) {
                    $home_wins++;
                }
                if (ShowDefenseStats()) {
                    $defenses_total += $game_info['homedefenses'] + $game_info['visitordefenses'];
                }
            }
            //save season stats
            $query = sprintf(
                "INSERT IGNORE INTO uo_series_stats (series_id) VALUES ('%s')",
                DBEscapeString($series['series_id']),
            );

            DBQuery($query);
            $defense_str = " ";
            if (ShowDefenseStats()) {
                $defense_str = ",defenses_total=$defenses_total ";
            }
            $query = "UPDATE uo_series_stats SET
					season='" . $season_info['season_id'] . "',
					teams=$teams_total, 
					games=$games_total, 
					goals_total=$goals_total, 
					home_wins=$home_wins, 
					players=$played_players" . $defense_str .
                "WHERE series_id=" . $series['series_id'];
            DBQuery($query);
        }
    } else {
        die('Insufficient rights to archive season');
    }
}

function CalcPlayerStats($season)
{
    if (isSeasonAdmin($season)) {
        $season_info = SeasonInfo($season);
        $seasonId = $season_info['season_id'];
        $withDefenses = ShowDefenseStats();

        // The whole season is aggregated in a handful of grouped statements
        // instead of several reads per player.
        $rows = [];
        foreach (SeasonPlayerStatRows($seasonId, $withDefenses) as $playerId => $player) {
            // Players without completed games or without a profile keep
            // whatever was stored for them earlier.
            if (empty($player['games']) || empty($player['profile_id'])) {
                continue;
            }

            $values = [
                $playerId,
                (int) $player['profile_id'],
                (int) $player['team'],
                "'" . DBEscapeString($seasonId) . "'",
                (int) $player['series'],
                $player['games'],
                $player['wins'],
                $player['goals'],
                $player['passes'],
                $player['callahans'],
                0, // breaks
                0, // offence_turns
                0, // defence_turns
                0, // offence_time
                0, // defence_time
            ];
            if ($withDefenses) {
                $values[] = $player['defenses'];
            }
            $rows[] = "(" . implode(",", $values) . ")";
        }

        $columns = "player_id, profile_id, team, season, series, games, wins, goals, passes,
					callahans, breaks, offence_turns, defence_turns, offence_time, defence_time";
        $updates = ["profile_id", "team", "season", "series", "games", "wins", "goals", "passes",
            "callahans", "breaks", "offence_turns", "defence_turns", "offence_time", "defence_time"];
        // Defense counts are only maintained when the installation shows them,
        // so the stored value is left alone otherwise.
        if ($withDefenses) {
            $columns .= ", defenses";
            $updates[] = "defenses";
        }

        $assignments = [];
        foreach ($updates as $column) {
            $assignments[] = $column . "=VALUES(" . $column . ")";
        }

        // Snapshot imports already hold a transaction. The helpers nest via savepoints.
        DBTransactionBegin();
        try {
            foreach (array_chunk($rows, 200) as $chunk) {
                DBQuery(
                    "INSERT INTO uo_player_stats (" . $columns . ") VALUES " . implode(",", $chunk) .
                    " ON DUPLICATE KEY UPDATE " . implode(",", $assignments),
                );
            }
            DBQuery(sprintf(
                "DELETE pair FROM uo_scoring_pair_stats pair
                    INNER JOIN uo_player_stats ps ON ps.player_id = pair.assist WHERE ps.season='%s'",
                DBEscapeString($seasonId),
            ));
            DBQuery("INSERT INTO uo_scoring_pair_stats (assist, scorer, connections, last_time, last_game) "
                . ScoringPairSnapshotSql($seasonId));
            DBTransactionCommit();
        } catch (Throwable $e) {
            DBTransactionRollback();
            throw $e;
        }
    } else {
        die('Insufficient rights to archive season');
    }
}

function CalcTeamStats($season)
{
    if (isSeasonAdmin($season)) {
        $season_info = SeasonInfo($season);
        $series_info = SeasonSeries($season);

        foreach ($series_info as $series) {
            $teams = SeriesTeams($series['series_id']);
            $finalStandings = SeriesFinalStandingsMap($series['series_id']);

            foreach ($teams as $team) {
                $team_info = TeamFullInfo($team['team_id']);
                $goals_made = 0;
                $goals_against = 0;
                $games = 0;
                $wins = 0;
                $losses = 0;
                $defenses_total = 0;
                if (isset($finalStandings[(int) $team['team_id']])) {
                    $standing = $finalStandings[(int) $team['team_id']];
                } else {
                    $standing = TeamSeriesStanding($team['team_id']);
                }
                $allgames = TeamGames($team['team_id']);

                while ($game = mysqli_fetch_assoc($allgames)) {
                    if (!is_null($game['homescore']) && !is_null($game['visitorscore'])) {
                        $isHome = $team['team_id'] == $game['hometeam'];
                        $ownScore = intval($isHome ? $game['homescore'] : $game['visitorscore']);
                        $opponentScore = intval($isHome ? $game['visitorscore'] : $game['homescore']);
                        $games++;
                        $goals_made += $ownScore;
                        $goals_against += $opponentScore;

                        // forfeit: 1 home forfeited, 2 away forfeited, 3 both lose
                        $forfeit = intval($game['forfeit']);
                        if ($forfeit === 3 || $forfeit === ($isHome ? 1 : 2)) {
                            $losses++;
                        } elseif ($forfeit === ($isHome ? 2 : 1)) {
                            $wins++;
                        } elseif ($ownScore > $opponentScore) {
                            $wins++;
                        } elseif ($ownScore < $opponentScore) {
                            $losses++;
                        }
                        if (ShowDefenseStats()) {
                            $defenses_total += $game[$isHome ? 'homedefenses' : 'visitordefenses'];
                        }
                    }
                }

                //save team stats
                $query = "INSERT IGNORE INTO uo_team_stats (team_id) VALUES (" . $team['team_id'] . ")";

                DBQuery($query);
                $defense_str = " ";
                if (ShowDefenseStats()) {
                    $defense_str = ",defenses_total=$defenses_total ";
                }
                $query = "UPDATE uo_team_stats SET
						season='" . $season_info['season_id'] . "', 
						series=" . $team_info['series'] . ", 
						goals_made=$goals_made, 
						goals_against=$goals_against, 
						standing=$standing, 
						games=$games, 
						wins=$wins, 
						losses=$losses" . $defense_str .
                    "WHERE team_id=" . $team['team_id'];
                DBQuery($query);
            }
        }
    } else {
        die('Insufficient rights to archive season');
    }
}
