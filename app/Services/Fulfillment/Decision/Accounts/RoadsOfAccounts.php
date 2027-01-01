<?php

namespace App\Services\Fulfillment\Decision\Accounts;

use App\Models\CarrierParcel;
use App\Models\DirectParcel;
use App\Models\EntrustedParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\AccountThatSupplies;
use App\Services\Fulfillment\Contracts\NamesTheServiceOfItsGoods;
use App\Services\Fulfillment\Decision\Data\GoodsOfAnAccount;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\ProviderStorefrontCountry;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedSchema;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderRouteSupport;

/**
 * Does the account that would carry these goods go there, and does it take cash there? One question for the basket, the payment and the queue, answered by
 * what is written about the account. A shop that never wrote an account down is answered by the configuration, and its database is asked nothing.
 */
final readonly class RoadsOfAccounts
{
    public function __construct(
        private StandingOfAccounts $standing,
        private ProviderRegistry $registry,
        private ProviderConnectionManager $connections,
        private AccountThatSupplies $supplier,
    ) {
    }

    /** Why a shipment may not go to this country on its account, in words, or null where it may. */
    public function whyClosedTo(ProviderFulfillment $shipment, ProviderConfig $account, string $source, string $destination): ?string
    {
        if (DecisionRecords::began()) {
            [$from, $service] = $this->howItTravels($shipment, $account);
            $road = $this->standing->ofConfig($account)->road(from: $from ?? $source, to: $destination, service: $service);
            if ($road->isOpen) {
                return null;
            }
            if (!$road->isAsBefore) {
                return implode(' ', array_map(static fn (Reason $reason): string => $reason->text(), $road->reasons));
            }
        } elseif (ProviderRouteSupport::serves($shipment->provider, $source, $destination)) {
            return null;
        }

        return "{$source} to {$destination} is not a route this provider declares it serves.";
    }

    /**
     * Whose goods these lines are, where the shop wrote accounts down. A line whose account cannot be opened is left out and answered by the configuration,
     * unless a further account supplies it: that one is named all the same, and nobody else is used in its place.
     *
     * @param array<int, array{provider: string, product: int, variant: string, market: string}> $lines
     * @return array<int, GoodsOfAnAccount> by the key of the line
     */
    public function whoSupplies(array $lines): array
    {
        if ($lines === [] || !DecisionRecords::began()) {
            return [];
        }

        $known = [];
        foreach (collect($lines)->groupBy('provider', preserveKeys: true) as $code => $ofOneCarrier) {
            $provider = $this->registry->identity((string) $code);
            if ($provider === null) {
                continue;
            }
            $matches = $this->supplier->furtherMatchesOf($provider, $ofOneCarrier->all());
            foreach ($ofOneCarrier as $key => $line) {
                $match = $matches[$key] ?? null;
                try {
                    $account = $match === null ? $this->connections->config($provider, $line['market']) : $this->supplier->configOfTheMatch($provider, $match);
                } catch (ProviderUnavailableException) {
                    $account = null;
                }
                if ($account === null && $match === null) {
                    continue;
                }
                $supplier = $match === null || $account === null ? null : $this->supplierOf($account);
                $service = $supplier?->servicesOf([(string) $match->external_id], $account)[(string) $match->external_id] ?? null;
                $known[$key] = new GoodsOfAnAccount(
                    account: $account,
                    isFurther: $match !== null,
                    from: $match === null ? $line['market'] : ($account === null ? null : ProviderStorefrontCountry::ofAccount(country: $account->country, settings: $account->settings())),
                    service: $service,
                    mayBePaidAtTheDoor: $supplier?->mayBePaidAtTheDoor($service) ?? true,
                );
            }
        }

        return $known;
    }

    /** @return bool|null null where nobody wrote anything about it, and the configuration answers */
    public function goesTo(GoodsOfAnAccount $goods, string $destination): ?bool
    {
        if ($goods->account === null) {
            return false;
        }
        $road = $this->standing->ofConfig($goods->account)->road(from: $goods->from, to: $destination, service: $goods->service);

        return $road->isAsBefore ? null : $road->isOpen;
    }

    public function takesCash(GoodsOfAnAccount $goods, string $destination): bool
    {
        return $goods->account !== null && $goods->mayBePaidAtTheDoor && $this->standing->ofConfig($goods->account)->road(from: $goods->from, to: $destination, service: $goods->service)->takesCash;
    }

    /**
     * The one service these items travel by, null where it is not known or they are of several.
     *
     * @param list<string> $externalIds
     */
    public function serviceOf(array $externalIds, ProviderConfig $account): ?string
    {
        $services = array_unique(array_values($this->servicesOf($externalIds, $account)), SORT_REGULAR);

        return count($services) === 1 ? $services[0] : null;
    }

    /** @param list<string> $externalIds @return array<string, string|null> empty for a supplier whose goods all travel alike */
    public function servicesOf(array $externalIds, ProviderConfig $account): array
    {
        return $externalIds === [] ? [] : $this->supplierOf($account)?->servicesOf(array_values(array_unique($externalIds)), $account) ?? [];
    }

    private function supplierOf(ProviderConfig $account): ?NamesTheServiceOfItsGoods
    {
        $adapter = $account->isFurther() ? $this->registry->adapter($account->provider, $account->account()) : null;

        return $adapter instanceof NamesTheServiceOfItsGoods ? $adapter : null;
    }

    /** @return array{0: string|null, 1: string|null} the country it leaves from where its own record says so, and its service */
    private function howItTravels(ProviderFulfillment $shipment, ProviderConfig $account): array
    {
        if ($shipment->loadMissing('items')->items->isNotEmpty()) {
            return [null, $this->serviceOf($shipment->items->pluck('external_product_id')->map(strval(...))->all(), $account)];
        }
        $direct = DirectSchema::ready() ? DirectParcel::where('provider_fulfillment_id', $shipment->id)->first(['origin_country', 'service']) : null;
        if ($direct !== null) {
            return [$direct->origin_country, $direct->service];
        }

        $entrusted = EntrustedSchema::ready() ? EntrustedParcel::ofShipment((int) $shipment->id) : null;
        if ($entrusted !== null) {
            return [null, $entrusted->service->value];
        }

        return [null, CarrierParcelSchema::ready() ? (CarrierParcel::where('provider_fulfillment_id', $shipment->id)->value('service') ?: null) : null];
    }
}
