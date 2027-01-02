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
        $say = static fn (string $key, callable $inWords): string => ($terms[$key] ?? '') === '' ? translate('not_written_down') : $inWords((string) $terms[$key]);
        $asItIs = static fn (string $kept): string => $kept;

        return [
            [translate('tax_of_the_contract_percent'), $say('tax_percent', static fn (string $tax): string => percentInFigures(figure: $tax))],
            [translate('cubic_centimetres_that_weigh_a_kilogram'), $say('volume_divisor', $asItIs)],
            [translate('weight_is_rounded_up_to_kg'), $say('weight_step_kg', $asItIs)],
            [translate('amount_is_rounded_up_to'), $say('money_step', static fn (string $step): string => amountWithCode(amount: $step, currencyCode: $contract->currency))],
            [translate('days_the_company_promises'), $say('delivery_days', $asItIs)],
        ];
    }
}
