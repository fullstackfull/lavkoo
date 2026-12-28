<?php

/*
 * The register of every page, window, paper and letter, and of how each was composed.
 *
 *   php scripts/design/register.php build                               reads the templates again; what people wrote stays
 *   php scripts/design/register.php page <words>                        the rows that hold every word, and where each still wears the old look
 *   php scripts/design/register.php composed <template> "<what was composed there>" [--keeps="<why a mark stays>"]
 *   php scripts/design/register.php apart <template> "<why there is nothing to compose>"
 *   php scripts/design/register.php count
 */

use Tests\Support\DesignRegister;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$register = DesignRegister::of($root);
$rows = $register->rows();
[$command, $arguments, $keeps] = [$argv[1] ?? '', [], null];
foreach (array_slice($argv, 2) as $argument) {
    str_starts_with($argument, '--keeps=') ? $keeps = substr($argument, 8) : $arguments[] = $argument;
}

$row = static fn (string $page, array $known): array => array_filter([
    'name' => $known['name'] ?? ucfirst(trim(str_replace(['-', '_'], ' ', basename($page, '.blade.php')))),
    'kind' => $register->kindOf($page),
    'address' => $known['address'] ?? null,
    'seen by' => $known['seen by'] ?? null,
    ...array_filter($register->holds($page)),
    'old look' => array_sum($register->marks($page)),
    'state' => $known['state'] ?? DesignRegister::WAITS,
    'composed' => $known['composed'] ?? null,
    'keeps' => $known['keeps'] ?? null,
    'why' => $known['why'] ?? null,
], static fn (mixed $value): bool => $value !== null);

$fail = static function (string $words): never {
    fwrite(STDERR, $words . "\n");
    exit(1);
};
$wears = static function (string $page) use ($register, $root): array {
    $found = [];
    foreach ($register->templatesOf($page) as $file) {
        foreach (file("$root/$file") ?: [] as $number => $line) {
            foreach (DesignRegister::MARKS as $name => $mark) {
                if (preg_match($mark, $line)) {
                    $found[] = sprintf('   %-7s %s:%d', $name, $file, $number + 1);
                }
            }
        }
    }

    return $found;
};

switch ($command) {
    case 'build':
        $pages = $register->pages();
        $register->write(array_combine($pages, array_map(static fn (string $page): array => $row($page, $rows[$page] ?? []), $pages)));
        $rows = $register->rows();
        break;
    case 'page':
        foreach ($rows as $page => $held) {
            $words = strtolower($page . ' ' . json_encode($held, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            if (array_filter($arguments, static fn (string $word): bool => !str_contains($words, strtolower($word))) === []) {
                echo $page, "\n", json_encode($held, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n", implode("\n", $wears($page)), "\n";
            }
        }
        exit(0);
    case DesignRegister::COMPOSED:
    case DesignRegister::APART:
        [$page, $words] = $arguments + ['', ''];
        in_array($page, $register->pages(), true) || $fail("No page of the register: $page. A template that a page includes belongs to that page.");
        mb_strlen($words) >= 20 || $fail('Say in a sentence what was composed there, or why there is nothing to compose.');
        if ($command === DesignRegister::COMPOSED && $keeps === null && $register->marks($page) !== []) {
            $fail("It still wears the old look:\n" . implode("\n", $wears($page)));
        }
        unset($rows[$page]['composed'], $rows[$page]['why'], $rows[$page]['keeps']);
        $rows[$page] = $row($page, ['state' => $command, $command === DesignRegister::COMPOSED ? 'composed' : 'why' => $words, 'keeps' => $keeps] + ($rows[$page] ?? []));
        $register->write($rows);
        echo "written\n";
        break;
    case 'count':
        break;
    default:
        $fail('build | page <words> | composed <template> "<what>" | apart <template> "<why>" | count');
}

$table = [];
foreach ($rows as $page => $held) {
    [$product, $family] = DesignRegister::placeOf($page);
    foreach (["$product/$family", "$product", 'all'] as $line) {
        $table[$line] ??= ['pages' => 0, 'composed' => 0, 'apart' => 0, 'waits' => 0, 'windows' => 0, 'forms' => 0, 'tables' => 0, 'fields' => 0, 'uploads' => 0];
        $table[$line]['pages']++;
        $table[$line][$held['state']]++;
        foreach (['windows', 'forms'] as $part) {
            $table[$line][$part] += count($held[$part] ?? []);
        }
        foreach (['tables', 'fields', 'uploads'] as $part) {
            $table[$line][$part] += $held[$part] ?? 0;
        }
    }
}
ksort($table);
$write = static fn (string $name, array $counts): string => '| ' . implode(' | ', [$name, ...array_values($counts)]) . " |\n";
$head = "| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |\n|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|\n";
if ($command === 'count') {
    foreach ($table as $name => $counts) {
        printf("%-34s %s\n", $name, implode(' ', array_map(static fn (string $part, int $count): string => "$part $count", array_keys($counts), $counts)));
    }
    exit(0);
}

$products = ['platform' => 'The platform panel', 'vendor' => 'The vendor panel', 'website' => 'The website', 'papers' => 'Letters and sheets'];
$text = <<<'MD'
# The register of the design

Every page, window, paper and letter this repository can draw, one row each, and what was composed there. `php scripts/design/register.php build` reads the templates again and writes the counts below; `tests/Unit/Architecture/EveryPageIsInTheDesignRegisterTest.php` fails when a page has no row, when a row said to be composed still wears the old look, and when more pages wait than before.

- **composed**: drawn anew by the rules of [the design system](../README.md), looked at in light and dark, Arabic and English, wide and on a phone. The row says in a sentence what stands there.
- **nothing to compose**: it hands on data to a script, a sheet or a machine. The row says why.
- **waiting**: still in the look it had before.

The screens of the two phone apps have a register of the same kind in `lavkooapp` and `lavkooappseller`.


MD;
$text .= $head . $write('**All**', $table['all']);
foreach ($products as $product => $name) {
    if (isset($table[$product])) {
        $text .= $write("[$name](#" . strtolower(str_replace(' ', '-', $name)) . ')', $table[$product]);
    }
}
foreach ($products as $product => $name) {
    $text .= "\n## $name\n\n" . $head;
    foreach ($table as $line => $counts) {
        if (str_starts_with($line, "$product/")) {
            $text .= $write('[' . substr($line, strlen($product) + 1) . "]($line.json)", $counts);
        }
    }
}
file_put_contents("$root/" . DesignRegister::FOLDER . '/README.md', $text);
