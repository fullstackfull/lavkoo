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
    /** Version 0 with nothing in it while nothing was ever published. */
    public function inForce(): PublishedSettings;

    public function version(int $version): ?PublishedSettings;

    /** @return list<PublishedSettings> the newest first, without their content */
    public function history(int $most = 50): array;

    /** Every reason these settings could not be put in force: two accounts that come out alike, a company with no mandate, a currency not contracted. @return list<SettingsRefusal> */
    public function refusalsOf(SettingsContent $content): array;

    /** The same answer as RoutesPayments::decide(), as if these settings were in force. It calls no provider and writes nothing. */
    public function decideWith(SettingsContent $content, PaymentContext $context): RoutingDecision;

    /**
     * Puts them in force in one transaction, checks them again, and forgets what was cached.
     *
     * @throws SettingsMovedOn when `$basedOn` is no longer the version in force
     */
    public function publish(SettingsContent $content, int $basedOn, int $adminId, ?string $words = null): PublishedSettings;
}
