<?php

namespace App\Services\Refund;

use App\Enums\LedgerActor;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Services\AuditLogger;
use App\Services\Fulfillment\OrderItemOwnershipSnapshotter;
use App\Services\Marketplace\InventoryService;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\Platform\Policy;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;

/**
 * Another one in the place of the money: the customer names the shade or size they want instead, and an accepted request becomes an order of its own.
 *
 * No money moves in an exchange. The order that goes out has the goods and the address of the first one and costs nothing, so it earns no commission, no points and no
 * credit, and only what costs no more than the piece that comes back can be chosen. The piece that comes back travels on the return that the approval opened, as every
 * other does. A shop that would rather give the money back still can, and then no second parcel is sent.
 */
final class ExchangeOfAReturn
{
    /** The name of the switch on the page of operating rules. */
    public const RULE = 'sent_back_for_another_one';

    /** What `refund_requests.wanted` holds. */
    public const ANOTHER_ONE = 'exchange';

    public const THE_MONEY = 'refund';

    /** What the second order says it was paid with. */
    public const PAID_WITH = 'exchange';

    private const APPROVED = 'approved';

    private const DONE = 'refunded';

    private const DONE_ON_THE_LINE = 4;

    private const ZERO_ON_THE_ORDER = [
        'order_amount', 'init_order_amount', 'edit_due_amount', 'edit_return_amount', 'total_tax_amount', 'paid_amount', 'bring_change_amount', 'admin_commission',
        'discount_amount', 'shipping_cost', 'is_shipping_free', 'extra_discount', 'refer_and_earn_discount', 'deliveryman_charge', 'included_tax_amount', 'edited_status', 'checked',
        'verification_status',
    ];

    private const EMPTY_ON_THE_ORDER = [
        'transaction_ref', 'payment_by', 'payment_note', 'cause', 'discount_type', 'coupon_code', 'delivery_man_id', 'deliveryman_assigned_at', 'expected_delivery_date',
        'extra_discount_type', 'free_delivery_bearer', 'delivery_type', 'delivery_service_name', 'third_party_delivery_tracking_id', 'shipping_decision', 'customs_quote',
    ];

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly OrderItemOwnershipSnapshotter $ownership,
        private readonly AuditLogger $audit,
        private readonly RefundsAtTheDesk $throughTheEngine,
    ) {
    }

    public static function isOffered(): bool
    {
        return (bool) app(Policy::class)->get(self::RULE);
    }

    /**
     * What may be chosen in the place of a piece of this line: the kinds of the same product that are on the shelf and cost no more. A digital product and one that
     * another company sends are not exchanged.
     *
     * @return list<array{variant: ?string, label: string, left: int}>
     */
    public function choicesFor(OrderDetail $line): array
    {
        $product = self::isOffered() ? Product::query()->withoutGlobalScopes()->find($line->product_id) : null;
        if ($product === null || (int) $product->status !== 1 || $product->product_type !== 'physical' || !empty($product->fulfillment_provider)) {
            return [];
        }

        $kinds = array_values(json_decode((string) $product->variation, true) ?: []);
        if ($kinds === []) {
            return $product->current_stock > 0 ? [['variant' => null, 'label' => (string) $product->name, 'left' => (int) $product->current_stock]] : [];
        }

        $itsOwn = collect($kinds)->firstWhere('type', $line->variant);
        $most = (float) ($itsOwn['price'] ?? $line->price);

        return collect($kinds)
            ->filter(static fn (array $kind): bool => (int) ($kind['qty'] ?? 0) > 0 && (float) $kind['price'] <= $most)
            ->map(static fn (array $kind): array => ['variant' => (string) $kind['type'], 'label' => str_replace('-', ' ', (string) $kind['type']), 'left' => (int) $kind['qty']])
            ->values()->all();
    }

    public function mayBeChosen(OrderDetail $line, ?string $variant, int $quantity): bool
    {
        return collect($this->choicesFor($line))->contains(static fn (array $choice): bool => (string) $choice['variant'] === (string) $variant && $choice['left'] >= $quantity);
    }

    /** Whether the other one still has to be sent for this request. */
    public static function waitsFor(RefundRequest $refund): bool
    {
        return $refund->wanted === self::ANOTHER_ONE && $refund->status === self::APPROVED && $refund->exchange_order_id === null;
    }

    /** The customer gets the money or another one, and not both. */
    private function moneyIsOnItsWay(RefundRequest $refund): bool
    {
        return $this->throughTheEngine->isOnItsWay(
            what: GivenBack::byTheDesk(refundRequestId: $refund->id),
            order: Order::withoutGlobalScopes()->find($refund->order_id),
        )();
    }

    /**
     * Writes the order of the other one and closes the request with it. Null when somebody did already, or gave the money back.
     *
     * @throws InsufficientStockException when the kind that was chosen has been sold since
     */
    public function send(RefundRequest $refund, LedgerActor $by, int|string|null $byId): ?Order
    {
        $orderId = OrderManager::writeOrderRetryingOnDuplicateId(function () use ($refund, $by, $byId): ?int {
            DB::table('refund_requests')->where('id', $refund->id)->lockForUpdate()->value('id');
            $held = RefundRequest::query()->withoutGlobalScopes()->find($refund->id);
            if ($held === null || !self::waitsFor($held) || $this->moneyIsOnItsWay(refund: $held)) {
                return null;
            }

            $line = DB::table('order_details')->where('id', $held->order_details_id)->first();
            $first = DB::table('orders')->where('id', $held->order_id)->first();
            $quantity = (int) ($held->quantity ?? $line->qty);
            $orderId = (int) OrderManager::generateNewOrderID();

            $this->inventory->lockProductsForSale([$line->product_id]);
            $this->inventory->takeForSale(productId: $line->product_id, quantity: $quantity, variant: $held->wanted_variant, referenceType: 'order', referenceId: $orderId);
            DB::table('orders')->insert($this->theOrder(id: $orderId, first: (array) $first, comesFrom: (int) $held->order_id));
            $this->writeTheLine(orderId: $orderId, line: (array) $line, variant: $held->wanted_variant, quantity: $quantity);
            app(OrderStorefrontSnapshot::class)->record(orderId: $orderId);
            OrderManager::add_order_status_history($orderId, $first->customer_id, 'confirmed', $by->value);

            DB::table('refund_requests')->where('id', $held->id)->update([
                'status' => self::DONE, 'amount' => 0, 'exchange_order_id' => $orderId, 'change_by' => $by->value, 'updated_at' => now(),
            ]);
            DB::table('order_details')->where('id', $held->order_details_id)->update(['refund_request' => self::DONE_ON_THE_LINE, 'updated_at' => now()]);
            DB::table('refund_statuses')->insert([
                'refund_request_id' => $held->id, 'change_by' => $by->value, 'change_by_id' => $byId, 'status' => self::DONE,
                'message' => translate('another_one_was_sent_with_order') . ' ' . $orderId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record(
                action: 'order.exchange_sent',
                subject: ['type' => 'refund_request', 'id' => $held->id],
                context: ['order_id' => $held->order_id, 'exchange_order_id' => $orderId, 'quantity' => $quantity, 'variant' => $held->wanted_variant],
                country: $first->storefront_country ?? null,
            );

            return $orderId;
        });

        return $orderId === null ? null : Order::query()->withoutGlobalScopes()->find($orderId);
    }

    /**
     * @param array<string, mixed> $first
     * @return array<string, mixed>
     */
    private function theOrder(int $id, array $first, int $comesFrom): array
    {
        $there = static fn (array $values): array => array_intersect_key($values, $first);

        return $there([
            'id' => $id, 'order_status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => self::PAID_WITH, 'order_group_id' => 'exchange-' . $id,
            'order_note' => translate('sent_in_the_place_of_goods_of_order') . ' ' . $comesFrom, 'verification_code' => (string) random_int(100000, 999999),
            'created_at' => now(), 'updated_at' => now(),
        ] + array_fill_keys(self::ZERO_ON_THE_ORDER, 0) + array_fill_keys(self::EMPTY_ON_THE_ORDER, null)) + $first;
    }

    /** @param array<string, mixed> $line */
    private function writeTheLine(int $orderId, array $line, ?string $variant, int $quantity): void
    {
        $values = array_intersect_key([
            'order_id' => $orderId, 'qty' => $quantity, 'price' => 0, 'tax' => 0, 'discount' => 0, 'included_tax' => 0, 'bundle_discount' => null, 'discount_type' => null,
            'delivery_status' => 'confirmed', 'payment_status' => 'paid', 'variant' => $variant, 'variation' => $this->variationOf(line: $line, variant: $variant), 'is_stock_decreased' => 1,
            'refund_request' => 0, 'refund_started_at' => null, 'digital_file_after_sell' => null, 'created_at' => now(), 'updated_at' => now(),
        ], $line) + $line;
        unset($values['id']);
        $lineId = DB::table('order_details')->insertGetId($values);

        $this->ownership->capture(
            orderId: $orderId,
            orderDetailId: $lineId,
            product: json_decode((string) $line['product_details'], true) ?: [],
            variant: $variant,
            quantity: $quantity,
            unitPrice: 0.0,
            netAmount: 0.0,
            lineTax: 0.0,
            taxModel: (string) ($line['tax_model'] ?? 'exclude'),
        );
    }

    /**
     * The words of the kind under the names the line already uses for them, where the two have as many parts.
     *
     * @param array<string, mixed> $line
     */
    private function variationOf(array $line, ?string $variant): string
    {
        $names = array_keys(json_decode((string) ($line['variation'] ?? ''), true) ?: []);
        $parts = $variant === null || $variant === '' ? [] : explode('-', $variant);

        return json_encode($names !== [] && count($names) === count($parts) ? array_combine($names, $parts) : ($parts === [] ? [] : ['Variant' => $variant]));
    }
}
