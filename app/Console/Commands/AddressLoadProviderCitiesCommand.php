<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\NamesACourierInACountry;
use App\Services\Fulfillment\ProviderCityFileLoader;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Fulfillment\ProviderRegistry;
use Illuminate\Console\Command;
use InvalidArgumentException;

class AddressLoadProviderCitiesCommand extends Command
{
    use NamesACourierInACountry;

    protected $signature = 'address:load-provider-cities
        {provider : the courier, by its code}
        {country : the country the list is for, by its code}
        {file : a CSV with a heading line: code, name_ar, name_en, region_code, region_ar, region_en, country}
        {--whole : the file is the whole list, so a city it does not name is marked as missing}
        {--apply : keep the list and propose the matches (without it the command only reads the file and reports)}';

    protected $description = "Load a courier's city list for one country from a file, and propose which of our cities each is; a person approves";

    public function handle(ProviderCityFileLoader $loader, ProviderCityMappingService $mappings, ProviderRegistry $providers): int
    {
        if ($this->cannotMatchCitiesYet($mappings)) {
            return self::SUCCESS;
        }
        $courier = $this->courierInACountry($providers);
        if ($courier === null) {
            return self::FAILURE;
        }
        [$provider, $country] = $courier;

        try {
            $loaded = $loader->load(provider: $provider, country: $country, path: (string) $this->argument('file'), isTheWholeList: (bool) $this->option('whole'), apply: (bool) $this->option('apply'));
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf('%d cities in the file: %d are new to the list, %d of the list are not in the file.', $loaded['cities'], $loaded['new'], $loaded['gone']));
        $this->line($loaded['proposed'] === null
            ? 'Dry run: nothing was written. Add --apply to keep the list.'
            : sprintf('The list is kept and %d matches wait for a person: address:provider-city-matches %s %s', $loaded['proposed'], $provider, $country));

        return self::SUCCESS;
    }
}
