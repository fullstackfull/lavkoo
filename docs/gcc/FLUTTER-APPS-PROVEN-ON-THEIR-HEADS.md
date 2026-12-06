# The two Flutter apps, measured on their own heads — 2026-12-05

The owner's point 5 of round 14: the two Flutter apps must not be treated as proven on the latest SHA without real analysis and
tests. Earlier sessions recorded that this container had no Dart or Flutter toolchain, so no app could be analysed or tested
here. **That is no longer true, and the record is corrected: the toolchain installs from a reachable host and the apps run.**

## The toolchain, and why this version

`Flutter 3.47.0 • channel stable • Dart 3.13.0`, installed under `/home/user/flutter-sdk/flutter` from
`storage.googleapis.com/flutter_infra_release`. It is **the version both apps' own workflows pin**
(`flutter-version: '3.47.0'`, `channel: stable`, in `.github/workflows/ci.yml` of each), so what ran here is the toolchain their
CI runs, not a newer one that would move findings on its own. `flutter pub get` resolved from `pub.dev` in both repositories
with no override: every package is the version the committed `pubspec.lock` pins.

## The heads

| repository | branch | head |
|---|---|---|
| `fullstackfull/lavkooapp` (customer) | `gcc/r14-integration` | `d04e67c` |
| `fullstackfull/lavkooappseller` (seller) | `gcc/r14-integration` | `694e74a` |

Both are the integration heads of their repositories, and every open pull request of each is an ancestor of them
(`docs/gcc/MERGE-TO-MAIN-GATE.md`, steps 1 and 2).

## `flutter analyze`

Run with each app's own CI flags.

| app | command | exit | errors | warnings | infos |
|---|---|---|---|---|---|
| customer | `flutter analyze --no-fatal-warnings --no-fatal-infos` | **0** | **0** | 81 | 174 |
| seller | `flutter analyze --no-fatal-warnings --no-fatal-infos` | **0** | **0** | **0** | 39 |
| seller | `flutter analyze --no-fatal-infos` (its CI's stricter job, warnings fatal) | **0** | **0** | **0** | 39 |

**Zero errors in both.** The seller app clears the stricter bar its own CI uses, because it carries no warnings at all. The
customer app's 81 warnings are pre-existing and tolerated by its own workflow, which runs the fatal-warnings form only over a
named list of changed files; the dead-code warning at `lib/helper/price_converter.dart:382` is the sort of thing in that list.

## `flutter test` — every pass, and both sides of every flag

A single pass proves half an app: 94 of the customer app's tests are written as a PAIR, one half skipped when
`GCC_STOREFRONTS_ENABLED` is on and the other when it is off (`skip: !StorefrontConfig.enabled` on 67 of them,
`skip: StorefrontConfig.enabled` on 27). So every `--dart-define` either app's CI uses was run over the WHOLE suite, not only
over the files that CI names.

### Customer app, head `d04e67c`

| pass | passed | skipped | result |
|---|---|---|---|
| plain | 1,330 | 130 | **All tests passed** |
| `--dart-define=GCC_STOREFRONTS_ENABLED=true` | **1,404** | 56 | **All tests passed** |
| `--dart-define=GCC_THEME_PREVIEW_ENABLED=true` | 1,329 | 131 | **All tests passed** |
| `--dart-define=GCC_UNIFIED_ADDRESS=true` | 1,330 | 130 | **All tests passed** |

### Seller app, head `694e74a`

| pass | passed | skipped | result |
|---|---|---|---|
| plain | **2,196** | 2 | **All tests passed** |
| `--dart-define=GCC_STOREFRONTS_ENABLED=true` | 2,184 | 14 | **All tests passed** |
| `--dart-define=GCC_PLATFORM_ADMIN_ENABLED=true` | **2,196** | 2 | **All tests passed** |
| `--dart-define=GCC_ROLE_SCREENS_ENABLED=true` | **2,196** | 2 | **All tests passed** |

**Not one failure in eight whole-suite passes.**

## The skipped tests, read rather than counted

The owner asked for the skipped tests as well as the failures. Every skip in both repositories is one half of a flag pair, and
the expressions are the whole list:

- customer: `skip: !StorefrontConfig.enabled` (67), `skip: StorefrontConfig.enabled` (27), `_onlyWithTheFlag` (4),
  `_assertsTheBuildWithoutTheFlag` (3), `_onlyWithoutTheFlag` (1), `ThemePreview.enabledInThisBuild` (1), and the
  address-catalogue pair, which declares its reason in words (`'this build did not ask for the catalogue'` /
  `'this build asked for the catalogue'`).
- seller: `skip: StorefrontConfig.enabled` (3 + 2 with a reason in words) and the platform-admin pair
  (`'run with --dart-define=GCC_PLATFORM_ADMIN_ENABLED=true'` / `'this run was built with the flag on'`).

Counts move in pairs across the passes, which is the arithmetic of that claim: the customer app goes 1,330 passed / 130 skipped
to 1,404 / 56 when the storefront flag goes on — 74 skips become runs — and the seller app's platform-admin pass swaps one skip
for one run and keeps the total at 2,196 / 2. **No skip in either repository hides code that no pass ran.**

## What this does NOT prove

- **Nothing was run on a device or an emulator.** `flutter test` is the Dart VM; it is not a build, not an iOS or Android
  compile, and not a screen anybody looked at. The criteria that ask for a device — `j-flutter-customer`'s "Cart, checkout,
  chooser, RTL and payment return are run on a device or emulator against the backend integration" among them — are untouched
  by this and stay MISSING.
- **No Arabic wording was approved.** That needs a native reader, and the criteria that wait on one stay where they are.
- **No version or minimum was changed**, and no seller app version evidence is claimed here: that gate is separate and
  unchanged.
- It proves these two heads. A later commit to either app retires it, exactly as a backend code change retires a backend gate.
