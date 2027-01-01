<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooEvent;
use App\Models\OdooDelivery;
use App\Models\OdooDocument;
use App\Models\OdooSetAside;
use App\Models\Order;
use App\Services\Customer\WalletPosting;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StandsDocumentsOnTheLab;
use Tests\TestCase;

/** One order through two parts and one Odoo, told by the doors of the shop alone: the sale and its delivery are written by this part, the invoice and the payment by the documents. */
class AnOrderIsSoldSentInvoicedAndPaidTest extends TestCase
{
    use StandsDocumentsOnTheLab;

    private const TAX = 4;

    /** @return iterable<string, array{0: string, 1: array<string, mixed>, 2: array<string, mixed>, 3: string}> */
    public static function orders(): iterable
    {
        foreach (['19.0', '18.0', '17.0'] as $release) {
            yield "{$release}, goods alone" => [$release, ['order_amount' => 110, 'total_tax_amount' => 10], [], '110'];
            yield "{$release}, with a delivery" => [$release, ['order_amount' => 121, 'total_tax_amount' => 11, 'shipping_cost' => 10], [], '121'];
            yield "{$release}, with a discount of the line and of the order" => [$release, ['order_amount' => 99, 'total_tax_amount' => 9, 'discount_amount' => 5], ['discount' => 5, 'tax' => 9], '99'];
        }
    }

    #[DataProvider('orders')]
    public function test_the_whole_way(string $release, array $order, array $line, string $total): void
    {
        $this->stand($release);
        $this->sold(lines: [$line + ['product_id' => 9, 'price' => 50, 'qty' => 2, 'tax' => 10]], as: $order + [
            'customer_id' => 6, 'order_status' => 'pending', 'payment_status' => 'unpaid', 'created_at' => '2026-07-10 09:00:00', 'updated_at' => '2026-07-10 09:00:00',
        ]);
        foreach (['basic', ...(isset($order['shipping_cost']) ? ['shipping_cost'] : [])] as $taxOn) {
            DB::table('order_taxes')->insert(['order_id' => 100, 'tax_id' => self::TAX, 'tax_on' => $taxOn, 'tax_rate' => 10]);
        }

        $this->moves(['order_status' => 'confirmed']);
        $sale = $this->sale();
        $this->assertSame('sale', $sale['state']);
        $this->assertMoney($total, $sale['amount_total']);
        $this->assertSame([], $sale['invoice_ids']);
        $keys = ['1000', ...(isset($order['shipping_cost']) ? ['shipping'] : []), ...(isset($order['discount_amount']) ? ['discount-1'] : [])];
        $tied = array_map(fn (string $key): ?int => app(LinkBook::class)->remoteOf($this->scope, new LocalRef(type: 'order', id: '100', line: $key), Refs::SALE_LINE)?->id, $keys);
        $this->assertNotContains(null, $tied);

        $hand = $this->simulator->as('catalogue', $this->scope->companyId);
        foreach ($sale['picking_ids'] as $picking) {
            $hand->call('stock.picking', 'button_validate', [$picking]);
        }
        app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertSame(['done'], OdooDelivery::query()->pluck('state')->all());

        $this->moves(['order_status' => 'delivered', 'payment_status' => 'paid']);

        $invoice = OdooDocument::query()->where('kind', DocumentKind::Invoice)->sole();
        $payment = OdooDocument::query()->where('kind', DocumentKind::Payment)->sole();
        $this->assertSame([DocumentState::Posted, null, DocumentState::Posted, null], [$invoice->state, $invoice->reason, $payment->state, $payment->reason]);
        $this->assertMoney($total, $invoice->amount_total);
        $there = $this->there('account.move', [['id', '=', $invoice->odoo_id]], ['amount_residual'])[0]->values;
        $this->assertMoney('0', $there['amount_residual']);
        $sale = $this->sale();
        $named = array_merge(...array_map(static fn (RemoteRecord $row): array => $row->values['sale_line_ids'], $this->there('account.move.line', [['move_id', '=', $invoice->odoo_id]], ['sale_line_ids'])));
        $this->assertSame([], array_diff($tied, $named), 'the invoice names every line of the sale, the one of the discount too');
        $this->assertSame([[(int) $invoice->odoo_id], 'invoiced'], [$sale['invoice_ids'], $sale['invoice_status']]);
        $this->assertSame([[], []], [OdooSetAside::query()->where('state', OdooSetAside::OPEN)->pluck('reason')->all(), OdooEvent::query()->whereNotNull('reason')->pluck('reason', 'name')->all()]);

        // Told ten times over, it is still one of each.
        $sent = $this->sent();
        for ($time = 0; $time < 10; $time++) {
            $this->moves(['order_note' => "time {$time}"]);
        }
        $this->assertSame($sent, $this->sent());
    }

    /** @return iterable<string, array{0: string}> */
    public static function releases(): iterable
    {
        foreach (['19.0', '18.0', '17.0'] as $release) {
            yield $release => [$release];
        }
    }

    #[DataProvider('releases')]
    public function test_an_order_cancelled_after_it_was_invoiced_is_cancelled_there_and_its_invoice_is_taken_back_by_a_note_once_the_money_went_back(string $release): void
    {
        $this->stand($release);
        $this->sold(lines: [['product_id' => 9, 'price' => 50, 'qty' => 2, 'tax' => 10]], as: [
            'order_amount' => 110, 'total_tax_amount' => 10, 'customer_id' => 6, 'order_status' => 'pending', 'payment_status' => 'unpaid', 'created_at' => '2026-07-10 09:00:00', 'updated_at' => '2026-07-10 09:00:00',
        ]);
        DB::table('order_taxes')->insert(['order_id' => 100, 'tax_id' => self::TAX, 'tax_on' => 'basic', 'tax_rate' => 10]);
        $this->moves(['order_status' => 'confirmed', 'payment_status' => 'paid']);
        $this->assertSame(DocumentState::Posted, OdooDocument::query()->where('kind', DocumentKind::Invoice)->sole()->state);

        DB::table('wallet_transactions')->insert(['user_id' => 6, 'transaction_type' => WalletPosting::ORDER_REFUND, 'reference' => WhenACancellationRefundsTheWallet::referencesOf(100)[1], 'credit' => 110]);
        $this->moves(['order_status' => 'canceled']);
        $this->assertSame('cancel', $this->sale()['state']);
        $note = OdooDocument::query()->where('kind', DocumentKind::CreditNote)->sole();
        $this->assertSame([DocumentState::Posted, null], [$note->state, $note->reason]);
        $this->assertMoney('110', $note->amount_total);
        $this->assertSame(DocumentState::Posted, OdooDocument::query()->where('kind', DocumentKind::Invoice)->sole()->state);
        $this->assertSame([], OdooSetAside::query()->where('state', OdooSetAside::OPEN)->pluck('reason')->all());
    }

    #[DataProvider('releases')]
    public function test_a_ticket_of_a_till_is_a_sale_and_the_one_invoice_of_its_day_names_it(string $release): void
    {
        $this->stand($release);
        $this->open(DocumentWrites::CREATE_TILL_INVOICE, DocumentWrites::POST_TILL_INVOICE);
        $this->setOdooPolicy($this->scope, OdooDomain::Fulfilment, SyncDirection::Both, ['operations' => [StepsDeclared::SEND_DELIVERY]]);
        $this->setting(OdooDomain::Invoicing, 'tills', OrdersOfAScope::BY_THE_SESSION);
        $this->setting(OdooDomain::Invoicing, 'guest_partner', $this->lab['partners']['customer']);
        $this->travelTo('2026-07-10 20:00:00');
        $this->sold(lines: [['product_id' => 9, 'price' => 50, 'qty' => 2, 'tax' => 10, 'created_at' => '2026-07-10 09:00:00']], as: [
            'order_amount' => 110, 'total_tax_amount' => 10, 'customer_id' => 6, 'order_type' => 'POS', 'payment_method' => 'cash', 'created_at' => '2026-07-10 09:00:00', 'updated_at' => '2026-07-10 09:00:00',
        ]);
        DB::table('order_taxes')->insert(['order_id' => 100, 'tax_id' => self::TAX, 'tax_on' => 'basic', 'tax_rate' => 10]);
        $this->moves(['order_note' => 'at the till']);
        $this->assertSame('sale', $this->sale()['state']);

        $this->travelTo('2026-07-11 08:00:00');
        $this->artisan('odoo:note-money')->assertSuccessful();
        $this->moves(['order_note' => 'the day is over']);

        $day = OdooDocument::query()->where('kind', DocumentKind::TillSession)->sole();
        $this->assertSame([DocumentState::Posted, null, 0], [$day->state, $day->reason, OdooDocument::query()->where('kind', DocumentKind::Invoice)->count()]);
        $this->assertSame([[(int) $day->odoo_id], 'invoiced'], [$this->sale()['invoice_ids'], $this->sale()['invoice_status']]);
    }

    private function stand(string $release): void
    {
        $this->tablesOfTheShop[] = 'order_taxes';
        $this->standOnTheLab($release);
        (require database_path('migrations/2027_07_03_100000_create_the_stock_and_the_orders_shared_with_odoo.php'))->up();
        (require database_path('migrations/2027_07_08_100100_create_the_tax_decisions_of_every_line.php'))->up();
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE, DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT, DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE);
        $this->setOdooPolicy($this->scope, OdooDomain::Stock, SyncDirection::Both);
        $this->setOdooPolicy($this->scope, OdooDomain::Fulfilment, SyncDirection::Both);
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::Both, ['settings' => [
            SalePolicy::WAREHOUSE => $this->lab['warehouses']['north'],
            SalePolicy::DISCOUNT_PRODUCT => $this->lab['products']['shipping'], SalePolicy::SHIPPING_PRODUCT => $this->lab['products']['shipping'],
        ]]);
        $this->tie($this->scope, Refs::tax(id: self::TAX), Refs::TAX, $this->lab['taxes']['north.sale.excluded']);
        $hand = $this->simulator->as('catalogue', $this->scope->companyId);
        $quant = $hand->create('stock.quant', ['product_id' => $this->lab['products']['cream'], 'location_id' => $this->lab['stock_locations']['north'], 'inventory_quantity' => 50], ['inventory_mode' => true]);
        $hand->call('stock.quant', 'action_apply_inventory', [$quant]);
    }

    /** @param array<string, mixed> $values what the shop changes, by its own model, and the turns of the clock that follow */
    private function moves(array $values): void
    {
        Order::query()->findOrFail(100)->update($values);
        foreach (range(1, 3) as $turn) {
            app(TellingRun::class)->run();
            $this->travel(11)->minutes();
        }
    }

    /** @return array<string, mixed> */
    private function sale(): array
    {
        $found = $this->there(Refs::SALE, [['id', '=', app(LinkBook::class)->remoteOf($this->scope, Refs::order(id: 100), Refs::SALE)?->id ?? 0]], ['state', 'amount_total', 'invoice_ids', 'invoice_status', 'picking_ids']);
        $this->assertCount(1, $found, 'the sale: ' . json_encode([OdooEvent::query()->pluck('reason', 'name'), OdooSetAside::query()->pluck('reason')]));

        return $found[0]->values;
    }
}
