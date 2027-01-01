<?php

namespace App\Services\Payments\Kashier;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ChosenWay;

/**
 * What the customer chose, as Kashier is told it. What its page cannot be held to is refused here with a word and is not promised: a plan chosen in the
 * shop, and a lender whose name for the page nobody has in writing.
 */
final readonly class KashierWay
{
    /** In which the networks of Egypt collect. Cards take the other currencies of Kashier too. */
    private const LOCAL_CURRENCY = 'EGP';

    private function __construct(public KashierFlow $flow, public ?string $onThePage = null)
    {
    }

    public static function of(?ChosenWay $way, AccountInUse $account, string $currency, bool $namesAWallet): self|string
    {
        $kind = $way?->kind ?? PaymentMethodKind::CARD;
        $takesOtherCurrencies = in_array($kind, [PaymentMethodKind::CARD, PaymentMethodKind::APPLE_PAY, PaymentMethodKind::HOSTED_PAGE], true);

        return match (true) {
            !$takesOtherCurrencies && $currency !== self::LOCAL_CURRENCY => 'way_is_in_another_currency',
            // Apple Pay is a card to Kashier: a page for one accepts the other, and it says so itself.
            $kind === PaymentMethodKind::CARD => new self(flow: KashierFlow::PAGE, onThePage: 'card'),
            $kind === PaymentMethodKind::APPLE_PAY => new self(flow: KashierFlow::PAGE, onThePage: 'apple_pay'),
            // An open choice is cards alone: a shop may have closed wallets, and nobody was shown the price of a bank or a lender.
            $kind === PaymentMethodKind::HOSTED_PAGE => new self(flow: KashierFlow::PAGE, onThePage: 'card'),
            $kind === PaymentMethodKind::MOBILE_WALLET => $namesAWallet ? new self(flow: KashierFlow::WALLET) : new self(flow: KashierFlow::PAGE, onThePage: 'wallet'),
            $kind === PaymentMethodKind::INSTAPAY => new self(flow: KashierFlow::INSTAPAY),
            $kind === PaymentMethodKind::PAY_CODE => in_array($way->programme, [null, 'basata'], true) ? new self(flow: KashierFlow::BASATA) : 'network_is_not_carried',
            $kind === PaymentMethodKind::BANK_INSTALMENTS, $kind === PaymentMethodKind::PAY_LATER => self::inParts(way: $way, account: $account),
            default => 'way_is_not_carried',
        };
    }

    private static function inParts(ChosenWay $way, AccountInUse $account): self|string
    {
        if ($way->plan !== null) {
            return 'plan_cannot_be_held_on_the_page';
        }
        if ($way->kind === PaymentMethodKind::BANK_INSTALMENTS) {
            return match (true) {
                $way->programme === null => new self(flow: KashierFlow::PAGE, onThePage: 'bank_installments'),
                preg_match('/^[A-Za-z0-9_\-]{2,32}$/D', $way->programme) === 1 => new self(flow: KashierFlow::PAGE, onThePage: "bank_installments[{$way->programme}]"),
                default => 'bank_is_not_known',
            };
        }
        $lender = $way->programme === null ? null : KashierAccount::lenderOnThePage(account: $account, programme: $way->programme);

        return $lender === null ? 'lender_name_is_not_known' : new self(flow: KashierFlow::PAGE, onThePage: "bnpl[{$lender}]");
    }
}
