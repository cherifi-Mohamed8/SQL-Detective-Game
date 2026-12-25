<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// "Find an opponent". The page then asks state.php until someone comes.
require_method('POST');
$user = require_versus_player();
rate_limit("queue:{$user['id']}", 30, 600);
if ($user['role'] !== 'admin' && !has_new_versus_case((int) $user['id'])) {
    throw new ApiError(409, 'no_new_cases', 'You have played every ranked case. You can still challenge a friend.');
}
send_json(['matchId' => open_match($user, 'ranked')], 201);
