<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/bootstrap.php';

require_method('GET');
$user = current_user();
$rank = $user === null ? null : user_rank($user);

$entry = static fn (int $rank, array $row): array => [
    'rank'        => $rank,
    'username'    => $row['username'],
    'score'       => (int) $row['score'],
    'solvedCount' => (int) $row['solved_count'],
];
$players = top_players();

// Multiplayer has its own ranking.
$record = $user === null ? null : fetch_one('SELECT rating, versus_played, versus_wins FROM users WHERE id = ?', [$user['id']]);
$versusRank = $user === null ? null : versus_rank($user, $record);
$versusEntry = static fn (int $rank, array $row): array => [
    'rank'     => $rank,
    'username' => $row['username'],
    'rating'   => $row['rating'],
    'played'   => $row['versus_played'],
    'wins'     => $row['versus_wins'],
];
$rivals = top_versus_players();

send_json([
    'user'    => public_user($user),
    'entries' => array_map(static fn (int $i, array $row): array => $entry($i + 1, $row), array_keys($players), $players),
    'me'      => $rank === null ? null : $entry($rank, $user),
    'versus'  => [
        'entries' => array_map(static fn (int $i, array $row): array => $versusEntry($i + 1, $row), array_keys($rivals), $rivals),
        'me'      => $versusRank === null ? null : $versusEntry($versusRank, $record + ['username' => $user['username']]),
    ],
]);
