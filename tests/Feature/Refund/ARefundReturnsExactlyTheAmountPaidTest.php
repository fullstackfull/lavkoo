<?php

namespace Tests\Feature\Refund;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\Admin;
use App\Models\User;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\ThreeDecimalGateways;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Storefront\RefundPayout;
use App\Services\Wallet\CustomerMarketBalances;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\SendsMoneyBackThroughTheGateway;
use Tests\Support\Wallet\ProvesMarketAccounts;

/**
 * d:241 and d:238 (D1-10): "A refund made through the flow after an exchange-rate or settings change returns exactly the amount paid", and "the
 * refund flow uses it, so that a refund is not re-converted at the refund-time rate".
 *
 * A return is a share of the payment: the stored amount given back, times what was paid, divided by the stored amount that payment covered when it
 * was taken. Every case here pays first, then moves the exchange rate AND the settings (the decimals of the platform, and in half of the stores
 * the currency model), and then gives money back through the doors the platform has: the refund desk, the return of an order edit on both panels
 * and a cancellation on both panels. What came back is read from the wallet's own ledger and counted in the currency the customer paid in.
 *
 * The case the figures come from: 100 stored, paid as 375.00 SAR at 3.75, edited to give 40 back when the rate is 3.00. The conversion of the day
 * gives 120; the share of the payment is 150.
 */
class ARefundReturnsExactlyTheAmountPaidTest extends ApiAddressTestCase
{
    use SendsMoneyBackThroughTheGateway;
    use ProvesMarketAccounts;

    private const NOBODY_LOSES_LESS_THAN = 0.000001;

    /** What one stored unit is worth, in the currency of the store, on the day the money goes back. */
    private float $worthNow = 1.0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-20 09:00:00');
        $this->buildASaleAndWhatCanHappenToItsMoney();
        $this->theRecordOfPaymentsIsInstalled();
        $this->turnTheOriginalPaymentPayoutOn();
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        $this->anAccountFor('SA', $this->aCompanyIn('SA')->id);
    }

    protected function tearDown(): void
    {
        $this->dropWhatTheGatewayKeeps();
        $this->dropASaleAndWhatCanHappenToItsMoney();
        Schema::dropIfExists('customer_market_wallet_accounts');
        Schema::dropIfExists('customer_market_loyalty_accounts');
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * The store's currency, its rate and the decimals of the platform on the day of the sale, and the same on the day the money goes back.
     *
     * @return array<string, array{string, float, int, float, int, bool}>
     */
    public static function stores(): array
    {
        return [
            'riyals, and the rate and the decimals moved' => ['SAR', 3.75, 2, 3.00, 0, false],
            'dinars of three decimals, and the rate and the decimals moved' => ['KWD', 0.307, 3, 0.4015, 2, false],
            'riyals, and the shop went down to one currency' => ['SAR', 3.75, 2, 3.00, 3, true],
            'dinars of three decimals, and the shop went down to one currency' => ['KWD', 0.307, 3, 0.4015, 0, true],
        ];
    }

    /** @return iterable<string, array<int, mixed>> */
    public static function storesOnBothPanels(): iterable
    {
        foreach (['admin', 'vendor'] as $panel) {
            foreach (self::stores() as $store => $figures) {
                yield "{$panel} panel, {$store}" => [$panel, ...$figures];
            }
        }
    }

    // ---- one payment ------------------------------------------------------------------------------------------------------------------------

    #[DataProvider('stores')]
    public function test_a_refund_after_the_rate_and_the_settings_changed_is_what_was_paid(
        string $code, float $rate, int $decimals, float $rateNow, int $decimalsNow, bool $oneCurrency,
    ): void {
        $this->theStoreSellsIn($code, $rate, $decimals);
        [$customer, $orderId, $lines] = $this->payIn($code, $this->productsAt([99.99]));
        $paid = $this->paidWith('TXN-1', $code);

        $this->theRateAndTheSettingsBecome($code, $rateNow, $decimalsNow, $oneCurrency);
        $this->refundThroughTheDesk($customer, $lines);

        $this->assertCameBack($paid, $customer);
        $this->assertSame([[$code, self::money($paid, 3)]], $this->whatCameBackOf($orderId));
        $row = DB::table('refund_transactions')->sole();
        $this->assertSame([self::money($paid, 3), $code], [self::money($row->original_payment_amount, 3), $row->original_payment_currency]);
    }

    /** @return iterable<string, array<int, mixed>> */
    public static function storesAndParts(): iterable
    {
        foreach (['two parts' => [33.33, 66.68], 'three parts' => [33.33, 33.34, 0.04]] as $name => $prices) {
            foreach (self::stores() as $store => $figures) {
                yield "{$name}, {$store}" => [$prices, ...$figures];
            }
        }
    }

    /** @param list<float> $prices */
    #[DataProvider('storesAndParts')]
    public function test_a_refund_in_parts_adds_up_to_what_was_paid(
        array $prices, string $code, float $rate, int $decimals, float $rateNow, int $decimalsNow, bool $oneCurrency,
    ): void {
        $this->theStoreSellsIn($code, $rate, $decimals);
        [$customer, $orderId, $lines] = $this->payIn($code, $this->productsAt($prices));
        $paid = $this->paidWith('TXN-1', $code);

        $this->theRateAndTheSettingsBecome($code, $rateNow, $decimalsNow, $oneCurrency);
        $this->refundThroughTheDesk($customer, $lines);

        $this->assertCount(count($prices), $this->whatCameBackOf($orderId));
        $this->assertCameBack($paid, $customer);
    }

    // ---- an edit ----------------------------------------------------------------------------------------------------------------------------

    #[DataProvider('storesOnBothPanels')]
    public function test_an_edit_that_gives_money_back_and_a_refund_of_the_rest_are_what_was_paid(
        string $panel, string $code, float $rate, int $decimals, float $rateNow, int $decimalsNow, bool $oneCurrency,
    ): void {
        $this->theStoreSellsIn($code, $rate, $decimals);
        [$kept, $dropped] = $this->productsAt([60, 40], $panel);
        [$customer, $orderId, $lines] = $this->payIn($code, [$kept, $dropped]);
        $paid = $this->paidWith('TXN-1', $code);

        $this->theRateAndTheSettingsBecome($code, $rateNow, $decimalsNow, $oneCurrency);
        $this->editItTo($orderId, [$kept => 1], $panel);
        $this->giveBackWhatTheEditLeft($orderId, $panel);

        $this->assertCameBack($paid * 0.4, $customer, 'the share of the payment that 40 of 100 is');
        $this->assertSame('returned', DB::table('order_edit_histories')->sole()->order_return_payment_status);

        $this->refundThroughTheDesk($customer, [$lines[0]]);
        $this->assertCameBack($paid, $customer);
    }

    /** The figures the record of the defect was measured with: 120 by the conversion of the day, 150 as the share of the payment. */
    #[DataProvider('bothPanels')]
    public function test_forty_of_a_hundred_paid_as_375_riyals_is_150_and_not_120(string $panel): void
    {
        [$customer, $orderId, , [$kept]] = $this->aHundredPaidAs375Riyals($panel);

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 2, false);
        $this->editItTo($orderId, [$kept => 1], $panel);
        $this->giveBackWhatTheEditLeft($orderId, $panel);

        $this->assertSame('150.00', self::money($this->creditedTo($customer) * 3.00, 2));
        $this->assertSame([['SAR', '150.000']], $this->whatCameBackOf($orderId));
    }

    /** Money a person hands over has left the payment as well: it is on record in the money it was, and the refund of the rest gives back the rest. */
    #[DataProvider('bothPanels')]
    public function test_a_return_that_was_handed_over_by_hand_is_counted(string $panel): void
    {
        [$customer, $orderId, $lines, [$kept]] = $this->aHundredPaidAs375Riyals($panel);

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 2, false);
        $this->editItTo($orderId, [$kept => 1], $panel);
        $this->giveBackWhatTheEditLeft($orderId, $panel, method: 'manually');
        $this->assertSame(0.0, $this->creditedTo($customer), 'nothing of it reached the wallet');

        $this->refundThroughTheDesk($customer, [$lines[0]]);

        $this->assertCameBack(225.0, $customer);
        $this->assertSame([['SAR', '150.000'], ['SAR', '225.000']], $this->whatCameBackOf($orderId));
    }

    /** Less than one is money: what an edit leaves over goes back from either panel however little it is. */
    #[DataProvider('bothPanels')]
    public function test_less_than_one_that_an_edit_left_over_is_given_back(string $panel): void
    {
        $this->theStoreSellsIn('SAR', 3.75, 2);
        [$kept, $dropped] = $this->productsAt([60, 0.4], $panel);
        [$customer, $orderId] = $this->payIn('SAR', [$kept, $dropped]);

        $this->editItTo($orderId, [$kept => 1], $panel);
        $this->giveBackWhatTheEditLeft($orderId, $panel);

        $this->assertEqualsWithDelta(0.4, $this->creditedTo($customer), self::NOBODY_LOSES_LESS_THAN);
    }

    // ---- two payments of one order ----------------------------------------------------------------------------------------------------------

    /**
     * An edit takes a due by gateway at the rate of its own day. The order then has two payments, and gives back out of the first of them first:
     * 100 of it is worth 375.00 and the 60 that came later is worth 210.00.
     */
    #[DataProvider('bothPanels')]
    public function test_an_order_paid_at_its_checkout_and_again_for_an_edit_gives_back_both_payments(string $panel): void
    {
        [$customer, $orderId, $lines, [$kept, $second]] = $this->aHundredPaidAs375Riyals($panel);
        $this->theRateOfBecomes('SAR', 3.50);
        $this->editItTo($orderId, [$kept => 2, $second => 1], $panel);
        $this->payTheDueByGateway($customer, $orderId, 'TXN-DUE', 'SAR', confirmations: 2);
        $this->assertSame(['210.00', 'SAR'], $this->whatWasPaid('TXN-DUE'));
        $this->assertSame([['100.00', '375.00'], ['60.00', '210.00']], $this->theRecordOf($orderId), 'and a confirmation that arrives again adds nothing');

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 0, false);
        $this->refundThroughTheDesk($customer, [$lines[0]]);
        // 120 of the 160: all 375.00 of the first payment, and 20 of the 60 the second one covered.
        $this->assertCameBack(375.00 + 70.00, $customer);

        $this->refundThroughTheDesk($customer, [$lines[1]]);
        $this->assertCameBack(375.00 + 210.00, $customer);
    }

    /** The due was paid from the wallet: the gateway's 375.00 riyals and the debit both come back, each as it was taken. */
    #[DataProvider('bothPanels')]
    public function test_an_order_whose_due_was_paid_from_the_wallet_gives_back_the_payment_and_the_debit(string $panel): void
    {
        [$customer, $orderId, , [$kept, $second]] = $this->aHundredPaidAs375Riyals($panel);
        $this->putInTheWalletOf($customer, 100);
        $this->editItTo($orderId, [$kept => 2, $second => 1], $panel);
        $this->payTheDueFromTheWallet($customer, $orderId);
        $this->assertEqualsWithDelta(60.0, $this->debitedFrom($customer), self::NOBODY_LOSES_LESS_THAN);

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 0, false);
        $this->refundThroughTheDesk($customer, $this->linesOf($orderId));

        $this->assertCameBack(375.00 + 60 * 3.00, $customer, 'the riyals, and the 60 of the balance that were debited');
    }

    /** The two payments were in two currencies, which are never added: each part is on record in its own, and the refund's one row names neither. */
    public function test_two_payments_in_two_currencies_are_given_back_each_in_its_own(): void
    {
        [$customer, $orderId, , [$kept, $second]] = $this->aHundredPaidAs375Riyals('admin');
        $this->editItTo($orderId, [$kept => 2, $second => 1], 'admin');
        $this->payTheDueByGateway($customer, $orderId, 'TXN-DUE', 'KWD');
        $this->assertSame(['18.420', 'KWD'], $this->whatWasPaid('TXN-DUE', 3));

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 0, false);
        $this->theRateOfBecomes('KWD', 0.25);
        $this->refundThroughTheDesk($customer, $this->linesOf($orderId));

        $this->assertSame([['SAR', '375.000'], ['KWD', '18.420']], $this->allThatCameBackByCurrency($orderId));
        $this->assertSame(1, DB::table('refund_transactions')->whereNull('original_payment_currency')->count(), 'the refund that took out of both');
        $this->assertCameBack(375.00 + 60 * 3.00, $customer, 'dinars this wallet cannot hold reach it as the stored amount, and stay owed on record');
    }

    /**
     * An order paid from the wallet, a due of its edit paid by gateway, and then a cancellation, under the rule that was taken
     * (`wallet_payments_only`): the wallet gets back exactly its own debit, and the gateway still has exactly what it took to send back.
     */
    #[DataProvider('bothPanels')]
    public function test_a_cancellation_gives_the_wallet_its_debit_and_leaves_the_gateway_its_payment(string $panel): void
    {
        $this->theStoreSellsIn('SAR', 3.75, 2);
        [$customer, $orderId, , [$kept, $second]] = $this->aHundredPaidFromTheWallet($panel);
        $debit = $this->debitedFrom($customer);
        $this->editItTo($orderId, [$kept => 2, $second => 1], $panel);
        $this->payTheDueByGateway($customer, $orderId, 'TXN-DUE', 'SAR');
        $this->assertSame(['225.00', 'SAR'], $this->whatWasPaid('TXN-DUE'));

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 0, false);
        $this->cancelIt($orderId, $panel)->assertOk();
        $this->cancelIt($orderId, $panel);

        $this->assertSame('canceled', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertEqualsWithDelta($debit, $this->creditedTo($customer), self::NOBODY_LOSES_LESS_THAN, 'the debit, once');
        $this->assertSame('225.00', $this->stillToSendOf('TXN-DUE'), 'and what the gateway took goes back through the gateway, whole');
    }

    // ---- money an operator sent through the gateway -----------------------------------------------------------------------------------------

    private const THE_GATEWAY_FIRST = ['send', 'record'];

    private const THE_RECORD_FIRST = ['record', 'send'];

    /** @return iterable<string, array<int, mixed>> */
    public static function eitherStepFirst(): iterable
    {
        foreach (['admin', 'vendor'] as $panel) {
            yield "{$panel} panel, sent and then marked" => [$panel, self::THE_GATEWAY_FIRST];
            yield "{$panel} panel, marked and then sent" => [$panel, self::THE_RECORD_FIRST];
            yield "{$panel} panel, sent in two halves around the mark" => [$panel, ['send half', 'record', 'send the other half']];
            yield "{$panel} panel, marked and then sent in two halves" => [$panel, ['record', 'send half', 'send the other half']];
        }
    }

    /**
     * The return screens have no word for the gateway, so an operator who sent the 150.00 through it marks the return as given by hand. That is one
     * return and not two, whichever step came first, and the refund of the rest is the whole of the rest.
     *
     * @param list<string> $steps
     */
    #[DataProvider('eitherStepFirst')]
    public function test_a_return_sent_through_the_gateway_and_marked_by_hand_is_taken_out_once(string $panel, array $steps): void
    {
        [$customer, $orderId, $lines, [$kept]] = $this->aHundredPaidAs375Riyals($panel);
        $this->theGatewayCanSendMoneyBack();
        $this->theRateAndTheSettingsBecome('SAR', 3.00, 2, false);
        $this->editItTo($orderId, [$kept => 1], $panel);

        foreach ($steps as $step) {
            match ($step) {
                'send' => $this->sendBackThroughTheGateway('TXN-1', 150.00),
                'send half' => $this->sendBackThroughTheGateway('TXN-1', 75.00, 'the first half'),
                'send the other half' => $this->sendBackThroughTheGateway('TXN-1', 75.00, 'the other half'),
                'record' => $this->giveBackWhatTheEditLeft($orderId, $panel, method: 'manually'),
            };
        }
        $this->assertSame('150.00', $this->sentThroughTheGateway());
        $this->assertSame('225.00', $this->stillToSendOf('TXN-1'));

        $this->refundThroughTheDesk($customer, [$lines[0]]);

        $this->assertCameBack(225.00, $customer, 'with the 150.00 the gateway sent, all 375.00');
        $this->assertSame([['SAR', '150.000'], ['SAR', '225.000']], $this->whatCameBackOf($orderId));
        $this->assertSame('0.00', $this->stillToSendOf('TXN-1'));
    }

    /**
     * The money was sent for a refund the desk then turned down, and the operator took the line off the order instead. It is the return of that edit
     * then, and no refund waits for it any more.
     */
    public function test_money_sent_for_a_refund_that_was_turned_down_is_the_return_that_was_made_instead(): void
    {
        [$customer, $orderId, [$first, $second], [$kept]] = $this->aHundredPaidAs375Riyals('admin');
        $this->theGatewayCanSendMoneyBack();
        $this->askForRefund($customer, 'SA', $second);
        $refund = $this->theRefundOf($second);
        $this->refundItThroughTheAdminScreen($refund, status: 'approved');
        $this->sendBackThroughTheGateway('TXN-1', 150.00);
        $this->assertSame($refund, (int) DB::table('myfatoorah_refunds')->sole()->refund_request_id);

        $this->actingAs(Admin::findOrFail(1), 'admin')
            ->postJson(self::UPDATE_REFUND_STATUS, ['id' => $refund, 'refund_status' => 'rejected', 'rejected_note' => 'taken off the order instead']);
        $this->assertSame('rejected', DB::table('refund_requests')->where('id', $refund)->value('status'));
        $this->editItTo($orderId, [$kept => 1], 'admin');
        $this->giveBackWhatTheEditLeft($orderId, 'admin', method: 'manually');
        $this->refundThroughTheDesk($customer, [$first]);

        $this->assertCameBack(225.00, $customer, 'with the 150.00 the gateway sent, all 375.00');
    }

    /** The gateway's screen sends two places and this payment has three, so what it sent is a few fils short of the return and still is that return. */
    public function test_a_return_in_dinars_sent_in_the_two_places_of_the_gateways_screen_is_taken_out_once(): void
    {
        $this->theStoreSellsIn('KWD', 0.307, 3);
        [$kept, $dropped] = $this->productsAt([59.98, 40.01]);
        [$customer, $orderId, $lines] = $this->payIn('KWD', [$kept, $dropped]);
        $this->assertSame(['30.697', 'KWD'], $this->whatWasPaid('TXN-1', 3));
        $this->theGatewayCanSendMoneyBack();
        $this->editItTo($orderId, [$kept => 1], 'admin');
        $this->giveBackWhatTheEditLeft($orderId, 'admin', method: 'manually');
        $this->sendBackThroughTheGateway('TXN-1', 12.28);

        $this->refundThroughTheDesk($customer, [$lines[0]]);

        $this->assertSame([['KWD', '12.283'], ['KWD', '18.414']], $this->whatCameBackOf($orderId));
        $this->assertCameBack(18.414, $customer);
    }

    /** The return was counted against the wallet's debit, the older payment. The gateway says it was its own, and the debit is whole again. */
    #[DataProvider('bothPanels')]
    public function test_a_return_marked_by_hand_comes_out_of_the_payment_the_gateway_sent_it_from(string $panel): void
    {
        [$customer, $orderId, [$first], [$kept, $second]] = $this->aHundredPaidFromTheWalletAndTheDueByGateway($panel);
        $this->theGatewayCanSendMoneyBack();
        $this->editItTo($orderId, [$kept => 2], $panel);
        $this->giveBackWhatTheEditLeft($orderId, $panel, method: 'manually');
        $this->sendBackThroughTheGateway('TXN-DUE', 150.00);

        $this->refundThroughTheDesk($customer, [$first]);

        $this->assertEqualsWithDelta(120.0, $this->creditedTo($customer), self::NOBODY_LOSES_LESS_THAN, 'the 100 of the debit and 20 of the due');
        $this->assertSame('0.00', $this->stillToSendOf('TXN-DUE'));
    }

    /** @return array<string, array{list<string>}> */
    public static function eitherOfTheTwoFirst(): array
    {
        return ['the desk first' => [self::THE_RECORD_FIRST], 'the gateway first' => [self::THE_GATEWAY_FIRST]];
    }

    /**
     * The wallet paid 100 and a gateway the 60 of the due. A refund that goes back through the gateway comes out of what the gateway took, though the
     * wallet's debit is older, and the refund of the other line is whole whichever of the two acted first.
     *
     * @param list<string> $steps
     */
    #[DataProvider('eitherOfTheTwoFirst')]
    public function test_a_refund_through_the_gateway_never_comes_out_of_the_wallets_debit(array $steps): void
    {
        [$customer, $orderId, [$first, $second]] = $this->aHundredPaidFromTheWalletAndTheDueByGateway('admin');
        $this->theGatewayCanSendMoneyBack();
        $this->askForRefund($customer, 'SA', $second);

        foreach ($steps as $step) {
            $step === 'send'
                ? $this->sendBackThroughTheGateway('TXN-DUE', 150.00)
                : $this->refundItThroughTheAdminScreen($this->theRefundOf($second), 'digitally_paid')->assertJsonMissingPath('error');
        }
        $this->assertSame(0.0, $this->creditedTo($customer));
        $this->assertSame([], $this->theWalletsPartsThatWentThroughAGateway($orderId));

        $this->refundThroughTheDesk($customer, [$first]);

        $this->assertEqualsWithDelta(120.0, $this->creditedTo($customer), self::NOBODY_LOSES_LESS_THAN, 'the 100 of the debit and 20 of the due');
        $this->assertSame('0.00', $this->stillToSendOf('TXN-DUE'));
    }

    /**
     * Two gateway payments: 375.00 for the first 100 and 210.00 for the 60 of the due. The desk counts the older one, and the operator sends the money
     * from the newer. What the gateway did is what counts, so the older payment still has all of its 375.00.
     *
     * @param list<string> $steps
     */
    #[DataProvider('eitherOfTheTwoFirst')]
    public function test_the_gateway_says_which_of_its_payments_a_refund_came_out_of(array $steps): void
    {
        [$customer, $orderId, , [$kept, $second]] = $this->aHundredPaidAs375Riyals('admin');
        $this->theRateOfBecomes('SAR', 3.50);
        $this->editItTo($orderId, [$kept => 2, $second => 1], 'admin');
        $this->payTheDueByGateway($customer, $orderId, 'TXN-DUE', 'SAR');
        [$first, $dropped] = $this->linesOf($orderId);
        $this->theGatewayCanSendMoneyBack();
        $this->askForRefund($customer, 'SA', $dropped);

        foreach ($steps as $step) {
            $step === 'send'
                ? $this->sendBackThroughTheGateway('TXN-DUE', 140.00)
                : $this->refundItThroughTheAdminScreen($this->theRefundOf($dropped), 'digitally_paid')->assertJsonMissingPath('error');
        }
        $this->assertSame(['375.00', '70.00'], [$this->stillToSendOf('TXN-1'), $this->stillToSendOf('TXN-DUE')]);

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 2, false);
        $this->refundThroughTheDesk($customer, [$first]);

        $this->assertCameBack(375.00 + 70.00, $customer, 'with the 140.00 the gateway sent, all 585.00');
        $this->assertSame(['0.00', '0.00'], [$this->stillToSendOf('TXN-1'), $this->stillToSendOf('TXN-DUE')]);
    }

    /**
     * 120 of an order of which the gateway took 100 and the wallet 60 cannot go back through the gateway alone. The desk is told what can, and nothing
     * is recorded. Into the wallet it is given back whole, with what the gateway sent for it counted once, whether that was known to be for it or not.
     *
     * @return array<string, array{?string}>
     */
    public static function whenTheGatewaySentItsPart(): array
    {
        return ['it sent nothing' => [null], 'before the refund was approved' => ['pending'], 'after the refund was approved' => ['approved']];
    }

    #[DataProvider('whenTheGatewaySentItsPart')]
    public function test_a_refund_larger_than_what_the_gateway_took_is_not_recorded_as_sent_through_it(?string $sentWhileItWas): void
    {
        [$customer, $orderId, , [$kept, $second]] = $this->aHundredPaidAs375Riyals('admin');
        $this->putInTheWalletOf($customer, 100);
        $this->editItTo($orderId, [$kept => 2, $second => 1], 'admin');
        $this->payTheDueFromTheWallet($customer, $orderId);
        $this->theGatewayCanSendMoneyBack();
        [$first, $other] = $this->linesOf($orderId);
        $this->askForRefund($customer, 'SA', $first);
        $refund = $this->theRefundOf($first);
        if ($sentWhileItWas === 'approved') {
            $this->refundItThroughTheAdminScreen($refund, status: 'approved');
        }
        if ($sentWhileItWas !== null) {
            $this->sendBackThroughTheGateway('TXN-1', 375.00);
        }

        $refusal = $this->refundItThroughTheAdminScreen($refund, 'digitally_paid')->json('error');

        $this->assertStringContainsString('375.00 SAR', (string) $refusal);
        $this->assertNotSame('refunded', DB::table('refund_requests')->where('id', $refund)->value('status'));
        $this->assertSame([[], 0], [$this->whatCameBackOf($orderId), DB::table('refund_transactions')->count()]);

        $this->refundItThroughTheAdminScreen($refund)->assertJsonMissingPath('error');
        $this->refundThroughTheDesk($customer, [$other]);

        $this->assertEqualsWithDelta($sentWhileItWas === null ? 160.0 : 60.0, $this->creditedTo($customer), self::NOBODY_LOSES_LESS_THAN);
        $this->assertSame([], $this->theWalletsPartsThatWentThroughAGateway($orderId));
    }

    /** An order the wallet paid for whole has nothing a gateway could send. */
    public function test_an_order_paid_from_the_wallet_has_no_refund_through_a_gateway(): void
    {
        [$customer, $orderId, $lines] = $this->aHundredPaidFromTheWallet('admin');
        $this->askForRefund($customer, 'SA', $lines[0]);

        $this->assertNotNull($this->refundItThroughTheAdminScreen($this->theRefundOf($lines[0]), 'digitally_paid')->json('error'));
        $this->assertSame([], $this->whatCameBackOf($orderId));

        $this->refundItThroughTheAdminScreen($this->theRefundOf($lines[0]))->assertJsonMissingPath('error');
        $this->assertEqualsWithDelta(60.0, $this->creditedTo($customer), self::NOBODY_LOSES_LESS_THAN);
    }

    /**
     * The gateway sent 150.00 that nothing recorded explains, so the refund of 80 of the 100 could give the wallet only 60. It is not called refunded for
     * that: the desk is told of the 150.00, and records the refund it was sent for.
     */
    public function test_a_refund_is_not_cut_in_silence_for_money_the_gateway_sent(): void
    {
        $this->theStoreSellsIn('SAR', 3.75, 2);
        [$customer, $orderId, [$line]] = $this->payIn('SAR', $this->productsAt([80, 20]));
        $this->theGatewayCanSendMoneyBack();
        $this->askForRefund($customer, 'SA', $line);
        $this->sendBackThroughTheGateway('TXN-1', 150.00);

        $refusal = $this->refundItThroughTheAdminScreen($this->theRefundOf($line))->json('error');

        $this->assertStringContainsString('150.00 SAR', (string) $refusal);
        $this->assertSame([[], 0.0, 'pending'], [
            $this->whatCameBackOf($orderId), $this->creditedTo($customer), DB::table('refund_requests')->sole()->status,
        ]);

        $this->refundItThroughTheAdminScreen($this->theRefundOf($line), 'digitally_paid')->assertJsonMissingPath('error');
        $this->assertSame([['SAR', '300.000']], $this->whatCameBackOf($orderId));
        $this->assertSame('225.00', $this->stillToSendOf('TXN-1'), 'the 150.00 of the refund it has not sent yet, and the 75.00 of the other line');
    }

    /** And neither is the return of an edit: the order still owes it, and marking it as given by hand is how the operator says what the money was. */
    #[DataProvider('bothPanels')]
    public function test_the_return_of_an_edit_is_not_cut_in_silence_for_money_the_gateway_sent(string $panel): void
    {
        [$customer, $orderId, , [, $dropped]] = $this->aHundredPaidAs375Riyals($panel);
        $this->theGatewayCanSendMoneyBack();
        $this->editItTo($orderId, [$dropped => 1], $panel);
        $this->sendBackThroughTheGateway('TXN-1', 225.00);

        $this->giveBackWhatTheEditLeft($orderId, $panel);

        $this->assertSame([[], 0.0], [$this->whatCameBackOf($orderId), $this->creditedTo($customer)]);
        $this->assertEqualsWithDelta(60.0, (float) DB::table('orders')->where('id', $orderId)->value('edit_return_amount'), self::NOBODY_LOSES_LESS_THAN);

        $this->giveBackWhatTheEditLeft($orderId, $panel, method: 'manually');
        $this->assertSame([['SAR', '225.000']], $this->whatCameBackOf($orderId));
        $this->assertSame('150.00', $this->stillToSendOf('TXN-1'));
    }

    /** With the settings as shipped the same steps are what they always were: each door gives what it was asked for, and nothing is refused. */
    public function test_with_the_settings_as_shipped_money_the_gateway_sent_changes_no_refund(): void
    {
        [$customer, $orderId, $lines, [$kept]] = $this->aHundredPaidAs375Riyals('admin');
        $this->theGatewayCanSendMoneyBack();
        $this->theSettingsAreAsShipped();
        $this->editItTo($orderId, [$kept => 1], 'admin');

        $asked = $this->whatIsAskedOfTheRecordWhile(function () use ($orderId, $customer, $lines): void {
            $this->sendBackThroughTheGateway('TXN-1', 150.00);
            $this->giveBackWhatTheEditLeft($orderId, 'admin', method: 'manually');
            $this->refundThroughTheDesk($customer, [$lines[0]]);
        });

        $this->assertCameBack(225.00, $customer);
        $this->assertSame([], $asked);
    }

    // ---- one payment of several orders ------------------------------------------------------------------------------------------------------

    /** A cart of two shops is one payment over two orders. Half of it is half a fils more than money can say, and only one of them may round it up. */
    #[DataProvider('stores')]
    public function test_a_cart_of_two_shops_paid_once_gives_back_the_one_payment(
        string $code, float $rate, int $decimals, float $rateNow, int $decimalsNow, bool $oneCurrency,
    ): void {
        $this->theStoreSellsIn($code, $rate, $decimals);
        $products = [...$this->productsAt([33.38], 'vendor', shop: 7), ...$this->productsAt([33.38], 'vendor', shop: 8)];
        [$customer] = $this->payIn($code, $products);
        $orders = DB::table('orders')->orderBy('id')->pluck('id')->all();
        $this->assertCount(2, $orders, 'one order for each shop');
        $paid = $this->paidWith('TXN-1', $code);

        $this->theRateAndTheSettingsBecome($code, $rateNow, $decimalsNow, $oneCurrency);
        $this->refundThroughTheDesk($customer, $this->linesOf($orders[1]));
        $this->refundThroughTheDesk($customer, $this->linesOf($orders[0]));

        $this->assertCameBack($paid, $customer);
    }

    // ---- into Kuwait's own account ----------------------------------------------------------------------------------------------------------

    /**
     * Kuwait keeps its customers' money in an account of its own, in dinars (E-01). What was paid in dinars goes back into THAT account as it was
     * paid: the third decimal survives a platform that shows two, and no other balance is what is asked.
     */
    public function test_a_payment_in_dinars_goes_back_into_kuwaits_own_account_to_the_last_fils(): void
    {
        $this->theStoreSellsIn('SAR', 3.75, 3);
        $this->kuwaitKeepsItsOwnAccounts();
        [$kept, $dropped] = $this->productsAt([10.005, 7.003], country: 'KW');
        [$customer, $orderId, $lines] = $this->payFrom('KW', [$kept, $dropped], 'TXN-KW', 'hyper_pay', 'KWD');
        $this->assertSame(['17.008', 'KWD'], $this->whatWasPaid('TXN-KW', 3));
        $this->openAnAccountIn('KW', $customer, holding: 5.0);

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 2, false);
        $this->theRateOfBecomes('KWD', 0.25);
        $this->editItTo($orderId, [$kept => 1], 'admin');
        $this->giveBackWhatTheEditLeft($orderId, 'admin');
        $this->assertSame('12.003', $this->heldInKuwaitBy($customer), 'the 7.003 dinars the edit took off, on the 5 that were there');

        $this->refundThroughTheDesk($customer, [$lines[0]], 'KW');

        $this->assertSame('22.008', $this->heldInKuwaitBy($customer), 'and with the 10.005 of the rest, all 17.008 dinars that were paid');
        $this->assertSame([['KWD', '7.003'], ['KWD', '10.005']], $this->whatCameBackOf($orderId));
        $this->assertSame(['KW', 'KW'], DB::table('wallet_transactions')->orderBy('id')->pluck('storefront_country')->all());
    }

    /** This customer's Kuwaiti account is kept in another money, so nothing can be credited: nothing is called given back either, and it stays theirs to ask for. */
    public function test_money_the_market_account_cannot_take_is_not_called_given_back(): void
    {
        $this->theStoreSellsIn('SAR', 3.75, 3);
        $this->kuwaitKeepsItsOwnAccounts();
        [$customer, $orderId, $lines] = $this->payFrom('KW', $this->productsAt([10.005], country: 'KW'), 'TXN-KW', 'hyper_pay', 'KWD');
        $this->anAccountThatRefusesEveryMovement(MarketBalanceKind::Wallet, $customer->id, 'KW');
        $this->askForRefund($customer, 'KW', $lines[0]);

        $answer = $this->refundItThroughTheAdminScreen($this->theRefundOf($lines[0]));

        $this->assertNotNull($answer->json('error'));
        $this->assertSame([[], 0, 'pending'], [
            $this->whatCameBackOf($orderId), DB::table('refund_transactions')->count(), DB::table('refund_requests')->sole()->status,
        ]);
    }

    // ---- the same events in every order -----------------------------------------------------------------------------------------------------

    /** @return iterable<string, array{string, list<string>}> */
    public static function everyOrderOfTheSameEvents(): iterable
    {
        $orders = [
            ['edit', 'refund the kept line'],
            ['refund the kept line', 'edit'],
            ['refund the dropped line', 'edit', 'refund the kept line'],
            ['refund the kept line', 'refund the dropped line', 'edit'],
            ['edit', 'cancel', 'refund the kept line'],
            ['edit', 'refund the kept line', 'cancel'],
            ['refund the kept line', 'cancel', 'refund the dropped line'],
            ['refund the kept line', 'edit', 'cancel'],
            ['cancel', 'refund the kept line', 'refund the dropped line'],
            ['refund the kept line', 'refund the dropped line', 'cancel'],
        ];

        foreach (['admin', 'vendor'] as $panel) {
            foreach ($orders as $events) {
                yield "{$panel} panel: " . implode(', ', $events) => [$panel, $events];
            }
        }
    }

    /**
     * An order paid from the wallet, whose money all three can give back. Both lines were asked for before anything happened, so nothing but the
     * account of what went back stands between two of these events and the same money twice.
     *
     * @param list<string> $events
     */
    #[DataProvider('everyOrderOfTheSameEvents')]
    public function test_no_order_of_these_events_gives_the_same_money_twice(string $panel, array $events): void
    {
        $this->theStoreSellsIn('SAR', 3.75, 2);
        [$customer, $orderId, $lines, [$kept]] = $this->aHundredPaidFromTheWallet($panel);
        $debit = $this->debitedFrom($customer);
        foreach ($lines as $line) {
            $this->askForRefund($customer, 'SA', $line);
        }
        $this->theRateAndTheSettingsBecome('SAR', 3.00, 0, false);

        foreach ($events as $event) {
            match ($event) {
                'edit' => $this->editAndGiveBack($orderId, [$kept => 1], $panel),
                'cancel' => $this->cancelIt($orderId, $panel),
                'refund the kept line' => $this->refundItThroughTheAdminScreen($this->theRefundOf($lines[0])),
                'refund the dropped line' => $this->refundItThroughTheAdminScreen($this->theRefundOf($lines[1])),
            };
            $this->assertLessThanOrEqual($debit + self::NOBODY_LOSES_LESS_THAN, $this->creditedTo($customer), "after: {$event}");
        }

        $this->assertEqualsWithDelta($debit, $this->creditedTo($customer), self::NOBODY_LOSES_LESS_THAN, 'and all of it came back');
    }

    // ---- an order paid before any of this was recorded --------------------------------------------------------------------------------------

    /** It has no record and none is made up for it: its edit gives back what the conversion of the day gives, and so does the refund of the rest. */
    #[DataProvider('bothPanels')]
    public function test_an_order_with_no_record_keeps_the_answer_it_had(string $panel): void
    {
        [$customer, $orderId, $lines, [$kept]] = $this->aHundredPaidAs375Riyals($panel);
        DB::table('order_payment_shares')->delete();

        $this->theRateAndTheSettingsBecome('SAR', 3.00, 2, false);
        $this->editItTo($orderId, [$kept => 1], $panel);
        $this->giveBackWhatTheEditLeft($orderId, $panel);
        $this->refundThroughTheDesk($customer, [$lines[0]]);

        $this->assertSame(0, DB::table('order_payment_shares')->count());
        $this->assertCameBack(120.00 + 180.00, $customer, 'the conversion of the day, for both');
    }

    // ---- with the settings as they ship ------------------------------------------------------------------------------------------------------

    /** The return of an edit and a refund are the conversion of the day, and nothing is asked of the record or written to it. */
    #[DataProvider('bothPanels')]
    public function test_with_the_settings_as_shipped_an_edit_and_a_refund_give_back_what_they_did(string $panel): void
    {
        [$customer, $orderId, $lines, [$kept]] = $this->aHundredPaidAs375Riyals($panel);
        $this->theSettingsAreAsShipped();
        $this->theRateAndTheSettingsBecome('SAR', 3.00, 2, false);
        $this->editItTo($orderId, [$kept => 1], $panel);

        $asked = $this->whatIsAskedOfTheRecordWhile(function () use ($orderId, $panel, $customer, $lines): void {
            $this->giveBackWhatTheEditLeft($orderId, $panel);
            $this->assertCameBack(120.00, $customer, 'the return of the edit, at the rate of the day');
            $this->refundThroughTheDesk($customer, [$lines[0]]);
        });

        $this->assertCameBack(300.00, $customer, 'and the refund of the rest, at the rate of the day');
        $this->assertSame([], $asked);
        $row = DB::table('refund_transactions')->sole();
        $this->assertSame([null, null], [$row->original_payment_amount, $row->original_payment_currency]);
    }

    /** A cancellation gives the wallet the stored amount of the order, as the rule that was taken has it, and asks the record nothing. */
    #[DataProvider('bothPanels')]
    public function test_with_the_settings_as_shipped_a_cancellation_gives_back_what_it_did(string $panel): void
    {
        $this->theStoreSellsIn('SAR', 3.75, 2);
        [$customer, $orderId] = $this->aHundredPaidFromTheWallet($panel);
        $this->theSettingsAreAsShipped();
        $this->theRateAndTheSettingsBecome('SAR', 3.00, 2, false);

        $asked = $this->whatIsAskedOfTheRecordWhile(fn () => $this->cancelIt($orderId, $panel)->assertOk());

        $stored = (float) DB::table('orders')->where('id', $orderId)->value('order_amount');
        $this->assertEqualsWithDelta($stored, $this->creditedTo($customer), self::NOBODY_LOSES_LESS_THAN);
        $this->assertSame([], $asked);
    }

    // ---- the steps --------------------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function bothPanels(): array
    {
        return ['admin panel' => ['admin'], 'vendor panel' => ['vendor']];
    }

    private function theStoreSellsIn(string $code, float $rate, int $decimals): void
    {
        $this->theShopConvertsAtTheRateOfTheDay($code, $decimals);
        $this->theRateOfBecomes('KWD', 0.307);
        $this->theRateOfBecomes($code, $rate);
        $this->worthNow = $rate;
    }

    /** @return array{0: User, 1: int, 2: list<int>} who bought, the order and its lines, paid by a gateway that takes the currency */
    private function payIn(string $code, array $products): array
    {
        return $this->payFrom('SA', $products, 'TXN-1', self::gatewayThatTakes($code), $code);
    }

    private function theRateAndTheSettingsBecome(string $code, float $rate, int $decimals, bool $oneCurrency): void
    {
        $this->theRateOfBecomes($code, $rate);
        $this->shopSetting('decimal_point_settings', (string) $decimals);
        $this->shopSetting('currency_model', json_encode($oneCurrency ? 'single_currency' : 'multi_currency'));
        $this->worthNow = $oneCurrency ? 1.0 : $rate;
    }

    /** @return array{0: User, 1: int, 2: list<int>, 3: list<int>} who bought, the order, its lines and the products on them: 60 and 40 */
    private function aHundredPaidAs375Riyals(string $panel): array
    {
        $this->theStoreSellsIn('SAR', 3.75, 2);
        $products = $this->productsAt([60, 40], $panel);
        [$customer, $orderId, $lines] = $this->payIn('SAR', $products);
        $this->assertSame(['375.00', 'SAR'], $this->whatWasPaid('TXN-1'));

        return [$customer, $orderId, $lines, $products];
    }

    /** @return array{0: User, 1: int, 2: list<int>, 3: list<int>} the same order, paid from the wallet at the checkout of the app */
    private function aHundredPaidFromTheWallet(string $panel): array
    {
        $products = $this->productsAt([60, 40], $panel);
        $customer = $this->makeCustomer();
        DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 1000]);
        foreach ($products as $product) {
            $this->fillTheCart($customer, 'SA', $product);
        }
        [$orderId] = $this->payFromTheWallet($customer->refresh(), ['X-Storefront' => 'SA']);
        $this->assertGreaterThan(0.0, $this->debitedFrom($customer));

        return [$customer, (int) $orderId, $this->linesOf((int) $orderId), $products];
    }

    /**
     * The same order with 60 more on it: the wallet paid the 100, and a gateway 225.00 for the due.
     *
     * @return array{0: User, 1: int, 2: list<int>, 3: list<int>} who bought, the order, its lines (120 and 40) and the products on them
     */
    private function aHundredPaidFromTheWalletAndTheDueByGateway(string $panel): array
    {
        $this->theStoreSellsIn('SAR', 3.75, 2);
        [$customer, $orderId, , [$kept, $second]] = $this->aHundredPaidFromTheWallet($panel);
        $this->assertEqualsWithDelta(100.0, $this->debitedFrom($customer), self::NOBODY_LOSES_LESS_THAN);
        $this->editItTo($orderId, [$kept => 2, $second => 1], $panel);
        $this->payTheDueByGateway($customer, $orderId, 'TXN-DUE', 'SAR');
        $this->assertSame(['225.00', 'SAR'], $this->whatWasPaid('TXN-DUE'));

        return [$customer, $orderId, $this->linesOf($orderId), [$kept, $second]];
    }

    private function sentThroughTheGateway(): string
    {
        return self::money(DB::table('myfatoorah_refunds')->sum('amount'), 2);
    }

    /** @return list<object> */
    private function theWalletsPartsThatWentThroughAGateway(int $orderId): array
    {
        return DB::table('order_payment_returns')
            ->join('order_payment_shares', 'order_payment_shares.id', '=', 'order_payment_returns.order_payment_share_id')
            ->where('order_payment_returns.order_id', $orderId)->where('payment_type', 'wallet')->where('gateway_amount', '>', 0)->get()->all();
    }

    private function theSettingsAreAsShipped(): void
    {
        config(['gcc.storefronts.refunds.from_original_payment' => false, 'gcc.storefronts.payment_accounts.enabled' => false]);
    }

    /** @return list<string> the statements that name the record of what a payment covered or of what came back out of it */
    private function whatIsAskedOfTheRecordWhile(callable $act): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $act();
        DB::disableQueryLog();

        return array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            static fn (string $statement): bool => str_contains($statement, 'order_payment_'),
        ));
    }

    private function putInTheWalletOf(User $customer, float $amount): void
    {
        DB::table('wallet_transactions')->insert([
            'user_id' => $customer->id, 'transaction_id' => 'TOP-UP', 'credit' => $amount, 'balance' => $amount, 'transaction_type' => 'add_fund',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => $amount]);
    }

    private function kuwaitKeepsItsOwnAccounts(): void
    {
        config([
            'gcc.storefronts.currency.enabled' => true,
            ThreeDecimalGateways::SETTING => ['hyper_pay'],
            CurrencyMinorUnit::SWITCH => true,
            'gcc.storefronts.market_accounts.enabled' => true,
            'gcc.storefronts.market_accounts.answers_for' => ['KW'],
            'gcc.storefronts.market_accounts.writes_for' => ['KW'],
        ]);
        $this->theAccountsAreProvenFor('KW');
        (require database_path('migrations/2026_12_05_100000_add_attribution_to_wallet_and_loyalty_ledgers.php'))->up();
        (require database_path('migrations/2026_12_05_120000_create_customer_market_balance_accounts.php'))->up();
        $this->forgetWhatWasRemembered();
    }

    private function openAnAccountIn(string $market, User $customer, float $holding): void
    {
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: $market, amount: $holding);
    }

    private function heldInKuwaitBy(User $customer): string
    {
        return self::money(DB::table('customer_market_wallet_accounts')->where(['customer_id' => $customer->id, 'market' => 'KW'])->value('balance'), 3);
    }

    private function editAndGiveBack(int $orderId, array $quantities, string $panel): void
    {
        $this->editItTo($orderId, $quantities, $panel);
        $this->giveBackWhatTheEditLeft($orderId, $panel);
    }

    private function paidWith(string $transaction, string $code): float
    {
        $payment = DB::table('payment_requests')->where('transaction_id', $transaction)->sole();
        $this->assertSame($code, $payment->currency_code);

        return (float) $payment->payment_amount;
    }

    private function stillToSendOf(string $transaction): string
    {
        $payment = DB::table('payment_requests')->where('transaction_id', $transaction)->sole();

        return app(RefundPayout::class)->leftToSendOf(paymentId: $payment->id, currency: $payment->currency_code)->toScale(2);
    }

    /** @return list<array{0: string, 1: string}> what each payment covered of the order, and what it was */
    private function theRecordOf(int $orderId): array
    {
        return DB::table('order_payment_shares')->where('order_id', $orderId)->orderBy('id')->get()
            ->map(static fn (object $row): array => [self::money($row->covered_amount, 2), self::money($row->payment_amount, 2)])->all();
    }

    /** @return list<array{0: string, 1: string}> */
    private function allThatCameBackByCurrency(int $orderId): array
    {
        return DB::table('order_payment_returns')->where('order_id', $orderId)->orderBy('id')->get()->groupBy('currency')
            ->map(static fn ($rows, string $code): array => [$code, self::money($rows->sum('amount'), 3)])->values()->all();
    }

    private function assertCameBack(float $expected, User $customer, string $why = 'exactly what was paid'): void
    {
        $this->assertEqualsWithDelta($expected, $this->creditedTo($customer) * $this->worthNow, self::NOBODY_LOSES_LESS_THAN, $why);
        $ledger = DB::table('wallet_transactions')->where('user_id', $customer->id)->selectRaw('sum(credit) - sum(debit) as held')->value('held');
        $balance = DB::table('users')->where('id', $customer->id)->value('wallet_balance');
        $this->assertEqualsWithDelta((float) $ledger, (float) $balance, self::NOBODY_LOSES_LESS_THAN);
    }
}
