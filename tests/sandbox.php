<?php
declare(strict_types=1);

// Attacks the multiplayer sandbox. Needs no database or web server:  php tests/sandbox.php
require __DIR__ . '/helpers.php';
putenv('DB_SECRET=do-not-leak');
putenv('SQLDG_CONFIG=/dev/null'); // these checks must never need the database
require __DIR__ . '/../backend/core/bootstrap.php';

$source = __DIR__ . '/../backend/database/seed/files/77410b050daed7882bbf9809f3ea61ff.sqlite';
$case = ['file_key' => 'x', 'file_sha256' => hash_file('sha256', $source)];
copy($source, private_folder('case-files') . "/{$case['file_sha256']}.sqlite");
$match = random_int(1_000_000_000, 2_000_000_000);
register_shutdown_function(static fn () => sandbox_delete($match));

function attempt(string $sql, int $player = 1): array|string
{
    global $case, $match;
    try {
        return sandbox_run($case, $match, $player, $sql);
    } catch (ApiError $error) {
        return $error->getMessage();
    }
}
function value(string $sql, int $player = 1): mixed
{
    $answer = attempt($sql, $player);
    return is_array($answer) ? $answer['rows'][0][0] ?? null : $answer;
}
const BLOCKED = 'This command is not available in multiplayer.';
const SLOW = 'Stopped. The query was too slow or never ends; check your joins.';
const MEMORY = 'Stopped. The query needed too much memory.';

// --- Normal use ------------------------------------------------------------------
$tables = sandbox_reset($case, $match, 1);
check('tables', [array_column($tables, 'name'), $tables[0]['columns'][0]['primaryKey']], [['suspects', 'keycard_logs'], true]);
check('rows', attempt('SELECT id, name FROM suspects ORDER BY id LIMIT 1'), ['columns' => ['id', 'name'], 'rows' => [[1, value('SELECT name FROM suspects WHERE id = 1')]], 'truncated' => false]);
check('SQL errors are explained', attempt('SELEC 1'), 'near "SELEC": syntax error');
check('empty input', attempt(" ;; -- nothing\n"), ['columns' => [], 'rows' => [], 'truncated' => false]);
check('last result counts, semicolons in text', value("SELECT 1; SELECT 'a;b' -- c;d\n; /* e;f */"), 'a;b');
check('unfinished text', attempt("SELECT 'abc"), 'unrecognized token: "\'abc"');
check('trigger', value('CREATE TABLE t (a); CREATE TRIGGER g AFTER INSERT ON t BEGIN UPDATE t SET a = 7; END; INSERT INTO t VALUES (1); SELECT a FROM t'), 7);
check('values', attempt("SELECT NULL, 1.5, x'0102', 'é', 9e999")['rows'], [[null, 1.5, '[2 bytes]', 'é', 'INF']]);
check('changes stay between queries', value('DELETE FROM suspects; SELECT COUNT(*) FROM suspects') . value('SELECT COUNT(*) FROM suspects'), '00');
check('the opponent is not affected', value('SELECT COUNT(*) > 0 FROM suspects', 2), 1);
sandbox_reset($case, $match, 1);
check('reset restores the data', value('SELECT COUNT(*) > 0 FROM suspects'), 1);

// --- Leaving the sandbox -----------------------------------------------------------
$folder = private_folder('matches');
foreach ([
    'attach a file'     => "ATTACH '$folder/$match-2.sqlite' AS x",
    'attach memory'     => "ATTACH ':memory:' AS x",
    'detach'            => 'DETACH main',
    'pragma'            => 'PRAGMA table_info(suspects)',
    'raise the limit'   => 'PRAGMA hard_heap_limit = 0',
    'schema editing'    => 'PRAGMA writable_schema = 1',
    'pragma function'   => "SELECT * FROM pragma_database_list",
    'load an extension' => "SELECT load_extension('/tmp/x.so')",
    'virtual table'     => 'CREATE VIRTUAL TABLE v USING fts4(a)',
    'VACUUM INTO'       => "VACUUM INTO '$folder/out.sqlite'",
    'hidden in a view'  => "CREATE VIEW v AS SELECT load_extension('x'); SELECT * FROM v",
] as $name => $sql) {
    $answer = attempt($sql);
    check("blocked: $name", is_string($answer) && !str_contains($answer, '/'), true);
}
check('no file was written', is_file("$folder/out.sqlite"), false);
check('reading files is impossible', [value("SELECT readfile('/etc/passwd')"), value("SELECT writefile('$folder/out', 'x')")], ['no such function: readfile', 'no such function: writefile']);

// The process itself: what could be reached even if SQLite had a hole?
$probe = "$folder/$match-probe.php";
file_put_contents($probe, '<?php echo json_encode(["result" => [getenv(), @file_get_contents("' . realpath(__DIR__ . '/../backend/config.example.php') . '"), @file_get_contents("/etc/passwd"), @scandir("/")]]);');
$probed = proc_open([PHP_BINDIR . '/php', '-n', '-d', "open_basedir=$folder", $probe], [1 => ['pipe', 'w']], $pipes, $folder, []);
$seen = json_decode(stream_get_contents($pipes[1]), true)['result'];
proc_close($probed);
check('no environment, no files outside', [$seen[0], $seen[1], $seen[2], $seen[3]], [[], false, false, false]);

// --- Using everything up ------------------------------------------------------------
$timed = static function (string $sql): array {
    $start = microtime(true);
    $answer = attempt($sql);
    return [$answer, microtime(true) - $start < SANDBOX_SECONDS + 1];
};
check('endless recursion', $timed('WITH RECURSIVE n(x) AS (SELECT 1 UNION ALL SELECT x + 1 FROM n) SELECT COUNT(*) FROM n'), [SLOW, true]);
check('huge join', $timed('WITH RECURSIVE n(x) AS (SELECT 1 UNION ALL SELECT x + 1 FROM n LIMIT 3000) SELECT COUNT(*) FROM n a, n b, n c'), [SLOW, true]);
check('900 MB value', $timed('SELECT zeroblob(900000000) || 1'), [MEMORY, true]);
check('growing text', $timed("WITH RECURSIVE n(x) AS (SELECT 'aaaaaaaa' UNION ALL SELECT x || x FROM n) SELECT MAX(LENGTH(x)) FROM n"), [MEMORY, true]);
check('big sort', $timed('WITH RECURSIVE n(x) AS (SELECT randomblob(1000) UNION ALL SELECT randomblob(1000) FROM n LIMIT 200000) SELECT x FROM n ORDER BY x DESC')[1], true);
[$answer, $quick] = $timed('CREATE TABLE big (a); WITH RECURSIVE n(x) AS (SELECT 1 UNION ALL SELECT x + 1 FROM n LIMIT 100000) INSERT INTO big SELECT randomblob(4000) FROM n');
check('filling the disk', [is_string($answer), $quick, filesize(sandbox_copy_path($match, 1)) < 17 * 1024 * 1024], [true, true, true]);
check('still works afterwards', value('SELECT COUNT(*) > 0 FROM suspects'), 1);

$many = attempt('WITH RECURSIVE n(x) AS (SELECT 1 UNION ALL SELECT x + 1 FROM n LIMIT 100000) SELECT x FROM n');
check('500 rows at most', [count($many['rows']), $many['truncated']], [500, true]);
$wide = attempt("WITH RECURSIVE n(x) AS (SELECT 1 UNION ALL SELECT x + 1 FROM n LIMIT 500) SELECT " . implode(',', array_fill(0, 50, "printf('%05000d', x)")) . ' FROM n');
check('1 MB at most', [$wide['truncated'], strlen(json_encode($wide)) < 1.3e6, mb_strlen($wide['rows'][0][0])], [true, true, 2001]);

// --- At the same time ------------------------------------------------------------------
$lock = fopen(sandbox_copy_path($match, 1) . '.lock', 'c');
flock($lock, LOCK_EX);
check('one query per player', value('SELECT 1'), 'Your last query is still running.');
check('the opponent can go on', value('SELECT 1', 2), 1);
fclose($lock);
$start = microtime(true);
for ($i = 0; $i < 10; $i++) {
    value('SELECT 1');
}
printf("One query takes %d ms.\n", (microtime(true) - $start) * 100);
sandbox_delete($match);
check('copies are deleted', glob("$folder/$match-*"), []);
finish();
