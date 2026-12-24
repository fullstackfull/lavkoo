<?php

namespace Tests\Feature\Refund;

use App\Models\User;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Refund\MovesOrdersThroughEveryDoor;
use Tests\Support\Wallet\WalletTables;

/**
 * e:331 at the four places that cancel an order without a panel: both seller APIs, the combined edit of the newer one and the delivery-man
 * app. Under either option a cancellation there gives a wallet payment back exactly once and says so when it could not; as shipped they give
 * nothing back and answer what they always answered, a counter sale included.
 *
 * Every order was paid at the checkout the app calls and is moved through the route the client calls, with the client's own credential.
 */
class EveryDoorThatCancelsPaysBackOnceTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;
    use MovesOrdersThroughEveryDoor;

    private const OPENING = 1000.0;

    private const SENTENCE = 'The money was not paid back to the customer and must be given back by hand';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->buildWhatACancellationReads();
        $this->buildWhatTheAppsRead();
        $this->shopSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
    }

    protected function tearDown(): void
    {
        $this->dropWhatTheAppsRead();
        $this->dropWhatACancellationReads();

        parent::tearDown();
    }

    /** @return array{0: User, 1: int} one order of 100 taken from the wallet at the checkout */
    private function anOrderPaidFromTheWallet(): array
    {
        $customer = $this->makeCustomer(['wallet_balance' => self::OPENING]);
        $this->putInTheCartFromTheShopOf($customer, seller: self::SHOP, price: 100);
        [$order] = $this->payFromTheWallet($customer);

        return [$customer, $order];
    }

    private function asACounterSale(int $order): void
    {
        DB::table('orders')->where('id', $order)->update(['order_type' => 'POS', 'payment_method' => 'wallet']);
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> */
    public static function everyAppUnderEitherOption(): array
    {
        $cases = [];
        foreach (self::theDoorsOfTheApps() as $app => [$move, $channel]) {
            foreach (self::bothOptions() as $option => [$rule]) {
                $cases["{$app}, {$option}, an order from the checkout"] = [$move, $channel, $rule, false];
                $cases["{$app}, {$option}, a counter sale"] = [$move, $channel, $rule, true];
            }
        }

        return $cases;
    }

    #[DataProvider('everyAppUnderEitherOption')]
    public function test_cancelling_there_gives_the_debit_back_exactly_once(string $move, string $channel, string $rule, bool $isACounterSale): void
    {
        $this->underRule($rule);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $isACounterSale && $this->asACounterSale($order);

        $first = $this->$move($order, 'canceled')->assertOk();
        $second = $this->$move($order, 'canceled')->assertOk();

        $this->assertStringNotContainsString(self::SENTENCE, $first->json('message') . $second->json('message'));
        $this->assertSame($first->json(), $second->json(), 'a cancellation that finds the order cancelled already is answered as it always was');
        $this->assertSame('canceled', $this->statusOf($order));
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id), 'the wallet stands where it stood before the checkout');
        $this->assertSame([[($isACounterSale ? 'pos_order_cancel_' : 'order_cancel_') . $order, 100.0]], $this->givenBackTo($customer));
        $this->assertSame([[CancellationRefund::PAID, $channel]], $this->theTrail());
    }

    /** Which of the four asked is in the line, and for the delivery-man app which courier: neither the ledger nor the trail has a word for one. */
    public function test_the_audit_line_names_the_courier(): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();

        $this->moveAsTheCourier($order, 'canceled')->assertOk();

        $this->assertEquals([
            'amount' => 100.0,
            'reference' => 'order_cancel_' . $order,
            'payment_method' => 'pay_by_wallet',
            'channel' => 'delivery_man_app',
            'customer_id' => $customer->id,
            'seller_id' => self::SHOP,
            'delivery_man_id' => self::COURIER,
        ], json_decode((string) DB::table('audit_logs')->sole()->context, true));
    }

    /** @return array<string, array{0: string, 1: string, 2: bool, 3: array<string, mixed>}> */
    public static function everyAppAsShipped(): array
    {
        $answers = [
            'seller API v2' => ['success' => 1, 'message' => 'Order status updated successfully'],
            'seller API v3' => ['success' => 1, 'message' => 'Order status updated successfully'],
            'seller API v3, the combined edit' => ['success' => 1, 'message' => 'Order updated successfully'],
            'the delivery-man app' => ['message' => 'Order status updated successfully!'],
        ];
        $cases = [];
        foreach (self::theDoorsOfTheApps() as $app => [$move]) {
            foreach ([WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY, 'a value nobody defined'] as $rule) {
                $cases["{$app}, {$rule}, an order from the checkout"] = [$move, $rule, false, $answers[$app]];
                $cases["{$app}, {$rule}, a counter sale"] = [$move, $rule, true, $answers[$app]];
            }
        }

        return $cases;
    }

    #[DataProvider('everyAppAsShipped')]
    public function test_as_shipped_cancelling_there_gives_nothing_back(string $move, string $rule, bool $isACounterSale, array $answer): void
    {
        $this->underRule($rule);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $isACounterSale && $this->asACounterSale($order);

        $this->$move($order, 'canceled')->assertOk()->assertExactJson($answer);

        $this->assertSame('canceled', $this->statusOf($order));
        $this->assertSame(self::OPENING - 100, WalletTables::walletBalance($customer->id));
        $this->assertSame([], $this->givenBackTo($customer));
        $this->assertSame([], $this->theTrail());
    }

    #[DataProvider('theDoorsOfTheApps')]
    public function test_the_answer_says_that_money_is_owed_and_was_not_paid(string $move, string $channel): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        WalletTables::setSetting('wallet_status', '0');

        $message = $this->$move($order, 'canceled')->assertOk()->json('message');

        $this->assertStringEndsWith('. ' . self::SENTENCE, $message);
        $this->assertSame('canceled', $this->statusOf($order), 'the goods are not going out either way');
        $this->assertSame([], $this->givenBackTo($customer));
        $this->assertSame([[CancellationRefund::OWED, $channel]], $this->theTrail());
    }

    /** The reason a courier gives goes down with the status, in the claim: written after it, the loser of the claim would write its own. */
    public function test_the_couriers_reason_is_written_by_the_claim_itself(): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        [, $order] = $this->anOrderPaidFromTheWallet();
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^update .orders. set .*\bcause\b/', $query->sql) === 1) {
                $writes[] = $query->sql;
            }
        });

        $this->moveAsTheCourier($order, 'canceled', cause: 'nobody answered the door')->assertOk();

        $this->assertSame('nobody answered the door', DB::table('orders')->where('id', $order)->value('cause'));
        $this->assertCount(1, $writes);
        $this->assertStringContainsString('order_status', $writes[0]);
    }

    /** An order with nothing of the wallet's in it is cancelled there as ever, in silence, under the option the owner chose. */
    #[DataProvider('theDoorsOfTheApps')]
    public function test_an_order_paid_another_way_is_left_to_a_person_under_option_c(string $move): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        DB::table('orders')->where('id', $order)->update(['payment_method' => 'paymob_accept']);

        $this->$move($order, 'canceled')->assertOk();

        $this->assertSame('canceled', $this->statusOf($order));
        $this->assertSame([[], []], [$this->givenBackTo($customer), $this->theTrail()]);
    }

    /** @return list<array{0: string, 1: string}> what each line of the trail says was done, and from where */
    private function theTrail(): array
    {
        return DB::table('audit_logs')->orderBy('id')->get(['action', 'context'])
            ->map(static fn (object $line): array => [$line->action, json_decode((string) $line->context, true)['channel']])
            ->all();
    }
}
