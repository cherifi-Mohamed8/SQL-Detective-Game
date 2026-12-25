<?php
declare(strict_types=1);

// Gives a registered player admin rights:  php backend/bin/make-admin.php <username>

PHP_SAPI === 'cli' || exit(1);
require_once __DIR__ . '/../core/bootstrap.php';

$username = $argv[1] ?? '';
$user = fetch_one("SELECT id FROM users WHERE username = ? AND role <> 'guest'", [$username]);
if ($user === null) {
    fwrite(STDERR, "No registered player with that username. Register on the site first.\n");
    exit(1);
}
transaction(function () use ($user): void {
    query("UPDATE users SET role = 'admin' WHERE id = ?", [$user['id']]);
    query('DELETE FROM sessions WHERE user_id = ?', [$user['id']]); // sign in again with the new role
});
echo "$username is now an administrator and must sign in again.\n";
