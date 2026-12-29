<?php

namespace App\Enums;

/**
 * Every way of paying has one colour of the drawings (`--p-chart-N`) on every page, whatever else is drawn beside it.
 * The third is rose, which says that something went back or failed: only money that was returned wears it.
 */
final class SliceOfAWayOfPaying
{
    public const OF = [
        'cash_payment' => 2,
        'digital_payment' => 1,
        'wallet_payment' => 4,
        'offline_payment' => 6,
        'return_amount' => 3,
    ];
}
