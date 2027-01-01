<?php

namespace Tests\Feature\PaymentEngine\Fawry;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Fawry\EndsWhatIsOpenAtFawry;
use App\Services\Payments\Fawry\FawryConnector;
use App\Services\Payments\Fawry\KnowsTheHold;
use App\Services\Payments\Local\Paymob\PaymobPurchase;
use App\Services\Payments\Local\Paymob\TellsWhatIsPaidFor;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\PaysLocally;
use Tests\Support\Payments\SimulatedFawry;

/** The connector alone, for each way: the engine does not hand it the way a customer chose yet, so through the engine every payment is a number. */
final class EachWayIsAskedForAsItsPageSaysTest extends PaymentEngineTestCase
{
    use PaysLocally;

    private const BACK = 'https://shop.test/back';

    private SimulatedFawry $fawry;

    private AccountInUse $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fawry = SimulatedFawry::open();
        $this->fawry->merchant('M+ONE/1==', 'made-up-key');
        $this->account = $this->accountOf(FawryConnector::KEY, ['merchant_code' => 'M+ONE/1==', 'secure_key' => 'made-up-key', 'number_valid_minutes' => '60'], merchant: 'M+ONE/1==');
        $this->app->instance(TellsWhatIsPaidFor::class, new class implements TellsWhatIsPaidFor {
            public function of(Attempt $attempt, ExactAmount $amount): PaymobPurchase|string
            {
                return new PaymobPurchase(
                    lines: [
                        ['name' => 'Cream', 'amount' => $amount->units - 1000, 'description' => 'C-1', 'quantity' => 1],
                        ['name' => 'Delivery', 'amount' => 1000, 'description' => 'Delivery', 'quantity' => 1],
                    ],
                    firstName: 'Mona',
                    lastName: 'Said',
                    email: 'mona@example.test',
                    phone: '01001234567',
                );
            }
        });
        $this->app->instance(KnowsTheHold::class, new class implements KnowsTheHold {
            public function until(Attempt $attempt): ?CarbonImmutable
            {
                return null;
            }
        });
    }

    /** @return array<string, array{0: PaymentMethodKind, 1: string|null, 2: string}> */
    public static function paidOnItsPage(): array
    {
        return [
            'a card' => [PaymentMethodKind::CARD, null, 'CARD'],
            'valU' => [PaymentMethodKind::PAY_LATER, 'valu', 'VALU'],
            'Souhoola' => [PaymentMethodKind::PAY_LATER, 'souhoola', 'SOUHOOLA'],
            'Forsa' => [PaymentMethodKind::PAY_LATER, 'forsa', 'FORSA'],
            'myFawry Taqseet' => [PaymentMethodKind::PAY_LATER, 'myfawry_taqseet', 'MYFAWRYTAQSEET'],
        ];
    }

    #[DataProvider('paidOnItsPage')]
    public function test_a_page_of_fawry_is_opened_with_one_way_and_no_card_is_kept(PaymentMethodKind $kind, ?string $programme, string $code): void
    {
        $attempt = $this->anAttemptBy(new ChosenWay(kind: $kind, programme: $programme));
        $answer = $this->starts($attempt);

        $this->assertSame([PaymentState::WAITING, null, null], [$answer->state, $answer->reference, $answer->shown]);
        $this->assertStringStartsWith(SimulatedFawry::STAGING . '/atfawry/plugin?', $answer->redirectTo);
        $sent = $this->fawry->asked[0]['body'];
        $this->assertSame([$code, self::BACK, false, false], [$sent['paymentMethod'], $sent['returnUrl'], $sent['saveCardInfo'], $sent['authCaptureModePayment']]);

        $this->fawry->pays($attempt->id);
        $read = $this->connector()->read(account: $this->account, attempt: $this->after($attempt, $answer));
        $this->assertSame([PaymentState::COLLECTED, 58055, '783507916', null], [$read->state, $read->units, $read->reference, $read->currency]);
    }

    public function test_a_try_that_failed_on_the_page_leaves_its_number_out(): void
    {
        $attempt = $this->anAttemptBy(new ChosenWay(kind: PaymentMethodKind::CARD));
        $answer = $this->starts($attempt);
        $this->fawry->becomes($attempt->id, 'FAILED');

        $read = $this->connector()->read(account: $this->account, attempt: $this->after($attempt, $answer));

        $this->assertSame([PaymentState::FAILED, null], [$read->state, $read->reference]);
    }

    public function test_a_wallet_is_paid_by_a_picture_from_the_address_of_wallets(): void
    {
        $attempt = $this->anAttemptBy(new ChosenWay(kind: PaymentMethodKind::MOBILE_WALLET, programme: 'vodafone_cash'));
        $answer = $this->starts($attempt);

        $this->assertSame('/ECommerceWeb/api/payments/charge', $this->fawry->asked[0]['path']);
        $this->assertSame([PaymentState::WAITING, ShownToPay::QR], [$answer->state, $answer->shown->as]);
        $this->assertStringStartsWith('data:image/PNG;base64,', $answer->shown->text);

        // Asked about later, the same picture is shown.
        $this->assertEquals($answer->shown, $this->connector()->read(account: $this->account, attempt: $this->after($attempt, $answer))->shown);
    }

    public function test_my_fawry_opens_by_its_link_in_our_app_and_by_a_picture_elsewhere(): void
    {
        $way = new ChosenWay(kind: PaymentMethodKind::PROVIDER_APP);

        $this->assertSame(ShownToPay::QR, $this->starts($this->anAttemptBy($way))->shown->as);
        $shown = $this->starts($this->anAttemptBy($way, channel: 'android'))->shown;
        $this->assertSame(ShownToPay::LINK, $shown->as);
        $this->assertStringStartsWith('https://www.myfawry.com/', $shown->text);
    }

    public function test_a_link_to_somewhere_else_is_shown_to_nobody(): void
    {
        $this->fawry->answersInstead = ['paymentDeepLink' => 'https://elsewhere.test/pay', 'paymentQr' => 'javascript:alert(1)'];

        $this->assertNull($this->starts($this->anAttemptBy(new ChosenWay(kind: PaymentMethodKind::PROVIDER_APP), channel: 'android'))->shown);
    }

    /** @return array<string, array{0: ChosenWay}> */
    public static function notCarried(): array
    {
        return [
            'cash on delivery' => [new ChosenWay(kind: PaymentMethodKind::CASH_ON_DELIVERY)],
            'InstaPay' => [new ChosenWay(kind: PaymentMethodKind::INSTAPAY)],
            'a page with every way' => [new ChosenWay(kind: PaymentMethodKind::HOSTED_PAGE)],
            'a plan of a bank' => [new ChosenWay(kind: PaymentMethodKind::BANK_INSTALMENTS, plan: '1952')],
            'a card by a plan' => [new ChosenWay(kind: PaymentMethodKind::CARD, plan: '1952')],
            'a lender Fawry does not name' => [new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'aman')],
            'another network of outlets' => [new ChosenWay(kind: PaymentMethodKind::PAY_CODE, programme: 'basata')],
        ];
    }

    #[DataProvider('notCarried')]
    public function test_a_way_fawry_cannot_keep_to_is_refused_before_it_is_asked(ChosenWay $way): void
    {
        $answer = $this->starts($this->anAttemptBy($way));

        $this->assertSame([PaymentState::FAILED, 'not_sent_way_not_carried'], [$answer->state, $answer->said]);
        $this->assertSame([], $this->fawry->asked);
    }

    public function test_money_taken_by_a_courier_of_fawry_is_looked_at(): void
    {
        $attempt = $this->anAttemptBy(null);
        $answer = $this->starts($attempt);
        $this->fawry->pays($attempt->id, ['paymentMethod' => 'CashOnDelivery']);

        $this->assertSame(PaymentState::IN_REVIEW, $this->connector()->read(account: $this->account, attempt: $this->after($attempt, $answer))->state);
    }

    public function test_money_of_a_lender_is_not_given_back_by_a_call_nobody_documented(): void
    {
        $attempt = $this->anAttemptBy(new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu'));
        $answer = $this->starts($attempt);
        $this->fawry->pays($attempt->id);
        $paid = $this->after($this->after($attempt, $answer), $this->connector()->read(account: $this->account, attempt: $this->after($attempt, $answer)));

        $refund = $this->connector()->refund(account: $this->account, attempt: $paid, amount: $this->connector()->amount('10', 'EGP'), idempotencyKey: 'one');

        $this->assertSame([RefundState::REFUSED, 'not_sent_refund_of_a_loan_needs_the_contract'], [$refund->state, $refund->said]);
        $this->assertSame(0, $this->fawry->countOf('/payments/refund'));
    }

    public function test_money_a_bank_only_holds_is_no_payment_and_is_let_go_of_by_its_own_call(): void
    {
        $attempt = $this->anAttemptBy(new ChosenWay(kind: PaymentMethodKind::CARD));
        $held = $this->after($attempt, $this->starts($attempt));
        $this->fawry->becomes($attempt->id, 'AUTHORIZED');
        $this->assertSame(PaymentState::AUTHORISED, $this->connector()->read(account: $this->account, attempt: $held)->state);

        $this->assertSame(PaymentState::CANCELLED, app(EndsWhatIsOpenAtFawry::class)->voidAuthorisation(account: $this->account, attempt: $held)->state);

        $this->assertSame([1, 0, 0], [$this->fawry->countOf('/payment/cancel'), $this->fawry->countOf('/cancel-unpaid-order'), $this->fawry->countOf('/payments/refund')]);
    }

    public function test_the_check_makes_nothing_and_tells_a_wrong_key_from_a_good_one(): void
    {
        $good = $this->connector()->check(account: $this->account);
        $this->assertSame([true, true, 'M+ONE/1=='], [$good->asked, $good->passed, $good->externalMerchant]);

        $wrong = $this->connector()->check(account: $this->accountOf(FawryConnector::KEY, ['merchant_code' => 'M+ONE/1==', 'secure_key' => 'wrong']));
        $this->assertSame([true, false, 'fawry_check_keys_refused'], [$wrong->asked, $wrong->passed, $wrong->words]);

        $empty = $this->connector()->check(account: $this->accountOf(FawryConnector::KEY, ['merchant_code' => 'M+ONE/1==']));
        $this->assertSame([false, false], [$empty->asked, $empty->passed]);
        $this->assertSame([], $this->fawry->orders);
        $this->assertSame(2, count($this->fawry->asked));
    }

    public function test_an_account_for_real_payments_is_called_at_another_address_and_never_for_an_attempt_of_trying(): void
    {
        $live = $this->accountOf(FawryConnector::KEY, ['merchant_code' => 'M+ONE/1==', 'secure_key' => 'made-up-key'], environment: 'live', merchant: 'M+ONE/1==');

        $this->connector()->check(account: $live);
        $this->assertSame('https://www.atfawry.com', $this->fawry->asked[0]['host']);

        $answer = $this->connector()->start(account: $live, attempt: $this->anAttemptBy(null), returnTo: self::BACK, notifyAt: '');
        $this->assertSame('not_sent_another_environment', $answer->said);
    }

    private function connector(): FawryConnector
    {
        return app(FawryConnector::class);
    }

    private function starts(Attempt $attempt): ProviderAnswer
    {
        return $this->connector()->start(account: $this->account, attempt: $attempt, returnTo: self::BACK, notifyAt: 'https://shop.test/told');
    }

    private function anAttemptBy(?ChosenWay $way, string $channel = 'web'): Attempt
    {
        $attempt = $this->attemptThrough($this->account, '580.55', 'EGP', 'EG');
        $route = new FrozenRoute(...[...get_object_vars($attempt->route), 'way' => $way, 'channel' => $channel]);

        return new Attempt(...[...get_object_vars($attempt), 'route' => $route]);
    }
}
