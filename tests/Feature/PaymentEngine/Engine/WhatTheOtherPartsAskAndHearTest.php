<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Contracts\FindsAttempts;
use App\Services\Payments\Engine\Contracts\GivesBack;
use App\Services\Payments\Engine\Contracts\HearsOfMoney;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\RefundAnswer;
use DomainException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\Payments\FakeConnector;

/** The contracts the other parts build on: an account opened, an attempt found, money given back, and the news of money. */
final class WhatTheOtherPartsAskAndHearTest extends PaymentEngineTestCase
{
    public function test_the_account_of_an_attempt_is_opened_whatever_became_of_it_and_no_other_in_its_place(): void
    {
        $account = $this->aShopThatCollects(merchant: 'M-ONE');
        $attempt = $this->anAttempt();
        app(MerchantAccounts::class)->switch(account: $account, on: false);

        $opened = $this->accounts()->ofAttempt($attempt);

        self::assertSame([$account->id, 'M-ONE', 'a-made-up-key'], [$opened->id, $opened->externalMerchant, $opened->secret(FakeConnector::SECRET)]);
        self::assertStringNotContainsString('a-made-up-key', print_r($opened->__debugInfo(), true));

        PaymentGatewayAccount::query()->whereKey($account->id)->update(['external_merchant' => 'M-ANOTHER']);
        self::assertNull($this->accounts()->ofAttempt($attempt), 'Another merchant under the same number is another account.');
        self::assertNull($this->accounts()->ofRecord(999));
    }

    public function test_an_account_that_lacks_a_key_is_not_opened_and_nothing_is_sent_through_it(): void
    {
        $account = $this->aShopThatCollects();
        $attempt = $this->anAttempt();
        $this->connectors(new FakeConnector(
            described: ['fields' => [new CredentialField(name: 'hmac', words: 'hmac')]],
            provider: $this->fake->provider,
        ));

        self::assertNull($this->accounts()->ofRecord($account->id));
        $answered = app(AsksTheProvider::class)->start(attemptId: $attempt->id, returnTo: 'https://shop.example.invalid', notifyAt: '');
        self::assertSame([PaymentState::CREATED, 0], [$answered->state, $this->fake->provider->timesCalled('start')]);
    }

    public function test_an_account_is_opened_by_the_word_of_its_own_address_and_for_its_own_gateway(): void
    {
        $account = $this->aShopThatCollects();

        self::assertSame($account->id, $this->accounts()->ofNotificationToken(FakeConnector::KEY, $account->webhook_path_token)->id);
        self::assertNull($this->accounts()->ofNotificationToken('ziina', $account->webhook_path_token));
        self::assertNull($this->accounts()->ofNotificationToken(FakeConnector::KEY, strrev($account->webhook_path_token)));
    }

    public function test_an_attempt_is_found_by_its_reference_and_two_of_one_reference_are_no_answer(): void
    {
        $this->aShopThatCollects(merchant: 'M-ONE');
        $this->fake->provider->numbersPerMerchant = true;
        $one = $this->paid($this->anAttempt());
        $other = PaymentAttempt::query()->findOrFail($one->id)->replicate()->forceFill([
            'id' => (string) str()->uuid(), 'payment_request_id' => (string) str()->uuid(), 'external_merchant' => 'M-TWO', 'reference_scope' => 'M-TWO',
        ]);
        $other->save();
        $finds = app(FindsAttempts::class);

        self::assertSame($one->id, $finds->ofId($one->id)->id);
        self::assertNull($finds->ofId('nobody'));
        self::assertSame($one->id, $finds->ofReference(FakeConnector::KEY, 'test', 'M-ONE', $one->providerReference)->id);
        self::assertNull($finds->ofReference(FakeConnector::KEY, 'test', null, $one->providerReference));
        self::assertNull($finds->ofReference(FakeConnector::KEY, 'live', 'M-ONE', $one->providerReference));
        self::assertNull($finds->ofReference(FakeConnector::KEY, 'test', 'M-ONE', ''));
    }

    public function test_a_refund_is_asked_for_once_read_and_heard_of(): void
    {
        $this->aShopThatCollects();
        $paid = $this->paid($this->anAttempt());
        $this->fake->provider->refundsAre = RefundState::WAITING;
        $money = app(GivesBack::class);

        $asked = $money->askRefund(attempt: $paid, amount: '40', idempotencyKey: 'one', reason: 'broken');
        $money->askRefund(attempt: $paid, amount: '40', idempotencyKey: 'one', reason: 'broken');

        self::assertSame([RefundState::WAITING, '60'], [$asked->state, $money->leftOf($paid)]);
        self::assertSame(1, $this->fake->provider->timesCalled('refund'));
        self::assertEquals([$asked], $money->refundsOf($paid));

        $another = $money->hearRefund(attempt: $paid, answer: new RefundAnswer(state: RefundState::GIVEN_BACK, units: 4100, currency: 'AED'), idempotencyKey: 'one');
        self::assertSame(RefundState::UNKNOWN, $another->state, 'Another amount is no answer to this one.');
        $heard = $money->hearRefund(attempt: $paid, answer: new RefundAnswer(state: RefundState::GIVEN_BACK, units: 4000, currency: 'AED'), idempotencyKey: 'one');
        self::assertSame(RefundState::GIVEN_BACK, $heard->state);
        self::assertNull($money->hearRefund(attempt: $paid, answer: new RefundAnswer(state: RefundState::GIVEN_BACK), idempotencyKey: 'nobody asked'));
        $this->expectException(DomainException::class);
        $money->askRefund(attempt: $paid, amount: '60.01', idempotencyKey: 'two');
    }

    public function test_money_that_came_and_money_that_went_back_are_told_once_each_also_what_was_collected_twice(): void
    {
        $listener = $this->aListener();
        $shop = $this->aShopThatCollects();
        $order = $this->anOrderOf('AE', $shop->legal_entity_id);
        $first = $this->anAttempt(order: $order);
        $second = $this->anAttempt(order: $order);
        $paid = $this->paid($first);
        app(AsksTheProvider::class)->read($paid->id);
        PaymentAttempt::query()->whereKey($second->id)->update(['state' => PaymentState::WAITING]);
        $this->fake->provider->make(['our_reference' => $second->id, 'merchant' => $shop->external_merchant, 'environment' => 'test', 'units' => 10000, 'currency' => 'AED']);
        $this->fake->provider->collect($second->id);
        app(AsksTheProvider::class)->read($second->id);
        app(GivesBack::class)->askRefund(attempt: $paid, amount: '25', idempotencyKey: 'one');

        self::assertSame([
            ['collected', $first->id, null],
            ['collected', $second->id, AttemptRaised::COLLECTED_TWICE->value],
            ['given_back', $first->id, 'given_back 25 AED'],
        ], $listener->heard);
    }

    public function test_a_listener_that_fails_loses_its_own_writing_and_not_the_money(): void
    {
        $listener = $this->aListener();
        $listener->fails = true;
        $this->aShopThatCollects();

        $paid = $this->paid($this->anAttempt());

        self::assertSame(PaymentState::COLLECTED, $paid->state);
        self::assertSame(0, DB::table('business_settings')->where('type', 'written_by_a_listener')->count());
    }

    private function aListener(): object
    {
        $listener = new class () implements HearsOfMoney {
            /** @var list<array{string, string, ?string}> */
            public array $heard = [];

            public bool $fails = false;

            public function collected(Attempt $attempt, string $collectedOn): void
            {
                $this->heard[] = ['collected', $attempt->id, $attempt->raised];
                if ($this->fails) {
                    DB::table('business_settings')->insert(['type' => 'written_by_a_listener', 'value' => '1']);

                    throw new RuntimeException('The books are closed.');
                }
            }

            public function givenBack(Attempt $attempt, RefundAnswer $answer, string $amount, string $currency, string $on): void
            {
                $this->heard[] = ['given_back', $attempt->id, "{$answer->state->value} $amount $currency"];
            }
        };
        $this->app->instance($listener::class, $listener);
        $this->app->tag([$listener::class], 'payments.hears_money');
        $this->connectors($this->fake);

        return $listener;
    }

    private function paid(Attempt $attempt): Attempt
    {
        $provider = app(AsksTheProvider::class);
        $provider->start(attemptId: $attempt->id, returnTo: 'https://shop.example.invalid', notifyAt: '');
        $this->fake->provider->collect($attempt->id);

        return $provider->read($attempt->id);
    }

    private function accounts(): OpensAccounts
    {
        return app(OpensAccounts::class);
    }
}
