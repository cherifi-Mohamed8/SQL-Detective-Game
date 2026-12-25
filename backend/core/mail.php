<?php
declare(strict_types=1);

// The free Gmail sender allows about 100 emails a day. New accounts may use
// only part of them, so "forgot password" keeps working on a busy day.
const MAILS_PER_DAY = 90;
const WELCOME_MAILS_PER_DAY = 70;

/** Address of a page of this site. Never built from the request, which a visitor controls. */
function site_url(string $path = ''): string
{
    $url = rtrim((string) config('site_url'), '/');
    if (!preg_match('#^https?://#', $url)) {
        throw new RuntimeException('site_url is missing in the configuration');
    }
    return $url . $path;
}

/** The welcome email. With a token it also asks to confirm the address. */
function send_welcome_mail(string $email, string $username, ?string $token): void
{
    if ($token === null) {
        send_mail($email, 'welcome', $username, site_url('/frontend/'), WELCOME_MAILS_PER_DAY);
    } else {
        send_mail($email, 'confirm', $username, email_link('verify', $token), WELCOME_MAILS_PER_DAY);
    }
}

function send_reset_mail(string $email, string $username, string $token): void
{
    send_mail($email, 'reset', $username, email_link('reset', $token), MAILS_PER_DAY);
}

/** The token follows a #, so it never reaches server logs or other sites. */
function email_link(string $page, string $token): string
{
    return site_url("/frontend/pages/$page/$page.html#$token");
}

/**
 * Ask the Apps Script to send one of its fixed texts. A failure is logged and
 * never stops the player: they can ask for the email again.
 */
function send_mail(string $to, string $template, string $username, string $link, int $dailyMax): void
{
    $url = (string) config('mail_url');
    if ($url === '') {
        $local = parse_url(site_url(), PHP_URL_HOST) === 'localhost';
        error_log($local ? "[sql-detective] Email '$template' to $to: $link" : '[sql-detective] Emails are not set up');
        return;
    }
    try {
        rate_limit('mail', $dailyMax, 86400);
    } catch (ApiError) {
        error_log("[sql-detective] Email '$template' not sent: daily limit reached");
        return;
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POSTFIELDS     => json_encode([
            'secret' => config('mail_secret'), 'to' => $to, 'template' => $template,
            'username' => $username, 'link' => $link,
        ]),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true, // Apps Script answers through a redirect
        CURLOPT_TIMEOUT        => 15,
    ]);
    $answer = json_decode((string) curl_exec($curl), true);
    if (($answer['ok'] ?? false) !== true) {
        error_log("[sql-detective] Email '$template' failed: " . (curl_error($curl) ?: 'refused by the mail script'));
    }
}
