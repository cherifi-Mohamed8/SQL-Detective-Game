<?php
declare(strict_types=1);

const LEADERBOARD_SIZE = 50;

/** The best players: score, then fewer wrong answers, then who got there first. */
function top_players(): array
{
    return fetch_all(
        "SELECT username, score, solved_count
         FROM users
         WHERE role IN ('player', 'admin') AND score > 0
         ORDER BY score DESC, wrong_total, COALESCE(last_solved_at, '1970-01-01'), id
         LIMIT " . LEADERBOARD_SIZE,
    );
}

/** The player's position, by counting who is ahead. Null for the unranked. */
function user_rank(array $user): ?int
{
    if ($user['role'] === 'guest' || (int) $user['score'] === 0) {
        return null;
    }
    ['score' => $score, 'wrong_total' => $wrong, 'last_solved_at' => $last] = $user;
    $last ??= '1970-01-01'; // points can also be given without a solved case
    // "score >= ?" lets the index skip everyone below.
    return 1 + (int) query(
        "SELECT COUNT(*) FROM users
         WHERE role IN ('player', 'admin') AND score > 0 AND score >= ?
           AND (score > ? OR wrong_total < ?
                OR (wrong_total = ? AND (COALESCE(last_solved_at, '1970-01-01') < ?
                    OR (COALESCE(last_solved_at, '1970-01-01') = ? AND id < ?))))",
        [$score, $score, $wrong, $wrong, $last, $last, $user['id']],
    )->fetchColumn();
}

/** The best players in multiplayer, among those who finished a ranked match. */
function top_versus_players(): array
{
    return fetch_all(
        "SELECT username, rating, versus_played, versus_wins
         FROM users
         WHERE role IN ('player', 'admin') AND versus_played > 0
         ORDER BY rating DESC, versus_wins DESC, id
         LIMIT " . LEADERBOARD_SIZE,
    );
}

/** $record holds the user's rating, versus_played and versus_wins. Null for the unranked. */
function versus_rank(array $user, array $record): ?int
{
    if ($user['role'] === 'guest' || $record['versus_played'] === 0) {
        return null;
    }
    ['rating' => $rating, 'versus_wins' => $wins] = $record;
    return 1 + (int) query(
        "SELECT COUNT(*) FROM users
         WHERE role IN ('player', 'admin') AND versus_played > 0 AND rating >= ?
           AND (rating > ? OR versus_wins > ? OR (versus_wins = ? AND id < ?))",
        [$rating, $rating, $wins, $wins, $user['id']],
    )->fetchColumn();
}
