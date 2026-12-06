# A seller's Revenue across six currencies: what was fixed, and the one thing left for the owner

**Status:** the display half is built and ships OFF behind `gcc.seller.revenue_by_currency` (E-18). The decision below is the
owner's and nothing in this branch pre-empts it: no row was migrated, backfilled, converted or deleted, and no exchange rate
was introduced anywhere.

The owner's instruction this work answers, verbatim and translated: *"Do not add SAR and AED and KWD amounts into one Revenue
value with no currency named. Isolate the work that is needed from the decision about historical rows, and do not display a
misleading amount as though it were a valid financial total."*

---

## The paragraph the owner needs, to take the decision

**Four seller-facing figures now refuse to add two currencies, and they will be right from the day the switch is turned on —
but three analytics tables hold a `revenue` column that has been ADDED UP row by row since the platform was built, with no
record anywhere of which currency each addition was in, and those running totals cannot be split after the fact unless the
events that produced them are still on disk.** The split is recoverable only through the individual `order_placed` rows in
`analytics_events`, which name their order (`entity_type = 'order'`, `entity_id` = the order's id) and so can be joined to
`orders.currency_code`, which is never deleted — and those events are pruned at **90 days** by default, while the running
totals they fed are kept for **400 days** (`analytics_sessions`) and **1,100 days** (`analytics_daily`). So the window in
which any of this is recoverable is 90 days wide and it moves. **The decisive measurement is that the question is empty
TODAY**: this platform sells in one market, so every one of those accumulated figures is in the store's own currency as a
matter of fact and not of assumption, and stamping them with it costs nothing and guesses nothing. It stops being empty the
day the second market takes its first order, and anything accumulated between that day and the day the columns exist is
unrecoverable 90 days later. The decision the owner has to take is therefore not "what do we do about the old rows" but
"**do the three tables get a currency column before the second market starts selling, or do we accept that the first
weeks of six-market analytics revenue can never be split?**" — and, if the answer is the first, whether the rows that exist
at that moment are stamped with the store's base currency (which is what they are) or left empty and read as it (which is
what every reader of this repository already does with an unlabelled money row).

---

## What was measured, and what it showed

Each candidate surface was answered from its query, not from the name of its variable.

| surface | the query | mixes currencies? |
|---|---|---|
| vendor dashboard, "revenue this month" and its percentage (`app/Services/Vendor/VendorDashboardStatsService.php`) | `COALESCE(SUM(order_amount), 0)` over `orders` by `seller_id` and a date window, no currency dimension | **YES**, and the card printed it through `<x-ui.money>`, i.e. under the store's own currency symbol |
| Seller Home, `sales` and `avg_order_value` KPIs (`app/Services/SellerCenter/Lists/HomeMetrics.php`) | `Revenue::total()` — `SUM(price * qty - discount)` over delivered `order_details`, no currency dimension | **YES**, and the strip labelled it with the store's own currency code |
| Seller Home, the sales trend (one point per day, same file) | the same sum per day | **YES** |
| the daily briefing's `revenue` and its day-over-day percentage (`app/Services/SellerIntelligence/DailyBriefingService.php`), which the seller app reads from `GET api/v3/seller/seller-center/control-tower/briefing` | the same sum per day, plus `(now - before) / before` between two days | **YES**, in both the figure and the percentage |
| Seller Home, the top-products card's per-product `revenue` (same file, the line this task was briefed to look at) | would be the same sum grouped by product | **NO — the query cannot run at all.** `Revenue::lines()` filters `created_at` unqualified and the card then joins `products`, which has a `created_at` of its own, so the statement is ambiguous on both engines. `HomeController::safely()` catches it and the card renders its empty state, which is why nobody has reported it. Recorded, with a reproducer, and deliberately not fixed: see the defects section below. |
| the two seller reports (`app/Services/Reports/SellerReportService.php`) | already grouped by `orders.currency_code`, combined figure withheld | **NO** — done by K-04.2 |
| the seller analytics summary (`app/Services/Analytics/Reporting/AnalyticsReporting.php::forVendor`) | already grouped by `analytics_events.currency` | **NO** — done by K-04.2 |
| the seller reconciliation verdict (`app/Services/Marketplace/SellerReconciliationService.php`) | already grouped, verdict withheld | **NO** — done by K-04.2 |
| the severity engine's revenue baseline (`app/Services/SellerIntelligence/Severity/SellerBaselineProvider.php`) | `SUM(price * qty)` over 30 days, no currency dimension | **it mixes, and it is not money.** It is the divisor of a ratio — an issue's impact as a share of the shop's own turnover — and what the engine publishes is a score out of 100, never an amount. A mixed divisor makes a score imprecise for a two-market shop; it does not put a false total in front of a seller. Out of scope here and named so the next reader does not have to re-derive it. |

**The pattern is one surface deep, not two.** Every figure above reduces to one of two queries — `SUM(orders.order_amount)`
and `Revenue::NET_LINE` over delivered lines — so the change is one new grouped read per query and one place that decides
whether the grouping applies (`app/Services/Marketplace/SellerRevenueCurrency.php`), reusing the refusal
`App\Services\Marketplace\SellerMarketTotals` already gives the payout screen, the ledger statement, the stock value, the two
reports, the reconciliation and the analytics summary, in the same words, so the seller app has one shape to handle and not
seven.

---

## The rows already accumulated, measured row by row

These are the only places in this repository where a seller-visible `revenue` is a **running total** rather than a figure
computed from rows that each keep their own amount. An order and an order line each record their own `currency_code`
(migrations `2026_11_26_100000` and `2026_11_27_100000`), so no report over orders is part of this question: it can always be
grouped later.

| row | writer | how it accumulates | kept for | can it be split per currency afterwards? |
|---|---|---|---|---|
| `analytics_sessions.revenue` | `EventRecorder::applySessionDelta()` — `UPDATE ... SET revenue = revenue + <value>` | one visit's sales, added as they happen | 400 days (`analytics_retention_session_days`) | **only while the visit's events survive.** The session row has no order id; the `order_placed` events do. 90 days by default. |
| `analytics_visitors.revenue` | `EventRecorder::applyVisitorDelta()` — the same `revenue + <value>` | every visit a visitor ever made, across every storefront | no prune: the table is not in `AnalyticsRollup::prune()` | **the worst case of the three.** A visitor's lifetime spans markets by definition, and nothing is pruned, so this is the row most likely to be genuinely mixed and the only one with no retention bound. |
| `analytics_campaigns.revenue` | `AnalyticsRollup::rollupCampaignPerformance()` — `SUM(revenue)` over `analytics_sessions`, written back over all time | rebuilt on every rollup run | **inherits the session rows.** Nothing has to be decided about this table on its own: fix the sessions and the next run fixes this. |
| `analytics_daily.revenue` | `AnalyticsRollup::put()` via `updateOrInsert` | **rebuilt**, per day, from the events and sessions of that day — "a rollup is a REBUILD of the day from its source rows" | 1,100 days (`analytics_retention_daily_days`) | **rebuildable**, for any day whose source rows survive: 90 days for the dimensions read from events, 400 for those read from sessions. Older days keep the figure they hold. |

Two other accumulated money totals exist and are **not** this decision, recorded here only so the owner is not asked the same
question twice:

- `admin_wallets`' five running totals are the platform's own money, not a seller's. They are E-17.3's question, already
  answered in part: `App\Services\Marketplace\PlatformWalletChain` keys new bookings per company and currency and treats the
  single row every installation already has as the base chain, which is exactly option D below applied there. The remaining
  historical half is recorded on that card.
- `vendor_ledger_entries` each carry their own `currency`, so the ledger is not a running total. Its own caveat — that an
  installation may hold entries whose LABEL is not the currency of their amount — is recorded against
  `gcc.settlements.one_currency` in `config/gcc.php` and is a different question.

**One defect of the WRITER that bears on every option below**, found by K-04.2 and re-confirmed here: `Analytics::currency()`
answers `config('currency_code') ?? getWebConfig(name: 'currency_model')`, and `currency_model` is `single_currency` or
`multi_currency` — the currency MODEL, not a currency code. So on an installation that sets no `currency_code`,
`analytics_events.currency` holds a word that is not a currency at all. **The recovery route in the paragraph above therefore
does not go through that column**: it goes through the event's order id and `orders.currency_code`, which is written by the
storefront snapshot and is a real code or nothing.

---

## The options, and what each costs

| | What it means | What it costs |
|---|---|---|
| **A. Display only; leave every accumulated row alone** (what is built today) | The four figures refuse to add two currencies, computed from rows that each name their own currency. The three analytics tables keep their unlabelled running totals and no reader treats them as a per-currency figure. | Nothing, and nothing is lost that is not already lost. But the seller analytics summary keeps reading `analytics_events` for its split while the campaign and visitor figures stay unsplittable, so two analytics numbers on one screen answer to different rules — which is a reporting inconsistency an operator will eventually ask about. |
| **B. Give the three tables a currency column, before the second market sells** (recommended) | A nullable `currency_code` on `analytics_sessions`, `analytics_visitors` and `analytics_daily`, written from the order's own currency, with the rows that exist at that moment left empty and read as the store's base currency — the reading every unlabelled money row in this repository already gets. | One additive migration and one change to three `revenue + x` writers. **While the platform sells in one market this is not a guess**: every existing figure IS in the store's currency. The only cost is that it has to happen before the second market's first order, which makes it a dated piece of work rather than an open one. |
| **C. The same column, plus a recompute of what the surviving events can answer** | As B, and a one-off pass that rewrites each session's and each day's revenue per currency by joining the surviving `order_placed` events to `orders.currency_code`. | Everything B costs, plus a backfill over a money column, which is a write the owner has to authorise separately. **It buys nothing while the platform is in one market** — the figures it would compute are the figures B already assumes — and it buys only the last 90 days once it is not. Worth doing only if the columns arrive AFTER the second market has been selling, which is the case B is meant to avoid. |
| **D. Zero or discard the accumulated history** | The three columns are reset, or the rows dropped, when the currency column arrives. | Throws away years of a single-market platform's correct analytics revenue to solve a problem that platform does not have. Not recommended under any reading. |
| **E. Convert everything to one currency at some rate** | A rate is applied so that one number can be shown again. | **Out of scope by instruction and recorded here only to be refused.** There is no rate in this change anywhere. Choosing one is a financial decision that belongs in `docs/gcc/OPEN-FINANCIAL-DECISIONS.md`, and a converted historical figure cannot be converted back. |

## What is already done and needs no decision

- The switch, `gcc.seller.revenue_by_currency`, defaulting OFF, with the whole off path proved byte-identical to `fbc305f4`
  statement by statement (`tests/Feature/Storefront/SellerRevenueDormancyPinTest.php`: 27 statements and four digests across
  the four paths, measured against the reverted services and reproduced exactly by the head).
- The four figures, with the switch on, in `tests/Feature/Storefront/SellerRevenueNamesItsCurrencyTest.php`: a seller in one
  currency keeps the figure and gains its code; a seller in two gets no combined figure, each currency's own real figure and
  the reason; the comparison against the previous period is refused where the two periods are in different currencies; an
  order that names no currency is read as the store's own money, so **Saudi behaviour does not move**; counts, units and
  rates are untouched, because a unit sold in Riyadh and a unit sold in Dubai are two units.
- The vendor dashboard's card itself, rendered in that test, because the service withholding the figure was only half the
  job: the card read `$revenue['current'] ?? 0` and would have printed a withheld figure as a confident zero in riyals.
