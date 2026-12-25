<?php
declare(strict_types=1);

/**
 * Count this call against $bucket and stop it when there were too many.
 * The hit is stored before counting, so parallel requests cannot slip past.
 */
function rate_limit(string $bucket, int $max, int $seconds): void
{
    query('INSERT INTO rate_limits (bucket) VALUES (?)', [$bucket]);
    $hits = (int) query(
        'SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND created_at > NOW() - INTERVAL ? SECOND',
        [$bucket, $seconds],
    )->fetchColumn();

    if (random_int(1, 100) === 1) {
        query('DELETE FROM rate_limits WHERE created_at < NOW() - INTERVAL 1 DAY');
    }
    if ($hits > $max) {
        throw new ApiError(429, 'too_many_requests', 'Too many attempts. Please wait a few minutes and try again.');
    }
}

function rate_limit_clear(string $bucket): void
{
    query('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
}

/**
 * The visitor's address. A header is only believed when the configuration
 * names the one our own proxy sets, because visitors can write any other.
 */
function client_ip(): string
{
    $header = (string) config('client_ip_header');
    if ($header !== '') {
        $ip = $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $header))] ?? '';
        return filter_var($ip, FILTER_VALIDATE_IP) === false ? 'unknown' : $ip;
    }
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}
