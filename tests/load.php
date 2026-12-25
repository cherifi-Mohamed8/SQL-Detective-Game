<?php
declare(strict_types=1);

// How many multiplayer matches fit on a server? Simulates players who ask for the
// state every 2 seconds and run a query every 8 seconds, and prints how long
// they wait. Needs a *_test database, like the other tests.
//   SQLDG_CONFIG=... php tests/load.php <project url> [matches ...]
require __DIR__ . '/visitor.php';

const SECONDS = 12;
$case = (int) query("SELECT id FROM cases WHERE mode = 'versus' AND status = 'published' LIMIT 1")->fetchColumn();

function load_player(int $match): Visitor
{
    $visitor = new Visitor();
    query("INSERT INTO users (role, username) VALUES ('admin', ?)", ['load_' . bin2hex(random_bytes(6))]);
    $visitor->id = (int) db()->lastInsertId();
    $token = bin2hex(random_bytes(32));
    query('INSERT INTO sessions (token_hash, user_id, expires_at) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)', [hash('sha256', $token, true), $visitor->id]);
    query('INSERT INTO match_players (match_id, user_id) VALUES (?, ?)', [$match, $visitor->id]);
    $visitor->cookies = ['sqldg_session' => $token];
    return $visitor;
}

foreach (array_slice($argv, 2) ?: [1, 3, 6] as $count) {
    $calls = [];
    for ($i = 0; $i < $count; $i++) {
        query("INSERT INTO matches (kind, status, case_id, starts_at, ends_at) VALUES ('friend', 'playing', ?, NOW(3), NOW(3) + INTERVAL 20 MINUTE)", [$case]);
        $match = (int) db()->lastInsertId();
        foreach ([1, 2] as $seat) {
            $visitor = load_player($match);
            $offset = mt_rand(0, 2000) / 1000;
            $calls[] = ['state', $visitor, ['match' => $match], 2.0, $offset];
            $calls[] = ['query', $visitor, ['match' => $match, 'sql' => 'SELECT b.contents, COUNT(*) FROM custody_log l JOIN evidence_bags b ON b.id = l.bag_id GROUP BY 1'], 8.0, $offset * 4];
        }
    }
    $times = ['state' => [], 'query' => []];
    $failed = [];
    $running = [];
    $multi = curl_multi_init();
    $start = microtime(true);
    while (($now = microtime(true) - $start) < SECONDS || $running !== []) {
        foreach ($calls as $key => [$name, $visitor, $body, $every, $next]) {
            if ($now < SECONDS && $now >= $next && !isset($running[$key])) {
                $running[$key] = $visitor->request('POST', "api/versus/$name.php", $body);
                curl_multi_add_handle($multi, $running[$key]);
            }
        }
        curl_multi_exec($multi, $active);
        while ($done = curl_multi_info_read($multi)) {
            $key = array_search($done['handle'], $running, true);
            [$name, , , $every] = $calls[$key];
            $status = curl_getinfo($done['handle'], CURLINFO_RESPONSE_CODE);
            $times[$name][] = curl_getinfo($done['handle'], CURLINFO_TOTAL_TIME);
            if ($status !== 200) {
                $failed[] = "$name $status";
            }
            // Like the page: the pause starts when the answer has arrived.
            $calls[$key][4] = microtime(true) - $start + $every;
            unset($running[$key]);
        }
        curl_multi_select($multi, 0.02);
    }
    $show = static function (array $values): string {
        sort($values);
        return sprintf('usually %.2f s, slowest %.2f s', $values[intdiv(count($values), 2)] ?? 0, end($values) ?: 0);
    };
    printf("%2d matches: state %s; query %s; failed: %s\n", $count, $show($times['state']), $show($times['query']), json_encode(array_count_values($failed)));
}
query("DELETE FROM matches WHERE id IN (SELECT match_id FROM match_players p JOIN users u ON u.id = p.user_id WHERE u.username LIKE 'load\\_%')");
query("DELETE FROM users WHERE username LIKE 'load\\_%'");
