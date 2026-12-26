<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Services\Markets\MarketRules;
use App\Services\Markets\NumberRules;
use App\Services\Markets\WorldCurrency;
use App\Services\Storefront\LifecycleActor;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a person fills in about a market, one part at a time or, for a new one, all of them together. The parts are named by the form, and only what belongs to
 * a part that was sent is changed. Whether it may be changed, and whether it contradicts another market, is the register's to say.
 */
class MarketRequest extends FormRequest
{
    public const IDENTITY = 'identity';

    public const MONEY = 'money';

    public const LANGUAGE_AND_PLACES = 'language_and_places';

    public const PARTS = [self::IDENTITY, self::MONEY, self::LANGUAGE_AND_PLACES];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'country' => strtoupper(trim((string) $this->input('country'))) ?: null,
            'path' => strtolower(trim((string) $this->input('path'))) ?: null,
            'currency' => strtoupper(trim((string) $this->input('currency'))) ?: null,
            'mobile_beginnings' => preg_split('/[\s,\x{060C}]+/u', (string) $this->input('mobile_beginnings'), flags: PREG_SPLIT_NO_EMPTY),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'parts' => ['required', 'array', 'min:1'],
            'parts.*' => [Rule::in(self::PARTS)],
            'country' => ['nullable', 'regex:/^[A-Z]{2}$/'],
            'path' => ['nullable', 'string', 'max:32'],
            'name' => [Rule::requiredIf($this->has('name')), 'nullable', 'string', 'max:100'],
            'names' => ['array'],
            'names.*' => ['nullable', 'string', 'max:100'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'decimals' => ['nullable', 'integer', Rule::in(MarketRules::DECIMALS)],
            'timezone' => ['nullable', 'string', 'max:64'],
            'languages' => ['array'],
            'languages.*' => ['string', Rule::in(LocalisedSettings::activeLocales())],
            'default_language' => ['nullable', 'string', 'max:8'],
            'dialling_code' => ['nullable', 'regex:/^[1-9]\d{0,3}$/'],
            'national_length' => ['nullable', 'required_with:dialling_code', 'integer', 'between:5,12'],
            'trunk_zero' => ['nullable', 'boolean'],
            'mobile_beginnings' => ['array', 'max:12'],
            'mobile_beginnings.*' => ['regex:/^\d{1,5}$/'],
            'postal_digits' => ['nullable', 'integer', 'between:3,10'],
            'address_places' => ['nullable', Rule::in([MarketRules::PLACES_AS_FREE_TEXT, MarketRules::PLACES_FROM_THE_LIST])],
        ];
    }

    public function person(): string
    {
        return LifecycleActor::nameOf(auth('admin')->user());
    }

    /**
     * The attributes of the register the parts that were sent stand for.
     *
     * @param array<string, mixed>|null $phone the phone rule the market has, whose pattern stays where no words can be found for it
     * @return array<string, mixed>
     */
    public function attributesOfTheMarket(?array $phone = null, ?string $postalCodePattern = null): array
    {
        $given = [
            self::IDENTITY => fn (): array => ['path' => $this->validated('path'), 'name' => $this->validated('name'), 'names' => array_filter((array) $this->validated('names')) ?: null],
            self::MONEY => fn (): array => ['currency' => $this->validated('currency'), 'decimals' => $this->decimals()],
            self::LANGUAGE_AND_PLACES => fn (): array => [
                'timezone' => $this->validated('timezone'),
                'languages' => $this->validated('languages') ?: null,
                'default_language' => $this->validated('default_language'),
                'phone' => $this->phone(inForce: $phone),
                'postal_code_pattern' => $this->validated('postal_digits') === null
                    ? (NumberRules::digitsIn($postalCodePattern) === null ? $postalCodePattern : null)
                    : NumberRules::ofDigits((int) $this->validated('postal_digits')),
                'address_places' => $this->validated('address_places'),
            ],
        ];

        return array_merge(...array_map(static fn (string $part): array => $given[$part](), array_values(array_unique($this->validated('parts')))));
    }

    /** The currency says how many decimals it has. A count that was posted all the same is passed on, for the register to refuse where it is another one. */
    private function decimals(): int
    {
        return (int) ($this->validated('decimals') ?? WorldCurrency::decimalsOf((string) $this->validated('currency')) ?? MarketRules::DECIMALS_OF_MOST_CURRENCIES);
    }

    /**
     * @param array<string, mixed>|null $inForce
     * @return array{country_code: string, national_length: int, trunk_zero: bool, pattern: ?string}|null
     */
    private function phone(?array $inForce): ?array
    {
        $dialling = $this->validated('dialling_code');

        if ($dialling === null) {
            return null;
        }

        $length = (int) $this->validated('national_length');
        $beginnings = $this->validated('mobile_beginnings') ?? [];
        $pattern = $inForce['pattern'] ?? null;

        return [
            'country_code' => $dialling,
            'national_length' => $length,
            'trunk_zero' => $this->boolean('trunk_zero'),
            'pattern' => $beginnings === [] && NumberRules::beginningsIn($pattern) === null ? $pattern : NumberRules::beginningWith(beginnings: $beginnings, length: $length),
        ];
    }
}
