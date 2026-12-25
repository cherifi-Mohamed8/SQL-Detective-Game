<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// A new Google user chooses a username. GET: the email and a suggestion.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $email = pending_signup()['email'];
    $name = substr((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', strstr($email, '@', true)), 0, 24);
    send_json(['email' => $email, 'suggestion' => username_error($name) === null ? $name : '']);
}

require_method('POST');
$username = text_field(json_body(), 'username');
$error = username_error($username);
if ($error !== null) {
    throw new ApiError(422, 'invalid_fields', 'Some fields need your attention.', ['username' => $error]);
}
$pending = pending_signup();
$guest = guest_before_signup();
rate_limit('register:' . client_ip(), 40, 3600);
$id = create_player($guest, $username, $pending['email'], [
    'google_sub'        => $pending['google_sub'],
    'email_verified_at' => gmdate('Y-m-d H:i:s'),
]);
query('DELETE FROM pending_signups WHERE google_sub = ?', [$pending['google_sub']]);
private_cookie(SIGNUP_COOKIE, '', -3600);

send_json_then(
    ['user' => public_user(user_by_id($id))],
    201,
    static fn () => send_welcome_mail($pending['email'], $username, null),
);
