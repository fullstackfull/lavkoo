<?php

// The country this shop is a shop of, and what is true of it. Loaded as a file because the configuration is not there yet while this one is read.
$home = require __DIR__ . '/home.php';

return [
    /*
    |--------------------------------------------------------------------------
    | Staff country scopes (GCC-14c)
    |--------------------------------------------------------------------------
    |
    | Off by default: every employee sees and changes what their role allows, in every country, exactly as before. When it is on, and only once
    | the `admin_country_scopes` table and the `products.storefront_country` column exist, an employee who has been given countries with
    | `gcc:staff-country:assign` works on the products of those countries only, in the product screens of the admin panel, and on the orders and
    | refund requests of those countries only, in the order, POS and refund screens of the admin panel. An employee with no country given stays unrestricted, and the
    | master admin is never restricted. Read docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md before turning it on.
    |
    */

    'staff' => [
        'country_scopes' => filter_var(env('GCC_STAFF_COUNTRY_SCOPES', false), FILTER_VALIDATE_BOOLEAN),

        // What turning `country_scopes` OFF AGAIN means once the panel holds more than one market's rows (M1-18).
        //
        // Off by default, and off is today's behaviour in every detail: `country_scopes` off narrows nothing, which is the right answer for
        // the platform of today -- one market, one country's rows, no column to narrow by -- and the WRONG answer after the switch has been
        // used. Every scope row that was written stops being read, and the employee who was restricted to Dubai is served Riyadh's
        // products, orders, refunds and money. So turning the switch off was never a way of stopping the feature; it was a way of handing
        // every employee every market.
        //
        // With it on, off means ONE MARKET, exactly as `storefronts.off_is_one_market` means it for the catalogue: every employee the
        // scopes could restrict works in `storefronts.default_country` and in no other market, and an employee whose rows never named that
        // market works in none -- this branch may only narrow, because a switch being turned off is not a grant. Nothing is deleted and no
        // row is rewritten, so turning `country_scopes` back on restores exactly what was granted. It is inert until the scope table and
        // the products column exist, because there is nothing to narrow by before that.
        //
        // The platform admin API is not answered from here: it is cross-country by design, reached only through its own switch, and
        // bounded by the admin's own `platform_admin_grants` row.
        'off_is_one_market' => filter_var(env('GCC_STAFF_OFF_IS_ONE_MARKET', false), FILTER_VALIDATE_BOOLEAN),

        /*
        | Letting a country row of an employee carry a ROLE of its own (GCC-14, g:254).
        |
        | Off by default: a row says WHERE an employee works and the one role on the employee says WHAT they may do, in every country of
        | theirs alike, exactly as today. A role saved on a row is then a note nobody reads, and not one extra query is made.
        |
        | With it on, and only for an employee `country_scopes` restricts (or `off_is_one_market` narrows) who holds at least one row that
        | names a role, that row ONLY TAKES AWAY. In its country the employee may do what their own role AND the role of the row both allow;
        | a row that names none is the employee's own role. So nothing written on a row can hand out a permission, and the console command
        | that writes it asks for no password because it cannot be used to widen anybody:
        |
        |   - a screen that covers several countries shows the countries whose role holds its module, and no others;
        |   - a record is judged by the role of ITS country, through the same finders the country scope uses;
        |   - a screen that belongs to no country, and a record whose country cannot be told, open only when the role of EVERY country in
        |     force holds the module. An employee whose rows have all ended keeps what they have today: their own role decides these screens,
        |     and the screens of a market stay closed to them.
        |
        | A role that is switched off, or no longer there, grants nothing in the countries whose rows name it. The master admin is never
        | restricted, by a row or by the role on it. Assign with `gcc:staff-country:assign --role=`, change or empty with
        | `gcc:staff-country:role`. To reverse, set it back to false: the rows keep their roles and stop being asked.
        */
        'country_roles' => filter_var(env('GCC_STAFF_COUNTRY_ROLES', false), FILTER_VALIDATE_BOOLEAN),

        /*
        | Asking an employee to prove who they are again before an action that changes who may do what (G-14).
        |
        | Off by default: the panel's sensitive actions are carried out on the strength of the session, exactly as they are today. With it
        | on, a request that adds, rewrites or switches off an employee, that adds, rewrites, switches off or deletes a role, or that empties
        | a table from the database settings screen, is refused unless the employee has typed their OWN password within the last
        | `step_up.minutes`. The password is sent with the action itself in `step_up_password`; proving it stamps the session, so a run of
        | actions inside the window asks once. Nothing else about the panel changes, and no screen asks for the field while the switch is off.
        |
        | `minutes` is how long one proof lasts. Ten is the figure the card names. A value below one is read as one: a window of zero would
        | ask for the password on every request, including the second half of a two-request action, which is not a security property but a
        | way of making the screen unusable.
        */
        /*
        | Putting the panel's own MONEY actions inside the employee's country scope (G-14, second criterion).
        |
        | Off by default: a seller's withdrawal is approved, its screen is opened and a customer's wallet is credited by hand on the
        | strength of the module permission alone, exactly as today -- the rules of those three actions stay `none` and not one extra
        | query is made.
        |
        | With it on, and only for an employee the country scopes restrict:
        |
        |   - a seller's withdrawal request may be opened and decided only when the shop's market is one of the employee's. Which market a
        |     shop's money belongs to is `SellerMarketScope`'s rule, read and not restated; while the seller market grants are off -- every
        |     installation today -- a shop's money is the DEFAULT storefront's, so a one-market platform keeps working;
        |   - a rider's withdrawal request, and a hand-over of the cash a rider holds, belong to the market whose currency they name: the lists,
        |     the export, the screens and the decision answer the employee of that market, and where two markets share a currency, the
        |     employee who has every one of them. A request that names no currency belongs to no market and is refused, which is every one
        |     filed while `gcc.couriers.cash_is_kept_per_currency` is off;
        |   - the list and the export of the sellers' withdrawal requests hold the requests the employee may decide;
        |   - the rules of a wallet bonus are refused: a bonus is one rule for every market's customers;
        |   - a hand-made wallet credit is refused. `users.wallet_balance` is ONE global balance and a customer belongs to no market in this
        |     schema, so there is no market such a credit could be checked against, and a platform-wide money write is not an act of one
        |     market. The per-market accounts of GCC-15 are what would change that answer, and they are dormant.
        |
        | An employee the scopes do not restrict is unaffected either way, which is every employee while `country_scopes` is off.
        */
        'money_actions' => [
            'scoped' => filter_var(env('GCC_STAFF_MONEY_ACTIONS_SCOPED', false), FILTER_VALIDATE_BOOLEAN),
        ],

        /*
        | Putting the payment-GATEWAY SETTINGS screens inside the employee's country scope (D2-08), and with them every other screen that
        | holds ONE set of credentials for the whole installation: the SMS providers, Zender, the mail servers, Firebase, the social
        | sign-ins, the file storage, the map key, the AI provider and the Meta app.
        |
        | Off by default: they, the shared gateway page, the offline payment methods and the MTN Cash terminal actions are reached on the
        | strength of the `3rd_party_setup` module alone, exactly as today -- every action's rule reads `none` and not one extra query is
        | made.
        |
        | With it on, an employee the country scopes restrict is answered like for a page that does not exist. Not narrowed: REFUSED,
        | because a gateway's configuration is one row of `addon_settings` for the whole installation -- its secret key, its integration
        | id, its HMAC, its live-or-test mode -- and `payment_gateway_accounts` does not replace it while that feature ships off with an
        | empty table and one gateway in its list. So a write here is a write to every market's merchant account at once, and its
        | gentlest form (pointing a gateway at the sandbox, switching it off) stops the shop taking money in countries that employee has
        | no standing in. A read is no better: the screens print the secret key and the webhook secret.
        |
        | What an employee of a country does reach is that country's own gateway ACCOUNT. An account belongs to the company of its country
        | (docs/gcc/DECISIONS.md), so the page of the companies' accounts is judged row by row, by the account's country and its company --
        | whatever this switch says, because that page has no older behaviour to keep. The refusal here is about the settings that are
        | shared by every market, and it is the one the MyFatoorah settings screen (`StaffIntegrationRoutes`) and a hand-made wallet
        | credit (`StaffOrderRoutes`) already get.
        |
        | An employee the scopes do not restrict is unaffected either way, which is every employee while `country_scopes` is off.
        */
        'gateway_settings' => [
            'scoped' => filter_var(env('GCC_STAFF_GATEWAY_SETTINGS_SCOPED', false), FILTER_VALIDATE_BOOLEAN),
        ],

        'step_up' => [
            'enabled' => filter_var(env('GCC_ADMIN_STEP_UP', false), FILTER_VALIDATE_BOOLEAN),
            'minutes' => (int) env('GCC_ADMIN_STEP_UP_MINUTES', 10),
            'attempts_per_minute' => (int) env('GCC_ADMIN_STEP_UP_ATTEMPTS_PER_MINUTE', 5),
        ],

        /*
        | A second factor for whoever holds the panel's highest role: the first administrator, and any account with the master role.
        |
        | Off by default, and off is today's sign-in, a password alone. With it on such an account signs in with a code beside its password, "remember me"
        | does nothing for it, and a session of it that was opened without a code is ended at its next request. Every other employee signs in as before.
        |
        | The factor is the one the platform app asks of the same person, and it is made on the server: `gcc:platform-admin:grant`, then
        | `gcc:platform-admin:mfa:enroll` and `gcc:platform-admin:mfa:confirm`. ENROL FIRST. With this on, an account of that role without a confirmed factor
        | cannot sign in, and the way back is on the server too: those commands, or this switch. `gcc:platform-admin:mfa:status` names whoever would be left out.
        */
        'second_factor' => [
            'enabled' => filter_var(env('GCC_ADMIN_SECOND_FACTOR', false), FILTER_VALIDATE_BOOLEAN),
        ],

        /*
        | How long, in hours, a change that waits for a second person waits, and how long that person's answer counts once it is given (G-14).
        |
        | WHICH actions wait is not decided here: it is the shop's own policy, on the operating-rules page under `second_approver`, with a
        | switch for each action and an amount for each currency, all of them off as shipped. While they are off this number is not read.
        |
        | A request nobody answered in this time, or an approval nobody used in it, counts for nothing: the change is asked for again and a
        | second person answers again. Anything under one hour is read as one hour. A shorter time forgets an unused approval sooner; the
        | default, a day, is one working day of the person who has to answer.
        */
        'second_approver' => [
            'hours' => (int) env('GCC_ADMIN_SECOND_APPROVER_HOURS', 24),
        ],

        /*
        | Recording an action that changes who may do what, and REFUSING to carry it out when the line cannot be written (G-14).
        |
        | Off by default: adding, rewriting or switching off an employee, adding, rewriting, switching off or deleting a role, and EMPTYING A
        | TABLE from the database screen, write no audit line at all today, which is what the platform does and what this leaves alone while
        | the switch is off -- not one query goes near the trail, and no transaction is opened.
        |
        | With it on, each of those actions and its line are one transaction, and the line is written through `recordOrFail()`: a trail that
        | could not be written takes the change back with it. That is the deliberate choice of this switch and the reason it is a switch.
        |
        | Emptying a table is the one of them the trail said NOTHING about rather than saying it unreliably: the rows go through
        | `DB::table()->delete()`, which raises no model event, so there was no line, no actor and no count of what was destroyed. Its line
        | carries the rows each table held before and after, and it is the first of these actions a RESTRICTED employee can reach (the
        | screen is behind `module:system_settings`, not behind a master account), so the asker's country scope on the line is that
        | employee's countries rather than `unrestricted`.
        | `record()` swallows a failure because a missing note is better than a rolled-back payout; here the reverse holds -- a permission
        | change nobody can trace is worse than a permission change that did not happen.
        |
        | It needs `audit_logs`, which `2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns` creates. On a host that
        | has not run it, every one of these actions would be refused, which is the second reason this ships off.
        */
        /*
        | And the same question for a MONEY action -- a refund settled by an administrator, and the seller earnings, commission reversal,
        | wallet credit and loyalty points that go with it (G-14).
        |
        | The LINE is not behind this switch and is written whatever it says: before round 15 a refund decision wrote NO audit line at all --
        | `RefundRequest` is not in the trail's subject map and the screen called nothing -- so an administrator could hand back a customer's
        | money and leave the trail silent. A line written through `record()` cannot fail the refund, so there is nothing to switch off.
        |
        | What this switch decides is the REFUSAL, and that is a policy rather than a defect: with it ON, the refund and its line are one
        | transaction and a line that cannot be written takes the refund back with it. Off, as it ships, a line that fails is a missing note,
        | which is the trade `AuditLogger::record()` was written for and the one every host keeps until somebody decides otherwise.
        */
        'sensitive_actions' => [
            'recorded' => filter_var(env('GCC_ADMIN_SENSITIVE_ACTION_AUDIT', false), FILTER_VALIDATE_BOOLEAN),
            'money_required' => filter_var(env('GCC_ADMIN_MONEY_ACTION_AUDIT_REQUIRED', false), FILTER_VALIDATE_BOOLEAN),
        ],

        /*
        | Showing a stored credential back to the panel as a MASK rather than as itself (G-16).
        |
        | The payment-gateway and SMS screens render every value of `addon_settings.live_values` into an input, so on a live installation
        | the API keys, secrets and auth tokens of every configured gateway are in the HTML of one panel page: in the page source, in a
        | screenshot, in whatever the browser cached, and readable by any employee whose role reaches the third-party module.
        |
        | Off by default: every field shows exactly what it shows today, and the save path hands the submitted set straight back, key for
        | key. With it on, a value whose key name says it is a credential is shown as asterisks, and a field that comes BACK as those
        | asterisks is put back from the stored row -- which is the half that makes the mask safe, because both screens write the whole
        | submitted set into `live_values` and `test_values`, so masking alone would replace every secret the first time anybody pressed
        | Save. A credential the row does not hold is restored as empty and never as the mask.
        |
        | This is about the PAGE. What the values are at rest is the switch below it, and either works without the other.
        |
        | The rule for what is a credential is a name rule and it is deliberately the permissive way round
        | (App\Services\Settings\MaskedCredentials): an unknown gateway's secret is masked, and only a name that is plainly not a secret
        | -- a gateway title, a publishable key, an identifier a support call quotes -- is shown.
        |
        | ENCRYPTING THE SAME VALUES AT REST in `addon_settings` (G-16), the second switch of this group.
        |
        | Off by default: a save stores exactly the text it stores today. With it on, a save encrypts the values that rule calls credentials,
        | one by one inside the stored set, and leaves the mode, the title and the rest of the set readable
        | (App\Services\Settings\StoredCredentials). Every writer of the two columns goes through it: both forms, the SMS request, the access
        | key the 019 provider renews by itself, and the software update. The MyFatoorah row is not touched by any of this: it has its own
        | writer, which has always encrypted it.
        |
        | READING asks no switch. Every reader accepts a plain credential and an encrypted one, so turning this on changes nothing until a form
        | is saved, and turning it off again strands nothing. A credential that will not open is an EMPTY one to its gateway, with a warning in
        | the log that names the gateway and the field and never the value.
        |
        | The rows an installation already holds are converted by `php artisan gcc:gateway-credentials:convert encrypt`, which only reports
        | until it is given `--apply`. That is an operator's step, in this order: a backup of `addon_settings`; the application-key check of
        | docs/gcc/SERVER_PREFLIGHT.md section E (DR-2); the report; the same command with `--apply`.
        |
        | A save is stored as it is today, with a warning in the log that says why, and the command refuses to encrypt, while
        |   - `APP_KEY` is the example key published in .env.example. It protects nothing, and replacing it afterwards -- which is the right
        |     thing to do with it -- would make every credential encrypted with it unreadable; or
        |   - the paid Gateways add-on is published. It reads the two columns with code of its own, which knows only plain values.
        |
        | To reverse it: turn this off and run the command with `decrypt --apply`, which puts every credential back in plain text. Do that
        | BEFORE publishing the add-on, and before replacing the application key unless the old one stays in APP_PREVIOUS_KEYS.
        */
        'credentials' => [
            'masked' => filter_var(env('GCC_ADMIN_CREDENTIALS_MASKED', false), FILTER_VALIDATE_BOOLEAN),
            'encrypted' => filter_var(env('GCC_ADMIN_CREDENTIALS_ENCRYPTED', false), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Seller settlements
    |--------------------------------------------------------------------------
    |
    | How a settlement is drawn from a seller's ledger (E-17).
    |
    */

    'settlements' => [
        // Off by default, and off means the platform of today: a settlement adds every entry of a seller that is waiting, whatever currency each one names, takes the label
        // of its first entry, and the screens print every amount as the platform's money. That is right only while every amount on the seller ledger is in the store's base
        // currency, which is what every writer of the ledger writes today (VendorLedger::record). It is also why the label of an entry is not trusted to split money while this
        // is off: the ledger once stamped the visitor's display currency on entries whose amount was in the base currency (VendorLedger::baseCurrency), so an installation may
        // hold entries whose label is not the currency of their amount. When it is on, the label is the currency: a settlement is drawn in one currency, entries of another are
        // left for a settlement of their own, an entry that names none is read as the base currency, and the screens print each settlement in its own currency
        // (App\Services\Marketplace\SettlementEngine). It has to be on before any market writes ledger entries in a currency of its own. Before turning it on: check the labels
        // of the entries still waiting against the above, and make sure `opening_balance` and `closing_balance` of `vendor_settlements` accept NULL, because a settlement of a
        // ledger that mixes currencies records neither and the engine refuses to draw on a table that cannot say so. That table has no migration in this repository, so neither
        // can be checked from the code; `php artisan marketplace:settle --dry-run` reports the second.
        'one_currency' => filter_var(env('GCC_SETTLEMENT_ONE_CURRENCY', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Country-scoped SKU and barcode (GCC-14b)
    |--------------------------------------------------------------------------
    |
    | Off by default: a product code and a barcode stay unique across the whole table, exactly as before. When it is on, and only once the products
    | table has its `storefront_country` column, the same code or barcode may exist in two countries and never twice in one. The gates, the lookups
    | and the importers read the answer from App\Services\Catalog\ProductCodeScope. Read docs/gcc/GCC-14B-COUNTRY-SCOPED-CODES.md and run
    | `php artisan gcc:catalog:code-readiness` before turning it on.
    |
    */

    'catalog' => [
        'country_scoped_codes' => filter_var(env('GCC_COUNTRY_SCOPED_CODES', false), FILTER_VALIDATE_BOOLEAN),

        // What turning `country_scoped_codes` OFF AGAIN means once two countries share a code (M1-18).
        //
        // Off by default, and off is today's behaviour in every detail. The runbook of GCC-14b has to say "never switch the codes switch
        // off once two countries share a code", because off means a code names one product across the whole table again: a till that scans
        // a box in Riyadh is answered the Dubai product that carries the same code, and the answer is a product the operator may not even
        // sell. A switch somebody is told never to use is not a switch.
        //
        // With it on, off means ONE MARKET: a scan is answered from `storefronts.default_country`'s products alone, so the market that was
        // added cannot answer a scan of the market that remains. The SHAPE of the answer stays what off gives -- a code and never a
        // barcode, one product and never an ambiguity list, no country tag on any row and no country column in any picker -- because this
        // is a kill switch for the exposure and not a way of half-enabling the feature.
        //
        // Uniqueness is deliberately NOT narrowed by it: with the feature off a code is taken when any country holds it, and refusing a
        // code that is free is safe where accepting one that is held is not. It is inert before the products column exists.
        'off_is_one_market' => filter_var(env('GCC_CATALOG_OFF_IS_ONE_MARKET', false), FILTER_VALIDATE_BOOLEAN),

        // The option values an attribute is normally offered with, recorded once instead of typed again per product (B-18).
        //
        // Off by default, and off is today's behaviour exactly: the product forms show the free-text tags field they show now and nothing
        // reads `attribute_option_values`. On, with values recorded, the same field is OFFERED those values beside it -- a suggestion and
        // never a restriction, because a value that is not on the list must still be typeable. No product, variation, SKU or filter
        // changes in either state, and it is inert before the table exists.
        'option_values' => [
            'enabled' => filter_var(env('GCC_CATALOG_OPTION_VALUES', false), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | GCC storefronts
    |--------------------------------------------------------------------------
    |
    | Which storefront a request belongs to, across the six GCC markets. Switched off by default: while `enabled` is false,
    | every request resolves to `default_country`, the Saudi storefront the platform runs today. Even when it is on, a country
    | serves a storefront only while its `active` key is true, and the default country must stay active.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Seller and seller staff market scopes
    |--------------------------------------------------------------------------
    |
    | The markets a seller account, or one of its staff, may work in (K-09). Off by default, and it acts as off until the grant
    | table exists: nothing is read then, and every seller endpoint answers what it has always answered. A principal with no
    | grant row is unrestricted, so turning it on changes nothing until a market is granted.
    |
    | The grant lives in the table and nowhere else. A market a request names is a request, never a grant: it is checked against
    | the rows and refused when they do not hold it. The only way to widen a grant is to change the grant.
    |
    */

    'seller' => [
        'market_scopes' => filter_var(env('GCC_SELLER_MARKET_SCOPES', false), FILTER_VALIDATE_BOOLEAN),

        // What turning `market_scopes` OFF AGAIN means once a shop has been granted one market and not another (M1-18).
        //
        // Off by default, and off is today's behaviour in every detail: `market_scopes` off reads no grant row at all, which is the right
        // answer for the platform of today -- one market, every seller in it -- and the WRONG answer after the switch has been used. Every
        // row that was written stops being read, so the shop that was granted Dubai alone reads every market's products, orders, stock and
        // money again, and the one person who was held to one market is handed all six. Turning the switch off was never a way of stopping
        // the feature; it was a way of handing every shop every market.
        //
        // With it on, off means ONE MARKET: a seller principal the grants could restrict works in `storefronts.default_country` and in no
        // other, and a principal whose rows never named that market works in NONE -- this branch may only narrow, because a switch being
        // turned off is not a grant. Nothing is deleted and no grant row is rewritten, so turning `market_scopes` back on restores exactly
        // what was granted. It is inert until the grant table exists, so a platform that never ran the K-09 migration is untouched
        // whatever this says.
        //
        // The same shape as `gcc.staff.off_is_one_market` and `gcc.catalog.off_is_one_market`, and read only by
        // App\Services\Marketplace\SellerMarketScope.
        'off_is_one_market' => filter_var(env('GCC_SELLER_OFF_IS_ONE_MARKET', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a seller API request works out which market it is in, so the app can be told that market's money and country
        // (K-17.0, K-17.2). Off by default, and off means the seller app is answered the platform's own configuration, which is what
        // every installed build already reads from `GET api/v1/config`. It narrows no query and hides no row: the seller API stays
        // cross-country, and no route of it binds a storefront context. See {@see \App\Services\Marketplace\SellerStorefront}.
        'storefront_on_v3' => filter_var(env('GCC_SELLER_STOREFRONT_ON_V3', false), FILTER_VALIDATE_BOOLEAN),

        // Whether the revenue figures a seller is shown say which currency they are in (E-18).
        //
        // Off by default, and off is today's platform in every detail: the seller dashboard's "revenue this month", Seller Home's sales and
        // average-order KPIs, its trend line and its top-products list, and the daily briefing's revenue are each ONE number summed over
        // every order of the window whatever currency the order was taken in, with no currency anywhere in the figure and the store's own
        // currency printed beside it. No query is narrowed, no statement changes and no key is added to any answer while this is off --
        // `App\Services\Marketplace\SellerRevenueCurrency::isEnabled()` reads this before it asks the database anything, which is what
        // SellerRevenueDormancyPinTest measures.
        //
        // With it on, a figure carries its currency and the sum across currencies is withheld rather than printed: a seller whose window
        // holds one currency reads the figure that was always right with `currency_code` beside it, and a seller whose window holds two
        // reads no combined figure at all, each currency's own real figure, and `revenue_refused_because` saying why -- the same refusal, in
        // the same words, that {@see \App\Services\Marketplace\SellerMarketTotals} already gives the payout screen, the ledger statement,
        // the stock value, the two seller reports, the reconciliation and the seller analytics summary. The comparison against the previous
        // period is withheld on the same rule: a percentage between a riyal figure and a dirham figure is not a percentage. Counts, units
        // and rates are untouched, because a unit sold in Riyadh and a unit sold in Dubai are two units.
        //
        // **Saudi behaviour is unchanged either way.** A seller trading in one market -- which is every seller today, and every seller of
        // the Saudi storefront after the other five open -- has one currency in every window, so the figure, the comparison and the trend
        // are what they have always been; only the currency's code is added beside them. It is also inert until the orders table has its
        // `currency_code` column, so an installation that has not run the GCC-05 snapshot migration is untouched whatever this says.
        //
        // What it does NOT do: it converts nothing. There is no exchange rate anywhere in it, because turning two currencies into one
        // figure is a financial decision the owner has not made. Nor does it touch the running `revenue` already accumulated with no
        // currency key in `analytics_sessions`, `analytics_visitors` and `analytics_campaigns`; that is the owner's and is written up in
        // docs/gcc/SELLER-REVENUE-ACROSS-CURRENCIES.md.
        'revenue_by_currency' => filter_var(env('GCC_SELLER_REVENUE_BY_CURRENCY', false), FILTER_VALIDATE_BOOLEAN),

        // Whether every person of a shop -- its owner and each staff member -- is alerted on phones and browsers of their own (K-17).
        //
        // Off by default, and off is today's platform in every detail: a shop has the one phone and the one browser its own row names
        // (`sellers.cm_firebase_token`, `cm_firebase_token_web`), only the owner may register them, and a staff member who tries is refused. No
        // push and no query differs, because `App\Services\Marketplace\SellerDevices::isOn()` reads this before it asks the database anything.
        // The same holds with it on before the migration of `seller_devices` has run, except that this one question is then asked.
        //
        // With it on, the seller app and the vendor panel register the device in the hand of WHOEVER is signed in, on a row of its own, and a push
        // goes to the devices of the people who may read what it is about: `App\Services\Notification\SellerPhones` asks each person's role and
        // markets as the push is written. So a member who was switched off, a role that was narrowed and a market that was taken away each silence
        // a phone at once. That holds for the owner too: a shop that is no longer approved, and a market its grant does not hold, ring nobody.
        // Order, chat, product and payout alerts, which reach the phone of the shop's row alone today, then reach the owner's browser as well, and
        // a request to restock a product is told to the shop for the first time.
        //
        // Setting it back to `false` reverses it at once: the shop's row still names the owner's phone, because it goes on being written and is
        // never emptied. The rows of the others stay where they are and are not read. Whoever signs out while it is off is not noticed, so empty
        // `seller_devices` before turning it on again: every phone registers itself the next time its app is opened.
        'staff_phones' => filter_var(env('GCC_SELLER_STAFF_PHONES', false), FILTER_VALIDATE_BOOLEAN),

        // Whether the account a shop is paid into, and a paper it proves itself with, may name the one market they are for (K-V2).
        //
        // Off by default, and off is today's platform in every detail: a shop has one account in use, one standing, and one waiting time after a
        // change of account, for all it sells anywhere. No query differs, no answer carries a new key, and the column the migration adds is told to
        // nobody. The same holds with it on before that migration has run.
        //
        // With it on, an account or a paper may be filed under one country. A payout of a country's company is sent to that country's account in use,
        // else to the one that names no country, else to the bank details on the shop's own record; it is held up by a change of THAT account or of
        // the shop's general one, and judged by the papers of that country and those that name none. The payout keeps the account as it stood when it
        // was asked for, and the screen it is paid from shows it. A row that names a country is not there for a person of the shop who does not hold
        // it. Whoever holds a country may look after what names it; the general account, the team and closing the shop stay with whoever holds every
        // market, in the seller app as before and in the browser, which asked nobody, from now on.
        //
        // What says whose money a payout is, is the company of the balance it is drawn from, so a shop of two markets needs `ledgers.keyed_by_entity_and_currency`
        // for its payouts to be told apart. Without it such a shop's payout names no country and goes to the general account, as it does today.
        //
        // Setting it back to `false` reverses it at once, and the rows that name a country are read as every market's again: look at which account
        // is marked as the one in use before you do, because a shop may then have one of each country.
        'accounts_per_market' => filter_var(env('GCC_SELLER_ACCOUNTS_PER_MARKET', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a shop may write off a till sale its app could not send (K-06/K-12).
        //
        // Off by default: the app keeps a sale that has waited two days, nobody can remove it, and no role shows a new permission. With it on, the
        // owner, and whoever the owner gives `unsent_sales.write_off` in the market of the sale, removes it with a reason; the server writes down who,
        // and refuses the sale if it is sent afterwards. Turning it off again leaves the sales already written off as they are.
        'unsent_sales_can_be_written_off' => filter_var(env('GCC_SELLER_UNSENT_SALES_CAN_BE_WRITTEN_OFF', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a shop's coupon screens hold only the coupons it made and pays for, with the platform's apart from them, to be read.
        //
        // Off by default, and off both the panel and the seller app list the platform's coupons for every shop among the shop's own, one shop
        // may delete a coupon an administrator sent to all of them, and the panel edits a coupon the platform pays for. On, one rule answers
        // both ({@see \App\Services\Coupon\CouponsOfAShop}), and the app is answered the platform's under a key of their own: a build that
        // does not know the key shows its shop no platform coupon at all, so release the new one first. `false` gives today's lists back.
        'sees_only_its_own_coupons' => filter_var(env('GCC_SELLER_OWN_COUPONS_ONLY', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a seller's customer lookups answer only with the customers that shop has SERVED or ADDED (A2-10).
        //
        // Off by default, and off is today's platform exactly: the order filter, the review filter, the coupon picker, the transaction
        // report, the chat and the till each read the whole `users` table, so three letters typed into any of them returns the name,
        // telephone number and e-mail address of every customer the platform has -- after the six markets open, five other countries'
        // customers included.
        //
        // With it on, each of those is narrowed to the customers who have an order of their own with this shop or whose account this shop
        // opened ({@see \App\Services\Marketplace\CustomersASellerMayServe}), and an id outside them is answered as an id nobody has. A chat
        // may also go on with a customer who wrote to the shop, and a till finds one person more: the customer at the counter who says the
        // WHOLE of their number, under a masked name and nothing else until the first sale ({@see \App\Services\Pos\TillCustomers}). It is a
        // switch rather than a fix because it TAKES SOMETHING AWAY that the screens have always given: a shop no longer reads the customers
        // of the shops beside it. Setting it back to `false` gives all of that back at once.
        //
        // The seller apps' answers and every search of a shop's own orders follow it too: a GUEST's order holds a guest's id, which is also
        // the id of some registered customer, and with it on that customer neither stands beside the order nor finds it.
        //
        // The shop that opens an account is recorded in `users.added_by_seller_id` whatever this says, so that on the day it is turned on a
        // shop is not cut off from the customers it has added since the column exists. The accounts opened before that carry no shop, and are
        // served by it once they have an order there or say their number at its till.
        //
        // It narrows WHICH customers and never which fields. What one row says is `PosCustomerResource`'s, and that is not switched.
        'customers_served_only' => filter_var(env('GCC_SELLER_CUSTOMERS_SERVED_ONLY', false), FILTER_VALIDATE_BOOLEAN),

        // Whether the platform's own decision is ALSO needed before a member of a shop's team may carry out one of three delegated tasks --
        // `payouts.request`, `promotions.manage`, `staff.manage` (GCC-20 level 2, L2-6).
        //
        // **Off by default, and off is today's platform in every detail.** A staff member may do exactly what the role their owner gave them lists,
        // on the web panel and through the seller app alike; not one query goes near `platform_seller_task_approvals`, because
        // `App\Services\Marketplace\SellerPermissionService` reads this switch before it asks anything else -- which is what
        // DailyOperationsSellerTaskApprovalsTest measures, byte for byte, against the behaviour before the table existed.
        //
        // With it on, the shop's own permission becomes NECESSARY AND NO LONGER SUFFICIENT for those three: a staff member whose role lists
        // `payouts.request` reaches it only while the platform has also recorded an approval for that shop and that task. It is a REQUIREMENT ADDED
        // and never a grant -- there is no row of that table, and no value of this switch, that gives a staff member a task their own role does not
        // list, and the shop's OWNER is not touched at all, because an owner is not a delegate and is answered before any permission is read.
        //
        // **With it on, silence refuses.** A task with no decision recorded is not approved, so turning this on before any decision has been taken
        // takes those three tasks off every shop's team until an operator decides. That is the deliberate choice of this switch, and the reason it is
        // a switch: a requirement that failed open would be a screen that looks like a gate and refuses nothing. It is inert until the table exists,
        // so a host serving before the L2-6 migration is untouched whatever this says.
        'task_approvals' => filter_var(env('GCC_SELLER_TASK_APPROVALS', false), FILTER_VALIDATE_BOOLEAN),
    ],

    // Selling in more than one country, decided in the panel (Storefronts) and not by a deploy: App\Services\Storefront\MultiCountryMode.
    'multi_country' => [
        // What that one decision turns on where the server left it off. Every one of them answers for the other countries alone: the shop's own goes on with its prices,
        // its addresses, its theme and its ways to pay. The scopes of employees and of sellers are not among them, because an employee nobody gave a country to would be
        // locked out by the decision of another person; they are turned on by the server once the countries have been given out.
        'turns_on' => [
            'gcc.storefronts.enabled',
            'gcc.storefronts.register.enabled',
            'gcc.storefronts.lifecycle.opens_a_market',
            'gcc.storefronts.paths.enabled',
            'gcc.storefronts.currency.enabled',
            'gcc.storefronts.legal_entities.enabled',
            'gcc.storefronts.themes.enabled',
            'gcc.storefronts.payment_methods.enabled',
        ],
        // Filled when the application boots with those of them that the panel turned on, so that they can be put back. Not a value to write here.
        'turned_on' => [],
    ],

    'storefronts' => [
        'enabled' => filter_var(env('GCC_STOREFRONTS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

        // What turning `enabled` OFF AGAIN means once a second market's products are in the table (M1-18).
        //
        // Off by default, and off is today's behaviour in every detail: `enabled` off narrows nothing, which is the right answer for the
        // platform of today -- one market, one country's products, no column to narrow by -- and the WRONG answer after the switch has been
        // used. A second market's rows are then in `products`, nothing is narrowed any more, and the visitor of the one remaining
        // storefront is shown them. So turning the switch off was never a way of stopping a market; it was a way of merging six markets
        // into one catalogue, which is why the runbook had to say "deactivate the country instead, never turn the flag off". A switch
        // somebody is told not to use is not a switch, and StorefrontKillSwitchTest pinned exactly that.
        //
        // With it on, off means ONE MARKET: a storefront request falls back to `default_country`'s catalogue and the rows of the markets
        // that were added stay out of it until `enabled` is turned on again. Nothing is deleted. The panels, the seller APIs, the
        // webhooks, the platform admin API and the queues are cross-country by design and are answered exactly as before. It is inert
        // before the products migration has run, because there is then no column and so no second market's row to keep out.
        'off_is_one_market' => filter_var(env('GCC_STOREFRONTS_OFF_IS_ONE_MARKET', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a market's shop front shows the support telephone an operator wrote for that market (`platform_market_settings`), in place of the one
        // number of the platform's settings. A market nobody wrote one for goes on showing the platform's, whatever this says.
        'own_support_telephone' => filter_var(env('GCC_STOREFRONTS_OWN_SUPPORT_TELEPHONE', false), FILTER_VALIDATE_BOOLEAN),

        // The market the platform STARTED in: every row that names no market is this one's. It is not the way to choose which market a visitor
        // is served first. That is `landing_country` below, moved from the panel (Storefronts > make this the default) to any market that may
        // sell, recorded and audited, with no deploy, and it moves no order, balance, invoice, customer, warehouse or setting with it.
        'default_country' => env('GCC_DEFAULT_COUNTRY', $home['country']),

        // Filled when the application boots, from the decision recorded in the panel ({@see App\Services\Storefront\StorefrontDefault}). Null: nobody
        // moved it, so the market above is served first. Not an environment value, so that a move always leaves its audit line.
        'landing_country' => null,

        // `timezone` is the market's own clock, for the times an operator of that market TYPES (F-08). `config/app.php` sets one zone for
        // the whole platform, that of the shop's own country or the one chosen in the panel, so "publish at nine" entered on the Emirati
        // screen meant nine o'clock where the platform is. The stored moment stays absolute and in the platform's zone, as every other
        // timestamp of this database is; what the market's zone decides is how the operator's wall clock is read and written back to them.
        // The six are the GCC's, none of which observes daylight saving, so no market's schedule moves twice a year.
        //
        // A key of this map is a STOREFRONT, which is not its country (docs/gcc/DECISIONS.md: Country, Storefront and Legal Entity are three things). An entry
        // may name the `country` it stands in, and no entry does: absent, the key is the country, which is what each of the six is. A second shop in a country
        // is an entry of its own that names that country, under a two-letter code ISO 3166-1 leaves to its users (XA to XZ), so its key fits every column,
        // header and path that holds one today:
        //
        //     'XA' => ['path' => 'sa-wholesale', 'currency' => 'SAR', 'active' => false, 'country' => 'SA', 'name' => '...', 'timezone' => 'Asia/Riyadh'],
        //
        // It then has a catalogue, prices, stock, a theme, carts, a cache, a path and orders of its own, and shares what belongs to the country: its addresses,
        // its selling company, its tax setup, its gateways, its phone and postal rules, its employees and a customer's one wallet there. Which reader decides by
        // which is registered in tests/Unit/Architecture/EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest.php. The named country must be an entry of
        // its own here that trades in the same currency, and the default storefront is always a country's own shop; anything else is read as if `country` were
        // absent, and such a shop stays unable to sell. To take a second shop back, pause it, then set `active` to false: its rows keep its key.
        'countries' => [
            // A shop of a country that is not one of the six has its own entry before them; one of the six is only open where it is the shop's own.
            $home['country'] => ['path' => $home['path'], 'currency' => $home['currency'], 'active' => true, 'name' => $home['name'], 'timezone' => $home['timezone']],
        ] + [
            'SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => false, 'name' => 'Saudi Arabia', 'timezone' => 'Asia/Riyadh'],
            'AE' => ['path' => 'ae', 'currency' => 'AED', 'active' => false, 'name' => 'United Arab Emirates', 'timezone' => 'Asia/Dubai'],
            'KW' => ['path' => 'kw', 'currency' => 'KWD', 'active' => false, 'name' => 'Kuwait', 'timezone' => 'Asia/Kuwait'],
            'QA' => ['path' => 'qa', 'currency' => 'QAR', 'active' => false, 'name' => 'Qatar', 'timezone' => 'Asia/Qatar'],
            'BH' => ['path' => 'bh', 'currency' => 'BHD', 'active' => false, 'name' => 'Bahrain', 'timezone' => 'Asia/Bahrain'],
            'OM' => ['path' => 'om', 'currency' => 'OMR', 'active' => false, 'name' => 'Oman', 'timezone' => 'Asia/Muscat'],
        ],

        'register' => [
            // Whether the markets of the register (the `markets` table, kept in the panel under Storefronts) join the ones above. Off by default, and off is the platform
            // of today: not one query is made and this file is the whole answer. On, its rows are laid into the keys of this file when the application boots, so every
            // reader goes on reading the same key (App\Services\Markets\MarketRegister). A market of this file keeps its code, country, path, currency, decimals and
            // dialling code whatever a row says; a market that is only in the register always starts with `active` false and is opened by its lifecycle alone, for which
            // `lifecycle.opens_a_market` below has to be on. The way there and the way back are written in docs/gcc/DYNAMIC-MARKETS.md.
            'enabled' => filter_var(env('GCC_DYNAMIC_MARKETS', false), FILTER_VALIDATE_BOOLEAN),
        ],

        'paths' => [
            // Off by default: the web routes answer at the root only, as today, and a country path answers 404. When it is on, a request under an ACTIVE market's path
            // (`/kw/shop-cart`) is served by the same route as `/shop-cart`, as that market: the segment is taken off before routing, so there is one route table and one
            // set of route names, and the paths the application generates while serving such a request are given the market back, so a link on a Kuwaiti page stays
            // Kuwaiti. The default storefront keeps its bare addresses -- `/sa/...` is served, nothing generates it -- and the panel, the API and the dev paths are never
            // given a market (App\Services\Storefront\StorefrontPathPrefix). An inactive market's path answers 404, as it does now.
            'enabled' => filter_var(env('GCC_STOREFRONT_PATHS', false), FILTER_VALIDATE_BOOLEAN),
        ],

        'auctions' => [
            // The countries whose shoppers are offered auctions, by their codes and separated by commas (B-02). Empty, or naming no country of the list
            // above, means the default storefront's country alone: the Auction add-on's products name no country and its commission is counted in one
            // currency. Elsewhere the header, the home page, the profile and the app's configuration are what they are without the add-on, and an auction
            // address answers 404. Read only while storefronts are on. The panels are not narrowed, and a payment on its way is always finished.
            'countries' => array_values(array_filter(array_map('trim', explode(',', (string) env('GCC_AUCTION_COUNTRIES', ''))))),
        ],

        'stop' => [
            // The answer a web GET of a market paused in stop mode "redirect" is given (I2-15). 302 by default and deliberately: whether
            // a stop is announced to search engines as PERMANENT is the owner's question (I2-15 records it as open), and 302 is the answer
            // that can be taken back -- a 301 is remembered by browsers and by crawlers long after the market is selling again. Only 301
            // and 302 are accepted; anything else is read as 302 rather than sent.
            //
            // There is no switch beside this one, and that is a choice with a reason: the mode is already something an operator chooses per
            // market, stored and audited, and it ships with no market paused at all. A switch that defaulted off would make a market whose
            // operator chose "redirect" behave as browse-only while its own screens, its audit line and both apps said it redirects.
            'redirect_status' => (int) env('GCC_STOREFRONT_STOP_REDIRECT_STATUS', 302),
        ],

        'queues' => [
            // Off by default: every job and every queued listener waits on the queue it waits on today, whatever market it carries. When it is on, work
            // that carries a market other than the default storefront's waits on that market's own queue (`storefront-kw` and so on), so an operator can
            // work one market (`queue:work --queue=storefront-kw`), pace it, or stop reserving from it (`queue:pause storefront-kw`) without touching the
            // rest. The default storefront keeps today's queue, so a worker that is already running never stops working the live market's jobs.
            //
            // Turning this on needs a worker for each market's queue; `php artisan gcc:storefront-queues` prints the names, what is waiting on each and
            // the command to run. Without one, that market's jobs wait instead of running -- they are not lost, and switching this off again sends the
            // next of them back to today's queue.
            'per_market' => filter_var(env('GCC_STOREFRONT_QUEUES', false), FILTER_VALIDATE_BOOLEAN),
            'prefix' => env('GCC_STOREFRONT_QUEUE_PREFIX', 'storefront-'),

            // Off by default: a queued job runs in the market of the REQUEST that dispatched it, and a job dispatched where no market is
            // bound -- a provider webhook, the recovery sweep, the scheduler, the console -- runs unbound, exactly as every job runs today.
            // When it is on, a job whose payload names a RECORD (an order, a shipment, a stored provider event, a product) runs in the market
            // that record belongs to, and falls back to the dispatching request's market when the record cannot be read.
            //
            // It answers for two writers no job binds a market for as well, although it lives beside the queues. A provider's event names its
            // shipment only once it is applied, so whoever applies it -- the worker, or the sweep that runs waiting events again -- does it in
            // the market of that shipment's order. The Delivery Syria webhook queues nothing and writes the parcel, the order and the order's
            // timeline itself, in the market the order records. Whatever listens to those writes is then told the order's market. With this off,
            // or for an order that records no market, both write with no market bound, as today.
            //
            // It is a switch of its own rather than part of GCC_STOREFRONTS_ENABLED because it changes WHICH market the work is done in, not
            // whether markets exist: a provider or courier webhook is deliberately served across every country (StorefrontCatalog's
            // cross-country paths), so the market of its work can only come from the record, and reading the record costs a query the work did
            // not make before. Turning it on needs the orders snapshot migration to have run; until it has, all of it falls back as before.
            'market_from_record' => filter_var(env('GCC_STOREFRONT_QUEUE_MARKET_FROM_RECORD', false), FILTER_VALIDATE_BOOLEAN),
        ],

        'currency' => [
            // Off by default: every storefront reads the platform's own currency settings, as before. When it is on, a storefront other than the default
            // one trades in the currency of its `countries` entry: its prices are entered and shown in that currency, nothing is converted from another
            // storefront's amounts, and the three money settings (default currency, currency model, decimals) answer for that storefront alone. A storefront
            // may sell only while its currency exists and is active in the currencies table. Read docs/gcc/GCC-05-STOREFRONT-CURRENCY.md before turning it on.
            'enabled' => filter_var(env('GCC_STOREFRONT_CURRENCY', false), FILTER_VALIDATE_BOOLEAN),
            // The currencies that do not use two decimals (ISO 4217). The register of markets is laid over this list; a currency neither of them names is
            // written with the decimals ISO 4217 gives it, and one the standard does not know with the number typed under `decimal_point_settings`.
            'decimals' => ['KWD' => 3, 'BHD' => 3, 'OMR' => 3],
            // The currencies whose coins nobody uses (the owner's word of 2027-01-01): an amount without a fraction is written without one, "25,000" and never
            // "25,000.000". It is about writing alone. An amount that holds a fraction shows it, so that what is read is what is charged.
            'written_whole' => ['IQD'],
            // Whether the customer app is told how many decimals each currency is written with, where a storefront keeps the platform's money: the default one, and
            // every one while `enabled` above is off. On, by the owner's decision 1 of 2026-12-26 (F-045): GET api/v1/config carries `currency_decimals`, the
            // decimals of every active currency by its code, and the app writes 13.99 where the website does. An older build ignores the field and reads the rest
            // of the answer as it was. Only the writing of a price changes: no stored and no charged amount moves. False takes the field away again.
            'app_writes_decimals' => filter_var(env('GCC_STOREFRONT_APP_WRITES_DECIMALS', true), FILTER_VALIDATE_BOOLEAN),
            // How many decimals Convert::default() keeps of a figure it converts into the platform's default currency. It moves money: in a
            // multi_currency store whose default currency has three decimals it also moves what a loyalty point credits (at 0.307 a dollar's
            // worth of points goes from 0.31 dinars to 0.307), so it is part of the same question as financial decision 1 (docs/gcc/DECISIONS.md)
            // and it ships off. Where the default currency has two decimals, as the riyal has, nothing moves.
            //
            //   'two_as_today'        the default: two decimals, whatever the currency
            //   'the_currencys_own'   the default currency's own decimals from the list above, and never fewer than two
            //
            // An unrecognised value is read as the default.
            'how_many_decimals_a_conversion_keeps' => env('GCC_HOW_MANY_DECIMALS_A_CONVERSION_KEEPS', App\Services\Money\HowManyDecimalsAConversionKeeps::TWO_AS_TODAY),
            // A payment gateway takes the amount of a storefront with its own currency only when that currency exists in the gateway's list of currencies
            // (App\Traits\PaymentGatewayTrait) and has two decimals. A currency with three (KWD, BHD, OMR) goes only to a gateway listed here, after
            // somebody has read what that gateway does with a third decimal. Empty until then: a payment in such a currency is refused before it starts.
            //
            // LISTING A GATEWAY HERE IS NOT ON ITS OWN ENOUGH, and the two further conditions are not this row's to state, so they are enforced rather
            // than trusted. THE ARITHMETIC THAT WILL HANDLE THAT GATEWAY'S AMOUNTS must ALSO be counting the currency in its own places, because while
            // it is counting in hundredths every amount is `round($amount * 100)` whatever the currency -- so a gateway verified here is handed a tenth
            // of the price, which is the one failure this list exists to prevent. Which switch answers depends on the gateway:
            // `payments.amount_in_the_currencys_minor_unit` for every gateway sent a COUNT OF COINS, or the same count written as a decimal
            // (PayTabs, PayPal and Flutterwave), and `payments.myfatoorah_amounts_in_the_currencys_minor_unit` for MyFatoorah, which is sent a
            // DECIMAL amount and shares none of that arithmetic. `App\Services\Payments\ThreeDecimalGateways` asks the list and the right one of
            // those, in one place.
            //
            // And the gateway's OWN code must have been moved off its hardcoded hundred. None holds one now, and Stripe and
            // RazorPay still may not be named: both want the last digit of a three-decimal amount to be a zero, and nothing here rounds to one.
            // `Tests\Unit\Architecture\NoVerifiedThreeDecimalGatewayStillCountsInHundredthsTest` censuses them and fails rather than let one be named here.
            'verified_three_decimal_gateways' => [],
        ],

        // The mobile number a courier is given, per market (C-15). Fulfilment holds a shipment whose phone it cannot read rather than send a
        // courier a number they cannot call, and the one rule it knew was the Saudi one -- which would hold every order of the other five
        // markets, where a mobile is eight digits with no trunk zero. The dialling code and the national length are facts that do not move;
        // WHICH prefixes inside that length are mobile does, and number portability means a prefix no longer names an operator, so a
        // `pattern` is left empty until somebody reads the market's current numbering plan and fills it in. Saudi Arabia keeps the pattern
        // that already shipped, so nothing about a Saudi shipment changes. An empty pattern accepts any number of the right length.
        'phone' => [$home['country'] => $home['phone']] + [
            'SA' => ['country_code' => '966', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => '/^5\d{8}$/'],
            'AE' => ['country_code' => '971', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => null],
            'KW' => ['country_code' => '965', 'national_length' => 8, 'trunk_zero' => false, 'pattern' => null],
            'QA' => ['country_code' => '974', 'national_length' => 8, 'trunk_zero' => false, 'pattern' => null],
            'BH' => ['country_code' => '973', 'national_length' => 8, 'trunk_zero' => false, 'pattern' => null],
            'OM' => ['country_code' => '968', 'national_length' => 8, 'trunk_zero' => false, 'pattern' => null],
        ],

        // The postal code of an address, per market (H1-05). The platform has never judged one in ANY market, Saudi Arabia included:
        // `zip` is the customer's own text and is never derived, and the only ZIP judgment there was is the shop's ZIP-restriction
        // list, which is per shop and not per country. So an impossible code was refused by nobody, in the market whose structured
        // address IS checked and in the five whose are not.
        //
        // `markets` holds each market's published addressing format: five digits in Saudi Arabia and Kuwait, three in Oman, three or
        // four in Bahrain, and NO postal code at all in the Emirates and Qatar -- which is why those two are null rather than a
        // pattern nobody could satisfy. Which ranges inside a length are allocated is not a fact that holds still, so no range is
        // compiled in; an operator with a licensed gazetteer narrows a pattern here rather than in a release.
        //
        // `enforced` is OFF, and off is today's behaviour in every market: nothing is judged, and an empty `zip` is never refused
        // even with it on, because `zip` is optional on every path that writes an address and two markets have no code to give. It is
        // a switch rather than a default because turning it on refuses an address a customer can save today -- a Saudi address whose
        // `zip` holds free text -- so it is adopted after the stored codes have been read, not on the day the code lands.
        //
        // `enforced_in` is the narrower lever, EMPTY as the platform ships: the markets the rule is judged in while `enforced` is off,
        // one ISO code at a time. It was added on 2026-12-21 under the owner's delegation of list C, because the sentence above and the
        // class's own docblock both promised an adoption "market by market" that the code could not express -- `enforced` is one
        // boolean over all six, so the only two settings were judge nothing anywhere and judge everything everywhere, and the owner's
        // question (`h:105`) is literally WHICH MARKETS. A code here enforces that market alone; `enforced` still enforces all six, so
        // nothing that reads the old switch changes meaning. `docs/gcc/DECISIONS.md`, "Owner-register decision h:105".
        //
        // WHICH MARKETS TO NAME IS NOT ANSWERED HERE, and deliberately: a market with stored addresses cannot be judged until its
        // stored codes have been read, and reading them is a production data read, which that record writes out as the executive step
        // and does not run.
        'postal_code' => [
            'enforced' => filter_var(env('GCC_POSTAL_CODE_ENFORCED', false), FILTER_VALIDATE_BOOLEAN),
            'enforced_in' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('GCC_POSTAL_CODE_ENFORCED_IN', '')),
            ))),
            'markets' => [
                'SA' => '/^\\d{5}$/',
                'AE' => null,
                'KW' => '/^\\d{5}$/',
                'QA' => null,
                'BH' => '/^\\d{3,4}$/',
                'OM' => '/^\\d{3}$/',
            ],
        ],

        // The lifecycle of a storefront: draft, ready, active, paused (I2-11).
        'lifecycle' => [
            // Whether `gcc:storefront:state` asks for an EMPLOYEE before it takes one of the four steps, instead of recording whatever
            // `--by` carried (the owner's decision of 2026-12-02 on "every change is permission-gated and audited").
            //
            // The screens have always had this right: the person of a change is the admin who is signed in, a name typed into the form is
            // ignored, and the route carries `storefront_lifecycle`. The command did not -- it took the same four steps from a shell with a
            // typed name and no role check. Honestly recorded (its audit line files the system as the actor and keeps the typed name as
            // context) but not gated. With this ON, the command asks for `--as=<admin id or e-mail>`, signs that employee in on the admin
            // guard so the rule it meets is the PANEL's own, and refuses an employee who is missing, suspended or holds no lifecycle
            // permission; the person recorded is then that employee and `--by` is ignored, exactly as the form's typed name is.
            //
            // OFF as the platform ships, and this one really is the owner's to open rather than a default to tidy up: turning it on takes
            // the step away from an operator who holds a shell and nothing else, which on a platform where the shell may be the only way in
            // during an incident is an operational decision and not a code one. `status` is never gated either way -- it reads and writes
            // nothing, and an operator who cannot see what a market still needs cannot fix it.
            'console_requires_an_employee' => filter_var(env('GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE', false), FILTER_VALIDATE_BOOLEAN),

            // Whether a market an operator has taken to ACTIVE becomes REACHABLE, as well as able to sell (A1-18).
            //
            // The lifecycle has always decided whether a market sells. It never decided whether a market is reachable:
            // `StorefrontResolver::isActive()` reads the literal `active` key of the `countries` map below and nothing else, and no
            // command, screen or setting writes that key -- so closing a market is an operator's to do and OPENING one is a
            // developer's, by an edit to this file and a deploy. That is half of "an operator opens or closes one market without
            // editing code and without touching the others", and this switch is the other half.
            //
            // With it on, a market whose stored lifecycle state is `active` is reachable even where `active` here is false. It only
            // ever turns reachability ON: a market this file already serves is left alone whatever its record says, because taking it
            // away here would change what a PAUSED market does today -- browse-only means shown and not selling, which is the
            // lifecycle's own job. Saudi Arabia is served by this file, so it is untouched either way.
            //
            // OFF as the platform ships, and with it off not one row is read: the switch is answered before the reader is asked, so an
            // installation that has not opted in makes no query and gets the configuration it always got.
            'opens_a_market' => filter_var(env('GCC_LIFECYCLE_OPENS_A_MARKET', false), FILTER_VALIDATE_BOOLEAN),
        ],

        'legal_entities' => [
            // Off by default: no order records who sold it, as before. When it is on, each order of a storefront is stamped with the id of that country's
            // company in the legal_entities table and a frozen copy of its identity. The table ships empty: the companies are facts the owner and counsel
            // supply (docs/gcc/GCC-13-LEGAL-ENTITIES.md). It does nothing while GCC_STOREFRONTS_ENABLED is off.
            'enabled' => filter_var(env('GCC_LEGAL_ENTITIES', false), FILTER_VALIDATE_BOOLEAN),
            // When on (and the registry is on), a storefront without an active company may not sell. Off by default, so a missing company never stops a sale
            // until the owner decides that it should.
            'required_to_sell' => filter_var(env('GCC_LEGAL_ENTITIES_REQUIRED', false), FILTER_VALIDATE_BOOLEAN),
        ],

        'themes' => [
            // Off by default: one theme is active for the whole platform, as before, and activating a theme deactivates every other. When it is on, a theme belongs to one
            // storefront (`themes.storefront_country`, NULL for the default storefront's, which is every theme that exists today), activating it deactivates only the active
            // theme of that same storefront, and a request is served the active theme of its storefront, or the default storefront's when its own has none. It does nothing
            // until the themes migration has run, and it needs no other switch: while storefronts are off the only storefront a request can reach is the default one.
            // Read docs/gcc/F-01-STOREFRONT-THEME.md before turning it on.
            'enabled' => filter_var(env('GCC_STOREFRONT_THEMES', false), FILTER_VALIDATE_BOOLEAN),

            // What copying one market's theme into another does with the banner rows its sections point at (F-11). `banners` is shared
            // by every storefront but ASSIGNED per market, so a copied block pointing at the source market's row renders nothing in the
            // target market. `duplicate` (the default) gives the copy a row of its own, so editing the Emirati banner leaves the Saudi
            // one alone; `share` assigns the ONE row to both markets, so a single edit reaches both. This is the open owner decision
            // Q-19, and it is a setting so answering it is not a code change.
            //
            // There is deliberately NO setting for the assets: `theme_assets.theme_id` is a single column, so sharing cannot be
            // expressed without a schema change, and a shared FILE cannot be offered because deleting an asset deletes its file --
            // the copy's logo would take the source market's logo with it. An asset is copied bytes and all, or reported as not copied.
            'copy' => [
                'banners' => env('GCC_STOREFRONT_THEME_COPY_BANNERS', 'duplicate'),
            ],
        ],
        // Where a customer LANDS after the gateway (D2-14). A payment is already finished in the storefront it started in; the page the
        // customer is then sent to is `payment-success` or `payment-fail`, which are unprefixed routes, so a Kuwaiti shopper who has just
        // paid in dinars is answered the default market's page -- its money, its legal texts, its catalogue.
        //
        //   'unchanged'  the default, and today's URL exactly
        //   'query'      appends `storefront=<code>`, which every route of the website already resolves
        //
        // THE PATH-PREFIX FORM IS DELIBERATELY NOT BUILT. Emitting `/kw/payment-success` means deciding the public URL shape of every
        // return page on every market, which is D2-14's open owner decision. An unrecognised value reads as `unchanged`, so a value typed
        // in hope changes nothing. The storefront is read from the payment's own record and never from the gateway's request.
        'payment_return' => [
            'url_form' => env('GCC_PAYMENT_RETURN_URL_FORM', App\Services\Payments\PaymentReturnsToItsStorefront::UNCHANGED),
        ],

        // **WHAT FOLLOWS IS AN ENGINEERING DEFAULT AND NOT LEGAL ADVICE.** Which document types a market must publish, in which locales,
        // how an effective date is read, and what else a market must have before it may sell are the owner's to confirm with counsel
        // before release. What is written here is a default chosen to REFUSE rather than permit, so the code can ship dormant and no
        // market is opened by a value nobody decided. `docs/gcc/handoffs/2026-11-15-legal-security-next-execution.md` and pull request 38
        // both say this of the readiness work; it was said nowhere in the CONFIGURATION until 2026-12-04, although the acceptance
        // criterion for it names this file, so it is said here now.
        //
        // What a storefront must have before it may sell, beyond its legal texts, its currency and its selling company (D2-05, D1-16).
        //
        // `needs_a_payment_account` adds one prerequisite to `StorefrontPreflight`: a market that takes ONLINE payments must have a gateway
        // that could actually take one -- switched on, its credentials in the column its own mode reads, able to take the market's own
        // currency, and with the provider's support for that market CONFIRMED (gcc.payments.capabilities). A market selling
        // cash-on-delivery only needs no gateway and is ready without one.
        //
        // OFF BY DEFAULT, and it has to be: what "ready to sell" includes beyond the legal texts is the owner's open decision on D1-16, and
        // the provider confirmations the check reads are obtained one account at a time. A market must not be refused for the absence of a
        // record nobody has obtained yet. With it off the gate answers exactly what it answers today, and the check costs one config read.
        'sale_gate' => [
            'needs_a_payment_account' => filter_var(env('GCC_SALE_GATE_NEEDS_A_PAYMENT_ACCOUNT', false), FILTER_VALIDATE_BOOLEAN),

            // `needs_a_catalogue` adds a prerequisite to `StorefrontPreflight` (I2-12): a market has at least one product a customer of
            // THAT market could buy -- its own product, let through by `Product::active()`, which is the scope the catalogue, the search
            // and the home page use, so a market whose every product is switched off or out of a switched-off brand is not counted as
            // having one. A market with published legal texts, a decided currency and a working gateway still sells nothing when its
            // catalogue is empty, and the only thing that reports that today is a customer.
            //
            // `needs_a_theme` adds the other half of "it would serve a customer": the market renders. It asks the renderer's own question
            // (`StorefrontThemeResolver::publishedVersionServedBy()`) rather than a query of its own, so a market cannot be called ready
            // while the renderer serves it nothing. A market served the DEFAULT storefront's published theme is ready, which is every
            // market on this platform today.
            //
            // BOTH OFF BY DEFAULT, and for the same reason `needs_a_payment_account` is: what "ready to sell" includes beyond the legal
            // texts is the owner's open decision on D1-16, and a market must not be refused by a prerequisite nobody has been asked about.
            // A market before the catalogue migration has run is answered ready whatever these say, because while `products` has no
            // storefront column there is one catalogue for the whole platform and the question has no per-market answer -- which is the
            // Saudi platform of today. With both off each costs one config read and asks the database nothing.
            'needs_a_catalogue' => filter_var(env('GCC_SALE_GATE_NEEDS_A_CATALOGUE', false), FILTER_VALIDATE_BOOLEAN),
            'needs_a_theme' => filter_var(env('GCC_SALE_GATE_NEEDS_A_THEME', false), FILTER_VALIDATE_BOOLEAN),

            // `needs_shipping` adds the prerequisite I2-12 named that nothing asked: a customer of the market can be quoted a DELIVERY
            // CHARGE (`App\Services\Storefront\StorefrontShippingReadiness`). Local shipping rules belong to a storefront and are
            // never inherited, so a market with no shipping method of its own reads none -- deliberately -- and its customer reaches the
            // delivery step, is offered nothing, and cannot finish. It asks the question the checkout asks: a market is ready whatever
            // its method table holds while no shipping type is `order_wise`, because the charge then comes from the products and the
            // method table quotes nothing. Whether a CARRIER serves a route stays with `ProviderRouteSupport`, asked per shipment,
            // because it needs the product's own provider -- a fact a market does not have.
            //
            // OFF BY DEFAULT, like the three above and for the same reason: what "ready to sell" includes beyond the legal texts is the
            // owner's open decision on D1-16. A market before the shipping-method migration has run is answered ready whatever this
            // says, because while `shipping_methods` carries no market there is one set for the whole platform -- which is the Saudi
            // platform of today. With it off it costs one config read and asks the database nothing.
            'needs_shipping' => filter_var(env('GCC_SALE_GATE_NEEDS_SHIPPING', false), FILTER_VALIDATE_BOOLEAN),

            // `needs_the_decimals_its_currency_uses` is Owner-register decision §3.18 of 2026-12-21, its second option: a market whose currency
            // uses more decimals than the platform SHOWS is not ready to sell, and the readiness report names the number to raise. The
            // conflict it refuses is measured, not supposed: the operator-facing surfaces see every country, so they read the platform's
            // own `decimal_point_settings`, and at 2 a figure typed in dinars with three decimals is shown with two and the next save
            // writes the shown figure -- `usdToDefaultCurrencyForEditing()` floors, so a stored 50.505 fills the field as 50.50 and saving
            // stores 50.5, while the list beside it prints 50.51 because `number_format()` rounds. One coupon, three amounts.
            //
            // OFF BY DEFAULT, like the four above. IT WAS WRITTEN ON, AND THE MEASUREMENT WITHDREW IT, which is worth recording because the
            // reasoning for on was plausible and wrong. The claim was that nothing could reach the gate: `isReady()` answers true for the
            // default market and while `gcc.storefronts.currency.enabled` is off, that switch ships off, SA is the only market shipped
            // active, and SAR uses two decimals. Every clause of that is true of PRODUCTION and none of it is true of the test suite, which
            // is where everything in this programme is proven: dozens of worlds switch storefront currency on for KW, BH or OM and leave
            // the platform at two decimals, because until now nothing asked. Measured over `tests/Feature/Currency` and
            // `tests/Feature/Storefront`: 6,216 tests GREEN with the gate off, and 591 failures with 12 errors with it on. The owner's own
            // rule -- new behaviour behind a switch that ships off -- was right and the departure from it was not.
            //
            // SINCE 2026-12-26 (the owner's decision 1, F-045) every surface writes a currency by its definition, whatever number is typed under
            // `decimal_point_settings`, so the conflict above cannot arise for KWD, BHD, OMR or any other currency the platform can look up. What the
            // gate still refuses is a currency NOTHING defines, while the number typed is smaller than the coins it is counted in.
            //
            // So the decision is recorded and reachable, and turning it on is a deliberate act with a known cost: the worlds above have to
            // raise their own decimals first. What the gate asks of them is exactly what it asks of an operator.
            //
            // It does NOT make a raised setting reach every form: the vendor panel's coupon edit carried `step=".01"` in the browser, and
            // so do thirty other view files. The three fields of that one form now follow the decimals in force (§3.18's own surface,
            // changed whatever this switch holds); the rest are named in DECISIONS.md and are not closed.
            'needs_the_decimals_its_currency_uses' => filter_var(env('GCC_SALE_GATE_NEEDS_THE_DECIMALS_ITS_CURRENCY_USES', false), FILTER_VALIDATE_BOOLEAN),

            // Whether a TILL asks the sale gate before it opens a new sale (D1-16; `App\Services\Checkout\PointOfSaleSaleRule`).
            //
            // The owner's decision I2-09 is that it should: a new point-of-sale sale follows the country of its products and respects the
            // sale gate and the market's state, while orders already placed keep being processed. The rule is built and wired into all
            // three tills, and it is now ON by default (2026-11-26, C-16) because the work that had to come first was done and the set at
            // risk was MEASURED rather than estimated.
            //
            // It shipped OFF until now for a measured reason: a market whose lifecycle record is absent is a DRAFT, not an active market,
            // so an on gate refuses a till sale in any market nobody has made active, and the comment here named six existing test worlds
            // that sell at a till in exactly such a market. That list was a conservative SUPERSET. With GCC_SALE_GATE_AT_THE_TILL=1 over
            // all six plus every other file that both places a till sale and switches markets on -- 13 files, 276 tests -- exactly TWO
            // failed, both data sets of one test in PosOrderRecordsItsMarketTest. Its Kuwait world is now complete, and completing it took
            // FOUR things and not the two expected: StorefrontSellingGate asks the lifecycle AND the preflight, so the lifecycle record
            // and the tax decision alone left both panel tills still refusing, and the legal texts and the market's own currency row were
            // the other two.
            //
            // Then the whole at-risk space was swept with the gate on, and this is what the default rests on: all 13 directories that can
            // place a till sale -- derived from every test file in the repository that reaches a place-order path, so complete by
            // construction -- came to 14,230 tests and 83,235 assertions with ZERO failures caused by the gate. The one failure in that
            // sweep was a pre-existing SQLite-only TIMESTAMP-range assertion, unrelated, confirmed by re-running it with the gate off and
            // fixed separately.
            //
            // Turning it on activates NO market and changes no behaviour on any installation today: while storefronts are off,
            // StorefrontSellingGate::maySell() answers true for every market, so a Saudi till is unchanged to the line. What it does is
            // make the three tills respect the market's state once storefronts ARE on, which is what I2-09 requires. The first test of the
            // rule still asserts the off case, so the dormancy is kept and provable.
            'at_the_till' => filter_var(env('GCC_SALE_GATE_AT_THE_TILL', true), FILTER_VALIDATE_BOOLEAN),
        ],
        'market_accounts' => [
            // Off by default, and off means the platform of today: a customer has the one wallet balance and the one point balance the `users` row keeps
            // (`wallet_balance`, `loyalty_point`), every read answers from those two columns whatever market is asked for, and no account table is read —
            // not even to ask whether it is there. The four wallet writers and the two point writers stay the only authority on a balance, so nothing a
            // Saudi customer does is reached by this key while it is off. When it is on, and once the expand migration has run, a customer has one account
            // per market (`customer_market_wallet_accounts`, `customer_market_loyalty_accounts`): a balance is that market's own, a credit or a debit
            // touches the account of the market it names and no other, and nothing is converted between two markets. On its own the key moves no money and
            // changes no answer: the two lists below name the markets that read and write their own account, and both ship empty.
            // Read docs/gcc/GCC-15-MARKET-ACCOUNTS.md before turning it on.
            'enabled' => filter_var(env('GCC_MARKET_ACCOUNTS', false), FILTER_VALIDATE_BOOLEAN),

            // The shadow half of the move (E-07), off by default and needing the key above. While it is on, every movement written to the
            // one balance a customer has is also written to their account in the market that movement names, in the same transaction, and
            // the two are compared; a difference is written to the log and nothing else happens. It is a mirror and never an authority:
            // the `users` row stays the only balance anything reads, and a mirror that cannot be made — a market nobody named, an account
            // the backfill has not opened yet, a figure the account refuses — is written down and never allowed to fail the write it was
            // following. Run wallet:backfill-market-accounts before turning this on: a mirror never opens an account, because opening one
            // inside the writer's own transaction is what deadlocks (see MarketAccountRepository::open).
            'shadow_writes' => filter_var(env('GCC_MARKET_WALLETS_SHADOW', false), FILTER_VALIDATE_BOOLEAN),

            // The third stage (E-01, GCC-15 slice 3), and the first one that changes an answer: the markets whose OWN ACCOUNT is the
            // balance they read. Empty by default, which is the platform of today -- every market reads the one `users` column, whatever
            // the two switches above are set to. A market listed here answers its account's balance where a customer is shown their
            // wallet or their points, and a debit of that market is judged against it, so a customer with money in Riyadh and none in
            // Kuwait City cannot pay with a Kuwaiti wallet. Nothing is listed until the backfill has been rehearsed on a disposable copy
            // of the real database and the owner has approved it (charter section 4): a market whose account was never filled would read
            // as a customer with nothing. Every market that is NOT listed answers the `users` column less what the listed ones hold, so
            // the dinars of a listed Kuwait are never shown or spent in Riyadh. Country codes, for example ['KW'].
            'answers_for' => [],

            // The fourth stage (E-01's third criterion, GCC-15 slice 4), and the first one that moves money somewhere new: the markets
            // whose own account is the balance a movement is WRITTEN TO. Empty by default, which is the platform of today -- every
            // movement goes to the one `users` column and is mirrored into its market's account. A market listed here has its credits,
            // debits, top-ups, refunds and rewards applied to ITS OWN ACCOUNT, and the `users` column goes on recording every movement as
            // the total of all markets, which is what makes the switch reversible. A top-up of one selling company credits only that
            // company's wallet, and what another market shows or lets a customer spend does not move by it.
            //
            // Four rules hold a market out of this list, and the code enforces them rather than trusting the configuration
            // (App\Services\Wallet\MarketBalanceAuthority):
            //  1. a market must be reading its own account (`answers_for`) BEFORE it writes to it -- otherwise a customer would be shown
            //     a column that the money no longer goes to;
            //  2. its accounts must be PROVEN: `wallet:prove-market-accounts <CC> --write` compares them with the market's ledgers and
            //     records that nothing differs. A market listed without that goes on writing to the one column, and the log says so. The
            //     proof ends by itself with the first movement of the market that does not reach its account, so a new market is proven
            //     BEFORE its first sale, and Saudi Arabia after its backfill;
            //  3. a credit opens the account of a customer who has none there; a debit never does and is refused;
            //  4. the mirror stands down for a market listed here: it would otherwise apply the same movement to the same account a
            //     second time.
            //
            // Nothing is listed until the backfill has been rehearsed on a disposable copy of the real database, the reconciler reports
            // zero unexplained for that market, and the owner has approved it (charter section 4). Country codes, for example ['KW'].
            'writes_for' => [],
        ],

        'payment_methods' => [
            // Off by default: every storefront offers the ways to pay that the platform's payment settings offer (cash_on_delivery, digital_payment, offline_payment), as before.
            // When it is on, a country may switch any of the three off for its own storefront: the checkout, the account pages and the answer to the apps (GET /api/v1/config)
            // of that storefront read the method as switched off, and an order or a payment that asks for it there is refused before anything is written. A storefront can
            // only switch off: a method the platform has off stays off in every storefront, whatever is listed here. Read docs/gcc/STOREFRONT-PAYMENT-METHODS.md before turning it on.
            'enabled' => filter_var(env('GCC_STOREFRONT_PAYMENT_METHODS', false), FILTER_VALIDATE_BOOLEAN),
            // Country code => the methods that country has switched off, for example 'KW' => ['offline_payment']. A country that lists nothing offers what the platform offers.
            // Configuration, not a statement of what the law allows: a qualified reviewer confirms the list per country before release.
            'switched_off' => [],
        ],

        'payment_accounts' => [
            // Off by default: every gateway is read from the one platform-wide addon_settings row, exactly as today, and the Saudi configuration IS that
            // row. When it is on, a company's gateway account is resolved for the storefront a payment starts in, the payment is stamped with it, and
            // settlement, verification and refund use the stamped account and never a fresh look at the settings. The table ships empty; while a country
            // has no account the platform row answers for it, so Saudi Arabia keeps working with an empty table (GCC-19).
            'enabled' => filter_var(env('GCC_PAYMENT_ACCOUNTS', false), FILTER_VALIDATE_BOOLEAN),
            // Which gateway keys may be configured per company. A gateway not listed is always read from the platform row, whatever the table holds, and has
            // no per-company notification address either.
            //
            // A gateway is listed once EVERY call it makes about a payment is made as the account that payment is stamped with, because half of it is worse
            // than none: a sale started at one merchant and looked up or given back at another.
            //
            //   paymob_accept  starts a payment with the account's credentials and verifies its return against the account's own secret.
            //   fatoorah       starts, verifies, looks up, reconciles and refunds a payment as the stamped account, on the host listed for that account's
            //                  country (config/myfatoorah.php, `account_hosts`) and in that market's currency, and takes a notification about it only
            //                  when it is signed with that account's own secret (App\Services\MyFatoorah\AccountThatTookThePayment, WebhookSigners).
            //   tabby, tamara  have no platform row at all: every call about a payment is made through the account it is stamped with, or not made
            //                  (App\Services\Payments\Bnpl\BnplAdapters). Both write to one address of the platform, which takes a delivery only when the
            //                  payment it names is stamped with an account whose own secret vouches for it.
            //
            //   the twelve after them  start a payment, check the signature of its return and ask what became of it with the credentials of the account it is
            //                  stamped with, or with none (App\Services\Payments\Gateways\TakesTheAccountOfAPayment). None of them gives money back
            //                  from here, so there is no such call to make. Held gateway by gateway by
            //                  tests/Feature/PaymentEngine/Gateways/EveryGatewayIsCalledAsTheAccountOfItsPaymentTest.php.
            //
            // Taking a gateway off this list sends the NEW payments of every market through its platform row again. A payment already stamped keeps being
            // verified and refunded through its own account; it is only the account's own notification address that stops answering.
            'gateways' => [
                'paymob_accept', 'fatoorah', 'tabby', 'tamara',
                'stripe', 'paypal', 'paystack', 'flutterwave', 'razor_pay', 'paytabs', 'ssl_commerz', 'bkash', 'paytm', 'liqpay', 'mercadopago', 'senang_pay',
            ],
            // A customer's return from a gateway proves nothing by itself. Off by default: the return is read exactly as it is today. When it is on, a
            // return settles only after the server has confirmed the payment with the gateway itself, and a return it cannot confirm settles nothing.
            'confirm_returns' => filter_var(env('GCC_PAYMENT_CONFIRM_RETURNS', false), FILTER_VALIDATE_BOOLEAN),
            // A payment expects ONE confirmation address, and that address is the one it recorded when it started (GCC-21). Off by default: every
            // address reads a confirmation exactly as it does today. When it is on, the platform-wide address confirms a payment only where the payment
            // expects it — so a payment that recorded a company account's own address is confirmed there and not at the public one.
            //
            // A payment that recorded NO address expects the platform one, and that is not a gap in the record: it is what every payment placed before
            // this existed, every payment of a market with no account, and every payment of a gateway that is notified at no address of its own
            // positively expects. Those keep being confirmed at the platform address with this on, which is the half of the owner's decision that keeps
            // money from being stranded.
            //
            // Deliberately separate from `enabled`, and inert without it: the address a payment expects is read from the record the binding writes, so
            // this must not be turned on before that binding has been writing. With `enabled` off no new payment records an address AND the per-account
            // addresses resolve nothing, so enforcing here would leave an already-recorded payment with no live address at all.
            //
            // WHAT THIS SWITCH DOES AND DOES NOT REVERSE. It governs which ADDRESS confirms a payment, and turning it off lets the platform-wide address
            // confirm a company's payment as well as that company's own does. It does not govern WHOSE SIGNATURE may: whichever way this is set, a payment
            // is confirmed on the signature of the merchant account that took it and on no other (App\Services\MyFatoorah\WebhookSigners). Nor does it
            // reverse the conditions of App\Services\Payments\GatewayAccountDirectory::webhookUrlOf(), which answers which address an account is NAMED
            // at: those apply whatever this switch says, because an address that is named where nothing is delivered would be recorded onto a payment as
            // the address its confirmation is expected at.
            'one_confirmation_address' => filter_var(env('GCC_PAYMENT_ONE_CONFIRMATION_ADDRESS', false), FILTER_VALIDATE_BOOLEAN),
            // Whether a market's gateway account stops answering for that market's sales when the account belongs to ANOTHER legal
            // company (D1-03). Off by default, and the default is the whole point: the account the registry holds for a market takes the
            // payment whichever company it is filed under, which is what every payment on this platform does today.
            //
            // Whose account it is, is decided: a separate selling company per country, with its own gateway accounts (docs/gcc/DECISIONS.md).
            // So `App\Services\Payments\GatewayAccountWriter` files an account under its country's company and under no other, and an account
            // that was filed elsewhere before that is left where it is until somebody puts it right. The switch is what becomes of the SALES
            // of such a market in the meantime. It is off because turning it on moves where a running market's money is taken, which follows
            // an operator reading `gcc:payment-account:list` and is not something a release does by itself.
            //
            // `filter_var` rather than a bare `env()`, like every switch in this section: `env('X', false)` hands back the STRING "false"
            // when somebody writes `GCC_...=false` in an environment file, and a non-empty string is truthy, so a bare read would turn the
            // switch ON for an operator trying to turn it off.
            'account_belongs_to_the_selling_company' => filter_var(env('GCC_PAYMENT_ACCOUNT_IS_THE_SELLING_COMPANYS', false), FILTER_VALIDATE_BOOLEAN),
            // Which class asks each gateway, server to server, what became of a transaction. A gateway with no entry cannot be asked, so a return of
            // it is never confirmed and, while `confirm_returns` is on, never settles.
            'inquiries' => [
                'paymob_accept' => App\Services\Payments\PaymobTransactionInquiry::class,
            ],
            'inquiry' => [
                'connect_timeout' => (int) env('GCC_PAYMENT_INQUIRY_CONNECT_TIMEOUT', 10),
                'timeout' => (int) env('GCC_PAYMENT_INQUIRY_TIMEOUT', 30),
                // Paymob's regional host the inquiry is sent to, which must be one of PaymobTransactionInquiry::HOSTS; anything else is not called at all.
                'paymob_host' => env('GCC_PAYMOB_HOST', 'https://ksa.paymob.com'),
            ],
        ],

        'refunds' => [
            // Off by default: a refund gives back exactly what it gives back today — the stored amount of the refund converted at the rate of the day it
            // is paid out. When it is on, a refund gives back its share of the payment the customer actually made, in the currency that payment was taken
            // in, and the merchant account that took it is what the payout is worked out from (App\Services\Storefront\RefundPayout). The rate of the
            // day is not an input while it is on. It acts only while `payment_accounts.enabled` is on as well.
            //
            // A refund at the desk, the return of an order edit and a cancellation are one kind of money and give it back out of one account: what each
            // payment of the order covered when it was taken (`order_payment_shares`), less everything that has come back since, through a gateway
            // included. An order paid before that was recorded is worked out from the one payment its reference names, and the return of an edit of
            // such an order stays the stored amount. The record itself is written whatever this says, because it cannot be made afterwards.
            //
            // The owner's rule is that a refund follows the original payment, with no loss and no duplication; turning it on for a store is still the
            // owner's, with the finance review. To take it back, set it to false: every path is the one above again, and what was recorded stays.
            'from_original_payment' => filter_var(env('GCC_REFUND_FROM_ORIGINAL_PAYMENT', false), FILTER_VALIDATE_BOOLEAN),
        ],
        // The language a market writes in to a recipient who has chosen none (A1-17). EMPTY as it ships, so every market answers nothing and a
        // recipient with no language of their own is written to exactly as today -- which is what a single-market shop wants and what six
        // markets do not: a Kuwaiti customer who has chosen no language should not be written to in the language of whichever order a queue
        // worker handled before theirs. A market is listed here once somebody has decided what it writes in, e.g. 'KW' => 'ar'. A locale the
        // platform has not installed is ignored rather than bound, because translate() would write language files for it.
        'language' => [
            'by_country' => [],
            // The languages each market PRESENTS, in the order an operator listed them (I1-16). EMPTY as it ships, so every market presents
            // whatever the platform's own language list presents -- which is the platform of today and the only answer a single-market shop
            // can give. A market is listed here once somebody has decided which languages it offers, e.g. 'KW' => ['ar', 'en'].
            //
            // What a list buys is not a longer menu: it is the rule that a market never writes to a customer in a language its own storefront
            // does not offer. A customer whose stored language is one the market does not present is written to in that MARKET's language
            // (`by_country` above, else the first of this list) rather than in one its pages are not translated into.
            //
            // A locale the platform has not installed is dropped rather than offered, for the same reason a default is: translate() would
            // write language files for a locale nobody can read. The DIRECTION is not here -- it is declared per locale by the platform's own
            // language list, which is where the website already reads it, and deriving it from the language code is what that test forbids.
            'lists_by_country' => [],
        ],

        'legal' => [
            // Configuration, not a statement of what the law requires. A qualified reviewer confirms the list per country before release.
            'required_documents' => ['terms', 'privacy', 'refund', 'return', 'cancellation', 'shipping'],
            // Arabic is required everywhere, and English too because the storefront presents it. An English-only text never suffices.
            'required_locales' => ['ar', 'en'],
            // A country that does not present English may drop 'en' here. Changing this needs the same review as the documents.
            'locales_by_country' => [],
            // The business page (its slug) that stands for each document type. In a storefront other than the default one such a page shows that
            // storefront's own current text in the visitor's locale, or nothing; a page that is not listed here (about-us, the pages an admin adds)
            // stays the same in every storefront. The default storefront keeps serving its pages as they are.
            'page_slugs' => [
                'terms' => 'terms-and-conditions',
                'privacy' => 'privacy-policy',
                'refund' => 'refund-policy',
                'return' => 'return-policy',
                'cancellation' => 'cancellation-policy',
                'shipping' => 'shipping-policy',
            ],
            // The default storefront keeps the documents it has always had, so it never becomes unusable (GCC-19).
            'grandfathered' => [$home['country']],
            // Explicit acceptance is recorded only for the document types listed here (GCC-11). Nothing is assumed to need a checkbox.
            'explicit_acceptance' => [],
            // The legal entity a storefront contracts with. Recorded on every acceptance; set per storefront before release.
            'legal_entity' => env('GCC_LEGAL_ENTITY'),
            // Whether an acceptance records who accepted it. Off by default: the record keeps the text, its version and time only.
            'store_identity' => false,
            // Whether an independent legal review speaks for exact words (I2-07). Off by default, and off is the platform of today: a recorded review speaks for the storefront,
            // and a text approved inside the platform is published whether or not a reviewer has read that version. When it is on, gcc:storefront:legal-review asks for the hash
            // of each text that was read (gcc:storefront:legal-pack prints them), and a version no review names is not published; the text in force stays in force until one
            // does. It never closes a storefront: what may sell does not read this key, so a review recorded before it was turned on keeps its market open, and only the next
            // text waits. A storefront of the `grandfathered` list publishes no text here and is untouched. Only true turns it on. Back to false reverses it: nothing recorded
            // is lost, and a text is published on the approval of the platform alone again.
            'review_names_the_texts' => filter_var(env('GCC_STOREFRONT_LEGAL_REVIEW_NAMES_THE_TEXTS', false), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Platform admin API (GCC-20: level 1 monitors, level 2 does the daily operations of sections 5a and 5b of its contract)
    |--------------------------------------------------------------------------
    |
    | Every market for the platform owner, signed in with the admin identity and a token of its own (docs/gcc/GCC-20-PLATFORM-ADMIN-API.md). A grant is of level 1, which
    | reads, unless it was made at level 2 with the owner's approval named; level 3 is not authorised and no route of it exists.
    | Switched off by default: while `enabled` is false every route of the API answers 404 like a route that does not exist, and nothing is read or written.
    | Switched on before its migrations have run, it answers 503. Who may use it is decided by `gcc:platform-admin:grant` on the server, never by a request.
    |
    */

    'platform_admin' => [
        'enabled' => filter_var(env('GCC_PLATFORM_ADMIN_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

        // Whether the main administrator may give access and enrol a second factor on the page of the panel (Settings > the management app). Off by default, and off is the
        // platform of before: the page is read, access is withdrawn there, and it is given only by `gcc:platform-admin:grant` on the server. On, the page gives it through the
        // same service, after the administrator's own password, and the line of the trail names them (App\Services\PlatformAdmin\PhoneAccessOfThePanel).
        'access_from_the_panel' => filter_var(env('GCC_PLATFORM_ADMIN_ACCESS_FROM_PANEL', false), FILTER_VALIDATE_BOOLEAN),

        // How long a token lives. A value below 1 means the default of 480; whatever is configured, 1440 (one day) is the most a token can live.
        'token_ttl_minutes' => (int) env('GCC_PLATFORM_ADMIN_TOKEN_TTL_MINUTES', 480),

        // Sign-in attempts per minute from one address with one e-mail. One address as a whole may make three times as many. Successful attempts count too.
        'login_attempts_per_minute' => (int) env('GCC_PLATFORM_ADMIN_LOGIN_ATTEMPTS_PER_MINUTE', 5),

        // Requests per minute from one address to any route of the API, counted before a token is looked up.
        'requests_per_minute' => (int) env('GCC_PLATFORM_ADMIN_REQUESTS_PER_MINUTE', 120),

        // Failed sign-ins of an admin who holds a grant are audited, at most this many rows per grant per hour. The rest only reach the log.
        'failed_login_audit_per_hour' => 10,

        // The second factor of the sign-in (a TOTP code or a recovery code). `required` ships ON and fails closed: only false, 0, off or no switches it off
        // (App\Services\PlatformAdmin\PlatformAdminSettings::mfaRequired()); a typo or a blank value leaves it on. Off is for staging only. The numbers: a value below 1 is
        // the default, and each has a ceiling (the challenge 15 minutes and 10 tries, the lockout 20 failures and 60 minutes).
        'mfa' => [
            'required' => env('GCC_PLATFORM_ADMIN_MFA_REQUIRED', true),
            'challenge_ttl_minutes' => (int) env('GCC_PLATFORM_ADMIN_MFA_CHALLENGE_TTL_MINUTES', 5),
            'max_challenge_attempts' => (int) env('GCC_PLATFORM_ADMIN_MFA_MAX_CHALLENGE_ATTEMPTS', 5),
            'lockout_failures' => (int) env('GCC_PLATFORM_ADMIN_MFA_LOCKOUT_FAILURES', 10),
            'lockout_minutes' => (int) env('GCC_PLATFORM_ADMIN_MFA_LOCKOUT_MINUTES', 15),
        ],

        // A session unused for this long is over (at most 1440), and an admin has at most this many open at once (at most 20); the oldest is ended to make room.
        'session' => [
            'idle_minutes' => (int) env('GCC_PLATFORM_ADMIN_SESSION_IDLE_MINUTES', 60),
            'max_concurrent' => (int) env('GCC_PLATFORM_ADMIN_SESSION_MAX_CONCURRENT', 5),
        ],

        // The oldest contract level of the shell this server will answer (App\Services\PlatformAdmin\PlatformAdminContract). It ships UNSET, so nothing is
        // forced and every build is answered, one from before the header included. Set it to 1 and a shell that does not send
        // `X-Platform-Admin-Contract: 1` is refused with 426 and told both numbers, the sign-in included -- a build that cannot read the answers must
        // not be given a session to read them with. It can NEVER be set above the level the server itself speaks: a minimum of 2 against a server of 1
        // would refuse every request including the sign-in, leaving no session to read the floor from, which is how the seller version gate once locked
        // every seller out. A value that is not a positive whole number means no floor at all. This is NOT the seller app's version gate and does not
        // touch it: the shell can stop being able to read this API without the seller app needing a release.
        // Read raw rather than cast here, as the second-factor switch is: `PlatformAdminContract::minSupported()` reads it strictly, so that `1.5` or
        // `1x` mean NO floor instead of the 1 an `(int)` cast would quietly make of them. For a floor, the unsafe direction of a nonsense value is on.
        'min_contract' => env('GCC_PLATFORM_ADMIN_MIN_CONTRACT', 0),

        // The window of an overview: its default length, and the longest span any query may read. Dates are calendar dates in the application time zone.
        'window_days_default' => 30,
        'window_days_max' => 92,

        // How long a proof of the second factor stays fresh for an action that asks for one again (L-15), and how many exports one admin may ask for in
        // an hour. Each has a ceiling the configuration cannot pass: 15 minutes and 20 exports.
        'step_up_minutes' => (int) env('GCC_PLATFORM_ADMIN_STEP_UP_MINUTES', 5),
        // The same for the acts that weigh most: a price, a stock, publishing a theme and bringing an earlier version back. Never longer than the one above.
        'weighty_step_up_minutes' => (int) env('GCC_PLATFORM_ADMIN_WEIGHTY_STEP_UP_MINUTES', 2),
        'exports_per_hour' => (int) env('GCC_PLATFORM_ADMIN_EXPORTS_PER_HOUR', 3),

        // How many acts of daily management (products, order steps, banners, drafts, themes) one admin may make in an hour, at most 1000. The six acts of
        // 2026-12-20 are not counted here.
        'acts_per_hour' => (int) env('GCC_PLATFORM_ADMIN_ACTS_PER_HOUR', 240),

        'reports' => [
            // Turning six currencies into one figure. It ships EMPTY, so no combined figure is ever produced and every answer says why
            // (App\Services\PlatformAdmin\PlatformSalesCombination). Writing rates here is a finance decision and not a code change: name the
            // currency to convert into, a rate for every currency a window can hold, where the rates came from and the day they are from, and the
            // combined figure is then sent WITH that rate, source and date so a reader can check it. Leave any of the four out and there is no
            // combined figure at all -- an unlabelled total of six currencies looks like money and is not.
            'conversion' => [
                'currency' => null,
                'source' => null,
                'as_of' => null,
                'rates' => [],
            ],
        ],

        // When a market raises an alert. A count at or above the number is enough; the critical number replaces the warning of the same alert.
        'alerts' => [
            'zero_stock_warning_count' => 10,
            'zero_stock_critical_count' => 50,
            // Stock BELOW zero is not an ordinary state of a shop -- it is a sale that should have been refused -- so one product is already
            // information and these two numbers are far lower than the zero-stock pair above. A value below 1 means the default.
            'oversold_warning_count' => 5,
            'oversold_critical_count' => 20,
            // An order is stuck when it is still pending after this many hours. One order is information; the other numbers raise the severity.
            'pending_age_hours' => 24,
            'pending_warning_count' => 5,
            'pending_critical_count' => 20,
            // The operational health signals of L-09, one pair of counts each. One row is information; these raise it. The owner sets the
            // real numbers -- what counts as a warning differs by signal, and a single unreconciled cost may deserve more than one stuck
            // payment attempt does -- and a ruling changes a line here rather than any code.
            'health' => [
                'payments_stuck_warning_count' => 5,
                'payments_stuck_critical_count' => 20,
                'payments_unreconciled_warning_count' => 5,
                'payments_unreconciled_critical_count' => 20,
                'channels_failing_warning_count' => 5,
                'channels_failing_critical_count' => 20,
                'carriers_failing_warning_count' => 5,
                'carriers_failing_critical_count' => 20,
                'books_need_a_person_warning_count' => 5,
                'books_need_a_person_critical_count' => 20,
                'shop_issues_open_warning_count' => 5,
                'shop_issues_open_critical_count' => 20,
                'approvals_pending_warning_count' => 5,
                'approvals_pending_critical_count' => 20,
                'webhooks_failing_warning_count' => 5,
                'webhooks_failing_critical_count' => 20,
            ],
            // Telling the operators' phones of an alert (L-16). Off by default and with nothing named, and off is the platform of today: the task that looks
            // for alerts is not on the clock and no push is sent. Three things have to be said before one is, and all three are the owner's: `enabled`;
            // `severities`, the ones that are sent, separated by commas (info, warning, critical -- any other word names nothing); and `project`, the push
            // project they are sent through, which is what a transport that sends is built and bound for. The transport bound today sends nothing
            // (App\Services\PlatformAdmin\PlatformAdminPushIsNotConfigured), so until another is bound nothing leaves this server whatever is written here.
            // An alert is told once while it stands and not once per run; a push carries the market, the code and a count and nothing else. What was told is
            // kept in `platform_alert_pushes`, so nothing is sent before `2027_02_21_172600_create_platform_alert_pushes_table` has run. To reverse: set
            // `enabled` to false. The next run is not made, and an alert that still stands is not told again if it is switched on once more.
            'push' => [
                'enabled' => filter_var(env('GCC_PLATFORM_ADMIN_ALERT_PUSH', false), FILTER_VALIDATE_BOOLEAN),
                'severities' => env('GCC_PLATFORM_ADMIN_ALERT_PUSH_SEVERITIES', ''),
                'project' => env('GCC_PLATFORM_ADMIN_ALERT_PUSH_PROJECT', ''),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Seller ledgers
    |--------------------------------------------------------------------------
    |
    | What a running balance on the seller ledger belongs to (E-17).
    |
    */

    'ledgers' => [
        // Off by default, and off means the platform of today: one chain per seller, so one `balance_after` running over everything the seller earned, whatever company sold
        // it and whatever currency it was in. That is right while a seller sells in one market, which is every seller on the live Saudi platform. When it is on, a chain is
        // named by the seller, the selling company and the currency: an entry reads the balance of its own chain, the row lock is taken on its own chain, and a reader can
        // ask for one chain's position instead of the sum of all of them (App\Services\Marketplace\LedgerChain). It has to be on before a seller earns in a second company or
        // a second currency, because until it is, those amounts are added together. Turning it on changes no figure on a ledger that holds one company and one currency, which
        // is what makes it safe to throw on the live Saudi ledger. Entries that name no currency belong to the base-currency chain, so years of unlabelled history stay in one
        // piece, and one that names no company either is read with the default store's company. The company is part of the key only where the table has a `legal_entity_id`
        // column (2026_11_27_100300 adds it to the entries, 2027_03_14_100000 to settlements and payout requests).
        //
        // WHILE IT IS ON A PAYOUT IS DRAWN FROM ONE BALANCE. A seller of one balance is asked nothing. A seller of more names the balance, is refused with each of them told when
        // they name none, and can take no more than that one holds; the reserve, its release, a failed transfer and a re-issue stay in it, nothing is converted between two, and
        // an employee restricted to a country decides the payouts of its company. The withdrawal of the old wallet is closed to a seller of more than one.
        //
        // BEFORE IT IS THROWN run `php artisan gcc:ledger:chains`, which writes nothing and lists what a person has to look at first: refunds labelled with a currency the
        // earning they reverse is not in (they would wait in a balance the earning was never in), entries of a second currency that name no company, and payouts drawn before
        // balances were told apart.
        'keyed_by_entity_and_currency' => filter_var(env('GCC_LEDGER_KEYED_BY_ENTITY_AND_CURRENCY', false), FILTER_VALIDATE_BOOLEAN),

        // Whether the seller's ledger follows an order that is edited. Off by default, and off means the platform of today: the ledger, the statement, the
        // reconciliation and the commission of the breakdown state a sale as it was placed, while the order, its payment and the shop's wallet state it as it was
        // edited. When it is on, an edit that is saved writes the difference as entries of its own (the earning and the commission, a credit or a debit each), in the
        // edit's own transaction and once per edit, and the commission recorded for the line moves with it (App\Services\Marketplace\TheLedgerFollowsAnEdit). No entry
        // is rewritten, and an order edited while it was off is left as it stands until it is edited again. It needs the table `order_item_commission_edits`; until its
        // migration has run it does nothing. To reverse: GCC_LEDGER_FOLLOWS_AN_EDIT=false. Entries already written stay, because the wallet was paid by them.
        'follows_an_edit' => filter_var(env('GCC_LEDGER_FOLLOWS_AN_EDIT', false), FILTER_VALIDATE_BOOLEAN),

        // The same question about the PLATFORM's own wallet (E-17.3). `admin_wallets` has held one row since the platform was built -- `admin_id` 1 -- and
        // every figure on it is a running total: commission earned, inhouse earning, delivery charge earned, tax collected, pending amount and withdrawn.
        // With a second market selling, riyals and dirhams are added into each of those six totals and NOTHING on the table records which was which, so
        // unlike the seller ledger they cannot be told apart again afterwards.
        //
        // Off by default, and off is `admin_id = 1` and nothing else -- the query every writer of this table has always made. The switch is read before
        // anything else, so not one extra statement is made and not one figure moves. With it on, the platform's share of an order is booked into the row
        // of the company the order was sold by and the currency it was sold in (App\Services\Marketplace\PlatformWalletChain), and the row every
        // installation already has -- both columns empty -- is the base chain, so years of Saudi money stay in one piece instead of a new row appearing
        // beside it. Turning it on moves no figure on a platform selling in one company and one currency, which is what makes it safe to throw on the live
        // Saudi wallet.
        //
        // It is dormant until `2027_01_24_100001_add_company_and_currency_to_admin_wallets_table` has run: without the two columns the chain is the one row
        // whatever this says.
        //
        // WHAT IT DOES NOT DO, both deliberately. It takes NO lock: the platform's wallet has never been locked, two concurrent deliveries can already lose
        // one another's increment, and narrowing which row they read changes nothing about that. And it does not change what a SCREEN shows -- the admin
        // dashboard's single card reads the base chain, which is the Saudi figures it has always shown; the platform's position across markets is reported
        // per company and currency by App\Services\PlatformAdmin\PlatformMarketFigures, which never adds two currencies together.
        'platform_wallet_keyed_by_entity_and_currency' => filter_var(env('GCC_PLATFORM_WALLET_KEYED_BY_ENTITY_AND_CURRENCY', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Account deletion
    |--------------------------------------------------------------------------
    |
    | What a customer's own account deletion does about the money the store still holds for them (E-08).
    |
    */

    'account_deletion' => [
        // Off by default, and off means the platform of today: a customer deletes their account through the app or the website while their wallet still
        // holds money or their loyalty points still stand, both routes answer that the account was deleted, and the two ledgers are left behind with
        // nobody left to name them. When it is on, the customer's own two routes refuse that deletion while either holding is at or above one halala, each
        // answering in the shape it already answers its ongoing-order refusal with. Turning it on takes away something a Saudi customer can do today, so it
        // is the owner's decision; the ledger rows are kept either way, which is the promise of E-08. Before turning it on, note that a customer cannot
        // clear a small residue themselves: wallet payment at checkout is all or nothing, this platform has no customer withdrawal, points below the
        // conversion minimum cannot be converted, and the only admin wallet action adds funds. So a refusal stands until somebody can zero the holding,
        // which is why the administrator's own deletion route is left unguarded, and why anonymising rather than refusing is the question for the owner.
        'refuse_while_balance_remains' => filter_var(env('GCC_REFUSE_ACCOUNT_DELETE_WITH_BALANCE', false), FILTER_VALIDATE_BOOLEAN),

        // Whether an ORDER is history a closed account has to go on naming (E-08, the clause the criterion is still short of). Off by default, and
        // off means the platform of today: an account that has never moved wallet money or loyalty points is REMOVED when it is closed, and a
        // finished order it placed is left naming a row that is gone -- `orders.customer_id` carries no foreign key and nothing re-parents an
        // order, so the order survives with a customer id nobody can resolve, and the oldest ones are the orders a store is most likely to be
        // asked about. An ongoing order already refuses the deletion outright at both customer routes, so what this decides is only the finished
        // ones. When it is on, an order counts the way a ledger movement counts: the account is ANONYMISED instead of removed, so the order still
        // names a real row and nothing of the person is left on it. Turning it on makes a live store begin KEEPING rows it has never kept -- how
        // long a closed customer's row may be held is a retention question for the owner and their legal advice, not an engineering one -- so it
        // ships off and nothing changes until somebody decides.
        'keep_the_row_an_order_names' => filter_var(env('GCC_KEEP_THE_ROW_AN_ORDER_NAMES', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'shipping' => [
        // H1-07: what a ROUTE costs, by weight and by the value of the goods, in the selling market's own currency and at three decimals.
        // `shipping_zones` rates a DESTINATION, in the platform's money, at two decimals -- and a route is not a destination: Riyadh to
        // Kuwait City and Kuwait City to Riyadh are two prices, from two warehouses, in two currencies, and a rate rounded to two decimals
        // loses a fils on every parcel in a dinar or a rial market. `cross_border_shipping_rates` holds a row per route and band and
        // `App\Services\Shipping\CrossBorderRouteRate` reads it. SHIPS OFF with an empty table, so every basket is charged exactly what
        // it is charged today: the zone rule where a zone serves the destination, the method's own cost otherwise. The rates are commercial
        // figures and are the owner's to enter; the code invents none.
        'cross_border_rates' => [
            'enabled' => filter_var(env('GCC_CROSS_BORDER_RATES', false), FILTER_VALIDATE_BOOLEAN),

            // Whether the admin screen that ENTERS those rates exists at all (H1-07, the owner's item 4 of the round-12 direction:
            // "prepare the shipping-route rate screen in the development environment, behind a closed switch"). A separate switch from
            // the one above, deliberately: that one decides whether a rate is CHARGED, this one whether anybody can type one. Off, the
            // routes are not there -- every one of them answers 404 -- so no shop reaches a screen nobody has decided to open.
            //
            // The two are independent on purpose, and the useful combination is this one on with the one above OFF: rates can be
            // prepared and reviewed while every basket is still charged exactly what it is charged today. Turning the one above on is
            // what makes a rate real, and the owner's words are that activating real rates or markets needs a later decision.
            'screen' => filter_var(env('GCC_CROSS_BORDER_RATES_SCREEN', false), FILTER_VALIDATE_BOOLEAN),
        ],

        // H1-06: the one engine that decides whether a basket may be shipped to a destination and whether that crosses a border. OFF as it
        // ships, and with it off the engine answers "local, allowed" for everything, so every checkout surface behaves exactly as today --
        // which is right for a platform serving one country: it has no cross-border question to answer. Turning it on is what says a second
        // country is open, and it only ever REFUSES: a product with no permission row (H1-03) and a route no carrier declares (H1-02) are
        // both read as no, so turning it on can never open a shipment that was closed.
        'cross_border' => [
            'enabled' => filter_var(env('GCC_CROSS_BORDER_SHIPPING', false), FILTER_VALIDATE_BOOLEAN),

            // H1-01: WHICH source market may sell into which destination. The engine above says whether the platform asks the question at
            // all; this says which answers are yes, and it ships EMPTY -- so with the engine on, every storefront sells inside its own
            // country and nothing else, which is the requirement's own default. One entry per SOURCE market, listing the destinations it
            // may sell into; `*` means every destination this platform serves, and is a deliberate decision rather than a shortcut:
            //
            //   'SA' => ['KW', 'BH'],
            //
            // A source market selling into its own country is always open and needs no entry: that is not a cross-border sale. The list is
            // what the owner writes down before a release; a pair opened or closed by a person afterwards is a row in
            // `storefront_destination_pairs`, which wins over this list for that pair alone and records who changed it.
            'pairs' => [],

            // The kill switch, and it fails CLOSED rather than open. True refuses every cross-border destination whatever the list and
            // whatever anybody has opened, so cross-border selling can be stopped in one environment variable without editing six lists
            // and without turning the whole engine off -- which would stop the REFUSALS too, since the engine answers "local, allowed" when
            // it is off. It is the switch to reach for when a border closes overnight.
            'closed' => filter_var(env('GCC_CROSS_BORDER_CLOSED', false), FILTER_VALIDATE_BOOLEAN),
        ],

        // H1-04: regulated health and pharmaceutical goods, which do not cross a border because a courier flies there. OFF as it ships,
        // and `off` is a position rather than an empty list: a platform selling inside one country holds no export licence and needs none.
        // In `strict` mode App\Services\Shipping\RegulatedShippingGate refuses a FOREIGN destination for a product nobody classified --
        // no category means refused -- and, for a product these lists name, asks for a recorded clearance: a reference on the product's
        // destination permission row (H1-03) plus a person whose role carries `clearance_module`. A carrier covering the route changes
        // none of it. Which classes may cross which border, and who may approve the list, is the owner's Q-13; the lists ship empty, so
        // turning the mode on without them refuses only what nobody has classified.
        'regulated' => [
            'mode' => env('GCC_REGULATED_SHIPPING_MODE', App\Services\Shipping\RegulatedShippingGate::MODE_OFF),

            // The admin module a person must hold before a clearance they recorded counts. Role 1 always may.
            'clearance_module' => env('GCC_REGULATED_SHIPPING_CLEARANCE_MODULE', 'catalog'),

            // The owner's lists. A product is regulated when one of them names it: its category, a word in its name, or its brand.
            'category_ids' => [],
            'name_patterns' => [],
            'brand_ids' => [],

            // Per destination, merged with the lists above so a global rule is never lost by naming a country:
            //   'AE' => ['mode' => 'strict', 'category_ids' => ['12'], 'name_patterns' => [], 'brand_ids' => []],
            'destinations' => [],
        ],

        // H1-09: customs duty on a cross-border order. A duty rate is not a thing a shop may invent -- it belongs to the destination's
        // tariff, it turns on what the goods are and where they were made, and it is the owner's to give per route with a competent source
        // behind it (Q-11). So the routes below ship EMPTY, and every cross-border route therefore answers "not quoted", which is the
        // honest answer: App\Services\Shipping\CustomsDutyQuote tells "not quoted" from "nothing payable" because a zero is an ANSWER --
        // it says the goods cross free -- and a platform that records zero where it means "we do not know" charges the customer nothing and
        // then has them handed a bill at the door.
        //
        //   'off'      the default: there is no duty on this platform, which is the truth for a shop selling inside one country
        //   'declare'  a cross-border order carries its quote, and an unquotable route says so; nothing is refused
        //   'strict'   a cross-border order on a route nobody has written a rule for is REFUSED before payment (the requirement's own rule)
        //
        // An unrecognised value is read as `off`, so a typo never starts refusing orders.
        'duty' => [
            'mode' => env('GCC_CUSTOMS_DUTY_MODE', App\Services\Shipping\CustomsDuty::MODE_OFF),

            // One entry per route, keyed `SOURCE:DESTINATION`; `*` on either side means any country, and the exact route wins over a
            // wildcard. Each needs BOTH a rate and a payer to be a quote at all, because who pays is a commercial term and not a rounding:
            // the buyer settling with the carrier at the door and the seller paying up front are different prices and different promises.
            //
            //   'SA:KW' => ['percentage' => 5, 'payer' => 'buyer_on_delivery', 'de_minimis' => 100],
            //
            // `percentage` 0 is a real answer where somebody wrote it down (these goods cross free); a missing one is not. `de_minimis` is
            // the destination's threshold, under which a parcel enters free, read in the order's own currency -- converting it here would
            // invent a rate. `payer` is `buyer_on_delivery` or `seller`.
            'routes' => [],
        ],

        // h:189: the tax of a cross-border order is NAMED before payment: the selling company's country, the name and the rate that are in the total. Which tax a
        // route ought to carry is a legal reading (Q-11) and is not worked out anywhere.
        //
        //   'off'      the default: the checkout shows an amount of tax, as it always has
        //   'declare'  the tax is named, and a route nobody has confirmed says so; nothing is refused
        //   'strict'   an order on a route nobody has confirmed is refused before payment
        'tax' => [
            'mode' => env('GCC_CROSS_BORDER_TAX_MODE', App\Services\Shipping\CrossBorderTax::MODE_OFF),

            // What a qualified reviewer confirmed, one entry for each `SOURCE:DESTINATION`, with no wildcards. It can only CONFIRM the rates that are charged: an entry
            // with other rates, such as none on an export, or without its reviewer and date, counts as no entry until the tax calculation itself charges that.
            //
            //   'SA:KW' => ['rates' => [15], 'reviewed_by' => '...', 'reviewed_on' => '2027-01-31'],
            'routes' => [],
        ],
    ],

    'wallet' => [
        // The UNIT a wallet order debit is counted in (E-16). `App\Services\Customer\WalletOrderDebit` has always rounded the stored
        // amount half up to TWO places, once, for the check and the debit alike -- which is the riyal's, the dirham's, the Qatari riyal's
        // and the dollar's smallest coin, and is ten times COARSER than the smallest coin of the Kuwaiti dinar, the Bahraini dinar and
        // the Omani rial, all of which have three places (ISO 4217, and `storefronts.currency.decimals` above says so). In those three
        // markets an order of 10.015 was checked and debited as 10.02: a figure the customer's own money cannot express, and a ledger row
        // that is not the order's amount.
        //
        // OFF as it ships: every market's wallet debit rounds at two places exactly as it always has, and the switch is read before
        // anything else, so not one query is made. With it on, a request served from a storefront that sells in its own currency rounds
        // at THAT currency's places and every other request -- a panel, a queue worker, a console command, and every request while the
        // storefronts are off -- still rounds at two. Saudi Arabia, the United Arab Emirates and Qatar therefore round at two whatever
        // this says.
        //
        // The places come from `StorefrontCurrency::decimalsOf()`, which is the one authority on how many places a currency has, and
        // never from `decimal_point_settings`: that is a display choice whose own admin field allows 0, and reading it as a money unit is
        // the defect `ATopUpCreditsWhatWasPaidTest` already measures on the top-up path.
        //
        // What this does NOT reach: the point-of-sale tills as they ship, each of which debits a figure of its own until
        // `pos.how_a_till_counts_a_sale` below brings them to this rule; what a point is worth (LF-1, LF-2, `loyalty.point_value`); and how
        // the order edits, the refund desk, the referral reward and the points reach the wallet, which is
        // `how_a_stored_figure_reaches_the_wallet` below.
        'debit_in_the_markets_minor_unit' => filter_var(env('GCC_WALLET_DEBIT_IN_THE_MARKETS_MINOR_UNIT', false), FILTER_VALIDATE_BOOLEAN),

        // The same question on the CREDIT side (E-16). There are FIVE writers of a wallet balance -- CustomerWalletWriter,
        // CustomerTrait::createWalletTransaction, CustomerManager::create_wallet_transaction, OrderManager::createWalletTransaction and
        // WalletTransactionRepository::addWalletTransaction -- and each computed its credit where it stood, unrounded, so a points
        // conversion, a refund and a referral reward of one amount reached the ledger as three amounts depending on the path, and in
        // Kuwait, Bahrain and Oman a credit could carry more places than the currency has coins for.
        //
        // OFF as it ships, and off is stronger here than on the debit side: an amount is handed straight back, NOT rounded at two places,
        // because a credit has never been rounded at all and rounding it "by default" would move money on every path that reaches a
        // writer. Not one query is made while it is off. With it on, all five writers round their credit half up through the one helper
        // (App\Services\Customer\WalletMinorUnit::credited) at the places of the currency the storefront being served sells in, and
        // every other request -- a panel, a queue worker, a console command, and every request while the storefronts are off -- rounds at
        // two, which is Saudi Arabia, the United Arab Emirates and Qatar whatever this says.
        //
        // What it does NOT settle: WHAT a point is worth, which is still two formulas and is LF-1 and LF-2 of open financial decision 1 --
        // this rounds whatever they answer; the add-fund BONUS, which is added to the balance beside the credit and is not rounded here; and
        // the DEBIT of any writer that does not come through WalletOrderDebit, which the point-of-sale tills do only under
        // `pos.how_a_till_counts_a_sale` below.
        'credits_in_the_markets_minor_unit' => filter_var(env('GCC_WALLET_CREDITS_IN_THE_MARKETS_MINOR_UNIT', false), FILTER_VALIDATE_BOOLEAN),

        // How a figure the platform STORES reaches the wallet (e:396, e:397). The balance is kept in the platform's own money, and so are the
        // two amounts an order edit leaves behind, a refund request's amount, the referral reward, and points while the rule in force counts
        // them in dollars. The writer divides what it is handed by the default currency's rate, and each path answered that in its own way.
        // The measured table is in `App\Services\Customer\HowAStoredFigureReachesTheWallet`: in a store of several currencies with the riyal
        // at 3.75, an edit that gave 40 back credited the customer 10.67 while the seller's earning fell by 40, and a due of 60 took 16 out of
        // the wallet while the platform booked 60. The refund desk and the referral reward multiplied by the rate first, through a floor at
        // the decimals the shop SHOWS, so a refund of 33.3355 credited 33.33 in a riyal store that shows two.
        //
        //   'order_edits_as_stored'    the default: the two movements of an order edit go in as stored, every other path as today
        //   'as_each_path_does_today'  every path exactly as before, to the digit
        //   'every_path_as_stored'     every path goes in as stored, and the points, refund and referral credits come out of one helper
        //
        // IN FORCE for the reason decisions 4 and 11 are: on a store that sells in one currency the rate is 1, so the default and today are
        // one figure there, which `HowAStoredFigureReachesTheWalletTest` measures over a spread of amounts and displayed decimals. No Saudi
        // wallet moves. `every_path_as_stored` does not ship, because the floor it ends is taken in a store of one currency too: it moves an
        // amount finer than the decimals shown by less than one unit of the last of them.
        //
        // An UNRECOGNISED value is read as `as_each_path_does_today`: a typo must not carry a decision. To reverse:
        // GCC_HOW_A_STORED_FIGURE_REACHES_THE_WALLET=as_each_path_does_today. The record is docs/gcc/DECISIONS.md.
        'how_a_stored_figure_reaches_the_wallet' => env(
            'GCC_HOW_A_STORED_FIGURE_REACHES_THE_WALLET',
            App\Services\Customer\HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED,
        ),
    ],

    'pos' => [
        // How a till counts what a sale costs (e:257, e:395, half of D18). One cart that comes to 272.849 is charged 272.84 at the two panel
        // tills, which floor, 272.849 at the seller app's, which does not round, and 272.85 by the checkout's wallet debit, which rounds half
        // up once. Where the shop's currency has a rate, a stored 10.01 is charged 10.008 at a panel till and 10.01 at the checkout. The table
        // and the reasoning are in `App\Services\Pos\HowATillCountsASale`.
        //
        //   'as_each_till_does_today'  the default: each till's own figure, unchanged to the digit, with the same queries
        //   'as_the_checkout_does'     what the sale costs is worked out in the stored unit and rounded half up once, at the places the
        //                              checkout's wallet debit uses. That one figure is the order's amount, what a sale that is not cash
        //                              records as paid, what the balance is checked against and what the wallet is debited. The order's tax,
        //                              each line's and each tax row's are whole minor units and add up, the remainder going to the line that
        //                              lost the most. Cash at the figure the till shows is accepted and recorded as paid in full. A tax
        //                              switched off by the admin is no longer charged at the panel tills, as the checkout never charged it.
        //                              A counter sale's receipt and invoice print the order's own amount as the total, and no longer the sum
        //                              of its unrounded parts.
        //
        // The places are two, and three for a dinar or an Omani rial only where that market sells in its own currency AND
        // `wallet.debit_in_the_markets_minor_unit` above is on -- the checkout's rule, asked in the market of the goods on the counter.
        //
        // It ships on the default because the other reading moves what a Saudi till charges by up to a halala a sale. Sales already recorded
        // are never rewritten by either; only the total printed on their papers follows the setting. To reverse:
        // GCC_HOW_A_TILL_COUNTS_A_SALE=as_each_till_does_today. An unrecognised value is read as the default.
        'how_a_till_counts_a_sale' => env(
            'GCC_HOW_A_TILL_COUNTS_A_SALE',
            App\Services\Pos\HowATillCountsASale::AS_EACH_TILL_DOES_TODAY,
        ),

        // Whether a sale at a shop's till that the customer paid from their wallet is owed to the shop. Off by default, and off means the platform of today: the
        // wallet is debited, the platform keeps the money and nothing records that the shop is owed it. When it is on, the till writes what a website order paid in
        // advance writes: a transaction row on hold and the same amount in the platform's pending money. It is settled at delivery, or at once where the goods were
        // handed over at the counter; a cancellation closes the row and a refund charges the shop (App\Services\Settlement\AWalletSaleAtAShopsTill). No commission is
        // taken, because no till charges one. The setting is asked only when a sale is written. Sales made before are never paid out by it:
        // `php artisan pos:wallet-sales-owed` lists what is owed for them and changes nothing.
        // What the owner chose with the money rules of the panel (App\Services\Money\MoneyRules) comes before this line, which stands until they do.
        // To reverse: GCC_POS_WALLET_SALE_IS_OWED_TO_THE_SHOP=false. Rows already written still settle.
        'a_wallet_sale_is_owed_to_the_shop' => filter_var(env('GCC_POS_WALLET_SALE_IS_OWED_TO_THE_SHOP', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'refunds' => [
        // How many units a return that names NO order line may put back on the shelf. `RestockBudget` caps every other restock at the
        // order line's own quantity; this is the one case it cannot reach, because the line IS the cap. The case is reachable by design:
        // `ReturnLogisticsService::lineThisReturnIsFor()` answers null rather than guess which of two lines of one product came back, and
        // the receipt then restocked the TYPED quantity in full -- 14 units put back against an order of 13, one unit of stock created
        // from nothing. The table and the reasoning are in `App\Services\Marketplace\WhatAReturnWithNoLineRestocks`.
        //
        //   'as_today'                       the typed quantity goes on the shelf, uncapped
        //   'nothing_until_a_line_names_it'  the default: the goods are RECEIVED and nothing is restocked; `refused` carries the reason so a person
        //                                    decides where the units go -- the same shape as the cross-border refusal beside it (H1-13)
        //
        // The stricter reading is the default since stage 1 of the repairs (OPS-03, OPS-20): nothing goes on the shelf that nobody can count. A return
        // that names its line is capped by the budget on both readings. To reverse: GCC_WHAT_A_RETURN_WITH_NO_LINE_RESTOCKS=as_today. An
        // unrecognised value is read as `as_today`, so a typo never silently refuses a restock.
        'what_a_return_with_no_line_restocks' => env(
            'GCC_WHAT_A_RETURN_WITH_NO_LINE_RESTOCKS',
            App\Services\Marketplace\WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT,
        ),

        // Whether cancelling an order pays the customer's wallet back (E-13, finding E04-F10; e:331). Today a POS sale paid with the wallet
        // refunds itself and any other wallet-paid order does not: the customer keeps waiting until somebody refunds it by hand. Each answer
        // has a cost -- automatic means an operator's click moves money, manual means a forgotten refund stays with the platform -- so it is
        // the owner's decision: docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 3.
        //
        //   'manual_as_today'          the default: only a POS wallet sale refunds itself, exactly as the platform runs now
        //   'every_paid_cancellation'  option A: any cancelled order that was paid gives the wallet all it still holds, whatever paid for it
        //   'wallet_payments_only'     option C: what came out of the wallet goes back into it by itself, and what came in any other way is
        //                              given back by hand, the way it came in
        //
        // Under either option it is one rule for the six places that can cancel an order: both panels, both seller APIs (the newer one on two
        // screens) and the delivery-man app. Under the default the seller APIs and the delivery-man app give nothing back, a counter sale
        // included, as they never have.
        //
        // Four things hold under every value, because none of them is a choice: an order is paid back ONCE, so one whose payment has gone
        // back is not reopened and no refund request on it is marked refunded; what the refund desk gave back before the cancellation comes
        // off first; a guest's order never pays a wallet; and a credit the wallet refuses is told to whoever cancelled the order and written
        // in the audit trail. An unrecognised value is read as the default.
        'when_a_cancellation_refunds_the_wallet' => env(
            'GCC_CANCELLATION_REFUNDS_THE_WALLET',
            App\Services\Refund\WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY,
        ),

        // Whether a refund gives the shop's wallet back the commission of what was refunded. Off by default, and off means the platform of today: the wallet is
        // charged everything the customer gets back and is left paying commission on goods it took back, while its ledger is given that commission. When it is on, the
        // wallet gets back what the ledger does, never more than the order was charged, and the platform's own commission goes down by the same amount
        // (App\Services\Refund\TheCommissionOfARefund). The refund of a line sold with a coupon the shop bears then takes the whole line off the ledger, coupon and
        // all, because the shop never had that money. Refunds paid before are not touched, and no later refund makes up for them. It needs the column
        // `refund_transactions.commission_given_back`; until its migration has run it does nothing. To reverse: GCC_REFUND_GIVES_THE_COMMISSION_BACK=false. What was
        // given back stays given.
        'the_shop_gets_the_commission_back' => filter_var(env('GCC_REFUND_GIVES_THE_COMMISSION_BACK', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a gateway refund is counted in the smallest coin its currency actually has (D2-10). The rule is the decision "An amount is stored
        // and compared in its own currency's minor unit (d:614)" in docs/gcc/DECISIONS.md, which covers this row and the two payment rows below.
        // `App\Services\MyFatoorah\RefundService` rounded every refund to two decimals and compared the headroom in whole halalas, which
        // is the riyal's unit. `storefronts.currency.decimals` above says the Kuwaiti dinar, the Bahraini dinar and the Omani rial have
        // THREE (ISO 4217), and MyFatoorah is a Kuwaiti gateway, so two measured defects were reachable rather than theoretical: a refund
        // of 10.234 KWD was sent and stored as 10.23 -- four fils the customer is owed and does not get -- and a payment of 10.005 read as
        // 10.01 of headroom, five fils MORE than was ever paid, so the platform could refund more than it took.
        //
        // OFF as it ships: every refund is rounded at two places and compared in halalas exactly as it always has been, the switch is read
        // before anything else, and not one currency is looked up. With it on, the amount asked for and the headroom left are both taken
        // DOWN to the currency's own places -- never up, because a cap that rounds up is not a cap -- and an amount equal to the headroom is
        // still allowed while one coin more is refused. SAR, AED and QAR are two places whatever this says, because those currencies have
        // two, so Saudi Arabia, the United Arab Emirates and Qatar do not move either way.
        //
        // The places come from `App\Services\Storefront\StorefrontCurrency::decimalsOf()`, the one authority on how many places a currency
        // has and the same one the provider shipments, the Odoo postings and the wallet debit read.
        //
        // What this deliberately does NOT touch: `App\Services\MyFatoorah\Money` and every payment VERIFICATION path. That class compares the
        // amount that decides whether a payment is accepted, where an answer that is wrong by a halala releases an order that was underpaid,
        // so it has a row of its own: `payments.myfatoorah_amounts_in_the_currencys_minor_unit`.
        'gateway_refunds_in_the_currencys_minor_unit' => filter_var(
            env('GCC_GATEWAY_REFUNDS_IN_THE_CURRENCYS_MINOR_UNIT', false),
            FILTER_VALIDATE_BOOLEAN,
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification accounts per market (I1-01, I1-02)
    |--------------------------------------------------------------------------
    |
    | Off by default: every e-mail, one-time code, WhatsApp message and push leaves through the one account this installation has, exactly as
    | today. When it is on, and only once `notification_channel_profiles` exists, a market with an ACTIVE row of its own for a channel sends
    | that channel's messages through that account -- its own mail host and from address, its own SMS gateways, its own WhatsApp inbox, its
    | own push credentials -- and a market with no row of its own uses the shared row, which is what every market does until an operator
    | writes one. The table ships empty, so turning the switch on alone changes nothing either.
    |
    | A market's own account is the WHOLE answer for its channel: a Kuwaiti one-time code may not go out through a gateway the Saudi account
    | happens to have enabled. Credentials are stored encrypted and are never in a response or a log; `php artisan gcc:notification-readiness`
    | reports what each market would send through and what is missing, without printing a secret.
    |
    */

    // How long the records of this programme are kept (I2-01, I2-05). The rules themselves, and why each one is what it is, are in
    // App\Services\Retention\LegalRecordRetention; only the budgets are settings.
    'retention' => [
        'legal' => [
            // Days after which a legal text that is still a DRAFT and was NEVER approved may be removed. Zero means never, which is what
            // it ships as and what every installation keeps until somebody chooses otherwise. A text that was ever approved, published,
            // archived or revoked is kept for good whatever this says: an acceptance row points at it by id, version and hash.
            'draft_days' => (int) env('GCC_LEGAL_DRAFT_RETENTION_DAYS', 0),
        ],
    ],

    'referral' => [
        // What the first-order referral reward PAYS, when five writers disagree about the unit (E-16, finding R-039). The measured
        // table is in `App\Services\Referral\WhatAReferralRewardPays`: with the setting at 10 and a SAR default of 3.75 per USD,
        // the shared writer in `OrderManager` leaves 10.00 in the ledger and the other four sites leave 2.67, because the ledger is
        // stored in USD, every wallet writer divides by the default currency's rate, and only the shared writer multiplies by it
        // first. The referrer is paid the reward or a quarter of it according to which surface marked the order delivered.
        //
        //   'one_figure_for_every_writer'  the default since 2026-12-21: every site hands the writer the shared writer's figure,
        //                                  so the ledger stores the setting and the referrer is paid what the operator typed
        //   'as_each_writer_does_today'    the table as it runs, site by site: 10.00 or 2.67 by which surface delivered
        //
        // DECIDED 2026-12-21, under the owner's delegation of the open decisions, and it changes nothing on this platform as it is
        // configured: on a single-currency store the rate is 1 and all five writers agree on every reward the decimals it shows can
        // hold, which `EveryReferralWriterPaysOneFigureTest::test_the_two_readings_agree_on_a_single_currency_store` measures at every
        // site. A reward typed finer than that is the one exception: the shared writer's figure is cut at those decimals and the raw
        // setting is not (33.33 against 33.3355), until `gcc.wallet.how_a_stored_figure_reaches_the_wallet` says every path goes in as
        // stored. What it ends is a referrer being paid 10.00 or 2.67 for the same order, the same referrer and the same setting,
        // according to which surface marked the order delivered -- and in the two routes that call BOTH writers, by which call happens
        // to come first.
        //
        // An UNRECOGNISED value is still read as `as_each_writer_does_today`, deliberately: a typo must not carry a decision. Here that
        // costs consistency rather than money -- the fallback pays LESS, never more. To reverse:
        // GCC_WHAT_A_REFERRAL_REWARD_PAYS=as_each_writer_does_today. The record is docs/gcc/DECISIONS.md and
        // docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 11.
        'what_a_referral_reward_pays' => env(
            'GCC_WHAT_A_REFERRAL_REWARD_PAYS',
            App\Services\Referral\WhatAReferralRewardPays::ONE_FIGURE_FOR_EVERY_WRITER,
        ),
    ],

    'couriers' => [
        // Whether what a rider earned and the cash they hold are kept in EACH CURRENCY the orders were in (i:140, GCC-15). Off by default, and off means the
        // platform of today: one wallet, to which every delivery adds, so 10.500 dinars and 100 riyals make 110.500 of nothing. When it is on, an order
        // sold in another currency is added to the rider's balance in that currency (`deliveryman_balances`), and the wallet row every rider has goes on
        // being the platform's own money, with every balance already on it left as it stands. A hand-over of cash and a withdrawal name ONE currency and are
        // checked against, and taken off, that one; the push to the rider prints its sign and its decimals; the panels, the exports and the apps show a
        // line for each currency held, and no figure is the sum of two.
        //
        // It is dormant until `2027_03_11_100000_keep_a_riders_money_in_each_currency` has run. Anything but true reads as off.
        //
        // To reverse it, settle first and switch after: collect the cash and decide the withdrawals of every balance in another currency, then turn it
        // off. The screens read the wallet alone again, so a balance left behind is kept on its row but shown nowhere. A withdrawal already filed in
        // another currency is still settled in it.
        'cash_is_kept_per_currency' => filter_var(env('GCC_COURIERS_CASH_IS_KEPT_PER_CURRENCY', false), FILTER_VALIDATE_BOOLEAN),
    ],

    // Whether a campaign offers coupons of the markets it runs in (i:357; `App\Services\Commerce\CampaignCoupons`).
    //
    // Off by default, and off no campaign has a coupon and no coupon asks for one. On, the campaign screen links coupons that exist, for an
    // employee who holds the coupon permission as well and in the markets they work in, and a linked coupon redeems, on the website, in the
    // app and at the three tills, only while a campaign that names it is live in that coupon's market. Its amounts, currency, limits, items
    // and budget stay its own; a campaign has no budget. It needs `2027_03_16_100000_create_experience_campaign_coupons_table`.
    //
    // To reverse it, first pause the coupons that are linked and should not redeem without their campaign: switched off, no link is read and
    // each of them is an ordinary coupon again.
    'campaigns' => [
        'coupons' => [
            'enabled' => filter_var(env('GCC_CAMPAIGN_COUPONS', false), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    // Who pays for a discount: the platform, the shop, or both in parts fixed beforehand (docs/gcc/WHO-PAYS-FOR-A-DISCOUNT.md).
    //
    // On, once 2027_03_25_100000 has run: what each party bears of a coupon and of a set is written on the order when it is placed, a shop pays for nothing of the
    // platform's it has not agreed to, and the settlement, the seller ledger, a refund and the reports keep to that record. Off, or before the migration, every
    // order is placed and settled as it was before. An order that has the record keeps to it whatever this says.
    'discounts' => [
        'shares' => [
            'enabled' => filter_var(env('GCC_DISCOUNT_SHARES', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    'coupons' => [
        'limits' => [
            // I1-14. OFF by default and the whole feature is dormant behind it: no ledger row is written, no cap and no budget is read,
            // and `OrderManager::countCouponUses` counts the customer's order groups exactly as it always has.
            //
            // When it is on, a coupon's redemptions are recorded in `coupon_redemptions` (one row per coupon and order group) and two
            // columns of `coupons` are honoured: `total_uses_limit`, how many times the coupon may be redeemed in total, and `budget`,
            // how much discount it may give away in the money of its own storefront. Both are NULL on every coupon that exists, and null
            // means no limit -- an administrator who has typed no cap has capped nothing.
            //
            // The per-customer limit and the first-order rule are then counted in ONE STORE (GCC-17), so a customer may use a welcome coupon
            // once in each. Uses from before the switch are read from the orders themselves; a total cap or a budget counts them only after
            // `php artisan coupons:record-past-uses --write`.
            'enabled' => filter_var(env('GCC_COUPON_LIMITS', false), FILTER_VALIDATE_BOOLEAN),
        ],

        // WHAT A COUPON APPLIES TO, beyond the seller it already names (I1-13, GCC-17;
        // `App\Services\Coupon\CouponEligibleItems`).
        //
        // `coupons.seller_id` is the only eligibility a coupon has ever had -- null for the shop's own goods, 0 for every seller, an id
        // for one seller -- so a coupon could not be limited to a product, a category or a brand, and the eligible subtotal a discount
        // is worked out of was every line of the matching SELLER. A campaign for one brand discounted the whole cart.
        //
        // With this on, a coupon's `eligible_items` column (additive, nullable, added by
        // `2027_01_21_100001_add_eligible_items_to_coupons_table`) holds `{"products":[…],"categories":[…],"brands":[…]}`, and only the
        // lines it covers count towards the coupon's eligible total and its discount. The three kinds are a UNION: a coupon naming a
        // brand and a product covers a line of either. A coupon with no rule, or a rule naming nothing, covers every line its seller
        // rule already covered -- which is every coupon that exists.
        //
        // OFF as it ships, and off it costs one config read and asks the database nothing: no coupon's discount moves by a halala.
        // Turning it on changes what a coupon gives away, which is a commercial decision and the owner's.
        'eligible_items' => [
            'enabled' => filter_var(env('GCC_COUPON_ELIGIBLE_ITEMS', false), FILTER_VALIDATE_BOOLEAN),
        ],

        // Whether a PERCENTAGE coupon is judged by the discount it would give rather than by its figure of per cent (the owner's decision
        // of 2026-11-26). `OrderManager::getTotalCouponAmount` refuses a coupon whose `discount` is larger than the eligible total, and
        // for a percentage coupon that column holds a figure of PER CENT: 31 means 31 per cent, and it was being compared with an amount
        // of money. So a 31% coupon is refused on a cart of 30 and applied to a cart of 100, and the customer is told the minimum purchase
        // was not reached -- which is not the rule that refused them and is not true of their cart.
        //
        // ON, the share is computed first (`eligible x per cent / 100`, capped by `max_discount`, exactly as it always was) and THAT is
        // what the limits are judged against. A money coupon is unaffected: its figure and its discount are the same number, so every cart
        // it refuses today it still refuses, with the same sentence.
        //
        // OFF, which is how this ships, because it changes what a customer is charged: every percentage coupon on a cart worth less than
        // its figure of per cent stops being refused and starts taking its share, and on a platform that converts from a base currency
        // (the riyal at 3.75) the eligible total is in the stored unit, so a 30% coupon currently refuses every cart under 112.50 riyals.
        // The owner has approved the correction and NOT its release.
        'percentage_of_the_eligible_total' => filter_var(env('GCC_COUPON_PERCENTAGE_OF_ELIGIBLE_TOTAL', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'notifications' => [
        'profiles' => filter_var(env('GCC_NOTIFICATION_PROFILES', false), FILTER_VALIDATE_BOOLEAN),

        // Whether an admin PUSH BROADCAST asks the marketing stop before it is published (I1-07). OFF, which is the platform of today: a
        // broadcast is published to the topic of every market it names, whatever state those markets are in.
        //
        // On, a market that may not sell -- paused in any mode, a draft, ready but not active, or without what it needs to sell -- is not
        // published to, because a broadcast is classified `push`/`notification` = MARKETING and a marketing message to a market that cannot
        // take an order invites a purchase nobody can make. The broadcast is still STORED for every market it names, so it stays in those
        // customers' in-app list and is theirs to read once the market sells again; only the push is withheld. An operator whose chosen
        // markets are all stopped is told the send failed, rather than reading "sent successfully" about a message that reached nobody.
        //
        // It is a switch of its own, and off, for a reason that is not caution for its own sake: the existing behaviour is what five tests
        // of `BroadcastMarketTest` pin through the real admin route, and on an installation whose storefront LIFECYCLE table has not been
        // migrated every non-default market reads as a DRAFT -- so switching this on before that migration would withhold every
        // market-targeted broadcast. Turning it on is the operator's decision, taken once their markets carry real lifecycle records.
        //
        // An UNMARKED broadcast goes to the platform-wide topic and, while storefronts are on, to the own topic of each market that may sell:
        // a market that may not is left out of it whatever this switch says. The platform-wide topic belongs to the default market, so it is
        // withheld only while this is on AND the default market may not sell; another market that is paused never keeps a broadcast from it.
        'broadcast_asks_the_marketing_stop' => filter_var(env('GCC_NOTIFICATION_BROADCAST_ASKS_THE_MARKETING_STOP', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a broadcast of the DEFAULT market goes to the platform's old topic (`sixvalley`) as well as to that market's own
        // (`sixvalley_SA`), i:113. It says something only while storefronts are on. OFF, which is how it ships: the broadcast goes to the
        // market's own topic alone, and an app build older than the market topics, which holds only the old one, does not hear it.
        //
        // On, both are told, and a device that holds both is told once. A build that holds only the old topic shows only the default shop,
        // so no other market's broadcast ever goes there. IT IS A TRANSITION: switch it on together with storefronts, and off again when
        // the oldest build still supported subscribes to its market's topic. Devices on the old topic were never asked whether they want
        // offers, so it is not the place to keep sending from.
        'default_market_also_on_the_platform_topic' => filter_var(env('GCC_NOTIFICATION_DEFAULT_MARKET_ALSO_ON_THE_PLATFORM_TOPIC', false), FILTER_VALIDATE_BOOLEAN),

        // How many attempts ONE message gets (I1-09). It ships at 1 -- one attempt, no retry, which is exactly what this platform does
        // today: `PushNotificationTrait::sendNotificationToHttp()` catches and returns false, and `EmailTemplateTrait`'s catch block is
        // EMPTY, so a transient failure (an SMTP connection reset, an FCM 503, a token minted a second before it expired) simply lost the
        // message. Raising it is the operator's decision; the first test asserts that at 1 nothing changed. Capped at 5, because a
        // notification is often sent inside a web request.
        'attempts' => (int) env('GCC_NOTIFICATION_ATTEMPTS', 1),

        // Milliseconds to wait before each further attempt, multiplied by the attempt number. ZERO by default and deliberately: a backoff
        // that holds a web request open is a worse failure than the one it is recovering from. A queue worker may set one.
        'retry_delay_ms' => (int) env('GCC_NOTIFICATION_RETRY_DELAY_MS', 0),

        // Whether a market may have its own WORDING for a notification, not only its own translation (I1-03). OFF, which is the platform
        // of today: `notification_messages` holds one row per (user_type, key) for the whole installation and every market is told the
        // same thing in the same words.
        //
        // On, and once `2027_01_10_100000_add_storefront_to_notification_messages_table` has run, a row naming a country is that market's
        // own wording for that message and the resolution order is the one I1-03 states -- the market's row in the recipient's language,
        // then the GLOBAL row in that language (so an untranslated override does not send another language's words), then the market's own
        // untranslated words, then the global ones. A market with a row of its own may also switch that message OFF for itself.
        //
        // The DEFAULT market is always read as the global row, so Saudi wording cannot be moved by this even by writing an SA row.
        //
        // The same switch governs the E-MAIL half of the requirement, and once
        // `2027_01_11_100000_add_storefront_to_email_templates_table` has run as well: a row of `email_templates` naming a country is that
        // market's own template for that `(user_type, template_name)`. There the unit is the ROW and not the field
        // ({@see App\Services\Notification\MarketEmailTemplate}), so an e-mail is never assembled out of two markets' templates, and an
        // override whose `status` is 0 is read as not written -- the platform's template is sent, because a template screen must not be
        // able to stop an order confirmation.
        'market_templates' => filter_var(env('GCC_NOTIFICATION_MARKET_TEMPLATES', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a message's identity is claimed before it is sent, so a replay of one business event sends nothing twice (I1-09).
        // OFF, which is the platform of today: a queue worker running one order status job twice sends the customer two identical
        // pushes, and nothing downstream can tell that from two real status changes.
        //
        // What turning it on BUYS: one push and one e-mail per recipient per business event, enforced by the unique key on
        // `notification_send_attempts (idempotency_key, attempt)` rather than by a read, so two workers cannot both pass it.
        //
        // What turning it on COSTS, and why it is the operator's decision rather than a default: the identity of a notification is
        // (order, recipient, which message), NOT the rendered text -- see `App\Services\Notification\MessageIdentity` for why hashing
        // the text would switch the whole mechanism off without saying so -- so an order put BACK into a status it has already been
        // notified about does not notify again. At-most-once per status, in exchange for no duplicates.
        //
        // It also does nothing at all until `2027_01_09_100000_add_idempotency_key_to_notification_send_attempts` has run.
        'idempotency' => filter_var(env('GCC_NOTIFICATION_IDEMPOTENCY', false), FILTER_VALIDATE_BOOLEAN),

        // Whether the two VENDOR messages the key map has never answered are sent (owner-decisions item 18):
        // `order_edit_due_payment_message`, which `OrderManager::sendPushNotificationAfterDuePayment()` raises when the customer pays the
        // due amount of an edited order, and `refund_request_message`, which `RefundListener` is meant to choose when a refund is
        // REQUESTED.
        //
        // OFF, which is the platform of today, to the message: `PushNotificationTrait::pushNotificationMessage()`'s map carries neither
        // key, so the lookup reads no row, `sendOrderNotification()` finds no message and the vendor is told nothing -- while the admin's
        // push-message screen offers both for editing and `InstallationTrail` seeds one of them, so an operator who switched them on
        // believes both are being sent. A new refund request keeps borrowing the wording of a staff status change
        // (`refund_request_status_changed_by_admin`), which is what it is sent under today.
        //
        // On, each is sent exactly as its neighbours are, under the operator's own row for that key -- which still decides whether it is
        // sent at all, and whether it carries that operator's words. Two messages that reach a real seller then start arriving, which is
        // why this is the owner's switch and not a default: docs/gcc/OWNER_DECISION_REGISTER.md, item 18. Nothing else about either path
        // changes with it: the events, the listeners, the recipients and the payload are the ones already in service.
        'vendor_due_payment_and_refund_request' => filter_var(env('GCC_NOTIFICATION_VENDOR_DUE_PAYMENT_AND_REFUND_REQUEST', false), FILTER_VALIDATE_BOOLEAN),

        // Whether the courier's own app tells the BUYER that their parcel was cancelled or returned (I 159).
        //
        // The four other writers of an order's status -- the admin panel, the vendor panel and both seller APIs -- raise a `customer`
        // event keyed on whatever the status became, so a buyer whose order is cancelled from a panel is told. The courier's endpoint
        // tells the buyer about `out_for_delivery` and `delivered`, tells the COURIER about `canceled` -- the person who just pressed the
        // button -- and tells nobody about `returned`. So the one surface where somebody is holding the parcel is the one where the buyer
        // is not told it is not coming.
        //
        // OFF, which is the platform of today, status for status: {@see App\Services\Notification\WhichCourierStatusesTellTheBuyer}.
        //
        // On, the buyer is sent the message the panels already send them for the same status -- `order_canceled` and
        // `order_returned_message`, both already in `PushNotificationTrait::pushNotificationMessage()`'s map with a row of their own per
        // user type. No new message, no new wording and no change to the courier's own notification. It is a switch rather than a default
        // because it starts sending a real customer a notification they do not receive today, and who is told what is the owner's (D18).
        'courier_status_tells_the_buyer' => filter_var(env('GCC_NOTIFICATION_COURIER_STATUS_TELLS_THE_BUYER', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'loyalty' => [
        // What a loyalty point is worth in wallet money (E-14, finding LF-1), and the one setting that settles a disagreement older than
        // this work: the mobile apps credit `rate` points as ONE DOLLAR and the website credits them as ONE UNIT OF THE CURRENCY IN FORCE,
        // so on a Saudi store the app pays 3.75 times what the website pays for the same points. Both formulas are kept and reachable, and
        // the default is the platform exactly as it runs today -- each path with its own formula, to the digit, so no customer's credit
        // moves while the question is open.
        //
        //   'as_each_path_does_today'      the default: the app's formula in the app, the website's on the website
        //   'one_dollar_per_rate'          option A: `rate` points buy one US dollar's worth, which is what the admin field's label says
        //   'one_unit_in_force_per_rate'   option B: `rate` points buy one unit of the currency in force, which is what the website pays
        //
        // Changing it changes what a customer is paid for points they already hold, in one direction or the other, so it is the owner's
        // decision and nobody else's: docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 1. An unrecognised value is read as the default.
        'point_value' => env('GCC_LOYALTY_POINT_VALUE', App\Services\Loyalty\WhatAPointIsWorth::AS_EACH_PATH_DOES_TODAY),

        // Whether the points an order earns are the ones its LINES record (e:353). OFF, which is the platform of today: a line records a
        // share that is scaled twice, the delivery counts the whole order again and credits that, and a refund takes back the line's record
        // -- so an order of 300 and 100 at 10% gives 40 points and a refund of everything takes back 25.
        //
        // On, the order's points are counted once, shared over its lines in whole points by the size of their goods, and recorded when it is
        // placed and after every edit; a delivery credits the sum of the records and a refund takes back what its line recorded. An order
        // placed before it was switched on is counted again when it is delivered, and one that was already credited is not credited twice:
        // {@see App\Services\Loyalty\PointsRecordedOnTheLines}.
        'points_are_recorded_on_the_lines' => filter_var(env('GCC_LOYALTY_POINTS_ON_THE_LINES', false), FILTER_VALIDATE_BOOLEAN),

        // What happens when a refund takes back more points than the customer still holds (E-14). Today the balance goes
        // NEGATIVE: both writers check a `point_to_wallet` debit against the balance and neither checks a `refund_order`
        // debit at all, so a customer holding 10 points whose order is refunded for 30 ends on -20 and the next order they
        // place starts by paying that off. The criterion itself names the three answers and says the choice is the owner's.
        //
        //   'allow_as_today'  the default: the debit is written in full and the balance goes negative, to the point
        //   'refuse'          the points row is refused and nothing is written; the refund's MONEY is unaffected
        //   'clamp_to_zero'   the refund takes what is there and no more, and the row records the debit actually taken
        //
        // It decides what a customer owes for points they have already spent, so it is the owner's and nobody else's:
        // docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 5. An unrecognised value is read as the default.
        // Whether a delivery earns points under ONE rule on every channel (E-14, finding LO-08). Six places deliver an order; five of them
        // decide it differently and the courier's app earns nothing at all -- the table is in
        // `App\Services\Loyalty\WhenADeliveryEarnsPoints`, measured condition by condition.
        // The costly disagreement is that the three seller-API sites claim no reward row, so one order can earn more than once, while the
        // panels take the row first (IDEM-08) and so credit once.
        //
        //   'as_each_channel_does_today'  the default: each channel's own conditions, unchanged, to the condition
        //   'one_rule'                    the admin panel's reading on every channel, the courier's app with them; every channel claims the
        //                                 reward row and credits the same number, counted from the order's exact money (e:352)
        //
        // The one rule deliberately does not require the wallet to be on (points are not wallet money) and does not require the payment to
        // be paid (four of the first five do not), so it is more permissive than four channels in the first respect and than seller API v2 in
        // the second. Both change what a customer is credited, so the reading is the owner's: docs/gcc/OPEN-FINANCIAL-DECISIONS.md. An
        // unrecognised value is read as the default.
        'when_a_delivery_earns_points' => env(
            'GCC_WHEN_A_DELIVERY_EARNS_POINTS',
            App\Services\Loyalty\WhenADeliveryEarnsPoints::AS_EACH_CHANNEL_DOES_TODAY,
        ),

        // The SMALLER repair for the one disagreement above that loses money nobody decided to give away (E-14, LO-08). The three
        // seller-API delivery sites read the order's reward row and claim NOTHING, so a seller who moves an order off `delivered` and
        // back is credited a second time, and an order the admin panel has already paid is paid again. With this on those three sites
        // require a claimable reward row and CLAIM it, inside the transaction that credits, and every other condition of every channel
        // is untouched -- so the double credit stops without settling what the wallet switch, `payment_status`,
        // `loyalty_point_for_each_order` or a guest order should mean per channel, which is `when_a_delivery_earns_points` above and
        // the owner's. It is a no-op under `one_rule`, which already claims everywhere. OFF as it ships: it changes what a customer is
        // credited on a replayed delivery, which is the owner's to switch.
        'a_seller_delivery_claims_its_reward_row' => env('GCC_SELLER_DELIVERY_CLAIMS_ITS_REWARD_ROW', false),

        'when_a_refund_would_take_points_below_zero' => env(
            'GCC_REFUND_POINTS_BELOW_ZERO',
            App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero::ALLOW_AS_TODAY,
        ),
    ],

    'payments' => [
        // Whether an order may be marked delivered while its money is not in (D1-11). Five channels write that status and three of them
        // -- the admin panel, the live seller app (v3) and the courier's app -- write it for a PREPAID order the gateway never captured.
        // All five then write `payment_status = 'paid'`, settle the shop and the platform's commission and credit the courier, so the
        // delivery books money nobody received and removes the only record that it is owed. The table, channel by channel and condition by
        // condition, is in `App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst`.
        //
        //   'one_rule'                    the default since stage 1 of the master plan (decision 3 of the owner): each channel's own refusal
        //                                 AND the vendor panel's: a prepaid order whose payment is not paid may not be marked delivered.
        //                                 Cash on delivery, which is unpaid until it is delivered, is untouched on every channel.
        //   'one_rule_off_the_couriers_app'  the same on the office channels, the courier's app as it was
        //   'as_each_channel_does_today'  each channel's own answer, as it was before the decision
        //
        // The administration records a transfer or a late payment on the order first and delivers it then. An unrecognised value is read as
        // the default.
        'when_a_delivery_needs_its_money_first' => env(
            'GCC_WHEN_A_DELIVERY_NEEDS_ITS_MONEY_FIRST',
            App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst::ONE_RULE,
        ),

        // What a payment a gateway took is worth in the unit this platform STORES money in (E-V1). `Convert::usdPaymentModule`
        // converts a payment into the store's DEFAULT currency and stops, so on a store whose default is not the dollar its answer
        // is `default_rate` times the stored figure. Under `multi_currency` on a Saudi store a customer who pays 100 riyals into
        // the wallet has 100 stored where 26.67 is what 100 riyals is worth, and every screen that puts a stored figure back into
        // riyals shows 375: the customer paid 100 and the account reads 375. The same conversion sets the amount a top-up hands the
        // gateway, the minimum and maximum top-up checks, and the catalogue's price-range filter on the website and in the seller API.
        //
        //   'the_rate_of_the_currency_paid'  the default since 2026-12-20: `amount * usd_rate / rate_paid`, the exact inverse of the
        //                                    conversion that charged the gateway
        //   'as_today'                       the module's own arithmetic, branch for branch, to the digit -- and under
        //                                    `multi_currency` a money path then REFUSES rather than store it
        //
        // DECIDED 2026-12-20, under the owner's delegation of the open decisions: the correction is what ships. It changes nothing on
        // this platform as it is configured -- every market is single-currency, where `storedUnitsFor()` returns the amount before it
        // consults this setting at all, so the two readings are the same identity to the digit. Saudi behaviour is unchanged, and
        // `WhatAPaymentIsWorthTest::test_the_whole_matrix_is_the_identity_on_a_single_currency_platform_under_either_reading` is the
        // measurement of that. What it does change is the state a `multi_currency` non-dollar store was left in: a wallet top-up there
        // was REFUSED rather than credited at a figure nobody had decided, and that refusal was a holding state, not an answer.
        //
        // `as_today` stays reachable and still refuses: put it back and a money path under `multi_currency` meets
        // `PaymentConversionNotSettledException` again instead of storing `default_rate` times what was paid. An UNRECOGNISED value is
        // still read as `as_today`, deliberately, so a typo lands on the refusal rather than on either figure.
        //
        // To reverse: GCC_WHAT_A_PAYMENT_IS_WORTH=as_today. The reasoning is docs/gcc/DECISIONS.md and
        // docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 4. NOT done and deliberately not done, because it is production data:
        // restating balances already written at the old reading on a store that has already run `multi_currency`.
        'what_a_payment_is_worth' => env(
            'GCC_WHAT_A_PAYMENT_IS_WORTH',
            App\Services\Payments\WhatAPaymentIsWorth::THE_RATE_OF_THE_CURRENCY_PAID,
        ),

        // Whether an amount handed to a gateway, and the confirmation that amount is checked against, are counted in the smallest coin
        // the currency ACTUALLY has (D2-V1). A gateway is never told an amount in riyals: it is told an integer number of the currency's
        // smallest coin, and every outbound amount on this platform multiplied by 100 -- the riyal's, the dirham's, the Qatari riyal's
        // and the dollar's answer. `storefronts.currency.decimals` above says the Kuwaiti dinar, the Bahraini dinar and the Omani rial
        // have THREE places (ISO 4217), so an order of 10.234 KWD was sent to Paymob as 1,023 fils: 1.023 dinars charged for a basket
        // of 10.234, a tenth of what the shop sold.
        //
        // OFF as it ships, and off is the platform of today to the digit: `App\Services\Payments\CurrencyMinorUnit` answers 100 for
        // every currency and produces the figure with PHP's own `round()`, so neither the value nor its type moves. SAR, AED and QAR
        // are 100 whatever this says, because those currencies have two places -- Saudi Arabia, the United Arab Emirates and Qatar do
        // not move either way.
        //
        // ONE switch for the charge AND the check, deliberately. `App\Services\Payments\GatewayConfirmations` asks whether the amount
        // a gateway says it took is the payment's, and it asked by multiplying the stored amount by 100 as well. Charging 10,234 fils
        // while checking against 1,023 would mean no three-decimal payment ever settled: money taken by the gateway with the order
        // never placed, which is worse than the undercharge. So both read the one authority and both move in this one step.
        //
        // What it does NOT reach: `App\Services\MyFatoorah\Money` and the MyFatoorah initiation and verification paths that read it.
        // That class decides what a MyFatoorah invoice is created for and whether a captured payment is ACCEPTED, and it has a switch of
        // its own below (`myfatoorah_amounts_in_the_currencys_minor_unit`). The two are deliberately NOT one row: approving a change to
        // what a customer is charged is not approving a change to what is accepted as payment, and MyFatoorah's DECIMAL amount
        // shares none of the arithmetic this row governs. PayTabs, PayPal and Flutterwave are handed a decimal as well and do share it:
        // theirs is the count of coins written in whole units.
        //
        // Turn it on while no payment in a three-decimal currency is under way: one that was started before was asked for at the old figure
        // and would be checked at the new one.
        //
        // A second gate stands in front of this one either way: `App\Services\Storefront\GatewayCurrencyPolicy` lets a three-decimal
        // currency reach only a gateway named in `storefronts.currency.verified_three_decimal_gateways`, which is empty.
        //
        // THE TWO ROWS ARE CONJOINED, not independent, and this comment used to read as though only the other one mattered. Being verified
        // there while this switch is off was once sufficient to let a dinar payment start, and it would then have been charged at a tenth by
        // this very fallback. `App\Services\Payments\ThreeDecimalGateways` now requires both: a verified gateway AND an arithmetic that is
        // counting that currency in its own places. So turning this on does not open anything by itself, and filling in that list does not
        // either.
        'amount_in_the_currencys_minor_unit' => filter_var(
            env('GCC_PAYMENT_AMOUNT_IN_THE_CURRENCYS_MINOR_UNIT', false),
            FILTER_VALIDATE_BOOLEAN,
        ),

        // Whether the MyFatoorah invoice amount, the snapshot it is stored as, and the comparison that decides whether a captured payment
        // is ACCEPTED all count in the smallest coin the currency actually has (D2-V1, owner register item 21).
        //
        // MyFatoorah is handed a DECIMAL amount, so nothing on this path multiplies a charge by a hundred and the undercharge of a tenth
        // that the row above exists for cannot happen here. Two smaller real defects can, and did:
        //
        //   - THE INVOICE IS CREATED SHORT. `PaymentInitiationService` rounded the order's amount to two decimals, so a basket of
        //     10.234 KWD was invoiced and stored as 10.230: four fils of every such basket never collected.
        //   - THE ACCEPTANCE CHECK CANNOT SEE IT. `App\Services\MyFatoorah\Money` compared both sides as whole halalas, which for a
        //     three-decimal currency is a tolerance of FIVE FILS either way -- a gateway reporting 10.229 against an expected 10.234 read
        //     as exact -- and the mismatch message printed both sides to two decimals, so the one place an operator would see the
        //     difference showed 10.23 twice.
        //
        // ONE switch for all three, deliberately, and this is the whole reason it is one row. Widening only the check would turn the
        // truncation above into a FAULT: an `expected_amount` of 10.23 against a `payment_requests` row of 10.234 is a drift of four fils
        // at three places, so every dinar payment would be refused with "the payment needs a refund or a deliberate decision". The invoice,
        // the stored snapshot and the check that reads it back move together or not at all.
        //
        // OFF as it ships, and off is the platform of today to the digit: `Money::places()` answers two for every currency, so the charge
        // is `round($amount, 2)`, the snapshot `number_format($amount, 2)` and the comparison `round($amount * 100)`, PHP's own functions
        // called rather than reproduced. SAR, AED and QAR are two places whatever this says, so Saudi Arabia, the United Arab Emirates and
        // Qatar take the same branch in both states -- not as a claim, as the only branch that exists for them.
        //
        // TURNING IT ON IS A FINANCIAL CHANGE and it is the owner's: it changes what a customer is charged (by four fils upwards, in the
        // shop's favour) and what is accepted as settled (to within half a fils instead of five). MyFatoorah settles SAR today, where
        // nothing moves; the dinar is reached only once `storefronts.currency.enabled` and a KWD storefront exist, and
        // `storefronts.currency.verified_three_decimal_gateways` still has to name this gateway for a three-decimal payment to start at all.
        'myfatoorah_amounts_in_the_currencys_minor_unit' => filter_var(
            env('GCC_MYFATOORAH_AMOUNTS_IN_THE_CURRENCYS_MINOR_UNIT', false),
            FILTER_VALIDATE_BOOLEAN,
        ),

        // WHICH WAYS OF PAYING A ROUTE ALLOWS, and whether a courier on it can take cash (D2-06, D2-18;
        // `App\Services\Payments\PaymentMethodsOnTheRoute`).
        //
        // `payment_routing_rules` judges the DESTINATION, the amount and the shop -- three facts an operator types. A ROUTE is the pair:
        // which market the goods leave and which country they arrive in. Nothing compared a way of paying with that pair, so a Saudi
        // shop selling into Kuwait could take a cash-on-delivery order whose courier banks cash in neither country -- the parcel
        // delivered, the money handed to nobody. `ProviderRouteSupport::collectsCashOn()` has held that fact all along and nothing asked
        // it.
        //
        // `routes` is keyed `SOURCE:DESTINATION`, `*` on either side meaning any country, and holds the methods that pair allows
        // (`cash_on_delivery`, `offline_payment`, `wallet`, a gateway key, or `*` for every method). It ships EMPTY, so a cross-border
        // order allows NO method: which methods a cross-border order may use is the owner's open decision on D2-06, and an undeclared
        // route allowing nothing is the deny-by-default `ProviderRouteSupport` and `CrossBorderPolicy` already ship with. A LOCAL order
        // is never judged against this list -- every order this platform has taken is local, and a deny-by-default list applied to them
        // would refuse every payment there is.
        //
        // Cash on delivery is judged on EVERY order, local ones included, because the question is whether a courier banks the cash and
        // not whether a border is crossed. A line with no provider is the shop's own delivery, which collects cash inside its own
        // country and does not cross a border. A provider that declares no cash routes allows cash on its own domestic route, which is
        // the Saudi arrangement that runs today, so nothing changes for it.
        //
        // OFF as it ships: off, the service answers before reading anything and not one query is made.
        'route_methods' => [
            'enabled' => filter_var(env('GCC_PAYMENT_METHODS_PER_ROUTE', false), FILTER_VALIDATE_BOOLEAN),
            'routes' => [],
        ],

        // WHICH PROVIDER SUPPORT HAS ACTUALLY BEEN CONFIRMED, per gateway, market, currency and method (D2-05).
        //
        // The foundation rule is that a country named in documentation counts for nothing. A gateway's own currency list says what the
        // GATEWAY can do in general; it says nothing about whether this merchant's account with that provider is live in Kuwait, in
        // dinars, for cards. That is a fact somebody obtains from the provider and writes down with a date.
        //
        // FOR A COMPANY'S OWN ACCOUNT IT IS WRITTEN DOWN IN THE PANEL, on the page of the companies' accounts, and what is on record there is
        // the whole answer for that account (App\Services\Payments\GatewayAgreements). The cells below answer for every other market.
        //
        // An entry grants nothing unless it carries `confirmed` STRICTLY TRUE (not 1, not 'yes'), a `provider` naming who confirmed it, a
        // readable `confirmed_on` that is not in the future, and a non-empty `currencies` list. `methods` is optional and absent means
        // every method, because a provider confirmation that does not break down by method is the ordinary case.
        //
        //   'gateways' => ['paymob_accept' => ['SA' => [
        //       'confirmed' => true, 'provider' => 'Paymob', 'confirmed_on' => '2026-01-15', 'currencies' => ['SAR'],
        //   ]]],
        //
        // MODE SHIPS `off`, where the registry is not consulted and refuses nothing, because a default-deny registry switched on with an
        // empty table is a platform that cannot take a payment anywhere. `enforce` is default deny and is a deliberate act, taken once the
        // cells are written down. The register itself ships EMPTY: every cell is a question for the provider, and this file is not the
        // place to answer it on their behalf.
        'capabilities' => [
            'mode' => env('GCC_PAYMENT_CAPABILITIES_MODE', App\Services\Payments\GatewayCapabilityRegistry::OFF),

            // The cells of the register: one per gateway per market, each saying whether the PROVIDER has confirmed that gateway for that
            // market, who confirmed it, when, and in which currencies and methods. A cell is confirmed deliberately or not at all.
            //
            // **Tabby and Tamara are listed here UNCONFIRMED on purpose (D2-09).** The platform speaks to both, and no company has signed with
            // either. Listing them unconfirmed is what makes the absence READABLE: a readiness report names the cells an operator still has to
            // obtain, instead of the gateway being missing from the register entirely and the question going unasked. Nothing is granted by a
            // listed cell: `confirmed` is false, no provider and no date are named, and no currency is confirmed, so under `enforce` every one
            // of these refuses, and while the register is `off` it refuses nothing and grants nothing because it is not consulted at all.
            // Buy-now-pay-later itself reads these cells whatever the register's mode (App\Services\Payments\Bnpl\BnplEligibility), so an
            // unconfirmed cell keeps the method out of every checkout in either mode.
            //
            // A cell is filled in only with the provider's written confirmation in hand.
            'gateways' => [
                'tabby' => App\Services\Payments\GatewayCapabilityRegistry::unconfirmedInEveryMarket(method: 'bnpl', also: [$home['country']]),
                'tamara' => App\Services\Payments\GatewayCapabilityRegistry::unconfirmedInEveryMarket(method: 'bnpl', also: [$home['country']]),
            ],
        ],

        // Buy-now-pay-later: the platform half of D2-09, and OFF as it ships.
        //
        // `mode` has two readings and neither of them is "on":
        //
        //   'off'       the default, and the platform of today exactly. No gateway is offered, no payment starts, no
        //               provider notification is accepted, `BnplSettlement` refuses every operation, nothing is
        //               scheduled, and the two tables (`bnpl_payment_attempts`, `bnpl_attempt_operations`) exist and
        //               stay empty.
        //   'prepared'  the payment start, the state machine, the attempt ledger, the notification path, the sweep and
        //               the operator's actions are LIVE, so an integration test, an operator on a staging copy or a
        //               provider's own sandbox can drive them -- and NOTHING IS GRANTED BY IT. A method is offered only
        //               with a positively confirmed capability cell above, a recorded amount range below and the
        //               storefront's own active account of that gateway, and an installation ships with none of the
        //               three. So turning this to 'prepared' on a production server changes nothing a customer sees
        //               until a company has signed with a provider.
        //
        // Setting it back to 'off' closes every door at once, the notification address included: do it only when
        // `payments:reconcile-bnpl` reports nothing in flight, or a promise already made is left unanswered for as long
        // as it stays off. The rows are kept, and turning it on again picks them up.
        //
        // The platform speaks to Tabby and to Tamara (App\Services\Payments\Bnpl\Providers), each written against that
        // provider's own documentation and tried by nobody yet: a purchase, a capture, a cancel and a refund are to be seen
        // in its sandbox, with the company's own test account, before a live account is switched on.
        'bnpl' => [
            'mode' => env('GCC_BNPL_MODE', App\Services\Payments\Bnpl\BnplMode::OFF),

            // Which of a company's two merchant accounts a payment is started against: 'test' or 'live'. Every other gateway takes this from its
            // row in `addon_settings`, and these gateways have none, because the credentials belong to a company's own account
            // (`payment_gateway_accounts`) and not to the platform. 'test' as it ships and for anything unrecognised, so that a live account is
            // reached only by somebody writing the word. A payment keeps the account it started with whatever this says later.
            'environment' => env('GCC_BNPL_ENVIRONMENT', App\Services\Payments\GatewayAccountRegistry::ENVIRONMENT_TEST),

            // The amount range each provider will take, per market and per currency -- the half of the first D2-09
            // criterion ("...enabled for the order's currency AND AMOUNT RANGE") that had no mechanism at all before
            // App\Services\Payments\Bnpl\BnplAmountRange.
            //
            // EMPTY, and an empty range is NOT ELIGIBLE rather than unbounded. That direction is the whole point: an
            // absent range read as "any amount" would mean the first operator to confirm a provider's market in the
            // register above had accidentally offered instalments on a 2-riyal order and on a 200,000-riyal one,
            // because nobody had written the limits down yet. Read as "not eligible", the limits become a thing
            // somebody has to obtain -- exactly as the confirmation is -- and the readiness report names which of
            // the two is missing.
            //
            // The limits are the provider's own figures and arrive with its confirmation, so they are recorded beside it, with the
            // company's account in the panel. This list answers for an account that has nothing on record there, one entry per
            // currency under each market:
            //
            //   'tabby' => ['SA' => ['SAR' => ['minimum' => '100.00', 'maximum' => '5000.00']]],
            //
            // A currency a market's range does not name is refused by that absence, so a provider confirmed for a
            // market in riyals does not become eligible in dinars here.
            'amount_ranges' => [],

            // `payments:reconcile-bnpl`, on the schedule every ten minutes only while the mode is on: it asks the provider about payments and
            // operations that were sent and never answered, and finishes an order release that was interrupted.
            'reconciliation' => [
                // Until a row has been quiet this long, the request that wrote it is still the one to answer for it. It has to be longer than the
                // slowest request that builds an order: a customer still at the provider is only asked about once too often, but an order hook
                // counted as stopped while it is running would be started a second time.
                'minimum_age_minutes' => (int) env('GCC_BNPL_RECONCILIATION_MIN_AGE', 15),
                // How long a payment nobody finished is asked about. An unanswered capture, cancel or refund has no such limit: it may be money.
                'oldest_days' => (int) env('GCC_BNPL_RECONCILIATION_OLDEST_DAYS', 7),
                // How many of each kind one run considers, the longest unasked first.
                'batch' => (int) env('GCC_BNPL_RECONCILIATION_BATCH', 100),
            ],
        ],

        // Finding the payments a gateway TOOK and this shop never heard about (D2-12, D2-16).
        //
        // Every Paymob payment here is settled by the customer's browser coming back, and the callback reads
        // `session('payment_id')` to know which payment it is about -- so a customer who paid and then closed the tab,
        // lost signal or was timed out of their session leaves the money with Paymob and the payment row unpaid for
        // ever: no order, no wallet credit, and nothing on the platform that notices. The sweep asks Paymob, with the
        // reference the payment start already sends it (`special_reference`, the payment's own id), and settles
        // through the same service a confirmed browser return settles through.
        //
        // OFF AS IT SHIPS, and the command says so and stops: it creates orders and credits wallets on the strength
        // of what a gateway says, so a schedule written before an operator has decided to run it moves no money. It
        // never fails a payment -- a refusal is reported and the row is left exactly as it was.
        'recovery_sweep' => [
            'enabled' => filter_var(env('GCC_PAYMENT_RECOVERY_SWEEP', false), FILTER_VALIDATE_BOOLEAN),
            // A customer still at the gateway is not an abandoned payment, and settling one under them would have the
            // shop and the browser settling at once. Fifteen minutes is longer than any checkout and shorter than any
            // reconciliation window.
            'minimum_age_minutes' => (int) env('GCC_PAYMENT_RECOVERY_SWEEP_MIN_AGE', 15),
            // How far back a run looks. Beyond this a payment is a reconciliation question for a person, not something
            // a sweep should settle into an order whose stock, prices and coupons have all moved on.
            'oldest_days' => (int) env('GCC_PAYMENT_RECOVERY_SWEEP_OLDEST_DAYS', 7),
            // Payments considered per run, oldest first: the oldest unsettled payment has been owed longest.
            'batch' => (int) env('GCC_PAYMENT_RECOVERY_SWEEP_BATCH', 200),
        ],
    ],

    'tax' => [
        // Whether the tax already inside a tax-included price is recorded on the order (D1-07). Off by default, and off is the platform of
        // today: a store running the tax module in `is_included` mode writes `total_tax_amount` 0, every line's `tax` 0 and no row in
        // `order_taxes`, while the order's `tax_model` says `include` -- so a taxed sale records no tax at all and nothing can answer what
        // VAT was collected on it.
        //
        // When it is on, and only once `orders.included_tax_amount` and `order_details.included_tax` exist, the checkout computes the tax
        // inside the gross price (`gross * rate / (100 + rate)`, App\Services\Tax\IncludedTax) and writes it into those two columns ALONE.
        // No figure the customer was charged moves: `order_amount`, `total_tax_amount` and each line's `tax` are untouched, because the tax
        // is already in the price and `total_tax_amount` is a figure the panel ADDS when it recomputes an order.
        //
        // Whether a tax-included order must store its tax, and under which country's rules, is the owner's and the finance review's. The
        // mechanism is here so that answering it is a setting rather than a change to the checkout.
        'record_included_amount' => filter_var(env('GCC_TAX_RECORD_INCLUDED_AMOUNT', false), FILTER_VALIDATE_BOOLEAN),

        // Whether a product whose own `tax_type` says `flat` is charged that tax as an AMOUNT rather than as a percentage of the price.
        // Off by default, and off is the platform of today, which has been this way since the first commit: `Helpers::tax_calculation()`
        // ends in `($price / 100) * $tax` and reads neither the `$tax_type` it is handed nor the product it is handed, and all four of its
        // callers hand it the literal `'percent'`. So a product carrying `tax_type` `flat` and `tax` 15 is charged 15 PER CENT: 30 on a
        // price of 200, 150 on a price of 1,000. Its sibling in the same file, `Helpers::getProductDiscount()`, does ask -- `percent` or
        // `flat` -- which is what makes the omission visible rather than arguable.
        //
        // The column is reachable: `ProductService` writes `tax_type` from the admin and vendor forms and converts a flat tax into the
        // platform's money as it saves, and `RestAPI/v2/seller/ProductController` assigns `$product->tax_type = $request->tax_type` with
        // no validation at all, so the legacy seller app can set it to `flat` on any product. What the live Saudi shop's rows actually
        // hold is not knowable from here, which is exactly why this ships off: turning it on changes the tax charged on a cart line, and
        // on a shop whose rows are all `percent` it changes nothing at all.
        //
        // Where it is felt: `ProductManager::updateProductPriceInCartList()` refreshes `carts.tax` from the product on every cart read
        // (website cart page, API cart list, `CartManager::cart_list`), and the order copies the cart line. The tax module's own
        // percentages (`system_tax_setups`) are a different and later mechanism and are untouched by this: this is the per-product `tax`
        // column the platform shipped with.
        //
        // BEFORE AN OPERATOR TURNS THIS ON, the figures of the existing `flat` rows have to be looked at, because the two write paths do
        // not agree about what the figure means. `ProductService` -- the admin and vendor forms -- converts a flat tax into the platform's
        // base currency as it saves (`'tax' => $request['tax_type'] == 'flat' ? currencyConverter(...) : $request['tax']`), so a row
        // written there holds an amount in the base currency. `RestAPI/v2/seller/ProductController` assigns `$product->tax = $request->tax`
        // with no conversion at all, unlike the `discount` line directly below it, so a row written by the legacy seller app holds the
        // figure as the seller typed it. While this switch is off the difference costs nothing, because the figure is read as a percentage
        // either way; the moment it is on, the same stored 15 means two different amounts depending on which screen wrote it. Correcting
        // the write is not something a branch can do blind either: converting it would change the percentage that is charged today.
        'a_flat_product_tax_is_an_amount' => filter_var(env('GCC_FLAT_PRODUCT_TAX_IS_AN_AMOUNT', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'identity' => [
        // A2-04: what proves, to the server, that the person at the other end owns the e-mail or the phone an account is being created for,
        // and that an OAuth callback belongs to the browser that started the sign-in. Both switches are off, and off is the platform of
        // today in every detail.
        //
        // `registration_proof.required`: `registration-with-otp` creates an account for any phone it is sent, stamps it
        // `is_phone_verified = 1` and hands back an access token; `registration-with-social-media` does the same for any e-mail, stamps
        // `email_verified_at` and reads `login_medium = social`. Neither asks for proof, so anybody can claim an address or a number that is
        // not theirs before its owner gets there. The proof itself already happens one call earlier -- `verify-otp` matched a code,
        // `social-customer-login` asked Google, Facebook or Apple -- and both of those answers already carry a throwaway 40-character token
        // (`temporary_token`, `temp_token`) that proves nothing. With the switch on, that token IS the proof
        // (App\Services\Identity\RegistrationProof): one e-mail or one phone, one way of proving it, ten minutes, one use, and a
        // registration without it is refused. The response shape does not change either way, so the issuing half needs no app release; the
        // switch is what needs one, because an app build that does not send the token back would be refused.
        //
        // `oauth_callback_state.checked`: the website's provider callback is `stateless()`, so a callback forged by another site is handled
        // like one the store started, which is what the `state` parameter exists to stop. The redirect already writes a state into the
        // session (Socialite's own `redirect()` does it); nothing compares it on the way back. With the switch on, a callback whose `state`
        // is absent, stale or not the one this browser's session holds is refused before the provider is asked anything at all, and the
        // state is spent, so a captured callback cannot be replayed. It ships off because a browser that drops the session cookie between
        // the redirect and the callback -- an in-app browser, a third-party-cookie policy, a sign-in that crosses domains -- would be
        // refused a sign-in it is given today, and that has to be measured on real devices before it is switched on.
        'registration_proof' => [
            'required' => filter_var(env('GCC_REGISTRATION_PROOF_REQUIRED', false), FILTER_VALIDATE_BOOLEAN),
        ],

        'oauth_callback_state' => [
            'checked' => filter_var(env('GCC_OAUTH_CALLBACK_STATE_CHECKED', false), FILTER_VALIDATE_BOOLEAN),
        ],

        // A2-06: whether a customer's phone number is read as ONE identity across its spellings. Off by default, and off is the platform
        // of today: `unique:users` compares the string that was typed, so `05XX XXX XXX`, `+9665XX XXX XXX` and `00966 5X XXX XXX` are three
        // customers with one phone, and whichever row a later sign-in finds first decides which account the person gets.
        //
        // With it on, every path that gives a customer a number asks `App\Services\Identity\CustomerPhone` whether an account already holds
        // the same NUMBER -- the market's dialling code and the national digits without a trunk zero -- and refuses a second one in the
        // answer shape that path already refuses a taken number with. Whose it is is said to the platform's own staff and to nobody else. A
        // number that carries no country code is attached to the market being served, and to the default storefront where a request names
        // none, which is the same rule every market-owning row is read by; a number of a country the platform has no numbering plan for is
        // judged by nobody and the path falls back to the string comparison it made before.
        //
        // Two paths do not refuse. A one-time code PROVES a number, so a sign-in by code opens the account that holds it whichever way it is
        // spelled; a number typed beside a provider's sign-in or at a checkout is proved by nothing and opens no account. And an order that
        // is already paid is filed under the account that holds the number, which signs nobody in and changes nothing about that account.
        //
        // The number is looked up in `users.canonical_phone` (D5), which is written on every save of a customer whatever this says, so that
        // it is right before the switch is turned on; `gcc:identity:backfill-canonical-phone` fills it for the accounts that were there
        // before it and says how many share one number. It ships off because those duplicates have to be counted and merged by hand first,
        // and for the same reason the column has no unique key. The key is in `customer_registration_claims` instead: with this on, each
        // account owns the row of its number there, which refuses the second of two requests at one moment
        // (`App\Services\Identity\CustomerIdentityClaims`); `gcc:identity:claim-identities` writes the rows of the accounts that were there.
        // Turning it off restores today's behaviour exactly, and the column and the rows stay.
        'canonical_phone' => [
            'checked' => filter_var(env('GCC_CANONICAL_PHONE', false), FILTER_VALIDATE_BOOLEAN),
        ],

        // A2-06, M2-04: whether a customer's e-mail address is read as ONE identity across its spellings. Off by default, and off is the
        // platform of today: `unique:users` compares the string that was typed through the SERVER'S OWN collation, so which two spellings
        // are one account is decided by the engine and not by the platform. Two duplicates survive that, both reached through the real
        // registration endpoint. The domain's TRAILING DOT: `layla@example.test.` names the same host (the dot is the root label) and is a
        // different string on every engine -- measured, MariaDB 10.11 answers `'layla@example.test.' = 'layla@example.test'` false -- so it
        // is a second account everywhere. And CAPITALS wherever the collation is case-sensitive: MariaDB with `utf8mb4_general_ci` folds
        // them, SQLite does not, so the test suite and a live server disagree about who one customer is. Surrounding whitespace is NOT one
        // of them: `TrimStrings` is in the global middleware stack, so an address arrives trimmed.
        //
        // With it on, a creation path asks `App\Services\Identity\CustomerEmail` whether an account already holds the same ADDRESS --
        // trimmed, lower-cased, with a trailing dot off the domain -- and refuses a second one in the answer shape that path already
        // refuses a taken address with. A dot inside the local part and a `+tag` after it are left as typed: those are one mailbox at some
        // providers and two at others, and folding them would merge accounts the platform has always kept apart. The key takes no market,
        // so one customer is known by the same address in all six and no country's rule is the default.
        //
        // It ships off for the same reason the phone does: the duplicates it would refuse may already EXIST, and whether `users` gets a
        // canonical column or a case-insensitive key is the owner's decision once the live duplicates have been counted (A2-01's blocker).
        // With it on, each account owns the row of its address in `customer_registration_claims`, as it does for its number above. Turning it
        // off restores today's behaviour exactly; the rows stay and are not read.
        'canonical_email' => [
            'checked' => filter_var(env('GCC_CANONICAL_EMAIL', false), FILTER_VALIDATE_BOOLEAN),
        ],

        // A2-05: whether a one-time code is refused once it is older than its lifetime. Off by default, and off is the platform of today:
        // `password_resets` and `phone_or_email_verifications` have each carried an `expires_at` column since 2023 and NOTHING has ever
        // written or read it, so a code lives until the next one for the same identity replaces it or the row is spent. A code texted to a
        // customer last March still signs them in, and a reset token mailed to an address the customer has since lost still changes their
        // password. The attempt counter does not close that: it is reset the moment a new code is asked for, and the old row's code stays
        // good either way.
        //
        // With it on, a redemption asks `App\Services\Identity\OneTimeCodeLifetime` whether the row's code has run out and the path then
        // answers exactly as it already answers a code it cannot find -- no new response shape, no new message, so neither app needs a
        // release. The lifetime is measured from `created_at`, which every issuing path in the application sets to `now()` when it writes
        // the code, and a row whose `created_at` is NULL (none is written that way today) is read as run out rather than as ageless.
        //
        // Two lifetimes, because the two tables hold two different things. `phone_or_email_verifications` holds only codes a person TYPES
        // -- the login OTP, the phone and e-mail confirmations -- and ten minutes is longer than any of them is meant to be alive.
        // `password_resets` holds those AND the long random token that is mailed as a LINK (the seller reset mail), which a person reaches
        // through their inbox, so it is given the hour that a mailed link needs. There is no invitation-link flow in this repository, so
        // the criterion's exception for one has nothing to exempt; if one is added it must take a lifetime of its own rather than widen
        // these.
        //
        // It ships off because the figures are an operator's decision about the live Saudi login, not a detail of this change, and because
        // a value set too low locks out a customer who is slow to read a message. A row issued before the switch is turned on is judged by
        // the same arithmetic, so turning it on refuses the codes already outstanding -- which is the point, and the reason it is announced
        // rather than assumed. Turning it off restores today's behaviour exactly: no query is narrowed and no column is written.
        'one_time_code_lifetime' => [
            'enabled' => filter_var(env('GCC_ONE_TIME_CODE_LIFETIME', false), FILTER_VALIDATE_BOOLEAN),
            'code_minutes' => (int) env('GCC_ONE_TIME_CODE_MINUTES', 10),
            'reset_minutes' => (int) env('GCC_PASSWORD_RESET_PROOF_MINUTES', 60),
        ],

        // A2-07: whether a guest's identifier is a secret. The owner says how far guests are protected on the page of operating rules, and the
        // shipped answer there (`GuestIdentifier::A_NUMBER_ALONE_OPENS_LITTLE`) already brings `unguessable` with it; this table is what an
        // installation adds in its environment, and `proof` is what stands until the owner chooses. Unprotected, `GET /api/v1/get-guest-id`
        // inserts a row and hands back `guest_users.id`, an auto-increment counter -- so a guest id is the number before it plus one, and
        // anybody can guess every guest the shop has ever had. That number is the whole of a guest's identity: it is what the mobile app
        // sends back, it is written into `carts.customer_id`, `orders.customer_id` and `shipping_addresses.customer_id` beside `is_guest`,
        // and every guest route is scoped to it. So a guest's orders, cart and addresses -- the region, city, district and National
        // Address among them -- are as private as that number is, and `docs/address/README.md` decision 9 asks for two things: that it
        // cannot be guessed, and that knowing it is not enough.
        //
        // With it on, `get-guest-id` mints a CRYPTOGRAPHICALLY RANDOM id instead of taking the counter's next value, and nothing else
        // changes: it is still one integer, still the primary key, still what every `customer_id` column holds, so no column, no payload
        // and no app build has to change. It closes GUESSING for every build at once. It does nothing about KNOWING, because the id is
        // still all a guest shows: `proof` below asks for the per-guest secret the address notes propose, and it can ask the guests who
        // hold one while older builds are in use. `App\Services\Identity\GuestIdentifier` mints the id, retries on the primary key rather
        // than checking first, and gives up after a bounded number of attempts rather than handing out an id it could not prove free.
        //
        // The ceiling is 2^52 and not PHP_INT_MAX on purpose: a JSON number above 2^53 cannot be read back exactly by a JavaScript
        // client, and the website's own scripts read this value, so a larger id would be silently rounded to a DIFFERENT guest's. 52 bits
        // is 4.5 quadrillion ids against the thousands a shop issues, which is not a space anybody walks.
        //
        // Ids already issued keep working: they are rows of the same table and nothing about reading one changes. It ships off because
        // an installation whose own tooling assumes guest ids are small and sequential -- a report, an export, a fixture -- should be
        // looked at first, and because the counter is what every guest row of every installation was issued from.
        'guest_id' => [
            'unguessable' => filter_var(env('GCC_UNGUESSABLE_GUEST_ID', false), FILTER_VALIDATE_BOOLEAN),

            // Whether a guest id a caller NAMES has to be one this shop actually issued (A2-07, the ACCEPTING end -- `unguessable` above
            // is the issuing end). Off by default, and off is the platform of today for every id a shop ever handed out: any number is
            // accepted, as it always was.
            //
            // What is NOT a setting, and is refused with it either way, is a value no `customer_id` column can hold. The gate asked only
            // whether a non-empty value was present, and the value goes straight into `carts.customer_id`, `orders.customer_id` and
            // `shipping_addresses.customer_id`, all declared `bigInteger`. So `guest-1` was an HTTP 500 on a strict server and customer
            // 0 -- ONE CART SHARED by every caller who sent a word -- on a lenient one. That is a defect, not a policy.
            //
            // With it on, a number no guest holds is answered `Unauthorized` instead of an empty cart, which is what makes an unguessable
            // id worth having: a wrong guess stops being something to keep guessing from. It is turned on together with `unguessable`,
            // and not before the installation knows that no app build still holds an id from a database that was restored or re-seeded --
            // those callers would be refused a cart they are given today.
            //
            // Guest number 1 passes whether or not there is such a guest: older builds name it where they mean nobody in particular.
            'must_be_issued' => filter_var(env('GCC_GUEST_ID_MUST_BE_ISSUED', false), FILTER_VALIDATE_BOOLEAN),

            // Whom the shop asks to PROVE that they are the guest they name (A2-07, `docs/address/README.md` decision 9). The two settings
            // above are for an id that is guessed; this one is for an id that is KNOWN. With it an id says who the guest is, and no longer
            // that the caller is that guest.
            //
            // The proof is a secret of 32 random bytes given once, beside the id, to an app that says it can keep one
            // (`GET api/v1/get-guest-id?keeps_a_secret=1`) and sent back in the `X-Guest-Secret` header. The table holds its SHA-256 and
            // nothing else. It is given whatever this setting says, so guests are ready before anybody is asked. The website's visitor is
            // its session and is never asked; while this is on, a guest minted into a session holds a secret nobody was told, so that its
            // id opens nothing over the API.
            //
            //   'a_number_alone_opens_little'  the default, and what any other word is read as: a guest who was given a secret is reached only
            //                                  with it. One without still buys, and reads back only what the same phone wrote in the last hours;
            //   'not_asked'                    every id works as it did before guests were protected;
            //   'asked_of_guests_who_hold_one' a guest who was given a secret is reached only with it, a guest without one as today. An
            //                                  app build from before the secret never asks for one and so never holds one, which is why
            //                                  this can be turned on while such builds are in use;
            //   'asked_of_every_guest'         an id without its secret is nobody. For when those builds are retired: they lose the cart
            //                                  and the addresses of the guest they hold, and the placeholder `guest_id=1` some of their
            //                                  catalogue calls carry is refused with the rest.
            //
            // Turned on after `unguessable` and `must_be_issued`, and one reading at a time. A signed-in customer who names a guest they
            // cannot prove is served as though they had named nobody, because older builds send a guest id with nearly every request.
            // Every value is 'not_asked' until the migration that adds `guest_users.secret_hash` has run. The secrets already given stay good
            // whichever reading stands.
            //
            // 'not_asked' in the environment is no choice: the example file carried that line, so it stands on installations where nobody
            // decided it.
            'proof' => env('GCC_GUEST_ID_PROOF') === App\Services\Identity\GuestIdentifier::NOT_ASKED ? null : env('GCC_GUEST_ID_PROOF'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sales channels: which marketplace a write of an Amazon account goes to (H2-07)
    |--------------------------------------------------------------------------
    |
    | Off by default, and off is the platform of today, to the request: every Amazon write that names a marketplace takes the FIRST id of
    | the account's list, as it always has. Reads already go through the account's marketplaces one after another; the writes never did, and
    | it was a declared limit of the module (docs/sales-channels/operations.md).
    |
    | That first id is right for an account of one country and wrong for an account of two. A Saudi price went into the Emirati catalogue,
    | or the Emirati listing never changed at all, and nothing on the account said which had happened -- a publish was reported as accepted
    | either way, because Amazon accepted it for the marketplace it was told.
    |
    | With it on, and only for an account whose marketplaces are of more than one COUNTRY (`AmazonMarketplaceChoice`):
    |
    |   - a SHIPMENT CONFIRMATION goes to the marketplace the ORDER was bought in. An Amazon order already records it, so this is a read of
    |     a fact the order holds and not a new record of it; an order that records none, or one this account does not sell in, decides
    |     nothing and falls to the rule below;
    |   - a LISTING write -- price, quantity, `putListingsItem`, a content patch -- is REFUSED, in the shape its caller already refuses one
    |     (a failed line of the publish result with a reason; a rejected submission). It is refused and not guessed because the listing row
    |     is keyed `(account_id, listing_key)`, so one Amazon SKU sold in two marketplaces of one account is ONE row and there is no fact
    |     on it to read. A listing row per marketplace would change that unique key AND the single currency an account carries, which is
    |     the owner's decision, not this switch's.
    |
    | An account whose marketplaces are all of one country is unaffected either way, which is every account of this platform today, Saudi
    | Arabia's among them. READS are untouched in both positions, the connection test included: refusing to TEST an account would stop it
    | ever being set up, and a read that names the first marketplace reports on that marketplace honestly.
    |
    */

    'sales_channels' => [

        // Whose order a marketplace order becomes: the market, the selling company and the currency of the channel ACCOUNT it came through
        // (M2-13, A1-13, D1-06). `App\Services\SalesChannels\Dispatch\ChannelOrderMarket` is the rule.
        //
        // Off by default, and off is today's behaviour exactly: the order row names no market, no company and no currency, and the only order
        // dispatched is one delivered in Saudi Arabia in the currency the providers are paid in.
        //
        // On, the order carries all three, the amounts of a market beside the default one are stored as the channel stated them, and the
        // buyer's address and number are read as those of the country the parcel goes to: that market, or one a route is open to from there
        // (`shipping.cross_border` above). An order that could not carry them truthfully is not dispatched, waits with the reason on its
        // page, and nothing about its buyer is read: the account names no market (the default one is never guessed), the order is delivered in
        // a country no route is open to, it is not in that market's own currency or that currency is not in force here
        // (GCC_STOREFRONT_CURRENCY), or companies are registered (GCC_LEGAL_ENTITIES) and none sells there. A Saudi account is answered as
        // it was. Inert while `orders` has no `storefront_country` column.
        //
        // To reverse it, turn it off: the next order is made as before, and the orders already made keep what they were made with.
        'dispatch' => [
            'stamp_market' => filter_var(env('GCC_CHANNEL_DISPATCH_STAMP_MARKET', false), FILTER_VALIDATE_BOOLEAN),

            // What becomes of a marketplace order whose buyer ordered AFTER our market had stopped (I2-09, GCC-12). A marketplace goes on
            // selling what it last knew of us, so a stopped market goes on receiving orders. One placed BEFORE the stop is dispatched in
            // both readings.
            //
            //  - `dispatched_as_today`, the default: nobody asks when the buyer ordered, and the order is dispatched like any other.
            //  - `held_for_a_person`: the order is imported and reserved like any other, and no shipment is made of it by itself. It stands
            //    in the list of what needs a person with its market, the time of the stop and the time the buyer ordered, until somebody
            //    who may dispatch lets it through, saying why, or cancels it at the marketplace. When the market sells again the orders
            //    still held go on by themselves. What is not known (a stop or an order without a time, a channel's clock) holds the order.
            //
            // Anything else is read as the default. To reverse it, name `dispatched_as_today`: every order still held goes on at the next
            // run, and what people let through stays recorded. Inert while storefronts are off, and for an account that names no market,
            // because neither has a market that can stop. `App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop` is the rule.
            'an_order_placed_after_the_stop' => env(
                'GCC_CHANNEL_ORDER_PLACED_AFTER_THE_STOP',
                App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop::DISPATCHED_AS_TODAY,
            ),
        ],
        'amazon' => [
            'marketplace_of_the_write' => filter_var(env('GCC_AMAZON_MARKETPLACE_OF_THE_WRITE', false), FILTER_VALIDATE_BOOLEAN),
        ],

        // What our taxonomy is called on each channel, per market (H2-08 to H2-10). The module looks a brand up by NAME on every draft and
        // takes a product type as free text per draft, and a channel uses different category and brand ids in different countries -- which
        // no lookup by name can express. `channel_taxonomy_mappings` holds the answer an operator records once, and
        // `App\Services\SalesChannels\Listings\ChannelTaxonomyMap` reads it: a market's own row wins, a row with no market is the
        // fallback. SHIPS OFF -- with it off, and with the table empty, every answer is null and every caller does exactly what it does
        // today: the brand lookup by name runs as before and a product type stays the free-text field it is.
        'taxonomy_mapping' => [
            'enabled' => filter_var(env('GCC_CHANNEL_TAXONOMY_MAPPING', false), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | What a TEST RUN may leave behind (M2, the language-file guard)
    |--------------------------------------------------------------------------
    |
    | `language_file_writes_are_failures`: whether a test that let translate() append a key to a tracked language file is FAILED for it.
    |
    | Off by default, and off changes nothing about a run: the files are put back after every test either way (Tests\TestCase does it
    | unconditionally, because a gate that depends on a switch is not a gate), and a write is simply put back in silence. With it on, the
    | test that wrote is failed and the message names the file and the keys, which is how the offending test is found among the suite's
    | thousands -- the reason to have the switch at all.
    |
    | What it is FOR. translate() appends a humanised placeholder for any key the language files do not know, so a test that renders such a
    | page used to leave the key in resources/lang. The cost is not the dirty tree: it is that a key a real feature added becomes
    | indistinguishable from an artifact of a test run, in the diff and in the admin's translation screen alike. The CI step that refuses a
    | run which changed resources/lang is what holds the line; this switch is what tells you WHICH test to fix.
    |
    | It is read in a test tear-down and nowhere else, so it has no meaning on a live site.
    |
    | `silent_column_reads_are_failures`: whether a test that read a column NO table in its world declares is FAILED for it.
    |
    | ON by default, because unlike the switch above this IS the gate and not a question of blame. Laravel's SQLite grammar
    | double-quotes every identifier and SQLite reads a double-quoted identifier that resolves to nothing as a string
    | literal, so `select "stock_limit" from "sellers"` against a table without that column answers the string
    | `stock_limit` for every row and the code quietly takes a fallback branch. The test passes; MySQL says
    | `Unknown column 'stock_limit' in 'field list'` on the next CI round. Measured twice in one day on run 49053974875
    | (`taxables.tax_for` and `sellers.stock_limit`), which is the round trip this is here to stop paying.
    |
    | With it off nothing is wired: no query listener, no teardown callback, no schema read, and a run behaves exactly as it
    | did before the gate existed -- which is what it is for, when a session needs to see the fallback branch itself. The
    | verdict is given on SQLite alone, because on MySQL and MariaDB the engine refuses the read without being asked.
    |
    | It is read in a test set-up and nowhere else, so it has no meaning on a live site either.
    |
    */

    'tests' => [
        'language_file_writes_are_failures' => filter_var(env('GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES', false), FILTER_VALIDATE_BOOLEAN),
        // ON by default, and the only switch of this config that is ON without being installation behaviour: it is read by
        // `Tests\Support\RefusesASilentColumnRead` in a test's set-up and by nothing else, so no application code, no route, no
        // screen and no job can reach it. What it decides is whether the SUITE fails a test that read a column no table in its
        // world declares -- the one fixture mistake SQLite answers with the column's own name instead of refusing, which cost this
        // branch two CI round trips in one day on run 49053974875 (`taxables.tax_for` and `sellers.stock_limit`). Shipping it off
        // would be shipping the gate off, which is the whole of it; a Saudi installation is unchanged to the line either way.
        'silent_column_reads_are_failures' => filter_var(env('GCC_TEST_SILENT_COLUMN_READS_ARE_FAILURES', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | The invoice series of each selling company (GCC-13, D1-03)
    |--------------------------------------------------------------------------
    |
    | An invoice prints the order's id today, and six markets share that one sequence, so two companies' invoices interleave. A tax
    | authority reads a company's series as the company's own. `App\Services\Storefront\InvoiceNumberAllocator` gives an order one
    | number from the series of the company frozen on it, once, and the invoice prints it.
    |
    | SHIPS OFF, and the FORMAT HAS NO DEFAULT on purpose: the shape of an invoice number is a legal and fiscal choice, and a made-up one
    | would be a made-up identifier on a tax document. With the switch off, or with no format, nothing is allocated and every invoice
    | prints the order id exactly as it does today -- the Saudi invoice is unchanged.
    |
    | Tokens, each replaced once: {series} the company's series key, {number} the number, {number:N} the number zero-padded to N digits,
    | {year} the year the order was PLACED in, {country} the country it was sold in. A format that names no {number} is not a series and is
    | ignored. For example `{series}-{year}-{number:6}`.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Publishing a theme for the website and the apps apart (F-02)
    |--------------------------------------------------------------------------
    |
    | A theme version is published or it is not, and publishing archives every other published version of the theme -- so a storefront
    | cannot put a new design on its website while its apps keep the one they have, which is the ordinary way a shop releases a redesign:
    | the web first, the apps when their release goes out.
    |
    | With this on, a publish may name `web` or `app`: it replaces the version live on that channel (and the one live on both), leaves the
    | other channel's alone, flushes only that channel's cache, and sounds the app beacon only when the apps are part of it. The live
    | version of a channel is then the one published for that channel, or the one published for both.
    |
    | SHIPS OFF. With it off, `publish()` ignores any channel it is given, `theme_versions.published_channel` stays null on every row --
    | null meaning BOTH -- and the resolver asks the same question it asks today. Nothing about what a customer sees changes until the
    | owner turns it on.
    |
    */
    'theme' => [
        'publish_per_channel' => filter_var(env('GCC_THEME_PUBLISH_PER_CHANNEL', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | The broken-link log, and the redirect an operator writes on a line of it
    |--------------------------------------------------------------------------
    |
    | SEO settings / Error Logs is a screen this platform has shipped since 2024: every address that was asked for and not found, how often
    | it was asked for, and a field to send it somewhere. Nothing ever wrote a row -- its only writer was `app/Exceptions/Handler.php`,
    | which stopped being the exception handler when the project moved to `bootstrap/app.php` -- so the screen is empty on every
    | installation and the redirect field cannot fire. `App\Services\Seo\AddressNotFound` is that path, wired where the handler is.
    |
    | SHIPS OFF, and the switch is the point: turning it on starts one row per address that is asked for and not found, which a scanner
    | sweeping a site writes many of, and it makes the redirect field real. That is a change to a live shop -- an operator's to make, with
    | a screen to delete rows from -- and not one a deployment makes for them. With it off nothing is written and nothing is redirected.
    |
    | A row belongs to the market the address was asked in (`error_logs.storefront_country`), so one shop's broken link is not counted
    | against another's and a redirect written for one market is never applied to another.
    |
    */
    'not_found' => [
        // What stands until somebody uses the switch on that screen.
        'recorded' => filter_var(env('GCC_RECORD_NOT_FOUND', false), FILTER_VALIDATE_BOOLEAN),
        // The most addresses that are kept. The oldest one nobody drew a redirect for makes room for a new one.
        'most_kept' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Migrations that were rehearsed
    |--------------------------------------------------------------------------
    |
    | With this on, `php artisan migrate` and every button of the panel that runs it refuse a migration that no entry of
    | `database/data/migrations/rehearsals.json` names, before its first statement. SHIPS OFF: with it on, an update of the platform by its
    | vendor is refused too until it was rehearsed, which is what an operator of a live shop may want and a fresh installation cannot have.
    | Whatever it says, every migration that runs leaves a line in the audit trail. See App\Services\Migrations\MigrationWatch.
    |
    */
    'migrations' => [
        'only_rehearsed' => filter_var(env('GCC_MIGRATIONS_ONLY_REHEARSED', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'invoice' => [
        /*
         * The invoice numbers of each company (GCC-13, D1-03): one sequence for each, beside the order's own number and never in its place. An order takes the
         * next one when it is paid or delivered, whichever comes first. SHIPS OFF: every invoice carries the order's number alone, as it does today.
         *
         * On, it still numbers nothing until a company names the day its numbers begin (`gcc:legal-entity:upsert --invoices-from`), so switch it on first and
         * name the days after: an order placed before its company's day keeps the invoice its customer holds.
         *
         * The format is what a company's numbers read unless it has one of its own (`--invoice-format`). Tokens: {series} the key of the company's series,
         * {number} or {number:6} (with zeros up to six digits), {year} the year the order was placed in, {country} the country it was sold in. A number is
         * printed as it was given: a format changed later changes none. See App\Services\Storefront\InvoiceNumberAllocator.
         */
        'series' => [
            'enabled' => filter_var(env('GCC_INVOICE_SERIES_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'format' => env('GCC_INVOICE_SERIES_FORMAT', '{series}-{number:6}'),
        ],

        /*
         * The credit notes of an invoiced order (R-018): one for each refund, numbered in a sequence of their own under the same company's series key, and
         * printed behind the invoice. SHIPS OFF, and takes the tokens of the format above; {year} is the year the note is issued in. It asks nothing of an
         * order whose invoice has no number, so it does nothing while the series is off. See App\Services\Refund\CreditNotes.
         */
        'credit_notes' => [
            'enabled' => filter_var(env('GCC_CREDIT_NOTES_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'format' => env('GCC_CREDIT_NOTES_FORMAT', '{series}-CN-{number:6}'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reports
    |--------------------------------------------------------------------------
    |
    | How a report prints a labelled total covering orders sold in more than one currency. Each row of a report is already in the
    | money its own order was sold in; the total adds every row into one scalar and prints it in the panel's currency, which on a
    | six-market platform is a figure in no currency at all. One switch for all of them: the summary documents, the earning cards, and
    | the cards and payment panel above the order, transaction, expense, product and vendor-earning screens of both panels, and the tax reports of
    | Modules/TaxModule, their sheets and the seller app's list of them included. See
    | App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted for the decision and what reverses it.
    |
    */
    'reports' => [
        'how_a_total_over_many_currencies_is_printed' => env(
            'GCC_HOW_A_TOTAL_OVER_MANY_CURRENCIES_IS_PRINTED',
            App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY,
        ),
    ],

];
