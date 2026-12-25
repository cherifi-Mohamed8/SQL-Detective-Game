<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Create or edit a case. Multipart form: "definition" (JSON) and "file".
// New cases are drafts. Without "id" in the definition a file is required.
require_method('POST');
require_admin();

if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    throw file_error('The file is too large. The limit is 5 MB.'); // PHP dropped the whole form
}
$data = json_decode(is_string($_POST['definition'] ?? null) ? $_POST['definition'] : '', true);
if (!is_array($data)) {
    throw new ApiError(400, 'invalid_json', 'The form could not be read.');
}
$existing = isset($data['id']) ? case_by_id($data['id']) : null;
$hasFile = ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
$case = parse_case_definition($data);

// What decides whether an answer is right, or what it is worth.
$rulesChanged = $existing === null || $hasFile
    || $existing['mode'] !== $case['mode']
    || $existing['difficulty'] !== $case['difficulty']
    || is_tutorial($existing) !== is_tutorial($case)
    || $existing['answer_type'] !== $case['answerType']
    || $existing['solution_query'] !== $case['solutionQuery']
    || case_answers($existing['id']) != $case['answers'];

if ($existing === null && !$hasFile) {
    throw file_error('Choose the SQLite file of this case.');
}
if ($rulesChanged && ($existing['status'] ?? 'draft') !== 'draft') {
    throw new ApiError(409, 'case_is_published', 'Unpublish the case before changing its mode, file, answers, solution or difficulty.');
}

$file = $hasFile ? check_case_upload($_FILES['file']) : null;
$id = transaction(function () use ($existing, $case, $file, $rulesChanged): int {
    $columns = [
        'mode'           => $case['mode'],
        'chapter'        => $case['chapter'],
        'title'          => $case['title'],
        'setting'        => $case['setting'],
        'summary'        => $case['summary'],
        'story'          => $case['story'],
        'question'       => $case['question'],
        'history_note'   => $case['historyNote'] ?: null,
        'difficulty'     => $case['difficulty'],
        'answer_type'    => $case['answerType'],
        'starter_query'  => $case['starterQuery'],
        'solution_query' => $case['solutionQuery'],
    ] + ($file ?? []);
    if ($file !== null) {
        save_case_file($file['file_key'], $_FILES['file']['tmp_name']);
        if ($existing !== null) {
            delete_case_file($existing['file_key']);
        }
    }
    if ($rulesChanged) {
        $columns['verified_at'] = null; // must be tested again
    }
    // Tutorial cases have points of their own, set by seed.php.
    if ($existing === null || !is_tutorial($case)) {
        $columns['points'] = DIFFICULTY_POINTS[$case['difficulty']];
    }
    if ($existing === null) {
        $columns['slug'] = unique_slug($case['title']);
    }
    if ($existing === null || $existing['mode'] !== $case['mode']) {
        $columns['sort_order'] = next_case_number($case['mode']);
    }

    // Column names come from the arrays above, never from the request.
    $assignments = implode(', ', array_map(static fn (string $name): string => "$name = ?", array_keys($columns)));
    if ($existing === null) {
        query("INSERT INTO cases SET $assignments", array_values($columns));
        $id = (int) db()->lastInsertId();
    } else {
        $id = $existing['id'];
        query("UPDATE cases SET $assignments WHERE id = ?", [...array_values($columns), $id]);
        query('DELETE FROM case_answers WHERE case_id = ?', [$id]);
        query('DELETE FROM case_hints WHERE case_id = ?', [$id]);
    }
    foreach ($case['answers'] as $normalized => $answer) {
        query('INSERT INTO case_answers (case_id, answer, normalized) VALUES (?, ?, ?)', [$id, $answer, (string) $normalized]);
    }
    foreach ($case['hints'] as $index => $hint) {
        query('INSERT INTO case_hints (case_id, position, body) VALUES (?, ?, ?)', [$id, $index + 1, $hint]);
    }
    return $id;
});

$saved = case_by_id($id);
send_json(['case' => [
    'id'       => $id,
    'slug'     => $saved['slug'],
    'status'   => $saved['status'],
    'verified' => $saved['verified_at'] !== null,
]], $existing === null ? 201 : 200);
