<?php

namespace Tests\Feature\Refund;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/** A refund is one line's: its desk shows that line's share of what the order was given off, and its request is held against the points that line earned. */
class TheRefundDeskReadsItsOwnLineTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    private const ORDER = 700;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        if (!Schema::hasColumn('users', 'loyalty_point')) {
            Schema::table('users', static fn (Blueprint $table) => $table->decimal('loyalty_point', 40, 20)->nullable()->default(0));
        }
        $this->customer = $this->makeCustomer(['loyalty_point' => 5]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{string, string, string}> */
    public static function panels(): array
    {
        return [
            'the admin' => ['openTheAdminPanel', 'admin.refund-section.refund.details', 'admin-views.refund.details'],
            'the vendor' => ['openTheVendorPanel', 'vendor.refund.details', 'vendor-views.refund.details'],
        ];
    }

    /** Lines of 100 and 300 with 40 off the order for a referral: the first carries 10 of it and gives back 90. */
    #[DataProvider('panels')]
    public function test_the_page_shows_the_lines_share_of_the_referral_and_its_own_subtotal(string $signIn, string $route, string $template): void
    {
        $line = $this->anOrderOf([100, 300], ['refer_and_earn_discount' => 40, 'order_amount' => 360]);
        $refund = DB::table('refund_requests')->insertGetId([
            'order_details_id' => $line, 'customer_id' => $this->customer->id, 'status' => 'pending', 'product_id' => self::SAUDI_PRODUCT, 'order_id' => self::ORDER,
            'amount' => 90, 'refund_reason' => 'Damaged', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $page = $this->captureRender($template, fn () => $this->{$signIn}()->get(route($route, ['id' => $refund]))->assertOk());
        preg_match_all('/<li[^>]*>(.*?)<\/li>/s', $page, $rows);
        $rows = array_map(static fn (string $row): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($row)))), $rows[1]);

        $this->assertContains(translate('subtotal') . ' : 100.00 SAR', $rows, implode("\n", $rows));
        $this->assertContains(translate('referral_discount') . ' : 10.00 SAR', $rows, implode("\n", $rows));
        $this->assertContains(translate('refundable_amount') . ' : 90.00 SAR', $rows, implode("\n", $rows));
        $this->assertStringNotContainsString(translate('discount_given_at_the_till'), $page, 'no cashier rang this order up');
    }

    /** The coupon a line earned is an amount of money, and says nothing of the points the customer has to give back. */
    public function test_a_line_that_earned_a_coupon_is_asked_back_by_a_customer_with_few_points(): void
    {
        $line = $this->anOrderOf([100]);
        $this->theLineEarned($line, 'coupon', 50);

        $this->askForItBack($line)->assertOk();

        $this->assertSame(1, DB::table('refund_requests')->count());
    }

    public function test_a_line_whose_points_were_spent_is_not_asked_back(): void
    {
        $line = $this->anOrderOf([100]);
        $this->theLineEarned($line, 'coupon', 1);
        $this->theLineEarned($line, 'loyalty_point', 6);

        $this->askForItBack($line)->assertOk();
        $this->assertSame(0, DB::table('refund_requests')->count());

        DB::table('users')->where('id', $this->customer->id)->update(['loyalty_point' => 6]);
        $this->askForItBack($line)->assertOk();
        $this->assertSame(1, DB::table('refund_requests')->count());
    }

    /**
     * @param list<float> $prices
     * @param array<string, mixed> $order
     */
    private function anOrderOf(array $prices, array $order = []): int
    {
        $this->giveTheTillItsOwnStock(productId: self::SAUDI_PRODUCT);
        $this->insertOrder(self::ORDER, $order + [
            'order_type' => 'default_type', 'seller_is' => 'seller', 'seller_id' => self::TILL_SELLER, 'currency_code' => 'SAR', 'storefront_country' => 'SA',
            'customer_id' => $this->customer->id, 'is_guest' => 0, 'order_status' => 'delivered', 'order_amount' => array_sum($prices), 'payment_method' => 'cash_on_delivery',
        ]);
        foreach ($prices as $price) {
            DB::table('order_details')->insert([
                'order_id' => self::ORDER, 'product_id' => self::SAUDI_PRODUCT, 'seller_id' => self::TILL_SELLER, 'qty' => 1, 'price' => $price, 'discount' => 0, 'tax' => 0,
                'product_details' => json_encode(['name' => 'A line']), 'delivery_status' => 'delivered', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->sellTheOrderToTheVendor((object) ['id' => self::ORDER]);

        return (int) DB::table('order_details')->where('order_id', self::ORDER)->min('id');
    }

    private function theLineEarned(int $line, string $type, float $amount): void
    {
        DB::table('order_details_rewards')->insert([
            'order_id' => self::ORDER, 'order_details_id' => $line, 'reward_type' => $type, 'reward_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function askForItBack(int $line): TestResponse
    {
        app('auth')->forgetGuards();

        return $this->asCustomer($this->customer->fresh())
            ->postJson('/api/v1/customer/order/refund-store', ['order_details_id' => $line, 'amount' => 1, 'refund_reason' => 'Damaged']);
    }
}
