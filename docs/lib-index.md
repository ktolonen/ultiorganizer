# Library index

Use this index to find existing shared helpers before adding new utility code or direct SQL. Application-specific data access should stay in `lib/` where possible.

## Root `lib/`

- `lib/accreditation.functions.php`: player accreditation, license data, acknowledgements, and accreditation logs.
- `lib/api.functions.php`: API token hashing, lookup, touch, CRUD, and rate limiting; the logged-in user's own scorekeeping app token (`ApiUserToken()`, `ApiUserTokenReplace()`, `ApiUserTokenRevoke()`).
- `lib/auth.guard.php`: include-time auth guard that starts the session, redirects anonymous users, and opts login-gated requests out of the persistent cache (see `docs/persistent-cache.md`).
- `lib/cache.functions.php`: request-local cache helpers for repeated deterministic lookups.
- `lib/persistent-cache.functions.php`: cross-request TTL cache helpers (`CacheRememberFor`, `CacheForgetPersistent`, `CacheWipePersistent`, `PersistentCacheCollectGarbage`) backed by files under `PERSISTENT_CACHE_DIR`.
- `lib/club.functions.php`: club CRUD, club-team links, profiles, images, and external URLs.
- `lib/comment.functions.php`: game and spirit comment storage, permission checks (the note author is the logged-in user or the app API actor's user, `GameCommentUser()`), metadata, HTML rendering, and logging hooks.
- `lib/common.functions.php`: shared low-level helpers for dates, locale/time formatting, colors, CSV export, SQL filter/order builders, view resolution, and generic comment helpers. Also the compact-table abbreviation/legend API: `ColumnAbbr()` is the column registry (extend it with a new `case` to register a column), and `ColumnAbbrCell()`/`ColumnAbbrLabel()`/`ColumnLegend()` render language-neutral abbreviated headers with a localized legend; `TableLegend()` builds a legend from explicit `[abbreviation => explanation]` pairs (e.g. spirit categories). Reuse these for any narrow standings or statistics table instead of inlining headers. `SettingsRow()`/`SettingsCheckRow()` render one labelled row of a grouped admin settings form (`settings-form` > `fieldset.settings-group`, styled by `.settings-*` in the default skin).
- `lib/configuration.functions.php`: server config reads/writes, feature flags, customization discovery, and localization discovery.
- `lib/country.functions.php`: country CRUD, dropdown helpers, team/country relations, and timezone list helpers.
- `lib/data.functions.php`: JSON event snapshot export/import, whole-snapshot validation, FK-safe remapping, and player-profile matching.
- `lib/database.php`: mysqli connection lifecycle, query/prepared-statement wrappers, reentrant transaction helpers (`DBTransactionBegin()`, `DBTransactionRollbackAll()`), result casting, and DB metadata helpers.
- `lib/database.maintenance.php`: maintenance flag parsing, runtime-state locks, blocked maintenance responses, and controlled automatic DB-upgrade coordination.
- `lib/debug.functions.php`: lightweight debug print helpers.
- `lib/game.functions.php`: game CRUD, results, scoresheet events, media links, player assignments, scheduling, live timing, and spirit table output.
- `lib/image.functions.php`: uploaded image lookup/removal plus JPEG conversion and thumbnail generation.
- `lib/include_only.guard.php`: include-time guard for files that must not be invoked directly.
- `lib/locale.functions.php`: gettext locale resolution, installed/carrier-locale discovery, and locale activation.
- `lib/location.functions.php`: location CRUD, search payloads, and localized location info text.
- `lib/logging.functions.php`: audit/event logs, visitor/page-load logs, and helper log writers per domain action.
- `lib/pdf.interfaces.php`: PDF purpose-file interfaces (`SchedulePdf`, `ScoreSheetPdf`, `BundledPlayerListScoreSheet`) implemented by `cust/*/pdfschedule.php` and `pdfscoresheet.php`.
- `lib/player.functions.php`: player/profile CRUD, roster/profile sync, player stats, profile media, and CSV export.
- `lib/plugin.functions.php`: plugin manifest lookup by category/type/format.
- `lib/pool.functions.php`: pool/template CRUD, pool teams and games, standings-derived moves, playoff generation, JSON layout validation/rendering, swiss helpers, and CSV export.
- `lib/privacy.functions.php`: privacy export, anonymization, deletion, and audit helpers for registered-user and player data.
- `lib/reservation.functions.php`: reservation/field CRUD, scheduled-game lookups, unscheduled-team helpers, and delete checks.
- `lib/scorekeeper.functions.php`: scorekeeping links for Scorekeeper: issuing, replacing and revoking tokens, the event's link list, the printable field sheet, opening a link (`ScorekeeperTokenIdFromLink()` resolves the QR string to a token id), claiming pending tokens after login, the live coverage check behind `ScorekeeperGrantCovers()`, granted games and events, and the inline-SVG QR code.
- `lib/scorekeepingapi.functions.php`: scorekeeping app API services: the typed `ScorekeepingApiException`, the locked write wrapper with deadlock retry (`ScorekeepingApiTransaction()`, `GameLockForUpdate()`), discovery (`ScorekeeperDiscoverGames()`), the entry context (`ScorekeeperEntryContext()`), the shared mutation wrapper (`ScorekeepingApiWrite()`: idempotency receipt first, then coverage, event state and rights, forfeit refusal, resulting token), the request field checks (`ScorekeepingApiFields`, `ScorekeeperGameDataNormalize()`, `ScorekeeperLiveRequestNormalize()`), the complete upload (`ScorekeeperReplaceGameData()`), the live writes (`ScorekeeperAddGoal()`, `ScorekeeperDeleteLastGoal()`, `ScorekeeperAddStoppage()`, `ScorekeeperApplyScoreTap()`, `ScorekeeperReplaceRoster()`, `ScorekeeperUpdateMetadata()`, `ScorekeeperFinalize()`, `ScorekeeperChangeCap()`, `ScorekeeperChangeClock()`, `ScorekeeperDeleteLastStoppage()`, `ScorekeeperCorrectGoal()`, `ScorekeeperSetGameNote()`), the clock as the app sees it (`ScorekeeperClockState()`) and the concurrency token (`ScorekeeperUploadToken()`).
- `lib/scoresheethistory.functions.php`: scoresheet change recording, snapshots, history listing and formatting, restore, and per-event deletion (see `docs/scoresheet-history.md`).
- `lib/search.functions.php`: reusable search form builders and result renderers for seasons, series, pools, teams, users, players, reservations, and games.
- `lib/season.functions.php`: season CRUD, season relations, reservations, admins/roles, readonly mode, deletion checks, `DeleteSeasonWithData` (superadmin, removes a season with all its data, used by the event simulator plugin), and event banner storage and rendering (`SeasonBannerHTML`, `UploadSeasonBanner`, `RemoveSeasonBanner`). Private-event helpers: `CanAccessSeason`, `FilterAccessibleSeasons`, `AccessibleSeasonIdListSql` (an `IN (...)` list for cross-event queries), and `RequestSeasonsFromView` (every event a request's id parameters name, used by the access and maintenance gates).
- `lib/seasonpoints.functions.php`: season-points round CRUD, round scoring, and per-series totals.
- `lib/series.functions.php`: series CRUD, team enrollment, series scoreboards, related games/pools, and team copy helpers.
- `lib/session.functions.php`: secure session start/regenerate/destroy helpers and HTTPS detection.
- `lib/spirit.functions.php`: spirit mode/category config, submission/token flows, visibility rules, Spiritkeeper helpers, aggregates, rebuilds, and CSV export.
- `lib/standings.functions.php`: pool standings resolution, tie-breakers, swiss ranking, manual final standings, and standings lookup helpers. `RecalculatePoolStandings` is the rights-checked entry point for admin-triggered recalculation.
- `lib/statistical.functions.php`: precomputed season/series/team/player stats reads, player participation counts grouped by division (`SeasonPlayedPlayerCounts()`), and stat rebuild routines. `CalcPlayerStats()` replaces the event’s directional connection totals alongside player statistics. `ScoringPairsAllTime()` ranks archived profile pairs across accessible events, optionally filtered by team IDs or grouped by event and division type. `TeamScoringPairs()` ranks a single event roster. Both feed `ScoringPairsTable()` in `lib/common.functions.php`. `MarathonAllTime()` ranks archived game appearances overall or by event and division type, with the first and latest event and team for each player.
- `lib/swissdraw.functions.php`: swissdraw move resolution, duplicate-game avoidance, tie handling, and playoff/BYE checks.
- `lib/team.functions.php`: team/roster CRUD, team stats, team profile/media, standings/move views, and CSV export.
- `lib/timekeeper.functions.php`: Timekeeper template definitions (actions, signals, caps), superadmin template CRUD and signal storage, and the client template payload (`TimekeeperTemplatesForClient`).
- `lib/timetable.functions.php`: timetable grouping/render helpers, conflict detection, move-time management, and timetable CSV export.
- `lib/translation.functions.php`: DB-backed translation loading, CRUD, autocomplete translation helpers, and translated field widgets.
- `lib/url.functions.php`: generic URL/media/mail CRUD for owners and game media lookups.
- `lib/user.functions.php`: authentication, password hashing/reset, registration/email confirmation, session setup, user roles, permission checks, responsibility helpers, and deleting a user's app tokens (`UserApiTokensDelete()`).
- `lib/version.functions.php`: Ultiorganizer, database, and customization version metadata helpers.
- `lib/view.guard.php`: include-time view guard for routed pages.

## Third-party libraries

Treat these folders as vendor or legacy infrastructure. Prefer using their public entry points instead of editing internals.

- `lib/feed_generator/`: third-party RSS/Atom feed writer library (`FeedWriter`/`FeedItem`).
- `lib/hsvclass/`: third-party `HSVClass` plus RGB/HSV conversion helpers for color math.
- `lib/phpqrcode/`: third-party QR code generation library with bundled encoder, PNG/vector output, and support modules.
- `lib/tfpdf/`: third-party Unicode PDF library plus `cellfit` helper, bundled font metrics, and generated Unicode font metadata.
