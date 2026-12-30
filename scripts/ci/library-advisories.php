#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Whether a library the shop ships has a known fault that is high or critical.
 *
 *   composer audit --locked --no-dev --format=json | php scripts/ci/library-advisories.php [--today=2026-12-30] [--exceptions=FILE]
 *
 * It reads what composer says about composer.lock and answers 1 when a fault of those two grades is on no exception, 0 when there is none, and 2
 * when the report cannot be read: a check that could not ask is not a check that passed. Lower grades, and faults nobody graded, are printed and
 * stop nothing. An exception names the advisory, says why the shop can stand it, and ends on a day; after that day the fault stops the build again.
 *
 * Exceptions: library-advisories-exceptions.json beside this file, a list of {"advisory": "PKSA-…", "package": "…", "reason": "…", "until": "YYYY-MM-DD"}.
 */

const STOPS = ['critical', 'high'];

$options = getopt('', ['today:', 'exceptions:']);
$today = (string) ($options['today'] ?? gmdate('Y-m-d'));
$report = json_decode((string) stream_get_contents(STDIN), true);
$exceptions = json_decode((string) @file_get_contents((string) ($options['exceptions'] ?? __DIR__ . '/library-advisories-exceptions.json')), true);

if (!is_array($report) || !is_array($report['advisories'] ?? null)) {
    fwrite(STDERR, "library-advisories: composer gave no report that can be read, so nothing was checked.\n");
    exit(2);
}
if (!is_array($exceptions)) {
    fwrite(STDERR, "library-advisories: the list of exceptions cannot be read.\n");
    exit(2);
}

$allowed = [];
foreach ($exceptions as $exception) {
    if (!is_array($exception) || trim((string) ($exception['reason'] ?? '')) === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($exception['until'] ?? '')) !== 1) {
        fwrite(STDERR, "library-advisories: every exception needs a reason and a day it ends on (until: YYYY-MM-DD).\n");
        exit(2);
    }
    if ($exception['until'] >= $today) {
        $allowed[$exception['advisory'] ?? ''] = $exception;
    }
}

// A composer before 2.7 names no grades at all. "Not one of them is serious" would then only mean that nobody asked.
$named = array_merge(...array_values(array_map(static fn ($advisories): array => array_values((array) $advisories), $report['advisories'])));
if ($named !== [] && array_filter($named, static fn ($advisory): bool => array_key_exists('severity', (array) $advisory)) === []) {
    fwrite(STDERR, "library-advisories: this composer does not say how serious a fault is (it is older than 2.7), so nothing was checked.\n");
    exit(2);
}

$stopping = 0;
$total = 0;
foreach ($report['advisories'] as $package => $advisories) {
    foreach ((array) $advisories as $advisory) {
        $total++;
        $id = (string) ($advisory['advisoryId'] ?? '');
        $grade = strtolower((string) ($advisory['severity'] ?? '')) ?: 'not graded';
        $isAllowed = isset($allowed[$id]);
        $stops = in_array($grade, STOPS, true) && !$isAllowed;
        $stopping += $stops ? 1 : 0;

        echo str_pad($stops ? 'STOPS' : ($isAllowed ? 'allowed' : 'noted'), 8), str_pad($grade, 11), "{$package}  {$id}  ", (string) ($advisory['title'] ?? ''),
            $isAllowed ? " (until {$allowed[$id]['until']}: {$allowed[$id]['reason']})" : '', "\n";
    }
}

echo $total === 0 ? "No library the shop ships has a known fault.\n" : "{$total} known fault(s), {$stopping} of them high or critical and on no exception.\n";
if ($stopping > 0) {
    echo "Raise the library:  composer update <name> --with-dependencies --minimal-changes\n";
}

exit($stopping > 0 ? 1 : 0);
