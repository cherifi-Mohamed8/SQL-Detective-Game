<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Google sends the visitor back here. The sign-in page then shows the error,
// or sees the new session and continues to the page they came from.
require_method('GET');
$cookie = is_string($_COOKIE[GOOGLE_COOKIE] ?? null) ? $_COOKIE[GOOGLE_COOKIE] : '';
private_cookie(GOOGLE_COOKIE, '', -3600);
$secret = substr($cookie, 0, 64);
$next = substr($cookie, 64);
$fail = static fn (string $error): never => redirect_to_page('login', ['error' => $error, 'next' => $next]);

$state = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
if (strlen($secret) !== 64 || !hash_equals(google_secret('state', $secret), $state)) {
    $fail('google');
}
if (isset($_GET['error'])) {
    $fail('cancelled');
}
try {
    rate_limit('google:' . client_ip(), 100, 900);
    $google = google_identity(is_string($_GET['code'] ?? null) ? $_GET['code'] : '', $secret) ?? $fail('google');
    $found = transaction(function () use ($google): bool {
        $user = google_account($google);
        if ($user !== null) {
            sign_in((int) $user['id'], $user['role']);
        }
        return $user !== null;
    });
} catch (ApiError $error) {
    $fail($error->errorCode);
} catch (Throwable $error) {
    error_log('[sql-detective] ' . $error);
    $fail('google');
}
if ($found) {
    redirect_to_page('login', ['next' => $next]);
}

$token = bin2hex(random_bytes(32));
query(
    'INSERT INTO pending_signups (token_hash, google_sub, email, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL 1 HOUR)',
    [hash('sha256', $token, true), $google['sub'], $google['email']],
);
private_cookie(SIGNUP_COOKIE, $token, 3600);
redirect_to_page('register', ['google' => '1', 'next' => $next]);
