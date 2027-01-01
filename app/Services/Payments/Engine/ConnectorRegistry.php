<?php

namespace App\Services\Payments\Engine;

use App\Services\Payments\Engine\Contracts\DescribesGateways;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\PaymentGatewayCatalog;
use LogicException;

/** Reads the two tags once a process. A gateway that has a connector is described by it, whoever else describes it. */
final class ConnectorRegistry implements PaymentConnectors
{
    /** @var array<string, GatewayDescription>|null */
    private ?array $descriptions = null;

    /** @var array<string, PaymentConnector> */
    private array $connectors = [];

    /** @var array<string, string> older spelling => key */
    private array $aliases = PaymentGatewayCatalog::ALIASES;

    /**
     * @param iterable<PaymentConnector> $tagged
     * @param iterable<DescribesGateways> $described
     */
    public function __construct(private readonly iterable $tagged, private readonly iterable $described)
    {
    }

    public function all(): array
    {
        return $this->descriptions ??= $this->read();
    }

    public function describe(string $key): ?GatewayDescription
    {
        $all = $this->all();

        return $all[$key] ?? $all[$this->aliases[$key] ?? ''] ?? null;
    }

    public function connector(string $key): ?PaymentConnector
    {
        $description = $this->describe(key: $key);

        return $description === null ? null : $this->connectors[$description->key] ?? null;
    }

    /** @return array<string, GatewayDescription> */
    private function read(): array
    {
        $found = [];
        foreach ($this->tagged as $connector) {
            $description = $connector->describe();
            if (isset($found[$description->key])) {
                throw new LogicException("Two connectors call themselves [{$description->key}].");
            }
            $found[$description->key] = $description;
            $this->connectors[$description->key] = $connector;
        }
        foreach ($this->described as $source) {
            foreach ($source->gateways() as $description) {
                $found[$description->key] ??= $description;
            }
        }
        foreach ($found as $key => $description) {
            foreach ($description->aliases as $alias) {
                if (isset($found[$alias]) || ($this->aliases[$alias] ?? $key) !== $key) {
                    throw new LogicException("The spelling [{$alias}] means two gateways.");
                }
                $this->aliases[$alias] = $key;
            }
        }

        return $found;
    }
}
