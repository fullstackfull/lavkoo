<?php

/**
 * A feature has its reuse class before it has any code (M2-V1, axis-m:949), read out of the git history and out of nobody's word.
 *
 * `pull-request-declares-its-reuse-class.php` asks which class a change works on. It cannot tell whether the class came first, because a date
 * in a pull request body can be typed. This asks git. Each feature the body names has a row in docs/gcc/FEATURE_CLASSES.md, and that row
 * stands either on the base branch or in a commit of the branch that is an ANCESTOR of every commit touching code. The same commit is not
 * before. Unknown / Requires Verification is no class to build on.
 *
 * "No feature in this change" is an answer, and it is refused where the change creates a table: a table holds something the shop did not hold.
 *
 * It is asked of a pull request whose base branch already carries the page, so work begun before the rule is not judged by it, and says so.
 * Whether the class is the RIGHT one stays with a reviewer.
 *
 * Needs the whole history: in a shallow clone it stops with an error and never passes. The body is untrusted and is read from PR_BODY only.
 *
 * Usage: PR_BODY="$BODY" php scripts/ci/a-feature-is-classified-before-its-code.php --base=<commit> --head=<commit> [--repository=<directory>]
 */

const PAGE = 'docs/gcc/FEATURE_CLASSES.md';
const ME = 'a-feature-is-classified-before-its-code';
const BUILDABLE = ['Reuse As-Is', 'Extend Existing', 'Refactor Carefully', 'New Capability Required', 'Dependent on Open PR'];

/** What runs on a server. A test, a document, a script of CI or a workflow is not the feature. */
const CODE = ['app', 'Modules', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes'];

function stop(string $why): never
{
    fwrite(STDERR, ME . ': ' . $why . "\n");
    exit(1);
}

/** @param list<string> $arguments */
function git(array $arguments, bool $mayFail = false): ?string
{
    global $repository;

    $process = proc_open(['git', '-C', $repository, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = (string) stream_get_contents($pipes[1]);
    $error = (string) stream_get_contents($pipes[2]);

    if (proc_close($process) !== 0) {
        return $mayFail ? null : stop('git ' . $arguments[0] . ' failed: ' . trim($error));
    }

    return $output;
}

/** @return array<string, string> the class of every row the page holds at that commit */
function classesAt(string $commit): array
{
    preg_match_all('/^\|\s*(F-\d{3,})\s*\|[^|]*\|\s*([^|]+?)\s*\|/m', (string) git(['show', $commit . ':' . PAGE], mayFail: true), $rows);

    return array_combine($rows[1], $rows[2]);
}

/** @return list<string> */
function linesOf(?string $output): array
{
    return array_values(array_filter(explode("\n", (string) $output)));
}

$options = getopt('', ['base:', 'head:', 'repository:']);
$repository = $options['repository'] ?? dirname(__DIR__, 2);
if (!isset($options['base'], $options['head'])) {
    stop('--base and --head are both needed.');
}
if (trim((string) git(['rev-parse', '--is-shallow-repository'])) !== 'false') {
    stop('this clone is shallow, so nothing can be said about what came first. Check out with fetch-depth: 0.');
}

$base = trim((string) git(['merge-base', $options['base'], $options['head']]));
$head = trim((string) git(['rev-parse', $options['head'] . '^{commit}']));

if (git(['cat-file', '-e', $base . ':' . PAGE], mayFail: true) === null) {
    echo ME . ': the base branch does not carry ' . PAGE . " yet, so this change began before the rule and is not judged by it.\n";
    exit(0);
}

$codeCommits = linesOf(git(['log', '--format=%H', '--no-merges', $base . '..' . $head, '--', ...CODE]));
if ($codeCommits === []) {
    echo ME . ": no commit of this change touches code, so there is no feature to classify.\n";
    exit(0);
}

if (preg_match('/\*\*Features of this change:\*\*(.*?)(?=\n## |\n\*\*|\z)/su', (string) getenv('PR_BODY'), $field) !== 1) {
    stop("the body does not carry the template's 'Features of this change:' field. Open the pull request with the template.");
}
$answer = trim((string) preg_replace('/<!--.*?-->/su', '', $field[1]));
preg_match_all('/\bF-\d{3,}\b/', $answer, $found);
$features = array_values(array_unique($found[0]));

if ($features === []) {
    if (preg_match('/^no feature in this change\b/i', $answer) !== 1) {
        stop("'Features of this change:' names no row of " . PAGE . ". Name them, such as F-004, or write: No feature in this change.");
    }
    $tables = preg_grep('/^\+.*Schema::create\(/', linesOf(git(['diff', $base, $head, '--', 'database/migrations', 'Modules/*/Database/Migrations'])));
    if ($tables !== []) {
        stop("the body says there is no feature, and the change creates a table:\n    " . implode("\n    ", array_map('trim', $tables))
            . "\n    A table holds something the shop did not hold. Classify it in " . PAGE . ' before its code.');
    }
    echo ME . ": no feature in this change.\n";
    exit(0);
}

$onTheBase = classesAt($base);
$pageCommits = linesOf(git(['log', '--reverse', '--topo-order', '--format=%H', $base . '..' . $head, '--', PAGE]));

foreach ($features as $feature) {
    $class = classesAt($head)[$feature] ?? stop("{$feature} has no row in " . PAGE . '.');
    if (!in_array($class, BUILDABLE, true)) {
        stop("{$feature} is '{$class}', which is not a class anything can be built on. Settle it first: " . implode(', ', BUILDABLE) . '.');
    }
    if (isset($onTheBase[$feature])) {
        echo ME . ": {$feature} was {$onTheBase[$feature]} on the base branch before this change began" . ($onTheBase[$feature] === $class ? '' : ", and is {$class} now") . ".\n";
        continue;
    }

    foreach ($pageCommits as $commit) {
        if (isset(classesAt($commit)[$feature])) {
            $classified = $commit;
            break;
        }
    }
    foreach ($codeCommits as $commit) {
        if ($commit === $classified || git(['merge-base', '--is-ancestor', $classified, $commit], mayFail: true) === null) {
            stop("{$feature} was given its class in " . substr($classified, 0, 8) . ', and ' . substr($commit, 0, 8) . " touches code without that commit before it.\n"
                . '    A class written with the code, or after it, is not a class that came first. Put the row on the base branch in a change of its own.');
        }
    }
    echo ME . ": {$feature} was given its class ({$class}) in " . substr($classified, 0, 8) . ", before every commit of its code.\n";
}
