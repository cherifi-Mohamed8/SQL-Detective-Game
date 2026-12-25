<?php
declare(strict_types=1);

// Multiplayer queries run on the server. Every player works on a private copy of the
// case, and every query runs in a separate, limited process: sandbox/run.php.

const SANDBOX_SECONDS = 5;
const SANDBOX_OUTPUT_BYTES = 4 * 1024 * 1024;
const SANDBOX_PARALLEL = 3;
const SANDBOX_COPY_HOURS = 2;

function sandbox_copy_path(int $matchId, int $userId): string
{
    return private_folder('matches') . "/$matchId-$userId.sqlite";
}

/** Run SQL on the player's copy: ['columns', 'rows', 'truncated'], or an ApiError with SQLite's message. */
function sandbox_run(array $case, int $matchId, int $userId, string $sql): array
{
    return with_sandbox_lock($matchId, $userId, static function (string $copy) use ($case, $sql): array {
        if (!is_file($copy)) {
            new_sandbox_copy($case, $copy); // first query, or the server restarted
        }
        return sandbox_process($copy, $sql);
    });
}

/** Give the player a fresh copy and list its tables. */
function sandbox_reset(array $case, int $matchId, int $userId): array
{
    return with_sandbox_lock($matchId, $userId, static function (string $copy) use ($case): array {
        new_sandbox_copy($case, $copy);
        return sandbox_process($copy, '');
    });
}

function sandbox_delete(int $matchId): void
{
    foreach (glob(private_folder('matches') . "/$matchId-*") as $file) {
        @unlink($file);
    }
}

function new_sandbox_copy(array $case, string $copy): void
{
    // Also remove copies whose match ended without anyone looking at it.
    foreach (glob(dirname($copy) . '/*') as $file) {
        if (@filemtime($file) < time() - SANDBOX_COPY_HOURS * 3600) {
            @unlink($file);
        }
    }
    @unlink("$copy-journal"); // it belongs to the old data
    if (!copy(case_file_path($case), $copy)) {
        throw new RuntimeException("Could not write $copy");
    }
}

/** One query at a time per player, and only a few on the whole server. */
function with_sandbox_lock(int $matchId, int $userId, callable $work): array
{
    $copy = sandbox_copy_path($matchId, $userId);
    $own = fopen("$copy.lock", 'c');
    if (!flock($own, LOCK_EX | LOCK_NB)) {
        throw new ApiError(409, 'query_running', 'Your last query is still running.');
    }
    $slot = null;
    for ($try = 0; $slot === null; $try++) {
        $file = fopen(private_folder('slots') . '/' . $try % SANDBOX_PARALLEL, 'c');
        if (flock($file, LOCK_EX | LOCK_NB)) {
            $slot = $file;
        } elseif ($try >= 100) {
            throw new ApiError(503, 'server_busy', 'The server is busy. Please run your query again.');
        } else {
            usleep(30_000);
        }
    }
    try {
        return $work($copy);
    } finally {
        fclose($slot); // closing also unlocks
        fclose($own);
    }
}

function sandbox_process(string $copy, string $sql): array
{
    $script = realpath(__DIR__ . '/../sandbox/run.php');
    $folder = dirname($copy);
    $process = proc_open(
        [
            PHP_BINDIR . '/php', '-n', '-d', 'memory_limit=96M', '-d', 'display_errors=0', '-d', 'pcre.jit=0',
            '-d', "open_basedir=$folder:$script", $script, $copy,
        ],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes,
        $folder,
        [], // no environment, so no passwords
    );
    if ($process === false) {
        throw new RuntimeException('Could not start the sandbox');
    }
    fwrite($pipes[0], $sql);
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);

    $output = '';
    $deadline = microtime(true) + SANDBOX_SECONDS;
    while (!feof($pipes[1]) && strlen($output) <= SANDBOX_OUTPUT_BYTES && ($left = $deadline - microtime(true)) > 0) {
        $ready = [$pipes[1]];
        $none = null;
        if (stream_select($ready, $none, $none, 0, (int) min(200_000, $left * 1e6)) > 0) {
            $output .= stream_get_contents($pipes[1]);
        }
    }
    $complete = feof($pipes[1]);
    if (!$complete) {
        proc_terminate($process, 9);
    }
    fclose($pipes[1]);
    proc_close($process);

    $answer = $complete ? json_decode($output, true) : null;
    if (isset($answer['error'])) {
        throw new ApiError(422, 'sql_error', $answer['error']);
    }
    return $answer['result'] ?? throw new ApiError(
        422,
        'sql_error',
        'Stopped. The query was too slow or never ends; check your joins.',
    );
}
