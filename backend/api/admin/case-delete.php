<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

require_method('POST');
require_admin();
$case = case_by_id(json_body()['id'] ?? null);

try {
    transaction(function () use ($case): void {
        query('DELETE FROM cases WHERE id = ?', [$case['id']]);
        delete_case_file($case['file_key']);
    });
} catch (PDOException $error) {
    // 1451 = a foreign key still points here: players have attempts on this case.
    if (($error->errorInfo[1] ?? 0) === 1451) {
        throw new ApiError(409, 'case_was_played', 'Players already opened this case. Archive it instead, so their scores stay correct.');
    }
    throw $error;
}
send_json(['deleted' => true]);
