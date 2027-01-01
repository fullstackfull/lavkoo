<?php

namespace Tests\Support\Fulfillment;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Services\Fulfillment\Decision\Contracts\DescribesAConnector;
use App\Services\Fulfillment\Decision\Contracts\RefusesAParcel;
use App\Services\Fulfillment\Decision\Contracts\TellsPricesKeptHere;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\CarrierBranch;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\Decision\Data\ConnectorDescription;
use App\Services\Fulfillment\Decision\Data\DocumentedOperation;
use App\Services\Fulfillment\Decision\Data\DocumentedRoad;
use App\Services\Fulfillment\Decision\Data\DocumentedRole;
use App\Services\Fulfillment\Decision\Data\Evidence;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;

/** A company that does everything a test says it does and nothing else, for the tests of accounts, roads and the decision. No real company is described here. */
final class SimulatedConnector implements DescribesAConnector, RefusesAParcel, TellsPricesKeptHere
{
    /** @var array<string, KeptPrice> by the key of the account */
    public array $prices = [];

    /** @var array<string, list<Reason>> by the key of the account */
    public array $refusals = [];

    /** @var list<DocumentedRoad> */
    public array $roads = [];

    /**
     * @param list<CarrierService> $services
     * @param list<CarrierRole> $waiting roles that wait for a document
     * @param list<CarrierRole>|null $roles every one where nobody says
     * @param array<string, list<string>> $calls by the value of an operation
     */
    private function __construct(
        private readonly string $provider,
        private readonly string $country,
        private readonly array $services,
        private readonly array $waiting,
        private readonly ?array $roles,
        private readonly array $calls,
    ) {
    }

    /**
     * Puts it in the place of a company of `config/fulfillment.php`.
     *
     * @param list<CarrierService> $services
     * @param list<CarrierRole> $waiting
     * @param list<CarrierRole>|null $roles
     * @param array<string, list<string>> $calls
     */
    public static function as(string $provider, string $country = 'EG', array $services = [], array $waiting = [], ?array $roles = null, array $calls = []): self
    {
        $connector = new self($provider, $country, $services, $waiting, $roles, $calls);
        app()->instance('simulated.' . $provider, $connector);
        config(["fulfillment.providers.{$provider}.connector" => 'simulated.' . $provider]);

        return $connector;
    }

    public static function readHere(): Evidence
    {
        return new Evidence(source: 'https://carrier.example.test/docs', readOn: '2027-01-01', version: '1');
    }

    public static function addressOf(string $provider, CarrierEnvironment $environment): string
    {
        return "https://{$environment->value}.{$provider}.example.test/v1";
    }

    public function describe(): ConnectorDescription
    {
        $roles = array_map(fn (CarrierRole $role): DocumentedRole => new DocumentedRole(
            role: $role, state: in_array($role, $this->waiting, true) ? HowFarDocumented::WaitsForDocuments : HowFarDocumented::Documented, evidence: self::readHere(),
        ), $this->roles ?? CarrierRole::cases());

        return new ConnectorDescription(
            provider: $this->provider,
            branches: [new CarrierBranch(
                code: $this->country, country: $this->country, labelKey: 'branch',
                addresses: ['test' => self::addressOf($this->provider, CarrierEnvironment::Test), 'live' => self::addressOf($this->provider, CarrierEnvironment::Live)],
            )],
            roles: $roles,
            operations: array_map(fn (CarrierOperation $operation): DocumentedOperation => new DocumentedOperation(
                operation: $operation, state: HowFarDocumented::Documented, evidence: self::readHere(), calls: $this->calls[$operation->value] ?? [],
            ), CarrierOperation::cases()),
            services: $this->services,
            roads: $this->roads,
        );
    }

    public function priceOf(AccountOfACompany $account, ?string $service, ParcelAsked $parcel): ?KeptPrice
    {
        return $this->prices[$account->key()] ?? null;
    }

    public function refusals(AccountOfACompany $account, ?string $service, ParcelAsked $parcel): array
    {
        return $this->refusals[$account->key()] ?? [];
    }
}
