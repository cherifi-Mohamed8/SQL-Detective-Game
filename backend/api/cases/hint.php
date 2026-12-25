<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Reveal the next hint. "expected" is the number of hints the page shows, so
// a double click or a second tab cannot pay for two hints by accident.
require_method('POST');
$body = json_body();
$user = require_user();
$case = published_case(text_field($body, 'slug'));
$expected = $body['expected'] ?? null;

$result = transaction(function () use ($user, $case, $expected): array {
    $attempt = locked_attempt((int) $user['id'], (int) $case['id']);
    if ($attempt['solved_at'] !== null) {
        throw new ApiError(409, 'already_solved', 'You already solved this case.');
    }
    if ($attempt['hints_used'] !== $expected) {
        throw new ApiError(409, 'hints_changed', 'A hint was already revealed. Reload the page to see it.');
    }
    if ($attempt['hints_used'] >= $case['hint_count']) {
        throw new ApiError(409, 'no_hints_left', 'There are no more hints for this case.');
    }
    $attempt['hints_used']++;
    query('UPDATE attempts SET hints_used = ? WHERE id = ?', [$attempt['hints_used'], $attempt['id']]);
    $hint = fetch_one(
        'SELECT body FROM case_hints WHERE case_id = ? AND position = ?',
        [$case['id'], $attempt['hints_used']],
    );
    return ['hint' => $hint['body'], 'attempt' => attempt_state($attempt, (int) $case['points'])];
});
send_json($result);
