<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\Odoo\OdooPolicy;
use App\Models\OdooSetAside;
use App\Models\OdooStockPlace;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Storefront\StorefrontResolver;
use BackedEnum;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsAuditLogTable;

/** A person decides in the panel who counts a shelf, how sales are told, and what becomes of what was set aside. */
class ThePagesOfStockAndOrdersTest extends AdminPagesTestCase
{
    use BuildsAuditLogTable;
    use TellsOfOrders;

    private const PAGES = ['shelves', 'sales', 'deliveries', 'aside'];

    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildAuditLogTable();
    }

    public function test_before_the_tables_are_there_every_page_says_so(): void
    {
        foreach (self::PAGES as $page) {
            $this->get($this->to($page))->assertOk()->assertSee(translate('this_part_is_not_installed_yet'));
        }
    }

    public function test_whoever_may_not_see_the_costs_sees_none_of_it_and_changes_nothing(): void
    {
        $this->shareOrdersWithOdoo();
        $shelf = $this->ownLocation()->id;
        $this->actingAs(Admin::findOrFail(4), 'admin');
        foreach (self::PAGES as $page) {
            $this->get($this->to($page))->assertRedirect();
        }
        $this->post($this->to('shelf.save', $shelf), $this->shelfForm())->assertRedirect();
        $this->assertSame(0, OdooStockPlace::query()->count());

        $this->actingAs(Admin::findOrFail(5), 'admin');
        $this->get($this->to('shelves'))->assertOk();
    }

    public function test_every_address_of_the_part_stands_behind_the_panel_and_its_permission(): void
    {
        $ours = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route): bool => str_starts_with((string) $route->getName(), 'admin.odoo.stock-and-orders.'));
        $this->assertCount(12, $ours);
        foreach ($ours as $route) {
            $this->assertEmpty(array_diff(['admin', 'module:operational_costs'], $route->gatherMiddleware()), (string) $route->getName());
        }
    }

    public function test_a_shelf_is_decided_handed_to_odoo_and_given_back(): void
    {
        $this->shareOrdersWithOdoo();
        $shelf = $this->ownLocation()->id;
        $this->get($this->to('shelves'))->assertOk()->assertSee(translate('the_store_counts_this_shelf'));
        $this->get($this->to('shelf', $shelf))->assertOk()->assertSee(translate('one_owner_for_each_step'));

        $this->post($this->to('shelf.open', $shelf))->assertRedirect();
        $this->assertToastContains(translate('say_first_that_odoo_keeps_this_balance'));
        $this->forgetToasts();

        $this->post($this->to('shelf.save', $shelf), ['remote_unfit_location_id' => self::STOCK] + $this->shelfForm())->assertSessionHasErrors('remote_unfit_location_id');
        $this->post($this->to('shelf.save', $shelf), ['shipping_owner' => 'undecided'] + $this->shelfForm())->assertSessionHasNoErrors();
        $this->post($this->to('shelf.open', $shelf));
        $this->assertToastContains(translate('name_who_does_each_stage_first'));
        $this->assertFalse(OdooStockPlace::query()->sole()->isOpen());
        $this->forgetToasts();

        $this->post($this->to('shelf.save', $shelf), $this->shelfForm())->assertSessionHasNoErrors();
        $this->post($this->to('shelf.open', $shelf));
        $place = OdooStockPlace::query()->sole();
        $this->assertSame([true, KeptBy::Odoo], [$place->isOpen(), $place->shipping_owner]);
        $this->get($this->to('shelf', $shelf))->assertOk()->assertSee(translate('not_heard_yet'))->assertDontSee(translate('too_old_and_not_sold'));

        $this->hear($place);
        $this->get($this->to('shelf', $shelf))->assertOk()->assertSee(translate('what_lies_on_the_shelf'))->assertSee(translate('free_to_sell'))->assertDontSee(translate('too_old_and_not_sold'));
        $this->travel(61)->minutes();
        $this->get($this->to('shelf', $shelf))->assertSee(translate('too_old_and_not_sold'));
        $this->get($this->to('shelves'))->assertOk()->assertSee(translate('odoo_counts_this_shelf'));

        $this->post($this->to('shelf.save', $shelf), $this->shelfForm());
        $this->assertToastContains(translate('close_the_place_before_changing_it'));
        $this->post($this->to('shelf.close', $shelf));
        $this->assertFalse(OdooStockPlace::query()->sole()->isOpen());
    }

    public function test_the_names_are_read_when_somebody_presses_and_never_while_a_page_opens(): void
    {
        $this->shareOrdersWithOdoo();
        $shelf = $this->ownLocation()->id;
        $this->odoo->shapes['stock.location']['complete_name'] = ['type' => 'char'];
        $this->odoo->put('stock.location', ['complete_name' => 'WH/Stock'], self::STOCK);
        $asked = count($this->odoo->calls ?? []);
        $this->get($this->to('shelf', $shelf))->assertOk()->assertDontSee('WH/Stock');
        $this->get($this->to('sales'))->assertOk();
        $this->assertSame($asked, count($this->odoo->calls ?? []));

        $this->post($this->to('names', $this->scope->id))->assertRedirect();
        $this->assertToastContains(translate('the_names_were_read_from_odoo'));
        $this->get($this->to('shelf', $shelf))->assertOk()->assertSee('WH/Stock');
    }

    public function test_what_is_decided_about_sales_is_kept_once_and_opens_nothing(): void
    {
        $this->shareOrdersWithOdoo();
        $policy = $this->salesPolicy();
        $stood = $policy->fresh()->only(['direction', 'is_open', 'starts_on']);
        $form = ['scope' => $this->scope->id, 'version' => $policy->version, 'confirm_when' => SalePolicy::PAID, 'unrecorded_tax' => 'number', 'unrecorded_tax_id' => 41, 'discount_product_id' => self::DISCOUNT,
            'shipping_product_id' => self::SHIPPING, 'guest_partner_id' => self::PARTNER, 'tells_till' => '1', 'mark_field' => 'x_channel', 'mark_value' => 'KW-SHOP'];
        $this->get($this->to('sales'))->assertOk()->assertDontSee(translate('still_to_be_decided'))->assertSee('<option value="placed" selected', false)->assertSee('<option value="again" selected', false)->assertSee('<option value="cancel" selected', false);
        $this->get($this->to('sales'))->assertSeeInOrder(['id="tells_seller" name="tells_seller" value="1" checked', 'id="tells_till" name="tells_till" value="1" checked', 'id="tells_marketplace" name="tells_marketplace" value="1" checked'], false)
            ->assertSee(route('admin.accounting.odoo.documents.choices.index', ['scope' => $this->scope->id]), false);
        $policy->update(['settings' => [SalePolicy::SHIPPING_PRODUCT => self::SHIPPING]]);
        $this->get($this->to('sales'))->assertOk()->assertSee(translate('still_to_be_decided'));

        $this->post($this->to('sales.save'), ['guest_partner_id' => 777] + $form)->assertSessionHasErrors('guest_partner_id');
        $this->post($this->to('sales.save'), ['mark_field' => 'x_nowhere'] + $form)->assertSessionHasErrors('mark_field');
        $this->post($this->to('sales.save'), ['mark_value' => ''] + $form)->assertSessionHasErrors('mark_value');
        $this->post($this->to('sales.save'), $form)->assertSessionHasNoErrors();

        $kept = OdooPolicy::query()->findOrFail($policy->id);
        $this->assertSame([SalePolicy::PAID, 41, true, 'KW-SHOP', $policy->version + 1], [
            data_get($kept->settings, SalePolicy::CONFIRM_WHEN), data_get($kept->settings, SalePolicy::UNRECORDED_TAX), data_get($kept->settings, SalePolicy::TELLS . '.till'), data_get($kept->settings, 'from_odoo.mark_value'), $kept->version,
        ]);
        $this->assertSame([false, false], [data_get($kept->settings, SalePolicy::TELLS . '.seller'), data_get($kept->settings, SalePolicy::TELLS . '.marketplace')], 'a switch turned off stays off');
        $this->assertNull($kept->previewed_at, 'other sales would be taken in than those somebody looked at');
        $this->assertEquals($stood, $kept->only(array_keys($stood)));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'odoo.sale_settings_saved')->count());
        $this->get($this->to('sales'))->assertOk()->assertSee('KW-SHOP');

        $this->post($this->to('sales.save'), ['confirm_when' => SalePolicy::NEVER] + $form)->assertSessionHasErrors('version');
        $this->assertSame(SalePolicy::PAID, data_get($kept->fresh()->settings, SalePolicy::CONFIRM_WHEN));
    }

    public function test_a_marked_sale_becomes_one_order_when_a_person_says_so_however_often_it_is_pressed(): void
    {
        $aside = $this->aSaleThatWaits();
        $this->get($this->to('aside'))->assertOk()->assertSee(translate('odoo_reason_began_in_odoo'))->assertSee(translate('make_an_order_of_it'));

        for ($time = 1; $time <= 3; $time++) {
            $this->post($this->to('aside.order', $aside->id))->assertRedirect();
        }
        $this->assertSame([1, 8], [DB::table('orders')->count(), $this->inTheStore()]);
        $this->assertSame([OdooSetAside::TAKEN, 1], [$aside->fresh()->state, $aside->fresh()->decided_by]);
        $this->assertToastContains(translate('odoo_reason_decided_already'));
        $this->get($this->to('aside') . '?state=taken')->assertOk()->assertSee(translate('made_an_order'));
    }

    public function test_a_sale_that_lost_its_mark_meanwhile_is_not_taken_in_and_one_that_was_left_is_not_asked_about_again(): void
    {
        $aside = $this->aSaleThatWaits();
        $sale = (int) explode(':', $aside->subject)[1];
        $this->odoo->put('sale.order', ['x_channel' => 'BH-SHOP'], $sale);
        $this->post($this->to('aside.order', $aside->id));
        $this->assertToastContains(translate('odoo_reason_not_of_this_shop_any_more'));
        $this->assertSame([0, OdooSetAside::OPEN], [DB::table('orders')->count(), $aside->fresh()->state]);

        $this->odoo->put('sale.order', ['x_channel' => 'KW-SHOP'], $sale);
        $this->post($this->to('aside.leave', $aside->id));
        app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertSame([0, OdooSetAside::LEFT, 0], [DB::table('orders')->count(), $aside->fresh()->state, OdooSetAside::query()->where('state', OdooSetAside::OPEN)->count()]);
        $this->get($this->to('aside') . '?state=left')->assertOk();
    }

    public function test_deliveries_are_found_by_their_numbers(): void
    {
        $this->shareOrdersWithOdoo();
        $this->openPlace();
        $this->setOdooPolicy($this->scope, OdooDomain::Fulfilment, SyncDirection::Both);
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        $this->place();
        $this->tell();
        $sale = $this->saleOf(Refs::order(100))['id'];
        $picking = $this->odoo->pickingOf($sale);
        $this->odoo->put('stock.picking', ['carrier_tracking_ref' => 'T-77'], $picking);
        $this->odoo->validate($picking);
        app(HearingRun::class)->run(evenIfNotDue: true);

        $this->get($this->to('deliveries'))->assertOk()->assertSee('OUT/' . $picking)->assertSee('T-77')->assertSee(translate('odoo_delivery_done'));
        $this->get($this->to('deliveries') . '?searchValue=T-77')->assertOk()->assertSee('OUT/' . $picking);
        $this->get($this->to('deliveries') . '?searchValue=T-78')->assertOk()->assertDontSee('OUT/' . $picking);
    }

    private function aSaleThatWaits(): OdooSetAside
    {
        $this->shareOrdersWithOdoo(['from_odoo' => ['mark_field' => 'x_channel', 'mark_value' => 'KW-SHOP']]);
        DB::table('odoo_scopes')->update(['storefront_country' => StorefrontResolver::fromConfig()->defaultCountry()]);
        DB::table('currencies')->insertOrIgnore([['code' => 'KWD', 'name' => 'Dinar', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1]]);
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => DB::table('currencies')->where('code', 'KWD')->value('id')]);
        cache()->flush();
        $this->odoo->put('product.product', ['uom_id' => 1], self::REMOTE_PRODUCT);
        if (!Schema::hasColumn('orders', 'transaction_ref')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->string('transaction_ref')->nullable());
        }
        $this->openPlace();
        $sale = $this->odoo->newSale(
            lines: [['product_id' => self::REMOTE_PRODUCT, 'product_uom_qty' => 2, 'price_unit' => 1.25, 'tax_ids' => [[6, 0, [self::REMOTE_TAX]]], 'product_uom_id' => 1, 'display_type' => false]],
            values: ['partner_id' => self::PARTNER, 'x_channel' => 'KW-SHOP'],
        );
        $this->odoo->confirmSale($sale);
        app(HearingRun::class)->run(evenIfNotDue: true);

        return OdooSetAside::query()->where('reason', 'began_in_odoo')->sole();
    }

    /** @return array<string, mixed> */
    private function shelfForm(): array
    {
        return array_map(static fn (mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value, $this->decided()) + ['when_silent' => 'refuse', 'silent_margin' => '', 'shelf_life_days' => ''];
    }

    private function to(string $page, ?int $id = null): string
    {
        return route('admin.odoo.stock-and-orders.' . $page, $id);
    }
}
