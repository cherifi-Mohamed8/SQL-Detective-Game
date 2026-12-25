<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

require_method('POST');
$body = json_body();
$username = text_field($body, 'username');
$email = mb_strtolower(text_field($body, 'email'));
$password = is_string($body['password'] ?? null) ? $body['password'] : '';

$validEmail = strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
$errors = array_filter([
    'username' => username_error($username),
    'email'    => $validEmail ? null : 'Enter a valid email address.',
    'password' => password_error($password),
]);
if ($errors !== []) {
    throw new ApiError(422, 'invalid_fields', 'Some fields need your attention.', $errors);
}
$guest = guest_before_signup();
rate_limit('register:' . client_ip(), 40, 3600);
$id = create_player($guest, $username, $email, ['password_hash' => password_hash($password, PASSWORD_BCRYPT)]);

send_json_then(
    ['user' => public_user(user_by_id($id))],
    201,
    static fn () => send_welcome_mail($email, $username, create_email_token($id, 'verify')),
);
