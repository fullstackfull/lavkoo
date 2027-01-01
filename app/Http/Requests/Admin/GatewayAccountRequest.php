<?php

namespace App\Http\Requests\Admin;

use App\Enums\GatewayMerchant;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A company's gateway account as an operator typed it (D2-08): the country, gateway and mode of a new one, and what may be changed of one that is
 * there. Which account it is does not change afterwards, so a change carries none of the three.
 *
 * The secrets are `nullable` on purpose. The page never shows a stored secret, not even a part of it, so a save that changes the label alone arrives
 * with every secret empty, and an empty one keeps what is stored. They travel under `secrets`, which is never flashed back to the page.
 */
class GatewayAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $ofANewOne = [Rule::excludeIf($this->route('account') !== null), 'required', 'string'];

        return [
            'country' => [...$ofANewOne, Rule::in(StorefrontResolver::fromConfig()->countriesServed())],
            'gateway' => [...$ofANewOne, Rule::in((array) config('gcc.storefronts.payment_accounts.gateways', []))],
            'environment' => [...$ofANewOne, Rule::in([GatewayAccountRegistry::ENVIRONMENT_TEST, GatewayAccountRegistry::ENVIRONMENT_LIVE])],
            'company' => ['nullable', 'integer'],
            'merchant' => ['nullable', Rule::enum(GatewayMerchant::class)],
            'label' => ['nullable', 'string', 'max:191'],
            'secrets' => ['nullable', 'array:' . implode(',', [...GatewayAccountSecrets::everyName(), GatewayAccountSecrets::WEBHOOK_SECRET])],
            'secrets.*' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** The company an account is filed under is named only to correct one that was filed under another country's. */
    public function company(): ?int
    {
        return $this->filled('company') ? $this->integer('company') : null;
    }

    /** Whose the credentials typed over stored ones are, or null when the form did not say. */
    public function merchant(): ?GatewayMerchant
    {
        return $this->enum('merchant', GatewayMerchant::class);
    }

    /** What the label is now, an emptied one included; null when the form carried none, which keeps the stored one. */
    public function label(): ?string
    {
        return $this->has('label') ? (string) $this->input('label') : null;
    }

    /** @return array<string, string|null> */
    public function secrets(): array
    {
        return (array) $this->validated('secrets', []);
    }
}
