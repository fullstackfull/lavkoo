<?php

/*
|--------------------------------------------------------------------------
| FastPay
|--------------------------------------------------------------------------
|
| Facts of the provider, the same in every shop, read on 2027-01-01 (docs/payments/iraq-fastpay-fib.md). Accounts, keys and markets are not here: they are
| set in the panel. FastPay does not publish the address of its service, so each account carries the one its contract names.
|
*/

return [
    // Its service, its page and its panel all stand under this name.
    'domain' => 'fast-pay.iq',

    // Every address of the trial environment it shows begins with this.
    'trial_hosts_begin_with' => 'staging-',

    'path' => '/api/v1/public/pgw/payment',
];
