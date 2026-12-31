<?php

namespace Tests\Feature\Catalog;

use App\Models\InventoryLocation;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\Catalog\Works\AskerOfAWork;
use App\Services\Catalog\Works\ProductWorks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Pos\PosTillTestCase;
use Tests\Support\BuildsInventoryHolds;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\FillsMissingTables;

/** A work on many products goes on after the page was closed, under the account, the role and the countries its employee has at that moment. */
final class AWorkOnManyProductsReadsItsAskerAgainTest extends PosTillTestCase
{
    use BuildsInventoryHolds;
    use BuildsStaffScopeWorld;
    use FillsMissingTables;

    private const MASTER = 1;

    private const EMPLOYEE = 2;

    /** What the menu beside every page counts products by. */
    private const READ_BY_THE_MENU = ['is_shipping_cost_updated'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInventoryTables();
        DB::table('inventory_locations')->updateOrInsert(['id' => 1], ['code' => 'OWN', 'name' => 'Shelf', 'type' => InventoryLocation::TYPE_OWN, 'source_of_truth' => InventoryLocation::TRUTH_PLATFORM, 'is_active' => 1]);
        (require database_path('migrations/2027_05_10_100100_create_the_works_on_many_products.php'))->up();
        $this->buildStaffAdminTables();
        $this->runStaffScopeMigration();
        if (!Schema::hasColumn('products', 'storefront_country')) {
            (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        }
        foreach (self::READ_BY_THE_MENU as $column) {
            Schema::hasColumn('products', $column) || Schema::table('products', static fn (Blueprint $table) => $table->integer($column)->nullable());
        }
        $this->shelfProduct(id: 1, stock: 10, price: 40);
        $this->shelfProduct(id: 2, stock: 10, price: 40);
        DB::table('products')->where('id', 1)->update(['storefront_country' => 'SA']);
        DB::table('products')->where('id', 2)->update(['storefront_country' => 'KW']);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['SA', 'KW']);
        $this->signInAsStaff(self::EMPLOYEE);
    }

    public function test_every_line_is_done_while_nothing_changed(): void
    {
        $work = $this->goOn($this->ask());

        $this->assertSame([ProductWork::FINISHED, 2, 0, null], [$work->state, $work->done, $work->refused, $work->whyItStopped()]);
        $this->assertSame([44.0, 44.0], [$this->priceOf(1), $this->priceOf(2)]);
    }

    public function test_a_line_of_a_country_no_longer_held_is_refused_and_the_rest_goes_on(): void
    {
        $work = $this->ask();
        DB::table('admin_country_scopes')->where(['admin_id' => self::EMPLOYEE, 'country' => 'KW'])->delete();
        $work = $this->goOn($work);

        $this->assertSame([ProductWork::FINISHED, 1, 1, null], [$work->state, $work->done, $work->refused, $work->whyItStopped()]);
        $this->assertSame([44.0, 40.0], [$this->priceOf(1), $this->priceOf(2)]);
        $this->assertSame([ProductWorkLine::REFUSED, AskerOfAWork::OTHER_COUNTRY], array_values($work->lines()->where('product_id', 2)->sole()->only(['state', 'reason'])));
        $this->page($work)->assertSee(translate(AskerOfAWork::OTHER_COUNTRY));
    }

    public function test_what_is_taken_back_stays_as_it_is_in_a_country_no_longer_held(): void
    {
        $work = $this->goOn($this->ask());
        $this->post(route('admin.products.in-bulk.take-back', $work))->assertRedirect();
        DB::table('admin_country_scopes')->where(['admin_id' => self::EMPLOYEE, 'country' => 'KW'])->delete();
        $work = $this->goOn($work);

        $this->assertSame([40.0, 44.0], [$this->priceOf(1), $this->priceOf(2)]);
        $this->assertSame([ProductWorkLine::TAKEN_BACK, ProductWorkLine::KEPT], $work->lines()->orderBy('product_id')->pluck('state')->all());
    }

    public function test_a_new_product_begins_only_in_a_country_that_is_held(): void
    {
        $work = app(ProductWorks::class)->start(
            kind: ProductWork::SHEET, settings: ['country' => 'KW', 'shop_id' => null, 'columns' => ['name']], lines: [['line' => 2, 'name' => 'New', 'asked' => ['cells' => ['name' => 'New'], 'variant' => null, 'is_new' => true]]],
            by: ['admin_id' => self::EMPLOYEE, 'by_name' => 'Sara'],
        );
        DB::table('admin_country_scopes')->where(['admin_id' => self::EMPLOYEE, 'country' => 'KW'])->delete();
        $work = $this->goOn($work);

        $this->assertSame([AskerOfAWork::OTHER_COUNTRY], $work->lines()->pluck('reason')->all());
        $this->assertSame(2, DB::table('products')->count());
    }

    /** @return array<string, array{0: callable(): mixed, 1: string}> */
    public static function whatEndsAWork(): array
    {
        return [
            'the employee is gone' => [static fn () => DB::table('admins')->where('id', self::EMPLOYEE)->delete(), AskerOfAWork::HAS_NO_ACCOUNT],
            'the account is closed' => [static fn () => DB::table('admins')->where('id', self::EMPLOYEE)->update(['status' => 0]), AskerOfAWork::HAS_NO_ACCOUNT],
            'the role is switched off' => [static fn () => DB::table('admin_roles')->where('id', 2)->update(['status' => 0]), AskerOfAWork::MAY_NOT],
            'the role holds other pages now' => [static fn () => DB::table('admin_roles')->where('id', 2)->update(['module_access' => json_encode(['orders'])]), AskerOfAWork::MAY_NOT],
        ];
    }

    #[DataProvider('whatEndsAWork')]
    public function test_the_work_stops_and_its_page_says_why(callable $happens, string $why): void
    {
        $work = $this->ask();
        $happens();
        $work = $this->goOn($work);

        $this->assertSame([ProductWork::FINISHED, 0, 2, $why], [$work->state, $work->done, $work->refused, $work->whyItStopped()]);
        $this->assertSame([40.0, 40.0], [$this->priceOf(1), $this->priceOf(2)]);
        $this->signInAsStaff(self::MASTER)->page($work)->assertSee(translate('it_was_stopped'))->assertSee(translate($why));
    }

    public function test_the_master_administrator_takes_back_what_somebody_who_left_had_done(): void
    {
        $work = $this->goOn($this->ask());
        DB::table('admins')->where('id', self::EMPLOYEE)->delete();
        $this->signInAsStaff(self::MASTER)->post(route('admin.products.in-bulk.take-back', $work))->assertRedirect();
        $work = $this->goOn($work);

        $this->assertSame([ProductWork::TAKEN_BACK, 40.0, 40.0], [$work->state, $this->priceOf(1), $this->priceOf(2)]);
    }

    private function ask(): ProductWork
    {
        $this->post(route('admin.products.in-bulk.store'), ['what' => 'price', 'mode' => 'up_percent', 'value' => 10])->assertRedirect();

        return ProductWork::latest('id')->firstOrFail();
    }

    /** What a worker does, where nobody is signed in. */
    private function goOn(ProductWork $work): ProductWork
    {
        return app(ProductWorks::class)->goOn(work: $work);
    }

    private function page(ProductWork $work): TestResponse
    {
        View::share('web_config', ['fav_icon' => ['path' => '/favicon.ico'], 'web_logo' => ['path' => '/logo.png'], 'company_name' => 'Shop', 'panel_sidebar_color' => null]);

        return $this->fillMissingTables(fn (): TestResponse => $this->get(route('admin.products.in-bulk.show', $work)))->assertOk();
    }

    private function priceOf(int $id): float
    {
        return (float) DB::table('products')->where('id', $id)->value('unit_price');
    }
}
