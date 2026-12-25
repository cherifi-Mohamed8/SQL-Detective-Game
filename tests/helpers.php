<?php
declare(strict_types=1);

PHP_SAPI === 'cli' || exit(1);

$failures = 0;
$checks = 0;

function check(string $what, mixed $actual, mixed $expected = true): void
{
    global $failures, $checks;
    $checks++;
    if ($actual !== $expected) {
        $failures++;
        echo "FAIL  $what\n      expected " . json_encode($expected) . ', got ' . json_encode($actual) . "\n";
    }
}

function finish(): never
{
    global $failures, $checks;
    echo $failures === 0 ? "OK, $checks checks passed.\n" : "$failures of $checks checks failed.\n";
    exit($failures === 0 ? 0 : 1);
}
