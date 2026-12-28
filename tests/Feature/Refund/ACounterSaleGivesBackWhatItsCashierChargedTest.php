<?php

namespace Tests\Feature\Refund;

use App\Models\Seller;
use App\Models\User;
use App\Utils\OrderManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/**
 * What the cashier took off a sale is not given back with its goods: each line carries its share, and the lines together give back what was paid, to the coin
 * of the sale's own money.
 */
class ACounterSaleGivesBackWhatItsCashierChargedTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    private const SALE = 700;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->addASecondKuwaitiProduct();
        if (!Schema::hasTable('pos_sale_idempotency_keys')) {
            (require database_path('migrations/2026_11_23_110000_create_pos_sale_idempotency_keys_table.php'))->up();
        }
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        $this->customer = $this->makeCustomer();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{string, list<array{float, int, float, float}>, float, float, string, float, list<float>}> each line is price, units, discount and tax */
    public static function sales(): array
    {
        return [
            'three equal lines in dinars' => ['KWD', [[3.335, 1, 0, 0], [3.335, 1, 0, 0], [3.335, 1, 0, 0]], 0, 0.004, 'amount', 10.001, [3.334, 3.333, 3.334]],
            'three equal lines in riyals' => ['SAR', [[33.33, 1, 0, 0], [33.33, 1, 0, 0], [33.33, 1, 0, 0]], 0, 9.99, 'amount', 90.0, [30.0, 30.0, 30.0]],
            'a percentage, a coupon and tax' => ['SAR', [[40, 2, 5, 11.25], [19.99, 1, 0, 3]], 5, 12.5, 'percent', 92.99, [73.42, 19.57]],
            'one line' => ['KWD', [[12.345, 2, 0, 0]], 0, 0.345, 'amount', 24.345, [24.345]],
            'a line that was given away' => ['KWD', [[5, 1, 5, 0], [4, 1, 0, 0]], 0, 1, 'amount', 3.0, [0.0, 3.0]],
            'nothing left to pay' => ['KWD', [[5, 1, 0, 0], [4, 1, 0, 0]], 0, 9, 'amount', 0.0, [0.0, 0.0]],
        ];
    }

    /**
     * @param list<array{float, int, float, float}> $lines
     * @param list<float> $givenBack
     */
    #[DataProvider('sales')]
    public function test_the_lines_of_a_sale_give_back_what_was_paid_for_it(
        string $currency, array $lines, float $coupon, float $takenOff, string $type, float $paid, array $givenBack,
    ): void {
        $this->insertOrder(self::SALE, [
            'order_type' => 'POS', 'seller_is' => 'seller', 'seller_id' => self::TILL_SELLER, 'currency_code' => $currency, 'order_amount' => $paid,
            'discount_amount' => $coupon, 'extra_discount' => $takenOff, 'extra_discount_type' => $type,
        ]);
        foreach ($lines as [$price, $quantity, $discount, $tax]) {
            DB::table('order_details')->insert([
                'order_id' => self::SALE, 'product_id' => self::KUWAITI_PRODUCT, 'seller_id' => self::TILL_SELLER, 'qty' => $quantity, 'price' => $price,
                'discount' => $discount, 'tax' => $tax, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $refunds = DB::table('order_details')->where('order_id', self::SALE)->orderBy('id')->pluck('id')
            ->map(static fn (int $line): array => OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $line));

        $amounts = $refunds->pluck('total_refundable_amount')->map(static fn (float $amount): float => round($amount, 6) + 0.0);
        $this->assertSame($givenBack, $amounts->all());
        $this->assertSame($paid, round($amounts->sum(), 6));
        foreach ($refunds as $refund) {
            $this->assertEqualsWithDelta(
                $refund['sub_total'] - $refund['coupon_discount'] - $refund['referral_discount'] - $refund['cashier_discount'], $refund['total_refundable_amount'], 0.0000001,
            );
        }
    }

    /** The column is an amount of the till's alone: an order of the website is given back as it always was, whatever stands in it. */
    public function test_an_order_no_cashier_rang_up_is_given_back_as_before(): void
    {
        $this->insertOrder(self::SALE, ['order_type' => 'default_type', 'currency_code' => 'SAR', 'order_amount' => 100, 'extra_discount' => 10, 'extra_discount_type' => 'amount']);
        $line = DB::table('order_details')->insertGetId(['order_id' => self::SALE, 'qty' => 1, 'price' => 100, 'discount' => 0, 'tax' => 0, 'created_at' => now()]);

        $refund = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $line);

        $this->assertEquals([0.0, 100.0], [$refund['cashier_discount'], $refund['total_refundable_amount']]);
    }

    /** Rung up in the seller's app: two lines of 8.000 and 4.000 dinars less 1.500, the first asked back by the customer. */
    public function test_the_request_both_panels_and_the_seller_app_say_the_same_of_one_line(): void
    {
        $order = $this->soldInTheSellersApp();
        $refund = $this->fileRefundOn($order, $this->customer);

        $this->assertSame(7.0, round((float) $refund->amount, 6));
        foreach (['v2', 'v3'] as $version) {
            $answer = $this->sellersAnswer($version, $refund);
            $this->assertEquals([1.0, 7.0], [$answer['cashier_discount'], $answer['refund_amount']], $version);
            $this->assertSame([(int) $refund->id], array_column($answer['refund_request'], 'id'), $version);
        }

        $admins = $this->captureRender(
            'admin-views.refund.details',
            fn () => $this->openTheAdminPanel()->get(route('admin.refund-section.refund.details', ['id' => $refund->id]))->assertOk(),
        );
        $vendors = $this->captureRender(
            'vendor-views.refund.details',
            fn () => $this->openTheVendorPanel()->get(route('vendor.refund.details', ['id' => $refund->id]))->assertOk(),
        );
        foreach (['the admin panel' => $admins, 'the vendor panel' => $vendors] as $panel => $page) {
            $figures = $this->figuresOnThePage($page);
            $this->assertSame('1.000KD', $figures[translate('discount_given_at_the_till')] ?? null, $panel);
            $this->assertSame('8.000KD', $figures[translate('subtotal')] ?? $figures[translate('sub_total')] ?? null, $panel);
            $this->assertSame('7.000KD', $figures[translate('refundable_amount')] ?? null, $panel);
        }
    }

    private function soldInTheSellersApp(): object
    {
        foreach ([self::KUWAITI_PRODUCT, self::SECOND_KUWAITI_CATALOG_PRODUCT] as $productId) {
            $this->giveTheTillItsOwnStock(productId: $productId);
        }
        $lines = array_map(static fn (int $productId, float $price): array => [
            'id' => $productId, 'quantity' => 1, 'price' => $price, 'discount' => 0, 'variant' => '', 'variant_key' => null, 'digital_variation_price' => 0, 'variation' => [],
        ], [self::KUWAITI_PRODUCT, self::SECOND_KUWAITI_CATALOG_PRODUCT], [8.0, 4.0]);
        DB::table('products')->where('id', self::KUWAITI_PRODUCT)->update(['unit_price' => 8, 'discount' => 0]);
        DB::table('products')->where('id', self::SECOND_KUWAITI_CATALOG_PRODUCT)->update(['unit_price' => 4, 'discount' => 0]);

        $sale = $this->sellerApp('post', 'pos/place-order', [
            'cart' => $lines, 'modified_cart' => $lines, 'customer_id' => $this->customer->id, 'payment_method' => 'cash', 'paid_amount' => 10.5,
            'coupon_code' => null, 'coupon_discount_amount' => 0, 'extra_discount' => 1.5, 'extra_discount_type' => 'amount', 'fulfillment' => 'instant',
        ])->assertOk();

        return $this->sellTheOrderToTheVendor(DB::table('orders')->where('id', $sale->json('order_id'))->sole());
    }

    /** @return array<string, mixed> */
    private function sellersAnswer(string $version, object $refund): array
    {
        $this->flushSession();
        app('auth')->forgetGuards();
        app('auth')->shouldUse('customer');

        return $this->withHeaders(['Authorization' => 'Bearer ' . Seller::query()->findOrFail(self::TILL_SELLER)->auth_token])
            ->getJson("/api/{$version}/seller/refund/refund-details?order_details_id={$refund->order_details_id}")->assertOk()->json();
    }

    /** @return array<string, string> what the list of the page says of the money, by its label */
    private function figuresOnThePage(string $page): array
    {
        preg_match_all('/<li[^>]*>(.*?)<\/li>/s', $page, $rows);

        return collect($rows[1])
            ->map(static fn (string $row): array => explode(' : ', trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", '', html_entity_decode(strip_tags($row))))), 2))
            ->filter(static fn (array $row): bool => count($row) === 2)
            ->mapWithKeys(static fn (array $row): array => [trim($row[0]) => trim($row[1])])->all();
    }
}
