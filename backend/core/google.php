<?php
declare(strict_types=1);

// "Sign in with Google": the standard redirect flow of OpenID Connect, with
// state, nonce and PKCE. https://developers.google.com/identity/openid-connect

const GOOGLE_COOKIE = 'sqldg_google';
const SIGNUP_COOKIE = 'sqldg_signup';

function google_enabled(): bool
{
    return (string) config('google_client_id') !== '' && (string) config('google_client_secret') !== '';
}

function google_redirect_uri(): string
{
    return site_url('/backend/api/auth/google-callback.php');
}

/** State, nonce and PKCE verifier all derive from one secret kept in the visitor's cookie. */
function google_secret(string $purpose, string $secret): string
{
    return hash_hmac('sha256', $purpose, $secret);
}

function google_sign_in_url(string $secret): string
{
    $verifier = google_secret('verifier', $secret);
    return (config('google_auth_url') ?? 'https://accounts.google.com/o/oauth2/v2/auth') . '?' . http_build_query([
        'client_id'             => config('google_client_id'),
        'redirect_uri'          => google_redirect_uri(),
        'response_type'         => 'code',
        'scope'                 => 'openid email',
        'state'                 => google_secret('state', $secret),
        'nonce'                 => google_secret('nonce', $secret),
        'code_challenge'        => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
        'prompt'                => 'select_account',
    ]);
}

/**
 * Trade the code for the visitor's identity: ['sub', 'email', 'trusted'].
 * The token comes straight from Google over HTTPS, so its signature needs no
 * second check; who it was made for does. Null when anything is wrong.
 */
function google_identity(string $code, string $secret): ?array
{
    $curl = curl_init(config('google_token_url') ?? 'https://oauth2.googleapis.com/token');
    curl_setopt_array($curl, [
        CURLOPT_POSTFIELDS     => http_build_query([
            'code'          => $code,
            'client_id'     => config('google_client_id'),
            'client_secret' => config('google_client_secret'),
            'redirect_uri'  => google_redirect_uri(),
            'grant_type'    => 'authorization_code',
            'code_verifier' => google_secret('verifier', $secret),
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $answer = json_decode((string) curl_exec($curl), true);
    $payload = explode('.', (string) ($answer['id_token'] ?? ''))[1] ?? '';
    $claims = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
    if (!is_array($claims)) {
        error_log('[sql-detective] Google sign-in failed: ' . (curl_error($curl) ?: json_encode($answer['error'] ?? 'no token')));
        return null;
    }

    $email = mb_strtolower((string) ($claims['email'] ?? ''));
    $valid = in_array($claims['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)
        && ($claims['aud'] ?? '') === config('google_client_id')
        && ($claims['exp'] ?? 0) > time()
        && hash_equals(google_secret('nonce', $secret), (string) ($claims['nonce'] ?? ''))
        && preg_match('/^[\x21-\x7e]{1,255}$/', (string) ($claims['sub'] ?? ''))
        && ($claims['email_verified'] ?? false) === true
        && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;

    return !$valid ? null : [
        'sub'     => (string) $claims['sub'],
        'email'   => $email,
        // Google vouches for the present owner of these addresses only. Other
        // addresses may have changed hands since Google checked them.
        'trusted' => str_ends_with($email, '@gmail.com') || ($claims['hd'] ?? '') !== '',
    ];
}

/**
 * The account of a Google user: found by Google's permanent id, or by email
 * and then linked. Null when there is none yet. Call it inside a transaction.
 */
function google_account(array $google): ?array
{
    $user = fetch_one('SELECT id, role FROM users WHERE google_sub = ?', [$google['sub']]);
    if ($user !== null) {
        return $user;
    }
    $user = fetch_one('SELECT id, role, google_sub, email_verified_at FROM users WHERE email = ? FOR UPDATE', [$google['email']]);
    if ($user === null) {
        return null;
    }
    if (!$google['trusted'] || $user['google_sub'] !== null) {
        throw new ApiError(409, 'use_password', 'An account with this email already exists. Sign in with your password.');
    }
    if ($user['email_verified_at'] === null) {
        // Whoever made this account never proved the address was theirs.
        query('UPDATE users SET password_hash = NULL WHERE id = ?', [$user['id']]);
        query('DELETE FROM sessions WHERE user_id = ?', [$user['id']]);
        query('DELETE FROM email_tokens WHERE user_id = ?', [$user['id']]);
    }
    query(
        'UPDATE users SET google_sub = ?, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?',
        [$google['sub'], $user['id']],
    );
    return $user;
}

/** The Google user who is choosing a username, from the cookie set after Google's answer. */
function pending_signup(): array
{
    $token = $_COOKIE[SIGNUP_COOKIE] ?? '';
    $pending = is_string($token) ? fetch_one(
        'SELECT token_hash, google_sub, email FROM pending_signups WHERE token_hash = ? AND expires_at > NOW()',
        [hash('sha256', $token, true)],
    ) : null;
    return $pending ?? throw new ApiError(410, 'signup_expired', 'This took too long. Please continue with Google again.');
}
