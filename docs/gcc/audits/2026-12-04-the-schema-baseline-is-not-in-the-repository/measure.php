<?php

/**
 * The gap between the schema this repository can build and the schema its code reads.
 *
 * Run from the repository root: `php docs/gcc/audits/2026-12-04-the-schema-baseline-is-not-in-the-repository/measure.php`
 *
 * It answers one question with no judgement in it: which tables does the application name by hand that no migration creates. The answer
 * is why no round has stood up a live server of this application in a clean environment, and it is a measurement rather than an argument,
 * so a later round can re-run it instead of believing this one.
 */

$root = dirname(__DIR__, 4);

/** @return list<string> */
function matchesUnder(string $directory, string $pattern): array
{
    if (!is_dir($directory)) {
        return [];
    }

    $found = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if (!$file->isFile() || !str_ends_with($file->getFilename(), '.php')) {
            continue;
        }
        preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $hits);
        $found = array_merge($found, $hits[1]);
    }

    return $found;
}

$created = array_unique(matchesUnder($root . '/database/migrations', '/Schema::create\(\s*[\'"]([a-z0-9_]+)[\'"]/'));
$named = array_unique(array_merge(
    matchesUnder($root . '/app', '/DB::table\(\s*[\'"]([a-z0-9_]+)[\'"]/'),
    matchesUnder($root . '/Modules', '/DB::table\(\s*[\'"]([a-z0-9_]+)[\'"]/'),
    matchesUnder($root . '/app', '/protected \$table\s*=\s*[\'"]([a-z0-9_]+)[\'"]/'),
    matchesUnder($root . '/Modules', '/protected \$table\s*=\s*[\'"]([a-z0-9_]+)[\'"]/'),
));

sort($created);
sort($named);
// `migrations` is the framework's own ledger, created by the migrator itself, so it is not part of this gap.
$missing = array_values(array_diff($named, $created, ['migrations']));
sort($missing);

$migrations = glob($root . '/database/migrations/*.php') ?: [];

printf("migrations: %d, creating %d distinct tables\n", count($migrations), count($created));
printf("tables the code names by hand: %d\n", count($named));
printf("named and created by NO migration: %d\n\n", count($missing));

// The tables without which this application has no customers, no catalogue, no sales and no settings.
$central = ['users', 'products', 'orders', 'order_details', 'currencies', 'shops', 'sellers', 'admins', 'business_settings'];
foreach ($central as $table) {
    printf("  %-20s %s\n", $table, in_array($table, $created, true) ? 'a migration creates it' : 'NO migration creates it');
}

echo "\nevery table named and never created:\n";
foreach (array_chunk($missing, 6) as $row) {
    echo '  ' . implode('  ', array_map(static fn (string $t): string => str_pad($t, 32), $row)) . "\n";
}

echo "\nthe dump the project's own CLAUDE.md says to import before migrating:\n";
$dump = $root . '/installation/backup/database.sql';
printf("  %s: %s\n", 'installation/backup/database.sql', is_file($dump) ? 'present' : 'ABSENT from the working tree');
