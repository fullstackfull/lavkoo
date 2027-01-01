<?php

/**
 * Says where the repository of a shop has drifted from the core it is made of: what differs, what is absent and what stands there alone, once the shop's own
 * names are written in the place of the core's and its allowed list is taken off. It reads both repositories as they were committed and changes neither.
 *
 *   php scripts/ci/drift-from-the-core.php --core=<clone of the core> --shop=<clone of the shop> --names=<names.tsv> [--allowed=<allowed.txt>]
 *       [--at=<revision of the core, HEAD>] [--strict]
 *
 * names.tsv    one name a line, "<as the core writes it>\t<as the shop writes it>": replaced in paths and in every text file, in the order of the lines.
 * allowed.txt  one path a line that may differ, `*` for anything ("config/home.php", "resources/lang/*"); what stands after `#` is the reason.
 * --at         the revision the shop was last brought to, so that what the core did since is not counted as drift.
 *
 * It answers 0 whatever it finds, as it is there to be read; --strict answers 1 when there is drift. 2 is a question it could not read.
 */

/** What is never carried from the core to a shop: keys, a shop's own settings and copies of data. */
function isLeftToTheShop(string $path): bool
{
    $parts = explode('/', strtolower($path));
    $file = (string) end($parts);
    $isACopy = in_array('backup', array_slice($parts, 0, -1), true)
        && array_slice($parts, 0, 2) !== ['installation', 'backup'] && array_slice($parts, 0, 3) !== ['app', 'services', 'backup'];

    return $isACopy
        || preg_match('/^(apple-authkey|error_log)|\.(p8|key|pem|jks|p12|keystore)$/', $file) === 1
        || in_array($file, ['test123.php', 'test456.php', 'google-services.json', 'googleservice-info.plist', 'firebase_options.dart'], true)
        || str_starts_with($file, '.env') && $file !== '.env.example'
        || count($parts) === 1 && str_ends_with($file, '.sql');
}

/** What the core holds for itself, being a shop as well: it is never carried, and a shop where it stands has something that is not its own. */
function isOfTheCoreAlone(string $path): bool
{
    return str_starts_with($path, 'database/data/only-in-this-shop/');
}

/** @return array<string, string> the name in the core => the name in the shop */
function namesOf(string $file): array
{
    $names = [];
    foreach (linesOf($file) as $line) {
        $pair = explode("\t", $line);
        count($pair) === 2 && trim($pair[0]) !== '' && trim($pair[1]) !== '' && !str_contains($pair[1], '/') || refuse("$file: a line is not \"<core>\\t<shop>\": $line");
        $names[$pair[0]] = $pair[1];
    }

    return $names === [] ? refuse("$file names nothing") : $names;
}

/** @return list<string> */
function allowedOf(?string $file): array
{
    return $file === null ? [] : array_values(array_filter(array_map(static fn (string $line): string => trim(explode('#', $line, 2)[0]), linesOf($file))));
}

/** @return list<string> */
function linesOf(string $file): array
{
    is_file($file) && is_readable($file) || refuse("$file is not there");

    return array_values(array_filter(preg_split('/\r?\n/', (string) file_get_contents($file)), static fn (string $line): bool => trim($line) !== ''));
}

/** @return array<string, string> path => object id, without what is left to the shop and without repositories inside the repository */
function filesOf(string $repository, string $revision): array
{
    $files = [];
    foreach (explode("\0", (string) stream_get_contents(git($repository, ['ls-tree', '-rz', '--full-tree', $revision])[1])) as $row) {
        if (preg_match('/^\d+ blob ([0-9a-f]+)\t(.+)$/s', $row, $found) === 1 && !isLeftToTheShop($found[2])) {
            $files[$found[2]] = $found[1];
        }
    }

    return $files === [] ? refuse("$repository holds nothing at $revision") : $files;
}

/** @return array{resource, resource} what is written to git and what it answers */
function git(string $repository, array $words): array
{
    static $running = [];
    $running[] = proc_open(['git', '-C', $repository, ...$words], [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes);

    return [$pipes[0], $pipes[1]];
}

/** @param array{resource, resource} $git a running `cat-file --batch` */
function textOf(array $git, string $id): string
{
    fwrite($git[0], $id . "\n");
    $size = (int) (explode(' ', (string) fgets($git[1]))[2] ?? 0);
    $text = $size === 0 ? '' : (string) stream_get_contents($git[1], $size);
    fgets($git[1]);

    return $text;
}

/** A name of another length makes a formatter break its lines elsewhere, and set or take the comma before a bracket. */
function withoutItsSpaces(string $text): string
{
    return str_contains($text, "\0") ? $text : (string) preg_replace(['/\s+/', '/,(?=[)\]}])/'], '', $text);
}

/** @param list<string> $patterns */
function firstThatAllows(string $path, array $patterns): ?string
{
    foreach ($patterns as $pattern) {
        if (fnmatch($pattern, $path) || str_ends_with($pattern, '/') && str_starts_with($path, $pattern)) {
            return $pattern;
        }
    }

    return null;
}

function refuse(string $why): never
{
    fwrite(STDERR, $why . PHP_EOL);
    exit(2);
}

$asked = getopt('', ['core:', 'shop:', 'names:', 'allowed:', 'at:', 'strict']);
foreach (['core', 'shop', 'names'] as $needed) {
    isset($asked[$needed]) || refuse("--$needed is needed");
}
$names = namesOf($asked['names']);
$allowed = allowedOf($asked['allowed'] ?? null);
$inTheShopsNames = static fn (string $text): string => str_replace(array_keys($names), array_values($names), $text);

$ofTheShop = filesOf($asked['shop'], 'HEAD');
$drift = ['Differs from the core' => [], 'Is absent from the shop' => [], 'Stands in the shop alone' => []];
$seen = [];
$onlyInItsSpaces = 0;
$inTheCore = git($asked['core'], ['cat-file', '--batch']);
$inTheShop = git($asked['shop'], ['cat-file', '--batch']);
foreach (filesOf($asked['core'], $asked['at'] ?? 'HEAD') as $path => $id) {
    if (isOfTheCoreAlone($path)) {
        continue;
    }
    $here = $inTheShopsNames($path);
    $seen[$here] = true;
    if (!isset($ofTheShop[$here])) {
        $drift['Is absent from the shop'][] = $here;
        continue;
    }
    if ($ofTheShop[$here] === $id) {
        continue;
    }
    $theirs = textOf($inTheCore, $id);
    $theirs = str_contains($theirs, "\0") ? $theirs : $inTheShopsNames($theirs);
    $its = textOf($inTheShop, $ofTheShop[$here]);
    match (true) {
        $theirs === $its => null,
        withoutItsSpaces($theirs) === withoutItsSpaces($its) => $onlyInItsSpaces++,
        default => $drift['Differs from the core'][] = $here,
    };
}
$drift['Stands in the shop alone'] = array_values(array_diff(array_keys($ofTheShop), array_keys($seen)));

$isFound = false;
$used = [];
foreach ($drift as $what => $paths) {
    $said = [];
    foreach ($paths as $path) {
        $by = firstThatAllows(path: (string) $path, patterns: $allowed);
        $by === null ? $said[] = $path : $used[$by] = true;
    }
    sort($said);
    $isFound = $isFound || $said !== [];
    echo "$what: " . count($said) . ' (' . (count($paths) - count($said)) . ' allowed)' . PHP_EOL;
    foreach ($said as $path) {
        echo "  $path" . PHP_EOL;
    }
}
echo $onlyInItsSpaces === 0 ? '' : "Differ in their spaces and line breaks alone: $onlyInItsSpaces" . PHP_EOL;
foreach (array_diff($allowed, array_keys($used)) as $pattern) {
    echo "Allowed, but nothing there differs any more: $pattern" . PHP_EOL;
}
exit($isFound && isset($asked['strict']) ? 1 : 0);
