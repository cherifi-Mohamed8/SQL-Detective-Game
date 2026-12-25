<?php
declare(strict_types=1);

const CASE_FILE_PART_BYTES = 512 * 1024;
const TUTORIAL = 'tutorial';
/** What a case is about, in the order players see it. The keys name the drawings. */
const FIELDS = [
    TUTORIAL    => ['title' => 'Tutorial', 'about' => 'Your first week as a detective. Learn SQL while you solve.'],
    'crime'     => ['title' => 'Modern Crime', 'about' => 'Burglars, forgers and broken alibis'],
    'cyber'     => ['title' => 'Cybercrime', 'about' => 'Stolen logins, malware and digital traces'],
    'money'     => ['title' => 'Money and Fraud', 'about' => 'Fake invoices and vanishing millions'],
    'business'  => ['title' => 'Business', 'about' => 'Why did the numbers change?'],
    'medicine'  => ['title' => 'Medicine', 'about' => 'Outbreaks, mix-ups and hospital riddles'],
    'science'   => ['title' => 'Science', 'about' => 'Results that are too good to be true'],
    'space'     => ['title' => 'Space', 'about' => 'Mission control has a problem'],
    'nature'    => ['title' => 'Nature', 'about' => 'Animals, forests and those who harm them'],
    'sports'    => ['title' => 'Sports', 'about' => 'Fixed matches and strange records'],
    'games'     => ['title' => 'Video Games', 'about' => 'Cheaters, bots and lost loot'],
    'culture'   => ['title' => 'Music, Film and Art', 'about' => 'Fake hits, forged paintings, spoilers'],
    'transport' => ['title' => 'Transport', 'about' => 'Trains, planes and lost luggage'],
    'social'    => ['title' => 'Social Media', 'about' => 'Fake accounts and viral lies'],
    'food'      => ['title' => 'Food', 'about' => 'Secret recipes and bad oysters'],
    'everyday'  => ['title' => 'School and Everyday Life', 'about' => 'Small mysteries close to home'],
    'fantasy'   => ['title' => 'Fantasy and Myth', 'about' => 'Dragons, guilds and broken spells'],
    'scifi'     => ['title' => 'Science Fiction', 'about' => 'Androids, colonies and lost ships'],
    'horror'    => ['title' => 'Horror and the Unexplained', 'about' => 'Somebody is in the house'],
    'whodunit'  => ['title' => 'Classic Whodunit', 'about' => 'A locked room, some guests, one liar'],
    'comedy'    => ['title' => 'Comedy', 'about' => 'Very serious investigations of very silly crimes'],
    'history'   => ['title' => 'History', 'about' => 'From ancient Ur to the Cold War'],
];
/** Some fields have chapters, each with its own drawing. In every other field the field is the chapter. */
const CHAPTERS = [
    'crime' => [
        'breakins'  => ['title' => 'Break-ins', 'about' => 'Ladders, keys and quiet dogs'],
        'traces'    => ['title' => 'Traces and Alibis', 'about' => 'What people say, and what they leave behind'],
        'robberies' => ['title' => 'Robberies', 'about' => 'Planned for weeks, over in minutes'],
        'swindlers' => ['title' => 'Swindlers', 'about' => 'Nothing is what it seems to be'],
        'insiders'  => ['title' => 'Inside Jobs', 'about' => 'The thief already had the key'],
    ],
    'cyber' => [
        'logins'   => ['title' => 'Logins and Passwords', 'about' => 'The right word, the wrong person'],
        'tricks'   => ['title' => 'Traps and Tricks', 'about' => 'Nobody was hacked, somebody was fooled'],
        'machines' => ['title' => 'Worms, Bots and Machines', 'about' => 'Programs that never sleep'],
        'traitors' => ['title' => 'The Enemy Inside', 'about' => 'Colleagues with a second plan'],
        'masks'    => ['title' => 'Behind the Mask', 'about' => 'Every hidden name has habits'],
    ],
    'money' => [
        'bills'    => ['title' => 'Bills and Receipts', 'about' => 'Paper that tells stories'],
        'payroll'  => ['title' => 'Hands in the Till', 'about' => 'Trusted people and small helpings'],
        'bigmoney' => ['title' => 'Big Money', 'about' => 'Banks, shares and golden promises'],
    ],
    'business' => [
        'customers' => ['title' => 'Shops and Customers', 'about' => 'Who buys, who leaves, who pretends'],
        'warehouse' => ['title' => 'Warehouse and Road', 'about' => 'What came in, and what went missing'],
        'office'    => ['title' => 'Behind the Office Door', 'about' => 'Bonuses, secrets and strange owners'],
    ],
    'medicine' => [
        'outbreaks' => ['title' => 'Outbreaks', 'about' => 'Who was the first, and what was in the pie?'],
        'hospital'  => ['title' => 'Beds, Queues and Paperwork', 'about' => 'Hospitals run on lists'],
        'pharmacy'  => ['title' => 'Laboratory and Pharmacy', 'about' => 'Every pill and every label counts'],
    ],
    'science' => [
        'laboratory' => ['title' => 'In the Laboratory', 'about' => 'Numbers that are too good, too smooth or too similar'],
        'digs'       => ['title' => 'Digs and Discoveries', 'about' => 'Old bones, old wood and young lies'],
        'papers'     => ['title' => 'Papers and Prizes', 'about' => 'Fame is a strong motive'],
    ],
    'space' => [
        'mission' => ['title' => 'Mission Control', 'about' => 'Forty screens, and one of them is lying'],
        'crew'    => ['title' => 'Life on Board', 'about' => 'Small rooms, long months, big secrets'],
        'sky'     => ['title' => 'Telescopes and Satellites', 'about' => 'Something up there does not belong there'],
    ],
    'nature' => [
        'animals' => ['title' => 'Animals and Their Enemies', 'about' => 'Collars, rings and very suspicious pigeons'],
        'forest'  => ['title' => 'Forest and Field', 'about' => 'Every tree has a number'],
        'water'   => ['title' => 'Rivers and Seas', 'about' => 'What lies below, and who throws it in'],
    ],
    'history' => [
        'cities'     => ['title' => 'First Cities', 'about' => '2100 to 1100 BC'],
        'empires'    => ['title' => 'Greece, Persia and Rome', 'about' => '500 BC to 250 AD'],
        'caravans'   => ['title' => 'Caravans and Cathedrals', 'about' => '830 to 1450'],
        'discovery'  => ['title' => 'Age of Discovery', 'about' => '1450 to 1640'],
        'revolution' => ['title' => 'Reason and Revolution', 'about' => '1750 to 1801'],
        'steam'      => ['title' => 'Steam and Wire', 'about' => '1834 to 1900'],
        'turmoil'    => ['title' => 'A World in Turmoil', 'about' => '1922 to 1943'],
        'coldwar'    => ['title' => 'Cold War', 'about' => '1955 to 1985'],
    ],
];
/** Cases taken off the site give their number away and move above this one. */
const RETIRED_NUMBERS = 900;

function is_tutorial(array $case): bool
{
    return $case['chapter'] === TUTORIAL;
}

/** Store a SQLite file in the database. Call it inside a transaction. */
function save_case_file(string $fileKey, string $path): void
{
    foreach (str_split(file_get_contents($path), CASE_FILE_PART_BYTES) as $part => $data) {
        query('INSERT INTO case_files (file_key, part, data) VALUES (?, ?, ?)', [$fileKey, $part, $data]);
    }
}

function delete_case_file(string $fileKey): void
{
    query('DELETE FROM case_files WHERE file_key = ?', [$fileKey]);
}

/**
 * Path of a case's SQLite file. The database holds the original; this server
 * keeps a copy in its temporary folder and rebuilds it whenever it is gone.
 */
function case_file_path(array $case): string
{
    $folder = private_folder('case-files');
    $path = "$folder/{$case['file_sha256']}.sqlite";
    if (is_file($path)) {
        return $path;
    }
    $parts = fetch_all('SELECT data FROM case_files WHERE file_key = ? ORDER BY part', [$case['file_key']]);
    $bytes = implode('', array_column($parts, 'data'));
    if (hash('sha256', $bytes) !== $case['file_sha256']) {
        throw new RuntimeException("Case file {$case['file_key']} is missing or damaged in the database");
    }
    // Write aside and rename, so another request never sees half a file.
    $temporary = tempnam($folder, 'new');
    file_put_contents($temporary, $bytes);
    rename($temporary, $path);
    return $path;
}

/**
 * A folder in the system's temporary directory that only this server account
 * can open. Each database has its own, so two installations never mix files.
 */
function private_folder(string $name): string
{
    $installation = substr(md5(config('db_host') . config('db_port') . config('db_name')), 0, 8);
    $root = sys_get_temp_dir() . '/sql-detective-' . server_account() . "-$installation";
    $folder = "$root/$name";
    if (!is_dir($folder) && !@mkdir($folder, 0700, true) && !is_dir($folder)) {
        throw new RuntimeException("Cannot create $folder");
    }
    if (function_exists('posix_geteuid') && fileowner($root) !== posix_geteuid()) {
        throw new RuntimeException("$root belongs to another account");
    }
    return $folder;
}

function server_account(): string
{
    return function_exists('posix_geteuid') ? (string) posix_geteuid() : md5(__DIR__);
}

/** A published single-player case, or a 404. Drafts look exactly like missing cases. */
function published_case(string $slug): array
{
    return fetch_one(
        "SELECT id, slug, sort_order, chapter, title, setting, story, question, history_note, difficulty, answer_type, points, starter_query, file_sha256,
                (SELECT COUNT(*) FROM case_hints h WHERE h.case_id = cases.id) AS hint_count
         FROM cases
         WHERE slug = ? AND status = 'published' AND mode = 'solo'",
        [$slug],
    ) ?? throw new ApiError(404, 'case_not_found', 'This case does not exist or is no longer available.');
}

/**
 * The user's attempt, locked until the transaction ends. Only this row is
 * locked, so players never wait for each other.
 */
function locked_attempt(int $userId, int $caseId): array
{
    return fetch_one(
        'SELECT id, solved_at, hints_used, wrong_count, steps_done, score
         FROM attempts WHERE user_id = ? AND case_id = ? FOR UPDATE',
        [$userId, $caseId],
    ) ?? throw new ApiError(409, 'case_not_open', 'Open the case before working on it.');
}

/** Progress as the browser sees it. "worth" is what solving would give now. */
function attempt_state(array $attempt, array $case): array
{
    return [
        'solved'     => $attempt['solved_at'] !== null,
        'hintsUsed'  => (int) $attempt['hints_used'],
        'wrongCount' => (int) $attempt['wrong_count'],
        'score'      => $attempt['score'] === null ? null : (int) $attempt['score'],
        'worth'      => case_score($case, (int) $attempt['hints_used'], (int) $attempt['wrong_count']),
    ];
}

/** The number players see and search for: 7 is "007". It never changes. */
function case_number(array $case): string
{
    return sprintf('%03d', $case['sort_order']);
}

/** The field of a chapter, or null when there is no such chapter. */
function field_of(?string $chapter): ?string
{
    if (isset(FIELDS[$chapter]) && !isset(CHAPTERS[$chapter])) {
        return $chapter;
    }
    foreach (CHAPTERS as $field => $chapters) {
        if (isset($chapters[$chapter])) {
            return $field;
        }
    }
    return null;
}

/** The fields for the browser: [{key, title, about}, ...]. */
function field_list(): array
{
    return array_map(static fn (string $key, array $field): array => ['key' => $key] + $field, array_keys(FIELDS), array_values(FIELDS));
}

/** The chapters for the browser: [{key, field, title, about}, ...]. */
function chapter_list(): array
{
    $list = [];
    foreach (FIELDS as $key => $field) {
        foreach (CHAPTERS[$key] ?? [$key => $field] as $chapter => $texts) {
            $list[] = ['key' => $chapter, 'field' => $key] + $texts;
        }
    }
    return $list;
}

/** What a player may read only after solving: what is true, and where to go next. */
function closing_details(array $case): array
{
    $next = fetch_one(
        "SELECT slug, title FROM cases
         WHERE mode = 'solo' AND status = 'published' AND sort_order > ? ORDER BY sort_order LIMIT 1",
        [$case['sort_order']],
    );
    return ['historyNote' => $case['history_note'], 'next' => $next];
}

/** Single player and multiplayer count separately. Drafts and archived cases keep their number. */
function next_case_number(string $mode): int
{
    return 1 + (int) query(
        'SELECT MAX(sort_order) FROM cases WHERE mode = ? AND sort_order < ?',
        [$mode, RETIRED_NUMBERS],
    )->fetchColumn();
}
