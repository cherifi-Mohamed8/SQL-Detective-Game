<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Run SQL on the player's own copy, or with "reset": true make a new copy and
// list its tables. The opponent never sees any of it.
require_method('POST');
$user = require_user();
$body = json_body();
$userId = (int) $user['id'];
$reset = ($body['reset'] ?? false) === true;
$sql = is_string($body['sql'] ?? null) ? trim($body['sql']) : '';
if (!$reset && ($sql === '' || strlen($sql) > 20_000 || !mb_check_encoding($sql, 'UTF-8'))) {
    throw new ApiError(422, 'invalid_sql', $sql === '' ? 'Write a query first.' : 'This query is too long.');
}
$match = match_for((int) ($body['match'] ?? 0), $userId);
require_running($match);
rate_limit("sql:$userId", 60, 60);

$case = fetch_one('SELECT file_key, file_sha256 FROM cases WHERE id = ?', [$match['case_id']]);
send_json($reset
    ? ['tables' => sandbox_reset($case, $match['id'], $userId)]
    : ['result' => sandbox_run($case, $match['id'], $userId, $sql)]);
