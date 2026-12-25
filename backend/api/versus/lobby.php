<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';

// Everything the multiplayer lobby shows. Visitors and locked players may look too.
require_method('GET');
$user = current_user();
if ($user === null) {
    send_json(['user' => null]);
}
$summary = versus_summary($user);
if ($summary['activeMatchId'] !== null) {
    // Also ends a match that ran out while its players were away.
    $match = visit_match((int) $summary['activeMatchId'], (int) $user['id']);
    if ($match['status'] === 'finished') {
        $summary = versus_summary($user);
    }
}
send_json([
    'user'    => public_user($user),
    'versus'  => $summary,
    'matches' => recent_matches((int) $user['id'], 10),
]);
