<?php

namespace Tests\Feature\Refund;

use App\Models\Order;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\WhatACancellationGaveBack;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The ledger's own answer to "has cancelling this order paid it back already", and the moment a cancellation asks it (e:331).
 *
 * Two writers stand on it. A cancellation asks before it pays, so that an order reopened and cancelled again is paid back once; and the
 * refund desk has to ask before it pays, so that it does not give back what a cancellation gave. What each of them sees when they arrive
 * together is in tests/Feature/Concurrency/RefundConcurrencyTest.php, which needs a real engine.
 */
class WhatACancellationGaveBackTest extends TestCase
{
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function aLedgerRow(string $reference, string $type = 'order_refund', int $customer = RefundFlows::CUSTOMER_ID): void
    {
        DB::table('wallet_transactions')->insert([
            'user_id' => $customer, 'transaction_id' => fake()->uuid(), 'transaction_type' => $type, 'reference' => $reference,
            'credit' => 25, 'debit' => 0, 'admin_bonus' => 0, 'balance' => 25, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function gaveBack(): ?float
    {
        return (new WhatACancellationGaveBack())->forOrder(['id' => RefundFlows::ORDER_ID, 'customer_id' => RefundFlows::CUSTOMER_ID]);
    }

    /** @return list<string> the tables the work spoke to, each with the word it began with, in the order it spoke to them */
    private function whatIsAskedOfTheDatabase(Closure $work): array
    {
        $asked = [];
        DB::listen(static function (QueryExecuted $query) use (&$asked): void {
            if (preg_match('/^(select|update|insert).*?[`"](orders|wallet_transactions)[`"]/', $query->sql, $words)) {
                $asked[] = $words[1] . ' ' . $words[2];
            }
        });
        $work();

        return $asked;
    }

    /** @return array<string, array{0: string}> */
    public static function whateverTheOrderWasCalled(): array
    {
        return ['a counter sale' => ['pos_order_cancel_'], 'an order from a checkout' => ['order_cancel_']];
    }

    /** Both references count, because the type of an order is a column somebody can correct and the row was written before they did. */
    #[DataProvider('whateverTheOrderWasCalled')]
    public function test_it_is_found_under_either_reference_a_cancellation_writes(string $prefix): void
    {
        $this->assertNull($this->gaveBack(), 'nothing has paid, which is not the same as having paid nothing');

        $this->aLedgerRow($prefix . RefundFlows::ORDER_ID);

        $this->assertSame(25.0, $this->gaveBack());
    }

    /** An order this used to pay twice still has both rows, and what the customer has had back is their sum. */
    public function test_an_order_that_was_once_paid_twice_answers_both(): void
    {
        $this->aLedgerRow('pos_order_cancel_' . RefundFlows::ORDER_ID);
        $this->aLedgerRow('pos_order_cancel_' . RefundFlows::ORDER_ID);

        $this->assertSame(50.0, $this->gaveBack());
    }

    public function test_nothing_else_in_the_ledger_is_a_cancellation_of_this_order(): void
    {
        $this->aLedgerRow('order_cancel_1');
        $this->aLedgerRow('order_cancel_1' . RefundFlows::ORDER_ID);
        $this->aLedgerRow('order_cancel_' . RefundFlows::ORDER_ID, customer: 2);
        $this->aLedgerRow('order_cancel_' . RefundFlows::ORDER_ID, type: 'order_place');
        $this->aLedgerRow('order refund');

        $this->assertNull($this->gaveBack(), 'the desk\'s own refund among them: that one is found on the refund request');
    }

    /** The number a guest's order carries is the guest's. What the customer who has the same one was ever paid is not this order's money. */
    public function test_a_guests_order_has_given_nobody_anything_back(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'canceled');
        $this->aLedgerRow('order_cancel_' . RefundFlows::ORDER_ID);
        $this->assertSame(25.0, (new WhatACancellationGaveBack())->forTheOrderHeld(orderId: RefundFlows::ORDER_ID));

        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['is_guest' => 1]);

        $this->assertNull((new WhatACancellationGaveBack())->forTheOrderHeld(orderId: RefundFlows::ORDER_ID));
    }

    /** The desk's way in: the order's row is taken before the ledger is read, or what it reads may be older than the row it waited for. */
    public function test_the_desk_holds_the_order_before_it_looks(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'canceled');
        $this->aLedgerRow('order_cancel_' . RefundFlows::ORDER_ID);
        $gaveBack = null;

        $asked = $this->whatIsAskedOfTheDatabase(static function () use (&$gaveBack): void {
            $gaveBack = DB::transaction(static fn (): ?float => (new WhatACancellationGaveBack())->forTheOrderHeld(orderId: RefundFlows::ORDER_ID));
        });

        $this->assertSame(25.0, $gaveBack);
        $this->assertSame(['select orders', 'select wallet_transactions'], $asked);
        $this->assertNull((new WhatACancellationGaveBack())->forTheOrderHeld(orderId: 999), 'and an order that is not there gave nothing back');
    }

    /** @return list<string> what cancelling the order says to the database, once the caller has read it as every writer of a status does */
    private function whatCancellingItAsks(): array
    {
        $order = Order::findOrFail(RefundFlows::ORDER_ID);

        return $this->whatIsAskedOfTheDatabase(static fn () => app(CancellationRefund::class)->claimAndPay(
            order: $order,
            status: 'canceled',
            channel: WhenADeliveryNeedsItsMoneyFirst::ADMIN_PANEL,
        ));
    }

    /**
     * Under REPEATABLE READ the first plain read of a transaction fixes what the rest of it can see. So the move of the status, which waits
     * for whoever holds the order, has to be the first thing a cancellation says: a look made before it would miss what they committed.
     */
    public function test_a_cancellation_claims_the_order_before_it_reads_anything(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', orderType: 'POS', paymentMethod: 'wallet');

        $this->assertSame(
            ['update orders', 'select orders', 'select wallet_transactions', 'insert wallet_transactions'],
            array_slice($this->whatCancellingItAsks(), 0, 4),
        );
    }

    /** The copy a caller holds is as old as its request. An order edited since then is paid back at what it costs now. */
    public function test_the_amount_is_that_of_the_order_as_the_claim_found_it(): void
    {
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY]);
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', paymentMethod: 'pay_by_wallet');
        $asTheRequestReadIt = Order::findOrFail(RefundFlows::ORDER_ID);
        DB::table('orders')->update(['order_amount' => 80]);

        app(CancellationRefund::class)->claimAndPay(
            order: $asTheRequestReadIt,
            status: 'canceled',
            channel: WhenADeliveryNeedsItsMoneyFirst::ADMIN_PANEL,
        );

        $this->assertSame(80.0, $this->gaveBack());
    }

    /** The ledger has no index on a customer or a reference, so a cancellation that would pay nothing does not read it through. */
    public function test_the_ledger_is_asked_only_by_a_cancellation_that_would_pay(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', paymentMethod: 'pay_by_wallet');

        $this->assertNotContains('select wallet_transactions', $this->whatCancellingItAsks(), 'as shipped it pays none of these');

        DB::table('orders')->update(['order_status' => 'confirmed']);
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY]);
        $this->assertContains('select wallet_transactions', $this->whatCancellingItAsks());
    }
}
