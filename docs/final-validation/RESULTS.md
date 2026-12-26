# How a result is added

In three lines, from a Playwright script:

```js
const { Validation } = require('<repository>/scripts/validation/lib.js');
const validation = new Validation('admin-orders', { market: 'SA', role: 'employee', browser: 'chromium', device: 'desktop 1440' });
validation.passed(validation.address('GET', page.url()), 'The list holds the order just placed', { expected: '…', actual: '…', evidence: 'artifacts/orders.png' });
```

From PHP: `(new Lavkoo\Validation\Results($root))->add('area', [...])` after `require 'scripts/validation/boot.php'`. From a shell: `php scripts/validation/record.php <area> '<json>'`. Then `php scripts/validation/dashboard.php` counts everything again. Never write `README.md` or `dashboard.html` by hand.

Each worker writes to an area of its own (`results/<area>.jsonl`), one JSON object to a line. git joins lines added on two branches (`merge=union`).

## The fields

| Field | What it holds |
| --- | --- |
| `features` | One or more ids of the inventory, or `kind:key` (`route:GET admin/orders/list/{status}`, `setting:refund_day_limit`). `php scripts/validation/inventory.php find <words>` finds them; `validation.address(method, url)` and `validation.feature(kind, key)` answer them in a script |
| `scenario` | What was tried, in one line. The latest result of a scenario in a market, role, browser and device replaces the earlier ones |
| `market` | `SA` `AE` `KW` `QA` `BH` `OM` `EG` `SY`, a list of them, or `all` for what belongs to the platform as a whole |
| `role` `browser` `device` `sha` | Who tried it, on what, against which commit |
| `expected` `actual` `evidence` | What should have happened, what did, and the path of a file or the name of a test that shows it. `PASSED` and `FAILED` are refused without the last two |
| `status` | `PASSED`, `FAILED`, `BLOCKED — EXTERNAL DEPENDENCY`, `NOT AUTHORIZED`, `NOT APPLICABLE — WITH REASON`, `NOT TESTED` |
| `depth` | `opens` when the page or the address was only opened and nothing was wrong with it. Left out, the result says that it **works** |
| `mock` `provider` | `"mock": true` when a stand-in of this machine answered for the provider |
| `defect` `fix` `retest` | The id of the defect, the commit that repaired it, and what trying again gave |

Two things never make a feature `PASSED`: `depth: opens`, which is shown as opened and counted as not tested, and `mock: true`, which leaves the feature blocked by its provider. A failure in one market is not hidden by a success in another.

## Defects

`defects.jsonl`: `id` (`DEF-<AREA>-<number>`, so two workers never take the same one), `class` (`P0` `P1` `P2` `P3` `UX` `Performance` `Compatibility` `Security` `Financial`), `title`, `reproduced`, `cause` (with `file:line`), `markets`, `surfaces`; and when it is repaired a second line with the same `id`, `fix` (the commit) and `retest`. It is counted as fixed only when it has a commit and `retest` is `PASSED`.

## What a run went through

`php scripts/validation/reached.php <area> <request log> …` reads the log of a test server (`php -S`, nginx, or the one `validation.logRequests(page, file)` writes), asks the router which address each request was, and writes `reached/<area>.jsonl`. The dashboard shows it beside the status. **Reached is not passed.**

## The inventory

`php scripts/validation/inventory.php build --customer=<lavkooapp> --seller=<lavkooappseller>` writes `inventory/*.json` from the router, the menus, the Blade files, the settings, the registers of Theme Studio, the clock, the queue, the console, the messages, the integrations, the two apps and the trackers. `check` fails when the code has something the inventory lacks; `tests/Unit/Ci/TheInventoryHoldsEveryFunctionTest` runs it. An id is made from the kind and the key, so it survives a new name and a new order.

What it cannot see: a control drawn only by a script, a label that comes from the database, a page a theme or an add-on outside the repository draws, and whether a function does what its name says.
