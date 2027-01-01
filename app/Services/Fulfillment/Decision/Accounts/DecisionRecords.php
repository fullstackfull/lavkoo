<?php

namespace App\Services\Fulfillment\Decision\Accounts;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Services\Settings\TablesOfTheShop;

/**
 * Whether this shop ever wrote anything here. A shop that never did is known by its settings, which are in hand already: its database is asked nothing, its
 * old carriers are read as they always were, and no page or answer of it changes.
 */
final readonly class DecisionRecords
{
    public const BEGAN = 'carrier_accounts_began';

    public function __construct(private BusinessSettingRepositoryInterface $settings, private TablesOfTheShop $tables)
    {
    }

    public static function began(): bool
    {
        return (int) getWebConfig(name: self::BEGAN) === 1;
    }

    public function areReady(): bool
    {
        return $this->tables->has('carrier_account_roads') && $this->tables->has('carrier_accounts');
    }

    /** Before the first row and not with it: another process that read the settings in between would hold the old ones for hours. */
    public function begin(): void
    {
        if (!self::began()) {
            $this->settings->updateOrInsert(type: self::BEGAN, value: 1);
        }
    }
}
