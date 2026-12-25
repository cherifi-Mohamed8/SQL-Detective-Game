<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// cases.php       every case with its statistics
// cases.php?id=5  one complete case for the edit form, answers included
require_method('GET');
$admin = require_admin();

if (isset($_GET['id'])) {
    $case = case_by_id(filter_var($_GET['id'], FILTER_VALIDATE_INT));
    send_json(['case' => [
        'id'            => $case['id'],
        'slug'          => $case['slug'],
        'mode'          => $case['mode'],
        'status'        => $case['status'],
        'title'         => $case['title'],
        'chapter'       => $case['chapter'] ?? '',
        'setting'       => $case['setting'],
        'historyNote'   => $case['history_note'] ?? '',
        'summary'       => $case['summary'],
        'story'         => $case['story'],
        'question'      => $case['question'],
        'difficulty'    => $case['difficulty'],
        'answerType'    => $case['answer_type'],
        'starterQuery'  => $case['starter_query'],
        'solutionQuery' => $case['solution_query'],
        'answers'       => array_values(case_answers($case['id'])),
        'hints'         => case_hints($case['id']),
    ]]);
}

$rows = fetch_all(
    'SELECT c.id, c.slug, c.mode, c.sort_order, c.title, c.difficulty, c.status, c.verified_at,
            COALESCE(a.opened, 0) AS opened, COALESCE(a.solved, 0) AS solved, a.hints
     FROM cases c
     LEFT JOIN (SELECT case_id, COUNT(*) AS opened, COUNT(solved_at) AS solved, AVG(hints_used) AS hints
                FROM attempts GROUP BY case_id) a ON a.case_id = c.id
     ORDER BY c.mode, c.sort_order, c.id',
);
send_json([
    'user'  => public_user($admin),
    'chapters' => chapter_list(),
    'cases' => array_map(static fn (array $row): array => [
        'id'           => $row['id'],
        'slug'         => $row['slug'],
        'number'       => case_number($row),
        'title'        => $row['title'],
        'mode'         => $row['mode'],
        'difficulty'   => $row['difficulty'],
        'status'       => $row['status'],
        'verified'     => $row['verified_at'] !== null,
        'opened'       => (int) $row['opened'],
        'solved'       => (int) $row['solved'],
        'averageHints' => $row['hints'] === null ? null : round((float) $row['hints'], 1),
    ], $rows),
]);
