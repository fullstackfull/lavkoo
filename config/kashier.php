<?php

/*
|--------------------------------------------------------------------------
| Kashier
|--------------------------------------------------------------------------
|
| Facts of the provider, the same in every shop and read from developers.kashier.io on 2027-01-01 (docs/payments/kashier.md). Accounts, keys, markets and
| currencies are not here: they are set in the panel. Test and live are two hosts with keys of their own.
|
*/

return [
    'hosts' => [
        'test' => ['api' => 'https://test-api.kashier.io', 'orders' => 'https://test-fep.kashier.io'],
        'live' => ['api' => 'https://api.kashier.io', 'orders' => 'https://fep.kashier.io'],
    ],

    // The host of the page a customer pays on, in both environments.
    'page_host' => 'payments.kashier.io',

    // What the page is told of a lender. The documentation writes one of them; the others stand in the contract and are written on the account.
    'lenders' => ['valu' => 'valu'],

    // How long a page stays open, and how long a link that was sent to somebody does.
    'page_minutes' => 30,
    'link_minutes' => 1440,
    'tries_on_one_page' => 3,
];
