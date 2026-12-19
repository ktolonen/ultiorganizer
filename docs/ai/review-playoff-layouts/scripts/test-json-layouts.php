<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/lib/pool.functions.php';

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

$legacyFive = json_decode(
    file_get_contents($root . '/cust/default/layouts/5_teams_2_rounds_top_seed_bye.json'),
    true,
    32,
    JSON_THROW_ON_ERROR,
);
if (!str_starts_with(RenderPlayoffTemplate($legacyFive), "<!-- corresponding moves:\n1 5 3 2 4\n1 2 3 4 5\n-->")) {
    throw new RuntimeException('The first-place-bye layout must route the bye to game 1.');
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
