<?php
declare(strict_types=1);

const HINT_COST_PERCENT = 10;
const WRONG_COST_PERCENT = 5;
const MINIMUM_PERCENT = 40;
const DIFFICULTY_POINTS = ['easy' => 100, 'medium' => 200, 'hard' => 300];

/** What solving gives. $case needs "points" and "chapter": in the tutorial, help and mistakes are free. */
function case_score(array $case, int $hintsUsed, int $wrongCount): int
{
    if (is_tutorial($case)) {
        return (int) $case['points'];
    }
    $percent = 100 - $hintsUsed * HINT_COST_PERCENT - $wrongCount * WRONG_COST_PERCENT;
    return (int) round((int) $case['points'] * max(MINIMUM_PERCENT, $percent) / 100);
}

/** Rebuild the stored totals of one user. Call it inside the solving transaction. */
function refresh_user_totals(int $userId): void
{
    query(
        'UPDATE users u
         JOIN (SELECT COALESCE(SUM(score), 0) AS score,
                      COUNT(*) AS solved,
                      COALESCE(SUM(wrong_count), 0) AS wrong,
                      MAX(solved_at) AS last_solved
               FROM attempts
               WHERE user_id = ? AND solved_at IS NOT NULL) t
         SET u.score = t.score, u.solved_count = t.solved, u.wrong_total = t.wrong, u.last_solved_at = t.last_solved
         WHERE u.id = ?',
        [$userId, $userId],
    );
}
