<?php

/*
|--------------------------------------------------------------------------
| ZainCash, version 2
|--------------------------------------------------------------------------
|
| Facts of the provider, the same in every shop (docs/payments/iraq-qi-zain.md says where each was read, on 2027-01-01, and what was not read). Accounts,
| keys and markets are not here: they are set in the panel. ZainCash hands the live host to a merchant and publishes none, so an account writes it.
|
*/

return [
    'test_host' => 'pg-api-uat.zaincash.iq',

    // A host an account writes, and the page a customer is sent to, belong to this domain or are refused.
    'domain' => 'zaincash.iq',

    // Shown to the customer on its page. ZainCash takes neither a comma nor a plus sign in it.
    'service' => 'Order',
];
