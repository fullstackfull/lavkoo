<?php

/*
|--------------------------------------------------------------------------
| Ziina
|--------------------------------------------------------------------------
|
| Facts of the provider, the same in every shop and read from its documentation on 2026-12-31 (docs/payments/ziina.md). Accounts, keys, markets and
| currencies are not here: they are set in the panel. There is one host for test and live, and they differ by a flag of the request.
|
*/

return [
    'api' => 'https://api-v2.ziina.com/api',

    // The domain the page a customer pays on must stand under.
    'page_domain' => 'ziina.com',

    // https://docs.ziina.com/supported-currencies — these are sent in thousandths and in whole tens of them, every other currency in hundredths.
    'in_thousandths' => ['BHD', 'KWD', 'OMR'],

    // The least it takes, in the smallest unit. It states one for this currency alone.
    'least' => ['AED' => 200],

    'connect_timeout' => 5,
    'timeout' => 20,

    // https://docs.ziina.com/api-reference/webhook — "Do not accept the webhook if it comes from a different IP address". Behind a proxy the
    // address is read through TRUSTED_PROXIES (config/trustedproxy.php); without it every delivery carries the proxy's address and is refused.
    'notification_addresses' => ['3.29.184.186', '3.29.190.95', '20.233.47.127', '13.202.161.181'],
];
