#!/usr/bin/env python3
"""Refreshes `data/lavkoo-pulls.json`, the stored index of lavkoo's pull requests that `gen_pr_ledger.py` reads.

usage: fetch_lavkoo_pulls.py [--repo=owner/name] [--out=path] [--check]

Why this exists. The index was taken by hand, and `gen_pr_ledger.py` carried a hard-coded table (`EXTRA`) for every pull request opened
after that -- a table somebody had to extend by hand each round, with a title and a base typed from a screen and a state hard-coded to
`draft`. Round 10 found the cost of that: the ledger went on calling pull requests drafts after they had been merged. The index is the
remote's own record, so the only honest way to keep it current is to ask the remote. On 2026-12-05 the index held 170 of the remote's 216
pull requests, so 46 of them had no title, no base and no state in the ledger at all.

Read-only against GitHub: one paged GET of `/pulls?state=all`, no write, no run dispatched. `--check` writes nothing and exits 1 when the
stored index no longer matches the remote, which is what a reader of a stale ledger needs to be told.

The list endpoint does not carry `additions`, `deletions` or `changed_files`; they stay null, as they already are for every row the index
was taken with. Nothing in the generators reads them.
"""
import json
import os
import subprocess
import sys

DEFAULT_REPO = 'fullstackfull/lavkoo'
DEFAULT_OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'data', 'lavkoo-pulls.json')
FIELDS = '.[] | {number, title, state, draft, merged_at, created_at, updated_at, head: .head.ref, base: .base.ref, sha: .head.sha}'


def argument(name, fallback):
    for value in sys.argv[1:]:
        if value.startswith('--%s=' % name):
            return value[len(name) + 3:]
    return fallback


def pulls(repo):
    found = []
    page = 1
    while True:
        # Paged by hand rather than with --paginate: that flag has been seen to stop after the first page without saying so.
        path = 'repos/%s/pulls?state=all&per_page=100&page=%d' % (repo, page)
        out = subprocess.run(['gh', 'api', '-X', 'GET', path, '--jq', FIELDS],
                             capture_output=True, text=True, timeout=180, check=True).stdout.strip()
        rows = [json.loads(line) for line in out.splitlines() if line]
        if not rows:
            return found
        found.extend(rows)
        page += 1


def stored(row):
    return {
        'additions': None,
        'base': row['base'],
        'changed_files': None,
        'created': row['created_at'],
        'deletions': None,
        'draft': row['draft'],
        'head': row['head'],
        'merged': row['merged_at'] is not None,
        'merged_at': row['merged_at'],
        'number': row['number'],
        'sha': row['sha'],
        'state': row['state'],
        'title': row['title'],
        'updated': row['updated_at'],
    }


def main():
    repo = argument('repo', DEFAULT_REPO)
    out = argument('out', DEFAULT_OUT)
    index = sorted((stored(row) for row in pulls(repo)), key=lambda item: item['number'])
    merged = sum(1 for item in index if item['merged'])
    text = json.dumps(index, indent=1, ensure_ascii=False) + '\n'

    if '--check' in sys.argv[1:]:
        current = open(out, encoding='utf-8').read() if os.path.exists(out) else ''
        if current == text:
            print('the stored index is the remote: %d pull requests, %d merged' % (len(index), merged))
            return 0
        held = {item['number'] for item in json.loads(current)} if current else set()
        print('the stored index is stale: the remote has %d pull requests, the index %d; missing %s'
              % (len(index), len(held), ', '.join(str(n['number']) for n in index if n['number'] not in held) or 'none'))
        return 1

    open(out, 'w', encoding='utf-8').write(text)
    print('wrote %s: %d pull requests, %d merged, %d draft, %d open'
          % (out, len(index), merged, sum(1 for item in index if item['draft']),
             sum(1 for item in index if item['state'] == 'open')))
    return 0


if __name__ == '__main__':
    sys.exit(main())
