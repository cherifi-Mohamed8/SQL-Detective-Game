<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Who is visiting? { user: null } for a visitor without a session.
require_method('GET');
send_json(['user' => public_user(current_user()), 'google' => google_enabled()]);
