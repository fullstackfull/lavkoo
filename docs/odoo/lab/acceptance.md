# The table of acceptance: what ran where

One set of tests, two servers. Without a setting it runs on the [simulator](simulator.md) for 17.0, 18.0 and 19.0, which is what CI does. Against a real test Odoo, word for word the same:

```
scripts/odoo-lab/lab.sh start 19.0
scripts/odoo-lab/lab.sh accept 19.0                  # resets the lab, then runs tests/Feature/Odoo/Lab/Acceptance
scripts/odoo-lab/lab.sh accept 19.0 --filter Goods   # more words go to phpunit
```

It reaches both in one way only: over HTTP, with the client and the engine of the shop.

**How to read the last column.** `engine`: the shop's own engine did it. `steps`: the steps a part takes were carried out with the shop's client and the figures of Odoo are right; that the part takes these steps is proved by its own tests and by the journeys.

## General

| Case | Simulator | Test Odoo 17.0, 18.0, 19.0 | By |
|---|---|---|---|
| Order 100 and cost 7 of two shops in one database: four documents, none shared | yes | yes | engine |
| Cut after an order and after a bill was saved, then sent ten times: one of each | yes | yes | engine |
| Read-only: a job queued before writes nothing | yes | yes | engine |
| Preview keeps nothing → reading → one write → its match → taken back | yes | yes | engine |
| Seven records of one second over pages of two: each once, and one later change alone | yes | yes | engine |
| A user who may only read: refused by name, no other connection steps in | yes | yes | engine |
| A document of one company from the scope of another: untouched | yes | yes | engine |
| Two servers with the same ids | yes | no, one server for each release | engine |
| Half a page, a cut answer, a right or a key taken away | yes | no, a real one is not broken to order | engine |
| Ten, two sold: eight free, eight left, asking again takes nothing | yes | yes | steps |
| The last piece for two orders, one after the other: one hold | yes | yes | steps |
| The last piece for two orders **at the same moment**: Odoo holds it twice | yes | yes, in the recorded pages | steps |
| Two of four sent, the rest cancelled, one returned | yes | yes | steps |
| One barcode for two products: refused | yes | yes | steps |
| No code, setting or package names Premier Dash, and nobody but the connected server is called | yes | not needed | engine |

## Money

| Case | Figures held | Simulator | Test Odoo 17.0, 18.0, 19.0 | By |
|---|---|---|---|---|
| Goods a supplier sends | 100 − 60 − 5 − 10 − 4 = 21, one invoice, one bill, shelf unchanged | yes | yes | steps |
| One order from our shelf and two suppliers | 60 and 24, each bought once by Odoo's own rule | yes | yes | steps |
| A late bill for two sales, then a return without a credit of the supplier | 120 owed in full, posted after the closed day, closed entries the same | yes | yes | steps |
| 120 shared 75 and 25 | 90 and 30; 70 paid, 50 owed | yes | yes | steps |
| Ten per cent, on top of 100 or inside 110; half goes back | 100/10/110 and 50/5/55 | yes | yes | steps |
| Two expenses of one employee, 30 and 12 | one document of 42; on 19.0 dated by the window | yes | yes | steps |
| Three decimals | 4.076, and 4.092 on 17.0 | yes | yes | steps |

## Waiting, and for what

| Case | For |
|---|---|
| The journeys there and back through the shop's own order, and the same once more for each shop | trade, stock and orders, and documents together on `claude/odoo-base` |
| Statement 1,000 − 100 − 90 − 30 − 50 = 730 against 720; one fee from four papers; transfers, currencies | channels |
| Differences shown side by side; +5 and −5; a payout without a bank statement | matching |
| Duplicate paper, a changed amount after approval, renewals | expenses, in its own tests, and then here |
| Registration in the middle of a period, exempt, zero, a country without rules | taxes, in its own tests, and then here |
| Who may see what in the app and on the web | the pages of the parts |
