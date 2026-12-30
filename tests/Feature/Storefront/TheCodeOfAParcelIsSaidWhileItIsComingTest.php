<?php

namespace Tests\Feature\Storefront;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\StorefrontTestCase;
use Tests\Support\BuildsStorefrontOrderPages;

/** A customer hands the courier a code once the parcel is in their hands. An order that was called off has no parcel, and its page names no code. */
class TheCodeOfAParcelIsSaidWhileItIsComingTest extends StorefrontTestCase
{
    use BuildsStorefrontOrderPages;

    private const CODE = '471586';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPageTables();
        if (!Schema::hasColumn('orders', 'verification_code')) {
            Schema::table('orders', fn ($table) => $table->string('verification_code', 191)->default('0'));
        }
        DB::table('business_settings')->updateOrInsert(['type' => 'order_verification'], ['value' => '1']);
        $this->signIn();
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function theStatesOfAnOrder(): array
    {
        return [
            'just placed' => ['pending', true], 'on its way' => ['out_for_delivery', true], 'in the customer\'s hands' => ['delivered', false],
            'called off' => ['canceled', false], 'sent back' => ['returned', false], 'not delivered' => ['failed', false],
        ];
    }

    #[DataProvider('theStatesOfAnOrder')]
    public function test_the_page_of_an_order_says_the_code_only_while_the_parcel_is_coming(string $status, bool $isSaid): void
    {
        $this->makeOrderKeeping(['contact_person_name' => 'Sara', 'address' => 'Street 2', 'phone' => '+9647700000000']);
        $this->addOrderLine(orderId: 100, productName: 'Rose water', price: 12.5, quantity: 1);
        DB::table('orders')->where('id', 100)->update(['order_status' => $status, 'verification_code' => self::CODE]);

        $this->assertSame($isSaid, str_contains($this->renderOrderDetails(Order::findOrFail(100)), self::CODE));
    }
}
