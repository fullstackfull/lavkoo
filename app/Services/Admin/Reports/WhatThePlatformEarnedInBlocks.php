<?php

namespace App\Services\Admin\Reports;

/**
 * What the platform earned, read one currency at a time: the four cards above the admin earning table.
 *
 * `ReportController::inhouseEarningPerCurrency()` already runs the earning filter once per currency the window holds, so the figures
 * are separated before they get here. What was still joined is the ADDITION: every pass's statistics were added into one set, which
 * is where riyals were added to dinars and the sum then printed under one symbol. This class owns that addition, and owns the
 * decision of whether the cards read the sum or one block per pass.
 *
 * Owner-register decision §3.7 is A BLOCK PER CURRENCY and it ships OFF, so `blocks()` returns on the default reading exactly ONE
 * block whose currency is null, holding the sum the cards have always shown -- and a null currency makes `orderMoney()` run
 * `setCurrencySymbol(amount: usdToDefaultCurrency(...), currencyCode: getCurrencyCode())` untouched, which is the expression those
 * four cards held before. Saudi has one currency and therefore one pass, so the sum and the single block are the same figures under
 * either reading.
 *
 * The sum is kept whatever the reading, because the chart below the cards still plots one series -- decided on 2026-12-22 and
 * recorded with the executable step that would change it -- and the two COUNTS are not money. `total_in_house_products` and
 * `total_stores` count products and shops, every pass returns the same ones, and adding them would multiply them by the number of
 * currencies.
 */
class WhatThePlatformEarnedInBlocks
{
    /** What is counted rather than earned, so it is read from one pass instead of being multiplied by the number of currencies. */
    public const COUNTS_NOT_MONEY = ['total_in_house_products', 'total_stores'];

    public function __construct(private readonly HowATotalOverManyCurrenciesIsPrinted $printing)
    {
    }

    /**
     * The cards above the table: one block per pass on the decision, or the one block the screen has always shown.
     *
     * A pass that the window found no currency for still arrives with its own block of zeroes rather than being dropped, because a
     * currency the window offers and the branch finds nothing for is a line of zeroes, where one silently removed is money a reader
     * cannot see is missing. NO passes at all yields the one empty block under either reading, so the cards render a figure rather
     * than nothing: `ReportController::earningReportCurrencies()` never answers an empty list -- it answers `[null]` -- but a card
     * that disappears is a worse answer than a card reading zero, and that should not rest on the caller.
     *
     * @param list<array{currency_code: ?string, currency_rate: float|null, statistics: array<string, mixed>}> $passes
     * @return list<array{currency_code: ?string, currency_rate: float|null, statistics: array<string, mixed>}>
     */
    public function blocks(array $passes): array
    {
        if ($passes === [] || !$this->printing->aBlockPerCurrency()) {
            return [[
                'currency_code' => null,
                'currency_rate' => null,
                'statistics' => $this->summed(passes: $passes),
            ]];
        }

        return array_values($passes);
    }

    /**
     * Every pass's statistics added into one set, for the chart and for the counts.
     *
     * Addition does not care what order it is done in, so this is the figure the page held before the passes were separated at all.
     * The per-duration maps are added label by label; a label one pass holds and another does not contributes only its own side,
     * which is how a currency that saw no trade in one bucket leaves that bucket to the currencies that did.
     *
     * @param list<array{currency_code: ?string, currency_rate: float|null, statistics: array<string, mixed>}> $passes
     * @return array<string, mixed>
     */
    public function summed(array $passes): array
    {
        $summed = null;

        foreach ($passes as $pass) {
            $summed = $summed === null
                ? $pass['statistics']
                : $this->add(first: $summed, second: $pass['statistics']);
        }

        return $summed ?? [];
    }

    /**
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     * @return array<string, mixed>
     */
    private function add(array $first, array $second): array
    {
        foreach ($first as $key => $value) {
            if (in_array($key, self::COUNTS_NOT_MONEY, true)) {
                continue;
            }

            $first[$key] = is_array($value)
                ? collect($value)->map(static fn (mixed $amount, string|int $label): float => (float) $amount + (float) ($second[$key][$label] ?? 0))->all()
                : (float) $value + (float) ($second[$key] ?? 0);
        }

        return $first;
    }
}
