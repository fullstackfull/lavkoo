<?php

namespace Tests\Feature\Marketplace;

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Middleware\VerifyCsrfToken;
use App\Mail\LowShelvesMail;
use App\Models\Admin;
use App\Models\PurchaseOrder;
use App\Models\PurchaseTerm;
use App\Models\Seller;
use App\Packages\AdvanceSearch\AdvanceSearch;
use App\Services\Catalog\LowShelves;
use App\Services\Marketplace\Buying\BuyingDesk;
use App\Services\Marketplace\PurchaseOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsBuyingWorld;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The pages of the suggested orders: what a person sees, changes and turns into drafts, and that nothing of it is there while the switch is off. */
final class TheListOfWhatToOrderTest extends TestCase
{
    use BuildsBuyingWorld;

    private const LIST = '/admin/marketplace/purchase-orders/suggested';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildBuyingWorld();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_page_shows_the_figures_and_the_reasons_of_what_runs_out(): void
    {
        $supplier = $this->supplierCalled('Rose Trading', ['currency' => 'AED', 'delivery_days' => 10]);
        $this->sells(id: 501, left: 20, aDay: 2);
        $this->ordered(supplier: $supplier, productId: 501, pieces: 5, cost: 3.5, currency: 'AED');
        $this->sells(id: 502, left: 900, aDay: 2);
        $this->countThePaces();

        // 2 a day: 10 days of delivery, 7 in reserve and 30 to cover are 94 pieces; 20 are there and 5 come.
        $this->asTheAdmin()->get(self::LIST)->assertOk()
            ->assertSee('Goods 501')->assertDontSee('Goods 502')->assertSee('Rose Trading')
            ->assertSee('name="lines[0][quantity]" class="form-control" min="1" inputmode="numeric" value="69"', false)
            ->assertSee('value="3.5"', false)->assertSee('It sells 2 a day');
    }

    public function test_while_the_switch_is_off_none_of_it_is_there(): void
    {
        $this->suggestions(isOn: false);
        $this->supplierCalled('Rose Trading');
        $this->sells(id: 501, left: 1, aDay: 2);
        $this->asTheAdmin();

        foreach (['get' => ['', '/export'], 'post' => ['', '/terms', '/count']] as $verb => $ends) {
            foreach ($ends as $end) {
                $this->assertSame(404, $this->{$verb}(self::LIST . $end)->status(), $verb . $end);
            }
        }
        $this->get('/admin/marketplace/suppliers')->assertOk()->assertDontSee('delivery_days')->assertDontSee('purchase-orders/suggested');
        $this->assertContains('admin/marketplace/purchase-orders/suggested', (new AdvanceSearch(type: 'admin', keyword: 'order'))->getThemeWiseSkipRoutesList());
        $this->assertArrayNotHasKey('to_order', app(DashboardController::class)->getOrderStatusData());
        $this->assertSame(0, DB::table('sales_paces')->count());

        $this->post('/admin/marketplace/suppliers', ['name' => 'Nobody', 'delivery_days' => 9, 'currency' => 'AED']);
        $this->assertNull(DB::table('suppliers')->where('name', 'Nobody')->value('delivery_days'));
    }

    public function test_the_ticked_lines_become_one_draft_for_each_supplier_and_are_not_suggested_again(): void
    {
        [$rose, $oud] = [$this->supplierCalled('Rose', ['currency' => 'AED']), $this->supplierCalled('Oud', ['currency' => 'KWD'])];
        foreach ([501, 502, 503, 504] as $id) {
            $this->sells(id: $id, left: 0, aDay: 1);
        }
        $this->countThePaces();

        $this->asTheAdmin()->post(self::LIST, ['lines' => [
            $this->line(501, supplier: $rose->id, quantity: 12, more: ['cost' => '2.50', 'money' => 'AED']),
            $this->line(502, supplier: $rose->id, quantity: 40, more: ['cost' => '9', 'money' => 'SAR']),
            $this->line(503, supplier: $oud->id, quantity: 44),
            ['take' => null] + $this->line(504, supplier: $oud->id, quantity: 7),
        ]])->assertRedirect(route('admin.marketplace.purchase-orders.index', ['status' => 'draft']));

        $drafts = PurchaseOrder::with('items')->orderBy('supplier_id')->get();
        $this->assertSame([['draft', 'AED'], ['draft', 'KWD']], $drafts->map(static fn (PurchaseOrder $order): array => [$order->status, $order->currency])->all());
        $this->assertSame([[501, 12, 2.5], [502, 40, 0.0]], $drafts[0]->items->map(static fn ($item): array => [$item->product_id, $item->qty_ordered, (float) $item->unit_cost])->all(), 'a cost in another money is not taken for this one');
        $this->assertSame(30.0, (float) $drafts[0]->total);
        $this->assertSame([503], $drafts[1]->items->pluck('product_id')->all());

        $this->get(self::LIST)->assertSee('Goods 504')->assertDontSee('Goods 502')->assertDontSee('Goods 503');
    }

    public function test_a_line_somebody_else_drafted_meanwhile_is_left_out(): void
    {
        $supplier = $this->supplierCalled('Rose');
        $this->sells(id: 501, left: 0, aDay: 1);
        $this->countThePaces();
        $this->asTheAdmin();

        $this->post(self::LIST, ['lines' => [$this->line(501, supplier: $supplier->id, quantity: 44)]]);
        $this->post(self::LIST, ['lines' => [$this->line(501, supplier: $supplier->id, quantity: 44)]]);

        $this->assertSame(1, PurchaseOrder::count());
    }

    public function test_a_line_without_a_supplier_or_without_a_number_is_asked_for_again(): void
    {
        $this->sells(id: 501, left: 0, aDay: 1);
        $this->asTheAdmin();

        $this->post(self::LIST, ['lines' => [$this->line(501, supplier: 0, quantity: 0, more: ['supplier_id' => ''])]])->assertSessionHasErrors(['lines.0.supplier_id', 'lines.0.quantity']);
        $this->post(self::LIST, ['lines' => [['take' => null] + $this->line(501, supplier: 1, quantity: 5)]]);

        $this->assertSame(0, PurchaseOrder::count());
    }

    public function test_the_goods_and_the_suppliers_of_a_seller_are_never_ordered_for_the_house(): void
    {
        $theirs = $this->supplierCalled('Of a seller', ['seller_id' => WholeShop::SHOP_ID]);
        $ours = $this->supplierCalled('Ours');
        $this->sells(id: 501, left: 0, aDay: 1);
        $this->sells(id: 601, left: 0, aDay: 1, more: ['added_by' => 'seller', 'user_id' => WholeShop::SHOP_ID]);
        $this->countThePaces();
        $this->asTheAdmin();

        $this->get(self::LIST)->assertSee('Goods 501')->assertDontSee('Goods 601')->assertDontSee('Of a seller');
        $this->post(self::LIST, ['lines' => [$this->line(601, supplier: $ours->id, quantity: 3), $this->line(501, supplier: $theirs->id, quantity: 3)]]);
        $this->post(self::LIST . '/terms', ['product_id' => 601, 'supplier_id' => $ours->id, 'carton_of' => 6]);
        $this->post(self::LIST . '/terms', ['product_id' => 501, 'supplier_id' => $theirs->id, 'carton_of' => 6]);

        $this->assertSame([0, 0], [PurchaseOrder::count(), PurchaseTerm::count()]);
    }

    public function test_opening_the_list_counts_nothing_and_the_first_count_is_asked_for(): void
    {
        $this->sells(id: 501, left: 0, aDay: 1);
        $this->asTheAdmin()->get(self::LIST)->assertOk()->assertSee('suggested/count')->assertDontSee('Goods 501');
        $this->assertSame(0, DB::table('sales_paces')->count());

        $this->post(self::LIST . '/count')->assertRedirect();

        $this->get(self::LIST)->assertSee('Goods 501')->assertDontSee('suggested/count');
    }

    public function test_the_terms_of_a_supplier_change_the_number_and_a_product_has_one_usual_supplier(): void
    {
        [$rose, $oud] = [$this->supplierCalled('Rose'), $this->supplierCalled('Oud')];
        $this->sells(id: 501, left: 0, aDay: 1);
        $this->countThePaces();
        $this->asTheAdmin();
        $this->post(self::LIST . '/terms', ['product_id' => 501, 'supplier_id' => $rose->id, 'smallest_order' => 10, 'is_usual' => 1]);
        $this->post(self::LIST . '/terms', ['product_id' => 501, 'supplier_id' => $oud->id, 'carton_of' => 24, 'is_usual' => 1]);

        $this->assertSame([$oud->id], PurchaseTerm::where('is_usual', true)->pluck('supplier_id')->all());
        // 44 pieces for 44 days, in cartons of 24.
        $this->assertSame(48, $this->advice()['501|']['advice']->number);
    }

    public function test_the_kind_that_was_ordered_is_the_kind_that_comes_in(): void
    {
        $supplier = $this->supplierCalled('Rose');
        $this->goods(id: 501, left: 0, kinds: ['Red' => 0, 'Blue' => 90]);
        foreach (range(1, 60) as $day) {
            $this->sold(501, 1, $day, 'Red');
        }
        $this->countThePaces();
        $this->asTheAdmin()->post(self::LIST, ['lines' => [$this->line(501, supplier: $supplier->id, quantity: 44, more: ['variant' => 'Red'])]]);
        $order = PurchaseOrder::sole();
        $this->get("/admin/marketplace/purchase-orders/{$order->id}")->assertOk()->assertSee('Red');

        $orders = app(PurchaseOrderService::class);
        $orders->place($order);
        $orders->receiveAll($order->fresh(), 1);

        $pieces = collect(json_decode(DB::table('products')->where('id', 501)->value('variation'), true))->pluck('qty', 'type');
        $this->assertSame([44, 90], [$pieces['Red'], $pieces['Blue']]);
    }

    public function test_an_employee_of_one_country_sees_and_orders_only_its_goods(): void
    {
        $supplier = $this->supplierCalled('Rose');
        $this->sells(id: 501, left: 0, aDay: 1);
        $this->sells(id: 502, left: 0, aDay: 1, more: ['storefront_country' => 'KW']);
        $this->countThePaces();
        config(['gcc.staff.country_scopes' => true]);
        DB::table('admin_roles')->insert(['id' => 92, 'name' => 'Kuwait', 'module_access' => json_encode(['marketplace', 'dashboard']), 'status' => 1]);
        $this->shop->row('admins', WholeShop::PLATFORM, ['id' => 92, 'name' => 'Employee', 'email' => 'employee@example.test', 'admin_role_id' => 92, 'status' => 1]);
        DB::table('admin_country_scopes')->insert(['admin_id' => 92, 'country' => 'KW']);
        $this->actingAs(Admin::findOrFail(92), 'admin');

        $this->get(self::LIST)->assertOk()->assertSee('Goods 502')->assertDontSee('Goods 501');
        $this->post(self::LIST, ['lines' => [$this->line(501, supplier: $supplier->id, quantity: 5)]])->assertNotFound();
        $this->post(self::LIST . '/terms', ['product_id' => 501, 'supplier_id' => $supplier->id])->assertNotFound();
        $this->assertSame(0, PurchaseOrder::count());
        $this->post(self::LIST, ['lines' => [$this->line(502, supplier: $supplier->id, quantity: 5)]])->assertRedirect();
        $this->assertSame([502], PurchaseOrder::with('items')->sole()->items->pluck('product_id')->all());
    }

    public function test_the_sheet_holds_the_lines_of_the_page(): void
    {
        $this->sells(id: 501, left: 20, aDay: 2);
        $this->countThePaces();
        Excel::fake();

        $this->asTheAdmin()->get(self::LIST . '/export')->assertOk();

        Excel::assertDownloaded('what-to-order.xlsx', static function ($sheet): bool {
            $page = $sheet->view()->render();

            return str_contains($page, 'Goods 501') && str_contains($page, '68');
        });
    }

    public function test_a_seller_sees_their_own_goods_only_and_only_where_the_administration_lets_them(): void
    {
        $this->sells(id: 501, left: 0, aDay: 1);
        $this->sells(id: 601, left: 0, aDay: 1, more: ['added_by' => 'seller', 'user_id' => WholeShop::SHOP_ID]);
        $this->sells(id: 602, left: 0, aDay: 1, more: ['added_by' => 'seller', 'user_id' => WholeShop::OTHER_SHOP_ID]);
        $this->countThePaces();
        $this->actingAs(Seller::findOrFail(WholeShop::SHOP_ID), 'seller');

        $this->get('/vendor/inventory/to-order')->assertNotFound();
        $this->get('/vendor/inventory/to-order/export')->assertNotFound();
        $this->get('/vendor/inventory')->assertOk()->assertDontSee('inventory/to-order');

        $this->suggestions(isOn: true, forSellers: true);
        $this->get('/vendor/inventory/to-order')->assertOk()->assertSee('Goods 601')->assertSee('44')->assertDontSee('Goods 602')->assertDontSee('Goods 501');
        $this->get('/vendor/inventory')->assertSee('inventory/to-order');

        $this->suggestions(isOn: false, forSellers: true);
        $this->get('/vendor/inventory/to-order')->assertNotFound();
    }

    public function test_the_start_page_and_the_letter_of_the_morning_name_how_many(): void
    {
        $this->sells(id: 501, left: 0, aDay: 1);
        $this->countThePaces();
        $this->asTheAdmin()->get('/admin/dashboard')->assertOk()->assertSee('To order from your suppliers');

        Mail::fake();
        DB::table('business_settings')->where('type', 'like', 'low_stock_letter%')->delete();
        DB::table('business_settings')->insert([['type' => LowShelves::SETTING, 'value' => LowShelves::DAILY], ['type' => LowShelves::ADDRESS, 'value' => 'house@example.test']]);
        cacheRemoveByType(type: 'business_settings');
        app(LowShelves::class)->sendWhatIsDue();
        Mail::assertSent(static fn (LowShelvesMail $letter): bool => $letter->toOrder === 1 && str_contains($letter->render(), 'To order from your suppliers (1)'));
        $this->assertSame(1, app(BuyingDesk::class)->howMany());
    }

    private function asTheAdmin(): self
    {
        return $this->actingAs(Admin::query()->withoutGlobalScopes()->findOrFail(1), 'admin');
    }

    /** @param array<string, mixed> $more */
    private function sells(int $id, int $left, int $aDay, array $more = []): void
    {
        $this->goods(id: $id, left: $left, more: $more);
        foreach (range(1, 60) as $day) {
            $this->sold(productId: $id, pieces: $aDay, daysAgo: $day);
        }
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function line(int $productId, int $supplier, int $quantity, array $more = []): array
    {
        return $more + ['take' => 1, 'product_id' => $productId, 'variant' => '', 'quantity' => $quantity, 'supplier_id' => $supplier, 'held' => 0];
    }
}
