<?php

namespace App\Services\Security;

/**
 * The addresses of the panels and the shop that are asked by GET and still write something, each on one of two lists.
 *
 * A GET carries the session of whoever is signed in, wherever the link stands, and no CSRF token is asked of it. What changes data belongs on
 * POST or DELETE. The few that stay on GET are refused when another site asks for them ({@see \App\Http\Middleware\RefuseAForeignAskForAChange}),
 * unless they are meant to be opened from elsewhere, and then the reason stands here. `EveryAddressThatWritesOnAGetIsNamedTest` finds the
 * addresses that are on neither list.
 */
final class AddressesThatWriteOnAGet
{
    /** Asked by our own pages only: a page of another site is refused. */
    public const REFUSED_FROM_ANOTHER_SITE = [
        'admin/auction/product/auction-info-auto-fill',
        'admin/auction/product/description-auto-fill',
        'admin/auction/product/general-setup-auto-fill',
        'admin/auction/product/seo-section-auto-fill',
        'admin/auction/product/shipping-policy-auto-fill',
        'admin/auction/product/title-auto-fill',
        'admin/blog/description-auto-fill',
        'admin/blog/title-auto-fill',
        'admin/dashboard/real-time-activities',
        'admin/logout',
        'admin/messages/message',
        'admin/pos/cancel-order',
        'admin/pos/change-cart',
        'admin/pos/change-customer',
        'admin/pos/clear-cart-ids',
        'admin/pos/new-cart-id',
        'admin/product/description-auto-fill',
        'admin/product/general-setup-auto-fill',
        'admin/product/price-others-auto-fill',
        'admin/product/seo-section-auto-fill',
        'admin/product/title-auto-fill',
        'admin/product/variation-setup-auto-fill',
        'admin/report/set-date',
        'ajax-shop-vacation-check',
        'coupon/remove',
        'customer/auction/product/auction-info-auto-fill',
        'customer/auction/product/description-auto-fill',
        'customer/auction/product/general-setup-auto-fill',
        'customer/auction/product/seo-section-auto-fill',
        'customer/auction/product/shipping-policy-auto-fill',
        'customer/auction/product/title-auto-fill',
        'customer/auth/logout',
        'customer/set-payment-method/{name}',
        'customer/set-shipping-method',
        'message',
        'payment/razor-pay/create-order',
        'vendor/auction/product/auction-info-auto-fill',
        'vendor/auction/product/description-auto-fill',
        'vendor/auction/product/general-setup-auto-fill',
        'vendor/auction/product/seo-section-auto-fill',
        'vendor/auction/product/shipping-policy-auto-fill',
        'vendor/auction/product/title-auto-fill',
        'vendor/auth/logout',
        'vendor/messages/message',
        'vendor/messages/new-notification',
        'vendor/pos/cancel-order',
        'vendor/pos/change-cart',
        'vendor/pos/change-customer',
        'vendor/pos/clear-cart-ids',
        'vendor/pos/new-cart-id',
        'vendor/preferences/density',
        'vendor/preferences/direction',
        'vendor/product/description-auto-fill',
        'vendor/product/general-setup-auto-fill',
        'vendor/product/price-others-auto-fill',
        'vendor/product/seo-section-auto-fill',
        'vendor/product/title-auto-fill',
        'vendor/product/variation-setup-auto-fill',
        'vendor/staff-auth/logout',
        'admin/odoo/expenses/export',
        'admin/payments/gateways/{gateway}/move',
    ];

    /** @var array<string, list<string>> why it is open to a link from elsewhere => the addresses */
    public const OPEN_FROM_ANOTHER_SITE = [
        'The payment company sends the customer back here. The payment is settled on what the company answers when it is asked, never on the address itself.' => [
            'payment/bkash/callback',
            'payment/bnpl/return',
            'payment/fatoorah/callback',
            'payment/fatoorah/pending',
            'payment/flutterwave-v3/callback',
            'payment/liqpay/callback',
            'payment/myfatoorah/callback',
            'payment/myfatoorah/pending',
            'payment/paymera/callback',
            'payment/paymob/callback',
            'payment/paypal/cancel',
            'payment/paypal/success',
            'payment/paystack/callback',
            'payment/paystack/cancel',
            'payment/paytabs/callback',
            'payment/paytm/response',
            'payment/razor-pay/cancel',
            'payment/senang-pay/callback',
            'payment/stripe/success',
        ],
        'The app opens the payment page in a browser, with the number of a payment that was already asked for; it starts that payment and pays nothing.' => [
            'payment/bkash/make-payment',
            'payment/bnpl/pay',
            'payment/fatoorah/pay',
            'payment/flutterwave-v3/pay',
            'payment/myfatoorah/pay',
            'payment/paymera/pay',
            'payment/paypal/pay',
            'payment/paystack/pay',
            'payment/paytabs/pay',
            'payment/paytm/pay',
            'payment/sslcommerz/pay',
        ],
        'The payment page that is already open asks for it itself. It starts the payment whose number it is given, keeps the reference of the attempt and pays nothing.' => [
            'payment/stripe/token',
        ],
        'Google, Facebook and Apple send the customer back here after signing in.' => [
            'customer/auth/login/social/confirmation',
            'customer/auth/login/{service}/callback',
        ],
        'A link of a message that was sent: a campaign, a basket that was left, a bought file, the end of marketing messages. It does what the message said.' => [
            'cart/recover/{reminder}',
            'digital-product-download/{id}',
            'go/{code}',
            'marketing/unsubscribe/{token}',
            'message/{message}',
        ],
        'A page that is read. It counts the visit, brings the prices of the visitor\'s own basket up to date, or gives the visitor the code they were missing.' => [
            'app/blog/{slug}',
            'blog/{slug}',
            'checkout-details',
            'checkout-payment',
            'flash-deals/{id}',
            'pay-offline-method-list',
            'products',
            'quick-view',
            'refer-earn',
            'search-shop',
            'shop-cart',
            'vendors',
        ],
        'A page that is read, often from a link in a mail. It marks as seen what it shows to the person who opened it.' => [
            'admin/messages/index/{type}',
            'admin/orders/details/{id}',
            'admin/orders/list/{status}',
            'admin/vendors/order-details/{order_id}/{vendor_id}',
            'chat/{type}',
            'vendor/messages/index/{type}',
            'vendor/orders/details/{id}',
            'vendor/orders/list/{status}',
        ],
        'A page that is read. The first time, it writes the settings it shows with their starting values, or takes away what a later release no longer has; asking again changes nothing.' => [
            'admin/address-system/legacy',
            'admin/app-carousel',
            'admin/business-settings/invoice-settings',
            'admin/business-settings/shipping-method/index',
            'admin/business-settings/vendor-settings',
            'admin/category/export',
            'admin/category/update',
            'admin/category/view',
            'admin/customer/wallet/bonus-setup',
            'admin/orders/generate-invoice/{id}',
            'admin/otp/settings',
            'admin/pages-and-media/list',
            'admin/products/add',
            'admin/products/export-excel/{type}',
            'admin/products/list/{type}',
            'admin/products/update/{id}',
            'admin/products/updated-product-list/{type}',
            'admin/products/view/{addedBy}/{id}',
            'admin/push-notification/index',
            'admin/system-setup/email-templates/{type}/{tab}',
            'admin/theme/builder',
            'admin/theme/settings',
            'admin/third-party/storage-connection-settings/index',
            'admin/vat-tax/system-vat-tax',
            'admin/vendors/view/{id}/{tab?}',
            'vendor/business-settings/shipping-method/index',
            'vendor/business-settings/withdraw/index',
            'vendor/products/add',
            'vendor/products/export-excel/{type}',
            'vendor/products/list/{type}',
            'vendor/products/update/{id}',
            'vendor/products/view/{id}',
            'vendor/shop/index',
        ],
        'The customer is sent here to pay, also from the window of the app. It marks the payment as sent once; a second visit sends nothing.' => ['pay/attempt/{attempt}'],
    ];

    public static function refusesAnotherSite(string $address): bool
    {
        return in_array($address, self::REFUSED_FROM_ANOTHER_SITE, true);
    }

    /** @return list<string> */
    public static function open(): array
    {
        return array_merge(...array_values(self::OPEN_FROM_ANOTHER_SITE));
    }
}
