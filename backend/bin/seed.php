<?php
declare(strict_types=1);

// Loads cases into the database:      php backend/bin/seed.php
//   --from=<folder>  a folder with cases.json and files/ (normally what build-cases.php made)
//   --update         also bring cases that are already there up to date; players keep their progress
//   --replace        archive every other single-player case and move its number above 900
//   --demo           also add demo accounts and scores, for local use only
// Without options, cases and accounts that exist are never changed.

PHP_SAPI === 'cli' || exit(1);
require_once __DIR__ . '/../core/bootstrap.php';

function count_tables(string $file): int
{
    $sqlite = new SQLite3($file, SQLITE3_OPEN_READONLY);
    $count = $sqlite->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\'");
    $sqlite->close();
    return (int) $count;
}

/** Take the cases that are not in the list off the site. Scores stay, and their numbers become free. */
function retire_other_cases(array $slugs): int
{
    $marks = implode(', ', array_fill(0, count($slugs), '?'));
    $others = fetch_all(
        "SELECT id FROM cases WHERE mode = 'solo' AND sort_order < ? AND slug NOT IN ($marks) ORDER BY sort_order",
        [RETIRED_NUMBERS, ...$slugs],
    );
    foreach ($others as $case) {
        $last = (int) query("SELECT MAX(sort_order) FROM cases WHERE mode = 'solo'")->fetchColumn();
        query(
            "UPDATE cases SET status = 'archived', sort_order = ? WHERE id = ?",
            [max($last, RETIRED_NUMBERS) + 1, $case['id']],
        );
    }
    return count($others);
}

/**
 * Two cases may swap their numbers, and a number can be used only once. So every case
 * that gets another number leaves its old one first.
 */
function free_changed_numbers(array $cases): void
{
    $numbers = array_column($cases, 'number', 'slug');
    foreach (fetch_all('SELECT id, slug, mode, sort_order FROM cases') as $case) {
        if (isset($numbers[$case['slug']]) && $numbers[$case['slug']] !== (int) $case['sort_order']) {
            $last = (int) query('SELECT MAX(sort_order) FROM cases WHERE mode = ?', [$case['mode']])->fetchColumn();
            query('UPDATE cases SET sort_order = ? WHERE id = ?', [max($last, RETIRED_NUMBERS) + 1, $case['id']]);
        }
    }
}

/**
 * Every case that is there already, with its answers, hints and steps: [slug => row]. A few
 * large queries, because each query to an online database takes a long time.
 */
function stored_cases(): array
{
    $parts = ['answers' => [], 'hints' => [], 'steps' => []];
    foreach (fetch_all('SELECT case_id, answer FROM case_answers ORDER BY id') as $row) {
        $parts['answers'][$row['case_id']][] = $row['answer'];
    }
    foreach (fetch_all('SELECT case_id, body FROM case_hints ORDER BY case_id, position') as $row) {
        $parts['hints'][$row['case_id']][] = $row['body'];
    }
    foreach (fetch_all('SELECT case_id, title, body, example, task, solution, needs, ordered FROM case_steps ORDER BY case_id, position') as $row) {
        $id = array_shift($row);
        $parts['steps'][$id][] = array_map('strval', array_values($row));
    }
    $cases = [];
    foreach (fetch_all('SELECT * FROM cases') as $case) {
        foreach ($parts as $name => $rows) {
            $case[$name] = $rows[$case['id']] ?? [];
        }
        $cases[$case['slug']] = $case;
    }
    return $cases;
}

/** Whether the database already has exactly these columns, answers, hints and steps. */
function is_unchanged(array $existing, array $columns, array $case): bool
{
    foreach ($columns as $name => $value) {
        if (($existing[$name] === null) !== ($value === null) || (string) $existing[$name] !== (string) $value) {
            return false;
        }
    }
    $steps = array_map(static fn (array $step): array => array_map('strval', [
        $step['title'], $step['body'], $step['example'], $step['task'],
        $step['solution'], $step['needs'] ?? '', (int) ($step['ordered'] ?? false),
    ]), $case['steps'] ?? []);
    return $existing['answers'] === array_map('strval', $case['answers'])
        && $existing['hints'] === $case['hints']
        && $existing['steps'] === $steps;
}

/** Returns "added", "updated" or "kept". $existing is the row of stored_cases(), or null. */
function seed_case(array $case, ?array $existing, string $folder, bool $update): string
{
    if ($existing !== null && !$update) {
        return 'kept';
    }
    $source = "$folder/files/{$case['file']}";
    $sha = hash_file('sha256', $source);
    $key = substr($sha, 0, 32);
    $mode = $case['mode'] ?? 'solo';
    $columns = [
        'mode'           => $mode,
        'chapter'        => $case['chapter'] ?? null,
        'title'          => $case['title'],
        'setting'        => $case['setting'] ?? '',
        'summary'        => $case['summary'],
        'story'          => $case['story'],
        'question'       => $case['question'],
        'history_note'   => $case['historyNote'] ?? null,
        'difficulty'     => $case['difficulty'],
        'answer_type'    => $case['answerType'],
        'points'         => $case['points'] ?? DIFFICULTY_POINTS[$case['difficulty']],
        'starter_query'  => $case['starterQuery'],
        'solution_query' => $case['solutionQuery'],
        'file_key'       => $key,
        'file_sha256'    => $sha,
        'file_size'      => filesize($source),
        'table_count'    => count_tables($source),
    ];
    if ($existing !== null && isset($case['number'])) {
        $columns['sort_order'] = $case['number'];
    }
    if ($existing !== null && is_unchanged($existing, $columns, $case)) {
        return 'kept';
    }

    transaction(function () use ($existing, $case, $mode, $columns, $source, $key): void {
        if (fetch_one('SELECT 1 FROM case_files WHERE file_key = ?', [$key]) === null) {
            save_case_file($key, $source);
        }
        if ($existing === null) {
            $columns += [
                'slug'       => $case['slug'],
                'status'     => 'published',
                'sort_order' => $case['number'] ?? next_case_number($mode),
            ];
        }
        // Column names come from the array above, never from the file.
        $assignments = implode(', ', array_map(static fn (string $name): string => "$name = ?", array_keys($columns)));
        if ($existing === null) {
            query("INSERT INTO cases SET verified_at = NOW(), $assignments", array_values($columns));
            $id = (int) db()->lastInsertId();
        } else {
            $id = (int) $existing['id'];
            query("UPDATE cases SET verified_at = NOW(), $assignments WHERE id = ?", [...array_values($columns), $id]);
            foreach (['case_answers', 'case_hints', 'case_steps'] as $table) {
                query("DELETE FROM $table WHERE case_id = ?", [$id]);
            }
            if ($existing['file_key'] !== $key) {
                delete_case_file($existing['file_key']);
            }
        }
        foreach ($case['answers'] as $answer) {
            query(
                'INSERT INTO case_answers (case_id, answer, normalized) VALUES (?, ?, ?)',
                [$id, $answer, normalize_answer($case['answerType'], (string) $answer)],
            );
        }
        foreach ($case['hints'] as $index => $hint) {
            query('INSERT INTO case_hints (case_id, position, body) VALUES (?, ?, ?)', [$id, $index + 1, $hint]);
        }
        foreach ($case['steps'] ?? [] as $index => $step) {
            query(
                'INSERT INTO case_steps (case_id, position, title, body, example, task, solution, needs, ordered)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, $index + 1, $step['title'], $step['body'], $step['example'], $step['task'],
                    $step['solution'], $step['needs'] ?? '', (int) ($step['ordered'] ?? false),
                ],
            );
        }
    });
    return $existing === null ? 'added' : 'updated';
}

/** Demo accounts for local development only: their passwords are public. */
function seed_demo_accounts(): void
{
    $accounts = [
        // username, role, solved cases as [case order, hints used, wrong answers, minutes]
        ['demo-admin', 'admin', []],
        ['demo-partner', 'admin', []], // a second administrator, to try multiplayer in two browsers
        ['ounis-achraf', 'player', [[1, 0, 0, 9], [2, 1, 0, 21], [3, 0, 1, 26]]],
        ['cherifi-mohamed', 'player', [[1, 0, 0, 7], [2, 0, 1, 18], [4, 1, 0, 40]]],
        ['zakaria-mazouzi', 'player', [[1, 1, 0, 12], [3, 1, 0, 33]]],
        ['chetouane-abdelkhalek', 'player', [[1, 0, 1, 14], [2, 0, 0, 25]]],
    ];
    $caseIds = array_column(fetch_all('SELECT sort_order, id, points, chapter FROM cases WHERE mode = \'solo\''), null, 'sort_order');

    foreach ($accounts as [$username, $role, $solves]) {
        if (fetch_one('SELECT 1 FROM users WHERE username = ?', [$username]) !== null) {
            continue;
        }
        transaction(function () use ($username, $role, $solves, $caseIds): void {
            query(
                'INSERT INTO users (role, username, email, password_hash, email_verified_at) VALUES (?, ?, ?, ?, NOW())',
                [$role, $username, "$username@example.com", password_hash('detective123', PASSWORD_BCRYPT)],
            );
            $userId = (int) db()->lastInsertId();
            foreach ($solves as [$order, $hints, $wrong, $minutes]) {
                $case = $caseIds[$order];
                query(
                    'INSERT INTO attempts (user_id, case_id, started_at, solved_at, hints_used, wrong_count, score)
                     VALUES (?, ?, NOW(3) - INTERVAL ? MINUTE, NOW(3), ?, ?, ?)',
                    [$userId, $case['id'], $minutes, $hints, $wrong, case_score($case, $hints, $wrong)],
                );
            }
            refresh_user_totals($userId);
        });
    }
    echo "Demo accounts ready. Email: <username>@example.com, password: detective123\n";
}

$options = getopt('', ['from:', 'update', 'replace', 'demo']);
$folder = rtrim($options['from'] ?? __DIR__ . '/../database/seed/built', '/');
if (!is_file("$folder/cases.json")) {
    fwrite(STDERR, "There is no cases.json in $folder. Make the cases first: php backend/bin/build-cases.php\n");
    exit(1);
}
$cases = json_decode(file_get_contents("$folder/cases.json"), true, flags: JSON_THROW_ON_ERROR);
if (isset($options['replace'])) {
    echo 'Cases archived: ', retire_other_cases(array_column($cases, 'slug')), ".\n";
}
if (isset($options['update'])) {
    free_changed_numbers($cases);
}
$results = ['added' => 0, 'updated' => 0, 'kept' => 0];
$stored = stored_cases();
foreach ($cases as $case) {
    $results[seed_case($case, $stored[$case['slug']] ?? null, $folder, isset($options['update']))]++;
}
echo "Cases: {$results['added']} added, {$results['updated']} updated, {$results['kept']} left as they were.\n";

if (isset($options['demo'])) {
    seed_demo_accounts();
}
