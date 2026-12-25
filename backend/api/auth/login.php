<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Verified when the email is unknown, so both failures take the same time.
const UNKNOWN_USER_HASH = '$2y$10$abcdefghijklmnopqrstuuW1l6Hq6cXo0gHk8oGm5QKpQe3mW5n7e';

require_method('POST');
$body = json_body();
$email = mb_strtolower(text_field($body, 'email'));
$password = is_string($body['password'] ?? null) ? $body['password'] : '';
if ($email === '' || $password === '') {
    throw new ApiError(422, 'invalid_fields', 'Enter your email and password.');
}

$accountBucket = 'login:' . sha1($email) . ':' . client_ip();
rate_limit('login:' . client_ip(), 200, 900);
rate_limit($accountBucket, 10, 900);

$user = fetch_one('SELECT id, role, password_hash FROM users WHERE email = ?', [$email]);
$valid = password_verify($password, $user['password_hash'] ?? UNKNOWN_USER_HASH);
if ($user === null || !$valid) {
    throw new ApiError(401, 'wrong_credentials', 'The email or password is incorrect.');
}
rate_limit_clear($accountBucket);

$id = (int) $user['id'];
transaction(static fn () => sign_in($id, $user['role']));
send_json(['user' => public_user(user_by_id($id))]);
