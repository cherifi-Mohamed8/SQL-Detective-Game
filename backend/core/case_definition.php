<?php
declare(strict_types=1);

/**
 * Validate the admin form. Returns the clean definition, or throws an
 * ApiError that lists every field to correct.
 */
function parse_case_definition(array $data): array
{
    $case = [];
    $errors = [];

    $limits = [
        'title' => 120, 'summary' => 255, 'story' => 10000, 'question' => 2000,
        'starterQuery' => 5000, 'solutionQuery' => 5000,
    ];
    foreach ($limits as $key => $limit) {
        $case[$key] = str_replace("\r\n", "\n", text_field($data, $key));
        if ($case[$key] === '') {
            $errors[$key] = 'This field is required.';
        } elseif (mb_strlen($case[$key]) > $limit) {
            $errors[$key] = "Use $limit characters or fewer.";
        }
    }

    $case['mode'] = text_field($data, 'mode');
    if (!in_array($case['mode'], ['solo', 'versus'], true)) {
        $errors['mode'] = 'Choose a mode.';
    }
    $case['difficulty'] = text_field($data, 'difficulty');
    if (!isset(DIFFICULTY_POINTS[$case['difficulty']])) {
        $errors['difficulty'] = 'Choose a difficulty.';
    }
    $case['answerType'] = text_field($data, 'answerType');
    $typeIsValid = in_array($case['answerType'], ['text', 'integer', 'decimal', 'date'], true);
    if (!$typeIsValid) {
        $errors['answerType'] = 'Choose an answer type.';
    }

    // Optional: a case without a chapter stands under "More cases".
    $case['chapter'] = text_field($data, 'chapter') ?: null;
    if ($case['chapter'] !== null && field_of($case['chapter']) === null) {
        $errors['chapter'] = 'Choose a chapter.';
    }
    foreach (['setting' => 120, 'historyNote' => 5000] as $key => $limit) {
        $case[$key] = str_replace("\r\n", "\n", text_field($data, $key));
        if (mb_strlen($case[$key]) > $limit) {
            $errors[$key] = "Use $limit characters or fewer.";
        }
    }

    // Keyed by the normalized form, so duplicates disappear.
    $case['answers'] = [];
    foreach (text_list($data, 'answers') as $answer) {
        $normalized = $typeIsValid ? normalize_answer($case['answerType'], $answer) : null;
        if ($typeIsValid && $normalized === null) {
            $errors['answers'] = "\"$answer\" is not a valid {$case['answerType']} answer.";
        }
        $case['answers'][(string) $normalized] = $answer;
    }
    if ($case['answers'] === []) {
        $errors['answers'] = 'Add at least one accepted answer.';
    } elseif (count($case['answers']) > 10) {
        $errors['answers'] = 'Use 10 answers or fewer.';
    }

    $case['hints'] = text_list($data, 'hints');
    if (count($case['hints']) > 3) {
        $errors['hints'] = 'A case has at most 3 hints.';
    } elseif (array_filter($case['hints'], static fn (string $hint): bool => mb_strlen($hint) > 1000) !== []) {
        $errors['hints'] = 'Use 1000 characters or fewer for each hint.';
    }

    if ($errors !== []) {
        throw new ApiError(422, 'invalid_fields', 'Some fields need your attention.', $errors);
    }
    return $case;
}

/** The non-empty strings of a list field. */
function text_list(array $data, string $key): array
{
    $list = is_array($data[$key] ?? null) ? $data[$key] : [];
    $texts = array_map(static fn (mixed $value): string => text_field(['value' => $value], 'value'), $list);
    return array_values(array_filter($texts, static fn (string $text): bool => $text !== ''));
}

/** A URL name from the title, made unique with a number when needed. */
function unique_slug(string $title): string
{
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
    $base = rtrim(substr($base, 0, 70), '-') ?: 'case';
    $taken = array_column(fetch_all('SELECT slug FROM cases WHERE slug LIKE ?', ["$base%"]), 'slug');
    $slug = $base;
    for ($number = 2; in_array($slug, $taken, true); $number++) {
        $slug = "$base-$number";
    }
    return $slug;
}

function case_by_id(mixed $id): array
{
    $case = is_int($id) ? fetch_one('SELECT * FROM cases WHERE id = ?', [$id]) : null;
    return $case ?? throw new ApiError(404, 'case_not_found', 'This case no longer exists. Reload the page.');
}

function case_answers(int $caseId): array
{
    return array_column(
        fetch_all('SELECT answer, normalized FROM case_answers WHERE case_id = ? ORDER BY id', [$caseId]),
        'answer',
        'normalized',
    );
}

function case_hints(int $caseId): array
{
    return array_column(fetch_all('SELECT body FROM case_hints WHERE case_id = ? ORDER BY position', [$caseId]), 'body');
}
