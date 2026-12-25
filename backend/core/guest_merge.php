<?php
declare(strict_types=1);

/**
 * Move a guest's progress into an existing account, then delete the guest.
 * Must run inside a transaction.
 *
 * When both opened the same case:
 *  - the account solved it: the account keeps its result;
 *  - only the guest solved it: the guest's solve wins, with the higher penalties;
 *  - nobody solved it: the account continues, with the higher penalties.
 */
function merge_guest(int $guestId, int $accountId): void
{
    $rows = fetch_all(
        'SELECT a.id, a.user_id, a.case_id, a.solved_at, a.hints_used, a.wrong_count, a.steps_done, c.points, c.chapter
         FROM attempts a
         JOIN cases c ON c.id = a.case_id
         WHERE a.user_id IN (?, ?)
         ORDER BY a.id
         FOR UPDATE',
        [$guestId, $accountId],
    );
    $own = [];
    foreach ($rows as $row) {
        if ((int) $row['user_id'] === $accountId) {
            $own[$row['case_id']] = $row;
        }
    }

    foreach ($rows as $guest) {
        if ((int) $guest['user_id'] !== $guestId) {
            continue;
        }
        $account = $own[$guest['case_id']] ?? null;
        if ($account === null) {
            query('UPDATE attempts SET user_id = ? WHERE id = ?', [$accountId, $guest['id']]);
            continue;
        }
        if ($account['solved_at'] !== null) {
            continue;
        }
        $steps = max((int) $guest['steps_done'], (int) $account['steps_done']);
        $hints = max((int) $guest['hints_used'], (int) $account['hints_used']);
        $wrong = max((int) $guest['wrong_count'], (int) $account['wrong_count']);
        if ($guest['solved_at'] === null) {
            query(
                'UPDATE attempts SET hints_used = ?, wrong_count = ?, steps_done = ? WHERE id = ?',
                [$hints, $wrong, $steps, $account['id']],
            );
            continue;
        }
        query('DELETE FROM attempts WHERE id = ?', [$account['id']]);
        query(
            'UPDATE attempts SET user_id = ?, hints_used = ?, wrong_count = ?, steps_done = ?, score = ? WHERE id = ?',
            [$accountId, $hints, $wrong, $steps, case_score($guest, $hints, $wrong), $guest['id']],
        );
    }

    query("DELETE FROM users WHERE id = ? AND role = 'guest'", [$guestId]);
    refresh_user_totals($accountId);
}
