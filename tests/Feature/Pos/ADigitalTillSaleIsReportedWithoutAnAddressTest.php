<?php

namespace Tests\Feature\Pos;

use App\Events\DigitalProductDownloadEvent;
use App\Models\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the three tills do after a digital sale is committed, when the customer it was rung up for has no e-mail address.
 *
 * The download e-mail is sent past the commit, where the source comment says everything has a side effect the database cannot undo.
 * All three tills reached for the address through the order's customer relation and never asked whether there was one:
 *
 *   - the two panels read `$order->customer['email']`, an ErrorException on null;
 *   - the seller app's till read `$order->customer->f_name` a line earlier, the same exception;
 *   - and `DigitalProductDownloadEvent::__construct()` types its `$email` `string`, so an address of null is a TypeError even when
 *     the relation is there.
 *
 * Either way the cashier was shown a 500 for a sale that went through: the order is written, the stock is taken, the wallet is
 * debited, and the panel's place-order `$.post` defines no `error:` callback, so the till showed a stopped spinner over a receipt
 * the books already hold. The sale would then be rung up again.
 *
 * A customer with no address is not an edge case anyone has to arrange. `users.email` is nullable in production --
 * `2024_08_25_130313_modify_email_column_as_nullable_in_users_table` made it so -- which is what a customer registered by
 * telephone has. The row can also be gone by the time this line runs, the account having been closed between the ring-up and the
 * commit.
 *
 * So the address is read once and the e-mail is sent when there is somewhere to send it: the sale is reported either way. The last
 * case of each pair is what stops that from being a blanket silence -- a customer who does have an address still gets the
 * download e-mail, at that address.
 *
 * The panel tills decide a sale is digital from the CART (`CartService::checkProductTypeDigital()` reads the session), and the
 * seller app's till from the PRODUCT ROW (`POSController::isDigitalProductExist()` queries `product_type`), so the two kinds of
 * till are set up differently here on purpose.
 */
class ADigitalTillSaleIsReportedWithoutAnAddressTest extends PosTillTestCase
{
    private const APP_TILL = 'seller-app';

    private const CUSTOMER = 88;

    private const PRODUCT = 880;

    private const PRICE = 100.0;

    private const SELLER_TOKEN = 'seller-app-digital-till-token-0123456789ab';

    /** @return array<string, array{string}> */
    public static function tills(): array
    {
        return [
            'the admin panel' => [self::ADMIN_TILL],
            'the vendor panel' => [self::VENDOR_TILL],
            "the seller app's till" => [self::APP_TILL],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());
        DB::table('sellers')->where('id', self::SELLER_ID)->update(['auth_token' => self::SELLER_TOKEN]);
    }

    #[DataProvider('tills')]
    public function test_a_digital_sale_to_a_customer_whose_row_is_gone_is_reported(string $till): void
    {
        $response = $this->sellOneDigitalUnit($till);

        $this->assertSame(200, $response->status(), 'the till answered the cashier a failure for a sale that went through');
        $this->assertSame(1, Order::query()->count(), 'the sale was not written');
    }

    #[DataProvider('tills')]
    public function test_no_download_email_is_sent_to_a_customer_whose_row_is_gone(string $till): void
    {
        $this->sellOneDigitalUnit($till);

        Event::assertNotDispatched(DigitalProductDownloadEvent::class);
    }

    #[DataProvider('tills')]
    public function test_a_digital_sale_to_a_customer_with_no_address_is_reported(string $till): void
    {
        $this->customerRegisteredByTelephone();

        $response = $this->sellOneDigitalUnit($till);

        $this->assertSame(200, $response->status(), 'the till answered the cashier a failure for a sale that went through');
        $this->assertSame(1, Order::query()->count(), 'the sale was not written');
    }

    #[DataProvider('tills')]
    public function test_no_download_email_is_sent_to_a_customer_with_no_address(string $till): void
    {
        $this->customerRegisteredByTelephone();

        $this->sellOneDigitalUnit($till);

        Event::assertNotDispatched(DigitalProductDownloadEvent::class);
    }

    #[DataProvider('tills')]
    public function test_a_customer_with_an_address_still_gets_the_download_email(string $till): void
    {
        $this->walletCustomer(id: self::CUSTOMER, balance: 0.0);

        $this->sellOneDigitalUnit($till);

        Event::assertDispatched(
            DigitalProductDownloadEvent::class,
            static fn (DigitalProductDownloadEvent $event): bool => $event->email === 'customer' . self::CUSTOMER . '@example.test'
                && $event->data['emailId'] === 'customer' . self::CUSTOMER . '@example.test',
        );
    }

    /** A customer who registered by telephone: a row, and no address to send a download to. */
    private function customerRegisteredByTelephone(): void
    {
        DB::table('users')->insert([
            'id' => self::CUSTOMER, 'f_name' => 'Sara', 'l_name' => 'Alharbi', 'email' => null,
            'phone' => '0551234567', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** One digital unit, sold for cash at whichever till, to the saved customer this test names. */
    private function sellOneDigitalUnit(string $till): TestResponse
    {
        return $till === self::APP_TILL ? $this->sellOneDigitalUnitInTheApp() : $this->sellOneDigitalUnitAtThePanelTill($till);
    }

    private function sellOneDigitalUnitAtThePanelTill(string $till): TestResponse
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: self::PRICE, productType: 'digital');
        $this->givenCartAtTill(
            $till,
            [self::PRODUCT => ['quantity' => 1, 'price' => self::PRICE, 'productType' => 'digital']],
            customerId: self::CUSTOMER,
        );

        return $this->placeSaleAtTill($till, amount: self::PRICE, extra: ['customer_id' => self::CUSTOMER]);
    }

    private function sellOneDigitalUnitInTheApp(): TestResponse
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: self::VENDOR_TILL, price: self::PRICE, productType: 'digital');
        $line = [
            'id' => self::PRODUCT, 'quantity' => 1, 'price' => self::PRICE, 'discounted_price' => self::PRICE,
            'discount' => 0, 'applied_tax_amount' => 0, 'variant' => null, 'variation' => [],
        ];

        return $this->withHeader('Authorization', 'Bearer ' . self::SELLER_TOKEN)->postJson('/api/v3/seller/pos/place-order', [
            'customer_id' => self::CUSTOMER, 'cart' => [$line], 'modified_cart' => [$line],
            'payment_method' => 'cash', 'paid_amount' => self::PRICE, 'fulfillment' => 'instant', 'total_tax_amount' => 0,
        ]);
    }
}
