<?php

require_once __DIR__ . '/include_only.guard.php';
denyDirectLibAccess(__FILE__);

require_once __DIR__ . '/common.functions.php';
require_once __DIR__ . '/user.functions.php';

function ReservationLocationValid($locationId)
{
    $locationId = (int) $locationId;
    if ($locationId <= 0) {
        return true;
    }

    $query = sprintf(
        "SELECT COUNT(*) FROM uo_location WHERE id=%d",
        $locationId,
    );

    return DBQueryToValue($query) > 0;
}

function ReservationPlaceText($locationName, $fieldName)
{
    $locationName = trim((string) $locationName);
    $fieldName = trim((string) $fieldName);

    if ($locationName !== '' && $fieldName !== '') {
        return $locationName . " " . _("Field") . " " . $fieldName;
    }
    if ($locationName !== '') {
        return $locationName;
    }
    if ($fieldName !== '') {
        return _("Field") . " " . $fieldName;
    }
    return '';
}

/**
 * Returns reservation info for given reservation.
 *
 * @param int $id uo_reservation.id
 */
function ReservationInfo($id)
{
    $locale = str_replace(".", "_", getSessionLocale());
    $query = sprintf("SELECT res.id, res.location, res.fieldname, res.reservationgroup,
		res.date, res.starttime, res.endtime, loc.name, loc.lat, loc.lng,
		inf.info as info, loc.address, res.season,
		(SELECT count(*) FROM uo_game as game WHERE game.reservation = res.id) as games
		FROM uo_reservation as res
	    left join uo_location as loc on (res.location=loc.id)
	    LEFT JOIN uo_location_info inf on (loc.id = inf.location_id AND inf.locale='%s' )
		WHERE res.id=%d", DBEscapeString($locale), (int) $id);
    return DBQueryToRow($query);
}

function ReservationName($reservationInfo)
{
    return utf8entities(ReservationPlaceText($reservationInfo['name'], $reservationInfo['fieldname'])) . " " . ShortDate($reservationInfo['starttime']) . " " . DefHourFormat($reservationInfo['starttime']);
}

function ReservationGames($placeId, $seasonId = "")
{
    $query = sprintf("
		SELECT pp.game_id, hometeam, kj.name as hometeamname, visitorteam, vj.name as visitorteamname, gp.pool as pool,
			time, homescore, visitorscore, pool.timecap, pool.timeslot, pp.timeslot as gametimeslot, pool.series, pool.color,
			CONCAT(ser.name, ', ', pool.name) as seriespoolname, ser.name AS seriesname, pool.name AS poolname,
			loc.name AS locationname, res.fieldname,
			phome.name AS phometeamname, pvisitor.name AS pvisitorteamname
		FROM uo_game pp
			INNER JOIN uo_game_pool gp ON (gp.game=pp.game_id AND gp.timetable=1)
			left join uo_reservation res on (pp.reservation=res.id)
			left join uo_pool pool on (pool.pool_id=gp.pool)
			left join uo_series ser on (pool.series=ser.series_id)
			left join uo_location loc on (res.location=loc.id)
			left join uo_team kj on (pp.hometeam=kj.team_id)
			left join uo_team vj on (pp.visitorteam=vj.team_id)
			LEFT JOIN uo_scheduling_name AS phome ON (pp.scheduling_name_home=phome.scheduling_id)
			LEFT JOIN uo_scheduling_name AS pvisitor ON (pp.scheduling_name_visitor=pvisitor.scheduling_id)
		WHERE res.id=%d", (int) $placeId);

    if (!empty($seasonId)) {
        $query .= sprintf("	AND ser.season='%s'", DBEscapeString($seasonId));
    }

    $query .= " ORDER BY pp.time ASC";

    return DBQueryToArray($query);
}


function ReservationGetGame($reservationId, $time = "")
{
    $query = sprintf(
        "SELECT g.game_id FROM uo_game g 
			LEFT JOIN uo_reservation r on (g.reservation=r.id) 
			WHERE r.id=%d",
        (int) $reservationId,
    );

    if (!empty($time)) {
        $query .= sprintf("	AND g.time='%s'", DBEscapeString($time));
    }

    $query .= " ORDER BY g.game_id ASC";

    return  DBQueryToArray($query);
}

function ReservationGamesByField($fieldname, $seasonId = "")
{
    $query = sprintf("
		SELECT pp.game_id, hometeam, kj.name as hometeamname, visitorteam, vj.name as visitorteamname, gp.pool as pool,
			time, homescore, visitorscore, pool.timecap, pool.timeslot, pool.series, pool.color,
			CONCAT(ser.name, ', ', pool.name) as seriespoolname, ser.name AS seriesname, pool.name AS poolname,
			loc.name AS locationname, res.fieldname,
			phome.name AS phometeamname, pvisitor.name AS pvisitorteamname
		FROM uo_game pp
			INNER JOIN uo_game_pool gp ON (gp.game=pp.game_id AND gp.timetable=1)
			left join uo_reservation res on (pp.reservation=res.id)
			left join uo_pool pool on (pool.pool_id=gp.pool)
			left join uo_series ser on (pool.series=ser.series_id)
			left join uo_location loc on (res.location=loc.id)
			left join uo_team kj on (pp.hometeam=kj.team_id)
			left join uo_team vj on (pp.visitorteam=vj.team_id)
			LEFT JOIN uo_scheduling_name AS phome ON (pp.scheduling_name_home=phome.scheduling_id)
			LEFT JOIN uo_scheduling_name AS pvisitor ON (pp.scheduling_name_visitor=pvisitor.scheduling_id)
		WHERE res.fieldname='%s'", DBEscapeString($fieldname));

    if (!empty($seasonId)) {
        $query .= sprintf("	AND ser.season='%s'", DBEscapeString($seasonId));
    }

    $query .= " ORDER BY pp.time ASC";

    $result = DBQuery($query);

    return  $result;
}

function ReservationFields($seasonId)
{
    $query = sprintf(
        "
		SELECT loc.name, res.fieldname
			FROM uo_game pp
			INNER JOIN uo_game_pool gp ON (gp.game=pp.game_id AND gp.timetable=1)
			left join uo_reservation res on (pp.reservation=res.id)
			left join uo_pool pool on (pool.pool_id=gp.pool)
			left join uo_series ser on (pool.series=ser.series_id)
			left join uo_location loc on (res.location=loc.id)
			left join uo_team kj on (pp.hometeam=kj.team_id)
			left join uo_team vj on (pp.visitorteam=vj.team_id)
			LEFT JOIN uo_scheduling_name AS phome ON (pp.scheduling_name_home=phome.scheduling_id)
			LEFT JOIN uo_scheduling_name AS pvisitor ON (pp.scheduling_name_visitor=pvisitor.scheduling_id)
		WHERE ser.season='%s'
		GROUP BY res.fieldname",
        DBEscapeString($seasonId),
    );

    $result = DBQuery($query);

    return  $result;
}

function ResponsibleReservationGames($placeId, $gameResponsibilities)
{
    $responsibilityIds = [];
    foreach ($gameResponsibilities as $gameId) {
        $gameId = (int) $gameId;
        if ($gameId > 0) {
            $responsibilityIds[$gameId] = $gameId;
        }
    }
    if (empty($responsibilityIds)) {
        return [];
    }

    $query = "SELECT pp.game_id, hometeam, kj.name as hometeamname, visitorteam,
				vj.name as visitorteamname, gp.pool as pool, time, homescore, visitorscore,
				pool.timecap, pool.timeslot, pool.series,
			ser.name as seriesname, pool.name as poolname,
			loc.name as placename, res.fieldname,
			phome.name AS phometeamname, pvisitor.name AS pvisitorteamname, pool.color, pgame.name AS gamename
		FROM uo_game pp
			INNER JOIN uo_game_pool gp ON (gp.game=pp.game_id AND gp.timetable=1)
			left join uo_reservation res on (pp.reservation=res.id)
			left join uo_pool pool on (pool.pool_id=gp.pool)
			left join uo_series ser on (pool.series=ser.series_id)
			left join uo_location loc on (res.location=loc.id)
			left join uo_team kj on (pp.hometeam=kj.team_id)
			left join uo_team vj on (pp.visitorteam=vj.team_id)
			LEFT JOIN uo_scheduling_name AS pgame ON (pp.name=pgame.scheduling_id)
			LEFT JOIN uo_scheduling_name AS phome ON (pp.scheduling_name_home=phome.scheduling_id)
			LEFT JOIN uo_scheduling_name AS pvisitor ON (pp.scheduling_name_visitor=pvisitor.scheduling_id)";
    if ($placeId) {
        $query .= sprintf("WHERE res.id=%d", (int) $placeId);
    } else {
        $query .= "WHERE res.id IS NULL";
    }
    $query .= " AND pp.game_id IN (" . implode(",", $responsibilityIds) . ")
			ORDER BY pp.time ASC";

    return DBQueryToArray($query);
}

function ReservationSeasons($reservationId)
{
    $query = sprintf("SELECT DISTINCT ser.season FROM uo_game p
		INNER JOIN uo_game_pool gp ON (gp.game=p.game_id AND gp.timetable=1)
		LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
		LEFT JOIN uo_series ser ON (pool.series=ser.series_id)
		WHERE p.reservation=%d", (int) $reservationId);
    $rows = DBQueryToArray($query);
    $seasons = [];

    foreach ($rows as $row) {
        if (isset($row['season'])) {
            $seasons[] = $row['season'];
        }
    }

    return $seasons;
}

/**
 * Season (event) a reservation is declared in.
 *
 * Unlike ReservationSeasons(), which derives seasons from the reservation's
 * scheduled timetable games, this returns the reservation's own season column,
 * so it resolves even when the reservation has no games yet.
 *
 * @param int $reservationId uo_reservation.id
 * @return string|null uo_reservation.season, or null when the reservation is missing
 */
function ReservationSeason($reservationId)
{
    return DBQueryToValue(sprintf(
        "SELECT season FROM uo_reservation WHERE id=%d",
        (int) $reservationId,
    ));
}

/**
 * Set reservation data.
 *
 * Access level: eventadmin
 *
 * @param int $reservationId Reservation id
 * @param array $data Field data for uo_reservation
 */
function SetReservation($reservationId, $data)
{
    $reservationSeason = ReservationSeason($reservationId);
    $canEditCurrent = $reservationSeason === null ? isSuperAdmin() : hasEditSeasonSeriesRight($reservationSeason);
    if ($canEditCurrent && hasEditSeasonSeriesRight($data['season'])) {
        if (!ReservationLocationValid($data['location'])) {
            die('Invalid reservation location');
        }
        $locationId = (int) $data['location'];
        $locationSql = $locationId > 0 ? (string) $locationId : "NULL";

        $query = sprintf(
            "UPDATE uo_reservation SET location=%s, fieldname='%s', reservationgroup='%s',
			date='%s', starttime='%s', endtime='%s', season='%s' WHERE id=%d",
            $locationSql,
            DBEscapeString($data['fieldname']),
            DBEscapeString($data['reservationgroup']),
            DBEscapeString($data['date']),
            DBEscapeString($data['starttime']),
            DBEscapeString($data['endtime']),
            DBEscapeString($data['season']),
            (int) $reservationId,
        );
        DBQuery($query);
    } else {
        die('Insufficient rights to change reservation');
    }
}

/**
 * Add a reservation.
 *
 * Access level: eventadmin
 *
 * @param array $data: Field data for uo_reservation
 */
function AddReservation($data)
{

    if (hasEditSeasonSeriesRight($data['season'])) {
        if (!ReservationLocationValid($data['location'])) {
            die('Invalid reservation location');
        }
        $locationId = (int) $data['location'];
        $locationSql = $locationId > 0 ? (string) $locationId : "NULL";

        $query = sprintf(
            "INSERT INTO uo_reservation (location, fieldname, reservationgroup, date, 
			starttime, endtime, season) VALUES (%s, '%s', '%s', '%s', '%s', '%s', '%s')",
            $locationSql,
            DBEscapeString($data['fieldname']),
            DBEscapeString($data['reservationgroup']),
            DBEscapeString($data['date']),
            DBEscapeString($data['starttime']),
            DBEscapeString($data['endtime']),
            DBEscapeString($data['season']),
        );
        return DBQueryInsert($query);
    } else {
        die('Insufficient rights to add reservation');
    }
}


function RemoveReservation($id, $season)
{
    $reservationSeason = ReservationSeason($id);
    if (isSuperAdmin() || (isSeasonAdmin($season) && $reservationSeason === $season)) {
        $id = (int) $id;
        return DBRunTransaction(function () use ($id) {
            if (!DBQueryToValueUncached("SELECT id FROM uo_reservation WHERE id=$id FOR UPDATE") || !CanDeleteReservation($id)) {
                return false;
            }
            DeleteTargetUserProperties('reservation', [$id]);
            return DBExecute("DELETE FROM uo_reservation WHERE id=$id");
        });
    } else {
        die('Insufficient rights to remove location');
    }
}

function ReservationInfoArray($reservations)
{
    $fetch = [];
    foreach ($reservations as $reservation) {
        $fetch[] = (int) $reservation;
    }
    if (empty($fetch)) {
        return [];
    }
    $fetchStr = implode(",", $fetch);
    $query = "SELECT DATE_FORMAT(starttime, '%Y%m%d') as gameday, id FROM uo_reservation WHERE id IN (" . $fetchStr . ") 
		ORDER BY starttime ASC, location, fieldname +0, id";
    $result = DBQuery($query);
    $ret = [];
    while ($row = mysqli_fetch_row($result)) {
        if (!isset($ret[$row[0]])) {
            $ret[$row[0]] = [];
        }
        $next = $ret[$row[0]];
        $nextInfo = ReservationInfo($row[1]);
        $nextGames = [];
        foreach (ReservationGames($row[1]) as $gameRow) {
            $nextGames["" . $gameRow['game_id']] = $gameRow;
        }
        $nextInfo['games'] = $nextGames;
        $next["" . $row[1]] = $nextInfo;
        $ret[$row[0]] = $next;
    }
    return $ret;
}

function ReservationGroupTimeoutStats()
{
    return DBQueryToArray(
        "SELECT
			r.reservationgroup,
			COUNT(DISTINCT g.game_id) AS games,
			COUNT(t.game) AS timeouts
		FROM uo_reservation r
		LEFT JOIN uo_game g ON g.reservation = r.id
		LEFT JOIN uo_timeout t ON t.game = g.game_id
		GROUP BY r.reservationgroup
		ORDER BY r.reservationgroup",
    );
}

function UnscheduledTeams()
{
    if (isSuperAdmin()) {
        $query = "SELECT team_id FROM uo_team WHERE team_id IN (SELECT hometeam FROM uo_game WHERE reservation IS NULL AND time IS NULL)
			OR team_id IN (SELECT visitorteam FROM uo_game WHERE reservation IS NULL AND time IS NULL)";
    } else {
        $query = "SELECT team_id FROM uo_team WHERE (team_id IN (SELECT hometeam FROM uo_game WHERE reservation IS NULL AND time IS NULL)
			OR team_id IN (SELECT visitorteam FROM uo_game WHERE reservation IS NULL AND time IS NULL)) AND (";
        $criteria = "";
        $first = true;
        if (isset($_SESSION['userproperties']['userrole']['seasonadmin'])) {
            foreach ($_SESSION['userproperties']['userrole']['seasonadmin'] as $season => $propId) {
                if ($first) {
                    $first = false;
                } else {
                    $criteria .= " OR ";
                }
                $criteria .= sprintf("series IN (SELECT series_id FROM uo_series WHERE season='%s')", DBEscapeString($season));
            }
        }
        if (isset($_SESSION['userproperties']['userrole']['seriesadmin'])) {
            $fetch = [];
            foreach ($_SESSION['userproperties']['userrole']['seriesadmin'] as $series => $propId) {
                $fetch[] = (int) $series;
            }
            if (!$first) {
                $criteria .= " OR ";
            }
            $criteria .= "series IN (" . implode(",", $fetch) . ")";
        }
        if (strlen($criteria) == 0) {
            return [];
        } else {
            $query .= $criteria . ")";
        }
    }
    echo "<!--" . $query . "-->\n";
    $result = DBQueryToArray($query);
    return  $result;
}

function CanDeleteReservation($reservationId)
{
    $query = sprintf(
        "SELECT count(*) FROM uo_game WHERE reservation=%d",
        (int) $reservationId,
    );
    $result = DBQueryToValueUncached($query);
    return $result == 0;
}
