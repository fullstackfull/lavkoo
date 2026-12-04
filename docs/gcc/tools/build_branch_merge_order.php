<?php

/**
 * Builds `docs/gcc/MERGE_ORDER_BRANCHES.md`: which of the branches that are still ahead of `main` have to be merged, in what order, and
 * where any two of them collide (M3-15).
 *
 * `MERGE_ORDER.md` ordered the OPEN PULL REQUESTS, and there are none left: 78 were merged and the rest were closed. What is still unmerged
 * is a set of BRANCHES -- the round integration branches and the lanes under them -- and nothing ordered those.
 *
 * It is read-only and checks nothing out: `git merge-tree` does each three-way merge in memory, so a dry run of a merge costs nothing but
 * time, and no branch, tree or remote is written. It reports:
 *
 *  1. every branch with commits `main` does not have, and how many;
 *  2. which of those are ALREADY CONTAINED in another one, because a branch whose every commit is in a later branch is not a merge anybody
 *     has to do -- that is what makes a list of twenty-two branches a short order rather than twenty-two merges;
 *  3. for each branch that is not contained, whether it merges into `main` cleanly today, and the files that collide when it does not;
 *  4. for each pair of them, the same question, so a reader knows which merge settles which collision.
 *
 * It is textual conflict only. A pair that merges cleanly here can still break a guard the other one wrote; those are the audits' business.
 *
 * usage: php docs/gcc/tools/build_branch_merge_order.php [--base=origin/main] [--pattern=gcc/] [--out=docs/gcc/MERGE_ORDER_BRANCHES.md]
 */

const ROOT = __DIR__ . '/../../..';

function option(string $name, string $fallback): string
{
    foreach ($GLOBALS['argv'] as $argument) {
        if (str_starts_with($argument, '--' . $name . '=')) {
            return substr($argument, strlen($name) + 3);
        }
    }

    return $fallback;
}

function git(string $arguments, ?int &$status = null): string
{
    exec('git -C ' . escapeshellarg(ROOT) . ' ' . $arguments . ' 2>/dev/null', $output, $status);

    return implode("\n", $output);
}

$base = option('base', 'origin/main');
$pattern = option('pattern', '');
$out = option('out', 'docs/gcc/MERGE_ORDER_BRANCHES.md');

$baseSha = trim(git('rev-parse ' . escapeshellarg($base)));

if ($baseSha === '') {
    fwrite(STDERR, "cannot resolve {$base}; fetch the remote first\n");
    exit(2);
}

$ahead = [];

foreach (explode("\n", git("for-each-ref --format='%(refname:short)' refs/remotes/origin")) as $ref) {
    $ref = trim($ref, "' \t");

    if ($ref === '' || str_ends_with($ref, '/HEAD') || $ref === $base) {
        continue;
    }

    $branch = preg_replace('#^origin/#', '', $ref);

    if ($pattern !== '' && !str_contains((string) $branch, $pattern)) {
        continue;
    }

    $count = (int) trim(git('rev-list --count ' . escapeshellarg($baseSha . '..' . $ref)));

    if ($count > 0) {
        $ahead[(string) $branch] = ['ref' => $ref, 'commits' => $count, 'head' => substr(trim(git('rev-parse ' . escapeshellarg($ref))), 0, 8)];
    }
}

if ($ahead === []) {
    fwrite(STDERR, "no branch is ahead of {$base}; nothing to order\n");
    exit(2);
}

// Largest first: a round's integration branch normally contains the lanes that fed it, and naming the container first makes the contained
// ones fall out of the order instead of being merged again.
uasort($ahead, static fn (array $a, array $b): int => $b['commits'] <=> $a['commits']);

foreach ($ahead as $branch => $facts) {
    $ahead[$branch]['contained_in'] = null;

    foreach ($ahead as $other => $otherFacts) {
        if ($other === $branch || $otherFacts['commits'] < $facts['commits']) {
            continue;
        }

        git('merge-base --is-ancestor ' . escapeshellarg($facts['ref']) . ' ' . escapeshellarg($otherFacts['ref']), $status);

        if ($status === 0) {
            $ahead[$branch]['contained_in'] = $other;

            break;
        }
    }
}

/** The files that collide when these two trees are merged, or an empty list when they merge cleanly. */
function conflictsBetween(string $one, string $other): array
{
    exec(
        'git -C ' . escapeshellarg(ROOT) . ' merge-tree --write-tree --name-only ' . escapeshellarg($one) . ' ' . escapeshellarg($other) . ' 2>/dev/null',
        $output,
        $status,
    );

    if ($status === 0) {
        return [];
    }

    // The first line is the tree; the lines after it, up to the blank one, are the paths that collided.
    $files = [];

    foreach (array_slice($output, 1) as $line) {
        $line = trim($line);

        if ($line === '') {
            break;
        }

        $files[] = $line;
    }

    return $files === [] ? ['(merge-tree reported a conflict and named no file)'] : $files;
}

$toMerge = array_filter($ahead, static fn (array $facts): bool => $facts['contained_in'] === null);
$baseRows = '';
$pairRows = '';
$clean = 0;

foreach ($toMerge as $branch => $facts) {
    $files = conflictsBetween($base, $facts['ref']);
    $files === [] ? $clean++ : null;
    $baseRows .= sprintf(
        "| `%s` | `%s` | %d | %s | %s |\n",
        $branch,
        $facts['head'],
        $facts['commits'],
        $files === [] ? 'merges cleanly' : count($files) . ' files collide',
        $files === [] ? '' : '`' . implode('`, `', array_slice($files, 0, 8)) . '`' . (count($files) > 8 ? ' …' : ''),
    );
}

$names = array_keys($toMerge);

for ($i = 0; $i < count($names); $i++) {
    for ($j = $i + 1; $j < count($names); $j++) {
        $files = conflictsBetween($toMerge[$names[$i]]['ref'], $toMerge[$names[$j]]['ref']);

        if ($files === []) {
            continue;
        }

        $pairRows .= sprintf(
            "| `%s` | `%s` | %d | %s |\n",
            $names[$i],
            $names[$j],
            count($files),
            '`' . implode('`, `', array_slice($files, 0, 6)) . '`' . (count($files) > 6 ? ' …' : ''),
        );
    }
}

$containedRows = '';

foreach ($ahead as $branch => $facts) {
    if ($facts['contained_in'] === null) {
        continue;
    }

    $containedRows .= sprintf("| `%s` | `%s` | %d | `%s` |\n", $branch, $facts['head'], $facts['commits'], $facts['contained_in']);
}

$readAt = gmdate('Y-m-d H:i') . ' UTC';
$table = sprintf(<<<'MARKDOWN'
# LAVKOO GCC — the merge order of the branches still ahead of `main`

**Generated by `docs/gcc/tools/build_branch_merge_order.php`. Do not edit by hand.** Read-only: `git merge-tree` does every merge in
memory, nothing is checked out, and no branch or remote is written. Textual conflict only — a pair that merges cleanly here can still
break a guard the other one wrote, and those are the audits' business.

`MERGE_ORDER.md` ordered the open PULL REQUESTS and there are none left: 78 were merged and the rest closed. What is still unmerged is a
set of BRANCHES, which nothing had ordered.

- Base: `%s` at `%s`, read at **%s**.
- **%d** branches are ahead of it; **%d** of those are already contained in another one and are not merges anybody has to do; **%d** remain.
- Of those, **%d** merge into the base cleanly today.
- **Merging is not this round's to do.** This says what the merges are and where they collide; the owner decides whether any of them happens.

## 1. The branches to merge, and whether each merges into the base cleanly

Largest first, which is also container-first: a round's integration branch normally holds the lanes that fed it.

| branch | head | commits ahead | into the base | files that collide |
|---|---|---:|---|---|
%s
## 2. Already contained in another branch

Every commit of these is in the branch named, so merging that branch merges these. They are listed so that nobody merges one twice.

| branch | head | commits ahead | contained in |
|---|---|---:|---|
%s
## 3. Pairs of the remaining branches that collide

The branch merged second settles the pair. An empty table means every pair merges cleanly in any order.

| one | the other | files | where |
|---|---|---:|---|
%s
MARKDOWN,
    $base,
    substr($baseSha, 0, 8),
    $readAt,
    count($ahead),
    count($ahead) - count($toMerge),
    count($toMerge),
    $clean,
    $baseRows,
    $containedRows === '' ? "| — | — | — | — |\n" : $containedRows,
    $pairRows === '' ? "| — | — | — | every pair merges cleanly |\n" : $pairRows,
);

file_put_contents(ROOT . '/' . $out, $table);

printf(
    "wrote %s: %d branches ahead, %d contained, %d to merge, %d of those clean into %s\n",
    $out,
    count($ahead),
    count($ahead) - count($toMerge),
    count($toMerge),
    $clean,
    $base,
);
