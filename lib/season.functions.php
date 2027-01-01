<?php

require_once __DIR__ . '/include_only.guard.php';
denyDirectLibAccess(__FILE__);

require_once __DIR__ . '/cache.functions.php';

/**
 * @file
 * This file contains all event handling functions. For historical reasons event (tournament/season) is referred as a season.
 *
 */

/**
 * Returns all series (aka. division) played on given season.
 *
 * @param string $seasonId uo_season.season_id
 * @param boolean $onlyvalid true if only uo_series.valid=1 rows selected.
 * @return array of series
 */
function SeasonSeries($seasonId, $onlyvalid = false)
{
    $query = sprintf(
        "SELECT ser.* 
  	FROM uo_series ser
	WHERE ser.season = '%s'",
        DBEscapeString($seasonId),
    );

    if ($onlyvalid) {
        $query .= " AND ser.valid=1";
    }

    $query .= " ORDER BY ser.ordering ASC, ser.series_id ASC";
    return DBQueryToArray($query);
}

/**
 * Returns all pools with series (aka. division) played on given season.
 *
 * @param string $seasonId uo_season.season_id
 * @param boolean $onlyvisible true if only uo_pool.visible=1 rows selected.
 * @param boolean $onlyvalid true if only uo_series.valid=1 rows selected.
 * @return array of pools
 */
function SeasonPools($seasonId, $onlyvisible = false, $onlyvalid = true)
{

    $query = sprintf(
        "SELECT pool.pool_id, pool.name AS poolname, pool.continuingpool, ser.series_id, ser.name AS seriesname 
  	FROM uo_pool pool
	LEFT JOIN uo_series ser ON(ser.series_id=pool.series)
	WHERE ser.season = '%s'",
        DBEscapeString($seasonId),
    );

    if ($onlyvisible) {
        $query .= " AND pool.visible=1 AND NOT EXISTS (SELECT 1 FROM uo_pool p2 WHERE p2.follower = pool.pool_id)";
    }

    if ($onlyvalid) {
        $query .= " AND ser.valid=1";
    }

    $query .= " ORDER BY ser.ordering ASC, pool.ordering ASC, pool.pool_id ASC";
    return DBQueryToArray($query);
}

/**
 * Returns array of event types like indoor, outdoor, beach.
 *
 * @return array of Season types
 */
function SeasonTypes()
{
    return ["indoor", "outdoor", "beach"];
}

/**
 * Clear request-local season lookup caches after mutating season metadata.
 *
 * @return void
 */
function ClearSeasonRuntimeCache()
{
    CacheForgetNamespace('current_seasons');
    CacheForgetNamespace('season_info');
}

/**
 * Returns current season, which can be user selected if multiple seasons set as current (uo_season.iscurrent=1).
 * User selected season is stored into $_SESSION['userproperties']['selseason']
 * @return String uo_season.season_id
 */
function CurrentSeason()
{
    if (isset($_SESSION['userproperties']['selseason']) && CanAccessSeason($_SESSION['userproperties']['selseason'])) {
        return $_SESSION['userproperties']['selseason'];
    }

    $currentSeasons = CurrentSeasons();
    if (empty($currentSeasons)) {
        return "";
    }

    return $currentSeasons[0]['season_id'];
}

/**
 * Returns all current seasons (uo_season.iscurrent=1).
 *
 * @return array
 */
function CurrentSeasons()
{
    $seasons = CacheRemember('current_seasons', 'default', function () {
        $query = sprintf("SELECT season_id AS season_id, name FROM uo_season WHERE iscurrent=1 ORDER BY starttime DESC");
        return DBQueryToArray($query);
    });

    return FilterAccessibleSeasons($seasons);
}

/** uo_season.scorekeeping_app: who may use the scorekeeping app in an event. */
const SCOREKEEPING_APP_OFF = 0;
const SCOREKEEPING_APP_ADMINS = 1;
const SCOREKEEPING_APP_USERS = 2;

/**
 * Whether the scorekeeping app may keep score in an event. $userId is the
 * user an app token belongs to; null stands for a token an admin issued in
 * API Tokens, which the "event admins" mode allows. Reads roles from the
 * database, so it also works for the API actor's logged-out session.
 */
function ScorekeepingAppAllowed($season, ?string $userId): bool
{
    $mode = (int) DBQueryToValueUncached(sprintf(
        "SELECT scorekeeping_app FROM uo_season WHERE season_id='%s'",
        DBEscapeString((string) $season),
    ));
    if ($mode === SCOREKEEPING_APP_USERS) {
        return true;
    }
    if ($mode !== SCOREKEEPING_APP_ADMINS) {
        return false;
    }
    if ($userId === null) {
        return true;
    }
    return (int) DBQueryToValueUncached(sprintf(
        "SELECT COUNT(*) FROM uo_userproperties
			WHERE userid='%s' AND name='userrole' AND value IN ('superadmin', 'seasonadmin:%s')",
        DBEscapeString($userId),
        DBEscapeString((string) $season),
    )) > 0;
}

/**
 * Whether the logged-in user sees the Scorekeeping app page: a current event
 * lets all logged-in users use the app, or lets its admins and the user is one.
 */
function CanSetUpScorekeepingApp(): bool
{
    if (!isLoggedIn()) {
        return false;
    }
    $seasons = CacheRemember('current_seasons', 'scorekeeping_app', function () {
        return DBQueryToArray("SELECT season_id, scorekeeping_app FROM uo_season WHERE iscurrent=1 AND scorekeeping_app>0");
    });
    foreach ($seasons as $season) {
        if ((int) $season['scorekeeping_app'] === SCOREKEEPING_APP_USERS || isSeasonAdmin($season['season_id'])) {
            return true;
        }
    }
    return false;
}

/**
 * Returns current season name.
 * @see CurrentSeason()
 * @return String uo_season.name
 */
function CurrentSeasonName()
{
    return SeasonName(CurrentSeason());
}

/**
 * Returns name for given season.
 * @param string|null $seasonId uo_season.season_id
 * @return String uo_season.name
 */
function SeasonName($seasonId)
{
    $seasonInfo = SeasonInfo($seasonId);
    if (!is_array($seasonInfo) || !isset($seasonInfo['name'])) {
        return "";
    }

    return U_($seasonInfo['name']);
}

/**
 * Returns type for given season.
 * @param string|null $seasonId uo_season.season_id
 * @return String uo_season.type
 */
function Seasontype($seasonId)
{
    $seasonInfo = SeasonInfo($seasonId);
    if (!is_array($seasonInfo) || !isset($seasonInfo['type'])) {
        return "";
    }

    return $seasonInfo['type'];
}

/**
 * Returns information about season.
 * @param string $seasonId uo_season.season_id
 * @return array
 */
function SeasonInfo($seasonId)
{
    $seasonId = (string) $seasonId;
    return CacheRemember('season_info', $seasonId, function () use ($seasonId) {
        $query = sprintf(
            "SELECT * FROM uo_season WHERE season_id='%s'",
            DBEscapeString($seasonId),
        );
        $row = DBQueryToRow($query, true);
        if (is_array($row) && !array_key_exists('spiritpoints', $row)) {
            // Deprecated alias kept for live-skin backward compatibility; use spiritmode instead.
            $row['spiritpoints'] = (int) (($row['spiritmode'] ?? 0) > 0);
        }
        return $row;
    });
}

/**
 * Returns true when the event exists and is published for external outputs.
 *
 * @param string $seasonId uo_season.season_id
 * @return bool
 */
function IsSeasonPublicExternal($seasonId)
{
    if ($seasonId === null || $seasonId === '') {
        return false;
    }

    $seasonInfo = SeasonInfo($seasonId);
    return is_array($seasonInfo) && !empty($seasonInfo['public_event']) && !empty($seasonInfo['api_public']);
}

/**
 * Stops direct external requests for events that are not published externally.
 *
 * @param string $seasonId uo_season.season_id
 * @return void
 */
function RequireSeasonPublicExternal($seasonId)
{
    if (IsSeasonPublicExternal($seasonId)) {
        return;
    }

    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
    }
    echo "Event is not available for external access.";
    CloseConnection();
    exit();
}

/**
 * Returns true when the event exists and is published on normal public pages.
 *
 * @param string $seasonId uo_season.season_id
 * @return bool
 */
function IsSeasonPublicEvent($seasonId)
{
    if ($seasonId === null || $seasonId === '') {
        return false;
    }

    $seasonInfo = SeasonInfo($seasonId);
    return is_array($seasonInfo) && !empty($seasonInfo['public_event']);
}

/**
 * Returns true if the current user may access normal pages for an event.
 *
 * @param string $seasonId uo_season.season_id
 * @return bool
 */
function CanAccessSeason($seasonId)
{
    if (empty($seasonId)) {
        return true;
    }
    if (IsSeasonPublicEvent($seasonId)) {
        return true;
    }
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
        return true;
    }
    if (isset($_SESSION['uid']) && function_exists('UserHasSeasonScopedRole')) {
        return UserHasSeasonScopedRole($_SESSION['uid'], $seasonId);
    }
    return false;
}

/**
 * Returns the event-level home team assignment mode.
 *
 * @param string $seasonId uo_season.season_id
 * @return int
 */
function SeasonHomeTeamMode($seasonId)
{
    $seasonInfo = SeasonInfo($seasonId);
    if (!$seasonInfo || !isset($seasonInfo['hometeammode'])) {
        return 0;
    }

    return (int) $seasonInfo['hometeammode'];
}

/**
 * Returns true if event (season) is in read-only mode.
 *
 * @param string $seasonId uo_season.season_id
 * @return bool
 */
function isEventReadonly($seasonId)
{
    $seasonInfo = SeasonInfo($seasonId);
    return !empty($seasonInfo['event_readonly']);
}

function IsSeasonInMaintenance($seasonId)
{
    if (empty($seasonId)) {
        return false;
    }

    $seasonInfo = SeasonInfo($seasonId);
    return !empty($seasonInfo['maintenance_mode']);
}

function CanBypassEventMaintenance($seasonId)
{
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
        return true;
    }
    return !empty($seasonId) && function_exists('isSeasonAdmin') && isSeasonAdmin($seasonId);
}

/**
 * Every event a public request names through its id parameters, in the
 * order the parameters are checked. Pages read different parameters, so
 * access and maintenance gates must check all of them, not just one.
 *
 * @param string $rawView requested view
 * @return array<int, string> distinct event ids; the current event for the
 *   event-level views when no parameter names one
 */
function RequestSeasonsFromView($rawView)
{
    $view = preg_replace('/\.php$/i', '', (string) $rawView);

    // Resolved once per request: the access gate, the maintenance gate and
    // the event banner all ask for the same parameters.
    $params = ["season", "series", "pool", "pools", "game", "reservation", "team", "team1", "team2", "player", "profile"];
    $cacheKey = json_encode([array_map('iget', $params), function_exists('ReservationSeason')]);
    $seasons = CacheRemember('request_seasons', $cacheKey, function () {
        $seasons = [];

        if (iget("season")) {
            $seasons[] = iget("season");
        }
        if (iget("series")) {
            $seasons[] = DBQueryToValue(sprintf(
                "SELECT season FROM uo_series WHERE series_id=%d",
                (int) iget("series"),
            ));
        }
        $poolIds = [];
        if (iget("pool")) {
            $poolIds[] = (int) iget("pool");
        }
        if (iget("pools")) {
            $poolIds = array_merge($poolIds, array_map('intval', explode(",", iget("pools"))));
        }
        $poolIds = array_filter($poolIds);
        if (!empty($poolIds)) {
            $seasons = array_merge($seasons, array_column(DBQueryToArray(sprintf(
                "SELECT DISTINCT ser.season
           FROM uo_pool pool
           LEFT JOIN uo_series ser ON (ser.series_id=pool.series)
           WHERE pool.pool_id IN (%s)",
                implode(",", $poolIds),
            )), 'season'));
        }
        if (iget("game")) {
            $seasons[] = DBQueryToValue(sprintf(
                "SELECT ser.season
           FROM uo_game game
           INNER JOIN uo_game_pool gp ON (gp.game=game.game_id AND gp.timetable=1)
           LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
           LEFT JOIN uo_series ser ON (ser.series_id=pool.series)
           WHERE game.game_id=%d",
                (int) iget("game"),
            ));
        }
        if (iget("reservation") && function_exists('ReservationSeason')) {
            $seasons[] = ReservationSeason(iget("reservation"));
        }
        foreach (["team", "team1", "team2"] as $param) {
            if (iget($param)) {
                $seasons[] = MaintenanceSeasonFromTeam(iget($param));
            }
        }
        if (iget("player")) {
            $seasons[] = DBQueryToValue(sprintf(
                "SELECT ser.season
           FROM uo_player player
           LEFT JOIN uo_team team ON (team.team_id=player.team)
           LEFT JOIN uo_series ser ON (ser.series_id=team.series)
           WHERE player.player_id=%d",
                (int) iget("player"),
            ));
        }
        if (iget("profile")) {
            $seasons[] = DBQueryToValue(sprintf(
                "SELECT ser.season
           FROM uo_player player
           LEFT JOIN uo_team team ON (team.team_id=player.team)
           LEFT JOIN uo_series ser ON (ser.series_id=team.series)
           WHERE player.profile_id=%d
           ORDER BY player.player_id DESC
           LIMIT 1",
                (int) iget("profile"),
            ));
        }
        return $seasons;
    });

    $seasons = array_values(array_unique(array_filter(array_map('strval', $seasons), fn($season) => $season !== "")));
    if (empty($seasons)) {
        $currentSeasonViews = [
            "teams", "games", "timetables", "played", "scorestatus", "seriesstatus",
            "poolstatus", "spiritstatus", "gameplay",
        ];
        if (in_array($view, $currentSeasonViews, true)) {
            $current = (string) CurrentSeason();
            return $current === "" ? [] : [$current];
        }
    }
    return $seasons;
}

/**
 * The first event a request names, for pages that show one event banner.
 */
function MaintenanceSeasonFromView($rawView)
{
    $seasons = RequestSeasonsFromView($rawView);
    return $seasons[0] ?? "";
}

function MaintenanceSeasonFromTeam($teamId)
{
    if (empty($teamId)) {
        return "";
    }
    return DBQueryToValue(sprintf(
        "SELECT ser.season
     FROM uo_team team
     LEFT JOIN uo_series ser ON (ser.series_id=team.series)
     WHERE team.team_id=%d",
        (int) $teamId,
    ));
}

function EnforceSoftMaintenanceForView($rawView)
{
    $view = preg_replace('/\.php$/i', '', (string) $rawView);
    if ($view === "" || $view === "index" || strpos($view, "admin/") === 0 || strpos($view, "user/") === 0 || in_array($view, ["login", "logout"], true)) {
        return;
    }

    if (function_exists('SoftMaintenanceMode') && SoftMaintenanceMode() && !(function_exists('isSuperAdmin') && isSuperAdmin())) {
        RenderSoftMaintenanceResponse();
    }

    foreach (RequestSeasonsFromView($rawView) as $seasonId) {
        if (IsSeasonInMaintenance($seasonId) && !CanBypassEventMaintenance($seasonId)) {
            RenderSoftMaintenanceResponse($seasonId);
        }
    }
}

function EnforcePrivateEventAccessForView($rawView)
{
    $view = preg_replace('/\.php$/i', '', (string) $rawView);
    if ($view === "" || $view === "index" || $view === "frontpage" || strpos($view, "admin/") === 0 || in_array($view, ["login", "logout"], true)) {
        return;
    }

    foreach (RequestSeasonsFromView($rawView) as $seasonId) {
        if (!CanAccessSeason($seasonId)) {
            header("location:?view=frontpage");
            exit();
        }
    }
}

/**
 * Marks event (season) read-only.
 *
 * Access level: seasonadmin
 *
 * @param string $seasonId uo_season.season_id
 * @return boolean TRUE on success or FALSE on error.
 */
function SetEventReadonly($seasonId)
{
    if (isSeasonAdmin($seasonId)) {
        $query = sprintf(
            "UPDATE uo_season SET event_readonly=1 WHERE season_id='%s'",
            DBEscapeString($seasonId),
        );
        $result = DBExecute($query);
        if ($result) {
            ClearSeasonRuntimeCache();
        }
        return $result;
    } else {
        die('Insufficient rights to edit season');
    }
}

/**
 * Returns true if season exists.
 * @param string $seasonId uo_season.season_id
 * @return bool true if season with given id exists
 */
function SeasonExists($seasonId)
{
    $query = sprintf("SELECT season_id FROM uo_season WHERE season_id='%s'", DBEscapeString($seasonId));
    return DBQueryRowCount($query) > 0;
}

/**
 * Returns true if season exists.
 * @param string $seasonName uo_season.name
 * @return bool true if season with given name exists
 */
function SeasonNameExists($seasonName)
{
    $query = sprintf("SELECT season_id FROM uo_season WHERE name='%s'", DBEscapeString($seasonName));
    return DBQueryRowCount($query) > 0;
}



/**
 * Returns all seasons.
 *
 * @param array $filter sql conditions
 * @param array|null $ordering sql ordering
 * @return array
 */
function Seasons($filter = null, $ordering = null)
{
    if (!isset($ordering)) {
        $ordering = ["season.starttime" => "DESC"];
    }
    $orderby = CreateOrdering(["uo_season" => "season"], $ordering);
    $where = CreateFilter(["uo_season" => "season"], $filter);
    $query = sprintf("SELECT season_id, name FROM uo_season season $where $orderby");
    return DBQueryToArray(trim($query));
}

function FilterAccessibleSeasons($seasons)
{
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
        return array_values($seasons);
    }

    // Same rule as CanAccessSeason(), with the user's roles resolved once
    // rather than once per event.
    $scopedSeasons = null;
    return array_values(array_filter($seasons, function ($season) use (&$scopedSeasons) {
        $seasonId = $season['season_id'];
        if (empty($seasonId) || IsSeasonPublicEvent($seasonId)) {
            return true;
        }
        if (!isset($_SESSION['uid']) || !function_exists('UserScopedSeasonIds')) {
            return false;
        }
        $scopedSeasons ??= UserScopedSeasonIds($_SESSION['uid']);
        return in_array((string) $seasonId, $scopedSeasons, true);
    }));
}

/**
 * SQL list of the event ids the viewer can access, for an IN (...) clause
 * in cross-event queries. Never empty: no accessible event gives ''.
 *
 * @return string
 */
function AccessibleSeasonIdListSql()
{
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
        $seasonIds = array_column(Seasons(), 'season_id');
    } else {
        $seasonIds = array_column(DBQueryToArray("SELECT season_id FROM uo_season WHERE public_event=1"), 'season_id');
        if (isset($_SESSION['uid']) && function_exists('UserScopedSeasonIds')) {
            $seasonIds = array_merge($seasonIds, UserScopedSeasonIds($_SESSION['uid']));
        }
    }
    $ids = [];
    foreach (array_unique(array_map('strval', $seasonIds)) as $seasonId) {
        $ids[] = "'" . DBEscapeString($seasonId) . "'";
    }
    return empty($ids) ? "''" : implode(",", $ids);
}

/**
 * Returns seasons published for public external outputs.
 *
 * @param array|null $ordering sql ordering
 * @return array
 */
function PublicExternalSeasons($ordering = null)
{
    if (!isset($ordering)) {
        $ordering = ["season.starttime" => "DESC"];
    }
    $orderby = CreateOrdering(["uo_season" => "season"], $ordering);
    $query = sprintf("SELECT season_id, name FROM uo_season season WHERE season.public_event=1 AND season.api_public=1 $orderby");
    return DBQueryToArray(trim($query));
}

/**
 * Returns all seasons with core metadata for API usage.
 *
 * @return array of seasons.
 */
function SeasonsAllInfo()
{
    $query = "SELECT season_id, name, starttime, endtime, iscurrent, public_event, api_public, maintenance_mode, type, istournament, isinternational, isnationalteams
    FROM uo_season
    ORDER BY starttime DESC";
    return DBQueryToArray($query);
}

/**
 * Returns all seasons for given type.
 * @see SeasonTypes()
 *
 * @param string $seasontype uo_season.type
 * @return array array of seasons
 */
function SeasonsByType($seasontype)
{
    $query = sprintf("SELECT season_id AS season_id, name FROM uo_season WHERE type='%s'
		ORDER BY starttime DESC", DBEscapeString($seasontype));
    return FilterAccessibleSeasons(DBQueryToArray($query));
}

/**
 * Returns all seasons having enrollment open.
 *
 * @return Array with uo_season.season_id as key and name as value.
 */
function EnrollSeasons()
{
    $query = sprintf("SELECT season_id AS season_id, name FROM uo_season WHERE enrollopen=1 ORDER BY starttime DESC");
    $seasonRows = DBQueryToArray($query);
    $seasons = [];
    foreach ($seasonRows as $season) {
        if (!CanAccessSeason($season['season_id'])) {
            continue;
        }
        $seasons[$season['season_id']] = $season['name'];
    }

    return $seasons;
}

/**
 * Returns all players playing on given season.
 *
 * @param string $seasonId uo_season.season_id
 * @return array of players
 */
function SeasonAllPlayers($seasonId)
{
    $query = sprintf(
        "SELECT p.player_id FROM uo_player p
			LEFT JOIN uo_team t ON (p.team=t.team_id)
			LEFT JOIN uo_series ser ON (t.series=ser.series_id)
			WHERE ser.season='%s' ORDER BY ser.name, t.name,p.lastname, p.firstname",
        DBEscapeString($seasonId),
    );
    return DBQueryToArray($query);
}

/**
 * Returns number of players in season missing a profile_id.
 *
 * @param string $seasonId uo_season.season_id
 * @return int
 */
function SeasonMissingPlayerProfilesCount($seasonId)
{
    $query = sprintf(
        "SELECT COUNT(*) FROM uo_player p
			LEFT JOIN uo_team t ON (p.team=t.team_id)
			LEFT JOIN uo_series ser ON (t.series=ser.series_id)
			WHERE ser.season='%s' AND (p.profile_id IS NULL OR p.profile_id=0)",
        DBEscapeString($seasonId),
    );
    return DBQueryToValue($query);
}



/**
 * Returns all teams playing on given season.
 *
 * @param string $season uo_season.season_id
 * @param boolean $onlyvalid true if only uo_team.valid=1 rows selected.
 * @return array of teams
 */
function SeasonTeams($season, $onlyvalid = true)
{
    $query = sprintf(
        "SELECT team.*, ser.name AS seriesname
		FROM uo_team team
		LEFT JOIN uo_series ser ON(team.series=ser.series_id)
		WHERE ser.season='%s'",
        DBEscapeString($season),
    );

    if ($onlyvalid) {
        $query .= " AND team.valid>=0";
    }
    $query .= " ORDER BY ser.ordering, team.name";

    return DBQueryToArray($query);
}

/**
 * Returns all field reservations for given season.
 *
 * @param string $seasonId uo_season.season_id
 * @return Array array of reservations
 */
function SeasonReservations($seasonId, $group = "all")
{
    $query = sprintf(
        "SELECT  pr.*, pl.name FROM uo_reservation pr 
		LEFT JOIN uo_location pl ON (pr.location=pl.id)
		WHERE pr.season='%s'",
        DBEscapeString($seasonId),
    );

    if ($group != "all") {
        $query .= sprintf(" AND pr.reservationgroup = '%s'", DBEscapeString($group));
    }

    $query .= " ORDER BY pr.starttime, pr.reservationgroup ASC, pl.name, pr.fieldname+0";

    return DBQueryToArray($query);
}

/**
 * Returns all reservation groups for given season.
 *
 * @param string $seasonId uo_season.season_id
 * @return Array array of reservations
 */
function SeasonReservationgroups($seasonId)
{
    $query = sprintf(
        "
		SELECT pr.reservationgroup
		FROM uo_reservation pr
		WHERE pr.season='%s'
		GROUP BY pr.reservationgroup
		ORDER BY MIN(pr.starttime), pr.reservationgroup ASC",
        DBEscapeString($seasonId),
    );

    return DBQueryToArray($query);
}

/**
 * Returns all locations of reservations for given season.
 *
 * @param string $seasonId uo_season.season_id
 * @return Array array of reservations
 */
function SeasonReservationLocations($seasonId, $group = "all")
{
    $query = sprintf(
        "
		SELECT DISTINCT pr.location, pl.name, pr.fieldname
		FROM uo_reservation pr
        LEFT JOIN uo_location pl ON (pr.location=pl.id)
		WHERE pr.season='%s' AND pr.location IS NOT NULL",
        DBEscapeString($seasonId),
    );

    if ($group != "all") {
        $query .= sprintf(" AND pr.reservationgroup = '%s'", DBEscapeString($group));
    }
    $query .= " ORDER BY pr.location, pr.fieldname+0";

    return DBQueryToArray($query);
}

/**
 * Returns all games played on given season without scheduled starting time.
 *
 * @param string $seasonId uo_season.season_id
 * @return array array of games
 */
function SeasonGamesNotScheduled($seasonId)
{
    $query = sprintf(
        "
		SELECT p.hometeam, Kj.name AS hometeamname, p.visitorteam, Vj.name As visitorteamname, p.time, p.game_id, p.homescore, p.visitorscore, 
			p.game_id IN (SELECT DISTINCT game FROM uo_goal) As goals,
			Kj.team_id AS kId, Vj.team_id AS vId,phome.name AS phometeamname, pvisitor.name AS pvisitorteamname,
			ps.name AS poolname, ser.name AS seriesname
		FROM uo_game p
		INNER JOIN uo_game_pool pss ON (pss.game=p.game_id AND pss.timetable=1)
		LEFT JOIN uo_team AS Kj ON (p.hometeam=Kj.team_id)
		LEFT JOIN uo_team AS Vj ON (p.visitorteam=Vj.team_id)
		LEFT JOIN uo_pool ps ON (ps.pool_id=pss.pool)
		LEFT JOIN uo_series ser ON (ps.series=ser.series_id)
		LEFT JOIN uo_scheduling_name AS phome ON (p.scheduling_name_home=phome.scheduling_id)
		LEFT JOIN uo_scheduling_name AS pvisitor ON (p.scheduling_name_visitor=pvisitor.scheduling_id)
		WHERE ser.season='%s' AND (p.time IS NULL OR p.reservation IS NULL OR p.reservation='0')
		ORDER BY time ASC ",
        DBEscapeString($seasonId),
    );
    return DBQueryToArray($query);
}

/**
 * Returns all games played on given season.
 *
 * @param string $season uo_season.season_id
 * @return array array of games
 */
function SeasonAllGames($season)
{
    $query = sprintf(
        "
		SELECT game.*
		FROM uo_game game
		INNER JOIN uo_game_pool gp ON (gp.game=game.game_id AND gp.timetable=1)
		LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool)
		LEFT JOIN uo_series ser ON (ser.series_id=pool.series)
		WHERE ser.season='%s'
		ORDER BY game.game_id",
        DBEscapeString($season),
    );

    return DBQueryToArray($query);
}

/**
 * Returns all teamadmins on given season.
 *
 * Access level: editseason
 *
 * @param string $seasonId uo_season.season_id
 * @return Array array of users
 */
function SeasonTeamAdmins($seasonId, $group = false)
{
    $seasonrights = getEditSeasons($_SESSION['uid']);
    if (isSuperAdmin() || isset($seasonrights[$seasonId])) {
        if ($group) {
            $query = sprintf(
                "SELECT u.userid, u.name, u.email, j.team_id, GROUP_CONCAT(j.name SEPARATOR ',') as teamname FROM uo_users u
  			LEFT JOIN uo_userproperties up ON (u.userid=up.userid)
  			LEFT JOIN uo_team j ON (SUBSTRING_INDEX(up.value, ':', -1)=j.team_id)
  			WHERE j.series IN (SELECT series_id FROM uo_series WHERE season='%s') AND up.value LIKE 'teamadmin:%%'
  			GROUP BY u.userid, u.name, u.email, j.team_id, j.name 
  			ORDER BY j.series, j.name",
                DBEscapeString($seasonId),
            );
        } else {
            $query = sprintf(
                "SELECT u.userid, u.name, u.email, j.team_id, j.name as teamname FROM uo_users u
  			LEFT JOIN uo_userproperties up ON (u.userid=up.userid)
  			LEFT JOIN uo_team j ON (SUBSTRING_INDEX(up.value, ':', -1)=j.team_id)
  			WHERE j.series IN (SELECT series_id FROM uo_series WHERE season='%s') AND up.value LIKE 'teamadmin:%%'
  			ORDER BY j.series, j.name",
                DBEscapeString($seasonId),
            );
        }
        return DBQueryToArray($query);
    } else {
        die('Insufficient rights');
    }
}

/**
 * Returns all accreditation admins on given season.
 *
 * Access level: editseason
 *
 * @param string $seasonId uo_season.season_id
 * @return Array array of users
 */
function SeasonAccreditationAdmins($seasonId, $group = false)
{
    $seasonrights = getEditSeasons($_SESSION['uid']);
    if (isSuperAdmin() || isset($seasonrights[$seasonId])) {
        if ($group) {
            $query = sprintf(
                "SELECT u.userid, u.name, u.email, j.team_id, GROUP_CONCAT(j.name SEPARATOR ',') as teamname FROM uo_users u
  			LEFT JOIN uo_userproperties up ON (u.userid=up.userid)
  			LEFT JOIN uo_team j ON (SUBSTRING_INDEX(up.value, ':', -1)=j.team_id)
  			WHERE j.series IN (SELECT series_id FROM uo_series WHERE season='%s') AND up.value LIKE 'accradmin:%%'
  			GROUP BY  u.userid, u.name, u.email, j.name, j.team_id
  			ORDER BY j.series, j.name",
                DBEscapeString($seasonId),
            );
        } else {
            $query = sprintf(
                "SELECT u.userid, u.name, u.email, j.team_id, j.name as teamname FROM uo_users u
  			LEFT JOIN uo_userproperties up ON (u.userid=up.userid)
  			LEFT JOIN uo_team j ON (SUBSTRING_INDEX(up.value, ':', -1)=j.team_id)
  			WHERE j.series IN (SELECT series_id FROM uo_series WHERE season='%s') AND up.value LIKE 'accradmin:%%'
  			ORDER BY j.series, j.name",
                DBEscapeString($seasonId),
            );
        }
        return DBQueryToArray($query);
    } else {
        die('Insufficient rights');
    }
}
/**
 * Returns all game admins (scorekeepers) on given season.
 *
 * Access level: editseason
 *
 * @param string $seasonId uo_season.season_id
 * @return Array array of users
 */
function SeasonGameAdmins($seasonId)
{
    $seasonrights = getEditSeasons($_SESSION['uid']);
    if (isSuperAdmin() || isset($seasonrights[$seasonId])) {
        $query = sprintf(
            "SELECT u.userid, u.name, u.email, COUNT(*) AS games FROM uo_users u
  			LEFT JOIN uo_userproperties up ON (u.userid=up.userid)
  			LEFT JOIN uo_game g ON (SUBSTRING_INDEX(up.value, ':', -1)=g.game_id)
  			WHERE up.value LIKE 'gameadmin:%%'
        AND g.game_id IN (SELECT gp.game FROM uo_game_pool gp 
				LEFT JOIN uo_pool pool ON (pool.pool_id=gp.pool) 
				LEFT JOIN uo_series ser ON (ser.series_id=pool.series)
				WHERE ser.season='%s' AND gp.timetable=1)
  			GROUP BY u.userid, u.name, u.email
			ORDER BY u.name",
            DBEscapeString($seasonId),
        );
        return DBQueryToArray($query);
    } else {
        die('Insufficient rights');
    }
}

/**
 * Returns all spirit admins on given season.
 *
 * Access level: editseason
 *
 * @param string $seasonId uo_season.season_id
 * @return Array array of users
 */
function SeasonSpiritAdmins($seasonId)
{
    $seasonrights = getEditSeasons($_SESSION['uid']);
    if (isSuperAdmin() || isset($seasonrights[$seasonId])) {
        $query = sprintf(
            "SELECT u.userid, u.name, u.email
			FROM uo_users u
			LEFT JOIN uo_userproperties up ON (u.userid=up.userid)
			WHERE SUBSTRING_INDEX(up.value,':',1)='spiritadmin' AND SUBSTRING_INDEX(up.value, ':', -1)='%s'
			GROUP BY u.userid, u.name, u.email
      ORDER BY u.name",
            DBEscapeString($seasonId),
        );

        return DBQueryToArray($query);
    } else {
        die('Insufficient rights');
    }
}

/**
 * Returns all users having admin rights for given season.
 *
 * Access level: editseason
 *
 * @param string $seasonId uo_season.season_id
 * @return array array of users
 */
function SeasonAdmins($seasonId)
{
    $seasonrights = getEditSeasons($_SESSION['uid']);
    if (isSuperAdmin() || isset($seasonrights[$seasonId])) {
        $query = sprintf(
            "SELECT u.userid, u.name, u.email
			FROM uo_users u
			LEFT JOIN uo_userproperties up ON (u.userid=up.userid)
			WHERE SUBSTRING_INDEX(up.value,':',1)='seasonadmin' AND SUBSTRING_INDEX(up.value, ':', -1)='%s'
			GROUP BY u.userid, u.name, u.email",
            DBEscapeString($seasonId),
        );

        return DBQueryToArray($query);
    } else {
        die('Insufficient rights');
    }
}

/**
 * Deletes a given season.
 *
 * Access level: superadmin
 *
 * @param string $seasonId uo_season.season_id
 * @return boolean TRUE on success or FALSE on error.
 */
function DeleteSeason($seasonId)
{
    if (!isSuperAdmin()) {
        die('Insufficient rights to delete season');
    }
    require_once __DIR__ . '/statistical.functions.php';
    require_once __DIR__ . '/url.functions.php';
    $season = "'" . DBEscapeString($seasonId) . "'";
    $deleted = DBRunTransaction(function () use ($season, $seasonId) {
        $row = DBQueryToRowUncached("SELECT name, banner_image FROM uo_season WHERE season_id=$season FOR UPDATE");
        if (!$row || !CanDeleteSeason($seasonId)) {
            return null;
        }
        $reservations = DBQueryToArrayUncached("SELECT id FROM uo_reservation WHERE season=$season FOR UPDATE");
        foreach ($reservations as $reservation) {
            if (!CanDeleteReservation($reservation['id'])) {
                return null;
            }
        }
        Log2("season", "delete", $row['name']);
        DeleteTargetUserProperties('reservation', array_column($reservations, 'id'));
        DeleteTargetUserProperties('season', [$seasonId]);
        SetComment(COMMENT_TYPE_SEASON, $seasonId, '');
        DeleteOwnedUrls('ultiorganizer', [$seasonId]);
        DeleteSeasonStats($seasonId);
        DBExecute("DELETE FROM uo_api_token WHERE scope_type='season' AND scope_id=$season");
        DBExecute("DELETE FROM uo_reservation WHERE season=$season");
        DBExecute("DELETE FROM uo_season WHERE season_id=$season");
        return $row;
    });
    if (!$deleted) {
        return false;
    }
    $banner = (string) $deleted['banner_image'];
    if ($banner !== '' && basename($banner) === $banner && is_file(UPLOAD_DIR . 'banners/' . $banner)) {
        unlink(UPLOAD_DIR . 'banners/' . $banner);
    }
    ClearSeasonRuntimeCache();
    SetUserSessionData($_SESSION['uid']);
    return true;
}

/**
 * Deletes a season together with all its divisions, pools, teams, players, games,
 * spirit scores, reservations and locations used only by this season, its archived
 * statistics, banner, team, club and player images, comments and links, and the event-scoped
 * user roles, editseason rows and API tokens pointing at it.
 *
 * Player profiles are deleted when no other player uses them. Meant for test data;
 * DeleteSeason() refuses to remove a season that still has divisions.
 *
 * Access level: superadmin
 *
 * @param string $seasonId uo_season.season_id
 * @return boolean TRUE on success; FALSE when the season does not exist or a game
 *   of another event still uses one of its teams.
 */
function DeleteSeasonWithData($seasonId)
{
    if (!isSuperAdmin()) {
        die('Insufficient rights to delete season');
    }
    if (!SeasonExists($seasonId)) {
        return false;
    }

    $banner = SeasonInfo($seasonId)['banner_image'] ?? '';
    $season = "'" . DBEscapeString($seasonId) . "'";
    $previousExceptionMode = DBShouldThrowExceptions();
    DBSetExceptionMode(true);
    try {
        DBQuery('START TRANSACTION');
        DBQuery("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_del_series (series_id INT PRIMARY KEY)");
        DBQuery("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_del_team (team_id INT PRIMARY KEY)");
        DBQuery("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_del_game (game_id INT PRIMARY KEY)");
        DBQuery("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_del_profile (profile_id INT PRIMARY KEY)");
        DBQuery("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_del_location (id INT PRIMARY KEY)");
        DBQuery("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_del_club (club INT PRIMARY KEY)");
        DBQuery("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_del_pool (pool_id INT PRIMARY KEY)");
        DBQuery("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_del_scheduling (scheduling_id INT PRIMARY KEY)");
        foreach (["series", "team", "game", "profile", "location", "club", "pool", "scheduling"] as $name) {
            DBQuery("DELETE FROM tmp_del_" . $name);
        }

        DBQuery("INSERT INTO tmp_del_series SELECT series_id FROM uo_series WHERE season=$season");
        DBQuery("INSERT INTO tmp_del_team SELECT team_id FROM uo_team WHERE series IN (SELECT series_id FROM tmp_del_series)");
        DBQuery("INSERT INTO tmp_del_club SELECT DISTINCT club FROM uo_team
            WHERE team_id IN (SELECT team_id FROM tmp_del_team) AND club IS NOT NULL");
        DBQuery("INSERT INTO tmp_del_game SELECT DISTINCT gp.game FROM uo_game_pool gp
            JOIN uo_pool p ON p.pool_id=gp.pool
            WHERE gp.timetable=1 AND p.series IN (SELECT series_id FROM tmp_del_series)");
        DBQuery("INSERT INTO tmp_del_profile SELECT DISTINCT profile_id FROM uo_player
            WHERE team IN (SELECT team_id FROM tmp_del_team) AND profile_id IS NOT NULL");
        DBQuery("INSERT INTO tmp_del_location SELECT DISTINCT location FROM uo_reservation
            WHERE season=$season AND location IS NOT NULL");
        DBQuery("INSERT INTO tmp_del_pool SELECT pool_id FROM uo_pool WHERE series IN (SELECT series_id FROM tmp_del_series)");
        DBQuery("INSERT IGNORE INTO tmp_del_scheduling SELECT g.name FROM uo_game g
            JOIN tmp_del_game deleted ON deleted.game_id=g.game_id WHERE g.name IS NOT NULL");
        DBQuery("INSERT IGNORE INTO tmp_del_scheduling SELECT g.scheduling_name_home FROM uo_game g
            JOIN tmp_del_game deleted ON deleted.game_id=g.game_id WHERE g.scheduling_name_home IS NOT NULL");
        DBQuery("INSERT IGNORE INTO tmp_del_scheduling SELECT g.scheduling_name_visitor FROM uo_game g
            JOIN tmp_del_game deleted ON deleted.game_id=g.game_id WHERE g.scheduling_name_visitor IS NOT NULL");
        DBQuery("INSERT IGNORE INTO tmp_del_scheduling SELECT g.respteam FROM uo_game g
            JOIN tmp_del_game deleted ON deleted.game_id=g.game_id WHERE g.hometeam IS NULL AND g.respteam IS NOT NULL");
        // MySQL cannot open a temporary table twice in one statement, so each pool column gets its own.
        DBQuery("INSERT IGNORE INTO tmp_del_scheduling SELECT scheduling_id FROM uo_moveteams
            WHERE frompool IN (SELECT pool_id FROM tmp_del_pool) AND scheduling_id IS NOT NULL");
        DBQuery("INSERT IGNORE INTO tmp_del_scheduling SELECT scheduling_id FROM uo_moveteams
            WHERE topool IN (SELECT pool_id FROM tmp_del_pool) AND scheduling_id IS NOT NULL");
        DBQuery("INSERT IGNORE INTO tmp_del_scheduling SELECT scheduling_id FROM uo_specialranking
            WHERE frompool IN (SELECT pool_id FROM tmp_del_pool) AND scheduling_id IS NOT NULL");

        // A game moved to another event keeps its teams; deleting them would corrupt that game.
        // Without a home team, respteam holds a scheduling name id instead of a team id.
        if (DBQueryToValue("SELECT COUNT(*) FROM uo_game g
            LEFT JOIN tmp_del_team t ON (t.team_id IN (g.hometeam, g.visitorteam)
                OR (g.hometeam IS NOT NULL AND t.team_id=g.respteam))
            LEFT JOIN uo_reservation r ON r.id=g.reservation AND r.season=$season
            WHERE (t.team_id IS NOT NULL OR r.id IS NOT NULL)
            AND g.game_id NOT IN (SELECT game_id FROM tmp_del_game)") > 0
            || PlayersUsedInSurvivingGames(
                array_column(DBQueryToArrayUncached("SELECT player_id FROM uo_player WHERE team IN (SELECT team_id FROM tmp_del_team)"), 'player_id'),
                array_column(DBQueryToArrayUncached("SELECT game_id FROM tmp_del_game"), 'game_id'),
            )) {
            DBQuery('ROLLBACK');
            DBSetExceptionMode($previousExceptionMode);
            return false;
        }

        DeleteTargetUserProperties('season', [$seasonId]);
        DeleteTargetUserProperties('series', array_column(DBQueryToArray("SELECT series_id FROM tmp_del_series"), 'series_id'));
        DeleteTargetUserProperties('pool', array_column(DBQueryToArray("SELECT pool_id FROM tmp_del_pool"), 'pool_id'));
        DeleteTargetUserProperties('team', array_column(DBQueryToArray("SELECT team_id FROM tmp_del_team"), 'team_id'));
        DeleteTargetUserProperties('game', array_column(DBQueryToArray("SELECT game_id FROM tmp_del_game"), 'game_id'));
        DeleteTargetUserProperties('reservation', array_column(DBQueryToArray("SELECT id FROM uo_reservation WHERE season=$season"), 'id'));
        DeleteSeasonStats($seasonId);
        DBQuery("DELETE FROM uo_api_token WHERE scope_type='season' AND scope_id=$season");
        DBQuery("DELETE FROM uo_comment WHERE type=1 AND id=$season");
        DBQuery("DELETE FROM uo_comment WHERE type=2 AND id IN (SELECT CAST(series_id AS CHAR) FROM tmp_del_series)");
        DBQuery("DELETE FROM uo_comment WHERE type=3 AND id IN (SELECT CAST(pool_id AS CHAR) FROM tmp_del_pool)");
        DBQuery("DELETE FROM uo_comment WHERE type IN (4,5,6) AND id IN (SELECT CAST(game_id AS CHAR) FROM tmp_del_game)");
        DeleteOwnedUrls('ultiorganizer', [$seasonId]);
        DeleteOwnedUrls('series', array_column(DBQueryToArray("SELECT series_id FROM tmp_del_series"), 'series_id'));
        DeleteOwnedUrls('pool', array_column(DBQueryToArray("SELECT pool_id FROM tmp_del_pool"), 'pool_id'));
        DeleteOwnedUrls('team', array_column(DBQueryToArray("SELECT team_id FROM tmp_del_team"), 'team_id'));
        DeleteOwnedUrls('game', array_column(DBQueryToArray("SELECT game_id FROM tmp_del_game"), 'game_id'));

        DBQuery("DELETE FROM uo_spirit_score WHERE game_id IN (SELECT game_id FROM tmp_del_game)");
        DBQuery("DELETE FROM uo_spirit_timeout WHERE game IN (SELECT game_id FROM tmp_del_game)");
        DBQuery("DELETE FROM uo_team_spirit_stats WHERE team_id IN (SELECT team_id FROM tmp_del_team)");
        DBQuery("DELETE FROM uo_game_pool WHERE game IN (SELECT game_id FROM tmp_del_game)");
        DBQuery("DELETE FROM uo_game_pool WHERE pool IN (SELECT pool_id FROM tmp_del_pool)");
        DBQuery("DELETE FROM uo_game WHERE game_id IN (SELECT game_id FROM tmp_del_game)");
        DBQuery("DELETE FROM uo_specialranking WHERE frompool IN (SELECT pool_id FROM tmp_del_pool)");
        DBQuery("DELETE FROM uo_moveteams WHERE frompool IN (SELECT pool_id FROM tmp_del_pool)");
        DBQuery("DELETE FROM uo_moveteams WHERE topool IN (SELECT pool_id FROM tmp_del_pool)");
        DBQuery("DELETE FROM uo_scheduling_name WHERE scheduling_id IN (SELECT scheduling_id FROM tmp_del_scheduling)
            AND scheduling_id NOT IN (SELECT scheduling_id FROM uo_moveteams WHERE scheduling_id IS NOT NULL)
            AND scheduling_id NOT IN (SELECT scheduling_id FROM uo_specialranking WHERE scheduling_id IS NOT NULL)
            AND NOT EXISTS (SELECT 1 FROM uo_game g WHERE uo_scheduling_name.scheduling_id
                IN (g.scheduling_name_home, g.scheduling_name_visitor, g.name,
                    IF(g.hometeam IS NULL, g.respteam, NULL)))");
        DBQuery("DELETE FROM uo_team_pool WHERE pool IN (SELECT pool_id FROM tmp_del_pool)");
        DBQuery("DELETE FROM uo_team_pool WHERE team IN (SELECT team_id FROM tmp_del_team)");
        DBQuery("DELETE FROM uo_accreditationlog WHERE team IN (SELECT team_id FROM tmp_del_team)");
        DBQuery("DELETE FROM uo_accreditationlog WHERE game IN (SELECT game_id FROM tmp_del_game)");
        DBQuery("DELETE FROM uo_accreditationlog WHERE player IN
            (SELECT player_id FROM uo_player WHERE team IN (SELECT team_id FROM tmp_del_team))");
        DBQuery("DELETE FROM uo_player WHERE team IN (SELECT team_id FROM tmp_del_team)");
        $profiles = DeleteUnreferencedPlayerProfiles(array_column(DBQueryToArray("SELECT profile_id FROM tmp_del_profile"), 'profile_id'));
        $profileIds = array_column($profiles, 'profile_id');
        $teamIds = array_column(DBQueryToArray("SELECT team_id FROM tmp_del_team"), 'team_id');
        DBQuery("DELETE FROM uo_team WHERE team_id IN (SELECT team_id FROM tmp_del_team)");
        DBQuery("DELETE FROM uo_enrolledteam WHERE series IN (SELECT series_id FROM tmp_del_series)");
        DBQuery("UPDATE uo_pool SET follower=NULL WHERE follower IN (SELECT pool_id FROM tmp_del_pool)");
        DBQuery("DELETE FROM uo_pool WHERE pool_id IN (SELECT pool_id FROM tmp_del_pool)");
        DBQuery("DELETE FROM uo_series WHERE series_id IN (SELECT series_id FROM tmp_del_series)");
        DBQuery("DELETE FROM uo_reservation WHERE season=$season");
        DBQuery("DELETE FROM uo_season WHERE season_id=$season");
        // Same rule as CanDeleteLocation(): another event's transfer times keep a location.
        DBQuery("DELETE FROM uo_location_info WHERE location_id IN (SELECT id FROM tmp_del_location)
            AND location_id NOT IN (SELECT location FROM uo_reservation WHERE location IS NOT NULL)
            AND location_id NOT IN (SELECT fromlocation FROM uo_movingtime)
            AND location_id NOT IN (SELECT tolocation FROM uo_movingtime)");
        DBQuery("DELETE FROM uo_location WHERE id IN (SELECT id FROM tmp_del_location)
            AND id NOT IN (SELECT location FROM uo_reservation WHERE location IS NOT NULL)
            AND id NOT IN (SELECT fromlocation FROM uo_movingtime)
            AND id NOT IN (SELECT tolocation FROM uo_movingtime)");
        $clubIds = array_map('intval', array_column(DBQueryToArray("SELECT club FROM tmp_del_club
            WHERE club NOT IN (SELECT club FROM uo_team WHERE club IS NOT NULL)"), 'club'));
        if ($clubIds) {
            DeleteOwnedUrls('club', $clubIds);
            DBQuery("DELETE FROM uo_club WHERE club_id IN (" . implode(",", $clubIds) . ")");
        }
        DBQuery('COMMIT');
    } catch (Throwable $e) {
        DBQuery('ROLLBACK');
        DBSetExceptionMode($previousExceptionMode);
        throw $e;
    }
    DBSetExceptionMode($previousExceptionMode);

    // Only the deleted rows named these files, so they go once the deletion is committed.
    if ($banner !== '' && is_file(UPLOAD_DIR . "banners/" . $banner)) {
        unlink(UPLOAD_DIR . "banners/" . $banner);
    }
    $imageDirs = [];
    foreach ($teamIds as $teamId) {
        $imageDirs[] = UPLOAD_DIR . "teams/" . (int) $teamId . "/";
    }
    foreach ($clubIds as $clubId) {
        $imageDirs[] = UPLOAD_DIR . "clubs/" . $clubId . "/";
    }
    foreach ($profileIds as $profileId) {
        $imageDirs[] = UPLOAD_DIR . "players/" . $profileId . "/";
    }
    foreach ($imageDirs as $dir) {
        foreach ([$dir . "thumbs/", $dir] as $subdir) {
            foreach (glob($subdir . "*") ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($subdir)) {
                rmdir($subdir);
            }
        }
    }
    SetUserSessionData($_SESSION['uid']);
    Log2("season", "delete", $seasonId);
    ClearSeasonRuntimeCache();
    return true;
}

/**
 * Adds a season.
 *
 * Access level: superadmin
 *
 * @param string $seasonId uo_season.season_id
 * @phpstan-param array{
 *     name: mixed,
 *     type: mixed,
 *     istournament: mixed,
 *     isinternational: mixed,
 *     organizer: mixed,
 *     category: mixed,
 *     isnationalteams: mixed,
 *     starttime: mixed,
 *     endtime: mixed,
 *     iscurrent: mixed,
 *     enrollopen: mixed,
 *     enroll_deadline: mixed,
 *     spiritmode: mixed,
 *     showspiritpoints: mixed,
 *     showspiritcomments: mixed,
 *     showspiritpointsonlyoncomplete: mixed,
 *     lockteamspiritonsubmit: mixed,
 *     use_season_points: mixed,
 *     hide_time_on_scoresheet: mixed,
 *     hometeammode: mixed,
 *     event_readonly: mixed,
 *     maintenance_mode: mixed,
 *     public_event: mixed,
 *     api_public: mixed,
 *     showgamecomments: mixed,
 *     anonymous_scorekeeping: mixed,
 *     scorekeeping_app: mixed,
 *     require_accreditation: mixed,
 *     timezone: mixed
 * } $params uo_season fields
 * @param string $comment uo_comment for the season
 * @return boolean TRUE on success or FALSE on error.
 */
function AddSeason($seasonId, $params, $comment = null)
{
    if (isSuperAdmin()) {
        if (SeasonExists($seasonId)) {
            return false;
        }

        $query = sprintf(
            "
			INSERT INTO uo_season 
			(season_id, name, type, istournament, isinternational, organizer, category, isnationalteams,
			starttime, endtime, iscurrent, enrollopen, enroll_deadline, spiritmode, showspiritpoints, showspiritcomments,
			showspiritpointsonlyoncomplete, lockteamspiritonsubmit, use_season_points, hide_time_on_scoresheet, hometeammode, event_readonly, maintenance_mode, public_event, api_public, showgamecomments, anonymous_scorekeeping, scorekeeping_app, require_accreditation, timezone)
			VALUES ('%s', '%s', '%s', %d, %d, '%s', '%s', '%d', '%s', '%s', %d, %d, '%s', %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, '%s')",
            DBEscapeString($seasonId),
            DBEscapeString($params['name']),
            DBEscapeString($params['type']),
            (int) $params['istournament'],
            (int) $params['isinternational'],
            DBEscapeString($params['organizer']),
            DBEscapeString($params['category']),
            (int) $params['isnationalteams'],
            DBEscapeString($params['starttime']),
            DBEscapeString($params['endtime']),
            (int) $params['iscurrent'],
            (int) $params['enrollopen'],
            DBEscapeString($params['enroll_deadline']),
            (int) $params['spiritmode'],
            (int) $params['showspiritpoints'],
            (int) $params['showspiritcomments'],
            (int) $params['showspiritpointsonlyoncomplete'],
            (int) $params['lockteamspiritonsubmit'],
            (int) $params['use_season_points'],
            (int) $params['hide_time_on_scoresheet'],
            (int) $params['hometeammode'],
            (int) $params['event_readonly'],
            (int) $params['maintenance_mode'],
            (int) $params['public_event'],
            (int) $params['api_public'],
            (int) $params['showgamecomments'],
            (int) $params['anonymous_scorekeeping'],
            (int) $params['scorekeeping_app'],
            (int) $params['require_accreditation'],
            DBEscapeString($params['timezone']),
        );

        Log1("season", "add", $seasonId);

        try {
            $result = DBExecute($query);
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                return false;
            }
            throw $e;
        }

        if ($result && isset($comment)) {
            SetComment(1, $seasonId, $comment);
        }
        if ($result) {
            ClearSeasonRuntimeCache();
        }
        if ($result && function_exists('RefreshSeasonSpiritData')) {
            RefreshSeasonSpiritData($seasonId);
        }
        return $result;
    } else {
        die('Insufficient rights to add season');
    }
}

/**
 * Change season properties a season.
 *
 * Access level: seasonadmin
 *
 * @param string $seasonId uo_season.season_id
 * @phpstan-param array{
 *     name: mixed,
 *     type: mixed,
 *     istournament: mixed,
 *     isinternational: mixed,
 *     organizer: mixed,
 *     category: mixed,
 *     isnationalteams: mixed,
 *     starttime: mixed,
 *     endtime: mixed,
 *     iscurrent: mixed,
 *     enrollopen: mixed,
 *     enroll_deadline: mixed,
 *     spiritmode: mixed,
 *     showspiritpoints: mixed,
 *     showspiritcomments: mixed,
 *     showspiritpointsonlyoncomplete: mixed,
 *     lockteamspiritonsubmit: mixed,
 *     use_season_points: mixed,
 *     hide_time_on_scoresheet: mixed,
 *     hometeammode: mixed,
 *     event_readonly: mixed,
 *     maintenance_mode: mixed,
 *     public_event: mixed,
 *     api_public: mixed,
 *     showgamecomments: mixed,
 *     anonymous_scorekeeping: mixed,
 *     scorekeeping_app: mixed,
 *     require_accreditation: mixed,
 *     timezone: mixed
 * } $params uo_season fields
 * @param string $comment uo_comment for the season
 * @return boolean TRUE on success or FALSE on error.
 */
function SetSeason($seasonId, $params, $comment = null)
{
    if (isSeasonAdmin($seasonId)) {
        $query = sprintf(
            "
			UPDATE uo_season SET
			season_id='%s', name='%s', type='%s', istournament='%d', isinternational='%d', 
			organizer='%s', category='%s', isnationalteams='%d',
			starttime='%s', endtime='%s', iscurrent=%d, enrollopen=%d, enroll_deadline='%s',
			spiritmode=%d, showspiritpoints=%d, showspiritcomments=%d, showspiritpointsonlyoncomplete=%d, lockteamspiritonsubmit=%d,
			use_season_points=%d, hide_time_on_scoresheet=%d, hometeammode=%d, event_readonly=%d, maintenance_mode=%d, public_event=%d, api_public=%d, showgamecomments=%d, anonymous_scorekeeping=%d, scorekeeping_app=%d, require_accreditation=%d, timezone='%s'
			WHERE season_id='%s'",
            DBEscapeString($seasonId),
            DBEscapeString($params['name']),
            DBEscapeString($params['type']),
            (int) $params['istournament'],
            (int) $params['isinternational'],
            DBEscapeString($params['organizer']),
            DBEscapeString($params['category']),
            (int) $params['isnationalteams'],
            DBEscapeString($params['starttime']),
            DBEscapeString($params['endtime']),
            (int) $params['iscurrent'],
            (int) $params['enrollopen'],
            DBEscapeString($params['enroll_deadline']),
            (int) $params['spiritmode'],
            (int) $params['showspiritpoints'],
            (int) $params['showspiritcomments'],
            (int) $params['showspiritpointsonlyoncomplete'],
            (int) $params['lockteamspiritonsubmit'],
            (int) $params['use_season_points'],
            (int) $params['hide_time_on_scoresheet'],
            (int) $params['hometeammode'],
            (int) $params['event_readonly'],
            (int) $params['maintenance_mode'],
            (int) $params['public_event'],
            (int) $params['api_public'],
            (int) $params['showgamecomments'],
            (int) $params['anonymous_scorekeeping'],
            (int) $params['scorekeeping_app'],
            (int) $params['require_accreditation'],
            DBEscapeString($params['timezone']),
            DBEscapeString($seasonId),
        );

        $result = DBExecute($query);
        if (isset($comment) && $result) {
            SetComment(1, $seasonId, $comment);
        }
        if ($result) {
            ClearSeasonRuntimeCache();
        }
        if ($result && function_exists('RefreshSeasonSpiritData')) {
            RefreshSeasonSpiritData($seasonId);
        }
        return $result;
    } else {
        die('Insufficient rights to edit season');
    }
}

/**
 * Change spirit-related season properties for a season.
 *
 * Access level: seasonadmin, spiritadmin
 *
 * @param string $seasonId uo_season.season_id
 * @param array $params spirit-related uo_season fields
 * @return boolean TRUE on success or FALSE on error.
 */
function SetSeasonSpiritSettings($seasonId, $params)
{
    if (!hasSpiritToolsRight($seasonId)) {
        return false;
    }

    $query = sprintf(
        "
		UPDATE uo_season SET
		spiritmode=%d, showspiritpoints=%d, showspiritcomments=%d, showspiritcommentstoteams=%d, showspiritpointsonlyoncomplete=%d, lockteamspiritonsubmit=%d
		WHERE season_id='%s'",
        (int) $params['spiritmode'],
        (int) $params['showspiritpoints'],
        (int) $params['showspiritcomments'],
        (int) $params['showspiritcommentstoteams'],
        (int) $params['showspiritpointsonlyoncomplete'],
        (int) $params['lockteamspiritonsubmit'],
        DBEscapeString($seasonId),
    );

    $result = DBExecute($query);
    if ($result) {
        ClearSeasonRuntimeCache();
    }
    if ($result && function_exists('RefreshSeasonSpiritData')) {
        RefreshSeasonSpiritData($seasonId);
    }
    return $result;
}

/**
 * Tests if season can be safely removed from database.
 *
 * @param string $seasonId uo_season.season_id
 * @return boolean true if season can be deleted, false otherwise.
 */
function CanDeleteSeason($seasonId)
{
    $season = "'" . DBEscapeString($seasonId) . "'";
    return (bool) DBQueryToValueUncached("SELECT 1 FROM uo_season s WHERE s.season_id=$season
        AND COALESCE(s.iscurrent,0)=0
        AND NOT EXISTS (SELECT 1 FROM uo_series d WHERE d.season=s.season_id)
        AND NOT EXISTS (SELECT 1 FROM uo_reservation r JOIN uo_game g ON g.reservation=r.id WHERE r.season=s.season_id)");
}

/**
 * Returns the html for an event's banner, or "" when the event has none.
 *
 * The filename is read from uo_season, never from the request, so an unknown
 * event id cannot reach the markup.
 *
 * @param string $seasonId uo_season.season_id
 * @return string html or empty string
 */
function SeasonBannerHTML($seasonId)
{
    if (empty($seasonId)) {
        return "";
    }

    $seasonInfo = SeasonInfo($seasonId);
    if (empty($seasonInfo['banner_image'])) {
        return "";
    }

    $file = UPLOAD_DIR . "banners/" . $seasonInfo['banner_image'];
    if (!is_file($file)) {
        return "";
    }

    return "<img class='eventbanner' src='" . utf8entities($file)
        . "' alt='" . utf8entities(U_($seasonInfo['name'])) . "'/>\n";
}

/**
 * Stores an uploaded banner image for an event.
 *
 * Access level: seasonadmin
 *
 * @param string $seasonId uo_season.season_id
 * @param array $file one entry of $_FILES
 * @return string warning html on failure, "" on success
 */
function UploadSeasonBanner($seasonId, $file)
{
    if (!isSeasonAdmin($seasonId)) {
        die('Insufficient rights to edit event banner');
    }

    $max_file_size = 5 * 1024 * 1024; //5 MB

    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return "<p class='warning'>" . _("No image selected.") . "</p>";
    }

    if ($file['size'] > $max_file_size) {
        return "<p class='warning'>" . _("File is too large") . "</p>";
    }

    $type = explode("/", (string) $file['type']);
    if ($type[0] != "image") {
        return "<p class='warning'>" . _("File is not supported image format") . "</p>";
    }

    if (!CanProcessImages()) {
        return "<p class='warning'>" . _("Missing image processing support on the server.") . "</p>";
    }

    $sizeError = ImageSizeError($file['tmp_name']);
    if ($sizeError !== "") {
        return "<p class='warning'>" . $sizeError . "</p>";
    }

    // Banners are stored flat under a generated name rather than in a
    // per-event directory: season_id is admin-chosen text that the create
    // form does not anchor-validate, so keeping it out of the path stops an
    // event id from becoming a directory traversal.
    $basedir = UPLOAD_DIR . "banners/";
    if (!is_dir($basedir)) {
        recur_mkdirs($basedir, 0775);
    }

    // Random rather than derived from the event id and clock: two uploads for
    // the same event within one second would otherwise generate the same name,
    // and the second upload's cleanup would delete the file the first just
    // wrote, leaving the row pointing at nothing.
    try {
        $imgname = bin2hex(random_bytes(16)) . ".jpg";
    } catch (Exception $e) {
        return "<p class='warning'>" . _("Image upload failed because the server could not process the image.") . "</p>";
    }

    if (!is_dir($basedir) || !ConvertToJpeg($file['tmp_name'], $basedir . $imgname)) {
        return "<p class='warning'>" . _("Image upload failed because the server could not process the image.") . "</p>";
    }

    RemoveSeasonBanner($seasonId);

    $query = sprintf(
        "UPDATE uo_season SET banner_image='%s' WHERE season_id='%s'",
        DBEscapeString($imgname),
        DBEscapeString($seasonId),
    );
    DBQuery($query);
    ClearSeasonRuntimeCache();
    Log2("season", "banner", SeasonName($seasonId));

    return "";
}

/**
 * Removes an event's banner image and clears the stored filename.
 *
 * Access level: seasonadmin
 *
 * @param string $seasonId uo_season.season_id
 * @return void
 */
function RemoveSeasonBanner($seasonId)
{
    if (!isSeasonAdmin($seasonId)) {
        die('Insufficient rights to edit event banner');
    }

    $seasonInfo = SeasonInfo($seasonId);
    if (empty($seasonInfo['banner_image'])) {
        return;
    }

    $file = UPLOAD_DIR . "banners/" . $seasonInfo['banner_image'];
    if (is_file($file)) {
        unlink($file);
    }

    $query = sprintf(
        "UPDATE uo_season SET banner_image=NULL WHERE season_id='%s'",
        DBEscapeString($seasonId),
    );
    DBQuery($query);
    ClearSeasonRuntimeCache();
}
