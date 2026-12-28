<?php

namespace Tests\Feature\Refund;

use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\CancellationRefundOutcome;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\Wallet\WalletTables;

/**
 * A cancellation that owes the wallet and cannot pay it goes through, and says so to the person who made it (e:331).
 *
 * The wallet refuses a credit while it is switched off, and it answers the refusal instead of throwing it, so a counter sale paid from the
 * wallet was cancelled with nothing given back and nobody told: the panel painted a green "status changed successfully", and the customer's
 * money stayed where it was until they asked for it. The order is still cancelled, because the goods are not going out either way. What is
 * new is the sentence, and that it is seen: in `message`, which every version of the panels' script shows, and under a flag of its own that
 * keeps it on the screen until somebody reads it.
 */
class MoneyACancellationCouldNotPayBackIsSaidTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;

    private const OPENING = 1000.0;

    private const SENTENCE = 'The money was not paid back to the customer and must be given back by hand';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->buildWhatACancellationReads();
        $this->shopSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
    }

    protected function tearDown(): void
    {
        $this->dropWhatACancellationReads();

        parent::tearDown();
    }

    /** @return array{0: User, 1: list<int>} a customer and the orders of one checkout, one from each shop */
    private function ordersPaidFromTheWallet(int ...$shops): array
    {
        $customer = $this->makeCustomer(['wallet_balance' => self::OPENING]);
        foreach ($shops as $shop) {
            $this->putInTheCartFromTheShopOf($customer, seller: $shop, price: 100);
        }

        return [$customer, $this->payFromTheWallet($customer)];
    }

    private function theWalletIsSwitchedOff(): void
    {
        WalletTables::setSetting('wallet_status', '0');
    }

    private function changed(): string
    {
        return translate('status_change_successfully');
    }

    /** @return array<string, array{0: string}> */
    public static function eitherPanel(): array
    {
        return ['the admin panel' => ['moveAsTheAdministrator'], 'the vendor panel' => ['moveAsTheSeller']];
    }

    #[DataProvider('eitherPanel')]
    public function test_the_order_is_cancelled_and_the_answer_says_that_the_money_is_still_owed(string $cancelledFrom): void
    {
        [$customer, [$order]] = $this->ordersPaidFromTheWallet(11);
        $this->theWalletIsSwitchedOff();

        $this->$cancelledFrom($order, 'canceled')->assertOk()->assertExactJson([
            'status' => 1,
            'message' => $this->changed() . '. ' . self::SENTENCE,
            CancellationRefundOutcome::OWED_FLAG => true,
        ]);

        $this->assertSame('canceled', DB::table('orders')->where('id', $order)->value('order_status'));
        $this->assertSame(self::OPENING - 100, WalletTables::walletBalance($customer->id));
        $this->assertSame([], $this->givenBackTo($customer));
    }

    /** As it ships, the only order this can happen to is the counter sale, and it happened to it in silence. */
    #[DataProvider('eitherPanel')]
    public function test_as_shipped_a_counter_sale_says_it_too(string $cancelledFrom): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);
        [, [$order]] = $this->ordersPaidFromTheWallet(11);
        DB::table('orders')->where('id', $order)->update(['order_type' => 'POS', 'payment_method' => 'wallet']);
        $this->theWalletIsSwitchedOff();

        $this->$cancelledFrom($order, 'canceled')
            ->assertOk()
            ->assertJsonPath(CancellationRefundOutcome::OWED_FLAG, true)
            ->assertJsonPath('message', $this->changed() . '. ' . self::SENTENCE);
    }

    /** A cancellation that owes nothing, and one that paid what it owed, are answered as every move always has been. */
    #[DataProvider('eitherPanel')]
    public function test_an_answer_that_owes_nothing_is_the_one_the_panels_have_always_given(string $cancelledFrom): void
    {
        [, [$paidBack]] = $this->ordersPaidFromTheWallet(11);
        $asEver = ['status' => 1, 'message' => $this->changed()];

        $this->$cancelledFrom($paidBack, 'canceled')->assertOk()->assertExactJson($asEver);

        $this->theWalletIsSwitchedOff();
        RefundFlows::reopenedBeforeItWasRefused($paidBack);
        $this->$cancelledFrom($paidBack, 'canceled')->assertOk()->assertExactJson($asEver);
    }

    /** One answer speaks for every order that was ticked, so it has to say which of them are owed: nothing else on the page will. */
    public function test_the_bulk_answer_names_the_orders_that_are_owed(): void
    {
        [, [$first, $second]] = $this->ordersPaidFromTheWallet(11, 12);
        $this->moveAsTheAdministrator($first, 'canceled')->assertOk();
        RefundFlows::reopenedBeforeItWasRefused($first);
        $this->theWalletIsSwitchedOff();

        $this->postJson('/admin/orders/bulk-status', ['ids' => [$first, $second], 'order_status' => 'canceled'])->assertOk()->assertExactJson([
            'status' => 1,
            'updated' => 2,
            'skipped' => [],
            'message' => strtr(translate('updated_:things'), [':things' => countOf(of: 'order', count: 2)]) . '. ' . self::SENTENCE . ': #' . $second,
            CancellationRefundOutcome::OWED_FLAG => true,
        ]);
    }

    public function test_the_bulk_answer_says_nothing_of_it_when_nothing_is_owed(): void
    {
        [$customer, $orders] = $this->ordersPaidFromTheWallet(11, 12);
        $this->moveAsTheAdministrator($orders[0], 'processing')->assertOk();

        $this->postJson('/admin/orders/bulk-status', ['ids' => $orders, 'order_status' => 'canceled'])->assertOk()->assertExactJson([
            'status' => 1, 'updated' => 2, 'skipped' => [], 'message' => strtr(translate('updated_:things'), [':things' => countOf(of: 'order', count: 2)]),
        ]);
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id), 'both halves of the one debit are back');
    }

    /** The wallet answers a write that broke as it answers one it refuses, with nothing written; the person hears the same sentence. */
    public function test_a_credit_that_breaks_half_way_is_a_debt_too(): void
    {
        [$customer, [$order]] = $this->ordersPaidFromTheWallet(11);
        WalletTransaction::creating(static fn (): never => throw new RuntimeException('the ledger could not be written'));

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertExactJson([
            'status' => 1,
            'message' => $this->changed() . '. ' . self::SENTENCE,
            CancellationRefundOutcome::OWED_FLAG => true,
        ]);

        $this->assertSame('canceled', DB::table('orders')->where('id', $order)->value('order_status'));
        $this->assertSame(self::OPENING - 100, WalletTables::walletBalance($customer->id), 'the balance went back with the row');
    }

    /**
     * The last refusal: the customer's account went while the cancellation was on its way. The admin panel turns an order without a customer
     * away before this, so only a race arrives here, and what it leaves is a debt all the same.
     */
    public function test_a_customer_who_is_gone_is_a_debt_and_not_an_error(): void
    {
        [$customer, [$order]] = $this->ordersPaidFromTheWallet(11);
        $asItWasRead = Order::findOrFail($order);
        DB::table('users')->where('id', $customer->id)->delete();

        $outcome = app(CancellationRefund::class)->claimAndPay(
            order: $asItWasRead,
            status: 'canceled',
            channel: WhenADeliveryNeedsItsMoneyFirst::ADMIN_PANEL,
        );

        $this->assertEquals(new CancellationRefundOutcome(claimed: true, paid: 0.0, owed: 100.0), $outcome);
        $this->assertSame('canceled', DB::table('orders')->where('id', $order)->value('order_status'));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the script, where it starts to change a status, and the toast it answers with */
    public static function theScriptsThatShowTheAnswer(): array
    {
        $theOrdersPage = ['$("#order_status").on(\'change\'', 'toastMagic.success(response?.message)'];

        return [
            'the admin\'s order page' => ['public/assets/back-end/js/admin/order.js', ...$theOrdersPage],
            'the vendor\'s order page' => ['public/assets/back-end/js/vendor/order.js', ...$theOrdersPage],
            'the admin\'s list of orders' => ['resources/views/admin-views/order/list.blade.php', 'fetch(endpoint', 'title: body.message'],
        ];
    }

    /**
     * Each of the three ways a panel cancels an order shows its answer in a toast and reloads the page, which takes the toast with it. So
     * each asks for the flag first, and an answer that carries it waits in a dialog until it is dismissed.
     */
    #[DataProvider('theScriptsThatShowTheAnswer')]
    public function test_the_page_keeps_the_sentence_on_the_screen_until_it_is_read(string $script, string $start, string $toast): void
    {
        $handler = strstr(file_get_contents(base_path($script)), $start);
        $beforeTheToast = strstr($handler, $toast, before_needle: true);

        $this->assertIsString($beforeTheToast, "{$script} no longer answers a change of status with this toast");
        $this->assertMatchesRegularExpression(
            '/' . CancellationRefundOutcome::OWED_FLAG . '\) \{\s*Swal\.fire\(\{[^}]*\bmessage\b[^}]*\}\)'
                . '\.then\([^\n]*location\.reload\(\)[^\n]*\);\s*return;/',
            $beforeTheToast,
            "{$script} does not hold the page until the sentence has been read",
        );
    }
}
