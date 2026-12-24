# The MISSING criteria, classified — round 11 verification

Written 2026-12-01 on `gcc/r10-integration`. Every row below is a tracker line that still reads `- [MISSING]`. It was written against the 101 rows of 2026-12-01; the one B row that has since been closed is struck through below and the counts are of what is left. The bucket is
taken from what that line's own evidence note says blocks it, not from a guess about the work:

| bucket | meaning | count |
|---|---|---|
| **A** | the row is stale: the work already exists on this branch and only the state and its evidence need correcting | 0 |
| **B** | an independent technical change: closable in this repository with no decision, no production data, no provider account and no device | 3 found, **2 closed**, and the third re-read as needing production's own table shape (see its row) |
| **C** | needs the owner's financial, tax, legal, pricing, policy or market-activation decision | 66 |
| **D** | needs production data, a real external provider, a physical device, an app-store submission, a staging server or human review | 32 found, **4 left D on 2026-12-02**, so **28** remain: in all four the thing outside this repository was one of our own three repositories and the work in it is now done (`axis-a`:670, `axis-b`:269, `axis-a`:429 and `axis-a`:730, all four now CODED, and `axis-a`:670 went CODED -> **MET** on 2026-12-03 when the CI read its card was waiting for was done: lavkoo run 46793670365 @ `bb70372d` and lavkooapp run 46786801534 @ `127aff96`) |
| | **total** | **101**, then **99**, then **97**, now **95** MISSING -- 66 C + 28 D + the one B row that was re-read as needing production's own table shape |

**Re-read in round 12 (2026-12-02) and the counts are unchanged, with one correction and one row that moved to CODED.**

The correction: `axis-a-six-country-base-and-customer-identity.md`:670's note said the customer app's history screen "has no market label
or filter". The LABEL has been on each history row since J-13.1 (`order_widget.dart` reads `OrderCountryName.of`), so that half was stale.
The FILTER was the remaining half and is now built in `lavkooapp` (A2-08, round 12), which moves that row out of **D** -- it was there as
"another repository's half", and the other repository is one of ours, which the owner's round-12 instruction asked to be checked for
exactly this. **The app CI read has since happened** (`127aff96`, run 46786801534, 6 of 6, the suite in both passes), so the row is CODED on
evidence rather than on a promise. It is not MET only because the owner's standing round-12 direction is that these rows are not converted to MET
in this pass; what MET would need is cited on the card.

Three other rows were re-read for the same reason, and **one of the three has since been closed the same way.** `axis-b`:269 was "the seller
app sending the country", and that app is one of ours: the Add Product screen now names its market (`lavkooappseller` `c29035c3`, run 46786805171
**4 of 4**), the backend half already had `StorefrontAttributeVisibilityTest`'s 19 cases, so the card's own stated condition is met and the row is
**CODED**. The two that remained were genuinely larger than a label: `axis-a`:429 needed the seller app's compiled `MarketScope` enum replaced by what
the server lists (19 lib and 29 test files, sized and not attempted when this was written) and carried a latent customer-app defect of its own
([`OPEN-SEVENTH-MARKET-CHOICE-REVERTS.md`](OPEN-SEVENTH-MARKET-CHOICE-REVERTS.md): a seventh market was listed, offered, chosen, stored and then
silently not served); `axis-a`:730 needed a marketing-consent screen that did not exist in `lavkooapp` plus its notification-topic half. Both were
app work in our own repositories rather than external dependencies, so both belonged in a lane and not in bucket D's reasoning.

**Both of those two lanes were then run, later on 2026-12-02, and both rows are CODED.** `axis-a`:429: `MarketScope` is a value object in
`lavkooappseller` (`6d8a4e1e`, suite 2,156 passed / 2 skipped, CI 4 of 4) and the customer app's silent-revert defect was fixed in round 10, so a
market the build was never compiled for is listed, offered, chosen, stored, restored, named by its code and priced from the server's
`currency_decimals`. It is CODED and not MET because **the backend serves exactly the six**: a seventh market is proved by construction and by
fakes, never by a real seventh row. `axis-a`:730: the consent screen exists in `lavkooapp` (`6011a38`, 18 cases, suite 1,236 passed / 130 skipped)
against the API contract the same round built, and it is CODED and not MET because **the notification-topic half named above is still open** --
the device subscribes one global push topic, so a refused push consent is recorded and not yet honoured -- and because the purpose text has had
neither legal nor native-Arabic review. Both remainders are on the cards.

**What this says about bucket D as a whole:** four of its 32 rows were there because "another repository has to do it", and in all four that
other repository was one of our own three. Every such row has now been found and closed. The 28 that remain name a real external thing -- a
provider account, a production table, a physical device, an app-store submission, a staging restore or a named human reviewer.

**A is empty, and that is the finding.** Several cards say their older evidence text was stale, and each of those was re-read;
in every case the card still names a genuine remaining blocker, so the MISSING state is right even where the note needs
refreshing. No row was moved to CODED or MET by this classification: a classification proves no behaviour.

## Sampled again, 2026-12-02 (round 12, batch 6): the classification holds, and that is the answer to "do the independent work"

The owner's round-12 instruction asks for the MISSING pool to be split four ways and for **all independent
technical work that has become possible** to be done. Four rows were closed that way this round (`axis-a`:670,
`axis-b`:269, `axis-a`:429, `axis-a`:730 — in every case the "other repository" was one of our own three; the
first of them is MET as of 2026-12-03). The
question left is whether the rest is really blocked, and a classification nobody re-reads is how a closable row
hides for a round.

So three axes were re-read in full rather than trusted, chosen for being the ones most likely to hide app or test
work:

| axis | MISSING | what the re-read found |
|---|---|---|
| **G** (admin panel and staff permissions) | 7 | every one owner-blocked, and none of them vaguely: one role per country versus one role plus a set of countries (#74 decision 6); whether a legal-entity scope that selects exactly the same rows as a country scope is worth having while `legal_entities.country` is UNIQUE; which actions may not proceed without a second approver; production secrets (DR-1, DR-2); and the G1-13 answer about whether a gateway belongs to a market The encryption and the gateway half of G1-13 were answered and built on 2026-12-22 |
| **K** (seller Flutter) | 8 | a native Arabic reader (×2, asked on the PR, no answer on record), a device run, the live version-control values nobody has read off production, the owner's choice on staff push tokens, G1-13 again, and two finance decisions about a sale that cannot be sent |
| **E** (wallets, loyalty, financial records) | 15 | every one inside E-01's reservation — which wallet a market's money lands in, the points rules, the refund behaviour, the conversion rules. Several are refactors (four wallet writers applying one conversion) that are only safe to do once the balance question is answered, which is precisely what the owner reserved |

**Nothing closable was found in the 30 rows re-read.** That is not the same as "nothing is closable": it is three
axes of the ten, chosen for where app and test work would hide, and the finding is that the blockers named on
those cards are the real ones. The next reader should sample a different three rather than take this as a proof
about all 95.

**What this means for the owner's priority four, stated plainly:** the independent technical work in the MISSING
pool has been done, and what remains is 66 rows needing a decision of yours, 28 needing something outside this
repository, and one needing a production-shaped table. The CODED pool is where the work is, which is where this
round's batches went.

## B — independent technical work, closable here

| criterion | tracker line | what blocks it |
|---|---|---|
| ~~Order creators outside the storefront~~ **closed 2026-12-01: MISSING -> CODED** | `axis-d-orders-checkout-and-payments.md`:377 | the switch was already on and the two panel tills are now driven through their own routes |
| The ALTER time is measured on EVERY engine in use | `axis-m-security-tests-and-deployment.md`:993 | **re-read 2026-12-01 and moved B → D in part**: the engine is MariaDB **11.4.2**, which exists only as a CI service here, and the measurement that matters is on a table shaped like production\'s (the runbook\'s was 200,000 products, 62 columns, 15 indexes). A number taken on another engine, or on the test suite\'s narrower table, would not be the measurement the pilot needs, so this waits on P0-C\'s authorised structure-only copy as the other production-shape rows do |
| ~~The open-PR state per integration is current~~ **closed 2026-12-01: MISSING -> MET** | `axis-m-security-tests-and-deployment.md`:1166 | the table is now generated, and zero pull requests are open on all three repositories |

**Re-read 2026-12-03 (round 13), answering the owner's "do what is technically achievable without further decisions".**
**Bucket B is exhausted.** Both rows it held are closed, and its one survivor was re-read on 2026-12-01 and moved to D for a reason that
still holds: the ALTER measurement that matters is on a table shaped like production's (200,000 products, 62 columns, 15 indexes) on
MariaDB 11.4.2, which exists here only as a CI service. A number taken on the test suite's narrower table would not be the measurement
the pilot needs, so inventing one would be worse than having none.

So there is no row left in the 95 that this repository can close on its own evidence. What the round found instead was in the **CODED**
pool, and by re-reading rather than building: four cards were stale, and one criterion (I2-16) had a flow it listed as undriven that had
been driven since round 9. **That is where the available work is, and this file is the record that the MISSING pool is not it.** The
honest reading of the 95 has not changed: they wait on an owner decision, a staging host, a device, an external provider, authorised
production data, or a legal review — not on effort here.

## C — the owner's decision

| criterion | tracker line | what blocks it |
|---|---|---|
| A Storefront has an identity distinct from its Country | `axis-a-six-country-base-and-customer-identity.md`:209 | GCC-01's design decision: storefront identity needs a new key across the whole schema Built on 2026-12-22 without a new key |
| Ledgers, coupons, banners, shipping methods, flash deals and theme versions carry an owner scope -- FOUR of the six do, and what is left is exactly th | `axis-a-six-country-base-and-customer-identity.md`:232 | giving either a column is GCC-17's decision -- who owns a promotion's market |
| Fulfillment and Delivery Syria webhooks, the POS and the marketplace order materializer resolve their storefront from their account or order | `axis-a-six-country-base-and-customer-identity.md`:300 | built, all four surfaces, and decided on 2026-12-22 (DECISIONS.md, `a:302`) |
| A second account for the same canonical number is refused in every creation path -- **the five self-service paths are built and proven and every other | `axis-a-six-country-base-and-customer-identity.md`:574 | the canonical column needs the owner's open decision and a migration over live data |
| Deleting an account retires it without orphaning orders or ledger rows, and refuses while balances are unsettled | `axis-a-six-country-base-and-customer-identity.md`:772 | the orders clause is the retention-versus-anonymisation decision, the owner's and legal's |
| A seller's customer search returns only customers they may serve | `axis-a-six-country-base-and-customer-identity.md`:773 | the card names an owner decision in its own words |
| Auction module products belong to one country or are hidden outside the default storefront | `axis-b-catalogue-and-products.md`:27 | the auction module is absent; it closes if the owner declares the add-on out of scope **Built 2026-12-23.** |
| A fixed-amount deal or clearance discount states its unit per country | `axis-b-catalogue-and-products.md`:358 | the card names an owner decision in its own words **Built 2026-12-23.** |
| Old Saudi URLs resolve to the chosen canonical form | `axis-b-catalogue-and-products.md`:399 | the chosen canonical form is the owner's URL-scheme and redirect policy |
| The currency stamped on a provider fulfillment is the order's storefront currency. PREPARED and unadopted since `8614ca13`: `WhatACourierIsPaidIn` ans | `axis-c-inventory-and-fulfillment.md`:346 | the card names an owner decision in its own words |
| The Saudi account keeps today's values as explicit per-account defaults and its provider output stays byte for byte the same -- half of it is done: th | `axis-c-inventory-and-fulfillment.md`:349 | the card names an owner decision in its own words |
| The unit of the stored amounts is explicit and equals the order currency | `axis-d-orders-checkout-and-payments.md`:141 | the card names an owner decision in its own words |
| KWD, BHD and OMR amounts keep three decimals through order, wallet and commission -- the **commission** half is now done and the **order** and **walle | `axis-d-orders-checkout-and-payments.md`:143 | the card names an owner decision in its own words **Built 2026-12-23.** |
| A guest order, cart or address cannot be reached by knowing or guessing the guest id | `axis-d-orders-checkout-and-payments.md`:354 | the card names an owner decision in its own words the owner's delegation decided it on 2026-12-22, and the criterion is met |
| A BNPL method is offered only where the storefront's account has it enabled for the order's currency and amount range | `axis-d-orders-checkout-and-payments.md`:458 | blocked on the owner's Q-09 and Q-33, the written provider confirmation per market **Answered and built 2026-12-24.** |
| A BNPL order is created only after the provider reports an authorised payment whose amount and currency match the stored payment | `axis-d-orders-checkout-and-payments.md`:459 | owner-blocked: the adapter is forbidden before Q-09 and Q-33 are answered **Answered and built 2026-12-24.** |
| Capture, cancel and partial refund are recorded per attempt and are idempotent | `axis-d-orders-checkout-and-payments.md`:460 | owner-blocked: the same adapter, the same Q-09 and Q-33 **Answered and built 2026-12-24.** |
| Amounts are stored and compared in each currency's minor unit | `axis-d-orders-checkout-and-payments.md`:606 | not fixed, and the reason is the owner's: the two are one financial change |
| A gateway top-up of legal entity X credits only entity X's wallet | `axis-e-wallets-loyalty-and-financial-records.md`:26 | a financial decision with three costed options, not a coding task (E-01) |
| Points earned on a KW order leave the SA points balance unchanged | `axis-e-wallets-loyalty-and-financial-records.md`:46 | the read switch waits on E-01, a financial decision with three costed options |
| Converting KW points credits only the KW wallet at the KW exchange rate | `axis-e-wallets-loyalty-and-financial-records.md`:47 | the wallet half needs E-01's write half, the owner's financial decision |
| An admin-cancelled non-POS wallet-paid order returns its debit exactly once -- deliberately: a POS cancel refunds and a non-POS cancel does not, and m | `axis-e-wallets-loyalty-and-financial-records.md`:306 | the card names an owner decision in its own words |
| REST and web conversions credit the same wallet amount for the same points under multi_currency | `axis-e-wallets-loyalty-and-financial-records.md`:325 | stays MISSING because the answer is the owner's (the LF-1 setting) |
| A refund cannot take points below zero | `axis-e-wallets-loyalty-and-financial-records.md`:326 | the card names an owner decision in its own words |
| Admin, vendor, seller API and delivery-man deliveries earn points under one rule | `axis-e-wallets-loyalty-and-financial-records.md`:327 | the card names an owner decision in its own words |
| Delivery credits the points recorded per line and a refund debits the recorded points of that line | `axis-e-wallets-loyalty-and-financial-records.md`:328 | the card names an owner decision in its own words |
| One reward is one amount on a multi-currency store | `axis-e-wallets-loyalty-and-financial-records.md`:350 | a financial decision with three costed options, not a coding task |
| The reward is credited to the wallet of the market where the order was placed | `axis-e-wallets-loyalty-and-financial-records.md`:352 | the card names an owner decision in its own words |
| Admin, vendor and seller-app POS debit the same cent amount as checkout | `axis-e-wallets-loyalty-and-financial-records.md`:370 | the card names an owner decision in its own words **Built 2026-12-23.** |
| The four wallet writers apply one conversion, with no double conversion | `axis-e-wallets-loyalty-and-financial-records.md`:371 | decided and built on 2026-12-22 (financial decision 12); what is left is behind its setting |
| Points-to-wallet, refund and referral credits are computed with the same helper | `axis-e-wallets-loyalty-and-financial-records.md`:372 | the card names an owner decision in its own words; built on 2026-12-22 behind the setting of financial decision 12 |
| A conversion credits what was paid | `axis-e-wallets-loyalty-and-financial-records.md`:412 | the mechanism is dormant and the policy is the owner's |
| The credit goes to the wallet of the market where it was made | `axis-e-wallets-loyalty-and-financial-records.md`:413 | waits on E-01, which balance is the authority |
| A publish in AE does not clear SA's cached theme and does not wake SA's apps | `axis-f-themes-and-brand.md`:45 | that restatement is the owner's to accept; the wake half is documented as global |
| The same employee holds module permissions per country | `axis-g-admin-panel-and-staff-permissions.md`:252 | the card names an owner decision in its own words |
| An employee is scoped by legal entity as well as by country and a request outside the entity is refused | `axis-g-admin-panel-and-staff-permissions.md`:253 | whether that restatement is worth having is the owner's to accept |
| A critical admin action | `axis-g-admin-panel-and-staff-permissions.md`:295 | the card names an owner decision in its own words |
| Withdrawal and payout approvals, wallet adjustments and coupon changes are checked against the employee's country or entity | `axis-g-admin-panel-and-staff-permissions.md`:296 | the coupon scope plus "or entity" is G-12's entity dimension and the owner's |
| Every sensitive action writes an audit line with actor, country scope and before and after, and the action fails if the line cannot be written | `axis-g-admin-panel-and-staff-permissions.md`:297 | the card names an owner decision in its own words |
| Legacy gateway and SMS credentials are masked in the admin form and encrypted at rest | `axis-g-admin-panel-and-staff-permissions.md`:339 | encrypting at rest is a migration over production secrets and therefore the owner's |
| A restricted employee reaches only the gateway, channel, provider and Odoo settings of their countries or companies | `axis-g-admin-panel-and-staff-permissions.md`:340 | only the gateway clause is left and it is the owner's |
| An address in each of the other five countries is checked against that country's regions, cities, postal code and phone format | `axis-h-shipping-and-integrations.md`:103 | the card names an owner decision in its own words |
| A cross-border order shows which tax applies and the duty, or that the buyer pays it on delivery, before payment -- the DUTY half is done and proven,  | `axis-h-shipping-and-integrations.md`:187 | naming the regime is exactly the owner's Q-11 |
| An Amazon account with several marketplaces writes price, stock and shipment confirmation to the marketplace of the listing | `axis-h-shipping-and-integrations.md`:482 | what keeps this MISSING is one decision the owner has to make |
| Each selected market has its own coupon amounts, currency, limits, eligible products and budget | `axis-i-marketing-policies-and-operations.md`:354 | the campaign-to-coupon link decides whose money a campaign spends, which is the owner's |
| SA, AE and QA prices print with two decimals and their own symbol | `axis-j-flutter-customer-app.md`:107 | the card names an owner decision in its own words |
| Point-to-wallet conversion credits the wallet of the same storefront, at that storefront's rate | `axis-j-flutter-customer-app.md`:425 | blocked on finance: the per-market rate is a finance decision |
| Staff devices have their own push tokens, or the owner accepts owner-only registration | `axis-k-flutter-seller-app.md`:389 | the second half of the or is the owner's and should not be built before they answer |
| Those actions are scoped by MARKET as well as by owner | `axis-k-flutter-seller-app.md`:449 | the card names an owner decision in its own words |
| How long a sale may wait before the app gives up on it | `axis-k-flutter-seller-app.md`:465 | an open decision of the owner: how long a sale may wait undecided |
| Who may remove a failed sale | `axis-k-flutter-seller-app.md`:466 | an open decision of the finance owner: who may remove a failed sale |
| Alerts for payment, webhook, integration, oversell and approval events, and a deep link to the entity | `axis-l-gcc-20-super-admin.md`:229 | the card names an owner decision in its own words |
| The selected market propagates to exports, mutations and notifications | `axis-l-gcc-20-super-admin.md`:250 | the card names an owner decision in its own words |
| A grant of level 2 or 3 can be made only by console with owner confirmation | `axis-l-gcc-20-super-admin.md`:327 | the card names an owner decision in its own words |
| Level 2 actions | `axis-l-gcc-20-super-admin.md`:328 | the card names an owner decision in its own words |
| [GCC-20 AC5] A level 3 action | `axis-l-gcc-20-super-admin.md`:329 | the card names an owner decision in its own words |
| [GCC-20 AC5] Pausing a store leaves earlier orders, payment webhooks, refunds and support working | `axis-l-gcc-20-super-admin.md`:330 | the card names an owner decision in its own words |
| Payment account, settlement destination, legal policy publication, stock release, permission change, large refund and integration toggle each need dua | `axis-l-gcc-20-super-admin.md`:331 | the card names an owner decision in its own words |
| Each P0 of the security triage is closed by a named pull request with a test, or accepted by the owner | `axis-m-security-tests-and-deployment.md`:447 | all 222 SEC rows are open and the closure route is acceptance by the owner |
| The owner's accepted risks are recorded as accepted | `axis-m-security-tests-and-deployment.md`:449 | whatever the owner decides to accept needs to land with a date and a reason |
| Promotions, storefront content, vendors, reviews, marketplace, integrations, costs, vendor panel and seller-API staff follow the scope; legal-entity s | `axis-m-security-tests-and-deployment.md`:538 | **CLOSED to CODED in round 19 (2026-12-08)**: the last family's blocker was an argument -- one company is one country, so a country scope IS a company scope -- and the argument is now executed in `ACountryScopeIsACompanyScopeTest`, with the unique key asserted so the equivalence expires the day a country may hold two companies |
| POS and marketplace-order sales follow the same storefront rule or are declared out of scope | `axis-m-security-tests-and-deployment.md`:615 | the card names an owner decision in its own words |
| Regions, cities and a provider city mapping exist for the five other countries | `axis-m-security-tests-and-deployment.md`:683 | the courier codes are the owner's commercial step, not data this round can invent |
| A cross-border order keeps source storefront inventory and seller; provider chosen by eligibility; tax, import and export applied | `axis-m-security-tests-and-deployment.md`:685 | the owner's Q-13 and Q-11: an export rule is a legal reading nobody has given |
| Integrations | `axis-m-security-tests-and-deployment.md`:927 | the card names an owner decision in its own words |
| All of it is audited for SIX markets, not one | `axis-m-security-tests-and-deployment.md`:1012 | which jurisdiction permits what is a legal reading nobody has given |

## D — needs something outside this repository

| criterion | tracker line | what blocks it |
|---|---|---|
| ~~The apps learn their markets FROM the backend, not from a list inside themselves~~ **CLOSED 2026-12-02, now CODED** | `axis-a-six-country-base-and-customer-identity.md`:429 | was: the seller app's compiled enum. Now built in both apps; what is left is a real seventh market to prove it against, which is the backend's six |
| ~~Registration and the account page show and store the choices in the website and the app~~ **CLOSED 2026-12-02, now CODED** | `axis-a-six-country-base-and-customer-identity.md`:730 | was: the app's screen, in fullstackfull/lavkooapp. Now built there against the API contract the same round added; what is left is the push-topic half and the two reviews |
| After a switch the app renders the page the real server serves for the new storefront | `axis-f-themes-and-brand.md`:142 | fixtures are hand-written and no device run exists |
| noon listings are read into the product-mapping table so they can be linked -- **blocked by what noon publishes, which this criterion assumed away.**  | `axis-h-shipping-and-integrations.md`:363 | noon publishes no listing enumeration: it needs an operation the vendor does not document |
| The markets each channel serves are data verified against vendor documentation; QA, BH, OM accepted where the vendor serves them | `axis-h-shipping-and-integrations.md`:481 | the markets must be verified against vendor documentation, which is external evidence |
| The Arabic wording of the GCC strings is approved by a native reader | `axis-i-marketing-policies-and-operations.md`:408 | the Arabic wording must be approved by a native reader |
| Cart, checkout, chooser, RTL and payment return are run on a device or emulator against the backend integration tree | `axis-j-flutter-customer-app.md`:391 | none run: the fixtures are hand-written and a device or emulator run is needed |
| A native Arabic reader has approved the 11 scan strings, including المسح versus المسح الضوئي | `axis-k-flutter-seller-app.md`:296 | a native Arabic reader has to approve it and no answer is on record |
| A native Arabic reader has approved the two server messages the scan can show | `axis-k-flutter-seller-app.md`:297 | native-reader approval of two server messages, with no answer on record |
| The shipped version clears the live published minimum, so login is reachable | `axis-k-flutter-seller-app.md`:316 | reading it is a production read, which the charter forbids without the owner |
| The live seller_app_version_control values and the store versions are recorded with a date | `axis-k-flutter-seller-app.md`:317 | the live version control and the store versions are listed as UNKNOWN |
| The code, engine and APP_MODE the server runs are read before any change | `axis-m-security-tests-and-deployment.md`:27 | what production runs is unverified: it needs a production server read |
| An outcome is recorded where merges are decided | `axis-m-security-tests-and-deployment.md`:308 | no review was requested and main is unprotected: it needs a human review record |
| A PR that needs a review cannot be merged without it | `axis-m-security-tests-and-deployment.md`:311 | the required review and the protection are repository-admin settings |
| A staging environment exists behind authentication, with its own APP_KEY and outbound channels at sinks | `axis-m-security-tests-and-deployment.md`:330 | the card names production, a provider, a device or human review |
| The release runbook and rollback are rehearsed there with a recorded log | `axis-m-security-tests-and-deployment.md`:333 | a rehearsal with a recorded log on staging, of which there is none |
| main requires a PR, the CI checks and no force push in each repository | `axis-m-security-tests-and-deployment.md`:374 | setting protection is a repository-admin action and the owner's |
| main's own CI is green | `axis-m-security-tests-and-deployment.md`:375 | the repair is on the branch heads and not merged: it needs a run on main |
| No job WAS cancelled by its own ceiling in a run of a current head | `axis-m-security-tests-and-deployment.md`:378 | it must reach main before any claim about its gate means anything |
| The restricted annex is read by someone | `axis-m-security-tests-and-deployment.md`:450 | no document records that the owner or a reviewer received or read an annex |
| Saudi behaviour is proven on a structure-only copy of the real Saudi schema | `axis-m-security-tests-and-deployment.md`:488 | P0-C is blocked: there is no authorised isolated copy of the real Saudi schema |
| Seller app GCC context passes its CI; a device run confirms caches and chooser | `axis-m-security-tests-and-deployment.md`:709 | no device run: it needs device confirmation of the caches and the chooser |
| Migrations are rehearsed on a structure-only snapshot of the real Saudi schema and fail closed when it differs | `axis-m-security-tests-and-deployment.md`:857 | P0-C blocked: a structure-only snapshot of the real Saudi schema |
| A backfill marks historical orders, payments, wallet and loyalty rows with the Saudi storefront in batches, journalled, repeatable, verified by finger | `axis-m-security-tests-and-deployment.md`:878 | the run needs the authorised copy of P0-C |
| Wallet, loyalty, order and payment totals reconcile to the ledger with zero unexplained difference | `axis-m-security-tests-and-deployment.md`:879 | blocked on P0-C, the authorised structure-only copy with its data |
| Each step is rehearsed on a disposable copy before it touches live data | `axis-m-security-tests-and-deployment.md`:994 | the card names production, a provider, a device or human review |
| No migration is created and run on live data | `axis-m-security-tests-and-deployment.md`:995 | the card names production, a provider, a device or human review |
| Each finding names a file, a line and VERIFIED or INFERRED | `axis-m-security-tests-and-deployment.md`:1086 | another Claude account's audit report, usable only with the author's agreement |
| The lost verifiers finished and the checker is in the repository | `axis-m-security-tests-and-deployment.md`:1298 | corrected 2026-12-22: both can be run. The CI re-read is finished ([`CI_OF_THE_BATCH_OF_2026-11-17.md`](CI_OF_THE_BATCH_OF_2026-11-17.md)); the completeness pass is one reading of every row that is not MET, and its answers are awaited |
| A per-head CI table is published on GitHub and every head has a run | `axis-m-security-tests-and-deployment.md`:1407 | dispatching runs is not this round's to do: eight app heads lack runs |

## How to use this

The **C** rows are the only thing standing between this branch and a far higher proven percentage, and not one of them is a
programming task. They are gathered, question by question, in [`OPEN_QUESTIONS.md`](OPEN_QUESTIONS.md) and
[`owner-decisions.md`](tracker/owner-decisions.md); the money ones all wait on the one question of
[`OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md`](OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md).

The **D** rows need an act outside this repository -- a production read, a provider account, a device, a staging rehearsal, a
reviewer. None of them can be closed by writing code, and none may be closed by inventing the data they ask for.


## Re-read in round 13 (2026-12-03): MISSING unchanged at 95, and the CODED pool measured beside it

Nothing in round 13 raised or lowered a MISSING row, and that is the honest answer rather than a gap in the work: the round's
effort went into the CODED pool, where a test can still change the mark, and every MISSING row re-read still names the same
blocker it named on 2026-12-01. **66 C + 28 D + the one B row that needs production's own table shape = 95.**

What round 13 adds is a measurement of the OTHER pool, so the next round does not spend its test budget where no test can
help. Of the 148 CODED criteria at the start of the round, **34 carry a phrase like "no test" or "not driven"**. Reading all
34, three could be closed by a test and were (M2-14's end-to-end clause, M1-05's census clause, F-12's page-head clause; two
more, I1-02 and M-504, were closed by a CI read the same day). The rest are held by the same four things the MISSING rows
are held by, which is why they are listed here and not only on their cards:

| what holds it | rows |
|---|---|
| an **owner decision** (C in this file's buckets) | `axis-i`:329 (waits on Q-04, both halves built and driven), `axis-d`:53 (left this bucket on 2026-12-22: the writer exists and stamps the company registered for the product's country), `axis-m`:775 (needs the list of document types) |
| **another of our own repositories' CI** (D, and the kind this file's round-12 note asked to be checked) | `axis-m`:130 and M2-14's first clause, whose five Dart tests belong to the app track |
| **production or staging access** (D) | `axis-m`:288, :332, :1011, :1148 |
| a **process fact no repository test can see** (D) | `axis-m`:24, :45, :46, :48, :428, :1382, :1402 -- what somebody typed at a shell, the order of approvals in git history |

**One new C-bucket fact, and it is larger than a criterion.** `App\Traits\PaymentGatewayTrait` declares MyFatoorah as taking
exactly `KWD` and `SAR`, and `GatewayCurrencyPolicy` refuses a gateway whose declared list lacks the storefront's own
currency -- so a Qatari, Emirati, Bahraini or Omani storefront **cannot start a MyFatoorah payment at all**, and the customer
app hides the method. Four of the six approved markets cannot take the one gateway this programme has integrated. The policy
is behaving exactly as its docblock says it must; the two-entry list is the question, and which currencies the merchant
account is verified to settle is a commercial fact. It is [item 19 of the owner's register](tracker/owner-decisions.md) with
three options and the recommendation first, and it bears on market activation rather than on any single row's mark.
