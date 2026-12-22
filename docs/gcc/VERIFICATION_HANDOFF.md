# Verification handoff — round 12

Branches `gcc/r12-integration` (backend), `gcc/r12-customer-app` (customer Flutter), `gcc/r12-seller-app` (seller Flutter), each cut from
the round-10 head the owner verified. Written 2026-12-02. **Round 11's handoff is kept below this one**, because its account of what CI
covers and of how the 99 MISSING are classified is still the account that stands.

## 1. The figures

| | after round 11 | r12 batch 2 | r12 batch 3 | now (batch 4) |
|---|---|---|---|---|
| TOTAL | 1,758 | 1,758 | 1,758 | 1,758 |
| MET (proven) | 1,493 | 1,499 | 1,499 | **1,501** |
| CODED | 166 | 162 | 164 | **162** |
| MISSING | 99 | 97 | 95 | **95** |
| in code | 1,659 (94%) | 1,661 (94%) | 1,663 (95%) | **1,663** (95%) |
| proven | 85% | 85% | 85% | 85% |

Counted with `php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, which is the only figure any document here may quote.

**Three rows moved, and only after the run was read.** Everything round 12 built was recorded CODED with its evidence first; the three
whose ONLY stated gap was the CI citation were flipped once
[run 46781990237](https://github.com/fullstackfull/lavkoo/actions/runs/46781990237) on `71d4cd35` came back **54 jobs success, 2 skipped,
zero failures** — D2-05's payment-start refusal, D2-06's web payment page, and G-05's real admin layout with the poller's two rules. Each
flip names the jobs that carry its suite, by id, so somebody else can re-read them.

**And two rows left MISSING, which is the other half of the owner's round-12 instruction.** The instruction was to re-check any
requirement that waits on "the other app" and to finish it where the other app is one of our own three repositories and nothing external
is needed. Two were exactly that, and both are now built and cited rather than argued:

| row | what it waited on | what closed it |
|---|---|---|
| `axis-a`:670 — the website **and the app** can filter the order history by market | the app's own history screen | the filter in `lavkooapp` (`127aff96`, run 46786801534, 6 of 6, the suite in both passes) beside the website's `StorefrontOrderHistoryTest` |
| `axis-b`:269 — an attribute defined for one country is offered on that country's product forms | "the seller app sending the country" — the card's own words, and its own stated condition for moving | the Add Product screen naming its market in `lavkooappseller` (`c29035c3`, run 46786805171, 4 of 4) beside the backend's existing `StorefrontAttributeVisibilityTest`, 19 cases |

**Both are recorded CODED and neither is MET, and that is an instruction rather than a missing measurement.** The owner's standing
direction for this round is that the 99 MISSING rows are not converted to MET in this pass; the evidence MET would need is cited on each
card, so promoting either is a one-word decision rather than more work. Bucket D of the classification loses both — it held them as
"another repository's half", and that repository was ours.

**The rows this round touched and did NOT move stayed put deliberately:** D:377 also waits on an interpretation of the owner's I2-09
rather than on a test, and D:500's web method list is genuinely uncovered. A round that moved the percentage on local runs would have
moved the percentage and not the project.

## 2. Heads and branches

| repository | branch | head | CI |
|---|---|---|---|
| `fullstackfull/lavkoo` | `gcc/r12-integration` | see section 4 | last FULLY green head `bb70372d` (run 46793670365, 54 success / 2 skipped / 0 failures). Later commits are covered as section 4 records |
| `fullstackfull/lavkooapp` | `gcc/r12-customer-app` | **`6011a38`** | `127aff96` was **GREEN, 6 of 6** (run 46786801534); `6011a38` adds the marketing-consent screen — run 46853875871, section 4 |
| `fullstackfull/lavkooappseller` | `gcc/r12-seller-app` | **`6d8a4e1e`** | **GREEN, 4 of 4**: run 46834908685, `build-android` among them. `MarketScope` is a value object on this head and the whole suite is 2,156 passed / 2 skipped |

## 3. What was built, and how each is proved

Every suite below was run on SQLite **and** on MariaDB 10.11.14 (`-c phpunit.mysql.xml`), and the payments and staff-scope ones under
`DB_STRICT_TESTS=1` as well, with zero skips on either engine except where a skip is the case's own declared convention.

1. **The capability register refuses a payment START (D2-05).** `GatewayCapabilityRegistry` held the one fact the foundation rule insists
   on — that a country named in a provider's documentation counts for nothing until somebody obtained the confirmation — and exactly one
   caller asked it: the readiness report. So the register could report a market as not ready to sell while that same market's checkout
   went on handing payments to the very gateway it refuses. A default-deny record that only a report consults denies nothing.
   `ConfirmedGatewayPolicy` is now the third guard of `Payment::generate_link`, before the `payment_requests` row is written, with a
   refusal code of its own so a log says which record to go and obtain. Dormant on two counts: the register's mode ships `off`, and no
   market is served while storefronts are off. `APaymentStartNeedsAConfirmedGatewayTest`, 13 tests / 47 assertions. Teeth: removing the
   call turns 8 of 13 red; dropping the no-market exemption turns the 2 Saudi-baseline cases red; not canonicalising the alias errors 1;
   dropping the currency dimension turns 1 red.
2. **The website's payment page is driven with a rule in the table (D2-06).** The criterion's gap note was five words and they were right:
   "no test with a rule". `ARoutingRuleTakesAGatewayOffTheWebPaymentPageTest`, 9 / 25, a real GET of `/checkout-payment` reading the list
   the payment view is handed. Teeth: stopping the page applying the rules turns 4 of 9 red; stopping it reading the destination from the
   session address turns exactly the country case red. A finding beside it, recorded as coverage gap 24 rather than changed:
   `payment_gateways()` carries no `order by`, so the offered order is the engine's.
3. **The real admin layout is COMPILED for a restricted employee, and the poller's two rules run in one request (G-05).** Both halves of
   that criterion's gap were about something never executed. `StaffRealViewsTest`, 13 / 24, with `tests/Feature/StaffScope` and
   `AdminRealTimeActivitiesTest` beside it at 817 tests / 21,289 assertions green on MariaDB strict. Teeth: disabling `narrowTo` turns 3
   of 13 red; removing `module_permission_check` from the poller turns 2 red; deleting the branding rows turns the real partial into a 500.
4. **The customer app gets the answer-shape contract the seller app has had since K-V1.3.** Twelve answers in
   `docs/gcc/customer-v1-shapes`, written by `tests/Feature/CustomerApi` (14 / 118) from the real engine and read in `lavkooapp` by
   `test/customer_v1_answer_shapes_test.dart` (16) against its own record of 754 key paths. Teeth: renaming one key turns both sides red
   and names the path.
5. **A customer can narrow their own order history to one market (A2-08's remaining half).** `lavkooapp`, both passes: 6 + 3 skipped dark,
   8 + 1 skipped lit, with the whole app suite green either way (1,206 / 130 and 1,280 / 56). Teeth: not sending the picked market turns 4
   of 9 red.

### The third batch (2026-12-02): A1-429, A2-13, and the four inserts nobody had measured

6. **A market this build was never compiled for can be sold in (A1-429, both apps).** The backend serves
   `currency_decimals` per market (`SellerMarketListing`, from `StorefrontCurrency::decimalsOf()` — deliberately not named
   `decimal_point_settings`, which is the platform-wide setting and a different fact), and the seller app's `MarketScope` stopped being an
   enum: it is a value object with 7 static constants, `ofOfferedMarket({country, currency, decimals})`, equality by country code and
   `isCompiledIntoThisBuild`. A market the server lists is now OFFERED in the picker, CHOSEN, STORED, RESTORED, NAMED (its code, when this
   build has no translation) and PRICED (the server's decimals, not a client table of three currency codes). 19 lib and 29 test files;
   three new suites (`the_picker_offers_a_market_the_server_opened_test.dart` 10,
   `a_market_this_build_never_heard_of_is_still_written_in_its_own_money_test.dart` 12, `a_market_name_falls_back_to_its_code_test.dart` 5),
   whole suite **2,156 passed / 2 skipped**, CI 4 of 4 on `6d8a4e1e`. The backend half is 39 cases in
   `TheSellerAppIsToldWhichMarketsItMaySellInTest`. **CODED and not MET**: the backend serves exactly the six, so the seventh market is
   proved by construction and by fakes and never by a real row.
7. **The marketing question exists end to end (A2-13's fourth criterion).** In three increments, each asking what the next would need: the
   customer API's four registration paths, the social registration and the account page now file an answer through the same
   `MarketingConsentChoice` the website uses (it had been wired into no API route at all, so an app could post the field and the server
   would read it as it reads any unknown field — not at all); `GET api/v1/config` carries `marketing_consent` — whether to ask, the purpose,
   the channels in display order and **the field name for each**, from the same service that reads the answer back, ABSENT rather than
   `false` while the switch is off; and `GET api/v1/customer/info` carries the held state per channel, so a screen can show a grant rather
   than an empty box a customer would re-tick. Then the screen, in `lavkooapp` `6011a38`: boxes from the server's channels in the server's
   order, never pre-ticked, keyed by the server's field names, and registration and the account page treated differently on purpose — an
   untouched box at registration is not a decision, while unticking on the account page is a withdrawal just made. 11 + 6 backend cases,
   18 app cases, app suite 1,236 passed / 130 skipped. **CODED and not MET**, on four named remainders: no sender reads the record (the
   device still subscribes ONE GLOBAL PUSH TOPIC, so a refused push consent is recorded and not honoured), the platform has no newsletter
   sender to skip anyone, WhatsApp has no footer for an unsubscribe link, and the purpose text has had neither legal nor native-Arabic
   review.
8. **A census, because a rule asked in four of five places is a rule nobody can rely on.**
   `EveryApiPathThatMakesACustomerIsClassifiedTest` (6 cases) lists all ten controllers that create a customer row and requires each to ask
   for the choice or to declare why it asks for none — a guest order and a guest checkout show no box, a till and the two panels are
   somebody else typing, two controllers are routed nowhere — and it COUNTS the calls against the creations in the registration controller,
   so a fifth path cannot be added silently. This programme has paid twice for the other shape (`crossBorderRefusal()` in one of three
   checkouts; the capability register only a report asked).
9. **The last four bare `insertOrIgnore` sites are accounted for.** Two were RACED in real separate processes: the referral grant
   (`ReferralRewardConcurrencyTest`, 6 of 6 processes, one grant) and the registration claim (`ADifferentGuestEachIsNotADeadlockTest`,
   6 of 6, adjacent distinct keys, no deadlock). Two were reasoned with the reason written down rather than raced: the operator console
   command (one process by construction) and the `withoutOverlapping` schedule. The pool's gap-lock shape IS present in the claim's unique
   key and does not deadlock, because each writer inserts one row and commits.
10. **Two defects of batch 2, for the record of how they were found.** The product copy carried the SOURCE country's selling company into
    another market's row (so a Kuwaiti copy claimed to be sold by the Saudi company — invoiced and attributed to it, and two copies from two
    source countries would refuse each other's cart INSIDE one market), found by asking whether D1-02's "nothing writes
    products.storefront_country" was still true; and two edits of one order gave a line's units back TWICE (15 units on a shelf that 13 had
    left; 17 with four processes), because the lock serialised the edits and told the second one nothing. Both fixed at the cause with the
    race as the test.

### The fourth batch (2026-12-02): three guards that had each been proved alone

**The two criteria written up to MET in batch 4 are now RAISED, on a whole read of run 46874463062 rather than a
summary of it.** That run's own conclusion was **failure**, on two jobs that touch neither criterion and are both
fixed (`ReverseIsolationTest`'s one-second comparison, `b2ee7c28`; the invoice series' first-number deadlock,
`a8afa8cc`). The jobs carrying each criterion's suites were GREEN in it and are cited by ID on each card -- Staff
scope on both engines for the gate-and-scope composition, Payment and Checkout on both engines plus Storefront for
the payment method list. The clean whole-run read is 46883170098 on `a8afa8cc`, which carries both fixes, and the
cards name it too. Round 11's rule is that a partial read does not satisfy the gate; a COMPLETE read whose
failures are named, explained and fixed does.

11. **The menu permission and the country scope, in one request (M2-03's last CODED criterion → MET).** Each guard was thoroughly proved
    alone — `AdminRouteGatesTest` with a stub action and no scope, the 25 files of `tests/Feature/StaffScope` as employees who all hold the
    permission of the screen they ask for — so the AND of the two, which is what an employee actually gets, was proved by nobody.
    `TheGatesAndTheCountryScopeHoldTogetherTest`, 9 tests / 46 assertions: a CENSUS over the **516 scoped routes** of the ten `Staff*Routes`
    registries (514 carry a menu permission; the 2 that do not are declared by name — the dashboard is the gate's own redirect target, and
    the widget poller asks per widget inside the action — and a third fails the test); the ORDER read off the real route table, because it
    decides what a refused caller LEARNS; one session in which the catalog employee restricted to Kuwait sees the Kuwaiti products and is
    REFUSED the order list while the orders employee is the mirror image; a `DB::listen` spy proving a refused request never reads the scope
    table, with the allowed request beside it as the control; and the two refusals' SILENCE — without the permission, an id in the market,
    an id in another market and an id that is not a product all answer the same redirect. TEETH: removing `module:orders` turns 4 of 9 red;
    making `StaffCountryScope::bind()` return null turns 3 of 9 red.
12. **The website's payment page offers only what this market can collect with (D:500 → MET).** The criterion names "web and
    /api/v1/config" in one sentence; the config half landed in round 11 and that row's own note said the web list "still reads the global
    list". It did. `MethodsThisMarketCanCollectWith` is now the ONE service both ask, so they cannot drift — the shape this programme has
    already paid for twice. 12 cases on the real `/checkout-payment`, dormancy first; teeth 7 of 12.
13. **The clock's own census (M2-V7 and M-504's shared clause).** 39 scheduled commands (38 before 2026-12-22), classified and enforced both ways, each
    `the record it sweeps` entry naming the file and the token that is its evidence, and **five recorded `not read yet` and counted** so
    the number can only go down deliberately. Both rows stay CODED, and what was recorded as holding them was "no scheduled command asks
    whether its market is PAUSED" — **which round 13 measured and found false**, in a test that was green because it read each command's
    own file instead of what the command calls. Six of the thirty-nine do consult it, through two gates (the marketing stop, and
    `ChannelHttp` → `ChannelAccountMarketStop`). (Since 2026-12-22 it is six: `channels:dispatch` asks through `OrderPlacedAfterTheStop`.) The five recorded `not read yet` were then READ, later on 2026-12-03, by the same method that corrected the pause claim — following what each command calls — so the census answers for all 38: `fulfillment:poll`, `costs:refresh` and `myfatoorah:reconcile` sweep every market at once over tables that carry no market, `fulfillment:sync` pulls one account's reference data and declares no market, and `costs:accrue-storage` takes the market of the WAREHOUSE it accrues, which carries one since G1-05. **M2-V7 is now held only by the CI read**, like M-504.

### The fifth batch (2026-12-02): what the run on batch 4's head found

Batch 4's comprehensive run failed two jobs and **both were real**, which is the case for running it:

14. **A test that failed on the clock.** `ReverseIsolationTest` asks every route twice, with and without a platform token, and says the two
    answers are the same. With `APP_DEBUG` on — which CI runs with — the compared text is the exception's own message, and a database error
    carries the SQL with `now()` rendered into it; the walk asks routes whose tables its world does not build on purpose, so those errors
    are the normal answer there. The pair straddled a second and the run failed on `17:57:00` against `17:57:01`. A date and time is now
    replaced by `<at>` before the comparison — replaced, not dropped, so a token that moved a timestamp would still be a difference — and a
    case pins the fix on the two strings that actually failed. The second clock-dependent test this programme has found; the first was
    round 11's calendar-dated one.
15. **The retry that the first number of an invoice series needs was retrying in lockstep.** `DB::transaction(..., attempts: 5)` retries
    IMMEDIATELY, so two colliding allocations collide again at once: five tries was five collisions. The locking read stays, because it is
    what makes two invoices of one series take two numbers; what changed is a short random pause between tries, growing, and eight tries
    rather than five. MEASURED on the new eight-worker case: no retry → 3 of 3 runs failed; eight immediate tries → 1 of 6 failed; eight
    tries with the pause → 0 of 10 failed.
16. **A third defect the same run found, pinned and not fixed.** Both wallet races failed and the loser of each DIED rather than refusing:
    `generateOrder` reads the cart list before its transaction and then asks for the cart group's commission inside it, which re-queries a
    cart the winner has already deleted. `ACheckoutWhoseCartAnotherProcessTookTest` is the deterministic reproducer and asserts today's
    behaviour. The fix is a refusal every checkout path understands — the wallet paths have `WalletPaymentRefused` and the cash, offline
    and digital paths have nothing of the kind — which is a decision about checkout semantics on a money path.

**A correction to this round's own record, made on the card rather than quietly.** A2-13's batch-3 evidence claimed the customer app
"still subscribes the ONE GLOBAL PUSH TOPIC" and that a refused push consent is not honoured. It is honoured: `StorefrontTopicSubscriber`
has read the consent store for rounds, and the one global topic is the DORMANT state, which is what the app did before the feature
existed. The claim was written from the backend's side of the feature without reading the app's. Reading it properly then found a defect of
this round's making — two consent writers and one reader, so a push grant given on the account page never reached the device — which is
fixed, with its own 9 cases.

### The sixth batch (2026-12-02): two services nothing called, and the defect batch 5 pinned

17. **The cross-border route rate reaches the basket it is about (H1-07).** The row said "deferred to verification:
    wiring it into the checkout surfaces", and the measurement behind that was worse: `CrossBorderRouteRate` had NO CALLER anywhere in
    `app/`. The caller is `DestinationShippingCost::quoteFor()` rather than the two surfaces that call it, because that service exists
    precisely because the website and the REST API were charging the same basket two different figures. The route is asked BEFORE the
    zone, since a route is more specific than a destination and a zone that rates "Kuwait" cannot tell two directions apart, and it hangs
    off its own switch rather than `zone_wise_shipping`. 12 cases, most of them the dormant states every shop is in; teeth 4 of 12; both
    engines. The row's one remaining item is an operator's screen for the rates, which is why it is still CODED: without one there is
    nowhere to enter a commercial figure but SQL.
18. **Owner item 16, option A: a cart another process already ordered places nothing (`19530bd1`).** The loser of a checkout race used to
    die with `Undefined array key 0`. It now skips the group and places no order, which is the `empty` outcome every caller already
    understands and the only one that cannot double-charge. TEETH measured on the real races: 6 runs with the guard, 0 failures; 6
    without it, 2 failures, both the original error — and now deterministically as well, see the next entry.
19. **Owner item 16, option B: the customer is told, and the wallet is not taken.** Three things, on the owner's approval of 2026-12-02:
    a checkout that placed nothing because every group of it was gone sets `OrderRefused::CART_CHANGED`, which all seven placement paths
    already read; the wallet debit is guarded on `$orderPlacedIds !== []`, so a checkout that wrote no order takes no money; and
    `OrderRefused::message()` leaves its "your cart has not been changed" reassurance off this one refusal, because beside it the two
    sentences read "your cart has changed … your cart has not been changed".

    **The message does NOT claim an order,** which is the owner's own condition: an order carries the `order_group_id` of the checkout
    that wrote it, generated per checkout and never the cart group, so an order cannot be shown from here to belong to this customer. The
    repeat of one SUBMIT is the case where the claim IS provable, and `OneOrderPerCheckoutSubmit` already answers that one WITH the
    orders the first arrival placed.

    **It closed a money defect that was awaiting the owner.** `docs/gcc/WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md` is now
    marked RESOLVED: a wallet checkout whose cart had been cleared debited the customer **in full** for an order that does not exist —
    100.00 became 89.99, with no `orders` row and stock untouched — because the debit asked whether a wallet payment was REQUESTED and
    never whether an order was WRITTEN. Its characterisation test said a fix would turn it red and that the rewrite would be the proof;
    the fix turned 4 of its 6 cases red and the rewrite is committed, with every old figure kept in the docblocks.

    **Evidence, both halves.** `tests/Feature/Checkout/WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest`, 9 cases, and
    `tests/Feature/Wallet/WalletIsDebitedForAnOrderThatWasNeverWrittenTest`, 6. Teeth, one guard at a time on SQLite: without the group
    guard, 5 of the 9 error with the original `Undefined array key 0` at `app/Utils/Helpers.php:606`; without the refusal block, 2 go
    red; without the reassurance exception, 2 go red; without the debit guard, 4 of the 6 wallet cases go red with the exact figures the
    characterisation used to assert.

20. **Owner item 5: F-07.1 reworded, one CODED criterion into two MET ones.** "Any response carrying a preview token is noindex and
    no-store" was one sentence over two mechanisms and could not be proved for either. On the WEB a middleware marks the response because
    the REQUEST carries a token, live or not; in the API the CONTROLLER marks the PAYLOAD it is about, so a request whose token is not
    live gets the published page with its ETag and its ordinary cacheability — and marking THAT would tell every client not to cache a
    page that is public. The old sentence demanded of the API something that would be a defect if it were true.

    **Figures, said plainly so this does not read as two closures:** 1,501 → **1,503 MET**, 162 → **161 CODED**, 95 MISSING unchanged,
    1,758 → 1,759 criteria; axis F 77/72/3 → 78/74/2. The split adds a criterion; it does not close two.

    **The verifier note on the card had the diagnosis right and its proposed wording stale** — it proposed that the API "carries no
    noindex header", which was true when the note was written and is not now (`markAsDraft` sets `X-Robots-Tag: noindex, nofollow`, added
    in `e2b21b89`). Taking it verbatim would have written yesterday's behaviour into the requirement.

    **Evidence.** `tests/Feature/Storefront/ThePreviewMarksTheApiPutsOnADraftTest` (29 cases) closes what was actually unproven: the exact
    and complete header values on BOTH API routes (the card's own gap — `private` on `/theme/home` only, `nofollow` nowhere); the absence
    of the robots mark and of `no-store`, and the presence of the ETag, on the published page both routes serve for each of the ten tokens
    that are not live; and a draft still marked with both storefront switches OFF, which is how every shop runs today and which the card
    claimed without a test. One more case in `ThePreviewMarkIsWhereTheWebGroupPutsItTest` pins the whole of both web header values on a
    real response. Green on SQLite and on MariaDB 10.11.14 under `DB_STRICT_TESTS=1` (35 tests / 239 assertions for the two classes).

    **Old CI is not evidence for a new test.** Run 359 carried the 93 cases of the two older classes; both new classes are of this head
    and have been in no run. The cards say so in those words.

21. **Owner item 4: H1-07's operator screen for cross-border route rates, and the criterion's last deferred item with it (CODED → MET).**
    The card's own words were that what kept it CODED "is not a test's: there is no operator's screen for the rates ... without a screen
    there is nowhere to enter them but SQL, which this programme does not do on production." There is one now --
    `admin/shipping/route-rates` -- so the three items the criterion deferred (the caller, a real engine, the screen) are each done.
    Figures: 1,503 → **1,504 MET**, 161 → **160 CODED**; axis H 145 → 146 and 7 → 6.

    **Two switches, which is what "prepare but do not activate" needs.** `gcc.shipping.cross_border_rates.screen` decides whether anybody
    can TYPE a rate and `…enabled` whether one is CHARGED; both ship off, `OnlyWhileTheRouteRateScreenIsOpen` answers 404 to every route
    of the screen while the first is closed, and the combination the owner approved is the first on with the second off. The switch is
    declared BEFORE the permission, because "does this screen exist here" is a different question from "may you use it".

    **The rules live in the SERVICE** (`CrossBorderRouteRateBook`) and not the controller, the arrangement `CrossBorderPairs` has, so a
    second caller cannot disagree with the screen. Permissions are judged twice: `module:business_settings` and the staff country scope,
    where only staff of the market the goods LEAVE may price what it ships and the two actions that name a row judge THAT ROW's source
    rather than trusting an id. Every write goes through `recordOrFail`, filed under the source market, with every figure at three
    decimals on both sides of the change -- `before` is otherwise whatever the driver hands back for a `decimal(24,3)` (MariaDB `2.000`,
    SQLite `2`), and a trail should not depend on which database wrote it.

    **A correction worth recording, because the two readings are equally plausible in prose.** The currency is the DESTINATION market's,
    not the source's. The first implementation derived it from the source -- the goods leave there -- and every Saudi-sourced test went
    red, which is how it was found: the reader matches a row against `StorefrontCurrency::currencyCodeInForce()`, the money of the
    storefront SERVING the basket, which is the customer's. So the source decides the price and the destination's money is what it is
    quoted in. That also exposed a limit of the reader now said out loud on the screen: a route INTO the default market can never be
    priced, because that storefront trades in the platform's own money and no row could match a basket sold there.

    **Evidence.** `tests/Feature/Storefront/CrossBorderRouteRateScreenTest`, 32 tests / 84 assertions, driving the REAL routes with an
    unrestricted twin beside every refusal, and carrying the round trip: the rate this screen wrote is the rate the engine reads, and with
    the charging switch off that same rate is quoted to nothing. The real Blade is compiled inside the REAL admin layout by a case in
    `StaffRealViewsTest`, deliberately -- leaving a screen's own template uncompiled is the hole item 15 came out of. TEETH: without the
    screen switch 1 red, the module gate 1, the source-market rule 3, the decimals and band rules 2. Green on SQLite and on MariaDB
    10.11.14 under `DB_STRICT_TESTS=1`.

22. **All twelve sale-gated routes are refused by a real request (CODED → MET), plus two axis-I cards closed on their own measurements.**
    The gated-routes card said "the route-list test asserts the middleware on all 12; a real refused request exists for 2 of them". A list
    of middleware says `storefront.sellable` is DECLARED on a route; it does not say the route answers a refusal, that the refusal reaches
    the customer in the shape its surface uses, or that the gate runs before whatever would otherwise take the money — and the ORDER of a
    route's middleware is where that is decided. `EveryGatedRouteIsRefusedByTheSaleGateTest` (5 tests / 52 assertions) asks all twelve,
    with the list taken from the ROUTER in both directions and a case asserting the count is twelve. Both surfaces, both shapes, the
    storefront's OWN message, and both BINDINGS — the app names its storefront in a header, the website names none and gets the default, so
    "the storefront the request is bound to" is two bindings rather than one. A control drives all twelve with nothing stopped. Teeth: the
    gate off one app route reddens 3 of 5, off one website route likewise 3. 1,504 → **1,505 MET**, 160 → **159 CODED**.

    **`is_active` is the detail that cost the first run and is now a comment in the file:** `CustomerMiddleware` logs out a signed-in
    customer whose account is not active, so `cart/order-again` answered a redirect to the login form and never reached the gate. A case
    asserting only "a redirect" would have passed on it.

    Beside it, two cards closed what they had themselves measured as open: the abandoned-cart ledger now has the MIGRATION its unique key
    was only ever asserted in a test (the dedupe rule was proved twice in PHP and never once in a database, and the guard it rests on is a
    READ), and the lifecycle screen now refuses PAUSE and RESUME to a role without the permission, records WHEN a change was made, and
    asserts from/to/reason/by at the SCREEN. Both stay CODED, each for one named reason, and the lifecycle one's is a wording question put
    to the owner: `gcc:storefront:state` takes the same four steps from a shell with no role check, which is either outside the criterion or
    a change to an operational tool — the owner's call, not a code one.

23. **Owner item 7: the CI of three heads read, and each test attributed to the run that really carried it.** The instruction was to read
    run 714 on `6fda25de`, then verify the tests and the later changes on `e5006570`, and NOT to attribute old CI success to a new test.
    Read per job on 2026-12-02:

    | run | head | outcome | what it is evidence FOR |
    |---|---|---|---|
    | [714](https://github.com/fullstackfull/lavkoo/actions/runs/46903862881) | `6fda25de` | **54 success, 2 skipped**, zero failures | everything up to and including `6fda25de` |
    | [715](https://github.com/fullstackfull/lavkoo/actions/runs/46934540925) | `e5006570` | **54 success, 2 skipped**, zero failures | the three commits after it: `d4e3c177` (the preview-mark web-group scan), `8d22c5c4` (the 23 stale CI sentences) and `e5006570` itself |
    | 716 | `314dabba` | QUEUED when this was written | the fav_icon guard, K-15.6, item 16 option B, F-07.1's rewording and the H1-07 screen |

    The two skipped jobs are skipped by design in both runs and are named: `Deployment overlay (artifact, deploys nothing)` and
    `Saudi baseline expectations unchanged`. Neither run has a failure.

    **The attribution is the point of the entry.** `ThePreviewMarkIsWhereTheWebGroupPutsItTest` is carried by run **715** and by no earlier
    one, so 714's green says nothing about it. The five commits after `314dabba` — the abandoned-cart ledger migration, the lifecycle
    permission and audit cases, the twelve gated routes, the migration walk and the Saudi-literal order — have been in **no completed run**,
    and the cards that cite them say so in those words. Each of the five is green locally on SQLite and on MariaDB 10.11.14 under
    `DB_STRICT_TESTS=1`, which is a different claim from a CI reading and is written as one.

**Two measurements written into the code so nobody pays for them twice:** the cart check must read with the query BUILDER and not the
`Cart` model, whose storefront scope answers "rows of this market" rather than "rows at all"; and the id to ask about is the group's own
`cart_group_id`, not the key of the list it sits in, which is the vendor's — asking the key dropped every group and turned **33 checkout
tests red**, each answering 403 on a cart that was perfectly there.

**A test's limit stated rather than implied, and then CORRECTED:** `ACheckoutWhoseCartAnotherProcessTookTest` passes with the guard and
without it, and its docblock said the reason was that "the window this test opens is an earlier transaction than the placement one". That
was wrong, and option B's work measured it: `generateOrder` opens exactly ONE transaction and opens it AFTER its cart read (every `carts`
select logs at transaction level 0 and the single `TransactionBeginning` follows the last of them). What makes that file's loop never run
is that no customer is signed in, so `Helpers::getCustomerInformation()` finds nobody and the cart list comes back empty whichever read
ran first. Both docblocks now say so, and the guard's deterministic teeth live in the signed-in world of
`WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest`.

## 4. CI — what was read, and what is outstanding

**Run 46768518497 on `0f687117` is accounted for, failure by failure, and three of its four were closed here:**

| failure | what it was | state |
|---|---|---|
| `ExecutiveAssessmentIsCurrentTest` | the document had drifted from `count.php` after this round's tracker edits | closed by `908b697a` |
| `SellerMarketRowBoundTest` ×2 (in three jobs) | **a test that depended on today's date**, confirmed pre-existing on an untouched worktree of `143b8072` | closed by `5eab46f7` |
| `CountryPoolPublishTest`, MySQL 8 concurrency | **a real deadlock on a market-isolation path** | closed by `5eab46f7` |

**And the run that followed is GREEN.** [46781990237](https://github.com/fullstackfull/lavkoo/actions/runs/46781990237) on `71d4cd35`:
**54 jobs success, 2 skipped, zero failures**, every job read. The two skips are the ones every green run of this programme has — the
deployment overlay, which deploys nothing, and the Saudi baseline-expectations check. It carries this round's new jobs among the rest:
`Customer API answer shapes` on **MySQL 8 (143122436425) and MariaDB 11.4.2 (143122436518)**, the group added for the customer contract,
and `tests/Feature/CustomerApi` inside the strict-mode job.

**What that run did not cover has since been covered, on the head itself.** `71d4cd35` predated `25827a8f`, the concurrency measurement
of the two money registers, and round 11's rule is that CI success on an earlier SHA is not automatic proof of new code. So a run was
dispatched on the current head: [46793670365](https://github.com/fullstackfull/lavkoo/actions/runs/46793670365) on **`bb70372d`**, again
**54 jobs success, 2 skipped, zero failures**, the same two by-design skips.

**And the new suite demonstrably RAN in it rather than being counted as green while absent.** The `concurrency` group is the only job
where these tests execute at all — they start several PHP processes at one instant and skip on SQLite — and its totals moved by exactly
the three cases the commit added, on both engines:

| job | run 46781990237 (`71d4cd35`) | run 46793670365 (`bb70372d`) |
|---|---|---|
| concurrency, MySQL 8.0 | 756 tests, 4,085 assertions (job 143122436428) | **759 tests, 4,132 assertions** (job 143162357569) |
| concurrency, MariaDB 11.4.2 | 756 tests, 4,087 assertions (job 143122435880) | **759 tests, 4,134 assertions** (job 143162357600) |

Three tests more, 47 assertions more on MySQL and 47 on MariaDB, one declared skip either side of the change: the arithmetic is the
citation. **Run 46793670365 is therefore the run that covers the current head of `gcc/r12-integration`**, and the earlier green run
remains the one cited by the three criteria that flipped on it, which is where their own evidence lines point.

### The second batch's CI, and the one failure it found

A run was dispatched on `730a5d23` ([46826162174](https://github.com/fullstackfull/lavkoo/actions/runs/46826162174)) and it caught
something a local run of the changed suites could not: **`StorefrontCatalogTest::test_the_files_that_name_both_a_product_price_and_the
market_column_are_the_ones_on_record`**, in two jobs for one cause. That register exists because a cross-market price sync could only live
in a file that writes a price AND names the market column, so the list of such files is kept where a human reads it -- and the copy fix
added the market column's own constant to `ProductCopyToCountry`, which already writes prices (to ZERO, in `NOT_CARRIED`). The file is now
on the register with that reasoning, which is the response the register asks for; the fix was NOT to loosen the scan.

**The process lesson is recorded rather than glossed:** after touching a file under `app/`, the register guards in
`tests/Feature/Storefront` have to run, not only the suites of the behaviour changed. The local runs of that batch were
`tests/Feature/Catalog`, `tests/Unit/Storefront` and the five one-company suites, and none of them reads that register.

A run covering every commit of this batch is dispatched at its end; whoever reads this next should read that run before quoting any of
this batch's criteria as proved in CI. Round 11's rule stands.

### The third batch's CI

**The customer app is GREEN on the head that carries the consent screen.**
[Run 46853875871](https://github.com/fullstackfull/lavkooapp/actions/runs/46853875871) on **`6011a38`**: **6 of 6 success** —
`analyze-whole-project`, `test-whole-suite (off)`, `test-whole-suite (on)`, `storefront-header`, `Changed Dart files are formatted`,
`No secret or personal data added`. And the new cases demonstrably RAN rather than being counted as green while absent, by the same
arithmetic this programme uses on the backend:

| pass | run 46786801534 (`127aff96`) | run 46853875871 (`6011a38`) |
|---|---|---|
| storefronts **off** | 1,218 passed, 130 skipped (job 143365266999's predecessor) | **1,236 passed, 130 skipped** (143365266999) |
| storefronts **on** | 1,292 passed, 56 skipped | **1,310 passed, 56 skipped** (143365267242) |

**+18 in each pass and not one skip more** — exactly the 18 cases the commit adds, in both passes, which is what a feature that must work
with the switch off and on has to show.

**The seller app is GREEN on `6d8a4e1e`**, the head that carries the `MarketScope` value object:
[run 46834908685](https://github.com/fullstackfull/lavkooappseller/actions/runs/46834908685), **4 of 4**, `build-android` among them.

**The backend run the owner asked to be read first is GREEN.**
[Run 46838325132](https://github.com/fullstackfull/lavkoo/actions/runs/46838325132) on **`56aa88a2`**: **54 jobs success, 2 skipped by
design** (the deployment overlay, which deploys nothing, and the Saudi baseline-expectations check), **0 failures**, conclusion `success`.
It was read job by job as it went rather than at the end, and it was deliberately NOT re-dispatched while running: this workflow's
`cancel-in-progress` applies to pull requests, so a second dispatch would have queued behind it rather than replacing it, and a run
already covering the head is the run to read. That is the answer to the first instruction of round 12's continuation, recorded against
the SHA it was run on.

**And `56aa88a2` is not the final head of this batch**, so one more run was dispatched rather than letting an earlier green stand in for
later code: `f9f2eead` (the profile answer's held state) and `d8abc658` (this documentation) came after it.
**[Run 46856844176](https://github.com/fullstackfull/lavkoo/actions/runs/46856844176) on `d8abc658`: 54 jobs success, 2 skipped by design,
0 failures, conclusion `success`** — the run that covers batch 3's final head, read job by job.

### The fourth batch's CI

**[Run 46874463062](https://github.com/fullstackfull/lavkoo/actions/runs/46874463062) on `f2882a01`** is the comprehensive gate for batch 4,
dispatched once `46856844176` had finished rather than beside it, so the two were not competing for runners — and dispatched ONCE for the
batch's three code commits rather than after each, which is the round's instruction. `f2882a01` is the last head of this batch that changes
code; the documentation commit that carries this section comes after it, and CI's own documentation-only filter
(`DocumentationOnlyChangeTest`, which is tested like code rather than trusted like YAML) is why a Markdown-only head needs no run of its
own. The two criteria this batch raised to MET cite that run by id, and the suites they name are in jobs that name their DIRECTORY rather
than a file list — `Staff scope tests` (MySQL 8 and MariaDB 11.4.2), `Payments + currency tests`, the queue group and the strict-mode job —
so a new file in those directories runs without the workflow being touched.

**[Run 46883170098](https://github.com/fullstackfull/lavkoo/actions/runs/46883170098) on `a8afa8cc`** is the gate for batch 5, dispatched on
the batch's last code head and carrying the fixes for both of batch 4's failures. Batch 4's own run
([46874463062](https://github.com/fullstackfull/lavkoo/actions/runs/46874463062) on `f2882a01`) is read above, failure by failure, and the
two criteria it was to confirm are still written up to MET and HELD, now against this run.

CI success on an earlier SHA is not proof of later code: round 11's rule, and the rule that caught the register failure of batch 2 —
which batch 4 then paid again, in the same way and from the same cause. `StorefrontListApiTest` keeps a register of what `ConfigController`
may name, counted; moving the payment-method currency into the shared service made the controller ask the money service once instead of
twice, the register went red, and the fix was to update the count and write the reason. The guard was right to ask.

## 5. The two defects, because the way they were found matters more than the fix

1. **`insert into inventory_pools` deadlocks under concurrency.** `PoolAllocationService::ensureRow` carried a docblock ruling this out in
   words: "two processes that both find it missing both try; the one that loses is ignored". True of a DUPLICATE, and a duplicate is not
   the only way two of these inserts can meet — `INSERT IGNORE` of a row that is NOT there leaves the gap of the unique key locked until
   the statement commits, so processes inserting neighbouring keys into one gap form a lock cycle and InnoDB answers 1213. The same class
   as round 11's invoice deadlock, found the same way (a real engine under real concurrency), fixed the same way (`attempts: 5` over
   idempotent work). **Measured both ways, twelve runs each: before 7 green / 5 red, after 12 green / 0 red.** Six other bare
   `insertOrIgnore` calls on uniquely-keyed tables carry the same hazard, and the two on a MONEY path were then measured for this exact
   shape rather than reasoned about (`ADifferentPaymentEachIsNotADeadlockTest`, `25827a8f`): six DIFFERENT top-up payments handed over at
   once, six references of one gateway claimed at once on the composite key whose entries really are neighbours, and — the case that
   carries the weight — six payments settled at once through the real service, which holds that gap lock while it goes on to take a row
   lock, the shape a cycle closes around. **14 local runs on MariaDB, 14 green, and green in CI on both engines** in the jobs cited in
   section 4. Stated limits: no deadlock at six processes is not a proof at a thousand, and the remaining four sites (staff country
   scopes, referral grants, one-account-per-registration, sales-channel sync states) are still unmeasured — three of them with small
   composite keys whose concurrent values are adjacent, which is the half of the pool's shape that is cheap to check by reading the
   migration. **ALL SIX ARE NOW ACCOUNTED FOR, 2026-12-02**, and the account is the useful part. FOUR were measured with real processes
   on a real engine: the two money registers in `25827a8f` (gateway confirmations and the wallet top-up register, 14 runs green), the
   REFERRAL GRANT -- four different rewards of one referrer granted at once, adjacent `(referee_id, beneficiary_id)` entries, each
   holding its transaction open while it writes a wallet row -- **6 full runs green of 6**, and the REGISTRATION CLAIM, where a guest who
   has paid gets an account: four different guests at once, two claim rows each in one unique index, the customer created inside the same
   transaction, **6 full runs green of 6** across three cases (different guests, one guest four times, the whole batch replayed). TWO are
   measured by reading what reaches them, with the reason recorded rather than a race written: `StaffCountryAssignments` is reached only
   by the operator console command `gcc:staff-country:assign`, so two concurrent inserts need two operators typing at the same instant and
   a victim is a visible command exit the operator re-runs; and `SyncStateStore` is written from a scheduled command that carries
   `withoutOverlapping`, so two of them do not run at once by construction. Neither moves money and neither is reachable from a request,
   which is what made the other four worth the processes.
2. **A fixture dated absolutely against a sliding window.** The shared seller world dates its orders `2026-11-01`; the reconciliation
   window defaults to `now()->subDays(30)`. The window began on exactly that date when the suite was written and slid past it the day this
   round crossed midnight. The clock is frozen for the two cases that read money through that window; the shared world and its four
   recorded JSON fixtures are untouched, which 25 suites depend on.

## 6. What is still the owner's

- **E-01, which balance is the authority.** The comparison asked for is [`OPEN-E01-DECISION-BRIEF.md`](OPEN-E01-DECISION-BRIEF.md):
  impacts, risks, a seven-step transition plan as a chain of gates, and a way-back table per step. It recommends nothing. It also states
  two things that were not written down before — the decision's shape is 33 readers against 5 writers of `users.wallet_balance`, and
  option 2 needs a guard it does not have.
- **The unguarded `fav_icon` read** of the admin layout's firebase partial (`tracker/owner-decisions.md` item 15): three options, `?? ''`
  recommended, reproducer written, not fixed, because a Blade file is production runtime code.
- The 66 C rows and 32 D rows of [`MISSING_CLASSIFICATION.md`](MISSING_CLASSIFICATION.md), re-read this round and unchanged.

**Nothing here is a readiness statement. G0 remains open, no market is activated, `main` is untouched and no production action was taken.**

---

# Verification handoff — round 11

Branch `gcc/r10-integration` (backend), `gcc/r10-customer-app` (customer Flutter), `gcc/r10-seller-app` (seller Flutter). Written
2026-12-01. This is the handoff for the VERIFICATION pass that followed round 10's code completion: what was proved, what was fixed to make
it provable, and what is left and whose it is.

## 1. The figures

| | before round 11 | now |
|---|---|---|
| TOTAL | 1,758 | 1,758 |
| MET (proven) | 1,483 | 1,493 |
| CODED | 174 | 166 |
| MISSING | 101 | 99 |
| in code | 1,657 (94%) | 1,659 (94%) |
| proven | 84% | 85% |

Counted with `php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, which is the only figure any document here may quote.
`EXECUTIVE_ASSESSMENT.md` is regenerated from the tracker by `docs/gcc/tools/refresh_executive_assessment.php` and guarded by
`tests/Unit/Ci/ExecutiveAssessmentIsCurrentTest`.

## 2. CI — the first priority, and where it stands

**Customer app (`lavkooapp`): 6 of 6 jobs green**, head `016dc051`, and green again on `4c6c341`. Five jobs were failing. The root cause of
three of them was that `StorefrontCountry` had identity equality only, so once `resolve()` began reading the server's list before the
built-in constants a listed market was "not" the built-in market; it is now a value object comparing one signature. The others were the
stored-choice register not naming `stale_storefront_choice.dart`, one lint and one formatting finding. One case — "inert while storefronts
ship dark" — carries `skip: StorefrontConfig.enabled`, which is this repository's own convention for a case that can only hold in the dark
build; nothing else is skipped and no guard was weakened.

**Seller app (`lavkooappseller`): 4 of 4 jobs green**, head `bfbe0633`. One job was failing because the recorded contract
`seller_v3_expected_keys.json` asked for `entries.[].subject_id: int` while the server writes text; the app already read it with
`toString()`.

**Backend (`lavkoo`): run 46668168127 on the frozen head `11504f78` is GREEN — 52 jobs success, 2 skipped, zero failures.** The two skips
are by design: the deployment overlay, which deploys nothing, and the baseline-expectations check. Every job was read.

Three runs got there. **46626518660** on `8a5ee4ec` failed 18 jobs on the same thirteen tests (section 3). **46645173425** on `02d14681`
failed seven jobs on ONE cause: `SaudiRouteSurfaceTest` compares every route this chain adds against a list where each addition is written
out, and the four addresses of the option-values screen were not in it — the test was right to fail, and the four are now declared with the
note that each answers 404 while the switch is off. **46668168127** is the run with that declaration in it.

What the green run covers, by name: the whole suite on SQLite under PHP 8.2 and 8.3; `Storefront`, `Catalog`, `Payment`, `Staff scope`,
`Wallet`, `Marketplace and ledger`, `Checkout, payment and permission`, `Fulfillment + security`, `Notification and localization`,
`Marketing consent`, `Address`, `Till stock`, `Report pagination` and the `Saudi baseline pack` on **MySQL 8 and MariaDB 11.4.2**; the six
sales-channel and cost shards on both engines, the concurrency shard among them; and four strict-mode MariaDB jobs (general, storefront,
wallet, staff scope and platform).

## 3. What was wrong and was fixed at its cause

1. **A 500 on every staff and role form.** `resources/views/admin-views/custom-role/edit.blade.php` rendered `$direction`, which that file
   never defines — the other six places in it read `session('direction')`. Four `AdminStepUpTest` failures and one
   `AdminStorefrontRoleFormTest` failure were this one line.
2. **Three Saudi literals that did not need to exist.** `SaudiBackfill`, `InventoryLocationService` and the ensure-market-locations command
   each carried their own `'SA'` fallback for the configured default storefront. They now read one answer,
   `InventoryLocationService::defaultCountry()`, which falls back to the resolver's own default, so the literals left the code instead of
   joining the inventory the plan has to move.
3. **The first invoice of a company's series deadlocked.** `InvoiceNumberAllocator` takes a locking read of the highest number of the
   series; on an EMPTY series that read finds no row, so InnoDB holds the GAP of the unique key instead of a record and two allocations
   insert into each other's gap. The loser's `QueryException` came out of the allocator. The transaction is now `attempts: 5`, the
   convention `PoolAllocationService` already uses, and the work is idempotent so a retry takes the next number. **Found only by a real
   engine; invisible on SQLite, where `lockForUpdate` is a no-op.**
4. **Registers that had fallen behind this branch.** `docs/gcc/table-ownership.json` now classifies the five tables this branch's
   migrations create; the Saudi-literals, ledger-write, catalogue-price, legal-table and legal-configuration registers each name the files
   this branch added, with the reason each belongs there. `AttributeOptionValueController` and `ChannelTaxonomyMap` spell their tables out,
   because the ledger and module guards read one file at a time and cannot resolve another class's constant.
5. **Nine language keys this branch's screens render** were defined in no locale. All are now in `en`, `sa` and `ae`, hand-written, and the
   consent partial no longer composes a key at run time. The `translate()` baselines were NOT raised.

## 4. What was proved, and how

Each of these was CODED with a stated gap; the gap was closed by driving the behaviour rather than by rewording the card.

- **G1-11, the finance reader** (`TransactionsOfEveryCountryOnTheRealScreensTest`, 4 tests): the real
  `/admin/customer/wallet/report` and `/admin/customer/loyalty/report` screens, as one employee narrowed to Kuwait, first without the named
  permission and then with it — one row, then three. A role an operator switched off does not reach the screen at all, and in the very
  request in which the ledger is un-narrowed the employee's ORDERS are still narrowed. Teeth: neutralising the capability check turns 3 of
  the 4 red.
- **G1-13, a revoked scope mid-queue** (`ARealWorkerHonoursARevokedScopeTest`, 3 tests): `RebuildProductSearchIndex` dispatched from a
  request, written to the `jobs` table, the employee then narrowed or their role switched off, and `queue:work --once` — the worker's own
  code — taking the job. The index is a spy, so what is measured is whether the walk HAPPENED: zero rebuilds after a revocation, one when
  the scope is untouched, and the refused job leaves the queue rather than being retried. Teeth: deleting the guard turns 2 of the 3 red.
- **D1-03, one company's invoice series under load** (`InvoiceNumberConcurrencyTest`, 3 tests, through the existing worker-process
  harness and the shipped migration): four invoices of one company numbered at once take 1, 2, 3 and 4 with no duplicate and no gap; one
  order asked for by four processes at once gets ONE number and one row; two companies do not wait for each other and each series starts at
  1. All three failed with the deadlock of section 3 before the fix.
- **I2-09, the two panel tills** (`ThePanelTillsOfAStoppedMarketSellNothingTest`, 10 tests): `/admin/pos/order-place` and
  `/vendor/pos/order-place`, the routes the panels' own JavaScript posts to. A market nobody has made active and a market a person has
  paused each write NOTHING — no order, no line, no stock taken, no stock movement — while the default market, goods that name no market
  and the rule switched off each still sell. Teeth: replacing the rule's answer with null in both controllers turns 4 of the 10 red. This
  moved the row **MISSING → CODED**.
- **Four backend criteria → MET on the green run's evidence**: B-18's option-value screen (`Catalog tests` on both engines and SQLite);
  D-420's Paymob characterisation suite, whose only stated gap was that MySQL 8 is absent from this container and no CI run had been read
  (`Payment tests` on MySQL 8, MariaDB 11.4.2 and SQLite); and G1-11 and G1-13, whose deferrals were driven as described above
  (`Staff scope tests` on both engines plus the strict-mode staff-scope job).
- **Five app criteria → MET** with their own CI as the citation: `axis-b` 125 and 212 (seller app `test/pos_scan`, run 46626320742, job
  142568887189, `bfbe0633`); `axis-d` 328 and 630 and `axis-m` 224 (customer app run 46627290555, jobs 142572248589 and 142572248775,
  `4c6c341`).

Every PHP test above was run on SQLite **and** on MariaDB 10.11.14 with `-c phpunit.mysql.xml` and `DB_STRICT_TESTS=1`, except the
concurrency file, which needs a real engine and skips on SQLite by design (and FAILS rather than skips in a CI job that declares one).

## 5. The 100 MISSING criteria, classified

`docs/gcc/MISSING_CLASSIFICATION.md` sorts every MISSING row from its own card's words: **A 0, B 3 (two closed, one re-read as
needing production's own table shape), C 66, D 32**.

**A being empty is the finding.** Several cards say their older evidence text was stale, and each was re-read; in every case the card still
names a genuine remaining blocker, so the MISSING state is right even where the note needs refreshing.

**The 66 C rows are not programming tasks.** They are the owner's financial, tax, legal, pricing and market-activation decisions, gathered
in `OPEN_QUESTIONS.md` and `tracker/owner-decisions.md`; every money one waits on the single question of
`OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md` — which balance is the authority. The 32 D rows need an act outside this repository: a
production read, a provider account, a device, a staging rehearsal, a named reviewer. None may be closed by inventing the data it asks for.

## 6. What is left, in order

1. ~~Read the final comprehensive backend run on the frozen head.~~ **Done: 46668168127 on `11504f78`, green, read job by job.** Any commit
   after that head needs its own run before the same can be said of it.
2. Of the three B rows, **two are closed** -- the per-integration pull-request table is generated and measured as empty, and I2-09's
   creator row moved MISSING -> CODED once the two panel tills were driven. The third, the ALTER measured on **MariaDB 11.4.2**, was
   re-read and is not independent after all: the engine exists here only as a CI service, and the measurement that matters is on a table
   shaped like production's (the runbook's was 200,000 products, 62 columns, 15 indexes), so it waits on P0-C's authorised structure-only
   copy like the other production-shape rows. A number taken on another engine, or on the test suite's narrower table, would not be the
   measurement the pilot needs, and publishing one as though it were would be worse than the gap.
3. The CODED rows whose only remaining gap was a CI citation have been cited and flipped (four of them, above). Rows whose gap is a device, a provider,
   production data, a market activation, an owner decision or another repository's half must stay CODED; the flip rule is in section 7.
4. Nothing here is a readiness statement. **No production readiness may be declared without staging, the launch gates and the owner's
   approval.** G0 remains open.

## 7. The rule used for every state change in this pass

A row moved to **MET** only with proof that can be re-run by somebody else: a named test, a named CI job, a named head. A row moved to
**CODED** only when its programming was complete. A row stayed where it was whenever the remaining gap was a device, a real provider,
production data, a market activation, an owner's decision, a human review or another repository's half — and the reason was written into
the card in the words of whoever has to answer it. Raising the percentage was never the goal: three rows in this pass were re-read, found
still blocked, and left exactly where they were.
