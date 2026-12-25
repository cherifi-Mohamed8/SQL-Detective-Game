<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Accept a friend's challenge.
require_method('POST');
$user = require_versus_player();
rate_limit("join:{$user['id']}", 30, 600);
send_json(['matchId' => join_friend($user, text_field(json_body(), 'code'))]);
