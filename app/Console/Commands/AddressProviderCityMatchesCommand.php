<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\NamesACourierInACountry;
use App\Enums\Fulfillment\MappingStatus;
use App\Models\AddressCity;
use App\Models\Admin;
use App\Models\ProviderCityMapping;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Fulfillment\ProviderCityFileLoader;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Fulfillment\ProviderRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/** The matches of a courier that has no screen of its own: what waits for a person in one country, and the decision of the person who is named. */
class AddressProviderCityMatchesCommand extends Command
{
    use NamesACourierInACountry;

    protected $signature = 'address:provider-city-matches
        {provider : the courier, by its code}
        {country : the country whose cities are matched, by its code}
        {--approve=* : a match to approve, written as our city id and the courier\'s code: 12=KWI-7}
        {--reject=* : a match to reject, written the same way}
        {--admin= : the id of the administrator who decides, for the audit trail}';

    protected $description = "List the matches between our cities and a courier's that wait for a person in one country, or decide them";

    public function handle(ProviderCityMappingService $mappings, ProviderCityFileLoader $loader, ProviderRegistry $providers): int
    {
        if ($this->cannotMatchCitiesYet($mappings)) {
            return self::SUCCESS;
        }
        $courier = $this->courierInACountry($providers);
        if ($courier === null) {
            return self::FAILURE;
        }
        [$provider, $country] = $courier;
        $cities = $loader->citiesOf($country)->keyBy('id');
        if ($this->option('approve') === [] && $this->option('reject') === []) {
            $this->show(provider: $provider, cities: $cities);

            return self::SUCCESS;
        }

        $admin = Admin::query()->find((int) $this->option('admin'));
        if ($admin === null) {
            $this->error('Say which administrator decides with --admin.');

            return self::FAILURE;
        }

        $refused = false;
        foreach (['approve', 'reject'] as $decision) {
            foreach ((array) $this->option($decision) as $pair) {
                $refused = !$this->decide(mappings: $mappings, decision: $decision, provider: $provider, pair: (string) $pair, cities: $cities, admin: $admin) || $refused;
            }
        }

        return $refused ? self::FAILURE : self::SUCCESS;
    }

    /** @param Collection<int, AddressCity> $cities */
    private function show(string $provider, Collection $cities): void
    {
        $waiting = ProviderCityMapping::query()->where('provider', $provider)->where('status', MappingStatus::Pending->value)
            ->whereIn('address_city_id', $cities->keys())->orderBy('address_city_id')->orderBy('external_city_id')->get();
        $this->table(['our city', 'name', "the courier's code", 'its name', 'region'], $waiting->map(static fn (ProviderCityMapping $match): array => [
            $match->address_city_id,
            $cities[$match->address_city_id]->name_en,
            $match->external_city_id,
            data_get($match->evidence, 'provider_city.name_en') ?? data_get($match->evidence, 'provider_city.name_ar'),
            data_get($match->evidence, 'region_check'),
        ])->all());
        $this->line(sprintf('%d matches wait for a person.', $waiting->count()));
    }

    /** @param Collection<int, AddressCity> $cities */
    private function decide(ProviderCityMappingService $mappings, string $decision, string $provider, string $pair, Collection $cities, Admin $admin): bool
    {
        [$cityId, $code] = array_pad(explode('=', $pair, 2), 2, '');
        if (!ctype_digit($cityId) || $code === '' || !$cities->has((int) $cityId)) {
            $this->error(sprintf('%s: that is not a city of this country and a code of the courier.', $pair));

            return false;
        }

        try {
            $mappings->{$decision}(provider: $provider, cityId: (int) $cityId, externalCityId: $code, adminId: (int) $admin->id, adminName: (string) $admin->name);
        } catch (CityMappingRefusedException $refusal) {
            $this->error(sprintf('%s: %s', $pair, $refusal->getMessage()));

            return false;
        }
        $this->line(sprintf('%s: %s.', $pair, $decision === 'approve' ? 'approved' : 'rejected'));

        return true;
    }
}
