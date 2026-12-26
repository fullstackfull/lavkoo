<?php

namespace App\Services\DiscountShares;

use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderDiscountShare;
use App\Models\OrderItemCommissionEdit;
use App\Models\VendorLedgerEntry;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the platform and the shop bear of the discounts of an order: written once, when the order is placed, and read by everything that moves its money after.
 *
 * A shop bears no part of a discount on goods it did not sell. A set of products of several shops is a set for the customer only: what came off a line is the
 * line's, and is shared between the platform and the shop of that line. A coupon has no line of its own, so it is laid on the lines by what each comes to, which is
 * how a refund gives it back.
 */
class OrderDiscountShares
{
    public function __construct(
        private readonly DiscountAgreements $agreements,
        private readonly StorefrontCurrency $currencies,
        private readonly OrderStorefrontSnapshot $snapshot,
    ) {
    }

    /** Whether orders are being recorded. An order that has a record is read by it whatever this says. */
    public static function areKept(): bool
    {
        return DiscountAgreements::areKept();
    }

    /**
     * Writes who bears the discounts of an order that has just been saved with its lines, and says on the order who bears its coupon.
     *
     * @param list<array{order_details_id: int, sets: list<array{discount: float, terms: DiscountTerms|null}>}> $lines what the sets took off each line
     */
    public function recordAPlacement(int $orderId, array $lines): void
    {
        if (!self::areKept()) {
            return;
        }

        $order = $this->orderOf(orderId: $orderId);
        $rows = [...$this->ofTheSets(order: $order, lines: $lines), ...$this->ofTheCoupon(order: $order), ...$this->ofTheReferral(order: $order)];
        $this->write(order: $order, rows: $rows);
        $this->sayWhoBearsTheCoupon(order: $order);
    }

    /**
     * The order after an edit, shared by the terms it was placed under. A line keeps the part of each set it still has, and the coupon is laid on the lines again.
     */
    public function recordAnEdit(int $orderId): void
    {
        $ever = Schema::hasTable('order_discount_shares') ? OrderDiscountShare::query()->where('order_id', $orderId)->orderBy('id')->get() : collect();
        if ($ever->isEmpty()) {
            return;
        }

        $before = $ever->whereNull('replaced_at');

        $order = $this->orderOf(orderId: $orderId);
        $rows = [];
        foreach ($before->where('source', DiscountTerms::SET)->groupBy('order_details_id') as $lineId => $shares) {
            $kept = (float) ($order->details->firstWhere('id', $lineId)?->getAttributes()['bundle_discount'] ?? 0);
            $parts = SplitOfADiscount::over(amount: $kept, weights: $shares->pluck('discount', 'id')->all(), decimals: $this->decimalsOf($order));
            foreach ($kept > 0 ? $shares : [] as $share) {
                $rows[] = $this->aRow(lineId: (int) $lineId, source: DiscountTerms::SET, reference: $share->reference, discount: $parts[$share->id], payer: $this->payerOf($share));
            }
        }

        // An edit can leave an order with nothing for its coupon to come off, and the next one can bring the coupon back.
        $ofTheCoupon = $ever->where('source', DiscountTerms::COUPON)->last();
        if ($ofTheCoupon !== null) {
            $rows = [...$rows, ...$this->couponOnTheLines(
                order: $order, reference: $ofTheCoupon->reference, takenOff: $ofTheCoupon->taken_off, payer: $this->payerOf($ofTheCoupon),
            )];
        }

        // An order placed before its referral discount was recorded goes on without the record, and by the rule it was placed under.
        if ($ever->contains('source', DiscountTerms::REFERRAL)) {
            $rows = [...$rows, ...$this->ofTheReferral(order: $order)];
        }

        OrderDiscountShare::query()->whereKey($before->modelKeys())->update(['replaced_at' => now()]);
        $this->write(order: $order, rows: $rows);
        $this->sayWhoBearsTheCoupon(order: $order);
    }

    /** @return Collection<int, OrderDiscountShare> */
    public function inForceOf(int|string $orderId): Collection
    {
        return Schema::hasTable('order_discount_shares')
            ? OrderDiscountShare::query()->inForce()->where('order_id', $orderId)->orderBy('id')->get()
            : collect();
    }

    public function areRecordedOf(int|string $orderId): bool
    {
        return $this->inForceOf(orderId: $orderId)->isNotEmpty();
    }

    /** Whether the order was placed with its referral discount on record, by which a refund takes it back. Without it the discount stays with the shop. */
    public function isTheReferralRecordedOf(int|string $orderId): bool
    {
        return $this->inForceOf(orderId: $orderId)->contains('source', DiscountTerms::REFERRAL);
    }

    /** @return Collection<int, OrderDiscountShare> */
    public function inForceOfTheLine(int|string $orderDetailsId): Collection
    {
        return Schema::hasTable('order_discount_shares')
            ? OrderDiscountShare::query()->inForce()->where('order_details_id', $orderDetailsId)->orderBy('id')->get()
            : collect();
    }

    /**
     * What a line is worth to its shop in the books, before the commission.
     *
     * `sold` is what the customer paid for the goods, which is what the commission is charged on: no discount raises it, whoever bears it. `owed` is what lies
     * between that and the shop's due: what the platform pays the shop of the discounts, less what the shop bears of a free delivery.
     *
     * A referral discount is in neither: the shop is paid for its goods as if there were none, and the commission is charged on that.
     *
     * @return array{sold: float, owed: float}
     */
    public function lineInTheBooks(int|string $orderDetailsId, float $lineAmount): array
    {
        $shares = $this->inForceOfTheLine(orderDetailsId: $orderDetailsId);
        $coupon = $shares->where('source', DiscountTerms::COUPON);
        $sold = max(0.0, $lineAmount - $coupon->where('taken_off', OrderDiscountShare::OFF_THE_GOODS)->sum('discount'));
        $dueToTheShop = $lineAmount + $shares->where('source', DiscountTerms::SET)->sum('platform_amount') - $coupon->sum('shop_amount');

        return ['sold' => $sold, 'owed' => round($dueToTheShop - $sold, 12)];
    }

    /** @return Collection<int, VendorLedgerEntry> what the ledger holds of the platform's discounts on a line, as it was sold and as edits changed it */
    public function onTheLedgerOf(int|string $sellerId, int|string $orderDetailsId): Collection
    {
        $edits = Schema::hasTable('order_item_commission_edits')
            ? OrderItemCommissionEdit::query()->where('order_details_id', $orderDetailsId)->pluck('id')->map(strval(...))
            : collect();

        return VendorLedgerEntry::query()->forSeller($sellerId)
            ->where('entry_type', VendorLedgerEntry::TYPE_DISCOUNT_SHARE)
            ->where(static fn (Builder $entries): Builder => $entries
                ->where(static fn (Builder $sale): Builder => $sale->where(['reference_type' => 'order_details', 'reference_id' => (string) $orderDetailsId]))
                ->orWhere(static fn (Builder $edit): Builder => $edit->where('reference_type', OrderItemCommissionEdit::LEDGER_REFERENCE)->whereIn('reference_id', $edits)))
            ->orderBy('id')
            ->get();
    }

    /**
     * @param list<array{order_details_id: int, sets: list<array{discount: float, terms: DiscountTerms|null}>}> $lines
     * @return list<array<string, mixed>>
     */
    private function ofTheSets(Order $order, array $lines): array
    {
        $rows = [];
        foreach ($lines as $line) {
            foreach ($line['sets'] as $set) {
                if ($set['discount'] <= 0) {
                    continue;
                }
                $rows[] = $this->aRow(
                    lineId: $line['order_details_id'],
                    source: DiscountTerms::SET,
                    reference: $set['terms']?->hash(),
                    discount: $set['discount'],
                    payer: $set['terms'] === null
                        ? WhoPaysNow::thePlatform()
                        : $this->agreements->whoPaysNow(terms: $set['terms'], sellerIs: $order->seller_is, sellerId: $order->seller_id),
                );
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function ofTheCoupon(Order $order): array
    {
        if ((float) $order->discount_amount <= 0 || empty($order->coupon_code)) {
            return [];
        }

        $coupon = Coupon::withoutGlobalScopes()->where('code', $order->coupon_code)->first();
        $payer = $coupon === null
            ? WhoPaysNow::thePlatform()
            : $this->agreements->whoPaysNow(terms: DiscountTerms::ofCoupon($coupon), sellerIs: $order->seller_is, sellerId: $order->seller_id);

        $takenOff = $coupon?->coupon_type === 'free_delivery' ? OrderDiscountShare::OFF_THE_DELIVERY : OrderDiscountShare::OFF_THE_GOODS;

        return $this->couponOnTheLines(order: $order, reference: $order->coupon_code, takenOff: $takenOff, payer: $payer);
    }

    /** @return list<array<string, mixed>> */
    private function couponOnTheLines(Order $order, ?string $reference, string $takenOff, WhoPaysNow $payer): array
    {
        if ((float) $order->discount_amount <= 0) {
            return [];
        }

        $parts = SplitOfADiscount::over(
            amount: (float) $order->discount_amount,
            weights: $order->details->mapWithKeys(static fn (OrderDetail $line): array => [
                $line->id => max(0.0, $line->price * $line->qty - $line->discount + $line->tax),
            ])->all(),
            decimals: $this->decimalsOf($order),
        );

        return array_map(
            fn (int $lineId): array => ['taken_off' => $takenOff]
                + $this->aRow(lineId: $lineId, source: DiscountTerms::COUPON, reference: $reference, discount: $parts[$lineId], payer: $payer),
            array_keys(array_filter($parts, static fn (float $part): bool => $part > 0)),
        );
    }

    /**
     * Laid on the lines by what each comes to without its tax, which is how a refund gives it back.
     *
     * @return list<array<string, mixed>>
     */
    private function ofTheReferral(Order $order): array
    {
        if ((float) $order->refer_and_earn_discount <= 0) {
            return [];
        }

        $parts = SplitOfADiscount::over(
            amount: (float) $order->refer_and_earn_discount,
            weights: $order->details->mapWithKeys(static fn (OrderDetail $line): array => [$line->id => max(0.0, $line->price * $line->qty - $line->discount)])->all(),
            decimals: $this->decimalsOf($order),
        );

        return array_map(
            fn (int $lineId): array => $this->aRow(
                lineId: $lineId, source: DiscountTerms::REFERRAL, reference: null, discount: $parts[$lineId], payer: WhoPaysNow::thePlatform(),
            ),
            array_keys(array_filter($parts, static fn (float $part): bool => $part > 0)),
        );
    }

    /** @return array<string, mixed> */
    private function aRow(int $lineId, string $source, ?string $reference, float $discount, WhoPaysNow $payer): array
    {
        return [
            'order_details_id' => $lineId, 'source' => $source, 'reference' => $reference, 'asked_who_pays' => $payer->asked, 'who_pays' => $payer->whoPays,
            'shop_percent' => $payer->shopPercent, 'agreement_id' => $payer->agreementId, 'discount' => $discount,
        ];
    }

    /**
     * Divides the discounts and saves them. The shop's part is settled once for each discount of the order, over all the lines it stands on.
     *
     * @param list<array<string, mixed>> $rows
     */
    private function write(Order $order, array $rows): void
    {
        $decimals = $this->decimalsOf($order);
        foreach (collect($rows)->groupBy(static fn (array $row): string => $row['source'] . '|' . $row['reference'] . '|' . $row['shop_percent']) as $ofOneDiscount) {
            $shares = SplitOfADiscount::betweenThePlatformAndTheShop(
                discounts: $ofOneDiscount->pluck('discount')->all(),
                shopPercent: $ofOneDiscount[0]['shop_percent'],
                decimals: $decimals,
            );
            foreach ($ofOneDiscount as $position => $row) {
                OrderDiscountShare::query()->create($row + [
                    'order_id' => $order->id,
                    'seller_id' => $order->seller_id,
                    'seller_is' => $order->seller_is,
                    'platform_amount' => $shares[$position]['platform'],
                    'shop_amount' => $shares[$position]['shop'],
                    'currency_code' => $this->snapshot->currencyOfRecord(orderId: $order->id),
                ]);
            }
        }
    }

    /** The order says who bears its coupon as things stood when it was placed, because every screen and report has always asked it there. */
    private function sayWhoBearsTheCoupon(Order $order): void
    {
        $coupon = $this->inForceOf(orderId: $order->id)->firstWhere('source', DiscountTerms::COUPON);
        if ($coupon !== null) {
            DB::table('orders')->where('id', $order->id)->update(['coupon_discount_bearer' => DiscountTerms::BEARER_OF[$coupon->who_pays]]);
        }
    }

    private function payerOf(OrderDiscountShare $share): WhoPaysNow
    {
        return new WhoPaysNow(asked: $share->asked_who_pays, whoPays: $share->who_pays, shopPercent: $share->shop_percent, agreementId: $share->agreement_id);
    }

    private function orderOf(int $orderId): Order
    {
        return Order::withoutGlobalScopes()->with('details')->findOrFail($orderId);
    }

    private function decimalsOf(Order $order): int
    {
        return $this->currencies->decimalsKeptIn($this->snapshot->currencyOfRecord(orderId: $order->id) ?? $this->currencies->purchaseCurrencyCode(
            picked: Currency::find(getWebConfig(name: 'system_default_currency'))?->code,
        ));
    }
}
