<?php

require_once __DIR__ . '/include_only.guard.php';
denyDirectLibAccess(__FILE__);

require_once __DIR__ . '/accreditation.functions.php';
require_once __DIR__ . '/configuration.functions.php';
require_once __DIR__ . '/common.functions.php';
require_once __DIR__ . '/reservation.functions.php';
require_once __DIR__ . '/team.functions.php';
require_once __DIR__ . '/scoresheethistory.functions.php';

function SeasonScoreCounter($seasonId = "")
{
    $query = "SELECT COALESCE(SUM(game.homescore), 0) + COALESCE(SUM(game.visitorscore), 0) AS scores
		FROM uo_game game
		INNER JOIN uo_game_pool gp ON (gp.game=game.game_id AND gp.timetable=1)
		LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
		LEFT JOIN uo_series ser ON (pool.series=ser.series_id)";

    if (!empty($seasonId)) {
        $query .= sprintf(" WHERE ser.season='%s'", DBEscapeString($seasonId));
    }

    return (int) DBQueryToValue($query);
}

function GameSetPools($games)
{
    $gameIds = array_filter(array_map('intval', (array) $games), function ($val) {
        return $val > 0;
    });
    if (empty($gameIds)) {
        return [];
    }
    $query = "SELECT DISTINCT p.pool_id, p.name
        FROM uo_game g
        INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
        LEFT JOIN uo_pool p ON (p.pool_id=gp.pool)
        WHERE g.game_id in (";
    $query .= implode(",", $gameIds);
    $query .= ") ORDER BY p.ordering ASC";
    $result = DBQuery($query);

    $ret = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $ret[$row['pool_id']] = $row;
    }
    return $ret;
}

function PoolGameSetResults($pool, $games)
{
    $gameIds = array_filter(array_map('intval', (array) $games), function ($val) {
        return $val > 0;
    });
    if (empty($gameIds)) {
        return [];
    }
    $query = sprintf(
        "SELECT time, k.name As hometeamname, v.name As visitorteamname, p.*,s.name AS gamename
		FROM uo_game AS p 
		LEFT JOIN uo_team As k ON (p.hometeam=k.team_id) 
		LEFT JOIN uo_team AS v ON (p.visitorteam=v.team_id)
		LEFT JOIN uo_scheduling_name s ON(s.scheduling_id=p.name)
		LEFT JOIN uo_game_pool gp ON (gp.game=p.game_id AND gp.timetable=1)
		WHERE p.game_id IN (%s) AND gp.pool=%d",
        implode(",", $gameIds),
        (int) $pool,
    );
    $result = DBQuery($query);

    return $result;
}

function GameResult($gameId)
{
    $gameId = (int) $gameId;
    $query = sprintf(
        "SELECT time, k.name As hometeamname, v.name As visitorteamname,
        k.valid as homevalid, v.valid as visitorvalid,
        p.*, gp.pool AS pool, spirit.spiritmode AS spiritmode, spirit.homesotg AS homesotg, spirit.visitorsotg AS visitorsotg, s.name AS gamename
    FROM uo_game AS p
    LEFT JOIN uo_game_pool gp ON (gp.game=p.game_id AND gp.timetable=1)
    -- Grouped by game alone so this yields exactly one row: grouping by mode as
    -- well splits a game whose two teams were scored under different spirit
    -- modes into two rows, which multiplies the game row and leaves one team's
    -- total unread.
    LEFT JOIN (SELECT ssc.game_id,
                      MAX(CASE WHEN ssc.team_id = g.hometeam THEN sct.mode END) AS spiritmode,
                      SUM(CASE WHEN ssc.team_id = g.hometeam THEN ssc.value * sct.factor END) AS homesotg,
                      SUM(CASE WHEN ssc.team_id = g.visitorteam THEN ssc.value * sct.factor END) AS visitorsotg
               FROM uo_spirit_score ssc
               INNER JOIN uo_game g ON (g.game_id = ssc.game_id)
               LEFT JOIN uo_spirit_category sct ON (ssc.category_id = sct.category_id)
               WHERE ssc.game_id=%d
               GROUP BY ssc.game_id) AS spirit
       ON (p.game_id = spirit.game_id)
    LEFT JOIN uo_team As k ON (p.hometeam=k.team_id)
    LEFT JOIN uo_team AS v ON (p.visitorteam=v.team_id)
    LEFT JOIN uo_scheduling_name s ON(s.scheduling_id=p.name)
    WHERE p.game_id=%d",
        $gameId,
        $gameId,
    );

    return DBQueryToRow($query);
}

function GoalInfo($gameId, $num)
{
    $query = sprintf(
        "SELECT m.*, s.profile_id AS assist_accrid, 
		s.firstname AS assistfirstname, s.lastname AS assistlastname,
		t.profile_id AS scorer_accrid,
		t.firstname AS scorerfirstname, t.lastname AS scorerlastname 
		FROM (uo_goal AS m LEFT JOIN uo_player AS s ON (m.assist = s.player_id)) 
		LEFT JOIN uo_player AS t ON (m.scorer=t.player_id)
		WHERE m.game=%d AND m.num=%d",
        (int) $gameId,
        (int) $num,
    );

    $result = DBQuery($query);

    if ($row = mysqli_fetch_assoc($result)) {
        return $row;
    } else {
        return false;
    }
}

function GameHomeTeamResults($teamId, $poolId)
{
    $query = sprintf(
        "SELECT g.game_id, g.homescore, g.visitorscore, g.hasstarted, g.visitorteam, COALESCE(pm.goals,0) AS scoresheet,
			sn.name AS gamename, g.isongoing, g.hasstarted, g.forfeit
			FROM uo_game g
			INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
			LEFT JOIN (SELECT COUNT(*) AS goals, game FROM uo_goal GROUP BY game) AS pm ON (g.game_id=pm.game)
			LEFT JOIN uo_scheduling_name sn ON(g.name=sn.scheduling_id)
			WHERE g.hometeam=%d AND gp.pool=%d
			GROUP BY g.game_id",
        (int) $teamId,
        (int) $poolId,
    );
    return DBQueryToArray($query);
}

function GameHomePseudoTeamResults($schedulingId, $poolId)
{
    $query = sprintf(
        "SELECT g.game_id, g.homescore, g.visitorscore, g.hasstarted, g.visitorteam,
			sn.name AS gamename, g.isongoing, g.hasstarted
			FROM uo_game g
			INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
			LEFT JOIN uo_scheduling_name sn ON(g.name=sn.scheduling_id)
			WHERE g.scheduling_name_home=%d AND gp.pool=%d
			GROUP BY g.game_id",
        (int) $schedulingId,
        (int) $poolId,
    );
    return DBQueryToArray($query);
}

function GameVisitorTeamResults($teamId, $poolId)
{
    $query = sprintf(
        "SELECT g.game_id, g.homescore, g.visitorscore, g.hasstarted, g.hometeam, COALESCE(pm.goals,0) AS scoresheet,
			g.isongoing, g.forfeit
			FROM uo_game g
			INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
			LEFT JOIN (SELECT COUNT(*) AS goals, game FROM uo_goal GROUP BY game) AS pm ON (g.game_id=pm.game)
			WHERE g.visitorteam=%d AND gp.pool=%d AND g.hasstarted>0 AND g.valid=1 AND g.isongoing=0
			GROUP BY g.game_id",
        (int) $teamId,
        (int) $poolId,
    );
    return DBQueryToArray($query);
}

function GameNameFromId($gameId)
{
    $query = sprintf(
        "SELECT k.name As hometeamname, v.name As visitorteamname 
		FROM (uo_game AS p LEFT JOIN uo_team As k ON (p.hometeam=k.team_id)) LEFT JOIN uo_team AS v ON (p.visitorteam=v.team_id)
		WHERE game_id=%d",
        (int) $gameId,
    );
    $result = DBQuery($query);
    if (!$result) {
        return "";
    }

    $row = mysqli_fetch_assoc($result);
    if (!$row) {
        return "";
    }
    $homeName = isset($row['hometeamname']) ? $row['hometeamname'] : "";
    $visitorName = isset($row['visitorteamname']) ? $row['visitorteamname'] : "";
    return $homeName . " - " . $visitorName;
}

function GameSeries($gameId)
{
    $query = sprintf(
        "SELECT s.series
		FROM uo_game p
		INNER JOIN uo_game_pool gp ON (gp.game=p.game_id AND gp.timetable=1)
		LEFT JOIN uo_pool s ON (s.pool_id=gp.pool)
		WHERE p.game_id='%s'",
        DBEscapeString($gameId),
    );
    $result = DBQueryToValue($query);

    return $result;
}

function GameRespTeam($gameId)
{
    $query = sprintf(
        "SELECT hometeam, visitorteam 
		FROM uo_game  
		WHERE game_id='%s'",
        (int) $gameId,
    );
    $result = DBQuery($query);
    if (!$result) {
        return -1;
    }

    $row = mysqli_fetch_assoc($result);
    if (!$row) {
        return -1;
    }
    if (isset($_SESSION['userproperties']['userrole']['teamadmin'][$row['hometeam']])) {
        return $row['hometeam'];
    }
    if (isset($_SESSION['userproperties']['userrole']['teamadmin'][$row['visitorteam']])) {
        return $row['visitorteam'];
    }
    return -1;
}

/**
 * Returns game admins (scorekeepers) for given game.
 *
 * @param int $gameId uo_game.game_id
 * @return array array of users
 */
function GameAdmins($gameId)
{
    $query = sprintf(
        "SELECT u.userid, u.name FROM uo_users u
  			LEFT JOIN uo_userproperties up ON (u.userid=up.userid)
  			WHERE SUBSTRING_INDEX(up.value, ':', -1)='%d'
			ORDER BY u.name",
        (int) $gameId,
    );
    return DBQueryToArray($query);
}

function GamePool($gameId)
{
    $query = sprintf(
        "SELECT pool
		FROM uo_game_pool
		WHERE game=%d AND timetable=1",
        (int) $gameId,
    );
    $result = DBQueryToValue($query);

    return $result;
}

/** Effective Rule A settings for a GameResult() row, or null. */
function GameMixedRatio($game)
{
    if (empty($game) || !empty($game['forfeit'])) {
        return null;
    }
    $players = (int) ($game['mixed_ratio_players'] ?? 0);
    $pull = !empty($game['mixed_ratio_pull']);
    if (!GameHasStarted($game)) {
        $pool = PoolInfo((int) ($game['pool'] ?? 0));
        $players = (int) ($pool['mixed_ratio_rule'] ?? 0) === 1 ? (int) $pool['players_per_side'] : 0;
        $pull = !empty($pool['majority_pull']);
    }
    if (!in_array($players, [5, 7], true)) {
        return null;
    }
    return ['players' => $players, 'pull' => $pull, 'opening' => $game['mixed_ratio_opening'] ?? null];
}

function GameMixedRatioPoolValueSql($field)
{
    return "(SELECT p.$field FROM uo_game_pool gp
        JOIN uo_pool p ON p.pool_id=gp.pool
        WHERE gp.game=uo_game.game_id AND gp.timetable=1
          AND p.mixed_ratio_rule=1 AND p.players_per_side IN (5,7))";
}

function GameMixedRatioStartSql()
{
    $players = GameMixedRatioPoolValueSql('players_per_side');
    $pull = GameMixedRatioPoolValueSql('majority_pull');
    // Single-table UPDATE assigns in order. Read hasstarted before setting it.
    return "mixed_ratio_players=IF(COALESCE(hasstarted,0)=0,$players,mixed_ratio_players),
        mixed_ratio_pull=IF(COALESCE(hasstarted,0)=0,COALESCE($pull,0),mixed_ratio_pull)";
}

/** Saves the first point's majority, checking the settings and choice shown to the editor. */
function GameSetMixedRatioOpening($gameId, $opening, $expectedOpening, $expectedPlayers)
{
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game events');
    }
    $choices = ['' => 'NULL', 'F' => "'F'", 'M' => "'M'"];
    if (!in_array($opening, [null, 'F', 'M'], true)
        || !in_array($expectedOpening, [null, 'F', 'M'], true)
        || !in_array($expectedPlayers, [5, 7], true)
    ) {
        return false;
    }
    $ratio = GameMixedRatio(GameResult($gameId));
    if ($ratio === null || $ratio['players'] !== $expectedPlayers || $ratio['opening'] !== $expectedOpening) {
        return false;
    }
    if ($opening === $expectedOpening) {
        return true;
    }
    ScoresheetHistorySnapshotIfNeeded($gameId);
    $players = GameMixedRatioPoolValueSql('players_per_side');
    DBExecute(sprintf(
        "UPDATE uo_game SET mixed_ratio_opening=%s
        WHERE game_id=%d AND forfeit=0 AND mixed_ratio_opening <=> %s
          AND IF(COALESCE(hasstarted,0)=0,$players,mixed_ratio_players)=%d",
        $choices[$opening ?? ''],
        (int) $gameId,
        $choices[$expectedOpening ?? ''],
        $expectedPlayers,
    ));
    if (DBAffectedRows() < 1) {
        return false;
    }
    ScoresheetHistoryRecord($gameId, 'mixed_ratio', 'update', [
        'opening' => $opening,
        'players' => $expectedPlayers,
    ]);
    return true;
}

/** Returns the majority group on a one-based point under Rule A. */
function GameMixedRatioMajority($opening, $point)
{
    if ($point < 1 || !in_array($opening, ['F', 'M'], true)) {
        return null;
    }
    return intdiv($point, 2) % 2 === 0 ? $opening : ($opening === 'F' ? 'M' : 'F');
}

function GameMixedRatioText($players, $majority, bool $compact = false)
{
    if (!in_array($players, [5, 7], true) || !in_array($majority, ['F', 'M'], true)) {
        return '';
    }
    $minority = intdiv($players, 2);
    $female = $minority + ($majority === 'F' ? 1 : 0);
    $male = $players - $female;
    return $compact
        ? sprintf(_("%1\$dF / %2\$dM"), $female, $male)
        : sprintf(_("%d female-matching / %d male-matching"), $female, $male);
}

/** Maps recorded goals to the prescribed majority while their running scores identify the points. */
function GameMixedRatioGoals($game, $goals, $ratio)
{
    if ($ratio === null || $ratio['opening'] === null || $goals === []) {
        return [];
    }
    // A partial sheet does not say where result-only points occurred.
    $last = $goals[count($goals) - 1];
    if ((int) $last['homescore'] !== (int) $game['homescore']
        || (int) $last['visitorscore'] !== (int) $game['visitorscore']
    ) {
        return [];
    }
    $home = 0;
    $away = 0;
    $majorities = [];
    foreach ($goals as $goal) {
        $home += (int) $goal['ishomegoal'] === 1 ? 1 : 0;
        $away += (int) $goal['ishomegoal'] === 0 ? 1 : 0;
        if ((int) $goal['homescore'] !== $home || (int) $goal['visitorscore'] !== $away) {
            break;
        }
        $majorities[(int) $goal['num']] = GameMixedRatioMajority($ratio['opening'], $home + $away);
    }
    return $majorities;
}

/**
 * Which team took the first offence, or null when it was never recorded.
 *
 * Callers must separate the null from the 0 before comparing, because a loose
 * `== 0` also matches null and so reports the visiting team for every game
 * that carries no offence event at all.
 *
 * @param int $gameId uo_game.game_id
 * @return int|null 1 for the home team, 0 for the visitors, null when unrecorded
 */
function GameIsFirstOffenceHome($gameId)
{
    $query = sprintf(
        "SELECT ishome
		FROM uo_gameevent
		WHERE game=%d AND type='offence' ORDER BY time",
        (int) $gameId,
    );
    $result = DBQueryToValue($query);

    return $result === null ? null : (int) $result;
}

function GameReservation($gameId)
{
    $query = sprintf(
        "SELECT reservation 
		FROM uo_game  
		WHERE game_id=%d",
        (int) $gameId,
    );
    $result = DBQueryToValue($query);

    return $result;
}

function GameSeason($gameId)
{
    $query = sprintf(
        "SELECT ser.season
		FROM uo_game p
		INNER JOIN uo_game_pool gp ON (gp.game=p.game_id AND gp.timetable=1)
		LEFT JOIN uo_pool s ON (s.pool_id=gp.pool)
		LEFT JOIN uo_series ser ON (s.series=ser.series_id)
		WHERE p.game_id=%d",
        (int) $gameId,
    );
    $result = DBQueryToValue($query);

    return $result;
}

function GamePlayers($gameId, $teamId)
{
    $query = sprintf(
        "SELECT p.player_id, pg.num, p.firstname, p.lastname, pg.captain, pg.spirit_captain
		FROM uo_played AS pg 
		LEFT JOIN uo_player AS p ON(pg.player=p.player_id)
		WHERE pg.game=%d AND p.team=%d
		ORDER BY pg.num ASC, p.lastname ASC, p.firstname ASC",
        (int) $gameId,
        (int) $teamId,
    );

    return DBQueryToArray($query);
}

function GameRolePlayers($gameId, $teamId, $roleColumn)
{
    if ($roleColumn !== 'captain' && $roleColumn !== 'spirit_captain') {
        return [];
    }

    $query = sprintf(
        "SELECT pg.player
		FROM uo_played AS pg 
		LEFT JOIN uo_player AS p ON(pg.player=p.player_id)
		WHERE pg.%s=1 AND pg.game=%d AND p.team=%d",
        $roleColumn,
        (int) $gameId,
        (int) $teamId,
    );

    $rows = DBQueryToArray($query);
    $playerIds = [];
    foreach ($rows as $row) {
        $playerIds[] = (int) $row['player'];
    }

    return $playerIds;
}

function GameCaptains($gameId, $teamId)
{
    return GameRolePlayers($gameId, $teamId, 'captain');
}

function GameSpiritCaptains($gameId, $teamId)
{
    return GameRolePlayers($gameId, $teamId, 'spirit_captain');
}

function GameCaptain($gameId, $teamId)
{
    $captains = GameCaptains($gameId, $teamId);
    if (count($captains) > 0) {
        return $captains[0];
    }

    return null;
}

function GameFilterRolePlayers($gameId, $teamId, $playerIds)
{
    $allowedPlayers = [];
    foreach (GamePlayers($gameId, $teamId) as $player) {
        $allowedPlayers[(int) $player['player_id']] = true;
    }

    $filteredPlayerIds = [];
    foreach ((array) $playerIds as $playerId) {
        $playerId = (int) $playerId;
        if ($playerId > 0 && !empty($allowedPlayers[$playerId])) {
            $filteredPlayerIds[$playerId] = $playerId;
        }
    }

    return array_values($filteredPlayerIds);
}

function GameSetRolePlayers($gameId, $teamId, $roleColumn, $playerIds)
{
    if ($roleColumn !== 'captain' && $roleColumn !== 'spirit_captain') {
        return false;
    }

    if (hasEditGameEventsRight($gameId)) {
        $playerIds = GameFilterRolePlayers($gameId, $teamId, $playerIds);

        // user/addplayerlists.php calls this four times per save whether or
        // not the selections changed, and the clear-and-reapply below leaves
        // no trace of its own, so an unchanged assignment would add four
        // misleading played/update rows to the audit view.
        $assigned = DBQueryToArray(sprintf(
            "SELECT pg.player
			FROM uo_played AS pg
			LEFT JOIN uo_player AS p ON (pg.player=p.player_id)
			WHERE pg.game=%d AND p.team=%d AND pg.%s=1",
            (int) $gameId,
            (int) $teamId,
            $roleColumn,
        ));
        $current = array_map('intval', array_column($assigned, 'player'));
        $wanted = array_map('intval', $playerIds);
        sort($current);
        sort($wanted);
        if ($current === $wanted) {
            return true;
        }

        ScoresheetHistorySnapshotIfNeeded($gameId);

        $query = sprintf(
            "UPDATE uo_played AS pg
			LEFT JOIN uo_player AS p ON (pg.player=p.player_id)
			SET pg.%s=0
			WHERE pg.game=%d AND p.team=%d",
            $roleColumn,
            (int) $gameId,
            (int) $teamId,
        );
        DBQuery($query);

        $result = true;
        if (count($playerIds) > 0) {
            $query = sprintf(
                "UPDATE uo_played
			SET %s=1
			WHERE game=%d AND player IN (%s)",
                $roleColumn,
                (int) $gameId,
                implode(',', $playerIds),
            );

            $result = DBQuery($query);
        }

        ScoresheetHistoryRecord($gameId, "played", "update", [
            'team' => (int) $teamId,
            'role' => $roleColumn,
            'players' => array_map('intval', $playerIds),
        ]);

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameSetCaptains($gameId, $teamId, $playerIds)
{
    return GameSetRolePlayers($gameId, $teamId, 'captain', $playerIds);
}

function GameSetSpiritCaptains($gameId, $teamId, $playerIds)
{
    return GameSetRolePlayers($gameId, $teamId, 'spirit_captain', $playerIds);
}

function GameAll($limit = 50, $onlyPublicExternal = false)
{
    $limit = intval($limit);
    $publicExternalFilter = $onlyPublicExternal ? " AND s.api_public=1" : "";
    //common game query
    $query = "SELECT pp.game_id, pp.time, pp.hometeam, pp.visitorteam, pp.homescore,
			pp.visitorscore, gp.pool AS pool, pool.name AS poolname, pool.timeslot,
			ps.series_id, ps.name AS seriesname, ps.season, s.name AS seasonname, ps.type, pr.fieldname, pr.reservationgroup,
			pr.id AS reservation_id, pr.starttime, pr.endtime, pl.id AS place_id,
			pl.name AS placename, pl.address, pp.isongoing, pp.hasstarted, home.name AS hometeamname, visitor.name AS visitorteamname,
			phome.name AS phometeamname, pvisitor.name AS pvisitorteamname, pool.color, pgame.name AS gamename,
			home.abbreviation AS homeshortname, visitor.abbreviation AS visitorshortname, homec.country_id AS homecountryid,
			homec.name AS homecountry, visitorc.country_id AS visitorcountryid, visitorc.name AS visitorcountry, s.timezone
			FROM uo_game pp
			LEFT JOIN uo_game_pool gp ON (gp.game=pp.game_id AND gp.timetable=1)
			LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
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
			WHERE pp.valid=true AND pp.hasstarted>0 AND pp.isongoing=0 $publicExternalFilter ORDER BY pp.time DESC, ps.ordering, pool.ordering, pp.game_id
			LIMIT $limit";
    return DBQuery($query);
}

function GameAllArray($limit = 50, $onlyPublicExternal = false)
{
    return DBFetchAllAssoc(GameAll($limit, $onlyPublicExternal));
}

/**
 * Return the played player's id for a game roster number.
 *
 * Returns null when the number is not on the team's roster for the game.
 */
function GamePlayerFromNumber($gameId, $teamId, $number)
{
    $query = sprintf(
        "SELECT p.player_id
		FROM uo_player AS p 
		INNER JOIN (SELECT player, num FROM uo_played WHERE game='%s')
			AS pel ON (p.player_id=pel.player) 
		WHERE p.team='%s' AND pel.num='%s'",
        DBEscapeString($gameId),
        DBEscapeString($teamId),
        DBEscapeString($number),
    );

    $result = DBQueryToValue($query);
    return $result;
}


function GameTeamScoreBorad($gameId, $teamId)
{
    $query = sprintf(
        "SELECT p.player_id, p.firstname, p.lastname, p.profile_id, COALESCE(t.done,0) AS done, COALESCE(s.fedin,0) AS fedin, 
		COALESCE(c.callahan,0) AS callahan,
		(COALESCE(t.done,0) + COALESCE(s.fedin,0)) AS total, pel.num AS num FROM uo_player AS p
		LEFT JOIN (SELECT m.scorer AS scorer, COUNT(*) AS done 
			FROM uo_goal AS m WHERE m.game='%s' AND m.scorer IS NOT NULL GROUP BY scorer) AS t ON (p.player_id=t.scorer) 
		LEFT JOIN (SELECT m1.scorer AS scorer, COUNT(*) AS callahan
			FROM uo_goal AS m1 WHERE m1.game='%s' AND m1.scorer IS NOT NULL AND m1.iscallahan=1
			GROUP BY scorer) AS c ON (p.player_id=c.scorer)
		LEFT JOIN (SELECT m2.assist AS assist, COUNT(*) AS fedin FROM uo_goal AS m2 
			WHERE m2.game='%s' AND m2.assist IS NOT NULL GROUP BY assist) AS s ON (p.player_id=s.assist) 
		RIGHT JOIN (SELECT player, num FROM uo_played WHERE game='%s') as pel ON (p.player_id=pel.player) 
			WHERE p.team='%s' 
		ORDER BY total DESC, done DESC, fedin DESC, lastname ASC, firstname ASC",
        DBEscapeString($gameId),
        DBEscapeString($gameId),
        DBEscapeString($gameId),
        DBEscapeString($gameId),
        DBEscapeString($teamId),
    );

    $result = DBQuery($query);

    return $result;
}

function GameTeamScoreBoardArray($gameId, $teamId)
{
    return DBFetchAllAssoc(GameTeamScoreBorad($gameId, $teamId));
}

function GameTeamDefenseBoard($gameId, $teamId)
{
    $query = sprintf(
        "SELECT p.player_id, p.firstname, p.lastname, p.profile_id, COALESCE(t.done,0) AS done, pel.num AS num FROM uo_player AS p 
		LEFT JOIN (SELECT m.author AS author, COUNT(*) AS done 
			FROM uo_defense AS m WHERE m.game='%s' AND m.author IS NOT NULL GROUP BY author) AS t ON (p.player_id=t.author) 
		RIGHT JOIN (SELECT player, num FROM uo_played WHERE game='%s') as pel ON (p.player_id=pel.player) 
			WHERE p.team='%s' 
		ORDER BY done DESC, lastname ASC, firstname ASC",
        DBEscapeString($gameId),
        DBEscapeString($gameId),
        DBEscapeString($teamId),
    );

    $result = DBQuery($query);
    return $result;
}

function GameTeamDefenseBoardArray($gameId, $teamId)
{
    return DBFetchAllAssoc(GameTeamDefenseBoard($gameId, $teamId));
}

function GameScoreBoard($gameId)
{
    $query = sprintf(
        "SELECT p.profile_id, p.player_id, p.firstname, p.lastname, pj.name AS teamname, COALESCE(t.done,0) AS done, COALESCE(s.fedin,0) AS fedin,
			(COALESCE(t.done,0) + COALESCE(s.fedin,0)) AS total
		FROM uo_player AS p LEFT JOIN (SELECT m.scorer AS scorer, COUNT(*) AS done 
		FROM uo_goal AS m WHERE m.game='%s' AND m.scorer IS NOT NULL
			GROUP BY scorer) AS t ON (p.player_id=t.scorer) 
		LEFT JOIN (SELECT m2.assist AS assist, COUNT(*) AS fedin
		FROM uo_goal AS m2 WHERE m2.game='%s' AND m2.assist IS NOT NULL
			GROUP BY assist) AS s ON (p.player_id=s.assist) 
		RIGHT JOIN (SELECT player, num FROM uo_played
			WHERE game='%s') as pel ON (p.player_id=pel.player)
		LEFT JOIN uo_team pj ON (pj.team_id=p.team) WHERE p.profile_id IS NOT NULL AND p.lastname IS NOT NULL 
		ORDER BY p.profile_id ",
        DBEscapeString($gameId),
        DBEscapeString($gameId),
        DBEscapeString($gameId),
    );

    $result = DBQuery($query);
    return $result;
}

function GameScoreBoardArray($gameId)
{
    return DBFetchAllAssoc(GameScoreBoard($gameId));
}

function GameGoals($gameId)
{
    $query = sprintf(
        "
		SELECT m.*, s.num AS assistnum, s.firstname AS assistfirstname, s.lastname AS assistlastname, t.num AS scorernum, t.firstname AS scorerfirstname, t.lastname AS scorerlastname 
		FROM (uo_goal AS m LEFT JOIN uo_player AS s ON (m.assist = s.player_id)) 
		LEFT JOIN uo_player AS t ON (m.scorer=t.player_id) 
		WHERE m.game='%s' 
		ORDER BY m.num",
        DBEscapeString($gameId),
    );

    return DBQueryToArray($query);
}

function GameDefenses($gameId)
{
    $query = sprintf(
        "SELECT m.*, s.firstname AS defenderfirstname, s.lastname AS defenderlastname 
		FROM (uo_defense AS m LEFT JOIN uo_player AS s ON (m.author = s.player_id))
		WHERE m.game='%s' 
		ORDER BY m.num",
        DBEscapeString($gameId),
    );

    return DBQueryToArray($query);
}


function GameLastGoal($gameId)
{
    $query = sprintf(
        "SELECT m.*, s.firstname AS assistfirstname, s.lastname AS assistlastname, t.firstname AS scorerfirstname, t.lastname AS scorerlastname 
		FROM (uo_goal AS m LEFT JOIN uo_player AS s ON (m.assist = s.player_id)) 
		LEFT JOIN uo_player AS t ON (m.scorer=t.player_id) 
		WHERE m.game='%s' 
		ORDER BY m.num DESC",
        DBEscapeString($gameId),
    );

    return DBQueryToRow($query);
}

function GoalPlayerDisplayText($playerId, $gameId, $firstname = '', $lastname = '')
{
    $playerId = (int) $playerId;
    if ($playerId <= 0) {
        return '';
    }

    $name = trim($firstname . ' ' . $lastname);
    if ($name === '') {
        $name = trim(PlayerName($playerId));
    }

    $number = PlayerNumber($playerId, $gameId);
    $prefix = $number >= 0 ? "#" . $number . " " : '';

    return trim($prefix . $name);
}

function GoalDisplayText($goal, $gameId, $withNumbers = false)
{
    if (!empty($goal['iscallahan'])) {
        return _("Callahan goal");
    }

    $assistText = '';
    $scorerText = '';
    if ($withNumbers) {
        $assistText = GoalPlayerDisplayText($goal['assist'], $gameId);
        $scorerText = GoalPlayerDisplayText($goal['scorer'], $gameId);
    } else {
        $assistText = trim(($goal['assistfirstname'] ?? '') . ' ' . ($goal['assistlastname'] ?? ''));
        $scorerText = trim(($goal['scorerfirstname'] ?? '') . ' ' . ($goal['scorerlastname'] ?? ''));
    }

    if ($assistText !== '' && $scorerText !== '') {
        return $assistText . " --> " . $scorerText;
    }
    if ($scorerText !== '') {
        return $scorerText;
    }
    if ($assistText !== '') {
        return $assistText;
    }

    return '';
}

function GameAllGoals($gameId)
{
    // Order by the point number, not the clock. A point time is optional and a
    // recorded one is sometimes out of sequence, so ordering by time puts goals
    // in the wrong order and the offence and break counts follow it.
    $query = sprintf(
        "SELECT num,time,ishomegoal 
		FROM uo_goal 
		WHERE game='%s' 
		ORDER BY num",
        DBEscapeString($gameId),
    );

    return DBQueryToArray($query);
}

function GameEvents($gameId)
{
    $query = sprintf(
        "SELECT time,ishome,type,info
		FROM (
			SELECT time,ishome,'timeout' AS type,NULL AS info FROM `uo_timeout`
				WHERE game='%s'
			UNION ALL
			SELECT time,ishome,'spirit_timeout' AS type,NULL AS info FROM `uo_spirit_timeout`
				WHERE game='%s'
			UNION ALL
			SELECT time,ishome,type,info FROM uo_gameevent WHERE game='%s'
		) AS tapahtuma 
		WHERE type!='media'
		ORDER BY time ",
        DBEscapeString($gameId),
        DBEscapeString($gameId),
        DBEscapeString($gameId),
    );

    return DBQueryToArray($query);
}

function GameCapEventTypes()
{
    return ['half_cap', 'time_cap'];
}

function GameIsCapEventType($type)
{
    return in_array($type, GameCapEventTypes(), true);
}

function GameCapEvent($gameId, $type)
{
    if (!GameIsCapEventType($type)) {
        return null;
    }

    $query = sprintf(
        "SELECT time,type,info FROM uo_gameevent
		WHERE game=%d AND type='%s'
		LIMIT 1",
        (int) $gameId,
        DBEscapeString($type),
    );

    return DBQueryToRow($query);
}

/**
 * Every cap event of a game, keyed by cap type. One query instead of one per
 * cap type, because the scoresheet renders both on every page load.
 */
function GameCapEvents($gameId)
{
    $query = sprintf(
        "SELECT time,type,info FROM uo_gameevent
		WHERE game=%d AND type IN ('%s')",
        (int) $gameId,
        implode("','", array_map('DBEscapeString', GameCapEventTypes())),
    );

    $events = [];
    foreach (DBQueryToArray($query) as $event) {
        $events[$event['type']] = $event;
    }

    return $events;
}

function GameCapEventName($type)
{
    if ($type === 'half_cap') {
        return _("Halftime cap");
    }
    if ($type === 'time_cap') {
        return _("Time cap");
    }

    return '';
}

/**
 * Cap event as replay text: which cap was called, when, and the point cap it
 * set -- "Time cap 6.45 - new point cap 4". "Point cap" is the project term for
 * a score cap, see docs/terminology.md.
 *
 * $showTime decides who prints the time, and depends on where the caller puts
 * it. Renderers that lead with the time (the scorekeeper pages, the [mm.ss]
 * prefix in ext/rss.php) already read correctly and pass false, keeping
 * their own stamp: "6.45 Time cap - new point cap 4". Renderers that would
 * append it after the label instead pass !$hideTimeOnScoresheet and print no
 * time of their own, because a trailing stamp would leave two unlabelled
 * numbers side by side: "Time cap - new point cap 4 6.45".
 *
 * @param array $event Game event row
 * @param bool $showTime Whether this text should carry the event time
 * @return string
 */
function GameCapEventText($event, $showTime = true)
{
    $name = GameCapEventName($event['type'] ?? '');
    if ($name === '') {
        return '';
    }

    if ($showTime) {
        $name .= " " . SecToMin((int) ($event['time'] ?? 0));
    }

    return sprintf(_("%s - new point cap %d"), $name, (int) ($event['info'] ?? 0));
}

function GameSetCapEvent($gameId, $type, $time, $target)
{
    $gameId = (int) $gameId;
    $time = max(0, (int) $time);
    $target = (int) $target;

    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game events');
    }
    if (!GameIsCapEventType($type) || $target < 1 || $target > 255) {
        return false;
    }

    // Read before snapshotting: a resubmitted cap that changes nothing would
    // otherwise leave a restore point as well as an audit row. uo_gameevent.info
    // is a varchar, so the comparison casts.
    $event = DBQueryToRow(
        sprintf(
            "SELECT num, time, info FROM uo_gameevent WHERE game=%d AND type='%s' LIMIT 1",
            $gameId,
            DBEscapeString($type),
        ),
    );

    if (!empty($event) && (int) $event['time'] === $time && (int) $event['info'] === $target) {
        return true;
    }

    ScoresheetHistorySnapshotIfNeeded($gameId);

    if (!empty($event)) {
        $query = sprintf(
            "UPDATE uo_gameevent
			SET time=%d,info='%d'
			WHERE game=%d AND num=%d",
            $time,
            $target,
            $gameId,
            (int) $event['num'],
        );

        $result = DBExecute($query);
        // A concurrent save that already wrote these exact values changes no
        // row here, and must not add a second audit line for one change.
        if (DBAffectedRows() > 0) {
            ScoresheetHistoryRecord(
                $gameId,
                "gameevent",
                "update",
                ['type' => (string) $type, 'time' => (int) $time, 'info' => $target],
            );
        }

        return $result;
    }

    $lastNum = (int) DBQueryToValue(
        sprintf("SELECT MAX(num) FROM uo_gameevent WHERE game=%d", $gameId),
    );
    $query = sprintf(
        "INSERT INTO uo_gameevent (game,num,ishome,time,type,info)
		VALUES(%d,%d,0,%d,'%s','%d')",
        $gameId,
        $lastNum + 1,
        $time,
        DBEscapeString($type),
        $target,
    );

    $result = DBExecute($query);
    ScoresheetHistoryRecord(
        $gameId,
        "gameevent",
        "update",
        ['type' => (string) $type, 'time' => (int) $time, 'info' => $target],
    );

    return $result;
}

function GameRemoveCapEvent($gameId, $type)
{
    $gameId = (int) $gameId;

    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game events');
    }
    if (!GameIsCapEventType($type)) {
        return false;
    }

    // Read before snapshotting for the same reason as GameSetCapEvent(): the
    // DBAffectedRows() gate below keeps the audit row honest, but the snapshot
    // is taken first, so removing a cap that is not set would still leave a
    // restore point.
    $eventNum = DBQueryToValue(
        sprintf(
            "SELECT num FROM uo_gameevent WHERE game=%d AND type='%s' LIMIT 1",
            $gameId,
            DBEscapeString($type),
        ),
    );
    if ($eventNum === null || $eventNum === false) {
        return true;
    }

    ScoresheetHistorySnapshotIfNeeded($gameId);

    $query = sprintf(
        "DELETE FROM uo_gameevent WHERE game=%d AND type='%s'",
        $gameId,
        DBEscapeString($type),
    );

    $result = DBExecute($query);
    if (DBAffectedRows() > 0) {
        ScoresheetHistoryRecord($gameId, "gameevent", "remove", ['type' => (string) $type]);
    }

    return $result;
}

/**
 * Remove the uo_gameevent rows ScoresheetHistoryRestore()'s replay can reinstate:
 * starting offence and cap events. Narrower than "every non-media row",
 * because other types are captured by a snapshot but have no replay branch,
 * and media rows are never restored at all.
 */
function GameRemoveAllGameEvents($gameId)
{
    if (hasEditGameEventsRight($gameId)) {
        $gameId = (int) $gameId;
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $types = array_merge(['offence'], GameCapEventTypes());
        $typeList = "'" . implode("','", array_map('DBEscapeString', $types)) . "'";
        $removed = (int) DBQueryToValue(sprintf(
            "SELECT COUNT(*) FROM uo_gameevent WHERE game=%d AND type IN (%s)",
            $gameId,
            $typeList,
        ));
        $query = sprintf(
            "DELETE FROM uo_gameevent WHERE game=%d AND type IN (%s)",
            $gameId,
            $typeList,
        );
        $result = DBQuery($query);

        // Suppressed while ScoresheetHistoryRestore() replays, so this row appears
        // only for a caller that deletes outside a restore.
        if ($removed > 0) {
            ScoresheetHistoryRecord($gameId, "gameevent", "clear", ['removed' => $removed]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameMediaEvents($gameId)
{
    $query = sprintf(
        "SELECT u.time, u.ishome, u.type as eventtype, u.info, urls.*
		FROM uo_gameevent u
		LEFT JOIN uo_urls urls ON(u.info=urls.url_id)
		WHERE u.game=%d AND u.type='media'
		ORDER BY time ",
        (int) $gameId,
    );

    return DBQueryToArray($query);
}

function AddGameMediaEvent($gameId, $time, $urlId)
{
    if (hasAddMediaRight()) {
        $lastnum = DBQueryToValue("SELECT MAX(num) FROM uo_gameevent WHERE game=" . intval($gameId));
        $lastnum = intval($lastnum) + 1;

        $query = sprintf(
            "INSERT INTO uo_gameevent (game,num,ishome,time,type,info)
				VALUES(%d,$lastnum,0,%d,'media',%d)",
            (int) $gameId,
            (int) $time,
            (int) $urlId,
        );

        $result = DBQueryInsert($query);
        ScoresheetHistoryRecord($gameId, "mediaevent", "add", ['url' => (int) $urlId, 'time' => (int) $time]);

        return $result;
    } else {
        die('Insufficient rights to add media');
    }
}

function RemoveGameMediaEvent($gameId, $urlId)
{
    if (hasAddMediaRight()) {
        $query = sprintf(
            "DELETE FROM uo_gameevent WHERE game=%d AND type='media' AND info=%d",
            (int) $gameId,
            (int) $urlId,
        );
        $result = DBQuery($query);
        if (DBAffectedRows() > 0) {
            ScoresheetHistoryRecord($gameId, "mediaevent", "remove", ['url' => (int) $urlId]);
        }

        return $result;
    } else {
        die('Insufficient rights to remove media');
    }
}

function GameTimeouts($gameId)
{
    $query = sprintf(
        "SELECT num,time,ishome 
		FROM uo_timeout 
		WHERE game='%s' 
		ORDER BY time",
        DBEscapeString($gameId),
    );

    return DBQueryToArray($query);
}

function GameSpiritTimeouts($gameId)
{
    $query = sprintf(
        "SELECT num,time,ishome
		FROM uo_spirit_timeout
		WHERE game='%s'
		ORDER BY time",
        DBEscapeString($gameId),
    );

    return DBQuery($query);
}

function GameSpiritTimeoutsArray($gameId)
{
    return DBFetchAllAssoc(GameSpiritTimeouts($gameId));
}

function GameTurnovers($gameId)
{
    $query = sprintf(
        "SELECT time, ishome 
		FROM uo_gameevent 
		WHERE game='%s' AND type='turnover' 
		ORDER BY time",
        DBEscapeString($gameId),
    );

    return DBQuery($query);
}

function GameTurnoversArray($gameId)
{
    return DBFetchAllAssoc(GameTurnovers($gameId));
}

/**
 * Whether the game is in a playoff or cross-match pool and not forfeited, so a
 * final draw decides nothing: the resolver keeps the seeded order and advances
 * both teams as they are.
 */
function GameNeedsWinner($gameId)
{
    $query = sprintf(
        "SELECT COUNT(*) FROM uo_game g
            INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
            INNER JOIN uo_pool p ON (p.pool_id=gp.pool)
        WHERE g.game_id=%d AND g.forfeit=0 AND p.type IN (2, 4)",
        (int) $gameId,
    );
    return (int) DBQueryToValue($query) > 0;
}

function GameInfo($gameId)
{
    $query = sprintf(
        "SELECT pp.game_id, hometeam, kj.name as hometeamname, kj.abbreviation as hometeamshortname, visitorteam, vj.name as visitorteamname, vj.abbreviation as visitorteamshortname, gp.pool as pool,
			time, homescore, visitorscore, pool.timecap, pool.scorecap, pool.winningscore, pool.drawsallowed, pool.timeslot AS timeslot,
			pp.timeslot AS gametimeslot, pool.series, pool.color, ser.season, ser.name AS seriesname,
			pool.name AS poolname, phome.name AS phometeamname, pvisitor.name AS pvisitorteamname, pp.scheduling_name_home,
			pp.scheduling_name_visitor, isongoing, hasstarted, pl.name AS placename, res.fieldname, sname.name AS gamename,
			kj.valid as homevalid, vj.valid as visitorvalid
		FROM uo_game pp
			LEFT JOIN uo_game_pool gp ON (gp.game=pp.game_id AND gp.timetable=1)
			left join uo_reservation res on (pp.reservation=res.id)
			LEFT JOIN uo_location pl ON (res.location=pl.id)
			left join uo_pool pool on (pool.pool_id=gp.pool)
			left join uo_series ser on (ser.series_id=pool.series)
			left join uo_team kj on (pp.hometeam=kj.team_id)
			left join uo_team vj on (pp.visitorteam=vj.team_id)
			LEFT JOIN uo_scheduling_name AS phome ON (pp.scheduling_name_home=phome.scheduling_id)
			LEFT JOIN uo_scheduling_name AS pvisitor ON (pp.scheduling_name_visitor=pvisitor.scheduling_id)
			LEFT JOIN uo_scheduling_name AS sname ON (pp.name=sname.scheduling_id)
		WHERE pp.game_id=%d",
        (int) $gameId,
    );
    return DBQueryToRow($query);
}


/**
 * Games for the public score display: ongoing games first, then the games still
 * to start today in the event's local time, in time order. Only games the public
 * timetable shows (TimetablePublicVisibilityCondition()) of public events not in
 * maintenance are listed, and game times are the event's local time.
 *
 * @return array<int, array<string, mixed>>
 */
function ScoreDisplayGames()
{
    $rows = DBQueryToArrayUncached(
        "SELECT g.game_id, g.time, g.isongoing, g.hasstarted, g.homescore, g.visitorscore,
			home.name AS hometeamname, visitor.name AS visitorteamname,
			phome.name AS phometeamname, pvisitor.name AS pvisitorteamname,
			pl.name AS placename, res.fieldname, s.timezone
		FROM uo_game g
			LEFT JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
			LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
			LEFT JOIN uo_series ps ON (ps.series_id=pool.series)
			LEFT JOIN uo_season s ON (s.season_id=ps.season)
			LEFT JOIN uo_reservation res ON (g.reservation=res.id)
			LEFT JOIN uo_location pl ON (res.location=pl.id)
			LEFT JOIN uo_team home ON (g.hometeam=home.team_id)
			LEFT JOIN uo_team visitor ON (g.visitorteam=visitor.team_id)
			LEFT JOIN uo_scheduling_name phome ON (g.scheduling_name_home=phome.scheduling_id)
			LEFT JOIN uo_scheduling_name pvisitor ON (g.scheduling_name_visitor=pvisitor.scheduling_id)
		WHERE g.valid=1 AND s.public_event=1 AND s.maintenance_mode=0
			AND (g.isongoing=1 OR (g.hasstarted=0 AND g.time >= DATE_SUB(CURDATE(), INTERVAL 1 DAY) AND g.time < DATE_ADD(CURDATE(), INTERVAL 2 DAY)))"
        . TimetablePublicVisibilityCondition() . "
		ORDER BY g.time, g.game_id",
    );

    $ongoing = [];
    $upcoming = [];
    foreach ($rows as $row) {
        $row['home'] = $row['hometeamname'] ?: U_((string) $row['phometeamname']);
        $row['visitor'] = $row['visitorteamname'] ?: U_((string) $row['pvisitorteamname']);
        if ((int) $row['isongoing'] === 1) {
            $ongoing[] = $row;
            continue;
        }
        try {
            $zone = new DateTimeZone(!empty($row['timezone']) ? $row['timezone'] : date_default_timezone_get());
        } catch (Exception $e) {
            $zone = new DateTimeZone(date_default_timezone_get());
        }
        if (substr((string) $row['time'], 0, 10) === (new DateTimeImmutable('now', $zone))->format('Y-m-d')) {
            $upcoming[] = $row;
        }
    }
    return array_merge($ongoing, $upcoming);
}

/**
 * Current score line of one game for the public score display, or null when the
 * game does not exist, is hidden from the public timetable, or its event is not
 * public or is in maintenance.
 *
 * @return array<string, mixed>|null
 */
function ScoreDisplayGame($gameId)
{
    $row = DBQueryToRowUncached(sprintf(
        "SELECT g.game_id, g.homescore, g.visitorscore, g.isongoing, g.hasstarted, g.time,
			s.hide_time_on_scoresheet,
			home.name AS hometeamname, visitor.name AS visitorteamname,
			phome.name AS phometeamname, pvisitor.name AS pvisitorteamname
		FROM uo_game g
			LEFT JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
			LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
			LEFT JOIN uo_series ps ON (ps.series_id=pool.series)
			LEFT JOIN uo_season s ON (s.season_id=ps.season)
			LEFT JOIN uo_team home ON (g.hometeam=home.team_id)
			LEFT JOIN uo_team visitor ON (g.visitorteam=visitor.team_id)
			LEFT JOIN uo_scheduling_name phome ON (g.scheduling_name_home=phome.scheduling_id)
			LEFT JOIN uo_scheduling_name pvisitor ON (g.scheduling_name_visitor=pvisitor.scheduling_id)
		WHERE g.game_id=%d AND g.valid=1 AND s.public_event=1 AND s.maintenance_mode=0%s",
        (int) $gameId,
        TimetablePublicVisibilityCondition(),
    ));
    if (empty($row)) {
        return null;
    }
    $row['home'] = $row['hometeamname'] ?: U_((string) $row['phometeamname']);
    $row['visitor'] = $row['visitorteamname'] ?: U_((string) $row['pvisitorteamname']);
    return $row;
}

function GameName($gameInfo)
{
    if ($gameInfo['hometeam'] && $gameInfo['visitorteam']) {
        return ShortDate($gameInfo['time']) . " " . DefHourFormat($gameInfo['time']) . " " . $gameInfo['hometeamname'] . "-" . $gameInfo['visitorteamname'];
    } else {
        return ShortDate($gameInfo['time']) . " " . DefHourFormat($gameInfo['time']) . " " . $gameInfo['phometeamname'] . "-" . $gameInfo['pvisitorteamname'];
    }
}

function GameHasStarted($gameInfo)
{
    return ($gameInfo['hasstarted'] ?? 0) > 0;
}

/**
 * Recorded halftime of a game in seconds, or null when none was recorded.
 *
 * "Not recorded" is stored as either NULL or 0 depending on which input path
 * wrote the row, and both mean the same thing: no game breaks for half at
 * 0:00. Callers must not intval() the raw column, because that turns a missing
 * halftime into one at second 0, which then sorts ahead of the first goal.
 *
 * @param array $gameInfo game row as returned by GameResult()
 * @return int|null halftime in seconds, or null when not recorded
 */
function GameHalftimeSeconds($gameInfo)
{
    $halftime = intval($gameInfo['halftime'] ?? 0);

    return $halftime > 0 ? $halftime : null;
}

/**
 * A live halftime can only follow the latest timed goal. The scheduled end
 * is a clock display value. Only a confirmed restart belongs in uo_game.
 *
 * @return array{goal: array, manual: bool, end: ?int}|null
 */
function GameHalftimeState($game, $lastGoal, $pool, $halfCap, $manualGoal = null)
{
    $duration = (int) ($pool['halftime'] ?? 0) * 60;
    if ($duration <= 0 || !isset($lastGoal['time']) || GameHalftimeSeconds($game) !== null
        || (int) $lastGoal['homescore'] !== (int) $game['homescore']
        || (int) $lastGoal['visitorscore'] !== (int) $game['visitorscore']) {
        return null;
    }

    $goal = [
        'num' => (int) $lastGoal['num'],
        'time' => (int) $lastGoal['time'],
        'timestamp' => $lastGoal['timestamp'] ?? null,
    ];
    $target = (int) ($pool['halftimescore'] ?? 0);
    if ($halfCap && (int) $halfCap['time'] <= $goal['time']) {
        $capTarget = (int) $halfCap['info'];
        $target = $target > 0 ? min($target, $capTarget) : $capTarget;
    }

    // Only the team scoring this goal can have reached the target first.
    $home = (int) $lastGoal['homescore'];
    $away = (int) $lastGoal['visitorscore'];
    $reached = $target > 0 && ($lastGoal['ishomegoal']
        ? $home === $target && $away < $target
        : $away === $target && $home < $target);
    $manual = $manualGoal === $goal;

    return [
        'goal' => $goal,
        'manual' => $manual,
        'end' => $manual || $reached ? $goal['time'] + $duration : null,
    ];
}

/**
 * State of a game's clock, for the scorekeeper pages that display it.
 *
 * `ongoing` means the clock is running, which is narrower than the isongoing
 * column it is read from. That column marks the game as in progress and is
 * also set by the result entry paths in GameUpdateResult(), which never start
 * a clock. Reporting those games as running handed the client a clock with no
 * start time, so it counted up from zero and fell back to zero again on the
 * next request. The clock is only meaningful once timer_start is set.
 *
 * `started` stays broader on purpose: a game in progress can have its clock
 * started, so the page offers that.
 *
 * @param int $gameId uo_game.game_id
 * @return array timer state, matching ScorekeeperTimerStateDefaults()
 */
function GameTimerState($gameId)
{
    $gameId = (int) $gameId;
    $state = [
        "started" => false,
        "ongoing" => false,
        "paused" => false,
        "elapsed" => 0,
        "mm" => 0,
        "ss" => 0,
        "rss" => 0,
    ];

    $query = sprintf(
        "SELECT hasstarted, isongoing, timer_start, timer_pause_start, timer_paused_duration FROM uo_game WHERE game_id=%d LIMIT 1",
        $gameId,
    );
    $row = DBQueryToRow($query);
    if (!$row) {
        return $state;
    }

    $state['started'] = ((int) $row['hasstarted'] > 0) || !empty($row['timer_start']);
    $state['ongoing'] = (int) $row['isongoing'] === 1 && !empty($row['timer_start']);
    $state['paused'] = $state['ongoing'] && !empty($row['timer_pause_start']);

    if (empty($row['timer_start'])) {
        return $state;
    }

    $elapsed = time() - (int) $row['timer_start'] - (int) $row['timer_paused_duration'];
    if (!empty($row['timer_pause_start'])) {
        $elapsed -= time() - (int) $row['timer_pause_start'];
    }
    $elapsed = max(0, $elapsed);

    $state['elapsed'] = $elapsed;
    $state['mm'] = (int) floor($elapsed / 60);
    $state['ss'] = $elapsed % 60;
    $state['rss'] = (int) (round($state['ss'] / 5) * 5);

    if ($state['rss'] === 60) {
        $state['mm']++;
        $state['rss'] = 0;
    }

    return $state;
}

/**
 * Timeouts one team is allowed in a game, from the game's pool format.
 *
 * `timeoutsper` says whether `timeouts` counts per game or per half.
 * `timeoutsovertime` adds recordable overtime timeout slots. Falls back to 4
 * regulation slots when the pool does not define a limit, which is what the
 * scorekeeper offered before pool formats were consulted.
 *
 * @param int $gameId uo_game.game_id
 * @return int allowed timeouts per team
 */
function GameTimeoutsPerTeam($gameId)
{
    $default = 4;
    $poolId = GamePool($gameId);
    if (!$poolId) {
        return $default;
    }

    $pool = PoolInfo($poolId);
    if (!$pool) {
        return $default;
    }

    $timeouts = empty($pool['timeouts']) ? $default : (int) $pool['timeouts'];
    if (!empty($pool['timeouts']) && ($pool['timeoutsper'] ?? '') === 'half') {
        $timeouts *= 2;
    }
    $timeouts += max(0, (int) ($pool['timeoutsovertime'] ?? 0));

    return max(1, $timeouts);
}

/**
 * Highest number of timeouts recorded for either team in a game.
 *
 * Saving a timeout form clears every timeout and rewrites only the rendered
 * slots, so a page must never offer fewer slots than this or it silently
 * deletes what it did not show.
 */
function GameRecordedTimeoutCount($timeouts)
{
    $home = 0;
    $away = 0;
    foreach ($timeouts as $timeout) {
        if ((int) $timeout['ishome'] === 1) {
            $home++;
        } else {
            $away++;
        }
    }

    return max($home, $away);
}

/**
 * Highest score a game result may carry.
 *
 * Its purpose is to keep a mistyped score out of standings and statistics, so
 * it is deliberately far above any real Ultimate score.
 */
const MAX_GAME_SCORE = 1000;

/**
 * Returns true when a value is a whole number within the allowed score range.
 *
 * Accepts integers and digit strings, since callers pass both.
 */
function IsValidGameScore($score)
{
    if (is_int($score)) {
        return $score >= 0 && $score <= MAX_GAME_SCORE;
    }

    if (is_string($score) && ctype_digit(trim($score))) {
        return (int) trim($score) <= MAX_GAME_SCORE;
    }

    return false;
}

/**
 * $snapshot defaults true, so a caller gets a restore point unless it opts
 * out. The per-point caller in scorekeeper/ does, since a snapshot per point
 * would mean roughly one per goal (see docs/scoresheet-history.md).
 */
function GameUpdateResult($gameId, $home, $away, $snapshot = true)
{
    // Enforced here rather than per entry point.
    if (!IsValidGameScore($home) || !IsValidGameScore($away)) {
        return false;
    }
    if (hasEditGameEventsRight($gameId)) {
        // Read before snapshotting, for the reason GameSetScoreSheetKeeper()
        // gives: a pre-filled ongoing score can be resubmitted unchanged.
        $stored = DBQueryToRow(sprintf(
            "SELECT homescore, visitorscore, isongoing, hasstarted FROM uo_game WHERE game_id=%d",
            (int) $gameId,
        ));
        if (
            is_array($stored)
            && $stored['homescore'] !== null && (int) $stored['homescore'] === (int) $home
            && $stored['visitorscore'] !== null && (int) $stored['visitorscore'] === (int) $away
            && (int) $stored['isongoing'] === 1 && (int) $stored['hasstarted'] === 1
        ) {
            return true;
        }

        if ($snapshot) {
            ScoresheetHistorySnapshotIfNeeded($gameId);
        }
        $query = sprintf(
            "UPDATE uo_game SET %s, homescore='%s', visitorscore='%s', isongoing='1', hasstarted='1' WHERE game_id='%s'",
            GameMixedRatioStartSql(),
            DBEscapeString($home),
            DBEscapeString($away),
            DBEscapeString($gameId),
        );
        $result = DBQuery($query);
        ScoresheetHistoryRecord($gameId, "result", "update", [
            'home' => (int) $home,
            'away' => (int) $away,
            'state' => "ongoing",
        ]);

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

/**
 * Adds one point to, or takes one from, a team's score in a single statement,
 * so simultaneous taps from several devices all count. The game is marked
 * ongoing. A final result, or a score that would leave 0..MAX_GAME_SCORE, is
 * left alone. Back at 0 - 0 with no game clock started, the tap undid an
 * accidental one, so the game returns to not started. Like the per-point
 * GameUpdateResult() caller, a tap takes no history snapshot.
 *
 * @param int $gameId uo_game.game_id
 * @param bool $home true for the home team
 * @param int $delta 1 or -1
 * @return bool true when the score changed
 */
function GameApplyScoreTap($gameId, $home, $delta)
{
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game');
    }
    $homeDelta = $home ? ($delta > 0 ? 1 : -1) : 0;
    $awayDelta = $home ? 0 : ($delta > 0 ? 1 : -1);
    DBExecute(sprintf(
        "UPDATE uo_game SET %5\$s, homescore=COALESCE(homescore,0)+%1\$d, visitorscore=COALESCE(visitorscore,0)+%2\$d,
			isongoing=1, hasstarted=1
		WHERE game_id=%3\$d AND (hasstarted=0 OR isongoing=1)
			AND COALESCE(homescore,0)+%1\$d BETWEEN 0 AND %4\$d
			AND COALESCE(visitorscore,0)+%2\$d BETWEEN 0 AND %4\$d",
        $homeDelta,
        $awayDelta,
        (int) $gameId,
        MAX_GAME_SCORE,
        GameMixedRatioStartSql(),
    ));
    if (DBAffectedRows() < 1) {
        return false;
    }

    $stored = DBQueryToRow(sprintf(
        "SELECT homescore, visitorscore, timer_start FROM uo_game WHERE game_id=%d",
        (int) $gameId,
    ));
    if ((int) $stored['homescore'] === 0 && (int) $stored['visitorscore'] === 0 && empty($stored['timer_start'])) {
        // Conditional, so a tap or clock start landing after the read is kept.
        ScoresheetHistorySnapshotIfNeeded($gameId);
        DBExecute(sprintf(
            "UPDATE uo_game SET homescore=NULL, visitorscore=NULL, isongoing=0, hasstarted=0,
				timer_pause_start=NULL, timer_paused_duration=0
			WHERE game_id=%d AND homescore=0 AND visitorscore=0 AND isongoing=1 AND timer_start IS NULL",
            (int) $gameId,
        ));
        if (DBAffectedRows() > 0) {
            LogGameUpdate($gameId, "result cleared");
            ScoresheetHistoryRecord($gameId, "result", "clear", []);
            $poolId = GamePool($gameId);
            ResolvePoolStandings($poolId);
            PoolResolvePlayed($poolId);
            return true;
        }
    }
    ScoresheetHistoryRecord($gameId, "result", "update", [
        'home' => (int) $stored['homescore'],
        'away' => (int) $stored['visitorscore'],
        'state' => "ongoing",
    ]);

    return true;
}

/**
 * $expected, when given as [home, away] (null for no score), is the score the
 * caller showed: the result is saved only while the stored score still
 * matches, so a stale page cannot finalize over a newer point.
 */
function GameSetResult($gameId, $home, $away, $updatePools = true, $expected = null)
{
    if (!IsValidGameScore($home) || !IsValidGameScore($away)) {
        return false;
    }
    if (hasEditGameEventsRight($gameId)) {
        // Read before snapshotting, the same no-op guard GameUpdateResult()
        // applies. The timer columns are part of the comparison because this
        // statement clears them too, and a restore can leave a finalized game
        // holding them -- so a matching score alone is not a no-op.
        $stored = DBQueryToRow(sprintf(
            "SELECT homescore, visitorscore, isongoing, hasstarted,
				timer_start, timer_pause_start, timer_paused_duration
				FROM uo_game WHERE game_id=%d",
            (int) $gameId,
        ));
        $unchanged = is_array($stored)
            && $stored['homescore'] !== null && (int) $stored['homescore'] === (int) $home
            && $stored['visitorscore'] !== null && (int) $stored['visitorscore'] === (int) $away
            && (int) $stored['isongoing'] === 0 && (int) $stored['hasstarted'] === 2
            && $stored['timer_start'] === null && $stored['timer_pause_start'] === null
            && (int) $stored['timer_paused_duration'] === 0;

        $expectedClause = "";
        if ($expected !== null) {
            $expectedClause = sprintf(
                " AND homescore <=> %s AND visitorscore <=> %s",
                $expected[0] === null ? "NULL" : (int) $expected[0],
                $expected[1] === null ? "NULL" : (int) $expected[1],
            );
            if (
                !is_array($stored)
                || ($stored['homescore'] === null ? null : (int) $stored['homescore']) !== $expected[0]
                || ($stored['visitorscore'] === null ? null : (int) $stored['visitorscore']) !== $expected[1]
            ) {
                return false;
            }
        }

        if ($unchanged) {
            // The recompute stays on this path, where it ran before the
            // guard existed: the guard is about not leaving a restore point
            // and an audit row for a save that changed nothing, and dropping
            // a recompute that used to run is not part of that.
            if ($updatePools) {
                $poolId = GamePool($gameId);
                ResolvePoolStandings($poolId);
                PoolResolvePlayed($poolId);
            }
            return true;
        }

        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "UPDATE uo_game SET %s, homescore='%s', visitorscore='%s', isongoing='0', hasstarted='2', timer_start=NULL, timer_pause_start=NULL, timer_paused_duration=0 WHERE game_id='%s'%s",
            GameMixedRatioStartSql(),
            DBEscapeString($home),
            DBEscapeString($away),
            DBEscapeString($gameId),
            $expectedClause,
        );
        $result = DBQuery($query);
        if ($expected !== null && DBAffectedRows() < 1) {
            return false;
        }
        LogGameUpdate($gameId, "result: $home - $away");
        ScoresheetHistoryRecord($gameId, "result", "update", [
            'home' => (int) $home,
            'away' => (int) $away,
            'state' => "final",
        ]);

        if ($updatePools) {
            $poolId = GamePool($gameId);
            ResolvePoolStandings($poolId);
            PoolResolvePlayed($poolId);
        }
        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function SeasonForfeitGames($seasonId)
{
    $query = sprintf(
        "SELECT g.game_id, g.time, g.homescore, g.visitorscore,
		        ht.name AS hometeamname, vt.name AS visitorteamname,
		        po.pool_id, po.name AS poolname,
		        se.series_id, se.name AS seriesname
		 FROM uo_game g
		 INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
		 LEFT JOIN uo_team ht ON g.hometeam = ht.team_id
		 LEFT JOIN uo_team vt ON g.visitorteam = vt.team_id
		 LEFT JOIN uo_pool po ON po.pool_id = gp.pool
		 LEFT JOIN uo_series se ON po.series = se.series_id
		 WHERE se.season = '%s' AND g.forfeit > 0
		 ORDER BY g.time",
        DBEscapeString($seasonId),
    );
    $result = DBQuery($query);
    $games = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $games[] = $row;
    }
    return $games;
}

// Forfeit codes: 0 = not a forfeit, 1 = home team forfeited (away wins),
// 2 = away team forfeited (home wins), 3 = both teams forfeited (both lose).
function GameSetForfeit($gameId, $forfeit)
{
    $seasonId = GameSeason($gameId);
    if (isEventReadonly($seasonId) && !canBypassEventReadonly($seasonId)) {
        die('Insufficient rights to edit game');
    }
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game');
    }
    $forfeit = max(0, min(3, intval($forfeit)));
    $labels = [0 => "none", 1 => "home", 2 => "away", 3 => "both"];

    // admin/editgame.php posts the forfeit select with every save of a
    // finalized game, so the value arrives unchanged on edits that are about
    // something else. Read before snapshotting for the same reason as
    // GameSetCapEvent(): the snapshot precedes the write, so a DBAffectedRows()
    // gate alone would still leave a restore point.
    $stored = DBQueryToValue(
        sprintf("SELECT forfeit FROM uo_game WHERE game_id=%d", (int) $gameId),
    );
    $unchanged = $stored !== null && $stored !== false && (int) $stored === $forfeit;

    $result = true;
    if (!$unchanged) {
        ScoresheetHistorySnapshotIfNeeded($gameId);
        LogGameUpdate($gameId, "forfeit: " . $labels[$forfeit]);
        $query = sprintf(
            "UPDATE uo_game SET forfeit='%d' WHERE game_id='%s'",
            $forfeit,
            DBEscapeString($gameId),
        );
        $result = DBQuery($query);
        ScoresheetHistoryRecord($gameId, "forfeit", "update", ['forfeit' => $labels[$forfeit]]);
    }

    // Outside the guard, so an unchanged forfeit still recomputes. The same
    // admin/editgame.php save that posts the value unchanged also applies the
    // fixture change, and SetGame() recomputes nothing, so this is the only
    // recompute on that path -- skipping it leaves the cached standings
    // crediting the previous teams.
    //
    // Forfeited games carry no spirit; recompute visibility and cached team
    // statistics so their data is dropped from averages (and restored on undo).
    if (function_exists('RefreshGameSpiritData')) {
        RefreshGameSpiritData($gameId);
    }
    // The forfeit direction changes the win/loss a game contributes, so
    // recompute the cached pool standings the same way GameSetResult() does.
    $poolId = GamePool($gameId);
    ResolvePoolStandings($poolId);
    PoolResolvePlayed($poolId);
    return $result;
}

function GameClearResult($gameId, $updatepools = true)
{
    if (hasEditGameEventsRight($gameId)) {
        // Read before snapshotting, the same no-op guard GameSetResult()
        // applies: clearing an already-cleared game is a button press away on
        // user/addresult.php.
        $stored = DBQueryToRow(sprintf(
            "SELECT homescore, visitorscore, isongoing, hasstarted,
				timer_start, timer_pause_start, timer_paused_duration
				FROM uo_game WHERE game_id=%d",
            (int) $gameId,
        ));
        if (
            is_array($stored)
            && $stored['homescore'] === null && $stored['visitorscore'] === null
            && (int) $stored['isongoing'] === 0 && (int) $stored['hasstarted'] === 0
            && $stored['timer_start'] === null && $stored['timer_pause_start'] === null
            && (int) $stored['timer_paused_duration'] === 0
        ) {
            if ($updatepools) {
                $poolId = GamePool($gameId);
                ResolvePoolStandings($poolId);
                PoolResolvePlayed($poolId);
            }
            return true;
        }

        LogGameUpdate($gameId, "result cleared");
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "UPDATE uo_game SET homescore=NULL, visitorscore=NULL, isongoing='0', hasstarted='0', timer_start=NULL, timer_pause_start=NULL, timer_paused_duration=0 WHERE game_id='%s'",
            DBEscapeString($gameId),
        );
        $result = DBQuery($query);
        ScoresheetHistoryRecord($gameId, "result", "clear", []);

        if ($updatepools) {
            $poolId = GamePool($gameId);
            ResolvePoolStandings($poolId);
            PoolResolvePlayed($poolId);
        }
        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameSetDefenses($gameId, $home, $away)
{
    if (hasEditGameEventsRight($gameId)) {
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "UPDATE uo_game SET homedefenses='%s', visitordefenses='%s' WHERE game_id='%s'",
            DBEscapeString($home),
            DBEscapeString($away),
            DBEscapeString($gameId),
        );
        $result = DBQuery($query);
        ScoresheetHistoryRecord($gameId, "defense", "update", [
            'home' => (int) $home,
            'away' => (int) $away,
        ]);

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

/**
 * Returns true when a player may be put on a game roster.
 *
 * Only players of the game's two teams qualify, and when the event requires
 * accreditation, only accredited ones. A player already on the roster stays
 * allowed so that renumbering and re-saving an existing roster keeps working,
 * even after a team change.
 */
function GameAllowsPlayerOnRoster($gameId, $playerId)
{
    $onRoster = DBQueryToValue(sprintf(
        "SELECT COUNT(*) FROM uo_played WHERE game=%d AND player=%d",
        (int) $gameId,
        (int) $playerId,
    ));
    if ((int) $onRoster > 0) {
        return true;
    }

    $playsForGameTeam = DBQueryToValue(sprintf(
        "SELECT COUNT(*) FROM uo_game g
            INNER JOIN uo_player p ON (p.team=g.hometeam OR p.team=g.visitorteam)
            WHERE g.game_id=%d AND p.player_id=%d",
        (int) $gameId,
        (int) $playerId,
    ));
    if ((int) $playsForGameTeam === 0) {
        return false;
    }

    $seasonInfo = SeasonInfo(GameSeason($gameId));
    return empty($seasonInfo['require_accreditation']) || isAccredited($playerId);
}

function GameAddPlayer($gameId, $playerId, $number)
{
    if (hasEditGamePlayersRight($gameId)) {
        // Enforced here so every roster path inherits it, not only the page
        // handlers that check accreditation themselves.
        if (!GameAllowsPlayerOnRoster($gameId, $playerId)) {
            return false;
        }
        ScoresheetHistorySnapshotIfNeeded($gameId);

        // A null number keeps an unnumbered player unnumbered (a restore preserves those).
        $numberSql = $number === null ? "NULL" : (string) (int) $number;
        $query = sprintf(
            "INSERT INTO uo_played
			(game, player, num, accredited) 
			VALUES ('%s', '%s', %s, %d)
			ON DUPLICATE KEY UPDATE num=%s",
            DBEscapeString($gameId),
            DBEscapeString($playerId),
            $numberSql,
            (int) isAccredited($playerId),
            $numberSql,
        );

        $result = DBQuery($query);
        if ($number !== null) {
            $query = sprintf(
                "UPDATE uo_player SET num=%d WHERE player_id=%d",
                (int) $number,
                (int) $playerId,
            );

            $result = DBQuery($query);
        }
        ScoresheetHistoryRecord($gameId, "played", "add", ['player' => (int) $playerId, 'num' => $number === null ? null : (int) $number]);

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameAddNewPlayer($gameId, $firstname, $lastname, $accrid, $teamId, $number)
{
    if (hasEditGamePlayersRight($gameId)) {
        $game = GameInfo($gameId);
        if (!in_array((int) $teamId, [(int) ($game['hometeam'] ?? 0), (int) ($game['visitorteam'] ?? 0)], true)) {
            return false;
        }
        // The nested GameAddPlayer() below runs with history suppressed, so
        // its own snapshot attempt would be a no-op.
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "INSERT INTO uo_player (firstname, lastname, accreditation_id, team) VALUES ('%s', '%s', '%s', %d)",
            DBEscapeString($firstname),
            DBEscapeString($lastname),
            DBEscapeString($accrid),
            (int) $teamId,
        );
        $playerId = DBQueryInsert($query);

        $suppressedBefore = ScoresheetHistorySuppressed();
        ScoresheetHistorySuppressed(true);
        $added = GameAddPlayer($gameId, $playerId, $number);
        ScoresheetHistorySuppressed($suppressedBefore);
        if ($added) {
            ScoresheetHistoryRecord($gameId, "played", "add", [
                'player' => (int) $playerId,
                'num' => (int) $number,
                'created' => 1,
            ]);
        }
    } else {
        die('Insufficient rights to edit game');
    }
}

/** Return players whose scoresheet entries require their game roster rows. */
function GameRosterReferencedPlayers($gameId, array $playerIds)
{
    if ($playerIds === []) {
        return [];
    }
    $gameId = (int) $gameId;
    $ids = implode(',', array_map('intval', $playerIds));
    $rows = DBQueryToArrayUncached("SELECT scorer AS player FROM uo_goal WHERE game=$gameId AND scorer IN ($ids)
        UNION SELECT assist FROM uo_goal WHERE game=$gameId AND assist IN ($ids)
        UNION SELECT author FROM uo_defense WHERE game=$gameId AND author IN ($ids)");
    return array_map('intval', array_column($rows, 'player'));
}

/** Check whether deleting these players would change any surviving scoresheet. */
function PlayersUsedInSurvivingGames(array $playerIds, array $deletedGameIds): bool
{
    if ($playerIds === []) {
        return false;
    }
    $players = implode(',', array_map('intval', $playerIds));
    $games = implode(',', array_map('intval', $deletedGameIds)) ?: '0';
    return (bool) DBQueryToValueUncached("SELECT
        EXISTS (SELECT 1 FROM uo_played WHERE player IN ($players) AND game NOT IN ($games))
        OR EXISTS (SELECT 1 FROM uo_goal WHERE (scorer IN ($players) OR assist IN ($players)) AND game NOT IN ($games))
        OR EXISTS (SELECT 1 FROM uo_defense WHERE author IN ($players) AND game NOT IN ($games))");
}

/** Remove one roster row through a browser editor, retaining credited players. */
function GameRemoveUnreferencedPlayer($gameId, $playerId)
{
    if (!hasEditGamePlayersRight($gameId)) {
        die('Insufficient rights to edit game');
    }
    $gameId = (int) $gameId;
    return DBRunTransaction(function () use ($gameId, $playerId) {
        DBQueryToValueUncached("SELECT game_id FROM uo_game WHERE game_id=$gameId FOR UPDATE");
        return GameRosterReferencedPlayers($gameId, [$playerId]) === [] && GameRemovePlayer($gameId, $playerId);
    });
}

function GameRemovePlayer($gameId, $playerId)
{
    if (hasEditGamePlayersRight($gameId)) {
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "DELETE FROM uo_played
			WHERE game='%s' AND player='%s'",
            DBEscapeString($gameId),
            DBEscapeString($playerId),
        );

        $result = DBQuery($query);
        if (DBAffectedRows() > 0) {
            ScoresheetHistoryRecord($gameId, "played", "remove", ['player' => (int) $playerId]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameRemoveAllPlayers($gameId)
{
    if (hasEditGamePlayersRight($gameId)) {
        $removed = (int) DBQueryToValue(sprintf("SELECT COUNT(*) FROM uo_played WHERE game=%d", (int) $gameId));
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "DELETE FROM uo_played
			WHERE game='%s'",
            DBEscapeString($gameId),
        );

        $result = DBQuery($query);
        if ($removed > 0) {
            ScoresheetHistoryRecord($gameId, "played", "clear", ['removed' => $removed]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameSetPlayerNumber($gameId, $playerId, $number)
{
    if (hasEditGamePlayersRight($gameId)) {
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "UPDATE uo_played
			SET num=%s, accredited=%d 
			WHERE game=%d AND player=%d",
            $number === null ? "NULL" : (string) (int) $number,
            (int) isAccredited($playerId),
            (int) $gameId,
            (int) $playerId,
        );

        $result = DBQuery($query);
        if (DBAffectedRows() > 0) {
            ScoresheetHistoryRecord($gameId, "played", "update", ['player' => (int) $playerId, 'num' => $number === null ? null : (int) $number]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameRemoveAllScores($gameId)
{
    if (hasEditGameEventsRight($gameId)) {
        $removed = (int) DBQueryToValue(sprintf("SELECT COUNT(*) FROM uo_goal WHERE game=%d", (int) $gameId));
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "DELETE FROM uo_goal 
			WHERE game='%s'",
            DBEscapeString($gameId),
        );

        $result = DBQuery($query);
        if ($removed > 0) {
            ScoresheetHistoryRecord($gameId, "goal", "clear", ['removed' => $removed]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameRemoveAllDefenses($gameId)
{
    if (hasEditGameEventsRight($gameId)) {
        $removed = (int) DBQueryToValue(sprintf("SELECT COUNT(*) FROM uo_defense WHERE game=%d", (int) $gameId));
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "DELETE FROM uo_defense 
			WHERE game='%s'",
            DBEscapeString($gameId),
        );

        $result = DBQuery($query);
        if ($removed > 0) {
            ScoresheetHistoryRecord($gameId, "defense", "clear", ['removed' => $removed]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}


// The three per-goal mutators -- this one, GameAddScore() and
// GameAddScoreEntry() -- do not call ScoresheetHistorySnapshotIfNeeded(): the
// scorekeeper saves one goal per request, so that would mean roughly one
// snapshot per point. GameRemoveAllScores() covers the bulk desktop save.
function GameRemoveScore($gameId, $num)
{
    if (hasEditGameEventsRight($gameId)) {
        $removedGoal = DBQueryToRow(sprintf(
            "SELECT assist, scorer, time, homescore, visitorscore, ishomegoal, iscallahan
			FROM uo_goal WHERE game=%d AND num=%d",
            (int) $gameId,
            (int) $num,
        ));

        $query = sprintf(
            "DELETE FROM uo_goal
			WHERE game='%s' AND num=%d",
            DBEscapeString($gameId),
            (int) $num,
        );

        $result = DBQuery($query);
        // A point already gone -- a resubmitted delete, or a $num this caller
        // never held -- deletes nothing, and must not be recorded as a removal.
        if (DBAffectedRows() > 0) {
            ScoresheetHistoryRecord($gameId, "goal", "remove", [
                'num' => (int) $num,
                'scorer' => !empty($removedGoal['scorer']) ? (int) $removedGoal['scorer'] : null,
                'assist' => !empty($removedGoal['assist']) ? (int) $removedGoal['assist'] : null,
                'time' => $removedGoal ? (int) $removedGoal['time'] : null,
                'score' => $removedGoal ? (int) $removedGoal['homescore'] . "-" . (int) $removedGoal['visitorscore'] : null,
                'home' => $removedGoal ? (!empty($removedGoal['ishomegoal']) ? 1 : 0) : null,
                'callahan' => $removedGoal ? (!empty($removedGoal['iscallahan']) ? 1 : 0) : null,
            ]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

/**
 * Lowers the game's aggregate result back onto its remaining goals.
 *
 * Removing a goal only deletes the uo_goal row, so the score on uo_game keeps
 * counting it. Nothing brings that total back down on its own: the scoresheet
 * raises the aggregate only when a new goal beats the stored total, so a goal
 * corrected in favour of the other team leaves the published result wrong
 * until the game is finalized. Callers that delete a goal must call this.
 *
 * The result is only lowered when it was actually tracking the goals, which is
 * true exactly when it still shows the score the removed goal carried. A game
 * whose scoresheet was never completed can be finalized at its real score
 * through user/addresult.php while only a handful of goals were typed in, and deleting
 * one of those goals must not drop the published result to the scoresheet's
 * partial total.
 *
 * Only the score is touched. Whether the game is running or finished is not
 * this function's business, so isongoing, hasstarted and the timer columns are
 * left as they are, unlike GameSetResult() and GameClearResult(). The cached
 * pool standings are refreshed the way those two do, because a goal can be
 * deleted from a game that was already finalized.
 *
 * @param int $gameId uo_game.game_id
 * @param int $removedHome home score the removed goal carried
 * @param int $removedAway visitor score the removed goal carried
 * @return bool result of the update, or false when the result was left alone
 */
function GameSyncResultFromGoals($gameId, $removedHome, $removedAway)
{
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game');
    }

    $stored = DBQueryToRow(sprintf(
        "SELECT homescore, visitorscore FROM uo_game WHERE game_id=%d LIMIT 1",
        (int) $gameId,
    ));
    if (!$stored
        || (int) $stored['homescore'] !== (int) $removedHome
        || (int) $stored['visitorscore'] !== (int) $removedAway
    ) {
        return false;
    }

    $query = sprintf(
        "SELECT homescore, visitorscore
		FROM uo_goal
		WHERE game=%d
		ORDER BY num DESC
		LIMIT 1",
        (int) $gameId,
    );
    $lastgoal = DBQueryToRow($query);

    $home = $lastgoal ? (int) $lastgoal['homescore'] : 0;
    $away = $lastgoal ? (int) $lastgoal['visitorscore'] : 0;

    LogGameUpdate($gameId, "result from goals: $home - $away");
    $result = DBQuery(sprintf(
        "UPDATE uo_game SET homescore='%s', visitorscore='%s' WHERE game_id=%d",
        DBEscapeString($home),
        DBEscapeString($away),
        (int) $gameId,
    ));
    ScoresheetHistoryRecord($gameId, "result", "update", [
        'home' => (int) $home,
        'away' => (int) $away,
        'state' => "from_goals",
    ]);

    $poolId = GamePool($gameId);
    ResolvePoolStandings($poolId);
    PoolResolvePlayed($poolId);

    return $result;
}

/**
 * Add goal to game. Does not update game result!
 *
 */
// No snapshot here either -- see GameRemoveScore().
function GameAddScore($gameId, $pass, $goal, $time, $number, $hscores, $ascores, $home, $iscallahan)
{
    if (hasEditGameEventsRight($gameId)) {
        $assistValue = ($pass === -1 || $pass === "" || $pass === null) ? "NULL" : "'" . DBEscapeString($pass) . "'";
        $scorerValue = ($goal === -1 || $goal === "" || $goal === null) ? "NULL" : "'" . DBEscapeString($goal) . "'";
        $query = sprintf(
            "INSERT INTO uo_goal 
				(game, num, assist, scorer, time, homescore, visitorscore, ishomegoal, iscallahan) 
				VALUES ('%s', '%s', %s, %s, '%s', '%s', '%s', '%s', '%s')
				ON DUPLICATE KEY UPDATE 
				assist=%s, scorer=%s, time='%s', homescore='%s', visitorscore='%s', ishomegoal='%s', iscallahan='%s'",
            DBEscapeString($gameId),
            DBEscapeString($number),
            $assistValue,
            $scorerValue,
            DBEscapeString($time),
            DBEscapeString($hscores),
            DBEscapeString($ascores),
            DBEscapeString($home),
            DBEscapeString($iscallahan),
            $assistValue,
            $scorerValue,
            DBEscapeString($time),
            DBEscapeString($hscores),
            DBEscapeString($ascores),
            DBEscapeString($home),
            DBEscapeString($iscallahan),
        );

        $result = DBQuery($query);
        ScoresheetHistoryRecord($gameId, "goal", "add", [
            'num' => (int) $number,
            'scorer' => $goal === null ? null : (int) $goal,
            'assist' => $pass === null ? null : (int) $pass,
            'time' => (int) $time,
            'score' => (int) $hscores . "-" . (int) $ascores,
            'home' => $home ? 1 : 0,
            'callahan' => $iscallahan ? 1 : 0,
        ]);
        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameAddDefense($gameId, $player, $home, $caught, $time, $iscallahan, $number)
{
    if (hasEditGameEventsRight($gameId)) {
        ScoresheetHistorySnapshotIfNeeded($gameId);
        // uo_defense.author is nullable (an unresolvable player on restore),
        // so emit a real SQL NULL rather than the empty string
        // DBEscapeString(null) produces, which would violate the FK.
        $authorValue = ($player === -1 || $player === 0 || $player === "0" || $player === "" || $player === null
            || strcasecmp((string) $player, "x") == 0 || strcasecmp((string) $player, "xx") == 0)
            ? "NULL" : "'" . DBEscapeString($player) . "'";
        $query = sprintf(
            "INSERT INTO uo_defense
			(game, num, author, time, iscallahan, iscaught, ishomedefense)
			VALUES ('%s', '%s', %s, '%s', '%s', '%s', '%s')
			ON DUPLICATE KEY UPDATE
			author=%s, time='%s', iscallahan='%s', iscaught='%s', ishomedefense='%s'",
            DBEscapeString($gameId),
            DBEscapeString($number),
            $authorValue,
            DBEscapeString($time),
            DBEscapeString($iscallahan),
            DBEscapeString($caught),
            DBEscapeString($home),
            $authorValue,
            DBEscapeString($time),
            DBEscapeString($iscallahan),
            DBEscapeString($caught),
            DBEscapeString($home),
        );

        $result = DBQuery($query);
        ScoresheetHistoryRecord($gameId, "defense", "add", [
            'num' => (int) $number,
            'player' => (int) $player,
            'time' => (int) $time,
            'caught' => $caught ? 1 : 0,
            'callahan' => $iscallahan ? 1 : 0,
        ]);
        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

// No snapshot here either -- see GameRemoveScore().
function GameAddScoreEntry($uo_goal)
{
    if (hasEditGameEventsRight($uo_goal['game'])) {
        $assist = $uo_goal['assist'];
        $scorer = $uo_goal['scorer'];
        $assistValue = ($assist === -1 || $assist === 0 || $assist === "0" || $assist === "" || $assist === null || strcasecmp((string) $assist, "x") == 0 || strcasecmp((string) $assist, "xx") == 0) ? "NULL" : "'" . DBEscapeString($assist) . "'";
        $scorerValue = ($scorer === -1 || $scorer === 0 || $scorer === "0" || $scorer === "" || $scorer === null || strcasecmp((string) $scorer, "x") == 0 || strcasecmp((string) $scorer, "xx") == 0) ? "NULL" : "'" . DBEscapeString($scorer) . "'";

        $query = sprintf(
            "INSERT INTO uo_goal 
			(game, num, assist, scorer, time, homescore, visitorscore, ishomegoal, iscallahan) 
			VALUES ('%s', '%s', %s, %s, '%s', '%s', '%s', '%s', '%s')",
            DBEscapeString($uo_goal['game']),
            DBEscapeString($uo_goal['num']),
            $assistValue,
            $scorerValue,
            DBEscapeString($uo_goal['time']),
            DBEscapeString($uo_goal['homescore']),
            DBEscapeString($uo_goal['visitorscore']),
            DBEscapeString($uo_goal['ishomegoal']),
            DBEscapeString($uo_goal['iscallahan']),
        );

        $result = DBQuery($query);
        ScoresheetHistoryRecord($uo_goal['game'], "goal", "add", [
            'num' => (int) $uo_goal['num'],
            'scorer' => isset($uo_goal['scorer']) ? (int) $uo_goal['scorer'] : null,
            'assist' => isset($uo_goal['assist']) ? (int) $uo_goal['assist'] : null,
            'time' => (int) ($uo_goal['time'] ?? 0),
            'score' => (int) $uo_goal['homescore'] . "-" . (int) $uo_goal['visitorscore'],
            'home' => !empty($uo_goal['ishomegoal']) ? 1 : 0,
            'callahan' => !empty($uo_goal['iscallahan']) ? 1 : 0,
        ]);
        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameRemoveAllTimeouts($gameId)
{
    if (hasEditGameEventsRight($gameId)) {
        $removed = (int) DBQueryToValue(sprintf("SELECT COUNT(*) FROM uo_timeout WHERE game=%d", (int) $gameId));
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "DELETE FROM uo_timeout
			WHERE game='%s'",
            DBEscapeString($gameId),
        );

        $result = DBQuery($query);
        if ($removed > 0) {
            ScoresheetHistoryRecord($gameId, "timeout", "clear", ['removed' => $removed]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameAddTimeout($gameId, $number, $time, $home)
{
    if (hasEditGameEventsRight($gameId)) {
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "INSERT INTO uo_timeout
			(game, num, time, ishome)
			VALUES ('%s', '%s', '%s', '%s')",
            DBEscapeString($gameId),
            DBEscapeString($number),
            DBEscapeString($time),
            DBEscapeString($home),
        );

        $result = DBQuery($query);
        ScoresheetHistoryRecord($gameId, "timeout", "add", [
            'num' => (int) $number,
            'time' => (int) $time,
            'home' => $home ? 1 : 0,
        ]);

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

/**
 * Delete one team's timeout number $num. Does not renumber the rest, so
 * callers delete only the team's last one.
 *
 * @param int $gameId uo_game.game_id
 * @param int $number uo_timeout.num
 * @param int $home 1 for the home team, 0 for the visitor
 * @return bool Whether a timeout was deleted
 */
function GameRemoveTimeout($gameId, $number, $home)
{
    return GameRemoveStoppageRow($gameId, 'uo_timeout', 'timeout', $number, $home);
}

/**
 * Delete one team's spirit stoppage number $num, as GameRemoveTimeout() does.
 *
 * @return bool Whether a spirit stoppage was deleted
 */
function GameRemoveSpiritTimeout($gameId, $number, $home)
{
    return GameRemoveStoppageRow($gameId, 'uo_spirit_timeout', 'spirit_timeout', $number, $home);
}

/**
 * Shared by GameRemoveTimeout() and GameRemoveSpiritTimeout(), so both apply
 * the same rights check, snapshot and history row.
 */
function GameRemoveStoppageRow($gameId, $table, $target, $number, $home)
{
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game');
    }
    $where = sprintf("game=%d AND num=%d AND ishome=%d", (int) $gameId, (int) $number, $home ? 1 : 0);
    $time = DBQueryToValueUncached("SELECT time FROM $table WHERE $where");
    if ($time === null) {
        return false;
    }
    ScoresheetHistorySnapshotIfNeeded($gameId);
    DBQuery("DELETE FROM $table WHERE $where");
    if (DBAffectedRows() < 1) {
        return false;
    }
    ScoresheetHistoryRecord($gameId, $target, "remove", [
        'num' => (int) $number,
        'time' => (int) $time,
        'home' => $home ? 1 : 0,
    ]);
    return true;
}

/**
 * Correct the scorer, assist and Callahan flag of goal $num, leaving its side,
 * time and running score alone.
 *
 * @param int $gameId uo_game.game_id
 * @param int $num uo_goal.num
 * @param int|null $scorer uo_player.player_id, null for unknown
 * @param int|null $assist uo_player.player_id, null for none or unknown
 * @param bool $callahan
 * @return bool Whether the goal exists
 */
// No snapshot here either -- see GameRemoveScore().
function GameCorrectScorePlayers($gameId, $num, $scorer, $assist, $callahan)
{
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game');
    }
    $sqlId = fn($id) => $id === null ? "NULL" : (string) (int) $id;
    $where = sprintf("game=%d AND num=%d", (int) $gameId, (int) $num);
    $goal = DBQueryToRowUncached("SELECT homescore, visitorscore FROM uo_goal WHERE $where");
    if (!$goal) {
        return false;
    }
    DBQuery(sprintf(
        "UPDATE uo_goal SET scorer=%s, assist=%s, iscallahan=%d WHERE %s",
        $sqlId($scorer),
        $sqlId($assist),
        $callahan ? 1 : 0,
        $where,
    ));
    // An unchanged correction is a replay away, and records nothing.
    if (DBAffectedRows() > 0) {
        ScoresheetHistoryRecord($gameId, "goal", "update", [
            'num' => (int) $num,
            'scorer' => $scorer === null ? null : (int) $scorer,
            'assist' => $assist === null ? null : (int) $assist,
            'score' => (int) $goal['homescore'] . "-" . (int) $goal['visitorscore'],
            'callahan' => $callahan ? 1 : 0,
        ]);
    }
    return true;
}

function GameRemoveAllSpiritTimeouts($gameId)
{
    if (hasEditGameEventsRight($gameId)) {
        $removed = (int) DBQueryToValue(sprintf("SELECT COUNT(*) FROM uo_spirit_timeout WHERE game=%d", (int) $gameId));
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "DELETE FROM uo_spirit_timeout
			WHERE game='%s'",
            DBEscapeString($gameId),
        );

        $result = DBQuery($query);
        if ($removed > 0) {
            ScoresheetHistoryRecord($gameId, "spirit_timeout", "clear", ['removed' => $removed]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameAddSpiritTimeout($gameId, $number, $time, $home)
{
    if (hasEditGameEventsRight($gameId)) {
        ScoresheetHistorySnapshotIfNeeded($gameId);
        $query = sprintf(
            "INSERT INTO uo_spirit_timeout
			(game, num, time, ishome)
			VALUES ('%s', '%s', '%s', '%s')",
            DBEscapeString($gameId),
            DBEscapeString($number),
            DBEscapeString($time),
            DBEscapeString($home),
        );

        $result = DBQuery($query);
        ScoresheetHistoryRecord($gameId, "spirit_timeout", "add", [
            'num' => (int) $number,
            'time' => (int) $time,
            'home' => $home ? 1 : 0,
        ]);

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameSetScoreSheetKeeper($gameId, $name)
{
    if (hasEditGameEventsRight($gameId)) {
        // Read before snapshotting for the reason GameSetCapEvent() gives: the
        // standalone scorekeeper form posts its pre-filled name
        // unchanged, and the DBAffectedRows() gate below suppresses only the
        // audit row, leaving a restore point for a save that changed nothing.
        // A name longer than uo_game.official compares unequal against the
        // truncated column, which errs towards capturing.
        $stored = DBQueryToRow(sprintf(
            "SELECT official FROM uo_game WHERE game_id=%d",
            (int) $gameId,
        ));
        if (is_array($stored) && array_key_exists('official', $stored)) {
            $unchanged = isset($name)
                ? $stored['official'] === (string) $name
                : $stored['official'] === null;
            if ($unchanged) {
                return true;
            }
        }

        ScoresheetHistorySnapshotIfNeeded($gameId);
        if (isset($name)) {
            $query = sprintf("
		UPDATE uo_game 
		SET official='%s' 
		WHERE game_id='%s'", DBEscapeString($name), DBEscapeString($gameId));
        } else {
            $query = sprintf("
		UPDATE uo_game
		SET official=NULL
		WHERE game_id='%s'", DBEscapeString($gameId));
        }
        $result = DBQuery($query);
        if (DBAffectedRows() > 0) {
            ScoresheetHistoryRecord($gameId, "official", "update", ['name' => (string) $name]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}


function GameSetHalftime($gameId, $time, $expected = null)
{
    if (hasEditGameEventsRight($gameId)) {
        // Read before snapshotting, for the reason GameSetScoreSheetKeeper()
        // gives. Compared as an integer, the way the change row records it.
        $stored = DBQueryToRow(sprintf(
            "SELECT halftime FROM uo_game WHERE game_id=%d",
            (int) $gameId,
        ));
        if (is_array($stored) && array_key_exists('halftime', $stored)) {
            if ($expected !== null && ($stored['halftime'] === null || (int) $stored['halftime'] !== (int) $expected)) {
                return false;
            }
            $unchanged = isset($time)
                ? $stored['halftime'] !== null && (int) $stored['halftime'] === (int) $time
                : $stored['halftime'] === null;
            if ($unchanged) {
                return true;
            }
        }

        ScoresheetHistorySnapshotIfNeeded($gameId);
        if (isset($time)) {
            $query = sprintf("
			UPDATE uo_game 
			SET halftime='%s' 
			WHERE game_id='%s'", DBEscapeString($time), DBEscapeString($gameId));
        } else {
            $query = sprintf("
			UPDATE uo_game 
			SET halftime=NULL 
			WHERE game_id='%s'", DBEscapeString($gameId));
        }
        $result = $expected === null ? DBQuery($query) : DBExecute($query . sprintf(" AND halftime=%d", (int) $expected));
        if ($expected !== null && DBAffectedRows() < 1) {
            return false;
        }
        if (DBAffectedRows() > 0) {
            ScoresheetHistoryRecord($gameId, "halftime", "update", ['time' => isset($time) ? (int) $time : null]);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameSetCaptain($gameId, $teamId, $playerId)
{
    if ((int) $playerId <= 0) {
        return GameSetCaptains($gameId, $teamId, []);
    }

    return GameSetCaptains($gameId, $teamId, [$playerId]);
}

function GameSetStartingTeam($gameId, $home)
{
    if (hasEditGameEventsRight($gameId)) {
        // Read before snapshotting, for the reason GameSetScoreSheetKeeper()
        // gives: the pre-filled first-offence form in scorekeeper/ posts the
        // recorded side on every save, and the DBAffectedRows() gates below
        // suppress only the audit row.
        // uo_gameevent.ishome is NOT NULL, so the comparison needs no null
        // case of its own; the absent row is the null case.
        $offence = DBQueryToRow(sprintf(
            "SELECT ishome FROM uo_gameevent WHERE game=%d AND type='offence' LIMIT 1",
            (int) $gameId,
        ));
        $unchanged = $home === null
            ? empty($offence)
            : (!empty($offence) && (int) $offence['ishome'] === (int) $home);
        if ($unchanged) {
            return true;
        }

        ScoresheetHistorySnapshotIfNeeded($gameId);
        if ($home === null) {
            $query = sprintf(
                "DELETE FROM uo_gameevent WHERE game=%d AND type='offence'",
                (int) $gameId,
            );

            $result = DBQuery($query);
            if (DBAffectedRows() > 0) {
                ScoresheetHistoryRecord($gameId, "gameevent", "remove", ['type' => "start"]);
            }

            return $result;
        } else {
            $query = sprintf(
                "INSERT INTO uo_gameevent (game, num, time, type, ishome) VALUES (%d, 0, 0, 'offence', %d)
			ON DUPLICATE KEY UPDATE ishome='%d'",
                (int) $gameId,
                (int) $home,
                (int) $home,
            );

            $result = DBQuery($query);
            // 1 for the insert, 2 for a changed side, 0 when the recorded side
            // is already the one being set.
            if (DBAffectedRows() > 0) {
                ScoresheetHistoryRecord($gameId, "gameevent", "update", ['type' => "start", 'home' => $home ? 1 : 0]);
            }

            return $result;
        }
    } else {
        die('Insufficient rights to edit game');
    }
}

/**
 * Set the owning (timetable=1) pool for a game in uo_game_pool, guaranteeing
 * exactly one owner row. Promotes an existing timetable=0 carryover row at
 * the same pool and removes any stale timetable=1 row pointing elsewhere.
 * Callers must have verified the appropriate edit-rights for the destination
 * pool's series before invoking.
 *
 * The insert runs before the delete inside a transaction, so a failure on the
 * destination row (for example, an FK violation against uo_pool) rolls back
 * cleanly and leaves the existing owner row in place. This protects against
 * the game disappearing from owner-row joins that the rest of the schema
 * now depends on.
 */
function SetGamePool($gameId, $poolId)
{
    $gameId = (int) $gameId;
    $poolId = (int) $poolId;
    if ($gameId <= 0 || $poolId <= 0) {
        return;
    }
    $previousExceptionMode = DBShouldThrowExceptions();
    DBSetExceptionMode(true);
    try {
        DBQuery('START TRANSACTION');
        DBQuery(sprintf(
            "INSERT INTO uo_game_pool (game, pool, timetable) VALUES (%d, %d, 1)
                ON DUPLICATE KEY UPDATE timetable=1",
            $gameId,
            $poolId,
        ));
        DBQuery(sprintf(
            "DELETE FROM uo_game_pool WHERE game=%d AND timetable=1 AND pool!=%d",
            $gameId,
            $poolId,
        ));
        DBQuery('COMMIT');
    } catch (Throwable $e) {
        DBQuery('ROLLBACK');
        DBSetExceptionMode($previousExceptionMode);
        throw $e;
    }
    DBSetExceptionMode($previousExceptionMode);
}

function AddGame($params)
{
    $poolinfo = PoolInfo($params['pool']);
    if (hasEditGamesRight($poolinfo['series'])) {
        $query = sprintf(
            "INSERT INTO uo_game
			(hometeam, visitorteam, reservation, time, valid, respteam)
			VALUES ('%s', '%s', '%s', '%s', '%s', '%s')",
            DBEscapeString($params['hometeam']),
            DBEscapeString($params['visitorteam']),
            DBEscapeString($params['reservation']),
            DBEscapeString($params['time']),
            DBEscapeString($params['valid']),
            DBEscapeString($params['respteam']),
        );

        $id = DBQueryInsert($query);
        SetGamePool($id, $params['pool']);

        Log1("game", "add", $id);
        return $id;
    } else {
        die('Insufficient rights to add game');
    }
}

function SetGame($gameId, $params)
{
    $series = GameSeries($gameId);
    if (hasEditGamesRight($series)) {
        $gameSeason = GameSeason($gameId);
        if (!empty($params['pool'])) {
            $poolinfo = PoolInfo($params['pool']);
            if (!$poolinfo || !hasEditGamesRight($poolinfo['series'])) {
                die('Insufficient rights to edit game');
            }
            $gameSeason = $poolinfo['season'];
        }
        foreach (['hometeam', 'visitorteam', 'respteam'] as $key) {
            if (!empty($params[$key]) && TeamSeason($params[$key]) !== $gameSeason) {
                die('Insufficient rights to edit game');
            }
        }
        if (!empty($params['reservation'])) {
            $reservationSeason = ReservationSeason($params['reservation']);
            if ($reservationSeason === null ? !isSuperAdmin() : $reservationSeason !== $gameSeason) {
                die('Insufficient rights to edit game');
            }
        }

        $result = null;
        $allowedKeys = array_flip([
            "hometeam",
            "visitorteam",
            "scheduling_name_home",
            "scheduling_name_visitor",
            "reservation",
            "time",
            "valid",
            "islive",
            "liveurl",
        ]);

        $nullableFKs = ['reservation', 'hometeam', 'visitorteam'];
        // Read back rather than derived from $params: the loop below resolves
        // a team column from several shapes, and only an actual change is
        // worth an audit row on a page that saves time and reservation too.
        $readFixtureTeams = function () use ($gameId) {
            $row = DBQueryToRow(sprintf(
                "SELECT hometeam, visitorteam FROM uo_game WHERE game_id=%d",
                (int) $gameId,
            ));
            return [
                'home' => ($row['hometeam'] ?? null) === null ? null : (int) $row['hometeam'],
                'away' => ($row['visitorteam'] ?? null) === null ? null : (int) $row['visitorteam'],
            ];
        };
        $teamsBefore = $readFixtureTeams();
        foreach ($params as $key => $param) {
            if (!isset($allowedKeys[$key]) || $param === null || $param === false) {
                continue;
            }
            $isNullableFK = in_array($key, $nullableFKs, true);
            if (empty($param) && $isNullableFK) {
                $query = sprintf(
                    "UPDATE uo_game SET %s=NULL WHERE game_id='%s'",
                    $key,
                    DBEscapeString($gameId),
                );
            } elseif ($param === '' && $key !== 'liveurl') {
                continue;
            } else {
                $query = sprintf(
                    "UPDATE uo_game SET %s='%s' WHERE game_id='%s'",
                    $key,
                    DBEscapeString($param),
                    DBEscapeString($gameId),
                );
            }
            $result = DBQuery($query);
        }

        // Recorded before SetGamePool() below, which can move the game to
        // another series and so change the rights the history helper resolves.
        // No snapshot, for the reason GameChangeHome() gives.
        $teamsAfter = $readFixtureTeams();
        if ($teamsAfter !== $teamsBefore) {
            // The desktop editor does not rewrite these columns, but it writes
            // goals against them -- ishomegoal and the two rosters are read
            // from the fixture. A sheet opened before the change would attach
            // its points to the replacement teams, so this bumps for identity
            // rather than for column overlap.
            ScoresheetHistoryRecord($gameId, "fixture", "update", [
                'home' => $teamsAfter['home'],
                'away' => $teamsAfter['away'],
            ]);
        }

        if (!empty($params['pool'])) {
            // A pool move can carry the game into another series, which is
            // what GameSeries() -- and so every right the history helpers
            // resolve -- is read from. Recorded before the move for the same
            // reason as the fixture row above, and only when the pool really
            // changes, since editgame.php posts the current pool on every save.
            $poolBefore = (int) GamePool($gameId);
            if ($poolBefore !== (int) $params['pool']) {
                ScoresheetHistoryRecord($gameId, "fixture", "move", [
                    'pool' => (int) $params['pool'],
                    'from' => $poolBefore,
                ]);
            }
            SetGamePool($gameId, $params['pool']);
            $result = true;
        }

        if (!empty($params['respteam'])) {
            $query = sprintf(
                "UPDATE uo_game SET respteam=%d
					WHERE game_id=%d",
                (int) $params['respteam'],
                (int) $gameId,
            );

            DBQuery($query);
        } else {
            $query = sprintf(
                "UPDATE uo_game SET respteam=NULL
					WHERE game_id=%d",
                (int) $gameId,
            );

            DBQuery($query);
        }

        if (!empty($params['name'])) {
            $query = sprintf(
                "INSERT INTO uo_scheduling_name
				(name) VALUES ('%s')",
                DBEscapeString($params['name']),
            );

            $nameId = DBQueryInsert($query);

            $query = sprintf(
                "UPDATE uo_game SET
					name=%d	WHERE game_id=%d",
                (int) $nameId,
                (int) $gameId,
            );
            DBQuery($query);
        } elseif (isset($params['name']) && $params['name'] === '') {
            $query = sprintf(
                "UPDATE uo_game SET name=NULL WHERE game_id=%d",
                (int) $gameId,
            );
            DBQuery($query);
        }

        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

/**
 * Swap home and visitor teams and results.
 */
function GameChangeHome($gameId)
{
    $series = GameSeries($gameId);
    if (hasEditGamesRight($series)) {

        $query = sprintf(
            "SELECT hometeam,visitorteam,respteam, homescore,visitorscore, scheduling_name_home, scheduling_name_visitor FROM uo_game
					WHERE game_id=%d",
            (int) $gameId,
        );
        $game = DBQueryToRow($query);

        $homeTeamSql = $game['visitorteam'] === null ? "NULL" : (string) (int) $game['visitorteam'];
        $visitorTeamSql = $game['hometeam'] === null ? "NULL" : (string) (int) $game['hometeam'];
        $homeScoreSql = $game['visitorscore'] === null ? "NULL" : (string) (int) $game['visitorscore'];
        $visitorScoreSql = $game['homescore'] === null ? "NULL" : (string) (int) $game['homescore'];
        $homeSchedulingSql = $game['scheduling_name_visitor'] === null ? "NULL" : (string) (int) $game['scheduling_name_visitor'];
        $visitorSchedulingSql = $game['scheduling_name_home'] === null ? "NULL" : (string) (int) $game['scheduling_name_home'];
        if ($game['respteam'] === null) {
            $respTeamSql = "NULL";
        } elseif ($game['hometeam'] == $game['respteam']) {
            $respTeamSql = $homeTeamSql;
        } elseif ($game['visitorteam'] == $game['respteam']) {
            $respTeamSql = $visitorTeamSql;
        } else {
            $respTeamSql = (string) (int) $game['respteam'];
        }

        $query = sprintf(
            "UPDATE uo_game SET hometeam=%s,visitorteam=%s,homescore=%s,visitorscore=%s, scheduling_name_home=%s, scheduling_name_visitor=%s, respteam=%s
					WHERE game_id=%d",
            $homeTeamSql,
            $visitorTeamSql,
            $homeScoreSql,
            $visitorScoreSql,
            $homeSchedulingSql,
            $visitorSchedulingSql,
            $respTeamSql,
            (int) $gameId,
        );

        DBQuery($query);

        // Swapping the sides is a fixture identity change, for the reason
        // SetGame() gives.

        // No snapshot: the state captured before a swap records the old
        // hometeam/visitorteam, so ScoresheetHistoryEntry() would withhold it as a
        // fixture mismatch the moment this write lands. A swap is its own
        // inverse anyway, so the audit row is the whole point.
        ScoresheetHistoryRecord($gameId, "fixture", "swap", [
            'home' => $game['visitorteam'] === null ? null : (int) $game['visitorteam'],
            'away' => $game['hometeam'] === null ? null : (int) $game['hometeam'],
        ]);
    } else {
        die('Insufficient rights to delete game');
    }
}

function GameChangeName($gameId, $name)
{
    $gameinfo = GameInfo($gameId);
    if (hasEditGamesRight($gameinfo['series'])) {
        $nameRef = DBQueryToValue(sprintf("SELECT name FROM uo_game WHERE game_id=%d", (int) $gameId));
        if (empty($nameRef)) {
            $query = sprintf(
                "INSERT INTO uo_scheduling_name 
				(name) VALUES ('%s')",
                DBEscapeString($name),
            );
            $nameId = DBQueryInsert($query);

            $query = sprintf(
                "UPDATE uo_game SET name=%d WHERE game_id=%d",
                (int) $nameId,
                (int) $gameId,
            );
            $result = DBQuery($query);
        } else {
            $query = sprintf(
                "UPDATE uo_scheduling_name SET
				name='%s' WHERE scheduling_id=%d",
                DBEscapeString($name),
                (int) $nameRef,
            );
            $result = DBQuery($query);
        }
        return $result;
    } else {
        die('Insufficient rights to edit game');
    }
}

function GameProcessMassInput($post)
{
    $html = "";
    $scores = [];
    $changed = [];
    $ok_clear = 0;
    $ok_set = 0;
    $error_set = 0;
    $error_clear = 0;

    foreach ($post['scoreId'] as $key => $value) {
        $scores[$key]['gameid'] = $value;
    }
    foreach ($post['homescore'] as $key => $value) {
        $scores[$key]['home'] = $value;
    }
    foreach ($post['visitorscore'] as $key => $value) {
        $scores[$key]['visitor'] = $value;
    }
    foreach ($scores as $score) {
        $gameId = $score['gameid'];
        $game = GameInfo($gameId);
        if ($game['homescore'] !== $score['home'] || $game['visitorscore'] !== $score['visitor']) {
            if ($score['home'] === "" && $score['visitor'] === "" && (!is_null($game['homescore']) || !is_null($game['visitorscore']))) {
                $ok = GameClearResult($gameId, false);
                if ($ok) {
                    $ok_clear++;
                    $changed[GamePool($gameId)] = 1;
                } else {
                    $error_clear++;
                }
                // echo "clear $gameId";
            } elseif ($score['home'] !== "" && $score['visitor'] !== "") {
                $ok = GameSetResult($gameId, $score['home'], $score['visitor'], false);
                if ($ok) {
                    $ok_set++;
                    $changed[GamePool($gameId)] = 1;
                } else {
                    $error_set++;
                }
            }
        }
    }

    if ($ok_clear > 0) {
        $html .= "<p>" . sprintf(_("Results cleared: %s."), $ok_clear) . "</p>";
    }
    if ($ok_set > 0) {
        $html .= "<p>" . sprintf(_("Results changed: %s."), $ok_set) . "</p>";
    }
    if ($error_clear + $error_set > 0) {
        $html .= "<p>" . sprintf(_("Errors: %s."), ($error_clear + $error_set)) . "</p>";
    }

    foreach ($changed as $poolId => $_) {
        ResolvePoolStandings($poolId);
        PoolResolvePlayed($poolId);
    }

    return $html;
}

function DeleteGame($gameId)
{
    $gameId = (int) $gameId;
    if (!hasEditGamesRight(GameSeries($gameId))) {
        die('Insufficient rights to delete game');
    }

    return DBRunTransaction(function () use ($gameId) {
        if (!DBQueryToValueUncached("SELECT game_id FROM uo_game WHERE game_id=$gameId FOR UPDATE") || !CanDeleteGame($gameId)) {
            return false;
        }
        Log2("game", "delete", GameNameFromId($gameId));
        DeleteGameRows([$gameId]);
        return true;
    });
}

/** Delete games locked and authorized by the caller, including non-FK references. */
function DeleteGameRows(array $gameIds)
{
    if ($gameIds === []) {
        return;
    }
    $gameIds = array_map('intval', $gameIds);
    $ids = implode(',', $gameIds);
    $idStrings = "'" . implode("','", $gameIds) . "'";
    $names = DBQueryToArrayUncached("SELECT name, scheduling_name_home, scheduling_name_visitor,
        IF(hometeam IS NULL, respteam, NULL) AS responsible FROM uo_game WHERE game_id IN ($ids)");
    DBExecute("DELETE FROM uo_comment WHERE type IN (4,5,6) AND id IN ($idStrings)");
    DeleteOwnedUrls('game', $gameIds);
    DeleteTargetUserProperties('game', $gameIds);
    DBExecute("DELETE FROM uo_accreditationlog WHERE game IN ($ids)");
    DBExecute("DELETE FROM uo_game WHERE game_id IN ($ids)");
    DeleteUnusedSchedulingNames(array_merge(...array_map('array_values', $names)));
}

function DeleteMovedGame($gameId, $poolId)
{
    $series = GameSeries($gameId);
    if (hasEditGamesRight($series)) {
        Log1("game", "delete", $gameId, $poolId, "Delete moved game");
        $query = sprintf(
            "DELETE FROM uo_game_pool 
		WHERE (game='%d' AND pool='%d' AND timetable='0')",
            (int) $gameId,
            (int) $poolId,
        );

        $result = DBQuery($query);

        return $result;
    } else {
        die('Insufficient rights to delete game');
    }
}

function PoolDeleteAllGames($poolId)
{
    $poolId = (int) $poolId;
    if (!hasEditGamesRight(PoolSeries($poolId))) {
        die('Insufficient rights to delete game');
    }

    return DBRunTransaction(function () use ($poolId) {
        $games = DBQueryToArrayUncached("SELECT g.game_id FROM uo_game g
            JOIN uo_game_pool gp ON gp.game=g.game_id WHERE gp.pool=$poolId AND gp.timetable=1
            ORDER BY g.game_id FOR UPDATE");
        $gameIds = array_column($games, 'game_id');
        foreach ($gameIds as $gameId) {
            if (!CanDeleteGame($gameId)) {
                return false;
            }
        }
        DeleteGameRows($gameIds);
        DBExecute("DELETE FROM uo_game_pool WHERE pool=$poolId AND timetable=0");
        ResolvePoolStandings($poolId);
        PoolResolvePlayed($poolId);
        return true;
    });
}

function PoolSeries($poolId)
{
    $query = sprintf(
        "SELECT series
		FROM uo_pool
		WHERE pool_id='%d'",
        (int) $poolId,
    );
    return DBQueryToValue($query);
}

function UnscheduledGameInfo($teams = [])
{
    if (count($teams) == 0) {
        $query = "SELECT game_id FROM uo_game WHERE reservation IS NULL AND time IS NULL";
    } else {
        $fetch = [];
        foreach ($teams as $teamid) {
            $fetch[] = (int) $teamid;
        }
        $query = "SELECT game_id FROM uo_game WHERE reservation IS NULL AND time IS NULL AND
			hometeam IN (" . implode(",", $fetch) . ") AND visitorteam IN (" . implode(",", $fetch) . ")";
    }
    $result = DBQuery($query);

    $ret = [];
    while ($row = mysqli_fetch_row($result)) {
        $ret[$row[0]] = GameInfo($row[0]);
    }
    return $ret;
}

function UnscheduledPoolGameInfo($poolId)
{

    $query = sprintf(
        "SELECT g.game_id FROM uo_game g
		INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
		WHERE g.reservation IS NULL AND g.time IS NULL AND gp.pool=%d
		ORDER BY g.game_id",
        (int) $poolId,
    );

    $result = DBQuery($query);

    $ret = [];
    while ($row = mysqli_fetch_row($result)) {
        $ret[$row[0]] = GameInfo($row[0]);
    }
    return $ret;
}

function UnscheduledSeriesGameInfo($seriesId)
{

    $query = sprintf(
        "SELECT g.game_id FROM uo_game g
		INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
		LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
		WHERE g.reservation IS NULL AND g.time IS NULL AND pool.series=%d
		ORDER BY pool.ordering, g.game_id",
        (int) $seriesId,
    );

    $result = DBQuery($query);

    $ret = [];
    while ($row = mysqli_fetch_row($result)) {
        $ret[$row[0]] = GameInfo($row[0]);
    }
    return $ret;
}

function UnscheduledSeasonGameInfo($seasonId)
{

    $query = sprintf(
        "SELECT g.game_id FROM uo_game g
		INNER JOIN uo_game_pool gp ON (gp.game=g.game_id AND gp.timetable=1)
		LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
		LEFT JOIN uo_series ser ON (ser.series_id=pool.series)
		WHERE g.reservation IS NULL AND g.time IS NULL AND ser.season='%s'
		ORDER BY ser.ordering, pool.ordering, g.game_id",
        DBEscapeString($seasonId),
    );

    $result = DBQuery($query);
    $ret = [];
    while ($row = mysqli_fetch_row($result)) {
        $ret[$row[0]] = GameInfo($row[0]);
    }
    return $ret;
}

/**
 * True if the game may be scheduled into the reservation: the reservation
 * must belong to the game's event, and one with no event is superadmin-only.
 */
function CanScheduleGameInReservation($gameId, $reservation)
{
    $reservationSeason = ReservationSeason($reservation);
    return $reservationSeason === null ? isSuperAdmin() : $reservationSeason === GameSeason($gameId);
}

function ScheduleGame($gameId, $epoc, $reservation)
{
    if (hasEditGamesRight(GameSeries($gameId)) && CanScheduleGameInReservation($gameId, $reservation)) {
        $query = sprintf(
            "UPDATE uo_game SET time='%s', reservation=%d WHERE game_id=%d",
            EpocToMysql($epoc),
            (int) $reservation,
            (int) $gameId,
        );
        DBQuery($query);
    } else {
        die('Insufficient rights to schedule game');
    }
}

function UnScheduleGame($gameId)
{
    if (hasEditGamesRight(GameSeries($gameId))) {
        $query = sprintf(
            "UPDATE uo_game SET time=NULL, reservation=NULL WHERE game_id=%d",
            (int) $gameId,
        );
        DBQuery($query);
    } else {
        die('Insufficient rights to schedule game');
    }
}

function ClearReservation($reservationId)
{
    foreach (ReservationGames($reservationId) as $row) {
        if (hasEditGamesRight(GameSeries($row['game_id'])) && CanScheduleGameInReservation($row['game_id'], $reservationId)) {
            UnScheduleGame($row['game_id']);
        } // else ignore games not managed by user or scheduled here from another event
    }
}

function CanDeleteGame($gameId)
{
    $gameId = (int) $gameId;
    return (bool) DBQueryToValueUncached("SELECT 1 FROM uo_game g WHERE g.game_id=$gameId
        AND COALESCE(g.homescore,0)=0 AND COALESCE(g.visitorscore,0)=0
        AND COALESCE(g.hasstarted,0)=0 AND COALESCE(g.isongoing,0)=0 AND g.forfeit=0
        AND NOT EXISTS (SELECT 1 FROM uo_goal a WHERE a.game=g.game_id)
        AND NOT EXISTS (SELECT 1 FROM uo_played a WHERE a.game=g.game_id)
        AND NOT EXISTS (SELECT 1 FROM uo_gameevent a WHERE a.game=g.game_id)
        AND NOT EXISTS (SELECT 1 FROM uo_defense a WHERE a.game=g.game_id)
        AND NOT EXISTS (SELECT 1 FROM uo_timeout a WHERE a.game=g.game_id)
        AND NOT EXISTS (SELECT 1 FROM uo_spirit_timeout a WHERE a.game=g.game_id)
        AND NOT EXISTS (SELECT 1 FROM uo_spirit_score a WHERE a.game_id=g.game_id)");
}

function ResultsToCsv($season, $separator)
{

    $query = sprintf(
        "SELECT kj.name as Home, vj.name as Away,
			homescore AS HomeScores, visitorscore AS AwayScores, ser.name AS Division, pool.name AS Pool
		FROM uo_game pp
			INNER JOIN uo_game_pool gp ON (gp.game=pp.game_id AND gp.timetable=1)
			left join uo_reservation res on (pp.reservation=res.id)
			left join uo_pool pool on (pool.pool_id=gp.pool)
			left join uo_series ser on (ser.series_id=pool.series)
			left join uo_team kj on (pp.hometeam=kj.team_id)
			left join uo_team vj on (pp.visitorteam=vj.team_id)
			LEFT JOIN uo_scheduling_name AS phome ON (pp.scheduling_name_home=phome.scheduling_id)
			LEFT JOIN uo_scheduling_name AS pvisitor ON (pp.scheduling_name_visitor=pvisitor.scheduling_id)
		WHERE ser.season='%s' AND (pp.hasstarted>0)
		ORDER BY ser.ordering, pool.ordering, pp.time ASC, pp.game_id ASC",
        DBEscapeString($season),
    );

    $result = DBQuery($query);
    return ResultsetToCsv($result, $separator);
}

function SpiritTable($gameinfo, $points, $categories, $home, $wide = true)
{
    $home = $home ? "home" : "vis";
    $html = "<table class='spirit-table'>\n";
    $html .= "<tr>";
    if ($wide) {
        $html .= "<th style='width:70%;text-align: right;'></th>";
    }
    $vmin = 99999;
    $vmax = -99999;
    foreach ($categories as $cat) {
        if ($vmin > $cat['min']) {
            $vmin = $cat['min'];
        }
        if ($vmax < $cat['max']) {
            $vmax = $cat['max'];
        }
    }

    if ($vmax - $vmin < 12) {
        $colspan = ($wide ? 3 : 2);
        $html .= "<th></th></tr>\n";

        foreach ($categories as $cat) {
            if ($cat['index'] == 0) {
                continue;
            }
            $id = $cat['category_id'];
            $html .= "<tr>";
            if ($wide) {
                $html .= "<td style='width:70%'>";
            } else {
                $html .= "<td colspan='$colspan'>";
            }
            $html .= _($cat['text']);
            $html .= "<input type='hidden' id='" . $home . "valueId$id' name='" . $home . "valueId[]' value='$id'/>";
            if ($wide) {
                $html .= "</td>";
            } else {
                $html .= "</td></tr>\n<tr>";
            }

            $cellColspan = $wide ? "" : " colspan='$colspan'";
            $html .= "<td class='spirit-control-cell'$cellColspan><fieldset class='spirit-controlgroup' id='" . $home . "cat'" . $id . "_0' data-role='controlgroup' data-type='horizontal' >";
            for ($i = $vmin; $i <= $vmax; ++$i) {
                if ($i < $cat['min']) {
                    // $html .= "<td></td>";
                } else {
                    $id = $cat['category_id'];
                    $checked = (isset($points[$id]) && !is_null($points[$id]) && $points[$id] == $i) ? "checked='checked'" : "";
                    $html .= "<span class='spirit-choice'>";
                    $html .= "<label for='" . $home . "cat" . $id . "_" . $i . "'>$i</label>";
                    $html .= "<input type='radio' id='" . $home . "cat" . $id . "_" . $i . "' name='" . $home . "cat" . $id . "' value='$i' $checked/>";
                    $html .= "</span>";

                    // $html .= "<td class='center'>
                    // <input type='radio' id='".$home."cat".$id."_".$i."' name='".$home."cat". $id . "' value='$i'  $checked/></td>";
                }
            }
            $html .= "</fieldset></td>";
            $html .= "</tr>\n";
        }
    } else {
        $colspan = 2;
        $html .= "<th colspan='2'></th></tr>\n";

        foreach ($categories as $cat) {
            if ($cat['index'] == 0) {
                continue;
            }
            $id = $cat['category_id'];
            $html .= "<tr>";
            $html .= "<td style='width:70%'>" . _($cat['text']);
            $html .= "<input type='hidden' id='" . $home . "valueId$id' name='" . $home . "valueId[]' value='$id'/></td>";
            $value = isset($points[$id]) ? $points[$id] : '';
            $html .= "<td class='center'>
      <input type='text' inputmode='numeric' pattern='[0-9]*' id='" . $home . "cat" . $id . "_0' name='" . $home . "cat$id' value='" . $value . "'/></td>";
            $html .= "</tr>\n";
        }
    }


    $html .= "<tr>";
    $html .= "<td class='highlight' colspan='$colspan'>" . _("Total points");
    $total = SpiritTotal($points, $categories);
    if (!isset($total)) {
        $total = ": -";
    } else {
        $html .= ": $total";
    }
    $html .= "</tr>";

    $html .= "</table>\n";

    return $html;
}

function isGameLive($gameId)
{

    $query = sprintf("SELECT islive FROM uo_game WHERE game_id=%d LIMIT 1", (int) $gameId);

    return (int) DBQueryToValue($query);
}

function GameLiveURL($gameId)
{

    $query = sprintf("SELECT liveurl FROM uo_game WHERE game_id=%d LIMIT 1", (int) $gameId);

    $result = DBQueryToValue($query);

    if ($result) {
        return filter_var($result, FILTER_VALIDATE_URL);
    } else {
        return false;
    }
}

function UpdateGameLiveURL($gameId, $url)
{
    $gameId = (int) $gameId;
    if (!hasEditGamesRight(GameSeries($gameId))) {
        die('Insufficient rights to edit game');
    }

    $query = sprintf("UPDATE uo_game SET liveurl = '%s' WHERE game_id = %d", DBEscapeString($url), $gameId);

    return DBQuery($query);
}

function isGameOngoing($gameId)
{

    $query = sprintf("SELECT isongoing FROM uo_game WHERE game_id=%d LIMIT 1", (int) $gameId);

    return (int) DBQueryToValue($query);
}

function isGamePaused($gameId)
{

    $query = sprintf("SELECT (isongoing=1 AND timer_pause_start IS NOT NULL) AS ispaused FROM uo_game WHERE game_id=%d LIMIT 1", (int) $gameId);

    return (int) DBQueryToValue($query);
}

// The five GameTime*() mutators below record a "timer" history row but take
// no snapshot: restore is whole-sheet, so undoing a mistaken clock edit that
// way would also roll back goals, roster and result. The timer columns are
// still captured by every other mutator's snapshot, just not independently
// restorable; the remedy for a clock mistake is GameTimeSetElapsed().
function GameTimeReset($gameId)
{
    $gameId = (int) $gameId;
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game events');
    }

    $query = sprintf(
        "UPDATE uo_game SET timer_start=NULL, timer_pause_start=NULL, timer_paused_duration=0, isongoing=0, hasstarted=0
		WHERE game_id=%d AND (hasstarted=0 OR isongoing=1) AND COALESCE(homescore,0)=0 AND COALESCE(visitorscore,0)=0",
        $gameId,
    );

    $result = DBQuery($query);
    // Unlike the rest of the clock, this writes isongoing and hasstarted,
    // which the desktop editor rewrites: without the bump a sheet opened
    // before the reset could restart the game from its stale checkbox. Gated
    // on the write having changed something, because resetting an already
    // reset clock is a replay away and must not cost an open sheet its save.
    if (DBAffectedRows() > 0) {
        ScoresheetHistoryRecord($gameId, "timer", "reset");
    }
    return $result;
}

function GameTimeStart($gameId)
{
    $gameId = (int) $gameId;
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game events');
    }

    $query = sprintf(
        "UPDATE uo_game SET %s, hasstarted = 1, isongoing = 1, timer_start = %d, timer_pause_start = NULL, timer_paused_duration = 0
		WHERE game_id = %d AND (hasstarted = 0 OR isongoing = 1)",
        GameMixedRatioStartSql(),
        time(),
        $gameId,
    );

    $result = DBQuery($query);
    // Writes isongoing and hasstarted, for the reason GameTimeReset() gives,
    // and gated the same way: timer_start carries the current epoch, so a
    // double submit inside the same second changes nothing.
    if (DBAffectedRows() > 0) {
        ScoresheetHistoryRecord($gameId, "timer", "start");
    }
    return $result;
}

function GameTimePause($gameId)
{
    $gameId = (int) $gameId;
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game events');
    }

    // The WHERE clause is the whole test -- a game that is not running, an
    // already paused clock and a second request that lost the race all fail
    // it, and only the winner records.
    $query = sprintf("UPDATE uo_game SET timer_pause_start = %d
    WHERE game_id = %d AND isongoing = 1 AND timer_pause_start IS NULL", time(), $gameId);

    $result = DBQuery($query);
    if (DBAffectedRows() < 1) {
        return false;
    }
    ScoresheetHistoryRecord($gameId, "timer", "pause");
    return $result;
}

function GameTimeResume($gameId)
{
    $gameId = (int) $gameId;
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game events');
    }

    // The elapsed pause is added from the row's own timer_pause_start rather
    // than from a value read first: a read-then-write pair has no guard value
    // that cannot repeat, since time() has one-second resolution and a pause
    // in the same second as the previous one reuses the timestamp. The clock
    // source stays PHP's, so a separate database host's clock cannot skew the
    // duration.
    $updateQuery = sprintf(
        "UPDATE uo_game
      SET timer_paused_duration = timer_paused_duration + GREATEST(0, %d - timer_pause_start),
          timer_pause_start = NULL
      WHERE game_id = %d AND timer_pause_start IS NOT NULL",
        time(),
        $gameId,
    );

    $result = DBQuery($updateQuery);
    if (DBAffectedRows() < 1) {
        return false; // Not paused, or another request resumed first
    }
    ScoresheetHistoryRecord($gameId, "timer", "resume");
    return $result;
}

function GameTimeSetElapsed($gameId, $elapsedSeconds)
{
    $gameId = (int) $gameId;
    $elapsedSeconds = max(0, (int) $elapsedSeconds);
    if (!hasEditGameEventsRight($gameId)) {
        die('Insufficient rights to edit game events');
    }

    $query = sprintf(
        "SELECT timer_pause_start, timer_paused_duration FROM uo_game WHERE game_id = %d AND isongoing = 1 AND timer_pause_start IS NOT NULL LIMIT 1",
        $gameId,
    );
    $row = DBQueryToRow($query);

    if (!$row || empty($row['timer_pause_start'])) {
        return false;
    }

    $timerStart = (int) $row['timer_pause_start'] - (int) $row['timer_paused_duration'] - $elapsedSeconds;
    $updateQuery = sprintf(
        "UPDATE uo_game SET timer_start = %d WHERE game_id = %d AND isongoing = 1 AND timer_pause_start = %d",
        $timerStart,
        $gameId,
        (int) $row['timer_pause_start'],
    );

    $result = DBQuery($updateQuery);
    // Gated like the other clock actions: the Scorekeeper form pre-populates
    // the adjustment with the current elapsed time, so submitting it unchanged
    // derives the same timer_start and must not leave an audit row.
    if (DBAffectedRows() > 0) {
        ScoresheetHistoryRecord($gameId, "timer", "update", ['elapsed' => $elapsedSeconds]);
    }
    return $result;
}

function GameElapsedTime($gameId)
{
    $state = GameTimerState($gameId);

    return ["mm" => $state['mm'], "ss" => $state['ss'], "rss" => $state['rss']];
}
