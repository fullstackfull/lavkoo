<?php

/**
 * Builds `docs/operations/environment.md`: every name of `.env` the shop reads, the file that reads it and whether the example file has a line for it.
 * Names only, never a value. `tests/Unit/Deploy/EveryNameOfTheEnvironmentIsListedTest` runs it with --check.
 *
 * Usage: php docs/gcc/tools/build_environment_register.php [--check]
 */

const ROOT_OF_THE_SHOP = __DIR__ . '/../../..';
const ENVIRONMENT_REGISTER = 'docs/operations/environment.md';
const WHERE_NAMES_ARE_READ = ['config', 'app', 'bootstrap', 'routes', 'database', 'Modules'];

/** @return array<string, list<string>> names by the file that reads them */
function namesByFile(): array
{
    $names = [];

    foreach (array_filter(WHERE_NAMES_ARE_READ, static fn (string $folder): bool => is_dir(ROOT_OF_THE_SHOP . '/' . $folder)) as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_OF_THE_SHOP . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = $folder . substr($file->getPathname(), strlen(ROOT_OF_THE_SHOP . '/' . $folder));
            if ($file->getExtension() !== 'php' || str_starts_with($path, 'bootstrap/cache/')) {
                continue;
            }
            $found = namesReadIn((string) file_get_contents($file->getPathname()));
            if ($found !== []) {
                $names[$path] = $found;
            }
        }
    }
    uksort($names, static fn (string $a, string $b): int => [!str_starts_with($a, 'config/'), $a] <=> [!str_starts_with($b, 'config/'), $b]);

    return $names;
}

/** @return list<string> */
function namesReadIn(string $source): array
{
    $tokens = array_values(array_filter(token_get_all($source), static fn (array|string $token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $names = [];

    foreach ($tokens as $index => $token) {
        $isTheHelper = is_array($token) && in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) && ltrim($token[1], '\\') === 'env'
            && !(is_array($tokens[$index - 1] ?? null) && in_array($tokens[$index - 1][0], [T_OBJECT_OPERATOR, T_FUNCTION], true));
        $name = $tokens[$index + 2] ?? null;
        if ($isTheHelper && ($tokens[$index + 1] ?? null) === '(' && is_array($name) && $name[0] === T_CONSTANT_ENCAPSED_STRING) {
            $names[] = trim($name[1], '\'"');
        }
    }
    $names = array_values(array_unique($names));
    sort($names);

    return $names;
}

function environmentRegister(): string
{
    preg_match_all('/^\s*#?\s*([A-Z][A-Z0-9_]*)\s*=/m', (string) @file_get_contents(ROOT_OF_THE_SHOP . '/.env.example'), $lines);
    $inTheExample = array_flip($lines[1]);
    $byFile = namesByFile();
    $all = array_unique(array_merge(...array_values($byFile)));

    $page = "# The names of `.env`\n\n"
        . "Written by `php docs/gcc/tools/build_environment_register.php`, not by hand. Every name the shop reads, by the file that reads it: what it is for and what counts without it stand there.\n"
        . "A name without a mark has no line in `.env.example`: the shop runs without it.\n\n"
        . count($all) . ' names, ' . count(array_intersect_key(array_flip($all), $inTheExample)) . " of them in the example file.\n";

    foreach ($byFile as $file => $names) {
        $page .= "\n## `$file`\n\n";
        foreach ($names as $name) {
            $page .= "- `$name`" . (isset($inTheExample[$name]) ? ' (in the example file)' : '') . "\n";
        }
    }

    return $page;
}

$register = environmentRegister();
$written = ROOT_OF_THE_SHOP . '/' . ENVIRONMENT_REGISTER;

if (in_array('--check', $argv, true)) {
    exit((string) @file_get_contents($written) === $register ? 0 : 1);
}
file_put_contents($written, $register);
echo ENVIRONMENT_REGISTER, ' written', PHP_EOL;
