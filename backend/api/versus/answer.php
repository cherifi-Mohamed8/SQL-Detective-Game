<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

require_method('POST');
$user = require_user();
$body = json_body();
$matchId = (int) ($body['match'] ?? 0);
$correct = answer_match($matchId, (int) $user['id'], text_field($body, 'answer'));
send_json(['correct' => $correct, 'match' => public_match(match_for($matchId, (int) $user['id']), false)]);
