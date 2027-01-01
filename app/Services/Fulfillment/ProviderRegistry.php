<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Contracts\ServesOneAccount;
use App\Services\Fulfillment\Decision\Contracts\DescribesAConnector;
use App\Services\Fulfillment\Decision\Data\ConnectorDescription;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderAccount;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * The set of carriers this installation knows how to talk to. Adding one means adding an entry to `config/fulfillment.php` and an adapter class —
 * routing, dispatch, retries, webhooks and the parent-order summary need no change.
 *
 * That sentence was the intent from the start and was not true until H1-11: `ProviderCode` was a closed enum, so a carrier for the UAE or Kuwait could
 * not exist until a case was added to it, however complete its configuration was. The configuration is the gate now. This class is the only place that
 * resolves a stored code into a carrier, and it answers for the two carriers with an enum case and for any other declared in the configuration alike —
 * `isKnown()` here is the question "does this platform know this carrier", which is NOT the same as `ProviderCode::isKnown()`, the question "is this one
 * of the two we ship".
 *
 * A declared entry needs an `adapter` class to be a carrier at all: an entry without one is configuration somebody started and did not finish, and it is
 * not offered to a router or a dispatcher, because a carrier nothing can talk to would hold every parcel routed to it.
 */
class ProviderRegistry
{
    /** @var array<string, ConnectorDescription|null> */
    private array $descriptions = [];

    public function __construct(private readonly Container $container)
    {
    }

    /**
     * Every carrier a product can be given to, the two with an enum case first and in their declared order after that. A carrier that only takes the
     * shop's own goods to the customer says so in its configuration (`supplies_goods`) and is known by its code without being offered as a source.
     *
     * @return list<ProviderIdentity>
     */
    public function identities(): array
    {
        $identities = ProviderCode::cases();

        foreach (array_keys((array) config('fulfillment.providers', [])) as $code) {
            if (!is_string($code) || ProviderCode::tryFrom($code) !== null) {
                continue;
            }

            $declared = ConfiguredProvider::fromConfig($code);

            if ($declared !== null && $this->adapterClassOf($code) !== null && $this->suppliesGoods($code)) {
                $identities[] = $declared;
            }
        }

        return $identities;
    }

    /** The carrier this code names, or null where this installation knows no such carrier. */
    public function identity(ProviderIdentity|string|null $provider): ?ProviderIdentity
    {
        if ($provider instanceof ProviderIdentity) {
            return $provider;
        }

        if ($provider === null || $provider === '') {
            return null;
        }

        $enum = ProviderCode::tryFrom($provider);

        if ($enum !== null) {
            return $enum;
        }

        return $this->adapterClassOf($provider) === null ? null : ConfiguredProvider::fromConfig($provider);
    }

    /** The carrier whose URL form this is ('torod-point'), or null. */
    public function fromSlug(string $slug): ?ProviderIdentity
    {
        return $this->identity(str_replace('-', '_', $slug));
    }

    /** Whether this installation knows a carrier by this code. The configuration decides, not the enum. */
    public function isKnown(?string $code): bool
    {
        return $this->identity($code) !== null;
    }

    /**
     * The adapter that talks to this carrier: for the account given, and for the platform-wide one where none is.
     *
     * @throws ProviderUnavailableException when the account is a country's own and this carrier's adapter cannot be told whose account to use
     */
    public function adapter(ProviderIdentity|string $provider, ?ProviderAccount $account = null): ProviderAdapter
    {
        $identity = $this->identity($provider);

        if ($identity === null) {
            $given = $provider instanceof ProviderIdentity ? $provider->code() : $provider;

            throw new InvalidArgumentException("Unknown fulfillment provider '{$given}'.");
        }

        $class = $this->adapterClassOf($identity->code());

        if ($class === null) {
            throw new InvalidArgumentException("No adapter configured for provider '{$identity->code()}'.");
        }

        $adapter = $this->container->make($class);

        return match (true) {
            $account === null => $adapter,
            $adapter instanceof ServesOneAccount => $adapter->forAccount($account),
            $account->isPlatformWide() => $adapter,
            default => throw new ProviderUnavailableException(translate('provider_account_not_supported')),
        };
    }

    /** @return array<string, mixed> */
    public function meta(ProviderIdentity|string $provider): array
    {
        $identity = $this->identity($provider);

        return $identity === null ? [] : (array) config('fulfillment.providers.' . $identity->code(), []);
    }

    /**
     * Default non-secret settings, declared statically by the adapter so they can be read without constructing it (the adapter needs the connection
     * manager, which needs these defaults).
     *
     * @return array<string, mixed>
     */
    public function defaultSettings(ProviderIdentity|string $provider): array
    {
        $class = $this->meta($provider)['adapter'] ?? null;

        return is_string($class) && method_exists($class, 'defaultSettings') ? $class::defaultSettings() : [];
    }

    /** What its configuration says of a company, whether or not its connector can talk to it yet: its accounts are set up before the first call. */
    public function declared(string $code): ?ProviderIdentity
    {
        return ProviderCode::tryFrom($code) ?? ConfiguredProvider::fromConfig($code);
    }

    /** What the connector of this company can do and who says so, or null for one that says nothing about itself. */
    public function describe(string $code): ?ConnectorDescription
    {
        return $this->descriptions[$code] ??= $this->connector($code)?->describe();
    }

    /** The class a company's own facts come from, for whoever asks it for the prices kept here or what it does not take. It calls nobody. */
    public function connector(string $code): ?DescribesAConnector
    {
        $named = config('fulfillment.providers.' . $code . '.connector');
        $connector = is_string($named) && (class_exists($named) || $this->container->bound($named)) ? $this->container->make($named) : null;

        return $connector instanceof DescribesAConnector ? $connector : null;
    }

    /** @return list<string> the companies whose connector describes itself */
    public function described(): array
    {
        return array_values(array_filter(array_map('strval', array_keys((array) config('fulfillment.providers', []))), fn (string $code): bool => $this->connector($code) !== null));
    }

    private function suppliesGoods(string $code): bool
    {
        return config('fulfillment.providers.' . $code . '.supplies_goods', true) !== false;
    }

    private function adapterClassOf(string $code): ?string
    {
        $class = config('fulfillment.providers.' . $code . '.adapter');

        return is_string($class) && $class !== '' ? $class : null;
    }
}
