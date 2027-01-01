<?php

namespace App\Http\Requests\Admin;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxMethod;
use App\Enums\Odoo\TaxRounding;
use App\Enums\Odoo\TaxRuleState;
use App\Enums\Odoo\TaxTreatment;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\TaxProposals;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OdooTaxRuleRequest extends FormRequest
{
    /** Up to eight decimals and never below zero, written with a point. */
    private const FIGURE = 'regex:/^\d{1,11}(\.\d{1,8})?$/';

    private const MOST = 'max:99999999999';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'tax_kind' => ['required', Rule::enum(TaxKind::class)],
            'direction' => ['required', Rule::enum(TaxDirection::class)],
            'treatment' => ['required', Rule::in(array_column(TaxTreatment::ofARule(), 'value'))],
            'worked_by' => ['required', Rule::enum(TaxMethod::class)],
            'rate' => ['nullable', 'numeric', 'min:0', self::MOST, self::FIGURE],
            'in_currency' => ['nullable', 'regex:/^[A-Za-z]{3}$/', 'required_if:worked_by,' . TaxMethod::Fixed->value],
            'rounding' => ['required', Rule::enum(TaxRounding::class)],
            'sequence' => ['required', 'integer', 'min:0', 'max:999'],
            'enters_next_base' => ['boolean'],
            'needs_registration' => ['boolean'],
            'deductible_percent' => ['nullable', 'numeric', 'min:0', 'max:100', self::FIGURE],
            'correction_days' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'state' => ['required', Rule::enum(TaxRuleState::class)],
            'because' => ['nullable', 'string', 'max:2000'],
            'source_title' => ['nullable', 'string', 'max:190'],
            'source_url' => ['nullable', 'url:https', 'max:500'],
            'source_article' => ['nullable', 'string', 'max:190'],
            'is_read' => ['boolean'],
            'begins_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:begins_on'],
            'last_checked_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'checked_by' => ['nullable', 'string', 'max:190'],
            'conditions' => ['array:' . implode(',', TaxQuestion::FACTS)],
            'conditions.*' => ['nullable', 'string', 'max:500', 'regex:/^[A-Za-z0-9_, ]*$/'],
            'examples' => ['array', 'max:12'],
            'examples.*.amount' => ['nullable', 'numeric', 'min:0', self::MOST, self::FIGURE],
            'examples.*.tax' => ['nullable', 'numeric', 'min:0', self::MOST, self::FIGURE],
            'examples.*.decimals' => ['nullable', 'integer', 'min:0', 'max:4'],
            'examples.*.quantity' => ['nullable', 'numeric', 'min:0', self::MOST, self::FIGURE],
            'examples.*.includes_tax' => ['boolean'],
        ];
    }

    /** @return array<string, mixed> the values as the rule keeps them */
    public function ofTheRule(): array
    {
        $said = $this->validated();
        $conditions = array_filter(array_map(
            static fn (?string $values): array => array_values(array_filter(array_map(trim(...), explode(',', (string) $values)), static fn (string $value): bool => $value !== '')),
            $said['conditions'] ?? [],
        ));
        $examples = array_values(array_filter($said['examples'] ?? [], static fn (array $example): bool => filled($example['amount'] ?? null) && filled($example['tax'] ?? null)));

        return [
            'method' => $said['worked_by'],
            'rate_currency' => $said['in_currency'] ?? null,
            'reason' => $said['because'] ?? null,
            'enters_next_base' => $this->boolean('enters_next_base'),
            'needs_registration' => $this->boolean('needs_registration'),
            'conditions' => $conditions === [] ? null : $conditions,
            'examples' => array_map(static fn (array $example): array => [
                'amount' => $example['amount'],
                'includes_tax' => (bool) ($example['includes_tax'] ?? false),
                'decimals' => (int) ($example['decimals'] ?? 2),
                'quantity' => $example['quantity'] ?? '1',
                'tax' => $example['tax'],
            ], $examples),
            'source_reading' => $this->boolean('is_read') ? TaxProposals::READ : TaxProposals::SEEN_IN_A_SEARCH,
        ] + array_diff_key($said, array_flip(['is_read', 'worked_by', 'in_currency', 'because']));
    }
}
