<?php

namespace Tests\Feature\Security;

use App\Exceptions\AuditLineNotWrittenException;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\Wallet\WalletTables;

/**
 * An operator's click on "canceled" moves a customer's money, so it leaves a line saying who clicked and what moved (G-14; e:331).
 *
 * The ledger row beside it answers what was paid and names a role, `admin` or `seller`, and no person. And the case that needs a person
 * most writes no ledger row at all: a wallet that would not take the credit, where the money is still the customer's and nobody but the
 * operator was told. That one has a name of its own in the trail, so that whoever looks for money the platform still owes can ask for it.
 *
 * Whether a line that cannot be written may STOP the cancellation is the operator's decision, as it is for every money action of the panels:
 * `gcc.staff.sensitive_actions.money_required`, which ships off. The last two cases drive both on a host whose trail is missing.
 */
class ACancellationThatPaysRecordsItselfTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;

    private const OPENING = 1000.0;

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

    /** @return array{0: User, 1: int} */
    private function anOrderPaidFromTheWallet(): array
    {
        $customer = $this->makeCustomer(['wallet_balance' => self::OPENING]);
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: 100);
        [$order] = $this->payFromTheWallet($customer);
        DB::table('audit_logs')->delete();

        return [$customer, $order];
    }

    private function theTrailIsMissing(): void
    {
        Schema::drop('audit_logs');
        AuditLogger::forget();
    }

    /** @return array<string, mixed> */
    private function theOneLine(): array
    {
        return (array) DB::table('audit_logs')->sole();
    }

    /** @return array<string, array{0: string, 1: string, 2: int, 3: string}> how it is cancelled, by whom, and the name of that panel */
    public static function eitherPanel(): array
    {
        return [
            'the admin panel' => ['moveAsTheAdministrator', 'admin', 1, 'admin_panel'],
            'the vendor panel' => ['moveAsTheSeller', 'seller', 11, 'vendor_panel'],
        ];
    }

    #[DataProvider('eitherPanel')]
    public function test_a_cancellation_that_paid_the_wallet_names_who_made_it_and_what_it_moved(
        string $cancelledFrom,
        string $actor,
        int $actorId,
        string $channel,
    ): void {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();

        $this->$cancelledFrom($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $line = $this->theOneLine();
        $this->assertSame([CancellationRefund::PAID, 'order', (string) $order], [$line['action'], $line['subject_type'], $line['subject_id']]);
        $this->assertSame([$actor, $actorId], [$line['actor_type'], (int) $line['actor_id']]);
        $this->assertSame(['order_status' => 'confirmed'], json_decode((string) $line['before'], true));
        $this->assertSame(['order_status' => 'canceled'], json_decode((string) $line['after'], true));
        $this->assertEquals([
            'amount' => 100.0,
            'reference' => 'order_cancel_' . $order,
            'payment_method' => 'pay_by_wallet',
            'channel' => $channel,
            'customer_id' => $customer->id,
            'seller_id' => 11,
        ], json_decode((string) $line['context'], true));
    }

    /** What nobody paid: the wallet is switched off, so there is no credit and no ledger row, and the line is where the debt is written down. */
    #[DataProvider('eitherPanel')]
    public function test_a_cancellation_the_wallet_refused_says_what_is_still_owed(
        string $cancelledFrom,
        string $actor,
        int $actorId,
        string $channel,
    ): void {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        WalletTables::setSetting('wallet_status', '0');

        $this->$cancelledFrom($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([], $this->givenBackTo($customer));
        $line = $this->theOneLine();
        $context = json_decode((string) $line['context'], true);
        $this->assertSame([CancellationRefund::OWED, $actor, $actorId], [$line['action'], $line['actor_type'], (int) $line['actor_id']]);
        $this->assertSame([100.0, $customer->id, $channel], [(float) $context['amount'], (int) $context['customer_id'], $context['channel']]);
    }

    /** @return array<string, array{0: string|null}> */
    public static function whereItWasSold(): array
    {
        return ['in Kuwait' => ['KW'], 'by an order that names no market' => [null]];
    }

    /** The market is the order's own. A panel's request serves none, and a line filed under the default one would be an invented fact. */
    #[DataProvider('whereItWasSold')]
    public function test_the_line_is_filed_under_the_market_the_order_was_sold_in(?string $market): void
    {
        [, $order] = $this->anOrderPaidFromTheWallet();
        DB::table('orders')->where('id', $order)->update([OrderStorefrontSnapshot::COLUMN => $market]);

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame($market, $this->theOneLine()['storefront_country']);
    }

    /** A line for every click would hide the ones that moved money among the ones that did not. */
    public function test_a_move_that_owes_nothing_leaves_no_line(): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();

        $this->moveAsTheAdministrator($order, 'processing')->assertOk();
        $this->assertSame(0, DB::table('audit_logs')->count(), 'an order that goes on is not a cancellation');

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        RefundFlows::reopenedBeforeItWasRefused($order);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        $this->assertSame(1, DB::table('audit_logs')->count(), 'the second cancellation found the order paid back and moved nothing');
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id));

        $this->underRule(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);
        DB::table('wallet_transactions')->where('transaction_type', 'order_refund')->delete();
        $this->moveAsTheAdministrator($order, 'confirmed')->assertOk();
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        $this->assertSame(1, DB::table('audit_logs')->count(), 'as shipped the order is left to a person, and that is a decision already made');
    }

    /** As it ships: a trail that cannot be written is a missing note, and the customer has their money. */
    public function test_with_the_switch_off_a_line_that_cannot_be_written_leaves_the_refund_standing(): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->theTrailIsMissing();

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame('canceled', DB::table('orders')->where('id', $order)->value('order_status'));
        $this->assertSame([['order_cancel_' . $order, 100.0]], $this->givenBackTo($customer));
    }

    /**
     * With the switch on the same host refuses, and takes back both halves: the credit, and the cancellation it was paid for. An order left
     * canceled would never pay again, because the move to `canceled` is what is claimed.
     */
    #[DataProvider('eitherPanel')]
    public function test_with_the_switch_on_a_line_that_cannot_be_written_takes_the_refund_and_the_cancellation_back(string $cancelledFrom): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        config(['gcc.staff.sensitive_actions.money_required' => true]);
        $this->theTrailIsMissing();

        $this->withoutExceptionHandling();
        try {
            $this->$cancelledFrom($order, 'canceled');
            $this->fail('the customer was paid and nothing says by whom');
        } catch (AuditLineNotWrittenException $refused) {
            $this->assertStringContainsString(CancellationRefund::PAID, $refused->getMessage(), 'and it says which line');
        }

        $this->assertSame('confirmed', DB::table('orders')->where('id', $order)->value('order_status'));
        $this->assertSame([], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING - 100, WalletTables::walletBalance($customer->id));
    }
}
