<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whose account a shipment travels under: the one its order was placed under, from the first word to the last.
 *
 * The account is CHOSEN once, when the order is placed: the own account of the storefront that sold it where that country has one, and the
 * platform-wide one otherwise, and the ownership snapshot keeps its id beside the codes that were read from its list (C-04). Nothing chooses
 * again. A shipment is judged and sent under that account and carries its id from then on, and every later word about it -- a second attempt,
 * a cancellation, a label, a status, a webhook, the search for one whose answer never came -- is spoken on it and on no other.
 *
 * So an account that is opened or edited afterwards moves no shipment, and the country a parcel is going TO does not either: a Saudi order
 * delivered in Kuwait is still sold, packed and paid for by the Saudi company. An account that is gone leaves its shipments to a person; another
 * company's is never used in its place.
 *
 * Where nothing is recorded it is the platform-wide account, which is the rule {@see OwnershipHistory} writes down: before accounts were
 * recorded there was one.
 */
class ShipmentAccounts
{
    public const COLUMN = 'fulfillment_account_id';

    public const COUNTRY_COLUMN = 'fulfillment_account_country';

    public function __construct(
        private readonly ProviderConnectionManager $connections,
        private readonly ProviderRegistry $registry,
    ) {
    }

    /**
     * The adapter every word about a shipment that has left goes through: built for the account it was sent under. Whether that account is still
     * there is found out when the adapter first reads it, and then the operation is refused.
     *
     * @throws ProviderUnavailableException when this carrier's adapter cannot be told whose account to use
     */
    public function adapterFor(ProviderFulfillment $shipment): ProviderAdapter
    {
        $provider = $shipment->providerIdentity();

        return $provider === null
            ? $this->registry->adapter($shipment->provider)
            : $this->registry->adapter($provider, $shipment->accountOf($provider));
    }

    /**
     * The account a shipment is to be sent under: the one it was sent under already, and for one that never left, the one its lines were placed
     * under.
     *
     * @throws ProviderAccountMissingException when that account is gone, or the lines name more than one
     * @throws ProviderUnavailableException while the shipment could not record a country's own account
     */
    public function toSend(ProviderFulfillment $shipment, ProviderIdentity $provider): ProviderConfig
    {
        return $shipment->accountId() === null
            ? $this->placedUnder(lines: $shipment->loadMissing('items')->items, provider: $provider)
            : $this->configOf($shipment->accountOf($provider));
    }

    /**
     * The account a carrier's lines of one order were placed under.
     *
     * @param Collection<int, ProviderFulfillmentItem> $lines
     * @throws ProviderAccountMissingException when that account is gone, or the lines name more than one
     * @throws ProviderUnavailableException while a shipment could not record a country's own account
     */
    public function placedUnder(Collection $lines, ProviderIdentity $provider): ProviderConfig
    {
        $recorded = $lines->map(OwnershipHistory::accountIdOf(...))->unique();
        $ids = $recorded->filter()->values();

        if ($ids->count() > 1) {
            throw ProviderAccountMissingException::ofLinesThatDisagree(ids: $ids->all());
        }

        $account = $this->configOf($ids->isEmpty()
            ? ProviderAccount::ofCountry(provider: $provider, country: ProviderConnectionManager::PLATFORM_WIDE)
            : ProviderAccount::recorded(provider: $provider, id: $ids->first(), country: ProviderConnectionManager::PLATFORM_WIDE));

        if ($account->country === ProviderConnectionManager::PLATFORM_WIDE) {
            return $account;
        }
        // A line that records no account was placed under the platform-wide one, so beside this country's line it is a second account.
        if ($recorded->containsStrict(null)) {
            throw ProviderAccountMissingException::ofLinesThatDisagree(ids: $ids->all());
        }
        if (!FulfillmentSchema::shipmentsNameTheirAccount()) {
            throw new ProviderUnavailableException(translate('provider_account_not_supported'));
        }

        return $account;
    }

    /** What the account a shipment travels under is set to, for a screen that describes it, or null when that account cannot be used. */
    public function settingsOf(ProviderFulfillment $shipment): ?ProviderConfig
    {
        $provider = $shipment->providerIdentity();

        try {
            return $provider === null ? null : $this->toSend(shipment: $shipment, provider: $provider);
        } catch (ProviderUnavailableException) {
            return null;
        }
    }

    private function configOf(ProviderAccount $account): ProviderConfig
    {
        return $this->connections->forAccount($account)->config($account->provider);
    }

    /**
     * Was this shipment sent under this account? The two rows are compared where both are known, and otherwise the countries they are the accounts
     * of: a shipment that records no account was sent under the platform-wide one, and a page or a command names an account by its country alone.
     */
    public static function sentIt(ProviderAccount $account, ProviderFulfillment $shipment): bool
    {
        return $account->id !== null && $shipment->accountId() !== null
            ? $account->id === $shipment->accountId()
            : $account->country === $shipment->accountCountry();
    }

    /**
     * Narrows a query over shipments to the ones `sentIt()` answers yes for. Until the columns have been added nothing was sent under any other,
     * so the platform-wide account speaks for all of them.
     */
    public static function narrow(Builder $shipments, ProviderAccount $account): Builder
    {
        if (!FulfillmentSchema::shipmentsNameTheirAccount()) {
            return $account->isPlatformWide() ? $shipments : $shipments->whereRaw('1 = 0');
        }

        $id = $shipments->getModel()->qualifyColumn(self::COLUMN);
        $country = $shipments->getModel()->qualifyColumn(self::COUNTRY_COLUMN);

        return match (true) {
            $account->id === null => $shipments->where($country, $account->country),
            $account->isPlatformWide() => $shipments->where(static fn (Builder $own) => $own->whereNull($id)->orWhere($id, $account->id)),
            default => $shipments->where($id, $account->id),
        };
    }

    /**
     * The shipments that travel under the account of one country, whichever carrier's, '' being the platform-wide one's. Until the column has
     * been added every shipment is the platform-wide account's.
     */
    public static function ofTheCountry(Builder $shipments, string $country): Builder
    {
        if (FulfillmentSchema::shipmentsNameTheirAccount()) {
            return $shipments->where($shipments->getModel()->qualifyColumn(self::COUNTRY_COLUMN), $country);
        }

        return $country === ProviderConnectionManager::PLATFORM_WIDE ? $shipments : $shipments->whereRaw('1 = 0');
    }

    /**
     * What a record keeps of the account it went through: a shipment of the one it is sent under, an event of the one that signed it.
     *
     * @return array<string, mixed> nothing until the columns have been added
     */
    public static function stamp(ProviderConfig $account): array
    {
        return FulfillmentSchema::shipmentsNameTheirAccount()
            ? [self::COLUMN => $account->accountId, self::COUNTRY_COLUMN => $account->country]
            : [];
    }
}
