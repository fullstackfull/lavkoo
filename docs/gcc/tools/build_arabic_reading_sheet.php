#!/usr/bin/env php
<?php

/**
 * Writes the sheet a native Arabic reader works from (master tracker m:311, i:412; review R5): every Arabic text this programme added, ONCE, with the English it stands
 * for and the place it is shown, what speaks of money, tax or law first.
 *
 *   php docs/gcc/tools/build_arabic_reading_sheet.php            the platform: docs/gcc/reviews/R5-arabic-texts-of-the-platform.md
 *   php docs/gcc/tools/build_arabic_reading_sheet.php --check [<sheet>]    names every text that is missing from it, or on it and gone
 *   php docs/gcc/tools/build_arabic_reading_sheet.php --apps lavkooapp=<checkout> lavkooappseller=<checkout>
 *                                                                the apps: docs/gcc/reviews/R5-arabic-texts-of-the-apps.md
 *
 * `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md` is the record of which line came with which pull request, and `scripts/ci/arabic-review-guard.php` holds a change to it. It begins at
 * the programme's fourteenth merge and names a text once for each file and key; nobody can read it as a text. This sheet begins at the last commit before the programme and
 * names a text once. A text that stood in the platform's Arabic files before the programme is counted and not listed: it was there, and only its place is new.
 *
 * It needs the whole history, and says so where there is none.
 */

declare(strict_types=1);

const ROOT = __DIR__ . '/../../..';
/** The last commit of `main` before the programme. */
const BEFORE = '55e3dd0e';
const PLATFORM_SHEET = 'docs/gcc/reviews/R5-arabic-texts-of-the-platform.md';
const APPS_SHEET = 'docs/gcc/reviews/R5-arabic-texts-of-the-apps.md';

/** Where the platform keeps its Arabic. `ks`, `ae` and `sa` are three countries of one language. */
const LOCALES = ['sa', 'ae', 'ks'];
const FILES = ['messages.php', 'new-messages.php'];
/** The sentences a form refuses a field with: nested, so read line by line; `ae` and `ks` answer with this file. */
const REFUSALS = 'resources/lang/sa/validation.php';
const PLACES = 'database/data/address/gcc';
const ARABIC = '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u';

/** The same letters as git reads them, byte by byte. It may name a file too many, and never one too few. */
const ARABIC_IN_BYTES = '[\xD8-\xDB][\x80-\xBF]|\xDD[\x90-\xBF]|\xE0[\xA2\xA3]|\xEF[\xAD-\xBB]';

/** Arabic in code that no page shows: it is compared with what somebody typed. */
const NEVER_SHOWN = [
    'app/Services/Address/AddressCountry.php' => 'the ways a country\'s name is written in an old address',
    'app/Services/Fulfillment/Support/MarketPhone.php' => 'the Arabic digits of a telephone number',
    'app/Services/Storefront/AppLanguageCode.php' => 'what a shop may call its Arabic',
];

/** Each app's own first commit and the last one before the programme changed a text. */
const APPS_BEFORE = ['lavkooapp' => '7bde7c1', 'lavkooappseller' => '8ea0092'];

const SENSITIVE = '/wallet|refund|\btax|vat\b|price|\bpay|money|cash|amount|balance|payout|withdraw|commission|invoice|credit|debit|currenc|fee\b|cost|discount|coupon|loyalty|point|terms|privacy|policy|legal|consent|agree|law|licen|company|entity|customs|duty|charge|settle|bank|delete|erase'
    . '|محفظ|استرداد|ضريب|سعر|دفع|مبلغ|رصيد|سحب|عمول|فاتور|عمل[ةت]|خصم|قسيم|نقاط|شروط|خصوصي|سياس|قانون|موافق|رسوم|جمرك|حذف/iu';

const SHOWN_IN = [
    'the panel of the platform' => '#^(resources/views/(admin-views|layouts/admin)|app/Http/Controllers/Admin|Modules/[^/]+/resources/views/admin)#i',
    'the panel of a shop' => '#^(resources/views/(vendor-views|layouts/vendor)|app/Http/Controllers/Vendor)#i',
    'the website' => '#^(resources/themes|app/Http/Controllers/(Web|Customer|Payment_Methods))#',
    'the apps' => '#^app/Http/Controllers/RestAPI#',
    'a message or a paper' => '#^(resources/views/(email|invoice)|app/(Mail|Notifications|Events|Listeners))#i',
];

function stop(string $why): never
{
    fwrite(STDERR, 'build_arabic_reading_sheet: ' . $why . "\n");
    exit(2);
}

function git(string $repository, string ...$arguments): ?string
{
    $process = proc_open(['git', '-C', $repository, '-c', 'core.quotepath=false', ...$arguments], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['LC_ALL' => 'C'] + getenv());
    $output = (string) stream_get_contents($pipes[1]);

    return proc_close($process) === 0 ? $output : null;
}

/**
 * Every line of Arabic the programme wrote anywhere else a customer or a member of staff could meet it: a page, a seeder, a class. `docs/`, `tests/` and what is built or
 * vendored are left out for the reasons `scripts/ci/arabic-review-guard.php` gives, and the two files of NEVER_SHOWN for the reason written beside each.
 *
 * @return list<array{arabic: string, english: string, where: string, names: string}>
 */
function linesOutsideTheLanguageFiles(): array
{
    $paths = git(ROOT, 'grep', '-lP', ARABIC_IN_BYTES, '--', '.',
        ...array_map(static fn (string $left): string => ':(exclude)' . $left, ['docs', 'tests', 'public', 'vendor', 'node_modules', 'storage', 'resources/lang', PLACES, ...array_keys(NEVER_SHOWN)]));
    $rows = [];
    foreach ([...array_filter(explode("\n", (string) $paths)), REFUSALS] as $path) {
        $then = array_flip(array_map(trim(...), explode("\n", git(ROOT, 'show', BEFORE . ':' . $path) ?? '')));
        foreach (explode("\n", (string) file_get_contents(ROOT . '/' . $path)) as $line) {
            if (preg_match(ARABIC, $line) === 1 && !isset($then[trim($line)])) {
                $rows[trim($line)] = ['arabic' => trim($line), 'english' => '', 'where' => shownIn([$path]), 'names' => "`{$path}`"];
            }
        }
    }

    return array_values($rows);
}

/** @return array<string, string> the texts of a language file as it was at a commit, or as it stands in the tree */
function texts(string $path, ?string $commit): array
{
    if ($commit === null) {
        return array_filter((array) (is_file(ROOT . '/' . $path) ? include ROOT . '/' . $path : []), is_string(...));
    }
    $kept = tempnam(sys_get_temp_dir(), 'words');
    file_put_contents($kept, git(ROOT, 'show', "{$commit}:{$path}") ?? '<?php return [];');
    $texts = include $kept;
    unlink($kept);

    return array_filter((array) $texts, is_string(...));
}

/** @return array<string, string> every text of a locale, the newer file last as the platform reads it */
function locale(string $locale, ?string $commit): array
{
    return array_replace(...array_map(static fn (string $file): array => texts("resources/lang/{$locale}/{$file}", $commit), FILES));
}

function cell(string $text): string
{
    return str_replace(['|', "\r", "\n"], ['\\|', '', '<br>'], trim($text));
}

/** @return array<string, list<string>> the files each key is asked for in, by a literal `translate('key')` or as a word between quotes */
function placesOfKeys(array $keys): array
{
    $wanted = array_flip($keys);
    $places = [];
    foreach (['app', 'Modules', 'resources/views', 'resources/themes', 'config', 'routes'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . '/' . $directory, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all('/([\'"])((?:(?!\1)[^\\\\\n])+)\1/u', (string) file_get_contents($file->getPathname()), $words);
            foreach (array_unique($words[2]) as $word) {
                $key = isset($wanted[$word]) ? $word : (isset($wanted[$plain = str_replace(' ', '_', $word)]) ? $plain : null);
                if ($key !== null) {
                    $places[$key][] = substr($file->getPathname(), strlen(ROOT) + 1);
                }
            }
        }
    }

    return $places;
}

function shownIn(array $paths): string
{
    $shown = [];
    foreach ($paths as $path) {
        foreach (SHOWN_IN as $place => $pattern) {
            if (preg_match($pattern, $path) === 1) {
                $shown[$place] = true;
            }
        }
    }

    return $shown === [] ? ($paths === [] ? 'a name put together in code' : 'a shared part of the platform') : implode(', ', array_keys(array_intersect_key(SHOWN_IN, $shown)));
}

/** @param list<array{arabic: string, english: string, where: string, names: string}> $rows */
function table(array $rows, int &$number): string
{
    $lines = "| # | Arabic | English | Shown in | Key and files | Right? | Better words |\n|---:|---|---|---|---|---|---|\n";
    foreach ($rows as $row) {
        $lines .= sprintf("| %d | %s | %s | %s | %s | | |\n", ++$number, cell($row['arabic']), cell($row['english']), $row['where'], $row['names']);
    }

    return $lines;
}

/** @param list<array{arabic: string, english: string, where: string, names: string}> $rows @return array{0: list<array>, 1: list<array>} */
function sensitiveFirst(array $rows): array
{
    $sensitive = static fn (array $row): bool => preg_match(SENSITIVE, $row['arabic'] . ' ' . $row['english'] . ' ' . $row['names']) === 1;

    return [array_values(array_filter($rows, $sensitive)), array_values(array_filter($rows, static fn (array $row): bool => !$sensitive($row)))];
}

/** @return list<string> the Arabic of every numbered row. Where a text is shown moves with the code and makes no sheet wrong. */
function textsOf(string $sheet): array
{
    preg_match_all('/^\| \d+ \| (.*?) (?<!\\\\)\| /mu', $sheet, $rows);

    return $rows[1];
}

const HOW_TO_READ = <<<'TEXT'
**What the reader is asked.** Read the Arabic beside the English. In "Right?" write `yes`, or `no` and the better words in the last column. A word that is right and not
how a shop would say it is a `no`. What stands between colons or braces (`:name`, `{code}`) is filled in by the platform and has to stay. Nothing here has been read by a native
reader yet; whoever reads writes their name, the day and the commit at the foot, and the outcome is recorded in [REVIEW_GATES.md](../REVIEW_GATES.md) under R5.


TEXT;

const FOOT = <<<'TEXT'

## Who read it

| Reader | Day | Commit | Right | Changed | Notes |
|---|---|---|---:|---:|---|
| | | | | | |

TEXT;

function platformSheet(): string
{
    $before = [];
    $now = [];
    foreach (LOCALES as $locale) {
        $before[$locale] = locale($locale, BEFORE);
        $now[$locale] = locale($locale, null);
    }
    $stood = array_flip(array_map(trim(...), array_merge(...array_map(array_values(...), array_values($before)))));
    $english = array_replace(texts('resources/lang/en/messages.php', null), texts('resources/lang/en/new-messages.php', null));

    $texts = [];
    $copies = array_fill_keys(LOCALES, 0);
    foreach ($now as $locale => $entries) {
        foreach ($entries as $key => $text) {
            if (preg_match(ARABIC, $text) !== 1 || ($before[$locale][$key] ?? null) === $text) {
                continue;
            }
            if (isset($stood[trim($text)])) {
                $copies[$locale]++;
                continue;
            }
            $texts[trim($text)][(string) $key][] = $locale;
        }
    }

    $places = placesOfKeys(array_map(strval(...), array_merge(...array_map(array_keys(...), array_values($texts)))));
    $rows = [];
    foreach ($texts as $text => $keys) {
        $names = [];
        $in = [];
        foreach ($keys as $key => $locales) {
            $names[] = '`' . cell((string) $key) . '` (' . implode(', ', $locales) . ')';
            array_push($in, ...($places[$key] ?? []));
        }
        $said = array_unique(array_map(static fn (int|string $key): string => $english[$key] ?? str_replace('_', ' ', (string) $key), array_keys($keys)));
        $rows[] = ['arabic' => (string) $text, 'english' => implode(' / ', $said), 'where' => shownIn($in), 'names' => implode('<br>', $names)];
    }

    array_push($rows, ...linesOutsideTheLanguageFiles());

    $named = [];
    foreach (glob(ROOT . '/' . PLACES . '/*.json') ?: [] as $file) {
        array_walk_recursive_places(json_decode((string) file_get_contents($file), true), basename($file), $named);
    }

    [$first, $rest] = sensitiveFirst($rows);
    $number = 0;
    $copied = array_sum($copies);
    $byLocale = implode(', ', array_map(static fn (string $locale): string => "`{$locale}` " . number_format($copies[$locale]), LOCALES));
    $hidden = implode('; ', array_map(static fn (string $path, string $what): string => "`{$path}` ({$what})", array_keys(NEVER_SHOWN), NEVER_SHOWN));

    return "# R5: the Arabic texts of the platform, for a native reader\n\n"
        . "Written by `php docs/gcc/tools/build_arabic_reading_sheet.php`, never by hand; `tests/Unit/Ci/TheArabicReadingSheetHoldsEveryTextTest.php` refuses it when a text is missing.\n\n"
        . HOW_TO_READ
        . '**What is here.** ' . number_format(count($rows)) . ' different texts and ' . count($named) . ' names of places, each once: everything in Arabic that the platform holds now and' . "\n"
        . 'did not hold at `' . BEFORE . '`, the last commit before this programme. The keys say which files hold a text: `sa`, `ae` and `ks` are three countries of one language.' . "\n\n"
        . '**What is not here.** ' . number_format($copied) . " places that took a text the platform already had in another Arabic file or under another key ({$byLocale}): the words are the installation's, and\n"
        . "only their place is new. Three files hold Arabic that no page shows: {$hidden}.\n\n"
        . '## 1. Money, tax, law, consent and deletion (' . count($first) . ")\n\nA wrong word here is a promise or a refusal the platform did not mean, so it is read first.\n\n" . table($first, $number)
        . "\n## 2. Everything else (" . count($rest) . ")\n\n" . table($rest, $number)
        . "\n## 3. Names of regions and cities (" . count($named) . ")\n\n" . table($named, $number)
        . FOOT;
}

/** Every pair of an English and an Arabic name in a file of places, whatever the file calls the two. */
function array_walk_recursive_places(mixed $value, string $file, array &$named): void
{
    if (!is_array($value)) {
        return;
    }
    $arabic = $value['ar'] ?? $value['name_ar'] ?? null;
    if (is_string($arabic) && preg_match(ARABIC, $arabic) === 1) {
        $english = $value['en'] ?? $value['name_en'] ?? $value['name'] ?? '';
        $named[] = ['arabic' => $arabic, 'english' => is_string($english) ? $english : '', 'where' => 'an address', 'names' => "`{$file}`"];
    }
    foreach ($value as $child) {
        array_walk_recursive_places($child, $file, $named);
    }
}

/** @param array<string, string> $checkouts */
function appsSheet(array $checkouts): string
{
    $sheet = "# R5: the Arabic texts of the two apps, for a native reader\n\n"
        . "Written by `php docs/gcc/tools/build_arabic_reading_sheet.php --apps lavkooapp=<checkout> lavkooappseller=<checkout>`, never by hand. Write it again after a change of either app's\n"
        . "`assets/language/ar.json`.\n\n" . HOW_TO_READ;
    $number = 0;
    foreach (APPS_BEFORE as $app => $before) {
        $checkout = $checkouts[$app] ?? stop("no checkout of {$app} was given.");
        $head = trim(git($checkout, 'rev-parse', 'HEAD') ?? stop("{$checkout} is no checkout."));
        $at = static fn (string $commit, string $language): array => (array) json_decode(git($checkout, 'show', "{$commit}:assets/language/{$language}.json") ?? stop("{$app} has no {$commit}."), true);
        $then = $at($before, 'ar');
        $english = $at($head, 'en');
        $rows = [];
        foreach ($at($head, 'ar') as $key => $text) {
            if (is_string($text) && preg_match(ARABIC, $text) === 1 && ($then[$key] ?? null) !== $text) {
                $rows[trim($text)][] = (string) $key;
            }
        }
        $listed = [];
        foreach ($rows as $text => $keys) {
            $listed[] = [
                'arabic' => (string) $text,
                'english' => implode(' / ', array_unique(array_map(static fn (string $key): string => (string) ($english[$key] ?? str_replace('_', ' ', $key)), $keys))),
                'where' => 'the app',
                'names' => implode('<br>', array_map(static fn (string $key): string => '`' . cell($key) . '`', $keys)),
            ];
        }
        [$first, $rest] = sensitiveFirst($listed);
        $sheet .= "## {$app}: " . count($listed) . " texts\n\nWhat `assets/language/ar.json` holds at `{$head}` and did not hold at `{$before}`, the last commit before this programme.\n\n"
            . '### Money, tax, law, consent and deletion (' . count($first) . ")\n\n" . table($first, $number)
            . "\n### Everything else (" . count($rest) . ")\n\n" . table($rest, $number) . "\n";
    }

    return rtrim($sheet) . "\n" . FOOT;
}

$arguments = array_slice($argv, 1);
if (($arguments[0] ?? '') === '--apps') {
    $checkouts = [];
    foreach (array_slice($arguments, 1) as $argument) {
        [$app, $checkout] = explode('=', $argument, 2) + [1 => ''];
        $checkouts[$app] = $checkout;
    }
    file_put_contents(ROOT . '/' . APPS_SHEET, appsSheet($checkouts));
    echo APPS_SHEET . " is written.\n";
    exit(0);
}

if (git(ROOT, 'cat-file', '-e', BEFORE . '^{commit}') === null) {
    stop('this clone does not reach ' . BEFORE . ', the commit the sheet is counted from.');
}

$sheet = platformSheet();
if (in_array('--check', $arguments, true)) {
    $kept = (string) file_get_contents($arguments[1] ?? ROOT . '/' . PLATFORM_SHEET);
    $missing = array_diff(textsOf($sheet), textsOf($kept));
    $gone = array_diff(textsOf($kept), textsOf($sheet));
    foreach (['is not on it' => $missing, 'is on it and is no text of the platform any more' => $gone] as $what => $texts) {
        foreach ($texts as $text) {
            fwrite(STDERR, "{$what}: {$text}\n");
        }
    }
    if ($missing !== [] || $gone !== []) {
        fwrite(STDERR, PLATFORM_SHEET . " does not hold the texts of this tree. Run php docs/gcc/tools/build_arabic_reading_sheet.php\n");
        exit(1);
    }
    echo PLATFORM_SHEET . " holds every text.\n";
    exit(0);
}
file_put_contents(ROOT . '/' . PLATFORM_SHEET, $sheet);
echo PLATFORM_SHEET . " is written.\n";
