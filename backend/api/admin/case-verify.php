<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// The admin's browser ran the solution query and sends the value it returned.
// Only a case whose solution gives an accepted answer can be published.
require_method('POST');
require_admin();
$body = json_body();
$case = case_by_id($body['id'] ?? null);

$normalized = normalize_answer($case['answer_type'], text_field($body, 'value'));
$verified = $normalized !== null && answer_is_correct($case['id'], $normalized);
query('UPDATE cases SET verified_at = IF(?, NOW(), NULL) WHERE id = ?', [(int) $verified, $case['id']]);
send_json(['verified' => $verified]);
