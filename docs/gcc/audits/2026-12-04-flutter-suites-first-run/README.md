# The two Flutter suites, run for the first time in this container

**Five** tracker lines, across `axis-a`, `axis-i` and `axis-m`, said some version of *"no Flutter toolchain exists
in this container, so it has not been run here -- the app's CI is the evidence"*. (Five, counted rather than
guessed: `grep -c 'no Flutter toolchain\|no toolchain' docs/gcc/tracker/*.md` before this change answered a:1,
i:3, m:1.) That sentence was true, and for some cards it was the only thing standing between them and their
evidence, so it was worth removing rather than repeating. This is what the toolchain found.

## The toolchain

Flutter **3.47.0 stable**, which is the pin in both apps' CI (`subosito/flutter-action@v2`, `flutter-version:
'3.47.0'`), with Dart 3.13.0. Installed to `/opt/fl` from the published archive; analytics turned off before
anything was run, so nothing about this project left the container. `libsqlite3` was already present, which the
customer app's local-database cases need.

The set-up is not in the environment's setup script, because a 1.5 GB download in every session that may never run
a Dart test is worse than one session paying for it. What a session needs is written here:

    curl -fsSL https://storage.googleapis.com/flutter_infra_release/releases/stable/linux/flutter_linux_3.47.0-stable.tar.xz | tar xJ -C /opt/fl
    git config --global --add safe.directory /opt/fl/flutter
    export PATH=/opt/fl/flutter/bin:$PATH
    flutter --disable-analytics

## What the suites say

Both apps at the heads the handoff names, run exactly as their CI runs them -- `flutter pub get`, then the whole
tree with the storefronts dark and again with `--dart-define=GCC_STOREFRONTS_ENABLED=true`.

| app | head | storefronts off | storefronts on |
|---|---|---|---|
| `lavkooapp` (customer) | `a76131e3` on `gcc/r12-customer-app` | **1,257 passed, 130 skipped, 0 failed** | **1,331 passed, 56 skipped, 0 failed** |
| `lavkooappseller` (seller) | `637caf13` on `gcc/r12-seller-app` | **2,161 passed, 2 skipped, 0 failed** | 2,145 passed, 8 skipped, **10 FAILED** |

2,588 customer executions and 4,326 seller ones. Neither `pubspec.lock` was touched: the customer app ignores
`*.lock` and has none committed, and the seller app's resolved **byte for byte** to the committed one
(`e9ae0530a5f72fd00514e0d1d17ad8cf` before and after), which is itself worth recording -- the lockfile is
reproducible on the pinned SDK.

`flutter analyze --no-fatal-infos` on the seller app: 39 findings, all infos, which is exactly
`tool/analyze_baseline.txt`.

## The ten seller failures, and the one cause under them

The seller app's CI runs its whole suite **once**, dark, and runs the market features lit only as named groups. So
nothing had ever run the whole tree lit, and ten cases failed in it unseen. **The app is right in all ten.** Each
one pins the request the DARK build sends, or reads the flag's own default:

```
Expected: 'https://lavkoo.com/api/v3/seller/pos/products?code=ABC123'
  Actual: 'https://lavkoo.com/api/v3/seller/pos/products?code=ABC123&country=SA'
```

```
Expected: false        <- expect(StorefrontConfig.enabled, isFalse)
  Actual: <true>
```

A lit build correctly appends the seller's market and sends `X-Storefront`. Six of the ten are irreducibly about
the shipped default; four are about a layer and were taking the flag from the build instead of naming it. Repaired
in `fullstackfull/lavkooappseller` [PR 23](https://github.com/fullstackfull/lavkooappseller/pull/23) (draft, based
on `gcc/r12-seller-app` so the diff is that change alone), together with the CI job that would have caught it:

| build | before | after |
|---|---|---|
| storefronts off (ships today) | 2,161 passed, 2 skipped | 2,161 passed, 2 skipped -- figure for figure |
| storefronts on | 2,145 passed, 8 skipped, 10 failed | **2,149 passed, 14 skipped, 0 failed** |

2,163 cases either way, so nothing was dropped: six moved to skipped, four to passing.

**Teeth, both halves.** With `SellerMarketChoice(..., enabled: true)` put into `CartRepository` in place of the flag
-- a repository that ignores being told the storefronts are off -- the dark run fails 7 and the lit run fails
**exactly the 4 that were made explicit**. Before the change those 4 could not run lit at all, so that is the proof
they were pinned rather than disabled. `ci_step_order_test.dart` passes unchanged, 56/56 dark, which matters because
it is the guard that requires `analyze-and-test` to hold exactly one whole run and to hold it last -- the reason
the new job is a job and not a step.

## What the run changed in the tracker, card by card

**Raised to MET: the seller app and a refused order edit** (`axis-m`). The recorded reason it was not proof --
*"CI red only on the known version-gate test"* -- **had expired**. That red was `app_version_gate_test.dart` finding
the shipped `pubspec` version below the backend's published minimum of 2.0.1, which force-updates every seller out
of the login screen; it was repaired on 2026-11-23 by `40178cb`, and seller CI run 99 at `637caf13` is four jobs
green with `build-android` among them. Re-measured here: the criterion's own 12 cases green (8 on the contract, 4
widget cases on the flow), the version gate's 22 green, the whole tree 2,161 with none failed.

**Stays CODED, citation corrected: checkout on a browse-only storefront** (`axis-d`). The card cited only
`checkout_sale_gate_test.dart`, the gate's unit test, and so understated its own evidence by a whole widget suite:
`browse_only_screens_test.dart` builds the real `CartScreen` and `CheckoutScreen` and measures the notice in both
languages, Checkout painted in the disabled colour, Proceed not pressable, and the race that matters -- the screen
drawn while the market could sell, the server's newer answer arriving, the customer's press sending **no** order.
Both suites green here in both builds. It stays CODED on two clauses that a toolchain cannot close: it has not run
on a device, and **no case puts the server's own refusal TEXT on a screen** -- what the screens show is the app's
own notice out of the language files.

**Stays CODED, and for a worse reason than was written: two decision objects with no caller** (`axis-i`). Both
cards deferred "the screen" alongside the run. The run is now done; the screens **do not exist**:

| built, tested and asked by nothing | its test | what it decides |
|---|---|---|
| `StorefrontController.droppedStorefront`, `storefrontTheyMovedTo`, `acknowledgeTheDroppedStorefront` | `dropped_storefront_is_forgotten_test.dart`, 4 cases | which market the customer was moved off, for a screen to say once |
| `MarketLanguageChoice` | `market_language_on_switch_test.dart`, 5 cases | whether to keep the customer's language or take the new market's default |

`grep -rn 'droppedStorefront\|storefrontTheyMovedTo\|acknowledge' lib/ test/` answers nothing outside the
controller that declares them; `MarketLanguageChoice` is named by its own test and by nothing else. The mechanisms
behind them DO run -- the splash asks the server's list through `StorefrontSwitcher.followTheServersList()` -- so a
customer whose market the shop closes **is** moved to the default storefront, silently, and a customer who switches
market keeps whatever language they had whether or not the new market presents it.

So for these two the gap is **CODE, not verification**, and it is the same one screen's call in each. That is the
next coding task in this lane, and it needs no owner decision: the wording goes in the language files beside the
keys already there, and the app's own `ShowCustomSnackBar` convention decides how a message appears. Both stay
inert while storefronts ship dark.

## What a toolchain run is not

It is not a device run. Every card whose residual names a physical device keeps it: a widget test builds the tree
and can measure a colour and a tap, and it still does not exercise platform channels, a real renderer, a real
keyboard or a store build. `axis-d`'s checkout card and the Flutter physical-device test plan in
`../../G0_AND_STAGING_READINESS_PACK.md` are unchanged by anything here.

## The other three cards that named the missing toolchain

**`axis-a`, the seventh market served** (MISSING, and it stays MISSING). `test/a_seventh_market_is_served_test.dart`
ran here inside the green customer suite, so its sub-note is corrected -- but what keeps the card MISSING was never
the run: it is the SELLER app's `MarketScope` type change, which is untouched.

**`axis-i`, the market's push topics** (CODED, and it stays CODED). The card gave two reasons and only one of them
was the toolchain. The other is a real defect, and reading both sides confirms it exactly as written:

| side | code | topic it uses |
|---|---|---|
| server | `StorefrontPushTopics::ofMarket` -- `strtoupper(trim($country))`, validated `^[A-Z]{2}$` | `sixvalley_KW` |
| customer app | `StorefrontTopics.of` -- `storefront.code.trim().toLowerCase()` | `sixvalley_kw` |

Firebase topic names are case-sensitive, so a market-targeted customer-marketing push published today reaches **no
device**. Both sides are dormant while storefronts are off, so nothing is broken in production. The repair is one
line on the server -- validate in upper case, emit in lower, which is what the app and the long-standing
`sixvalley` topic both use -- and it does **not** settle I1-05, whether Saudi Arabia gets `sixvalley_sa` or keeps
bare `sixvalley`; the app's own comment argues that one at length and it remains the owner's.

**`axis-m`, the formatting gate** (CODED). Its worry was: *"`dart format`, `flutter analyze` and `flutter test` are
unrun and the first real run of the formatting gate may be red."* All three have now been run. The analyze gate is
at its baseline (39) and the suite is green. The formatting gate will **not** be red -- and the reason is worse
than if it were.

### The formatting gate cannot fail an existing file

The gate checks only the Dart files a change touches, and fails only where the file was formatted at the base and
the change made it unformatted; anything unformatted at the base is reported as *inherited* and passes. Measured on
the seller app, `dart format --output=none --set-exit-if-changed`, file by file over the first 400 tracked `.dart`
files:

| configuration | unformatted |
|---|---|
| as the repository stands (no `formatter:` key, so 80 columns) | **370 of 400** |
| with `formatter: page_width: 140` added to `analysis_options.yaml` | **359 of 400** |

So the drift is not line width -- the code is simply not `dart format`'d, and a page width would not rescue the
gate. Every existing file lands in the *inherited* bucket, which means the gate can only ever fail a **new** file.
Two of the three files this round's seller change touches were already unformatted at the base
(`pos_scan/barcode_scan_controller_test.dart`, `pos_scan/cart_repository_scan_test.dart`), so
[PR 23](https://github.com/fullstackfull/lavkooappseller/pull/23) passes it as inherited; the third is formatted.

Nothing here reformats anything. Making the gate bite means a 359-file diff across runtime code, which is a
decision about a quality gate and a large diff rather than a defect to repair, and it is recorded as such in
`../../OWNER_DECISION_REGISTER.md`. The `analysis_options.yaml` used for the measurement was restored and
`diff`-verified.

---

## What CI said about the two repairs this run produced, read the same day

A container run is not a CI run, so both repairs were pushed and both runs were read job by job.

**The seller app's lit suite, which had never run anywhere.** `fullstackfull/lavkooappseller`
[PR 23](https://github.com/fullstackfull/lavkooappseller/pull/23) (draft), head `3585d84`, CI run
[47269378364](https://github.com/fullstackfull/lavkooappseller/actions/runs/47269378364): five jobs, all success.

| job | measured |
|---|---|
| `analyze-and-test` (dark, the build that ships) | **2,161 passed, 2 skipped, 0 failed**, and the named market steps 5 + 60 + 3 |
| **The whole suite with storefronts on** (new) | **2,149 passed, 14 skipped, 0 failed** |
| `No analyzer finding added` | success — 39, the recorded baseline |
| `build-android`, `No secret or personal data added` | success |

So the ten cases that failed in a lit build, unseen because nothing ran the whole suite lit, pass in CI with the
build they are about named in each of them — and the job that would catch the next ten now exists. The figures are
the container's figures, which is the point: the two measurements agree.

**The customer app's topic-case repair.** `fullstackfull/lavkooapp`
[PR 23](https://github.com/fullstackfull/lavkooapp/pull/23) (draft), head `c8ecc7d`, CI run
[47271314082](https://github.com/fullstackfull/lavkooapp/actions/runs/47271314082): six jobs, all success —
`test-whole-suite (off)` **1,260 / 0**, `test-whole-suite (on)` **1,334 / 0**, `storefront-header` (8 + 9 + 9),
`analyze-whole-project`, the formatting gate, the secret scan. On that evidence `a:386` and `i:110` were raised
CODED → MET, and the census moved **MET 1531 → 1533, CODED 133 → 131**, MISSING unchanged at 95.

**And the two callers that were missing.** The dead code this audit found — `MarketLanguageChoice` and
`StorefrontController.droppedStorefront` with no reader in `lib/` — is built in
[PR 24](https://github.com/fullstackfull/lavkooapp/pull/24) (draft), head `9a0a916`: the language step inside
`StorefrontSwitcher._settleOn` and `DroppedStorefrontNotice` mounted in the dashboard. Whole suite **1,277 / 0**
dark and **1,351 / 0** lit, analyze 255 (the baseline), five mutations each reddening between one and five cases.
Those two tracker cards (`i:381`, `i:766`) stay CODED until that run is read as well.
