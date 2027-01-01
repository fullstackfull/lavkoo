<?php

/*
|--------------------------------------------------------------------------
| Wayl
|--------------------------------------------------------------------------
|
| Facts of the provider, the same in every shop and read from wayl.io/docs and api.thewayl.com/openapi.v1.json on 2027-01-01
| (docs/payments/iraq-asia-wayl.md). Accounts, keys and markets are not here: they are set in the panel. Trying and real payments share one address and differ
| by `env` in the request.
|
*/

return [
    'api' => 'https://api.thewayl.com',

    // The host of the page a customer pays on, as the answer to a new link names it.
    'page_host' => 'checkout.thewayl.com',

    // Whole dinars. The same for a payment and for a refund.
    'least' => 1000,

    // How long a link can be paid, as `linkExpiresIn` in minutes.
    'link_minutes' => 30,
];
