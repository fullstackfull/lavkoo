<?php

/*
|--------------------------------------------------------------------------
| Multi-provider fulfillment (M5AZN + Torod Point / LogesTechs)
|--------------------------------------------------------------------------
|
| Everything here is a deployment-level default. Credentials are NEVER read from this file: they are
| entered in the admin panel (Integration Center) and stored encrypted in `integration_settings`.
|
| Outbound traffic is OFF until two independent switches are both on:
|   1. this file's `enabled` (an environment-level kill switch, FULFILLMENT_INTEGRATIONS_ENABLED), and
|   2. the provider's own `dispatch_enabled` setting in the admin panel.
*/

return [

    /*
    | Global kill switch. When false, no outbound provider call of any kind is made — not dispatch,
    | not sync, not even a connection test — and queued work waits instead of failing.
    |
    | The three switches in this file are read with FILTER_VALIDATE_BOOLEAN, not a (bool) cast: the cast turns the usual ways of
    | writing "off" (off, no, n, disabled, 0.0) into TRUE, so a person typing one of them in a hurry would switch the thing ON.
    | Here only true, 1, on and yes mean on; anything else, a typo included, means off.
    */
    'enabled' => filter_var(env('FULFILLMENT_INTEGRATIONS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | Second, independent environment switch: may anything be WRITTEN to a provider (an order, a product, a
    | cancellation)? Off by default, and it is enforced by the transport itself, below every other switch: with it
    | off the integration is READ-ONLY (logins and reads only) however the admin panel is configured. A staging copy of
    | production must keep this off. Turn it on only for a deliberate go-live. See docs/integrations/operations.md.
    */
    'external_writes_enabled' => filter_var(env('FULFILLMENT_EXTERNAL_WRITES_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | Parent-order currency the providers are paid/collect in. The store is KSA-only; amounts sent to a
    | provider are converted from the platform's stored base currency to this code.
    */
    /*
    | Changing a product's fulfilment provider is a decision about what comes NEXT: an order already placed carries the provider it was placed with
    | (the line's own snapshot, which the router reads instead of the product), so a shipment in flight never moves and a line not routed yet keeps
    | its provider too. The change records how many such lines stayed behind.
    |
    | true restores the older, stricter rule: refuse the change until every order for the product has finished with its current provider. Nothing in
    | the code needs it; it is here for an owner who prefers the product and its open orders never to disagree.
    */
    'lock_provider_while_orders_are_in_flight' => filter_var(env('FULFILLMENT_LOCK_PROVIDER_WHILE_ORDERS_IN_FLIGHT', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | A provider's count is what THAT provider holds. When a product leaves a provider and the new owner has given no figure of its own (it goes back in-house, or the new
    | provider has reported nothing), the storefront's stock is set to zero and the number it had is recorded with the change: the product stops being sold until a person
    | confirms what is really on the shelf, instead of selling units that are in somebody else's warehouse.
    |
    | false leaves the old number in place for an owner who would rather correct it themselves. The stock is never raised by this, only stopped.
    */
    'stop_selling_when_a_product_leaves_a_provider' => filter_var(env('FULFILLMENT_STOP_SELLING_WHEN_A_PRODUCT_LEAVES_A_PROVIDER', true), FILTER_VALIDATE_BOOLEAN),

    'currency' => env('FULFILLMENT_CURRENCY', (require __DIR__ . '/home.php')['currency']),

    /*
    | WHICH currency a courier is paid in for an order (C-15, finding E11-F02), which is not the same question as how many decimals
    | that currency has -- that part is finished and carried end to end. Today every shipment is stamped with the currency
    | `currency` above names, whatever market the order was sold in, so a Kuwaiti order would be sent a riyal figure and the dinars
    | the courier collected would be reconciled against riyals. The cost of each answer falls on a courier invoice, so it is the
    | owner's decision: docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 2.
    |
    |   'as_configured_today'    the default: one currency for every provider, exactly as the platform runs now
    |   'the_orders_market'      option B: the currency the customer was charged in, from the order's storefront snapshot
    |   'the_provider_account'   option C: the first currency the provider account settles in, from the list the account keeps
    |
    | Option B is the one that was decided. Under it the amounts of an order are stated in the order's own currency and rounded to that
    | currency's decimals (ProviderCurrency). Neither carrier's order NAMES a currency, so under every rule a shipment goes out only on an
    | account that settles in the currency its figures are in, and waits otherwise: five dinars sent to a riyal account would be collected
    | as five riyals. Which currencies an account settles in is `settlement_currencies`, kept by the account itself or stated for it under
    | `accounts` below; an account with no list settles in `currency` above and nothing else. An unrecognised value is read as the default,
    | which is also how to go back.
    */
    'settlement_currency' => env('FULFILLMENT_SETTLEMENT_CURRENCY', App\Services\Fulfillment\Support\WhatACourierIsPaidIn::AS_CONFIGURED_TODAY),

    /*
    | What the CHECKOUT does with a line whose stored execution source this installation cannot resolve (C-03, finding E11-F05).
    |
    | `products.fulfillment_provider` is free text. A carrier taken out of `providers` below while products still name it, an import
    | that wrote a supplier's own spelling, or a hand edit all leave a value nothing can route. Such a line used to be packed
    | in-house without a word -- the one outcome nobody chose. The admin product list already shows it as its own state; the
    | checkout's answer is the owner's decision, because the two safe ones fail in opposite directions:
    |
    |   'in_house_today'  the default: packed in-house, no ownership snapshot, the order is placed. The platform as it runs now
    |   'refuse'          the checkout refuses the line, which rolls the order transaction back. Nothing is sold that nobody can ship
    |   'hold'            the order is placed and the line is frozen unrouted, so a person looks at it before anything ships
    |
    | A carrier DECLARED in `providers` below is not an unknown source, whether or not it has a case in ProviderCode: the registry
    | answers for it and its lines are snapshotted like any other. An unrecognised value here is read as the default, so a typo in
    | the environment cannot stop a checkout.
    */
    'unknown_source' => env('FULFILLMENT_UNKNOWN_SOURCE', App\Services\Fulfillment\Support\WhatAnUnknownSourceDoes::IN_HOUSE_TODAY),

    /*
    | Which source fulfils a MARKET's own goods: the products of that market that name no carrier of their own (C-03).
    |
    | In-house is an implicit NULL on a product, which is the right default for the one country this platform has served -- the shop
    | and the country are the same thing there. For a second country it is a guess dressed as a default: a Kuwaiti product that names
    | no carrier would be packed by the Saudi shop, because nothing says what Kuwait's own goods are fulfilled by.
    |
    | A map of market code to carrier code, EMPTY as it ships, so every market keeps the implicit in-house default and a Saudi
    | checkout freezes exactly the rows it freezes today. A market that names a source has its unsourced lines frozen with that source
    | and routed to it; a product that names a carrier itself always wins, because it was assigned to it on purpose.
    |
    |   'market_own_goods_source' => ['KW' => 'torod_point'],
    |
    | A code no carrier answers for is not read as in-house: it is an unknown source and follows `unknown_source` above, whose default
    | is today's platform -- so a misspelt entry cannot stop a checkout and cannot quietly send a parcel anywhere either.
    */
    'market_own_goods_source' => [],

    /*
    | C-04: whether a line the PLATFORM fulfils itself is written down with the source `in_house`, or left as an absence.
    |
    | Today a line nobody else fulfils writes no fulfillment row at all, and the absence IS the in-house default. That is unambiguous for
    | an operator reading one order and useless for a reader of the records: "we packed it" and "nothing was recorded" look the same, and
    | only one of them is a fact. With this on, such a line is frozen like any other -- same figures, same variation, same market -- with
    | `provider` = `in_house`, no mapping, no external id and no supplier cost, because there is no supplier.
    |
    | FALSE as it ships, so the Saudi checkout writes exactly the rows it writes today and every test that counts them is unchanged.
    | Turning it on writes one row per in-house line from that moment: it says nothing about the lines that came before, and nothing reads
    | it as a routing instruction -- the source says who packs a line, not where it goes.
    */
    'record_in_house_source' => filter_var(env('FULFILLMENT_RECORD_IN_HOUSE_SOURCE', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | Codes the store's own currency table may use for a currency that providers know by its ISO code. This store's riyal is
    | stored as "KSA" (the country, not the currency): it is the same money as SAR, so an amount in it needs no conversion, and a
    | provider is always sent the ISO code. The map is read in one direction only (store spelling => ISO code); it never changes a
    | row of the currency table.
    */
    'currency_aliases' => [
        'KSA' => 'SAR',
    ],

    'queue' => [
        'connection' => env('FULFILLMENT_QUEUE_CONNECTION'),
        'name' => env('FULFILLMENT_QUEUE', 'fulfillment'),
    ],

    'http' => [
        'connect_timeout' => 5,
        'timeout' => 20,
        // Reads only. A write is never retried inside the HTTP client: whether it may be repeated is
        // decided by the fulfillment state machine, which knows whether the first attempt could have
        // been accepted.
        'read_retries' => 2,
        'read_retry_delay_ms' => 400,
    ],

    'tracking' => [
        // An open shipment that has heard nothing from its provider for this long is reported by the readiness check.
        'stale_hours' => 48,
    ],

    'retry' => [
        'max_attempts' => 5,
        // Seconds to wait before attempt N+1 after a failure that is KNOWN not to have been accepted.
        'backoff_seconds' => [60, 300, 900, 3600, 21600],
        // A fulfillment stuck "dispatching" this long lost its worker mid-request. Its outcome is
        // unknown, so it moves to reconcile_pending — it is never simply re-sent.
        'stuck_dispatching_minutes' => 10,
        'max_reconcile_attempts' => 6,
    ],

    'dispatch' => [
        // Parent order statuses that make an order eligible for routing (in addition to the payment
        // rule: paid, or cash on delivery). Providers may narrow this in their own settings.
        'order_statuses' => ['confirmed', 'processing'],
    ],

    'cod' => [
        // A cash-on-delivery order whose collection would be split across more than one collector
        // (two providers, or a provider plus in-house delivery) is held unless this is true AND every
        // provider involved has `cod_verified` set in its settings. See docs/integrations/cod.md.
        'allow_mixed' => filter_var(env('FULFILLMENT_ALLOW_MIXED_COD', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'logs' => [
        'retention_days' => 60,
        'max_body_bytes' => 8192,
    ],

    'webhooks' => [
        // Provider timestamps further in the future than this are treated as clock-skewed and clamped.
        'max_future_skew_seconds' => 300,
    ],

    'providers' => [

        'm5azn' => [
            'label' => 'M5AZN',
            'label_ar' => 'M5AZN',
            'role' => 'dropshipping_supplier',
            // Official docs list three regional servers; this store trades in KSA only.
            'default_base_url' => 'https://m5azn.com',
            'default_country' => 'SA',
            // What is true of ONE country's account with this carrier and of no other (c:353): the country its goods leave from, the currencies
            // it settles in, and the country an order names when nothing says where it is going. These are not defaults of the carrier, which
            // every account of it would inherit: an account of another country is stated under its own code, or keeps them itself on its page,
            // and what an account keeps always wins. The platform-wide account is read as the account of the country it serves -- the default
            // storefront's, unless its settings name another.
            'accounts' => [
                'SA' => [
                    'storefront_country' => 'SA',
                    'settlement_currencies' => ['SAR'],
                    'country_code' => 'SA',
                    'country_name' => 'Saudi Arabia',
                ],
            ],
            // The source-to-destination country routes this carrier serves, and the routes it can collect cash on (H1-02). A route
            // nobody declares is NOT served: a shipment to a country the carrier does not cover would be sent, refused by the carrier and
            // paid for by the customer first, so the dispatcher holds it (hold_route_unsupported) instead. The pairs below are exactly what
            // this platform does today -- the Kingdom to the Kingdom -- so a Saudi shipment is unchanged and no other route opens by itself.
            // WHICH CARRIER REALLY SERVES WHICH COUNTRY, under which contract and company id, is the owner's question Q-33: these lines hold
            // the answer once it is written down, they do not invent it. `*` on either side means any country, for a carrier that genuinely
            // covers everything. Collecting cash abroad is a separate arrangement from carrying a parcel abroad, which is why it is a second
            // list rather than a flag.
            'routes' => ['SA:SA'],
            'cash_on_delivery_routes' => ['SA:SA'],
            'adapter' => \App\Services\Fulfillment\Providers\M5azn\M5aznAdapter::class,
            // Accounts of its branches in the Emirates and Oman, and further ones in Saudi Arabia. The account that stood before stays where it is.
            'more_accounts' => 'carrier_accounts.m5azn',
            'connector' => \App\Services\Fulfillment\Providers\M5azn\M5aznConnector::class,
            // What a person types. The token is issued for these and is thrown away with them.
            'secret_keys' => ['email', 'password', 'webhook_secret'],
            // M5AZN's official docs (m5azn-api.stoplight.io, retrieved 2026-11-05) document nine
            // operations. These flags state what that documentation actually establishes — they are
            // not aspirations. `false` means "not documented", not "not wanted".
            'documented' => [
                'login' => true,
                'catalog_list' => true,
                'catalog_details' => true,
                'stock_change_feed' => true,
                'create_order' => true,
                'order_list' => true,
                'order_details' => true,
                'product_push_webhook' => false,
                'order_status_webhook' => false,
                'cancel_order' => false,
                'return_order' => false,
                'margin_read' => false,
                'margin_write' => false,
                'response_schemas' => false,
            ],
        ],

        'torod_point' => [
            'label' => 'Torod Point',
            'label_ar' => 'تورود بوينت',
            'role' => 'fulfillment_warehouse',
            // The source-to-destination country routes this carrier serves, and the routes it can collect cash on (H1-02). A route
            // nobody declares is NOT served: a shipment to a country the carrier does not cover would be sent, refused by the carrier and
            // paid for by the customer first, so the dispatcher holds it (hold_route_unsupported) instead. The pairs below are exactly what
            // this platform does today -- the Kingdom to the Kingdom -- so a Saudi shipment is unchanged and no other route opens by itself.
            // WHICH CARRIER REALLY SERVES WHICH COUNTRY, under which contract and company id, is the owner's question Q-33: these lines hold
            // the answer once it is written down, they do not invent it. `*` on either side means any country, for a carrier that genuinely
            // covers everything. Collecting cash abroad is a separate arrangement from carrying a parcel abroad, which is why it is a second
            // list rather than a flag.
            'routes' => ['SA:SA'],
            'cash_on_delivery_routes' => ['SA:SA'],
            // Fulfillment API v5 — warehouse products and warehouse (fulfillment) orders.
            'default_base_url' => 'https://apisv5.logestechs.com/api',
            // Lastmile API v2 — used ONLY for cities, package cancel, AWB and package status. Its
            // "create shipment" call is deliberately never made: a warehouse order produces its own
            // last-mile package, so calling both would ship the parcel twice.
            'default_lastmile_base_url' => 'https://apisv2.logestechs.com/api',
            // Our LogesTechs company id (supplied by the business). It is pre-filled in the admin form
            // and must be saved there; it is not a secret. Never take this from an API example.
            'default_company_id' => 714,
            // What is true of ONE country's account with this carrier and of no other: see the same key of M5AZN above.
            'accounts' => [
                'SA' => ['storefront_country' => 'SA', 'settlement_currencies' => ['SAR']],
            ],
            'adapter' => \App\Services\Fulfillment\Providers\TorodPoint\TorodPointAdapter::class,
            /*
            | The city-list refresh (Lastmile `addresses/cities`), which the page walk reads within these limits. The
            | cached copy is 20,858 cities at 100 a page — about 209 pages — so the first version's 100-page ceiling
            | could not reach the end of the list; 250 leaves room for it to grow. These are the deployment defaults:
            | the sync needs no hand-edited setting on a server, and an environment variable only moves them.
            |
            | Every value is clamped by `TorodCityDirectory` (max_pages to MAX_PAGES_CEILING = 500 pages = 50,000
            | cities, max_seconds to 1800), so no setting here can make the walk unbounded. The walk also stops by
            | itself the moment a page repeats what it has seen, comes back empty, or the provider's own total is
            | reached — the ceilings are the last resort, not the normal end.
            |
            | A walk that runs out of pages or time is reported `partial`: it still adds and updates every city it
            | read, and a partial reading never deletes a city, never marks one missing and never changes a mapping a
            | person approved. So raising a limit can only read more, and lowering one can only read less.
            */
            'cities' => [
                'max_pages' => (int) env('TOROD_CITY_SYNC_MAX_PAGES', 250),
                // The surface the sync runs on: a console run (the `fulfillment:sync` command, the queue worker, the
                // schedule) walks the whole list; the admin's "sync now" answers an HTTP request and stays short.
                'max_seconds_console' => (int) env('TOROD_CITY_SYNC_MAX_SECONDS', 600),
                'max_seconds_web' => 45,
                // Fewer cities than this is never taken for a whole country's list on the weakest evidence alone.
                'complete_floor' => 1000,
            ],
            // What the three LogesTechs documents (Lastmile API v2, Fulfillment API v5, webhook status
            // updates) actually establish. `false` = "not documented", never "not wanted".
            'documented' => [
                'fulfillment_product_bulk_upsert' => true,
                'fulfillment_product_list' => true,
                'fulfillment_product_category_list' => true,
                'fulfillment_order_create' => true,
                'fulfillment_order_list' => true,
                'villages_search' => true,
                'lastmile_cities' => true,
                'lastmile_cancel_package' => true,
                'lastmile_awb' => true,
                'lastmile_package_status' => true,
                'lastmile_create_shipment' => true,
                'lastmile_webhook' => true,
                'fulfillment_webhook' => true,
                'webhook_signature' => false,
                'product_list_response_schema' => false,
                'product_list_stock_quantity' => false,
                'warehouse_inventory_endpoint' => false,
                'warehouse_order_create_response_schema' => false,
                'warehouse_order_list_response_schema' => false,
                'warehouse_order_cancel' => false,
                'warehouse_order_status_by_id' => false,
                'cod_collection_method_values' => false,
                'error_response_format' => false,
            ],
        ],

        'oto' => [
            'label' => 'OTO',
            'label_ar' => 'أوتو',
            'reference_code' => 'OT',
            // It carries the shop's own goods and supplies none, so it is not among the sources a product can be given.
            'role' => 'shipping_platform',
            'supplies_goods' => false,
            'adapter' => \App\Services\Fulfillment\Providers\Oto\OtoAdapter::class,
            // A shop may hold several accounts of OTO in one country, so they are not kept one to a country like the two carriers above.
            'account_book' => \App\Services\Fulfillment\Providers\Oto\OtoAccounts::class,
            'money_of_own_goods' => \App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods::class,
            'units_of_own_goods' => \App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder::class,
            // docs.tryoto.com/api-reference/introduction/sandbox, read 2027-01-01.
            'environments' => [
                'live' => 'https://api.tryoto.com',
                'test' => 'https://staging-api.tryoto.com',
            ],
            // OTO is a platform over many carriers. Whether a place is served, and whether cash is collected there, is the word of the carrier
            // behind the offer a parcel is sent on, and it is asked parcel by parcel; a country is not promised here.
            'routes' => ['*:*'],
            'cash_on_delivery_routes' => ['*:*'],
            // docs.tryoto.com/api-reference, read 2027-01-01. `false` = "not documented", never "not wanted".
            'documented' => [
                'login' => true,
                'create_order' => true,
                'order_details' => true,
                'cancel_order' => true,
                'return_order' => true,
                'order_status_webhook' => true,
                'price_validity' => false,
                'new_orders_signature' => false,
                'shipment_error_signature' => false,
                'list_of_returns_response_schema' => false,
            ],
        ],

        // docs.bosta.co/api version 2.0.0 and docs-fulfillment.bosta.co, read 2027-01-01. Shipping and fulfilment are two services, each with a key and an
        // address of its own; one account may hold either or both.
        'bosta' => [
            'label' => 'Bosta',
            'label_ar' => 'بوسطة',
            'reference_code' => 'BO',
            'role' => 'shipping_and_fulfilment',
            'supplies_goods' => false,
            'account_book' => 'carrier_accounts.bosta',
            'connector' => \App\Services\Fulfillment\Providers\Bosta\BostaConnector::class,
            'adapter' => \App\Services\Fulfillment\Providers\Bosta\BostaAdapter::class,
            'client' => \App\Services\Fulfillment\Providers\Bosta\BostaClient::class,
            'money_of_own_goods' => \App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods::class,
            'units_of_own_goods' => \App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder::class,
            'facts_of_a_parcel' => \App\Services\Fulfillment\Providers\Entrusted\EntrustedPlanner::class,
            'places' => \App\Services\Fulfillment\Providers\Bosta\BostaPlaces::class,
            'desks' => [
                'shipping' => \App\Services\Fulfillment\Providers\Bosta\BostaDelivery::class,
                'fulfilment' => \App\Services\Fulfillment\Providers\Bosta\BostaWarehouse::class,
            ],
            // No test environment is documented for either, so there is none to choose.
            'environments' => [
                'shipping' => ['live' => 'https://app.bosta.co/api/v2'],
                'fulfilment' => ['live' => 'https://api-fulfillment.bosta.co/api/v1'],
            ],
            'secret_keys' => ['shipping_key', 'fulfilment_key', 'webhook_key'],
            // Bosta's own number of a country, which its list of districts is asked by.
            'country_ids' => ['EG' => '60e4482c7cb7d4bc4849c4d5'],
            // The most cash one delivery may collect, in the currency of the country.
            'most_cash' => 30000,
            'routes' => ['EG:EG'],
            'cash_on_delivery_routes' => ['EG:EG'],
            'operations' => [
                'bosta_create_delivery' => ['write', ['POST']],
                'bosta_find_deliveries' => ['read', ['POST']],
                'bosta_view_delivery' => ['read', ['GET']],
                'bosta_terminate_delivery' => ['write', ['DELETE']],
                'bosta_labels' => ['read', ['POST'], 'document'],
                'bosta_locations' => ['read', ['GET']],
                'bosta_districts' => ['read', ['GET'], 'things'],
                'bosta_ask_pickup' => ['write', ['POST']],
                'bosta_find_pickups' => ['read', ['GET']],
                'bosta_delete_pickup' => ['write', ['DELETE']],
                'bosta_create_order' => ['write', ['POST']],
                'bosta_find_orders' => ['read', ['GET']],
                'bosta_view_order' => ['read', ['GET']],
                'bosta_cancel_order' => ['write', ['PUT']],
                'bosta_create_return' => ['write', ['POST']],
                'bosta_create_exchange' => ['write', ['POST']],
                'bosta_zones' => ['read', ['GET'], 'things'],
                'bosta_products' => ['read', ['GET'], 'things'],
                'bosta_product' => ['read', ['GET'], 'things'],
                'bosta_create_product' => ['write', ['POST'], 'things'],
            ],
            'documented' => [],
        ],

        // help.flextock.com/external-integration, read 2027-01-01. Most of its questions are POST requests.
        'flextock' => [
            'label' => 'Flextock',
            'label_ar' => 'فلكستوك',
            'reference_code' => 'FX',
            'role' => 'fulfilment_center',
            'supplies_goods' => false,
            'account_book' => 'carrier_accounts.flextock',
            'connector' => \App\Services\Fulfillment\Providers\Flextock\FlextockConnector::class,
            'adapter' => \App\Services\Fulfillment\Providers\Flextock\FlextockAdapter::class,
            'client' => \App\Services\Fulfillment\Providers\Flextock\FlextockClient::class,
            'money_of_own_goods' => \App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods::class,
            'units_of_own_goods' => \App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder::class,
            'facts_of_a_parcel' => \App\Services\Fulfillment\Providers\Entrusted\EntrustedPlanner::class,
            'places' => \App\Services\Fulfillment\Providers\Flextock\FlextockPlaces::class,
            'desks' => ['fulfilment' => \App\Services\Fulfillment\Providers\Flextock\FlextockWarehouse::class],
            'environments' => ['fulfilment' => ['live' => 'https://api.flextock.com']],
            'secret_keys' => ['username', 'password', 'key'],
            'routes' => ['EG:EG'],
            'cash_on_delivery_routes' => ['EG:EG'],
            'operations' => [
                'flextock_sign_in' => ['auth', ['POST']],
                'flextock_renew_token' => ['auth', ['POST']],
                'flextock_products' => ['read', ['POST'], 'things'],
                'flextock_create_products' => ['write', ['POST'], 'things'],
                // Asked by SKU only. Without SKUs Flextock marks what it answered as received, and that would be a change there.
                'flextock_stock' => ['read', ['POST'], 'things'],
                'flextock_create_order' => ['write', ['POST']],
                'flextock_order_status' => ['read', ['POST']],
                'flextock_order_details' => ['read', ['GET']],
                'flextock_cancel_order' => ['write', ['POST']],
                'flextock_create_return' => ['write', ['POST']],
                // Flextock marks the orders as printed when it answers their labels, so it waits with the writes.
                'flextock_labels' => ['write', ['POST'], 'document'],
            ],
            'documented' => [],
        ],

        // Mylerz is not connected: no public interface for merchants of Egypt was found on mylerz.com (read 2027-01-01), so it has no operation here and
        // its adapter makes no call at all. Parcels are written in a file for a person, and what that person brings back is read from files.
        'mylerz' => [
            'label' => 'Mylerz',
            'label_ar' => 'مايلرز',
            'reference_code' => 'ML',
            'role' => 'shipping_and_fulfilment',
            'supplies_goods' => false,
            'account_book' => 'carrier_accounts.mylerz',
            'connector' => \App\Services\Fulfillment\Providers\Mylerz\MylerzConnector::class,
            'adapter' => \App\Services\Fulfillment\Providers\Mylerz\MylerzAdapter::class,
            'money_of_own_goods' => \App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods::class,
            'units_of_own_goods' => \App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder::class,
            'facts_of_a_parcel' => \App\Services\Fulfillment\Providers\Mylerz\MylerzPlanner::class,
            'secret_keys' => [],
            'routes' => [],
            'cash_on_delivery_routes' => [],
            'operations' => [],
            'documented' => [
                'public_interface' => false,
            ],
        ],

        // Aramex on an account of the shop's own. That it also keeps and packs goods is another contract, and no page of theirs is a proof of one.
        'aramex' => [
            'label' => 'Aramex',
            'label_ar' => 'أرامكس',
            'reference_code' => 'AX',
            'role' => 'shipping_company',
            'supplies_goods' => false,
            'account_book' => 'carrier_accounts.aramex',
            'connector' => \App\Services\Fulfillment\Providers\Aramex\AramexConnector::class,
            'adapter' => \App\Services\Fulfillment\Providers\Aramex\AramexAdapter::class,
            'money_of_own_goods' => \App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods::class,
            'units_of_own_goods' => \App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder::class,
            'facts_of_a_parcel' => \App\Services\Fulfillment\Providers\Aramex\AramexPlanner::class,
            'secret_keys' => \App\Services\Fulfillment\Providers\Aramex\AramexAccount::SECRETS,
            // The dispatcher is let through here because each account has its own roads, and those are asked before a parcel is planned and before it is sent.
            'routes' => ['*:*'],
            'cash_on_delivery_routes' => ['*:*'],
            // SOAP, so every question is a POST too. Printing asks for the paper of a shipment that stands, by its number.
            'operations' => [
                'aramex_states' => ['read', ['POST'], 'things'],
                'aramex_cities' => ['read', ['POST'], 'things'],
                'aramex_is_served' => ['read', ['POST']],
                'aramex_rate' => ['read', ['POST']],
                'aramex_track' => ['read', ['POST']],
                'aramex_is_delivered' => ['read', ['POST']],
                'aramex_track_pickup' => ['read', ['POST']],
                'aramex_print_label' => ['read', ['POST']],
                'aramex_reserve_number' => ['write', ['POST']],
                'aramex_create_shipment' => ['write', ['POST']],
                'aramex_create_pickup' => ['write', ['POST']],
                'aramex_cancel_pickup' => ['write', ['POST']],
            ],
            // The contracts under ws.aramex.net/ShippingAPI.V2 (`?singleWsdl`), read 2027-01-01. `false`: no operation does it, or it is not said.
            'documented' => [
                'create_shipment' => true,
                'reserve_shipment_number' => true,
                'print_label' => true,
                'create_pickup' => true,
                'cancel_pickup' => true,
                'track_shipment' => true,
                'calculate_rate' => true,
                'list_of_cities' => true,
                'cancel_shipment' => false,
                'search_by_own_reference' => false,
                'notices' => false,
                'statement_of_collection' => false,
                'price_validity' => false,
                'list_of_tracking_codes' => false,
                'test_address' => false,
            ],
        ],
    ],
];
