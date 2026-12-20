<?php

/**
 * Keeps every `axis:line` criterion reference in this programme's live documents pointing at the criterion it was written for.
 *
 * The documents cite a criterion by its LINE in the axis card -- `m:615` means line 615 of `docs/gcc/tracker/axis-m-*.md`. A line number is
 * not an identity: insert a criterion above and every reference below it names something else, silently. Measured 2026-12-18 over all 603
 * references, recovering each one's intended target from the commit that introduced it: 253 still named their criterion, 175 named ANOTHER
 * criterion and 150 named no criterion at all. The dangerous half is the first: the owner register's row for the point-of-sale question
 * cited `m:615`, which was that criterion when written (`7df7b0f0`) and today is a MET criterion about legal texts three lines away, so a
 * reader following the register's own pointer for an open decision reads "answered".
 *
 * This register pins each reference to the criterion it names, by the first {@see PREFIX_LENGTH} characters of that criterion's text. The
 * number is then derived from the pin and not the other way round: a criterion can move as often as the cards are edited, and repointing is
 * mechanical rather than a judgement. Once a reference has been resolved to a line, its pin is rewritten from THAT criterion's text, so a
 * note rewritten inside the first 60 characters does not leave the register disagreeing with the card it just matched.
 *
 * WHY THE DEFAULT MODE REPOINTS AND DOES NOT REBUILD: a generator that rebuilt this file from the documents as they stand would bless
 * whatever each reference now points at, which is exactly the drift the register exists to catch -- the same trap `CLAUDE.md` records for
 * `graphify update`. So the default reads the committed pins and moves the DOCUMENTS; `--adopt` is the only mode that changes a pin, and it
 * says so line by line.
 *
 * `tests/Unit/Ci/EveryCriterionReferenceNamesTheCriterionItWasWrittenForTest` runs `--check`, so a card edit that moves a criterion fails
 * the suite until the references are repointed.
 *
 * Usage: php docs/gcc/tools/build_criterion_reference_register.php [--check|--adopt] [--quiet]
 *   (no flag)  repoint the live documents from the committed pins and rewrite the register's line numbers
 *   --check    print nothing, write nothing, exit 1 when a reference does not land on its pinned criterion or is not registered
 *   --adopt    rebuild the pins from the documents as they stand -- blesses current drift, so read what it prints
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';
const REGISTER = 'docs/gcc/criterion-references.json';
const TRACKER = 'docs/gcc/tracker';

/**
 * How much of a criterion's text identifies it.
 *
 * Not its "headline" -- the sentence before the parenthetical note -- because that is extracted by balancing parentheses back from the end
 * and a note holding nested parentheses moves the boundary, which made a first pass call three correct references broken. A fixed prefix of
 * the text is stable under every note rewrite this programme does. 60 characters leaves 4 criteria sharing a prefix with another in the same
 * axis, which {@see collisions()} reports and the test asserts stays knowable.
 */
const PREFIX_LENGTH = 60;

/** The shortest prefix that still identifies a criterion, when a pin has to be shortened past a rewritten note. */
const SHORTEST_PIN = 30;

/** A criterion row of an axis card: the status bracket, then the criterion. */
const CRITERION = '/^\s*-\s*\[(MET|CODED|MISSING|PARTIAL|N\/A|WITHDRAWN)\]\s*(.*)$/';

/** A reference to one: the axis letter and the line, in backticks, as every document of this programme writes it. */
const REFERENCE = '/`([a-m]):(\d{1,4})`/';

/**
 * Documents whose references are NOT kept in step by this tool, and why.
 *
 * A dated record under `audits/` and a `handoffs/` file say what was true on their date; repointing one would edit history to match a tree
 * it never saw. They hold 156 of the 325 drifted references and are deliberately left as written. `tools/` is excluded because this file and
 * its test quote reference syntax as examples.
 *
 * The eight named files are GENERATED, each by a tool under `docs/gcc/tools/`, and their references are DERIVED from a source this tool does
 * keep in step: the blocked list's two groups of ids are computed from `OWNER_DECISION_REGISTER.md`'s own citations, and the dashboard's from
 * the blocked list's. Repointing a generated file would be undone by its next build, and repointing its source fixes it at that build
 * instead -- which is also the proof the repair worked, because the generated groups shrink.
 */
const NOT_KEPT_IN_STEP = [
    'docs/gcc/audits/',
    'docs/gcc/handoffs/',
    'docs/gcc/tools/',
    'docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md',
    'docs/gcc/WHAT-EACH-OWNER-DECISION-UNBLOCKS.md',
    'docs/gcc/FINAL_COMPLETION_DASHBOARD.md',
    'docs/gcc/MIGRATION_REGISTER.md',
    'docs/gcc/OPEN_QUESTIONS.md',
    'docs/gcc/CI_PER_HEAD.md',
    'docs/gcc/PR_LEDGER.md',
    'docs/gcc/INTEGRATION_PR_STATE.md',
];

/** @return array<string, list<string>> axis letter => the card's lines */
function axisCards(): array
{
    $cards = [];
    foreach (glob(REPOSITORY_ROOT . '/' . TRACKER . '/axis-*.md') ?: [] as $path) {
        $letter = explode(separator: '-', string: basename(path: $path))[1];
        $cards[$letter] = explode(separator: "\n", string: (string) file_get_contents(filename: $path));
    }
    ksort($cards);

    return $cards;
}

/** The criterion's own text, without the status bracket, or null where the line is not a criterion. */
function criterionAt(array $lines, int $line): ?string
{
    $text = $lines[$line - 1] ?? null;
    if ($text === null || preg_match(pattern: CRITERION, subject: $text, matches: $found) !== 1) {
        return null;
    }

    return trim(string: $found[2]);
}

/** @return list<string> the live documents, in a fixed order */
function liveDocuments(): array
{
    $documents = [];
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(directory: REPOSITORY_ROOT . '/docs/gcc'));
    foreach ($walk as $entry) {
        if (!$entry->isFile() || !str_ends_with(haystack: $entry->getFilename(), needle: '.md')) {
            continue;
        }
        $relative = str_replace(search: realpath(path: REPOSITORY_ROOT) . '/', replace: '', subject: (string) $entry->getRealPath());
        foreach (NOT_KEPT_IN_STEP as $excluded) {
            if (str_starts_with(haystack: $relative, needle: $excluded)) {
                continue 2;
            }
        }
        $documents[] = $relative;
    }
    sort($documents);

    return $documents;
}

/**
 * @return array<string, list<string>> document => the `axis:line` references it cites
 *
 * Keyed by document because a reference's meaning is per document and not global: measured 2026-12-18, 63 references are pinned to two
 * different criteria by two documents, because each was written when the axis card had a different criterion on that line. `m:615` means
 * the point-of-sale criterion where the owner register wrote it and the selling-entity criterion where axis D did.
 */
function referencesInLiveDocuments(): array
{
    $cited = [];
    foreach (liveDocuments() as $document) {
        $text = (string) file_get_contents(filename: REPOSITORY_ROOT . '/' . $document);
        preg_match_all(pattern: REFERENCE, subject: $text, matches: $found, flags: PREG_SET_ORDER);
        $references = [];
        foreach ($found as $reference) {
            $references[$reference[1] . ':' . $reference[2]] = true;
        }
        if ($references !== []) {
            $cited[$document] = array_keys($references);
            sort($cited[$document]);
        }
    }
    ksort($cited);

    return $cited;
}

/** @return array<string, list<int>> axis letter => the lines whose criterion shares its prefix with another of the same axis */
function collisions(array $cards): array
{
    $shared = [];
    foreach ($cards as $letter => $lines) {
        $byPrefix = [];
        foreach ($lines as $index => $line) {
            $criterion = criterionAt(lines: $lines, line: $index + 1);
            if ($criterion !== null) {
                $byPrefix[substr(string: $criterion, offset: 0, length: PREFIX_LENGTH)][] = $index + 1;
            }
        }
        foreach ($byPrefix as $lines2) {
            if (count($lines2) > 1) {
                $shared[$letter] = array_merge($shared[$letter] ?? [], $lines2);
            }
        }
    }

    return $shared;
}

/**
 * Where a pinned criterion sits now, or null when no single line carries it.
 *
 * A pin is the criterion's first {@see PREFIX_LENGTH} characters, which on a SHORT criterion reaches past the sentence and into the
 * parenthetical note -- `m:313` is "A PR that needs a review cannot be merged without it" and 52 characters, so the pin held eight
 * characters of a note that has since been rewritten. So the pin is shortened a character at a time, down to {@see SHORTEST_PIN}, and the
 * first length that names exactly one criterion wins. Below that a prefix stops identifying anything.
 */
function lineOfPin(array $lines, string $pin): ?int
{
    for ($length = strlen(string: $pin); $length >= SHORTEST_PIN; --$length) {
        $prefix = substr(string: $pin, offset: 0, length: $length);
        $found = [];
        foreach ($lines as $index => $line) {
            $criterion = criterionAt(lines: $lines, line: $index + 1);
            if ($criterion !== null && str_starts_with(haystack: $criterion, needle: $prefix)) {
                $found[] = $index + 1;
            }
        }
        if (count($found) === 1) {
            return $found[0];
        }
    }

    return null;
}

/**
 * Lines that QUOTE a drifted id instead of citing a criterion, keyed by the shape of the sentence they are in.
 *
 * Four lines in the live documents say what a stale id points at -- "`m:308` is a MET criterion about a review register", "`m:1298` is a
 * prose bullet" -- so that a reader can see why the row beside them was corrected. Repointing one destroys the sentence: it would then say
 * that the CORRECT id is the prose bullet. A first pass of this repair did exactly that to two sentences, which is why the shape is matched
 * rather than trusted to a line number that itself drifts.
 *
 * The test asserts the pattern matches exactly the four lines measured on 2026-12-18, so a fifth has to be declared on purpose.
 */
const DRIFT_IS_QUOTED = '/`[a-m]:\d{1,4}`\s+is\s+(a prose bullet|a MET criterion|about|a criterion about|a section|no criterion)/';

/** @return list<string> the references a document quotes as an example rather than cites, i.e. that appear on no other line */
function quotedReferences(string $document): array
{
    $quoted = $cited = [];
    foreach (explode(separator: "\n", string: (string) file_get_contents(filename: REPOSITORY_ROOT . '/' . $document)) as $line) {
        preg_match_all(pattern: REFERENCE, subject: $line, matches: $found, flags: PREG_SET_ORDER);
        foreach ($found as $reference) {
            $where = preg_match(pattern: DRIFT_IS_QUOTED, subject: $line) === 1 ? 'quoted' : 'cited';
            ${$where}[$reference[1] . ':' . $reference[2]] = true;
        }
    }

    return array_values(array_diff(array_keys($quoted), array_keys($cited)));
}

function readRegister(): array
{
    $path = REPOSITORY_ROOT . '/' . REGISTER;

    return is_file(filename: $path) ? (array) json_decode(json: (string) file_get_contents(filename: $path), associative: true) : [];
}

function writeRegister(array $pins): string
{
    ksort($pins);
    foreach ($pins as $document => $references) {
        ksort($references);
        $pins[$document] = $references;
    }

    return json_encode(
        value: ['prefix_length' => PREFIX_LENGTH, 'references' => $pins],
        flags: JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    ) . "\n";
}

$arguments = array_slice($argv, offset: 1);
$mode = in_array(needle: '--check', haystack: $arguments, strict: true) ? 'check'
    : (in_array(needle: '--adopt', haystack: $arguments, strict: true) ? 'adopt' : 'repoint');
$quiet = in_array(needle: '--quiet', haystack: $arguments, strict: true);

$cards = axisCards();
$cited = referencesInLiveDocuments();
$pins = (array) (readRegister()['references'] ?? []);

if ($mode === 'adopt') {
    $adopted = [];
    foreach ($cited as $document => $references) {
        foreach ($references as $reference) {
            [$letter, $line] = explode(separator: ':', string: $reference);
            $criterion = criterionAt(lines: $cards[$letter] ?? [], line: (int) $line);
            if ($criterion === null) {
                printf("no criterion at %s, cited by %s -- not pinned\n", $reference, $document);

                continue;
            }
            $pin = substr(string: $criterion, offset: 0, length: PREFIX_LENGTH);
            if ((($pins[$document] ?? [])[$reference] ?? null) !== $pin) {
                printf("%s %-9s in %s\n", isset($pins[$document][$reference]) ? 'REPINNED' : 'pinned  ', $reference, $document);
            }
            $adopted[$document][$reference] = $pin;
        }
    }
    file_put_contents(filename: REPOSITORY_ROOT . '/' . REGISTER, data: writeRegister(pins: $adopted));
    printf("%d references pinned across %d documents\n", array_sum(array_map('count', $adopted)), count($adopted));

    exit(0);
}

/** Pinned references that no longer land on their criterion, and live references nothing has pinned. */
$wrong = $unregistered = [];
foreach ($pins as $document => $references) {
    foreach ((array) $references as $reference => $pin) {
        [$letter, $line] = explode(separator: ':', string: (string) $reference);
        $criterion = criterionAt(lines: $cards[$letter] ?? [], line: (int) $line);
        if ($criterion === null || !str_starts_with(haystack: $criterion, needle: (string) $pin)) {
            $wrong[(string) $document][(string) $reference] = (string) $pin;
        }
    }
}
foreach ($cited as $document => $references) {
    $quoted = quotedReferences(document: $document);
    foreach ($references as $reference) {
        if (!isset($pins[$document][$reference]) && !in_array(needle: $reference, haystack: $quoted, strict: true)) {
            $unregistered[$document][] = $reference;
        }
    }
}

if ($mode === 'check') {
    exit($wrong === [] && $unregistered === [] ? 0 : 1);
}

$moved = $stuck = 0;
foreach ($wrong as $document => $references) {
    $path = REPOSITORY_ROOT . '/' . $document;
    $lines = explode(separator: "\n", string: (string) file_get_contents(filename: $path));
    foreach ($references as $reference => $pin) {
        [$letter, $line] = explode(separator: ':', string: (string) $reference);
        $now = lineOfPin(lines: $cards[$letter] ?? [], pin: $pin);
        if ($now === null) {
            $quiet || printf("STUCK    %-9s in %s -- no single line now begins \"%s\"\n", $reference, $document, $pin);
            ++$stuck;

            continue;
        }
        foreach ($lines as $index => $text) {
            if (preg_match(pattern: DRIFT_IS_QUOTED, subject: $text) === 1) {
                continue;
            }
            $lines[$index] = str_replace(search: '`' . $reference . '`', replace: '`' . $letter . ':' . $now . '`', subject: $text);
        }
        $quiet || printf(
            "%s %-9s -> %s:%-5d in %s\n",
            $now === (int) $line ? 're-pin ' : 'repoint',
            $reference,
            $letter,
            $now,
            $document
        );
        unset($pins[$document][$reference]);
        $pins[$document][$letter . ':' . $now] = substr(
            string: (string) criterionAt(lines: $cards[$letter], line: $now),
            offset: 0,
            length: PREFIX_LENGTH
        );
        ++$moved;
    }
    file_put_contents(filename: $path, data: implode(separator: "\n", array: $lines));
}

foreach ($unregistered as $document => $references) {
    foreach ($references as $reference) {
        [$letter, $line] = explode(separator: ':', string: (string) $reference);
        $criterion = criterionAt(lines: $cards[$letter] ?? [], line: (int) $line);
        if ($criterion === null) {
            $quiet || printf("UNPINNED %-9s in %s names no criterion; run --adopt once it does\n", $reference, $document);

            continue;
        }
        $pins[$document][$reference] = substr(string: $criterion, offset: 0, length: PREFIX_LENGTH);
        $quiet || printf("pinned   %-9s in %s\n", $reference, $document);
    }
}

foreach ($pins as $document => $references) {
    if ($references === []) {
        unset($pins[$document]);
    }
}
file_put_contents(filename: REPOSITORY_ROOT . '/' . REGISTER, data: writeRegister(pins: $pins));
$quiet || printf("%d repointed, %d stuck, %d references pinned\n", $moved, $stuck, array_sum(array_map('count', $pins)));

exit($stuck === 0 ? 0 : 1);
