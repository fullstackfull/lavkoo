<?php

namespace App\Services\Odoo\Documents\Entries;

/** The accounts an entry may name. Each is chosen in Odoo by an accountant and set by its number. */
final class Accounts
{
    public const CASH_BOX = 'cash_box';

    /** The one cash at the door is booked to while a rider holds it. */
    public const RIDER_CASH = 'rider_cash';

    public const RIDER_COST = 'rider_cost';

    public const OWED_TO_RIDERS = 'owed_to_riders';

    public const RIDER_BANK = 'rider_bank';

    /** The debt to customers that the journal of wallets stands on. */
    public const WALLETS = 'wallets';

    public const MARKETING_COST = 'marketing_cost';

    public const DISCOUNTS_GIVEN = 'discounts_given';

    public const POINTS_OWED = 'points_owed';

    public const ALL = [
        self::CASH_BOX, self::RIDER_CASH, self::RIDER_COST, self::OWED_TO_RIDERS, self::RIDER_BANK, self::WALLETS, self::MARKETING_COST, self::DISCOUNTS_GIVEN, self::POINTS_OWED,
    ];
}
