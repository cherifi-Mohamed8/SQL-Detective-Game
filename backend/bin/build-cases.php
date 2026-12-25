<?php
declare(strict_types=1);

// Makes the cases from backend/database/seed/cases: one SQLite file each, and
// cases.json, which seed.php loads.   php backend/bin/build-cases.php
//   --fields=tutorial,crime   only the cases of these fields, while others are unfinished

PHP_SAPI === 'cli' || exit(1);
require_once __DIR__ . '/case-maker.php';
require_once __DIR__ . '/../core/cases.php';

$fields = getopt('', ['fields:'])['fields'] ?? implode(',', array_keys(FIELDS));
$fields = explode(',', $fields);
if (array_diff($fields, array_keys(FIELDS)) !== []) {
    fwrite(STDERR, 'These are the fields: ' . implode(', ', array_keys(FIELDS)) . "\n");
    exit(1);
}

$source = __DIR__ . '/../database/seed/cases';
$target = __DIR__ . '/../database/seed/built';
is_dir("$target/files") || mkdir("$target/files", 0777, true);
array_map('unlink', glob("$target/files/*.sqlite"));

$list = [];
foreach (case_sources() as $case) {
    if (!in_array(field_of($case['chapter']), $fields, true)) {
        continue;
    }
    $case['file'] = "{$case['slug']}.sqlite";
    $maker = new CaseMaker("$target/files/{$case['file']}", $case['seed'] ?? crc32($case['slug']));
    $case['build']($maker);
    $maker->finish();
    // Only what the game needs. Clues and traps are for tests/cases.php.
    unset($case['build'], $case['teaches'], $case['solutionBeyond'], $case['seed'], $case['clues'], $case['culprit'], $case['traps'], $case['puzzle']);
    $list[] = $case;
}
$generated = count($list);

// Cases with a finished database of their own.
foreach (json_decode(file_get_contents("$source/crime/multiplayer.json"), true, flags: JSON_THROW_ON_ERROR) as $case) {
    if (!in_array(field_of($case['chapter']), $fields, true)) {
        continue;
    }
    copy("$source/crime/files/{$case['file']}", "$target/files/{$case['file']}");
    $list[] = $case;
}
file_put_contents("$target/cases.json", json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
echo "Made $generated cases, and copied ", count($list) - $generated, ".\n";
