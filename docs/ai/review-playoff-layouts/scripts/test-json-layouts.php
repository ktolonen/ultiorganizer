<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/lib/standings.functions.php';

$root = dirname(__DIR__, 4);
$base = json_decode(file_get_contents($root . '/cust/default/layouts/4_teams_2_rounds.json'), true);
$html = RenderPlayoffTemplate($base);
if (substr_count($html, '[placement 1]') !== 1 || !str_contains($html, '[game 2/2]')) {
    throw new RuntimeException('Four-team bracket lost placement or bronze-medal game.');
}
$base['moves'] = [[1, 3, 2, 4], [1, 2, 3, 4]];
if (!str_starts_with(RenderPlayoffTemplate($base), "<!-- corresponding moves:\n1 3 2 4\n1 2 3 4\n-->")) {
    throw new RuntimeException('Movement data did not reach the pool-generation comment contract.');
}

$comment = RenderPlayoffTemplate($base);
if (PlayoffTemplateMoves($comment, 2, 4)[0] !== ['1', '3', '2', '4']
    || PlayoffTemplateMoves($comment, 2, 5) !== []
    || PlayoffTemplateMoves(str_replace('1 2 3 4', '1 2 3 3', $comment), 2, 4) !== []
    || PlayoffTemplateMoves(str_replace('1 3 2 4', '1 3 2 4x', $comment), 2, 4) !== []) {
    throw new RuntimeException('Each movement row must contain every entrant position exactly once.');
}

$byeFive = json_decode(
    file_get_contents($root . '/cust/default/layouts/5_teams_2_rounds.json'),
    true,
    32,
    JSON_THROW_ON_ERROR,
);
if (!str_starts_with(RenderPlayoffTemplate($byeFive), "<!-- corresponding moves:\n1 5 2 3 4\n1 2 3 4 5\n-->")) {
    throw new RuntimeException('The first-place-bye layout must route the final entrants in slot order.');
}

define('CUSTOMIZATIONS', 'default');
$include_prefix = $root . '/';
$standard = PlayoffTemplate(5, 2);
$legacy = PlayoffTemplate(5, 2, '5_teams_2_rounds_legacy');
$layout = PlayoffLayout(5, 2, '', true);
$selected = PlayoffLayout(5, 2, '5_teams_2_rounds_top_seed_bye', true);
if ($standard !== RenderPlayoffTemplate($byeFive) || $layout['html'] !== $standard
    || $layout['moves'] !== $byeFive['moves'] || $selected['html'] !== $standard
    || $selected['moves'] !== $layout['moves'] || $layout['variant']['html'] !== $legacy
    || $layout['variant']['moves'] !== [[1, 3, 2, 4, 5], [1, 2, 3, 4, 5]]) {
    throw new RuntimeException('Default and named five-team layouts must use the top-seed bye, with the old drawing available for saved draws.');
}

// Finals were manually paired as 5 vs 1 and 2 vs 3, with slot 4 sitting out.
$teams = [];
foreach (range(1, 5) as $slot) {
    $teams[$slot] = ['team_id' => 100 + $slot, 'activerank' => $slot];
}
$sourceSlots = [1 => 1, 3 => 2, 2 => 3, 4 => 4, 5 => 5];
$fixtures = [
    ['hometeam' => 105, 'visitorteam' => 101, 'homescore' => 14, 'visitorscore' => 15],
    ['hometeam' => 102, 'visitorteam' => 103, 'homescore' => 15, 'visitorscore' => 7],
];
$resolve = static fn($games) => PlayoffFinalsFromFixtures($layout['moves'], $sourceSlots, $teams, $games);
$draw = $resolve(array_reverse($fixtures));
if ($draw['slots'] !== [1, 5, 3, 2, 4] || $draw['placements'] !== [1, 5, 2, 3, 4]
    || $resolve([$fixtures[0]]) !== null || $resolve([$fixtures[0], $fixtures[0]]) !== null) {
    throw new RuntimeException('Only a complete set of matching fixtures may override provisional ranks.');
}
$fixtures[0]['homescore'] = 16;
if ($resolve($fixtures)['placements'] !== [5, 1, 2, 3, 4]) {
    throw new RuntimeException('The home winner must place first even when drawn second.');
}
$fixtures[0]['hometeam'] = 104;
if ($resolve($fixtures) !== null) {
    throw new RuntimeException('An unrelated opponent must not select the historical draw.');
}

$tokens = [];
foreach ($byeFive['moves'][0] as $index => $source) {
    $tokens[] = PlayoffEntrantToken(1, $index + 1, $source);
}
if ($tokens !== ['[winner 1/1]', '[winner 1/3]', '[loser 1/1]', '[winner 1/2]', '[loser 1/2]']) {
    throw new RuntimeException('A reordered bye must not renumber other outcomes.');
}
$finals = array_map(static fn($row) => $row[1]['text'], $byeFive['rows']);
$entrants = array_values(array_filter($finals, static fn($text) => preg_match('/^\[(team|winner|loser) /', $text)));
$tokens[1] = '[team 5]';
if ($entrants !== $tokens) {
    throw new RuntimeException('The first-place-bye drawing must use the generated finals slot order.');
}

$nine = json_decode(file_get_contents($root . '/cust/default/layouts/9_teams_3_rounds.json'), true);
$placements = array_flip(array_combine(range(1, 9), $nine['moves'][2]));
$initial = PlayoffPairRanks(7, $placements, 0, 0, [7, 8]);
$upset = PlayoffPairRanks(7, $placements, 0, 1, $initial);
if ($placements[9] !== 8 || $initial !== [7, 9] || $upset !== [9, 7]
    || PlayoffPairRanks(7, $placements, 0, 1, $upset) !== $upset
    || PlayoffPairRanks(7, $placements, 1, 1, $upset) !== $upset
    || PlayoffPairRanks(7, $placements, 1, 0, $upset) !== $initial
    || PlayoffPairRanks(7, [], 0, 0, [8, 7]) !== [8, 7]) {
    throw new RuntimeException('Recalculation, a tie or a correction displaced the final-round bye.');
}

$archivedTeams = [
    ['Rank' => '1', 'activerank' => '2'],
    ['Rank' => '2', 'activerank' => '1'],
    ['Rank' => '3', 'activerank' => '3'],
    ['Rank' => '4', 'activerank' => '4'],
    ['Rank' => '6', 'activerank' => '6'],
];
$expectedRanks = [1, 2, 3, 4, 6];
if (PlayoffSlotsForDisplay($archivedTeams, [], 5) !== $expectedRanks
    || PlayoffSlotsForDisplay(array_slice($archivedTeams, 0, 3), [['torank' => '6']], 5) !== $expectedRanks
    || PlayoffPlacementRanksForDisplay($archivedTeams, 5) !== $expectedRanks) {
    throw new RuntimeException('Archived playoff displays must retain a nonconsecutive fifth slot and rank.');
}

$mutations = [
    'HTML injection' => static function (&$data): void {
        $data['rows'][0][0]['text'] = '<script>alert(1)</script>';
    },
    'CSS injection' => static function (&$data): void {
        $data['rows'][0][0]['borders'] = ['top;background:url(https://example.com)'];
    },
    'duplicate movement position' => static function (&$data): void {
        $data['moves'][0] = [1, 1, 3, 4];
    },
    'missing movement round' => static function (&$data): void {
        array_pop($data['moves']);
    },
    'missing game' => static function (&$data): void {
        foreach ($data['rows'] as &$row) {
            foreach ($row as &$cell) {
                if ($cell['text'] === '[game 1/1]') {
                    $cell['text'] = '';
                }
            }
        }
    },
    'out-of-range round' => static function (&$data): void {
        $data['rows'][0][0]['text'] = '[round 99]';
    },
    'duplicate placement' => static function (&$data): void {
        $data['rows'][1][0]['text'] = '[placement 1]';
    },
    'invalid columns' => static function (&$data): void {
        array_pop($data['rows'][0]);
    },
    'unknown version' => static function (&$data): void {
        $data['version'] = 2;
    },
];
foreach ($mutations as $name => $mutate) {
    $data = $base;
    $mutate($data);
    try {
        RenderPlayoffTemplate($data);
    } catch (InvalidArgumentException $exception) {
        continue;
    }
    throw new RuntimeException('Accepted invalid layout: ' . $name);
}
echo "JSON layout contract and " . count($mutations) . " invalid-layout cases passed.\n";
