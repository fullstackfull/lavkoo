<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Refund\SellsPaysEditsAndGivesBack;

/**
 * Two confirmations of one payment at the same moment, each in a PHP process of its own, on a real MySQL or MariaDB: one record of what the
 * payment covered (D1-10). A second one would be a second payment to whoever gives the money back. And two returns of one order at the same
 * moment: the second finds the first one counted.
 */
class WhatAPaymentCoveredIsRecordedOnceTest extends ApiAddressTestCase
{
    use SellsPaysEditsAndGivesBack;

    private const REFERENCE = 'TXN-RACE-COVERED';

    private const PAYMENT_ROW = '7c1d9a04-55b2-4a7e-8f3d-2e6b0c914fac';

    private const DUE_ROW = '7c1d9a04-55b2-4a7e-8f3d-2e6b0c914fad';

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->theRecordOfPaymentsIsInstalled();
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            $this->dropTheRefundTables();
            $this->dropTheAdminRefundDesk();
            Schema::dropIfExists('order_payment_returns');
            Schema::dropIfExists('order_payment_shares');
            Schema::dropIfExists('order_edit_histories');
        }

        parent::tearDown();
    }

    public function test_two_simultaneous_confirmations_of_a_checkout_write_one_record(): void
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart(callerId: $customer->id, stock: 10);
        $addressId = $this->makeLegacyAddress(customerId: $customer->id)->id;
        $this->aPaymentThatWasTaken(self::PAYMENT_ROW, self::REFERENCE, '375.00', []);

        $this->bothAtOnce('paid_settlement.settle', [
            'customer' => $customer->id, 'address' => $addressId, 'reference' => self::REFERENCE, 'payment' => self::PAYMENT_ROW,
        ]);

        $order = DB::table('orders')->sole();
        $record = DB::table('order_payment_shares')->sole();
        $this->assertSame([(int) $order->id, 'gateway', self::PAYMENT_ROW], [(int) $record->order_id, $record->payment_type, $record->payment_id]);
        $this->assertSame(['375.00', 'SAR'], [self::money($record->payment_amount, 2), $record->payment_currency]);
        $this->assertSame(self::money($order->order_amount, 6), self::money($record->covered_amount, 6));
    }

    public function test_two_simultaneous_confirmations_of_a_due_write_one_record_of_the_due(): void
    {
        $this->theOrderHasADueOf(orderAmount: 100, due: 60);
        $this->aPaymentThatWasTaken(self::DUE_ROW, 'TXN-RACE-DUE', '225.00', ['order_id' => 1, 'order_amount' => 160]);

        $this->bothAtOnce('paid_settlement.settle_a_due', ['payment' => self::DUE_ROW]);

        $this->assertSame('160.00', self::money(DB::table('orders')->where('id', 1)->value('order_amount'), 2));
        $this->assertSame(
            [[self::PAYMENT_ROW, '100.00'], [self::DUE_ROW, '60.00']],
            DB::table('order_payment_shares')->orderBy('id')->get()
                ->map(static fn (object $row): array => [$row->payment_id, self::money($row->covered_amount, 2)])->all(),
        );
    }

    /** Two refunds of 60 of an order of 100, decided at the same moment: the second one waits, and finds 40 of the 100 left to give back. */
    public function test_two_refunds_decided_at_the_same_moment_give_back_the_payment_once(): void
    {
        $this->theOrderHasADueOf(orderAmount: 100, due: 0);
        $this->buildTheRefundTables();
        $this->buildTheAdminRefundDesk();

        $reports = $this->bothAtOnce('paid_settlement.take_a_refund', ['order' => 1, 'stored' => 60], ['refund' => 1], ['refund' => 2]);

        $given = array_column($reports, 'result');
        sort($given);
        $this->assertSame(['150.00', '225.00'], $given);
        $this->assertSame('375.00', self::money(DB::table('order_payment_returns')->sum('amount'), 2));
    }

    /** An order of the checkout above, paid for and edited since, as the edit leaves it. */
    private function theOrderHasADueOf(int $orderAmount, int $due): void
    {
        $this->addTheOrderEditColumns();
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        DB::table('orders')->insert([
            'id' => 1, 'customer_id' => $this->makeCustomer()->id, 'order_amount' => $orderAmount, 'edit_due_amount' => $due, 'edited_status' => 1,
            'payment_status' => 'unpaid', 'order_status' => 'confirmed', 'payment_method' => 'ssl_commerz', 'transaction_ref' => self::REFERENCE,
        ]);
        DB::table('order_edit_histories')->insert([
            'u_id' => (string) Str::uuid(), 'order_id' => 1, 'order_due_amount' => $due, 'order_due_payment_status' => 'unpaid',
        ]);
        DB::table('order_payment_shares')->insert([
            'order_id' => 1, 'payment_type' => 'gateway', 'payment_id' => self::PAYMENT_ROW, 'payment_amount' => 375, 'payment_currency' => 'SAR',
            'covered_amount' => $orderAmount, 'covered_before' => 0, 'covered_in_all' => $orderAmount, 'created_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $additionalData */
    private function aPaymentThatWasTaken(string $id, string $reference, string $amount, array $additionalData): void
    {
        DB::table('payment_requests')->insert([
            'id' => $id, 'payment_method' => 'ssl_commerz', 'transaction_id' => $reference, 'payment_amount' => $amount, 'currency_code' => 'SAR',
            'is_paid' => 1, 'additional_data' => json_encode((object) $additionalData), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param array<string, mixed> $both what the two have in common
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     *
     * @return list<array<string, mixed>>
     */
    private function bothAtOnce(string $operation, array $both, array $first = [], array $second = []): array
    {
        $reports = ConcurrentRunner::run($operation, [$both + $first, $both + $second]);

        $this->assertSame([], array_values(array_filter($reports, static fn (array $report): bool => !$report['ok'])), 'one of the two failed');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the two did not overlap, so the test proves nothing');

        return $reports;
    }
}
