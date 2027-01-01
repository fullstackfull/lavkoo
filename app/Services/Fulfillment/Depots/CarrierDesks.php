<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Models\CarrierDesk;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Contracts\KeepsGoodsForTheShop;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Contracts\TellsItsMoney;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Facades\Schema;

/**
 * What each account of a shipping company is used for beyond sending parcels. An account nobody opened a desk for has every switch off, and then nothing
 * here asks, writes or shows anything.
 *
 * `config/carrier_desks.php` names the class that speaks with a carrier about goods, and the one that speaks about money.
 */
class CarrierDesks
{
    public function __construct(
        private readonly ProviderRegistry $carriers,
        private readonly ProviderConnectionManager $connections,
        private readonly AuditLogger $audit,
    ) {
    }

    public static function isReady(): bool
    {
        return Schema::hasTable('carrier_desks') && Schema::hasTable('carrier_places');
    }

    /** The carrier by its code, where it has a desk at all. */
    public function carrier(string $code): ?ProviderIdentity
    {
        return self::isReady() && is_array(config('carrier_desks.' . $code)) ? $this->carriers->identity($code) : null;
    }

    public function of(string $provider, string $country): CarrierDesk
    {
        return (self::isReady() ? CarrierDesk::query()->where('provider', $provider)->where('country', $country)->first() : null)
            ?? new CarrierDesk(['provider' => $provider, 'country' => $country, 'owner' => OwnerOfTheCount::Shop]);
    }

    public function isOn(string $provider, string $country, string $switch): bool
    {
        return (bool) $this->of($provider, $country)->getAttribute($switch);
    }

    /** @throws NotDone */
    public function mustBeOn(string $provider, string $country, string $switch): CarrierDesk
    {
        $desk = $this->of($provider, $country);

        return $desk->getAttribute($switch) ? $desk : throw new NotDone(translate('this_is_switched_off_for_this_account'));
    }

    /** @param array<string, mixed> $said the switches, whose count is the true one, and the money the account is in */
    public function save(string $provider, string $country, array $said, ?int $by): CarrierDesk
    {
        $desk = $this->of($provider, $country);
        $before = $desk->only([...CarrierDesk::SWITCHES, 'owner', 'money_currency']);
        $desk->fill(array_intersect_key($said, $before) + ['updated_by' => $by])->save();
        $this->audit->record(action: 'carrier_desk.saved', subject: $desk, before: $before, after: $desk->only(array_keys($before)));

        return $desk;
    }

    public function account(string $provider, string $country): ProviderConfig
    {
        $carrier = $this->carriers->identity($provider) ?? throw new NotDone(translate('this_carrier_is_not_known_here'));

        return $this->connections->forAccount(ProviderAccount::ofCountry(provider: $carrier, country: $country))->config($carrier);
    }

    public function goods(string $provider): KeepsGoodsForTheShop
    {
        $desk = $this->deskOf($provider, 'goods');

        return $desk instanceof KeepsGoodsForTheShop ? $desk : throw new NotDone(translate('this_carrier_holds_no_goods'));
    }

    public function money(string $provider): TellsItsMoney
    {
        $desk = $this->deskOf($provider, 'money');

        return $desk instanceof TellsItsMoney ? $desk : throw new NotDone(translate('this_carrier_does_not_tell_its_money'));
    }

    /** The company itself answered whether the account has the system of a warehouse. */
    public function learnWarehouseSystem(CarrierDesk $desk, bool $hasOne): void
    {
        $desk->fill(['has_a_warehouse_system' => $hasOne, 'warehouse_system_asked_at' => now()])->save();
    }

    private function deskOf(string $provider, string $of): ?object
    {
        $class = config('carrier_desks.' . $provider . '.' . $of);

        return is_string($class) && class_exists($class) ? app($class) : null;
    }
}
