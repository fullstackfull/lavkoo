<?php

/**
 * Collects every file added by a branch that is still ahead of `main`, so that "no work is lost" can be measured for the branches NO
 * PULL REQUEST ever covered.
 *
 * `collect_closed_pull_request_files.php` answers the same question for closed pull requests, and that population is not this one: of the
 * 1,023 paths this collects, 680 are in no closed pull request's record. Most of the branches below never had a pull request at all --
 * they are the lanes that fed a round's integration branch, and the integration branch is what was merged -- so a reader who checked only
 * the pull requests would have checked two thirds of the question.
 *
 * It is read-only: `git merge-base`, `git diff --name-only --diff-filter=A` and `git ls-tree`, no checkout, no fetch, no write but the
 * record itself. It needs the remote refs, which a shallow CI checkout does not have, which is why the answer is RECORDED here and the
 * guard (`tests/Unit/Ci/NoWorkOfAnUnmergedBranchHasLeftTheTreeTest`) reads the record and the working tree instead of asking git.
 *
 * Two sections, because there are two honest answers:
 *
 *  - `files`: a path a branch ADDED, against the branches that added it. Every one of these has to be in the tree. A branch's work can
 *    reach `main` under another commit id -- a squash merge gives it a new one -- so commit identity says nothing here and file presence
 *    says a great deal: a file added on a lane and absent from the tree is work that was thrown away.
 *  - `removed_deliberately`: a path a branch still HOLDS that the tree does not, each with the commit that removed it and what that
 *    commit said. These are not losses and must stay gone; the guard holds them absent so a silent re-introduction is caught too.
 *
 * Usage, from the repository root:
 *
 *     php docs/gcc/tools/collect_unmerged_branch_files.php > docs/gcc/unmerged-branch-files.json
 *     php docs/gcc/tools/collect_unmerged_branch_files.php --tree=../lavkooapp > ../lavkooapp/test/unmerged_branch_files.json
 *     php docs/gcc/tools/collect_unmerged_branch_files.php --tree=../lavkooappseller > ../lavkooappseller/test/unmerged_branch_files.json
 *
 * `--tree` is how the two Flutter repositories are measured with this one tool: the question is the same question there, and a second copy
 * of it in Dart would be a second thing to keep true.
 */

const BASE = 'origin/main';
const RECORD = 'docs/gcc/unmerged-branch-files.json';

$options = getopt('', ['tree::']) ?: [];
$root = isset($options['tree']) ? (string) $options['tree'] : dirname(__DIR__, 3);

if (!is_dir($root . '/.git')) {
    fwrite(STDERR, "--tree={$root}: not a git working tree\n");
    exit(2);
}

chdir($root);

/** @return list<string> */
function git(string $arguments): array
{
    exec('git ' . $arguments . ' 2>/dev/null', $output, $status);

    if ($status !== 0) {
        fwrite(STDERR, "git {$arguments}: exit {$status}\n");
        exit(2);
    }

    return $output;
}

function sha(string $revision): string
{
    return git('rev-parse ' . escapeshellarg($revision))[0] ?? '';
}

/** @return list<string> the remote branches with commits the base does not have */
function branchesAhead(): array
{
    $ahead = [];

    foreach (git('for-each-ref --format=' . escapeshellarg('%(refname:short)') . ' refs/remotes/origin') as $reference) {
        if ($reference === BASE || $reference === 'origin/HEAD') {
            continue;
        }

        $count = (int) (git('rev-list --count ' . escapeshellarg(BASE . '..' . $reference))[0] ?? '0');

        if ($count > 0) {
            $ahead[$reference] = $count;
        }
    }

    arsort($ahead);

    return array_keys($ahead);
}

/**
 * The commit that removed a path, and what it said. The squash of a round's integration is not the answer a reader needs -- it removed
 * two dozen files at once and its subject names none of them -- so a non-merge commit anywhere in the history is preferred, and the
 * oldest such commit is the one that did it first.
 *
 * @return array{commit: string, said: string}
 */
function removedBy(string $path): array
{
    $log = git('log --all --no-merges --diff-filter=D --format=%h%x09%s -- ' . escapeshellarg($path));
    $log = $log === [] ? git('log --all --diff-filter=D --format=%h%x09%s -- ' . escapeshellarg($path)) : $log;

    if ($log === []) {
        return ['commit' => '', 'said' => ''];
    }

    [$commit, $said] = explode("\t", (string) end($log), 2) + ['', ''];

    return ['commit' => $commit, 'said' => $said];
}

$inTheTree = [];

foreach (git('ls-tree -r --name-only HEAD') as $path) {
    $inTheTree[$path] = true;
}

$branches = [];
$files = [];
$holders = [];

foreach (branchesAhead() as $index => $reference) {
    $mergeBase = git('merge-base ' . escapeshellarg(BASE) . ' ' . escapeshellarg($reference))[0] ?? '';
    $added = git(
        'diff --name-only --diff-filter=A ' . escapeshellarg($mergeBase) . ' ' . escapeshellarg($reference),
    );
    $added = array_values(array_unique($added));
    sort($added);

    $branches[] = [
        'branch' => $reference,
        'head' => sha($reference),
        'merge_base' => $mergeBase,
        'commits_ahead' => (int) (git('rev-list --count ' . escapeshellarg(BASE . '..' . $reference))[0] ?? '0'),
        'files_added' => count($added),
    ];

    foreach ($added as $path) {
        $files[$path][] = $index;
    }

    foreach (git('ls-tree -r --name-only ' . escapeshellarg($reference)) as $path) {
        if (!isset($inTheTree[$path])) {
            $holders[$path][$index] = true;
        }
    }
}

ksort($files);
ksort($holders);

// Comma-joined rather than a JSON array: a path added on eighty lanes would otherwise be eighty lines of pretty-printed integers, and the
// record grew to 1.1 MB before this. One path, one line, the same information.
foreach ($files as $path => $indices) {
    $files[$path] = implode(',', $indices);
}

$absent = [];

foreach (array_keys($files) as $path) {
    if (!isset($inTheTree[$path])) {
        $absent[] = $path;
    }
}

$removed = [];

foreach ($holders as $path => $indices) {
    $removed[$path] = removedBy((string) $path) + ['branches_that_still_hold_it' => count($indices)];
}

$record = [
    'why' => 'Every file added by a branch still ahead of main, so "no work is lost" can be measured for the branches no pull request covered.',
    'files_are' => 'path => the indices into "branches" of the branches that added it, comma-joined so one path is one line. Every one of them has to be in the working tree, and not empty.',
    'removed_deliberately_are' => 'path => the commit that removed it and what that commit said. These stay absent; a re-introduction is a change to make deliberately.',
    'measured' => gmdate('Y-m-d H:i') . ' UTC',
    'tree' => basename((string) realpath('.')),
    'measured_against' => sha(BASE) . ' (' . BASE . ')',
    'branches_ahead' => count($branches),
    'paths_added' => count($files),
    'paths_added_and_absent_from_the_tree' => $absent,
    'branches' => $branches,
    'files' => $files,
    // Cast to an object so an empty set is `{}` and never `[]`: a reader of this record types the
    // field once, and a Dart guard casting `[]` to a map is a crash rather than a measurement.
    'removed_deliberately' => (object) $removed,
];

echo json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
