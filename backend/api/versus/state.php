<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Asked every two seconds by both players. It also shows that they are here,
// so it is a POST. "case": true adds the brief once the match has started.
require_method('POST');
$user = require_user();
$body = json_body();
$userId = (int) $user['id'];
$match = visit_match((int) ($body['match'] ?? 0), $userId);

if ($match['status'] === 'waiting' && $match['kind'] === 'ranked') {
    $joined = find_opponent($user, $match['id']);
    if ($joined !== null) {
        $match = match_for($joined, $userId);
    }
}
if ($match['status'] === 'cancelled') {
    // This waiting match was merged into the opponent's: tell the page where to go.
    $active = query('SELECT active_match_id FROM users WHERE id = ?', [$userId])->fetchColumn();
    if ($active !== null) {
        $match = match_for((int) $active, $userId);
    }
}
send_json(['match' => public_match($match, ($body['case'] ?? false) === true)]);
