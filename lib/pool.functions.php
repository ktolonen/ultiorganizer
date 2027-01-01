<?php

require_once __DIR__ . '/include_only.guard.php';
denyDirectLibAccess(__FILE__);

require_once __DIR__ . '/cache.functions.php';
require_once __DIR__ . '/season.functions.php';
require_once __DIR__ . '/team.functions.php';
require_once __DIR__ . '/swissdraw.functions.php';

/**
 * Gets all pools matching with given conditions.
 * @param array $filter
 * @param array $ordering
 */
function Pools($filter = null, $ordering = null)
{
    if (!isset($ordering)) {
        $ordering = ["season.starttime" => "ASC", "series.ordering" => "ASC", "pool.ordering" => "ASC"];
    }
    $tables = ["uo_pool" => "pool", "uo_series" => "series", "uo_season" => "season"];
    $orderby = CreateOrdering($tables, $ordering);
    $where = CreateFilter($tables, $filter);
    $query = "SELECT pool_id, pool.name, pool.type, pool.series
    FROM uo_pool pool LEFT JOIN uo_series series ON (pool.series=series.series_id)
    LEFT JOIN uo_season season ON (series.season=season.season_id)
    $where
    $orderby";
    return DBQuery(trim($query));
}

/**
 * Information of given pool.
 *
 * @param int $poolId uo_pool.pool_id
 * @return array array of pool information.
 */
function PoolInfo($poolId)
{
    $query = sprintf(
        "SELECT pool.*, ser.name AS seriesname, ser.season FROM uo_pool pool
        LEFT JOIN uo_series ser ON(pool.series=ser.series_id)
        WHERE pool.pool_id=%d LIMIT 1",
        (int) $poolId,
    );
    return DBQueryToRow($query, true);
}

/**
 * Get followers for given pool based on moves (uo_moveteams.frompool).
 * @param int $poolId uo_pool.pool_id
 * @return Array array of pool followers.
 */
function PoolFollowersArray($poolId)
{
    $ids = [];
    $query = sprintf(
        "SELECT topool FROM uo_moveteams WHERE frompool=%d GROUP BY topool",
        (int) $poolId,
    );
    $followers = DBQueryToArray($query);

    foreach ($followers as $follower) {
        $ids[] = $follower['topool'];
        $ids = array_merge($ids, PoolFollowersArray($follower['topool']));
    }
    return $ids;
}

/**
 * Get followers for given pool based on follower id (uo_pool.follower).
 * @param int $poolId uo_pool.pool_id
 * @return Array array of pool followers.
 */
function PoolPlayoffFollowersArray($poolId)
{
    $ids = [];

    $query = sprintf(
        "SELECT follower FROM uo_pool WHERE pool_id=%d AND follower IS NOT NULL",
        (int) $poolId,
    );
    $followers = DBQueryToArray($query);

    foreach ($followers as $follower) {
        $ids[] = $follower['follower'];
        $ids = array_merge($ids, PoolPlayoffFollowersArray($follower['follower']));
    }
    return $ids;
}

/**
 * Get playoff 1st round pool for given pool based on follower id (uo_pool.follower).
 * @param int $poolId uo_pool.pool_id
 * @return int root pool id.
 */
function PoolPlayoffRoot($poolId)
{
    $ids = [];

    $query = sprintf(
        "SELECT pool_id FROM uo_pool WHERE follower=%d",
        (int) $poolId,
    );
    $root = DBQueryToValue($query);

    if ($root > 0) {
        $poolId = PoolPlayoffRoot($root);
    }

    return $poolId;
}

/**
 * Information of given pool template.
 *
 * @param int $poolId uo_pooltemplate.template_id
 * @return array array of pool template information.
 */
function PoolTemplateInfo($poolId)
{
    $query = sprintf(
        "SELECT * FROM uo_pooltemplate WHERE template_id=%d",
        (int) $poolId,
    );
    return DBQueryToRow($query);
}

/**
 * Get all pool templates.
 *
 * @return array array of pool template information.
 */
function PoolTemplates()
{
    $query = "SELECT * FROM uo_pooltemplate ORDER BY name ASC";
    return DBQueryToArray($query);
}

/**
 * Gives shorter name for given pool.
 * @param int $poolId uo_pool.pool_id
 * @return string short name.
 */
function PoolShortName($poolId)
{
    $poolname = PoolName($poolId);
    $forbiddenwords = ["Playoff", "Playout", "Swissdraw"];
    foreach ($forbiddenwords as $word) {
        $newname = str_replace($word, "", $poolname);
        if (empty($newname)) {
            $newname = $poolname;
        } else {
            $poolname = $newname;
        }
    }
    $poolname = str_replace("Semifinals", "Semis", $poolname);
    $poolname = str_replace("Quarterfinals", "Quarters", $poolname);
    return $poolname;
}

/**
 * Get name for given pool.
 * @param int $poolId uo_pool.pool_id
 * @return String Pool name.
 */
function PoolName($poolId)
{
    $query = sprintf(
        "SELECT pool.name FROM uo_pool pool
        WHERE pool_id=%d",
        (int) $poolId,
    );

    return U_(DBQueryToValue($query));
}

/**
 * Get division name for given pool.
 * @param int $poolId uo_pool.pool_id
 * @return string division name.
 */
function PoolSeriesName($poolId)
{
    $query = sprintf(
        "SELECT ser.name FROM uo_pool pool
            LEFT JOIN uo_series ser ON (pool.series=ser.series_id)
        WHERE pool_id=%d",
        (int) $poolId,
    );

    return U_(DBQueryToValue($query));
}

/**
 * Get all pools in database.
 *
 * @return mysqli_result of pools
 */
function PoolListAll()
{
    $query = sprintf("SELECT pool.pool_id, pool.name, ser.name AS seriesname, season.name AS seasonname
    FROM uo_pool pool
    LEFT JOIN uo_series ser ON (pool.series=ser.series_id)
    LEFT JOIN uo_season season ON (ser.season=season.season_id)
    ORDER BY pool.name, ser.name, season.name");
    return DBQuery($query);
}

/**
 * Get list of pool types.
 * @return array hardcoded list of pool types.
 */
function PoolTypes()
{
    return [
        "roundrobin" => 1,
        "playoff" => 2,
        "swissdraw" => 3,
        "crossmatch" => 4,
    ];
}

/**
 * Get all teams in given pool.
 *
 * @param int $poolId uo_pool.pool_id
 * @param string $order Order by "seed", "name", "rank". Default is "rank".
 * @return Array array of teams
 */
function PoolTeams($poolId, $order = "rank")
{
    $query = sprintf(
        "SELECT uo_team.team_id, uo_team.name, uo_team.club, club.name AS clubname,
        uo_team_pool.Rank, uo_team.country, c.name AS countryname, uo_team.rank AS seed,
        c.flagfile, uo_team_pool.activerank
        FROM uo_team
        RIGHT JOIN uo_team_pool ON (uo_team.team_id=uo_team_pool.team)
        LEFT JOIN uo_club club ON (club=club.club_id)
        LEFT JOIN uo_country c ON (uo_team.country=c.country_id)
        WHERE uo_team_pool.pool = '%s'",
        (int) $poolId,
    );

    switch ($order) {
        case "seed":
            $query .= " ORDER BY uo_team_pool.Rank ASC";
            break;
        case "name":
            $query .= " ORDER BY uo_team.name, uo_team.team_id";
            break;
        case "rank":
            $query .= " ORDER BY uo_team_pool.activerank ASC, uo_team_pool.Rank ASC, uo_team.team_id";
            break;
        default:
            $query .= " ORDER BY uo_team_pool.activerank ASC, uo_team_pool.Rank ASC, uo_team.team_id ";
            break;
    }

    return DBQueryToArray($query);
}

/**
 * Get placement name for position in pool.
 *
 * @param int $poolId uo_pool.pool_id
 * @param int $pos position to get name
 * @param boolean $ordinal TRUE if ordinal string
 * @return string name of position
 */
function PoolPlacementString($poolId, $pos, $ordinal = true)
{
    $ret = "";
    $info = PoolInfo($poolId);
    if (intval($info['placementpool'])) {
        $ppools = SeriesPlacementPoolIds($info['series']);
        $placementfrom = 1;
        foreach ($ppools as $ppool) {
            $slots = (int) DBQueryToValue(sprintf(
                "SELECT COUNT(slot) FROM (
                    SELECT tp.rank AS slot FROM uo_team_pool tp WHERE tp.pool=%d
                    UNION
                    SELECT torank AS slot FROM uo_moveteams WHERE topool=%d
                ) AS placement_slots",
                (int) $ppool['pool_id'],
                (int) $ppool['pool_id'],
            ));
            $movedPlacings = PoolMovedPlacings($ppool['pool_id']);
            if ($info['pool_id'] != $ppool['pool_id']) {
                for ($i = 1; $i <= $slots; $i++) {
                    if (!isset($movedPlacings[$i])) {
                        $placementfrom++;
                    }
                }
            } else {
                for ($i = 1; $i <= $slots && $i < $pos; $i++) {
                    if (!isset($movedPlacings[$i])) {
                        $placementfrom++;
                    }
                }
                break;
            }
        }

        if ($ordinal) {
            if ($placementfrom == 1) {
                $ret = _("Gold");
            } elseif ($placementfrom == 2) {
                $ret = _("Silver");
            } elseif ($placementfrom == 3) {
                $ret = _("Bronze");
            } else {
                $ret = ordinal($placementfrom);
            }
        } else {
            $ret = $placementfrom;
        }
    }
    return $ret;
}

/**
 * Get all scheduling teams in given pool. Scheduling teams are real team replacements for scheduling purpose.
 *
 * @param int $poolId uo_pool.pool_id
 * @return Array array of scheduling teams
 */
function PoolSchedulingTeams($poolId)
{
    $query = sprintf(
        "SELECT s.name, s.scheduling_id
        FROM uo_moveteams m
        LEFT JOIN uo_scheduling_name s ON (s.scheduling_id=m.scheduling_id)
        WHERE m.topool = '%s'
        ORDER BY m.torank ASC, m.scheduling_id ASC",
        (int) $poolId,
    );

    return DBQueryToArray($query);
}

/**
 * Get pool score board.
 *
 * @param int $poolId uo_pool.pool_id
 * @param string $sorting one of: "total", "goal", "pass", "games", "team", "name", "callahan"
 * @param int $limit Numbers of rows returned, 0 if unlimited
 * @return mysqli_result result set of players.
 */
function PoolScoreBoard($poolId, $sorting, $limit)
{
    $query = sprintf(
        "
			SELECT p.player_id, p.firstname, p.lastname, j.name AS teamname, COALESCE(t.done,0) AS done, COALESCE(t.done / NULLIF(pel.games, 0),0) AS doneavg, 
			COALESCE(t1.callahan,0) AS callahan, COALESCE(s.fedin,0) AS fedin, COALESCE(s.fedin / NULLIF(pel.games, 0),0) AS fedinavg, (COALESCE(t.done,0) + COALESCE(s.fedin,0)) AS total, 
	    COALESCE((COALESCE(t.done,0) + COALESCE(s.fedin,0)) / NULLIF(pel.games, 0),0) AS totalavg, pel.games 
        FROM uo_player AS p
        LEFT JOIN (SELECT m.scorer AS scorer, COUNT(*) AS done FROM uo_goal AS m
            LEFT JOIN uo_game_pool AS ps ON (m.game=ps.game)
            LEFT JOIN uo_game AS g1 ON (ps.game=g1.game_id)
            WHERE ps.pool=%d AND scorer IS NOT NULL AND g1.isongoing=0 GROUP BY scorer) AS t ON (p.player_id=t.scorer)
        LEFT JOIN (SELECT m1.scorer AS scorer1, COUNT(*) AS callahan FROM uo_goal AS m1
            LEFT JOIN uo_game_pool AS ps1 ON (m1.game=ps1.game)
            LEFT JOIN uo_game AS g2 ON (ps1.game=g2.game_id)
            WHERE ps1.pool=%d AND m1.scorer IS NOT NULL AND g2.isongoing=0 AND iscallahan=1 GROUP BY m1.scorer) AS t1 ON (p.player_id=t1.scorer1)
        LEFT JOIN (SELECT m2.assist AS assist, COUNT(*) AS fedin
            FROM uo_goal AS m2
            LEFT JOIN uo_game_pool AS ps2 ON (m2.game=ps2.game)
            LEFT JOIN uo_game AS g3 ON (ps2.game=g3.game_id)
            WHERE ps2.pool=%d AND g3.isongoing=0 GROUP BY assist) AS s ON (p.player_id=s.assist)
        LEFT JOIN uo_team AS j ON (p.team=j.team_id)
        LEFT JOIN (SELECT up.player, COUNT(*) AS games
            FROM uo_played up
            LEFT JOIN uo_game_pool AS ps4 ON (up.game=ps4.game)
            LEFT JOIN uo_game AS g4 ON (up.game=g4.game_id)
            WHERE ps4.pool=%d AND g4.isongoing=0 GROUP BY player)
            AS pel ON (p.player_id=pel.player)
        WHERE pel.games > 0",
        (int) $poolId,
        (int) $poolId,
        (int) $poolId,
        (int) $poolId,
    );

    switch ($sorting) {
        case "total":
            $query .= " ORDER BY total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "goalavg":
            $query .= " ORDER BY doneavg DESC, done DESC, total DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "passavg":
            $query .= " ORDER BY fedinavg DESC, fedin DESC, total DESC, done DESC, lastname ASC, p.player_id";
            break;

        case "totalavg":
            $query .= " ORDER BY totalavg DESC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "goal":
            $query .= " ORDER BY done DESC, total DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "pass":
            $query .= " ORDER BY fedin DESC, total DESC, done DESC, lastname ASC, p.player_id";
            break;

        case "games":
            $query .= " ORDER BY games DESC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "team":
            $query .= " ORDER BY teamname ASC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "name":
            $query .= " ORDER BY firstname,lastname ASC, total DESC, done DESC, fedin DESC, p.player_id";
            break;

        case "callahan":
            $query .= " ORDER BY callahan DESC, total DESC, lastname ASC, p.player_id";
            break;

        default:
            $query .= " ORDER BY total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;
    }

    if ($limit > 0) {
        $query .= " limit $limit";
    }

    return DBQuery($query);
}

function PoolScoreBoardArray($poolId, $sorting, $limit)
{
    return DBFetchAllAssoc(PoolScoreBoard($poolId, $sorting, $limit));
}

/**
 * Get score board for list of pools.
 *
 * @param Array $pools comma separated list of pools
 * @param string $sorting one of: "total", "goal", "pass", "games", "team", "name", "callahan"
 * @param int $limit Numbers of rows returned, 0 if unlimited
 * @return mysqli_result array of players.
 */
function PoolsScoreBoard($pools, $sorting, $limit)
{

    $poolIds = array_filter(array_map('intval', (array) $pools), function ($val) {
        return $val > 0;
    });
    $poolIds = empty($poolIds) ? [0] : $poolIds;
    $poolList = implode(",", $poolIds);

    $query = " SELECT p.player_id, p.firstname, p.lastname, j.name AS teamname, COALESCE(t.done,0) AS done,
        COALESCE(t.done / NULLIF(pel.games, 0),0) AS doneavg, COALESCE(t1.callahan,0) AS callahan, COALESCE(s.fedin,0) AS fedin,
        COALESCE(s.fedin / NULLIF(pel.games, 0),0) AS fedinavg, (COALESCE(t.done,0) + COALESCE(s.fedin,0)) AS total,
        COALESCE((COALESCE(t.done,0) + COALESCE(s.fedin,0)) / NULLIF(pel.games, 0),0) AS totalavg, pel.games
        FROM uo_player AS p
        LEFT JOIN (SELECT m.scorer AS scorer, COUNT(*) AS done FROM uo_goal AS m
            LEFT JOIN uo_game_pool AS ps ON (m.game=ps.game)
            LEFT JOIN uo_game AS g1 ON (ps.game=g1.game_id)
            WHERE ps.pool IN($poolList) AND scorer IS NOT NULL AND g1.isongoing=0 GROUP BY scorer) AS t ON (p.player_id=t.scorer)
        LEFT JOIN (SELECT m1.scorer AS scorer1, COUNT(*) AS callahan FROM uo_goal AS m1
            LEFT JOIN uo_game_pool AS ps1 ON (m1.game=ps1.game)
            LEFT JOIN uo_game AS g2 ON (ps1.game=g2.game_id)
            WHERE ps1.pool IN($poolList) AND m1.scorer IS NOT NULL AND g2.isongoing=0 AND iscallahan=1 GROUP BY m1.scorer) AS t1 ON (p.player_id=t1.scorer1)
        LEFT JOIN (SELECT m2.assist AS assist, COUNT(*) AS fedin
            FROM uo_goal AS m2 LEFT JOIN uo_game_pool AS ps2 ON (m2.game=ps2.game)
            LEFT JOIN uo_game AS g3 ON (ps2.game=g3.game_id)
            WHERE ps2.pool IN($poolList) AND g3.isongoing=0 GROUP BY assist) AS s ON (p.player_id=s.assist)
        LEFT JOIN uo_team AS j ON (p.team=j.team_id)
        LEFT JOIN (SELECT up.player, COUNT(*) AS games
            FROM uo_played up
            LEFT JOIN uo_game AS g4 ON (up.game=g4.game_id)
            INNER JOIN uo_game_pool gp4 ON (gp4.game=g4.game_id AND gp4.timetable=1)
            WHERE gp4.pool IN($poolList) AND g4.isongoing=0 GROUP BY player)
            AS pel ON (p.player_id=pel.player)
        WHERE pel.games > 0";

    switch ($sorting) {
        case "total":
            $query .= " ORDER BY total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "goalavg":
            $query .= " ORDER BY doneavg DESC, done DESC, total DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "passavg":
            $query .= " ORDER BY fedinavg DESC, fedin DESC, total DESC, done DESC, lastname ASC, p.player_id";
            break;

        case "totalavg":
            $query .= " ORDER BY totalavg DESC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "goal":
            $query .= " ORDER BY done DESC, total DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "pass":
            $query .= " ORDER BY fedin DESC, total DESC, done DESC, lastname ASC, p.player_id";
            break;

        case "games":
            $query .= " ORDER BY games DESC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "team":
            $query .= " ORDER BY teamname ASC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "name":
            $query .= " ORDER BY firstname,lastname ASC, total DESC, done DESC, fedin DESC, p.player_id";
            break;

        case "callahan":
            $query .= " ORDER BY callahan DESC, total DESC, lastname ASC, p.player_id";
            break;

        default:
            $query .= " ORDER BY total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;
    }

    if ($limit > 0) {
        $query .= " limit $limit";
    }

    return DBQuery($query);
}

function PoolsScoreBoardArray($pools, $sorting, $limit)
{
    return DBFetchAllAssoc(PoolsScoreBoard($pools, $sorting, $limit));
}

/**
 * Get pool score board with defenses
 *
 * @param Array $pools comma separated list of pools
 * @param string $sorting one of: "deftotal", "total", "goal", "pass", "games", "team", "name", "callahan"
 * @param int $limit Numbers of rows returned, 0 if unlimited
 * @return mysqli_result array of players.
 */
function PoolsScoreBoardWithDefenses($pools, $sorting, $limit)
{
    $poolIds = array_filter(array_map('intval', (array) $pools), function ($val) {
        return $val > 0;
    });
    $poolIds = empty($poolIds) ? [0] : $poolIds;
    $poolList = implode(",", $poolIds);

    $query = "
        SELECT p.player_id, p.firstname, p.lastname, j.name AS teamname, COALESCE(t.done,0) AS done,
        COALESCE(t1.callahan,0) AS callahan, COALESCE(s.fedin,0) AS fedin, (COALESCE(t.done,0) + COALESCE(s.fedin,0)) AS total, COALESCE(t3.deftotal,0) AS deftotal, pel.games
        FROM uo_player AS p
        LEFT JOIN (SELECT m.scorer AS scorer, COUNT(*) AS done FROM uo_goal AS m
            LEFT JOIN uo_game_pool AS ps ON (m.game=ps.game)
            LEFT JOIN uo_game AS g1 ON (ps.game=g1.game_id)
            WHERE ps.pool IN($poolList) AND scorer IS NOT NULL AND g1.isongoing=0 GROUP BY scorer) AS t ON (p.player_id=t.scorer)
        LEFT JOIN (SELECT m1.scorer AS scorer1, COUNT(*) AS callahan FROM uo_goal AS m1
            LEFT JOIN uo_game_pool AS ps1 ON (m1.game=ps1.game)
            LEFT JOIN uo_game AS g2 ON (ps1.game=g2.game_id)
            WHERE ps1.pool IN($poolList) AND m1.scorer IS NOT NULL AND g2.isongoing=0 AND iscallahan=1 GROUP BY m1.scorer) AS t1 ON (p.player_id=t1.scorer1)
        LEFT JOIN (SELECT m2.assist AS assist, COUNT(*) AS fedin
            FROM uo_goal AS m2
            LEFT JOIN uo_game_pool AS ps2 ON (m2.game=ps2.game)
            LEFT JOIN uo_game AS g3 ON (ps2.game=g3.game_id)
            WHERE ps2.pool IN($poolList) AND g3.isongoing=0 GROUP BY assist) AS s ON (p.player_id=s.assist)
        LEFT JOIN (SELECT m3.author AS author, COUNT(*) AS deftotal FROM uo_defense AS m3 LEFT JOIN uo_game_pool AS ps3 ON (m3.game=ps3.game)
            LEFT JOIN uo_game AS g5 ON (ps3.game=g5.game_id)
            WHERE ps3.pool IN($poolList) AND g5.isongoing=0 GROUP BY author) AS t3 ON (p.player_id=t3.author)
        LEFT JOIN uo_team AS j ON (p.team=j.team_id)
        LEFT JOIN (SELECT up.player, COUNT(*) AS games
            FROM uo_played up
            LEFT JOIN uo_game_pool AS ps4 ON (up.game=ps4.game)
            LEFT JOIN uo_game AS g4 ON (up.game=g4.game_id)
            WHERE ps4.pool IN($poolList) AND g4.isongoing=0 GROUP BY player)
            AS pel ON (p.player_id=pel.player)
        WHERE pel.games > 0";

    switch ($sorting) {
        case "deftotal":
            $query .= " ORDER BY deftotal DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "total":
            $query .= " ORDER BY total DESC, done DESC, fedin DESC, lastname ASC";
            break;

        case "goal":
            $query .= " ORDER BY done DESC, total DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "pass":
            $query .= " ORDER BY fedin DESC, total DESC, done DESC, lastname ASC, p.player_id";
            break;

        case "games":
            $query .= " ORDER BY games DESC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "team":
            $query .= " ORDER BY teamname ASC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "name":
            $query .= " ORDER BY firstname,lastname ASC, total DESC, done DESC, fedin DESC, p.player_id";
            break;

        case "callahan":
            $query .= " ORDER BY callahan DESC, total DESC, lastname ASC, p.player_id";
            break;

        default:
            $query .= " ORDER BY total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;
    }

    if ($limit > 0) {
        $query .= " limit $limit";
    }

    return DBQuery($query);
}

function PoolsScoreBoardWithDefensesArray($pools, $sorting, $limit)
{
    return DBFetchAllAssoc(PoolsScoreBoardWithDefenses($pools, $sorting, $limit));
}

/**
 * Get pool score board with defenses
 *
 * @param int $poolId uo_pool.pool_id
 * @param string $sorting one of: "deftotal", "total", "goal", "pass", "games", "team", "name", "callahan"
 * @param int $limit Numbers of rows returned, 0 if unlimited
 * @return mysqli_result array of players.
 */
function PoolScoreBoardWithDefenses($poolId, $sorting, $limit)
{

    $query = sprintf(
        "
        SELECT p.player_id, p.firstname, p.lastname, j.name AS teamname, COALESCE(t.done,0) AS done,
        COALESCE(t1.callahan,0) AS callahan, COALESCE(s.fedin,0) AS fedin, (COALESCE(t.done,0) + COALESCE(s.fedin,0)) AS total, COALESCE(t3.deftotal,0) AS deftotal, pel.games
        FROM uo_player AS p
        LEFT JOIN (SELECT m.scorer AS scorer, COUNT(*) AS done FROM uo_goal AS m
            LEFT JOIN uo_game_pool AS ps ON (m.game=ps.game)
            LEFT JOIN uo_game AS g1 ON (ps.game=g1.game_id)
            WHERE ps.pool=%d AND scorer IS NOT NULL AND g1.isongoing=0 GROUP BY scorer) AS t ON (p.player_id=t.scorer)
        LEFT JOIN (SELECT m1.scorer AS scorer1, COUNT(*) AS callahan FROM uo_goal AS m1
            LEFT JOIN uo_game_pool AS ps1 ON (m1.game=ps1.game)
            LEFT JOIN uo_game AS g2 ON (ps1.game=g2.game_id)
            WHERE ps1.pool=%d AND m1.scorer IS NOT NULL AND g2.isongoing=0 AND iscallahan=1 GROUP BY m1.scorer) AS t1 ON (p.player_id=t1.scorer1)
        LEFT JOIN (SELECT m2.assist AS assist, COUNT(*) AS fedin
            FROM uo_goal AS m2
            LEFT JOIN uo_game_pool AS ps2 ON (m2.game=ps2.game)
            LEFT JOIN uo_game AS g3 ON (ps2.game=g3.game_id)
            WHERE ps2.pool=%d AND g3.isongoing=0 GROUP BY assist) AS s ON (p.player_id=s.assist)
        LEFT JOIN (SELECT m3.author AS author, COUNT(*) AS deftotal FROM uo_defense AS m3 LEFT JOIN uo_game_pool AS ps3 ON (m3.game=ps3.game)
            LEFT JOIN uo_game AS g5 ON (ps3.game=g5.game_id)
            WHERE ps3.pool=%d AND g5.isongoing=0 GROUP BY author) AS t3 ON (p.player_id=t3.author)
        LEFT JOIN uo_team AS j ON (p.team=j.team_id)
        LEFT JOIN (SELECT up.player, COUNT(*) AS games
            FROM uo_played up
            LEFT JOIN uo_game_pool AS ps4 ON (up.game=ps4.game)
            LEFT JOIN uo_game AS g4 ON (up.game=g4.game_id)
            WHERE ps4.pool=%d AND g4.isongoing=0 GROUP BY player)
            AS pel ON (p.player_id=pel.player)
        WHERE pel.games > 0",
        (int) $poolId,
        (int) $poolId,
        (int) $poolId,
        (int) $poolId,
        (int) $poolId,
    );

    switch ($sorting) {
        case "deftotal":
            $query .= " ORDER BY deftotal DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "total":
            $query .= " ORDER BY total DESC, done DESC, fedin DESC, lastname ASC";
            break;

        case "goal":
            $query .= " ORDER BY done DESC, total DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "pass":
            $query .= " ORDER BY fedin DESC, total DESC, done DESC, lastname ASC, p.player_id";
            break;

        case "games":
            $query .= " ORDER BY games DESC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "team":
            $query .= " ORDER BY teamname ASC, total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;

        case "name":
            $query .= " ORDER BY firstname,lastname ASC, total DESC, done DESC, fedin DESC, p.player_id";
            break;

        case "callahan":
            $query .= " ORDER BY callahan DESC, total DESC, lastname ASC, p.player_id";
            break;

        default:
            $query .= " ORDER BY total DESC, done DESC, fedin DESC, lastname ASC, p.player_id";
            break;
    }

    if ($limit > 0) {
        $query .= " limit $limit";
    }

    return DBQuery($query);
}

function PoolScoreBoardWithDefensesArray($poolId, $sorting, $limit)
{
    return DBFetchAllAssoc(PoolScoreBoardWithDefenses($poolId, $sorting, $limit));
}


function PoolDependsOn($topool)
{
    $query = sprintf(
        "SELECT pmt.frompool, ps.name
        FROM uo_moveteams pmt
        LEFT JOIN uo_pool ps ON(ps.pool_id=pmt.frompool)
        WHERE pmt.topool = %d
		GROUP BY frompool, pmt.torank
        ORDER BY pmt.torank ASC",
        (int) $topool,
    );
    return DBQueryToArray($query);
}

/**
 * Get all movings to given pool.
 *
 * @param int $poolId uo_pool.pool_id
 * @return Array array of moves
 */
function PoolMovingsToPool($poolId)
{
    $query = sprintf(
        "SELECT pmt.*, ps.name, sn.name AS sname
        FROM uo_moveteams pmt
        LEFT JOIN uo_pool ps ON(ps.pool_id=pmt.frompool)
        LEFT JOIN uo_scheduling_name sn ON(pmt.scheduling_id=sn.scheduling_id)
        WHERE pmt.topool = %d
        ORDER BY pmt.torank ASC",
        (int) $poolId,
    );
    return DBQueryToArray($query);
}

function PoolGetMoveByTeam($toPool, $team)
{
    $query = sprintf(
        "SELECT mv.* FROM uo_moveteams AS mv
    LEFT JOIN uo_team_pool AS tp ON (tp.pool = mv.topool AND tp.activerank = mv.torank)
    LEFT JOIN uo_team AS t ON (tp.team = t.team_id)
    WHERE mv.topool=%d AND t.team_id=%d",
        (int) $toPool,
        (int) $team,
    );
    return DBQueryToArray($query);
}

/**
 * Get all movings from given pool.
 *
 * @param int $poolId uo_pool.pool_id
 * @return Array array of moves
 */
function PoolMovingsFromPool($poolId)
{
    $query = sprintf(
        "SELECT pmt.*, ps.name, sn.name AS sname
        FROM uo_moveteams pmt
        LEFT JOIN uo_pool ps ON(ps.pool_id=pmt.frompool)
        LEFT JOIN uo_scheduling_name sn ON(pmt.scheduling_id=sn.scheduling_id)
        WHERE pmt.frompool = %d
        ORDER BY pmt.topool, pmt.torank ASC",
        (int) $poolId,
    );

    return DBQueryToArray($query);
}

/**
 * Get all movings from given pool with team associated.
 *
 * @param int $poolId uo_pool.pool_id
 * @return array of teams
 */
function PoolMovingsFromPoolWithTeams($poolId)
{
    $query = sprintf(
        "SELECT pmt.*,tp.team as team_id,t.name as teamname
        FROM uo_moveteams pmt
        LEFT JOIN uo_team_pool tp ON (pmt.frompool=tp.pool AND pmt.fromplacing=tp.activerank)
        LEFT JOIN uo_team t ON (tp.team=t.team_id)
        WHERE pmt.frompool = %d
        ORDER BY pmt.frompool, pmt.fromplacing ASC",
        (int) $poolId,
    );

    return DBQueryToArray($query);
}

/**
 * Get move to given pool and position.
 *
 * @param int $poolId uo_pool.pool_id
 * @param int $fromrank position to move
 * @return array row
 */
function PoolGetMoveToPool($poolId, $fromrank)
{
    $query = sprintf(
        "SELECT m.topool, m.torank, m.ismoved, m.scheduling_id, pool.name, pool.color, pool.visible
            FROM uo_moveteams m
            LEFT JOIN uo_pool pool ON(m.topool=pool.pool_id)
            WHERE m.frompool=%d AND m.fromplacing=%d",
        (int) $poolId,
        (int) $fromrank,
    );

    return DBQueryToRow($query);
}

/**
 * Get move from given pool and position.
 *
 * @param int $topool uo_pool.pool_id
 * @param int $torank move to position
 * @return array row
 */
function PoolGetMoveFrom($topool, $torank)
{
    $query = sprintf(
        "SELECT m.frompool, m.fromplacing, m.scheduling_id
            FROM uo_moveteams m
            WHERE m.topool=%d AND m.torank=%d",
        (int) $topool,
        (int) $torank,
    );

    return DBQueryToRow($query);
}

/**
 * Get pool where team is moved by scheduling id.
 *
 * @param int $schedulingId
 * @return int|string|null uo_moveteams.frompool
 */
function PoolGetFromPoolBySchedulingId($schedulingId)
{
    $query = sprintf(
        "SELECT m.frompool
            FROM uo_moveteams m
            WHERE m.scheduling_id=%d",
        (int) $schedulingId,
    );

    return DBQueryToValue($query);
}

/**
 * Get pool where team is moved by team id.
 *
 * @param int $poolId
 * @param int $teamId
 * @return int|string|null uo_moveteams.frompool
 */
function PoolGetFromPoolByTeamId($poolId, $teamId)
{
    $query = sprintf(
        "SELECT m.frompool
            FROM uo_moveteams m
            LEFT JOIN uo_team_pool tp ON(tp.pool=m.topool)
            WHERE m.topool=%d AND tp.team=%d",
        (int) $poolId,
        (int) $teamId,
    );

    return DBQueryToValue($query);
}

/**
 * Get teem from given position from given pool.
 * returns team ranked $activerank from pool $poolId if $countbye=true
 * if $countbye=false, $activerank is corrected by one if BYE team is ranked ahead in this pool
 *
 * @param int $poolId
 * @param int $activerank
 * @param boolean $countbye
 * @return array array row
 */
function PoolTeamFromStandings($poolId, $activerank, $countbye = true)
{
    if ($countbye) {
        $query = sprintf(
            "SELECT j.team_id, j.name, js.activerank, c.flagfile
              FROM uo_team AS j
              LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
              LEFT JOIN uo_country c ON(c.country_id=j.country)
              WHERE js.pool=%d AND js.activerank=%d",
            (int) $poolId,
            (int) $activerank,
        );
    } else {
        $query = sprintf(
            "SELECT j.team_id, j.name, js.activerank, c.flagfile
              FROM uo_team AS j
              LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
              LEFT JOIN uo_country c ON(c.country_id=j.country)
              WHERE js.pool=%d AND js.activerank=%d+
                  (SELECT count(j.team_id)
                   FROM uo_team AS j
                   LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
                   WHERE js.pool=%d and js.activerank<=%d and j.valid=2)",
            (int) $poolId,
            (int) $activerank,
            (int) $poolId,
            (int) $activerank,
        );
    }
    $row = DBQueryToRow($query);
    if ($row === null) {
        return ['team_id' => null, 'name' => '', 'activerank' => null, 'flagfile' => null];
    }
    return $row;
}

/**
 * Get team from given position from given pool.
 * returns team ranked $activerank from pool $poolId if $countbye=true
 * if $countbye=false, $activerank is corrected by one if BYE team is ranked ahead in this pool
 *
 * New function added by Bruno, returns array of teams if there are ties.
 * Meant to be used in teams.php (bystandings).
 * (notice the subtle change in the function name from Team to Teams)
 *
 * @param int $poolId
 * @param int $activerank
 * @param boolean $countbye
 * @return array array row
 */
function PoolTeamsFromStandings($poolId, $activerank, $countbye = true)
{
    if ($countbye) {
        $query = sprintf(
            "SELECT j.team_id, j.name, js.activerank, c.flagfile
  			FROM uo_team AS j 
  			LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
  			LEFT JOIN uo_country c ON(c.country_id=j.country)
  			WHERE js.pool=%d AND js.activerank=%d",
            (int) $poolId,
            (int) $activerank,
        );
    } else {
        $query = sprintf(
            "SELECT j.team_id, j.name, js.activerank, c.flagfile
  			FROM uo_team AS j 
  			LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
  			LEFT JOIN uo_country c ON(c.country_id=j.country)
  			WHERE js.pool=%d AND js.activerank=%d+
  				(SELECT count(j.team_id)
  				 FROM uo_team AS j 
  				 LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
  				 WHERE js.pool=%d and js.activerank<=%d and j.valid=2)",
            (int) $poolId,
            (int) $activerank,
            (int) $poolId,
            (int) $activerank,
        );
    }
    return DBQueryToArray($query);
}
/**
 * Get team from given initial position from given pool.
 * returns team ranked $rank from pool $poolId if $countbye=true
 * if $countbye=false, $rank is corrected by one if BYE team is ranked ahead in this pool
 *
 * @param int $poolId
 * @param int $rank
 * @param boolean $countbye
 * @return array array row
 */
function PoolTeamFromInitialRank($poolId, $rank, $countbye = true)
{
    if ($countbye) {
        $query = sprintf(
            "
            SELECT j.team_id, j.name, js.activerank, c.flagfile
            FROM uo_team AS j
            LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
            LEFT JOIN uo_country c ON(c.country_id=j.country)
            WHERE js.pool=%d AND js.rank=%d",
            (int) $poolId,
            (int) $rank,
        );
    } else {
        $query = sprintf(
            "
            SELECT j.team_id, j.name, js.activerank, c.flagfile
            FROM uo_team AS j
            LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
            LEFT JOIN uo_country c ON(c.country_id=j.country)
            WHERE js.pool=%d AND js.rank=%d+
                (SELECT count(j.team_id)
                 FROM uo_team AS j
                 LEFT JOIN uo_team_pool AS js ON (j.team_id = js.team)
                 WHERE js.pool=%d and js.rank<=%d and j.valid=2)",
            (int) $poolId,
            (int) $rank,
            (int) $poolId,
            (int) $rank,
        );
    }

    return DBQueryToRow($query);
}

/**
 * Test if same move exist and already done.
 *
 * @param int $frompool
 * @param int $fromplacing
 * @return int 1 if moved, 0 otherwise
 */
function PoolIsMoved($frompool, $fromplacing)
{
    $query = sprintf(
        "SELECT frompool
        FROM uo_moveteams
        WHERE frompool=%d AND fromplacing=%d AND ismoved=1",
        (int) $frompool,
        (int) $fromplacing,
    );

    return DBQueryRowCount($query);
}

/**
 * Test if all pools to move from are played or not.
 *
 * @param int $topool
 * @return bool true if played, false otherwise
 */
function PoolIsMoveFromPoolsPlayed($topool)
{
    $query = sprintf(
        "SELECT m.frompool, p.played
            FROM uo_moveteams m
            LEFT JOIN uo_pool p ON(m.frompool=p.pool_id)
            WHERE m.topool=%d AND p.played=0 GROUP BY m.frompool",
        (int) $topool,
    );

    return DBQueryRowCount($query) ? false : true;
}

/**
 * Tests if move exist.
 *
 * @param int $frompool
 * @param int $fromplacing
 * @return int 0 if move doesn't exist, 1 if it does
 */
function PoolMoveExist($frompool, $fromplacing)
{
    $query = sprintf(
        "SELECT frompool
        FROM uo_moveteams
        WHERE frompool=%d AND fromplacing=%d",
        (int) $frompool,
        (int) $fromplacing,
    );

    return DBQueryRowCount($query);
}

/**
 * Return moved fromplacing values for a source pool.
 *
 * @param int $frompool
 * @return array<int, bool>
 */
function PoolMovedPlacings($frompool)
{
    $frompool = (int) $frompool;
    return CacheRemember('pool_moved_placings', $frompool, function () use ($frompool) {
        $query = sprintf(
            "SELECT fromplacing
            FROM uo_moveteams
            WHERE frompool=%d",
            $frompool,
        );

        $placings = [];
        foreach (DBQueryToArray($query) as $row) {
            $placings[(int) $row['fromplacing']] = true;
        }

        return $placings;
    });
}

/**
 * Test if all moves done.
 *
 * @param int $topool
 * @return bool true if all moves done
 */
function PoolIsAllMoved($topool)
{
    $query = sprintf(
        "SELECT topool
        FROM uo_moveteams
        WHERE topool=%d AND ismoved=0",
        (int) $topool,
    );

    return (DBQueryRowCount($query) == 0);
}

/**
 * Gets games to move with teams into continuation pool.
 *
 * @param int $poolId
 * @param int $mvgames: 0 - all, 1 - nothing, 2 - mutual
 * @return array of game ids to move
 */
function PoolGetGamesToMove($poolId, $mvgames, $confirmedOnly = false)
{
    $games = [];
    $moves = PoolMovingsToPool($poolId);
    if ($confirmedOnly) {
        $moves = array_filter($moves, fn($move) => (bool) $move['ismoved']);
    }
    foreach ($moves as $row) {
        $team = PoolTeamFromStandings($row['frompool'], $row['fromplacing']);
        if (empty($team['team_id'])) {
            continue;
        }
        if ($mvgames == 0) {
            $teamgames = TeamPoolGames($team['team_id'], $row['frompool']);
            if (mysqli_num_rows($teamgames)) {
                while ($game = mysqli_fetch_assoc($teamgames)) {
                    $found = false;
                    foreach ($games as $id) {
                        if ($game['game_id'] == $id) {
                            $found = true;
                        }
                    }
                    if (!$found) {
                        $games[] = $game['game_id'];
                    }
                }
            }
        } elseif ($mvgames == 2) {
            foreach ($moves as $row2) {
                $team2 = PoolTeamFromStandings($row2['frompool'], $row2['fromplacing']);
                if (empty($team2['team_id'])) {
                    continue;
                }
                if ($row['frompool'] == $row2['frompool']) {
                    $teamgames = TeamPoolGamesAgainst($team['team_id'], $team2['team_id'], $row['frompool']);
                    if (count($teamgames)) {
                        foreach ($teamgames as $game) {
                            $found = false;
                            foreach ($games as $id) {
                                if ($game['game_id'] == $id) {
                                    $found = true;
                                }
                            }
                            if (!$found) {
                                $games[] = $game['game_id'];
                            }
                        }
                    }
                }
            }
        }
    }
    sort($games);
    return $games;
}

function PoolCountGames($poolId)
{
    $games = DBQuery("SELECT game.game_id
      FROM uo_game game
      INNER JOIN uo_game_pool gp ON (gp.game=game.game_id AND gp.timetable=1)
      WHERE gp.pool=$poolId");
    return mysqli_num_rows($games);
}

/**
 * Gets all games played in given pool.
 *
 * @param int $poolId
 * @param int $fieldId - limits games to given field
 * @return Array array of games
 */
function PoolGames($poolId, $fieldId = null)
{

    $query = sprintf(
        "SELECT home.name AS hometeamname, visitor.name AS visitorteamname, CONCAT(home.name, ' - ', visitor.name) AS name,
            p.hometeam, p.visitorteam,
            p.time, p.game_id, p.homescore, p.visitorscore, p.forfeit,
            phome.name AS phometeamname, pvisitor.name AS pvisitorteamname,
            ps.pool AS original_pool, pgame.name AS gamename
            FROM uo_game p
            INNER JOIN uo_game_pool ps ON (p.game_id=ps.game AND ps.timetable=1)
            LEFT JOIN uo_team AS home ON (p.hometeam=home.team_id)
            LEFT JOIN uo_team AS visitor ON (p.visitorteam=visitor.team_id)
            LEFT JOIN uo_scheduling_name AS phome ON (p.scheduling_name_home=phome.scheduling_id)
            LEFT JOIN uo_scheduling_name AS pvisitor ON (p.scheduling_name_visitor=pvisitor.scheduling_id)
	    LEFT JOIN uo_scheduling_name AS pgame ON (p.name=pgame.scheduling_id)
            WHERE ps.pool = %d",
        (int) $poolId,
    );
    if (isset($fieldId)) {
        $query .= sprintf(
            " AND p.reservation = %d",
            (int) $fieldId,
        );
    }
    $query .= " ORDER BY time ASC ";

    return DBQueryToArray($query);
}

/**
 * Get all (not moved) games from given pools which have no schedule.
 *
 * @param int $poolId
 * @return array of games
 */
function PoolGamesNotScheduled($poolId)
{
    $query = sprintf(
        "SELECT home.name AS hometeamname, visitor.name AS visitorteamname, p.hometeam, p.visitorteam,
        p.time, p.game_id, p.homescore, p.visitorscore,
        phome.name AS phometeamname, pvisitor.name AS pvisitorteamname,
        ps.pool AS original_pool, pgame.name AS gamename
        FROM uo_game p
        INNER JOIN uo_game_pool ps ON (p.game_id=ps.game AND ps.timetable=1)
        LEFT JOIN uo_team AS home ON (p.hometeam=home.team_id)
        LEFT JOIN uo_team AS visitor ON (p.visitorteam=visitor.team_id)
        LEFT JOIN uo_scheduling_name AS phome ON (p.scheduling_name_home=phome.scheduling_id)
        LEFT JOIN uo_scheduling_name AS pvisitor ON (p.scheduling_name_visitor=pvisitor.scheduling_id)
		LEFT JOIN uo_scheduling_name AS pgame ON (p.name=pgame.scheduling_id)
        WHERE ps.pool = %d AND (p.time IS NULL OR p.reservation IS NULL)
        ORDER BY game_id",
        (int) $poolId,
    );

    return DBQueryToArray($query);
}


/**
 * Get all moved games in given pool.
 *
 * @param int $poolId
 * @return array of games
 */
function PoolMovedGames($poolId)
{
    $query = sprintf(
        "SELECT pp.game_id, pp.time, pp.hometeam, pp.visitorteam, pp.homescore,
            pp.visitorscore, gpo.pool AS pool, pool.name AS poolname, pool.timeslot,
            ps.series_id, ps.name AS seriesname, ps.season, ps.type, pr.fieldname, pr.reservationgroup,
            pr.id AS reservation_id, pr.starttime, pr.endtime, pl.id AS place_id, COALESCE(pm.goals,0) AS scoresheet,
            pl.name AS placename, pl.address, pp.isongoing, pp.hasstarted, home.name AS hometeamname, visitor.name AS visitorteamname,
            phome.name AS phometeamname, pvisitor.name AS pvisitorteamname, pool.color, pgame.name AS gamename,
            home.abbreviation AS homeshortname, visitor.abbreviation AS visitorshortname, homec.country_id AS homecountryid,
            homec.name AS homecountry, visitorc.country_id AS visitorcountryid, visitorc.name AS visitorcountry,
            homec.flagfile AS homeflag, visitorc.flagfile AS visitorflag, s.isinternational, s.spiritmode
            FROM uo_game_pool gp
            LEFT JOIN uo_game pp ON (gp.game=pp.game_id)
            LEFT JOIN uo_game_pool gpo ON (gpo.game=pp.game_id AND gpo.timetable=1)
            LEFT JOIN (SELECT COUNT(*) AS goals, game FROM uo_goal GROUP BY game) AS pm ON (pp.game_id=pm.game)
            LEFT JOIN uo_pool pool ON (pool.pool_id=gpo.pool)
            LEFT JOIN uo_series ps ON (pool.series=ps.series_id)
            LEFT JOIN uo_season s ON (s.season_id=ps.season)
            LEFT JOIN uo_reservation pr ON (pp.reservation=pr.id)
            LEFT JOIN uo_location pl ON (pr.location=pl.id)
            LEFT JOIN uo_team AS home ON (pp.hometeam=home.team_id)
            LEFT JOIN uo_team AS visitor ON (pp.visitorteam=visitor.team_id)
            LEFT JOIN uo_country AS homec ON (homec.country_id=home.country)
            LEFT JOIN uo_country AS visitorc ON (visitorc.country_id=visitor.country)
            LEFT JOIN uo_scheduling_name AS pgame ON (pp.name=pgame.scheduling_id)
            LEFT JOIN uo_scheduling_name AS phome ON (pp.scheduling_name_home=phome.scheduling_id)
            LEFT JOIN uo_scheduling_name AS pvisitor ON (pp.scheduling_name_visitor=pvisitor.scheduling_id)
            WHERE pp.valid=true AND gp.pool=%d AND gp.timetable=0
            ORDER BY pr.starttime, pr.reservationgroup, pl.id, pr.fieldname +0, pp.time ASC, pp.game_id ASC",
        (int) $poolId,
    );

    return DBQueryToArray($query);
}

/**
 * Get number of games played in given pool.
 *
 * @param int $poolId
 * @return int number of games played
 */
function PoolTotalPlayedGames($poolId)
{
    $query = sprintf(
        "SELECT pp.game_id, pp.hometeam, pp.visitorteam, pp.time
            FROM uo_game pp
            RIGHT JOIN uo_game_pool pps ON(pps.game=pp.game_id)
            WHERE pps.pool=%d AND pp.valid=true
                AND hasstarted>0 AND isongoing=0
            ORDER BY pp.time ASC",
        (int) $poolId,
    );

    return DBQueryRowCount($query);
}

/**
 * Check if all games in pool are played. If yes, then updates uo_pool.played accordingly.
 *
 * @param int $poolId
 */
function PoolResolvePlayed($poolId)
{
    $poolId = intval($poolId);
    $games = DBQuery("SELECT game.game_id
            FROM uo_game game
            INNER JOIN uo_game_pool gp ON (gp.game=game.game_id AND gp.timetable=1)
            WHERE gp.pool=$poolId");
    $played = DBQuery("SELECT game.game_id
            FROM uo_game game
            INNER JOIN uo_game_pool gp ON (gp.game=game.game_id AND gp.timetable=1)
            WHERE gp.pool=$poolId AND game.hasstarted AND game.isongoing=0");
    if (mysqli_num_rows($games) == mysqli_num_rows($played)) {
        DBQuery("UPDATE uo_pool SET played=1 WHERE pool_id=$poolId");
    } else {
        DBQuery("UPDATE uo_pool SET played=0 WHERE pool_id=$poolId");
    }
}

/**
 * Test if one or more games already played in given pool.
 *
 * @param int $poolId
 * @return bool true if pool started
 */
function IsPoolStarted($poolId)
{

    $query = sprintf(
        "SELECT pp.game_id
            FROM uo_game pp
            INNER JOIN uo_game_pool gp ON (gp.game=pp.game_id AND gp.timetable=1)
            WHERE gp.pool=%d AND pp.hasstarted>0",
        (int) $poolId,
    );
    return DBQueryRowCount($query) ? true : false;
}

function IsPoolLocked($poolId)
{
    $poolinfo = PoolInfo($poolId);
    return $poolinfo['played'];
}

function PoolPlayingFormat($params)
{
    $players = (int) ($params['players_per_side'] ?? 0);
    $players = in_array($players, [5, 7], true) ? $players : 0;
    $rule = $players && (int) ($params['mixed_ratio_rule'] ?? 0) === 1 ? 1 : 0;

    return [
        'players_per_side' => $players,
        'mixed_ratio_rule' => $rule,
        'majority_pull' => $rule && !empty($params['majority_pull']) ? 1 : 0,
    ];
}

/** Form rows shared by the rule template and pool editors. */
function PoolPlayingFormatFields($params, bool $settingsLayout = false)
{
    $format = PoolPlayingFormat($params);
    $playersSelect = "<select class='dropdown' id='players_per_side' name='players_per_side'>";
    foreach ([0 => _("Not specified"), 5 => "5", 7 => "7"] as $value => $label) {
        $selected = $format['players_per_side'] === $value ? " selected='selected'" : "";
        $playersSelect .= "<option value='$value'$selected>" . utf8entities($label) . "</option>";
    }
    $playersSelect .= "</select>";

    $ruleSelect = "<select class='dropdown' id='mixed_ratio_rule' name='mixed_ratio_rule'>";
    foreach ([0 => _("None"), 1 => _("Rule A (ABBA)")] as $value => $label) {
        $selected = $format['mixed_ratio_rule'] === $value ? " selected='selected'" : "";
        $ruleSelect .= "<option value='$value'$selected>" . utf8entities($label) . "</option>";
    }
    $ruleSelect .= "</select>";
    $ruleHint = _("Rule A requires 5 or 7 players per side.");

    if ($settingsLayout) {
        return SettingsRow(_("Players per side"), $playersSelect, "", "players_per_side")
            . SettingsRow(_("Mixed ratio rule"), $ruleSelect, $ruleHint, "mixed_ratio_rule")
            . SettingsCheckRow("majority_pull", _("Majority pull"), !empty($format['majority_pull']));
    }

    $html = "<tr><td colspan='3'><h3>" . _("Playing format") . "</h3></td></tr>";
    $html .= "<tr><td class='infocell'><label for='players_per_side'>" . _("Players per side") . "</label></td>"
        . "<td>" . $playersSelect . "</td><td></td></tr>";
    $html .= "<tr><td class='infocell'><label for='mixed_ratio_rule'>" . _("Mixed ratio rule") . "</label></td>"
        . "<td>" . $ruleSelect . "</td><td>" . $ruleHint . "</td></tr>";
    $checked = $format['majority_pull'] ? " checked='checked'" : "";
    $html .= "<tr><td class='infocell'><label for='majority_pull'>" . _("Majority pull") . "</label></td>"
        . "<td><input type='checkbox' id='majority_pull' name='majority_pull' value='1'$checked></td><td></td></tr>";

    return $html;
}

/**
 * Adds pool template.
 *
 * @param array $params uo_pooltemplate.* data
 */
function AddPoolTemplate($params)
{
    if (hasCurrentSeasonsEditRight()) {
        $format = PoolPlayingFormat($params);
        $query = sprintf(
            "INSERT INTO uo_pooltemplate
            (name, timeoutlen, halftime, winningscore, drawsallowed, timecap, scorecap, addscore, halftimescore, timeouts,
            timeoutsper, timeoutsovertime, timeoutstimecap, betweenpointslen, continuingpool, mvgames, type,
            ordering, teams, timeslot, forfeitagainst, forfeitscore, players_per_side, mixed_ratio_rule, majority_pull)
            VALUES ('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s',
            '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', %d, %d, %d)",
            DBEscapeString($params['name']),
            DBEscapeString($params['timeoutlen']),
            DBEscapeString($params['halftime']),
            DBEscapeString($params['winningscore']),
            DBEscapeString($params['drawsallowed']),
            DBEscapeString($params['timecap']),
            DBEscapeString($params['scorecap']),
            DBEscapeString($params['addscore']),
            DBEscapeString($params['halftimescore']),
            DBEscapeString($params['timeouts']),
            DBEscapeString($params['timeoutsper']),
            DBEscapeString($params['timeoutsovertime']),
            DBEscapeString($params['timeoutstimecap']),
            DBEscapeString($params['betweenpointslen']),
            DBEscapeString($params['continuingpool']),
            DBEscapeString($params['mvgames']),
            DBEscapeString($params['type']),
            DBEscapeString($params['ordering']),
            DBEscapeString($params['teams']),
            DBEscapeString($params['timeslot']),
            DBEscapeString($params['forfeitagainst']),
            DBEscapeString($params['forfeitscore']),
            $format['players_per_side'],
            $format['mixed_ratio_rule'],
            $format['majority_pull'],
        );

        return DBQueryInsert($query);
    } else {
        die('Insufficient rights to add pool template.');
    }
}

const POOL_TEMPLATE_RULE_FIELDS = [
    'ordering', 'continuingpool', 'teams', 'mvgames', 'timeoutlen', 'halftime', 'winningscore', 'timecap',
    'scorecap', 'addscore', 'halftimescore', 'timeouts', 'timeoutsper', 'timeoutsovertime', 'timeoutstimecap',
    'betweenpointslen', 'type', 'timeslot', 'forfeitscore', 'forfeitagainst', 'drawsallowed',
    'players_per_side', 'mixed_ratio_rule', 'majority_pull',
];

/**
 * Updates the supplied rule template fields.
 *
 * @param int $poolId
 * @param array $params uo_pooltemplate.* data
 */
function SetPoolTemplate($poolId, $params)
{
    if (!hasCurrentSeasonsEditRight()) {
        die('Insufficient rights to edit pool template.');
    }
    $params = array_intersect_key(PoolPlayingFormat($params) + $params, array_flip(['name', ...POOL_TEMPLATE_RULE_FIELDS]));
    return DBSetRow("uo_pooltemplate", $params, "template_id=" . (int) $poolId);
}

/**
 * Copies a rule template and returns the new ID, or zero if the source is missing.
 */
function CopyPoolTemplate(int $templateId): int
{
    if (!hasCurrentSeasonsEditRight()) {
        http_response_code(403);
        die(utf8entities(_("Insufficient rights.")));
    }

    $fields = implode(', ', POOL_TEMPLATE_RULE_FIELDS);
    $suffix = _("(copy)");
    $query = sprintf(
        "INSERT INTO uo_pooltemplate (name, %s)
        SELECT CONCAT_WS(' ', NULLIF(LEFT(name, %d), ''), '%s'), %s
        FROM uo_pooltemplate WHERE template_id=%d",
        $fields,
        49 - mb_strlen($suffix, 'UTF-8'),
        DBEscapeString($suffix),
        $fields,
        $templateId,
    );
    return (int) DBQueryInsert($query);
}

/**
 * Deletes pool.
 *
 * @param int $poolId
 */
function DeletePool($poolId)
{
    $poolId = (int) $poolId;
    $poolInfo = PoolInfo($poolId);
    if (!$poolInfo || !hasEditSeasonSeriesRight($poolInfo['season'])) {
        die('Insufficient rights to delete pool');
    }

    $deleted = DBRunTransaction(function () use ($poolId) {
        if (!DBQueryToValueUncached("SELECT pool_id FROM uo_pool WHERE pool_id=$poolId FOR UPDATE") || !CanDeletePool($poolId)) {
            return false;
        }
        $names = DBQueryToArrayUncached("SELECT scheduling_id FROM uo_moveteams WHERE frompool=$poolId OR topool=$poolId
            UNION SELECT scheduling_id FROM uo_specialranking WHERE frompool=$poolId");
        DBExecute("UPDATE uo_pool SET follower=NULL WHERE follower=$poolId");
        DBExecute("DELETE FROM uo_team_pool WHERE pool=$poolId");
        DBExecute("DELETE FROM uo_specialranking WHERE frompool=$poolId");
        SetComment(COMMENT_TYPE_POOL, $poolId, '');
        DeleteOwnedUrls('pool', [$poolId]);
        DeleteTargetUserProperties('pool', [$poolId]);
        DBExecute("DELETE FROM uo_pool WHERE pool_id=$poolId");
        DeleteUnusedSchedulingNames(array_column($names, 'scheduling_id'));
        return true;
    });
    if ($deleted) {
        CacheForgetNamespace('pool_moved_placings');
        Log2("pool", "delete", U_($poolInfo['name']));
    }
    return $deleted;
}

/**
 * Deletes pool template.
 *
 * @param int $templateId uo_pooltemplate.template_id
 * @return bool true when a template was deleted.
 */
function DeletePoolTemplate($templateId)
{
    $template = PoolTemplateInfo($templateId);
    if (!$template) {
        return false;
    }

    // Pool templates are installation-wide - uo_pooltemplate has no event
    // column, so there is no owning event to authorise against. Require the
    // same permission AddPoolTemplate() does. The previous code passed this
    // template id to PoolInfo(), which reads uo_pool, and authorised against
    // whichever unrelated pool happened to share the id.
    if (!hasCurrentSeasonsEditRight()) {
        die('Insufficient rights to delete pool template');
    }

    $query = sprintf(
        "DELETE FROM uo_pooltemplate WHERE template_id=%d",
        (int) $templateId,
    );

    DBQuery($query);
    return true;
}

function PoolColors()
{
    global $include_prefix;
    static $poolColors = null;

    if (isset($poolColors)) {
        return $poolColors;
    }

    $poolColors = [];
    $customPath = $include_prefix . "cust/" . CUSTOMIZATIONS . "/pool_colors.php";
    $defaultPath = $include_prefix . "cust/default/pool_colors.php";

    if (is_file($customPath)) {
        $colors = include $customPath;
        if (is_array($colors)) {
            $poolColors = $colors;
        }
    } elseif (is_file($defaultPath)) {
        $colors = include $defaultPath;
        if (is_array($colors)) {
            $poolColors = $colors;
        }
    }

    $validColors = [];
    foreach ($poolColors as $color) {
        $color = strtoupper(trim((string) $color));
        if (preg_match('/^[0-9A-F]{6}$/', $color)) {
            $validColors[] = $color;
        }
    }
    $poolColors = $validColors;

    if (empty($poolColors)) {
        $poolColors = ["F0F8FF"];
    }

    return $poolColors;
}

/**
 * Picks a palette color that no other pool of the division uses.
 *
 * @param int $seriesId
 * @param int $poolId
 * @param bool $randomize Randomize the palette and count the current color as used.
 * @return string 6-digit hex color without '#'
 */
function PoolPickColor($seriesId, $poolId, $randomize = false)
{
    $colors = PoolColors();
    $count = count($colors);
    if ($randomize) {
        shuffle($colors);
    }

    $start = $randomize ? 0 : (int) $poolId % $count;

    $query = sprintf(
        "SELECT DISTINCT color FROM uo_pool WHERE series=%d",
        (int) $seriesId,
    );
    if (!$randomize) {
        $query .= sprintf(" AND pool_id<>%d", (int) $poolId);
    }

    $used = [];
    foreach (DBQueryToArray($query) as $row) {
        $used[strtoupper(trim((string) $row['color']))] = true;
    }

    for ($i = 0; $i < $count; $i++) {
        $color = $colors[($start + $i) % $count];
        if (!isset($used[$color])) {
            return $color;
        }
    }

    return $colors[$start];
}

/**
 * Creates a pool based on given template.
 *
 * @param int $seriesId - Series where pool is created
 * @param string $name - Pool name
 * @param string $ordering - Pool order
 * @param int $poolTemplateId - Pool template
 * @return int id of the created pool.
 */
function PoolFromPoolTemplate($seriesId, $name, $ordering, $poolTemplateId, array $settings = [])
{
    $seriesinfo = SeriesInfo($seriesId);
    if (hasEditSeasonSeriesRight($seriesinfo['season'])) {
        $query = sprintf(
            "INSERT INTO uo_pool
            (type, timeoutlen, halftime, winningscore, drawsallowed, timecap, scorecap, addscore, halftimescore, timeouts,
            timeoutsper, timeoutsovertime, timeoutstimecap,betweenpointslen, continuingpool, forfeitagainst, forfeitscore, visible, played,
            mvgames, ordering, teams, timeslot, name, series, players_per_side, mixed_ratio_rule, majority_pull)
            SELECT COALESCE(NULLIF(%d, 0), type), timeoutlen, halftime, winningscore, drawsallowed, timecap, scorecap, addscore, halftimescore, timeouts,
            timeoutsper, timeoutsovertime, timeoutstimecap,betweenpointslen, COALESCE(NULLIF(%d, -1), continuingpool), forfeitagainst, forfeitscore, 0, 0,
            mvgames, '%s', teams, timeslot, '%s', %d, players_per_side, mixed_ratio_rule, majority_pull
            FROM uo_pooltemplate WHERE template_id=%d",
            (int) ($settings['type'] ?? 0),
            (int) ($settings['continuingpool'] ?? -1),
            DBEscapeString($ordering),
            DBEscapeString($name),
            (int) $seriesId,
            (int) $poolTemplateId,
        );

        $newId = DBQueryInsert($query);
        if (!$newId) {
            return 0;
        }
        $color = PoolPickColor($seriesId, $newId);
        $query = "UPDATE uo_pool SET color='" . $color . "' WHERE pool_id=" . $newId;

        DBQuery($query);

        Log1("pool", "add", $newId);
        return $newId;
    } else {
        die('Insufficient privileges to add pool');
    }
}

/**
 * Creates a pool by copying params from given pool
 *
 * @param int $seriesId - Series where pool is created
 * @param string $name - Pool name
 * @param string $ordering - Pool order
 * @param int $poolId - pool to copy
 * @param boolean $follower - new pool is follower for copied pool (used with playoff pools)
 */
function PoolFromAnotherPool($seriesId, $name, $ordering, $poolId, $follower = false)
{
    $seriesinfo = SeriesInfo($seriesId);
    if (hasEditSeasonSeriesRight($seriesinfo['season'])) {
        $query = sprintf(
            "INSERT INTO uo_pool
            (type, timeoutlen, halftime, winningscore, drawsallowed, timecap, scorecap, addscore, halftimescore, timeouts,
            timeoutsper, timeoutsovertime, timeoutstimecap,betweenpointslen, continuingpool, forfeitagainst, forfeitscore, visible, played,
            mvgames, ordering, teams, timeslot, name, series, players_per_side, mixed_ratio_rule, majority_pull)
            SELECT type, timeoutlen, halftime, winningscore, drawsallowed, timecap, scorecap, addscore, halftimescore, timeouts,
            timeoutsper, timeoutsovertime, timeoutstimecap,betweenpointslen, continuingpool, forfeitagainst, forfeitscore, 0, 0,
            mvgames, '%s', teams, timeslot, '%s', %d, players_per_side, mixed_ratio_rule, majority_pull
            FROM uo_pool WHERE pool_id=%d",
            DBEscapeString($ordering),
            DBEscapeString($name),
            (int) $seriesId,
            (int) $poolId,
        );

        $newId = DBQueryInsert($query);

        $color = PoolPickColor($seriesId, $newId);
        $query = "UPDATE uo_pool SET color='" . $color . "' WHERE pool_id=" . $newId;
        DBQuery($query);

        if ($follower) {
            $query = "UPDATE uo_pool SET follower='" . $newId . "' WHERE pool_id=" . $poolId;
            DBQuery($query);
        }

        Log1("pool", "add", $newId);
        return $newId;
    } else {
        die('Insufficient privileges to add pool');
    }
}

/**
 * Update all pool parameters.
 *
 * @param int $poolId
 * @param array $params uo_pool.* data
 */
function SetPoolDetails($poolId, $params, $comment = null)
{
    $poolinfo = PoolInfo($poolId);
    if (hasEditSeasonSeriesRight($poolinfo['season'])) {
        $format = array_intersect_key($params, PoolPlayingFormat([]));
        if ($format !== []) {
            $params = PoolPlayingFormat($format + $poolinfo) + $params;
        }
        $result = DBSetRow("uo_pool", $params, "pool_id=$poolId");
        if ($result && isset($comment)) {
            SetComment(3, $poolId, $comment);
        }
    } else {
        die('Insufficient rights to edit pool');
    }
}

/**
 * Update pool key parameters.
 *
 * @param int $poolId
 * @param array $params uo_pool.* data
 */
function SetPool($poolId, $params)
{
    $poolinfo = PoolInfo($poolId);
    if (hasEditSeasonSeriesRight($poolinfo['season'])) {
        $query = sprintf(
            "UPDATE uo_pool SET name='%s', continuingpool='%s', placementpool='%s',
            visible='%s', type='%s', ordering='%s' WHERE pool_id='%s'",
            DBEscapeString($params['name']),
            DBEscapeString($params['continuingpool']),
            DBEscapeString($params['placementpool']),
            DBEscapeString($params['visible']),
            DBEscapeString($params['type']),
            DBEscapeString($params['ordering']),
            DBEscapeString($poolId),
        );

        DBQuery($query);
    } else {
        die('Insufficient rights to edit pool');
    }
}
/**
 * Sets pool visibility (= shown for public or not)
 *
 * @param int $poolId
 * @param bool|int $visible: 0/false hidden, 1/true visible
 */
function SetPoolVisibility($poolId, $visible)
{
    $poolinfo = PoolInfo($poolId);
    if (hasEditSeasonSeriesRight($poolinfo['season'])) {
        $query = sprintf("UPDATE uo_pool SET visible=%d
                WHERE pool_id=%d", (int) $visible, (int) $poolId);

        return DBQuery($query);
    } else {
        die('Insufficient rights to edit pool');
    }
}

/**
 * Cascade a playoff root pool's visibility to all of its followers.
 *
 * Follower pools (Quarterfinals, Semifinals, Finals, ...) are hidden from the
 * public pool menus, so this cascade keeps each follower's own visible flag in
 * sync with the root purely as a denormalized-consistency measure for any code
 * that reads a follower's visible column directly. The public GAMES/ical
 * schedule no longer depends on it: TimetableGames() and TimetableGrouping()
 * derive follower visibility from the playoff root at read time (see
 * TimetablePublicVisibilityCondition()), which is authoritative even when a
 * follower tree's own visible flags are stale.
 *
 * @param int $poolId root pool id
 * @param bool|int $visible 0/false hidden, 1/true visible
 */
function SetPoolFollowersVisibility($poolId, $visible)
{
    foreach (PoolPlayoffFollowersArray($poolId) as $followerId) {
        SetPoolVisibility($followerId, $visible);
    }
}

/**
 * Set pool name.
 *
 * @param int $poolId
 * @param string $name
 */
function SetPoolName($poolId, $name)
{
    $poolinfo = PoolInfo($poolId);
    if (hasEditSeasonSeriesRight($poolinfo['season'])) {
        $query = sprintf(
            "UPDATE uo_pool SET
            name='%s'
            WHERE pool_id=%d",
            DBEscapeString($name),
            (int) $poolId,
        );

        return DBQuery($query);
    } else {
        die('Insufficient rights to edit pool');
    }
}

/**
 * Removes team from pool.
 *
 * @param int $poolId
 * @param int $teamId - team to remove
 */
function PoolDeleteTeam($poolId, $teamId, $checkrights = true)
{
    if (!$teamId) {
        return;
    }
    $poolInfo = PoolInfo($poolId);
    $seasonId = SeriesSeasonId($poolInfo['series']);
    $bypassReadonlyAllowed = !$checkrights && (!isEventReadonly($seasonId) || canBypassEventReadonly($seasonId));
    if ($bypassReadonlyAllowed || hasEditTeamsRight($poolInfo['series'])) {

        $query = sprintf(
            "DELETE FROM uo_team_pool WHERE pool=%d AND team=%d",
            (int) $poolId,
            (int) $teamId,
        );

        DBQuery($query);

        $teaminfo = TeamInfo($teamId);
        if ($teaminfo['pool'] == $poolId) {
            $query = sprintf(
                "UPDATE uo_team SET pool=NULL WHERE team_id=%d",
                (int) $teamId,
            );
            DBQuery($query);
        }
    } else {
        die('PDT: Insufficient rights to edit pool teams');
    }
}

/**
 * Change team's pool.
 *
 * @param int $curpool - old pool
 * @param int $teamId - team to change
 * @param int $rank - rank in new pool
 * @param int $newpool - new pool
 */
function PoolSetTeam($curpool, $teamId, $rank, $newpool)
{
    if ($newpool > 0) {
        $poolInfo = PoolInfo($newpool);
        if (!hasEditTeamsRight($poolInfo['series'])) {
            die('PST: Insufficient rights to edit pool teams');
        }
    }
    if ($curpool > 0) {
        $poolInfo = PoolInfo($curpool);
        if (!hasEditTeamsRight($poolInfo['series'])) {
            die('PST: Insufficient rights to edit pool teams');
        }
    }


    if ($newpool > 0) {
        $query = sprintf(
            "UPDATE uo_team_pool
                      SET uo_team_pool.rank=%d, pool=%d WHERE pool=%d AND team=%d",
            (int) $rank,
            (int) $newpool,
            (int) $curpool,
            (int) $teamId,
        );
        DBQuery($query);
    } else {
        $query = sprintf(
            "DELETE FROM uo_team_pool
                      WHERE pool=%d AND team=%d",
            (int) $curpool,
            (int) $teamId,
        );
        DBQuery($query);
    }

    $teaminfo = TeamInfo($teamId);
    if ($teaminfo['pool'] == $curpool) {
        if ($newpool > 0) {
            $query = sprintf("UPDATE uo_team SET pool=%d WHERE team_id=%d", (int) $newpool, (int) $teamId);
        } else {
            $query = sprintf("UPDATE uo_team SET pool=NULL WHERE team_id=%d", (int) $teamId);
        }

        DBQuery($query);
    }
}

/**
 * Adds teams into pool.
 *
 * @param int $poolId
 * @param int $teamId
 * @param int $rank - team rank in pool
 * @param bool $updaterank - if activerank is updated
 */
function PoolAddTeam($poolId, $teamId, $rank, $updaterank = false, $checkrights = true)
{
    if (!$teamId) {
        return;
    }
    $poolInfo = PoolInfo($poolId);
    $seasonId = SeriesSeasonId($poolInfo['series']);
    $bypassReadonlyAllowed = !$checkrights && (!isEventReadonly($seasonId) || canBypassEventReadonly($seasonId));
    if ($bypassReadonlyAllowed || hasEditTeamsRight($poolInfo['series'])) {

        if ($updaterank) {
            $placements = PoolSpecialRankings($poolId);
            $query = sprintf(
                "INSERT IGNORE INTO uo_team_pool
                  (uo_team_pool.team, uo_team_pool.pool, uo_team_pool.rank, uo_team_pool.activerank)
                  VALUES (%d,%d,%d,%d)",
                (int) $teamId,
                (int) $poolId,
                (int) $rank,
                (int) ($placements[$rank] ?? $rank),
            );
        } else {
            $query = sprintf(
                "INSERT IGNORE INTO uo_team_pool
                  (uo_team_pool.team, uo_team_pool.pool, uo_team_pool.rank)
                  VALUES (%d,%d,%d)",
                (int) $teamId,
                (int) $poolId,
                (int) $rank,
            );
        }
        DBQuery($query);

        //update team pool
        /*
        $query = sprintf("UPDATE uo_team SET
                pool=%d WHERE team_id=%d",
        (int)$poolId,
        (int)$teamId);
        */
        DBQuery($query);
    } else {
        die('PAT: Insufficient rights to edit pool teams');
    }
}

/**
 * Maps playoff result positions to their final pool placements.
 */
function PoolSpecialRankings(int $poolId): array
{
    $rules = DBQueryToArray(sprintf(
        "SELECT fromplacing, torank FROM uo_specialranking WHERE frompool=%d",
        $poolId,
    ));
    return array_column($rules, 'torank', 'fromplacing');
}

/**
 * Adds special ranking rules.
 *
 * @param int $frompool
 * @param int $fromplacing
 * @param int $torank
 * @param string $pteamname
 */
function AddSpecialRankingRule($frompool, $fromplacing, $torank, $pteamname)
{
    $poolInfo = PoolInfo($frompool);
    if (hasEditTeamsRight($poolInfo['series'])) {

        $query = sprintf(
            "INSERT INTO uo_scheduling_name
                (name) VALUES ('%s')",
            DBEscapeString($pteamname),
        );

        $pteam = DBQueryInsert($query);

        $query = sprintf(
            "INSERT INTO uo_specialranking
                (frompool, fromplacing, torank, scheduling_id)
                VALUES ('%s','%s','%s', %d)",
            DBEscapeString($frompool),
            DBEscapeString($fromplacing),
            DBEscapeString($torank),
            (int) $pteam,
        );

        return DBQueryInsert($query);
    } else {
        die('Insufficient rights to add pool moves');
    }
}

/**
 * Add move between pools.
 *
 * @param int $frompool - pool where to move
 * @param int $topool - pool to move
 * @param int $fromplacing - from poistion to move
 * @param int $torank - to position to move
 * @param string $pteamname - team scheduling name in new pool (f.ex. A1)
 */
function PoolAddMove($frompool, $topool, $fromplacing, $torank, $pteamname)
{
    $poolInfo = PoolInfo($topool);
    if (hasEditTeamsRight($poolInfo['series'])) {
        if (PoolMoveExist($frompool, $fromplacing)) {
            return 0;
        }

        $query = sprintf(
            "INSERT INTO uo_scheduling_name
                (name) VALUES ('%s')",
            DBEscapeString($pteamname),
        );

        $pteam = DBQueryInsert($query);

        $query = sprintf(
            "INSERT INTO uo_moveteams
                (frompool, topool, fromplacing, torank, scheduling_id, ismoved)
                VALUES (%d,%d,%d,%d, %d, 0)",
            (int) $frompool,
            (int) $topool,
            (int) $fromplacing,
            (int) $torank,
            (int) $pteam,
        );

        $moveId = DBQueryInsert($query);
        CacheForgetNamespace('pool_moved_placings');
        return $moveId;
    } else {
        die('Insufficient rights to add pool moves');
    }
}

/**
 * Updates move parameters.
 *
 * @param int $frompool - move from pool
 * @param int $oldfpos - old from placing value
 * @param int $fromplacing - new from placing value
 * @param int $torank - new to rank value
 */
function PoolSetMove($frompool, $oldfpos, $fromplacing, $torank)
{
    $poolInfo = PoolInfo($frompool);
    if (hasEditTeamsRight($poolInfo['series'])) {

        $query = sprintf(
            "UPDATE uo_moveteams SET fromplacing=%d, torank=%d
                WHERE frompool=%d AND fromplacing=%d",
            (int) $fromplacing,
            (int) $torank,
            (int) $frompool,
            (int) $oldfpos,
        );

        $result = DBQuery($query);
        CacheForgetNamespace('pool_moved_placings');
        return $result;
    } else {
        die('Insufficient rights to add pool moves');
    }
}


/**
 * Makes moves to given pool.
 *
 * @param int $poolId - pool to moves are done.
 */
function PoolMakeMoves($poolId)
{
    $poolInfo = PoolInfo($poolId);
    if (hasEditTeamsRight($poolInfo['series'])) {
        //move teams
        $movesMade = false;
        $moves = PoolMovingsToPool($poolId);
        $topool = 0;
        foreach ($moves as $row) {
            //store target pool
            if (!$topool) {
                $topool = $row['topool'];
            }

            //add team to target pool
            $team = PoolTeamFromStandings($row['frompool'], $row['fromplacing'], $poolInfo['type'] != 2); // do not count BYE team if we are moving to a playoff pool
            $teamId = empty($team['team_id']) ? null : (int) $team['team_id'];
            if (!$teamId) {
                continue;
            }

            PoolAddTeam($row['topool'], $teamId, $row['torank'], true);

            //replace pseudo team with real team in games
            $teamSql = (string) $teamId;
            if (isRespTeamHomeTeam()) {
                $query = sprintf(
                    "UPDATE uo_game SET
                    hometeam=%s, respteam=%s WHERE scheduling_name_home=%d AND scheduling_name_home!=0",
                    $teamSql,
                    $teamSql,
                    (int) $row['scheduling_id'],
                );
            } else {
                $query = sprintf(
                    "UPDATE uo_game SET
                    hometeam=%s WHERE scheduling_name_home=%d AND scheduling_name_home!=0",
                    $teamSql,
                    (int) $row['scheduling_id'],
                );
            }

            DBQuery($query);

            $query = sprintf(
                "UPDATE uo_game SET visitorteam=%s WHERE scheduling_name_visitor=%d AND scheduling_name_visitor!=0",
                $teamSql,
                (int) $row['scheduling_id'],
            );

            DBQuery($query);

            //set move done
            $query = sprintf(
                "UPDATE uo_moveteams SET ismoved='1' WHERE frompool=%d AND fromplacing=%d",
                (int) $row['frompool'],
                (int) $row['fromplacing'],
            );

            DBQuery($query);
            $movesMade = true;
        }

        if ($movesMade) {
            LogPoolUpdate($poolId, "Teams moved");
        }

        //games to move
        $poolinfo = PoolInfo($poolId);
        $mvgames = intval($poolinfo['mvgames']);
        $games = PoolGetGamesToMove($poolId, $mvgames);
        foreach ($games as $id) {
            $query = sprintf(
                "INSERT IGNORE INTO uo_game_pool
                    (game, pool, timetable)
                    VALUES (%d, %d, 0)",
                (int) $id,
                (int) $topool,
            );

            $result = DBQuery($query);
        }
    } else {
        die('Insufficient rights to move teams');
    }
}

/**
 * Makes move to given pool.
 *
 * @param int $frompool - pool from move.
 * @param int $fromplacing - position from move.
 * @param boolean $checkrights check edit teams privilege, defaults to true
 */
function PoolMakeMove($frompool, $fromplacing, $checkrights = true)
{
    $poolInfo = PoolInfo($frompool);
    $seasonId = SeriesSeasonId($poolInfo['series']);
    $bypassReadonlyAllowed = !$checkrights && (!isEventReadonly($seasonId) || canBypassEventReadonly($seasonId));
    if ($bypassReadonlyAllowed || hasEditTeamsRight($poolInfo['series'])) {
        //move teams
        $query = sprintf(
            "SELECT pmt.*, ps.name, sn.name AS sname
        FROM uo_moveteams pmt
        LEFT JOIN uo_pool ps ON(ps.pool_id=pmt.frompool)
        LEFT JOIN uo_scheduling_name sn ON(pmt.scheduling_id=sn.scheduling_id)
        WHERE pmt.frompool = %d AND pmt.fromplacing = %d
        ORDER BY pmt.torank ASC",
            (int) $frompool,
            (int) $fromplacing,
        );
        $row = DBQueryToRow($query);
        if (!$row) {
            return;
        }
        // add team to target pool
        $team = PoolTeamFromStandings($row['frompool'], $row['fromplacing'], $poolInfo['type'] != 2); // do not count BYE team if we are moving to a playoff pool
        $teamId = empty($team['team_id']) ? null : (int) $team['team_id'];
        if (!$teamId) {
            return;
        }

        // delete previously moved team
        $previous = PoolTeamFromInitialRank($row['topool'], $row['torank']);
        if (!empty($previous) && CanDeleteTeamFromPool($row['topool'], $previous['team_id'])) {
            PoolDeleteTeam($row['topool'], $previous['team_id'], $checkrights);
        }

        PoolAddTeam($row['topool'], $teamId, $row['torank'], true, $checkrights);

        // replace pseudo team with real team in games
        $teamSql = (string) $teamId;
        if (isRespTeamHomeTeam()) {
            $query = sprintf(
                "UPDATE uo_game SET
                    hometeam=%s, respteam=%s WHERE scheduling_name_home=%d AND scheduling_name_home!=0",
                $teamSql,
                $teamSql,
                (int) $row['scheduling_id'],
            );
        } else {
            $query = sprintf(
                "UPDATE uo_game SET
                    hometeam=%s WHERE scheduling_name_home=%d AND scheduling_name_home!=0",
                $teamSql,
                (int) $row['scheduling_id'],
            );
        }

        DBQuery($query);

        $query = sprintf(
            "UPDATE uo_game SET visitorteam=%s WHERE scheduling_name_visitor=%d AND scheduling_name_visitor!=0",
            $teamSql,
            (int) $row['scheduling_id'],
        );

        DBQuery($query);

        // set move done
        $query = sprintf(
            "UPDATE uo_moveteams SET ismoved='1' WHERE frompool=%d AND fromplacing=%d",
            (int) $row['frompool'],
            (int) $row['fromplacing'],
        );

        DBQuery($query);

        LogPoolUpdate($row['frompool'], "Teams moved");
    } else {
        die('Insufficient rights to move teams');
    }
}
/**
 * Delete a move from pool.
 *
 * @param int $frompool - move is from pool
 * @param int $fromplacing - move is from position
 * @return string|null scheduling name that generated games still use, or null
 */
function PoolDeleteMove($frompool, $fromplacing)
{
    $poolInfo = PoolInfo($frompool);
    if (hasEditTeamsRight($poolInfo['series'])) {
        // Generated games keep the move's scheduling name and are not updated
        // by a later move, so report the name for the page to warn about.
        $frompool = (int) $frompool;
        $fromplacing = (int) $fromplacing;
        return DBRunTransaction(function () use ($frompool, $fromplacing) {
            $where = "mt.frompool=$frompool AND mt.fromplacing=$fromplacing";
            $move = DBQueryToRowUncached("SELECT mt.scheduling_id, sn.name,
                EXISTS (SELECT 1 FROM uo_game g WHERE mt.scheduling_id
                    IN (g.scheduling_name_home,g.scheduling_name_visitor)) AS used
                FROM uo_moveteams mt LEFT JOIN uo_scheduling_name sn ON sn.scheduling_id=mt.scheduling_id
                WHERE $where FOR UPDATE");
            DBExecute("DELETE mt FROM uo_moveteams mt WHERE $where");
            DeleteUnusedSchedulingNames([$move['scheduling_id'] ?? null]);
            CacheForgetNamespace('pool_moved_placings');
            return empty($move['used']) ? null : $move['name'];
        });
    } else {
        die('Insufficient rights to move teams');
    }
}

/**
 * Undo move.
 *
 * @param int $frompool - move is from pool
 * @param int $fromplacing - move is from position
 * @param int $topool - move is to pool
 */
function PoolUndoMove($frompool, $fromplacing, $topool)
{
    $frompool = (int) $frompool;
    $fromplacing = (int) $fromplacing;
    $topool = (int) $topool;
    $poolInfo = PoolInfo($frompool);
    $toPoolInfo = PoolInfo($topool);
    if (!$poolInfo || !$toPoolInfo || !hasEditTeamsRight($poolInfo['series']) || !hasEditTeamsRight($toPoolInfo['series'])) {
        die('Insufficient rights to move teams');
    }

    DBRunTransaction(function () use ($frompool, $fromplacing, $topool, $poolInfo, $toPoolInfo) {
        $where = "frompool=$frompool AND fromplacing=$fromplacing AND topool=$topool";
        $move = DBQueryToRowUncached("SELECT scheduling_id, ismoved FROM uo_moveteams WHERE $where FOR UPDATE");
        if (!$move || !$move['ismoved']) {
            return;
        }
        $team = PoolTeamFromStandings($frompool, $fromplacing, $poolInfo['type'] != 2);
        if (!empty($team['team_id']) && !CanDeleteTeamFromPool($topool, $team['team_id'])) {
            return;
        }

        $carryover = PoolGetGamesToMove($topool, (int) $toPoolInfo['mvgames'], true);
        DBExecute("UPDATE uo_moveteams SET ismoved=0 WHERE $where");
        $removed = array_diff($carryover, PoolGetGamesToMove($topool, (int) $toPoolInfo['mvgames'], true));
        if ($removed !== []) {
            $games = implode(',', array_map('intval', $removed));
            DBExecute("DELETE FROM uo_game_pool WHERE pool=$topool AND timetable=0 AND game IN ($games)");
        }

        $name = (int) $move['scheduling_id'];
        if ($name > 0) {
            DBExecute("UPDATE uo_game g JOIN uo_game_pool gp ON gp.game=g.game_id AND gp.timetable=1
                SET g.respteam=IF(g.respteam=g.hometeam,$name,NULL), g.hometeam=NULL
                WHERE gp.pool=$topool AND g.scheduling_name_home=$name");
            DBExecute("UPDATE uo_game g JOIN uo_game_pool gp ON gp.game=g.game_id AND gp.timetable=1
                SET g.visitorteam=NULL WHERE gp.pool=$topool AND g.scheduling_name_visitor=$name");
        }
        if (!empty($team['team_id'])) {
            PoolDeleteTeam($topool, $team['team_id']);
        }
        CacheForgetNamespace('pool_moved_placings');
    });
}

/** Remove only supplied scheduling names that no surviving game or move uses. */
function DeleteUnusedSchedulingNames(array $nameIds)
{
    $nameIds = array_filter(array_unique(array_map('intval', $nameIds)));
    if ($nameIds === []) {
        return;
    }
    $ids = implode(',', $nameIds);
    DBExecute("DELETE sn FROM uo_scheduling_name sn WHERE sn.scheduling_id IN ($ids)
        AND NOT EXISTS (SELECT 1 FROM uo_moveteams m WHERE m.scheduling_id=sn.scheduling_id)
        AND NOT EXISTS (SELECT 1 FROM uo_specialranking r WHERE r.scheduling_id=sn.scheduling_id)
        AND NOT EXISTS (SELECT 1 FROM uo_game g WHERE sn.scheduling_id
            IN (g.name,g.scheduling_name_home,g.scheduling_name_visitor,IF(g.hometeam IS NULL,g.respteam,NULL)))");
}

function PoolConfirmMoves($poolId, $visible = null)
{
    $poolInfo = PoolInfo($poolId);
    if (!$poolInfo || !hasEditTeamsRight($poolInfo['series'])) {
        die('Insufficient rights to move teams');
    }
    PoolMakeMoves($poolId);
    // Check if a BYE team has been scheduled. If so, fill in standard result
    $changes = CheckBYE($poolId);
    if ($changes > 0) {
        // check if the game with the BYE team is scheduled. If so, exchange it with the game that is not scheduled.
        CheckBYESchedule($poolId);
    }

    ResolvePoolStandings($poolId);

    if (isset($visible)) {
        SetPoolVisibility($poolId, $visible);
    }
}

/**
 * Set team's scheduling name in pool.
 * Enter description here ...
 * @param int $scheduling_id
 * @param string $name
 * @param string $season
 */
function PoolSetSchedulingName($scheduling_id, $name, $season)
{
    $usedBySeason = DBQueryToValue(sprintf(
        "SELECT 1 FROM uo_moveteams m
            INNER JOIN uo_pool p ON (p.pool_id=m.topool)
            INNER JOIN uo_series ser ON (ser.series_id=p.series)
            WHERE m.scheduling_id=%1\$d AND ser.season='%2\$s'
        UNION
        SELECT 1 FROM uo_game g
            INNER JOIN uo_game_pool gp ON (gp.game=g.game_id)
            INNER JOIN uo_pool p ON (p.pool_id=gp.pool)
            INNER JOIN uo_series ser ON (ser.series_id=p.series)
            WHERE (g.scheduling_name_home=%1\$d OR g.scheduling_name_visitor=%1\$d OR g.name=%1\$d)
            AND ser.season='%2\$s'
        LIMIT 1",
        (int) $scheduling_id,
        DBEscapeString($season),
    ));
    if (isSeasonAdmin($season) && $usedBySeason) {
        $query = sprintf(
            "UPDATE uo_scheduling_name SET name='%s' WHERE scheduling_id=%d",
            DBEscapeString($name),
            (int) $scheduling_id,
        );

        DBQuery($query);
    } else {
        die('Insufficient rights to change scheduling names');
    }
}

/**
 * Test if games can be generated to given pool.
 *
 * @param int $poolId
 * @return bool true if games can be generated
 */
function CanGenerateGames($poolId)
{
    $query = sprintf(
        "SELECT count(*) FROM uo_game_pool WHERE pool=%d AND timetable=1",
        (int) $poolId,
    );
    return DBQueryToValue($query) == 0;
}

/**
 * Test if there is real teams in pool.
 *
 * @param int $poolId
 * @return bool true if there are no real teams in pool
 */
function PseudoTeamsOnly($poolId)
{
    $query = sprintf(
        "SELECT count(*) FROM uo_moveteams WHERE topool=%d AND ismoved=0 AND scheduling_id IS NOT NULL",
        (int) $poolId,
    );
    $result = DBQueryToValue($query);
    if ($result > 0) {
        return true;
    } else {
        return false;
    }
}

/**
 * Test if pool can be deleted.
 *
 * @param int $poolId
 */
function CanDeletePool($poolId)
{
    $poolId = (int) $poolId;
    return (bool) DBQueryToValueUncached("SELECT 1 FROM uo_pool p WHERE p.pool_id=$poolId
        AND NOT EXISTS (SELECT 1 FROM uo_team WHERE pool=p.pool_id)
        AND NOT EXISTS (SELECT 1 FROM uo_game_pool WHERE pool=p.pool_id)");
}

/**
 * Test if team can be deleted from pool
 *
 * @param int $poolId
 * @param int $teamId
 */
function CanDeleteTeamFromPool($poolId, $teamId)
{
    $query = sprintf(
        "SELECT count(*) FROM uo_game g
            INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
            WHERE gp.pool=%d AND ((g.hometeam='%s' OR g.visitorteam='%s') AND (g.homescore>0 OR g.visitorscore>0 OR g.hasstarted>0))",
        (int) $poolId,
        (int) $teamId,
        (int) $teamId,
    );
    $count = DBQueryToValue($query);

    if ($count == 0) {
        $query = sprintf(
            "SELECT count(*) FROM uo_game_pool
                          LEFT JOIN uo_game ON (uo_game_pool.game=uo_game.game_id)
                          WHERE uo_game_pool.pool=%d AND ((hometeam='%s' OR visitorteam='%s')
                            AND (homescore>0 OR visitorscore>0 OR hasstarted>0)) AND uo_game_pool.timetable=1",
            (int) $poolId,
            (int) $teamId,
            (int) $teamId,
        );
        $result = DBQueryToValue($query);
        if ($result == 0) {
            return true;
        }
    }
    return false;
}

/**
 * Add a game into pool.
 *
 * @param int $poolId - pool to add
 * @param int $home - home team id
 * @param int $away - away team id
 * @param boolean $psudoteams - true if scheduling ids used instead of team ids
 * @param boolean $homeresp - true if home team is responsible for the game's scoresheet
 */
function PoolAddGame($poolId, $home, $away, $psudoteams = false, $homeresp = false)
{
    $poolInfo = PoolInfo($poolId);
    if (hasEditTeamsRight($poolInfo['series'])) {

        if ($psudoteams) {
            $hometeam = "scheduling_name_home";
            $visitorteam = "scheduling_name_visitor";
        } else {
            $hometeam = "hometeam";
            $visitorteam = "visitorteam";
        }
        if ($homeresp) {

            $query = sprintf(
                "INSERT INTO uo_game ($hometeam, $visitorteam, valid, respteam)
                    values (%d, %d, 1, %d)",
                (int) $home,
                (int) $away,
                (int) $home,
            );
        } else {
            $query = sprintf(
                "INSERT INTO uo_game ($hometeam, $visitorteam, valid)
                    values (%d, %d, 1)",
                (int) $home,
                (int) $away,
            );
        }
        $id = DBQueryInsert($query);
        $query = sprintf(
            "INSERT INTO uo_game_pool (game, pool, timetable) VALUES (%d, %d, 1)",
            (int) $id,
            (int) $poolId,
        );
        DBQuery($query);
        LogPoolUpdate($poolId, "Game added");
    } else {
        die('Insufficient rights to add games');
    }
}


function PlayoffGenerationEntrants($poolId): array
{
    $entrants = PoolTeams($poolId, 'seed');
    $occupied = array_fill_keys(array_column($entrants, 'Rank'), true);
    foreach (PoolMovingsToPool($poolId) as $move) {
        if ($move['scheduling_id'] !== null && !isset($occupied[$move['torank']])) {
            $entrants[] = [
                'Rank' => $move['torank'],
                'name' => $move['sname'],
                'scheduling_id' => $move['scheduling_id'],
            ];
        }
    }
    usort($entrants, static fn($a, $b) => (int) $a['Rank'] <=> (int) $b['Rank']);
    return $entrants;
}

/** Resolve the entrants and template used to generate a playoff's rounds. */
function PlayoffGenerationTemplate(array $poolInfo): array
{
    $entrants = PlayoffGenerationEntrants($poolInfo['pool_id']);

    $teams = count($entrants);
    $rounds = 0;
    $roundsToWin = $teams === 6 ? 4 : ($teams + 1) / 2;
    while ($roundsToWin >= 1) {
        $roundsToWin /= 2;
        $rounds++;
    }

    $layout = PlayoffLayout($teams, $rounds, $poolInfo['playoff_template']);
    $moves = PlayoffTemplateMoves($layout['html'], $rounds, $teams);
    // The fallback splits the even part of the draw in half each round.
    // Every slice must contain complete pairs before it can be split again.
    $balanced = $rounds < 2 || ($teams - ($teams % 2)) % (2 ** ($rounds - 1)) === 0;
    return [
        'entrants' => $entrants,
        'rounds' => $rounds,
        'moves' => $moves,
        'needsTemplate' => !$moves && !$balanced,
    ] + $layout;
}

/** Read the movement rows from a rendered JSON or legacy HTML template. */
function PlayoffTemplateMoves(string $html, int $rounds, ?int $teams = null): array
{
    $moves = [];
    if (preg_match('/^<!--\s*corresponding moves:\s*\r?\n(.*?)\r?\n?-->/s', $html, $match)) {
        foreach (preg_split('/\r?\n/', $match[1]) as $move) {
            $move = trim($move);
            if ($move !== '') {
                $positions = preg_split('/\s+/', $move);
                $teams ??= count($positions);
                $sorted = $positions;
                sort($sorted, SORT_NUMERIC);
                if ($sorted !== array_map('strval', range(1, $teams))) {
                    return [];
                }
                $moves[] = $positions;
            }
        }
    }
    return count($moves) === $rounds ? $moves : [];
}

/**
 * Creates playoff tree according team numbers in pool and moves between sub-pools.
 *
 * @param int $poolId
 * @param boolean $generate - true if pools are actually generated
 */
function GeneratePlayoffPools($poolId, $generate = true)
{
    $poolInfo = PoolInfo($poolId);
    if (hasEditTeamsRight($poolInfo['series'])) {

        $pools = [];
        $previous = $poolInfo;
        $seen = [(int) $poolId => true];
        while (!empty($previous['follower'])) {
            $nextId = (int) $previous['follower'];
            $next = PoolInfo($nextId);
            if (!$next) {
                break;
            }
            if (isset($seen[$nextId]) || $next['series'] !== $poolInfo['series'] || (int) $next['type'] !== 2) {
                return $pools;
            }
            $pools[] = $previous = $next;
            $seen[$nextId] = true;
        }

        if ($pools && $previous['placementpool']) {
            return $pools;
        }
        $layout = PlayoffGenerationTemplate($poolInfo);
        $teams = count($layout['entrants']);
        $rounds = $layout['rounds'];
        $nextRound = count($pools) + 1;
        $prevpoolId = $previous['pool_id'];
        if ($nextRound >= $rounds || $layout['needsTemplate'] || PoolMovingsFromPool($prevpoolId)) {
            return $pools;
        }
        $moves = $layout['moves'];
        $specialmoves = $moves !== [];

        $poolInfo['specialmoves'] = $specialmoves;

        //echo "<p>rounds to win $rounds</p>";
        $realteams = $teams; // real number of teams
        if (is_odd($teams)) { // support for odd number of teams in playoff
            $teams--; // pretend that there is an even number of teams
        }
        $offset = $teams / (2 ** ($nextRound - 1));
        $name = "Round 1";
        $prevname = "R1";
        $poolname = $poolInfo['name'];

        //first round is played in master pool
        for ($i = $nextRound; $i < $rounds; $i++) {

            if ($rounds - $i == 1) {
                $name = "Finals";
                $prevname = "SF";
            } elseif ($rounds - $i == 2) {
                $name = "Semifinals";
                $prevname = "QF";
            } elseif ($rounds - $i == 3) {
                $name = "Quarterfinals";
                $prevname = "R" . $i;
            } else {
                $name = "Round " . ($i + 1);
                $prevname = "R" . $i;
            }

            if ($generate) {
                //create pool
                $name = $poolname . " " . $name;
                $id = PoolFromAnotherPool($poolInfo['series'], $name, $poolInfo['ordering'] . $i, $prevpoolId, true);
                if (!empty($poolInfo['visible'])) {
                    SetPoolVisibility($id, 1);
                }
                if ($rounds - $i == 1) {
                    DBQuery("UPDATE uo_pool SET placementpool=1 WHERE pool_id=$id");
                }

                //add moves

                if ($specialmoves) { // use specialmoves from HTML comment
                    for ($j = 0; $j < $realteams; $j++) {
                        $frompos = (int) $moves[$i - 1][$j];
                        if ($frompos == $realteams && $realteams > $teams) { // in case of odd number of teams
                            $movename = $prevname . " Team " . $realteams;
                        } elseif (is_odd($frompos)) {
                            $movename = $prevname . " Winner " . (((int) $frompos + 1) / 2);
                        } else {
                            $movename = $prevname . " Loser " . ((int) $frompos / 2);
                        }
                        PoolAddMove($prevpoolId, $id, $frompos, $j + 1, $movename);

                        if ($i == $rounds - 1) { // add also the special ranking moves
                            AddSpecialRankingRule($id, (int) $moves[$i][$j], $j + 1, " Rank " . ($j + 1));
                        }
                    }
                } else { // do standard moves as before
                    $totwinners = 0;
                    $totlosers = 0;
                    //loop pool in slice according round going
                    for ($j = 0; $j < $teams; $j = $j + $offset) {

                        $winners = 0;
                        $losers = 0;
                        //handle teams in pairs: winner odd and loser in even number
                        for ($k = 0; $k < $offset; $k = $k + 2) {

                            //winners
                            $winners++;
                            $totwinners++;
                            $frompos = $j + $k + 1;
                            $torank = $j + $winners;
                            PoolAddMove($prevpoolId, $id, $frompos, $torank, "$prevname Winner $totwinners");

                            //losers
                            $losers++;
                            $totlosers++;
                            $frompos = $j + $k + 2;
                            $torank = $j + $offset / 2 + $losers;
                            PoolAddMove($prevpoolId, $id, $frompos, $torank, "$prevname Loser $totlosers");
                        }
                    }
                    // in case of odd number of teams:
                    for ($k = $j; $k < $realteams; $k++) {
                        // echo "adding extra move ".($k+1)."<br>";
                        $frompos = $k + 1;
                        $torank = $k + 1;
                        PoolAddMove($prevpoolId, $id, $frompos, $torank, "$prevname Team $k");
                    }
                }

                $pools[] = PoolInfo($id);
                $prevpoolId = $id;
            } else {
                $pools[] = ['pool_id' => null, 'name' => $poolname . " " . $name] + $poolInfo;
            }
            $offset = $offset / 2;
        }

        return $pools;
    } else {
        die('Insufficient rights to add games');
    }
}

/** Whether the playoff has fixtures or follower rounds still to generate. */
function CanGeneratePlayoffGames(int $poolId): bool
{
    if ((int) PoolPlayoffRoot($poolId) === $poolId && PlayoffGenerationTemplate(PoolInfo($poolId))['needsTemplate']) {
        return false;
    }
    if (CanGenerateGames($poolId)) {
        return true;
    }
    if ((int) PoolPlayoffRoot($poolId) !== $poolId || !hasEditTeamsRight(PoolInfo($poolId)['series'])) {
        return false;
    }
    foreach (GeneratePlayoffPools($poolId, false) as $round) {
        if ($round['pool_id'] === null || CanGenerateGames($round['pool_id'])) {
            return true;
        }
    }
    return false;
}

/** Generate absent playoff rounds and fixtures without replacing existing games. */
function GeneratePlayoffGames(int $poolId, int $rounds, bool $homeresp = false): bool
{
    $pool = PoolInfo($poolId);
    if (!hasEditTeamsRight($pool['series'])) {
        die('Insufficient rights to add games');
    }
    $rootId = (int) PoolPlayoffRoot($poolId);
    DBTransactionBegin();
    try {
        DBQueryToValueUncached("SELECT pool_id FROM uo_pool WHERE pool_id=$rootId FOR UPDATE");
        if ($rootId === $poolId && PlayoffGenerationTemplate($pool)['needsTemplate']) {
            DBTransactionCommit();
            return false;
        }
        $generated = CanGenerateGames($poolId);
        if ($generated) {
            GenerateGames($poolId, $rounds, true, false, $homeresp);
        }
        if ($rootId === $poolId) {
            foreach (GeneratePlayoffPools($poolId) as $round) {
                if (CanGenerateGames($round['pool_id'])) {
                    GenerateGames($round['pool_id'], $rounds);
                    $generated = true;
                }
            }
        }
        DBTransactionCommit();
        return $generated;
    } catch (Throwable $error) {
        DBTransactionRollback();
        throw $error;
    }
}

/**
 * Generate games into pool.
 *
 * @param int $poolId
 * @param int $rounds - how many rounds f.ex. in Round Robin pool
 * @param boolean $generate - true if games are created
 * @param boolean $nomutual - true when no mutual games are created in case that teams are moved from same pool.
 * @param boolean $homeresp - true if home team is responsible for the scoresheet.
 */
function GenerateGames($poolId, $rounds = 1, $generate = true, $nomutual = false, $homeresp = false)
{
    $poolInfo = PoolInfo($poolId);
    if (hasEditTeamsRight($poolInfo['series'])) {
        if (CanGenerateGames($poolId)) {

            $pseudoteams = false;
            $poolInfo = PoolInfo($poolId);
            $poolType = (int) $poolInfo['type'];
            if ($poolType === 2) {
                $entrants = PlayoffGenerationEntrants($poolId);
                $teams = array_keys($entrants);
                $schedulingCount = count(array_column($entrants, 'scheduling_id'));
                $pseudoteams = $schedulingCount > 0 && $schedulingCount === count($entrants);
                $mixed = $schedulingCount > 0 && !$pseudoteams;
            } else {
                $query = sprintf(
                    "SELECT team.team_id from uo_team_pool as tp left join uo_team team
                    on (tp.team = team.team_id) WHERE tp.pool=%d ORDER BY tp.rank",
                    (int) $poolId,
                );
                $result = DBQuery($query);

                if (mysqli_num_rows($result) == 0) {
                    $pseudoteams = true;
                    $query = sprintf(
                        "SELECT pt.scheduling_id AS team_id from uo_scheduling_name pt
                        LEFT JOIN uo_moveteams mt ON(pt.scheduling_id = mt.scheduling_id)
                        WHERE mt.topool=%d ORDER BY mt.torank",
                        (int) $poolId,
                    );
                    $result = DBQuery($query);
                }

                $teams = [];
                while ($row = mysqli_fetch_row($result)) {
                    $teams[] = $row[0];
                }
            }

            $games = [];
            $homeTeamMode = isset($poolInfo['season']) ? (int) SeasonHomeTeamMode($poolInfo['season']) : 0;

            // Pool type 1 = round robin.
            if ($poolType === 1) {
                for ($r = 0; $r < $rounds; $r++) {
                    for ($i = 0; $i < count($teams); $i++) {
                        $skipped = 0;
                        for ($j = count($teams) - 1; $j > $i; $j--) {
                            //do not generate mutual games if teams are moved from same pools
                            if ($nomutual) {
                                if ($pseudoteams) {
                                    $homepool = PoolGetFromPoolBySchedulingId($teams[$i]);
                                    $awaypool = PoolGetFromPoolBySchedulingId($teams[$j]);
                                    if ($homepool == $awaypool) {
                                        $skipped++;
                                        continue;
                                    }
                                } else {
                                    $homepool = PoolGetFromPoolByTeamId($poolId, $teams[$i]);
                                    $awaypool = PoolGetFromPoolByTeamId($poolId, $teams[$j]);
                                    if ($homepool == $awaypool) {
                                        $skipped++;
                                        continue;
                                    }
                                }
                            }
                            $game = ResolveGeneratedGameHomeAway($poolInfo['type'], $homeTeamMode, $teams[$i], $teams[$j], $r, $i + $r, $j + $skipped);

                            $games[] = $game;
                        }
                    }
                }
                // Pool type 2 = playoff.
            } elseif ($poolType === 2) {
                for ($r = 0; $r < $rounds; $r++) {
                    for ($i = 0; $i < count($teams); $i += 2) {

                        //support for odd numbers of team
                        if ($i + 1 < count($teams)) {
                            $game = ResolveGeneratedGameHomeAway($poolInfo['type'], $homeTeamMode, $teams[$i], $teams[$i + 1], $r);
                            $home = $entrants[$game['home']];
                            $away = $entrants[$game['away']];
                            $game['home'] = (int) ($home['scheduling_id'] ?? $home['team_id']);
                            $game['away'] = (int) ($away['scheduling_id'] ?? $away['team_id']);
                            if ($mixed) {
                                $game['homeScheduling'] = isset($home['scheduling_id']);
                                $game['awayScheduling'] = isset($away['scheduling_id']);
                            }
                            $games[] = $game;
                        }
                    }
                }
                // Pool type 3 = Swiss draw.
            } elseif ($poolType === 3) {
                if (count($teams) % 2 == 1) {
                    $games[] = false;
                } else {
                    if ($poolInfo['continuingpool']) {
                        // if it's a continuation pool, team 1 plays team 2, etc.
                        for ($i = 0; $i < count($teams); $i += 2) {
                            $game = ResolveGeneratedGameHomeAway($poolInfo['type'], $homeTeamMode, $teams[$i], $teams[$i + 1]);
                            $games[] = $game;
                        }
                    } else {
                        // for the first round, for 2n teams (has to be even)
                        // team 1 plays team n+1, 2 plays n+2 etc.
                        $halfnbteams = count($teams) / 2;
                        for ($i = 0; $i < $halfnbteams; $i++) {
                            $game = ResolveGeneratedGameHomeAway($poolInfo['type'], $homeTeamMode, $teams[$i], $teams[$i + $halfnbteams]);
                            $games[] = $game;
                        }
                    }
                }
                // Pool type 4 = crossmatch.
            } elseif ($poolType === 4) {
                for ($r = 0; $r < $rounds; $r++) {
                    for ($i = 0; $i < count($teams); $i += 2) {

                        //support for odd numbers of team
                        if ($i + 1 < count($teams)) {
                            $game = ResolveGeneratedGameHomeAway($poolInfo['type'], $homeTeamMode, $teams[$i], $teams[$i + 1], $r);
                            $games[] = $game;
                        }
                    }
                }
            }

            if ($generate) {
                foreach ($games as $game) {
                    $homeColumn = ($game['homeScheduling'] ?? $pseudoteams) ? 'scheduling_name_home' : 'hometeam';
                    $awayColumn = ($game['awayScheduling'] ?? $pseudoteams) ? 'scheduling_name_visitor' : 'visitorteam';
                    $query = sprintf(
                        "INSERT INTO uo_game ($homeColumn, $awayColumn, valid, respteam) VALUES (%d, %d, 1, %s)",
                        (int) $game['home'],
                        (int) $game['away'],
                        $homeresp ? (string) (int) $game['home'] : 'NULL',
                    );
                    $gameId = DBQueryInsert($query);
                    $query = sprintf(
                        "INSERT INTO uo_game_pool (game, pool, timetable) VALUES (%d, %d, 1)",
                        (int) $gameId,
                        (int) $poolId,
                    );
                    DBQuery($query);
                    // check if a game with the BYE team has been added
                    // if yes, automatically fill in the score
                    CheckBYE($poolId);
                    LogPoolUpdate($poolId, "Games generated");
                }
            }
            return $games;
        }
    } else {
        die('Insufficient rights to add games');
    }
}

/**
 * Resolves home and away teams for a generated game.
 *
 * Method 0 keeps the legacy balancing rules:
 * - pool type 1 (round robin): use the existing parity-based balancing rule
 * - pool types 2 and 4 (playoff / crossmatch): alternate by round
 * - pool type 3 (Swiss draw): keep generator order
 *
 * Method 1 keeps the higher-ranked side at home, so the first generated team
 * stays home regardless of pool type.
 *
 * @param int $poolType
 * @param int $homeTeamMode
 * @param int $firstTeam
 * @param int $secondTeam
 * @param int $round
 * @param int $flipIndexI
 * @param int $flipIndexJ
 * @return array
 */
function ResolveGeneratedGameHomeAway($poolType, $homeTeamMode, $firstTeam, $secondTeam, $round = 0, $flipIndexI = 0, $flipIndexJ = 0)
{
    $game = [
        "home" => (int) $firstTeam,
        "away" => (int) $secondTeam,
    ];

    // Method 1: higher-ranked / earlier generated team stays home.
    if ((int) $homeTeamMode === 1) {
        return $game;
    }

    // Method 0 + pool type 1: use the existing round-robin parity rule.
    if ((int) $poolType === 1) {
        $swapHomeAway = is_odd($flipIndexI) ? is_odd($flipIndexJ) : !is_odd($flipIndexJ);
        if ($swapHomeAway) {
            $game['home'] = (int) $secondTeam;
            $game['away'] = (int) $firstTeam;
        }
        return $game;
    }

    // Method 0 + pool types 2/4: alternate home team by round.
    if ((int) $poolType === 2 || (int) $poolType === 4) {
        if (is_odd($round)) {
            $game['home'] = (int) $secondTeam;
            $game['away'] = (int) $firstTeam;
        }
    }

    // Method 0 + pool type 3: keep Swiss-draw generator order.
    return $game;
}

/**
 * Export pool parameters to CSV format.
 *
 * @param string $season
 * @param string $separator
 */
function PoolsToCsv($season, $separator)
{

    $result = [];

    $pools = SeasonPools($season, true, true);
    foreach ($pools as $pool) {
        $poolinfo = PoolInfo($pool['pool_id']);
        $standings = PoolTeams($poolinfo['pool_id'], "rank");


        foreach ($standings as $row) {

            $stats = TeamStatsByPool($poolinfo['pool_id'], $row['team_id']);
            $points = TeamPointsByPool($poolinfo['pool_id'], $row['team_id']);

            $poolrow = [
                "Division" => $poolinfo['seriesname'],
                "Pool" => $poolinfo['name'],
                "Standing" => $row['activerank'],
                "Team" => $row['name'],
                "Games" => $stats['games'],
                "Wins" => $stats['wins'],
                "Losses" => intval($stats['games']) - intval($stats['wins']),
                "GoalsFor" => $points['scores'],
                "GoalsAgainst" => $points['against'],
                "GoalsDiff" => intval($points['scores']) - intval($points['against']),
            ];

            $result[] = $poolrow;
        }
    }

    return ArrayToCsv($result, $separator);
}

function SeriesRanking($series_id)
{
    $ranking = [];
    $ppools = SeriesPlacementPoolIds($series_id);
    foreach ($ppools as $ppool) {
        $teams = PoolTeams($ppool['pool_id']);
        $steams = PoolSchedulingTeams($ppool['pool_id']);
        $movedPlacings = PoolMovedPlacings($ppool['pool_id']);
        if (count($teams) < count($steams)) {
            $totalteams = count($steams);
        } else {
            $totalteams = count($teams);
        }

        // Teams sharing an activerank all sit on the first placing of the tie and
        // take the next placings' slots, so each placing yields one row and the
        // tied rows carry the shared overall standing. A moved placing still
        // takes its slot of a tie, so later placings stay aligned.
        $tied = [];
        $isTie = false;
        $tiedStanding = null;
        for ($i = 1; $i <= $totalteams; $i++) {
            if (empty($tied)) {
                $tied = PoolTeamsFromStandings($ppool['pool_id'], $i);
                $isTie = count($tied) > 1;
                $tiedStanding = null;
            }
            $team = array_shift($tied) ?? ['team_id' => null, 'name' => '', 'activerank' => null, 'flagfile' => null];
            if (isset($movedPlacings[$i])) {
                continue;
            }
            if ($isTie) {
                $tiedStanding ??= count($ranking) + 1;
                $team['standing'] = $tiedStanding;
            }
            $gamesleft = 1;
            if (isset($team['team_id'])) {
                $gamesleft = count(TeamPoolGamesLeft($team['team_id'], $ppool['pool_id']));
            }

            if ($ppool['played'] || ($ppool['type'] == 2 && $gamesleft == 0)) {
                $team['placement'] = $i;
                $ranking[] = $team;
            } else {
                $ranking[] = null;
            }
        }
    }
    return $ranking;
}

/** Render a versioned data-only bracket into the existing placeholder contract. */
function RenderPlayoffTemplate(array $layout): string
{
    if (($layout['version'] ?? null) !== 1
        || !is_int($layout['teams'] ?? null) || $layout['teams'] < 2 || $layout['teams'] > 128
        || !is_int($layout['rounds'] ?? null) || $layout['rounds'] < 1 || $layout['rounds'] > 8
        || !is_array($layout['rows'] ?? null) || !$layout['rows'] || count($layout['rows']) > 1024
        || !is_array($layout['moves'] ?? null)) {
        throw new InvalidArgumentException('Invalid bracket structure.');
    }
    $teams = $layout['teams'];
    $rounds = $layout['rounds'];
    $html = '';
    if ($layout['moves']) {
        if (count($layout['moves']) !== $rounds) {
            throw new InvalidArgumentException('Expected one movement permutation per round.');
        }
        $html = "<!-- corresponding moves:\n";
        foreach ($layout['moves'] as $move) {
            if (!is_array($move)) {
                throw new InvalidArgumentException('Invalid movement permutation.');
            }
            $sorted = $move;
            sort($sorted);
            if ($sorted !== range(1, $teams)) {
                throw new InvalidArgumentException('Each movement must contain every team position exactly once.');
            }
            $html .= implode(' ', $move) . "\n";
        }
        $html .= "-->\n";
    }
    $html .= "<table style='border-collapse:separate' cellpadding='2' cellspacing='0' border='0' width='100%'>\n";
    foreach ($layout['rows'] as $row) {
        if (!is_array($row) || count($row) !== $rounds + 1) {
            throw new InvalidArgumentException('Invalid bracket column count.');
        }
        $html .= "<tr>\n";
        foreach ($row as $cell) {
            if (!is_array($cell) || !is_string($cell['text'] ?? null) || strlen($cell['text']) > 100
                || !is_array($cell['borders'] ?? null) || !is_bool($cell['bold'] ?? null)
                || !is_bool($cell['center'] ?? null)) {
                throw new InvalidArgumentException('Invalid bracket cell.');
            }
            $text = $cell['text'];
            if ($text !== '' && $text !== 'BYE'
                && !preg_match('/^\[(?:(?:round|team|placement) [1-9][0-9]*|placement|(?:game|winner|loser) [1-9][0-9]*\/[1-9][0-9]*)\]$/D', $text)) {
                throw new InvalidArgumentException('Invalid bracket placeholder.');
            }
            $style = 'width:' . (100 / ($rounds + 1)) . '%;';
            foreach ($cell['borders'] as $border) {
                if (!in_array($border, ['top', 'right', 'bottom', 'left'], true)) {
                    throw new InvalidArgumentException('Invalid bracket border.');
                }
                $style .= 'border-' . $border . ': 1px solid #E0E0E0;';
            }
            if ($cell['bold']) {
                $style .= 'font-weight:bold;';
            }
            if ($cell['center']) {
                $style .= 'text-align: center;vertical-align: middle;';
            }
            $html .= "<td style='" . $style . "'>" . ($text === '' ? '&nbsp;' : $text) . '</td>';
        }
        $html .= "\n</tr>\n";
    }
    preg_match_all('/\[(round|team|game|winner|loser|placement)(?: ([0-9]+)(?:\/([0-9]+))?)?\]/', $html, $tokens, PREG_SET_ORDER);
    $counts = [];
    foreach ($tokens as $token) {
        $counts[$token[0]] = ($counts[$token[0]] ?? 0) + 1;
        $kind = $token[1];
        $number = isset($token[2]) ? (int) $token[2] : 0;
        if (($kind === 'team' || $kind === 'placement') && $number > $teams
            || in_array($kind, ['round', 'game', 'winner', 'loser'], true) && $number > $rounds
            || isset($token[3]) && (int) $token[3] > (int) ceil($teams / 2)) {
            throw new InvalidArgumentException('Bracket placeholder is out of range.');
        }
    }
    for ($number = 1; $number <= $teams; $number++) {
        if (empty($counts['[team ' . $number . ']']) || ($counts['[placement ' . $number . ']'] ?? 0) !== 1) {
            throw new InvalidArgumentException('Missing team or duplicate or missing placement.');
        }
    }
    if (($counts['[placement]'] ?? 0) !== 1) {
        throw new InvalidArgumentException('Expected one placement header.');
    }
    for ($number = 1; $number <= $rounds; $number++) {
        if (($counts['[round ' . $number . ']'] ?? 0) !== 1 || empty($counts['[game ' . $number . '/1]'])) {
            throw new InvalidArgumentException('Missing round header or game.');
        }
    }
    foreach ($tokens as $token) {
        if ($token[1] === 'game' && $counts[$token[0]] !== 1) {
            throw new InvalidArgumentException('Duplicate game placeholder.');
        }
        if (in_array($token[1], ['winner', 'loser'], true)
            && empty($counts['[game ' . $token[2] . '/' . $token[3] . ']'])
            && !($teams % 2 === 1 && $token[1] === 'winner' && (int) $token[3] === (int) ceil($teams / 2))) {
            throw new InvalidArgumentException('Winner or loser references a missing game.');
        }
    }
    return $html . "</table>\n";
}

function PlayoffTemplate($teams, $rounds, $id = "")
{
    return PlayoffLayout($teams, $rounds, $id)['html'];
}

/** Load the drawing and, for display only, its historical movement rules. */
function PlayoffLayout($teams, $rounds, $id, bool $includeVariant = false): array
{
    global $include_prefix;

    //read layout templates
    $explicit = !empty($id);
    if (!$explicit) {
        $id = $teams . "_teams_" . $rounds . "_rounds";
    }
    // Layout ids are plain filenames; strip anything that could escape the layouts
    // directory (path traversal) before using $id in a filesystem path.
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $id);
    foreach (array_unique([CUSTOMIZATIONS, 'default']) as $customization) {
        $base = $include_prefix . 'cust/' . $customization . '/layouts/' . $id;
        if ($customization === 'default' && $id === '5_teams_2_rounds_top_seed_bye'
            && !is_file($base . '.json') && !is_file($base . '.html')) {
            $base = dirname($base) . '/5_teams_2_rounds';
        }
        if (is_file($base . '.json')) {
            try {
                $layout = json_decode(file_get_contents($base . '.json'), true, 32, JSON_THROW_ON_ERROR);
                if (!is_array($layout) || ($layout['teams'] ?? null) !== (int) $teams
                    || ($layout['rounds'] ?? null) !== (int) $rounds) {
                    throw new InvalidArgumentException('Invalid bracket data.');
                }
                $result = ['id' => $id, 'html' => RenderPlayoffTemplate($layout)];
                $variant = $layout['historicalVariant'] ?? null;
                if ($includeVariant && is_string($variant) && preg_match('/^[a-zA-Z0-9_-]+$/D', $variant)) {
                    $file = dirname($base) . '/' . $variant . '.json';
                    $alternate = is_file($file) ? json_decode(file_get_contents($file), true) : null;
                    if (($alternate['teams'] ?? null) === (int) $teams
                        && ($alternate['rounds'] ?? null) === (int) $rounds
                        && !empty($alternate['moves'])) {
                        try {
                            $result['variant'] = [
                                'id' => $variant,
                                'html' => RenderPlayoffTemplate($alternate),
                                'moves' => $alternate['moves'],
                            ];
                        } catch (InvalidArgumentException $error) {
                            error_log('Invalid playoff template ' . $variant . ': ' . $error->getMessage());
                        }
                    }
                }
                if ($includeVariant && ($explicit || isset($result['variant'])) && !empty($layout['moves'])) {
                    $result['moves'] = $layout['moves'];
                }
                return $result;
            } catch (JsonException | InvalidArgumentException $error) {
                error_log('Invalid playoff template ' . $id . ': ' . $error->getMessage());
            }
        }
        if (is_file($base . '.html')) {
            return ['id' => $id, 'html' => file_get_contents($base . '.html')];
        }
    }
    return ['id' => $id, 'html' => ''];
}

/**
 * Matches bracket positions to saved pool slots, including gaps in older draws.
 */
function PlayoffSlotsForDisplay(array $teams, array $moves, int $count): array
{
    $slots = array_unique(array_map('intval', array_merge(array_column($teams, 'Rank'), array_column($moves, 'torank'))));
    $slots = array_filter($slots, static fn(int $rank): bool => $rank > 0);
    if ($count === 0) {
        return [];
    }
    if (count($slots) < $count) {
        $missing = array_diff(range(1, $count), $slots);
        $slots = array_merge($slots, array_slice($missing, 0, $count - count($slots)));
    }
    sort($slots);
    return array_slice($slots, 0, $count);
}

/**
 * Returns the saved ranks in display order for a complete placement pool.
 * Incomplete pools and tied ranks keep the regular numbered cells.
 */
function PlayoffPlacementRanksForDisplay(array $teams, int $count): array
{
    $ranks = array_unique(array_map('intval', array_column($teams, 'activerank')));
    if ($count === 0) {
        return [];
    }
    if (count($ranks) !== $count || min($ranks) < 1) {
        return range(1, $count);
    }
    sort($ranks);
    return $ranks;
}

/**
 * A manually rescheduled final can leave both incoming slots and provisional
 * ranks unchanged. Require one decisive fixture per pair in the alternate draw.
 */
function PlayoffFinalsFromFixtures(array $moves, array $sourceSlots, array $teams, array $fixtures): ?array
{
    $placements = array_pop($moves);
    $order = end($moves);
    if (!$order || count($fixtures) !== intdiv(count($order), 2) || count($teams) !== count($order)
        || count($sourceSlots) !== count($order) || array_diff($order, array_keys($sourceSlots))) {
        return null;
    }
    $slots = array_map(static fn($source) => $sourceSlots[$source], $order);
    $position = [];
    foreach ($slots as $index => $slot) {
        $team = $teams[$slot] ?? null;
        if (empty($team['team_id']) || (int) $team['activerank'] !== $slot) {
            return null;
        }
        $position[$team['team_id']] = $index;
    }

    $results = $slots;
    $seen = [];
    foreach ($fixtures as $game) {
        $home = $position[$game['hometeam']] ?? null;
        $away = $position[$game['visitorteam']] ?? null;
        if ($home === null || $away === null || $home === $away || isset($seen[$home])
            || intdiv($home, 2) !== intdiv($away, 2)
            || !isset($game['homescore'], $game['visitorscore']) || $game['homescore'] == $game['visitorscore']
            || !empty($game['forfeit'])) {
            return null;
        }
        $seen[$home] = $seen[$away] = true;
        $winner = $game['homescore'] > $game['visitorscore'] ? $home : $away;
        $first = min($home, $away);
        if ($winner !== $first) {
            [$results[$first], $results[$first + 1]] = [$slots[$first + 1], $slots[$first]];
        }
    }
    return [
        'slots' => $slots,
        'placements' => array_map(static fn($place) => $results[$place - 1], $placements),
    ];
}

/**
 * Build the same ordered bracket for the public and embedded views.
 */
function PlayoffBracket(array $poolInfo): array
{
    $rootId = (int) $poolInfo['pool_id'];
    $pools = [$rootId];
    $followers = PoolPlayoffFollowersArray($rootId);
    if ($followers === []) {
        $pools = array_merge($pools, PoolFollowersArray($rootId));
    }
    foreach ($followers as $id) {
        if (PoolInfo($id)) {
            $pools[] = $id;
            continue;
        }

        // Archived follower links can be stale. Recover only an unambiguous next round.
        $previous = PoolInfo(end($pools));
        $destinations = array_unique(array_column(PoolMovingsFromPool($previous['pool_id']), 'topool'));
        if (count($destinations) === 1) {
            $next = PoolInfo(reset($destinations));
            if ($next && (int) $next['type'] === 2 && $next['series'] === $previous['series']
                && !in_array((int) $next['pool_id'], array_map('intval', $pools), true)) {
                $pools[] = $next['pool_id'];
            }
        }
        break;
    }

    $rounds = [];
    $count = 0;
    $drawings = [];
    $template = '';
    $templateId = '';
    $placements = null;
    foreach ($pools as $round => $poolId) {
        $teams = PoolTeams($poolId, 'seed');
        $moves = PoolMovingsToPool($poolId);
        if ($round === 0) {
            $count = max(count($teams), count($moves));
            $layout = PlayoffLayout($count, count($pools), $poolInfo['playoff_template'], true);
            $template = $layout['html'];
            $templateId = $layout['id'];
            if (isset($layout['moves'])) {
                $drawings[] = $layout;
            }
            if (isset($layout['variant'])) {
                $drawings[] = $layout['variant'];
            }
        }
        $slots = PlayoffSlotsForDisplay($teams, $moves, $count);
        $bySlot = array_column($teams, null, 'Rank');
        if ($round > 0 && $drawings) {
            $sourceSlots = [];
            foreach ($moves as $move) {
                if ((int) $move['frompool'] === (int) $pools[$round - 1]) {
                    $sourceSlots[(int) $move['fromplacing']] = (int) $move['torank'];
                }
            }
            $saved = array_keys($sourceSlots);
            if ($round < count($pools) - 1) {
                $drawings = array_filter($drawings, static fn($drawing) => $drawing['moves'][$round - 1] === $saved);
            } else {
                $matched = null;
                $unmatched = [];
                $positions = array_flip($saved);
                foreach ($drawings as $drawing) {
                    $expected = $drawing['moves'][$round - 1];
                    // Older draws may store the same final opponents in reverse order.
                    $samePairs = count($saved) === count($expected);
                    foreach ($expected as $position => $source) {
                        if (!isset($positions[$source]) || intdiv($positions[$source], 2) !== intdiv($position, 2)) {
                            $samePairs = false;
                            break;
                        }
                    }
                    if (!$samePairs) {
                        $unmatched[] = $drawing;
                    } elseif ($matched === null) {
                        $matched = $drawing;
                        if ($saved !== $expected) {
                            $slots = array_map(static fn($source) => $sourceSlots[$source], $expected);
                        }
                    }
                }
                if ($unmatched) {
                    $final = PoolInfo($poolId);
                    if (!empty($final['played']) && empty($final['placementpool']) && !PoolMovedPlacings($poolId)) {
                        $fixtures = PoolGames($poolId);
                        foreach ($unmatched as $drawing) {
                            $draw = PlayoffFinalsFromFixtures($drawing['moves'], $sourceSlots, $bySlot, $fixtures);
                            if ($draw !== null) {
                                $slots = $draw['slots'];
                                $placements = $draw['placements'];
                                $matched = $drawing;
                                break;
                            }
                        }
                    }
                }
                if ($matched !== null) {
                    $template = $matched['html'];
                    $templateId = $matched['id'];
                }
            }
        }
        $games = [];
        for ($i = 0; $i + 1 < count($slots); $i += 2) {
            $teamId = $bySlot[$slots[$i]]['team_id'] ?? null;
            if (!$teamId) {
                continue;
            }

            // The first team in the drawing can be the visitor in the fixture.
            $results = GameHomeTeamResults($teamId, $poolId);
            foreach (GameVisitorTeamResults($teamId, $poolId) as $result) {
                [$result['homescore'], $result['visitorscore']] = [$result['visitorscore'], $result['homescore']];
                $results[] = $result;
            }
            $games[intdiv($i, 2) + 1] = $results;
        }
        $rounds[] = [
            'pool' => $poolId,
            'name' => match (count($pools) - $round) {
                1 => U_("Finals"),
                2 => U_("Semifinals"),
                3 => U_("Quarterfinals"),
                default => U_("Round") . " " . ($round + 1),
            },
            'slots' => $slots,
            'teams' => $bySlot,
            'games' => $games,
            'moves' => array_column($moves, null, 'torank'),
        ];
    }
    return [
        'template' => $template,
        'templateId' => $templateId,
        'rounds' => $rounds,
        'placementPool' => end($pools),
        'placements' => $placements ?? PlayoffPlacementRanksForDisplay($teams, $count),
    ];
}

/** Number outcomes by their source game, regardless of the destination slot. */
function PlayoffEntrantToken(int $round, int $position, ?int $source): string
{
    if ($round === 0) {
        return "[team $position]";
    }
    if (!$source) {
        return "[winner $round/$position]";
    }
    $game = intdiv($source + 1, 2);
    $outcome = $source % 2 === 1 ? 'winner' : 'loser';
    return "[$outcome $round/$game]";
}

/** Render the compact bracket used by the external pages. */
function EmbeddedPlayoffTree(array $poolinfo, bool $isInternational, string $missing = ''): string
{
    $bracket = PlayoffBracket($poolinfo);
    $html = $bracket['template'];
    if ($html === '') {
        return "<p>" . _("No playoff tree template found.") . "</p>\n";
    }

    foreach ($bracket['rounds'] as $round => $data) {
        $poolId = $data['pool'];
        $html = str_replace("[round " . ($round + 1) . "]", $data['name'], $html);
        foreach ($data['slots'] as $index => $slot) {
            $i = $index + 1;
            $team = $data['teams'][$slot] ?? null;
            $move = $data['moves'][$slot] ?? null;
            $name = $team['name'] ?? $move['sname'] ?? $missing;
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

            $token = PlayoffEntrantToken($round, $i, $move['fromplacing'] ?? null);
            $html = str_replace($token, $name, $html);

            if ($i % 2 === 1) {
                $game = "&nbsp;";
                $gameNumber = intdiv($i + 1, 2);
                foreach ($data['games'][$gameNumber] ?? [] as $res) {
                    if ($res['homescore'] !== null && $res['visitorscore'] !== null) {
                        $game .= $res['homescore'] . "-" . $res['visitorscore'];
                    }
                }
                $html = str_replace("[game " . ($round + 1) . "/$gameNumber]", $game, $html);
            }
        }
    }

    $poolId = $bracket['placementPool'];
    $html = str_replace("[placement]", _("Placement"), $html);
    foreach ($bracket['placements'] as $index => $rank) {
        $i = $index + 1;
        $placement = PoolPlacementString($poolId, $i);
        $team = PoolTeamFromStandings($poolId, $rank);
        if (isset($team['team_id']) && TeamPoolGamesLeft($team['team_id'], $poolId) === []) {
            $placementname = "";
            if ($isInternational && !empty($team['flagfile'])) {
                $placementname .= "<img height='10' src='../images/flags/tiny/" . $team['flagfile'] . "' alt=''/> ";
            }
            $placementname .= "<b>" . U_($placement) . "</b> " . utf8entities($team['name']);
        } else {
            $placementname = U_($placement);
        }
        $html = str_replace("[placement $i]", $placementname, $html);
    }
    return str_replace("<td", "<td class='pk_playoff_td1' ", $html);
}
