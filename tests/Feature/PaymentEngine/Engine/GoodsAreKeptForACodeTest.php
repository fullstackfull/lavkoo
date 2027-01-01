<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentSettingsRefusedException;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Checkout\UnitsHeldWhilePaying;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\EndsAnAttempt;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\Routing\WhatNobodyCanEnd;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsProblem;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use App\Services\Payments\Engine\StartsAPayment;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnectorOfManyWays;

/** For how long nobody else can buy what somebody was given a code to pay for. */
final class GoodsAreKeptForACodeTest extends PaymentEngineTestCase
{
    private const SHOPPER = ['customer_id' => 1, 'is_guest' => false];

    private FakeConnectorOfManyWays $connector;

    private PaymentGatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->connectors($this->fake = $this->connector = new FakeConnectorOfManyWays(['methods' => PaymentMethodKind::cases()]));
        $this->connector->shows = new ShownToPay(as: ShownToPay::CODE, text: '770011', endsAt: now()->addHours(24)->toIso8601String());
        $this->account = $this->aShopThatCollects()->refresh();
        PaymentAccountAssignment::query()->where('account_id', $this->account->id)->update(['methods' => json_encode(['pay_code', 'mobile_wallet'])]);
        $this->isHeldFor(minutes: 15);
    }

    #[DataProvider('choices')]
    public function test_the_shop_chooses_the_hours_and_the_code_is_the_end_of_them(?int $hours, int $minutesHeld): void
    {
        $attempt = $this->sent(hours: $hours);

        $until = now()->addMinutes($minutesHeld)->toDateTimeString();
        self::assertSame([$until, $until], [$attempt->held_until->toDateTimeString(), substr((string) DB::table('checkout_holds')->value('expires_at'), 0, 19)]);
        self::assertSame($hours === null ? null : (string) $attempt->id, DB::table('checkout_holds')->value('attempt_id'));
    }

    /** @return array<string, array{?int, int}> */
    public static function choices(): array
    {
        return ['nothing chosen is as today' => [null, 15], 'six hours' => [6, 360], 'longer than the code' => [48, 1440]];
    }

    public function test_the_provider_is_asked_for_a_code_when_the_goods_are_kept_already(): void
    {
        $this->connector->shows = new ShownToPay(as: ShownToPay::CODE, text: '770011');
        $heldWhenAsked = null;
        $this->connector->whenStarted = static function () use (&$heldWhenAsked): void {
            $heldWhenAsked = PaymentAttempt::query()->sole()->held_until->toDateTimeString();
        };

        $attempt = $this->sent(hours: 6);

        self::assertSame([now()->addHours(6)->toDateTimeString(), $heldWhenAsked], [$heldWhenAsked, $attempt->held_until->toDateTimeString()]);
    }

    public function test_goods_nobody_holds_are_not_held_by_a_code(): void
    {
        DB::table('checkout_holds')->delete();

        self::assertSame([null, 0], [$this->sent(hours: 6)->held_until, DB::table('checkout_holds')->count()]);
    }

    public function test_a_page_for_a_card_keeps_no_goods_for_hours(): void
    {
        PaymentAccountAssignment::query()->where('account_id', $this->account->id)->update(['methods' => json_encode(['card'])]);
        $versions = app(SettingsVersions::class);

        $this->expectException(PaymentSettingsRefusedException::class);
        $versions->publish(draft: $versions->draft(by: 1, document: [...app(SettingsDocument::class)->inForce(), 'ways' => [['kind' => 'card'] + $this->row(hours: 6)]]), by: 1);
    }

    public function test_money_hours_later_writes_the_order_and_then_lets_go(): void
    {
        $attempt = $this->sent(hours: 6);
        $this->travel(5)->hours();
        $this->connector->provider->collect($attempt->id);

        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        self::assertSame([PaymentState::COLLECTED, null], [$attempt->refresh()->state, $attempt->raised]);
        self::assertSame([[$attempt->payment_request_id => 1], 0], [CountsWhatWasPaidFor::$times, DB::table('checkout_holds')->count()]);
    }

    public function test_whatever_else_the_shopper_begins_the_goods_stay_with_their_code(): void
    {
        $attempt = $this->sent(hours: 6);
        $held = app(UnitsHeldWhilePaying::class);

        $held->letGo(shopperId: 1, isGuest: false);
        $held->letGoOf(line: ['product_id' => 1, 'variant' => '', ...self::SHOPPER]);
        self::assertSame(1, DB::table('checkout_holds')->where('attempt_id', $attempt->id)->count());

        $this->isHeldFor(minutes: 15);
        self::assertFalse($held->keepFor(attemptId: 'another', shopper: ['customer_id' => 1, 'is_guest' => true], until: now()->addDay()), 'A guest with the same number is another person.');
        $held->letGo(shopperId: 1, isGuest: false);
        self::assertSame([(string) $attempt->id], DB::table('checkout_holds')->pluck('attempt_id')->all());
    }

    #[DataProvider('ends')]
    public function test_a_payment_that_is_over_lets_go_at_once(string $end): void
    {
        $attempt = $this->sent(hours: 6);
        if ($end === 'person') {
            $this->travel(31)->minutes();
            app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'The customer asked', by: 12);
        } else {
            app(PaymentAttempts::class)->hear($attempt->toAttempt(), new ProviderAnswer(state: PaymentState::from($end), reference: $attempt->provider_reference));
        }

        self::assertSame(0, DB::table('checkout_holds')->count());
    }

    /** @return array<string, array{string}> */
    public static function ends(): array
    {
        return ['cancelled' => [PaymentState::CANCELLED->value], 'over' => [PaymentState::EXPIRED->value], 'refused' => [PaymentState::FAILED->value], 'by a person' => ['person']];
    }

    public function test_a_person_is_told_that_nobody_can_take_this_code_back(): void
    {
        $attempt = $this->sent(hours: null);
        self::assertFalse(app(WhatNobodyCanEnd::class)->isHeld(attempt: $attempt));

        $this->connectors(new FakeConnectorOfManyWays(['methods' => PaymentMethodKind::cases(), 'nobodyEnds' => ['pay_code']]));
        self::assertTrue(app(WhatNobodyCanEnd::class)->isHeld(attempt: $attempt));

        $this->travel(25)->hours();
        self::assertFalse(app(WhatNobodyCanEnd::class)->isHeld(attempt: $attempt->refresh()), 'Its own end has passed.');
    }

    #[DataProvider('hoursThatAreNone')]
    public function test_hours_that_are_none_are_not_published(mixed $hours): void
    {
        $versions = app(SettingsVersions::class);
        $document = [...app(SettingsDocument::class)->inForce(), 'ways' => [$this->row(hours: $hours)]];

        try {
            $versions->publish(draft: $versions->draft(by: 1, document: $document), by: 1);
            self::fail('It was published.');
        } catch (PaymentSettingsRefusedException $refused) {
            self::assertSame(['write_from_1_to_720_hours_for_keeping_the_goods'], array_map(static fn (SettingsProblem $one): string => $one->words, $refused->problems));
        }
    }

    /** @return array<string, array{mixed}> */
    public static function hoursThatAreNone(): array
    {
        return ['none at all' => [0], 'below' => [-1], 'for a year' => [8760], 'no number' => ['a day'], 'half an hour' => ['0.5']];
    }

    public function test_the_hours_are_published_and_taken_back_with_the_settings(): void
    {
        $versions = app(SettingsVersions::class);
        $with = static fn (array $ways): array => [...app(SettingsDocument::class)->inForce(), 'ways' => $ways];

        $versions->publish(draft: $versions->draft(by: 1, document: $with([$this->row(hours: '24')])), by: 1);
        self::assertSame(24, PaymentAccountWay::query()->sole()->hold_hours);

        $versions->publish(draft: $versions->draft(by: 1, document: $with([$this->row(hours: '')])), by: 1);
        self::assertNull(PaymentAccountWay::query()->sole()->hold_hours);
    }

    private function isHeldFor(int $minutes): void
    {
        DB::table('checkout_holds')->insert([...self::SHOPPER, 'product_id' => 1, 'quantity' => 1, 'expires_at' => now()->addMinutes($minutes), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sent(?int $hours): PaymentAttempt
    {
        PaymentAccountWay::query()->updateOrCreate(['account_id' => $this->account->id], $this->row(hours: $hours));
        $payment = $this->aPaymentFor(currency: 'AED', amount: 100, lines: [7]);
        $payment->additional_data = json_encode([...json_decode($payment->additional_data, true), StartsAPayment::WAY => ['kind' => 'pay_code']]);
        $address = $this->inStorefront('AE', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));
        app(AsksTheProvider::class)->start(attemptId: basename($address), returnTo: 'https://shop.test/back', notifyAt: '');

        return PaymentAttempt::query()->findOrFail(basename($address));
    }

    /** @return array<string, mixed> */
    private function row(mixed $hours): array
    {
        return [
            'account_id' => $this->account->id, 'market' => 'AE', 'company_id' => $this->account->legal_entity_id, 'currency' => 'AED',
            'kind' => 'pay_code', 'programme' => '', 'pays' => true, 'shows' => false, 'hold_hours' => $hours,
        ];
    }
}
