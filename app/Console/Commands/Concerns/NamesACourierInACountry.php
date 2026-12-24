<?php

namespace App\Console\Commands\Concerns;

use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Fulfillment\ProviderRegistry;

/** What a command about a courier's cities needs first: the migrations, a courier this platform knows and a country code. */
trait NamesACourierInACountry
{
    use SkipsUntilMigrated;

    private function cannotMatchCitiesYet(ProviderCityMappingService $mappings): bool
    {
        if ($this->notMigratedYet()) {
            return true;
        }
        if ($mappings->available()) {
            return false;
        }
        $this->line('The address migrations have not been run yet; nothing to do.');

        return true;
    }

    /** @return array{0: string, 1: string}|null the courier's code and the country's, or null when the refusal has been printed */
    private function courierInACountry(ProviderRegistry $providers): ?array
    {
        [$provider, $country] = [(string) $this->argument('provider'), strtoupper(trim((string) $this->argument('country')))];
        if (!$providers->isKnown($provider)) {
            $this->error(sprintf('%s is not a courier of this platform.', $provider));

            return null;
        }
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            $this->error('Name the country by its two letters, such as KW.');

            return null;
        }

        return [$provider, $country];
    }
}
