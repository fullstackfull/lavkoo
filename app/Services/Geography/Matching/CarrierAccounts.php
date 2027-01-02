<?php

namespace App\Services\Geography\Matching;

use App\Models\CarrierAccount;
use App\Models\IntegrationSetting;
use App\Services\Fulfillment\Contracts\KeepsItsOwnAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/**
 * The accounts of the carriers. Most are a row of `integration_settings`; a carrier that keeps a book of its own (`fulfillment.providers.*.account_book`)
 * numbers its accounts itself, so a number means an account only together with its carrier.
 */
final readonly class CarrierAccounts
{
    /** @return Collection<int, AccountOfACarrier> by their number */
    public function of(string $carrier): Collection
    {
        $book = $this->bookOf($carrier);
        $accounts = $book === null
            ? IntegrationSetting::query()->where('provider', $carrier)->orderBy('id')->get()->map(self::ofARow(...))
                ->concat(array_map(static fn (ProviderConfig $account): AccountOfACarrier => self::outOfABook($carrier, $account), $this->moreOf($carrier)?->accounts() ?? []))
            : collect($book->accounts())->map(static fn (ProviderConfig $account): AccountOfACarrier => self::outOfABook($carrier, $account));

        return $accounts->keyBy('id');
    }

    public function find(string $carrier, int $id): ?AccountOfACarrier
    {
        $book = $id >= CarrierAccount::FIRST_NUMBER ? $this->moreOf($carrier) ?? $this->bookOf($carrier) : $this->bookOf($carrier);
        if ($book !== null) {
            $account = $book->account($id);

            return $account === null ? null : self::outOfABook($carrier, $account);
        }

        $row = IntegrationSetting::query()->where('provider', $carrier)->find($id);

        return $row === null ? null : self::ofARow($row);
    }

    private function bookOf(string $carrier): ?KeepsItsOwnAccounts
    {
        $class = config("fulfillment.providers.{$carrier}.account_book");

        return is_string($class) ? app($class) : null;
    }

    /** What a carrier has beside its rows of `integration_settings`. */
    private function moreOf(string $carrier): ?KeepsItsOwnAccounts
    {
        $named = config("fulfillment.providers.{$carrier}.more_accounts");

        return is_string($named) ? app($named) : null;
    }

    private static function ofARow(IntegrationSetting $row): AccountOfACarrier
    {
        $settings = (array) $row->settings;

        return new AccountOfACarrier(
            carrier: (string) $row->provider,
            id: (int) $row->id,
            country: (string) $row->country,
            environment: self::environmentIn($settings),
            baseUrl: (string) $row->base_url,
            isEnabled: (bool) $row->enabled,
            name: (string) $row->name,
            settings: $settings,
        );
    }

    /** An account whose book gives it no name is told by its number. */
    private static function outOfABook(string $carrier, ProviderConfig $account): AccountOfACarrier
    {
        $name = $account->get('name');
        $settings = ['environment' => $account->get('environment')];
        foreach ((array) config('carrier_places.settings_that_name_an_account') as $key) {
            $settings[$key] = $account->get($key);
        }

        return new AccountOfACarrier(
            carrier: $carrier,
            id: (int) $account->accountId,
            country: $account->country,
            environment: self::environmentIn($settings),
            baseUrl: $account->baseUrl,
            isEnabled: $account->enabled,
            name: is_string($name) && trim($name) !== '' ? trim($name) : '#' . $account->accountId,
            settings: array_filter($settings, static fn (mixed $value): bool => $value !== null),
        );
    }

    /** @param array<string, mixed> $settings */
    private static function environmentIn(array $settings): string
    {
        $named = $settings['environment'] ?? null;

        return is_string($named) && preg_match('/^[a-z_]{1,16}$/', $named) === 1 ? $named : CarrierScopes::LIVE;
    }
}
