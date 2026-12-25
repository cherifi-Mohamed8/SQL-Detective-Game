<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// The case's SQLite database: file.php?slug=...
require_method('GET');
$slug = text_field($_GET, 'slug');
$case = fetch_one('SELECT mode, status, file_key, file_sha256, file_size FROM cases WHERE slug = ?', [$slug]);
// Drafts and multiplayer cases look exactly like missing ones, except to an administrator.
$public = $case !== null && $case['mode'] === 'solo' && $case['status'] === 'published';
if ($case === null || (!$public && (current_user()['role'] ?? '') !== 'admin')) {
    throw new ApiError(404, 'case_not_found', 'This case does not exist or is no longer available.');
}

// The hash is the version: an unchanged file is answered with an empty 304.
$etag = '"' . $case['file_sha256'] . '"';
header('ETag: ' . $etag);
header('Cache-Control: private, no-cache');
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}

$path = case_file_path($case);
header('Content-Type: application/vnd.sqlite3');
header('Content-Length: ' . $case['file_size']);
readfile($path);
