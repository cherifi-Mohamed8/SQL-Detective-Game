<?php
declare(strict_types=1);

const SESSION_COOKIE = 'sqldg_session';

function session_seconds(string $role): int
{
    return $role === 'admin' ? 12 * 3600 : 30 * 86400;
}

function session_cookie(string $token, int $expires): void
{
    private_cookie(SESSION_COOKIE, $token, $expires - time());
}

/** A cookie that scripts cannot read and other sites cannot send along with their own requests. */
function private_cookie(string $name, string $value, int $seconds): void
{
    setcookie($name, $value, [
        'expires'  => time() + $seconds,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        // Online, a proxy handles HTTPS, so PHP itself only sees HTTP.
        'secure'   => ($_SERVER['HTTPS'] ?? 'off') !== 'off' || str_starts_with((string) config('site_url'), 'https://'),
    ]);
}

/** Hash of the visitor's token. Only hashes are stored in the database. */
function session_hash(): ?string
{
    $token = $_COOKIE[SESSION_COOKIE] ?? '';
    return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)
        ? hash('sha256', $token, true)
        : null;
}

/** The signed-in player, admin or guest; null for a plain visitor. */
function current_user(): ?array
{
    $hash = session_hash();
    if ($hash === null) {
        return null;
    }
    $user = fetch_one(
        'SELECT u.id, u.role, u.username, u.score, u.solved_count, u.wrong_total, u.last_solved_at,
                u.email_verified_at IS NOT NULL AS verified,
                s.last_seen_at < NOW() - INTERVAL 10 MINUTE AS stale
         FROM sessions s
         JOIN users u ON u.id = s.user_id
         WHERE s.token_hash = ? AND s.expires_at > NOW()',
        [$hash],
    );
    if ($user === null) {
        return null;
    }
    // Extend active sessions, but write at most once every 10 minutes.
    if ($user['stale']) {
        $seconds = session_seconds($user['role']);
        query(
            'UPDATE sessions SET last_seen_at = NOW(), expires_at = NOW() + INTERVAL ? SECOND WHERE token_hash = ?',
            [$seconds, $hash],
        );
        session_cookie($_COOKIE[SESSION_COOKIE], time() + $seconds);
    }
    unset($user['stale']);
    return $user;
}

/** Replace the visitor's session with a new one, so an old token never gains rights. */
function start_session(int $userId, string $role): void
{
    end_session();
    $token = bin2hex(random_bytes(32));
    $seconds = session_seconds($role);
    query(
        'INSERT INTO sessions (token_hash, user_id, expires_at) VALUES (?, ?, NOW() + INTERVAL ? SECOND)',
        [hash('sha256', $token, true), $userId, $seconds],
    );
    session_cookie($token, time() + $seconds);
}

function end_session(): void
{
    $hash = session_hash();
    if ($hash !== null) {
        query('DELETE FROM sessions WHERE token_hash = ?', [$hash]);
        session_cookie('', time() - 3600);
    }
}

function require_user(): array
{
    return current_user()
        ?? throw new ApiError(401, 'not_signed_in', 'Your session has ended. Reload the page to continue.');
}

function require_admin(): array
{
    $user = current_user();
    if ($user === null || $user['role'] !== 'admin') {
        throw new ApiError(403, 'admin_only', 'Only administrators can do this.');
    }
    return $user;
}

/** The current user, or a new guest whose progress is kept by the cookie. */
function user_or_new_guest(): array
{
    $user = current_user();
    if ($user !== null) {
        return $user;
    }
    rate_limit('guest:' . client_ip(), 100, 3600);
    query("INSERT INTO users (role) VALUES ('guest')");
    $id = (int) db()->lastInsertId();
    start_session($id, 'guest');
    return ['id' => $id, 'role' => 'guest', 'username' => null, 'score' => 0, 'solved_count' => 0, 'wrong_total' => 0, 'last_solved_at' => null, 'verified' => 0];
}

/** What the browser may know about the user. */
function public_user(?array $user): ?array
{
    return $user === null ? null : [
        'role'        => $user['role'],
        'username'    => $user['username'],
        'score'       => (int) $user['score'],
        'solvedCount' => (int) $user['solved_count'],
    ];
}
