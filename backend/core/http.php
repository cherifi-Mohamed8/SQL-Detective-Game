<?php
declare(strict_types=1);

/** An error that is safe to show to the player. */
final class ApiError extends Exception
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }
}

function send_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

/**
 * Answer first, then run slow work such as sending an email. The browser has
 * the whole answer once Content-Length bytes arrived, so it does not wait.
 */
function send_json_then(array $data, int $status, callable $work): never
{
    ignore_user_abort(true);
    ini_set('zlib.output_compression', '0');
    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Content-Length: ' . strlen($body));
    header('Connection: close');
    echo $body;
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    try {
        $work();
    } catch (Throwable $error) {
        error_log('[sql-detective] ' . $error);
    }
    exit;
}

function redirect(string $url): never
{
    header('Cache-Control: no-store');
    header('Location: ' . $url, true, 302);
    exit;
}

function redirect_to_page(string $page, array $params): never
{
    $params = array_filter($params, static fn (string $value): bool => $value !== '');
    redirect(site_url("/frontend/pages/$page/$page.html") . ($params === [] ? '' : '?' . http_build_query($params)));
}

function handle_exception(Throwable $error): never
{
    if ($error instanceof ApiError) {
        $body = ['code' => $error->errorCode, 'message' => $error->getMessage()];
        if ($error->fields !== []) {
            $body['fields'] = $error->fields;
        }
        send_json(['error' => $body], $error->status);
    }
    error_log('[sql-detective] ' . $error);
    send_json(['error' => [
        'code'    => 'server_error',
        'message' => 'Something went wrong on the server. Please try again.',
    ]], 500);
}

/** Every endpoint starts with this. Writes are also checked against CSRF. */
function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        throw new ApiError(405, 'method_not_allowed', 'This address does not accept that request.');
    }
    if ($method !== 'GET') {
        require_same_origin();
    }
}

/**
 * Another website cannot send a custom header here without a CORS permission
 * that we never give, and browsers always add Origin to such requests.
 */
function require_same_origin(): void
{
    $origin = parse_url($_SERVER['HTTP_ORIGIN'] ?? '');
    $host = ($origin['host'] ?? '') . (isset($origin['port']) ? ':' . $origin['port'] : '');
    $sameHost = $host !== '' && strcasecmp($host, $_SERVER['HTTP_HOST'] ?? '') === 0;

    if (!$sameHost || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'sql-detective') {
        throw new ApiError(403, 'forbidden_origin', 'This request was blocked for security reasons.');
    }
}

function json_body(): array
{
    $raw = file_get_contents('php://input', length: 65536);
    $data = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($data)) {
        throw new ApiError(400, 'invalid_json', 'The request could not be read.');
    }
    return $data;
}

/** A trimmed string from the request, or '' when missing or not a string. */
function text_field(array $data, string $key): string
{
    $value = $data[$key] ?? '';
    return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
}
