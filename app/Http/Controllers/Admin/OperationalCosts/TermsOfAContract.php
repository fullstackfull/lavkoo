<?php

namespace App\Http\Controllers\Admin\OperationalCosts;

use App\Models\OperationalCostContract;

/** What a contract says about weight, rounding, tax and days, in words. What nobody wrote says so and is never read as a zero. */
final class TermsOfAContract
{
    /** @return list<array{0: string, 1: string}> */
    public static function inWords(OperationalCostContract $contract): array
    {
        $terms = $contract->settings ?? [];
        $said = [
            'tax_of_the_contract_percent' => static fn (string $tax): string => percentInFigures(figure: $tax),
            'cubic_centimetres_that_weigh_a_kilogram' => static fn (string $divisor): string => $divisor,
            'weight_is_rounded_up_to_kg' => static fn (string $step): string => $step,
            'amount_is_rounded_up_to' => static fn (string $step): string => amountWithCode(amount: $step, currencyCode: $contract->currency),
            'days_the_company_promises' => static fn (string $days): string => $days,
        ];
        $kept = ['tax_percent', 'volume_divisor', 'weight_step_kg', 'money_step', 'delivery_days'];

        return array_map(static function (string $label, callable $inWords, string $key) use ($terms): array {
            $value = $terms[$key] ?? null;

            return [translate($label), $value === null || $value === '' ? translate('not_written_down') : $inWords((string) $value)];
        }, array_keys($said), $said, $kept);
    }
}
