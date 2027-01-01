<?php

namespace Tests\Feature\Odoo\Documents;

use App\Models\Odoo\OdooEvent;
use App\Models\Order;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

class MoneyThatMovesIsNotedOnceTest extends TestCase
{
    use BuildsOdooDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->taxedAt('10');
        $this->sold(lines: [['price' => 100, 'tax' => 10]], as: ['order_amount' => 110, 'total_tax_amount' => 10, 'payment_status' => 'unpaid', 'order_status' => 'confirmed']);
    }

    public function test_a_shop_that_has_odoo_off_reads_and_writes_nothing(): void
    {
        app(Installation::class)->rowOrNew()->update(['is_on' => false]);
        Installation::forget();
        app(Installation::class)->isOn();
        DB::enableQueryLog();

        app(RecordsMoney::class)->orderMoved(orderId: 100);
        $this->artisan('odoo:note-money')->assertSuccessful();

        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => !str_contains($query, 'odoo_installation')));
        $this->assertSame(0, OdooEvent::query()->count());
    }

    public function test_an_order_is_noted_when_it_is_paid_and_not_before_and_the_same_state_once(): void
    {
        $order = Order::query()->findOrFail(100);
        $order->update(['order_note' => 'by the door']);
        $this->assertSame(0, $this->noted());

        for ($time = 0; $time < 10; $time++) {
            $order->update(['payment_status' => 'paid', 'order_note' => "time {$time}"]);
        }
        $this->assertSame(1, $this->noted());

        DB::table('orders')->where('id', 100)->update(['updated_at' => now()]);
        $this->artisan('odoo:note-money')->assertSuccessful();
        $this->assertSame(1, $this->noted());
    }

    public function test_an_order_that_is_taken_back_by_its_transaction_leaves_no_note(): void
    {
        DB::beginTransaction();
        Order::query()->findOrFail(100)->update(['payment_status' => 'paid']);
        $this->assertSame(1, $this->noted());
        DB::rollBack();

        $this->assertSame(0, $this->noted());
    }

    public function test_money_written_past_the_models_is_found_by_the_hourly_look(): void
    {
        DB::table('orders')->where('id', 100)->update(['payment_status' => 'paid', 'updated_at' => now()]);
        $this->assertSame(0, $this->noted());

        $this->artisan('odoo:note-money')->assertSuccessful();
        $this->assertSame(1, $this->noted());

        $this->givenBack(id: 7, order: 100, line: 1000, amount: '55', quantity: 1);
        DB::table('refund_requests')->where('id', 7)->update(['updated_at' => now()]);
        $this->artisan('odoo:note-money')->assertSuccessful();
        $this->assertSame(2, $this->noted());
    }

    public function test_the_payment_of_an_order_by_itself_makes_its_invoice_and_its_payment(): void
    {
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE, DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT);

        Order::query()->findOrFail(100)->update(['payment_status' => 'paid']);
        app(TellingRun::class)->run();
        app(TellingRun::class)->run();

        $this->assertMoney('0', $this->theOnly('account.move')['amount_residual']);
        $this->assertMoney('110', $this->theOnly('account.payment')['amount']);
    }

    /** What the tellers of the invoices were handed: every domain that hears of it has a row of its own. */
    private function noted(): int
    {
        return OdooEvent::query()->where('name', RecordsMoney::MOVED)->where('domain', 'invoicing')->count();
    }
}
