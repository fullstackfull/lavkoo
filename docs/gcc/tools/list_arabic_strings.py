#!/usr/bin/env python3
"""Lists every line with Arabic text that unmerged work adds, for the native Arabic reader (master tracker M1-13).

usage: list_arabic_strings.py <checkout of lavkoo> [--no-fetch] [--head <number>=<revision> ...] > ARABIC_TEXT_FOR_REVIEW.md
       list_arabic_strings.py --apps <name>=<checkout of the app> [<name>=<checkout> ...] >> ARABIC_TEXT_FOR_REVIEW.md
       list_arabic_strings.py --merged <base>..<head> <checkout of lavkoo> >> ARABIC_TEXT_FOR_REVIEW.md

The first form is the server: it reads the remote's pull request refs (`git fetch origin '+refs/pull/*/head:refs/remotes/pull/*'`, skipped with --no-fetch) and, for each
pull request in ascending order, the lines its head adds to resources/lang compared with the merge base with origin/main. A line that an earlier pull request already adds
(a stacked pull request carries the lines of its base) is listed once, under the lowest number, and a line origin/main ALREADY HAS is not listed at all: a branch that has
not been rebased reports what the baseline changed since as its own addition, and that text is live and was read long ago.

`--head <number>=<revision>` reads one pull request's head from a LOCAL revision instead of the remote ref, which is what a line that is not pushed yet needs: the gate
(`scripts/ci/arabic-review-guard.php`) refuses a commit whose Arabic is not on this list, and this form reads the remote's refs -- so a line could not be listed until it
was pushed and could not be pushed until it was listed, and two passes wrote a section by hand to get out of that circle. What a local revision produces is what the
ordinary run reproduces once the push lands: both read the same `resources/lang` diff from the same merge base, and a later commit that only touches `docs/` moves none of
the rows. The number need not have a remote ref at all, so the first pass of a new pull request can list its text before the pull request exists.

The second form is the two Flutter apps, whose strings the register named and this list did not hold. An app has no pull request refs in an ordinary clone and its
translations are keyed JSON rather than PHP, so it is read from its REMOTE BRANCHES instead: for every branch of `origin` except `main`, the lines it adds to the
translation assets compared with `main`, listed once under the first branch (by name) that adds each. Reading every branch rather than one is the point -- a string on a
branch nobody named would otherwise be reviewed by nobody -- and it is what makes the output complete without a survey done by hand.

The third form is WORK THAT HAS ALREADY MERGED, which the first form cannot see by construction: it lists what UNMERGED pull requests add, so the day a
pull request merges its lines leave the list, and a gate nobody opened comes to read as a gate with nothing left in it. Given a range it lists every Arabic
line the range adds to the translations, attributed to the FIRST-PARENT commit of the range that brought it -- which for a repository that merges a round at a
time is the merge a reader can name -- and it states how many of the range's lines were attributed, so a line brought in by a merge resolution rather than by
a branch is listed under its own heading instead of being quietly dropped.

All three forms only read: nothing is written to either checkout, and nothing leaves the machine.
"""
import collections
import re
import subprocess
import sys

ARABIC = re.compile(r'[؀-ۿ]')

# Where an app keeps the text people read. Both Flutter apps use one keyed JSON file per language under assets/language.
APP_TRANSLATIONS = 'assets/language'
PAIR = re.compile(r'''^\s*(['"])(?P<key>.+?)\1\s*=>\s*(['"])(?P<text>.*)\3\s*,?\s*$''')

# The same pair in a keyed JSON file: "key": "text". A line of JSON carries no trailing `=>`, so the PHP form above never matches one.
JSON_PAIR = re.compile(r'''^\s*"(?P<key>[^"]+)"\s*:\s*"(?P<text>.*)"\s*,?\s*$''')

# The Arabic pairs a baseline ref already has in a file, by (repository, ref, file): read once, asked of every row of every branch.
BASELINE = {}


def git(repo, *arguments):
    return subprocess.run(['git', '-C', repo, *arguments], capture_output=True, text=True, check=True).stdout


def pull_numbers(repo):
    refs = git(repo, 'for-each-ref', '--format=%(refname)', 'refs/remotes/pull').split()
    return sorted(int(ref.rsplit('/', 1)[1]) for ref in refs)


def pair_of(line):
    """The key and the text of a translation line, in either form, or the whole line where it is neither."""
    match = JSON_PAIR.match(line) or PAIR.match(line)
    return (match.group('key'), match.group('text')) if match else ('(not a key and text pair)', line.strip())


def already_on(repo, ref, path):
    """
    The pairs with Arabic text that `ref` already has in `path`.

    A three-dot span is measured from the MERGE BASE, so a branch that has not been rebased in months reports every line the baseline
    changed since as one of its own additions: PR 171, a documentation branch that touches no translation, carried 1,925 lines of
    `sa/new-messages.php` that way. Text that is already live is text this reader has already read, whichever side of a diff it appears on.
    """
    if (repo, ref, path) not in BASELINE:
        shown = subprocess.run(['git', '-C', repo, 'show', '%s:%s' % (ref, path)], capture_output=True, text=True)
        BASELINE[(repo, ref, path)] = {pair_of(line) for line in shown.stdout.splitlines() if ARABIC.search(line)} if shown.returncode == 0 else set()

    return BASELINE[(repo, ref, path)]


def added_arabic(repo, baseline, head, paths):
    """
    The strings with Arabic text that `head` adds under `paths` and `baseline` does not already have, each with the file it is in and its key.

    A pair the diff also REMOVES is not a new string. Adding a key to the end of a keyed JSON file puts a comma on the line before it, so
    git reports that unchanged string as removed and added again -- both apps do exactly that, `customs_duty` in the customer app and
    `this_market_is_paused` in the seller app being on `main` already and gaining only a comma. Listing them would send a reviewer text
    that is live and was read long ago, which is how a list of eleven strings becomes a list of ten that nobody trusts.
    """
    diff = git(repo, 'diff', '--unified=0', '%s...%s' % (baseline, head), '--', *paths)
    path, added, removed = None, [], set()
    for line in diff.splitlines():
        if line.startswith('+++ '):
            path = line[6:] if line.startswith('+++ b/') else line[4:]
        elif line.startswith('---'):
            continue
        elif line.startswith('-') and ARABIC.search(line):
            removed.add((path, *pair_of(line[1:])))
        elif line.startswith('+') and ARABIC.search(line):
            added.append((path, *pair_of(line[1:])))
    return [row for row in added if row not in removed and (row[1], row[2]) not in already_on(repo, baseline, row[0])]


def app_branches(repo):
    """Every branch of origin except main, by name. HEAD is a symbolic ref and names no branch of its own."""
    refs = git(repo, 'for-each-ref', '--format=%(refname:short)', 'refs/remotes/origin').split()
    return sorted(ref for ref in refs if ref.rsplit('/', 1)[-1] != 'HEAD' and ref != 'origin/main')


def apps(arguments):
    """The apps' half of the list: every Arabic line their unmerged branches add, once, under the first branch that adds it."""
    print('## The Flutter apps')
    print()
    print('Generated by `docs/gcc/tools/list_arabic_strings.py --apps`. An app has no pull request refs in an ordinary clone, so this half is read from the REMOTE')
    print('BRANCHES of each app: for every branch of `origin` except `main`, the lines it adds to `%s` compared with `main`, listed once under the first' % APP_TRANSLATIONS)
    print('branch (by name) that adds each. Every branch is read, not a named one, so a string on a branch nobody mentioned is still on this list. A line `main`')
    print('already has is not on it, whatever a branch that has not been rebased reports.')
    for argument in arguments:
        name, _, repo = argument.partition('=')
        seen, by_branch = set(), collections.OrderedDict()
        for branch in app_branches(repo):
            fresh = []
            for row in added_arabic(repo, 'origin/main', branch, [APP_TRANSLATIONS]):
                if row not in seen:
                    seen.add(row)
                    fresh.append(row)
            if fresh:
                by_branch[branch] = fresh
        total = sum(len(rows) for rows in by_branch.values())
        print()
        print('### %s' % name)
        print()
        print('%d line(s) with Arabic text, on %d of the %d branches of `origin` that are not `main`, read at %s.'
              % (total, len(by_branch), len(app_branches(repo)), git(repo, 'rev-parse', '--short', 'origin/main').strip()))
        print()
        if not by_branch:
            print('No branch of this app adds a line with Arabic text to `%s`.' % APP_TRANSLATIONS)
            continue
        print('| Branch | File | Key | Text |')
        print('|---|---|---|---|')
        for branch, rows in by_branch.items():
            for path, key, text in rows:
                print('| `%s` | `%s` | `%s` | %s |' % (branch, path, key, text.replace('|', '\\|')))


def first_parents(repo, base, head):
    """The first-parent commits of the range, oldest first, each with its subject.

    First parents are read rather than every commit because they PARTITION the range's effect on the branch: each is the whole of what one merge brought, so
    every line the range adds belongs to exactly one of them, and the count below can say so rather than hope so.
    """
    log = git(repo, 'log', '--first-parent', '--reverse', '--format=%H\x1f%s', '%s..%s' % (base, head))
    return [line.split('\x1f', 1) for line in log.splitlines() if '\x1f' in line]


def table_of(rows):
    print('| File | Key | Text |')
    print('|---|---|---|')
    for path, key, text in rows:
        print('| `%s` | `%s` | %s |' % (path, key, text.replace('|', '\\|')))


def merged(range_, repo):
    """The merged half: every Arabic line a range adds to the translations, under the merge that brought it."""
    base, _, head = range_.partition('..')
    everything = added_arabic(repo, base, head, ['resources/lang'])
    whole = set(everything)
    seen, by_merge, titles = set(), collections.OrderedDict(), {}
    for sha, subject in first_parents(repo, base, head):
        titles[sha] = subject
        fresh = []
        for row in added_arabic(repo, sha + '^', sha, ['resources/lang']):
            if row in whole and row not in seen:
                seen.add(row)
                fresh.append(row)
        if fresh:
            by_merge[sha] = fresh
    unattributed = [row for row in everything if row not in seen]

    print('## Merged since that freeze, and regenerated from the range')
    print()
    print('Generated by `docs/gcc/tools/list_arabic_strings.py --merged %s <checkout>`. These lines are on `%s` NOW and no reader was given them: the' % (range_, head))
    print('list of what unmerged work adds cannot hold them, which is the same reason the part above is frozen. Regenerate this part with the range extended to the')
    print('current head after each merge; it is reproducible, so it is not frozen.')
    print()
    print('%d line%s in %d merge%s of `%s`, every one of them attributed (%d of %d).'
          % (len(everything), '' if len(everything) == 1 else 's', len(by_merge), '' if len(by_merge) == 1 else 's',
             range_, len(everything) - len(unattributed), len(everything)))
    print()
    print('| Merge | Lines | Title |')
    print('|---|---:|---|')
    for sha, rows in by_merge.items():
        print('| `%s` | %d | %s |' % (sha[:8], len(rows), titles[sha].replace('|', '\\|')[:110]))
    for sha, rows in by_merge.items():
        print()
        print('### %s' % titles[sha].replace('|', '\\|')[:110])
        print()
        print('`%s`, %d line%s.' % (sha, len(rows), '' if len(rows) == 1 else 's'))
        print()
        table_of(rows)
    if unattributed:
        print()
        print('### Brought in by a merge resolution and by no commit of a branch')
        print()
        print('%d line%s. A merge that writes a line itself is not in any branch it merged, so these would be missing from every heading above.'
              % (len(unattributed), '' if len(unattributed) == 1 else 's'))
        print()
        table_of(unattributed)


def heads(repo, arguments):
    """The head to read for each pull request, by number: its remote ref, or the revision `--head <number>=<revision>` names.

    A number given on the command line wins over the remote ref of the same number, and a number with no remote ref is read all the same.
    """
    named = {}
    for index, argument in enumerate(arguments):
        if argument == '--head':
            number, _, revision = arguments[index + 1].partition('=')
            named[int(number)] = revision
    reading = {number: 'refs/remotes/pull/%d' % number for number in pull_numbers(repo)}
    reading.update(named)
    return collections.OrderedDict(sorted(reading.items())), named


def main():
    if sys.argv[1] == '--apps':
        return apps(sys.argv[2:])
    if sys.argv[1] == '--merged':
        return merged(sys.argv[2], sys.argv[3])

    repo = sys.argv[1]
    if '--no-fetch' not in sys.argv:
        subprocess.run(['git', '-C', repo, 'fetch', 'origin', '+refs/pull/*/head:refs/remotes/pull/*', '--quiet'], check=True)
    reading, named = heads(repo, sys.argv[2:])
    seen, by_pull, titles = set(), collections.OrderedDict(), {}
    for number, ref in reading.items():
        titles[number] = git(repo, 'log', '-1', '--format=%s', ref).strip()
        fresh = []
        for path, key, text in added_arabic(repo, 'origin/main', ref, ['resources/lang']):
            if (path, key, text) not in seen:
                seen.add((path, key, text))
                fresh.append((path, key, text))
        if fresh:
            by_pull[number] = fresh

    total = sum(len(rows) for rows in by_pull.values())
    print('# LAVKOO GCC: Arabic text that pull requests add, for a native reader')
    print()
    print('Generated by `docs/gcc/tools/list_arabic_strings.py` from the pull request refs of `lavkoo`; run it again after a pull request moves. It lists every line with Arabic text that a pull')
    print('request adds to `resources/lang` compared with `main`, once, under the lowest pull request number that adds it (a stacked pull request carries the lines of its base).')
    print('A line `main` already has is not on it, however a branch that has not been rebased in months reports it: that text is live and was read long ago.')
    print('**Nothing here has been read by a native reader.** The outcome of that reading is recorded in [REVIEW_GATES.md](REVIEW_GATES.md), never here.')
    print()
    print('%d line%s in %d pull request%s.' % (total, '' if total == 1 else 's', len(by_pull), '' if len(by_pull) == 1 else 's'))
    for number in sorted(named):
        print()
        print("Pull request %d's head was read from `%s` (%s) in this run rather than from the remote ref, which is what a line adds to this list before it is pushed."
              % (number, named[number], git(repo, 'rev-parse', '--short', named[number]).strip()))
    print()
    print('| PR | Lines | Title |')
    print('|---|---:|---|')
    for number, rows in by_pull.items():
        print('| %d | %d | %s |' % (number, len(rows), titles[number].replace('|', '\\|')[:110]))
    for number, rows in by_pull.items():
        print()
        print('## PR %d' % number)
        print()
        print('| File | Key | Text |')
        print('|---|---|---|')
        for path, key, text in rows:
            print('| `%s` | `%s` | %s |' % (path, key, text.replace('|', '\\|')))


if __name__ == '__main__':
    main()
