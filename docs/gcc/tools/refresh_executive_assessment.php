<?php

/**
 * Rewrites every figure of `docs/gcc/EXECUTIVE_ASSESSMENT.md` from `count.php`, and nothing else.
 *
 *   php docs/gcc/tools/refresh_executive_assessment.php            writes the document
 *   php docs/gcc/tools/refresh_executive_assessment.php --check    exits 1 when it would change something
 *
 * WHY THIS EXISTS. M3-01 asks for an assessment that is true of the situation today, and the way a summary stops being true is that
 * somebody moves a criterion in an axis file and nobody retypes the table. `tests/Unit/Ci/ExecutiveAssessmentIsCurrentTest` makes that a
 * failing test rather than a quiet drift -- which is only reasonable if fixing it is one command. This is that command.
 *
 * It owns the regions between `<!-- figures ... -->` and `<!-- /figures -->` and refuses to touch a line outside them, so the prose, the
 * tags and the judgements stay the author's. The axis NAMES in the table are kept from the document, because `count.php` prints a letter
 * and a reader needs the subject.
 */
$root = dirname(__DIR__, 3);
$assessment = $root . '/docs/gcc/EXECUTIVE_ASSESSMENT.md';
$counter = $root . '/docs/gcc/audits/2026-11-24-post-merge-assessment/count.php';
$checkOnly = in_array('--check', array_slice($argv, 1), true);

foreach ([$assessment, $counter] as $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "not there: {$path}\n");
        exit(2);
    }
}

exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($counter) . ' 2>&1', $printed, $status);

if ($status !== 0) {
    fwrite(STDERR, "count.php failed:\n" . implode("\n", $printed) . "\n");
    exit(2);
}

$axes = [];
$totals = null;
$evidence = null;
$inCode = null;
$testFiles = null;

foreach ($printed as $line) {
    if (preg_match('/^([A-M]|ALL)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)%\s+(\d+)%\s+\d+\s+\d+\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)/', $line, $row) === 1) {
        $figures = [
            'requirements' => (int) $row[2], 'criteria' => (int) $row[3], 'met' => (int) $row[4], 'coded' => (int) $row[5],
            'missing' => (int) $row[6], 'inCode' => (int) $row[7], 'proven' => (int) $row[8], 'partial' => (int) $row[9],
            'notStarted' => (int) $row[10], 'decisions' => (int) $row[11], 'reviews' => (int) $row[12], 'launchReady' => (int) $row[13],
        ];

        $row[1] === 'ALL' ? $totals = $figures : $axes[$row[1]] = $figures;
    }

    if (preg_match('/^evidence of a met or coded criterion: (\d+) read after the merge, (\d+) on a draft head, (\d+) naming neither/', $line, $cited) === 1) {
        $evidence = ['merged' => (int) $cited[1], 'draft' => (int) $cited[2], 'neither' => (int) $cited[3]];
    }

    if (preg_match('/^distinct test files cited by a met or coded criterion: (\d+)/', $line, $cited) === 1) {
        $testFiles = (int) $cited[1];
    }

    if (preg_match('/^in code: (\d+) of (\d+) \((\d+)%\) \| proven: (\d+) of (\d+) \((\d+)%\)/', $line, $shares) === 1) {
        $inCode = ['inCode' => (int) $shares[1], 'criteria' => (int) $shares[2], 'inCodeShare' => (int) $shares[3], 'proven' => (int) $shares[4], 'provenShare' => (int) $shares[6]];
    }
}

if (count($axes) !== 13 || $totals === null || $evidence === null || $inCode === null || $testFiles === null) {
    fwrite(STDERR, "count.php printed something this tool does not recognise; it was changed and this tool was not.\n");
    exit(2);
}

$document = (string) file_get_contents($assessment);
$names = axisNames($document);
$countedOn = countedOn($document);

$refreshed = replaceRegion($document, 0, theFigures(axes: $axes, totals: $totals, evidence: $evidence, shares: $inCode, names: $names, testFiles: $testFiles, countedOn: $countedOn));
$refreshed = replaceRegion($refreshed, 1, theDistance(axes: $axes));

if ($refreshed === $document) {
    echo "EXECUTIVE_ASSESSMENT.md is current.\n";
    exit(0);
}

if ($checkOnly) {
    fwrite(STDERR, "EXECUTIVE_ASSESSMENT.md is out of date. Run: php docs/gcc/tools/refresh_executive_assessment.php\n");
    exit(1);
}

file_put_contents($assessment, $refreshed);
echo "EXECUTIVE_ASSESSMENT.md refreshed from count.php.\n";
exit(0);

/** The date the document says it is as of, which is the author's and not this tool's: a refresh is not a republication. */
function countedOn(string $document): string
{
    return preg_match('/^As of \*\*(\d{4}-\d{2}-\d{2})\*\*/m', $document, $match) === 1 ? $match[1] : date('Y-m-d');
}

/**
 * The subject of each axis, read from the document's own table so that renaming an axis is a prose edit and not a change to this tool.
 *
 * @return array<string, string>
 */
function axisNames(string $document): array
{
    $names = [];

    foreach (preg_split('/\R/', $document) as $line) {
        if (preg_match('/^\|\s*([A-M])\s+—\s+([^|]+?)\s*\|/u', $line, $match) === 1) {
            $names[$match[1]] = trim($match[2]);
        }
    }

    return $names;
}

/** @param array<string, array<string, int>> $axes */
function theDistance(array $axes): string
{
    $missing = array_map(static fn (array $figures): int => $figures['missing'], $axes);
    arsort($missing);
    $furthest = array_slice($missing, 0, 3, true);
    asort($missing);
    $closest = array_slice($missing, 0, 3, true);

    $say = static function (array $set) use ($axes): string {
        $named = array_map(
            static fn (string $axis): string => '**' . $axis . '** (' . $axes[$axis]['missing'] . ' missing of ' . $axes[$axis]['criteria'] . ')',
            array_keys($set),
        );
        $last = array_pop($named);

        return implode(', ', $named) . ' and ' . $last;
    };

    return '**VERIFIED, from the MISSING column above.** The three axes furthest from proven are ' . $say($furthest) . ';' . "\n"
        . 'the closest are ' . $say($closest) . '.';
}

/**
 * @param array<string, array<string, int>> $axes
 * @param array<string, int> $totals
 * @param array<string, int> $evidence
 * @param array<string, int> $shares
 * @param array<string, string> $names
 */
function theFigures(array $axes, array $totals, array $evidence, array $shares, array $names, int $testFiles, string $countedOn): string
{
    $n = static fn (int $figure): string => number_format($figure);

    $lines = [
        '**VERIFIED (counted from the tracker cards by `count.php`, ' . $countedOn . ').** Of **' . $n($totals['criteria'])
            . '** acceptance criteria over **' . $n($totals['requirements']) . '** requirements:',
        '**' . $n($totals['met']) . ' MET** (a named passing test or CI job), **' . $n($totals['coded'])
            . ' CODED** (the code exists and no cited test has run it) and **' . $n($totals['missing']) . ' MISSING**. So',
        '**' . $n($shares['inCode']) . ' of ' . $n($shares['criteria']) . ' (' . $shares['inCodeShare'] . '%) are in code** and **'
            . $n($shares['proven']) . ' of ' . $n($shares['criteria']) . ' (' . $shares['provenShare'] . '%) are proven**. The three states sum to '
            . $n($totals['criteria']) . '.',
        '',
        '| Axis | Requirements | Criteria | MET | CODED | MISSING | In code | Proven |',
        '|---|---:|---:|---:|---:|---:|---:|---:|',
    ];

    foreach ($axes as $axis => $figures) {
        $lines[] = '| ' . $axis . ' — ' . ($names[$axis] ?? 'axis ' . $axis) . ' | ' . $figures['requirements'] . ' | ' . $figures['criteria']
            . ' | ' . $figures['met'] . ' | ' . $figures['coded'] . ' | ' . $figures['missing'] . ' | ' . $figures['inCode'] . '% | '
            . $figures['proven'] . '% |';
    }

    $lines[] = '| **All** | **' . $n($totals['requirements']) . '** | **' . $n($totals['criteria']) . '** | **' . $n($totals['met'])
        . '** | **' . $n($totals['coded']) . '** | **' . $n($totals['missing']) . '** | **' . $totals['inCode'] . '%** | **'
        . $totals['proven'] . '%** |';
    $lines[] = '';
    $lines[] = '**VERIFIED.** **' . $n($totals['decisions']) . '** requirements wait on an owner decision and **' . $n($totals['reviews'])
        . '** on a review. **' . $totals['partial'] . '** are partially done and **' . $totals['notStarted'] . '** are untouched.';
    $lines[] = '**' . $totals['launchReady'] . '** are launch-ready.';
    $lines[] = '';
    $lines[] = '**VERIFIED.** The evidence cited by a MET or CODED criterion was read after the merge for **' . $n($evidence['merged'])
        . '** of them, on a draft head for **' . $n($evidence['draft']) . '**, and';
    $lines[] = 'names neither for **' . $n($evidence['neither']) . '**. **' . $n($testFiles) . '** distinct test files are cited.';

    return implode("\n", $lines);
}

/** Replaces the nth generated region of the document, keeping its markers and every line outside it. */
function replaceRegion(string $document, int $which, string $body): string
{
    if (preg_match_all('/<!-- figures[^>]*-->\R\R(.*?)\R\R<!-- \/figures -->/s', $document, $regions, PREG_OFFSET_CAPTURE) === 0) {
        fwrite(STDERR, "the assessment has no generated figures region; it was restructured and this tool was not.\n");
        exit(2);
    }

    if (!isset($regions[1][$which])) {
        fwrite(STDERR, "the assessment has fewer generated regions than this tool writes.\n");
        exit(2);
    }

    [$was, $at] = $regions[1][$which];

    return substr($document, 0, $at) . $body . substr($document, $at + strlen($was));
}
