<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/bootstrap.php';

// The visitor's own score and cases. Works for guests too.
require_method('GET');
$user = require_user();

$rows = fetch_all(
    'SELECT c.slug, c.title, c.points, c.status, c.mode,
            a.started_at, a.solved_at, a.hints_used, a.wrong_count, a.score
     FROM attempts a
     JOIN cases c ON c.id = a.case_id
     WHERE a.user_id = ?
     ORDER BY COALESCE(a.solved_at, a.started_at) DESC',
    [$user['id']],
);
$account = fetch_one('SELECT email, email_verified_at FROM users WHERE id = ?', [$user['id']]);
$iso = static fn (?string $time): ?string => $time === null ? null : str_replace(' ', 'T', $time) . 'Z';

send_json([
    'user'           => public_user($user),
    // Only sent to its owner, to ask for the confirmation.
    'unconfirmedEmail' => $account['email_verified_at'] === null ? $account['email'] : null,
    'versus'         => versus_summary($user) + ['matches' => recent_matches((int) $user['id'], 5)],
    'rank'           => user_rank($user),
    'publishedCount' => (int) query("SELECT COUNT(*) FROM cases WHERE mode = 'solo' AND status = 'published'")->fetchColumn(),
    'cases'          => array_map(static fn (array $row): array => attempt_state($row, (int) $row['points']) + [
        'slug'      => $row['slug'],
        'title'     => $row['title'],
        'points'    => (int) $row['points'],
        'available' => $row['status'] === 'published' && $row['mode'] === 'solo',
        'startedAt' => $iso($row['started_at']),
        'solvedAt'  => $iso($row['solved_at']),
    ], $rows),
]);
