<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Geography\PlaceService;
use App\Models\CarrierPlaceScope;
use App\Models\IntegrationSetting;
use App\Models\ProviderCityMapping;
use App\Services\Address\AddressSnapshot;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;

/** What every connected carrier would be sent for a place. It reads what is kept here, asks no carrier, and makes no parcel. */
final readonly class PlacesRehearsal
{
    public function __construct(private CarrierScopes $scopes, private PlacesForCarriers $resolver)
    {
    }

    /** @return list<array{carrier: string, scope: CarrierPlaceScope|null, answer: CarrierPlace, link: ProviderCityMapping|null}> */
    public function of(string $country, int $placeId, ?string $origin = null): array
    {
        $answers = [];
        foreach (CarrierPlaceScope::query()->on()->where('country', $country)->orderBy('id')->get()->unique(static fn (CarrierPlaceScope $scope): string => "{$scope->carrier}|{$scope->account_id}|{$scope->environment}|{$scope->service}") as $one) {
            $scope = $this->scopes->of(new CarrierScope(carrier: $one->carrier, accountId: $one->account_id, environment: $one->environment, country: $country, service: $one->service ?: null, originCountry: $origin));
            if ($scope !== null) {
                $answer = $this->resolver->within(scope: $scope, placeId: $placeId);
                $answers[] = ['carrier' => $scope->carrier, 'scope' => $scope, 'answer' => $answer, 'link' => $answer->linkId === null ? null : ProviderCityMapping::query()->find($answer->linkId)];
            }
        }

        // This one is written the name of the city in Arabic and lists no places, so nothing has to be linked for it.
        if (PlacesToLink::regionOfNumber($placeId) === null && IntegrationSetting::query()->where('provider', ProviderCode::M5azn->value)->where('enabled', true)->exists()) {
            $answers[] = ['carrier' => ProviderCode::M5azn->value, 'scope' => null, 'link' => null, 'answer' => new CarrierPlace(
                service: PlaceService::Unknown,
                fields: ['city' => (string) AddressSnapshot::cityName(['city_id' => $placeId], 'ar')],
                reason: PlacesForCarriers::NO_LIST,
            )];
        }

        return $answers;
    }
}
