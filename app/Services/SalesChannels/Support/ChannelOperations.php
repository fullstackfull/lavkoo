<?php

namespace App\Services\SalesChannels\Support;

use App\Enums\SalesChannels\ChannelWriteSide;
use App\Enums\SalesChannels\IntegrationCapability as Capability;

/**
 * Every call this module can make to a sales channel, and what it does THERE.
 *
 * The transport (`ChannelHttp`) consults this before anything leaves the host, and it fails closed: an operation that is not listed, or is
 * sent with a method it is not listed for, is refused outright. A developer who adds a call and forgets to register it cannot make it reach a channel,
 * and `ChannelOperationsTest` fails until it is classified.
 *
 *  READ   asks a question; nothing changes at the channel.
 *  AUTH   a sign-in that only returns a token.
 *  WRITE  creates or changes something at the channel: a price, a quantity, a listing, a shipment, a webhook.
 *
 * `capabilities`: the account must have AT LEAST ONE of these switched on for the call to be made.
 * `scopes`: for a WRITE, the approval that must have been given by a person (see ChannelAccountService) for this kind of write.
 * `side`: for a WRITE, whether it finishes an order that was already placed or changes what is offered for sale. A stopped market refuses the
 * second kind only (see ChannelHttp), so every write says which it is: there is no default, `ChannelOperationsTest` refuses a write that does
 * not say it, and until it does a stopped market refuses that write.
 * `retrySafe`: repeating the same request after a timeout or 5xx cannot do harm, so the transport may retry it (reads, and writes that set an
 * absolute value). Everything else is sent once; whether it may be sent again is for the caller to decide from the state it can read.
 * `people`: whether what goes out or comes back may describe a person (an order, a buyer, an address); such logs are redacted strictly.
 * `buyerData`: the call exists to read a buyer's name, phone and address. It is refused unless the buyer-data switch is on AND the account holds the `buyer_data_transfer` approval,
 * which reads otherwise never need.
 */
final class ChannelOperations
{
    public const READ = 'read';
    public const AUTH = 'auth';
    public const WRITE = 'write';

    /** The config file whose `enabled` and `external_writes_enabled` govern an operation. One family per integration that has its own policy. */
    public const SWITCHES_SALES_CHANNELS = 'sales_channels';

    /** Odoo's own, because it is not a sales channel and must not be switched on by one. */
    public const SWITCHES_ODOO = 'odoo';

    public const SCOPE_PRODUCT_WRITES = 'product_writes';
    public const SCOPE_WEBHOOK_MANAGEMENT = 'webhook_management';
    public const SCOPE_NOTIFICATION_MANAGEMENT = 'notification_management';
    /** A master admin's approval to read a buyer's name, phone and address from the channel so that a provider can ship the order. */
    public const SCOPE_BUYER_DATA_TRANSFER = 'buyer_data_transfer';
    /** A master admin's approval to write a journal entry into the accounting system. The only scope that touches somebody's books. */
    public const SCOPE_ACCOUNTING_POSTING = 'accounting_posting';
    /** A master admin's approval that this account may write anything of the shop into Odoo. Apart from the one above: an account approved for draft costs may do nothing more by it. */
    public const SCOPE_ODOO_BUSINESS = 'odoo_business';

    /**
     * A master admin's approval to DECIDE a customer's return at the channel.
     *
     * Its own scope because it is the only write in this module that moves a customer's money without an order behind it:
     * approving a return refunds them, rejecting it refuses them, and neither is a price or a quantity. An account allowed to
     * publish stock has no business deciding returns, and vice versa.
     */
    public const SCOPE_RETURN_DECISIONS = 'return_decisions';

    private const READ_CAPABILITIES = [Capability::ReadOnlySync, Capability::ProductSync, Capability::OrderImport, Capability::FinancialReconciliation];

    /**
     * @var array<string, array{kind: string, methods: list<string>, capabilities: list<Capability>, scopes: list<string>, side?: ChannelWriteSide, retrySafe: bool, people: bool, requiredQuery?: array<string, string>}>
     */
    private static array $registry = [];

    private static bool $loaded = false;

    /** Adds operations to the registry (the connectors' own lists are loaded from `sales_channels.operation_providers` the first time it is read). */
    public static function register(array $operations): void
    {
        foreach ($operations as $name => $entry) {
            // `switches` names the config file whose master and write switches govern this operation. It defaults to
            // `sales_channels` so every existing operation keeps the policy it had, and Odoo's accounting operations name their
            // own -- which is the whole point: turning the channels on must not, by itself, permit a line into somebody's books.
            self::$registry[$name] = $entry + ['scopes' => [], 'retrySafe' => $entry['kind'] !== self::WRITE, 'people' => false, 'buyerData' => false, 'switches' => self::SWITCHES_SALES_CHANNELS];
        }
    }

    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        foreach ((array) config('sales_channels.operation_providers', []) as $provider) {
            if (class_exists($provider)) {
                self::register($provider::operations());
            }
        }
    }

    /**
     * @param list<Capability> $capabilities
     * @param array<string, string> $requiredQuery query values that MUST be present, or the call is refused before anything is sent
     */
    public static function read(array $methods = ['GET'], array $capabilities = self::READ_CAPABILITIES, bool $people = false, array $requiredQuery = [], bool $retrySafe = true, bool $buyerData = false, string $switches = self::SWITCHES_SALES_CHANNELS): array
    {
        return ['kind' => self::READ, 'methods' => $methods, 'capabilities' => $capabilities, 'scopes' => [], 'retrySafe' => $retrySafe, 'people' => $people || $buyerData, 'requiredQuery' => $requiredQuery, 'buyerData' => $buyerData, 'switches' => $switches];
    }

    public static function auth(array $methods = ['POST'], string $switches = self::SWITCHES_SALES_CHANNELS): array
    {
        return ['kind' => self::AUTH, 'methods' => $methods, 'capabilities' => [], 'scopes' => [], 'retrySafe' => true, 'people' => true, 'switches' => $switches];
    }

    /**
     * @param list<Capability> $capabilities
     * @param list<string> $scopes
     * @param ChannelWriteSide $side what the write does there: it finishes an order already placed, or it changes what is offered for sale
     * @param array<string, string> $requiredQuery query values that MUST be present (what keeps a validation preview from being sent as a real change)
     */
    public static function write(
        array $methods,
        array $capabilities,
        array $scopes,
        ChannelWriteSide $side,
        bool $retrySafe = false,
        bool $people = false,
        array $requiredQuery = [],
        string $switches = self::SWITCHES_SALES_CHANNELS,
    ): array {
        return [
            'kind' => self::WRITE, 'methods' => $methods, 'capabilities' => $capabilities, 'scopes' => $scopes, 'side' => $side,
            'retrySafe' => $retrySafe, 'people' => $people, 'requiredQuery' => $requiredQuery, 'switches' => $switches,
        ];
    }

    public static function isRegistered(string $operation): bool
    {
        self::load();

        return isset(self::$registry[$operation]);
    }

    /** One of READ, AUTH or WRITE. An unexpected method on a registered operation is a WRITE. @throws \OutOfBoundsException for an unregistered operation */
    public static function kindOf(string $operation, string $method): string
    {
        $entry = self::entry($operation);

        return in_array(strtoupper($method), $entry['methods'], true) ? $entry['kind'] : self::WRITE;
    }

    public static function methodAllowed(string $operation, string $method): bool
    {
        return in_array(strtoupper($method), self::entry($operation)['methods'], true);
    }

    /** @return list<Capability> */
    public static function capabilities(string $operation): array
    {
        return self::entry($operation)['capabilities'];
    }

    /** @return list<string> */
    public static function scopes(string $operation): array
    {
        return self::entry($operation)['scopes'];
    }

    /** Which side of a market's stop a write is on, or null when it does not say (and for a call that changes nothing). */
    public static function sideOf(string $operation): ?ChannelWriteSide
    {
        return self::entry($operation)['side'] ?? null;
    }

    /** Whether a write serves an order that was already placed. One that does not say so is not taken to: a stopped market then refuses it. */
    public static function finishesAPlacedOrder(string $operation): bool
    {
        return self::sideOf($operation) === ChannelWriteSide::FinishesAPlacedOrder;
    }

    public static function isRetrySafe(string $operation): bool
    {
        return self::entry($operation)['retrySafe'];
    }

    /** @return array<string, string> */
    public static function requiredQuery(string $operation): array
    {
        return self::entry($operation)['requiredQuery'] ?? [];
    }

    public static function describesPeople(string $operation): bool
    {
        return !self::isRegistered($operation) || self::entry($operation)['people'];
    }

    /**
     * The config prefix whose switches govern this operation.
     *
     * An unregistered operation answers the sales-channel family, which is the strictest reading available: it means the caller
     * is refused for being unregistered rather than slipping through on a switch nobody checked.
     */
    public static function switchesOf(string $operation): string
    {
        return self::isRegistered($operation) ? (string) self::entry($operation)['switches'] : self::SWITCHES_SALES_CHANNELS;
    }

    /** Whether the bodies of this call may stand in the log. Where a protocol gives them no names, a name or an address in them cannot be found and masked, so only their size is kept. */
    public static function logsBodies(string $operation): bool
    {
        return !self::isRegistered($operation) || (self::entry($operation)['logsBodies'] ?? true);
    }

    public static function readsBuyerData(string $operation): bool
    {
        return self::isRegistered($operation) && self::entry($operation)['buyerData'];
    }

    /** @return list<string> */
    public static function registered(): array
    {
        self::load();

        return array_keys(self::$registry);
    }

    /** @return list<string> */
    public static function operationsOfKind(string $kind): array
    {
        self::load();

        return array_keys(array_filter(self::$registry, static fn (array $entry): bool => $entry['kind'] === $kind));
    }

    /** For tests: forget everything registered. */
    public static function flush(): void
    {
        self::$registry = [];
        self::$loaded = false;
    }

    /** @return array{kind: string, methods: list<string>, capabilities: list<Capability>, scopes: list<string>, side?: ChannelWriteSide, retrySafe: bool, people: bool, buyerData: bool} */
    private static function entry(string $operation): array
    {
        self::load();

        return self::$registry[$operation] ?? throw new \OutOfBoundsException("Operation '{$operation}' is not registered.");
    }
}
