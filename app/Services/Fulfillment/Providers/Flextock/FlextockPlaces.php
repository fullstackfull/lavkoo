<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Models\EntrustedPlace;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedPlaces;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedSheet;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * The places of Flextock. An order names a country, a city and an area in Flextock's own spelling, and no list of them can be asked for: its account manager
 * sends one (help.flextock.com, "Orders", read 2027-01-01). A person reads that file in, and what is in it is the list.
 */
class FlextockPlaces extends EntrustedPlaces
{
    public const COLUMNS = ['country', 'city', 'area'];
    private const ARABIC = ['city_ar', 'area_ar'];

    public function carrier(): string
    {
        return FlextockConnector::CODE;
    }

    /** @return array{listed: int, missing: int} @throws EntrustedRefusal where the file is not such a list */
    public function import(ProviderConfig $account, string $file): array
    {
        EntrustedCompanies::mustReadFiles($account);
        $places = [];
        foreach (EntrustedSheet::rows($file, self::COLUMNS, self::ARABIC) as $row) {
            $parent = sha1(self::key($row['country']) . '|' . self::key($row['city']));
            $identity = sha1($parent . '|' . self::key($row['area']));
            $places[$identity] = [
                'identity' => $identity, 'parent_identity' => $parent, 'place_en' => $row['area'], 'place_ar' => $row['area_ar'], 'parent_en' => $row['city'], 'parent_ar' => $row['city_ar'],
                'fields' => ['country' => $row['country'], 'city' => $row['city'], 'area' => $row['area']], 'takes_delivery' => null, 'takes_pickup' => null,
            ];
        }

        return $this->keep($account, array_values($places));
    }

    protected function wholeList(ProviderConfig $account, string $country): array
    {
        $places = self::ofAccount($account)->where('country', $country)->whereNull('missing_since')->orderBy('id')->get()
            ->map(static fn (EntrustedPlace $place): array => $place->only(['identity', 'parent_identity', 'place_en', 'place_ar', 'parent_en', 'parent_ar', 'fields', 'takes_delivery', 'takes_pickup']))->all();

        return $places === [] ? throw new ProviderUnavailableException(translate('flextock_list_of_places_was_not_read_in')) : $places;
    }
}
