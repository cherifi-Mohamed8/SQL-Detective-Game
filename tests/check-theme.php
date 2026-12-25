<?php
declare(strict_types=1);

// Checks that every page's CSS starts with the exact theme block from
// docs/DESIGN.md. With --write it updates the copies instead.
PHP_SAPI === 'cli' || exit(1);

const BLOCK = '~/\* theme:start.*?theme:end \*/~s';
$root = dirname(__DIR__);
preg_match(BLOCK, file_get_contents("$root/docs/DESIGN.md"), $match) || exit("No theme block in docs/DESIGN.md\n");
$theme = $match[0];

$bad = 0;
foreach (glob("$root/frontend/pages/*/*.css") as $file) {
    $css = file_get_contents($file);
    if (str_starts_with($css, $theme)) {
        continue;
    }
    if (in_array('--write', $argv, true) && preg_match(BLOCK, $css)) {
        file_put_contents($file, preg_replace_callback(BLOCK, fn () => $theme, $css, 1));
        echo 'Updated ' . basename($file) . "\n";
        continue;
    }
    $bad++;
    echo basename($file) . (preg_match(BLOCK, $css) ? ": theme block differs\n" : ": no theme block\n");
}
echo $bad === 0 ? "OK, every page uses the current theme.\n" : '';
exit($bad === 0 ? 0 : 1);
