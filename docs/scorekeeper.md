# Scorekeeper

`scorekeeper/` is the mobile officiating app for game-day result and scoresheet entry. It uses the shared game, player, standings and spirit helpers, with its own routed entrypoint and an incremental workflow. `user/addscoresheet.php` remains the desktop bulk editor. Spirit scores are submitted in `spiritkeeper/`, not here. See `docs/scoresheet.md` for the shared data model.

## Pages

- `index.php`: bootstrap, session, routed shell (`?view=<page>`, resolved by `resolveViewPath()`), guarded by `scorekeeper/auth.php` via `lib/auth.guard.php`. Styles come from `mobileStyles()`.
- `login.php`: login with interface language selection.
- `respgames.php`: the user's games from `GameResponsibilityArray()`, including the games their scorekeeping links cover, filterable by event, "today only" and "hide played games", grouped by reservation group and field, with `Result`, `Players` and `Scoresheet` actions. A game is played when `hasstarted > 0` and `isongoing = 0`.
- `addplayerlists.php`: per-game roster for one team at a time.
- `addscoresheet.php`: goal entry and live clock control.
- `endgame.php`: confirmation before saving the final result.
- `gameplay.php`: read-only replay.
- `addresult.php`: aggregate result without a scoresheet, with the game clock and +1/-1 buttons that save the ongoing score on each tap (see [Live game clock](#live-game-clock)).
- Metadata pages: `addofficial.php` (scorekeeper name, stored in `official`), `addcomment.php`, `addfirstoffence.php`, `addhalftime.php`, `addscorecap.php`, `addtimeouts.php`, `addspirittimeouts.php`, `deletescore.php` (removes the latest goal), `scoreboard.php`.

Workflow: open the game from `respgames.php`, set player lists, run the clock and enter goals, record metadata, confirm in `endgame.php`, review in `gameplay.php`.

## Scorekeeping links

A scorekeeping link opens Scorekeeper for one game or for every game in one reservation (a field for a block of time), so an official needs no role. It is `scorekeeper/?t=<token>`, where the token is 32 random hex characters in `uo_scorekeeper_token`, unique per game and per reservation. Helpers live in `lib/scorekeeper.functions.php`; see `docs/permissions.md` for how the right is checked and who may issue a link.

- **Issuing.** `ScorekeeperToken()` creates the token on first use and returns null to a user who may not issue it. Tokens are stored as they are, so printing again keeps the sheet already on the field valid. Event admins can open `user/scorekeepinglink.php` through the game's **Scorekeeping link** tab beside Result, Players, Scoresheet and Spirit score. Game-specific link pages keep these tabs for returning to game editing. The event's Scorekeeping links page (`admin/scorekeepinglinks.php`) also links to this page for each game and field. The Fields page (`admin/reservations.php`) links directly to each field's printable sheet.

  The link page shows the QR code, the URL to copy, a Share button that opens the device's share sheet where the browser supports it (`navigator.share`, HTTPS only), and a printable sheet for the field. Replacing the link (`ScorekeeperRotateToken()`) deletes the row, which revokes every grant it gave. The default and slkl scoresheet PDFs print the game's link as a QR code.
- **Managing.** `admin/scorekeepinglinks.php`, linked from the event page, lists the event's field reservations by day, one table per field: its field link first (`All games`), then a row per game, and any games without a reservation at the end. Each row shows when the link was created and which users have opened it (`SeasonScorekeeperTokens()`), with `Show` (the share page, which creates the link if there is none yet) and `Revoke`. Anonymous sessions leave no grant row, so a link they used shows `Anonymous changes: N`: the scoresheet history rows written through it, not counting restore snapshots. With `DisableScoresheetHistory` on, no rows are written and the page says so. Listing creates no link. Revoking (`ScorekeeperRevokeToken()`) deletes the row and its grants without a replacement; a new link is created the next time one is shown or printed, including by printing scoresheets. `Print field sheets` prints the sheet of every reservation of that day that has games of the event, one per page, which creates the missing links (`ScorekeeperLinkSheetHtml()`).
- **Opening.** `index.php` handles `?t=` before any view and redirects at once with `Referrer-Policy: no-referrer` and `Cache-Control: no-store`, so the token does not stay in the address bar. A logged-in user gets a row in `uo_scorekeeper_grant`. A logged-out user is sent to the login page, which names what the link opens; the token is kept as pending and claimed on the first logged-in request, which is not always the login POST, since `UserAuthenticate()` redirects away on a first login. Tokens used anonymously are claimed the same way when the session logs in. An unknown token shows a generic notice and writes a `security` event without the token.
- **What a link covers.** Everything is checked live on each edit: a replaced token no longer exists, and a game moved out of the reservation is no longer covered. A reservation link covers only the games of the reservation's own event. A link works only on its game day: the game's date for a game link (any day while the game has no time) and the reservation's date for a reservation link. `ScorekeeperOpenDays()` takes "today" in the event's timezone and keeps the day before open for `SCOREKEEPER_LINK_GRACE_HOURS` (4) after midnight, so a late game keeps its link. A link opened on another day says only when it works. The game list offers the link's event even when it is not marked current or is private.
- **Anonymous scorekeeping.** With the event setting `anonymous_scorekeeping` on, opening a link without logging in gives that session the whole scoresheet except game notes. `scorekeeper/auth.php` checks every game id in the body, the URL and the session, and sends the request to the login page when one is not covered, so the session cannot read other games either. The session keeps its tokens only in the session, gets a new session id, and has a "Log out" button that ends it. Its history rows carry `user_id` `anonymous` and the token id in `scorekeeper_token` (see `docs/scoresheet-history.md`).
- **Scorekeeping app API.** A third-party app is another client of the same link: it sends the QR token in `X-Scorekeeping-Token` together with an installation-issued app API token, and `ScorekeeperApiActor()` applies the rules above (coverage, game day, own event) to the request without a session. The app token, not the event's `anonymous_scorekeeping` setting, is what allows it to keep score, provided the event's `scorekeeping_app` setting (off, event admins, or all logged-in users) admits the token; the link alone gives no API access, and the app token alone gives no write access. See `docs/api.md`.
- **Teams.** For every session, `scorekeeper/auth.php` refuses a `team` in the body or URL that does not play in the request's game, and drops one left in the session by an earlier game.

## Client script

`scorekeeper/index.php` loads `script/scorekeeper.js` on every page with a relative `src` (`$styles_prefix`), not `BASEURL`: an absolute `BASEURL` fails for a phone reaching the server by another host name. The script holds:

- the shared game clock (see [Live game clock](#live-game-clock))
- a double-submit guard on every form. The form is marked busy synchronously, but its buttons are disabled one tick later, because a disabled submit button is left out of the POST and the pages branch on which button was pressed (`add` vs `forceadd`, `startgame` vs `pausegame`). Forms restored from the back/forward cache are re-enabled on `pageshow`.

## Live game clock

Used when the season's `hide_time_on_scoresheet` is off. State lives in the `uo_game` columns `timer_start`, `timer_pause_start` and `timer_paused_duration`, managed by `GameTimerState()`, `GameTimeStart()`, `GameTimePause()`, `GameTimeResume()` and `GameElapsedTime()` in `lib/game.functions.php`.

In `addscoresheet.php` the scorekeeper can start, pause and resume the clock, or choose `No game clock` before starting and enter times manually. A status line shows the stored result (`Game ongoing: 3 - 1`, `Final result: 15 - 12`), which can differ from the goal rows when the result was kept on `addresult.php`. After the result is final, the scorekeeper can fill in goal rows with typed times without changing the final score. On an ongoing game a new goal row raises the stored result per team to the larger of the goal-row and stored score, so a point tapped on `addresult.php` for the other team is not lowered. A paused clock can be set to an exact `MM:SS`. With the clock enabled, goals cannot be added before it starts, and selecting the scoring team stamps the current rounded time into the goal fields.

`addresult.php` serves two uses on one screen: keeping a live score, and entering a result that is already known. Each team has a card with an editable score and +1/-1 buttons; above them a clock bar has one start, pause or resume button, and setting a paused clock is folded away. A status line above the cards shows the stored state (`Game ongoing: 3 - 1` or `Final result: 15 - 12`). Below a divider, `Save final result` saves the typed scores as final after a confirmation that shows the score; Enter in a score field goes through the same confirmation. The form carries the score the page showed, and `GameSetResult()` saves only while the stored score still matches it, so a point tapped on another device after the page was opened is not finalized over; the page then reports that the score has changed and shows the current one. There is no update button for an ongoing game, because taps already save the score and mark the game ongoing; on a final result `Game ongoing, update scores` reopens the game. There is no `No game clock` or `End game`; the clock is optional there, and offers `Restart game clock` only once it has run. The +1/-1 buttons call `GameApplyScoreTap()`, which changes the stored score in one statement, not by writing the page's score, so a stale page or a simultaneous tap on another device cannot undo newer points. A tap that returns the score to 0 - 0 while the clock has never started clears the result in a conditional update that a newer tap or clock start wins over, so an accidental tap leaves the game not started rather than ongoing; once the clock has started, `Reset game clock` does the same at 0 - 0, a condition its `UPDATE` checks again so a point recorded meanwhile is not left on a not-started game. Once the result is final the +1/-1 buttons and clock bar are hidden, and a tap, `GameTimeStart()` or `GameTimeReset()` is ignored in its own `UPDATE`, so a page opened before another device saved the result cannot reopen the game.

Starting the clock, `GameSetResult()` and `GameClearResult()` reset the timer state.

On the live **Scoresheet**, the first goal reaching the pool's halftime point target (or a lower recorded halftime cap) starts a countdown from the recorded goal time using the pool's halftime duration. Saving the goal late does not extend the break. The countdown is derived from the goals and game clock on each page load, so deleting the automatically detected goal removes it. The game clock continues running through halftime. At zero, open **Halftime ends** to record the second-half start time. If the pool's point target does not identify the correct goal, the **Halftime** form can start the break from the last recorded goal by saving its scheduled end time and marking the goal with `uo_game.halftime_pending_goal`. The countdown and restart action remain available at zero until the end time is confirmed or another goal is recorded. Deleting the marked goal clears the scheduled end time. Confirming or clearing the stored end time also clears the pending marker.

### Shared clock module

`addscoresheet.php`, `addresult.php`, `addtimeouts.php`, `addspirittimeouts.php`, `addhalftime.php` and `endgame.php` render the clock through helpers in `scorekeeper/auth.php`:

- `ScorekeeperTimerStateDefaults()`: timer state when the clock is not in play
- `ScorekeeperClockHeader()`: the `#gametime` element (`.sk-gameclock`)
- `ScorekeeperClockScript()`: passes `GameTimerState()` to `window.scorekeeperClock.init()`
- `ScorekeeperHandleClockPost()`: the POST handler for the start, pause, resume, set and reset controls of `addscoresheet.php` and `addresult.php`
- `ScorekeeperClockControls()`: the scoresheet's clock controls; `ScorekeeperClockSetTimeFields()`: the set-time fields both pages use
- `ScorekeeperClockControlScript()`: the pause and restart confirmations, via `window.scorekeeperClockControls()`

`script/scorekeeper.js` anchors on the server's `elapsed` seconds plus a client timestamp and derives the time from `Date.now()` differences on demand, so throttled phone timers do not drift and a wrong device clock does not matter. The anchor is Navigation Timing `responseStart`, the closest moment to the server's reading (`index.php` buffers the whole page); implausible values (in the future or over five minutes old) and browsers without Navigation Timing fall back to `Date.now()`.

While the clock is running, `init()` also requests a Screen Wake Lock so the screen stays on, and requests it again when the page becomes visible. Pages without a running clock let the screen sleep.

`window.scorekeeperClock.roundedTime()` recomputes on every call, so a time prefilled right after the screen wakes is current. `isActive()` is false where no clock is shown, and callers then leave the field unchanged rather than filling in `00:00`.

## Hidden-time seasons

With `hide_time_on_scoresheet` on, the scorekeeper enters goals without point times and uses the same end-game action below the score.

## Goal entry

Each goal is inserted with `GameAddScoreEntry()`, and `GameUpdateResult()` advances the score when the total increased. With times in use, a goal must be later than the previous point. Assist and scorer choices come from `uo_played`, and the page warns when either team's played roster is empty.

## Mixed ratio

For a pool using mixed ratio Rule A, open **First offence** from **Scoresheet** to record or correct the opening ratio. The **Opening ratio** dropdown sits below **Starting team on offence**. Both **Scoresheet** and **Result** use the current score to show the ratio before the pull and name the group that pulls when the pool uses the majority pull rule. A goal or score tap advances the hint, and undoing it moves the hint back. Halftime leaves the sequence in place. Scoring can start while the opening ratio is unknown. Changes to the opening choice are recorded in scoresheet history.

## Roster accreditation

`uo_season.require_accreditation` (`EVENT_SETTING`, off by default, set in `admin/addseasons.php`) stops `scorekeeper/addplayerlists.php` and `user/addplayerlists.php` from adding a player whose `uo_player.accredited` is 0, which is how WFDF events keep a banned or medically withdrawn player off the scoresheet.

- Unaccredited and not on the roster: controls are disabled and the save handler refuses the addition.
- Unaccredited but already on the roster: controls stay enabled so the player can be removed deliberately; dropping them silently would orphan their goals.
- Either way the row is marked `Not accredited`.

It is off by default because `accredited` defaults to 0, which would make every roster unfillable in an installation that never accredits.

`GameAddPlayer()` enforces the rule through `GameAllowsPlayerOnRoster()`, so every roster path is covered; the two page handlers also disable the controls. A player already on the game's roster stays allowed. `GameAddPlayer()` also writes the `uo_played.accredited` snapshot read by `SeasonUnaccredited()` and `admin/accreditation.php`.

## Timeouts

Timeout pages show the live clock. Selecting a team stamps the current rounded time into that team's next empty slot; changing the selection moves the pending stamp. `addspirittimeouts.php` also offers pause and resume, since spirit stoppages usually stop the clock.

`addtimeouts.php` renders `GameTimeoutsPerTeam()` slots per team: `uo_pool.timeouts` (doubled when `timeoutsper` is `half`) plus `timeoutsovertime`, or 4 when the pool sets no limit. It never renders fewer slots than already recorded, because saving rewrites all timeouts.

## Caps

When timed actions are available, `addscoresheet.php` offers `Halftime cap` and `Time cap`. A cap records when it was called and the new point cap (see `docs/terminology.md`). The form suggests the current rounded clock time (or the latest point time without a clock) and a point cap one above the leading score, and can update or remove an existing cap.

An existing cap stays editable after its point cap is reached; only a new cap must name a reachable one. Saving unchanged values is a no-op: `GameSetCapEvent()` compares time and target first.

Caps are `uo_gameevent` rows of type `half_cap` or `time_cap` (time in `time`, point cap in `info`, exposed as `target` in the v1 gameplay API), rendered by `GameCapEventText()` as neutral events. With hidden times, cap actions and cap times are hidden.

## Ending the game

On an ongoing Scoresheet, **End game** appears below the current score in every clock mode. It opens `endgame.php` to review the score and game summary. Confirming calls `GameSetResult()` and redirects to `gameplay.php`.

When the scoresheet has goal rows and either team's goal total trails the stored score (`ScorekeeperScoresheetBehindResult()`), **Save final result** shows a confirmation with the stored score. Confirming saves the score as final and opens the **Result** page. If the stored score changed after the scoresheet was opened, the Result page shows the current score and asks the scorekeeper to review it. A direct visit to `endgame.php` while the scoresheet trails still opens the Result page.
