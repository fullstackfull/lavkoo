# OPEN — the backend and the customer app build the same per-market push topic in different letter case

**Opened** 2026-12-01, round 10, track H/A/C, branch `gcc/r10-hac`.
**Severity** a market's marketing push reaches nobody, and nothing reports it.
**Status** **REPAIRED 2026-12-04 in the customer app**, under the standing development delegation, in
`fullstackfull/lavkooapp` [PR 23](https://github.com/fullstackfull/lavkooapp/pull/23) (on the app's `main` since 2026-12-06, `92ebd6d`).
**The recommendation this document carried was wrong and would have broken a pair that agrees** -- see *What the
census found that the options did not*, below. The original measurement and reasoning are kept verbatim; the verdict
is corrected at the end.

## What was measured

The criterion under A1-17 / A-386 is *"Push topics are per storefront and the app subscribes to its storefront's topic"*. The
server half and the app half are each built and each tested. They do not agree on the topic's name.

| | builds the Kuwaiti marketing topic as | where |
| --- | --- | --- |
| backend (`fullstackfull/lavkoo`) | `sixvalley_KW` | `app/Services/Storefront/StorefrontPushTopics.php`, `ofMarket()`: `$code = strtoupper(trim(...))`, then `$base . '_' . $code` |
| customer app (`fullstackfull/lavkooapp`) | `sixvalley_kw` | `lib/push_notification/storefront_topics.dart`, `StorefrontTopics.of()`: `'${AppConstants.topic}_${storefront.code.trim().toLowerCase()}'` |

Both are asserted by passing tests, which is why neither side has noticed:

- backend: `tests/Feature/Notifications/BroadcastMarketTest.php:84` expects exactly `['sixvalley_KW']`; `:94` expects
  `['sixvalley_AE', 'sixvalley_KW']`.
- customer app: `test/storefront_topics_test.dart`, *"Kuwait hears Kuwait"*, expects exactly `{'sixvalley_kw'}`; green in CI run
  [46483505794](https://github.com/fullstackfull/lavkooapp/actions/runs/46483505794) on head `fe93cdbb`, jobs
  `test-whole-suite (off)` and `test-whole-suite (on)`.

Each repository's test pins its own spelling, so each is self-consistent and the pair is wrong.

## Why this is a defect and not a difference of taste

An FCM topic name is a string matched against `[a-zA-Z0-9-_.~%]+`. That pattern admits upper and lower case, so `sixvalley_KW`
and `sixvalley_kw` are two different topics; nothing folds them together. With `GCC_STOREFRONTS_ENABLED=true` the app
*unsubscribes* from the legacy global topic `sixvalley` — `StorefrontTopics.forStorefront()` returns the market topic alone, and
`everyTopicThisAppMaySubscribe()` lists the global one so it is left — and subscribes to `sixvalley_kw`. The backend publishes to
`sixvalley_KW`. The message is accepted by FCM, delivered to a topic with no subscribers, and reported as sent. This is the exact
failure mode the tracker card names: *"a mismatch is silent -- the message goes nowhere and nobody is told."*

Nothing is wrong today, because the flag ships off on both sides and the backend's `ofMarket()` returns `null` while
`gcc.storefronts.enabled` is false. The defect is latent in the switch-on, not in the current behaviour.

## What is NOT in dispute

The app's source comment says the backend's tracker proposed keeping bare `sixvalley` as Saudi Arabia's topic and argues it
cannot be. That argument has already been won in the code: the backend suffixes **every** market including Saudi Arabia
(`ofMarket()` has no special case), so the two sides agree that each of the six markets gets its own suffix, and `sixvalley`
remains the legacy global topic the app leaves. Case is the only disagreement left.

## Options, for the owner

1. **The backend lowercases the suffix** (one line in `StorefrontPushTopics::ofMarket()`), and `BroadcastMarketTest`'s four
   expectations change with it. Nothing is deployed yet, no device is subscribed to either spelling in production, and the
   backend's own topic constants are already lower case (`sixvalley`, `maintenance_mode_start_user_app`), so this is the
   consistent choice and the smaller diff.
2. **The app uppercases the suffix** (one line in `StorefrontTopics.of()`, plus its tests). Equivalent in effect, inconsistent
   with every other topic name in the platform, and it needs an app release to correct, whereas the backend does not.
3. **Both sides read one written convention** and a test on each side asserts the convention rather than a literal. This is the
   only option that stops the pair drifting again; it is also the only one that costs a shared document.

Recommendation: option 1, with option 3's test on the backend side — the backend is the publisher, it needs no release, and its
own naming is already lower case.

## Why this track did not fix it, and did not add a reproducer

`app/` is outside this track's ownership, as is the `lavkooapp` repository. The natural home for a backend reproducer is
`tests/Feature/Notifications/`, which is another track's directory, so no test was added there either; the measurement above is
exact and re-checkable from the two file-and-line references without one.

A-386 therefore stays **CODED**, and for a sharper reason than before: it is no longer *"the app half is another repository's and
unproved"* — the app half is built, tested and green in CI. The pair is **false** on the topic string.


---

# CORRECTION, 2026-12-04 — the census the options were missing

The options above were written after reading **one** of the three topic families the platform builds. Reading all
three, and both apps, changes the answer: **`ofMarket()` serves three families, and two of the three pairs AGREE
today, in upper case.**

| family | backend publishes | app subscribes | verdict |
|---|---|---|---|
| `maintenance_mode_start_vendor_XX` | `..._KW`, `StorefrontPushTopics::sellerMaintenance` | `..._KW`, the SELLER app's `SellerPushTopics.maintenanceOf()` appending `MarketScope.countryCode`, which is `'SA'` | **agree** |
| `sixvalley_XX` | `..._KW`, `customerMarketing` | `..._kw`, the CUSTOMER app's `StorefrontTopics.of()` | **disagree** — this document's subject |
| `maintenance_mode_start_user_app_XX` | `..._KW`, `customerMaintenance`, published by `StorefrontLifecycle` **since 2026-12-04** | `..._KW`, the CUSTOMER app's `StorefrontTopics.maintenanceOf()` **since 2026-12-04**, on `gcc/r13-customer-market-maintenance` (PR 27) | **agree**, and neither half is on a released line |

Both sides of the agreeing pair pin it in their own tests, so the agreement is deliberate rather than accidental:

- backend `tests/Feature/Storefront/StorefrontMaintenancePushTest.php:103`, `:117`, `:223`, `:224` — the last of
  these asserting `'maintenance_mode_start_vendor_KW'` for an input of `' kw '`, so the upper-casing is the
  *intended* behaviour and not an artefact.
- seller app `test/seller_push_topics_test.dart:30`, `:36`, `:37`, `:58`, `:59`, `:89`.

**So option 1 is not one line and not safe.** `ofMarket()` is shared by all three families; lower-casing it would
change the seller-maintenance topic from `maintenance_mode_start_vendor_KW` to `..._kw` while the seller app goes on
subscribing to the upper-case form — turning one broken pair into one broken pair and one newly broken pair, and
reddening ten assertions across two repositories. The argument given for it, that "the backend's own topic constants
are already lower case", confuses the **base** name with the **suffix**: `sixvalley` is a base, and the suffix is an
ISO 3166 country code, which is conventionally upper case and is upper case in every other place the platform writes
one — the backend's `strtoupper`, the seller app's `MarketScope.countryCode`, and the customer app's own
`StorefrontCountry.code`, which `tryParse` trims and upper-cases whatever the server answered in.

The customer app's `.toLowerCase()` is therefore **the single deviation in the platform**, and that is what was
repaired.

## What was changed, and what it measures

One line in `lib/push_notification/storefront_topics.dart` — `.toLowerCase()` to `.toUpperCase()` — and the 40
literals in four test files that asserted the lower-case spelling, plus the one site that BUILT the suffix with
`.toLowerCase()` rather than writing it. The doc comment that told the next reader to use lower case now states the
contract, why the case is part of it, and why the repair belongs on this side.

Added with it, in `test/storefront_topics_test.dart`, a group that asserts the **convention instead of a literal** —
which is option 3's substance, on the side that was wrong:

- the suffix is `storefront.code` exactly as it stands, for all six markets, and a built-in code is upper case;
- a server answering `' kw '` still gives `sixvalley_KW`, which is the backend's `strtoupper(trim(...))` restated on
  the app side;
- the whole set a lit build subscribes to is `{'sixvalley_KW'}`, so the subscriber cannot use another spelling.

Measured on Flutter 3.47.0, the CI pin, in a container that now has a toolchain: the five suites that name a market
topic are **70 passed, 0 failed** with storefronts off and **70 passed, 0 failed** with them on.

**Teeth.** With the one line put back to `.toLowerCase()`, eight cases of `storefront_topics_test.dart` redden and
nine of `storefront_topic_subscriber_test.dart` — including every case of the new convention group, which is what
makes it a test of the contract rather than a restatement of the code.

## What this does NOT settle

**I1-05 was untouched here and is settled since 2026-12-22 (DECISIONS.md, `i:113`): Saudi Arabia has `sixvalley_SA` like the others, and its broadcasts may go to `sixvalley` as well during a transition.** As it stood: Whether Saudi Arabia gets `sixvalley_SA` like the others or keeps bare `sixvalley` is still
the owner's, and the code continues to answer it the way both sides already do: every market suffixed, `sixvalley`
left as the legacy global topic the app leaves when storefronts are on.

**The customer app's market MAINTENANCE topic had NEITHER half, and the server half is now built.** This section used
to say "the backend publishes `maintenance_mode_start_user_app_KW` and no customer build listens to it", and the first
half was false. Measured on the morning of 2026-12-04: `StorefrontPushTopics::customerMaintenance()` had no caller in
`app`, `Modules`, `routes` or `config` — `StorefrontLifecycle` published the SELLER market topic only — so a Kuwaiti
customer was not told their market was in maintenance while a Kuwaiti seller was, and the shop a customer was looking
at closed silently. **Repaired the same day on the server side:** the lifecycle now tells both audiences on the same
maintenance edge, each inside its own try so a push that fails for one still reaches the other, driven by
`StorefrontMaintenancePushTest`. **And the APP half the same day too**, in `fullstackfull/lavkooapp` PR 27
(`gcc/r13-customer-market-maintenance`, stacked on PR 23's branch so that both families take their market suffix from
one shared `_suffix()` rather than from two copies of one rule): `StorefrontTopics.maintenanceOf()` builds the name,
`operationalFor()` is the set it lives in, and `StorefrontTopicSubscriber` settles it beside the marketing set. Three
properties of that half are worth stating here because they are not the marketing family's:

- **consent does not govern it.** A customer who declined marketing push is still told the shop they are looking at is
  closed.
- **it survives signing out.** `leaveEverything()` settles on the operational set rather than on nothing, because a
  signed-out customer still browses and a device that left this topic at sign-out would show a working storefront that
  is shut.
- **the platform-wide `maintenance_mode_start_user_app` is never left.** It is deliberately absent from
  `everyTopicThisAppMaySubscribe()`, which is the set a device is unsubscribed FROM: the backend does not replace that
  topic, the splash controller subscribes it at every start exactly as it always has, and a customer build older than
  the market topics has nothing else.

Both halves are dormant: `ofMarket()` answers null while `gcc.storefronts.enabled` is false, and the app's
`operationalFor()` is empty while its own flag is off.

**The case question applies to this family too, and both sides now answer it the same way.** The suffix is the ISO
code upper case, so the app half subscribes to `maintenance_mode_start_user_app_KW` and not `..._kw` — the same
convention the seller pair already agrees on, and the one PR 23 brings the marketing family to. In the app it is
literally the same line for both families, which is the point: two copies of one rule is how this document's subject
arose. `MarketPushTopicCaseMismatchTest` reads the agreement from named refs of the app clone, claims 4 to 6, so a
branch that changes one family's spelling without the other reddens there.

**Nothing is merged, and nothing is deployed.** Both sides remain dormant: the backend's `ofMarket()` returns null
while `gcc.storefronts.enabled` is false, and the app returns the single legacy topic while its own flag is off. No
device is subscribed to either spelling in production, which is why the repair costs no migration in either
direction — and is also why the owner can still take option 2 instead at the draft pull request, at the cost of the
same one line in the other place.