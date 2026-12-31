<?php

namespace Tests\Feature\CourierCash;

use App\Models\Admin;
use App\Services\CourierCash\CashOfCouriers;
use App\Services\CourierCash\CourierStatements;
use App\Services\CourierCash\StateOfALine;
use App\Services\Platform\Policy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Wallet\WalletTables;

/** What couriers took at the doors, beside what their sheets say. Every sum is worked out by hand beside its test. */
class TheCashOfACourierIsLaidBesideItsSheetTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;

    private const PAGE = '/admin/orders/courier-cash';

    private const FAST = 'named:fast line';

    private const ABROAD = 'connected:torod_point';

    private const MIGRATIONS = [
        '2026_11_05_100000_create_provider_fulfillment_tables.php',
        '2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php',
        '2027_05_06_100000_keep_the_cash_statements_of_couriers.php',
    ];

    private const COLUMNS_OF_A_PARCEL = ['delivery_service_name' => 'string', 'third_party_delivery_tracking_id' => 'string', 'shipping_responsibility' => 'string', 'delivery_type' => 'string', 'paid_amount' => 'decimal'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->buildWhatACancellationReads();
        foreach (self::COLUMNS_OF_A_PARCEL as $column => $type) {
            if (!Schema::hasColumn('orders', $column)) {
                Schema::table('orders', static fn ($table) => $type === 'decimal' ? $table->decimal($column, 24, 3)->default(0) : $table->string($column)->nullable());
            }
        }
        foreach (self::MIGRATIONS as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        WalletTables::setSetting(CashOfCouriers::RULE, '1');
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    protected function tearDown(): void
    {
        foreach (['courier_cash_lines', 'courier_cash_statements', 'provider_fulfillment_events', 'provider_fulfillment_items', 'provider_fulfillments'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropWhatACancellationReads();

        parent::tearDown();
    }

    private function carried(int $id, float $amount, array $with = []): void
    {
        DB::table('orders')->insert($with + [
            'id' => $id, 'customer_id' => 1, 'order_amount' => $amount, 'paid_amount' => 0, 'payment_method' => 'cash_on_delivery', 'payment_status' => 'paid',
            'order_status' => 'delivered', 'order_type' => 'default_type', 'delivery_type' => 'third_party_delivery', 'delivery_service_name' => 'Fast Line',
            'third_party_delivery_tracking_id' => 'FL-' . $id, 'shipping_responsibility' => 'inhouse_shipping', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** 250.50 + 99.99 + 40.00 + (120 less the 20 paid before) are owed; one is on its way, one is a shop's own, one was paid with a card. */
    private function aWeekOfFastLine(): void
    {
        $this->carried(101, 250.50);
        $this->carried(102, 99.99, ['delivery_service_name' => ' fast line']);
        $this->carried(103, 40);
        $this->carried(104, 75, ['order_status' => 'out_for_delivery', 'payment_status' => 'unpaid']);
        $this->carried(105, 60, ['shipping_responsibility' => 'sellerwise_shipping']);
        $this->carried(106, 30, ['payment_method' => 'myfatoorah']);
        $this->carried(107, 120, ['paid_amount' => 20]);
    }

    private function sheet(string $lines, string $name = 'week.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "Fast Line,,\nWeek 12,,\nTracking No,COD Amount,Delivery Fee\n" . $lines);
    }

    private function send(UploadedFile $sheet, array $with = []): TestResponse
    {
        return $this->post(self::PAGE . '/sheets', $with + ['courier' => self::FAST, 'number' => 'W12', 'currency' => 'SAR', 'sheet' => $sheet]);
    }

    /** @return array<string, array{string, int, int}> */
    private function owedBy(string $courier): array
    {
        return array_map(static fn (array $sum): array => [number_format($sum['owed']->toFloat(), 3, '.', ''), $sum['missing'], $sum['short']], app(CashOfCouriers::class)->owedBy($courier));
    }

    /** @return array<string, string> */
    private function statesByReference(): array
    {
        $lines = \App\Models\CourierCashLine::query()->whereNotNull('courier_cash_statement_id')->get();
        $states = app(CourierStatements::class)->statesOf(courier: self::FAST, lines: $lines);

        return $lines->mapWithKeys(static fn ($line): array => [$line->reference => $states[$line->id]['state']->value])->all();
    }

    public function test_before_any_sheet_the_courier_owes_the_cash_of_every_order_it_delivered(): void
    {
        $this->aWeekOfFastLine();

        $this->assertSame([self::FAST => 'Fast Line'], app(CashOfCouriers::class)->couriers());
        $this->assertSame(['SAR' => ['490.490', 4, 0]], $this->owedBy(self::FAST));
    }

    public function test_every_line_says_what_it_is_and_the_rest_stays_owed(): void
    {
        $this->aWeekOfFastLine();
        $this->send($this->sheet("FL-101,250.50,15\nFL-102,90,15\nFL-104,75,0\nFL-9,12,3\n107,110,5\n"), ['paid_out' => '499.500'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([
            'FL-101' => 'paid', 'FL-102' => 'short', 'FL-104' => 'not_delivered_here', 'FL-9' => 'unknown', '107' => 'too_much',
        ], $this->statesByReference());
        // 99.99 less 90.00, and the 40.00 no line names.
        $this->assertSame(['SAR' => ['49.990', 1, 1]], $this->owedBy(self::FAST));

        // 250.50 + 90 + 75 + 12 + 110 = 537.50, less 38 of fees = 499.50.
        $sheet = (int) DB::table('courier_cash_statements')->value('id');
        $this->get(self::PAGE . '/sheets/' . $sheet)->assertOk()->assertSee('537.50')->assertSee('38.00')->assertSee('499.50')->assertDontSee('class="is-off"', false);
        $this->get(self::PAGE . '/sheets/' . $sheet . '?show=' . StateOfALine::Unknown->value)->assertOk()->assertSee('FL-9')->assertDontSee('FL-101');
        $this->get(self::PAGE)->assertOk()->assertSee('49.99');
        $this->get(self::PAGE . '/courier?courier=' . urlencode(self::FAST))->assertOk()->assertSee('FL-103')->assertDontSee('FL-102');
        $this->get(self::PAGE . '/courier?show=short&courier=' . urlencode(self::FAST))->assertOk()->assertSee('FL-102')->assertDontSee('FL-103');
        $this->assertSame(['delivered', 'paid'], [DB::table('orders')->where('id', 102)->value('order_status'), DB::table('orders')->where('id', 102)->value('payment_status')], 'no order changes');
    }

    public function test_the_same_sheet_counts_once_and_one_taken_back_counts_no_more(): void
    {
        $this->aWeekOfFastLine();
        $lines = "FL-101,250.50,15\nFL-102,90,15\n";
        $this->send($this->sheet($lines));
        $this->send($this->sheet($lines))->assertSessionHasErrors('sheet');
        $this->assertDatabaseCount('courier_cash_lines', 2);
        $this->assertSame(['SAR' => ['149.990', 2, 1]], $this->owedBy(self::FAST));

        $sheet = (int) DB::table('courier_cash_statements')->value('id');
        $this->post(self::PAGE . '/sheets/' . $sheet . '/take-back');
        $this->post(self::PAGE . '/sheets/' . $sheet . '/take-back');
        $this->assertSame(['SAR' => ['490.490', 4, 0]], $this->owedBy(self::FAST));

        $this->send($this->sheet($lines))->assertSessionHasNoErrors();
        $this->assertSame(['SAR' => ['149.990', 2, 1]], $this->owedBy(self::FAST));
    }

    public function test_a_sum_paid_in_two_sheets_is_no_difference(): void
    {
        $this->aWeekOfFastLine();
        $this->send($this->sheet("FL-101,200,0\n"));
        $this->send($this->sheet("FL-101,50.50,0\n"), ['number' => 'W13']);

        $this->assertSame(['FL-101' => 'paid'], $this->statesByReference());
        $this->assertSame(['SAR' => ['239.990', 3, 0]], $this->owedBy(self::FAST));
    }

    public function test_a_sum_written_by_hand_is_never_more_than_what_is_left(): void
    {
        $this->aWeekOfFastLine();
        $this->send($this->sheet("FL-102,90,15\n"));
        $write = fn (string $amount, int $order = 102): TestResponse => $this->post(self::PAGE . '/by-hand', ['courier' => self::FAST, 'order' => $order, 'amount' => $amount, 'note' => 'in cash at the desk']);

        $write('10');
        $this->assertDatabaseCount('courier_cash_lines', 1);
        $write('9.99');
        $write('9.99');
        $write('1', order: 105);
        $write('1', order: 104);
        $this->assertDatabaseCount('courier_cash_lines', 2);
        // 490.49 less the 99.99 of the order that is settled now.
        $this->assertSame(['SAR' => ['390.500', 3, 0]], $this->owedBy(self::FAST));
    }

    public function test_a_connected_courier_is_followed_by_its_parcels_to_the_third_decimal(): void
    {
        foreach ([[201, '10.375', 'delivered'], [202, '4.250', 'delivered'], [203, '7.000', 'in_transit']] as [$order, $cash, $status]) {
            $this->carried($order, (float) $cash, ['delivery_type' => null, 'delivery_service_name' => null, 'third_party_delivery_tracking_id' => null]);
            DB::table('provider_fulfillments')->insert([
                'reference' => 'PF-' . $order, 'order_id' => $order, 'provider' => 'torod_point', 'idempotency_key' => hash('sha256', (string) $order), 'status' => $status,
                'payment_mode' => 'cod', 'currency' => 'KWD', 'cod_amount' => $cash, 'provider_reference' => 'TP' . $order, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->assertSame(['KWD' => ['14.625', 2, 0]], $this->owedBy(self::ABROAD));

        $this->send($this->sheet("TP201,10.375,1.125\nTP202,4.125,1.125\n"), ['courier' => self::ABROAD, 'currency' => 'KWD'])->assertSessionHasNoErrors();
        $this->assertSame(['KWD' => ['0.125', 0, 1]], $this->owedBy(self::ABROAD));
    }

    public function test_a_line_in_another_currency_settles_nothing(): void
    {
        $this->aWeekOfFastLine();
        $this->send($this->sheet("FL-101,250.50,15\n"), ['currency' => 'KWD']);

        $this->assertSame(['FL-101' => 'other_money'], $this->statesByReference());
        $this->assertSame(['SAR' => ['490.490', 4, 0]], $this->owedBy(self::FAST));
    }

    public function test_the_shop_says_what_its_courier_calls_the_columns(): void
    {
        $this->aWeekOfFastLine();
        $sheet = UploadedFile::fake()->createWithContent('own.csv', "Bill;Money in\nFL-101;250,50\n");
        $this->send($sheet)->assertSessionHasErrors('sheet');
        $this->send($sheet, ['names' => ['reference' => 'Bill', 'collected' => 'money in']])->assertSessionHasNoErrors();

        $this->assertSame(['FL-101' => 'paid'], $this->statesByReference());
    }

    public function test_orders_from_before_the_chosen_day_are_not_counted(): void
    {
        $this->aWeekOfFastLine();
        $this->carried(99, 1000, ['created_at' => now()->subMonths(2)]);
        $this->assertSame('1490.490', $this->owedBy(self::FAST)['SAR'][0]);

        $this->post(self::PAGE . '/count-from', ['since' => now()->subMonth()->toDateString()]);
        clearWebConfigCacheKeys();
        $this->assertSame('490.490', $this->owedBy(self::FAST)['SAR'][0]);
    }

    public function test_while_the_switch_is_off_there_is_no_page(): void
    {
        WalletTables::setSetting(CashOfCouriers::RULE, '0');
        app()->forgetInstance(Policy::class);

        $this->get(self::PAGE)->assertNotFound();
        $this->send($this->sheet("FL-101,1,0\n"))->assertNotFound();
    }
}
