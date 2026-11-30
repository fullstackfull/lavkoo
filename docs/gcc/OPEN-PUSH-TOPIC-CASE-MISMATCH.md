# OPEN — the backend and the customer app build the same per-market push topic in different letter case

**Opened** 2026-12-01, round 10, track H/A/C, branch `gcc/r10-hac`.
**Severity** a market's marketing push reaches nobody, and nothing reports it.
**Status** measured, not repaired. Both halves are production code, in two repositories, and neither is this track's to change.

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
