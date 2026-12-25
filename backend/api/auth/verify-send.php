<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Send the confirmation email again.
require_method('POST');
$user = require_user();
$account = fetch_one('SELECT id, username, email, email_verified_at FROM users WHERE id = ?', [$user['id']]);
if ($account['email'] === null || $account['email_verified_at'] !== null) {
    throw new ApiError(409, 'nothing_to_confirm', 'There is no email address to confirm.');
}
rate_limit("verify-send:{$account['id']}", 3, 3600);
send_json_then(['sent' => true], 200, static fn () => send_welcome_mail(
    $account['email'],
    $account['username'],
    create_email_token((int) $account['id'], 'verify'),
));
