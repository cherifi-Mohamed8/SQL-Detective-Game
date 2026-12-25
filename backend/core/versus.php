<?php
declare(strict_types=1);

// Multiplayer rules. The database clock decides everything. Locks are always taken in
// the same order, match before users, so players do not block each other.

const VERSUS_MIN_SCORE = 1000;
const MATCH_COUNTDOWN_SECONDS = 5;
const MATCH_MINUTES = 20;
const INVITE_MINUTES = 30;
// A browser slows down hidden pages to one request a minute, so a player only
// counts as gone a little after that.
const GONE_SECONDS = 75;
// A waiting player must be there at this moment, or the match starts without them.
const QUEUE_SEEN_SECONDS = 10;
const RATING_K = 32;

/** Why this user cannot play multiplayer, or null when they can. */
function versus_lock(array $user): ?string
{
    return match (true) {
        $user['role'] === 'admin'          => null,
        $user['role'] === 'guest'          => 'guest',
        $user['score'] < VERSUS_MIN_SCORE  => 'score',
        !$user['verified']                 => 'email',
        default                            => null,
    };
}

function require_versus_player(): array
{
    $user = require_user();
    $lock = versus_lock($user);
    if ($lock !== null) {
        throw new ApiError(403, 'versus_locked', match ($lock) {
            'guest' => 'Sign in to play multiplayer.',
            'score' => 'Reach ' . VERSUS_MIN_SCORE . ' points in single player to unlock multiplayer.',
            'email' => 'Confirm your email address to play multiplayer.',
        });
    }
    return $user;
}

/** Seconds to wait after this many wrong answers. */
function answer_wait(int $wrongCount): int
{
    return [15, 30, 60][min($wrongCount, 3) - 1];
}

/** Elo: the new ratings of a and b, where $score is 1 when a won, 0.5 for a draw, 0 when a lost. */
function new_ratings(int $a, int $b, float $score): array
{
    $expected = 1 / (1 + 10 ** (($b - $a) / 400));
    $change = (int) round(RATING_K * ($score - $expected));
    return [max(0, $a + $change), max(0, $b - $change)];
}

/* ---------- Finding an opponent ---------- */

/** Open a match that waits for a second player. Returns its id. */
function open_match(array $user, string $kind): int
{
    return transaction(static function () use ($user, $kind): int {
        require_free_player((int) $user['id']);
        query('INSERT INTO matches (kind, invite_code) VALUES (?, ?)', [$kind, $kind === 'friend' ? bin2hex(random_bytes(8)) : null]);
        $id = (int) db()->lastInsertId();
        add_player($id, (int) $user['id']);
        return $id;
    });
}

/** Lock the user, and make sure they are in no other match. */
function require_free_player(int $userId): void
{
    $active = query('SELECT active_match_id FROM users WHERE id = ? FOR UPDATE', [$userId])->fetchColumn();
    if ($active !== null) {
        throw new ApiError(409, 'already_in_match', 'You are already in a match.');
    }
}

function add_player(int $matchId, int $userId): void
{
    query('INSERT INTO match_players (match_id, user_id) VALUES (?, ?)', [$matchId, $userId]);
    query('UPDATE users SET active_match_id = ? WHERE id = ?', [$matchId, $userId]);
}

/** SQL condition: neither of these two users knows this case, from a match or from the time when it was a single-player case. */
const CASE_IS_NEW = 'NOT EXISTS (
    SELECT 1 FROM users u2
    LEFT JOIN match_players seen_by ON seen_by.user_id = u2.id
    LEFT JOIN matches seen ON seen.id = seen_by.match_id AND seen.case_id = c.id
    LEFT JOIN attempts opened ON opened.user_id = u2.id AND opened.case_id = c.id
    WHERE u2.id IN (?, %s) AND (seen.id IS NOT NULL OR opened.id IS NOT NULL))';

function has_new_versus_case(int $userId): bool
{
    return fetch_one(
        "SELECT 1 FROM cases c WHERE c.mode = 'versus' AND c.status = 'published' AND "
        . sprintf(CASE_IS_NEW, '?') . ' LIMIT 1',
        [$userId, $userId],
    ) !== null;
}

/**
 * Pair a waiting player with whoever waits longest and has an unseen case in
 * common. Of two waiting matches only the newer one looks for the older, so
 * both players can never join each other at once. Administrators test, so
 * they may meet a case again. Returns the match joined, or null.
 */
function find_opponent(array $user, int $ownMatchId): ?int
{
    $found = fetch_one(
        "SELECT m.id, c.id AS case_id
         FROM matches m
         JOIN match_players p ON p.match_id = m.id
         JOIN users u ON u.id = p.user_id
         JOIN cases c ON c.mode = 'versus' AND c.status = 'published'
         WHERE m.status = 'waiting' AND m.kind = 'ranked' AND m.id < ?
           AND p.last_seen_at > NOW(3) - INTERVAL " . QUEUE_SEEN_SECONDS . " SECOND
           AND (? = 'admin' OR u.role = 'admin' OR " . sprintf(CASE_IS_NEW, 'u.id') . ')
         ORDER BY m.created_at, m.id, RAND()
         LIMIT 1',
        [$ownMatchId, $user['role'], $user['id']],
    );
    if ($found === null) {
        return null;
    }
    return transaction(static function () use ($user, $ownMatchId, $found): ?int {
        $rows = fetch_all('SELECT id, status FROM matches WHERE id IN (?, ?) ORDER BY id FOR UPDATE', [$found['id'], $ownMatchId]);
        if (array_column($rows, 'status') !== ['waiting', 'waiting']) {
            return null; // someone was faster; the next request tries again
        }
        query("UPDATE matches SET status = 'cancelled', finished_at = NOW(3) WHERE id = ?", [$ownMatchId]);
        start_match((int) $found['id'], (int) $user['id'], (int) $found['case_id']);
        return (int) $found['id'];
    });
}

/** Join a friend's match with the code from the link. Returns the match id. */
function join_friend(array $user, string $code): int
{
    return transaction(static function () use ($user, $code): int {
        $match = fetch_one(
            'SELECT m.id, m.status, p.user_id,
                    m.created_at < NOW(3) - INTERVAL ' . INVITE_MINUTES . ' MINUTE AS expired,
                    p.last_seen_at < NOW(3) - INTERVAL ' . GONE_SECONDS . " SECOND AS host_gone
             FROM matches m JOIN match_players p ON p.match_id = m.id
             WHERE m.invite_code = ? AND m.kind = 'friend'
             ORDER BY p.user_id = ? DESC LIMIT 1 FOR UPDATE",
            [$code, $user['id']],
        );
        if ($match !== null && (int) $match['user_id'] === (int) $user['id']) {
            return (int) $match['id']; // their own link, or they already joined
        }
        if ($match === null || $match['status'] !== 'waiting' || $match['expired']) {
            throw new ApiError(410, 'invite_closed', 'This challenge is over. Ask your friend for a new link.');
        }
        if ($match['host_gone']) {
            throw new ApiError(409, 'host_gone', 'Your friend is not in the lobby right now. Ask them to open it, then try again.');
        }
        require_free_player((int) $user['id']);
        // Prefer a case neither has seen; friends may repeat one.
        $case = fetch_one(
            "SELECT c.id FROM cases c WHERE c.mode = 'versus' AND c.status = 'published'
             ORDER BY " . sprintf(CASE_IS_NEW, '?') . ' DESC, RAND() LIMIT 1',
            [$user['id'], $match['user_id']],
        ) ?? throw new ApiError(409, 'no_versus_cases', 'There are no multiplayer cases yet.');
        start_match((int) $match['id'], (int) $user['id'], (int) $case['id']);
        return (int) $match['id'];
    });
}

/** The second player arrives and the countdown begins. The match row is already locked. */
function start_match(int $matchId, int $userId, int $caseId): void
{
    add_player($matchId, $userId);
    query(
        "UPDATE matches SET status = 'playing', case_id = ?,
                starts_at = NOW(3) + INTERVAL ? SECOND,
                ends_at = NOW(3) + INTERVAL ? SECOND,
                rated = kind = 'ranked' AND NOT EXISTS (
                    SELECT 1 FROM match_players p JOIN users u ON u.id = p.user_id
                    WHERE p.match_id = ? AND u.role <> 'player')
         WHERE id = ?",
        [$caseId, MATCH_COUNTDOWN_SECONDS, MATCH_COUNTDOWN_SECONDS + MATCH_MINUTES * 60, $matchId, $matchId],
    );
    query('UPDATE match_players SET last_seen_at = NOW(3) WHERE match_id = ?', [$matchId]);
}

/* ---------- Playing ---------- */

/**
 * A match as one of its players sees it: the match, 'me' and 'opponent' (null
 * while waiting). Anyone else gets a 404. With $lock the match row is locked
 * first; the reads after it lock too, because in TiDB a plain read would still
 * show the state from before the wait.
 */
function match_for(int $matchId, int $userId, bool $lock = false): array
{
    $suffix = $lock ? ' FOR UPDATE' : '';
    $match = fetch_one(
        'SELECT id, kind, status, invite_code, case_id, rated, winner_id, end_reason,
                TIMESTAMPDIFF(MICROSECOND, NOW(3), starts_at) DIV 1000 AS starts_in,
                TIMESTAMPDIFF(MICROSECOND, NOW(3), ends_at) DIV 1000 AS ends_in,
                TIMESTAMPDIFF(MICROSECOND, starts_at, finished_at) DIV 1000 AS duration
         FROM matches WHERE id = ?' . $suffix,
        [$matchId],
    );
    $players = fetch_all(
        'SELECT p.user_id, u.username, u.role, u.rating, p.wrong_count, p.rating_before, p.rating_after,
                p.last_seen_at < NOW(3) - INTERVAL ' . GONE_SECONDS . ' SECOND AS gone,
                p.last_seen_at > NOW(3) - INTERVAL ' . QUEUE_SEEN_SECONDS . ' SECOND AS online,
                GREATEST(0, COALESCE(TIMESTAMPDIFF(MICROSECOND, NOW(3), p.locked_until) DIV 1000, 0)) AS locked_for
         FROM match_players p JOIN users u ON u.id = p.user_id
         WHERE p.match_id = ?' . $suffix,
        [$matchId],
    );
    $players = array_column($players, null, 'user_id');
    if ($match === null || !isset($players[$userId])) {
        throw new ApiError(404, 'match_not_found', 'This match does not exist.');
    }
    $match['me'] = $players[$userId];
    unset($players[$userId]);
    $match['opponent'] = array_shift($players);
    return $match;
}

/**
 * Note that the player is here, and end the match when its time is up or the
 * opponent has gone. Nothing runs in the background: the next request of
 * either player settles the match.
 */
function visit_match(int $matchId, int $userId): array
{
    $match = match_for($matchId, $userId);
    if ($match['status'] === 'finished' || $match['status'] === 'cancelled') {
        return $match;
    }
    if ($match['me']['gone'] && $match['ends_in'] > 0) {
        // Both may have lost the server, so the opponent gets the same chance to return.
        query('UPDATE match_players SET last_seen_at = NOW(3) WHERE match_id = ?', [$matchId]);
        return match_for($matchId, $userId);
    }
    query('UPDATE match_players SET last_seen_at = NOW(3) WHERE match_id = ? AND user_id = ?', [$matchId, $userId]);
    if (match_outcome($match) === null) {
        return $match;
    }
    transaction(static function () use ($matchId, $userId): void {
        $locked = match_for($matchId, $userId, true);
        $outcome = match_outcome($locked);
        if ($outcome !== null) {
            finish_match($locked, ...$outcome);
        }
    });
    sandbox_delete($matchId);
    return match_for($matchId, $userId);
}

/** [winner id or null, reason] when the match must end now, else null. */
function match_outcome(array $match): ?array
{
    return match (true) {
        $match['status'] !== 'playing' => null,
        $match['ends_in'] <= 0         => [null, 'time'],
        $match['opponent'] === null, (bool) $match['opponent']['gone'] => [$match['me']['user_id'], 'left'],
        default                        => null,
    };
}

/** Close a match, free its players and change their ratings. The match row is locked. */
function finish_match(array $match, ?int $winnerId, string $reason): void
{
    $players = array_filter([$match['me'], $match['opponent']]);
    query(
        "UPDATE matches SET status = 'finished', finished_at = GREATEST(starts_at, NOW(3)), winner_id = ?, end_reason = ? WHERE id = ?",
        [$winnerId, $reason, $match['id']],
    );
    // Lowest id first, like everywhere else.
    usort($players, static fn (array $a, array $b): int => $a['user_id'] <=> $b['user_id']);
    foreach ($players as $player) {
        query('UPDATE users SET active_match_id = NULL WHERE id = ? AND active_match_id = ?', [$player['user_id'], $match['id']]);
    }
    if (!$match['rated'] || count($players) !== 2) {
        return;
    }
    [$a, $b] = $players;
    $score = $winnerId === null ? 0.5 : ($winnerId === $a['user_id'] ? 1.0 : 0.0);
    $ratings = new_ratings($a['rating'], $b['rating'], $score);
    foreach ($players as $i => $player) {
        query(
            'UPDATE users SET rating = ?, versus_played = versus_played + 1, versus_wins = versus_wins + ? WHERE id = ?',
            [$ratings[$i], (int) ($winnerId === $player['user_id']), $player['user_id']],
        );
        query(
            'UPDATE match_players SET rating_before = ?, rating_after = ? WHERE match_id = ? AND user_id = ?',
            [$player['rating'], $ratings[$i], $match['id'], $player['user_id']],
        );
    }
}

/** Stop waiting, or give up a running match. */
function leave_match(int $matchId, int $userId): void
{
    transaction(static function () use ($matchId, $userId): void {
        $match = match_for($matchId, $userId, true);
        if ($match['status'] === 'playing') {
            finish_match($match, $match['opponent']['user_id'] ?? null, 'left');
        } elseif ($match['status'] === 'waiting') {
            query("UPDATE matches SET status = 'cancelled', finished_at = NOW(3) WHERE id = ?", [$matchId]);
            query('UPDATE users SET active_match_id = NULL WHERE id = ? AND active_match_id = ?', [$userId, $matchId]);
        }
    });
    sandbox_delete($matchId);
}

/** Check an answer. The first correct one wins, because the match row is locked. */
function answer_match(int $matchId, int $userId, string $answer): bool
{
    $correct = transaction(static function () use ($matchId, $userId, $answer): bool {
        $match = match_for($matchId, $userId, true);
        require_running($match);
        if ($match['me']['locked_for'] > 0) {
            throw new ApiError(429, 'answer_locked', 'Wait until you can answer again.');
        }
        $type = query('SELECT answer_type FROM cases WHERE id = ?', [$match['case_id']])->fetchColumn();
        $normalized = normalize_answer($type, $answer)
            ?? throw new ApiError(422, 'invalid_answer', $type === 'date' ? 'Write the date as YYYY-MM-DD.' : 'Enter an answer of the right kind.');
        $correct = answer_is_correct((int) $match['case_id'], $normalized);
        query(
            'INSERT INTO match_submissions (match_id, user_id, answer, is_correct) VALUES (?, ?, ?, ?)',
            [$matchId, $userId, $normalized, (int) $correct],
        );
        if ($correct) {
            finish_match($match, $userId, 'solved');
        } else {
            query(
                'UPDATE match_players SET wrong_count = wrong_count + 1, locked_until = NOW(3) + INTERVAL ? SECOND
                 WHERE match_id = ? AND user_id = ?',
                [answer_wait($match['me']['wrong_count'] + 1), $matchId, $userId],
            );
        }
        return $correct;
    });
    if ($correct) {
        sandbox_delete($matchId);
    }
    return $correct;
}

function require_running(array $match): void
{
    if ($match['status'] !== 'playing' || $match['ends_in'] <= 0) {
        throw new ApiError(409, 'match_over', 'This match is over.');
    }
    if ($match['starts_in'] > 0) {
        throw new ApiError(409, 'not_started', 'The match has not started yet.');
    }
}

/** What the browser may know. The case is only sent after the countdown, the solution only at the end. */
function public_match(array $match, bool $withCase): array
{
    $me = $match['me'];
    $opponent = $match['opponent'];
    $data = [
        'id'       => $match['id'],
        'kind'     => $match['kind'],
        'rated'    => (bool) $match['rated'],
        'status'   => $match['status'],
        'code'     => $match['status'] === 'waiting' ? $match['invite_code'] : null,
        'startsIn' => $match['starts_in'],
        'endsIn'   => $match['ends_in'],
        'me'       => ['username' => $me['username'], 'wrongCount' => $me['wrong_count'], 'lockedFor' => $me['locked_for']],
        'opponent' => $opponent === null ? null : [
            'username'   => $opponent['username'],
            'wrongCount' => $opponent['wrong_count'],
            'online'     => (bool) $opponent['online'],
        ],
    ];
    $finished = $match['status'] === 'finished';
    if ($match['case_id'] === null || (!$finished && ($match['starts_in'] > 0 || !$withCase))) {
        return $data;
    }
    $case = fetch_one(
        'SELECT title, setting, story, question, history_note, difficulty, answer_type, starter_query, solution_query FROM cases WHERE id = ?',
        [$match['case_id']],
    );
    $data['case'] = [
        'title'        => $case['title'],
        'setting'      => $case['setting'],
        'story'        => $case['story'],
        'question'     => $case['question'],
        'difficulty'   => $case['difficulty'],
        'answerType'   => $case['answer_type'],
        'starterQuery' => $case['starter_query'],
    ];
    if ($finished) {
        $data['result'] = [
            'outcome'      => $match['winner_id'] === null ? 'draw' : ($match['winner_id'] === $me['user_id'] ? 'won' : 'lost'),
            'reason'       => $match['end_reason'],
            'duration'     => $match['duration'],
            'ratingBefore' => $me['rating_before'],
            'ratingAfter'  => $me['rating_after'],
            'solution'     => $case['solution_query'],
            'historyNote'  => $case['history_note'],
        ];
    }
    return $data;
}

/** The player's last finished matches, newest first. */
function recent_matches(int $userId, int $limit): array
{
    $rows = fetch_all(
        "SELECT m.id, m.kind, m.winner_id, m.finished_at, c.title, u.username AS opponent,
                TIMESTAMPDIFF(MICROSECOND, m.starts_at, m.finished_at) DIV 1000 AS duration,
                me.rating_before, me.rating_after
         FROM match_players me
         JOIN matches m ON m.id = me.match_id
         JOIN cases c ON c.id = m.case_id
         LEFT JOIN match_players other ON other.match_id = m.id AND other.user_id <> me.user_id
         LEFT JOIN users u ON u.id = other.user_id
         WHERE me.user_id = ? AND m.status = 'finished'
         ORDER BY m.finished_at DESC
         LIMIT $limit",
        [$userId],
    );
    return array_map(static fn (array $row): array => [
        'id'           => $row['id'],
        'kind'         => $row['kind'],
        'title'        => $row['title'],
        'opponent'     => $row['opponent'],
        'outcome'      => $row['winner_id'] === null ? 'draw' : ($row['winner_id'] === $userId ? 'won' : 'lost'),
        'duration'     => $row['duration'],
        'finishedAt'   => str_replace(' ', 'T', $row['finished_at']) . 'Z',
        'ratingChange' => $row['rating_after'] === null ? null : $row['rating_after'] - $row['rating_before'],
    ], $rows);
}

/** The user's place in multiplayer, for the lobby and the profile. */
function versus_summary(array $user): array
{
    $row = fetch_one('SELECT rating, versus_played, versus_wins, active_match_id FROM users WHERE id = ?', [$user['id']]);
    return [
        'lock'          => versus_lock($user),
        'score'         => $user['score'],
        'scoreNeeded'   => VERSUS_MIN_SCORE,
        'rating'        => $row['rating'],
        'played'        => $row['versus_played'],
        'wins'          => $row['versus_wins'],
        'rank'          => versus_rank($user, $row),
        'activeMatchId' => $row['active_match_id'],
    ];
}
