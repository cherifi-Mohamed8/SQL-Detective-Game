<?php
declare(strict_types=1);

const MAX_CASE_FILE_BYTES = 5 * 1024 * 1024;

function file_error(string $message): ApiError
{
    return new ApiError(422, 'invalid_fields', 'Some fields need your attention.', ['file' => $message]);
}

/**
 * Check an uploaded SQLite database. Returns its columns for the cases table;
 * the file itself is saved with save_case_file().
 */
function check_case_upload(array $upload): array
{
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($upload['size'] ?? 0) > MAX_CASE_FILE_BYTES) {
        throw file_error('The file is too large. The limit is 5 MB.');
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
        throw file_error('The file could not be uploaded. Please try again.');
    }

    $source = $upload['tmp_name'];
    $tableCount = inspect_sqlite($source);
    return [
        'file_key'    => bin2hex(random_bytes(16)),
        'file_sha256' => hash_file('sha256', $source),
        'file_size'   => filesize($source),
        'table_count' => $tableCount,
    ];
}

/** Number of tables in a healthy SQLite file; an ApiError for anything else. */
function inspect_sqlite(string $path): int
{
    $header = (string) file_get_contents($path, length: 20);
    if (!str_starts_with($header, "SQLite format 3\0") || strlen($header) < 20) {
        throw file_error('This is not an SQLite database.');
    }
    // Byte 18 is 2 in write-ahead-log mode, which the browser engine cannot open.
    if (ord($header[18]) === 2) {
        throw file_error('This database uses WAL mode. Run "PRAGMA journal_mode = DELETE;" on it and upload it again.');
    }
    try {
        $sqlite = new SQLite3($path, SQLITE3_OPEN_READONLY);
        $sqlite->enableExceptions(true);
        $sqlite->exec('PRAGMA trusted_schema = OFF');
        $healthy = $sqlite->querySingle('PRAGMA quick_check(1)') === 'ok';
        $tables = (int) $sqlite->querySingle(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\'",
        );
        $sqlite->close();
    } catch (Exception) {
        throw file_error('This database is damaged and cannot be read.');
    }
    if (!$healthy) {
        throw file_error('This database is damaged and cannot be read.');
    }
    if ($tables === 0) {
        throw file_error('This database has no tables.');
    }
    return $tables;
}
