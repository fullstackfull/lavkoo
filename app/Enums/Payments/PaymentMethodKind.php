<?php

namespace App\Enums\Payments;

/** What a customer pays with. One gateway may carry several of them, each with an integration number of its own. */
enum PaymentMethodKind: string
{
    case HOSTED_PAGE = 'hosted_page';
    case CARD = 'card';
    case MOBILE_WALLET = 'mobile_wallet';
    case APPLE_PAY = 'apple_pay';
    case GOOGLE_PAY = 'google_pay';
    case BANK_TRANSFER = 'bank_transfer';
    case PAY_LATER = 'pay_later';
    case CASH_ON_DELIVERY = 'cash_on_delivery';
    case MANUAL_TRANSFER = 'manual_transfer';
    case SHOP_WALLET = 'shop_wallet';
}
