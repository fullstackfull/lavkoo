<?php

namespace App\Services\Shipping;

use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps on the order what was quoted for customs duty (H1-09), beside what was decided about shipping it (H1-06).
 *
 * Written once and never rewritten, for the reason the shipping decision is: a tariff changes, a rule is written or withdrawn, and an
 * order recomputed a year later would show a figure nobody ever charged. What the customer was told at checkout is what the order must
 * carry, so this records the quote as it was given and leaves it alone afterwards.
 *
 * The tax the customer was shown (h:189) is kept in the same record, under a key of its own and by the same rule: written once, never recomputed.
 *
 * Silent while duty is off and the tax is not named, and silent before its column exists, so the platform as it runs today writes nothing at all.
 */
final class OrderCustomsQuote
{
    private const COLUMN = 'customs_quote';

    private const TAX = 'tax';

    /** @var bool|null whether the column exists; not re-read for every order of a batch */
    private static ?bool $columnReady = null;

    public static function record(int|string|null $orderId): ?CustomsDutyQuote
    {
        if ($orderId === null || !(CustomsDuty::isOn() || CrossBorderTax::isOn()) || !self::columnReady()) {
            return null;
        }

        $order = DB::table('orders')->where('id', $orderId)->first(['id', self::COLUMN]);

        // Written once. An order that already carries a quote keeps the one it was taken under.
        if ($order === null || $order->{self::COLUMN} !== null) {
            return null;
        }

        $source = self::sellingMarketOf($orderId);
        $destination = self::deliveredToOf($orderId);
        $quote = CustomsDuty::isOn() ? CustomsDuty::quoteFor(source: $source, destination: $destination, value: self::goodsValueOf($orderId)) : null;
        $tax = CrossBorderTax::isOn() ? app(CrossBorderTax::class)->quoteFor(source: $source, destination: $destination, productIds: self::productsOf($orderId)) : null;
        $kept = ($quote?->toArray() ?? []) + ($tax === null ? [] : [self::TAX => $tax->toArray()]);

        if ($kept !== []) {
            DB::table('orders')->where('id', $orderId)->update([self::COLUMN => json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }

        return $quote;
    }

    /** What was quoted for an order, or null when it carries no quote -- which is every order taken before this existed. */
    public static function of(int|string|null $orderId): ?CustomsDutyQuote
    {
        $quote = self::keptOn($orderId);

        if (!isset($quote['kind'])) {
            return null;
        }

        return new CustomsDutyQuote(
            kind: (string) $quote['kind'],
            amount: (float) ($quote['amount'] ?? 0),
            payer: isset($quote['payer']) ? (string) $quote['payer'] ?: null : null,
            basis: (float) ($quote['basis'] ?? 0),
            route: isset($quote['route']) ? (string) $quote['route'] ?: null : null,
        );
    }

    /** The tax the customer of an order was shown, or null when it carries none: every order inside one country, and every one taken while the naming was off. */
    public static function taxOf(int|string|null $orderId): ?OrderTaxQuote
    {
        $tax = self::keptOn($orderId)[self::TAX] ?? null;

        return OrderTaxQuote::fromArray(is_array($tax) ? $tax : null);
    }

    /** @return array<string, mixed> */
    private static function keptOn(int|string|null $orderId): array
    {
        if ($orderId === null || !self::columnReady()) {
            return [];
        }

        $stored = DB::table('orders')->where('id', $orderId)->value(self::COLUMN);
        $kept = is_string($stored) ? json_decode($stored, associative: true) : null;

        return is_array($kept) ? $kept : [];
    }

    /** @return list<int|string> */
    private static function productsOf(int|string $orderId): array
    {
        return Schema::hasTable('order_details') ? DB::table('order_details')->where('order_id', $orderId)->distinct()->orderBy('product_id')->pluck('product_id')->all() : [];
    }

    /** Tests build and drop the column inside one process, so what was read once is not remembered. */
    public static function forget(): void
    {
        self::$columnReady = null;
    }

    /**
     * What the goods on this order are worth, which is what a customs officer charges duty on.
     *
     * Not `orders.order_amount`: that carries the shipping and the tax as well, and neither is dutiable -- duty is charged on the thing
     * crossing the border, not on what it cost to get it there or on another country's VAT. So the lines are read and the discount comes
     * off, because what was actually paid for the goods is their value.
     *
     * The checkout quotes the same figure over the basket before payment, so the two agree. A basket holds the discount of one unit and an order line
     * holds the discount of all its units, which is why the two are not written alike.
     */
    private static function goodsValueOf(int|string $orderId): float
    {
        if (!Schema::hasTable('order_details')) {
            return 0.0;
        }

        $lines = DB::table('order_details')->where('order_id', $orderId)->get(['price', 'discount', 'qty']);
        $value = 0.0;

        foreach ($lines as $line) {
            $value += (float) $line->price * (int) $line->qty - (float) $line->discount;
        }

        return round(max($value, 0.0), 3);
    }

    /**
     * The market the order was SOLD in, which is the country the goods leave.
     *
     * {@see DestinationCountry::ofOrder} is that record. Its own name reads the other way round, and for every order this platform has
     * taken the two were the same thing: a customer bought from the storefront of the country they were standing in, so the market was
     * both where the goods were and where they were going. A cross-border order is the first case where they differ, which is why duty
     * asks for them separately -- the market here, the delivery address below -- rather than taking one for the other.
     */
    private static function sellingMarketOf(int|string $orderId): ?string
    {
        return DestinationCountry::ofOrder($orderId) ?? StorefrontResolver::fromConfig()->defaultCountry();
    }

    /** The country the parcel is going to, out of the address copy the order keeps, which is the address as it was that day. */
    private static function deliveredToOf(int|string $orderId): ?string
    {
        $stored = DB::table('orders')->where('id', $orderId)->value('shipping_address_data');
        $address = is_string($stored) ? json_decode($stored, associative: true) : null;

        return is_array($address) && is_string($address['country'] ?? null) ? $address['country'] : null;
    }

    private static function columnReady(): bool
    {
        return self::$columnReady ??= Schema::hasColumn('orders', self::COLUMN);
    }
}
