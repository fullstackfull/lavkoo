<?php

namespace App\Services\Orders\Reconciliation;

use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityCheck;
use App\Services\Storefront\SmallestUnit;

/**
 * What the report has found so far, kept apart by market and by currency at every step: no figure here is ever a sum of two currencies, and the coins of a
 * difference are added without their sign, so that one order charged too much never hides another charged too little.
 */
final class OrderMoneyTally
{
    private const NO_MARKET = 'no market';

    /** @var array<string, array<string, array{market: string, currency: string, rows: int, amount: float}>> what a figure is about => market and currency => how much */
    private array $sums = [];

    /** @var array<string, list<string>> kind => ids */
    private array $listed = [];

    /** @var array<string, true> */
    private readonly array $explained;

    public function __construct(
        private readonly SmallestUnit $units,
        private readonly PlatformRounding $rounding,
        private readonly OrderReconciliationOptions $options,
    ) {
        $this->explained = array_fill_keys($options->explained, true);
    }

    public function same(float $amount, float $against, string $currency): bool
    {
        return $this->units->areTheSame(amount: $amount, against: $against, currencyCode: $currency);
    }

    /** Files the two amounts when they are not the same money: as the platform's own rounding, as explained, or as a difference nobody explained. */
    public function compare(OrderDifference $kind, OrderMoney $order, float $amount, float $against, int $figures = 1): void
    {
        if ($this->same(amount: $amount, against: $against, currency: $order->currency)) {
            return;
        }

        $isRounding = $this->rounding->ofAddedFigures(amount: $amount, against: $against, currency: $order->currency, figures: $figures)
            || ($kind === OrderDifference::PaymentAmount && $this->rounding->ofAnAmountShown(captured: $amount, cost: $against, currency: $order->currency));

        $isRounding
            ? $this->add(group: 'rounding', market: $order->market, currency: $order->currency, amount: abs($amount - $against))
            : $this->differs(kind: $kind, order: $order, amount: abs($amount - $against));
    }

    public function differs(OrderDifference $kind, OrderMoney $order, float $amount): void
    {
        $this->file(kind: $kind, id: (string) $order->id, market: $order->market, currency: $order->currency, amount: $amount);
    }

    public function file(OrderDifference $kind, string $id, string $market, string $currency, float $amount): void
    {
        if (isset($this->explained[$id])) {
            $this->add(group: 'explained', market: $market, currency: $currency, amount: $amount);

            return;
        }

        $this->add(group: $kind->value, market: $market, currency: $currency, amount: $amount);
        if ($this->options->seesEach !== null) {
            ($this->options->seesEach)($kind->value, $id, $amount);
        }

        if (count($this->listed[$kind->value] ?? []) < $this->options->listLimit()) {
            $this->listed[$kind->value][] = $id;
        }
    }

    public function notJudged(NotJudged $reason, string $market, string $currency, float $amount): void
    {
        $this->add(group: $reason->value, market: $market, currency: $currency, amount: $amount);
    }

    public function read(OrderMoney $order): void
    {
        $this->add(group: 'read', market: $order->market, currency: $order->currency, amount: $order->amount('order_amount'));

        if (!$order->namesItsCurrency) {
            $this->add(group: 'no currency', market: $order->market, currency: $order->currency, amount: $order->amount('order_amount'));
        }
    }

    public function stillDue(OrderMoney $order, float $amount): void
    {
        $this->add(group: 'due', market: $order->market, currency: $order->currency, amount: $amount);
    }

    public function stillToGiveBack(OrderMoney $order, float $amount): void
    {
        $this->add(group: 'give back', market: $order->market, currency: $order->currency, amount: $amount);
    }

    /** @return list<CompatibilityCheck> */
    public function checks(): array
    {
        $checks = [
            $this->counted(name: 'orders read', group: 'read', status: CompatibilityCheck::INFO),
            $this->counted(name: 'still due from customers', group: 'due', status: CompatibilityCheck::INFO),
            $this->counted(name: 'still to be given back to customers after an edit', group: 'give back', status: CompatibilityCheck::INFO),
            $this->counted(name: 'class A: orders that name no currency, read in the base currency', group: 'no currency', status: CompatibilityCheck::INFO),
        ];

        foreach (NotJudged::cases() as $reason) {
            $checks[] = $this->counted(
                name: "class B: {$reason->value}",
                group: $reason->value,
                status: $reason->needsAPerson() && $this->rows($reason->value) > 0 ? CompatibilityCheck::WARN : CompatibilityCheck::INFO,
            );
        }

        $checks[] = $this->counted(
            name: 'class C: rounding the platform itself produces',
            group: 'rounding',
            status: $this->rows('rounding') > 0 ? CompatibilityCheck::WARN : CompatibilityCheck::INFO,
        );
        $checks[] = $this->counted(name: 'class D: differences explained with evidence', group: 'explained', status: CompatibilityCheck::INFO);

        foreach (OrderDifference::cases() as $kind) {
            [$section, $name] = explode(': ', $kind->value, 2);
            $checks[] = $this->counted(
                name: "class E: {$name}",
                group: $kind->value,
                status: $this->rows($kind->value) > 0 ? CompatibilityCheck::FAIL : CompatibilityCheck::PASS,
                section: $section,
            );
        }

        return $checks;
    }

    private function add(string $group, string $market, string $currency, float $amount): void
    {
        $key = ($market === '' ? self::NO_MARKET : $market) . ' ' . $currency;
        $this->sums[$group][$key] ??= ['market' => $market === '' ? self::NO_MARKET : $market, 'currency' => $currency, 'rows' => 0, 'amount' => 0.0];
        $this->sums[$group][$key]['rows']++;
        $this->sums[$group][$key]['amount'] += $amount;
    }

    private function rows(string $group): int
    {
        return array_sum(array_column($this->sums[$group] ?? [], 'rows'));
    }

    private function counted(string $name, string $group, string $status, string $section = 'orders'): CompatibilityCheck
    {
        $sums = $this->sums[$group] ?? [];
        ksort($sums);
        $facts = ['rows' => $this->rows($group), 'by_market' => []];
        $said = [];

        foreach ($sums as $key => $sum) {
            $amount = $this->units->written(amount: $sum['amount'], currencyCode: $sum['currency']);
            $facts['by_market'][$key] = ['rows' => $sum['rows'], 'amount' => $amount];
            $said[] = "{$sum['market']}: {$sum['rows']} rows, {$amount}";
        }

        if (isset($this->listed[$group])) {
            $facts += ['listed_ids' => $this->listed[$group], 'listed_limit' => $this->options->listLimit()];
        }

        return new CompatibilityCheck($section, $name, $status, $said === [] ? 'none' : implode('; ', $said), $facts);
    }
}
