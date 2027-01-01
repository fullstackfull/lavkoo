<?php

namespace Tests\Feature\Wholesale;

use App\Models\WholesaleGroup;
use App\Models\WholesaleMember;
use App\Models\WholesalePrice;
use App\Models\WholesaleRequest;
use App\Services\Reports\ReportWindow;
use App\Services\Wholesale\WholesaleDoor;
use App\Services\Wholesale\WholesaleRefusedException;
use App\Services\Wholesale\WholesaleReport;
use App\Services\Wholesale\WholesaleSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Rap2hpoutre\FastExcel\FastExcel;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\Wholesale\SellsWholesale;
use Tests\TestCase;

/** What the administration does with the groups, by whom, and what a customer asks and reads. */
class TheGroupsAreKeptInThePanelTest extends TestCase
{
    use SellsWholesale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopThatSellsWholesale();
    }

    public function test_a_group_is_made_filled_priced_and_goes(): void
    {
        $this->asAdmin()->get(route('admin.wholesale.index'))->assertOk()->assertSee('Pharmacies');
        $this->asAdmin()->post(route('admin.wholesale.groups.store'), ['name' => 'Salons', 'percent' => '12.5', 'minimum_order' => '300', 'is_active' => '1', 'note' => 'Ask for the card'])->assertSessionHasNoErrors()->assertRedirect();
        $salons = WholesaleGroup::query()->where('name', 'Salons')->sole();
        $this->assertSame([12.5, 300.0, true, 'Ask for the card'], [(float) $salons->percent, (float) $salons->minimum_order, $salons->is_active, $salons->note]);

        $this->asAdmin()->post(route('admin.wholesale.members.store', $salons->id), ['customer_id' => WholeShop::CUSTOMER_ID, 'business_name' => 'Noor Salon', 'business_number' => '1010'])->assertSessionHasNoErrors();
        $this->asAdmin()->post(route('admin.wholesale.members.store', $this->group->id), ['customer_id' => WholeShop::CUSTOMER_ID]);
        $member = WholesaleMember::query()->sole();
        $this->assertSame([$this->group->id, 'Noor Salon', '1010'], [$member->group_id, $member->business_name, $member->business_number], 'a customer is in one group at a time');

        $this->asAdmin()->post(route('admin.wholesale.prices.store', $this->group->id), ['product_id' => WholeShop::IN_HOUSE_PRODUCT, 'from_quantity' => 10, 'price' => 80])->assertSessionHasNoErrors();
        $this->asAdmin()->post(route('admin.wholesale.prices.store', $this->group->id), ['product_id' => WholeShop::IN_HOUSE_PRODUCT, 'variant' => 'Red-L', 'from_quantity' => 10, 'price' => 75]);
        $this->asAdmin()->post(route('admin.wholesale.prices.store', $this->group->id), ['product_id' => WholeShop::IN_HOUSE_PRODUCT, 'variant' => 'Blue-S', 'from_quantity' => 10, 'price' => 75]);
        $this->asAdmin()->post(route('admin.wholesale.prices.store', $this->group->id), ['product_id' => WholeShop::PRODUCT, 'from_quantity' => 1, 'price' => 50]);
        $this->assertSame([['', 10, 80.0], ['Red-L', 10, 75.0]], $this->written(), 'no kind that is not there, and no price of the platform for the goods of a seller');
        $this->asAdmin()->get(route('admin.wholesale.groups.show', $this->group->id))->assertOk()->assertSee('Noor Salon')->assertSee('Red-L')->assertDontSee(translate('below_what_it_costs'));

        $this->asAdmin()->delete(route('admin.wholesale.groups.delete', $this->group->id));
        $this->assertNotNull($this->group->fresh(), 'somebody buys in it');
        $this->asAdmin()->delete(route('admin.wholesale.members.delete', [$this->group->id, $member->id]));
        $this->asAdmin()->delete(route('admin.wholesale.groups.delete', $this->group->id));
        $this->assertNull($this->group->fresh());
        $this->assertSame(0, WholesalePrice::query()->count());
    }

    public function test_a_price_below_the_cost_is_written_and_marked(): void
    {
        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['purchase_price' => 60]);
        $this->asAdmin()->post(route('admin.wholesale.prices.store', $this->group->id), ['product_id' => WholeShop::IN_HOUSE_PRODUCT, 'from_quantity' => 1, 'price' => 59.99]);
        $this->assertSame([['', 1, 59.99]], $this->written());
        $this->asAdmin()->get(route('admin.wholesale.groups.show', $this->group->id))->assertOk()->assertSee(translate('below_what_it_costs'));
    }

    public function test_only_whoever_holds_the_permission_comes_in(): void
    {
        $refused = $this->asAdmin($this->employee(['promotion_management', 'user_section', 'product_management']))->get(route('admin.wholesale.index'));
        $this->assertNotSame(200, $refused->status());
        $before = WholesaleGroup::query()->count();
        $this->post(route('admin.wholesale.groups.store'), ['name' => 'Mine']);
        $this->assertSame($before, WholesaleGroup::query()->count());

        $this->asAdmin($this->employee(['wholesale']))->get(route('admin.wholesale.index'))->assertOk();
    }

    public function test_a_customer_asks_once_and_one_employee_answers(): void
    {
        $this->signIn();
        $this->get(route('user-wholesale'))->assertOk()->assertSee('name="business_number"', false);
        $this->post(route('user-wholesale.ask'), ['business_name' => 'Noor Pharmacy'])->assertSessionHasErrors('business_number');
        $this->post(route('user-wholesale.ask'), ['business_name' => 'Noor Pharmacy', 'business_number' => 'CR-1010', 'note' => 'Masks'])->assertSessionHasNoErrors();
        $this->post(route('user-wholesale.ask'), ['business_name' => 'Twice', 'business_number' => 'CR-1010']);
        $request = WholesaleRequest::query()->sole();
        $this->get(route('user-wholesale'))->assertOk()->assertSee(translate('your_request_is_with_us'))->assertDontSee('name="business_number"', false);

        $this->asAdmin()->get(route('admin.wholesale.requests.index'))->assertOk()->assertSee('Noor Pharmacy')->assertSee('CR-1010');
        $door = app(WholesaleDoor::class);
        $door->accept(requestId: $request->id, group: $this->group, adminId: 1);
        try {
            $door->refuse(requestId: $request->id, adminId: 1, answer: 'No');
            $this->fail('a request is answered once');
        } catch (WholesaleRefusedException) {
        }
        $this->assertSame(WholesaleRequest::ACCEPTED, $request->fresh()->status);
        $this->assertSame([$this->group->id, 'Noor Pharmacy', 'CR-1010'], array_values(WholesaleMember::query()->sole()->only(['group_id', 'business_name', 'business_number'])));

        $this->signIn();
        $this->get(route('user-wholesale'))->assertOk()->assertSee(translate('you_buy_at_wholesale_prices'))->assertDontSee('Pharmacies');
    }

    public function test_who_is_turned_down_reads_why_and_asks_again(): void
    {
        $this->signInAsMember();
        WholesaleMember::query()->delete();
        $this->postJson('/api/v1/customer/wholesale', ['business_name' => 'Noor'])->assertForbidden();
        $this->postJson('/api/v1/customer/wholesale', ['business_name' => 'Noor', 'business_number' => '777'])->assertOk()->assertJson(['status' => 'waiting']);
        $this->postJson('/api/v1/customer/wholesale', ['business_name' => 'Noor', 'business_number' => '777'])->assertStatus(422);
        $this->asAdmin()->post(route('admin.wholesale.requests.refuse', WholesaleRequest::query()->sole()->id), ['answer' => 'The number is not known'])->assertSessionHasNoErrors();

        $this->signInAsMember();
        WholesaleMember::query()->delete();
        $this->getJson('/api/v1/customer/wholesale')->assertOk()->assertJson(['status' => 'refused', 'answer' => 'The number is not known']);
        $this->postJson('/api/v1/customer/wholesale', ['business_name' => 'Noor', 'business_number' => '778'])->assertOk();
        $this->assertSame(2, WholesaleRequest::query()->count());
    }

    public function test_a_sheet_brings_changes_and_takes_away_prices(): void
    {
        $this->price(price: 80, from: 10);
        $code = DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->value('code');
        $of = DB::table('products')->where('id', WholeShop::PRODUCT)->value('code');
        $this->asAdmin()->post(route('admin.wholesale.prices.import', $this->group->id), ['sheet' => $this->sheet([
            ['code' => $code, 'variant' => '', 'from_quantity' => 10, 'wholesale_price' => ''],
            ['code' => $code, 'variant' => 'Red-L', 'from_quantity' => 5, 'wholesale_price' => 82.5],
            ['code' => 'no-such-code', 'variant' => '', 'from_quantity' => 1, 'wholesale_price' => 1],
            ['code' => $code, 'variant' => '', 'from_quantity' => 1, 'wholesale_price' => -4],
            ['code' => $of, 'variant' => '', 'from_quantity' => 1, 'wholesale_price' => 40],
        ])])->assertSessionHasNoErrors()->assertSessionHas('wholesale_sheet', fn (array $done): bool => [$done['written'], $done['taken'], array_column($done['refused'], 'line')] === [1, 1, [4, 5, 6]]);
        $this->assertSame([['Red-L', 5, 82.5]], $this->written());

        $sheet = $this->asAdmin()->get(route('admin.wholesale.prices.export', $this->group->id))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'sheet') . '.xlsx';
        copy($sheet->baseResponse->getFile()->getPathname(), $path);
        $line = (new FastExcel())->import($path)->sole();
        $this->assertEquals([$code, 'Red-L', 98, 5, 82.5], [$line['code'], $line['variant'], $line['public_price'], $line['from_quantity'], $line['wholesale_price']]);
    }

    public function test_the_report_adds_what_was_paid_and_what_everybody_would_have_paid(): void
    {
        $this->sold(units: 3, unitPrice: 100, off: 27, publicPrice: 98);
        $this->sold(units: 2, unitPrice: 100, off: 40, publicPrice: 98);
        $this->sold(units: 5, unitPrice: 100, off: 50, publicPrice: 98, status: 'canceled');

        // 3 x 73 + 2 x 60 = 339, and 5 x 98 = 490.
        $sold = app(WholesaleReport::class)->of(window: ReportWindow::make(type: 'this_year'));
        $this->assertCount(1, $sold);
        $this->assertEquals([339, 490, 151, 5, 2], [$sold[0]['paid'], $sold[0]['at_public_prices'], $sold[0]['less'], $sold[0]['units'], $sold[0]['orders']]);
        $this->asAdmin()->get(route('admin.wholesale.report'))->assertOk()->assertSee('339')->assertSee('151');
    }

    public function test_the_report_loses_no_part_of_a_piece_that_is_no_whole_amount(): void
    {
        // 30 x 16.7 = 501 off, so 30 x 83.3 = 2499.
        $this->sold(units: 30, unitPrice: 100, off: 16.7, publicPrice: 98);

        $this->assertEqualsWithDelta(2499, app(WholesaleReport::class)->of(window: ReportWindow::make(type: 'this_year'))[0]['paid'], 0.001);
    }

    public function test_while_it_is_off_no_door_of_a_customer_or_a_seller_is_there(): void
    {
        $this->switch(settings: [WholesaleSettings::STATUS => false]);
        $this->signInAsMember();
        $this->get(route('user-wholesale'))->assertNotFound();
        $this->get(route('my-account'))->assertOk()->assertDontSee(route('user-wholesale'));
        $this->getJson('/api/v1/customer/wholesale')->assertNotFound();
        $this->postJson('/api/v1/customer/wholesale', ['business_name' => 'Noor', 'business_number' => '777'])->assertNotFound();
        $this->assertSame(0, WholesaleRequest::query()->count());
        $this->asAdmin()->get(route('admin.dashboard.index'))->assertOk()->assertDontSee(route('admin.wholesale.index'));
        $this->asAdmin()->get(route('admin.wholesale.index'))->assertOk()->assertSee(route('admin.settings.features.index'));
        $this->assertTrue(Route::has('vendor.wholesale.index'));
    }

    /** @return list<array{0: string, 1: int, 2: float}> */
    private function written(): array
    {
        return WholesalePrice::query()->orderBy('variant')->orderBy('from_quantity')->get()->map(static fn (WholesalePrice $price): array => [$price->variant, $price->from_quantity, (float) $price->price])->all();
    }

    /** @param list<array<string, mixed>> $lines */
    private function sheet(array $lines): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet') . '.xlsx';
        (new FastExcel(collect($lines)))->export($path);

        return new UploadedFile($path, 'prices.xlsx', null, null, true);
    }

    private function sold(int $units, float $unitPrice, float $off, float $publicPrice, string $status = 'delivered'): void
    {
        $order = DB::table('orders')->insertGetId(['customer_id' => WholeShop::CUSTOMER_ID, 'seller_id' => 1, 'seller_is' => 'admin', 'order_status' => $status, 'order_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $line = DB::table('order_details')->insertGetId(['order_id' => $order, 'product_id' => WholeShop::IN_HOUSE_PRODUCT, 'seller_id' => 1, 'qty' => $units, 'price' => $unitPrice, 'discount' => $off * $units, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('wholesale_order_lines')->insert([
            'order_details_id' => $line, 'order_id' => $order, 'group_id' => $this->group->id, 'group_name' => 'Pharmacies', 'rule' => 'fixed', 'from_quantity' => 1, 'percent' => 0,
            'list_price' => $unitPrice, 'public_price' => $publicPrice, 'paid_price' => $unitPrice - $off, 'takes_coupons' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param list<string> $modules */
    private function employee(array $modules): int
    {
        $role = (int) DB::table('admin_roles')->max('id') + 1;
        DB::table('admin_roles')->insert(['id' => $role, 'name' => "Role $role", 'module_access' => json_encode($modules), 'status' => 1]);
        $id = (int) DB::table('admins')->max('id') + 1;
        DB::table('admins')->insert(['id' => $id, 'admin_role_id' => $role, 'email' => "employee$id@example.com"] + (array) DB::table('admins')->find(1));

        return $id;
    }
}
