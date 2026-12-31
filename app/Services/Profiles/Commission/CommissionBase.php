<?php

namespace App\Services\Profiles\Commission;

use App\Models\Currency;
use App\Models\OrderDiscountShare;
use App\Models\Profile\ProfileCommissionRule;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\OrderDiscountShares;
use App\Services\DiscountShares\SplitOfADiscount;
use App\Services\Storefront\OrderLegalEntitySnapshot;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What was paid for each line of an order as it stands now, taken from the order itself. The delivery is in none of it. */
class CommissionBase
{
    public function __construct(
        private readonly OrderDiscountShares $discounts,
        private readonly OrderStorefrontSnapshot $snapshot,
        private readonly OrderLegalEntitySnapshot $companies,
        private readonly StorefrontCurrency $currencies,
    ) {
    }

    /**
     * @return array{order: object, currency: string, country: ?string, company: int, lines: array<int, object>}|null each line with its `parts`, what it was made of
     */
    public function of(int|string $orderId): ?array
    {
        $order = DB::table('orders')->where('id', $orderId)->first();
        if ($order === null) {
            return null;
        }
        $currency = $this->snapshot->currencyOfRecord(orderId: $orderId) ?? $this->currencies->purchaseCurrencyCode(picked: Currency::find(getWebConfig(name: 'system_default_currency'))?->code);
        $lines = DB::table('order_details')->where('order_id', $orderId)->orderBy('id')->get()->keyBy('id');
        $goods = DB::table('products')->whereIn('id', $lines->pluck('product_id'))->get(['id', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'brand_id'])->keyBy('id');
        $coupon = $this->ofTheCoupon($order, $lines, (string) $currency);
        $invitation = $this->ofTheInvitation($order, $lines, (string) $currency);

        return [
            'order' => $order, 'currency' => (string) $currency, 'country' => $order->{OrderStorefrontSnapshot::COLUMN} ?? null, 'company' => (int) $this->companies->companyOf(orderId: $orderId),
            'lines' => $lines->map(static function (object $line) use ($goods, $coupon, $invitation): object {
                $product = $goods->get($line->product_id);

                return (object) [
                    'id' => (int) $line->id, 'product_id' => (int) $line->product_id, 'qty' => (float) $line->qty, 'brand_id' => (int) $product?->brand_id,
                    'categories' => array_values(array_filter([(int) $product?->sub_sub_category_id, (int) $product?->sub_category_id, (int) $product?->category_id])),
                    'parts' => [
                        'goods' => $line->price * $line->qty, 'discount' => (float) $line->discount, 'tax' => (float) $line->tax, 'included_tax' => (float) ($line->included_tax ?? 0),
                        'coupon' => $coupon[$line->id] ?? 0.0, 'invitation' => $invitation[$line->id] ?? 0.0,
                    ],
                ];
            })->all(),
        ];
    }

    /**
     * What a commission is taken of, as the agreement has it.
     *
     * @param array<string, float> $parts
     * @param array<string, mixed> $terms
     */
    public static function under(array $parts, array $terms): float
    {
        $base = $parts['goods'] - $parts['discount'] - ($terms['less_invitation'] ? $parts['invitation'] : 0);

        return round(max(0.0, match ($terms['base']) {
            ProfileCommissionRule::BEFORE_COUPON => $base - $parts['included_tax'],
            ProfileCommissionRule::WITH_TAX => $base + $parts['tax'] - $parts['coupon'],
            default => $base - $parts['included_tax'] - $parts['coupon'],
        }), 8);
    }

    /** @return array<int, float> what the coupon took off the goods of each line */
    private function ofTheCoupon(object $order, Collection $lines, string $currency): array
    {
        if ((float) $order->discount_amount <= 0 || empty($order->coupon_code)) {
            return [];
        }
        $kept = $this->discounts->inForceOf(orderId: $order->id)->where('source', DiscountTerms::COUPON);
        if ($kept->isNotEmpty()) {
            return self::byLine($kept->where('taken_off', OrderDiscountShare::OFF_THE_GOODS));
        }

        return DB::table('coupons')->where('code', $order->coupon_code)->value('coupon_type') === 'free_delivery' ? [] : $this->laidOn(
            (float) $order->discount_amount, $lines, static fn (object $line): float => max(0.0, $line->price * $line->qty - $line->discount + $line->tax), $currency,
        );
    }

    /** @return array<int, float> */
    private function ofTheInvitation(object $order, Collection $lines, string $currency): array
    {
        if ((float) ($order->refer_and_earn_discount ?? 0) <= 0) {
            return [];
        }
        $kept = $this->discounts->inForceOf(orderId: $order->id)->where('source', DiscountTerms::REFERRAL);

        return $kept->isNotEmpty() ? self::byLine($kept) : $this->laidOn(
            (float) $order->refer_and_earn_discount, $lines, static fn (object $line): float => max(0.0, $line->price * $line->qty - $line->discount), $currency,
        );
    }

    /** An order that says nothing of who bears its discounts has them laid on its lines as the record would have done. */
    private function laidOn(float $amount, Collection $lines, callable $weight, string $currency): array
    {
        return $lines->isEmpty() ? [] : SplitOfADiscount::over(amount: $amount, weights: $lines->map($weight)->all(), decimals: $this->currencies->decimalsKeptIn($currency));
    }

    /** @return array<int, float> */
    private static function byLine(Collection $shares): array
    {
        return $shares->groupBy('order_details_id')->map(static fn (Collection $ofALine): float => (float) $ofALine->sum('discount'))->all();
    }
}
