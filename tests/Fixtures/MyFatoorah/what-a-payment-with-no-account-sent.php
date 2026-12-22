<?php

/*
| What this integration sent for payments that name no company account: the method, the address, the key and the body of every call, in the order they
| left the server, for the platform's account in production and in the sandbox.
|
| RECORDED at commit 510baca6, before a payment could be started, verified or refunded through an account of its own, and not composed since. A line
| here changes only when what a payment of the platform's account sends is meant to change.
|
| `answered` is two payments started, the first confirmed by its customer's return and refunded in part, the second by the reconciliation sweep, and the
| connection test. `notified` is one confirmed by its notification, refunded by an operator and its refund read again, and one whose create call was
| never answered, pressed again and found by its reference. Every call carried `Accept` and `Content-Type: application/json`.
*/

return [
    'live' => [
        'answered' => [
            ['POST', 'https://api-sa.myfatoorah.com/v3/payments', 'platform-live-key',
                '{"Order":{"Amount":150.75,"Currency":"SAR","ExternalIdentifier":"pk-cf4c4732fd3b8f8a55b60871950a2f22-1"},'
                . '"IntegrationUrls":{"Redirection":"http:\/\/localhost\/payment\/myfatoorah\/callback?reference=pk-cf4c4732fd3b8f8a55b60871950a2f22-1",'
                . '"Webhook":"http:\/\/localhost\/api\/myfatoorah\/webhook"},'
                . '"Language":"EN","NotificationOption":"LINK","PaymentExpiry":"2026-12-24T05:00:00Z",'
                . '"MetaData":{"UDF1":"11111111-2222-4333-8444-555555555555","UDF2":"order","UDF3":"live"},'
                . '"Customer":{"Name":"Test Customer","Email":"c@example.com","Mobile":{"CountryCode":"966","Number":"551234567"}}}'],
            ['POST', 'https://api-sa.myfatoorah.com/v3/payments', 'platform-live-key',
                '{"Order":{"Amount":99.9,"Currency":"SAR","ExternalIdentifier":"pk-89d07480e9d09240f9e7d59d4913aa6a-1"},'
                . '"IntegrationUrls":{"Redirection":"http:\/\/localhost\/payment\/myfatoorah\/callback?reference=pk-89d07480e9d09240f9e7d59d4913aa6a-1",'
                . '"Webhook":"http:\/\/localhost\/api\/myfatoorah\/webhook"},'
                . '"Language":"EN","NotificationOption":"LINK","PaymentExpiry":"2026-12-24T05:00:00Z",'
                . '"MetaData":{"UDF1":"99999999-8888-4777-8666-555555555555","UDF2":"order","UDF3":"live"},'
                . '"Customer":{"Name":"Second","Mobile":{"CountryCode":"966","Number":"557654321"}}}'],
            ['GET', 'https://api-sa.myfatoorah.com/v3/payments/PAY-1', 'platform-live-key', ''],
            ['GET', 'https://api-sa.myfatoorah.com/v3/invoices/INV-2', 'platform-live-key', ''],
            ['GET', 'https://api-sa.myfatoorah.com/v3/payments/PAY-2', 'platform-live-key', ''],
            ['POST', 'https://api-sa.myfatoorah.com/v3/refunds', 'platform-live-key',
                '{"PaymentId":"PAY-1","Amount":50.25,"ExternalIdentifier":"rf-8cea0ef1e688dead8a0f57c2590724642b63781a","Comment":"returned","ServiceChargeOnCustomer":false}'],
            ['GET', 'https://api-sa.myfatoorah.com/v3/payment-methods', 'platform-live-key', ''],
        ],
        'notified' => [
            ['POST', 'https://api-sa.myfatoorah.com/v3/payments', 'platform-live-key',
                '{"Order":{"Amount":200.1,"Currency":"SAR","ExternalIdentifier":"pk-624378c955a8aeaeecb1db5213b8b90c-1"},'
                . '"IntegrationUrls":{"Redirection":"http:\/\/localhost\/payment\/myfatoorah\/callback?reference=pk-624378c955a8aeaeecb1db5213b8b90c-1",'
                . '"Webhook":"http:\/\/localhost\/api\/myfatoorah\/webhook"},'
                . '"Language":"EN","NotificationOption":"LINK","PaymentExpiry":"2026-12-24T07:00:00Z",'
                . '"MetaData":{"UDF1":"33333333-2222-4333-8444-555555555555","UDF2":"order","UDF3":"live"},'
                . '"Customer":{"Name":"Test Customer","Email":"c@example.com","Mobile":{"CountryCode":"966","Number":"551234567"}}}'],
            ['GET', 'https://api-sa.myfatoorah.com/v3/payments/PAY-3', 'platform-live-key', ''],
            ['POST', 'https://api-sa.myfatoorah.com/v3/refunds', 'platform-live-key',
                '{"PaymentId":"PAY-3","Amount":20.5,"ExternalIdentifier":"rf-a9f4f24bbf73c410c9a4a948c03b9f36d93150eb","Comment":"damaged","ServiceChargeOnCustomer":false}'],
            ['GET', 'https://api-sa.myfatoorah.com/v3/payments/PAY-3', 'platform-live-key', ''],
            ['POST', 'https://api-sa.myfatoorah.com/v3/payments', 'platform-live-key',
                '{"Order":{"Amount":75,"Currency":"SAR","ExternalIdentifier":"pk-fc837531d4267010585bec6be3b352d5-1"},'
                . '"IntegrationUrls":{"Redirection":"http:\/\/localhost\/payment\/myfatoorah\/callback?reference=pk-fc837531d4267010585bec6be3b352d5-1",'
                . '"Webhook":"http:\/\/localhost\/api\/myfatoorah\/webhook"},'
                . '"Language":"EN","NotificationOption":"LINK","PaymentExpiry":"2026-12-24T07:00:00Z",'
                . '"MetaData":{"UDF1":"44444444-2222-4333-8444-555555555555","UDF2":"order","UDF3":"live"},'
                . '"Customer":{"Name":"Test Customer","Email":"c@example.com","Mobile":{"CountryCode":"966","Number":"551234567"}}}'],
            ['GET', 'https://api-sa.myfatoorah.com/v3/invoices/external/pk-fc837531d4267010585bec6be3b352d5-1', 'platform-live-key', ''],
            ['GET', 'https://api-sa.myfatoorah.com/v3/invoices/external/pk-fc837531d4267010585bec6be3b352d5-1', 'platform-live-key', ''],
            ['GET', 'https://api-sa.myfatoorah.com/v3/payments/PAY-4', 'platform-live-key', ''],
        ],
    ],
    'test' => [
        'answered' => [
            ['POST', 'https://apitest.myfatoorah.com/v3/payments', 'platform-test-key',
                '{"Order":{"Amount":150.75,"Currency":"SAR","ExternalIdentifier":"pk-cf4c4732fd3b8f8a55b60871950a2f22-1"},'
                . '"IntegrationUrls":{"Redirection":"http:\/\/localhost\/payment\/myfatoorah\/callback?reference=pk-cf4c4732fd3b8f8a55b60871950a2f22-1",'
                . '"Webhook":"http:\/\/localhost\/api\/myfatoorah\/webhook"},'
                . '"Language":"EN","NotificationOption":"LINK","PaymentExpiry":"2026-12-24T05:00:00Z",'
                . '"MetaData":{"UDF1":"11111111-2222-4333-8444-555555555555","UDF2":"order","UDF3":"test"},'
                . '"Customer":{"Name":"Test Customer","Email":"c@example.com","Mobile":{"CountryCode":"966","Number":"551234567"}}}'],
            ['POST', 'https://apitest.myfatoorah.com/v3/payments', 'platform-test-key',
                '{"Order":{"Amount":99.9,"Currency":"SAR","ExternalIdentifier":"pk-89d07480e9d09240f9e7d59d4913aa6a-1"},'
                . '"IntegrationUrls":{"Redirection":"http:\/\/localhost\/payment\/myfatoorah\/callback?reference=pk-89d07480e9d09240f9e7d59d4913aa6a-1",'
                . '"Webhook":"http:\/\/localhost\/api\/myfatoorah\/webhook"},'
                . '"Language":"EN","NotificationOption":"LINK","PaymentExpiry":"2026-12-24T05:00:00Z",'
                . '"MetaData":{"UDF1":"99999999-8888-4777-8666-555555555555","UDF2":"order","UDF3":"test"},'
                . '"Customer":{"Name":"Second","Mobile":{"CountryCode":"966","Number":"557654321"}}}'],
            ['GET', 'https://apitest.myfatoorah.com/v3/payments/PAY-1', 'platform-test-key', ''],
            ['GET', 'https://apitest.myfatoorah.com/v3/invoices/INV-2', 'platform-test-key', ''],
            ['GET', 'https://apitest.myfatoorah.com/v3/payments/PAY-2', 'platform-test-key', ''],
            ['POST', 'https://apitest.myfatoorah.com/v3/refunds', 'platform-test-key',
                '{"PaymentId":"PAY-1","Amount":50.25,"ExternalIdentifier":"rf-8cea0ef1e688dead8a0f57c2590724642b63781a","Comment":"returned","ServiceChargeOnCustomer":false}'],
            ['GET', 'https://apitest.myfatoorah.com/v3/payment-methods', 'platform-test-key', ''],
        ],
        'notified' => [
            ['POST', 'https://apitest.myfatoorah.com/v3/payments', 'platform-test-key',
                '{"Order":{"Amount":200.1,"Currency":"SAR","ExternalIdentifier":"pk-624378c955a8aeaeecb1db5213b8b90c-1"},'
                . '"IntegrationUrls":{"Redirection":"http:\/\/localhost\/payment\/myfatoorah\/callback?reference=pk-624378c955a8aeaeecb1db5213b8b90c-1",'
                . '"Webhook":"http:\/\/localhost\/api\/myfatoorah\/webhook"},'
                . '"Language":"EN","NotificationOption":"LINK","PaymentExpiry":"2026-12-24T07:00:00Z",'
                . '"MetaData":{"UDF1":"33333333-2222-4333-8444-555555555555","UDF2":"order","UDF3":"test"},'
                . '"Customer":{"Name":"Test Customer","Email":"c@example.com","Mobile":{"CountryCode":"966","Number":"551234567"}}}'],
            ['GET', 'https://apitest.myfatoorah.com/v3/payments/PAY-3', 'platform-test-key', ''],
            ['POST', 'https://apitest.myfatoorah.com/v3/refunds', 'platform-test-key',
                '{"PaymentId":"PAY-3","Amount":20.5,"ExternalIdentifier":"rf-a9f4f24bbf73c410c9a4a948c03b9f36d93150eb","Comment":"damaged","ServiceChargeOnCustomer":false}'],
            ['GET', 'https://apitest.myfatoorah.com/v3/payments/PAY-3', 'platform-test-key', ''],
            ['POST', 'https://apitest.myfatoorah.com/v3/payments', 'platform-test-key',
                '{"Order":{"Amount":75,"Currency":"SAR","ExternalIdentifier":"pk-fc837531d4267010585bec6be3b352d5-1"},'
                . '"IntegrationUrls":{"Redirection":"http:\/\/localhost\/payment\/myfatoorah\/callback?reference=pk-fc837531d4267010585bec6be3b352d5-1",'
                . '"Webhook":"http:\/\/localhost\/api\/myfatoorah\/webhook"},'
                . '"Language":"EN","NotificationOption":"LINK","PaymentExpiry":"2026-12-24T07:00:00Z",'
                . '"MetaData":{"UDF1":"44444444-2222-4333-8444-555555555555","UDF2":"order","UDF3":"test"},'
                . '"Customer":{"Name":"Test Customer","Email":"c@example.com","Mobile":{"CountryCode":"966","Number":"551234567"}}}'],
            ['GET', 'https://apitest.myfatoorah.com/v3/invoices/external/pk-fc837531d4267010585bec6be3b352d5-1', 'platform-test-key', ''],
            ['GET', 'https://apitest.myfatoorah.com/v3/invoices/external/pk-fc837531d4267010585bec6be3b352d5-1', 'platform-test-key', ''],
            ['GET', 'https://apitest.myfatoorah.com/v3/payments/PAY-4', 'platform-test-key', ''],
        ],
    ],
];
