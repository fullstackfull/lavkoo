<?php

/**
 * Checks that every `<repo>:<path>:<line>` citation in the audit documents resolves (M3-13).
 *
 * The Discovery-01 reports say of themselves that an automated citation check was run before publication and found no defect. The script
 * that did it was never committed, so the claim could not be checked by anyone afterwards -- which is the one thing a citation check exists
 * to prevent. This is that script, in the repository, with a test.
 *
 * ## What a citation is, and what makes it resolvable
 *
 * `lavkoo:app/Utils/settings.php:26-30` names a repository, a path and a line or a range. The reports state the SHA each repository was read
 * at in their header (`lavkoo@7f42777`), so a citation is checked AT THAT COMMIT: the path has to be in the tree of that commit, and the
 * last line of the range has to be inside the file as it was then. Checking it against today's tree would be wrong in both directions -- a
 * file that moved since would read as a bad citation, and a line number that drifted would read as a good one.
 *
 * A clone that does not hold the base commit (a shallow CI checkout) cannot do that, and the honest answer is a weaker check rather than a
 * green tick: the path is then looked for in the working tree, line numbers are not checked, and the report says which mode it ran in. It
 * still fails on a path that is nowhere, which is the defect that matters -- a citation nobody can follow.
 *
 * ## The two Flutter repositories
 *
 * A third of the citations name `lavkooapp` or `lavkooappseller`, which are not this repository, so for a long while they were COUNTED and
 * never followed. `--repo-root=lavkooapp=/path/to/checkout` (repeatable) names a checkout of one, and its citations are then resolved by
 * exactly the rule this repository's are: pinned to the first SHA the documents name for THAT repository if the checkout holds it, against
 * its working tree if not. Without the option nothing changes -- those citations are counted and the report says they were not resolved,
 * because a CI job that has one repository must not go red for the two it has not got.
 *
 * The documents name several heads per repository, the reports having been written over weeks, and this pins to the first one the directory
 * names. That is the simplification this repository's own check has always made, and it is why the report prints which SHA it used.
 *
 * ### And the record, for a job that will never hold them
 *
 * A checkout is only ever at hand in a session that cloned all three, so for as long as that was the only way, a fifth of the citations
 * were followed by a person and by no run. `--record=docs/gcc/app-repository-citations.json` is that reading, written down: per repository
 * the SHA its citations are pinned to, and per cited path the number of lines the file had AT that SHA. With it a job holding this
 * repository alone follows every citation -- the path has to be in the record and the line has to be inside the recorded length -- so a
 * citation of a Flutter file that is nowhere, or of a line past the end of one, fails in CI as this repository's own always has.
 *
 * What the record cannot do is confirm itself: its lengths are true of the checkouts it was written from, and a session that holds them
 * checks it against them (`--repo-root` wins over the record, and the test asserts the two agree). `--write-record=<path>` writes it, and
 * refuses unless every citation it would record was followed in that run from a real checkout -- so the record is only ever the result of
 * a check that passed, never a way of declaring one.
 *
 * ## A document that was read at a commit of its own
 *
 * An audit written later reads a later tree, and judged at the first commit its folder names its citations would be wrong in both directions.
 * Such a document says so in one line that begins `Citations of this document are read at` and names a commit for each repository it cites
 * (`lavkoo@<sha>`), and each of its citations of those repositories is judged there, by the same rule and as strictly: the path in the tree
 * of that commit, the line inside the file as it was then. It lends its commit to no other document, and a repository its line does not name
 * is judged at the first commit the others name. The record holds the reading of an app at such a commit under `at`.
 *
 * ## What it does NOT follow, so that its own count is not read wider than it is
 *
 * A citation here is `<repo>:<path>:<line>`. A tracker criterion that names its evidence as a CLASS -- `ATopUpCreditsWhatWasPaidTest
 * (10 tests / 19 assertions)` -- carries no path, so this script counts no citation for it and reports no fault about it. That is the
 * trackers' most common form of evidence, and it is checked instead by `tests/Unit/Ci/EveryTestACriterionNamesIsInTheTreeTest.php`,
 * which fails when a criterion names a class that is no file under `tests/`. Read the two together: `0 unresolved` here means every
 * path-and-line citation can be followed, not that every named test exists.
 *
 * ## It also counts the rows that carry no file at all
 *
 * A citation that resolves says nothing about a finding that cites no file. Each report's table rows are counted: how many carry both a
 * `<repo>:<path>:<line>` and a VERIFIED / INFERRED / UNKNOWN tag, and how many cite only an evidence annex (`E02 §5`). That is a measurement
 * and not a failure: the reports are historical, and the gap is recorded against the requirement that asked for it (M3-03).
 *
 * Usage: `php docs/gcc/tools/check_citations.php [--dir=docs/gcc] [--base=<sha>] [--repo-root=<repo>=<path>] [--record=<path>]
 * [--write-record=<path>] [--json]`, where `--dir` may also be one .md file. Exit 1 when a citation cannot be followed, 2 when an option
 * names no repository of this programme or `--write-record` is asked for a reading it must not write down.
 */

const REPOSITORIES = ['lavkoo', 'lavkooapp', 'lavkooappseller'];

/** The repository this script lives in, and the only one it can resolve without being handed a checkout of another. */
const OWN_REPOSITORY = 'lavkoo';

/**
 * A citation of a path under these is a citation of a DOCUMENT this programme itself writes, and it is resolved against the working tree
 * rather than against the base commit. A report that cites another report, or the decisions file, is citing something that did not exist at
 * the commit the CODE was read at, and pinning it there would report 148 faults that are all the same non-fault.
 *
 * `CLAUDE.md` and `.claude/` are on the list for the same reason, which the two Flutter repositories made visible: this programme ADDED the
 * customer app's `CLAUDE.md` in `lavkooapp@eedbbb8`, a day after the `lavkooapp@0df8b09` the first report names, so seven citations of it
 * read as faults at that commit while naming a file that is there to read.
 */
const DOCUMENT_PATHS = ['docs/', 'CLAUDE.md', '.claude/'];

/** The line by which a document names the commits its own citations are judged at. */
const OWN_COMMITS_LINE = '/^\W*Citations of this document are read at\b.*$/m';

$options = getopt('', ['dir::', 'base::', 'json', 'repo-root::', 'record::', 'write-record::']) ?: [];
$root = dirname(__DIR__, 3);
$directory = $options['dir'] ?? 'docs/gcc';

// An absolute --dir is taken as given, so the tool can be pointed at a fixture outside the repository (its own test does that).
$read = str_starts_with($directory, '/') ? $directory : $root . '/' . $directory;

$bases = basesNamed($read);
$bases[OWN_REPOSITORY] = $options['base'] ?? $bases[OWN_REPOSITORY] ?? null;

$citations = citationsIn($read);
$roots = repositoryRoots($root, $options);
$resolvers = resolvers(roots: $roots, bases: $bases) + resolversOfOwnCommits(citations: $citations, roots: $roots);
$resolvers += recordedResolvers(record: isset($options['record']) ? readRecord((string) $options['record']) : [], citations: $citations);
$faults = unresolved($resolvers, $citations);

if (isset($options['write-record'])) {
    writeRecord(path: (string) $options['write-record'], resolvers: $resolvers, citations: $citations, faults: $faults);
    exit(0);
}
$rows = rowCoverage($read);

$report = [
    'directory' => $directory,
    'mode' => $resolvers[OWN_REPOSITORY]['how'],
    'repositories' => countByRepository($citations),
    'resolved_against' => array_map(static fn (array $resolver): string => $resolver['how'], $resolvers),
    'citations' => count($citations),
    'not_resolved' => notResolved($resolvers, $citations),
    'paths' => count(array_unique(array_map(static fn (array $citation): string => $citation['repository'] . ':' . $citation['path'], $citations))),
    'unresolved' => $faults,
    'rows' => $rows,
];

if (isset($options['json'])) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
} else {
    echo "citations in {$directory}: {$report['citations']} over {$report['paths']} distinct paths, {$report['mode']}\n";
    foreach ($report['repositories'] as $repository => $total) {
        echo "  {$repository}: {$total} -- " . ($report['resolved_against'][$repository] ?? 'not resolved (no checkout given: --repo-root=' . $repository . '=<path>)') . "\n";
    }
    echo 'unresolved: ' . count($faults) . ' of ' . (count($citations) - $report['not_resolved']) . " followed\n";
    foreach (array_slice($faults, 0, 20) as $fault) {
        echo "  {$fault}\n";
    }
    echo "table rows of the reports: {$rows['rows']} findings, {$rows['with_a_file_and_a_tag']} with a file:line AND a tag, {$rows['with_neither']} with neither\n";
}

exit($faults === [] ? 0 : 1);

/**
 * The SHA the documents say each repository was read at: the first `<repo>@<sha>` the directory names, in file order.
 *
 * @return array<string, string> repository => SHA, missing the repositories the documents name no commit for
 */
function basesNamed(string $read): array
{
    $bases = [];

    foreach (markdownFiles($read) as $file) {
        $text = (string) file_get_contents($file);

        if (commitsOf($text) !== []) {
            continue;
        }

        foreach (REPOSITORIES as $repository) {
            if (!isset($bases[$repository]) && preg_match('/' . $repository . '@([0-9a-f]{7,40})/', $text, $match) === 1) {
                $bases[$repository] = $match[1];
            }
        }

        if (count($bases) === count(REPOSITORIES)) {
            break;
        }
    }

    return $bases;
}

/**
 * The commits a document names for its own citations.
 *
 * @return array<string, string> repository => SHA, empty for a document that names none
 */
function commitsOf(string $text): array
{
    if (preg_match(OWN_COMMITS_LINE, $text, $line) !== 1) {
        return [];
    }

    preg_match_all('/\b(' . implode('|', REPOSITORIES) . ')@([0-9a-f]{7,40})\b/', $line[0], $named, PREG_SET_ORDER);

    return array_column($named, 2, 1);
}

/**
 * The resolvers of the commits that single documents name, one for each repository and commit.
 *
 * @param list<array<string, mixed>> $citations
 * @param array<string, string> $roots
 * @return array<string, array{root: string, sha: string|null, how: string}>
 */
function resolversOfOwnCommits(array $citations, array $roots): array
{
    $rootsOfThem = [];
    $commits = [];

    foreach ($citations as $citation) {
        if ($citation['sha'] !== null && isset($roots[$citation['repository']])) {
            $rootsOfThem[resolverOf($citation)] = $roots[$citation['repository']];
            $commits[resolverOf($citation)] = $citation['sha'];
        }
    }

    return resolvers(roots: $rootsOfThem, bases: $commits);
}

/** @param array<string, mixed> $citation the name of the resolver that judges it: its repository, at a commit of its document if the document names one */
function resolverOf(array $citation): string
{
    return $citation['repository'] . ($citation['sha'] === null ? '' : '@' . $citation['sha']);
}

/**
 * Where each repository's files are to be found: this one, and any handed over with `--repo-root`.
 *
 * @param array<string, mixed> $options
 * @return array<string, string> repository => the root of a checkout of it
 */
function repositoryRoots(string $root, array $options): array
{
    $roots = [OWN_REPOSITORY => $root];

    foreach ((array) ($options['repo-root'] ?? []) as $given) {
        [$repository, $path] = array_pad(explode('=', (string) $given, 2), 2, '');

        if (!in_array($repository, REPOSITORIES, true) || $path === '' || !is_dir($path)) {
            fwrite(STDERR, "--repo-root={$given}: expected <repository>=<directory>, one of " . implode(', ', REPOSITORIES) . "\n");
            exit(2);
        }

        $roots[$repository] = rtrim($path, '/');
    }

    return $roots;
}

/**
 * How each repository's citations will be followed: pinned to the commit the documents name, or against its working tree.
 *
 * @param array<string, string> $roots
 * @param array<string, string|null> $bases
 * @return array<string, array{root: string, sha: string|null, how: string}>
 */
function resolvers(array $roots, array $bases): array
{
    $resolvers = [];

    foreach ($roots as $repository => $path) {
        $sha = $bases[$repository] ?? null;
        $pinned = $sha !== null && commitIsHere($path, $sha);

        $resolvers[$repository] = [
            'root' => $path,
            'sha' => $pinned ? $sha : null,
            'how' => $pinned
                ? 'pinned to ' . $sha
                : 'against the working tree (' . ($sha === null ? 'the documents name no commit for it' : 'the base commit is not in this clone') . ')',
        ];
    }

    return $resolvers;
}

function commitIsHere(string $root, string $sha): bool
{
    exec('git -C ' . escapeshellarg($root) . ' cat-file -e ' . escapeshellarg($sha . '^{commit}') . ' 2>/dev/null', $output, $status);

    return $status === 0;
}

/** @return list<array{repository: string, sha: string|null, path: string, from: int, to: int, document: string}> */
function citationsIn(string $directory): array
{
    $pattern = '/\b(' . implode('|', REPOSITORIES) . '):([A-Za-z0-9_][A-Za-z0-9_.\/-]*\.[A-Za-z0-9]+):(\d+)(?:-(\d+))?/';
    $citations = [];

    foreach (markdownFiles($directory) as $file) {
        $text = (string) file_get_contents($file);
        $commits = commitsOf($text);
        preg_match_all($pattern, $text, $found, PREG_SET_ORDER);
        foreach ($found as $citation) {
            $citations[] = [
                'repository' => $citation[1],
                'sha' => $commits[$citation[1]] ?? null,
                'path' => $citation[2],
                'from' => (int) $citation[3],
                'to' => (int) ($citation[4] ?? $citation[3]),
                'document' => basename($file),
            ];
        }
    }

    return $citations;
}

/**
 * Every citation that cannot be followed, over the repositories a checkout was given for.
 *
 * A citation of a repository with no checkout is not a fault: it is counted and said to be unfollowed, which `notResolved()` reports. A
 * citation of a path under `docs/` is a document this programme wrote, often after the commit the CODE was read at, so it is looked for in
 * the working tree whichever mode the repository is in.
 *
 * @param array<string, array{root: string, sha: string|null, how: string}> $resolvers
 * @param list<array<string, mixed>> $citations
 * @return list<string>
 */
function unresolved(array $resolvers, array $citations): array
{
    $faults = [];
    $trees = [];
    $lines = [];

    foreach ($citations as $citation) {
        $resolver = $resolvers[resolverOf($citation)] ?? null;

        if ($resolver === null) {
            continue;
        }

        if (isset($resolver['recorded'])) {
            $fault = againstTheRecord($citation, $resolver['recorded']);

            if ($fault !== null) {
                $faults[] = $fault;
            }

            continue;
        }

        if ($resolver['sha'] === null || citesADocument($citation['path'])) {
            if (!file_exists($resolver['root'] . '/' . $citation['path'])) {
                $faults[] = "{$citation['document']}: {$citation['repository']}:{$citation['path']} is in the working tree neither";
            }

            continue;
        }

        $trees[resolverOf($citation)] ??= treeAt($resolver['root'], $resolver['sha']);

        if (!isset($trees[resolverOf($citation)][$citation['path']])) {
            $faults[] = "{$citation['document']}: {$citation['repository']}:{$citation['path']} is not in the tree of {$resolver['sha']}";

            continue;
        }

        $file = $citation['repository'] . ':' . $citation['path'];
        $readAt = resolverOf($citation) . ':' . $citation['path'];
        $lines[$readAt] ??= linesAt($resolver['root'], $resolver['sha'], $citation['path']);

        if ($citation['to'] > $lines[$readAt]) {
            $faults[] = "{$citation['document']}: {$file}:{$citation['from']}-{$citation['to']} is past the end of the file at {$resolver['sha']} ({$lines[$readAt]} lines)";
        }
    }

    return $faults;
}

/**
 * How many citations were counted and not followed, because no checkout of their repository was given.
 *
 * @param array<string, array<string, mixed>> $resolvers
 * @param list<array<string, mixed>> $citations
 */
function notResolved(array $resolvers, array $citations): int
{
    $unfollowed = 0;

    foreach ($citations as $citation) {
        $unfollowed += isset($resolvers[resolverOf($citation)]) ? 0 : 1;
    }

    return $unfollowed;
}

/** @return array<string, true> every path in the tree of this commit */
function treeAt(string $root, string $sha): array
{
    exec('git -C ' . escapeshellarg($root) . ' ls-tree -r --name-only ' . escapeshellarg($sha), $tree);

    return array_fill_keys($tree, true);
}

/**
 * The record of a repository this clone has not got: what its cited paths were, at the SHA its citations are pinned to.
 *
 * @return array<string, array{sha: string, files: array<string, int>, documents: array<string, true>}> by repository, and by `<repository>@<sha>` for a commit a document names
 */
function readRecord(string $path): array
{
    $read = $path === '' ? '' : (str_starts_with($path, '/') ? $path : dirname(__DIR__, 3) . '/' . $path);

    if ($read === '' || !is_file($read)) {
        fwrite(STDERR, "--record={$path}: no such file\n");
        exit(2);
    }

    $written = json_decode((string) file_get_contents($read), true);

    if (!is_array($written) || !is_array($written['repositories'] ?? null)) {
        fwrite(STDERR, "--record={$path}: expected an object with a `repositories` member\n");
        exit(2);
    }

    $record = [];

    foreach ($written['repositories'] as $repository => $recorded) {
        if (!in_array($repository, REPOSITORIES, true) || !is_array($recorded) || !is_string($recorded['sha'] ?? null)) {
            fwrite(STDERR, "--record={$path}: `{$repository}` is not a repository of this programme with a recorded sha\n");
            exit(2);
        }

        $readings = [$repository => $recorded];
        foreach ((array) ($recorded['at'] ?? []) as $sha => $reading) {
            $readings[$repository . '@' . $sha] = ['sha' => (string) $sha] + (array) $reading;
        }

        foreach ($readings as $name => $reading) {
            $record[$name] = [
                'sha' => $reading['sha'],
                'files' => array_map(static fn ($lines): int => (int) $lines, (array) ($reading['files'] ?? [])),
                'documents' => array_fill_keys((array) ($reading['documents'] ?? []), true),
            ];
        }
    }

    return $record;
}

/**
 * The resolvers the record stands in for. A repository with a checkout is not one of them: `+=` at the call site keeps the checkout, which
 * is the stronger reading and the one that can contradict the record. A commit a document names and the record does not hold is a reading
 * with nothing in it, so each citation at that commit is a fault and none is passed over in silence.
 *
 * @param array<string, array{sha: string, files: array<string, int>, documents: array<string, true>}> $record
 * @param list<array<string, mixed>> $citations
 * @return array<string, array{root: string, sha: string|null, how: string, recorded: array<string, mixed>}>
 */
function recordedResolvers(array $record, array $citations): array
{
    $resolvers = [];

    foreach ($citations as $citation) {
        if ($citation['sha'] !== null && isset($record[$citation['repository']])) {
            $record[resolverOf($citation)] ??= ['sha' => $citation['sha'], 'files' => [], 'documents' => []];
        }
    }

    foreach ($record as $repository => $recorded) {
        $resolvers[$repository] = [
            'root' => '',
            'sha' => $recorded['sha'],
            'how' => 'recorded at ' . $recorded['sha'] . ' (no checkout of it here)',
            'recorded' => $recorded,
        ];
    }

    return $resolvers;
}

/**
 * The fault a citation has against the record, or null. A path the record does not hold is a fault: the record is written from a run that
 * followed every citation, so a path missing from it is a citation written since and never followed.
 *
 * @param array<string, mixed> $citation
 * @param array{sha: string, files: array<string, int>, documents: array<string, true>} $recorded
 */
function againstTheRecord(array $citation, array $recorded): ?string
{
    $file = $citation['repository'] . ':' . $citation['path'];
    $where = "{$citation['document']}: {$file}";

    if (citesADocument($citation['path'])) {
        return isset($recorded['documents'][$citation['path']])
            ? null
            : "{$where} is in no checkout the record was written from";
    }

    if (!isset($recorded['files'][$citation['path']])) {
        return "{$where} is not in the record of {$recorded['sha']} (no checkout of it here to read it from)";
    }

    $lines = $recorded['files'][$citation['path']];

    return $citation['to'] > $lines
        ? "{$where}:{$citation['from']}-{$citation['to']} is past the end of the file recorded at {$recorded['sha']} ({$lines} lines)"
        : null;
}

/**
 * Write the record, or refuse. It may only be written from a run that FOLLOWED what it is about to record, from a real checkout pinned to
 * the SHA the documents name: a record written from a weaker reading would say a citation was followed when it was counted.
 *
 * @param array<string, array<string, mixed>> $resolvers
 * @param list<array<string, mixed>> $citations
 * @param list<string> $faults
 */
function writeRecord(string $path, array $resolvers, array $citations, array $faults): void
{
    if ($faults !== []) {
        fwrite(STDERR, '--write-record: ' . count($faults) . " citations could not be followed in this run, so there is no passing reading to record\n");
        exit(2);
    }

    $readings = [];
    $record = [];

    foreach ($citations as $citation) {
        $repository = $citation['repository'];

        if ($repository === OWN_REPOSITORY) {
            continue;
        }

        $resolver = $resolvers[resolverOf($citation)] ?? null;

        if ($resolver === null || isset($resolver['recorded']) || $resolver['sha'] === null) {
            fwrite(STDERR, "--write-record: {$repository} is cited and was not followed from a checkout pinned to the sha the documents name\n");
            exit(2);
        }

        $reading = $readings[$repository][$citation['sha'] ?? ''] ?? ['sha' => $resolver['sha'], 'files' => [], 'documents' => []];

        if (citesADocument($citation['path'])) {
            $reading['documents'][$citation['path']] = true;
        } else {
            $reading['files'][$citation['path']] ??= linesAt($resolver['root'], $resolver['sha'], $citation['path']);
        }

        $readings[$repository][$citation['sha'] ?? ''] = $reading;
    }

    foreach ($readings as $repository => $commits) {
        foreach ($commits as $commit => $reading) {
            ksort($reading['files']);
            $documents = array_keys($reading['documents']);
            sort($documents);
            $written = ['documents' => $documents, 'files' => $reading['files']];

            if ($commit === '') {
                $record[$repository] = ['sha' => $reading['sha']] + $written + ($record[$repository] ?? []);
            } else {
                $record[$repository]['at'][$commit] = $written;
            }
        }
    }

    ksort($record);

    file_put_contents($path, json_encode([
        'why' => 'What the citations of the app repositories pointed at, so a job holding this repository alone can follow them. Written by '
            . 'docs/gcc/tools/check_citations.php --write-record from a run that followed every one of them against a real checkout; never by hand.',
        'files' => 'path => the number of lines the file had at `sha`, as `git cat-file blob <sha>:<path> | wc -l` counts them.',
        'at' => 'The same reading at a commit that one document names for its own citations, by that commit.',
        'documents' => 'Paths this programme itself wrote, resolved against the working tree rather than the commit the CODE was read at.',
        'repositories' => $record,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
}

function citesADocument(string $path): bool
{
    foreach (DOCUMENT_PATHS as $documents) {
        if (str_starts_with($path, $documents)) {
            return true;
        }
    }

    return false;
}

function linesAt(string $root, string $sha, string $path): int
{
    exec('git -C ' . escapeshellarg($root) . ' cat-file blob ' . escapeshellarg($sha . ':' . $path) . ' | wc -l', $output);

    return (int) (($output[0] ?? '0') + 1);
}

/**
 * How many table rows of the reports cite a file and a tag, and how many cite neither.
 *
 * @return array{rows: int, with_a_file_and_a_tag: int, with_a_tag_only: int, with_neither: int}
 */
function rowCoverage(string $directory): array
{
    $rows = 0;
    $both = 0;
    $tagOnly = 0;
    $neither = 0;
    $citation = '/\b(' . implode('|', REPOSITORIES) . '):[A-Za-z0-9_][A-Za-z0-9_.\/-]*:\d+/';

    foreach (markdownFiles($directory) as $file) {
        $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
        foreach ($lines as $at => $line) {
            $line = trim($line);
            if (!str_starts_with($line, '|') || preg_match('/^\|[-: |]+\|$/', $line) === 1) {
                continue;
            }
            // The row above a separator is the header, not a finding.
            if (preg_match('/^\|[-: |]+\|$/', trim($lines[$at + 1] ?? '')) === 1) {
                continue;
            }

            $rows++;
            $hasCitation = preg_match($citation, $line) === 1;
            $hasTag = preg_match('/VERIFIED|INFERRED|UNKNOWN/u', $line) === 1;

            match (true) {
                $hasCitation && $hasTag => $both++,
                $hasTag => $tagOnly++,
                default => $neither++,
            };
        }
    }

    return ['rows' => $rows, 'with_a_file_and_a_tag' => $both, 'with_a_tag_only' => $tagOnly, 'with_neither' => $neither];
}

/**
 * @param list<array<string, mixed>> $citations
 * @return array<string, int>
 */
function countByRepository(array $citations): array
{
    $counts = array_fill_keys(REPOSITORIES, 0);
    foreach ($citations as $citation) {
        $counts[$citation['repository']]++;
    }

    return array_filter($counts);
}

/** @return list<string> every .md file below the directory */
function markdownFiles(string $directory): array
{
    if (is_file($directory)) {
        return str_ends_with($directory, '.md') ? [$directory] : [];
    }
    if (!is_dir($directory)) {
        return [];
    }

    $files = [];
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($walk as $file) {
        if ($file->isFile() && $file->getExtension() === 'md') {
            $files[] = $file->getPathname();
        }
    }

    sort($files);

    return $files;
}
