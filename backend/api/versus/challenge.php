<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// "Challenge a friend": opens a match that only the link can join.
require_method('POST');
$user = require_versus_player();
rate_limit("queue:{$user['id']}", 30, 600);
send_json(['matchId' => open_match($user, 'friend')], 201);
