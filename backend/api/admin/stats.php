<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

require_method('GET');
require_admin();
$row = fetch_one(
    "SELECT (SELECT COUNT(*) FROM users WHERE role = 'player') AS players,
            (SELECT COUNT(*) FROM users WHERE role = 'guest') AS guests,
            (SELECT COUNT(*) FROM attempts) AS opened,
            (SELECT COUNT(*) FROM attempts WHERE solved_at IS NOT NULL) AS solved,
            (SELECT COUNT(*) FROM matches WHERE status = 'finished') AS matches",
);
send_json(array_map('intval', $row));
