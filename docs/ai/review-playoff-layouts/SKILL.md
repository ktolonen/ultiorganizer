---
name: review-playoff-layouts
description: Review Ultiorganizer playoff bracket layouts and replay qualifying order in a disposable event. Use after adding or changing a playoff template, the `PlayoffTemplate()` placeholder contract, or the `GeneratePlayoffPools()` move-comment parser. Run the bundled checker first, then report findings without editing the reviewed files.
metadata:
  short-description: Review playoff layouts and replay qualifying order
---

# Review Playoff Layouts

Review Ultiorganizer playoff bracket layouts without editing files.

Always read this reference first:

- `docs/playoff-templates.md` (template grammar, move-comment block, BYE handling)
- `lib/pool.functions.php` `PlayoffTemplate()` and `GeneratePlayoffPools()`
- `poolstatus.php`, `ext/poolstatus.php`, `ext/eventpools.php`, `ext/countrystatus.php` for the placeholder substitution contract

## Purpose

Use this skill for read-only review of:

- placeholder coverage and consistency in `cust/*/layouts/<N>_teams_<R>_rounds.{json,html}`
- CSS percentage widths and per-row column structure in those templates
- move-comment data, when present, against the renderer's permutation contract
- file naming versus declared rounds and the default-mode round-count formula
- whether generated fixtures, advancement, and placements follow the intended qualifying order

This skill reports findings only. It must not apply fixes.

Run this skill as a final review step after adding or changing a playoff bracket template, the placeholder contract that consumes it, or the move-comment parser.

## Review scope

Start with user-modified content in the current worktree.

Use repo state to identify the first review scope:

- `git status --short`
- `git diff --name-only`
- `git diff --cached --name-only`

Prioritize changed `cust/*/layouts/*.{json,html}` files first, then the `PlayoffTemplate()` callers and `GeneratePlayoffPools()` if those changed.

## Checker workflow

Run the bundled checker before manual review:

- `php docs/ai/review-playoff-layouts/scripts/check-playoff-layouts.php`

Limit to changed files when the change scope is small:

- `php docs/ai/review-playoff-layouts/scripts/check-playoff-layouts.php --file=cust/default/layouts/6_teams_3_rounds.json`

Limit to odd-team templates when reviewing odd-N work:

- `php docs/ai/review-playoff-layouts/scripts/check-playoff-layouts.php --odd`

Pass `-v` for the informational notes that explain odd-team bye wiring and similar context.

The checker enforces these rules:

- file name `<N>_teams_<R>_rounds[_variant].json` (or legacy `.html`) matches the declared `[round 1..R]` headers and the `[placement]` header
- `[team 1..N]` and `[placement 1..N]` are present, each `[placement N]` exactly once
- each `[game R/G]` token appears exactly once and stays inside `1..R`
- every `[winner R/G]` and `[loser R/G]` references an existing `[game R/G]`, with an explicit allowance for the odd-N bye pseudo-winner at `[winner 1/⌈N/2⌉]`
- CSS `width:` values are valid percentages (no comma decimal locale)
- per row, td widths sum to 100 percent within a small tolerance and the count matches `R + 1` columns
- when present, the `<!--  corresponding moves: ... -->` block has exactly `R` non-empty lines and each line is a permutation of `1..N`
- the filename's round count matches the default-mode formula in `GeneratePlayoffPools()`: `roundsToWin = (N+1)/2`, halved until below one

## Manual review rules

After the checker output, inspect each flagged template and the surrounding contract for issues the static rules may miss:

- bracket lines drawn by `border-left/right/top/bottom` should still connect a game cell to its two team cells and onward to the next round; when a placeholder moves, check the borders on the same row and on the rows above and below
- the placement column should still feed `[placement 1..N]` from the round whose game produces them
- odd-team templates rely on either the renderer's `is_odd($teams)` fallback (no move comment) or a `<!--  corresponding moves:` block; if a template adds or removes the comment block, verify both the visual bracket and the move-comment lines
- when `PlayoffTemplate()` callers change, confirm that the `str_replace` keys still match the placeholder grammar `\[(round|team|game|winner|loser|placement)(?:\s+(\d+)(?:\/(\d+))?)?\]`
- when `GeneratePlayoffPools()` changes, re-run the checker on every layout under `cust/*/layouts/` so a regression in the move-comment parser surfaces against the live data

For archived draws, start with the recorded fixtures. Account for each
scored fixture in both views, checking both opponents and score orientation.
Report unmatched fixtures even when no pair of adjacent slots matches them.
Check that the bye and placements agree with the games actually played.

## Qualifying-order replay

The static checker verifies the template's structure. Use a disposable local
event to verify which teams occupy the cells during play.

1. Label the fixture teams by their qualifying places (for example, Team 1
   finished first in the qualifying pool). Record the qualifying place that
   fills each incoming pool slot. Test the order requested or stored for the
   event. A qualifying place and the slot it fills can differ.
2. If the template has no specified incoming order, derive a reference order
   by working backwards from placements 1 through N. Invert the final
   placement mapping, then invert each inter-round slot mapping. In each
   round's standings, positions 1 and 2 are the first game's winner and loser,
   positions 3 and 4 are the second game's winner and loser, and the last
   position of an odd-sized bracket is its bye. Check that the intended
   winner in each pair has the higher qualifying place (lower number).
   For a layout with empty `moves`, use the moves generated by the app.
   Record the resulting reference order. It does not validate any other
   incoming order already configured for an event.
3. Generate the round pools and fixtures through the app. Before entering
   results, compare the actual matchups and bye with the template and its
   intended rules. Treat a bye as advancement with no game to score.
4. Save results one at a time through the normal score-entry flow. Give the
   higher qualifier the win in every game. After each save, compare the
   displayed score, advancing teams, bye, and known placements with the
   fixtures and move rules. Wait for the configured GET cache to expire or
   disable it in the disposable event's installation. Check
   `?view=poolstatus&pool=<id>` and the relevant `ext/` views if they render the
   layout. A successful replay finishes in qualifying order.
5. Report the incoming order and distinguish fixture or advancement errors
   from display errors. Include the result or round where a discrepancy
   first appears. For layout changes, verify the rendered tree on desktop
   and mobile using `docs/ai/screenshot-verify/SKILL.md`.

Treat the checker output categories as the primary review buckets:

- `Errors`: missing or duplicated placeholders, orphan winner/loser tokens, invalid CSS widths, malformed move-comment data
- `Warnings`: row width totals off by tolerance, non-contiguous game numbers, odd-team templates without a move-comment block, filename round count differing from the default formula

## Output

Report findings only.

Each finding should include:

- file path
- line reference when available
- checker rule or manual review category
- the problematic placeholder, width, or move-comment entry
- a short explanation of the contract being violated

Keep the review concise and actionable. Do not produce patches by default.
