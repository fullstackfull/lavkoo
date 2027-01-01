<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\Doors\Shown\ShowsWhatToPayWith;
use App\Services\Payments\Doors\Shown\WhatTheAttemptKeeps;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\TestCase;

/** The page of a code to scan, a number to pay at an outlet, a request and a link, over the engine itself. What is shown is made up: no connector gives any yet. */
class APaymentOutsideTheShopHasOnePageTest extends TestCase
{
    use BuildsPaymentEngineWorld;

    private const NUMBER = '9204117736';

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
        $attempt = $this->given(new ShownToPay(as: ShownToPay::QR, text: 'a-code', programme: 'instapay'));
        $this->app->instance(ShowsWhatToPayWith::class, $asked = $this->aGatewayWithBothForms());
        $this->opened($attempt)->assertSee('name="address"', escape: false);

        foreach (['01001234567', 'name@', '@instapay', 'name instapay'] as $notEnough) {
            $this->instead($attempt, ['as' => 'request_sent', 'address' => $notEnough, 'agreed' => 1])->assertSessionHasErrors('address');
        }
        $this->instead($attempt, ['as' => 'request_sent', 'address' => 'mariam@instapay'])->assertSessionHasErrors('agreed');
        $this->instead($attempt, ['as' => 'code', 'address' => 'mariam@instapay', 'agreed' => 1])->assertSessionHasErrors('as');
        $this->assertSame([], $asked->given);

        $this->travel(2)->minutes();
        $this->instead($attempt, ['as' => 'request_sent', 'address' => ' mariam@instapay ', 'agreed' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([['request_sent', 'mariam@instapay']], $asked->given);
        $this->opened($attempt)->assertSee(translate('we_sent_you_a_request_to_pay'))->assertDontSee('mariam@instapay');
        $this->assertSame(1, PaymentAttempt::query()->count());
    }

    public function test_what_was_paid_a_moment_ago_is_not_ended_for_another_form(): void
    {
        $attempt = $this->given(new ShownToPay(as: ShownToPay::QR, text: 'a-code'));
        $this->app->instance(ShowsWhatToPayWith::class, $asked = $this->aGatewayWithBothForms());
        $this->fake->provider->collect($attempt->id);

        $this->instead($attempt, ['as' => 'request_sent', 'address' => 'mariam@instapay', 'agreed' => 1])->assertRedirect();

        $this->assertSame([], $asked->given);
        $this->assertSame(PaymentState::COLLECTED, $this->rowOf($attempt)->state);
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
        $row = $this->rowOf($attempt);
        $row->forceFill(['kept' => [...$row->toAttempt()->kept, ...WhatTheAttemptKeeps::toKeep($shown)]])->save();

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

    private function aGatewayWithBothForms(): ShowsWhatToPayWith
    {
        return new class implements ShowsWhatToPayWith
        {
            /** @var list<array{string, ?string}> */
            public array $given = [];

            public function shownOf(Attempt $attempt): ?ShownToPay
            {
                return new ShownToPay(as: $this->given === [] ? ShownToPay::QR : $this->given[0][0], text: 'a-code', programme: 'instapay');
            }

            public function otherFormsOf(Attempt $attempt): array
            {
                return $this->given === [] ? [ShownToPay::REQUEST_SENT] : [ShownToPay::QR];
            }

            public function giveInstead(Attempt $attempt, string $as, ?string $address): Attempt
            {
                $this->given[] = [$as, $address];

                return $attempt;
            }
        };
    }
}
