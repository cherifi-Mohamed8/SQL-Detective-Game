<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// The "Continue with Google" button is a link to this address.
require_method('GET');
$next = is_string($_GET['next'] ?? null) ? substr($_GET['next'], 0, 500) : '';
if (!google_enabled()) {
    redirect_to_page('login', ['error' => 'google', 'next' => $next]);
}
$secret = bin2hex(random_bytes(32));
private_cookie(GOOGLE_COOKIE, $secret . $next, 600);
redirect(google_sign_in_url($secret));
