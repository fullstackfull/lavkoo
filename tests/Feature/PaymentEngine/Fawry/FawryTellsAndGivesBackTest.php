<?php

namespace Tests\Feature\PaymentEngine\Fawry;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Fawry\FawryConnector;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\PaysThroughFawry;
use Tests\Support\Payments\SimulatedFawry;
use Tests\Support\Payments\WalksALocalPayment;

/**
 * Notification V2 through the one door, and money given back, on the simulator. It names a currency in its answers, which is made up: see
 * {@see SimulatedFawry::$namesTheCurrency}.
 */
final class FawryTellsAndGivesBackTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;
    use PaysThroughFawry;
    use WalksALocalPayment;

    private PaymentGatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheDoorOfNotifications();
        $this->account = $this->aShopWithFawry();
        $this->fawry->namesTheCurrency = true;
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_notices');

        parent::tearDown();
    }

    public function test_fawry_is_given_the_address_of_this_account(): void
    {
        $this->started($this->aFawryAttempt());

        $this->assertStringEndsWith('/api/payments/notifications/fawrypay/' . $this->account->webhook_path_token, $this->fawry->asked[0]['body']['orderWebHookUrl']);
    }

    public function test_the_same_notice_ten_times_settles_once(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $number = $this->fawry->pays($attempt->id);
        $told = $this->fawry->notification($attempt->id);

        foreach (range(1, 10) as $ignored) {
            $this->isTold($told, $this->account)->assertOk();
        }

        $this->assertSettledOnce($attempt, $number);
    }

    public function test_notices_out_of_order_take_nothing_back(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $new = $this->fawry->notification($attempt->id);
        $number = $this->fawry->pays($attempt->id);

        $this->isTold($this->fawry->notification($attempt->id), $this->account)->assertOk();
        $this->isTold($new, $this->account)->assertOk();

        $this->assertSettledOnce($attempt, $number);
    }

    public function test_a_notice_is_believed_only_as_far_as_fawry_confirms_it(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $this->fawry->pays($attempt->id);
        $saysPaid = $this->fawry->notification($attempt->id);
        $this->fawry->becomes($attempt->id, 'NEW');

        $this->isTold($saysPaid, $this->account)->assertOk();

        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
    }

    public function test_a_forged_notice_is_refused_and_asks_fawry_nothing(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $this->fawry->pays($attempt->id);
        $asked = count($this->fawry->asked);

        $this->isTold($this->fawry->notification($attempt->id, signedWith: 'another-key'), $this->account)->assertUnauthorized();
        $this->isTold($this->fawry->notification($attempt->id, ['orderAmount' => 1.0]), $this->account)->assertUnauthorized();
        $this->isTold('not json', $this->account)->assertUnauthorized();

        $this->assertCount($asked, $this->fawry->asked);
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
    }

    public function test_a_notice_at_the_address_of_another_account_reaches_nothing(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $this->fawry->pays($attempt->id);
        $this->fawry->merchant('M-TWO', 'made-up-key-two');
        $another = $this->aMerchant(company: $this->aCompanyIn('KW'), country: 'KW', gateway: FawryConnector::KEY, merchant: 'M-TWO', secrets: ['merchant_code' => 'M-TWO', 'secure_key' => 'made-up-key-two']);

        $this->isTold($this->fawry->notification($attempt->id), $another)->assertUnauthorized();
        // Signed by the other merchant itself, about a payment that is not its own.
        $this->isTold($this->fawry->notification($attempt->id, signedWith: 'made-up-key-two'), $another);

        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
        $this->assertFalse((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
    }

    public function test_a_part_and_then_the_rest_are_given_back_and_no_more(): void
    {
        $attempt = $this->aPaidAttempt();

        $this->assertSame(RefundState::GIVEN_BACK, $this->givesBack($attempt, '25.50', 'one')->state);
        $this->assertSame(RefundState::GIVEN_BACK, $this->givesBack($attempt, '100', 'two')->state);
        $this->assertSame(['25.50', '100.00'], array_values(array_column(array_column(array_filter($this->fawry->asked, static fn (array $one): bool => str_ends_with($one['path'], '/refund')), 'body'), 'refundAmount')));

        // What Fawry tells of the money given back leaves the payment as it is.
        $this->isTold($this->fawry->notification($attempt->id), $this->account)->assertOk();
        $this->assertSettledOnce($attempt, (string) $this->rowOf($attempt)->provider_reference);

        $this->expectExceptionMessage('this_is_more_than_what_is_left_to_give_back');
        $this->givesBack($attempt, '0.01', 'three');
    }

    public function test_a_refund_whose_answer_was_lost_is_not_sent_again(): void
    {
        $attempt = $this->aPaidAttempt();
        $this->fawry->loseTheNextAnswer();

        $this->assertSame(RefundState::UNKNOWN, $this->givesBack($attempt, '25.50', 'one')->state);
        $this->assertSame(RefundState::UNKNOWN, $this->givesBack($attempt, '25.50', 'one')->state);

        $this->assertSame(1, $this->fawry->countOf('/payments/refund'));
    }

    public function test_a_refund_after_the_account_was_closed_and_given_a_new_key_goes_through_the_account_that_took_the_money(): void
    {
        $attempt = $this->aPaidAttempt();
        $accounts = app(MerchantAccounts::class);
        $this->fawry->merchant('M+ONE/1==', 'a-newer-key');
        $accounts->renewKeys(account: $this->account->refresh(), secrets: ['secure_key' => 'a-newer-key']);
        $accounts->switch(account: $this->account->refresh(), on: false);
        $this->fawry->merchant('M-TWO', 'made-up-key-two');
        $this->aMerchant(company: $this->aCompanyIn('KW'), country: 'KW', gateway: FawryConnector::KEY, merchant: 'M-TWO', secrets: ['merchant_code' => 'M-TWO', 'secure_key' => 'made-up-key-two']);

        $this->assertSame(RefundState::GIVEN_BACK, $this->givesBack($attempt, '125.50', 'one')->state);

        $this->assertSame('M+ONE/1==', $this->fawry->asked[array_key_last($this->fawry->asked)]['body']['merchantCode']);
    }

    private function aPaidAttempt(): Attempt
    {
        $attempt = $this->started($this->aFawryAttempt());
        $this->fawry->pays($attempt->id);
        $this->comesBack($attempt);

        return $attempt;
    }

    private function givesBack(Attempt $attempt, string $amount, string $askedAs): PaymentAttemptRefund
    {
        return app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($attempt), amount: $amount, askedAs: $askedAs, by: 1));
    }
}
