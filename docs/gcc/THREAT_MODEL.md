# Threat model — six markets on one installation

The nine classes of harm this programme can do that a single-market shop could not, each with what is at stake, where the
boundary runs, what goes wrong, what stops it today, the test that would FAIL if that control were removed, what is still
open, and who can close it.

It is not a list of fears. Every line under **Pinned by** is a test class and method that exists in this repository, and
`tests/Unit/Architecture/ThreatModelTest` reads this file and fails when one of them does not — so a control that is
deleted, renamed or quietly weakened takes this document red with it, and a class whose control is only an intention has
to say `Pinned by: none` out loud. The classes with nothing pinning them are the point of reading this.

**Scope.** `fullstackfull/lavkoo` (the backend), the two Flutter apps where they consume its answers, and the pilot
server's configuration. **Not** in scope: the physical security of the server, the carriers' own systems, and whatever a
market's legal entity is obliged to do with personal data, which needs a lawyer and not an engineer.

**What "control" means here.** Code on the path that refuses or narrows, in this tree. A document that says what ought to
happen is not a control. Nor is a switch that ships off: a protection that is dormant protects nothing, so where the
control is behind a switch, the line says so, because the day the switch goes on is the day the control is first load-bearing.

---

## 1. country-to-country-data-leaks

- **Asset.** Every row that belongs to one market: carts, orders, products, coupons, themes, legal acceptances, wallet and
  loyalty ledger lines, audit lines.
- **Boundary.** The storefront a request resolves to (`App\Services\Storefront\StorefrontCatalog`, the `storefront`
  middleware) against the one schema all six markets share.
- **Threat.** A read that does not name a market returns another market's rows: a Kuwaiti customer's cart shown in the
  Saudi storefront, a coupon of one market spent in another, an operator of one market reading another's orders.
- **Control.** Every table any migration creates is classified by owner scope in `docs/gcc/table-ownership.json`, and the
  per-market reads narrow by that scope: cart rows by cart group, catalogue by `products.storefront_country`, inventory by
  the market of the order. Behind `gcc.storefronts.enabled`, which ships OFF: with it off the narrowing is removed on
  purpose and every row is seen, which is the Saudi behaviour being preserved.
- **Pinned by.** `TableOwnershipTest::test_every_table_a_migration_creates_is_classified`,
  `StorefrontCartIsolationTest::test_a_cart_shows_only_the_rows_of_the_storefront_it_is_used_from`,
  `StorefrontCartIsolationTest::test_while_storefronts_are_off_every_row_is_seen_and_the_query_is_unchanged`,
  `StorefrontInventoryIsolationTest::test_a_store_order_in_one_country_does_not_come_off_the_other_countrys_stock`
- **Gap.** Turning the switch off AFTER two markets have data removes the narrowing for both, and nothing refuses that
  (M1-18). The analytics rollup has no market dimension at all, so every reach figure an operator sorts a storefront by is
  a platform total, which no scoped cache key can fix (`tracker/coverage-gaps.md`).
- **Owner.** Engineering for the reads; the owner for whether a switch may be turned off once a second market has data.
- **Risks the Discovery register already recorded.** R-004, R-006, R-020 (05 §3: no carrier for the store, country or entity at any entry point; a catalogue with no store dimension; platform-wide reports that cross entities and currencies)
- **Test axis in the Discovery test strategy.** **A1** (09 §3, six-country isolation): defined, and its acceptance criterion is zero rows, responses, cache keys, messages or jobs of market A in the context of market B.

## 2. unauthorised-staff-access

- **Asset.** Admin and seller panels, the seller API, and every screen that acts on another market's orders, products,
  people or money.
- **Boundary.** An employee's country scope (`admin_country_scopes`, `App\Services\Staff\StaffCountryScope`) and the
  seller's own market scopes (`seller_market_scopes`); the route gates of the admin and vendor route files.
- **Threat.** An employee of one market reads or changes another market's rows; a seller's staff member acts beyond what
  the seller granted; a new admin route ships with no gate at all and is reachable by anyone signed in.
- **Control.** A model scope narrows orders and products to the employee's countries, an order of two countries needs an
  employee who holds both, and an employee restricted to nothing sees nothing rather than everything. Every admin route
  must be gated or listed with a reason. Behind `gcc.staff.country_scopes`, which ships OFF.
- **Pinned by.** `StaffOrderScopeTest::test_an_order_of_two_countries_needs_an_employee_who_holds_both`,
  `StaffOrderScopeTest::test_an_employee_restricted_to_nothing_sees_no_order_at_all`,
  `StaffCountryScopeTest::test_with_the_switch_off_nothing_is_asked_of_the_database_and_nobody_is_narrowed`,
  `AdminRouteAuthenticationTest::test_no_admin_route_is_reachable_without_the_admin_guard`,
  `StaffScopeGrantTrailTest::test_an_employee_whose_every_grant_has_expired_is_restricted_to_nothing_and_never_widened`,
  `StaffExportRouteInventoryTest::test_every_admin_controller_that_hands_over_a_file_is_classified`
- **Gap.** `AdminRouteTableTest`, which fails a NEW unguarded admin route, is not on `main` (M1-16). The seller app's own
  staff screens are proven by the backend's refusals, not by a device run. **The EXPORTS are the measured hole, and the
  figure is now counted rather than estimated: 10 of the 39 admin controllers that hand over a file still hand a
  restricted employee every market's rows** (the employee and role lists, the coupon export, the operational costs and
  their reports, a courier verification log, a theme version, a delivery man's withdrawals, the VAT rates and the file
  manager), and this matters more than the equivalent hole in a screen because a downloaded file cannot be taken back.
  One of the ten is unreachable by ANY country scope by construction -- the file manager serves a file of the storage by
  its NAME, with no row behind it to carry a market -- so that one is M1-09's upload surface and not a scoping task.
  Of the screens, slices 1 to 5 are in and slice 6 (sales channels, fulfilment providers, operational costs) is not
  started; and an employee is restricted by company through the country, one company standing in one country: the day a
  country may hold two, the scope needs a column of its own (g:255). A country of an employee may name a role, which
  only takes away (g:254).
- **Owner.** Engineering: the scopes and the route gates are code, and the switch they sit behind is the owner's to turn on per market.
- **Risks the Discovery register already recorded.** R-005, R-053 (05 §3: no isolation of an employee's scope -- every administrator sees every store; one permission key for accounts and their data)
- **Test axis in the Discovery test strategy.** **A4** (09 §3, roles and scopes): defined, beside package **B8** (the authorization matrix: a guard and a permission unit for every admin route, the seller guard and `seller_id` isolation for every seller route).

## 3. mixed-money-and-balances

- **Asset.** `users.wallet_balance`, `users.loyalty_point`, the two ledgers, the per-market balance accounts, vendor ledger
  entries, refunds.
- **Boundary.** The writer of a money column, and the market and legal entity a balance belongs to.
- **Threat.** One market's credit spent in another; a balance written by a path nobody counted, so the ledger and the
  column drift; a refund paid from a market that did not take the money.
- **Control.** The balance columns have a NAMED set of writers and every other file that mentions one is listed with the
  KIND of its mention, so a listed file still fails when a real write appears in it. The per-market accounts ship OFF and
  `users.wallet_balance` stays the authority until the owner adopts them; `wallet:reconcile` proves, read-only, that every
  balance equals the ledger rows behind it, and exits 1 while any difference is unexplained.
- **Pinned by.** `WalletBalanceWritersTest::test_the_wallet_balance_is_written_by_its_one_writer_and_nothing_else`,
  `WalletBalanceWritersTest::test_the_loyalty_points_are_written_by_their_one_writer_and_nothing_else`,
  `OneWalletWriterTest::test_every_former_copy_hands_the_write_over_and_keeps_none_of_it`,
  `OnePointsWriterTest::test_every_former_copy_hands_the_write_over_and_keeps_none_of_it`,
  `WalletBalanceWritersTest::test_the_migrations_that_name_a_balance_column_change_its_shape_and_write_no_balance`,
  `WalletCurrencyConsistencyTest::test_api_wallet_order_is_placed_only_when_the_balance_covers_the_usd_debit_in_whole_cents`
- **Gap.** `WalletLedgerCharacterizationTest` pins a KNOWN drift between the ledger and the column: it is recorded, not
  fixed, and a backfill must not start until it is explained (M2-17). `total_spent` sums `order_amount` across orders
  carrying different `currency_code`s, which is a figure with no unit.
- **Owner.** The owner for the drift and for what a loyalty point is worth (LF-1); engineering for the writers.
- **Risks the Discovery register already recorded.** R-007, R-008, R-009, R-010 (05 §3: cart, order and ledger lines with no legal entity; wallet and points balances platform-wide per customer; several writers of the wallet and loyalty ledgers with no single writer; admin and vendor wallets keyed without the entity or the currency)
- **Test axis in the Discovery test strategy.** **A3** (09 §3, the wallet and loyalty: separating balances and ledgers): defined, beside package **B3**.

## 4. leaked-integration-keys

- **Asset.** Carrier, marketplace, payment, mail, SMS and push credentials; the application key; one-time codes.
- **Boundary.** The repository and its history; the log files; anything a monitoring page or an API answer prints.
- **Threat.** A key committed, or written to a log by a connector that logs its own requests, and then read by anyone with
  the repository or the log — which for a public repository is anyone at all.
- **Control.** A CI job refuses a pull request whose diff carries a secret or a personal detail, by the FORM the value
  takes rather than by a list of names, and refuses a file that must never be committed wherever it sits. The
  sales-channel suites are guarded against a credential reaching a log, because only a real call shows a leak: the Odoo API
  key reached `sales_channel_api_logs` on every read and nothing noticed. The one-time-code paths log neither the code nor
  the message.
- **Pinned by.** `LeakGuardTest::test_a_secret_or_personal_detail_is_recognised_in_the_form_it_takes`,
  `LeakGuardTest::test_a_file_that_must_never_be_committed_is_refused_by_name_wherever_it_is`,
  `OtpLoggingTest::test_the_vendor_password_reset_logs_no_code`,
  `StoredUploadPolicyTest::test_the_document_helper_never_stores_a_name_a_server_would_run_or_render`
- **Gap.** No key has been rotated (DR-1, and DR-2 for the application key), so a key that leaked before any of this is still
  live. The scan reads what a change ADDS, so what the history already held is answered by rotation and by nothing else. And
  whether the shared gateway and SMS rows are encrypted where they are stored is criterion `g:341`, not a thing this class can
  claim. What is CLOSED is the line that used to open this gap: both Flutter repositories run the scan on their own `main`
  today, and axis **A15** below names the two jobs.
- **Owner.** The owner for rotation; engineering for what is stored and what is printed.
- **Risks the Discovery register already recorded.** R-016, R-050 (05 §3: MyFatoorah was structurally single-market when the register was written, and since 2026-12-22 every call of a payment is made as the account it is stamped with; the fulfillment providers read ONE `integration_settings` row, so one set of credentials serves every market)
- **Test axis in the Discovery test strategy.** **A15** (this document, "The axes this document defines": leaked integration keys): defined HERE and not in report 09, whose thirteen axes ask nothing about a credential. The nearest the report has is the secret scan inside package **B11** (the customer app's CI), which is about that app's own files; A15 asks the question of the platform as a whole.

## 5. currency-context-errors

- **Asset.** Every stored amount, every amount shown, every amount charged or refunded.
- **Boundary.** The currency of the ORDER against the currency of the request, and the decimals of each currency.
- **Threat.** A riyal figure shown as a dinar, a three-decimal amount rounded to two on the way in, a refund in the wrong
  currency, a rate read for the market of the request when the order belongs to another.
- **Control.** The decimals come from the currency the row names, not from an operator's setting; a rate or a switch that
  belongs to a market is read for the market of the ORDER, through `StorefrontCurrency::withinOrder()`, and the order is
  read with the query builder because the model carries a staff scope that would hide it from a restricted employee. The
  provider money columns carry three decimals so a fils amount is not rounded away on the way in.
- **Pinned by.** `StorefrontCurrencyTest::test_a_storefront_answers_the_three_money_settings_for_its_own_currency`,
  `StorefrontCurrencyTest::test_every_storefront_reads_the_platform_settings_while_the_switch_is_off`,
  `OrderCurrencyOnEverySurfaceTest::test_a_dinar_order_keeps_the_three_decimals_of_its_currency_over_an_operator_who_set_two`,
  `FulfillmentMoneyThreeDecimalsTest::test_the_decimals_come_from_the_currency_the_money_is_in`
- **Gap.** Saving a product price from the admin while a three-decimal market is in force, and reading it back on the
  catalogue and in the cart, is proved by no test (M2-07).
- **Owner.** Engineering, with one exception the owner holds: which currency a courier settles in (E11-F02), where a mislabelled shipment is held rather than sent.
- **Risks the Discovery register already recorded.** R-011, R-012, R-013, R-014 (05 §3: a payment currency derived from a platform setting or the session with automatic conversion; zero-decimal display with client-side conversion; a money contract with neither currency nor decimals in either direction; payment logic built on two decimals with rounded amounts sent to gateways)
- **Test axis in the Discovery test strategy.** **A5** (09 §3, no automatic currency conversion, and three-decimal currencies): defined, beside package **B6** (golden tests of the existing conversion and formatting functions).

## 6. overlapping-stock-or-reservations

- **Asset.** `products.current_stock`, the variant quantities, `provider_product_mappings.provider_stock`,
  `inventory_location_balances`, `inventory_reservations`, the stock outbox.
- **Boundary.** One physical shelf against several markets and several sales channels selling from it.
- **Threat.** Two markets sell the same unit; a hold is taken and never released, so units are held for ever; the
  storefront offers more than the provider has; a stock change dies in the outbox and no quantity is ever corrected.
- **Control.** A channel order's units come off the figure the storefront is told it has, and store orders and channel
  orders both come off without either covering for the other. `monitoring:reconcile-stock` compares, read-only, every hold
  with the order that justifies it and each provider's count with what the storefront offers, and exits 1 while anything is
  unexplained.
- **Pinned by.** `SharedProviderStockTest::test_store_orders_and_channel_orders_both_come_off_and_neither_covers_for_the_other`,
  `SharedProviderStockTest::test_a_channel_order_with_an_internal_order_of_its_own_is_counted_once_not_twice`,
  `StockReconciliationTest::test_a_storefront_that_offers_more_than_the_provider_has_is_reported_with_the_units`,
  `StockReconciliationTest::test_a_hold_whose_order_is_finished_is_reported_and_a_hold_of_an_open_order_is_not`
- **Gap.** `PoolKey` carries no country, so the channel stock pools and publications are not per market (M2-08, M2-12).
  Four restock defects are pinned as current behaviour and not fixed (M2-08). `inventory_location_balances` is compared
  with nothing.
- **Owner.** Engineering, except which carrier serves which country under which contract (Q-33), which decides whose shelf is shared at all.
- **Risks the Discovery register already recorded.** R-048, R-049 (05 §3: channel stock -- the pools sum listings across accounts; stock defined in three unrelated shapes with no country)
- **Test axis in the Discovery test strategy.** **A7** (09 §3, fulfillment source fixity): defined. The channel-stock half of this class is covered by no axis of its own; A7 asks the routing and source question, not the pooling one.

## 7. theme-or-cache-leaks-between-countries

- **Asset.** Theme settings, home content, categories, campaign banners, business settings — everything cached.
- **Boundary.** The cache key: one Redis or file store serving six markets, where a key that names no market is a key they share.
- **Threat.** The first market to warm a key serves its own content to the other five, which is both a brand leak and,
  where the cached payload holds prices, a money one. It survives a deploy, because a cache does.
- **Control.** Every cache key of the theme code is either the storefront's own or DECLARED global, the declaration is
  checked against the code both ways, and no declared global key may also be written under a storefront. The Saudi
  storefront keeps the unscoped key it always had, so its cache is not cold after the deploy.
- **Pinned by.** `ThemeCacheKeysAreStorefrontAwareTest::test_every_cache_key_of_the_theme_code_is_the_storefronts_own_or_declared_global`,
  `ThemeCacheKeysAreStorefrontAwareTest::test_no_declared_global_key_is_also_written_under_a_storefront`,
  `StorefrontCacheScopeTest::test_home_categories_are_cached_under_the_storefront_that_asked_for_them`,
  `StorefrontCacheScopeTest::test_the_saudi_storefront_keeps_the_home_categories_key_it_always_had`
- **Gap.** The scan covers the theme code; a key invented outside those roots is not read. Every test run pins
  `CACHE_DRIVER=array` and `QUEUE_CONNECTION=sync`, and one class puts a SHARED store and a real worker in their place, which
  is the arrangement a leak between markets would actually happen in: `SharedStoreAndRealWorkerTest` (M2-18). It runs in one
  process and on the database store, so two workers at once and Redis itself are still asked by nobody.
- **Owner.** Engineering for the keys; the pilot server's operator for the cache store the six markets will actually share.
- **Risks the Discovery register already recorded.** R-025, R-026, R-055 (05 §3: back-end cache keys with no market or store dimension and platform-wide invalidation; the app's local stores with no store dimension; the theme's `is_active` exclusivity is global, read in 14 places)
- **Test axis in the Discovery test strategy.** **A6** (09 §3, the theme: isolation of publishing, preview and storage): defined, beside package **B9** (the theme's back-end half).

## 8. notifications-to-the-wrong-audience

- **Asset.** E-mail, SMS, WhatsApp and push messages, their sender identity, their language and their recipients.
- **Boundary.** The market of the ORDER or of the customer against the account a message leaves through and the topic it is
  published to.
- **Threat.** A Kuwaiti order's e-mail signed by the Saudi company and sent from a domain that does not belong to it; a
  marketing push reaching all six markets because the topic is platform-wide; a one-time code leaving through another
  market's gateway.
- **Control.** One account per channel per market (`notification_channel_profiles`, keyed `(channel, country)` with `''`
  for the platform-wide row), read for the market recorded on the order, including from a queued listener. Push topics are
  per market and the set of topics the code may name is a list the scan checks both ways. The accounts ship OFF
  (`GCC_NOTIFICATION_PROFILES`): with the switch off every message leaves exactly as it does today.
- **Pinned by.** `MarketMailAccountTest::test_an_email_about_a_kuwaiti_order_leaves_through_the_kuwaiti_hosts_and_from_address`,
  `MarketMailAccountTest::test_a_queued_listener_uses_the_account_of_the_market_recorded_on_the_order`,
  `MarketMailAccountTest::test_while_the_switch_is_off_a_markets_own_account_is_not_read`,
  `PushTopicNamesTest::test_the_code_names_no_topic_that_is_not_on_the_list_and_none_of_the_literal_topics_is_gone`
- **Gap.** None of the 27 `ShouldQueue` classes names a storefront of its own: a queued message is correct because the
  order it reads carries the market, not because the job does (M2-13, M2-18). A market that has stopped selling still has
  to notify the orders it already took, and that is proved for the stop path only.
- **Owner.** Engineering; the per-market topics and the separation of marketing are a decision the owner has already taken (A1-17).
- **Risks the Discovery register already recorded.** R-058 (05 §3: notifications are not isolated by market -- one platform-wide `sixvalley` topic and a platform-wide notifications table; since then each market has its own topic and a broadcast row names its markets)
- **Test axis in the Discovery test strategy.** **A10** (09 §3, notifications: isolation of sender, audience and template): defined, beside package **B10**.

## 9. mixed-webhooks-and-historical-orders

- **Asset.** Payment callbacks, carrier status callbacks, marketplace order imports, and the orders they settle — including
  orders placed before any of this existed.
- **Boundary.** The market a payment was STARTED in, carried through a callback that names no market at all.
- **Threat.** A gateway reports a payment and the order is built in the market of whoever happens to be asking; a second
  report of one payment builds a second order; a callback for an old Saudi order is read as a new market's; a market
  switched off mid-payment loses the money.
- **Control.** The settlement runs inside the market the payment was started in, and the scope that stops a second order
  is in the same path. A payment started in a storefront that was switched off since is still finished, because a customer
  who has paid is not a configuration question.
- **Pinned by.** `StorefrontPaymentCallbackTest::test_two_payments_of_two_markets_settled_one_after_the_other_each_build_their_own`,
  `StorefrontPaymentCallbackTest::test_a_second_report_of_one_payment_builds_no_second_order_even_with_a_cart_to_build_from`,
  `StorefrontPaymentCallbackTest::test_a_paid_kuwait_cart_becomes_an_order_although_the_callback_names_no_storefront`,
  `StorefrontPaymentCallbackTest::test_a_payment_started_in_a_storefront_that_was_switched_off_since_is_still_finished`
- **Gap.** A refund and a webhook replay are proved for Saudi Arabia and Kuwait only, not for all six markets (M2-11).
  Marketplace order import sits outside the sale gate, so what happens to a paused market's channel orders is an open
  owner decision (I2-09).
- **Owner.** The owner for the paused-market channel orders; engineering for the remaining four markets' callbacks.
- **Risks the Discovery register already recorded.** R-071, R-116 (05 §3: the Paymob path relies on the browser's return with no server-to-server notification; integration requests and registrations carry payment methods across markets)
- **Test axis in the Discovery test strategy.** **A11** (09 §3, the pause modes) with **A2** (09 §3, one legal entity per checkout): both defined. A11 is where an EARLIER order meets a webhook: in every pause mode the earlier order is seen, its payment webhook is processed, its refund is processed and its fulfilment webhook is processed. A2 is where one payment meets one company: a payment request belongs to one entity, and an answer that does not match the order's entity is not accepted. Report 10's package B15 is another question, Paymob from the start of a payment to the return of the browser, and this class does not wait for it.

---

## The axes this document defines

Report 09 (`audits/2026-11-12-0115-discovery-01/09-test-strategy.md`) defines axes A1 to A13 and stays as it was written: it is
a dated report, and report 10 says in as many words that 09 is not edited to add to it. A class whose axis the report has not got
finds it here instead, with the parts the report gives its own: the gap today with its evidence, then the goal, the scenarios, the
data, the kind of test and the acceptance criterion. The numbers go on from the ones already taken, and A14 is taken: it is report
10's name for the legal pages of each store.

### A15. Leaked integration keys

**The gap today:**

- No key has been rotated, and it is the owner's to order: DR-1 and DR-2 of [`DEFERRED_RISKS.md`](DEFERRED_RISKS.md).
- The scan of all three repositories reads the lines a change adds ([what a finding obliges](SECRET-SCAN-ACTION-ON-DETECTION.md)),
  so what the history held before it is the same two entries' subject and not the scan's.
- The mask over a stored value in the credential forms of the panel (`gcc.staff.credentials.masked`) ships off, for the owner to turn on.
- Whether the shared gateway and SMS rows are encrypted where they are stored is criterion `g:341`.
- What is NOT a gap any more, because this document said it was until 2026-12-22: both apps scan their own `main`. The job is
  `leak-guard`, "No secret or personal data added", at line 775 of `.github/workflows/ci.yml` in the customer app (`6fc98da3`) and
  at line 526 in the seller app (`60b3efb4`). Both ended in success on those heads on 2026-12-18 (check runs 155406060320 and
  155405764067), and in both a later step of the same job hands the scanner invented findings it must refuse.

| Part | Detail |
|---|---|
| Goal | No credential of an integration can be read by anyone but the platform: not in a repository, not in a log, not in the audit trail, not on a screen, not in an answer, and not through another company's account |
| Scenarios | (1) A change that adds a key, a token, a key file or a personal detail is refused in each of the three repositories, by the form the value takes, and is still refused when the same change takes it out again. (2) The scan names the rule and the file and never prints what it matched. (3) A connector that really sends its credential leaves none of it in the log of the call, for every channel that can store one; a channel added without a case fails. (4) No log call of the application is handed a secret, by the name of the key or of the value. (5) A one-time code reaches the message and no log. (6) A credential that changes leaves a line in the audit trail that says which one, and carries no value. (7) A stored credential is unreadable where it is stored, and no listing, screen or answer prints it. (8) One company's credential is not reachable through another company's account, nor the live one through the test one. (9) After a key is replaced the old one opens nothing and nothing else stops working |
| Data needed | Invented values in the FORM of each provider's key, put together inside the test so that the scan does not refuse the test itself; two companies with an account each at one gateway, test and live; one account of every channel that stores a secret; a throwaway repository with a few commits. Never a real key, and no real person |
| Kind of test | A CI gate on every change of the three repositories; a static census over the source; Feature tests over the real services with the outside world faked and the log read afterwards |
| Acceptance criterion (PROPOSED) | Zero credentials in the lines a change adds, in any log, in any audit line and in any answer, across every channel that stores one, with no exception that carries no reason; and scenario 9 rehearsed on a test key before any real one is replaced |

**Where each scenario is asked today:**

| Scenario | Asked by | What it still does not ask |
|---|---|---|
| 1 | `LeakGuardTest::test_a_secret_or_personal_detail_is_recognised_in_the_form_it_takes`, `LeakGuardTest::test_a_file_that_must_never_be_committed_is_refused_by_name_wherever_it_is`, `LeakGuardTest::test_a_secret_added_and_removed_again_in_the_same_change_is_still_in_the_history_and_is_reported`; the `leak-guard` job of each app | what the history held before the scan |
| 2 | `LeakGuardTest::test_a_secret_is_found_where_it_was_added_and_never_quoted`, `ActionOnSecretDetectionIsWrittenDownTest::test_the_two_apps_carry_one_scanner_and_it_still_refuses_and_stays_silent` | the second runs only where the two apps are checked out beside this repository |
| 3 | `CredentialsNeverReachTheLogTest::test_a_connection_test_writes_no_credential_into_the_log`, `CredentialsNeverReachTheLogTest::test_an_odoo_object_call_writes_no_credential_into_the_log`, `CredentialsNeverReachTheLogTest::test_every_channel_with_stored_secrets_is_covered_by_this_file`; two couriers in `TorodAdapterTest::test_logged_requests_never_contain_the_warehouse_credentials` and `M5aznAdapterTest::test_the_logged_requests_contain_no_secret` | a payment gateway's call has no case of its own here, and is held by scenario 4 alone |
| 4 | `NoLogCallCarriesASecretTest::test_no_context_key_of_any_log_call_names_a_secret`, `NoLogCallCarriesASecretTest::test_no_value_handed_to_a_log_call_names_a_secret` | a secret under a name that does not say so |
| 5 | `OtpLoggingTest::test_the_vendor_password_reset_logs_no_code`, `OtpLoggingTest::test_the_gateway_logs_neither_the_message_nor_a_code` | a sender other than the one that test drives, which is held by scenario 4 |
| 6 | `ACredentialChangeCannotHappenUntraceablyTest::test_a_gateway_credential_change_leaves_a_line_that_names_the_gateway_and_carries_no_secret`, `TheAuditTrailStoresNoCredentialTest::test_a_real_settings_write_leaves_a_line_with_no_credential_in_it`, `ChannelAccountServiceTest::test_every_change_is_audited_without_a_secret_in_the_trail` | a courier's credential has no case of its own here |
| 7 | a company's gateway account: `CompanyGatewaySecretsStayApartTest::test_a_credential_is_stored_encrypted_and_is_nowhere_in_the_clear`, `CompanyGatewaySecretsStayApartTest::test_no_surface_carries_a_credential`; a channel: `ChannelAccountServiceTest::test_credentials_are_stored_encrypted_and_never_leave_the_store`; a courier: `AdminPagesTest::test_saving_settings_keeps_credentials_write_only_and_encrypted`; the shared rows of the panel: `CredentialsAreMaskedInTheAdminFormTest::test_with_the_switch_on_a_stored_credential_is_shown_as_a_mask` | how the shared gateway and SMS rows are stored, which is `g:341` |
| 8 | `CompanyGatewaySecretsStayApartTest::test_one_companys_secret_is_not_reachable_through_another_companys_account`, `CompanyGatewaySecretsStayApartTest::test_the_test_and_the_live_credentials_of_one_market_do_not_cross` | the payment gateways only; a courier's second country is `TwoCountriesOneCarrierTest::test_a_second_country_keeps_its_own_credentials_and_the_first_is_untouched` |
| 9 | nobody | all of it: it waits for DR-1 |

### The packages report 10 proposed beside the axes

Report 10 (section 5) proposed four characterisation packages and one axis that 09 does not define. They are packages of TESTS and
no class above rests on them. They were taken under the owner's delegation (item D1 of
[`OWNER_DECISIONS_AR.md`](OWNER_DECISIONS_AR.md)), and this is where each one stands, by file:

| Package | What report 10 asks of it | Where it is today |
|---|---|---|
| B14 | golden answers of the catalogue, the categories and the search | `tests/Feature/Catalogue/SaudiCatalogueGoldenAnswersTest.php`, its answers in `tests/Fixtures/SaudiGolden/`. It did not exist until 2026-12-22 |
| B15 | Paymob from the start of a payment to the return of the browser | `tests/Feature/Payments/PaymobSaudiBaselineTest.php` |
| B16 | today's root addresses and their redirects, before a store prefix is put in front of them | `tests/Feature/Storefront/SaudiRouteSurfaceTest.php` for every address, `tests/Feature/Storefront/StorefrontSeoRedirectWebsiteTest.php` for the redirects |
| B17 | the legal pages published today | `tests/Feature/Storefront/SaudiBusinessPagesUnchangedTest.php` |
| A14 | each store has its own approved legal pages before it sells, a draft is never public, and one store's update moves no other store's page | `tests/Feature/Storefront/StorefrontLegalReadinessTest.php`, `tests/Feature/Storefront/StorefrontLegalPagesWebTest.php`, `tests/Feature/Storefront/StorefrontLegalPagesApiTest.php`. One clause is not there: a page that says whether it is for a customer or for a seller. No legal text carries an audience, in the code or in a test |

## The classes no control is pinned to

None. All nine carry at least one control with a test that fails when the control is removed — which is NOT the same as
saying the nine are closed: every one of them has a **Gap** line, and four of those gaps are the thing that would actually
go wrong first:

1. **the switch that cannot be turned off again** (class 1) — the narrowing is removed for every market at once, and
   nothing refuses it once a second market has data;
2. **no key has been rotated** (class 4), so one that leaked before the scans existed is still live;
3. **one test class out of the whole tree uses a shared cache store and a real worker** (class 7), in one process and on the
   database store: two workers at once, and Redis itself, are still asked by nobody;
4. **no queued job carries a market of its own** (class 8) — correctness rests on every job reading an order that happens
   to carry one.

## What this document is not

It is not a security review. `docs/gcc/REVIEW_GATES.md` records that no review in the register has been requested or
done, and that nobody is named for the security role. A reviewer reading this should start from the four gaps above and
from `docs/gcc/DEFERRED_RISKS.md`.
