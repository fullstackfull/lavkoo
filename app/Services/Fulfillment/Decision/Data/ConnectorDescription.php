<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;

final readonly class ConnectorDescription
{
    /**
     * @param list<CarrierBranch> $branches
     * @param list<DocumentedRole> $roles a role that is not here is one the company does not offer
     * @param list<DocumentedOperation> $operations
     * @param list<CarrierService> $services empty: the company sells one thing, and a service is never named
     * @param list<DocumentedRoad> $roads
     * @param list<string> $missing translation keys of what is missing for the whole connector
     */
    public function __construct(
        public string $provider,
        public array $branches,
        public array $roles,
        public array $operations,
        public array $services = [],
        public array $roads = [],
        public array $missing = [],
    ) {
    }

    public function branch(string $code): ?CarrierBranch
    {
        return array_find($this->branches, static fn (CarrierBranch $branch): bool => $branch->code === $code);
    }

    public function service(?string $code): ?CarrierService
    {
        return array_find($this->services, static fn (CarrierService $service): bool => $service->code === $code);
    }

    /** Is this a service of the company? A company without services is asked with none. */
    public function knowsService(?string $code): bool
    {
        return $this->services === [] ? $code === null : $this->service($code) !== null;
    }

    public function role(CarrierRole $role, ?string $service = null): ?DocumentedRole
    {
        return array_find($this->roles, static fn (DocumentedRole $documented): bool => $documented->role === $role && $documented->isFor($service));
    }

    public function operation(CarrierOperation $operation, ?string $service = null): ?DocumentedOperation
    {
        return array_find($this->operations, static fn (DocumentedOperation $documented): bool => $documented->operation === $operation && $documented->isFor($service));
    }

    public function road(string $branch, string $from, string $to, ?string $service = null): ?DocumentedRoad
    {
        $named = array_filter($this->roads, static fn (DocumentedRoad $road): bool => $road->branch === $branch && $road->from === $from && $road->to === $to);

        return array_find($named, static fn (DocumentedRoad $road): bool => $road->service === $service) ?? array_find($named, static fn (DocumentedRoad $road): bool => $road->service === null);
    }
}
