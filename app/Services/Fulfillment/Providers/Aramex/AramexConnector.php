<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Services\Fulfillment\Decision\Contracts\DescribesAConnector;
use App\Services\Fulfillment\Decision\Data\CarrierBranch;
use App\Services\Fulfillment\Decision\Data\ConnectorDescription;
use App\Services\Fulfillment\Decision\Data\DocumentedOperation;
use App\Services\Fulfillment\Decision\Data\DocumentedRole;
use App\Services\Fulfillment\Decision\Data\Evidence;

/**
 * What the four contracts Aramex publishes say it can be asked, and what they leave to an agreement.
 *
 * They were read whole (`?singleWsdl`). Aramex's own web pages, the one of Egypt and its developer centre, turn automated reading away, so nothing is taken
 * from them: no list of services, no road and no role of a warehouse.
 */
final class AramexConnector implements DescribesAConnector
{
    public const LIVE = 'https://ws.aramex.net/ShippingAPI.V2';
    public const EGYPT = 'EG';

    private const READ_ON = '2027-01-01';

    public function describe(): ConnectorDescription
    {
        return new ConnectorDescription(
            provider: AramexAccount::CODE,
            branches: [new CarrierBranch(
                code: self::EGYPT, country: self::EGYPT, labelKey: 'carrier_branch_of_egypt', addresses: ['live' => self::LIVE], evidence: self::contract('Shipping'), missing: ['aramex_ask_test_address'],
            )],
            roles: self::roles(),
            operations: self::operations(),
            missing: ['aramex_ask_contract', 'aramex_ask_test_address', 'aramex_ask_codes_of_services', 'aramex_ask_roads', 'aramex_ask_limits'],
        );
    }

    /** @return list<DocumentedRole> */
    private static function roles(): array
    {
        $written = static fn (CarrierRole $role, string $service, array $missing = []): DocumentedRole => new DocumentedRole(role: $role, state: HowFarDocumented::Documented, evidence: self::contract($service), missing: $missing);
        $waits = static fn (CarrierRole $role, string $missing, ?string $service = null): DocumentedRole => new DocumentedRole(
            role: $role, state: HowFarDocumented::WaitsForDocuments, evidence: $service === null ? null : self::contract($service), missing: [$missing],
        );

        return [
            $written(CarrierRole::DeliveryInside, 'Shipping', ['aramex_ask_codes_of_services']),
            $written(CarrierRole::DeliveryAbroad, 'Shipping', ['aramex_ask_codes_of_services', 'aramex_ask_customs']),
            $written(CarrierRole::Pickup, 'Shipping', ['aramex_ask_kinds_of_packages']),
            $written(CarrierRole::Tracking, 'Tracking', ['aramex_ask_codes_of_tracking']),
            $written(CarrierRole::Printing, 'Shipping', ['aramex_ask_number_of_the_label']),
            // The contract can write these two, and under which of its codes is in the agreement alone.
            $waits(CarrierRole::CashAtTheDoor, 'aramex_ask_code_of_cash', 'Shipping'),
            $waits(CarrierRole::Returning, 'aramex_ask_code_of_returns', 'Shipping'),
            $waits(CarrierRole::ReadingStatements, 'aramex_ask_statement_of_collection'),
            $waits(CarrierRole::Exchanging, 'aramex_ask_exchange'),
            // Another contract than that of shipping, whatever a page of an app for stores shows.
            ...array_map(static fn (CarrierRole $role): DocumentedRole => $waits($role, 'aramex_ask_contract_of_a_warehouse'), [
                CarrierRole::Storage, CarrierRole::Receiving, CarrierRole::Counting, CarrierRole::Reserving, CarrierRole::Packing,
            ]),
        ];
    }

    /** @return list<DocumentedOperation> */
    private static function operations(): array
    {
        $written = static fn (CarrierOperation $operation, string $service, array $calls, array $missing = []): DocumentedOperation => new DocumentedOperation(
            operation: $operation, state: HowFarDocumented::Documented, evidence: self::contract($service), calls: array_column($calls, 'value'), missing: $missing,
        );
        $none = static fn (CarrierOperation $operation, HowFarDocumented $state, string $missing): DocumentedOperation => new DocumentedOperation(operation: $operation, state: $state, evidence: self::contract('Shipping'), missing: [$missing]);
        // A booking whose answer was lost is looked for by its number, first among the steps and then by its label.
        $booking = [AramexOperation::ReserveNumber, AramexOperation::CreateShipment, AramexOperation::Track, AramexOperation::PrintLabel];

        return [
            $written(CarrierOperation::CheckAccount, 'Location', [AramexOperation::States]),
            $written(CarrierOperation::ReadPlaces, 'Location', [AramexOperation::States, AramexOperation::Cities, AramexOperation::IsServed], ['aramex_ask_kinds_of_service_at_a_place']),
            $written(CarrierOperation::ReadPrices, 'RateCalculator', [AramexOperation::Rate], ['aramex_ask_how_long_a_price_stands', 'aramex_ask_weight_by_size']),
            $written(CarrierOperation::BookParcel, 'Shipping', $booking, ['aramex_ask_codes_of_services']),
            $written(CarrierOperation::BookReturn, 'Shipping', $booking, ['aramex_ask_code_of_returns']),
            $written(CarrierOperation::ReadLabel, 'Shipping', [AramexOperation::PrintLabel], ['aramex_ask_number_of_the_label']),
            $written(CarrierOperation::AskPickup, 'Shipping', [AramexOperation::CreatePickup, AramexOperation::TrackPickup], ['aramex_ask_kinds_of_packages']),
            $written(CarrierOperation::CancelPickup, 'Shipping', [AramexOperation::CancelPickup]),
            $written(CarrierOperation::Track, 'Tracking', [AramexOperation::Track, AramexOperation::IsDelivered, AramexOperation::TrackPickup], ['aramex_ask_codes_of_tracking']),
            $none(CarrierOperation::CancelParcel, HowFarDocumented::NotOffered, 'aramex_ask_cancelling'),
            $none(CarrierOperation::ChangeParcel, HowFarDocumented::NotOffered, 'aramex_ask_cancelling'),
            $none(CarrierOperation::ReceiveEvents, HowFarDocumented::WaitsForDocuments, 'aramex_ask_notices'),
            $none(CarrierOperation::ReadStatements, HowFarDocumented::WaitsForDocuments, 'aramex_ask_statement_of_collection'),
            $none(CarrierOperation::BookExchange, HowFarDocumented::WaitsForDocuments, 'aramex_ask_exchange'),
        ];
    }

    /** They carry no version and no date of their own; the name of the service is all they say. */
    private static function contract(string $service): Evidence
    {
        return new Evidence(source: self::LIVE . "/{$service}/Service_1_0.svc?singleWsdl", readOn: self::READ_ON, version: 'Service_1_0');
    }
}
