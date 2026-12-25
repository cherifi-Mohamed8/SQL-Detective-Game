<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

require_method('POST');
require_admin();
$body = json_body();
$case = case_by_id($body['id'] ?? null);
$status = text_field($body, 'status');

$allowed = ['draft' => ['published', 'archived'], 'published' => ['draft', 'archived'], 'archived' => ['draft']];
if (!in_array($status, $allowed[$case['status']], true)) {
    throw new ApiError(409, 'invalid_status', 'The case has changed in the meantime. Reload the page.');
}
if ($status === 'published' && $case['verified_at'] === null) {
    throw new ApiError(409, 'not_verified', 'Test the solution query before publishing this case.');
}
query('UPDATE cases SET status = ? WHERE id = ?', [$status, $case['id']]);
send_json(['status' => $status]);
