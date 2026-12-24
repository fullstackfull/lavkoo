<?php

/**
 * A pull request answers the reuse-class question its own template asks, or this gate refuses it (M2-V1, axis-m:949).
 *
 * The requirement is that a feature is CLASSIFIED BEFORE IT IS DESIGNED. `.github/PULL_REQUEST_TEMPLATE.md` asks for the class in the six
 * words of `docs/gcc/REUSE_CLASSIFICATION.md`, and asks WHERE and WHEN it was recorded -- that second field is the whole point, because a
 * class ticked while writing the pull request is a class chosen after the design. Until this gate existed the template only ASKED: a pull
 * request could leave every box empty and nothing noticed, which is what kept axis-m:949 CODED after the template landed.
 *
 * WHAT IS CHECKED, and nothing more:
 *
 *   1. Exactly one of the six boxes is ticked. Not two, because a change works on one thing; not none, because that is the empty template.
 *   2. The ticked label is one of the six the template itself offers, read OUT of the template, so a seventh class invented in a pull
 *      request body is refused and the six cannot drift from `REUSE_CLASSIFICATION.md` without `ReuseClassificationIsTheSixClassesTest`
 *      going red.
 *   3. The "where the class was recorded, and when" field carries an answer. `Decided here` IS an answer -- the template says so, and it
 *      means the change is designing against a class nobody had settled, which is a thing a reader is entitled to know. What is refused is
 *      silence: the field left as the template's own comment, or blank.
 *
 * WHAT IS NOT CHECKED here: whether the class is RIGHT, which is a reviewer's reading, and whether it came first. A date in the field can be
 * typed, so `a-feature-is-classified-before-its-code.php`, the next step of the same job, reads the order out of the git history.
 *
 * THE BODY IS UNTRUSTED. It is read from the PR_BODY environment variable and never from the command line, because a pull-request body is
 * written by anybody who can open one: interpolated into a `run:` line it would be a shell injection into this repository's own CI. The
 * workflow therefore passes it as `env:` and this script reads `getenv`.
 *
 * Usage:
 *     PR_BODY="$BODY" php scripts/ci/pull-request-declares-its-reuse-class.php
 *     php scripts/ci/pull-request-declares-its-reuse-class.php --body-file=/path/to/body.md
 */

$root = dirname(__DIR__, 2);
$template = $root . '/.github/PULL_REQUEST_TEMPLATE.md';

if (!is_file($template)) {
    fwrite(STDERR, "pull-request-declares-its-reuse-class: .github/PULL_REQUEST_TEMPLATE.md is not in the tree, so there is no question to\n"
        . "answer. The template is what carries the six classes; put it back rather than dropping this gate.\n");
    exit(1);
}

$bodyFile = null;

foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--body-file=')) {
        $bodyFile = substr($argument, strlen('--body-file='));
        continue;
    }

    fwrite(STDERR, "pull-request-declares-its-reuse-class: unknown argument {$argument}\n");
    exit(2);
}

if ($bodyFile !== null) {
    if (!is_file($bodyFile)) {
        fwrite(STDERR, "pull-request-declares-its-reuse-class: no such body file: {$bodyFile}\n");
        exit(2);
    }

    $body = (string) file_get_contents($bodyFile);
} else {
    $body = (string) getenv('PR_BODY');
}

/** The six labels, read out of the template so this gate and the template cannot say different things. */
$six = [];

foreach (explode("\n", (string) file_get_contents($template)) as $line) {
    if (preg_match('/^- \[ \] \*\*(.+?)\*\*/u', trim($line), $found) === 1) {
        $six[] = $found[1];
    }
}

if (count($six) !== 6) {
    fwrite(STDERR, "pull-request-declares-its-reuse-class: the template offers " . count($six) . " classes, not six. The six are\n"
        . "docs/gcc/REUSE_CLASSIFICATION.md's own, and tests/Unit/Ci/ReuseClassificationIsTheSixClassesTest pins them in the template.\n");
    exit(1);
}

if (trim($body) === '') {
    fwrite(STDERR, "pull-request-declares-its-reuse-class: this pull request has NO body at all, so it answers nothing the template asks.\n\n"
        . "    Open it again with the template, tick the one class this change works on, and say where that class was recorded.\n");
    exit(1);
}

$ticked = [];

foreach (explode("\n", $body) as $line) {
    if (preg_match('/^- \[([xX])\]\s*\*\*(.+?)\*\*/u', trim($line), $found) === 1) {
        $ticked[] = $found[2];
    }
}

$unknown = array_values(array_diff($ticked, $six));

if ($unknown !== []) {
    fwrite(STDERR, "pull-request-declares-its-reuse-class: this pull request ticks a class the template does not offer: "
        . implode(', ', $unknown) . "\n\n    The six are:\n      - " . implode("\n      - ", $six) . "\n\n"
        . "    A seventh class is a change to docs/gcc/REUSE_CLASSIFICATION.md and to the template, not to one pull request's body.\n");
    exit(1);
}

if (count($ticked) !== 1) {
    fwrite(STDERR, "pull-request-declares-its-reuse-class: " . count($ticked) . " of the six reuse classes are ticked, and exactly one has\n"
        . "to be.\n\n    The six are:\n      - " . implode("\n      - ", $six) . "\n\n"
        . "    This is requirement M2-V1: a feature is classified BEFORE it is designed, so the class is read off\n"
        . "    docs/gcc/REUSE_CLASSIFICATION.md or the tracker row that already carries it. If no class was settled before this work\n"
        . "    started, tick 'Unknown / Requires Verification' and say 'Decided here' in the field below it -- that is an honest answer\n"
        . "    and it is what the field is for. An empty template is not.\n");
    exit(1);
}

$where = null;

if (preg_match('/\*\*Where the class was recorded, and when:\*\*(.*?)(?=\n## |\n\*\*|\z)/su', $body, $found) === 1) {
    $where = $found[1];
}

if ($where === null) {
    fwrite(STDERR, "pull-request-declares-its-reuse-class: the body does not carry the template's 'Where the class was recorded, and when:'\n"
        . "field at all. Open the pull request again with the template rather than deleting the question.\n");
    exit(1);
}

$answer = trim(preg_replace('/<!--.*?-->/su', '', $where) ?? '');

if ($answer === '') {
    fwrite(STDERR, "pull-request-declares-its-reuse-class: the class is ticked ({$ticked[0]}) and WHERE IT WAS RECORDED is left empty.\n\n"
        . "    That field is the half of M2-V1 a tick cannot carry: a class chosen while writing the pull request is a class chosen\n"
        . "    after the design. Name the report-04 line, the tracker row or the document that holds it, with its date -- or write\n"
        . "    'Decided here', which says plainly that this change is designing against a class nobody had settled.\n");
    exit(1);
}

echo "pull-request-declares-its-reuse-class: the class is {$ticked[0]}, recorded at: " . preg_replace('/\s+/', ' ', $answer) . "\n";
exit(0);
