<?php

namespace Tests\Feature\Refund;

use App\Events\RefundEvent;
use App\Models\LegalEntity;
use App\Models\MyFatoorahRefund;
use App\Models\Order;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\CreditNotes;
use App\Services\Refund\MarkingARefundRequestPaid;
use App\Services\Refund\WhatAnOrderGaveBack;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;

/**
 * i:859 (R-018): money given back on an invoiced order gets a credit note, numbered in the series of the company that sold it.
 *
 * The order is sold and paid through the routes a customer uses, and the refund is marked paid on the refund desk's own screen.
 */
class ARefundOfAnInvoicedOrderIsGivenACreditNoteTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;

    private const MIGRATION = 'migrations/2027_03_18_100000_create_legal_entity_credit_notes_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-01-05 09:00:00');
        Event::fake([RefundEvent::class]);
        $this->buildTheRefundPayoutWorld();
        $this->buildTheTrail();
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        (require database_path('migrations/2027_02_02_100000_create_legal_entity_invoice_numbers_table.php'))->up();
        (require database_path('migrations/2027_03_22_100000_say_from_which_day_a_company_numbers_its_invoices.php'))->up();
        (require database_path(self::MIGRATION))->up();
        config([
            'gcc.storefronts.legal_entities.enabled' => true,
            'gcc.invoice.series' => ['enabled' => true, 'format' => '{series}-{number:4}'],
            'gcc.invoice.credit_notes' => ['enabled' => true, 'format' => '{series}-CN-{year}-{number:4}'],
        ]);
        $this->aCompanyIn('SA');
        $this->aCompanyIn('KW');
        LegalEntity::query()->update(['invoices_numbered_from' => '2027-01-01']);
        $this->forgetWhatWasRemembered();
    }

    protected function tearDown(): void
    {
        foreach ([CreditNotes::TABLE, 'legal_entity_invoice_numbers', 'order_edit_histories', 'audit_logs', 'myfatoorah_refunds'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropTheRefundPayoutWorld();
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array{0: int, 1: int} the order and the refund request that waits on its one line */
    private function sellAndAskForARefund(string $transaction, string $country = 'SA', int $product = 1): array
    {
        [$customer, $order, $lines] = $this->payFrom($country, [$product], $transaction);
        $this->askForRefund($customer, $country, $lines[0]);

        return [$order, (int) DB::table('refund_requests')->where('order_id', $order)->value('id')];
    }

    private function invoice(int $order): ?string
    {
        return app(InvoiceNumberAllocator::class)->allocate(Order::withoutGlobalScopes()->findOrFail($order));
    }

    private function openTheNotesOf(int $order): void
    {
        app(CreditNotes::class)->issue(Order::withoutGlobalScopes()->findOrFail($order));
    }

    /** @return list<array{0: int, 1: string, 2: string, 3: string}> */
    private function notes(): array
    {
        return DB::table(CreditNotes::TABLE)->orderBy('id')->get()
            ->map(static fn (object $note): array => [(int) $note->order_id, $note->source_type, $note->formatted, $note->invoice_number])->all();
    }

    public function test_each_refund_the_desk_pays_is_given_the_next_note_of_the_company_that_sold(): void
    {
        [$first, $refundOfTheFirst] = $this->sellAndAskForARefund('TXN-1');
        [$second, $refundOfTheSecond] = $this->sellAndAskForARefund('TXN-2');
        [$kuwaiti, $refundOfTheKuwaiti] = $this->sellAndAskForARefund('TXN-3', country: 'KW', product: 3);
        $this->assertSame(['INV-SA-0001', 'INV-SA-0002', 'INV-KW-0001'], array_map($this->invoice(...), [$first, $second, $kuwaiti]));
        $this->assertSame([], $this->notes(), 'an invoice alone takes no credit note');

        foreach ([$refundOfTheSecond, $refundOfTheFirst, $refundOfTheKuwaiti] as $refund) {
            $this->refundItThroughTheAdminScreen($refund)->assertOk();
        }

        $expected = [
            [$second, 'refund', 'INV-SA-CN-2027-0001', 'INV-SA-0002'],
            [$first, 'refund', 'INV-SA-CN-2027-0002', 'INV-SA-0001'],
            [$kuwaiti, 'refund', 'INV-KW-CN-2027-0001', 'INV-KW-0001'],
        ];
        $this->assertSame($expected, $this->notes());

        $note = DB::table(CreditNotes::TABLE)->where('order_id', $first)->first();
        $order = Order::withoutGlobalScopes()->findOrFail($first);
        $refunded = DB::table('refund_requests')->where('id', $refundOfTheFirst)->value('amount');
        $this->assertGreaterThan(0, (float) $note->amount);
        $this->assertEqualsWithDelta(orderAmount(order: $order, amount: $refunded), (float) $note->amount, 0.000001);
        $this->assertSame(orderCurrencyCode($order), $note->currency);
        $this->assertSame((int) $order->legal_entity_id, (int) $note->legal_entity_id);

        array_map($this->openTheNotesOf(...), [$first, $second, $kuwaiti]);
        $this->assertSame($expected, $this->notes(), 'opening the papers again gives no second note');
        $this->assertSame(3, DB::table('legal_entity_invoice_numbers')->count(), 'and a note takes no number of the invoices');
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function whatLeavesARefundWithoutANote(): array
    {
        return [
            'as it ships' => [['gcc.invoice.credit_notes' => ['enabled' => false, 'format' => '{series}-CN-{number:6}']]],
            'a switch and no format' => [['gcc.invoice.credit_notes.format' => null]],
            'a format that numbers nothing' => [['gcc.invoice.credit_notes.format' => 'CN-{year}']],
            'invoices that carry no number' => [['gcc.invoice.series.enabled' => false]],
        ];
    }

    #[DataProvider('whatLeavesARefundWithoutANote')]
    public function test_a_refund_is_paid_as_it_was_and_noted_nowhere(array $settings): void
    {
        config($settings);
        [$order, $refund] = $this->sellAndAskForARefund('TXN-OFF');
        $this->invoice($order);

        $this->refundItThroughTheAdminScreen($refund)->assertOk();
        $this->openTheNotesOf($order);

        $this->assertSame('refunded', DB::table('refund_requests')->where('id', $refund)->value('status'));
        $this->assertSame([], $this->notes());
    }

    public function test_it_ships_off_with_the_shape_of_the_invoices(): void
    {
        $shipped = (require config_path('gcc.php'))['invoice'];

        $this->assertSame(['enabled' => false, 'format' => '{series}-CN-{number:6}'], $shipped['credit_notes']);
        $this->assertSame('{series}-{number:6}', $shipped['series']['format'], 'a note reads like the invoices of its company and is never taken for one');
    }

    public function test_an_order_refunded_before_its_invoice_was_opened_is_noted_when_the_invoice_is(): void
    {
        [$order, $refund] = $this->sellAndAskForARefund('TXN-EARLY');
        $this->refundItThroughTheAdminScreen($refund)->assertOk();
        $this->assertSame([], $this->notes(), 'there is no invoice to note anything of');

        $this->invoice($order);
        $this->openTheNotesOf($order);

        $this->assertSame([[$order, 'refund', 'INV-SA-CN-2027-0001', 'INV-SA-0001']], $this->notes());
    }

    /** The same sale when nobody opens its paper: the run that gives the invoice its number gives the note its own. */
    public function test_an_order_refunded_before_its_invoice_was_numbered_is_noted_by_the_run_that_numbers_it(): void
    {
        [$order, $refund] = $this->sellAndAskForARefund('TXN-UNOPENED');
        $this->refundItThroughTheAdminScreen($refund)->assertOk();

        $this->assertSame(0, Artisan::call('gcc:invoice-numbers:issue'));

        $this->assertSame([[$order, 'refund', 'INV-SA-CN-2027-0001', 'INV-SA-0001']], $this->notes());
    }

    public function test_a_refund_that_is_taken_back_leaves_no_note_and_no_gap(): void
    {
        [$order, $refund] = $this->sellAndAskForARefund('TXN-ROLLED-BACK');
        $this->invoice($order);

        try {
            DB::transaction(function () use ($refund, $order): void {
                $this->assertTrue(app(MarkingARefundRequestPaid::class)->claim(refundId: $refund, orderId: $order));
                $this->assertSame([], $this->notes(), 'nothing is numbered while the refund can still fail');

                throw new RuntimeException('the wallet refused the credit');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame([], $this->notes());

        $this->refundItThroughTheAdminScreen($refund)->assertOk();
        $this->assertSame([[$order, 'refund', 'INV-SA-CN-2027-0001', 'INV-SA-0001']], $this->notes());
    }

    /** The money has moved by the time its note is written, so the note is what waits. */
    public function test_a_note_that_cannot_be_written_costs_the_customer_nothing_and_is_issued_later(): void
    {
        [$order, $refund] = $this->sellAndAskForARefund('TXN-BROKEN');
        $this->invoice($order);
        Schema::table(CreditNotes::TABLE, static fn (Blueprint $table) => $table->renameColumn('currency', 'broken'));

        $this->refundItThroughTheAdminScreen($refund)->assertOk();
        $this->assertSame('refunded', DB::table('refund_requests')->where('id', $refund)->value('status'));
        $this->assertSame([], $this->notes());

        Schema::table(CreditNotes::TABLE, static fn (Blueprint $table) => $table->renameColumn('broken', 'currency'));
        $this->openTheNotesOf($order);
        $this->assertCount(1, $this->notes());
    }

    public function test_a_cancellation_that_pays_the_wallet_back_is_noted_once(): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION);
        [, $order] = $this->payFrom('SA', [1], 'TXN-CANCELLED');
        $this->invoice($order);

        $outcome = app(CancellationRefund::class)->claimAndPay(order: Order::withoutGlobalScopes()->findOrFail($order), status: 'canceled', channel: 'admin_panel');

        $this->assertGreaterThan(0.0, $outcome->paid);
        $this->assertSame([[$order, 'cancellation', 'INV-SA-CN-2027-0001', 'INV-SA-0001']], $this->notes());
        $this->openTheNotesOf($order);
        $this->assertCount(1, $this->notes());
    }

    /** The invoice of an edited order is printed again with the lower amounts, so a note would take the same money off twice. */
    public function test_the_return_of_an_edit_is_not_noted(): void
    {
        [, $order] = $this->payFrom('SA', [1], 'TXN-EDITED');
        $this->invoice($order);
        DB::table('order_edit_histories')->insert(['u_id' => (string) Str::uuid(), 'order_id' => $order, 'order_return_amount' => 10, 'order_return_payment_status' => 'returned', 'order_return_payment_method' => 'wallet']);
        $this->assertCount(1, WhatAnOrderGaveBack::eachTimeOn(orderId: $order, customerId: null));

        $this->openTheNotesOf($order);

        $this->assertSame([], $this->notes());
    }

    private function sentByTheGateway(int $order, float $amount, string $status = MyFatoorahRefund::STATUS_EXECUTED): int
    {
        if (!Schema::hasTable('myfatoorah_refunds')) {
            (require database_path('migrations/2026_11_08_100003_create_myfatoorah_refunds_table.php'))->up();
        }

        return (int) DB::table('myfatoorah_refunds')->insertGetId([
            'payment_attempt_id' => 1, 'order_id' => $order, 'external_identifier' => uniqid('refund-'), 'amount' => $amount,
            'currency' => orderCurrencyCode(Order::withoutGlobalScopes()->findOrFail($order)), 'status' => $status,
        ]);
    }

    /** What an operator sent on the gateway's screen with no refund request is money given back as well, once the gateway has carried it out. */
    public function test_a_refund_sent_through_the_gateway_alone_is_noted_when_it_was_carried_out(): void
    {
        [, $order] = $this->payFrom('SA', [1], 'TXN-GATEWAY');
        $this->invoice($order);
        $sent = $this->sentByTheGateway($order, 12.5, MyFatoorahRefund::STATUS_PENDING);
        $this->openTheNotesOf($order);
        $this->assertSame([], $this->notes(), 'the gateway may still decline it');

        DB::table('myfatoorah_refunds')->where('id', $sent)->update(['status' => MyFatoorahRefund::STATUS_EXECUTED]);
        $this->openTheNotesOf($order);

        $this->assertSame([[$order, 'gateway', 'INV-SA-CN-2027-0001', 'INV-SA-0001']], $this->notes());
        $this->assertEqualsWithDelta(12.5, (float) DB::table(CreditNotes::TABLE)->value('amount'), 0.000001);
    }

    /** Sent on the gateway's screen and then written down on the desk's, the same money is one note, whichever of the two came first. */
    #[DataProvider('bothOrders')]
    public function test_a_refund_on_both_screens_is_one_note(bool $theGatewayFirst): void
    {
        [$order, $refund] = $this->sellAndAskForARefund('TXN-BOTH');
        $this->invoice($order);
        $amount = (float) orderAmount(order: Order::withoutGlobalScopes()->findOrFail($order), amount: DB::table('refund_requests')->where('id', $refund)->value('amount'));

        $steps = [
            fn () => $this->sentByTheGateway($order, $amount) && $this->openTheNotesOf($order),
            fn () => $this->refundItThroughTheAdminScreen($refund, WhatAnOrderGaveBack::DIGITALLY_PAID)->assertOk(),
        ];
        foreach ($theGatewayFirst ? $steps : array_reverse($steps) as $step) {
            $step();
        }
        $this->openTheNotesOf($order);

        $this->assertSame([[$order, $theGatewayFirst ? 'gateway' : 'refund', 'INV-SA-CN-2027-0001', 'INV-SA-0001']], $this->notes());
    }

    /** @return array<string, array{0: bool}> */
    public static function bothOrders(): array
    {
        return ['the gateway first' => [true], 'the desk first' => [false]];
    }

    public function test_a_table_whose_numbers_were_handed_out_is_not_rolled_back(): void
    {
        [$order, $refund] = $this->sellAndAskForARefund('TXN-KEPT');
        $this->invoice($order);
        $this->refundItThroughTheAdminScreen($refund)->assertOk();

        $this->expectException(RuntimeException::class);
        (require database_path(self::MIGRATION))->down();
    }
}
