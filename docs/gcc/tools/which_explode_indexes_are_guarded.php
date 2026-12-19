<?php

declare(strict_types=1);

/**
 * Which split results -- `explode()` and `preg_split()` -- are indexed past [0] without anything asking how many parts came back.
 *
 * `explode(' - ', $value)` always returns at least one element, so `$parts[0]` is always there and `$parts[1]` is there only when the
 * separator was. Reading `[1]` of a value a person could type, or a URL could carry, is `Undefined array key 1` -- which under Laravel's
 * `HandleExceptions::handleError` is an `ErrorException`, and so a 500 rather than a refusal. A second shape hides behind the same line:
 * where `[0]` is handed to a parser, an unparseable token throws THERE and `[1]` is never reached, so the same site answers two different
 * exceptions depending on the value. Both were measured on 2026-12-19, each through its own route:
 *
 *     ?restock_date=1            InvalidFormatException: Not enough data available to satisfy format   -- at the [0] parse
 *     ?restock_date=01/15/2026   Undefined array key 1                                                 -- at the [1] parse
 *
 * The census is mechanical because the mistake is invisible on the screen that makes it: every one of these filters is fed by a date
 * picker that always sends both days, so every real click works and only a hand-typed or copied URL shows the hole. Three screens were
 * found this way -- both restock exports and the blog admin list -- and the reading that found them also found a FOURTH defect the census
 * cannot see, on a site it reports as guarded: the admin restock list checked `m/d/Y` and then parsed `'d M Y'`, so every range its own
 * check accepted was refused by its own `try`.
 *
 * What it reports, per site: the splitter, the assignment, and every later read of index 1 or higher inside the SAME function. A site is
 * GUARDED when `count($var)` appears between the assignment and the first such read, or when that read carries `??`. Those are the two
 * things the tree actually does; a site guarded any third way would be reported here and belongs in the test's register with its reason.
 *
 * Function-bounded on purpose. A first run used a fixed line window and reported the admin product controller's line 1384 twice -- once
 * under the `$dates` of `getRequestRestockListView` at 1327 and once under the `$dates` of `exportRestockList` at 1382 -- because two
 * methods of one class name the same variable. The window now ends at the next function declaration.
 *
 * `preg_split()` is in the census because it is the same shape with the same two guards, and because leaving half a family watched is
 * how the next one gets in: measured on 2026-12-19, its five sites are all guarded -- the two `DiskCollector` readers of `/proc/diskstats`
 * and `/proc/self/mountinfo` by an explicit `count($fields) < 14` and `< 3` with a `continue`, the other three by `??` on the read itself.
 *
 * Usage, from the repository root:
 *
 *     php docs/gcc/tools/which_explode_indexes_are_guarded.php            # every site, grouped
 *     php docs/gcc/tools/which_explode_indexes_are_guarded.php --json     # the same as JSON, for the guard
 */

$root = rtrim(getenv('TREE') ?: dirname(__DIR__, 3), '/');
$asJson = in_array('--json', $argv, true);

$directories = ['app', 'Modules'];
$files = [];
foreach ($directories as $directory) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}
sort($files);

$sites = [];
foreach ($files as $path) {
    $relative = substr($path, strlen($root) + 1);
    $lines = explode("\n", (string)file_get_contents($path));

    $functionStarts = [];
    foreach ($lines as $index => $line) {
        if (preg_match('/^\s*(?:(?:final|abstract|public|private|protected|static)\s+)*function\s/', $line)) {
            $functionStarts[] = $index;
        }
    }

    foreach ($lines as $index => $line) {
        if (!preg_match('/\$([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(explode|preg_split)\s*\(/', $line, $assignment)) {
            continue;
        }
        $variable = $assignment[1];
        $splitter = $assignment[2];

        $end = count($lines) - 1;
        foreach ($functionStarts as $start) {
            if ($start > $index) {
                $end = $start - 1;
                break;
            }
        }

        $reads = [];
        $counted = false;
        $firstReadIsCovered = null;
        for ($cursor = $index + 1; $cursor <= $end; $cursor++) {
            $body = $lines[$cursor];

            if (preg_match('/\bcount\s*\(\s*\$' . preg_quote($variable, '/') . '\s*\)/', $body)) {
                $counted = true;
            }

            if (!preg_match_all('/\$' . preg_quote($variable, '/') . '\[\s*(\d+)\s*\]/', $body, $indexes)) {
                continue;
            }

            foreach ($indexes[1] as $read) {
                if ((int)$read < 1) {
                    continue;
                }
                $nullCoalesced = (bool)preg_match(
                    '/\$' . preg_quote($variable, '/') . '\[\s*' . $read . '\s*\]\s*\?\?/',
                    $body,
                );
                $firstReadIsCovered ??= $counted || $nullCoalesced;
                $reads[] = ['line' => $cursor + 1, 'index' => (int)$read, 'source' => trim($body)];
            }
        }

        if ($reads === []) {
            continue;
        }

        $sites[] = [
            'file' => $relative,
            'line' => $index + 1,
            'variable' => '$' . $variable,
            'splitter' => $splitter,
            'guarded' => (bool)$firstReadIsCovered,
            'reads' => $reads,
        ];
    }
}

usort($sites, static fn (array $a, array $b): int => [$a['guarded'] ? 0 : 1, $a['file'], $a['line']]
    <=> [$b['guarded'] ? 0 : 1, $b['file'], $b['line']]);

if ($asJson) {
    echo json_encode($sites, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

$unguarded = array_values(array_filter($sites, static fn (array $site): bool => !$site['guarded']));
printf("sites with an index of 1 or more: %d  (guarded %d, unguarded %d)\n\n", count($sites), count($sites) - count($unguarded), count($unguarded));

foreach ($sites as $site) {
    printf("%s  %s:%d  %s = %s()\n", $site['guarded'] ? 'GUARDED  ' : 'UNGUARDED', $site['file'], $site['line'], $site['variable'], $site['splitter']);
    foreach ($site['reads'] as $read) {
        $source = strlen($read['source']) > 110 ? substr($read['source'], 0, 110) : $read['source'];
        printf("    line %d  [%d]  %s\n", $read['line'], $read['index'], $source);
    }
    echo "\n";
}

exit(0);
