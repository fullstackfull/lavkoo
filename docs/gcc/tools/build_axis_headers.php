<?php

declare(strict_types=1);

/**
 * Writes each axis file's header figures from that file's own acceptance criteria.
 *
 * Every one of the thirteen headers was stale when this was written (2026-12-17): nine carried figures from
 * 2026-11-23 or 2026-11-29 and four carried none at all. Axis A told a reader "MET 93, CODED 25, MISSING 55"
 * while its own cards held MET 161, CODED 8, MISSING 4 -- it reported an axis as 54% proven that is 93%
 * proven. The figures were right when the tracker generator last wrote them, and the 235 corrections made by
 * hand since (`grep -c 'RAISED MISSING -> MET' docs/gcc/tracker/*.md`) each moved a criterion without
 * touching the count at the top of its file.
 *
 * So the header is derived here instead of being typed: a file's figures are a count of its own `  - [STATE]`
 * lines and its own `#### ID.` cards, and nothing else is read. The two percentages are the two that follow
 * from those counts. Release readiness is NOT written: nothing in an axis file measures it, and the owner's
 * directive is that no percentage stands without a measurable basis, so the header points at the place where
 * launch readiness IS counted -- the G0 gates of FINAL_COMPLETION_DASHBOARD.md.
 *
 * Only the header sentence is replaced. The cards are never touched, and a file whose header does not match
 * the expected shape stops the run rather than being rewritten, so this cannot do what running the 2026-11-23
 * generator over `docs/gcc/` did.
 *
 *   php docs/gcc/tools/build_axis_headers.php           writes the headers
 *   php docs/gcc/tools/build_axis_headers.php --check   exits 1 if a header is not what this would write
 */

const TRACKER_DIRECTORY = __DIR__ . '/../tracker';
const STATUSES = ['MET', 'CODED', 'MISSING', 'BLOCKED'];
const MASTER_LINK = '[`MASTER_IMPLEMENTATION_TRACKER.md`](../MASTER_IMPLEMENTATION_TRACKER.md)';
const DASHBOARD_LINK = '[`FINAL_COMPLETION_DASHBOARD.md`](../FINAL_COMPLETION_DASHBOARD.md)';

/** The axis files, in the order a reader meets them. */
function axisFiles(): array
{
    $files = glob(TRACKER_DIRECTORY . '/axis-*.md');
    sort($files);

    return $files;
}

/** The counts a file's own cards and criteria make. */
function countOne(string $text): array
{
    $counts = ['requirements' => preg_match_all('/^#### [A-Z]/m', $text)];
    foreach (STATUSES as $status) {
        $counts[$status] = preg_match_all('/^  - \[' . $status . '\]/m', $text);
    }
    $counts['criteria'] = array_sum(array_map(static fn (string $s): int => $counts[$s], STATUSES));

    return $counts;
}

/** The header sentence the counts make. A percentage is printed beside the fraction it is taken from. */
function headerFor(array $counts): string
{
    $criteria = $counts['criteria'];
    $inCode = $counts['MET'] + $counts['CODED'];
    $codePercent = $criteria > 0 ? round($inCode / $criteria * 100, 1) : 0.0;
    $provenPercent = $criteria > 0 ? round($counts['MET'] / $criteria * 100, 1) : 0.0;

    $line = sprintf(
        'Detail cards of the master tracker (%s). Requirements: %d. Acceptance criteria: %d '
        . '(MET %d, CODED %d, MISSING %d, BLOCKED %d). In code %s%% (%d of %d), proven by a passing test %s%% (%d of %d).',
        MASTER_LINK,
        $counts['requirements'],
        $criteria,
        $counts['MET'],
        $counts['CODED'],
        $counts['MISSING'],
        $counts['BLOCKED'],
        rtrim(rtrim(number_format($codePercent, 1), '0'), '.'),
        $inCode,
        $criteria,
        rtrim(rtrim(number_format($provenPercent, 1), '0'), '.'),
        $counts['MET'],
        $criteria,
    );

    return $line . "\n\nThese figures are counted off this file by `docs/gcc/tools/build_axis_headers.php`, which reads nothing else; "
        . 'launch readiness is a different state and is counted in ' . DASHBOARD_LINK . ".\n";
}

/** Replaces the header and keeps every card. */
function rewrite(string $text, array $counts, string $path): string
{
    $lines = explode("\n", $text);
    if (count($lines) < 4 || !str_starts_with($lines[0], '# Axis ') || $lines[1] !== '') {
        fwrite(STDERR, sprintf("%s does not open with an axis title and a blank line; nothing was written.\n", $path));
        exit(1);
    }

    $end = null;
    for ($i = 2; $i < count($lines); $i++) {
        if (str_starts_with($lines[$i], 'Independent verification')) {
            $end = $i;
            break;
        }
        if (str_starts_with($lines[$i], '#### ') || str_starts_with($lines[$i], '## ')) {
            break;
        }
    }
    if ($end === null) {
        fwrite(STDERR, sprintf("%s has no 'Independent verification' line to put the header before; nothing was written.\n", $path));
        exit(1);
    }

    array_splice($lines, 2, $end - 2, explode("\n", headerFor($counts)));

    return implode("\n", $lines);
}

$check = in_array('--check', $argv, true);
$stale = [];

foreach (axisFiles() as $path) {
    $text = file_get_contents($path);
    $written = rewrite($text, countOne($text), $path);

    if ($written === $text) {
        continue;
    }
    if ($check) {
        $stale[] = basename($path);
        continue;
    }
    file_put_contents($path, $written);
    printf("Rewrote the header of %s\n", basename($path));
}

if ($check && $stale !== []) {
    fwrite(STDERR, sprintf(
        "These axis files carry a header that is not the count of their own criteria: %s\n"
        . "Run: php docs/gcc/tools/build_axis_headers.php\n",
        implode(', ', $stale),
    ));
    exit(1);
}

if ($check) {
    echo "Every axis header is the count of its own criteria.\n";
}
