<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Confirm an email address with the link from the welcome email.
require_method('POST');
$token = text_field(json_body(), 'token');
rate_limit('token:' . client_ip(), 60, 900);
transaction(function () use ($token): void {
    $user = use_email_token($token, 'verify');
    query('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?', [$user['id']]);
});
send_json(['verified' => true]);
