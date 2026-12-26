<?php

namespace Tests\Feature\Coupon;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SharesADiscountWithAShop;

/** The app offers a customer the coupons that apply to the basket, and every one of them is then taken, and no other. */
class TheAppsListOffersTheCouponsTheBasketTakesTest extends ApiAddressTestCase
{
    use SharesADiscountWithAShop;

    private const OF_THE_PLATFORM = 501;
    private const OF_A_SHOP = 601;
    private const OF_ANOTHER_SHOP = 701;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfSharedDiscounts();
        Carbon::setTestNow();
        $this->openAnotherShop();
        $this->aProductOf(null, self::SAUDI_PRODUCT, self::OF_THE_PLATFORM, 100);
        $this->aProductOf(self::TILL_SELLER, self::SAUDI_PRODUCT, self::OF_A_SHOP, 60);
        $this->aProductOf(self::ANOTHER_SELLER, self::SAUDI_PRODUCT, self::OF_ANOTHER_SHOP, 40);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();

        parent::tearDown();
    }

    /** @return array<string, array{0: list<int>, 1: list<string>}> what is in the basket, whose coupons it takes */
    public static function whatIsInTheBasket(): array
    {
        return [
            "the platform's own product" => [[self::OF_THE_PLATFORM], ['every shop', 'the platform']],
            "a shop's product" => [[self::OF_A_SHOP], ['every shop', 'the shop']],
            "another shop's product" => [[self::OF_ANOTHER_SHOP], ['another shop', 'every shop']],
            'a product of each' => [[self::OF_THE_PLATFORM, self::OF_A_SHOP, self::OF_ANOTHER_SHOP], ['another shop', 'every shop', 'the platform', 'the shop']],
        ];
    }

    /**
     * @param list<int> $products
     * @param list<string> $whose
     */
    #[DataProvider('whatIsInTheBasket')]
    public function test_the_list_and_the_basket_say_the_same_whoever_pays_and_whosever_goods_it_is_for(array $products, array $whose): void
    {
        foreach (['the platform' => null, 'every shop' => 0, 'the shop' => self::TILL_SELLER, 'another shop' => self::ANOTHER_SELLER] as $name => $seller) {
            foreach (['inhouse', 'seller', 'shared'] as $bearer) {
                $this->aSaudiCoupon("{$name} {$bearer}", ['seller_id' => $seller, 'coupon_bearer' => $bearer]);
            }
        }
        $customer = $this->aCustomerWith($products);

        $expected = collect($whose)->crossJoin(['inhouse', 'seller', 'shared'])->map(fn (array $coupon): string => implode(' ', $coupon))->sort()->values()->all();
        $this->assertSame($expected, $this->takenByTheBasketOf($customer), 'the basket');
        $this->assertSame($expected, $this->listedFor($customer), 'the list');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: bool}> the coupon, whether it applies */
    public static function whatACouponMayBe(): array
    {
        return [
            'one for a first order, whoever sells' => [['coupon_type' => 'first_order', 'seller_id' => null, 'limit' => 0], true],
            'one on its last day' => [['expire_date' => 'today'], true],
            'one that ended yesterday' => [['expire_date' => 'yesterday'], false],
            'one that starts tomorrow' => [['start_date' => 'tomorrow'], false],
            'one nobody may use' => [['limit' => 0], false],
            'one that is switched off' => [['status' => 0], false],
            'one of another customer' => [['customer_id' => 987654], false],
        ];
    }

    /** @param array<string, mixed> $coupon */
    #[DataProvider('whatACouponMayBe')]
    public function test_the_list_and_the_basket_say_the_same_of_the_coupon_itself(array $coupon, bool $applies): void
    {
        foreach (['expire_date', 'start_date'] as $day) {
            if (isset($coupon[$day])) {
                $coupon[$day] = now()->parse($coupon[$day])->toDateString();
            }
        }
        $this->aSaudiCoupon('A COUPON', $coupon + ['seller_id' => 0, 'coupon_bearer' => 'inhouse']);
        $customer = $this->aCustomerWith([self::OF_A_SHOP]);

        $expected = $applies ? ['A COUPON'] : [];
        $this->assertSame($expected, $this->takenByTheBasketOf($customer), 'the basket');
        $this->assertSame($expected, $this->listedFor($customer), 'the list');
    }

    /** @param array<string, mixed> $attributes */
    private function aSaudiCoupon(string $code, array $attributes): void
    {
        $this->giveCoupon(code: $code, country: 'SA', attributes: $attributes + [
            'discount' => 10, 'min_purchase' => 1, 'start_date' => '2020-01-01', 'expire_date' => '2099-12-31', 'limit' => 5,
        ]);
    }

    /** @param list<int> $products */
    private function aCustomerWith(array $products): User
    {
        $customer = $this->makeCustomer();
        foreach ($products as $id) {
            $this->asTheApp(customer: $customer, country: 'SA')->postJson('/api/v1/cart/add', ['id' => $id, 'quantity' => 1])
                ->assertOk()->assertJsonPath('status', 1);
        }

        return $customer;
    }

    /** @return list<string> */
    private function listedFor(User $customer): array
    {
        $list = $this->asTheApp(customer: $customer, country: 'SA')->getJson('/api/v1/coupon/applicable-list')->assertOk()->json();

        return collect($list)->pluck('code')->sort()->values()->all();
    }

    /** @return list<string> */
    private function takenByTheBasketOf(User $customer): array
    {
        return DB::table('coupons')->pluck('code')->filter(
            fn (string $code): bool => $this->asTheApp(customer: $customer, country: 'SA')->getJson('/api/v1/coupon/apply?code=' . urlencode($code))->status() === 200,
        )->sort()->values()->all();
    }
}
