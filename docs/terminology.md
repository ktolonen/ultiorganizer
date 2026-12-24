# Ultiorganizer Terminology Reference

Preferred wording for Ultiorganizer docs, specs, commit messages, review comments and new UI text. Canonical terms follow WFDF rules spelling. Existing code, API, database, translation and UI names are listed as aliases; this document does not require renaming them. Abbreviations are for narrow tables only, not prose.

## Canonical Terms

| Preferred term | Meaning in Ultiorganizer | Notes |
| --- | --- | --- |
| Event | User-facing competition scope. | In code and database context, this is usually a `season`. |
| Division | Competition category within an event. | In code and database context, this is usually a `series`. |
| Pool | Group or stage inside a division. | Pools are used for scheduling, standings, and game grouping. |
| Playoff | Pool type whose games follow a bracket, stored as pool type `2`. | Prefer `playoff`, not `play-off` or `play off`. |
| Team | Competitive team in a game, pool, or division. | |
| Standings | Generic team order or standings report when the scope is clear from context. | Prefer a more specific term in navigation when the page is pool-scoped or final-order scoped. |
| Pool standings | Current or resolved team order inside one or more pools. | Use for pool tables, pool-status pages, and admin pool-standing review. |
| Final standings | Event or division finishing order after the competition path is complete. | Use for public final-order views and admin final-standing overrides. |
| Roster | List of players for a team or for a game-specific played roster. | The detailed scoresheet uses a game-specific played roster. |
| Game | Scheduled contest between two teams. | Main aggregate state lives on `uo_game`. |
| Result | Aggregate game state expressed as the home and away score. | Use for current or final game result. |
| Forfeit | A completed game where one or both teams did not play, recorded in `uo_game.forfeit` (`1` home forfeited, `2` away forfeited, `3` both forfeited). | Keep the score at `0-0`; the forfeit awards the win/loss (both lose on a double forfeit) without affecting goal difference, except in Swiss-draw pools. See `docs/ranking.md`. |
| Score | Numeric side of a result. | Use for aggregate score values such as home score and away score. |
| Point | One scoring sequence in the detailed scoresheet flow. | In practice, detailed point data is stored as goal rows. |
| Goal | Recorded scoring event in a game. | Detailed goal rows live in `uo_goal`. |
| Assist | Final pass credited on a goal. | |
| Scorer | Player credited with a goal. | |
| Callahan | Goal scored by a defender who catches the opponents' throw in the end zone they are attacking. | |
| Callahan goal | User-facing label for a goal recorded as a Callahan. | Prefer `Callahan goal` over `Callahan-goal` in new UI text and docs. |
| Timeout | Ordinary timeout recorded during a game. | |
| Spirit stoppage | Spirit-specific stoppage recorded separately from ordinary timeouts. | Prefer this over `Spirit timeout` in new UI text and docs. |
| Halftime | Halftime marker or halftime end time for a game. | Prefer `halftime`, not `half-time`. |
| Offence | Starting possession or offence-based gameplay/stat concept. | Prefer `offence`, not `offense`, in new docs. |
| Turnover | Recorded possession change in gameplay data. | |
| Defence | Recorded defensive play/stat tracked through the defence sheet and defence stats. | Prefer `defence`, not `defense`, in new docs. |
| Defence leaders | Ranked list of players by defensive stats for a team, pool, division, or event. | Counterpart of `Scoring leaders`. |
| Scoring leaders | Ranked list of players by assists, goals, and totals for a game, team, pool, division, or event. | Do not call it `Scoreboard`; in English that means the game score shown on a screen, which is the `Score display`. |
| Scoring pairs | Two teammates ranked by goals for which one assisted the other. | Count each goal once and combine both directions. |
| Score display | Public full-screen app showing one game's live score at the field. | Lives under `scoredisplay/`. |
| Scoresheet | Detailed game record combining roster, goals, timeouts, note, scorekeeper, and related metadata. | In Ultiorganizer this is a concept, not a single table. |
| Gameplay | Replay or view of saved game goals and events. | Used by gameplay pages and API responses. |
| Game event | Recorded non-goal gameplay marker. | Includes turnovers, offence markers, timeouts, spirit stoppages, and media-linked events. |
| Game note | Free-text note attached to a game. | Stored through comment helpers. |
| Scorekeeper | Name of the person keeping the scoresheet for a game, stored with the game. | Renamed from `Game official`: scorekeepers track score and time, they do not make rulings. |
| Team captain | Player marked as team captain in a game-specific played roster. | Prefer this user-facing label when team-captain and spirit-captain roles appear together. |
| Captain | Player marked as team captain in a game-specific played roster. | Use this as the compatibility term for existing `captain` fields and helpers. |
| Spirit captain | Player marked as spirit captain in a game-specific played roster. | |
| Spirit score | Spirit scoring submission and total for a game. | Current UI often says `Spirit points`. |
| Spirit score average | User-facing average label for spirit summaries and table headings. | Prefer this over `Spirit avg` or `Spirit points average` in new UI text and docs. |
| Spirit of the Game (SOTG) | Principle of sportsmanship and fair play that governs Ultimate; teams rate each other on it through spirit scores. | |
| Log in | User-facing action to authenticate into the system. | Prefer the verb form `Log in` for buttons, links, and headings. |
| Log out | User-facing action to end the current session. | Prefer the verb form `Log out` for buttons, links, and headings. |
| Winning score | Goals required to win under pool or format settings. | Repo fields also use `winningscore`. |
| Point cap | Score at which a capped game ends, set in pool or format settings. | Repo fields also use `scorecap`. |
| Time cap | Time-cap setting used by pool or format settings. | Repo fields also use `timecap`. |

## Aliases and Legacy Terms

These terms are recognized in the current repository. They are not the preferred wording for new documentation unless there is a reason to mirror existing runtime names exactly.

| Preferred term | Current aliases in repo | Notes |
| --- | --- | --- |
| Event | `season`, `Current event`, `Select event` | Use `event` in user-facing docs; expect `season` in code and DB context. |
| Division | `series`, `series_id`, `seriesname` | This is the main legacy/internal naming mismatch in the repo. |
| Final standings | `Placements`, `Final placements` | `Placements` remains a valid technical concept for individual positions, placement games, placement brackets, and placement pools. |
| Result | `homescore`, `visitorscore`, `final score`, `current score` | Use `result` for the aggregate state of a game. |
| Goal | `done`, `goals`, `ishomegoal` | `done` appears in stat queries and internal result rows. |
| Assist | `fedin`, `pass` | `pass` appears in legacy score-entry forms; `fedin` appears in stats helpers and API normalization. |
| Scorer | `goal`, `scorer` | Legacy score-entry forms use `goal` as the scorer input field name. |
| Callahan | `iscallahan` | `iscallahan` is the stored flag. |
| Callahan goal | `Callahan-goal` | Prefer the spaced form in new user-facing text. |
| Offence | `offense`, `First offense`, `starting on offense`, `offence_points`, `time_on_offence`, `goals_from_offence` | Use WFDF spelling in new docs, but recognize existing alternate spellings and field names. |
| Timeout | `time-out`, `timeouts`, `timeout` | Event rows use `timeout` as the type string. |
| Spirit stoppage | `spirit_timeout`, `Spirit timeout`, `Spirit timeouts` | `spirit_timeout` remains the event type string and legacy/internal name. |
| Scoresheet | `Game scoresheet`, `fill in scoresheet` | The repo uses both generic and page-specific scoresheet labels. |
| Gameplay | `gameplay.php`, `gameplay` endpoint | Refers to saved game replay, not general game theory. |
| Game event | `uo_gameevent`, `GameEvents()` | Also used indirectly through replay views and API event arrays. |
| Game note | `comment`, `COMMENT_TYPE_GAME`, `Game comment` | Comment storage names are broader than the preferred user-facing term. |
| Scorekeeper | `official`, `Game official`, `Game official(s)` | Storage field is still `official`; the user-facing label is `Scorekeeper(s)`. |
| Team captain | `captain`, `Captain` | Existing runtime names and helpers often shorten this to `captain`. |
| Spirit captain | `spirit_captain` | `spirit_captain` is the stored flag and API role name. |
| Spirit score | `Spirit points` | Current UI often says `Spirit points`; use `Spirit score` in new docs when discussing the concept. |
| Spirit score average | `Spirit avg`, `Spirit points average`, `Spirit points average per category` | Prefer `Spirit score average` or `Spirit score avg.` in new user-facing text. |
| Defence | `defense`, `Defense`, `uo_defense`, `Defense sheet`, `deftotal` | Use WFDF spelling in new docs, but recognize existing alternate spellings and internal names. |
| Scoring leaders | `Scoreboard`, `scorestatus`, `ScoreBoard` helpers | Code, view names, and helpers keep `scoreboard`; use `Scoring leaders` in user-facing text. |
| Defence leaders | `Defence board`, `Defenseboard`, `defensestatus`, `DefenseBoard` helpers | Code, view names, and helpers keep `defenseboard`; use `Defence leaders` in user-facing text. |
| Log in | `Login` | `Login` is correct as a noun or modifier (`Login page`); use `Log in` for the action. |
| Log out | `Logout` | `Logout` is correct as a noun or modifier; use `Log out` for the action. |

## Abbreviations for Narrow Tables

Use these only when space is constrained, such as statistics tables, standings tables, exports, or compact scoring-leader lists.

| Full term | Approved short form | Notes |
| --- | --- | --- |
| Total | `Tot.` | Default short form for total columns. |
| Goals | `G` | Use only when the table context is clearly goal-based. |
| Assists | `A` | Use only when the table context is clearly player stats. |
| Assists from A to B | `A → B` | Player A assisted a goal by Player B. Reverse the arrow labels for assists from B to A. |
| Callahans | `Call.` | Prefer this over a single-letter shorthand. |
| Games played | `GP` | Prefer `GP` over `G` to avoid confusion with goals. |
| Points | `Pts` | Count of points played, for example in the prescribed-ratio breakdown. |
| Wins | `W` | Standings and results tables. |
| Losses | `L` | Standings and results tables. |
| Draws | `D` | Standings tables only; the `W`/`D`/`L` sequence disambiguates it from Defence. |
| Goals for | `GF` | Standings and results tables. |
| Goals against | `GA` | Standings and results tables. |
| Goal difference | `GD` | Goals for minus goals against, in standings tables. |
| Average | `Avg.` | |
| Goals for average | `GF Avg.` | Prefer this over `GF/game` in new narrow-table labels. |
| Goals against average | `GA Avg.` | Prefer this over `GA/game` in new narrow-table labels. |
| Timeouts | `TO` | Use in compact stat or summary tables only. |
| Spirit stoppage | `STO` | Existing repo shorthand; prefer the full term when space allows. |
| Defence | `D` | Use only when the table is explicitly about defensive stats. In standings tables `D` instead means Draws (see above); rely on column context to disambiguate. |
| Defence average | `Defence avg.` | Prefer this over `Def. avg.` in new narrow-table labels. |
| Spirit score average | `Spirit score avg.` | Prefer this over `Spirit avg` in new narrow-table labels. |
| Spirit of the Game | `SOTG` | Existing standard abbreviation. |
| Disqualified | `DQ` | Use in compact standings or rank cells; prefer the full term in explanatory text. |
| Team captain | `C` | Use only in constrained roster or gameplay views where the captain context is explicit. |
| Spirit captain | `SC` | Use only in constrained roster or gameplay views where the captain context is explicit. |

These abbreviations are language-neutral literals: they are **not** translated and read the same in every locale. When a table uses them, explain them with a localized legend rather than translating the column headers. Standings and statistics tables build that legend from the shared `ColumnAbbr()` registry and `ColumnLegend()` helper in `lib/common.functions.php`, which reuse the existing full-term translations for the explanation. For abbreviations that are not column-registry entries (for example spirit categories), pass explicit `[abbreviation => explanation]` pairs to `TableLegend()`.

## Review Rules

- Recognize listed aliases in existing code and docs without treating them as errors.
- `goal` is a recorded scoring event; `score` is the numeric state inside a result.
- Prefer `division` over `series` and `event` over user-facing `season`, except when describing code or schema.
- Do not invent new abbreviations in prose.
