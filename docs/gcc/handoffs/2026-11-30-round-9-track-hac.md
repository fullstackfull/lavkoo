# Round 9, Track H/A/C — 22 criteria raised, one finding escalated, and the 22 MISSING measured one by one

**Branch** `gcc/r9-hac`, cut from `origin/gcc/r8-integration` at `34e1ee85`. No merge, no production, no market
activated. Every run named below was read, not assumed.

## What moved

| Axis | Before | After |
|---|---|---|
| H — shipping and integrations | 141 MET / 6 CODED / 10 MISSING | **144 / 3 / 10** |
| A — six-country base and identity | 141 / 23 / 9 | **152 / 12 / 9** |
| C — inventory and fulfilment | 86 / 5 / 3 | **91 / 0 / 3** |
| **Total** | 368 / 34 / 22 | **387 / 15 / 22** |

Axis C has no CODED criteria left. No application code was changed in this round: every teeth figure quoted on a
card was measured by breaking the behaviour in a scratch copy and restoring it.

### Raised with a test written this round

- **H2-V1** — a channel order reaches a provider only through a recorded routing decision (7 tests; the
  dispatcher driven through every way a decision can fail to be one, with the recipient-read count asserted at
  zero beside each refusal). Teeth 5 of 7.
- **H2-V1** — a provider and a sales channel stay separate concepts (4 tests; both directions a new entry
  arrives from, plus the Amazon FBA shelf that would collapse the two). Teeth 2 of 4.
- **H2-V2** — each channel's listing requirements are readable per market (6 tests; two Amazon accounts asked
  with their own marketplace ids, two Trendyol accounts each spending their own call, and noon recorded as the
  honest exception — its category read carries no market of its own). Teeth 1.
- **A1-V2** — the SEO surfaces exist at all (8 tests; wiring and not output, because the recorded failure here
  was tags that were built, tested and never included in a page). Teeth 1.
- **A1-09** — the nine-concepts glossary, written into this repository and resolved against the tree
  (`docs/gcc/NINE-CONCEPTS-GLOSSARY.md` + 5 tests / 74 assertions). Teeth 1.
- **C-17** — the inventory flow map tested like code (6 tests / 108 assertions: every citation resolves, every
  cited test method still exists, and the two claims that rest on code are read out of the schema and the
  service). Three criteria.
- **C-05** — the balances and holds of an unmarked shelf are the default storefront's (5 tests, on SQLite and
  MariaDB 10.11.14 because the first assertion is about a column). Teeth 2.

### Raised by running what already existed on this head, or by a blocker that another lane had closed

- **A1-11**, **A1-15** — the `Vary: X-Storefront` rule and the product-cache key scan (28 + 14 tests here).
- **A1-03** ×2 — the broken-default refusal and the audited `gcc:storefront:default` command. The criterion
  asks for a change "without a deploy"; an audited command changing a database row is not one.
- **A2-13** ×2 — "nothing fills storefront or legal_entity" was stale: `MarketingConsentScope` fills both and
  drives the real newsletter route with the `X-Storefront` header.
- **A2-V2** ×3 — "that is the recorder called by hand" was stale: `CheckoutLegalAcceptance` calls it from inside
  `generateOrder`'s transaction, which is the one line all seven order paths pass through; and two storefronts
  now record two different selling companies' ids.
- **C-11** — the whole of `tests/Feature/Checkout` on MariaDB 10.11.14 (88 tests / 317 assertions), which is the
  real-engine run the card named. Measured both ways: dropping `->lockForUpdate()` PASSES on SQLite and FAILS on
  MariaDB; dropping `->orderBy('id')` fails on both. The real call site for the web checkout is
  `app/Utils/OrderManager.php:2125`, not `InventoryService::lockProductsForSale` (that is the three POS paths).

### Corrected without moving

- **A1-10** — "not on main, not machine-checked" was stale on both clauses. The register is in the tree and
  `TableOwnershipTest` already failed CI four ways; this round added the half the criterion names and nothing
  checked — DECISIONS guardrail 3, no blanket `country_id`, scanned in the migrations AND in the register's own
  `by` values. Measuring it found the real gap, which is larger than the card said: the register can only speak
  for tables **this repository's migrations create**, and the platform's schema arrives from an untracked dump.
  Counted from the models' own `getTable()`, **119 model tables have no entry at all** — `users`, `shops`,
  `sellers`, `transactions`, `warehouses`, `theme_versions`, `shipping_methods` among them — and 70 of the 161
  that do are `inherited`, which the register itself calls undecided. Classifying those 119 is a per-table
  ownership judgment and is the remaining work.
- **A2-05** — still CODED, now for an accurate reason: see the finding below.
- **A1-V2** (second criterion) — the card's claim that `SitemapHreflangGenerator` "is on main and nothing calls
  it" is stale: `StorefrontSitemap` and `StorefrontSeo` both take it as a dependency.

## The finding escalated to the owner (round 9, item 1 of `tracker/owner-decisions.md`)

**The admin's Zender test-send writes a one-time code and a phone number into the application log, and its SMS
half sends a message nobody configured.** `app/Http/Controllers/Admin/ZenderSettingController.php` sends through
the same gateway as `ZenderOtpService`, which hides the message in its debug payload. The screen does not: it
builds a real six-digit code with `random_int(100000, 999999)`, substitutes it into the configured template and
logs the whole payload with only `secret` redacted. A2-05's criterion — "the application log never holds a
one-time code or the SMS text that carries it" — is therefore false in this tree, in a file no test pinned.

The SMS branch has a second fault in the same method: `$testOtp` and `$message` are computed from the configured
template and then discarded; the payload carries the literal `'Test SMS from Postman'`. An operator testing their
SMS settings is told the gateway works without their own template ever being sent.

Reproducers added to `OtpLoggingTest`, named as today's behaviour. **Not fixed:** the redaction alone would be a
safe one-file change, but the same method also decides what is really sent to a messaging gateway from a screen
this account cannot see, and the two halves belong in one decision.

## The 22 MISSING, measured on this head

Round 8 reported that 17 of 22 wait on the owner or an outside party. Re-measured: that holds, and the count is
now **20 of 22**, with the two engineering-available ones named.

| Criterion | What it waits on | Measured how |
|---|---|---|
| H1-05 address rules for the other five countries; **H1-10** their regions and cities | **Outside data + owner (Q-07/Q-08).** `AddressImporter` hardcodes `'SA'` in both the lookup and the create, so regions and cities can only ever exist for Saudi Arabia. The other five countries' official region and city lists are not in any repository and cannot be invented | read `app/Services/Address/AddressImporter.php` |
| H1-08 a cross-border rate by route, weight and value, three-decimal | **Owner + another lane.** The card's own (8) names GCC-05's currency seam (PR 87), which "explicitly left shipping costs and free-delivery thresholds to later slices", and three open owner questions including "who sets cross-border shipping rates" | the card's (8) and open decisions |
| H1-09 naming the tax regime on a cross-border order | **Owner/legal.** The duty half is built and proven; which tax regime applies to a given route is a legal fact, not a code one | the criterion's own text |
| H2-02 noon listings read into the product-mapping table | **Vendor.** noon publishes no operation that ENUMERATES an account's listings; every read is by partner SKU | the card's measurement, unchanged |
| H2-07 the markets each channel serves, verified against vendor documentation | **Vendor documentation** | unchanged |
| H2-07 an Amazon account of several marketplaces writes to the marketplace of the listing | **Owner.** This is round 8's escalated finding (item 3): a listing row is keyed (account_id, listing_key), so one SKU in two marketplaces is ONE row and there is no fact to read; a listing row per marketplace is the owner's decision | round 8's reproducer |
| H2-V2 category map and brand map per (channel, market) | **Engineering, large.** No table or service maps either, on any ref. Each needs a table, an admin screen and a connector read per channel | the card's sweep, unchanged |
| H2-V2 product type chosen from the channel's own list | **Engineering, and it changes what a form accepts.** The draft's `product_type` is a free-text input for every channel; turning it into a list refuses values the platform accepts today, so it is a reported change rather than one this track decides | `_listing-draft.blade.php:77` |
| A1-09 a Storefront identity distinct from its Country | **Owner.** A `storefronts` table or the code staying the key; the new glossary's last section says so in the same words | — |
| A1-10 banners and flash deals carry an owner scope | **Owner (GCC-17).** Who owns a promotion's market: a flash deal's row can hold several markets' products and a banner has three shapes with no market to derive from | the card's own re-read, confirmed |
| A1-13 the webhooks, the POS and the materializer resolve their storefront | **Two of four surfaces are the owner's.** `StorefrontOrderWritersTest`'s registry files both materializer entry points as EXEMPT with a written reason ("whether a stopped storefront should also stop the dispatch is the owner's decision", I2-09.1) and the three POS writers as `pending` against I2-09.0. The fulfillment webhook only stores and queues, so its work belongs in the apply job; Delivery Syria's is unambiguous engineering. **Recommend splitting this criterion per surface** | read all four surfaces; recorded on the card |
| A1-V1 the apps learn their markets from the backend; **A2-10** the app's own history screen; **A2-02**, **A2-04** app behaviour | **Other repositories** (`lavkooapp`, `lavkooappseller`) | — |
| A1-V1 ×3 one platform / the website serves each market / markets switched on separately; **A1-02** opening a market | **Release gate, and not to be weakened.** `config/gcc.php` ships `active => false` for AE, KW, QA, BH and OM and `StorefrontResolver::isActive()` reads that literal, so making a market reachable needs a code change and a deploy by design. Opening one is explicitly outside this round's remit | read `config/gcc.php:317-322` and `StorefrontResolver::isActive` |
| A2-01 a duplicate report that proves none exist | **Production data access** (the owner's) | unchanged |
| A2-06 a second account for the same number refused in EVERY creation path | **Changes which requests are refused.** The five self-service paths are built and proven; extending the rule to the remaining creation paths starts refusing requests the platform accepts today | the criterion's own text |
| A2-13 registration and the account page show and store the choices | **Partly another repository, partly a feature.** The website stores the newsletter choice; registration has no consent field and the app subscribes the global topic | unchanged |
| A2-15 deleting an account refuses while balances are unsettled | **Changes which requests are refused.** Two of three clauses are built and proven | unchanged |
| A2-15 a seller's customer search returns only customers they may serve | **Owner decision recorded in PR 52** | unchanged |
| C-04 an in-house line records an explicit source | **Engineering, in files the coordinator holds this round** (the order controllers and the provider-line test) | — |
| C-15 ×2 the courier's currency and the Saudi per-account defaults | **Owner.** The currency is one platform-wide `FULFILLMENT_CURRENCY`; making it per account is this requirement's open decision, and the conversion does not follow yet | unchanged |

## Two things for whoever picks this up

1. **Fourteen timestamps in `database/migrations` are shared by two or three migrations** (`2026_12_27_100000`
   has three). No two of them touch the same table, so nothing is ordered wrongly today — Laravel sorts by the
   whole filename — but a future pair that did would be a real hazard, and the collisions are a sign of lanes
   choosing the same date. Found because the inventory flow map cited one of them as if it named one file; the
   citation now carries the file's stem and the map's test requires exactly one match.
2. **A documentation deliverable can be tested, and two of this round's criteria moved because of it.** The
   pattern is `ArchitectureAsBuiltTest`'s: take the document's own backticked names, resolve each against the
   tree, and require a floor on how many were found so a document cannot pass by saying nothing.
