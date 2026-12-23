# Reading sheet: the restricted security annexes

For the person the owner names as security reviewer. Nobody is named yet, and no cell below is filled.

The annexes of the audit of 12 November hold the detail of 222 findings. They were never published: no copy is on any branch of the three
repositories, so the owner gives them to the reviewer privately. **This repository is public. Write no detail of a finding here**, only which
answer applies. This page is the answer to `m:453`, "The restricted annex is read by someone".

## What to do

1. Read the annex text of one id.
2. Look at the code as it is today. The [closure map](../audits/2026-11-25-p0-security-id-closure-map.md) says, for each of the 27 ids below that
   carry P0, which file the public reports name and what was done there. It was rebuilt from the public reports, not from the annexes, so it can
   be wrong about what an id is.
3. Fill ONE of the three cells: the commit or the test that closed it; the day you found it still open; or the day and the document that withdrew the
   claim. A finding that is still open is also told to the owner, privately.
4. Write a row in the table "Readings that no pull request triggers" of [REVIEW_GATES.md](../REVIEW_GATES.md): your name, the day and the ids you
   read. Part of the list is a reading of that part.

The ids, areas and priorities are those of the [public triage](../audits/2026-11-12-1240-discovery-02-followup/01-security-triage-public.md).

## First: the 27 ids that carry P0, 23 of them without a condition

| Id | Area | Priority | Closed by | Still open | Claim withdrawn |
|---|---|---|---|---|---|
| `SEC-E04-01` | sign-in | P0 |  |  |  |
| `SEC-E04-02` | sign-in | P0 |  |  |  |
| `SEC-E04-03` | sign-in | P0 |  |  |  |
| `SEC-E04-04` | sign-in | P0 |  |  |  |
| `SEC-E04-05` | sign-in | P0 |  |  |  |
| `SEC-E04-06` | authorisation | P0 |  |  |  |
| `SEC-E05-01` | authorisation | P0 |  |  |  |
| `SEC-E05-02` | authorisation | P0 |  |  |  |
| `SEC-E05-03` | authorisation | P0 |  |  |  |
| `SEC-E09-01` | payment and callbacks | P0 |  |  |  |
| `SEC-E10-01` | payment and callbacks | P0 |  |  |  |
| `SEC-E10-02` | payment and callbacks | P0 |  |  |  |
| `SEC-E11-17` | authorisation | P1 (P0 on a condition) |  |  |  |
| `SEC-E14-01` | authorisation | P0 |  |  |  |
| `SEC-E14-02` | authorisation | P0 |  |  |  |
| `SEC-E14-03` | wallet and balance | P0 |  |  |  |
| `SEC-E14-04` | authorisation | P0 |  |  |  |
| `SEC-E14-08` | authorisation | P0 |  |  |  |
| `SEC-E14-09` | authorisation | P0 |  |  |  |
| `SEC-E15-01` | tests and CI | P2 (P0 on a condition) |  |  |  |
| `SEC-E16-01` | customer app | P0 |  |  |  |
| `SEC-E17-01` | seller app | P0 |  |  |  |
| `SEC-E18-03` | payment and callbacks | P1 (P0 on a condition) |  |  |  |
| `SEC-E19-01` | authorisation | P0 |  |  |  |
| `SEC-E19-02` | sign-in | P0 |  |  |  |
| `SEC-E20-04` | orders and cart | P0 |  |  |  |
| `SEC-E22-05` | sign-in | P0 (on a condition) |  |  |  |

## Then: the other 195

| Id | Area | Priority | Closed by | Still open | Claim withdrawn |
|---|---|---|---|---|---|
| `SEC-E01-01` | settings and secrets | P1 |  |  |  |
| `SEC-E01-02` | authorisation | P1 |  |  |  |
| `SEC-E01-03` | authorisation | P1 |  |  |  |
| `SEC-E01-04` | notifications | P1 |  |  |  |
| `SEC-E01-05` | files and paths | P1 |  |  |  |
| `SEC-E01-06` | sessions and tokens | P1 |  |  |  |
| `SEC-E01-07` | files and paths | P2 |  |  |  |
| `SEC-E01-08` | files and paths | P2 |  |  |  |
| `SEC-E01-09` | sign-in | P2 |  |  |  |
| `SEC-E01-10` | payment and callbacks | P2 |  |  |  |
| `SEC-E01-11` | payment and callbacks | P2 |  |  |  |
| `SEC-E01-12` | administration and audit | P1 (depends on the installation) |  |  |  |
| `SEC-E01-13` | administration and audit | P1 |  |  |  |
| `SEC-E01-14` | settings and secrets | P2 |  |  |  |
| `SEC-E01-15` | payment and callbacks | P1 |  |  |  |
| `SEC-E01-16` | payment and callbacks | P2 |  |  |  |
| `SEC-E02-01` | cache | P1 |  |  |  |
| `SEC-E02-02` | sessions and tokens | P1 |  |  |  |
| `SEC-E02-03` | tests and CI | P2 |  |  |  |
| `SEC-E02-04` | authorisation | not classed |  |  |  |
| `SEC-E02-05` | files and paths | P2 |  |  |  |
| `SEC-E02-06` | cache | P2 |  |  |  |
| `SEC-E02-07` | cache | P1 (after a check) |  |  |  |
| `SEC-E02-08` | catalogue and advertising | not classed |  |  |  |
| `SEC-E03-01` | sign-in | P1 |  |  |  |
| `SEC-E03-02` | settings and secrets | P2 |  |  |  |
| `SEC-E03-03` | authorisation | P1 |  |  |  |
| `SEC-E03-04` | wallet and balance | P1 |  |  |  |
| `SEC-E03-05` | orders and cart | P1 |  |  |  |
| `SEC-E04-07` | sign-in | P1 |  |  |  |
| `SEC-E04-08` | wallet and balance | P1 |  |  |  |
| `SEC-E04-09` | sign-in | P1 |  |  |  |
| `SEC-E04-10` | wallet and balance | P1 |  |  |  |
| `SEC-E04-11` | payment and callbacks | P1 |  |  |  |
| `SEC-E04-12` | sessions and tokens | P2 |  |  |  |
| `SEC-E04-13` | sign-in | P2 |  |  |  |
| `SEC-E04-14` | sessions and tokens | P2 |  |  |  |
| `SEC-E04-15` | other | P2 |  |  |  |
| `SEC-E04-16` | wallet and balance | P1 |  |  |  |
| `SEC-E04-17` | authorisation | P1 |  |  |  |
| `SEC-E04-18` | wallet and balance | P1 |  |  |  |
| `SEC-E05-04` | authorisation | P1 |  |  |  |
| `SEC-E05-05` | authorisation | P1 |  |  |  |
| `SEC-E05-06` | authorisation | P1 |  |  |  |
| `SEC-E05-07` | sign-in | P2 |  |  |  |
| `SEC-E05-08` | authorisation | P2 |  |  |  |
| `SEC-E05-09` | wallet and balance | P1 |  |  |  |
| `SEC-E06-01` | notifications | P1 |  |  |  |
| `SEC-E06-02` | cache | P1 |  |  |  |
| `SEC-E06-03` | sessions and tokens | P1 |  |  |  |
| `SEC-E06-04` | catalogue and advertising | P1 |  |  |  |
| `SEC-E06-05` | settings and secrets | P2 |  |  |  |
| `SEC-E06-06` | orders and cart | P1 |  |  |  |
| `SEC-E07-01` | cache | P1 |  |  |  |
| `SEC-E07-02` | catalogue and advertising | P2 |  |  |  |
| `SEC-E07-03` | catalogue and advertising | P2 |  |  |  |
| `SEC-E07-04` | authorisation | P2 |  |  |  |
| `SEC-E08-01` | catalogue and advertising | medium to low |  |  |  |
| `SEC-E08-02` | files and paths | high |  |  |  |
| `SEC-E08-03` | catalogue and advertising | low |  |  |  |
| `SEC-E08-04` | catalogue and advertising | low |  |  |  |
| `SEC-E08-05` | orders and cart | medium to low |  |  |  |
| `SEC-E08-06` | catalogue and advertising | high |  |  |  |
| `SEC-E08-07` | tests and CI | INFO |  |  |  |
| `SEC-E08-08` | orders and cart | medium |  |  |  |
| `SEC-E08-09` | stock and providers | not classed |  |  |  |
| `SEC-E08-10` | authorisation | not classed |  |  |  |
| `SEC-E08-11` | orders and cart | not classed |  |  |  |
| `SEC-E08-12` | stock and providers | not classed |  |  |  |
| `SEC-E08-13` | authorisation | not classed |  |  |  |
| `SEC-E08-14` | catalogue and advertising | not classed |  |  |  |
| `SEC-E09-02` | orders and cart | P1 |  |  |  |
| `SEC-E09-03` | orders and cart | P1 |  |  |  |
| `SEC-E09-04` | orders and cart | P2 |  |  |  |
| `SEC-E09-05` | orders and cart | P2 |  |  |  |
| `SEC-E09-06` | orders and cart | P1 |  |  |  |
| `SEC-E09-07` | wallet and balance | P1 |  |  |  |
| `SEC-E09-08` | orders and cart | P1 |  |  |  |
| `SEC-E09-09` | orders and cart | P2 |  |  |  |
| `SEC-E09-10` | orders and cart | P1 |  |  |  |
| `SEC-E09-11` | cache | P1 (inferred) |  |  |  |
| `SEC-E10-03` | payment and callbacks | P1 |  |  |  |
| `SEC-E10-04` | payment and callbacks | P1 |  |  |  |
| `SEC-E10-05` | wallet and balance | P1 |  |  |  |
| `SEC-E10-06` | settings and secrets | P2 |  |  |  |
| `SEC-E10-07` | payment and callbacks | P2 |  |  |  |
| `SEC-E10-08` | payment and callbacks | P2 |  |  |  |
| `SEC-E11-01` | stock and providers | P1 |  |  |  |
| `SEC-E11-02` | stock and providers | P1 or P2 (on a condition) |  |  |  |
| `SEC-E11-03` | other | not classed |  |  |  |
| `SEC-E11-04` | administration and audit | P2 |  |  |  |
| `SEC-E11-05` | settings and secrets | P2 |  |  |  |
| `SEC-E11-06` | stock and providers | not classed |  |  |  |
| `SEC-E11-07` | stock and providers | not classed |  |  |  |
| `SEC-E11-08` | authorisation | not classed |  |  |  |
| `SEC-E11-09` | channels and marketplaces | not classed |  |  |  |
| `SEC-E11-10` | stock and providers | not classed |  |  |  |
| `SEC-E11-11` | channels and marketplaces | not classed |  |  |  |
| `SEC-E11-12` | orders and cart | not classed |  |  |  |
| `SEC-E11-13` | stock and providers | not classed |  |  |  |
| `SEC-E11-14` | orders and cart | not classed |  |  |  |
| `SEC-E11-15` | stock and providers | not classed |  |  |  |
| `SEC-E11-16` | stock and providers | not classed |  |  |  |
| `SEC-E12-01` | channels and marketplaces | P2 |  |  |  |
| `SEC-E12-02` | channels and marketplaces | P2 |  |  |  |
| `SEC-E12-03` | channels and marketplaces | P2 |  |  |  |
| `SEC-E12-04` | channels and marketplaces | not classed |  |  |  |
| `SEC-E12-05` | channels and marketplaces | not classed |  |  |  |
| `SEC-E12-06` | channels and marketplaces | not classed |  |  |  |
| `SEC-E12-07` | authorisation | not classed |  |  |  |
| `SEC-E12-08` | authorisation | not classed |  |  |  |
| `SEC-E12-09` | stock and providers | not classed |  |  |  |
| `SEC-E12-10` | stock and providers | not classed |  |  |  |
| `SEC-E12-11` | channels and marketplaces | not classed |  |  |  |
| `SEC-E12-12` | channels and marketplaces | not classed |  |  |  |
| `SEC-E12-13` | channels and marketplaces | not classed |  |  |  |
| `SEC-E12-14` | channels and marketplaces | not classed |  |  |  |
| `SEC-E12-15` | channels and marketplaces | not classed |  |  |  |
| `SEC-E13-01` | authorisation | P1 |  |  |  |
| `SEC-E13-02` | sign-in | P2 |  |  |  |
| `SEC-E13-03` | wallet and balance | P1 |  |  |  |
| `SEC-E13-04` | wallet and balance | P1 |  |  |  |
| `SEC-E14-05` | wallet and balance | P1 |  |  |  |
| `SEC-E14-06` | authorisation | P1 |  |  |  |
| `SEC-E14-07` | authorisation | P1 |  |  |  |
| `SEC-E14-10` | authorisation | P1 |  |  |  |
| `SEC-E14-11` | sessions and tokens | P1 |  |  |  |
| `SEC-E14-12` | authorisation | P2 |  |  |  |
| `SEC-E14-13` | notifications | P2 |  |  |  |
| `SEC-E14-14` | other | P2 |  |  |  |
| `SEC-E15-02` | tests and CI | P2 |  |  |  |
| `SEC-E15-03` | tests and CI | P2 |  |  |  |
| `SEC-E15-04` | tests and CI | P2 |  |  |  |
| `SEC-E15-05` | payment and callbacks | P1 |  |  |  |
| `SEC-E15-06` | tests and CI | P1 |  |  |  |
| `SEC-E15-07` | tests and CI | P1 |  |  |  |
| `SEC-E16-02` | customer app | P1 |  |  |  |
| `SEC-E16-03` | customer app | P1 |  |  |  |
| `SEC-E16-04` | customer app | P1 |  |  |  |
| `SEC-E16-05` | customer app | P2 |  |  |  |
| `SEC-E16-06` | customer app | P2 |  |  |  |
| `SEC-E16-07` | settings and secrets | P1 |  |  |  |
| `SEC-E16-08` | customer app | P2 |  |  |  |
| `SEC-E16-09` | customer app | not classed |  |  |  |
| `SEC-E16-10` | tests and CI | not classed |  |  |  |
| `SEC-E16-11` | customer app | not classed |  |  |  |
| `SEC-E16-12` | customer app | not classed |  |  |  |
| `SEC-E16-13` | customer app | not classed |  |  |  |
| `SEC-E16-14` | payment and callbacks | not classed |  |  |  |
| `SEC-E16-15` | customer app | not classed |  |  |  |
| `SEC-E16-16` | notifications | not classed |  |  |  |
| `SEC-E16-17` | sessions and tokens | not classed |  |  |  |
| `SEC-E16-18` | customer app | not classed |  |  |  |
| `SEC-E16-19` | sign-in | not classed |  |  |  |
| `SEC-E17-02` | seller app | P1 |  |  |  |
| `SEC-E17-03` | catalogue and advertising | P2 |  |  |  |
| `SEC-E17-04` | sessions and tokens | not classed |  |  |  |
| `SEC-E17-05` | sessions and tokens | not classed |  |  |  |
| `SEC-E18-01` | sign-in | P1 |  |  |  |
| `SEC-E18-02` | payment and callbacks | P1 |  |  |  |
| `SEC-E18-04` | orders and cart | P1 |  |  |  |
| `SEC-E18-05` | orders and cart | P1 |  |  |  |
| `SEC-E18-06` | wallet and balance | P1 |  |  |  |
| `SEC-E19-03` | sign-in | P1 |  |  |  |
| `SEC-E19-04` | sessions and tokens | P1 |  |  |  |
| `SEC-E19-05` | authorisation | P1 |  |  |  |
| `SEC-E19-06` | notifications | P1 |  |  |  |
| `SEC-E19-07` | seller app | P2 |  |  |  |
| `SEC-E19-08` | sign-in | P2 |  |  |  |
| `SEC-E19-09` | other | not classed |  |  |  |
| `SEC-E19-10` | administration and audit | P2 |  |  |  |
| `SEC-E19-11` | sign-in | P2 |  |  |  |
| `SEC-E19-12` | seller app | P1 |  |  |  |
| `SEC-E20-01` | authorisation | P1 |  |  |  |
| `SEC-E20-02` | administration and audit | P1 (inferred) |  |  |  |
| `SEC-E20-03` | orders and cart | P1 |  |  |  |
| `SEC-E20-05` | authorisation | P1 |  |  |  |
| `SEC-E20-06` | stock and providers | P1 |  |  |  |
| `SEC-E21-01` | settings and secrets | not classed |  |  |  |
| `SEC-E21-02` | tests and CI | not classed |  |  |  |
| `SEC-E21-03` | tests and CI | not classed |  |  |  |
| `SEC-E21-04` | settings and secrets | urgent (proposed) |  |  |  |
| `SEC-E22-01` | sessions and tokens | P1 |  |  |  |
| `SEC-E22-02` | orders and cart | P2 |  |  |  |
| `SEC-E22-03` | orders and cart | P1 |  |  |  |
| `SEC-E22-04` | sign-in | P1 |  |  |  |
| `SEC-E22-06` | sign-in | P1 |  |  |  |
| `SEC-E22-07` | catalogue and advertising | P1 |  |  |  |
| `SEC-E22-08` | orders and cart | P2 |  |  |  |
| `SEC-E22-09` | other | P2 |  |  |  |
| `SEC-E22-10` | payment and callbacks | P2 |  |  |  |
| `SEC-E22-11` | orders and cart | P1 |  |  |  |
| `SEC-E23-01` | administration and audit | P1 |  |  |  |
| `SEC-E23-02` | settings and secrets | P1 |  |  |  |
| `SEC-E23-03` | sign-in | P2 |  |  |  |
