<?php

namespace Tests\Feature\Checkout;

use App\Enums\Address\AddressChannel;
use App\Services\Checkout\OrderRefused;
use App\Utils\OrderManager;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsWalletCheckoutWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An order and the basket it came from are one write. The basket used to be emptied after the commit, behind the letters and the calls to a
 * courier, and a second submit that arrived in between, or after a request that died there, found the same lines and placed them again:
 * five submits of one basket on MariaDB made four orders (tests/Browser/validation/m-races.js, case `same`).
 */
class TheBasketIsTakenWithItsOrderTest extends TestCase
{
    use BuildsWalletCheckoutWorld;
    use RestoresLanguageFiles;

    private const PRICE = '10.01';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildWalletCheckoutWorld();
        $this->useStoreCurrency(code: 'SAR', rate: '3.75', decimals: 2);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_basket_is_empty_the_moment_its_order_is_committed(): void
    {
        $customerId = $this->aShopperAtTheCheckout();
        $seen = [];
        Event::listen(TransactionCommitted::class, function () use (&$seen, $customerId): void {
            if (DB::table('orders')->exists()) {
                $seen[] = DB::table('carts')->where('customer_id', $customerId)->count();
            }
        });

        $this->assertCount(1, $this->submit($customerId));
        $this->assertSame(0, $seen[0] ?? null, 'the order was there and the basket it came from was still full');
    }

    public function test_a_basket_that_lost_a_line_to_another_submit_places_nothing(): void
    {
        $customerId = $this->aShopperAtTheCheckout();
        $line = (array) DB::table('carts')->where('customer_id', $customerId)->first();
        $second = DB::table('carts')->insertGetId(['id' => null] + $line);
        $isTaken = false;
        Event::listen(TransactionBeginning::class, function () use (&$isTaken, $second): void {
            $isTaken = $isTaken || DB::table('carts')->where('id', $second)->delete() === 1;
        });

        $this->assertSame([], $this->submit($customerId));
        $this->assertTrue($isTaken, 'nothing was taken from the basket, so this proves nothing');
        $this->assertSame(OrderRefused::CART_CHANGED, OrderRefused::reason());
        $this->assertSame(1, DB::table('carts')->where('customer_id', $customerId)->count(), 'the line that nobody ordered left the basket');
    }

    private function aShopperAtTheCheckout(): int
    {
        $customer = $this->shopperWithCart(walletBalance: self::PRICE, price: self::PRICE);
        $this->actingAs($customer, 'customer');

        return $customer->id;
    }

    /** @return list<int> */
    private function submit(int $customerId): array
    {
        return OrderManager::generateOrder(data: [
            'is_guest' => 0, 'guest_id' => 0, 'customer_id' => $customerId, 'address_channel' => AddressChannel::Api, 'order_status' => 'pending',
            'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'transaction_ref' => '', 'address_id' => null,
            'billing_address_id' => null, 'coupon_code' => null, 'requestObj' => request(),
        ]);
    }
}
