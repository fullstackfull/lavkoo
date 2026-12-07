<?php

namespace App\Services\SalesChannels\Dispatch;

use App\Enums\SalesChannels\DispatchState;
use App\Enums\SalesChannels\ExecutionPolicy;
use App\Models\ChannelOrderDispatch;
use App\Models\ExternalOrderLine;
use App\Models\ExternalOrderMapping;
use App\Services\AuditLogger;
use App\Services\Fulfillment\OrderItemOwnershipSnapshotter;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\Storefront\OneSellingCompanyPerOrder;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCurrency;
use App\Utils\OrderManager;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes the ONE internal order a channel order needs so that the existing Torod Point / M5AZN fulfilment can ship it, and nothing more: the application's order, its lines, who owns each line
 * (through the Fulfillment module's own snapshotter) and the link from the channel order to it, all in one transaction. A crash writes nothing; a second attempt finds the order already made.
 *
 * What it does NOT do: call a provider (the Fulfillment pipeline claims and sends, retries and reconciles), create a customer (the order has none: customer 0, not a guest), touch stock (the lines
 * are marked as not decreased, so cancelling can never restock units that were never taken), or keep the buyer: the recipient is written to `orders.shipping_address_data` only because the
 * provider builders read it there, and BuyerDataPurger removes it again once the provider holds the shipment.
 *
 * It writes only the columns the orders and order_details tables really have, so it follows the platform's table as it is.
 */
class ChannelOrderMaterializer
{
    /** How often a number another order took first is replaced by the next one before the attempt is given up. */
    private const ORDER_NUMBER_ATTEMPTS = 3;

    /** How long one dispatch waits for another to finish handing out its order number. */
    private const NUMBER_LOCK_SECONDS = 15;

    public function __construct(
        private readonly DispatchGate $gate,
        private readonly OrderItemOwnershipSnapshotter $snapshotter,
        private readonly ProviderCurrency $currency,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return int the internal order's id (the one made by an earlier attempt, when there is one)
     * @throws DispatchRefused
     */
    public function materialize(ExternalOrderMapping $mapping, string $provider, ChannelRecipient $recipient, string $claimToken): int
    {
        try {
            return $this->oneAtATime(function () use ($mapping, $provider, $recipient, $claimToken): int {
                for ($attempt = 1; ; $attempt++) {
                    try {
                        return $this->makeOrder($mapping, $provider, $recipient, $claimToken);
                    } catch (UniqueConstraintViolationException $collision) {
                        if ($attempt >= self::ORDER_NUMBER_ATTEMPTS) {
                            throw $collision;
                        }
                    }
                }
            });
        } catch (QueryException) {
            // The message of a database error holds the statement with its values, which here are the buyer's name, phone and street: it must not travel to a log. The attempt is tried again later.
            throw new DispatchRefused('database_error', retryable: true);
        }
    }

    /**
     * The platform hands out order numbers by reading the highest one under a row lock, which holds nothing when two orders are made at the same instant in an empty table, and its own checkout
     * has the same weakness. Orders made here wait for each other on a database-wide lock, so that only a checkout can still take a number first; then the next attempt takes the next one.
     */
    private function oneAtATime(callable $work): int
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return $work();
        }
        if ((int) DB::scalar('SELECT GET_LOCK(?, ?)', ['sales_channels.dispatch.order_number', self::NUMBER_LOCK_SECONDS]) !== 1) {
            throw new DispatchRefused('order_number_busy');
        }

        try {
            return $work();
        } finally {
            DB::scalar('SELECT RELEASE_LOCK(?)', ['sales_channels.dispatch.order_number']);
        }
    }

    private function makeOrder(ExternalOrderMapping $mapping, string $provider, ChannelRecipient $recipient, string $claimToken): int
    {
        return DB::transaction(function () use ($mapping, $provider, $recipient, $claimToken): int {
            $locked = ExternalOrderMapping::whereKey($mapping->id)->lockForUpdate()->firstOrFail();
            $dispatch = ChannelOrderDispatch::where('mapping_id', $locked->id)->lockForUpdate()->firstOrFail();

            if ($locked->order_id !== null) {
                return (int) $locked->order_id;
            }
            if ($dispatch->claim_token !== $claimToken || !$dispatch->claimIsLive()) {
                throw new DispatchRefused('claim_lost');
            }
            $verdict = $this->gate->evaluate($locked);
            if (!$verdict->open() || $verdict->provider !== $provider) {
                throw new DispatchRefused($verdict->blockers[0] ?? 'provider_changed');
            }
            if ($recipient->problems() !== []) {
                throw new DispatchRefused('recipient_incomplete');
            }

            $lines = $locked->lines->filter(static fn (ExternalOrderLine $line): bool => $line->activeQuantity() > 0);
            $products = $this->productsOf($lines);
            // One order may name one country and one selling company (D1-02). A channel order's lines are whatever the channel sold
            // together, which no cart of ours kept apart, so the rule is asked of them before the order row exists. The refusal is the
            // dispatch's own: the attempt is given back with a reason on the row and is not retried, because a channel order that mixes
            // two selling companies will never stop mixing them. The products are the ones the lines are written from, so nothing new is read.
            if (OneSellingCompanyPerOrder::productsSpanMoreThanOne(products: $products)) {
                throw new DispatchRefused('order_mixes_selling_companies');
            }

            $marketAndMoney = $this->marketAndMoneyOf($locked);
            $orderId = $this->insertOrder($locked, $recipient, $marketAndMoney);
            foreach ($lines as $line) {
                $this->insertLine($orderId, $locked, $line, $provider, $products[(int) $line->product_id] ?? null);
            }
            // The lines' own money labels, written by the platform's own writer and from the order's SAVED record, which is why this is here
            // and not in insertLine(): a line asked at the moment it is inserted would find the order it belongs to not yet readable.
            //
            // Asked only when the order above actually recorded a currency, which the array already says. The writer answers nothing for an
            // order that recorded none -- that is its own rule and the website's checkout relies on it -- but reaching it costs three reads
            // to be told so, on every dispatch of a platform that has storefront currencies switched off. The condition is what keeps a
            // Saudi dispatch at the query count ChannelOrderSingleCompanyTest pins.
            if (isset($marketAndMoney['currency_code'])) {
                app(OrderStorefrontSnapshot::class)->stampMoneyRows(table: 'order_details', orderId: $orderId);
            }

            $locked->forceFill(['order_id' => $orderId, 'execution_policy' => ExecutionPolicy::Managed->value, 'provider' => $provider])->save();
            $dispatch->forceFill([
                'state' => DispatchState::Materialized->value, 'provider' => $provider, 'internal_order_id' => $orderId, 'materialized_at' => now(),
                'claim_token' => null, 'claimed_at' => null, 'reason_code' => null, 'next_attempt_at' => null,
                // A new order has its own buyer details and its own clocks: nothing of an earlier, reset one carries over.
                'buyer_data_purged_at' => null, 'accepted_at' => null, 'closed_at' => null,
            ])->save();
            // No order is made without the record that says it was: if the audit trail cannot be written the whole step is undone.
            $this->audit->record(action: 'sales_channel.dispatch_materialized', subject: $locked, context: ['mapping_id' => $locked->id, 'internal_order_id' => $orderId, 'provider' => $provider, 'by' => $dispatch->requested_by, 'trigger' => $dispatch->trigger, 'fields_sent_to_provider' => ['name', 'mobile', 'street', 'city']])
                ?? throw new DispatchRefused('audit_not_written');

            return $orderId;
        }, 3);
    }

    /** @param array<string, string|int> $marketAndMoney the market and money columns {@see marketAndMoneyOf} answered, which may be none */
    private function insertOrder(ExternalOrderMapping $mapping, ChannelRecipient $recipient, array $marketAndMoney): int
    {
        $orderId = (int) OrderManager::generateNewOrderID();
        $total = $this->stored($mapping->order_total);
        $now = now();

        $row = [
            'id' => $orderId,
            'verification_code' => random_int(100000, 999999),
            // No customer record: customer 0 is how the platform's own point-of-sale orders say "walk-in", and a guest has a guest id this order does not have.
            'customer_id' => 0,
            'is_guest' => 0,
            'customer_type' => 'customer',
            'seller_id' => 1,
            'seller_is' => 'admin',
            // Already paid at the channel: never cash on delivery, whatever the provider's collection rules are.
            'payment_status' => 'paid',
            'payment_method' => (string) config('sales_channels.dispatch.payment_method', 'marketplace_prepaid'),
            'order_status' => 'confirmed',
            'transaction_ref' => $mapping->external_order_id,
            'order_group_id' => OrderManager::generateUniqueOrderID(),
            'discount_amount' => 0,
            'order_amount' => $total,
            'init_order_amount' => $total,
            'paid_amount' => $total,
            'total_tax_amount' => $this->stored($mapping->tax_total),
            'tax_model' => $mapping->prices_include_tax === false ? 'exclude' : 'include',
            'shipping_cost' => 0,
            'shipping_address' => 0,
            'shipping_address_data' => json_encode($recipient->shippingAddressData(), JSON_UNESCAPED_UNICODE),
            'billing_address' => 0,
            'order_type' => (string) config('sales_channels.dispatch.order_type', 'default_type'),
            // The channel's own order number: enough to find the order again, and nothing about the buyer.
            'order_note' => 'Channel order ' . $mapping->external_order_id,
            // The moment the buyer ordered, so that the provider's go-live cut-off (orders placed before it are never sent) judges the real order, not the time of this step.
            'created_at' => $mapping->purchased_at ?? $now,
            'updated_at' => $now,
        ];

        DB::table('orders')->insert($this->rowFor('orders', $row + $marketAndMoney));

        return $orderId;
    }

    /**
     * The market a channel order was sold in and the money that market trades in, for the order row: the market of the ACCOUNT the channel
     * order came through (M2-13), and its currency beside it (D1-06).
     *
     * A channel order has no cart of ours, no storefront request and no customer, so the only thing on it that knows a market is the
     * account: a Trendyol storefront code, a noon country, an Amazon marketplace. `ChannelAccountCountry` already answers that question for
     * every screen this module scopes, and this asks it the same way rather than reading the settings again.
     *
     * **An account that names no market is REFUSED** while the stamp is on, and refused rather than stamped with the default storefront:
     * guessing here would put another market's order into Saudi Arabia's inventory and its figures into Saudi Arabia's reports, which is the
     * exact failure the sale rule exists to prevent. The refusal is the dispatch's own and is not retried, like the selling-company one, as
     * an account that names no market will not start naming one by itself.
     *
     * **Dormant.** `gcc.sales_channels.dispatch.stamp_market` ships off and the column is only written where `orders` has it, so a channel
     * order is created exactly as it is today -- no market on the row, nothing refused -- until an operator turns it on.
     *
     * @return array<string, string|int> the market columns to add to the order row, or none at all
     *
     * @throws DispatchRefused
     */
    private function marketAndMoneyOf(ExternalOrderMapping $mapping): array
    {
        if (!(bool) config('gcc.sales_channels.dispatch.stamp_market', false) || !Schema::hasColumn('orders', 'storefront_country')) {
            return [];
        }

        $account = $mapping->account;
        $market = $account === null ? null : app(ChannelAccountCountry::class)->of($account);

        if ($market === null) {
            throw new DispatchRefused('account_names_no_market');
        }

        $market = strtoupper($market);

        return ['storefront_country' => $market] + $this->moneyOf(market: $market);
    }

    /**
     * The money the market trades in, written onto the order beside the market itself.
     *
     * An order that records a market and no money is an order whose own figures nobody can label: every per-order document and every money
     * row of this platform reads `orders.currency_code` and falls back to the platform's settings when it is empty, so a channel order
     * stamped with Kuwait and nothing else would have its dinars printed as riyals. This writes what
     * {@see \App\Services\Storefront\OrderStorefrontSnapshot} writes for an order of our own checkout, from the same reader and in the
     * same shape -- the code, and a rate of one, because the amounts ARE in that currency and were never converted.
     *
     * Empty, and the columns therefore left null, in the cases that reader also answers nothing for: the currency switch off, the money
     * columns not migrated, and a market whose currency is not active or which is the platform's own under a converting currency model.
     * Null is what every reader of these columns treats as "print by the platform's settings as before", so a channel order of such a
     * market is exactly the order it is today.
     *
     * @return array<string, string|int>
     */
    private function moneyOf(string $market): array
    {
        $storefrontCurrency = app(StorefrontCurrency::class);

        if (!$storefrontCurrency->isEnabled() || !Schema::hasColumn('orders', 'currency_code')) {
            return [];
        }

        $currency = $storefrontCurrency->currencyOfSales(country: $market);

        return $currency === null ? [] : ['currency_code' => $currency->code, 'currency_rate' => 1];
    }

    /**
     * The products the given lines name, read once and keyed by id: one query where the lines used to be one query each, and the rows the
     * selling-company rule is asked about are the very rows the lines are written from.
     *
     * @param Collection<int, ExternalOrderLine> $lines
     * @return Collection<int, object>
     */
    private function productsOf(Collection $lines): Collection
    {
        $ids = $lines->pluck('product_id')->unique()->all();

        if ($ids === []) {
            return collect();
        }

        return DB::table('products')->whereIn('id', $ids)->get()
            ->keyBy(static fn (object $product): int => (int) $product->id);
    }

    private function insertLine(int $orderId, ExternalOrderMapping $mapping, ExternalOrderLine $line, string $provider, ?object $productRow): void
    {
        $product = (array) $productRow;
        $product['fulfillment_provider'] = $provider;

        $active = $line->activeQuantity();
        $share = $line->quantity > 0 ? $active / $line->quantity : 1.0;
        $net = $this->stored(((float) $line->line_total - (float) $line->discount_total) * $share);
        $tax = $this->stored((float) $line->tax_total * $share);
        $unitPrice = $this->stored((float) $line->unit_price);
        $taxModel = $mapping->prices_include_tax === false ? 'exclude' : 'include';

        $detailId = DB::table('order_details')->insertGetId($this->rowFor('order_details', [
            'order_id' => $orderId,
            'product_id' => $line->product_id,
            'seller_id' => $product['user_id'] ?? 1,
            'product_details' => json_encode($product, JSON_UNESCAPED_UNICODE),
            'qty' => $active,
            'price' => $unitPrice,
            'tax' => $tax,
            'tax_model' => $taxModel,
            'discount' => 0,
            'discount_type' => 'discount_on_product',
            'variant' => (string) $line->variant_key,
            'variation' => '[]',
            'delivery_status' => 'pending',
            'payment_status' => 'paid',
            // Units that were never taken off the store's stock must never be given back by a cancellation: the column's own default is 1.
            'is_stock_decreased' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $this->snapshotter->capture($orderId, $detailId, $product, (string) $line->variant_key === '' ? null : (string) $line->variant_key, $active, $unitPrice, $net, $tax, $taxModel);
    }

    /** An amount in the channel's currency as the platform stores it, in the platform's own unit. */
    private function stored(float|int|string|null $amount): float
    {
        return round((float) $this->currency->toStored($amount ?? 0), 6);
    }

    /**
     * The row as the platform's table can take it: only the columns it has. A column the table insists on (not null, no default) that this version does not fill refuses the dispatch BEFORE
     * anything is written, with the names, instead of failing half way inside the database; the platform's own table is the platform's to change.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     * @throws DispatchRefused
     */
    private function rowFor(string $table, array $row): array
    {
        $known = array_intersect_key($row, array_flip(Schema::getColumnListing($table)));
        $unfilled = $this->unfilledRequiredColumns($table, $known);
        if ($unfilled !== []) {
            throw new DispatchRefused('orders_table_not_supported:' . implode(',', array_slice($unfilled, 0, 4)));
        }

        return $known;
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string> the columns of the table that need a value and are not in the row
     */
    public function unfilledRequiredColumns(string $table, array $row): array
    {
        return collect(Schema::getColumns($table))
            ->filter(static fn (array $column): bool => !$column['nullable'] && $column['default'] === null && !$column['auto_increment'] && empty($column['generation']) && !array_key_exists($column['name'], $row))
            ->pluck('name')->all();
    }
}
