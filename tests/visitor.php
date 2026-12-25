<?php
declare(strict_types=1);

// Shared by the tests that talk to the real API. They create users and change
// data, so they only run against a database whose name ends in _test.
require __DIR__ . '/helpers.php';
require __DIR__ . '/../backend/core/bootstrap.php';

$base = rtrim($argv[1] ?? '', '/');
if ($base === '' || !str_ends_with((string) config('db_name'), '_test')) {
    exit("Usage: SQLDG_CONFIG=<config of a *_test database> php {$argv[0]} <project url>\n");
}
query('DELETE FROM rate_limits');

/** One visitor with their own cookies. */
final class Visitor
{
    public array $cookies = [];
    public array $headers = [];
    public int $id = 0; // used by versus.php
    public string $raw = '';

    /** @return array{0:int,1:array} status and decoded body */
    public function call(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $curl = $this->request($method, $path, $body, $headers);
        $this->raw = (string) curl_exec($curl);
        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), json_decode($this->raw, true) ?? []];
    }

    public function request(string $method, string $path, ?array $body = null, array $headers = []): CurlHandle
    {
        global $base;
        $this->headers = [];
        $send = ['X-Requested-With' => 'sql-detective', 'Origin' => preg_replace('#^(https?://[^/]+).*#', '$1', $base)];
        $send = array_merge($send, $headers);
        $curl = curl_init("$base/backend/$path");
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIE         => http_build_query($this->cookies, '', '; '),
            CURLOPT_HTTPHEADER     => array_map(fn ($k, $v) => "$k: $v", array_keys($send), $send),
            CURLOPT_HEADERFUNCTION => function ($curl, string $line): int {
                if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $line, $m)) {
                    if ($m[2] === '' || $m[2] === 'deleted') {
                        unset($this->cookies[$m[1]]);
                    } else {
                        $this->cookies[$m[1]] = urldecode($m[2]);
                    }
                }
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $this->headers[strtolower($name)][] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, isset($body['definition']) ? $body : json_encode($body));
        }
        return $curl;
    }

    /** The admin form: a JSON definition and an optional file. */
    public function form(string $path, array $definition, ?string $file = null): array
    {
        $fields = ['definition' => json_encode($definition)];
        if ($file !== null) {
            $fields['file'] = new CURLFile($file, 'application/octet-stream', 'case.sqlite');
        }
        return $this->call('POST', "api/$path", $fields);
    }

    public function get(string $path): array { return $this->call('GET', "api/$path"); }
    public function post(string $path, array $body = []): array { return $this->call('POST', "api/$path", $body); }
}

function code(array $response): ?string { return $response[1]['error']['code'] ?? null; }

/**
 * Send several POST requests at the same moment: [[visitor, path, body], ...].
 * Returns [status, body] for each, in the same order.
 */
function at_once(array $calls): array
{
    $multi = curl_multi_init();
    $handles = array_map(static fn (array $call) => $call[0]->request('POST', "api/$call[1]", $call[2]), $calls);
    array_map(static fn ($curl) => curl_multi_add_handle($multi, $curl), $handles);
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi);
    } while ($running);
    return array_map(static fn ($curl): array => [
        curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        json_decode((string) curl_multi_getcontent($curl), true) ?? [],
    ], $handles);
}
