<?php

namespace Tests\Feature\Storefront;

use App\Models\Shop;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Security\VendorPanelTestCase;

/** An installation writes the shop's own store without a name, and nobody has to give it one: its orders were confirmed with «your order from {vendorName}». */
final class TheShopsOwnStoreIsNeverWithoutANameTest extends VendorPanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['company_name' => 'Nour Beauty', 'mail_config' => json_encode(['status' => 1])] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        DB::table('shops')->where('id', self::IN_HOUSE_SHOP)->update(['author_type' => 'admin', 'name' => '']);
    }

    public function test_it_carries_the_name_of_the_company_until_it_is_named(): void
    {
        $this->assertSame('Nour Beauty', Shop::find(self::IN_HOUSE_SHOP)->name);

        Shop::find(self::IN_HOUSE_SHOP)->update(['name' => 'The shelf of Nour']);

        $this->assertSame('The shelf of Nour', Shop::find(self::IN_HOUSE_SHOP)->name);
    }

    public function test_the_letter_of_its_order_names_it(): void
    {
        [$toTheCustomer] = OrderManager::getGenerateOrderMailInfo(
            vendorType: 'admin',
            vendorId: 1,
            vendorWiseCart: [],
            order: ['id' => 100163],
            customer: ['email' => 'hani@example.test', 'f_name' => 'Hani'],
        );

        $this->assertSame('Nour Beauty', $toTheCustomer['data']['vendorName']);
        $this->assertSame('Nour Beauty', $toTheCustomer['data']['shopName']);
    }

    public function test_the_store_of_a_seller_is_not_called_by_the_name_of_the_company(): void
    {
        DB::table('shops')->where('id', self::SELLERS_SHOP)->update(['name' => '']);

        $this->assertSame('', Shop::find(self::SELLERS_SHOP)->name);
    }
}
