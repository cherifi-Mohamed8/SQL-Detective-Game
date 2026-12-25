<?php
declare(strict_types=1);

// Creates or upgrades the database, and clears out expired data.
// Safe to run again at any time:  php backend/bin/migrate.php

PHP_SAPI === 'cli' || exit(1);
require_once __DIR__ . '/../core/bootstrap.php';

/** Run one numbered file. Its statements can be repeated, so a failed run can simply be started again. */
function run_migration(string $path): void
{
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($path));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        db()->exec($statement);
    }
}

/** Version 1 kept case files on disk only. Copy those the database does not have yet. */
function import_case_files(): int
{
    $missing = fetch_all(
        'SELECT c.file_key, c.file_sha256 FROM cases c
         WHERE NOT EXISTS (SELECT 1 FROM case_files f WHERE f.file_key = c.file_key)',
    );
    $imported = 0;
    foreach ($missing as $case) {
        $path = __DIR__ . "/../storage/case-files/{$case['file_key']}.sqlite";
        if (is_file($path) && hash_file('sha256', $path) === $case['file_sha256']) {
            transaction(static fn () => save_case_file($case['file_key'], $path));
            $imported++;
        } else {
            fwrite(STDERR, "Case file {$case['file_key']} is missing. Upload it again on the admin page.\n");
        }
    }
    return $imported;
}

$name = (string) config('db_name');
if (!preg_match('/^\w+$/', $name)) {
    fwrite(STDERR, "db_name may only contain letters, digits and underscores.\n");
    exit(1);
}
connect(false)->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
db()->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
       name VARCHAR(100) NOT NULL PRIMARY KEY,
       applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
);
$applied = array_column(fetch_all('SELECT name FROM schema_migrations'), 'name');
foreach (glob(__DIR__ . '/../database/migrations/*.sql') as $path) {
    $file = basename($path, '.sql');
    if (!in_array($file, $applied, true)) {
        run_migration($path);
        query('INSERT INTO schema_migrations (name) VALUES (?)', [$file]);
        echo "Applied $file.\n";
    }
}
$files = import_case_files();

foreach (['sessions', 'email_tokens', 'pending_signups'] as $table) {
    query("DELETE FROM $table WHERE expires_at < NOW()");
}
query('DELETE FROM rate_limits WHERE created_at < NOW() - INTERVAL 1 DAY');
// A guest without a session can never come back to their progress.
$guests = query(
    "DELETE u FROM users u LEFT JOIN sessions s ON s.user_id = u.id
     WHERE u.role = 'guest' AND s.user_id IS NULL",
)->rowCount();

echo "Database $name is ready. Imported $files case files, removed $guests inactive guests.\n";
