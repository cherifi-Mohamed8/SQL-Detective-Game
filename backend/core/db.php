<?php
declare(strict_types=1);

/**
 * A setting from the environment (db_host is SQLDG_DB_HOST), else from
 * config.php. SQLDG_CONFIG lets the tests use another file.
 */
function config(string $key): mixed
{
    static $file = null;
    $value = getenv('SQLDG_' . strtoupper($key));
    if ($value !== false) {
        return $value;
    }
    if ($file === null) {
        $path = getenv('SQLDG_CONFIG') ?: dirname(__DIR__) . '/config.php';
        $file = is_file($path) ? require $path : [];
    }
    return $file[$key] ?? null;
}

function connect(bool $selectDatabase = true): PDO
{
    if (config('db_host') === null) {
        throw new RuntimeException('Missing backend/config.php. Copy config.example.php first.');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', config('db_host'), config('db_port'));
    if ($selectDatabase) {
        $dsn .= ';dbname=' . config('db_name');
    }
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
    ];
    if ((string) config('db_ca') !== '') {
        $options[PDO::MYSQL_ATTR_SSL_CA] = config('db_ca');
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    return new PDO($dsn, config('db_user'), config('db_password'), $options);
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= connect();
}

function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function fetch_one(string $sql, array $params = []): ?array
{
    return query($sql, $params)->fetch() ?: null;
}

function fetch_all(string $sql, array $params = []): array
{
    return query($sql, $params)->fetchAll();
}

/** Run $work in a transaction. Any exception, including ApiError, rolls it back. */
function transaction(callable $work): mixed
{
    for ($try = 1; ; $try++) {
        db()->beginTransaction();
        try {
            $result = $work();
            db()->commit();
            return $result;
        } catch (Throwable $error) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            // 1213 = deadlock, 8002 and 9007 = write conflicts in TiDB.
            // The database asks the client to simply try again.
            $conflict = $error instanceof PDOException
                && in_array($error->errorInfo[1] ?? 0, [1213, 8002, 9007], true);
            if (!$conflict || $try === 3) {
                throw $error;
            }
        }
    }
}
