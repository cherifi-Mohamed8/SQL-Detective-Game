<?php
declare(strict_types=1);

// Adds the original cases:            php backend/bin/seed.php
// Also adds demo accounts and scores: php backend/bin/seed.php --demo
// Existing cases and accounts are never changed.

PHP_SAPI === 'cli' || exit(1);
require_once __DIR__ . '/../core/bootstrap.php';

function count_tables(string $file): int
{
    $sqlite = new SQLite3($file, SQLITE3_OPEN_READONLY);
    $count = $sqlite->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\'");
    $sqlite->close();
    return (int) $count;
}

function seed_case(array $case): bool
{
    $source = __DIR__ . '/../database/seed/files/' . $case['file'];
    $sha = hash_file('sha256', $source);
    $key = substr($sha, 0, 32);
    if (fetch_one('SELECT 1 FROM cases WHERE slug = ?', [$case['slug']]) !== null) {
        return false;
    }

    transaction(function () use ($case, $source, $sha, $key): void {
        if (fetch_one('SELECT 1 FROM case_files WHERE file_key = ?', [$key]) === null) {
            save_case_file($key, $source);
        }
        query(
            "INSERT INTO cases (slug, mode, title, summary, story, question, difficulty, answer_type, points,
                                starter_query, solution_query, file_key, file_sha256, file_size, table_count,
                                status, sort_order, verified_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', ?, NOW())",
            [
                $case['slug'], $case['mode'] ?? 'solo', $case['title'], $case['summary'], $case['story'], $case['question'],
                $case['difficulty'], $case['answerType'], DIFFICULTY_POINTS[$case['difficulty']],
                $case['starterQuery'], $case['solutionQuery'], $key, $sha, filesize($source),
                count_tables($source), next_case_number($case['mode'] ?? 'solo'),
            ],
        );
        $id = (int) db()->lastInsertId();
        foreach ($case['answers'] as $answer) {
            query(
                'INSERT INTO case_answers (case_id, answer, normalized) VALUES (?, ?, ?)',
                [$id, $answer, normalize_answer($case['answerType'], $answer)],
            );
        }
        foreach ($case['hints'] as $index => $hint) {
            query('INSERT INTO case_hints (case_id, position, body) VALUES (?, ?, ?)', [$id, $index + 1, $hint]);
        }
    });
    return true;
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
    $caseIds = array_column(fetch_all('SELECT sort_order, id, points FROM cases WHERE mode = \'solo\''), null, 'sort_order');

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
                    [$userId, $case['id'], $minutes, $hints, $wrong, case_score((int) $case['points'], $hints, $wrong)],
                );
            }
            refresh_user_totals($userId);
        });
    }
    echo "Demo accounts ready. Email: <username>@example.com, password: detective123\n";
}

$cases = json_decode(file_get_contents(__DIR__ . '/../database/seed/cases.json'), true, flags: JSON_THROW_ON_ERROR);
$added = 0;
foreach ($cases as $case) {
    $added += (int) seed_case($case);
}
echo "Cases added: $added of " . count($cases) . ".\n";

if (in_array('--demo', $argv, true)) {
    seed_demo_accounts();
}
