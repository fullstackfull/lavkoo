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
    /** Out of a bank account at the bank's own app: a code to scan or a request sent to the customer's payment address. */
    case INSTAPAY = 'instapay';
    /** A number the customer pays at an outlet or machine before it ends: Fawry, Basata, a kiosk. */
    case PAY_CODE = 'pay_code';
    /** The app of the provider itself, as myFawry. */
    case PROVIDER_APP = 'provider_app';
    /** A card whose bank divides the sum. The bank is the programme. */
    case BANK_INSTALMENTS = 'bank_instalments';
    /** A company that lends to the customer. The company is the programme. */
    case PAY_LATER = 'pay_later';
    case CASH_ON_DELIVERY = 'cash_on_delivery';
    case MANUAL_TRANSFER = 'manual_transfer';
    case SHOP_WALLET = 'shop_wallet';

    /** A request to pay may be sent to the customer's own address or number. */
    public function mayAskThePayer(): bool
    {
        return in_array($this, [self::INSTAPAY, self::MOBILE_WALLET, self::PROVIDER_APP], true);
    }

    /** The customer may be given something to pay with, and pay hours later. Only then is it worth keeping the goods for longer than a page is open. */
    public function mayBePaidLater(): bool
    {
        return in_array($this, [self::PAY_CODE, self::INSTAPAY, self::MOBILE_WALLET, self::PROVIDER_APP, self::BANK_TRANSFER], true);
    }

    /** A company that lends is never meant by the way alone: each has terms of its own, and is switched on by its name. */
    public function asksForAProgramme(): bool
    {
        return $this === self::PAY_LATER;
    }
}
