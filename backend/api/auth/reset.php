<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Choose a new password with the link from the email.
require_method('POST');
$body = json_body();
$password = is_string($body['password'] ?? null) ? $body['password'] : '';
$error = password_error($password);
if ($error !== null) {
    throw new ApiError(422, 'invalid_fields', 'Some fields need your attention.', ['password' => $error]);
}
rate_limit('token:' . client_ip(), 60, 900);
$hash = password_hash($password, PASSWORD_BCRYPT);

$id = transaction(function () use ($body, $hash): int {
    $user = use_email_token(text_field($body, 'token'), 'reset');
    $id = (int) $user['id'];
    // The link also proves that the address belongs to them.
    query(
        'UPDATE users SET password_hash = ?, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?',
        [$hash, $id],
    );
    query('DELETE FROM sessions WHERE user_id = ?', [$id]); // sign out everywhere else
    sign_in($id, $user['role']);
    return $id;
});
send_json(['user' => public_user(user_by_id($id))]);
