<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Published single-player cases with the visitor's own progress, in one query.
require_method('GET');
$user = current_user();

$rows = fetch_all(
    "SELECT c.slug, c.sort_order, c.chapter, c.title, c.setting, c.summary, c.difficulty, c.points, c.table_count,
            a.id AS attempt_id, a.solved_at, a.score
     FROM cases c
     LEFT JOIN attempts a ON a.case_id = c.id AND a.user_id = ?
     WHERE c.mode = 'solo' AND c.status = 'published'
     ORDER BY c.sort_order, c.id",
    [$user['id'] ?? 0],
);

send_json([
    'user'     => public_user($user),
    'fields'   => field_list(),
    'chapters' => chapter_list(),
    'cases'    => array_map(static fn (array $row): array => [
        'slug'       => $row['slug'],
        'number'     => case_number($row),
        'chapter'    => $row['chapter'],
        'title'      => $row['title'],
        'setting'    => $row['setting'],
        'summary'    => $row['summary'],
        'difficulty' => $row['difficulty'],
        'points'     => (int) $row['points'],
        'tableCount' => (int) $row['table_count'],
        'progress'   => $row['solved_at'] !== null ? 'solved' : ($row['attempt_id'] !== null ? 'open' : 'new'),
        'score'      => $row['score'] === null ? null : (int) $row['score'],
    ], $rows),
]);
