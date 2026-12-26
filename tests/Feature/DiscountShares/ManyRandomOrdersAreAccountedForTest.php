<?php

namespace Tests\Feature\DiscountShares;

use App\Models\DiscountAgreement;
use App\Services\Checkout\BundleOffers;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Marketplace\ReconciliationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SharesADiscountWithAShop;

/**
 * Baskets of the platform's own goods and of two shops', at random prices, with a set and a coupon that anybody may pay for and any shop may have agreed to,
 * some of them bought by a customer somebody referred, placed through the real checkout, delivered, and given back in part or whole. Every coin of every one of them has to be somewhere.
 */
class ManyRandomOrdersAreAccountedForTest extends ApiAddressTestCase
{
    use SharesADiscountWithAShop;

    private const BASKETS = 16;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfSharedDiscounts();
        $this->openAnotherShop();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, int, int, float}> the storefront, its product, the decimals of its money and how far the two books may stand apart on an order */
    public static function currencies(): iterable
    {
        // A percentage of a price leaves a part of a fils in the total of an order and in the wallet; the ledger keeps whole ones.
        yield 'dinars' => ['KW', self::KUWAITI_PRODUCT, 3, 0.00051];
        // The commission of a riyal order is charged to two decimals and recorded to four for each line.
        yield 'riyals' => ['SA', self::SAUDI_PRODUCT, 2, 0.0051];
    }

    #[DataProvider('currencies')]
    public function test_every_coin_of_every_order_is_accounted_for(string $country, int $like, int $decimals, float $slack): void
    {
        mt_srand(20261226 + $decimals);
        $seen = [];

        for ($basket = 0; $basket < self::BASKETS; $basket++) {
            $products = $this->randomProducts($like, $decimals);
            $set = $this->sellASet(productIds: $products, percent: mt_rand(1, 60), attributes: ['settings' => [
                'product_ids' => implode(',', $products), 'discount' => mt_rand(1, 60), 'who_pays' => $this->oneOf(['platform', 'shop', 'shared']), 'shop_share' => mt_rand(1, 99),
            ]]);
            $coupon = $this->aCouponOfThePlatform($country, $this->oneOf(['inhouse', 'seller', 'shared']), shopShare: mt_rand(100, 9900) / 100, attributes: [
                'seller_id' => $this->oneOf([0, self::TILL_SELLER, self::ANOTHER_SELLER]), 'discount' => mt_rand(1, 40), 'discount_type' => 'percentage', 'max_discount' => 100000,
            ]);
            foreach ([self::TILL_SELLER, self::ANOTHER_SELLER] as $seller) {
                foreach ([BundleOffers::termsOfASection(['settings' => $set->settings]), DiscountTerms::ofCoupon($coupon)] as $terms) {
                    $this->theShopSays($this->oneOf([DiscountAgreement::ACCEPTED, DiscountAgreement::ACCEPTED, DiscountAgreement::REFUSED]), $terms, $seller);
                }
            }

            foreach ($this->sellTogether($country, $products, coupon: $coupon->code, quantity: mt_rand(1, 3), referral: $basket % 3 === 0 ? 0 : 3.7 * $basket) as $seller => $order) {
                $this->assertThePartiesBearTheDiscountsOf($order, $decimals);
                $seen[] = $this->whoPaidFor($order);
                if ($seller !== 0) {
                    $this->followTheOrderToItsEnd($order, $seller, $slack);
                }
            }
            $set->delete();
        }

        $this->assertGreaterThan(5, count(array_unique($seen)), 'the baskets were too much alike to say anything');
        foreach (app(ReconciliationService::class)->run() as $check) {
            $this->assertSame([], $check['discrepancies'], $check['label']);
        }
    }

    /** The parts are the discount, line by line and in all, and a part is a number of whole coins wherever both parties have one. */
    private function assertThePartiesBearTheDiscountsOf(object $order, int $decimals): void
    {
        $shares = $this->sharesInForceOf($order);
        foreach ($shares as $share) {
            $this->assertEqualsWithDelta((float) $share->discount, $share->platform_amount + $share->shop_amount, 1e-9);
            $this->assertGreaterThanOrEqual(0, min($share->platform_amount, $share->shop_amount));
            if ($share->who_pays === 'shared') {
                $this->assertEqualsWithDelta(round($share->shop_amount, $decimals), $share->shop_amount, 1e-9, 'no part of a coin');
            }
            if ($order->seller_is === 'admin') {
                $this->assertEqualsWithDelta(0, $share->shop_amount, 1e-12);
            }
        }

        $this->assertEqualsWithDelta((float) $order->discount_amount, $shares->where('source', 'coupon')->sum('discount'), 1e-9, 'the coupon');
        $this->assertEqualsWithDelta((float) $order->refer_and_earn_discount, $shares->where('source', 'referral')->sum('platform_amount'), 1e-9, 'the referral discount');
        $this->assertEqualsWithDelta(
            (float) DB::table('order_details')->where('order_id', $order->id)->sum('bundle_discount'), $shares->where('source', 'set')->sum('discount'), 1e-9, 'the set',
        );
        foreach ($shares->where('who_pays', 'shared')->groupBy('source') as $source => $ofOne) {
            $exact = $ofOne->sum('discount') * $ofOne->first()->shop_percent / 100;
            $this->assertEqualsWithDelta($exact, $ofOne->sum('shop_amount'), 10 ** -$decimals / 2 + 1e-7, "the shop's part of the {$source} is rounded once");
        }
    }

    private function followTheOrderToItsEnd(object $order, int $seller, float $slack): void
    {
        $before = [$this->earned($seller), $this->onTheLedger($seller)];
        $placed = $this->entriesOf($order);
        $this->deliverTheOrder($order);

        $shares = $this->sharesInForceOf($order);
        $goods = (float) DB::table('order_details')->where('order_id', $order->id)->sum(DB::raw('price * qty - discount'));
        $commission = (float) DB::table('orders')->where('id', $order->id)->value('admin_commission');
        $due = $goods + $shares->where('source', 'set')->sum('platform_amount') - $shares->where('source', 'coupon')->sum('shop_amount') - $commission;
        $this->assertEqualsWithDelta($due, $placed, $slack, 'the ledger holds what the shop is due');
        $this->assertEqualsWithDelta($due, $this->earned($seller) - $before[0], $slack, 'and so does the wallet');
        foreach (['coupon' => 'coupon_discount', 'set' => 'set_discount', 'referral' => 'referral_discount'] as $source => $expense) {
            $paid = DB::table('transactions')->where(['order_id' => $order->id, 'payment_for' => $expense])->pluck('amount', 'paid_by');
            $this->assertEqualsWithDelta(
                [$shares->where('source', $source)->sum('platform_amount'), $shares->where('source', $source)->sum('shop_amount')],
                [(float) ($paid['admin'] ?? 0), (float) ($paid['seller'] ?? 0)], 1e-9, "the expenses of the {$source}",
            );
        }

        $lines = DB::table('order_details')->where('order_id', $order->id)->pluck('id')->shuffle(mt_rand())->all();
        $givenBack = mt_rand(0, 2) === 0 ? array_slice($lines, 0, 1) : $lines;
        foreach ($givenBack as $line) {
            $this->giveBackTheLine($order, $line);
        }
        $returns = DB::table('order_discount_returns')->where('order_id', $order->id)->get();
        foreach ($shares as $share) {
            $ofThis = $returns->where('order_discount_share_id', $share->id);
            $returned = (int) DB::table('order_details')->where('id', $share->order_details_id)->value('refund_request') === 4;
            $this->assertEqualsWithDelta($returned ? (float) $share->platform_amount : 0, $ofThis->sum('platform_amount'), 1e-9);
            $this->assertEqualsWithDelta($returned ? (float) $share->shop_amount : 0, $ofThis->sum('shop_amount'), 1e-9);
        }

        $this->assertEqualsWithDelta($this->entriesOf($order), $this->earned($seller) - $before[0], $slack * (1 + count($givenBack)), 'after the goods came back');
        if (DB::table('order_details')->where('order_id', $order->id)->where('refund_request', '!=', 4)->doesntExist()) {
            $this->assertEqualsWithDelta([0.0, 0.0], [$this->entriesOf($order), $this->earned($seller) - $before[0]], 0.0001, 'nothing is left of a sale given back whole');
        }
    }

    /** @return list<int> one of the platform's own, two of a shop's and one of another's */
    private function randomProducts(int $like, int $decimals): array
    {
        $price = static fn (): float => mt_rand(10 ** $decimals, 90 * 10 ** $decimals) / 10 ** $decimals;

        return [
            $this->aProductOf(null, $like, 500 + $like, $price()),
            $this->aProductOf(self::TILL_SELLER, $like, 600 + $like, $price()),
            $this->aProductOf(self::TILL_SELLER, $like, 700 + $like, $price()),
            $this->aProductOf(self::ANOTHER_SELLER, $like, 800 + $like, $price()),
        ];
    }

    private function sharesInForceOf(object $order): Collection
    {
        return DB::table('order_discount_shares')->where('order_id', $order->id)->whereNull('replaced_at')->get();
    }

    private function whoPaidFor(object $order): string
    {
        return $order->seller_is . ' ' . $this->sharesInForceOf($order)->map(static fn (object $share): string => $share->source . ' ' . $share->who_pays)->unique()->sort()->implode(', ');
    }

    /** What the ledger holds of one order, with what refunds took back of it. */
    private function entriesOf(object $order): float
    {
        $lines = DB::table('order_details')->where('order_id', $order->id)->pluck('id')->map(strval(...));
        $refunds = DB::table('refund_requests')->where('order_id', $order->id)->pluck('id')->map(strval(...));

        return round((float) DB::table('vendor_ledger_entries')
            ->where(static fn ($sale) => $sale->where('reference_type', 'order_details')->whereIn('reference_id', $lines))
            ->orWhere(static fn ($refund) => $refund->where('reference_type', 'refund_order_details')->whereIn('reference_id', $refunds))
            ->sum(DB::raw('credit - debit')), 6);
    }

    /**
     * @template T
     * @param list<T> $of
     * @return T
     */
    private function oneOf(array $of): mixed
    {
        return $of[mt_rand(0, count($of) - 1)];
    }
}
