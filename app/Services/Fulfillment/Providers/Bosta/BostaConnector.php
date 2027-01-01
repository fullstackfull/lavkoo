<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Services\Fulfillment\Decision\Contracts\DescribesAConnector;
use App\Services\Fulfillment\Decision\Contracts\RefusesAParcel;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\CarrierBranch;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\Decision\Data\ConnectorDescription;
use App\Services\Fulfillment\Decision\Data\DocumentedOperation;
use App\Services\Fulfillment\Decision\Data\DocumentedRoad;
use App\Services\Fulfillment\Decision\Data\DocumentedRole;
use App\Services\Fulfillment\Decision\Data\Evidence;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;

/** What Bosta writes about itself and what it leaves out: two services, each with a system, a key and documents of its own. */
final class BostaConnector implements DescribesAConnector, RefusesAParcel
{
    public const CODE = 'bosta';

    private const COUNTRY = 'EG';
    private const READ_ON = '2027-01-01';
    private const API = 'https://docs.bosta.co/api/api.yaml';
    private const API_VERSION = '2.0.0';
    private const HOW_TO = 'https://docs.bosta.co/docs/how-to/';
    private const FULFILMENT = 'https://docs-fulfillment.bosta.co/api-reference/';

    public function describe(): ConnectorDescription
    {
        $shipping = EntrustedService::Shipping;
        $fulfilment = EntrustedService::Fulfilment;
        $api = new Evidence(source: self::API, readOn: self::READ_ON, version: self::API_VERSION);

        return new ConnectorDescription(
            provider: self::CODE,
            branches: [new CarrierBranch(
                code: self::COUNTRY, country: self::COUNTRY, labelKey: 'entrusted_branch_egypt', addresses: ['live' => config('fulfillment.providers.bosta.environments.shipping.live')],
                evidence: $api, missing: ['entrusted_missing_test_environment'],
            )],
            roles: [
                self::role(CarrierRole::DeliveryInside, self::API, [$shipping, $fulfilment]),
                self::role(CarrierRole::Pickup, self::API, [$shipping]),
                self::role(CarrierRole::Tracking, self::API, [$shipping, $fulfilment]),
                self::role(CarrierRole::Printing, self::HOW_TO . 'print-awbs', [$shipping]),
                self::role(CarrierRole::Returning, self::API, [$shipping, $fulfilment]),
                self::role(CarrierRole::Exchanging, self::API, [$shipping, $fulfilment]),
                self::role(CarrierRole::CashAtTheDoor, self::API, [$shipping, $fulfilment]),
                self::role(CarrierRole::Storage, self::FULFILMENT . 'products/list-products/', [$fulfilment]),
                self::role(CarrierRole::Receiving, self::FULFILMENT . 'purchaseorders/create-purchase-order/', [$fulfilment]),
                self::role(CarrierRole::Counting, self::FULFILMENT . 'products/get-product-by-sku/', [$fulfilment], ['entrusted_missing_held_stock']),
                self::role(CarrierRole::Reserving, self::FULFILMENT . 'createorder/', [$fulfilment]),
                self::role(CarrierRole::Packing, self::FULFILMENT . 'createorder/', [$fulfilment]),
                new DocumentedRole(role: CarrierRole::ReadingStatements, state: HowFarDocumented::WaitsForDocuments, missing: ['entrusted_missing_statements']),
            ],
            operations: [
                self::operation(CarrierOperation::CheckAccount, self::API, ['bosta_locations'], $shipping),
                self::operation(CarrierOperation::ReadPlaces, self::API, ['bosta_districts', 'bosta_locations'], $shipping),
                self::operation(CarrierOperation::BookParcel, self::API, ['bosta_create_delivery', 'bosta_find_deliveries', 'bosta_view_delivery'], $shipping, ['entrusted_missing_search_shape', 'entrusted_missing_volumetric']),
                self::operation(CarrierOperation::BookReturn, self::API, ['bosta_create_delivery', 'bosta_find_deliveries'], $shipping),
                self::operation(CarrierOperation::BookExchange, self::API, ['bosta_create_delivery', 'bosta_find_deliveries'], $shipping),
                self::operation(CarrierOperation::Track, self::API, ['bosta_view_delivery', 'bosta_find_deliveries'], $shipping),
                self::operation(CarrierOperation::ReceiveEvents, self::HOW_TO . 'get-delivery-status-via-webhook', ['bosta_view_delivery'], $shipping),
                self::operation(CarrierOperation::CancelParcel, self::API, ['bosta_terminate_delivery', 'bosta_view_delivery', 'bosta_find_deliveries'], $shipping),
                self::operation(CarrierOperation::ReadLabel, self::HOW_TO . 'print-awbs', ['bosta_labels'], $shipping),
                self::operation(CarrierOperation::AskPickup, self::API, ['bosta_ask_pickup', 'bosta_find_pickups'], $shipping, ['bosta_missing_right_of_the_key']),
                self::operation(CarrierOperation::CancelPickup, self::API, ['bosta_delete_pickup', 'bosta_find_pickups'], $shipping, ['bosta_missing_right_of_the_key']),
                self::operation(CarrierOperation::CheckAccount, self::FULFILMENT . 'products/list-products/', ['bosta_products'], $fulfilment),
                self::operation(CarrierOperation::ReadPlaces, self::FULFILMENT . 'get-zones/', ['bosta_zones'], $fulfilment),
                self::operation(CarrierOperation::ReadCatalogue, self::FULFILMENT . 'products/list-products/', ['bosta_products'], $fulfilment),
                self::operation(CarrierOperation::ReadStock, self::FULFILMENT . 'products/get-product-by-sku/', ['bosta_product'], $fulfilment, ['entrusted_missing_held_stock']),
                self::operation(CarrierOperation::WriteGoods, self::FULFILMENT . 'products/create-product/', ['bosta_create_product'], $fulfilment),
                self::operation(CarrierOperation::AnnounceGoods, self::FULFILMENT . 'purchaseorders/create-purchase-order/', [], $fulfilment, ['entrusted_missing_announce_goods']),
                self::operation(CarrierOperation::OrderPreparing, self::FULFILMENT . 'createorder/', ['bosta_create_order', 'bosta_find_orders', 'bosta_view_order'], $fulfilment),
                self::operation(CarrierOperation::Track, self::FULFILMENT . 'createorder/get-order-by-id/', ['bosta_view_order', 'bosta_find_orders'], $fulfilment, ['entrusted_missing_states']),
                self::operation(CarrierOperation::ReceiveEvents, self::FULFILMENT . 'createorder/', ['bosta_view_order'], $fulfilment),
                self::operation(CarrierOperation::CancelParcel, self::FULFILMENT . 'createorder/cancel-order/', ['bosta_cancel_order', 'bosta_view_order', 'bosta_find_orders'], $fulfilment),
                self::operation(CarrierOperation::BookReturn, self::FULFILMENT . 'createorder/create-return-order/', ['bosta_create_return', 'bosta_view_order'], $fulfilment),
                self::operation(CarrierOperation::BookExchange, self::FULFILMENT . 'createorder/create-exchange-order/', ['bosta_create_exchange', 'bosta_view_order'], $fulfilment),
                new DocumentedOperation(operation: CarrierOperation::ReadLabel, state: HowFarDocumented::NotOffered, services: [$fulfilment->value]),
                new DocumentedOperation(operation: CarrierOperation::ReadPrices, state: HowFarDocumented::WaitsForDocuments, evidence: $api, missing: ['entrusted_missing_prices']),
                new DocumentedOperation(operation: CarrierOperation::ReadStatements, state: HowFarDocumented::WaitsForDocuments, evidence: $api, missing: ['entrusted_missing_statements']),
            ],
            services: [
                new CarrierService(code: $shipping->value, labelKey: $shipping->labelKey(), evidence: $api),
                new CarrierService(code: $fulfilment->value, labelKey: $fulfilment->labelKey(), preparesAndDelivers: true, evidence: self::read(self::FULFILMENT . 'createorder/')),
            ],
            roads: [
                new DocumentedRoad(branch: self::COUNTRY, from: self::COUNTRY, to: self::COUNTRY, evidence: $api, service: $shipping->value, cash: true),
                new DocumentedRoad(branch: self::COUNTRY, from: self::COUNTRY, to: self::COUNTRY, evidence: self::read(self::FULFILMENT . 'createorder/'), service: $fulfilment->value, cash: true),
            ],
        );
    }

    public function refusals(AccountOfACompany $account, ?string $service, ParcelAsked $parcel): array
    {
        return (float) $parcel->payment->cash > (float) config('fulfillment.providers.bosta.most_cash') ? [new Reason(key: 'entrusted_cash_is_over_the_limit')] : [];
    }

    /** @param list<EntrustedService> $services @param list<string> $missing */
    private static function role(CarrierRole $role, string $source, array $services, array $missing = []): DocumentedRole
    {
        return new DocumentedRole(role: $role, state: HowFarDocumented::Documented, evidence: self::read($source), services: array_column($services, 'value'), missing: $missing);
    }

    /** @param list<string> $calls @param list<string> $missing */
    private static function operation(CarrierOperation $operation, string $source, array $calls, EntrustedService $service, array $missing = []): DocumentedOperation
    {
        return new DocumentedOperation(operation: $operation, state: HowFarDocumented::Documented, evidence: self::read($source), calls: $calls, services: [$service->value], missing: $missing);
    }

    private static function read(string $source): Evidence
    {
        return new Evidence(source: $source, readOn: self::READ_ON, version: $source === self::API ? self::API_VERSION : null);
    }
}
