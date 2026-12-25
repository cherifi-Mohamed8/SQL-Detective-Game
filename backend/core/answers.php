<?php
declare(strict_types=1);

/**
 * Bring an answer to one canonical form, so "  jane  DOE. " and
 * "Jane Doe" are equal. Returns null when it does not fit the type.
 */
function normalize_answer(string $type, string $raw): ?string
{
    $value = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $raw));
    if ($value === '' || mb_strlen($value) > 200) {
        return null;
    }
    return match ($type) {
        'text'    => normalize_text($value),
        'integer' => normalize_number(str_replace([' ', ','], '', $value), false),
        'decimal' => normalize_number(str_replace([' ', ','], ['', '.'], $value), true),
        'date'    => normalize_date($value),
        default   => throw new InvalidArgumentException("Unknown answer type $type"),
    };
}

function normalize_text(string $value): ?string
{
    $value = (string) preg_replace('/^[\p{P}\p{S}\s]+|[\p{P}\p{S}\s]+$/u', '', $value);
    return $value === '' ? null : mb_strtolower($value);
}

/** Works on the text itself, so large or precise numbers are never rounded. */
function normalize_number(string $value, bool $allowFraction): ?string
{
    if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $value, $m)) {
        return null;
    }
    $whole = ltrim($m[2], '0');
    $fraction = rtrim($m[3] ?? '', '0');
    if (($m[2] === '' && ($m[3] ?? '') === '') || (!$allowFraction && $fraction !== '')) {
        return null;
    }
    $number = ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : ".$fraction");
    return $m[1] === '-' && $number !== '0' ? "-$number" : $number;
}

function normalize_date(string $value): ?string
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)
        && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
}

function answer_is_correct(int $caseId, string $normalized): bool
{
    return fetch_one(
        'SELECT 1 FROM case_answers WHERE case_id = ? AND normalized = ?',
        [$caseId, $normalized],
    ) !== null;
}
