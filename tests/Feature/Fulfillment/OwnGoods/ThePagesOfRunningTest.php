<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Enums\Fulfillment\WayToShareStorage;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Product;
use App\Models\Admin;
use App\Models\CarrierCashMovement;
use App\Models\CarrierDesk;
use App\Models\CarrierGoodsClearance;
use App\Models\CarrierParcelStep;
use App\Models\CarrierParcelUnit;
use App\Models\CarrierPlace;
use App\Models\CarrierReturnedUnit;
use App\Models\CarrierStatement;
use App\Models\CarrierStatementLine;
use App\Models\ChannelBankLine;
use App\Models\InventoryLocation;
use App\Models\InventoryLocationBalance;
use App\Models\OtoGoodsKind;
use App\Models\ProviderFulfillment;
use App\Models\StockPlaceRule;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Platform\Policy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Wallet\WalletTables;

/** The pages of what comes after the booking, as somebody works through them. */
class ThePagesOfRunningTest extends OwnGoodsTestCase
{
    use BuildsAdminEmployees;

    private const DESK = 'admin.fulfillment-providers.desk.';

    private string $words;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_07_100000_create_operational_cost_tables.php', '2026_11_08_100000_add_state_before_dispute_to_operational_cost_entries.php', '2026_11_07_100200_create_inventory_and_routing_tables.php',
            '2026_11_10_100000_add_stock_allocation.php', '2026_12_27_100000_add_market_and_company_to_inventory_locations.php'] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        View::addLocation(resource_path('themes/default'));
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class, EnsureAdminStepUp::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->actingAs(Admin::findOrFail(1), 'admin');
        $this->words = (string) md5_file(base_path('resources/lang/en/new-messages.php'));
    }

    protected function tearDown(): void
    {
        $this->assertSame($this->words, md5_file(base_path('resources/lang/en/new-messages.php')), 'a page showed a word that is not in the language file');

        parent::tearDown();
    }

    public function test_how_storage_is_shared_begins_undecided_and_is_kept(): void
    {
        $this->runningAccount();
        $places = route(self::DESK . 'places', ['carrier' => self::SWIFT]);
        $say = fn (array $said) => $this->from($places)->post(route(self::DESK . 'switches', ['carrier' => self::SWIFT]), ['owner' => 'shop'] + $said);
        $this->get($places)->assertOk()->assertSee(translate('storage_shared_by'))->assertSee(translate('storage_shared_by_days_of_stock'));
        $this->assertNull(CarrierDesk::query()->sole()->storage_shared_by);

        $say(['storage_shared_by' => 'parcels_of_the_month'])->assertSessionHasNoErrors();
        $say([])->assertSessionHasNoErrors();
        $this->assertSame(WayToShareStorage::ParcelsOfTheMonth, CarrierDesk::query()->sole()->storage_shared_by, 'a form that does not ask takes no answer away');
        $say(['storage_shared_by' => 'by_weight'])->assertSessionHasErrors('storage_shared_by');
        $say(['storage_shared_by' => ''])->assertSessionHasNoErrors();
        $this->assertNull(CarrierDesk::query()->sole()->storage_shared_by);
    }

    public function test_what_a_parcel_costs_is_read_only_by_who_may_read_the_costs(): void
    {
        $parcel = $this->booked();
        DB::table('carrier_parcels')->update(['price' => '48.37', 'price_currency' => 'SAR']);
        $page = route('admin.fulfillment-providers.fulfillments.show', $parcel->id);
        $this->get($page)->assertOk()->assertSee('48.37');

        $this->actingAs($this->employeeHolding(['3rd_party_setup']), 'admin');
        $this->get($page)->assertOk()->assertSee(translate('what_was_decided_for_it'))->assertDontSee('48.37');
    }

    public function test_a_statement_goes_from_the_file_to_the_explained_difference(): void
    {
        $parcel = $this->booked();
        $file = UploadedFile::fake()->createWithContent('december.csv', "Order Number,COD Amount,Shipping Fee,Currency\n{$parcel->reference},650,20,SAR\n");
        $this->post($this->to('statements.bring'), ['sheet' => $file])->assertRedirect($this->to('statements.show', ['statement' => CarrierStatement::sole()->id]));
        $statement = CarrierStatement::sole();
        $this->get($this->to('statements.show', ['statement' => $statement->id]))->assertOk()->assertSee($parcel->reference)->assertSee(translate('it_is_right_count_it'));

        $this->post($this->to('statements.take', ['statement' => $statement->id]))->assertRedirect();
        $this->get($this->to('statements.show', ['statement' => $statement->id]))->assertOk()->assertSee(translate('what_proves_the_difference'));
        $this->post($this->to('statements.close', ['parcel' => $parcel->id]), ['proof' => 'CASE-9'])->assertRedirect();
        $this->assertSame('CASE-9', CarrierStatementLine::whereNotNull('difference_proof')->sole()->difference_proof);

        $this->get($this->to('statements'))->assertOk()->assertSee('december.csv');
        $this->post($this->to('statements.take-back', ['statement' => $statement->id]), ['because' => 'the wrong month'])->assertRedirect();
        $this->assertSame(CarrierStatement::TAKEN_BACK, $statement->refresh()->state);
    }

    public function test_an_account_that_takes_no_statements_has_no_such_page(): void
    {
        $this->runningAccount();

        $this->get($this->to('statements'))->assertNotFound();
        $this->get($this->to('places'))->assertOk()->assertSee('name="takes_statements"', false)->assertDontSee('name="writes_stock"', false)->assertDontSee(translate('its_statements'));
    }

    public function test_perfume_goes_once_somebody_wrote_where_the_company_takes_it(): void
    {
        OtoGoodsKind::create(['category_id' => 7, 'kind' => 'perfume']);
        $order = $this->orderOf([1 => [1, 100.0]]);
        DB::table('products')->update(['category_ids' => json_encode([['id' => '7', 'position' => 1]])]);
        $parcel = $this->direct($order, $this->runningAccount());
        $this->assertSame([FulfillmentStatus::Held, HoldReason::GOODS_NOT_CLEARED], [$this->release($parcel)->status, $parcel->refresh()->hold_reason]);

        $this->post($this->to('clearances'), ['kind' => 'perfume', 'from' => 'SA', 'to' => 'KW', 'proof' => 'only to Kuwait'])->assertSessionHasNoErrors();
        $this->assertSame(['SA:KW', FulfillmentStatus::Held], [CarrierGoodsClearance::sole()->road, $this->release($parcel)->status]);
        $this->post($this->to('clearances.withdraw', ['clearance' => CarrierGoodsClearance::sole()->id]))->assertRedirect();

        $this->post($this->to('clearances'), ['kind' => 'perfume', 'proof' => 'letter of 3 May'])->assertSessionHasNoErrors();
        $this->get($this->to('places'))->assertOk()->assertSee('letter of 3 May');
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($parcel)->status);

        $this->post($this->to('clearances.withdraw', ['clearance' => CarrierGoodsClearance::sole()->id]))->assertRedirect();
        $this->assertSame(0, CarrierGoodsClearance::count());
    }

    public function test_a_return_is_asked_for_and_looked_at(): void
    {
        $parcel = $this->booked();
        $this->get(route('admin.fulfillment-providers.fulfillments.show', $parcel->id))->assertOk()->assertSee(translate('what_was_decided_for_it'))->assertSee(translate('parcel_step_pickup'));
        $parcel->forceFill(['status' => FulfillmentStatus::Delivered, 'delivered_at' => now()])->save();
        $line = $this->decisionUnitsOf($parcel);

        $form = ['kind' => 'bring_back', 'form' => (string) Str::uuid(), 'units' => [$line => 1], 'number_there' => 'RET-5'];
        $this->post(route('admin.fulfillment-providers.steps.ask', $parcel->id), $form)->assertRedirect();
        $step = CarrierParcelStep::sole();
        $this->get(route('admin.fulfillment-providers.fulfillments.show', $parcel->id))->assertOk()->assertSee('RET-5')->assertSee(translate('waits_until_somebody_looked_at_it'));

        $this->post(route('admin.fulfillment-providers.steps.look', [$parcel->id, $step->id]), ['line' => $line, 'seen' => ['opened' => 1]])->assertRedirect();
        $this->assertSame('opened', CarrierReturnedUnit::sole()->condition->value);
        $this->get(route('admin.fulfillment-providers.fulfillments.show', $parcel->id))->assertOk()->assertSee(translate('returned_goods_opened'));
    }

    public function test_a_place_gets_its_rule_and_is_as_before_when_the_rule_says_nothing(): void
    {
        $place = InventoryLocation::query()->first() ?? InventoryLocation::query()->create(['code' => 'main', 'name' => 'Main', 'type' => InventoryLocation::TYPE_OWN, 'source_of_truth' => InventoryLocation::TRUTH_MANUAL]);
        $save = fn (array $says) => $this->post(route('admin.fulfillment-providers.where-goods-stand.save', $place->id), $says)->assertRedirect();

        $save(['trusted_hours' => 24, 'stops_when_old' => 1]);
        $this->assertSame([24, true], [StockPlaceRule::sole()->trusted_hours, StockPlaceRule::sole()->stops_when_old]);
        $this->get(route('admin.fulfillment-providers.where-goods-stand', ['sku' => 'NOBODY']))->assertOk()->assertSee(translate('an_old_count_stops_the_sale'));
        $save(['image_of_location_id' => $place->id]);
        $this->assertNull(StockPlaceRule::sole()->image_of_location_id);
        $save([]);
        $this->assertSame(0, StockPlaceRule::count());
    }

    public function test_two_products_of_one_code_stand_side_by_side_and_the_one_that_is_asked_for_is_shown(): void
    {
        $address = static fn (array $asked): string => route('admin.fulfillment-providers.where-goods-stand', ['sku' => 'TWIN-1', ...$asked]);
        [$first, $second] = array_map(static fn (string $name): int => DB::table('products')->insertGetId([...(array) DB::table('products')->first(), 'id' => null, 'name' => $name, 'code' => 'TWIN-1']), ['Here', 'There']);

        $this->get($address([]))->assertOk()->assertViewHas('product', static fn (Product $shown): bool => $shown->id === $first)->assertSee('#' . $second);
        $this->get($address(['product' => $second]))->assertOk()->assertViewHas('product', static fn (Product $shown): bool => $shown->id === $second);
        $this->get($address(['product' => 999999]))->assertOk()->assertViewHas('product', static fn (Product $shown): bool => $shown->id === $first);
    }

    public function test_who_packs_is_told_the_batch_that_expires_first(): void
    {
        Schema::create('product_batches', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->string('variant')->default('');
            $table->string('batch_number')->nullable();
            $table->date('expiry_date')->nullable();
            $table->integer('quantity');
            $table->string('status')->default('active');
            $table->timestamps();
        });
        foreach (['batch_movements', 'warehouse_stock'] as $table) {
            Schema::hasTable($table) || Schema::create($table, static fn (Blueprint $blueprint) => $blueprint->id());
        }
        foreach ([['LATER', 200, 5], ['GONE', -1, 5], ['SOON', 20, 1], ['NO-DAY', null, 9]] as [$number, $days, $units]) {
            DB::table('product_batches')->insert(['product_id' => 1, 'batch_number' => $number, 'expiry_date' => $days === null ? null : today()->addDays($days)->format('Y-m-d'), 'quantity' => $units]);
        }

        $page = $this->get(route('admin.fulfillment-providers.fulfillments.show', $this->booked()->id))->assertOk();

        $page->assertSeeInOrder([translate('take_these_batches_first'), 'SOON ×1', 'LATER ×1'])->assertDontSee('GONE')->assertDontSee('NO-DAY');
    }

    public function test_a_parcel_waits_while_the_count_of_its_place_is_old_and_goes_once_it_is_read(): void
    {
        $shelf = InventoryLocation::query()->create(['code' => 'depot', 'name' => 'Depot', 'type' => InventoryLocation::TYPE_OTHER, 'source_of_truth' => InventoryLocation::TRUTH_MANUAL]);
        InventoryLocationBalance::query()->create(['location_id' => $shelf->id, 'product_id' => 1, 'sku' => 'SKU1', 'available' => 9, 'quality' => InventoryLocationBalance::MANUAL, 'source_synced_at' => now()->subHours(30)]);
        StockPlaceRule::query()->create(['inventory_location_id' => $shelf->id, 'trusted_hours' => 24, 'stops_when_old' => true]);
        $account = $this->runningAccount();
        CarrierPlace::query()->create(['provider' => self::SWIFT, 'account_key' => CarrierDesks::keyOf($account), 'place_code' => 'DEPOT', 'name' => 'Depot', 'pattern' => PatternOfAPlace::SentFromABranch, 'inventory_location_id' => $shelf->id]);
        $parcel = $this->direct($this->orderOf([1 => [1, 100.0]]), $account, leavesFrom: 'DEPOT');

        $this->assertSame([FulfillmentStatus::Held, HoldReason::STOCK_TOO_OLD], [$this->release($parcel)->status, $parcel->refresh()->hold_reason]);

        InventoryLocationBalance::query()->update(['source_synced_at' => now()]);
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($parcel)->status);
    }

    public function test_a_shop_that_reads_no_bank_types_the_line_of_a_transfer_by_hand(): void
    {
        $transfer = $this->transfer();

        $this->get($this->to('money'))->assertOk()->assertSee('k-bank-' . $transfer->id);
    }

    public function test_a_shop_that_reads_its_bank_finds_the_transfer_on_the_page_of_the_bank(): void
    {
        $transfer = $this->transfer();
        foreach ([ChannelMoney::STATEMENTS, ChannelMoney::BANK] as $switch) {
            WalletTables::setSetting($switch, '1');
        }
        $this->app->forgetInstance(Policy::class);
        $bank = route('admin.accounting.odoo.settlements.bank.index');
        $this->get($this->to('money'))->assertOk()->assertDontSee('k-bank-' . $transfer->id)->assertSee($bank);

        $account = app(BankBook::class)->open(told: ['name' => 'The bank', 'currency' => 'SAR', 'storefront_country' => 'SA'], by: 1);
        $file = UploadedFile::fake()->createWithContent('bank.csv', "Date,Description,Amount\n2027-01-12,T-1,700\n");
        app(BankBook::class)->take(account: $account, file: $file->getRealPath(), name: 'bank.csv', told: [], by: 1);
        $line = ChannelBankLine::sole();
        $page = route('admin.accounting.odoo.settlements.bank.account', $account->id);
        $this->get($page . '?line=' . $line->id)->assertOk()->assertSee('value="transfer-' . $transfer->id . '"', false)->assertSee(translate('the_line_names_it'));
        $this->post(route('admin.accounting.odoo.settlements.bank.payout', $line->id), ['payout' => 'transfer-' . $transfer->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(700.0, (float) $transfer->refresh()->received_amount);
        $this->get($page)->assertOk()->assertSee('T-1');
    }

    private function transfer(): CarrierCashMovement
    {
        foreach (['2027_07_06_100000_create_the_settlements_of_channels.php', '2027_07_06_100100_create_the_bank_lines_of_companies.php', '2027_09_16_100000_let_a_bank_line_pay_the_transfer_of_a_carrier.php'] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        $this->booked();

        return CarrierCashMovement::create([
            'provider' => self::SWIFT, 'account_key' => '', 'external_key' => 'transfer:T-1:SAR', 'report_id' => 'T-1', 'kind' => CarrierCashMovement::TRANSFER,
            'amount' => 700, 'currency' => 'SAR', 'status' => CarrierCashMovement::COMPLETED, 'happened_at' => now(),
        ]);
    }

    private function booked(): ProviderFulfillment
    {
        $order = $this->orderOf([1 => [2, 1000.0]], overrides: $this->partPaid());

        return $this->release($this->direct($order, $this->runningAccount(switches: CarrierDesk::SWITCHES_OF_RUNNING)))->refresh();
    }

    private function decisionUnitsOf(ProviderFulfillment $parcel): int
    {
        return (int) CarrierParcelUnit::where('provider_fulfillment_id', $parcel->id)->value('order_detail_id');
    }

    /** @param array<string, mixed> $with */
    private function to(string $page, array $with = []): string
    {
        return route(self::DESK . $page, ['carrier' => self::SWIFT] + $with);
    }
}
