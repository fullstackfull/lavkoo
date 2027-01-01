<?php

namespace App\Services\DirectSupply\Support;

use App\Models\BusinessSetting;
use App\Services\AuditLogger;

/**
 * The switches of the goods that suppliers send, each on its own and every one of them off until the owner turns it on.
 *
 * The first is the ground of the others: with it off the rest are off too, whatever is stored.
 */
final class SupplySwitches
{
    /** Say for each line of a sale where its goods come from, and ask suppliers to send them. */
    public const SOURCES = 'direct_supply_sources';

    /** A parcel that a supplier's own service took on writes the request, its number and its tracking by itself. */
    public const PARCELS = 'direct_supply_from_parcels';

    /** The bills of the suppliers become the cost of the lines they are for. */
    public const BILLS = 'direct_supply_bills';

    /** What is owed to suppliers, what they hold of ours and what they owe back. */
    public const ACCOUNTS = 'direct_supply_accounts';

    /** An agreement may say that Odoo, and not the shop, sends the request to the supplier. */
    public const ODOO_SENDS = 'direct_supply_odoo_sends';

    public const ALL = [self::SOURCES, self::PARCELS, self::BILLS, self::ACCOUNTS, self::ODOO_SENDS];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public static function isOn(string $switch): bool
    {
        return self::stored($switch) && ($switch === self::SOURCES || self::stored(self::SOURCES));
    }

    /** Whether anything of this can stand in the books at all. A line that was given to a supplier stays theirs after the switch is turned off. */
    public static function wasEverOn(): bool
    {
        return getWebConfig(name: self::SOURCES) !== null;
    }

    /** @param array<string, bool> $wanted */
    public function save(array $wanted): void
    {
        $before = [];
        $after = [];
        foreach (array_intersect_key($wanted, array_flip(self::ALL)) as $switch => $isOn) {
            if (self::stored($switch) === $isOn) {
                continue;
            }
            $before[$switch] = !$isOn;
            $after[$switch] = $isOn;
            BusinessSetting::updateOrCreate(['type' => $switch], ['value' => $isOn ? '1' : '0']);
        }
        if ($after !== []) {
            clearWebConfigCacheKeys();
            $this->audit->record(action: 'direct_supply.switches_changed', before: $before, after: $after);
        }
    }

    private static function stored(string $switch): bool
    {
        return filter_var(getWebConfig(name: $switch), FILTER_VALIDATE_BOOLEAN);
    }
}
