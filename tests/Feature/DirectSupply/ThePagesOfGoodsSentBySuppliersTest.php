<?php

namespace Tests\Feature\DirectSupply;

use App\Enums\DirectSupply\GoodsSource;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\DirectOrder;
use App\Models\OperationalCostInvoice;
use App\Models\SupplierBill;
use App\Models\SupplierClaim;
use App\Models\SupplierMoney;
use App\Models\SupplyAgreement;
use App\Models\SupplySource;
use App\Services\DirectSupply\Data\LineMargin;
use App\Services\DirectSupply\SupplierAccounts;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\SupplierClaims;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\DirectSupply\Support\SupplyWords;
use App\Services\Staff\StaffCostRoutes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsPlatformProcurementSchema;
use Tests\Support\CreatesOperationalCostData;

/** A person goes through the whole of it in the panel: the switches, an agreement, a sale, the request, the bill and its money. No page shows a word nobody translated. */
class ThePagesOfGoodsSentBySuppliersTest extends AdminPagesTestCase
{
    use BuildsAuditLogTable;
    use BuildsPlatformProcurementSchema;
    use CreatesOperationalCostData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPlatformProcurementSchema();
        $this->buildAuditLogTable();
        (require database_path('migrations/2027_07_05_100000_create_goods_sent_by_the_supplier.php'))->up();
        if (!Schema::hasTable('legal_entities')) {
            (require collect(glob(database_path('migrations/*.php')))->first(static fn (string $file): bool => str_contains((string) file_get_contents($file), "Schema::create('legal_entities'")))->up();
        }
        config(['operational_costs.enabled' => true]);
        Storage::fake('local');
    }

    public function test_with_the_switches_off_only_their_own_page_opens_and_nothing_is_written(): void
    {
        $this->get(route('admin.odoo.purchases.switches.index'))->assertOk()->assertSee(translate('direct_supply_sources'));
        foreach (['orders.index', 'agreements.index', 'bills.index', 'bills.create', 'accounts.index'] as $page) {
            $this->get(route('admin.odoo.purchases.' . $page))->assertRedirect(route('admin.odoo.purchases.switches.index'));
        }
        $this->post(route('admin.odoo.purchases.agreements.store'), ['supplier_id' => $this->supplier()->id, 'role' => 'buys_and_sells', 'request_sent_by' => 'shop', 'starts_on' => '2026-01-01'])
            ->assertRedirect(route('admin.odoo.purchases.switches.index'));
        $this->assertSame(0, SupplyAgreement::query()->count());
    }

    public function test_a_sale_goes_from_its_agreement_to_a_paid_bill_through_the_pages(): void
    {
        $this->post(route('admin.odoo.purchases.switches.save'), array_fill_keys(SupplySwitches::ALL, '1'))->assertSessionHasNoErrors();
        $this->assertTrue(SupplySwitches::isOn(SupplySwitches::BILLS));
        $supplier = $this->supplier();
        $sale = $this->channelSale('100');

        $this->get(route('admin.odoo.purchases.agreements.index'))->assertOk();
        $this->post(route('admin.odoo.purchases.agreements.store'), ['supplier_id' => $supplier->id, 'role' => 'mediates', 'request_sent_by' => 'shop', 'starts_on' => '2026-01-01'])->assertSessionHasErrors('commission_percent');
        $this->post(route('admin.odoo.purchases.agreements.store'), ['supplier_id' => $supplier->id, 'role' => 'mediates', 'commission_percent' => '100.5', 'request_sent_by' => 'shop', 'starts_on' => '2026-01-01'])->assertSessionHasErrors('commission_percent');
        $this->post(route('admin.odoo.purchases.agreements.store'), ['supplier_id' => $supplier->id, 'role' => 'buys_and_sells', 'request_sent_by' => 'shop', 'starts_on' => '2026-01-01'])->assertSessionHasNoErrors();
        $agreement = SupplyAgreement::query()->sole();
        DB::table('supply_agreements')->update(['created_by' => 99]);
        $this->post(route('admin.odoo.purchases.agreements.approve', $agreement->id));
        $this->assertSame('approved', $agreement->fresh()->status);
        $this->get(route('admin.odoo.purchases.agreements.index'))->assertOk()->assertSee($supplier->name);

        $page = route('admin.odoo.purchases.sales.show', ['channel_order', $sale->id]);
        $this->get(route('admin.odoo.purchases.sales.find', ['sale_type' => 'channel_order', 'number' => $sale->external_order_id]))->assertRedirect($page);
        $this->from($page)->get(route('admin.odoo.purchases.sales.find', ['sale_type' => 'channel_order', 'number' => 'nobody']))->assertSessionHasErrors('number');
        $this->get($page)->assertOk()->assertSee(translate('goods_source_unknown'));
        $line = 'channel_order_line:' . DB::table('external_order_lines')->where('mapping_id', $sale->id)->value('id');
        $this->post(route('admin.odoo.purchases.sales.source', ['channel_order', $sale->id]), ['line' => $line, 'source' => GoodsSource::SupplierDirect->value, 'supplier_id' => $supplier->id])->assertSessionHasNoErrors();
        $this->assertSame($supplier->id, SupplySource::query()->sole()->supplier_id);
        $this->get($page)->assertOk()->assertSee(translate('prepare_the_requests'));
        $this->post(route('admin.odoo.purchases.sales.prepare', ['channel_order', $sale->id]), ['unit_costs' => [$line => '60'], 'currency' => 'sar'])->assertSessionHasNoErrors();

        $order = DirectOrder::query()->with('lines')->sole();
        $asked = $order->lines->sole();
        $this->get(route('admin.odoo.purchases.orders.index'))->assertOk()->assertSee($order->reference);
        $this->get(route('admin.odoo.purchases.orders.show', $order->id))->assertOk()->assertSee(translate('estimated_cost_waiting_for_the_bill'));
        $this->post(route('admin.odoo.purchases.orders.sent', $order->id));
        $this->post(route('admin.odoo.purchases.orders.accepted', $order->id), ['supplier_order_number' => 'SUP-7']);
        $this->post(route('admin.odoo.purchases.orders.delivery', [$order->id, $asked->id]), ['kind' => 'shipped', 'quantity' => '1', 'reference' => 'P-1', 'tracking_number' => 'T-1'])->assertSessionHasNoErrors();
        $this->post(route('admin.odoo.purchases.orders.collection', $order->id), ['kind' => 'collected', 'collected_by' => 'courier', 'amount' => '100', 'currency' => 'SAR', 'happened_on' => now()->toDateString(), 'reference' => 'C-1'])->assertSessionHasNoErrors();
        $this->assertSame(['shipped', 'T-1', 'SUP-7'], [$order->fresh()->state, $order->fresh()->tracking_number, $order->fresh()->supplier_order_number]);
        $this->get(route('admin.odoo.purchases.orders.show', $order->id))->assertOk()->assertSee('P-1')->assertSee(translate('collected_by_courier'));

        $this->get(route('admin.odoo.purchases.bills.create'))->assertOk();
        $sheet = "order;sku;description;kind;quantity;unit_price;discount;amount;tax\nSUP-7;{$asked->sku};Goods;goods;1;60;0;60;\n;;Way;shipping;;;;5;\n";
        $this->post(route('admin.odoo.purchases.bills.store'), [
            'kind' => 'bill', 'supplier_id' => $supplier->id, 'invoice_number' => 'B-1', 'invoice_date' => '2026-11-20', 'currency' => 'sar', 'tax_state' => 'undecided', 'total' => '65',
            'paper' => UploadedFile::fake()->createWithContent('bill.csv', $sheet),
        ])->assertSessionHasNoErrors();
        $invoice = OperationalCostInvoice::query()->with('items')->sole();
        $this->assertSame(['65.000000', 'file'], [$invoice->total, $invoice->source]);
        Storage::disk('local')->assertExists($invoice->file_path);
        $this->get(route('admin.odoo.purchases.bills.paper', $invoice->id))->assertOk()->assertDownload('bill.csv');
        $this->get(route('admin.odoo.purchases.bills.show', $invoice->id))->assertOk()->assertSee($order->reference)->assertSee(translate('line_of_a_request'));
        $way = $invoice->items->firstWhere('cost_component', 'shipping');
        $this->post(route('admin.odoo.purchases.bills.divide', [$invoice->id, $way->id]), ['line_id' => $asked->id, 'amount' => '6']);
        $this->assertToastContains(translate('supply_refused_more_than_the_bill_says'));
        $this->post(route('admin.odoo.purchases.bills.divide-by-cost', [$invoice->id, $way->id]), ['line_ids' => [$asked->id]])->assertSessionHasNoErrors();
        $this->post(route('admin.odoo.purchases.bills.approve', $invoice->id));
        $this->assertSame('approved', $invoice->fresh()->status);
        $this->get(route('admin.odoo.purchases.bills.index'))->assertOk()->assertSee('B-1');
        $this->get(route('admin.odoo.purchases.bills.show', $invoice->id))->assertOk()->assertSee(translate('still_to_pay'));
        $this->get($page)->assertOk()->assertSee('35.00');

        $this->post(route('admin.odoo.purchases.orders.claim', [$order->id, $asked->id]), ['reason' => 'price', 'quantity' => '1', 'amount' => '10', 'reference' => 'Q-1'])->assertSessionHasNoErrors();
        $account = route('admin.odoo.purchases.accounts.show', $supplier->id);
        $this->post(route('admin.odoo.purchases.accounts.money', $supplier->id), ['kind' => SupplierAccounts::TOP_UP, 'amount' => '80', 'currency' => 'SAR', 'happened_on' => now()->toDateString(), 'reference' => 'TR-1'])->assertSessionHasNoErrors();
        $this->get($account)->assertOk()->assertSee('TR-1')->assertSee(translate('claim_reason_price'));
        $this->post(route('admin.odoo.purchases.accounts.use', [$supplier->id, SupplierMoney::query()->sole()->id]), ['invoice_id' => $invoice->id, 'amount' => '65', 'used_on' => now()->toDateString(), 'reference' => 'U-1'])->assertSessionHasNoErrors();
        $balance = app(SupplierAccounts::class)->balance($supplier->id, null, 'SAR');
        $this->assertSame(['0.00', '15.00', '10.00'], [$balance->owed->toDisplay(), $balance->held->toDisplay(), $balance->claimed->toDisplay()]);
        $this->get(route('admin.odoo.purchases.accounts.index'))->assertOk()->assertSee($supplier->name);
        $this->post(route('admin.odoo.purchases.accounts.give-up', [$supplier->id, SupplierClaim::query()->sole()->id]), ['why' => 'Too small']);
        $this->assertSame('given_up', SupplierClaim::query()->sole()->state);

        $this->post(route('admin.odoo.purchases.switches.close'), ['closed_until' => now()->subDay()->toDateString()])->assertSessionHasNoErrors();
        $this->get(route('admin.odoo.purchases.switches.index'))->assertOk()->assertSee(translate('every_company'));
        foreach (['operational-costs.invoices.index', 'operational-costs.entries.index'] as $old) {
            $this->get(route('admin.' . $old))->assertOk();
        }
        $this->get(route('admin.operational-costs.invoices.show', $invoice->id))->assertOk();
    }

    public function test_a_sheet_that_cannot_be_read_keeps_neither_a_bill_nor_its_file(): void
    {
        $this->post(route('admin.odoo.purchases.switches.save'), array_fill_keys(SupplySwitches::ALL, '1'));
        $bill = ['kind' => 'bill', 'supplier_id' => $this->supplier()->id, 'invoice_number' => 'B-9', 'invoice_date' => '2026-11-20', 'currency' => 'SAR', 'tax_state' => 'undecided'];
        $this->post(route('admin.odoo.purchases.bills.store'), $bill + ['paper' => UploadedFile::fake()->createWithContent('bill.csv', "sku;amount\nA;1.234,50\n")])->assertSessionHasErrors('paper');
        $this->post(route('admin.odoo.purchases.bills.store'), $bill + ['total' => '99', 'paper' => UploadedFile::fake()->createWithContent('bill.csv', "sku;amount\nA;60\n")])->assertSessionHasErrors('refused');
        $this->post(route('admin.odoo.purchases.bills.store'), $bill + ['paper' => UploadedFile::fake()->createWithContent('bill.php', '<?php echo 1;')])->assertSessionHasErrors('paper');
        $this->assertSame([0, 0, []], [SupplierBill::query()->count(), OperationalCostInvoice::query()->count(), Storage::disk('local')->allFiles()]);

        $this->post(route('admin.odoo.purchases.bills.store'), $bill + ['items' => [['kind' => 'goods', 'quantity' => '3', 'unit_price' => '1.125', 'amount' => '3.375']]])->assertSessionHasNoErrors();
        $this->post(route('admin.odoo.purchases.bills.store'), $bill + ['items' => [['kind' => 'goods', 'amount' => '3.375']]]);
        $this->assertSame(['3.375000'], OperationalCostInvoice::query()->pluck('total')->all(), 'The same bill twice is one bill.');
    }

    public function test_the_page_of_all_invoices_says_why_such_a_bill_is_not_approved_there(): void
    {
        $this->post(route('admin.odoo.purchases.switches.save'), array_fill_keys(SupplySwitches::ALL, '1'));
        $this->post(route('admin.odoo.purchases.bills.store'), ['kind' => 'bill', 'supplier_id' => $this->supplier()->id, 'invoice_number' => 'B-5', 'invoice_date' => '2026-11-20', 'currency' => 'SAR', 'tax_state' => 'undecided', 'items' => [['kind' => 'goods', 'amount' => '60']]]);
        $this->post(route('admin.odoo.purchases.switches.save'), []);
        $invoice = OperationalCostInvoice::query()->sole();
        $this->post(route('admin.operational-costs.invoices.approve', $invoice->id))->assertRedirect();
        $this->assertToastContains(translate('supply_refused_bills_are_off'));
        $this->assertNotSame(OperationalCostInvoice::STATUS_APPROVED, $invoice->fresh()->status);
        $this->get(route('admin.odoo.purchases.bills.show', $invoice->id))->assertOk();
    }

    public function test_every_address_asks_for_the_permission_of_the_costs_and_is_closed_to_staff_of_one_country(): void
    {
        $addresses = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route): bool => str_starts_with((string) $route->getName(), 'admin.odoo.purchases.'));
        $this->assertCount(35, $addresses);
        foreach ($addresses as $address) {
            $this->assertContains('module:operational_costs', $address->gatherMiddleware(), $address->getName());
            $this->assertContains(ScopeIntegrationsToStaffCountries::class, $address->gatherMiddleware(), $address->getName());
            $this->assertSame(['unavailable'], StaffCostRoutes::ruleOf(controller: $address->getControllerClass(), method: $address->getActionMethod()), $address->getName());
        }
    }

    public function test_every_code_of_this_part_has_a_word_of_its_own(): void
    {
        $refusals = [];
        foreach ([...glob(app_path('Services/DirectSupply/*.php')), ...glob(app_path('Services/DirectSupply/Support/*.php'))] as $file) {
            preg_match_all("/new SupplyRefusal\\('([a-z_]+)'/", file_get_contents($file), $found);
            $refusals = [...$refusals, ...$found[1]];
        }
        $codes = [
            'supply_refused' => array_unique($refusals), 'bill_tax' => SupplierBills::TAX_STATES, 'claim_reason' => SupplierClaims::REASONS,
            'supplier' => [SupplierBills::BILL, SupplierBills::CREDIT_NOTE], 'margin_of_line' => [LineMargin::UNKNOWN, LineMargin::ESTIMATED, LineMargin::FINAL],
        ];

        $this->assertGreaterThan(40, count($codes['supply_refused']));
        foreach ($codes as $family => $ofFamily) {
            foreach ($ofFamily as $code) {
                $this->assertNotSame(str_replace('_', ' ', $family . '_' . $code), SupplyWords::of($family . '_' . $code), $family . '_' . $code);
            }
        }
    }
}
