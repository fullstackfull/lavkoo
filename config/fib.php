<?php

/*
|--------------------------------------------------------------------------
| First Iraqi Bank (FIB)
|--------------------------------------------------------------------------
|
| Facts of the bank, the same in every shop, read on 2027-01-01 (docs/payments/iraq-fastpay-fib.md). Accounts, keys and markets are not here: they are set
| in the panel. The bank publishes the address of its trial environment alone; the live one is written on the account as the contract names it.
|
*/

return [
    'trial_host' => 'https://fib.stage.fib.iq',

    // An address of the service under any other name is not sent a key.
    'domains' => ['fib.iq', 'fibpayment.com'],

    // The links that open its apps stand under these names.
    'link_domains' => ['first-iraqi-bank.co', 'fib.iq'],

    'sign_in_path' => '/auth/realms/fib-online-shop/protocol/openid-connect/token',
    'payments_path' => '/protected/v1/payments',
];
