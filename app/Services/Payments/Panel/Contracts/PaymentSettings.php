<?php

namespace App\Services\Payments\Panel\Contracts;

use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Panel\Data\PublishedSettings;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\Data\SettingsRefusal;
use App\Services\Payments\Panel\SettingsMovedOn;

/**
 * The settings in force and the ones before them, as the panel needs them of the part "Engine". The panel keeps drafts and works out differences; what is
 * in force is written here and nowhere else.
 */
interface PaymentSettings
{
    /** False until the tables of the engine and of the panel are laid. */
    public function areThere(): bool;

    /** False while a gateway still runs in this market the way it did before there were these settings: what they say of it waits until it is moved. */
    public function governs(string $gateway, string $market): bool;

    /** Version 0 with nothing in it while nothing was ever published. */
    public function inForce(): PublishedSettings;

    public function version(int $version): ?PublishedSettings;

    /** @return list<PublishedSettings> the newest first, without their content */
    public function history(int $most = 50): array;

    /** Every reason these settings could not be put in force: two accounts that come out alike, a company with no mandate, a currency not contracted. @return list<SettingsRefusal> */
    public function refusalsOf(SettingsContent $content): array;

    /**
     * The same answers as RoutesPayments::decide(), as if these settings were in force. It calls no provider and leaves nothing behind.
     *
     * @param list<PaymentContext> $contexts
     * @return list<RoutingDecision> in the order they were asked
     */
    public function decideEach(SettingsContent $content, array $contexts): array;

    /**
     * What a checkout would show, as ListsWaysToPay::list() answers it: an account that is divided stands there as its ways.
     *
     * @param list<PaymentContext> $contexts
     * @return list<RoutingDecision> in the order they were asked
     */
    public function listEach(SettingsContent $content, array $contexts): array;

    /**
     * Puts them in force in one transaction, checks them again, and forgets what was cached.
     *
     * @throws SettingsMovedOn when `$basedOn` is no longer the version in force
     */
    public function publish(SettingsContent $content, int $basedOn, int $adminId, ?string $words = null): PublishedSettings;
}
