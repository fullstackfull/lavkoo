<?php

/*
|--------------------------------------------------------------------------
| AsiaPay in Iraq
|--------------------------------------------------------------------------
|
| Facts of the provider at asiapay.iq, the same in every shop and read on 2027-01-01 (docs/payments/iraq-asia-wayl.md). It is not the company of the same
| name in Hong Kong. Accounts, keys and markets are not here: they are set in the panel.
|
*/

return [
    // The address for trying is published. The one for real payments is not: AsiaPay gives it with the contract and it is written on the account.
    'test_address' => 'https://apitest.asiapay.iq:5443/apiaccess',

    // Both the address of an account and the page a customer pays on must stand under it.
    'domain' => 'asiapay.iq',

    // How long an order can be paid, as `timeout_express` in minutes.
    'page_minutes' => 30,
];
