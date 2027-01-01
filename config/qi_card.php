<?php

/*
|--------------------------------------------------------------------------
| Qi Card
|--------------------------------------------------------------------------
|
| Facts of the provider, the same in every shop (docs/payments/iraq-qi-zain.md says where each was read, on 2027-01-01, and what was not read). Accounts,
| keys and markets are not here: they are set in the panel. The live host was found in no official source, so an account writes the one of its contract.
|
*/

return [
    'test_host' => 'uat-sandbox-3ds-api.qi.iq',
    'path' => '/api/v1',

    // A host an account writes, and the page a customer is sent to, belong to this domain or are refused.
    'domain' => 'qi.iq',
];
