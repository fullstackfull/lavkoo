<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Models\CarrierDesk;
use App\Models\ProviderFulfillment;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Contracts\KeepsGoodsForTheShop;
use App\Services\Fulfillment\Contracts\KnowsItsParcels;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Contracts\TellsItsMoney;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\OwnGoods\ParcelsOfTheBook;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * What each account of a shipping company is used for beyond sending parcels. An account nobody opened a desk for has every switch off, and then nothing
 * here asks, writes or shows anything.
 *
 * `config/carrier_desks.php` names the class that speaks with a carrier about goods, the one that speaks about money, and the one that knows its parcels.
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
        return self::isReady() && (is_array(config('carrier_desks.' . $code)) || ParcelsOfOwnGoods::isFor($code)) ? $this->carriers->identity($code) : null;
    }

    public function of(string $provider, string $accountKey): CarrierDesk
    {
        return (self::isReady() ? CarrierDesk::query()->where('provider', $provider)->where('account_key', $accountKey)->first() : null)
            ?? new CarrierDesk(['provider' => $provider, 'account_key' => $accountKey, 'owner' => OwnerOfTheCount::Shop]);
    }

    public function isOn(string $provider, string $accountKey, string $switch): bool
    {
        return (bool) $this->of($provider, $accountKey)->getAttribute($switch);
    }

    /** Whether the statements of this account are read at its desk, where its fees are booked and its cash is counted. No second reader takes them then. */
    public function readsStatementsOf(ProviderConfig $account): bool
    {
        return $this->isOn($account->provider->code(), self::keyOf($account), 'takes_statements');
    }

    /** @return list<string> what an account of this company can be used for here: a company without a store has no switch for one */
    public function switchesOf(string $provider): array
    {
        $ofAStore = is_array(config('carrier_desks.' . $provider)) ? CarrierDesk::SWITCHES : ['books_costs'];

        if (!CarrierParcelSchema::ready()) {
            return $ofAStore;
        }

        return [...$ofAStore, ...(ParcelsOfOwnGoods::isFor($provider) ? CarrierDesk::SWITCHES_OF_RUNNING : ['takes_statements'])];
    }

    /** Can the owner say of this shop's accounts how storage is shared out? */
    public static function canShareStorage(): bool
    {
        return app(TablesOfTheShop::class)->has('carrier_stock_days');
    }

    /** @throws NotDone */
    public function mustBeOn(string $provider, string $accountKey, string $switch): CarrierDesk
    {
        $desk = $this->of($provider, $accountKey);

        return $desk->getAttribute($switch) ? $desk : throw new NotDone(translate('this_is_switched_off_for_this_account'));
    }

    /** @param array<string, mixed> $said the switches, what the owner decided, whose count is the true one, and the money the account is in */
    public function save(string $provider, string $accountKey, array $said, ?int $by): CarrierDesk
    {
        $desk = $this->of($provider, $accountKey);
        $before = $desk->only([...CarrierDesk::SWITCHES, ...CarrierDesk::SWITCHES_OF_RUNNING, ...CarrierDesk::WHERE_FEES_ARE_PAID, ...array_keys(CarrierDesk::DECISIONS), 'storage_shared_by', 'owner', 'money_currency']);
        $desk->fill(array_intersect_key($said, $before) + ['updated_by' => $by])->save();
        $this->audit->record(action: 'carrier_desk.saved', subject: $desk, before: $before, after: $desk->only(array_keys($before)));

        return $desk;
    }

    /**
     * The accounts of a carrier this shop has, by what names them here: the number of the account where the carrier keeps a book of several to a country, the
     * country itself where it has one to each.
     *
     * @return array<string, ProviderConfig>
     */
    public function accountsOf(ProviderIdentity $carrier): array
    {
        $named = [];
        foreach ($this->connections->accounts($carrier) as $account) {
            $named[self::keyOf($account)] = $account;
        }

        return $named;
    }

    /** @throws NotDone where the shop has no such account */
    public function account(string $provider, string $accountKey): ProviderConfig
    {
        $carrier = $this->carriers->identity($provider) ?? throw new NotDone(translate('this_carrier_is_not_known_here'));

        return $this->accountsOf($carrier)[$accountKey] ?? throw new NotDone(translate('this_account_is_not_known_here'));
    }

    /** The shop whose money an account collects: the one a further account was opened for, its country, or the home of the shop. Null for an account that is gone. */
    public function marketOf(string $provider, string $accountKey): ?string
    {
        try {
            $account = $this->account($provider, $accountKey);
        } catch (NotDone) {
            return null;
        }

        return $account->isFurther() ? $account->shopItSellsIn() : ($account->country ?: StorefrontResolver::fromConfig()->defaultCountry());
    }

    /** What names an account here. */
    public static function keyOf(ProviderConfig $account): string
    {
        return self::keepsABook($account->provider->code()) ? (string) $account->accountId : $account->country;
    }

    /** What names the account a parcel was sent under. */
    public static function accountKeyOf(ProviderFulfillment $parcel): string
    {
        return self::keepsABook($parcel->provider) ? (string) $parcel->accountId() : $parcel->accountCountry();
    }

    /** @return Builder<ProviderFulfillment> the parcels sent under one account */
    public static function parcelsOf(string $provider, string $accountKey): Builder
    {
        return ProviderFulfillment::query()->where('provider', $provider)
            ->when(FulfillmentSchema::shipmentsNameTheirAccount(), static fn (Builder $parcels) => $parcels->where(self::keepsABook($provider) ? ShipmentAccounts::COLUMN : ShipmentAccounts::COUNTRY_COLUMN, $accountKey));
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

    /** Null for a carrier whose parcels are known by the items of their shipments. */
    public function parcels(string $provider): ?KnowsItsParcels
    {
        $desk = ParcelsOfOwnGoods::isFor($provider) ? new ParcelsOfTheBook($provider, $this) : $this->deskOf($provider, 'parcels');

        return $desk instanceof KnowsItsParcels ? $desk : null;
    }

    /** The company itself answered whether the account has the system of a warehouse. */
    public function learnWarehouseSystem(CarrierDesk $desk, bool $hasOne): void
    {
        $desk->fill(['has_a_warehouse_system' => $hasOne, 'warehouse_system_asked_at' => now()])->save();
    }

    private static function keepsABook(string $provider): bool
    {
        return config('fulfillment.providers.' . $provider . '.account_book') !== null;
    }

    private function deskOf(string $provider, string $of): ?object
    {
        $class = config('carrier_desks.' . $provider . '.' . $of);

        return is_string($class) && class_exists($class) ? app($class) : null;
    }
}
