<?php

namespace App\Services\SalesChannels;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Contracts\ChannelConnector;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

/** Finds the connector that speaks to an account's channel, and says honestly what it can do. */
final class ChannelConnectorRegistry
{
    public function __construct(private readonly Container $container)
    {
    }

    public function for(SalesChannelAccount $account): ChannelConnector
    {
        $class = config('sales_channels.connectors.' . $account->channel);
        if (!is_string($class) || !class_exists($class)) {
            throw new RuntimeException("No connector is registered for the channel '{$account->channel}'.");
        }

        return $this->container->make($class);
    }

    /** Whether a connector is registered for this account's channel at all. False for the Odoo ACCOUNTING connection, which is a `sales_channel_accounts` row and not a channel. */
    public function isRegistered(SalesChannelAccount $account): bool
    {
        $class = config('sales_channels.connectors.' . $account->channel);

        return is_string($class) && class_exists($class);
    }

    /**
     * @param class-string $ability one of the Contracts\Reads* / Publishes* / Confirms* interfaces
     *
     * **A channel with no registered connector has no abilities, and answers so rather than throwing** (H2-04, Discovery E12-F23). It used
     * to go straight to `for()`, which throws for a channel nobody registered -- and the Odoo accounting connection IS such a row, kept in
     * `sales_channel_accounts` for its switches, its approvals and its encrypted credentials, with `financial_reconciliation` already held.
     * So the moment somebody ENABLED that row, `channels:sync --due` threw at it and stopped the run for every account with a HIGHER ID:
     * one accounting connection silently ended the synchronisation of every channel account created after it, every five minutes.
     *
     * `able()` still throws, which is the right half to keep: a caller that has decided it needs an ability must fail loudly rather than
     * work on a connector that is not there. This is the question "CAN it", and the four callers of it all want "no" for such a row --
     * `ChannelSyncService` already maps a false here to `not_supported_by_channel`, which is exactly what an Odoo row is.
     */
    public function supports(SalesChannelAccount $account, string $ability): bool
    {
        return $this->isRegistered($account) && $this->for($account) instanceof $ability;
    }

    /**
     * @template T of object
     * @param class-string<T> $ability
     * @return T
     * @throws RuntimeException when the channel's connector does not have the ability
     */
    public function able(SalesChannelAccount $account, string $ability): object
    {
        $connector = $this->for($account);
        if (!$connector instanceof $ability) {
            throw new RuntimeException("The {$account->channel} connector cannot do that: it does not implement " . class_basename($ability) . '.');
        }

        return $connector;
    }
}
