<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Services\Fulfillment\Decision\Contracts\DescribesAConnector;
use App\Services\Fulfillment\Decision\Data\CarrierBranch;
use App\Services\Fulfillment\Decision\Data\ConnectorDescription;
use App\Services\Fulfillment\Decision\Data\DocumentedOperation;
use App\Services\Fulfillment\Decision\Data\DocumentedRoad;
use App\Services\Fulfillment\Decision\Data\DocumentedRole;
use App\Services\Fulfillment\Decision\Data\Evidence;

/**
 * What mylerz.com says the company does for merchants in Egypt. How any of it is asked for is written on no page, so no role is chosen before a contract
 * proves it and no operation can be opened: the furthest is a rehearsal, which here is a file for a person.
 */
final class MylerzConnector implements DescribesAConnector
{
    private const EGYPT = 'EG';
    private const READ_ON = '2027-01-01';

    /** What the company has to give, by what it is needed for. Each is a word of `mylerz_ask_*`. */
    private const NEEDED = [
        'check_account' => ['test_address', 'way_of_calling', 'sign_in'],
        'read_places' => ['cities'],
        'read_prices' => ['prices', 'services'],
        'book_parcel' => ['fields_of_a_parcel', 'own_reference', 'errors', 'limits'],
        'change_parcel' => ['cancelling'],
        'cancel_parcel' => ['cancelling'],
        'read_label' => ['labels'],
        'ask_pickup' => ['pickup'],
        'cancel_pickup' => ['pickup'],
        'track' => ['events'],
        'receive_events' => ['events', 'proof_of_events'],
        'book_return' => ['returns'],
        'book_exchange' => ['returns'],
        'read_statements' => ['statement_of_collection'],
    ];

    public function describe(): ConnectorDescription
    {
        return new ConnectorDescription(
            provider: MylerzAccount::CODE,
            branches: [new CarrierBranch(code: self::EGYPT, country: self::EGYPT, labelKey: 'carrier_branch_of_egypt', evidence: self::page('contact'), missing: ['mylerz_ask_test_address', 'mylerz_ask_way_of_calling'])],
            roles: self::roles(),
            operations: array_map(static fn (string $operation, array $needed): DocumentedOperation => new DocumentedOperation(
                operation: CarrierOperation::from($operation), state: HowFarDocumented::WaitsForDocuments, missing: self::asks($needed),
            ), array_keys(self::NEEDED), self::NEEDED),
            roads: [new DocumentedRoad(branch: self::EGYPT, from: self::EGYPT, to: self::EGYPT, evidence: self::page('products/delivery'), cash: true)],
            missing: self::asks(MylerzAdapter::TO_ASK),
        );
    }

    /** @return list<DocumentedRole> */
    private static function roles(): array
    {
        $waits = static fn (CarrierRole $role, string $page, string ...$needed): DocumentedRole => new DocumentedRole(
            role: $role, state: HowFarDocumented::WaitsForDocuments, evidence: self::page($page), missing: self::asks(['contract', ...$needed]),
        );

        return [
            $waits(CarrierRole::DeliveryInside, 'products/delivery', 'fields_of_a_parcel'),
            $waits(CarrierRole::Pickup, 'products/delivery', 'pickup'),
            $waits(CarrierRole::Tracking, 'products/delivery', 'events'),
            $waits(CarrierRole::Printing, 'products/delivery', 'labels'),
            $waits(CarrierRole::Returning, 'products/delivery', 'returns'),
            $waits(CarrierRole::Exchanging, 'products/delivery', 'returns'),
            $waits(CarrierRole::CashAtTheDoor, 'products/delivery', 'statement_of_collection'),
            $waits(CarrierRole::ReadingStatements, 'products/delivery', 'statement_of_collection'),
            $waits(CarrierRole::Storage, 'products/supply-chain'),
            $waits(CarrierRole::Receiving, 'products/supply-chain'),
            $waits(CarrierRole::Counting, 'products/supply-chain'),
            $waits(CarrierRole::Packing, 'products/supply-chain'),
        ];
    }

    /** @param list<string> $things @return list<string> */
    private static function asks(array $things): array
    {
        return array_map(static fn (string $thing): string => 'mylerz_ask_' . $thing, $things);
    }

    private static function page(string $path): Evidence
    {
        return new Evidence(source: 'https://mylerz.com/' . $path, readOn: self::READ_ON);
    }
}
