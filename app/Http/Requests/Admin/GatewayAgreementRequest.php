<?php

namespace App\Http\Requests\Admin;

use App\Rules\NoFinerThanItsCurrency;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAgreements;
use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a provider confirmed in writing for a company's account in one currency, as an operator typed it (D2-05, D2-09): who confirmed it, on which day,
 * and the amounts a pay-later provider takes. A form that says the currency is not taken carries its code and nothing else.
 *
 * The amounts are asked for a pay-later gateway alone. It is offered only within them, so they are required there; no other gateway is offered by the
 * amount, so a figure typed for one would be a limit that nothing keeps.
 */
class GatewayAgreementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $account = app(GatewayAccountRegistry::class)->byId(id: (int) $this->route('account'));
        $isTaken = $this->boolean('status');
        $ofAnAgreement = Rule::excludeIf(!$isTaken);
        $isOfferedByTheAmount = $isTaken && in_array($account?->gateway, app(BnplMode::class)->gateways(), true);
        $amount = ['bail', Rule::excludeIf(!$isOfferedByTheAmount), 'required', 'decimal:0,3', 'gt:0', 'max:9999999', new NoFinerThanItsCurrency($this->currency())];

        return [
            'status' => ['required', 'boolean'],
            'currency' => ['required', 'string', $isTaken ? Rule::in(app(GatewayAgreements::class)->currenciesToRecord(country: (string) $account?->storefront_country)) : 'size:3'],
            'confirmed_by' => [$ofAnAgreement, 'required', 'string', 'max:191'],
            'confirmed_on' => [$ofAnAgreement, 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => [$ofAnAgreement, 'nullable', 'string', 'max:191'],
            'minimum_amount' => $amount,
            'maximum_amount' => [...$amount, 'gte:minimum_amount'],
        ];
    }

    public function currency(): string
    {
        $typed = $this->input('currency');

        return is_string($typed) ? strtoupper(trim($typed)) : '';
    }

    /** @return array{minimum: ?string, maximum: ?string, confirmed_by: string, confirmed_on: string, reference: ?string}|null null for a currency that is not taken */
    public function agreed(): ?array
    {
        return !$this->boolean('status') ? null : [
            'minimum' => $this->amount(field: 'minimum_amount'),
            'maximum' => $this->amount(field: 'maximum_amount'),
            'confirmed_by' => $this->validated('confirmed_by'),
            'confirmed_on' => $this->validated('confirmed_on'),
            'reference' => $this->validated('reference'),
        ];
    }

    /** Written with the places its currency has, so that a limit is read the way it was typed. */
    private function amount(string $field): ?string
    {
        $typed = $this->validated($field);

        return $typed === null ? null : (string) BigDecimal::of((string) $typed)->toScale(app(StorefrontCurrency::class)->decimalsOf($this->currency()));
    }
}
