<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Services\Fulfillment\Decision\Contracts\DescribesAConnector;
use App\Services\Fulfillment\Decision\Data\CarrierBranch;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\Decision\Data\ConnectorDescription;
use App\Services\Fulfillment\Decision\Data\DocumentedOperation;
use App\Services\Fulfillment\Decision\Data\DocumentedRoad;
use App\Services\Fulfillment\Decision\Data\DocumentedRole;
use App\Services\Fulfillment\Decision\Data\Evidence;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;

/** What Flextock writes about itself and what it leaves out. Who delivers is a fact of the contract: Flextock, or the shop with a waybill of its own. */
final class FlextockConnector implements DescribesAConnector
{
    public const CODE = 'flextock';

    private const COUNTRY = 'EG';
    private const READ_ON = '2027-01-01';
    private const PAGES = 'https://help.flextock.com/external-integration/';
    private const START = 'getting-started.md';
    private const PRODUCTS = 'products.md';
    private const ORDERS = 'orders.md';
    private const INVENTORY = 'inventory.md';

    public function describe(): ConnectorDescription
    {
        $service = EntrustedService::Fulfilment;

        return new ConnectorDescription(
            provider: self::CODE,
            branches: [new CarrierBranch(
                code: self::COUNTRY, country: self::COUNTRY, labelKey: 'entrusted_branch_egypt', addresses: ['live' => config('fulfillment.providers.flextock.environments.fulfilment.live')],
                evidence: self::read(self::START), missing: ['entrusted_missing_test_environment'],
            )],
            roles: [
                self::role(CarrierRole::Storage, self::PRODUCTS),
                self::role(CarrierRole::Counting, self::INVENTORY, ['entrusted_missing_held_stock']),
                self::role(CarrierRole::Reserving, self::ORDERS),
                self::role(CarrierRole::Packing, self::ORDERS),
                self::role(CarrierRole::DeliveryInside, self::ORDERS),
                self::role(CarrierRole::CashAtTheDoor, self::ORDERS),
                self::role(CarrierRole::Tracking, self::ORDERS),
                self::role(CarrierRole::Printing, self::ORDERS, ['flextock_missing_code']),
                self::role(CarrierRole::Returning, self::ORDERS, ['flextock_missing_code']),
                self::waitingRole(CarrierRole::Receiving, ['entrusted_missing_announce_goods']),
                self::waitingRole(CarrierRole::Exchanging, ['entrusted_missing_exchange']),
                self::waitingRole(CarrierRole::Pickup, ['entrusted_missing_pickup']),
                self::waitingRole(CarrierRole::ReadingStatements, ['entrusted_missing_statements']),
            ],
            operations: [
                self::operation(CarrierOperation::CheckAccount, self::START, ['flextock_sign_in']),
                self::operation(CarrierOperation::ReadCatalogue, self::PRODUCTS, ['flextock_products']),
                self::operation(CarrierOperation::WriteGoods, self::PRODUCTS, ['flextock_create_products']),
                self::operation(CarrierOperation::ReadStock, self::INVENTORY, ['flextock_stock'], ['entrusted_missing_held_stock']),
                self::operation(CarrierOperation::OrderPreparing, self::ORDERS, ['flextock_create_order', 'flextock_order_status', 'flextock_order_details'], ['flextock_missing_courier_codes', 'flextock_missing_code']),
                self::operation(CarrierOperation::Track, self::ORDERS, ['flextock_order_status', 'flextock_order_details']),
                self::operation(CarrierOperation::CancelParcel, self::ORDERS, ['flextock_cancel_order', 'flextock_order_status', 'flextock_order_details'], ['flextock_missing_code']),
                self::operation(CarrierOperation::BookReturn, self::ORDERS, ['flextock_create_return', 'flextock_order_details'], ['flextock_missing_code']),
                self::operation(CarrierOperation::ReadLabel, self::ORDERS, [], ['flextock_missing_code']),
                // The only change it knows of an order that is made: that its label was printed.
                self::operation(CarrierOperation::ChangeParcel, self::ORDERS, ['flextock_labels'], ['flextock_missing_code']),
                self::waiting(CarrierOperation::ReadPlaces, self::ORDERS, 'flextock_missing_places'),
                self::waiting(CarrierOperation::ReadPrices, self::START, 'entrusted_missing_prices'),
                self::waiting(CarrierOperation::ReadStatements, self::START, 'entrusted_missing_statements'),
                self::waiting(CarrierOperation::ReceiveEvents, self::ORDERS, 'entrusted_missing_notices'),
                self::waiting(CarrierOperation::AnnounceGoods, self::PRODUCTS, 'entrusted_missing_announce_goods'),
                self::waiting(CarrierOperation::AskPickup, self::ORDERS, 'entrusted_missing_pickup'),
                self::waiting(CarrierOperation::BookExchange, self::ORDERS, 'entrusted_missing_exchange'),
            ],
            services: [new CarrierService(code: $service->value, labelKey: $service->labelKey(), preparesAndDelivers: true, takesAWaybillOfAnother: true, evidence: self::read(self::ORDERS))],
            roads: [new DocumentedRoad(branch: self::COUNTRY, from: self::COUNTRY, to: self::COUNTRY, evidence: self::read(self::ORDERS), service: $service->value, cash: true)],
        );
    }

    /** @param list<string> $missing */
    private static function role(CarrierRole $role, string $page, array $missing = []): DocumentedRole
    {
        return new DocumentedRole(role: $role, state: HowFarDocumented::Documented, evidence: self::read($page), missing: $missing);
    }

    /** @param list<string> $missing */
    private static function waitingRole(CarrierRole $role, array $missing): DocumentedRole
    {
        return new DocumentedRole(role: $role, state: HowFarDocumented::WaitsForDocuments, missing: $missing);
    }

    /** @param list<string> $calls @param list<string> $missing */
    private static function operation(CarrierOperation $operation, string $page, array $calls, array $missing = []): DocumentedOperation
    {
        return new DocumentedOperation(operation: $operation, state: HowFarDocumented::Documented, evidence: self::read($page), calls: $calls, missing: $missing);
    }

    private static function waiting(CarrierOperation $operation, string $page, string $missing): DocumentedOperation
    {
        return new DocumentedOperation(operation: $operation, state: HowFarDocumented::WaitsForDocuments, evidence: self::read($page), missing: [$missing]);
    }

    private static function read(string $page): Evidence
    {
        return new Evidence(source: self::PAGES . $page, readOn: self::READ_ON);
    }
}
