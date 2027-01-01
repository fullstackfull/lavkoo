<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\Doors\Shown\PageOfAPayment;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\StartsAPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\FakeConnectorOfManyWays;
use Tests\TestCase;

/** The page of a code to scan, a number to pay at an outlet, a request and a link, over the engine itself. The connector is one of many ways that does not exist. */
class APaymentOutsideTheShopHasOnePageTest extends TestCase
{
    use BuildsPaymentEngineWorld;

    private const NUMBER = '9204117736';

    private FakeConnectorOfManyWays $manyWays;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildThePaymentEngineWorld();
        $this->aShopThatCollects();
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();

        parent::tearDown();
    }

    public function test_the_same_number_is_read_again_however_often_the_page_is_opened(): void
    {
        $attempt = $this->given(new ShownToPay(as: ShownToPay::CODE, text: self::NUMBER, endsAt: now()->addDays(2)->toIso8601String(), programme: 'fawry'));

        foreach (range(1, 3) as $ignored) {
            $page = $this->opened($attempt)->assertOk()->assertViewIs('payment.shown')->assertSee(self::NUMBER)->assertSee('Fawry')->assertDontSee('data-left="', escape: false);
            $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        }
        $this->assertSame(1, PaymentAttempt::query()->count());
    }

    public function test_a_code_to_scan_is_drawn_with_the_time_it_has_left(): void
    {
        $attempt = $this->given(new ShownToPay(as: ShownToPay::QR, text: str_repeat('00020101021226', 20), endsAt: now()->addMinutes(10)->toIso8601String(), programme: 'instapay'));

        $page = $this->opened($attempt)->assertOk()->getContent();

        $this->assertStringContainsString('<svg', $page);
        $this->assertMatchesRegularExpression('/data-left="(59\d|600)(\.\d+)?"/', $page);
        $this->assertStringNotContainsString('name="address"', $page, 'no other form is known, so none is offered');
    }

    public function test_what_is_no_address_of_the_public_web_is_no_link(): void
    {
        $attempt = $this->given(new ShownToPay(as: ShownToPay::LINK, text: 'javascript:alert(1)'));

        $this->opened($attempt)->assertOk()->assertDontSee('javascript:alert', escape: false);
    }

    /** @return array<string, array{PaymentState, int, string, bool}> */
    public static function ends(): array
    {
        return [
            'refused' => [PaymentState::FAILED, 10, 'the_payment_was_refused', false],
            'cancelled' => [PaymentState::CANCELLED, 10, 'the_payment_was_cancelled', false],
            'ended' => [PaymentState::EXPIRED, -10, 'this_number_is_no_longer_valid', false],
            'late' => [PaymentState::WAITING, -10, 'the_time_to_pay_is_over_we_are_asking_whether_you_paid', true],
            'looked at by a person' => [PaymentState::IN_REVIEW, 10, 'we_are_looking_at_your_payment', true],
        ];
    }

    #[DataProvider('ends')]
    public function test_each_end_is_said_by_its_own_name_and_only_what_is_over_is_paid_again(PaymentState $state, int $minutes, string $said, bool $isOpen): void
    {
        $attempt = $this->given(new ShownToPay(as: ShownToPay::CODE, text: self::NUMBER, endsAt: now()->addMinutes($minutes)->toIso8601String()));
        $this->rowOf($attempt)->forceFill(['state' => $state])->save();

        $page = $this->opened($attempt)->assertOk()->assertSee(translate($said))->assertDontSee(self::NUMBER);

        $isOpen ? $page->assertDontSee(translate('choose_how_to_pay_again')) : $page->assertSee(translate('choose_how_to_pay_again'));
    }

    public function test_money_that_came_ends_the_page_and_the_page_hears_of_it_without_a_session(): void
    {
        $attempt = $this->given(new ShownToPay(as: ShownToPay::CODE, text: self::NUMBER));
        $state = fn (string $ask = ''): mixed => $this->getJson(route('payments.attempt.state', ['attempt' => $attempt->id]) . $ask)->assertOk()->json('state');

        $this->assertSame('waiting', $state());
        $this->fake->provider->collect($attempt->id);
        $this->assertSame('waiting', $state(), 'nobody asked the provider');
        $this->assertSame('paid', $state('?ask=1'));
        $this->assertStringContainsString('success', (string) $this->opened($attempt)->assertRedirect()->headers->get('Location'));
    }

    public function test_a_request_instead_of_the_code_leaves_one_of_them(): void
    {
        $attempt = $this->givenBy('instapay', new ShownToPay(as: ShownToPay::QR, text: 'a-code'), platform: 'app', channel: 'ios');
        $this->opened($attempt)->assertSee('name="address"', escape: false)->assertSee('InstaPay');

        foreach (['01001234567', 'name@', '@instapay', 'name instapay'] as $notEnough) {
            $this->instead($attempt, ['as' => 'request_sent', 'address' => $notEnough, 'agreed' => 1])->assertSessionHasErrors('address');
        }
        $this->instead($attempt, ['as' => 'request_sent', 'address' => 'mariam@instapay'])->assertSessionHasErrors('agreed');
        $this->instead($attempt, ['as' => 'code', 'address' => 'mariam@instapay', 'agreed' => 1])->assertSessionHasErrors('as');
        $this->assertSame(1, PaymentAttempt::query()->count());

        $this->travel(2)->minutes();
        $this->manyWays->shows = new ShownToPay(as: ShownToPay::REQUEST_SENT, text: 'm***@instapay');
        $start = $this->instead($attempt, ['as' => 'request_sent', 'address' => ' mariam@instapay ', 'agreed' => 1])->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $second = basename($start);
        $this->assertNotSame($attempt->id, $second);
        $this->assertSame(PaymentState::CANCELLED, $this->rowOf($attempt)->state, 'the code is ended before the request is opened');

        $this->get($start)->assertOk()->assertSee(translate('we_sent_you_a_request_to_pay'))->assertSee('m***@instapay')->assertDontSee('mariam@instapay');
        $row = PaymentAttempt::query()->findOrFail($second);
        $this->assertSame(['ios', 'instapay', PaymentState::WAITING, null], [$row->channel, $row->way, $row->state, $row->pays_from]);
        $this->assertSame('mariam@instapay', last($this->manyWays->started)->paysFrom->address);
        $this->assertStringNotContainsString('mariam@instapay', (string) PaymentRequest::query()->pluck('additional_data'));
        $this->opened($row->toAttempt())->assertSee(translate('cancel_it_and_show_me_a_code_to_scan'));
    }

    public function test_where_the_code_cannot_be_ended_it_stands_and_nothing_is_opened(): void
    {
        $attempt = $this->givenBy('instapay', new ShownToPay(as: ShownToPay::QR, text: 'a-code', endsAt: now()->addHour()->toIso8601String()));
        $this->manyWays->endsAs = PaymentState::WAITING;

        $back = $this->instead($attempt, ['as' => 'request_sent', 'address' => 'mariam@instapay', 'agreed' => 1]);

        $back->assertRedirect(PageOfAPayment::addressOf($attempt))->assertSessionHas('error');
        $this->assertSame([1, PaymentState::WAITING], [PaymentAttempt::query()->count(), $this->rowOf($attempt)->state]);
    }

    public function test_what_was_paid_a_moment_ago_is_not_ended_for_another_form(): void
    {
        $attempt = $this->givenBy('instapay', new ShownToPay(as: ShownToPay::QR, text: 'a-code'));
        $this->manyWays->provider->collect($attempt->id);

        $this->instead($attempt, ['as' => 'request_sent', 'address' => 'mariam@instapay', 'agreed' => 1])->assertRedirect();

        $this->assertSame(0, $this->manyWays->provider->timesCalled('end'));
        $this->assertSame([1, PaymentState::COLLECTED], [PaymentAttempt::query()->count(), $this->rowOf($attempt)->state]);
    }

    public function test_a_wallet_is_asked_by_its_number_in_whatever_figures_it_was_written(): void
    {
        $attempt = $this->givenBy('mobile_wallet', new ShownToPay(as: ShownToPay::QR, text: 'a-code'));
        $this->opened($attempt)->assertSee(translate('the_number_of_your_wallet'));
        $this->instead($attempt, ['as' => 'request_sent', 'address' => 'mariam@instapay', 'agreed' => 1])->assertSessionHasErrors('address');

        $this->get($this->instead($attempt, ['as' => 'request_sent', 'address' => '٠١٠ ٠١٢٣ ٤٥٦٧', 'agreed' => 1])->assertSessionHasNoErrors()->headers->get('Location'));

        $this->assertSame('01001234567', last($this->manyWays->started)->paysFrom->address);
    }

    /** @return array<string, array{string, bool}> */
    public static function codes(): array
    {
        return [
            'drawn already' => ['data:image/png;base64,iVBORw0KGgo=', true],
            'a file of the provider' => ['https://pictures.test/codes/17.png?size=2', true],
            'an address that is the code itself' => ['https://ipn.test/S/shop/instapay/0KB5aG', false],
            'a picture that could carry a script' => ['data:image/svg+xml;base64,PHN2Zz4=', false],
        ];
    }

    #[DataProvider('codes')]
    public function test_a_code_that_comes_drawn_is_shown_as_it_is(string $text, bool $isDrawn): void
    {
        $page = $this->opened($this->given(new ShownToPay(as: ShownToPay::QR, text: $text)))->assertOk();

        $isDrawn ? $page->assertSee('<img src="' . $text . '"', escape: false) : $page->assertSee('<svg', escape: false)->assertDontSee($text, escape: false);
    }

    public function test_beside_the_code_to_scan_stand_the_one_to_type_and_the_apps_of_the_bank(): void
    {
        $page = $this->opened($this->given(new ShownToPay(as: ShownToPay::QR, text: 'data:image/png;base64,iVBORw0KGgo=', endsAt: now()->addMinutes(10)->toIso8601String(), code: 'QZ7K-M2PD', links: [
            ['to' => 'fib_personal', 'url' => 'https://bank.test/pay/17'],
            ['to' => 'fib_business', 'url' => 'javascript:alert(1)'],
        ])))->assertOk();

        $page->assertSeeInOrder(['https://bank.test/pay/17', '<img src="data:image/png', 'QZ7K-M2PD'], escape: false)->assertDontSee('javascript:alert', escape: false);
    }

    public function test_nothing_to_pay_with_is_left_on_the_page_once_it_is_over(): void
    {
        $attempt = $this->given(new ShownToPay(as: ShownToPay::QR, text: 'made up', code: 'QZ7K-M2PD', links: [['to' => 'fib_personal', 'url' => 'https://bank.test/pay/17']]));
        $this->rowOf($attempt)->forceFill(['state' => PaymentState::EXPIRED])->save();

        $this->opened($attempt)->assertOk()->assertDontSee('QZ7K-M2PD')->assertDontSee('https://bank.test', escape: false);
    }

    public function test_the_app_is_brought_to_the_page_it_closes_its_window_on(): void
    {
        $attempt = $this->given(new ShownToPay(as: ShownToPay::CODE, text: self::NUMBER), platform: 'app');
        $leaves = route('payments.attempt.leave', ['attempt' => $attempt->id]);
        $this->get($leaves)->assertRedirect(route('payments.attempt.return', ['attempt' => $attempt->id]));
        $this->rowOf($attempt)->forceFill(['state' => PaymentState::EXPIRED])->save();

        $this->opened($attempt)->assertSee($leaves, escape: false);
        $this->assertStringContainsString('payment-fail', (string) $this->get($leaves)->assertRedirect()->headers->get('Location'));
    }

    private function given(ShownToPay $shown, string $platform = 'web'): Attempt
    {
        $attempt = $this->anAttempt();
        PaymentRequest::query()->whereKey($attempt->paymentRequestId)->update(['payment_platform' => $platform]);
        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]));
        $this->rowOf($attempt)->forceFill(['shown' => get_object_vars($shown)])->save();

        return $this->rowOf($attempt)->toAttempt();
    }

    private function opened(Attempt $attempt): TestResponse
    {
        return $this->get(route('payments.attempt.return', ['attempt' => $attempt->id]));
    }

    private function instead(Attempt $attempt, array $sent): TestResponse
    {
        return $this->post(route('payments.attempt.instead', ['attempt' => $attempt->id]), $sent);
    }

    /** Begun by the way, as the checkout begins it, and shown by the connector. */
    private function givenBy(string $kind, ShownToPay $shown, string $platform = 'web', string $channel = 'web'): Attempt
    {
        $this->manyWays = new FakeConnectorOfManyWays(['methods' => PaymentMethodKind::cases()]);
        $this->manyWays->shows = $shown;
        $this->connectors($this->manyWays);
        PaymentAccountAssignment::query()->update(['methods' => json_encode([$kind])]);
        $assignment = PaymentAccountAssignment::query()->sole();
        PaymentAccountWay::query()->create(['account_id' => $assignment->account_id, 'market' => 'AE', 'company_id' => $assignment->company_id, 'currency' => 'AED', 'kind' => $kind, 'programme' => '', 'pays' => true, 'shows' => true]);
        $payment = $this->aPaymentFor(currency: 'AED', amount: 100, order: $this->anOrderOf('AE', (int) $assignment->company_id));
        $payment->forceFill(['payment_platform' => $platform, 'additional_data' => json_encode([...json_decode($payment->additional_data, true), StartsAPayment::WAY => ['kind' => $kind]])]);
        $start = $this->inStorefront('AE', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));
        DB::table('payment_attempts')->update(['channel' => $channel]);
        $this->get($start)->assertOk();

        return PaymentAttempt::query()->sole()->toAttempt();
    }
}
