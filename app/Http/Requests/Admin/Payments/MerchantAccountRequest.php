<?php

namespace App\Http\Requests\Admin\Payments;

use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\ContractFacts;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\Data\NewMerchantAccount;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\WordsOfPaying;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new merchant account, or new keys of one. The fields are the ones its provider asks for and no others. */
class MerchantAccountRequest extends FormRequest
{
    /** A key that was typed wrong is typed again; it does not travel back in the session. */
    protected $dontFlash = ['keys', 'current_password', 'password'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isNew = $this->route('account') === null;
        $gateway = $this->gateway();
        $region = $this->region();

        return ($isNew ? [
            'gateway' => ['required', 'string', static fn (string $name, mixed $value, callable $fail) => $gateway !== null && $gateway->fields !== [] ?: $fail(translate('this_gateway_takes_no_account'))],
            'market' => ['required', 'string', static fn (string $name, mixed $value, callable $fail) => app(MarketsOfTheShop::class)->find(market: $value)?->companyId !== null ?: $fail(translate('no_company_sells_in_this_market_yet'))],
            'environment' => ['required', 'in:test,live'],
            'region' => [Rule::requiredIf(($gateway?->regions ?? []) !== []), 'nullable', Rule::in(array_keys($gateway?->regions ?? []))],
            'external_merchant' => ['nullable', 'string', 'max:120'],
        ] + RulesOfAContract::rules() : []) + [
            'is_shared_outside' => ['nullable', 'boolean'],
            'label' => ['required', 'string', 'max:120'],
            'keys' => ['array:' . implode(',', array_column($gateway?->fields ?? [], 'name'))],
        ] + collect($gateway?->fields ?? [])->mapWithKeys(static fn (CredentialField $field): array => [
            "keys.$field->name" => $field->isOf(region: $region) ? [$isNew && $field->isRequired ? 'required' : 'nullable', 'string', 'max:2000'] : ['prohibited'],
        ])->all();
    }

    /** @return array<string, string> the fields as the page calls them */
    public function attributes(): array
    {
        return collect($this->gateway()?->fields ?? [])->mapWithKeys(static fn (CredentialField $field): array => ["keys.$field->name" => WordsOfPaying::named($field->words)])->all();
    }

    public function account(): NewMerchantAccount
    {
        $market = $this->market();

        return new NewMerchantAccount(
            gateway: $this->gateway()->key,
            label: $this->label(),
            companyId: $market->companyId,
            country: $market->key,
            environment: $this->validated('environment'),
            region: $this->validated('region'),
            externalMerchant: $this->validated('external_merchant'),
            isSharedOutside: $this->boolean('is_shared_outside'),
            secrets: $this->keysTyped(),
            contract: ContractFacts::fromForm(form: $this->validated('contract') ?? []),
        );
    }

    public function market(): MarketCard
    {
        return app(MarketsOfTheShop::class)->find(market: $this->validated('market'));
    }

    public function label(): string
    {
        return $this->validated('label');
    }

    /** @return array<string, string|null> */
    public function keysTyped(): array
    {
        return (array) $this->validated('keys', []);
    }

    private function region(): ?string
    {
        $region = $this->route('account') === null
            ? $this->input('region')
            : app(MerchantAccounts::class)->find(id: (int) $this->route('account'))?->region;

        return is_string($region) ? $region : null;
    }

    private function gateway(): ?GatewayDescription
    {
        $key = $this->route('account') === null
            ? $this->input('gateway')
            : app(MerchantAccounts::class)->find(id: (int) $this->route('account'))?->gateway;

        return is_string($key) ? app(GatewayOverview::class)->describe(key: $key) : null;
    }
}
