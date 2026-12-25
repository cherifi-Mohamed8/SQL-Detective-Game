<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Remember that a guided step is done, so the player can go on from any device.
// Steps are done in order: step 3 counts only after step 2.
require_method('POST');
$body = json_body();
$user = require_user();
$case = published_case(text_field($body, 'slug'));
$step = $body['step'] ?? null;

$done = transaction(function () use ($user, $case, $step): int {
    $attempt = locked_attempt((int) $user['id'], (int) $case['id']);
    $done = (int) $attempt['steps_done'];
    $exists = fetch_one('SELECT 1 FROM case_steps WHERE case_id = ? AND position = ?', [$case['id'], $done + 1]) !== null;
    if ($step === $done + 1 && $exists) {
        $done++;
        query('UPDATE attempts SET steps_done = ? WHERE id = ?', [$done, $attempt['id']]);
    }
    return $done;
});
send_json(['stepsDone' => $done]);
