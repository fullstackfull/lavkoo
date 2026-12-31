<?php

namespace Tests\Feature\Performance;

use App\Console\ScheduleDefinition;
use App\Jobs\WriteALongSheet;
use App\Models\LongSheet;
use App\Services\Documents\LongSheets;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Security\VendorPanelTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\FillsMissingTables;

/** A list of more than a thousand lines is written behind the shop once the owner has it so, and is the very list its reader would have got. */
class ALongListIsWrittenBehindTheShopTest extends VendorPanelTestCase
{
    use BuildsAdminEmployees;
    use FillsMissingTables;

    private const LIST = '/vendor/products/export-excel/approved';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Schema::dropIfExists('long_sheets');
        (require database_path('migrations/2027_05_08_100100_keep_the_long_sheets_that_are_written_later.php'))->up();
        $this->buildStaffTables();
        foreach (['tags', 'product_tag'] as $table) {
            Schema::dropIfExists($table);
            Schema::create($table, static function (Blueprint $columns): void {
                $columns->id();
                $columns->string('tag')->nullable();
                $columns->unsignedBigInteger('tag_id')->nullable();
                $columns->unsignedBigInteger('product_id')->nullable();
            });
        }
        $this->fillMissingTables(static fn () => DB::table('currencies')->insert(['id' => 1, 'name' => 'Money', 'symbol' => 'M', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1]));
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => '1']);
        $this->whatWasRememberedIsForgotten();
    }

    /** All but the answer of a shop with no tax set up, whose tables are not here. */
    private function whatWasRememberedIsForgotten(): void
    {
        $tax = Cache::get('tax_system_type_vendor_with_vat');
        Cache::flush();
        Cache::put('tax_system_type_vendor_with_vat', $tax, 3600);
    }

    private function longListsAreWrittenLater(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => LongSheets::SETTING], ['value' => '1']);
        $this->whatWasRememberedIsForgotten();
    }

    private function theSellerHasGoods(int $count, int $from = 1000): void
    {
        foreach (array_chunk(range($from, $from + $count - 1), 20) as $ids) {
            DB::table('products')->insert(array_map(static fn (int $id): array => [
                'id' => $id, 'user_id' => self::SELLER, 'added_by' => 'seller', 'name' => "Cream $id", 'slug' => "cream-$id", 'code' => "C$id",
                'images' => '[]', 'thumbnail' => 'thumbnail.png', 'category_ids' => '[]', 'colors' => '[]', 'variation' => '[]', 'choice_options' => '[]',
                'attributes' => '[]', 'unit_price' => 100, 'current_stock' => 5, 'status' => 1, 'request_status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ], $ids));
        }
    }

    private function askForTheList()
    {
        return $this->fillMissingTables(fn () => $this->get(self::LIST));
    }

    /** What the clock of the shop does, for a server without a worker. */
    private function theClockRuns(): void
    {
        $this->fillMissingTables(function () {
            $this->artisan('sheets:write')->assertSuccessful();

            return response('');
        });
    }

    public function test_every_list_is_answered_at_once_while_it_is_off(): void
    {
        $this->theSellerHasGoods(count: LongSheets::LINES + 1);

        $this->signInAs(self::SELLER)->askForTheList()->assertOk()->assertDownload();
        $this->assertSame(0, LongSheet::count());
        $this->assertStringNotContainsString('sheets:write', $this->theClock());
    }

    public function test_a_list_that_is_not_long_is_answered_at_once(): void
    {
        $this->longListsAreWrittenLater();
        $this->theSellerHasGoods(count: 3);

        $this->signInAs(self::SELLER)->askForTheList()->assertOk()->assertDownload();
        $this->assertStringContainsString('sheets:write', $this->theClock());
    }

    public function test_a_long_list_waits_for_its_reader_and_holds_all_their_goods(): void
    {
        $this->longListsAreWrittenLater();
        $this->theSellerHasGoods(count: LongSheets::LINES + 1);

        $this->signInAs(self::SELLER)->askForTheList()->assertRedirect(route('vendor.long-sheets.index'));
        $this->askForTheList()->assertRedirect(route('vendor.long-sheets.index'));
        $sheet = LongSheet::sole();
        $this->assertSame([LongSheet::WAITING, 'seller', self::SELLER, null], [$sheet->status, $sheet->panel, $sheet->user_id, $sheet->staff_id]);
        $this->assertStringNotContainsString('login_seller', DB::table('long_sheets')->value('asked_with'), 'the session is kept encrypted');

        $this->theClockRuns();

        $sheet->refresh();
        $this->assertSame([LongSheet::READY, null], [$sheet->status, $sheet->asked_with]);
        $names = implode('|', array_merge(...IOFactory::load(Storage::disk('local')->path($sheet->path))->getActiveSheet()->toArray()));
        foreach (['Own product', 'Cream 1000', 'Cream 2000'] as $its) {
            $this->assertStringContainsString($its, $names);
        }
        $this->assertStringNotContainsString('Other sellers product', $names);
        $this->assertStringNotContainsString('In-house product', $names);

        $this->signInAs(self::SELLER)->get(route('vendor.long-sheets.download', ['id' => $sheet->id]))->assertOk()->assertDownload($sheet->name);
        $this->signInAs(self::OTHER_SELLER)->get(route('vendor.long-sheets.download', ['id' => $sheet->id]))->assertNotFound();
    }

    public function test_a_person_of_the_team_fetches_their_own_list_and_only_while_they_may_see_it(): void
    {
        $this->longListsAreWrittenLater();
        $staff = $this->insertStaffMember(name: 'mona', permissions: ['products.view', 'products.manage']);
        $sheet = LongSheet::create([
            'panel' => 'seller', 'user_id' => self::SELLER, 'staff_id' => $staff, 'address' => url(self::LIST), 'address_hash' => 'a', 'lines' => 1001,
            'status' => LongSheet::READY, 'name' => 'list.xlsx', 'path' => 'long-sheets/1-a',
        ]);
        Storage::disk('local')->put('long-sheets/1-a', 'sheet');
        $address = route('vendor.long-sheets.download', ['id' => $sheet->id]);

        $this->signInAsStaff($staff)->get($address)->assertOk();
        $this->signInAsStaff($this->insertStaffMember(name: 'omar', permissions: ['products.view', 'products.manage']))->get($address)->assertNotFound();

        DB::table('seller_roles')->update(['permissions' => '[]']);
        $this->signInAsStaff($staff)->get($address)->assertForbidden();
    }

    public function test_an_employee_of_the_platform_fetches_their_list_only_while_their_role_holds_it(): void
    {
        $this->longListsAreWrittenLater();
        $employee = $this->employeeHolding(modules: ['catalog']);
        $sheet = LongSheet::create([
            'panel' => 'admin', 'user_id' => $employee->id, 'address' => url('/admin/products/export-excel/in-house?searchValue=cream'), 'address_hash' => 'a', 'lines' => 1001,
            'status' => LongSheet::READY, 'name' => 'list.xlsx', 'path' => 'long-sheets/1-a',
        ]);
        Storage::disk('local')->put('long-sheets/1-a', 'sheet');
        $fetch = fn () => $this->fillMissingTables(fn () => $this->actingAs($employee->fresh(), 'admin')->get(route('admin.long-sheets.download', ['id' => $sheet->id])));

        $fetch()->assertOk();
        DB::table('admin_roles')->where('id', $employee->admin_role_id)->update(['module_access' => json_encode(['orders'])]);
        $this->app->forgetScopedInstances();
        $fetch()->assertForbidden();
    }

    public function test_an_employee_fetches_their_list_only_while_their_countries_are_those_it_was_written_with(): void
    {
        $this->longListsAreWrittenLater();
        Schema::dropIfExists('admin_country_scopes');
        foreach (['2026_11_28_100000_create_admin_country_scopes_table', '2026_12_29_100100_add_grant_trail_to_admin_country_scopes'] as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        Schema::hasColumn('products', 'storefront_country') || (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        StaffCountryScope::forgetTheSchema();
        config([StaffCountryScope::SWITCH => true]);
        $employee = $this->employeeHolding(modules: ['catalog']);
        $holds = static fn (string $country) => DB::table('admin_country_scopes')->insert(['admin_id' => $employee->id, 'country' => $country, 'created_at' => now(), 'updated_at' => now()]);
        $holds('SA');
        $holds('KW');
        DB::table('products')->insert(array_map(static fn (int $id): array => [
            'id' => $id, 'user_id' => 1, 'added_by' => 'admin', 'name' => "Cream $id", 'slug' => "cream-$id", 'code' => "C$id", 'images' => '[]', 'thumbnail' => 'thumbnail.png', 'category_ids' => '[]', 'colors' => '[]',
            'variation' => '[]', 'choice_options' => '[]', 'attributes' => '[]', 'unit_price' => 100, 'current_stock' => 5, 'status' => 1, 'request_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], range(5000, 5000 + LongSheets::LINES)));
        $this->fillMissingTables(fn () => $this->actingAs($employee, 'admin')->get('/admin/products/export-excel/in-house'))->assertRedirect(route('admin.long-sheets.index'));
        $this->theClockRuns();
        $sheet = LongSheet::sole();
        $this->assertSame(LongSheet::READY, $sheet->status);
        $this->assertSame(['countries' => ['KW', 'SA']], $sheet->asked_with, 'nothing of the session is left');
        $fetch = function () use ($employee, $sheet) {
            $this->app->forgetScopedInstances();

            return $this->fillMissingTables(fn () => $this->actingAs($employee->fresh(), 'admin')->get(route('admin.long-sheets.download', ['id' => $sheet->id])));
        };

        $fetch()->assertOk();
        DB::table('admin_country_scopes')->where('country', 'KW')->delete();
        $fetch()->assertNotFound();
        $holds('KW');
        $fetch()->assertOk();
    }

    public function test_a_worker_is_handed_the_number_of_the_sheet_and_nothing_else(): void
    {
        $this->longListsAreWrittenLater();
        $this->theSellerHasGoods(count: LongSheets::LINES + 1);
        config(['queue.default' => 'database']);
        Queue::fake();

        $this->signInAs(self::SELLER)->askForTheList()->assertRedirect();

        Queue::assertPushed(WriteALongSheet::class, static fn (WriteALongSheet $job): bool => $job->sheetId === LongSheet::sole()->id);
    }

    public function test_a_sheet_whose_asker_is_gone_fails_and_the_next_is_written(): void
    {
        $this->longListsAreWrittenLater();
        $this->theSellerHasGoods(count: LongSheets::LINES + 1);
        $this->signInAs(self::SELLER)->askForTheList()->assertRedirect();
        $gone = LongSheet::create(['asked_with' => ['session' => [], 'ip' => '127.0.0.1']] + LongSheet::sole()->replicate()->toArray());

        $this->theClockRuns();

        $this->assertSame([LongSheet::READY, LongSheet::FAILED], [LongSheet::find($gone->id - 1)->status, $gone->refresh()->status]);
    }

    public function test_a_file_is_taken_away_when_its_days_are_over(): void
    {
        $this->longListsAreWrittenLater();
        $of = static fn (string $path): array => ['panel' => 'admin', 'user_id' => 1, 'address' => url('/admin'), 'address_hash' => $path, 'status' => LongSheet::READY, 'path' => $path];
        LongSheet::create($of('long-sheets/old'))->forceFill(['created_at' => now()->subDays(LongSheets::DAYS_KEPT)->subMinute()])->save();
        LongSheet::create($of('long-sheets/new'));
        Storage::disk('local')->put('long-sheets/old', 'a');
        Storage::disk('local')->put('long-sheets/new', 'b');

        $this->artisan('sheets:write')->assertSuccessful();

        $this->assertSame(['long-sheets/new'], LongSheet::pluck('path')->all());
        $this->assertSame(['long-sheets/new'], Storage::disk('local')->allFiles());
    }

    /** What the clock would start. */
    private function theClock(): string
    {
        $schedule = new Schedule();
        ScheduleDefinition::define($schedule);

        return implode("\n", array_map(static fn ($event): string => $event->filtersPass(app()) ? (string) $event->command : '', $schedule->events()));
    }
}
