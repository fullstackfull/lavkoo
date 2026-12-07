#!/usr/bin/env python3
"""Lists every line with Arabic text that unmerged work adds, for the native Arabic reader (master tracker M1-13).

usage: list_arabic_strings.py <checkout of lavkoo> [--no-fetch] > ARABIC_TEXT_FOR_REVIEW.md
       list_arabic_strings.py --apps <name>=<checkout of the app> [<name>=<checkout> ...] >> ARABIC_TEXT_FOR_REVIEW.md

The first form is the server: it reads the remote's pull request refs (`git fetch origin '+refs/pull/*/head:refs/remotes/pull/*'`, skipped with --no-fetch) and, for each
pull request in ascending order, the lines its head adds to resources/lang compared with the merge base with origin/main. A line that an earlier pull request already adds
(a stacked pull request carries the lines of its base) is listed once, under the lowest number, and a line origin/main ALREADY HAS is not listed at all: a branch that has
not been rebased reports what the baseline changed since as its own addition, and that text is live and was read long ago.

The second form is the two Flutter apps, whose strings the register named and this list did not hold. An app has no pull request refs in an ordinary clone and its
translations are keyed JSON rather than PHP, so it is read from its REMOTE BRANCHES instead: for every branch of `origin` except `main`, the lines it adds to the
translation assets compared with `main`, listed once under the first branch (by name) that adds each. Reading every branch rather than one is the point -- a string on a
branch nobody named would otherwise be reviewed by nobody -- and it is what makes the output complete without a survey done by hand.

Both forms only read: nothing is written to either checkout, and nothing leaves the machine.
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


def main():
    if sys.argv[1] == '--apps':
        return apps(sys.argv[2:])

    repo = sys.argv[1]
    if '--no-fetch' not in sys.argv:
        subprocess.run(['git', '-C', repo, 'fetch', 'origin', '+refs/pull/*/head:refs/remotes/pull/*', '--quiet'], check=True)
    seen, by_pull, titles = set(), collections.OrderedDict(), {}
    for number in pull_numbers(repo):
        titles[number] = git(repo, 'log', '-1', '--format=%s', 'refs/remotes/pull/%d' % number).strip()
        fresh = []
        for path, key, text in added_arabic(repo, 'origin/main', 'refs/remotes/pull/%d' % number, ['resources/lang']):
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
