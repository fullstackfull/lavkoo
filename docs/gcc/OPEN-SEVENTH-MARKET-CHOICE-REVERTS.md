# OPEN — the customer app lets a visitor choose a market the server has opened, then silently puts them back on the default

**Opened** 2026-12-01, round 10, track H/A/C, branch `gcc/r10-hac`.
**Severity** a market the shop has opened is choosable and not enterable; the customer is not told.
**Status** measured, not repaired. The code is `fullstackfull/lavkooapp`, not this track's and not this repository's.
**Since then** repaired in round 11, and on 2026-12-23 a seventh market answered by the real routes was read by both apps (`a:431`, `docs/gcc/a-seventh-market/`). What follows is kept as it was measured.

## What was measured

Read at `fullstackfull/lavkooapp` commit `fe93cdbb` (head of `gcc/r3-customer-app`, green in CI run
[46483505794](https://github.com/fullstackfull/lavkooapp/actions/runs/46483505794)). The three steps disagree about which markets
exist:

1. **The list is the server's.** `StorefrontCountry.parseList()` reads `GET /api/v1/storefronts` entry by entry and builds a
   storefront for a country the app has never heard of, as long as the entry carries a currency —
   `test/storefront_list_parsing_test.dart`, *"never opens a storefront that an unknown country names"*, feeds
   `{'country': 'EG', 'currency': 'EGP'}` and expects `EG /eg EGP browse-only`. An unknown country with no currency is left out.
2. **The chooser offers that list.** `StorefrontChoice.available()` returns `StoredStorefronts(...).read()`, the server's last
   answer, and `choose(storefront)` writes `storefront.code` into `AppConstants.storefrontCountry` — any code, including `EG`
   (`lib/features/storefront/storefront_choice.dart`).
3. **The resolver does not.** `StorefrontConfig.resolve()` matches the stored code against `StorefrontCountry.all`, the six
   built-in constants, and falls back when it finds no match (`lib/features/storefront/storefront_config.dart:20-23`).

So a seventh market the shop opens is listed by the server, shown in the chooser, chosen, stored — and on the next read the
customer is on the fallback storefront instead, with no message. `storefront_switcher_test.dart` covers the case where *the
server no longer lists* a stored market, which is a different and correct behaviour; nothing covers a market the server **does**
list and the app's constants do not.

## Why it matters, and why it is latent

Opening a seventh market is the scenario this whole feature is for: the tracker criterion A-429 is *"the apps learn their markets
FROM the backend, not from a list inside themselves"*, and the point of learning the list is that opening a market needs no app
release. Two of the three steps learn it; the third does not, which is the worst of the three arrangements, because the customer
is shown a choice the app cannot honour rather than not shown it.

Latent today: the backend serves exactly the six (`config/gcc.php`), so no answer can name a seventh, and the whole path is
behind `GCC_STOREFRONTS_ENABLED`, off in both repositories.

## Options, for the owner

1. **Resolve against the server's list first, the constants as the floor.** `resolve()` would look in
   `StoredStorefronts(...).read()` before `StorefrontCountry.all` and keep `fallbackAmong()` as it is. The constants stay as the
   offline floor, which is what they are for, and the three steps then agree. One method.
2. **Do not offer what cannot be entered**: `available()` filters the server's list down to the codes
   `StorefrontCountry.fromCountryCode()` knows. Smaller and safer, and it gives up the feature — a market the shop has opened
   stays invisible until an app release, which is the criterion A-429 asks about.
3. **Leave it and gate the backend**: keep the server's list to the six for good, so the case cannot arise. That is a product
   decision about ever having a seventh market, not an engineering one.

Recommendation: option 1, with a test that chooses a server-listed market the constants do not hold and asserts the customer is
served it. Option 2 is acceptable only if the owner has decided the market list is fixed at six.

## Why this track did not fix it

The code is in `fullstackfull/lavkooapp`, which this track neither owns nor may edit, and the customer-app lane is working in
that repository in this same round. The measurement above is exact and re-checkable from the three file references at commit
`fe93cdbb`. A-429 stays **MISSING** in `docs/gcc/tracker/axis-a-six-country-base-and-customer-identity.md`, with this file named
as the reason the customer-app half is not simply "done".

---

## Resolved in the customer app, 2026-12-01 (code completion)

`StorefrontConfig.resolve()` reads the stored choice against the **server's own stored list first**, with the six
built-in constants kept only as the floor for a device that has never been online
(`fullstackfull/lavkooapp` `5d51a03`, branch `gcc/r10-customer-app`). So the sequence this file described —
offered, chosen, stored, then silently reverted — ends with the market being **served**, and the market's currency
and stop mode come from the server's entry rather than from a constant compiled months earlier.

It works with the stale-choice cleaner added in the same round: a code the server **no longer** lists is cleared and
the customer is told, and a code it **does** list is served.

What is still open is the SELLER app, and it is a different kind of change: `MarketScope` is a Dart `enum` of six and
`SellerMarketGrant.fromPrincipal()` drops a granted code the enum does not carry, so no server answer can extend it
until that enum becomes a value object — which touches every screen that switches on a market. Recorded on A-429.

