<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

require_method('POST');
$user = require_user();
leave_match((int) (json_body()['match'] ?? 0), (int) $user['id']);
send_json(['left' => true]);
