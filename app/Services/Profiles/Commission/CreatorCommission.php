<?php

namespace App\Services\Profiles\Commission;

use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCommissionRule;
use App\Services\DiscountShares\SplitOfADiscount;
use App\Services\Marketplace\LinesOfOneOrder;
use App\Services\Marketplace\SellerMoney;
use App\Services\Storefront\StorefrontCurrency;

/**
 * What the lines of one order come to for one person. Only arithmetic: the same lines and the same rules give the same figures, and nothing is read or written.
 *
 * It asks another question than {@see \App\Services\Marketplace\CommissionEngine}, which says what the platform takes of a seller and takes nothing of its own goods;
 * here the shop owes somebody, for its own goods as well. The money is kept as the books of the sellers keep it.
 */
class CreatorCommission
{
    private const DECIMALS_OF_THE_BOOKS = 4;

    public function __construct(private readonly SellerMoney $money, private readonly StorefrontCurrency $currencies)
    {
    }

    /**
     * @param array<int, array{rule: int, terms: array<string, mixed>, qty: float, base: float}> $lines
     * @return array<int, array{base: float, amount: float, notice: ?string}> never more than the base of the line
     */
    public function count(array $lines, string $currency): array
    {
        $lines = array_filter($lines, static fn (array $line): bool => $line['terms']['kind'] !== ProfileCommissionRule::NONE);
        $isOfTheSameMoney = static fn (array $line): bool => in_array($line['terms']['currency'] ?? $currency, ['', $currency], true);
        $parts = $this->onceForTheOrder(array_filter($lines, $isOfTheSameMoney), $currency);
        $order = new LinesOfOneOrder(money: $this->money);
        $counted = [];
        foreach ($lines as $id => $line) {
            $counts = $isOfTheSameMoney($line);
            [$base, $amount] = $order->add(sale: max(0.0, $line['base']), commission: $counts ? $this->of($line, $parts[$id] ?? 0.0) : 0.0, currency: $currency);
            $counted[$id] = ['base' => $base, 'amount' => $amount, 'notice' => $counts ? null : ProfileCommissionLine::OTHER_CURRENCY];
        }

        return $counted;
    }

    /**
     * What one of the people who share an order has of an amount. What is given to nobody is nobody's, so the others have no more by it.
     *
     * @param array<int, float> $percents of each, in the order they came
     */
    public function shareOf(float $amount, array $percents, int $place, string $currency): float
    {
        $rest = 100 - array_sum($percents);

        return $rest <= 0 && count($percents) === 1 ? $amount : SplitOfADiscount::over(
            amount: $amount,
            weights: $percents + ($rest > 0 ? ['nobody' => $rest] : []),
            decimals: $this->money->isKeptInWholeCoins($currency) ? $this->currencies->decimalsKeptIn($currency) : self::DECIMALS_OF_THE_BOOKS,
        )[$place];
    }

    /** What the books keep of an amount. */
    public function kept(float $amount, string $currency): float
    {
        return $this->money->kept(amount: $amount, currency: $currency);
    }

    /** @param array{terms: array<string, mixed>, qty: float, base: float} $line */
    private function of(array $line, float $partOfTheOrder): float
    {
        $terms = $line['terms'];
        $amount = match ($terms['kind']) {
            ProfileCommissionRule::EACH => $terms['fixed'] * $line['qty'],
            ProfileCommissionRule::ORDER => $partOfTheOrder,
            ProfileCommissionRule::MIXED => $line['base'] * $terms['percent'] / 100 + $partOfTheOrder,
            default => $line['base'] * $terms['percent'] / 100,
        };
        $amount = $terms['min'] > 0 ? max($amount, $terms['min']) : $amount;
        $amount = $terms['max'] > 0 ? min($amount, $terms['max']) : $amount;

        return max(0.0, min($amount, $line['base']));
    }

    /**
     * An amount that is agreed once for an order lies on the lines of that agreement, by what each comes to.
     *
     * @param array<int, array{rule: int, terms: array<string, mixed>, base: float}> $lines
     * @return array<int, float>
     */
    private function onceForTheOrder(array $lines, string $currency): array
    {
        $parts = [];
        $agreed = collect($lines)->filter(static fn (array $line): bool => in_array($line['terms']['kind'], [ProfileCommissionRule::ORDER, ProfileCommissionRule::MIXED], true) && $line['base'] > 0);
        foreach ($agreed->groupBy('rule', preserveKeys: true) as $ofOneRule) {
            $parts += SplitOfADiscount::over(amount: $ofOneRule->first()['terms']['fixed'], weights: $ofOneRule->map(static fn (array $line): float => $line['base'])->all(), decimals: $this->currencies->decimalsKeptIn($currency));
        }

        return $parts;
    }
}
