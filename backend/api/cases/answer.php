<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

const WRONG_ANSWERS_PER_MINUTE = 5;

require_method('POST');
$body = json_body();
$user = require_user();
$case = published_case(text_field($body, 'slug'));
$answer = text_field($body, 'answer');

$normalized = normalize_answer($case['answer_type'], $answer);
if ($normalized === null) {
    // A malformed answer is explained and costs nothing.
    throw new ApiError(422, 'invalid_answer', match ($case['answer_type']) {
        'integer' => 'This answer should be a whole number, such as 42.',
        'decimal' => 'This answer should be a number, such as 3.5.',
        'date'    => 'This answer should be a date written as YYYY-MM-DD.',
        default   => 'Write an answer first, up to 200 characters.',
    });
}

$result = transaction(function () use ($user, $case, $answer, $normalized): array {
    $attempt = locked_attempt((int) $user['id'], (int) $case['id']);
    if ($attempt['solved_at'] !== null) {
        throw new ApiError(409, 'already_solved', 'You already solved this case.');
    }
    $recentWrong = (int) query(
        'SELECT COUNT(*) FROM submissions
         WHERE attempt_id = ? AND is_correct = 0 AND created_at > NOW(3) - INTERVAL 60 SECOND',
        [$attempt['id']],
    )->fetchColumn();
    if ($recentWrong >= WRONG_ANSWERS_PER_MINUTE) {
        throw new ApiError(429, 'too_many_answers', 'That is a lot of guesses. Wait a minute and check the evidence again.');
    }

    $correct = answer_is_correct((int) $case['id'], $normalized);
    // The database clock is the only clock, for both the submission and the solve.
    $now = query('SELECT NOW(3)')->fetchColumn();
    query(
        'INSERT INTO submissions (attempt_id, answer, is_correct, created_at) VALUES (?, ?, ?, ?)',
        [$attempt['id'], $answer, (int) $correct, $now],
    );

    if ($correct) {
        $attempt['solved_at'] = $now;
        $attempt['score'] = case_score($case, (int) $attempt['hints_used'], (int) $attempt['wrong_count']);
        query('UPDATE attempts SET solved_at = ?, score = ? WHERE id = ?', [$now, $attempt['score'], $attempt['id']]);
        refresh_user_totals((int) $user['id']);
    } elseif (!is_tutorial($case)) { // mistakes are part of learning
        $attempt['wrong_count']++;
        query('UPDATE attempts SET wrong_count = ? WHERE id = ?', [$attempt['wrong_count'], $attempt['id']]);
    }
    return ['correct' => $correct, 'attempt' => attempt_state($attempt, $case)]
        + ($correct ? closing_details($case) : []);
});
send_json($result);
