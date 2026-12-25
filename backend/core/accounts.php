<?php
declare(strict_types=1);

const EMAIL_TOKEN_SECONDS = ['verify' => 7 * 86400, 'reset' => 3600];

function username_error(string $username): ?string
{
    return preg_match('/^[A-Za-z0-9_-]{3,24}$/', $username)
        ? null : 'Use 3 to 24 letters, digits, hyphens or underscores.';
}

function password_error(string $password): ?string
{
    return match (true) {
        mb_strlen($password) < 8 => 'Use at least 8 characters.',
        strlen($password) > 72   => 'This password is too long. Use 72 characters or fewer.',
        default                  => null,
    };
}

/** The visitor's guest account or null. A signed-in player cannot create another account. */
function guest_before_signup(): ?array
{
    $current = current_user();
    if ($current !== null && $current['role'] !== 'guest') {
        throw new ApiError(409, 'already_signed_in', 'You are already signed in. Sign out to create another account.');
    }
    return $current;
}

/**
 * Create a player and sign them in. A guest becomes the player, so their
 * progress is already in place. $login holds the columns password_hash or
 * google_sub, and email_verified_at.
 */
function create_player(?array $guest, string $username, string $email, array $login): int
{
    $errors = [];
    foreach (fetch_all('SELECT username, email FROM users WHERE username = ? OR email = ?', [$username, $email]) as $row) {
        if (strcasecmp($row['username'], $username) === 0) {
            $errors['username'] = 'This username is already taken.';
        }
        if (strcasecmp($row['email'], $email) === 0) {
            $errors['email'] = 'An account with this email already exists.';
        }
    }
    if ($errors !== []) {
        throw new ApiError(409, 'already_taken', 'Some fields need your attention.', $errors);
    }

    $columns = ['role' => 'player', 'username' => $username, 'email' => $email] + $login;
    $assignments = implode(', ', array_map(static fn (string $name): string => "$name = ?", array_keys($columns)));
    try {
        return transaction(function () use ($guest, $columns, $assignments): int {
            if ($guest === null) {
                query("INSERT INTO users SET $assignments", array_values($columns));
                $id = (int) db()->lastInsertId();
            } else {
                $id = (int) $guest['id'];
                $changed = query("UPDATE users SET $assignments WHERE id = ? AND role = 'guest'", [...array_values($columns), $id]);
                if ($changed->rowCount() === 0) {
                    throw new ApiError(409, 'already_signed_in', 'This account was just created. Reload the page.');
                }
            }
            start_session($id, 'player');
            return $id;
        });
    } catch (PDOException $error) {
        // 1062 = duplicate key: someone took the name after the check above.
        if (($error->errorInfo[1] ?? 0) === 1062) {
            throw new ApiError(409, 'already_taken', 'That username or email was just taken. Try another one.');
        }
        throw $error;
    }
}

/** Sign in to an existing account and bring the guest's progress along. Call it inside a transaction. */
function sign_in(int $userId, string $role): void
{
    $current = current_user();
    if ($current !== null && $current['role'] === 'guest') {
        merge_guest((int) $current['id'], $userId);
    }
    start_session($userId, $role);
}

function user_by_id(int $id): array
{
    return fetch_one('SELECT role, username, score, solved_count FROM users WHERE id = ?', [$id]);
}

function create_email_token(int $userId, string $purpose): string
{
    $token = bin2hex(random_bytes(32));
    query(
        'INSERT INTO email_tokens (token_hash, user_id, purpose, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? SECOND)',
        [hash('sha256', $token, true), $userId, $purpose, EMAIL_TOKEN_SECONDS[$purpose]],
    );
    return $token;
}

/**
 * Use up an email token and return its user. The user's other tokens of the
 * same kind end too. Call it inside a transaction.
 */
function use_email_token(string $token, string $purpose): array
{
    $user = fetch_one(
        'SELECT u.id, u.role FROM email_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.purpose = ? AND t.expires_at > NOW() FOR UPDATE',
        [hash('sha256', $token, true), $purpose],
    ) ?? throw new ApiError(410, 'link_expired', 'This link has expired or was already used.');
    query('DELETE FROM email_tokens WHERE user_id = ? AND purpose = ?', [$user['id'], $purpose]);
    return $user;
}
