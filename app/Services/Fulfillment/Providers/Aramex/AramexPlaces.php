<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Geography\PlaceService;
use App\Models\IntegrationSetting;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierScope;

/**
 * The places Aramex lists: states with a code, and cities by their names alone (the Location contract, read 2027-01-01).
 *
 * A city has no number there, so two cities of one name are told apart by the state they are listed under, and the list is asked state by state. The
 * contract says neither how long a list is nor that it is whole, so a reading never proves that a place is gone.
 */
class AramexPlaces implements ListsPlacesOfACarrier
{
    public const STATE = 'region';
    public const CITY = 'city';

    public function __construct(private readonly AramexClient $client)
    {
    }

    public function carrier(): string
    {
        return AramexAccount::CODE;
    }

    /** @return list<string> */
    public function levels(CarrierScope $scope): array
    {
        return [self::STATE, self::CITY];
    }

    /** @return array{rows: list<array<string, mixed>>, next: string|null, total: int|null, proves_the_end: bool} */
    public function page(CarrierScope $scope, string $level, ?string $after = null): array
    {
        $account = $this->accountOf($scope);
        $states = $this->states($account, $scope->country);
        if ($level === self::STATE) {
            return $this->whole(array_map(static fn (array $state): array => self::row(self::STATE, $scope->country, $state['Code'], $state['Name'] ?: $state['Code'], null, ['StateOrProvinceCode' => $state['Code']]), $states));
        }
        if ($level !== self::CITY) {
            return $this->whole([]);
        }

        // One page for each state; where Aramex names none for the country, one page for the country.
        $at = (int) $after;
        $state = $states[$at]['Code'] ?? null;
        $answer = $this->client->ask($account, AramexOperation::Cities, ['CountryCode' => $scope->country, 'State' => $state ?? '', 'NameStartsWith' => '']);
        $rows = [];
        foreach ($this->believed($answer)->listed('Cities.string') as $name) {
            $name = is_scalar($name) ? trim((string) $name) : '';
            if ($name !== '') {
                $row = self::row(self::CITY, $scope->country, mb_strtolower(($state ?? '') . '|' . $name), $name, $state, array_filter(['City' => $name, 'StateOrProvinceCode' => $state]));
                $rows[$row['id']] = $row;
            }
        }

        return ['rows' => array_values($rows), 'next' => isset($states[$at + 1]) ? (string) ($at + 1) : null, 'total' => null, 'proves_the_end' => false];
    }

    /**
     * What Aramex calls the place of an address, out of the links a person or an unmistakable match made, or null. A name that only looks alike is not one.
     *
     * @param array<string, mixed> $address
     * @return array{City: string, StateOrProvinceCode?: string}|null
     */
    public function of(AramexAccount $account, array $address, string $country): ?array
    {
        $placeId = (int) ($address['place_id'] ?? 0) ?: (int) (AddressSnapshot::value($address, 'city_id') ?? 0);
        if ($placeId <= 0 || !app()->bound(ResolvesPlacesForCarriers::class)) {
            return null;
        }
        $place = app(ResolvesPlacesForCarriers::class)->resolve(self::scopeOf($account, $country), $placeId);

        return $place->service === PlaceService::NotServed || !isset($place->fields['City']) ? null : $place->fields;
    }

    /** Whether Aramex says it comes to this place with the service of this account. The kind of service it asks for is a number only Aramex gives. */
    public function serviceAt(AramexAccount $account, array $address): PlaceService
    {
        if ($account->term('service_mode') === null || !$account->isOpen(AramexSwitch::Places)) {
            return PlaceService::Unknown;
        }
        $answer = $this->client->ask($account, AramexOperation::IsServed, [
            'Address' => $address,
            'ServiceDetails' => ['ProductGroup' => $account->term('product_group'), 'ProductType' => $account->term('product_type'), 'ServiceMode' => (int) $account->term('service_mode')],
        ]);

        return match ($answer->ok() ? $answer->text('IsServiced') : null) {
            'true' => PlaceService::Served,
            'false' => PlaceService::NotServed,
            default => PlaceService::Unknown,
        };
    }

    public static function scopeOf(AramexAccount $account, string $country): CarrierScope
    {
        return new CarrierScope(carrier: AramexAccount::CODE, accountId: (int) $account->config->accountId, environment: $account->environment(), country: $country);
    }

    private function accountOf(CarrierScope $scope): AramexAccount
    {
        $country = (string) IntegrationSetting::where('provider', AramexAccount::CODE)->whereKey($scope->accountId)->value('country');
        $account = AramexAccount::ofCountry($country);

        return $account->config->accountId === $scope->accountId && $account->environment() === $scope->environment
            ? $account
            : throw new ProviderUnavailableException(translate('provider_account_missing'));
    }

    /** @return list<array{Code: string, Name: string}> */
    private function states(AramexAccount $account, string $country): array
    {
        $listed = $this->believed($this->client->ask($account, AramexOperation::States, ['CountryCode' => $country]))->listed('States.State');
        $states = array_map(static fn (mixed $state): array => ['Code' => trim((string) ($state['Code'] ?? '')), 'Name' => trim((string) ($state['Name'] ?? ''))], array_filter($listed, is_array(...)));

        return array_values(array_filter($states, static fn (array $state): bool => $state['Code'] !== ''));
    }

    private function believed(AramexAnswer $answer): AramexAnswer
    {
        return $answer->ok() ? $answer : throw new ProviderUnavailableException($answer->message ?? translate('direct_carrier_does_not_answer'));
    }

    /** @param list<array<string, mixed>> $rows */
    private function whole(array $rows): array
    {
        return ['rows' => $rows, 'next' => null, 'total' => null, 'proves_the_end' => false];
    }

    /** @param array<string, string> $fields */
    private static function row(string $level, string $country, string $key, string $name, ?string $parent, array $fields): array
    {
        return [
            'id' => sha1("{$country}|{$level}|{$key}"), 'level' => $level, 'name' => $name, 'parent' => $parent === null ? null : sha1("{$country}|" . self::STATE . "|{$parent}"),
            'names' => ['en' => $name], 'selectable' => $level === self::CITY, 'fields' => $fields,
        ];
    }
}
