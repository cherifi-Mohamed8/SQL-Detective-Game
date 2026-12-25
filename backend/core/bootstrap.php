<?php
declare(strict_types=1);

// Loaded first by every endpoint in api/ and every script in bin/.

error_reporting(E_ALL);
ini_set('log_errors', '1');
mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/answers.php';
require_once __DIR__ . '/scoring.php';
require_once __DIR__ . '/cases.php';
require_once __DIR__ . '/ranking.php';
require_once __DIR__ . '/case_upload.php';
require_once __DIR__ . '/case_definition.php';
require_once __DIR__ . '/guest_merge.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/google.php';
require_once __DIR__ . '/sandbox.php';
require_once __DIR__ . '/versus.php';

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    set_exception_handler('handle_exception');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}
