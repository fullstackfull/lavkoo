<?php

namespace App\Http\Controllers\Admin\OperationalCosts;

use App\Enums\OperationalCosts\CalcMethod;

/**
 * How a cost was worked out, for a reader: each figure the calculation kept (`calc_inputs`), with its name and written as what it is, an amount, a number or a choice.
 *
 * A figure a newer version of the services keeps, and this one has no name for, is shown under the name it was stored with.
 */
final readonly class CostWorking
{
    private const AMOUNTS = ['unit_amount', 'unit_cost', 'landed_unit_cost', 'estimate_unit_cost', 'base_value', 'extra_unit', 'fixed'];

    private const NUMBERED = ['rule_id', 'contract_id', 'invoice_id', 'layer_id', 'provider_item_id', 'reverses'];

    /** @param list<list<self>> $parts what a figure is made of, when it is made of several things */
    private function __construct(public string $key, public string $name, public string $said, public string $stored, public array $parts = [])
    {
    }

    /**
     * @param array<string|int, mixed>|null $inputs
     * @return list<self>
     */
    public static function of(?array $inputs, ?string $currency): array
    {
        $lines = [];
        foreach ($inputs ?? [] as $key => $value) {
            $key = (string) $key;
            $name = CostLabels::of('calc_input', $key);
            $lines[] = is_array($value)
                ? new self(key: $key, name: $name, said: '', stored: '', parts: self::parts($value, $currency))
                : new self(key: $key, name: $name, said: self::said($key, $value, $currency), stored: (string) $value);
        }

        return $lines;
    }

    /** @return list<list<self>> */
    private static function parts(array $value, ?string $currency): array
    {
        $isList = array_is_list($value) && array_filter($value, is_array(...)) !== [];

        return array_map(static fn ($part): array => self::of(is_array($part) ? $part : [$part], $currency), $isList ? $value : [$value]);
    }

    private static function said(string $key, mixed $value, ?string $currency): string
    {
        return match (true) {
            $value === null || $value === '' => CostFormat::DASH,
            is_bool($value) => (string) ($value ? translate('yes') : translate('no')),
            in_array($key, self::NUMBERED, true) => '#' . $value,
            in_array($key, self::AMOUNTS, true) && is_numeric($value) => CostFormat::amount((string) $value, $currency),
            $key === 'percent' && is_numeric($value) => CostFormat::percent((string) $value),
            $key === 'mode' => CostLabels::of('tier_mode', (string) $value),
            $key === 'multiplied_by' => CostLabels::of('multiply_by', (string) $value),
            $key === 'clamped' => CostLabels::of('calc_clamped', (string) $value),
            in_array($key, ['method', 'basis', 'estimate_basis'], true) => self::method((string) $value),
            is_numeric($value) => CostFormat::figure((string) $value),
            default => (string) $value,
        };
    }

    private static function method(string $value): string
    {
        $method = CalcMethod::tryFrom($value);

        return $method === null ? CostLabels::of('calc_basis', $value) : (string) translate($method->labelKey());
    }
}
