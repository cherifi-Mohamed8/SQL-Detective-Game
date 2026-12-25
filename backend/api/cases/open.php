<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Start or resume a case. A visitor without a session becomes a guest here.
require_method('POST');
$case = published_case(text_field(json_body(), 'slug'));
$user = user_or_new_guest();

query('INSERT IGNORE INTO attempts (user_id, case_id) VALUES (?, ?)', [$user['id'], $case['id']]);
$attempt = fetch_one(
    'SELECT solved_at, hints_used, wrong_count, steps_done, score FROM attempts WHERE user_id = ? AND case_id = ?',
    [$user['id'], $case['id']],
);
// Only hints the player already paid for leave the server.
$hints = fetch_all(
    'SELECT body FROM case_hints WHERE case_id = ? AND position <= ? ORDER BY position',
    [$case['id'], $attempt['hints_used']],
);
$steps = fetch_all(
    'SELECT title, body, example, task, solution, needs, ordered FROM case_steps WHERE case_id = ? ORDER BY position',
    [$case['id']],
);

send_json([
    'user' => public_user($user),
    'case' => [
        'slug'         => $case['slug'],
        'number'       => case_number($case),
        'title'        => $case['title'],
        'setting'      => $case['setting'],
        'tutorial'     => is_tutorial($case),
        'field'        => field_of($case['chapter']),
        'story'        => $case['story'],
        'question'     => $case['question'],
        'difficulty'   => $case['difficulty'],
        'answerType'   => $case['answer_type'],
        'points'       => (int) $case['points'],
        'starterQuery' => $case['starter_query'],
        'hintCount'    => (int) $case['hint_count'],
    ],
    'attempt' => attempt_state($attempt, $case),
    'hints'   => array_column($hints, 'body'),
    // The steps give no points, so the browser may check them itself.
    'steps'   => array_map(static fn (array $step): array => [
        'needs'   => array_values(array_filter(explode(',', $step['needs']))),
        'ordered' => (bool) $step['ordered'],
    ] + $step, $steps),
    'stepsDone' => (int) $attempt['steps_done'],
] + ($attempt['solved_at'] === null ? [] : closing_details($case)));
