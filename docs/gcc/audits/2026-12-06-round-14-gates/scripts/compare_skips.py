#!/usr/bin/env python3
"""Compare the skip lists of the two engines.

A test skipped on SQLite is covered only if a real engine RAN it. A test skipped on BOTH
is a coverage gap wearing a pass, and counting skips can never show one: only the names can.
Usage: compare_skips.py <sqlite.log> <engine.log> [<engine.log> ...]
"""
import re, sys

def skipped(path):
    out, inside, cur = {}, False, None
    for line in open(path, errors='replace'):
        line = line.rstrip('\n')
        if re.match(r'^There (were|was) \d+ skipped test', line):
            inside, cur = True, None
            continue
        if not inside:
            continue
        if re.match(r'^(OK|Tests: |ERRORS!|FAILURES!|WARNINGS!)', line):
            inside = False
            continue
        m = re.match(r'^\d+\) (\S+::\S+.*)$', line)
        if m:
            cur = m.group(1); out[cur] = ''
        elif cur and line.strip():
            out[cur] = (out[cur] + ' ' + line.strip()).strip()
    return out

sq = skipped(sys.argv[1])
eng = {}
for p in sys.argv[2:]:
    eng.update(skipped(p))

both = sorted(set(sq) & set(eng))
print(f'skipped on SQLite:      {len(sq)}')
print(f'skipped on the engine:  {len(eng)}')
print(f'skipped on BOTH:        {len(both)}')
print(f'SQLite skips a real engine RAN: {len(set(sq) - set(eng))}')
print(f'engine skips SQLite ran:        {len(set(eng) - set(sq))}')
print()
for t in both:
    print(t)
    print('   sqlite:', sq[t][:200])
    print('   engine:', eng[t][:200])
    print()
