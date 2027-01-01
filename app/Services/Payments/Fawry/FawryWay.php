<?php

namespace App\Services\Payments\Fawry;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\ChosenWay;

/**
 * The ways Fawry carries, by the code it gives each ("FawryPay Express Checkout Link", read 1 January 2027). Cash on delivery is one of its codes and is
 * left out on purpose: the courier of the shop may collect the same sum.
 */
enum FawryWay: string
{
    case NUMBER = 'PayAtFawry';
    case WALLET = 'MWALLET';
    case APP = 'MYFAWRY';
    case CARD = 'CARD';
    case VALU = 'VALU';
    case SOUHOOLA = 'SOUHOOLA';
    case FORSA = 'FORSA';
    case TAQSEET = 'MYFAWRYTAQSEET';

    /** Null for a way this connector does not carry. Where nobody chose one it is the number, which needs nothing else of the customer. */
    public static function of(?ChosenWay $way): ?self
    {
        return match ($way?->kind) {
            null => self::NUMBER,
            PaymentMethodKind::PAY_CODE => in_array($way->programme, [null, 'fawry'], true) ? self::NUMBER : null,
            PaymentMethodKind::MOBILE_WALLET => self::WALLET,
            PaymentMethodKind::PROVIDER_APP => self::APP,
            // A plan cannot be handed to the page, so a card is paid in one sum or as the page itself offers.
            PaymentMethodKind::CARD => $way->plan === null ? self::CARD : null,
            PaymentMethodKind::PAY_LATER => match ($way->programme) {
                'valu' => self::VALU,
                'souhoola' => self::SOUHOOLA,
                'forsa' => self::FORSA,
                'myfawry_taqseet' => self::TAQSEET,
                default => null,
            },
            default => null,
        };
    }

    /** Paid on a page of Fawry that is opened with this way alone. The others are asked for by the server and shown by the shop. */
    public function isPaidOnItsPage(): bool
    {
        return !in_array($this, [self::NUMBER, self::WALLET, self::APP], true);
    }

    public function isALoan(): bool
    {
        return in_array($this, [self::VALU, self::SOUHOOLA, self::FORSA, self::TAQSEET], true);
    }
}
