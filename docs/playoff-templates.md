# Playoff templates

Data-only JSON bracket templates under `cust/<id>/layouts/` describe cells, connecting borders and team movements. The renderer generates HTML with placeholder tokens; templates contain no executable code or raw HTML. `poolstatus.php` fills them with team names, scores and final placements, and `GeneratePlayoffPools()` in `lib/pool.functions.php` reads an optional move-comment block to wire up the bracket flow.

## Visual designer

Open **Administration > Database > Playoff template designer**, or
`?view=plugins/playoff_designer` (superadmin access required). This plugin replaces
spreadsheet macros with an editor organized around games and advancement.

1. Load a bundled template, import a JSON template, or enter a team count and
   select **New template**. The creator uses the same round count as the pool
   generator. Each round has a game for every pair and a BYE for the last slot
   when the team count is odd.
2. Select a game to see its sources and connected paths. In the first round,
   teams are paired in their pool slot order. Set that order in the pool.
   For later rounds, choose a winner, loser, or BYE from the previous round.
   Selecting a source swaps it with the current assignment, so each outcome
   still feeds exactly one slot. Solid lines show winners and byes, and dashed
   lines show losers.
3. Select a placement to choose which final-round result determines it.
   Two-team playoffs use the only game's winner and loser as first and second
   place. Use **Undo** to revert up to 50 swaps. Scroll the diagram to see more
   rounds or games.
4. Download JSON. The creator generates the standings layout automatically for
   new or edited brackets. A loaded template downloaded without any routing
   changes retains its original layout.
5. Deploy the file under `cust/<customization>/layouts/<id>.json`. The ID can
   contain up to 30 characters, excluding the `.json` extension.
   Set the pool's playoff template to `<id>` without the extension, or use
   `<N>_teams_<R>_rounds.json` for automatic lookup. For supported generic
   filenames, run the layout checker. Verify `?view=poolstatus&pool=<id>` on
   desktop and mobile before using the template for an event.

The designer edits a draft in the browser and downloads a file for deployment.
It does not change tournament data or rewrite movement rules in pools that have
already been generated.

## JSON format

Version 1 has integer `teams` (2..128), integer `rounds` (1..8), `moves`, and
`rows`. Every row has exactly `rounds + 1` cells. A cell has `text` (one placeholder,
`BYE`, or an empty string), `borders` (a list of `top`, `right`, `bottom`, `left`),
`bold` (boolean), and `center` (boolean). Columns have equal widths.

`moves` is empty for standard movements, or contains exactly `rounds` arrays,
each a permutation of integers 1..teams. It has the same semantics as the legacy
move-comment block described below. The renderer emits that block for existing
pool-generation consumers, so their mapping and placeholder contracts stay the
same.

The bundled HTML layouts have been migrated to JSON, retaining their cells,
borders and movement permutations. JSON separates the bracket data from HTML
and avoids shipping the static HTML files that some hosting malware scanners
misclassify. Acceptance still depends on the hosting scanner; this is not a
guarantee that a particular signature will stop matching.

## File location and lookup

Templates live under `cust/<id>/layouts/` and are loaded through `PlayoffTemplate($teams, $rounds, $id = "")` in `lib/pool.functions.php`:

1. If `$id` is empty, it is built from the team and round count: `<N>_teams_<R>_rounds`.
2. The loader looks for `cust/<CUSTOMIZATIONS>/layouts/<id>.json` first and validates and renders it.
3. Legacy `<id>.html` is still supported in the same customization directory.
4. The same JSON-then-HTML lookup runs in `cust/default/layouts/` as fallback.
5. Invalid JSON is logged and skipped. If no usable template is present, the
   renderer falls back to a plain table per round and a list of placements.

A pool's `uo_pool.playoff_template` overrides the derived `$id`, pointing one bracket at a tournament-specific layout.

After assigning teams or initial moves, open **Edit pool** for the first
playoff round. The **Template** preview shows the resolved template ID and
bracket. Set **Special playoff template** before generating fixtures and
moves. Save and reopen the editor to refresh the preview. For generated
rounds, the preview uses the **Pool standings** layout, including historical
variants that match the saved moves or completed games.

Playoff generation orders directly seeded teams and incoming qualifiers by
their pool slots. **Manage moves** assigns each new playoff qualifier to the
first slot without a seeded team or an existing move. When a qualifier
advances, the team replaces its scheduling name in that slot.
Some sizes, such as ten teams, cannot use the default round splits. Supply a
matching template with movement rules before generating those brackets.

A JSON layout can name a sibling JSON layout in `historicalVariant`.
For display, the variant must have the same size and round count. The
renderer compares its advancement permutations with the saved moves in
destination slot order. If an older draw stores the same final opponents in
reverse order within a pair, the renderer displays them in template order.
Generation always uses the selected layout.

Some events changed the final opponents without updating the incoming
slots. When only the final round differs, the renderer can use the variant's
movement rules or those of an explicitly selected JSON layout if every
played pair matches those rules and every score gives a clear winner.
This fallback requires a completed pool with no outgoing moves, no event
placement role and all active ranks still equal to the incoming slots.
Both views then show the results and bye in the matching layout's placement order.
Stored fixtures, rankings and event standings remain unchanged.

Deleting a follower pool clears its link from the prior round. In the first
round's **Playoff games** page, **Generate all games** can restore missing
rounds or fixtures while keeping the games already created. This also handles
links left behind by earlier deletions.

If an archived follower link points to a missing pool, the views can use the
saved movements to recover a single next playoff pool in the same division.
Older slot sequences with gaps are rendered in slot order while keeping their
stored slot numbers and standings.

### Five-team playoff with a first-place bye

The default five-team template, `5_teams_2_rounds`, gives the top seed a
first-round bye. Earlier settings that name `5_teams_2_rounds_top_seed_bye`
resolve to the same bundled template. Before generating games, assign the
qualifiers to slots 1 through 5 in this order: **2nd, 4th, 3rd, 5th, 1st**.

| Round | Game 1 | Game 2 | Bye |
|---|---|---|---|
| Semifinals | 2nd vs 4th | 3rd vs 5th | 1st |
| Finals | Semifinal 1 winner vs the semifinal bye team | Semifinal 1 loser vs semifinal 2 winner | Semifinal 2 loser |

Both rounds pair slots 1 and 2, then slots 3 and 4. Slot 5 has a bye.
The finals decide first and second place in game 1 and third and fourth place
in game 2. The semifinal 2 loser finishes fifth. If the higher-placed team
wins every game, the playoff placements follow the qualifying-pool order.
Only the first, second and fourth qualifiers can win gold in this format.
Use it only when the competition rules specify those paths.

## File naming

The validator checks both `<N>_teams_<R>_rounds.json` and named variants
such as `<N>_teams_<R>_rounds_top_seed_bye.json`.

`N` is the number of teams in the master pool and `R` the number of rounds. `R` must match `GeneratePlayoffPools()`: start with `roundsToWin = (N + 1) / 2` and halve until below one, counting iterations (`N = 6` is hard-coded to `roundsToWin = 4`). The validator warns on a mismatch.

## Placeholder grammar

Each cell in the table can carry one placeholder. The renderer recognises the following tokens and replaces them via `str_replace`:

| Token | Where it appears | What the renderer fills |
|---|---|---|
| `[round R]` | header row | localised round name (`Finals`, `Semifinals`, `Quarterfinals`, or `Round R`) |
| `[placement]` | header row | localised "Placement" header |
| `[team N]` | round 1 column | the team at master-pool seed `N` |
| `[game R/G]` | round R column | a hyperlink to the scoresheet, the live or final score, or a fallback placeholder when the game is scheduled but not played |
| `[winner R/G]` | round R+1 column | the team in pool R+1 whose `fromplacing` is odd (came from a "winner" position in pool R) |
| `[loser R/G]` | round R+1 column | the team in pool R+1 whose `fromplacing` is even (came from a "loser" position in pool R) |
| `[placement P]` | placement column | the team that ends up in final position `P` |

In `R/G`, `R` is the 1-based round (at most `rounds`) and `G` the 1-based game within it, unique per round. `[winner R/G]` and `[loser R/G]` refer to the matching `[game R/G]`. The header has `R + 1` columns: one per round plus placement.

## Bracket lines

There is no SVG, canvas, or extra widget. The bracket lines you see in the rendered template are CSS borders (`border-top`, `border-right`, `border-bottom`, `border-left`) on individual `<td>` cells. A typical "team A — game — team B — spacer" pattern uses four rows:

1. Team A cell with `border-bottom`.
2. Game cell with `border-right; border-top` plus `font-weight:bold; text-align:center; vertical-align:middle`.
3. Team B cell with `border-right; border-bottom`.
4. Spacer cell with `border-top` to close the elbow.

The cell right of a game uses `border-left` plus a top or bottom border to lead into the next round. When a placeholder moves, update the borders on its row and the rows around it by hand.

Cell widths in a row sum to 100% and use period decimals (`33.3333333333333%`); comma decimals are invalid CSS and get dropped.

## The move-comment block

The JSON renderer generates a comment from `moves`. Legacy HTML templates may open with a comment that tells `GeneratePlayoffPools()` how to move teams between pools and how to map the final pool's standings to event placements:

```
<!--  corresponding moves:
1 3 5 7 9 11 13 15 2 4 6 8 10 12 14 16
1 3 5 7 2 4 6 8 9 11 13 15 10 12 14 16
1 3 2 4 5 7 6 8 9 11 10 12 13 15 14 16
1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16
-->
```

The comment must come first in the file (any whitespace between `<!--` and `corresponding moves:`). It has exactly `R` non-empty lines, each a permutation of `1..N`. Line `k` maps round-`k` standings into round-`k+1` slots: its `j`-th entry is the standing position that fills slot `j`. In line 1 above, slot 1 comes from position 1, slot 2 from position 3, slot 9 from position 2. The last line maps the final pool's standings to event placements.

A valid block drives the `PoolAddMove(...)` calls and, from its last line, `AddSpecialRankingRule(...)`. Without a valid block the generator uses the standard pair-off, which cannot express crossings such as 6-team or odd-team placement brackets; a template that depends on a specific mapping must ship the block, or its `[winner R/G]` / `[loser R/G]` tokens land on the wrong teams.

## Rendering pipeline

The pool page and all three embedded views call `PlayoffBracket()` to
resolve the rounds, drawing, entrants, moves and final placement ranks.
The display position determines the game cell. If the first team in a
pair played as the visitor, both views reverse the score to match the
drawing. `PlayoffEntrantToken()`
uses the source placing to find the winner or loser cell even when the
destination order changes. An odd last source is the bye.

The pool page adds links, game labels and a schedule. The external pages
use `EmbeddedPlayoffTree()` for compact scores, flags and placements.

## Pool generation

`GeneratePlayoffPools($poolId, $generate = true)` materialises a bracket into `uo_pool` rows and `uo_moveteams` entries: it reads the master pool's teams by `uo_team_pool.rank`, computes `R` (see "File naming"), loads the template, creates a follower pool per round with the parsed or standard moves, and marks the last one `placementpool = 1` for the placement walk in `lib/series.functions.php` and `TeamSeriesStanding()`. With `$generate = false` it returns the descriptors without writing, for previews.

## BYE handling

With an odd team count, the last slot has no opponent. The saved move from the last result position identifies the bye in the next round, such as `[winner 1/3]` in a five-team bracket.

Templates handle byes in two ways:

- **Carry-over only.** Templates for 3, 5, and 7 teams place the bye team's `[team N]` token directly into a column or rely on `[winner 1/⌈N/2⌉]` substitution to label the round-2 slot. They contain no `BYE` literal and no `[game R/G]` for the bye pair.
- **Visible BYE marker.** The 9-team template uses an explicit `BYE` literal in cells where the bye team's "opponent" would sit, and reserves slots in pool 2 and pool 3 for the bye carry-over. Cells that pair an actual team with `BYE` must not contain a `[game R/G]` token, because no game is generated for the pair and `str_replace` cannot fill the cell with a real score.

Older five-team draws paired the two semifinal winners for gold and the two
semifinal losers for bronze. Their original fifth-place bye is preserved in
the historical layout when the saved fixtures or advancement match it.

The validator allows `[winner R/⌈N/2⌉]` to exist without a matching `[game R/⌈N/2⌉]` in odd-team templates: the renderer uses the same source position rule as for game winners.

## Validator

`docs/ai/review-playoff-layouts/scripts/check-playoff-layouts.php` checks JSON and legacy HTML layouts. JSON first passes the runtime validator and is rendered into the same placeholder contract. The checker then checks:

- file name vs declared `[round R]` and `[placement]` headers
- coverage of `[team 1..N]` and `[placement 1..N]`
- uniqueness and round-bounded numbering of `[game R/G]`
- every `[winner R/G]` and `[loser R/G]` references an existing `[game R/G]`, with the bye-pseudo-winner allowance for odd `N`
- valid CSS percentage widths (no comma decimals)
- per-row td count of `R + 1` and width sum near 100 percent
- well-formed move-comment block with exactly `R` permutation lines

Run `php docs/ai/review-playoff-layouts/scripts/test-json-layouts.php` for the JSON renderer contract and invalid-input regression checks.

Run the layout checker with `--odd` to focus on odd-team templates, `--file=` for a single file, and `-v` for informational notes such as the bye carry-over annotation.

To verify that the fixtures and placements follow qualifying order, play
through a disposable bracket using the qualifying-order replay in
`docs/ai/review-playoff-layouts/SKILL.md`.

## Related files

- `lib/pool.functions.php`: `PlayoffTemplate()` (template lookup) and `GeneratePlayoffPools()` (pool generation, move-comment parsing, special vs standard moves).
- `poolstatus.php`: main page that consumes the placeholder grammar; canonical reference for substitution behaviour.
- `ext/poolstatus.php`, `ext/eventpools.php`, `ext/countrystatus.php`: alternative entry points that share the placeholder contract.
- `cust/default/layouts/`: ships the canonical JSON templates.
- `plugins/playoff_designer.php`: self-contained visual editor, including its CSS and JavaScript.
- `lib/pool.functions.php`: shared JSON validation and rendering.
- `docs/ai/review-playoff-layouts/SKILL.md`: read-only review skill, with the bundled validator under `scripts/`.
