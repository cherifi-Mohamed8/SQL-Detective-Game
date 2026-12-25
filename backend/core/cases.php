<?php
declare(strict_types=1);

const CASE_FILE_PART_BYTES = 512 * 1024;

/** Store a SQLite file in the database. Call it inside a transaction. */
function save_case_file(string $fileKey, string $path): void
{
    foreach (str_split(file_get_contents($path), CASE_FILE_PART_BYTES) as $part => $data) {
        query('INSERT INTO case_files (file_key, part, data) VALUES (?, ?, ?)', [$fileKey, $part, $data]);
    }
}

function delete_case_file(string $fileKey): void
{
    query('DELETE FROM case_files WHERE file_key = ?', [$fileKey]);
}

/**
 * Path of a case's SQLite file. The database holds the original; this server
 * keeps a copy in its temporary folder and rebuilds it whenever it is gone.
 */
function case_file_path(array $case): string
{
    $folder = private_folder('case-files');
    $path = "$folder/{$case['file_sha256']}.sqlite";
    if (is_file($path)) {
        return $path;
    }
    $parts = fetch_all('SELECT data FROM case_files WHERE file_key = ? ORDER BY part', [$case['file_key']]);
    $bytes = implode('', array_column($parts, 'data'));
    if (hash('sha256', $bytes) !== $case['file_sha256']) {
        throw new RuntimeException("Case file {$case['file_key']} is missing or damaged in the database");
    }
    // Write aside and rename, so another request never sees half a file.
    $temporary = tempnam($folder, 'new');
    file_put_contents($temporary, $bytes);
    rename($temporary, $path);
    return $path;
}

/**
 * A folder in the system's temporary directory that only this server account
 * can open. Each database has its own, so two installations never mix files.
 */
function private_folder(string $name): string
{
    $installation = substr(md5(config('db_host') . config('db_port') . config('db_name')), 0, 8);
    $root = sys_get_temp_dir() . '/sql-detective-' . server_account() . "-$installation";
    $folder = "$root/$name";
    if (!is_dir($folder) && !@mkdir($folder, 0700, true) && !is_dir($folder)) {
        throw new RuntimeException("Cannot create $folder");
    }
    if (function_exists('posix_geteuid') && fileowner($root) !== posix_geteuid()) {
        throw new RuntimeException("$root belongs to another account");
    }
    return $folder;
}

function server_account(): string
{
    return function_exists('posix_geteuid') ? (string) posix_geteuid() : md5(__DIR__);
}

/** A published single-player case, or a 404. Drafts look exactly like missing cases. */
function published_case(string $slug): array
{
    return fetch_one(
        "SELECT id, slug, sort_order, title, story, question, difficulty, answer_type, points, starter_query, file_sha256,
                (SELECT COUNT(*) FROM case_hints h WHERE h.case_id = cases.id) AS hint_count
         FROM cases
         WHERE slug = ? AND status = 'published' AND mode = 'solo'",
        [$slug],
    ) ?? throw new ApiError(404, 'case_not_found', 'This case does not exist or is no longer available.');
}

/**
 * The user's attempt, locked until the transaction ends. Only this row is
 * locked, so players never wait for each other.
 */
function locked_attempt(int $userId, int $caseId): array
{
    return fetch_one(
        'SELECT id, solved_at, hints_used, wrong_count, score
         FROM attempts WHERE user_id = ? AND case_id = ? FOR UPDATE',
        [$userId, $caseId],
    ) ?? throw new ApiError(409, 'case_not_open', 'Open the case before working on it.');
}

/** Progress as the browser sees it. "worth" is what solving would give now. */
function attempt_state(array $attempt, int $points): array
{
    return [
        'solved'     => $attempt['solved_at'] !== null,
        'hintsUsed'  => (int) $attempt['hints_used'],
        'wrongCount' => (int) $attempt['wrong_count'],
        'score'      => $attempt['score'] === null ? null : (int) $attempt['score'],
        'worth'      => case_score($points, (int) $attempt['hints_used'], (int) $attempt['wrong_count']),
    ];
}

/** The number players see and search for: 7 is "007". It never changes. */
function case_number(array $case): string
{
    return sprintf('%03d', $case['sort_order']);
}

/** Single player and multiplayer count separately. Drafts and archived cases keep their number. */
function next_case_number(string $mode): int
{
    return 1 + (int) query('SELECT MAX(sort_order) FROM cases WHERE mode = ?', [$mode])->fetchColumn();
}
