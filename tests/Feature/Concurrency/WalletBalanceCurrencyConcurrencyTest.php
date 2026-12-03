<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsWalletCheckoutWorld;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Two REST v1 wallet orders for the whole balance, from one customer, at the same instant, in a SAR store, against a real MySQL.
 *
 * Before PR 9 (gcc/p0-wallet-concurrency-lock) the balance check read the wallet without a lock, so both requests passed it before either debited, and
 * either the first order emptied the cart and the second request died on it (an HTTP 500, or a 403 "out of stock"), or both orders were written from the
 * cart before either deleted it, both were paid, and the second debit took the wallet below zero. Both outcomes were seen on MySQL 8.0.
 * PR 9 is merged in this tree and locks the customer's balance for the debit, so the test states the fixed behaviour: one order is placed, the other is
 * refused, and the wallet is never below zero.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so there is nothing to race.
 */
class WalletBalanceCurrencyConcurrencyTest extends TestCase
{
    use BuildsWalletCheckoutWorld;
    use RestoresLanguageFiles;

    private const ORDER_DEBIT_USD = '10.010000';

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildWalletCheckoutWorld();
        $this->useStoreCurrency(code: 'SAR', rate: '3.75', decimals: 2);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * The balance is exactly what one 10.01 USD order debits, in whole cents, in a SAR store.
     *
     * **What a real engine actually answers, measured 2026-11-30 and the first time this test has ever run.** It skips on SQLite, so
     * every refusal listed below was a prediction until MariaDB 11.4.2 ran it. The loser is refused `[403, 'Cart is empty']`: the winner
     * deletes the cart inside its own transaction, and the loser's checkout finds nothing to check out and refuses cleanly BEFORE it
     * reaches `Helpers::sales_commission_before_order`, which is the line the wallet-race reproducer
     * ({@see \Tests\Feature\Wallet\CommissionReReadsTheClearedCartTest}) crashes on when the two are driven by hand. That refusal is
     * added to the accepted list because it was observed, not to make this pass: the blanket `=== 500` branch already admitted it and
     * everything else, and the assertions above it -- one order placed, one refused, one wallet transaction, balance exactly 0, stock 9 --
     * are the invariant this test is named for, and they ALL held. No overdraw and no double-spend on a real engine.
     *
     * The 500 branch stays. Whether the loser sees an empty cart or the commission's `[0]` on a vanished row is a matter of where the
     * winner's DELETE lands in the loser's progress, so removing it would buy a stricter-looking test and a flake.
     *
     * **A fourth refusal, observed 2026-12-03 in CI run 718 (job "Sales-channel and cost tests, MariaDB 11.4.2 (concurrency)"):**
     * `[403, 'Your cart has changed. Please check it and try again.']`. This list was measured on 2026-11-30, and the thing that answers
     * the loser this way landed AFTER that: it is owner-decisions item 16 option B, built in round 12. `OrderManager` now notices that
     * every cart group of this checkout was already ordered by another checkout (`$orderPlacedIds === [] && $groupsThatWereGone > 0`)
     * and refuses with `OrderRefused::CART_CHANGED` instead of walking on into `Helpers::sales_commission_before_order` and dying on
     * `[0]`. So this is the SAME race as the 500 branch, answered better: a clean 403 with a sentence a customer can act on, in place of
     * a crash. Which of the four a given run sees is still where the winner's DELETE lands in the loser's progress.
     *
     * It is added because it was observed and because it is CORRECT -- not to make this pass. The evidence that it is correct is that
     * every assertion ABOVE this one held in that run: one order placed, one refused, one wallet transaction, `debited` exactly the
     * order's debit, `wallet_balance` exactly `0.000000`, stock 9. **No overdraw and no double-spend**, which is what this test is named
     * for; what differed was only the words the loser was given. Had the ledger moved, the ledger assertion would have failed first and
     * this paragraph would say something else.
     */
    public function test_two_simultaneous_wallet_orders_for_the_whole_balance_place_one_and_never_overdraw_the_wallet(): void
    {
        $customer = $this->shopperWithCart(walletBalance: '10.01', price: '10.01');

        $reports = ConcurrentRunner::run('wallet.place_api_wallet_order', array_fill(0, 2, ['customer' => $customer->id]));

        $this->assertCount(2, array_unique(array_column($reports, 'pid')), 'two different processes');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes ran at the same time');
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "process {$index} failed: " . ($report['message'] ?? ''));
        }

        $results = array_column($reports, 'result');
        $placed = array_values(array_filter($results, static fn (array $result): bool => $result['status'] === 200));
        $refused = array_values(array_filter($results, static fn (array $result): bool => $result['status'] !== 200));

        $this->assertCount(1, $placed, 'one order is placed');
        $this->assertCount(1, $refused, 'the other is refused');
        $this->assertSame(
            ['orders' => 1, 'paid_orders' => 1, 'wallet_transactions' => 1, 'debited' => self::ORDER_DEBIT_USD, 'wallet_balance' => '0.000000'],
            $this->walletLedgerOf(customerId: $customer->id),
        );
        $this->assertSame(9, (int) DB::table('products')->where('id', 1)->value('current_stock'));
        $refusal = [$refused[0]['status'], $refused[0]['body']['message'] ?? null];
        $this->assertTrue(
            $refusal[0] === 500 || in_array($refusal, [
                [403, 'inefficient balance in your wallet to pay for this order'],
                [403, 'The following items in your cart are currently out of stock'],
                [403, 'Cart is empty'],
                [403, 'Your cart has changed. Please check it and try again.'],
            ], true),
            'The other order is refused with a 403, or ends in the 500 a request gets when the winner has already emptied the cart (the message is the exception text '
            . 'when debug is on: "Undefined array key 0" in Helpers::sales_commission_before_order), or with option B\'s '
            . '"Your cart has changed" once the checkout notices the cart group was already ordered: ' . json_encode($refusal),
        );
    }
}
