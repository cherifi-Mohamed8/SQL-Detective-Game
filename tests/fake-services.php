<?php
declare(strict_types=1);

// Stands in for Google and for the mail script during tests:
//   MAILS=/tmp/mails.txt PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:9100 tests/fake-services.php
// The test configuration points google_auth_url, google_token_url and mail_url here.
// A "code" is the base64 of the claims that the token should contain.
PHP_SAPI === 'cli-server' || exit(1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

if ($path === '/auth') {
    // Google's account chooser: sign in as the person in FAKE_GOOGLE_EMAIL.
    $email = getenv('FAKE_GOOGLE_EMAIL') ?: 'fake@gmail.com';
    $code = base64_encode(json_encode(['sub' => md5($email), 'email' => $email, 'nonce' => $_GET['nonce'], 'challenge' => $_GET['code_challenge']]));
    header('Location: ' . $_GET['redirect_uri'] . '?' . http_build_query(['state' => $_GET['state'], 'code' => $code]), true, 302);
} elseif ($path === '/token') {
    $claims = json_decode(base64_decode($_POST['code'] ?? ''), true) ?? [];
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $_POST['code_verifier'] ?? '', true)), '+/', '-_'), '=');
    if (($claims['challenge'] ?? '') !== $challenge || ($_POST['client_secret'] ?? '') !== 'test-secret') {
        http_response_code(400);
        exit('{"error":"invalid_grant"}');
    }
    $claims += ['iss' => 'https://accounts.google.com', 'aud' => $_POST['client_id'], 'exp' => time() + 3600, 'email_verified' => true];
    $encode = static fn (string $text): string => rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
    echo json_encode(['id_token' => 'e30.' . $encode(json_encode($claims)) . '.signature']);
} elseif ($path === '/mail') {
    $mail = json_decode(file_get_contents('php://input'), true);
    usleep(1_500_000); // the real one is slow too, and the player must not wait for it
    $ok = ($mail['secret'] ?? '') === 'test-mail-secret';
    if ($ok) {
        file_put_contents(getenv('MAILS'), json_encode($mail) . "\n", FILE_APPEND | LOCK_EX);
    }
    echo json_encode(['ok' => $ok]);
}
