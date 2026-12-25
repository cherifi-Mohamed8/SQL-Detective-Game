<?php
declare(strict_types=1);

// Runs one player's SQL in a process of its own. Started only by
// core/sandbox.php, which passes a private copy of the case and no secrets:
//   php run.php <copy.sqlite>   with the SQL on standard input
// Without SQL it lists the tables. Prints { result } or { error } as JSON.

PHP_SAPI === 'cli' || exit(1);

const ROW_LIMIT = 500;
const CELL_LIMIT = 2000;
const OUTPUT_LIMIT = 1024 * 1024;
const HEAP_LIMIT = 32 * 1024 * 1024;
const FILE_LIMIT = 16 * 1024 * 1024;

// The system itself stops this process when it goes over these limits.
$limited = posix_setrlimit(POSIX_RLIMIT_CPU, 2, 3)
    && posix_setrlimit(POSIX_RLIMIT_FSIZE, FILE_LIMIT, FILE_LIMIT)
    && posix_setrlimit(POSIX_RLIMIT_AS, 512 * 1024 * 1024, 512 * 1024 * 1024);
$limited || exit(1);

function finish(array $answer): never
{
    echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit(0);
}

/** Only what a query needs. SQLite asks this for every part of a statement. */
function authorize(int $action, ?string $first, ?string $second): int
{
    $blocked = in_array($action, [
        SQLite3::ATTACH, SQLite3::DETACH, SQLite3::PRAGMA, SQLite3::CREATE_VTABLE, SQLite3::DROP_VTABLE,
    ], true);
    $blockedFunction = $action === SQLite3::FUNCTION
        && in_array(strtolower((string) $second), ['load_extension', 'fts3_tokenizer'], true);
    return $blocked || $blockedFunction ? SQLite3::DENY : SQLite3::OK;
}

/** Split at semicolons, but not inside text, names, comments or a trigger's body. */
function split_statements(string $sql): array
{
    preg_match_all(
        '/\'(?:[^\']|\'\')*+(?:\'|$)|"(?:[^"]|"")*+(?:"|$)|`(?:[^`]|``)*+(?:`|$)|\[[^\]]*+(?:\]|$)'
        . '|--[^\n]*+|\/\*.*?(?:\*\/|$)|\w++|./su',
        $sql,
        $tokens,
    );
    $statements = [];
    $text = '';
    $words = [];
    foreach ($tokens[0] as $token) {
        $text .= $token;
        if (preg_match('/^(\w|[\'"`\[])/u', $token)) {
            $words[] = strtoupper($token);
        }
        $start = implode(' ', array_slice($words, 0, 3));
        $inTrigger = preg_match('/^CREATE (TEMP |TEMPORARY )?TRIGGER/', $start) && end($words) !== 'END';
        if ($token === ';' && !$inTrigger) {
            $statements[] = [$text, $words !== []];
            $text = '';
            $words = [];
        }
    }
    $statements[] = [$text, $words !== []];
    // Text without any word is an empty statement or a comment.
    return array_column(array_filter($statements, static fn (array $item): bool => $item[1]), 0);
}

function display_value(mixed $value, int $type): string|int|float|null
{
    if ($type === SQLITE3_BLOB) {
        return '[' . strlen((string) $value) . ' bytes]';
    }
    if (is_string($value) && strlen($value) > CELL_LIMIT) {
        return mb_strcut($value, 0, CELL_LIMIT, 'UTF-8') . '…';
    }
    return is_float($value) && !is_finite($value) ? (string) $value : $value;
}

/** Runs every statement and returns the rows of the last one that has any columns. */
function run(SQLite3 $db, string $sql): array
{
    $last = ['columns' => [], 'rows' => [], 'truncated' => false];
    foreach (split_statements($sql) as $text) {
        $statement = $db->prepare($text);
        $result = $statement->execute();
        $columns = [];
        for ($i = 0; $i < $result->numColumns(); $i++) {
            $columns[] = $result->columnName($i);
        }
        if ($columns === []) {
            continue;
        }
        $rows = [];
        $size = 0;
        $truncated = false;
        while (($row = $result->fetchArray(SQLITE3_NUM)) !== false) {
            foreach ($row as $i => $value) {
                $row[$i] = display_value($value, $result->columnType($i));
                $size += is_string($row[$i]) ? strlen($row[$i]) + 3 : 8;
            }
            if (count($rows) === ROW_LIMIT || $size > OUTPUT_LIMIT) {
                $truncated = true;
                break;
            }
            $rows[] = $row;
        }
        $result->finalize();
        $last = ['columns' => $columns, 'rows' => $rows, 'truncated' => $truncated];
    }
    return $last;
}

function rows_of(SQLite3 $db, string $sql): array
{
    $result = $db->query($sql);
    for ($rows = []; ($row = $result->fetchArray(SQLITE3_ASSOC)) !== false; $rows[] = $row);
    return $rows;
}

/** The same description of the tables that the browser makes in single player. */
function tables(SQLite3 $db): array
{
    $names = rows_of($db, "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\' ORDER BY rowid");
    return array_map(static function (array $table) use ($db): array {
        $quoted = '"' . str_replace('"', '""', $table['name']) . '"';
        $references = [];
        foreach (rows_of($db, "PRAGMA foreign_key_list($quoted)") as $key) {
            $references[$key['from']] = $key['table'] . '.' . ($key['to'] ?? 'id');
        }
        return [
            'name'     => $table['name'],
            'rowCount' => $db->querySingle("SELECT COUNT(*) FROM $quoted"),
            'columns'  => array_map(static fn (array $column): array => [
                'name'       => $column['name'],
                'type'       => $column['type'],
                'primaryKey' => $column['pk'] > 0,
                'references' => $references[$column['name']] ?? null,
            ], rows_of($db, "PRAGMA table_info($quoted)")),
        ];
    }, $names);
}

$sql = (string) stream_get_contents(STDIN);
$db = new SQLite3($argv[1], SQLITE3_OPEN_READWRITE);
$db->enableExceptions(true);
try {
    if ((int) $db->querySingle('PRAGMA hard_heap_limit = ' . HEAP_LIMIT) !== HEAP_LIMIT) {
        exit(1); // this SQLite is too old to limit its memory
    }
    $db->exec('PRAGMA temp_store = MEMORY');
    $db->exec('PRAGMA trusted_schema = OFF');
    $db->exec('PRAGMA max_page_count = ' . intdiv(FILE_LIMIT, 2 * $db->querySingle('PRAGMA page_size')));
    if ($sql === '') {
        finish(['result' => tables($db)]);
    }
    $db->setAuthorizer('authorize');
    finish(['result' => run($db, $sql)]);
} catch (Throwable $error) {
    $message = $db->lastErrorMsg();
    finish(['error' => match (true) {
        $db->lastErrorCode() === 0                => 'This query could not be read.',
        str_contains($message, 'not authorized')  => 'This command is not available in multiplayer.',
        str_contains($message, 'out of memory')   => 'Stopped. The query needed too much memory.',
        str_contains($message, 'is full')         => 'Stopped. The query stored too much data. Reset the data to continue.',
        default                                   => $message,
    }]);
}
