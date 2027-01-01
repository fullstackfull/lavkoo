<?php

namespace App\Services\Geography\Address;

use App\Models\AddressCity;
use App\Models\AddressRegion;
use App\Services\Address\AddressCountry;
use App\Services\Address\AddressSchema;
use App\Services\Address\NationalAddress;
use App\Services\Fulfillment\Support\MarketPostalCode;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\ShippingAddressService;
use App\Enums\Address\AddressChannel;
use Illuminate\Support\Facades\Cache;

/**
 * What the address of a country is made of: its levels with the names the country gives them, and the fields that are asked for, may be given or are not shown.
 * No level, postcode or official check is invented: what is not known stays optional and is checked for nothing.
 */
class CountryAddressForm
{
    private const RELEASE_IS_KEPT_SECONDS = 30;

    public function __construct(private readonly ShippingAddressService $addresses, private readonly PlacesOfAnAddressForm $places)
    {
    }

    /**
     * @param string $country ISO code
     * @return array{levels: list<array{level: string, label: string, required: bool}>, has_places: bool, fields: array<string, array<string, mixed>>, release: string}
     */
    public function of(string $country, AddressChannel $channel): array
    {
        $template = $this->templateOf($country);
        $release = $this->release($country);
        $hasPlaces = $release !== self::NOTHING_LOADED;
        $required = $hasPlaces && $this->addresses->mustNameAPlaceOf(country: $country, channel: $channel);

        return [
            'levels' => $hasPlaces
                ? collect($template['levels'])->map(fn (string|array $label, string $level): array => ['level' => $level, 'label' => $this->nameOf($label), 'required' => $required])->values()->all()
                : [],
            'has_places' => $hasPlaces,
            'fields' => [
                'district' => ['state' => $template['district']['state'], 'label' => translate($template['district']['label'])],
                'postal_code' => $this->postalCode(country: $country, state: $template['postal_code']),
                'national_address' => ['state' => $template['national_address'], 'pattern' => $template['national_address'] === 'hidden' ? null : '^' . NationalAddress::inputPattern() . '$'],
            ],
            'release' => $release,
        ];
    }

    /** Whether the country has a level under this one at all: the answer that is told apart from a level whose places are not loaded. */
    public function hasLevelUnder(string $country, ?string $level): bool
    {
        $levels = array_keys($this->templateOf($country)['levels']);

        return $level === null ? $levels !== [] : $level !== end($levels) && in_array($level, $levels, true);
    }

    public const NOTHING_LOADED = '0';

    /** Changes whenever a place of the country is added, renamed or switched, so that what was kept for the one before is not read any more. */
    public function release(string $country): string
    {
        $ofTheDirectory = $this->places->formOfTheDirectory($country);
        if ($ofTheDirectory !== null) {
            return substr(hash('sha256', (string) $ofTheDirectory->release), 0, 16);
        }
        if (!AddressSchema::mastersReady()) {
            return self::NOTHING_LOADED;
        }

        return Cache::remember('address-places-release:' . $country, self::RELEASE_IS_KEPT_SECONDS, static function () use ($country): string {
            $regions = AddressRegion::query()->where('country_code', $country);
            $cities = AddressCity::query()->whereIn('region_id', (clone $regions)->select('id'));
            $ofRegions = (clone $regions)->active()->selectRaw('COUNT(*) AS places, MAX(updated_at) AS changed')->toBase()->first();
            if ((int) $ofRegions->places === 0) {
                return self::NOTHING_LOADED;
            }
            $ofCities = $cities->active()->selectRaw('COUNT(*) AS places, MAX(updated_at) AS changed')->toBase()->first();

            return substr(hash('sha256', implode('|', [$ofRegions->places, $ofRegions->changed, $ofCities->places, $ofCities->changed])), 0, 16);
        });
    }

    /** @param string|array<string, string> $label a word of the shop, or the names the directory has by language */
    private function nameOf(string|array $label): string
    {
        return is_string($label) ? translate($label) : ($label[LanguageOfAFolder::of(app()->getLocale())] ?? $label['en'] ?? '');
    }

    /** @return array{levels: array<string, string|array<string, string>>, district: array{state: string, label: string}, postal_code: string, national_address: string} */
    private function templateOf(string $country): array
    {
        $template = [...config('address_forms.default'), ...config("address_forms.countries.{$country}", [])];
        $ofTheDirectory = $this->places->formOfTheDirectory($country);
        if ($ofTheDirectory === null) {
            return $template;
        }

        $uses = array_column($ofTheDirectory->fields, 'use', 'code');

        return [...$template, 'levels' => $this->places->stepsOf($ofTheDirectory), 'postal_code' => $uses['postcode'] ?? $template['postal_code']];
    }

    /** @return array{state: string, pattern: string|null} */
    private function postalCode(string $country, string $state): array
    {
        $plans = (array) config('gcc.storefronts.postal_code.markets', []);
        if (array_key_exists($country, $plans) && $plans[$country] === null) {
            return ['state' => 'hidden', 'pattern' => null];
        }

        $pattern = array_key_exists($country, $plans) ? MarketPostalCode::patternOf($country) : $this->places->formOfTheDirectory($country)?->postalPattern;

        return ['state' => $state, 'pattern' => $pattern === null ? null : trim($pattern, '/')];
    }
}
