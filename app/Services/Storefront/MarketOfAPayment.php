<?php

namespace App\Services\Storefront;

use App\Models\PaymentRequest;
use App\Services\Payments\PaymentAccountBinding;
use Illuminate\Support\Facades\Schema;

/**
 * The market a payment belongs to, read from what the payment itself recorded when it started, and written on the row as a column.
 *
 * `additional_data` keeps being the record a gateway's return is served by ({@see PaymentStorefront}); the column says the same thing where
 * a report and a backfill can reach it. It is written by the model and not by the trait that starts a payment, because the installer puts
 * its own copy of that trait in place when the gateways add-on is removed, and because this way there is one writer whoever creates the row.
 *
 * A payment made in no storefront names none, and is left naming none.
 */
final class MarketOfAPayment
{
    public const COLUMN = 'storefront_country';

    /** Says on a payment about to be created which market it is of; nothing before the column exists, and nothing over a market already named. */
    public static function stamp(PaymentRequest $payment): void
    {
        $market = $payment->getAttribute(self::COLUMN) === null ? self::namedIn($payment->getAttribute('additional_data')) : null;

        if ($market !== null && Schema::connection($payment->getConnectionName())->hasColumn($payment->getTable(), self::COLUMN)) {
            $payment->setAttribute(self::COLUMN, $market);
        }
    }

    /** The market the recorded data names: its storefront, else the market of the company account it was started through. */
    public static function namedIn(mixed $additionalData): ?string
    {
        foreach (self::whatItSays($additionalData) as $said) {
            if (is_string($said) && preg_match('/^[A-Z]{2}$/', strtoupper(trim($said))) === 1) {
                return strtoupper(trim($said));
            }
        }

        return null;
    }

    /** Whether the recorded data says something about a market, readable or not: a payment that says something is never given a default. */
    public static function saysSomethingIn(mixed $additionalData): bool
    {
        return array_filter(self::whatItSays($additionalData), static fn (mixed $said): bool => $said !== null && $said !== '') !== [];
    }

    /** The order a payment for what an edited order still owed was started for, or null for every other payment. */
    public static function orderNamedIn(mixed $additionalData): ?int
    {
        $order = self::decoded($additionalData)['order_id'] ?? null;

        return is_numeric($order) && (int) $order > 0 ? (int) $order : null;
    }

    /** @return list<mixed> */
    private static function whatItSays(mixed $additionalData): array
    {
        $data = self::decoded($additionalData);
        $account = $data[PaymentAccountBinding::KEY] ?? null;

        return [$data[PaymentStorefront::KEY] ?? null, is_array($account) ? ($account['market'] ?? null) : null];
    }

    /** @return array<string, mixed> */
    private static function decoded(mixed $additionalData): array
    {
        $data = is_string($additionalData) ? json_decode($additionalData, true) : $additionalData;

        return is_array($data) ? $data : [];
    }
}
