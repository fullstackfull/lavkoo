<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Entrusted\CompanyAnswer;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedPlaces;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Support\ProviderConfig;

/** The places of Bosta: cities, which are governorates and a few more, and their districts with what each of them takes. Both services list them alike. */
class BostaPlaces extends EntrustedPlaces
{
    public function __construct(EntrustedCompanies $companies, private readonly BostaClient $client)
    {
        parent::__construct($companies);
    }

    public function carrier(): string
    {
        return BostaConnector::CODE;
    }

    protected function wholeList(ProviderConfig $account, string $country): array
    {
        $isShipping = EntrustedCompanies::serviceOf($account) === EntrustedService::Shipping;
        $answer = $this->client->ask(
            $account,
            $isShipping ? BostaOperation::Districts : BostaOperation::Zones,
            $isShipping ? ['countryId' => config('fulfillment.providers.bosta.country_ids.' . $country) ?? throw new ProviderUnavailableException(translate('hold_route_unsupported'))] : [],
        );
        if (!$answer->ok() || $answer->rows('data') === []) {
            throw new ProviderUnavailableException($answer->message ?? translate('entrusted_company_does_not_answer'));
        }

        $places = [];
        foreach ($answer->rows('data') as $city) {
            foreach (array_filter((array) ($city['districts'] ?? []), is_array(...)) as $district) {
                [$cityId, $districtId] = [CompanyAnswer::word($city['cityId'] ?? null), CompanyAnswer::word($district['districtId'] ?? null)];
                if ($cityId === null || $districtId === null) {
                    continue;
                }
                $places[$districtId] = [
                    'identity' => $districtId, 'parent_identity' => $cityId, 'place_en' => (string) CompanyAnswer::word($district['districtName'] ?? null),
                    'place_ar' => (string) CompanyAnswer::word($district['districtOtherName'] ?? null), 'parent_en' => (string) CompanyAnswer::word($city['cityName'] ?? null),
                    'parent_ar' => (string) CompanyAnswer::word($city['cityOtherName'] ?? null),
                    'fields' => array_filter(['city' => (string) CompanyAnswer::word($city['cityName'] ?? null), 'cityId' => $cityId, 'zoneId' => (string) CompanyAnswer::word($district['zoneId'] ?? null), 'districtId' => $districtId]),
                    'takes_delivery' => is_bool($district['dropOffAvailability'] ?? null) ? $district['dropOffAvailability'] : null,
                    'takes_pickup' => is_bool($district['pickupAvailability'] ?? null) ? $district['pickupAvailability'] : null,
                ];
            }
        }

        return array_values($places);
    }
}
