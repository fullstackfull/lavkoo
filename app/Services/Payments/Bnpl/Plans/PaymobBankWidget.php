<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\WidgetMount;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Local\Paymob\PaymobBankPlans;

/**
 * The instalments of banks on a card, drawn by Paymob's own widget. It is for reading: a plan is chosen where the payment starts.
 *
 * Its figures are not taken out of it. Paymob gives a monthly payment and two fees, and no page says whether the one holds the other or on which day a fee
 * is paid, so there is no total that could be shown as the customer's.
 */
final class PaymobBankWidget implements GivesPlansOfAWay
{
    private const PLACES = 2;

    public function __construct(private readonly PaymobBankPlans $plans)
    {
    }

    public function gateway(): string
    {
        return 'paymob_accept';
    }

    public function asksTheProvider(): bool
    {
        return false;
    }

    /** One widget shows all banks of the account, so a single bank cannot be shown alone. */
    public function ofWay(PriceShown $price, ChosenWay $way): ?ProviderWidget
    {
        if ($way->kind !== PaymentMethodKind::BANK_INSTALMENTS || $way->programme !== null) {
            return null;
        }
        try {
            $amount = ExactAmount::of(amount: $price->amount, currency: $price->currency, places: self::PLACES);
        } catch (AmountNotExact) {
            return null;
        }

        $widget = $this->plans->widget(account: $price->account, amount: $amount, customerCanSelect: false);

        return $widget === null ? null : new ProviderWidget(
            gateway: $this->gateway(),
            mount: WidgetMount::CONSTRUCTOR,
            script: $widget['script'],
            name: $widget['name'],
            inputs: $widget['options'],
            placeInput: 'elementId',
            placeIsAnId: true,
            isModule: $widget['type'] === 'module',
            integrity: $widget['integrity'],
        );
    }
}
