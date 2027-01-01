<?php

namespace App\Services\Geography\Carriers;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\IntegrationSetting;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\TorodPoint\TorodCityDirectory;
use App\Services\Fulfillment\Providers\TorodPoint\TorodLastmileClient;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use App\Services\Geography\Contracts\ReadsAStandingList;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Matching\PlacesToLink;

/**
 * The cities of Torod Point, out of the last-mile list of LogesTechs.
 *
 * It is asked page by page from the first one: `returnAll=true` has answered with ten cities, so it is not asked here at all. The end is an empty page
 * after one that was not. A city carries its region and a village is not among what is listed, so `cityId` and `regionId` are all that is ever handed on.
 */
final readonly class TorodPlaces implements ListsPlacesOfACarrier, ReadsAStandingList
{
    private const PAGE_SIZE = 100;

    public function __construct(private TorodLastmileClient $client, private TorodCityDirectory $directory)
    {
    }

    public function carrier(): string
    {
        return ProviderCode::TorodPoint->value;
    }

    public function levels(CarrierScope $scope): array
    {
        return [PlacesToLink::CITY];
    }

    public function standingList(CarrierScope $scope): ?string
    {
        // The list that stood is one for all services and origins of an account; a scope that names one of them is another list.
        return $scope->service === null && $scope->originCountry === null ? $this->accountOf($scope)->country : null;
    }

    public function page(CarrierScope $scope, string $level, ?string $after = null): array
    {
        $account = $this->accountOf($scope);
        $page = max(1, (int) $after);
        $result = $this->client->forAccount($account)->cities(returnAll: false, page: $page, pageSize: self::PAGE_SIZE);
        $items = $this->directory->listOf($result);
        if ($items === null) {
            throw new ProviderUnavailableException($this->directory->failureOf($result));
        }

        $facts = $this->directory->envelope($result->json);
        $isTheEnd = $items === [];

        return [
            'rows' => array_map(self::row(...), $items),
            'next' => $isTheEnd ? null : (string) ($page + 1),
            'total' => $facts['total'],
            'proves_the_end' => $isTheEnd && $page > 1,
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private static function row(array $item): array
    {
        $id = isset($item['id']) && is_scalar($item['id']) ? trim((string) $item['id']) : '';
        $regionId = isset($item['regionId']) && is_scalar($item['regionId']) ? trim((string) $item['regionId']) : '';
        $isSelected = filter_var($item['isSelected'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return [
            'id' => $id,
            'level' => PlacesToLink::CITY,
            // A row without a number has nothing that could be sent for it, so it is handed on without a name and the reading says so.
            'name' => $id === '' ? null : ($item['name'] ?? null),
            'names' => $id === '' ? [] : ['ar' => $item['arabicName'] ?? null, 'en' => $item['englishName'] ?? $item['name'] ?? null],
            'parent' => $regionId,
            'parent_names' => ['ar' => $item['arabicRegionName'] ?? null, 'en' => $item['regionName'] ?? null],
            'selectable' => true,
            'selected' => $isSelected,
            'coverage' => $isSelected === false ? null : 'served',
            'prefix' => $item['prefix'] ?? null,
            'fields' => array_filter(['cityId' => $id, 'regionId' => $regionId], static fn (string $value): bool => $value !== ''),
        ];
    }

    private function accountOf(CarrierScope $scope): ProviderAccount
    {
        $row = IntegrationSetting::query()->where('provider', $this->carrier())->find($scope->accountId);
        if ($row === null) {
            throw new ProviderUnavailableException(translate('provider_account_not_supported'));
        }

        return ProviderAccount::recorded(provider: ProviderCode::TorodPoint, id: (int) $row->id, country: (string) $row->country);
    }
}
