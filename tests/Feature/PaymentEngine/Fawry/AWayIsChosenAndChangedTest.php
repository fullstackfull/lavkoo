<?php

namespace Tests\Feature\PaymentEngine\Fawry;

use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Fawry\FawryConnector;
use DomainException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\PaysThroughFawry;
use Tests\Support\Payments\WalksALocalPayment;

/** The way a customer chose, through the engine to Fawry, and what becomes of it when they choose another. On the simulator. */
final class AWayIsChosenAndChangedTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;
    use PaysThroughFawry;
    use WalksALocalPayment;

    private const NUMBER = ['kind' => 'pay_code', 'programme' => 'fawry'];

    private const WALLET = ['kind' => 'mobile_wallet', 'programme' => 'vodafone_cash'];

    private const VALU = ['kind' => 'pay_later', 'programme' => 'valu'];

    private const ITS_NUMBER = '01098765432';

    private PaymentGatewayAccount $account;

    private int $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->aShopWithFawry(secrets: ['number_valid_minutes' => '60']);
        PaymentAccountAssignment::query()->where('account_id', $this->account->id)->update(['methods' => json_encode(['pay_code', 'mobile_wallet', 'pay_later'])]);
        foreach ([self::NUMBER, self::WALLET, self::VALU] as $way) {
            PaymentAccountWay::query()->create([
                'account_id' => $this->account->id, 'market' => 'EG', 'company_id' => $this->account->legal_entity_id, 'currency' => 'EGP', 'pays' => true, 'shows' => true, ...$way,
            ]);
        }
        $this->order = $this->anOrderOf('EG', (int) $this->account->legal_entity_id, 125.50);
    }

    public function test_each_way_is_asked_for_as_it_was_chosen(): void
    {
        $this->assertSame(ShownToPay::QR, $this->started($this->chosen(self::WALLET, order: null))->shown->as);
        $valu = $this->started($this->chosen(self::VALU, order: null));

        $this->assertNull($valu->shown);
        $this->assertSame(['MWALLET', 'VALU'], array_column(array_column($this->fawry->asked, 'body'), 'paymentMethod'));
    }

    public function test_a_lender_nobody_opened_is_not_sent_to_fawry(): void
    {
        $this->expectException(PaymentWayNotOfferedException::class);

        $this->chosen(['kind' => 'pay_later', 'programme' => 'forsa']);
    }

    public function test_a_request_goes_to_the_wallet_and_its_number_is_kept_nowhere(): void
    {
        $attempt = $this->started($this->chosen(self::WALLET, from: self::ITS_NUMBER));

        $this->assertSame([ShownToPay::REQUEST_SENT, '*********32'], [$attempt->shown->as, $attempt->shown->text]);
        $this->assertSame(self::ITS_NUMBER, $this->fawry->asked[0]['body']['debitMobileWalletNo']);
        $stored = json_encode([DB::table('payment_attempts')->get(), DB::table('payment_attempt_events')->get()]);
        $this->assertStringNotContainsString(substr(self::ITS_NUMBER, 1), $stored);

        $number = $this->fawry->pays($attempt->id);
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, $number);
    }

    public function test_a_wallet_outside_egypt_is_asked_for_nothing(): void
    {
        $attempt = $this->started($this->chosen(self::WALLET, from: '+966501234567'));

        $this->assertSame([PaymentState::FAILED, []], [$attempt->state, $this->fawry->asked]);
    }

    public function test_another_way_opens_only_after_the_number_was_cancelled(): void
    {
        $number = $this->started($this->chosen(self::NUMBER));
        $wallet = $this->started($this->chosen(self::WALLET));

        $this->assertSame([PaymentState::CANCELLED, PaymentState::WAITING], [$this->rowOf($number)->state, $this->rowOf($wallet)->state]);
        $this->assertSame(['CANCELED', 'NEW'], array_column($this->fawry->orders, 'orderStatus'));
    }

    public function test_a_number_paid_meanwhile_opens_no_other_way(): void
    {
        $number = $this->started($this->chosen(self::NUMBER));
        $this->fawry->pays($number->id);

        try {
            $this->chosen(self::WALLET);
            $this->fail('A second way was opened beside money.');
        } catch (PaymentIsStillDecidedException) {
            $this->assertSame(PaymentState::COLLECTED, $this->rowOf($number)->state);
            $this->assertCount(1, $this->fawry->orders);
        }
    }

    public function test_while_fawry_does_not_answer_no_other_way_is_opened(): void
    {
        $this->started($this->chosen(self::NUMBER));
        $this->fawry->isOutOfReach = true;

        $this->expectException(PaymentIsStillDecidedException::class);
        $this->chosen(self::WALLET);
    }

    public function test_money_of_a_lender_is_not_promised_back(): void
    {
        $attempt = $this->started($this->chosen(self::VALU));
        $this->fawry->pays($attempt->id);
        $this->comesBack($attempt);
        $this->assertSame(PaymentState::COLLECTED, $this->rowOf($attempt)->state);

        try {
            app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($attempt), amount: '10', askedAs: 'one', by: 1));
            $this->fail('A refund nobody documented was promised.');
        } catch (DomainException) {
            $this->assertSame(0, $this->fawry->countOf('/payments/refund'));
        }
    }

    /** @param array<string, string> $way */
    private function chosen(array $way, ?string $from = null, int|null|false $order = false): Attempt
    {
        $payment = $this->aPaymentFor(currency: 'EGP', amount: 125.50, order: $order === false ? $this->order : $order, gateway: FawryConnector::KEY);
        $payment->payer_information = json_encode(['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => '+201001234567']);
        $payment->additional_data = json_encode([
            ...(array) json_decode((string) $payment->additional_data, true),
            'way' => $way,
            ...($from === null ? [] : ['pays_from' => ['address' => $from, 'agreed' => true]]),
        ]);
        $address = $this->inStorefront('EG', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        return PaymentAttempt::query()->findOrFail(basename((string) parse_url($address, PHP_URL_PATH)))->toAttempt();
    }
}
