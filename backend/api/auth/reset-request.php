<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// "Forgot password". The answer comes before the account is looked up, so
// neither its text nor its timing tells whether the email is registered.
require_method('POST');
$email = mb_strtolower(text_field(json_body(), 'email'));
if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    throw new ApiError(422, 'invalid_fields', 'Enter a valid email address.', ['email' => 'Enter a valid email address.']);
}
rate_limit('reset:' . client_ip(), 20, 3600);
rate_limit('reset:' . sha1($email), 3, 3600);

send_json_then(['sent' => true], 200, static function () use ($email): void {
    $user = fetch_one("SELECT id, username FROM users WHERE email = ? AND role <> 'guest'", [$email]);
    if ($user !== null) {
        send_reset_mail($email, $user['username'], create_email_token((int) $user['id'], 'reset'));
    }
});
