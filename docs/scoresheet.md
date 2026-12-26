# Scoresheet

A scoresheet is not one table. It combines:

- `uo_game`: teams, schedule context, current or final score, halftime, official (scorekeeper name), status flags (`isongoing`, `hasstarted`) and live-clock columns
- `uo_played`: the per-game roster, with the jersey numbers and captain roles used in that game
- `uo_goal`: the point-by-point sequence
- `uo_timeout`, `uo_spirit_timeout`, `uo_gameevent`, `uo_comment`: timeouts, spirit stoppages, game events and the game note

See `sql/ultiorganizer.sql` for columns.

## Mixed ratio rules

Rule templates set defaults for players per side, mixed ratio Rule A (ABBA), and majority pull. A pool copies those defaults when it is created from a template or another pool. Organizers can set a different combination in the pool editor. For example, Finnish mixed play can use 7-on-7 outdoors or 5-on-5 indoors, both with Rule A and majority pull. With the rule off, the scoresheet has no mixed ratio controls.

In **Rule templates**, **Copy** creates a separate template with the same rules and opens it for editing.

A game reads its owning pool's rules before play. Starting the clock or saving the first result captures the applicable ratio settings in `uo_game`. The opening majority is stored on the game. Later pool edits affect unstarted games. The same Rule A calculation drives the live hint and the Gameplay timeline. Each known point ratio appears at the top of its **Game events** cell, with the full matching-group names in the abbreviation's tooltip.

In Gameplay **Game statistics**, the rows below **Goals** show each team's goals by prescribed ratio, with the total points beside each ratio. A note reports how many completed points have a known ratio when coverage is incomplete. An aggregate score can drive the live hint, but a scoresheet that differs from the aggregate score does not identify where score-only points occurred, so it does not contribute to the breakdown. The breakdown describes the prescribed lineup sizes.

## Input paths

All paths write through shared mutators, mostly in `lib/game.functions.php`, that check their own rights: `hasEditGameEventsRight($gameId)` for most, `hasEditGamePlayersRight($gameId)` for roster changes, and the comment rights in `SetGameComment()`. These rights are false in a read-only event unless the user can bypass it (see `docs/permissions.md`).

### Result only

`user/addresult.php` (also `scorekeeper/addresult.php`) records the aggregate score only; it writes nothing to `uo_goal` or `uo_played`.

- `GameUpdateResult()`: score, `isongoing=1`, `hasstarted=1`
- `GameApplyScoreTap()`: one point added or taken in place, `isongoing=1`, `hasstarted=1`
- `GameSetResult()`: score, `isongoing=0`, `hasstarted=2`
- `GameClearResult()`: clears the result and the started flags

### Player lists

`user/addplayerlists.php` (both teams, plus captains and spirit captains), `scorekeeper/addplayerlists.php` (one team at a time) build `uo_played` from the team roster in `uo_player` with `GameAddPlayer()`, `GameRemovePlayer()`, `GameSetPlayerNumber()`, `GameSetCaptains()` and `GameSetSpiritCaptains()`.

Detailed entry resolves assist and scorer numbers through `uo_played`, not `uo_player`, so it depends on the player lists.

### Desktop scoresheet

`user/addscoresheet.php` is a bulk editor that rewrites the whole sheet on save: points (team, assist, scorer, time unless hidden), scorekeeper, starting offence, timeouts, spirit stoppages (spirit-enabled seasons with visible times), halftime, game note, and the ongoing flag.

For games using Rule A, enter the opening ratio from the paper scoresheet alongside the starting offence. This single choice determines the prescribed ratio for every point.

For a Callahan, enter `XX` in the Assist field and the scorer's jersey number in the Scorer field. On mobile, the Assist field opens a text keyboard so you can enter `XX`.

On save it calls `GameSetScoreSheetKeeper()`, `GameSetHalftime()`, `GameSetStartingTeam()`, `SetGameComment(COMMENT_TYPE_GAME, ...)`, clears and re-adds timeouts and spirit stoppages, and replaces the point sequence with `GameRemoveAllScores()` plus `GameAddScore()` per point. An ongoing game updates the result with `GameUpdateResult()`; clearing the ongoing flag finalizes it with `GameSetResult()`, and so does saving points for a game that has not started (a paper sheet typed in afterwards). For a finished game the sheet never overwrites the result, because it may list only some points; when its last score differs from the result, the page warns and links to the result page.

### Scorekeeper

`scorekeeper/` (see `docs/scorekeeper.md`) enters one point at a time with `GameAddScoreEntry()`, advance the score with `GameUpdateResult()`, and finalize with `GameSetResult()`. Metadata has its own pages (`addofficial.php`, `addcomment.php`, `addhalftime.php`, `addtimeouts.php`, `addspirittimeouts.php`, `addfirstoffence.php`). Spirit scores are submitted in `spiritkeeper/` or the logged-in user pages, not here.

## Change history

Every mutation above also records a row in `uo_scoresheet_history`, and a bulk rewrite captures one restorable snapshot of the state it replaces. See `docs/scoresheet-history.md`.

## Parallel editing

The desktop save rewrites the whole sheet, so a sheet loaded before a scorekeeper entered a point would delete that point. To prevent this, `ScoresheetHistoryToken()` reads the game's highest `history_id` before any rendered state, and the form carries it in a hidden field. Reading it first means a change landing in between can only cause a spurious refusal, never a silent overwrite.

The token counts only changes the desktop sheet rewrites:

- `result`, `forfeit`, `goal`, `timeout`, `spirit_timeout`, `official`, `halftime`, `mixed_ratio`, `comment`, the starting-offence `gameevent`, `fixture` and `restore`
- `played`, except captain and spirit-captain updates, because the save resolves posted jersey numbers against the current roster
- `timer` start and reset, which also write `isongoing` and `hasstarted`

Other clock changes, `defense`, `mediaevent` and cap events are excluded: the sheet never writes them, and counting them would make a scorekeeper collide with their own work.

The comparison runs after the payload validates and before the save's own writes, which record their own history rows. A payload with no token is a conflict. On a mismatch the save is refused with the entries kept, and the refusal carries the compared token, so saving again deliberately overwrites exactly the changes the operator was warned about. A save refused over its own point validation keeps the older token.

This is a comparison, not a lock: a point entered between the check and the rewrite is lost, but recoverable from the snapshot the save takes first. `scorekeeper/` carries no token; its point entry appends, but its timeout pages still replace the list unchecked. With `DisableScoresheetHistory` on, the token never moves and saves are unchecked.

### Scorekeeping app API

The scorekeeping app API is a third writer of the whole sheet: `PUT /api/v1/games/{id}/game-data` replaces rosters, goals, timeouts, spirit stoppages, starting offence, halftime, official and the result in one transaction under the game row lock, guarded by a content-hash token (`If-Match`) instead of the history id. Its live routes write one goal, goal correction, timeout, spirit stoppage, score tap, roster, metadata change, clock change, game note or final result at a time, or delete the last goal, timeout or spirit stoppage, each in its own locked transaction and without the token, like Scorekeeper. A goal append reads the last goal with a locking read, so a concurrent Scorekeeper append waits for it or, if it took the number first, makes the API retry with the next one. Its writes record history rows, which move the desktop sheet's token, so an open desktop sheet sees an API change as a conflict. See `docs/api.md`.

The lock is taken only by the API. The desktop sheet and Scorekeeper do not take it, so a write from them that commits inside an API transaction's window (milliseconds) can be overwritten by the upload; the overwritten state is in the snapshot the upload takes first. The upload never writes the game note; only the separate note route does, for a user-scoped app token.

## Data notes

- `uo_goal.num` is the point order from 1. Older scorekeeper games, and games from the removed `mobile/` pages, may start at 0; a desktop save renumbers from 1. `uo_goal` also stores the running score after each point.
- `uo_gameevent` holds the starting offence and cap events. Caps use type `half_cap` or `time_cap` with the point cap in `info`, and are shown without a team.
- The game note is a `uo_comment` row with `type = COMMENT_TYPE_GAME` (4) and `id` = game id.
- Pool rules (halftime, point cap, time cap, timeouts) come from `uo_pool`; `hide_time_on_scoresheet` from `uo_season`.

## Replay views

`gameplay.php` is the full replay: result (`GameResult()`), team scoring leaders (`GameTeamScoreBorad()`), the goal list (`GameGoals()`), timeouts, spirit stoppages and events (`GameEvents()`), neutral cap markers, halftime markers, captain markers, and the game note (`GameCommentHtml(COMMENT_TYPE_GAME)`). Scoring-leader totals count one per assist and goal; Callahans are included in goals, not added again.

`scorekeeper/gameplay.php` shows a compact sequential replay of the same data and link to team scoring leaders.

### Scoring pairs

A pair earns one goal whenever one player assists the other. Each table lists the teammate who assisted more of those goals as Player A and the teammate who scored more as Player B. If the counts are equal, the lower player ID comes first. For example, four assists from Player A to Player B and three in the other direction give the pair seven goals. A goal counts only when both players participated for the scoring team in a completed game. Callahans and goals with a missing assist or scorer are excluded.

The team card lists the top 10 scoring pairs for the selected event below the roster, including players without profiles.

All-time rankings use player profiles and calculated player statistics from events the viewer can access. The Statistics page shows the top 100 overall and the top 30 for each combination of event type and division type. The club card uses the same teams for scoring pairs and scoring leaders. Both include all accessible events for that club, including the selected event.

The GP column counts completed games in which both players appear on the same team's game roster. It includes games where the pair did not score together and excludes forfeits. Statistics and club cards use archived events within the ranking's scope. Team cards use the team's game rosters in the selected event. The pair rankings are based on goals assisted between the players.

Calculating event statistics saves the connections for that event alongside the player statistics. Recalculating replaces them, and clearing event statistics removes them. Team cards continue to use the event scoresheets directly.

The latest event and team come from the most recent game in which either player assisted the other within that ranking. Games without a scheduled time use the event start time.

### All-time games played

The All-time games played tab on the Statistics page ranks players by games played across archived events the viewer can access. It shows the top 100 overall and the top 30 for each combination of event type and division type. Each table shows the earliest and latest recorded event and team within that table's scope, ordered by event start date.

## Hidden times

When `uo_season.hide_time_on_scoresheet` is on, the entry pages take no point times, timeouts or spirit stoppages (the flows store increasing synthetic times instead), and the replay views hide times. The point sequence is still kept.

## PDF scoresheets

`user/pdfscoresheet.php` prints blank field-use scoresheets from the schedule, rosters and team names, using `cust/<customization>/pdfscoresheet.php` with fallback to `cust/default/`. It does not render saved `uo_goal` data. See `docs/pdf-printing.md`.
