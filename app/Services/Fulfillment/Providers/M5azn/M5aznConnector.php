<?php

namespace App\Services\Fulfillment\Providers\M5azn;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\Decision\Contracts\DescribesAConnector;
use App\Services\Fulfillment\Decision\Data\CarrierBranch;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\Decision\Data\ConnectorDescription;
use App\Services\Fulfillment\Decision\Data\DocumentedOperation;
use App\Services\Fulfillment\Decision\Data\DocumentedRoad;
use App\Services\Fulfillment\Decision\Data\DocumentedRole;
use App\Services\Fulfillment\Decision\Data\Evidence;

/**
 * What M5AZN's own documents say it can do. The interface is one document for three branches; the roads are in the agreement of each.
 *
 * Nothing here is open. The agreements could not be read by this platform, so a road names the address the owner's order cites for it, and whether cash is
 * taken on it is left as not said. Oman's agreement is said to hold no table of countries: it has no road here, and OM to OM stands as its missing piece.
 */
final class M5aznConnector implements DescribesAConnector
{
    public const CITED_BY_THE_OWNER = 'cited in the order of the owner, not read by us';

    public function describe(): ConnectorDescription
    {
        return new ConnectorDescription(
            provider: ProviderCode::M5azn->value,
            branches: array_map($this->branch(...), M5aznBranch::cases()),
            roles: $this->roles(),
            operations: $this->operations(),
            services: [
                new CarrierService(code: M5aznSupply::OwnStock->value, labelKey: 'm5azn_service_own_stock', preparesAndDelivers: true, takesAWaybillOfAnother: false, evidence: $this->interface()),
                new CarrierService(code: M5aznSupply::FromAbroad->value, labelKey: 'm5azn_service_chinese_supply', preparesAndDelivers: true, takesAWaybillOfAnother: false, evidence: $this->interface()),
            ],
            roads: array_merge(...array_map($this->roadsOf(...), M5aznBranch::cases())),
            missing: ['m5azn_missing_response_shapes', 'm5azn_missing_repeated_number', 'm5azn_missing_currencies', 'm5azn_missing_settlement', 'm5azn_missing_supply_types'],
        );
    }

    private function branch(M5aznBranch $branch): CarrierBranch
    {
        return new CarrierBranch(
            code: $branch->value,
            country: $branch->value,
            labelKey: 'm5azn_branch_' . strtolower($branch->value),
            addresses: [CarrierEnvironment::Live->value => $branch->server()],
            evidence: $this->interface(),
            missing: array_merge(['m5azn_missing_trial_environment'], $branch->conditionalDestinations() === [] ? [] : ['m5azn_missing_roads_of_oman']),
        );
    }

    /** @return list<DocumentedRole> */
    private function roles(): array
    {
        $documented = [CarrierRole::Supply, CarrierRole::Packing, CarrierRole::DeliveryInside, CarrierRole::DeliveryAbroad, CarrierRole::Tracking];

        return [
            ...array_map(fn (CarrierRole $role): DocumentedRole => new DocumentedRole(role: $role, state: HowFarDocumented::Documented, evidence: $this->interface()), $documented),
            new DocumentedRole(role: CarrierRole::CashAtTheDoor, state: HowFarDocumented::Documented, evidence: $this->interface(), services: [M5aznSupply::OwnStock->value]),
            new DocumentedRole(role: CarrierRole::CashAtTheDoor, state: HowFarDocumented::NotOffered, services: [M5aznSupply::FromAbroad->value]),
            new DocumentedRole(role: CarrierRole::Returning, state: HowFarDocumented::WaitsForDocuments, missing: ['m5azn_missing_cancel_and_return']),
            new DocumentedRole(role: CarrierRole::ReadingStatements, state: HowFarDocumented::WaitsForDocuments, missing: ['m5azn_missing_settlement']),
        ];
    }

    /** @return list<DocumentedOperation> */
    private function operations(): array
    {
        $calls = [
            // The wallet is looked at with the account: it reads one figure and there is no statement behind it.
            [CarrierOperation::CheckAccount, ['login', 'supplier_wallet']],
            [CarrierOperation::ReadCatalogue, ['catalog_list', 'my_products', 'product_details', 'categories']],
            [CarrierOperation::ReadStock, ['qty_changed']],
            [CarrierOperation::Track, ['order_list', 'order_details', 'order_tracking']],
            [CarrierOperation::OrderPreparing, ['create_order']],
        ];
        $waiting = [
            [CarrierOperation::CancelParcel, 'm5azn_missing_cancel_and_return'],
            [CarrierOperation::BookReturn, 'm5azn_missing_cancel_and_return'],
            [CarrierOperation::ReadStatements, 'm5azn_missing_settlement'],
            [CarrierOperation::ReceiveEvents, 'm5azn_missing_events'],
        ];

        return [
            ...array_map(fn (array $one): DocumentedOperation => new DocumentedOperation(operation: $one[0], state: HowFarDocumented::Documented, evidence: $this->interface(), calls: $one[1]), $calls),
            ...array_map(static fn (array $one): DocumentedOperation => new DocumentedOperation(operation: $one[0], state: HowFarDocumented::WaitsForDocuments, missing: [$one[1]]), $waiting),
        ];
    }

    /** @return list<DocumentedRoad> */
    private function roadsOf(M5aznBranch $branch): array
    {
        $terms = new Evidence(source: $branch->terms(), readOn: M5aznBranch::DOCUMENTATION_READ_ON, version: self::CITED_BY_THE_OWNER);

        return array_map(static fn (string $to): DocumentedRoad => new DocumentedRoad(
            branch: $branch->value, from: $branch->value, to: $to, evidence: $terms, conditionKey: 'm5azn_terms_not_read_by_us',
        ), $branch->candidateDestinations());
    }

    private function interface(): Evidence
    {
        return new Evidence(source: M5aznBranch::DOCUMENTATION, readOn: M5aznBranch::DOCUMENTATION_READ_ON, version: M5aznBranch::DOCUMENTATION_VERSION);
    }
}
