<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentAccountAssignment;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Routing\GatewayStops;
use App\Services\Payments\Engine\StartsAPayment;
use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Wallet\OrderDuePayingHost;

/** The due of an order and the top-up of a wallet through their own code, and the words of a refusal on the website and in the apps. */
final class WhatACustomerIsToldWhenAPaymentDoesNotStartTest extends PaymentEngineTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['gcc.storefronts.currency.enabled' => true]);
    }

    public function test_the_due_of_an_order_is_started_through_the_chosen_account_and_a_refusal_has_a_name(): void
    {
        $account = $this->aShopThatCollects();
        $order = $this->anOrderOf('AE', (int) $account->legal_entity_id);
        $this->owes(order: $order, amount: 25);

        $answer = $this->dueOf($order);
        self::assertTrue($answer['status'], $answer['message'] ?? '');
        $attempt = PaymentAttempt::query()->sole();
        self::assertSame([$account->id, $order, route(StartsAPayment::START, ['attempt' => $attempt->id])], [$attempt->account_id, $attempt->order_id, $answer['redirect_link']]);

        PaymentAccountAssignment::query()->update(['channels' => json_encode(['ios'])]);
        $answer = $this->dueOf($order);
        self::assertSame(
            [false, null, PaymentWayNotOfferedException::CODE],
            [$answer['status'], $answer['redirect_link'], $answer['refusal']],
            'Without a name the app is answered 401, and signs its customer out.',
        );
        self::assertSame(1, PaymentAttempt::query()->count());
    }

    public function test_a_due_that_may_have_been_paid_is_not_asked_for_again(): void
    {
        $account = $this->aShopThatCollects();
        $order = $this->anOrderOf('AE', (int) $account->legal_entity_id);
        $this->owes(order: $order, amount: 25);
        $this->dueOf($order);
        $this->fake->provider->losesTheNextAnswer = true;
        app(AsksTheProvider::class)->start(attemptId: PaymentAttempt::query()->sole()->id, returnTo: 'https://shop.test', notifyAt: '');
        $this->fake->provider->isDown = true;

        $answer = $this->dueOf($order);

        self::assertSame([false, PaymentIsStillDecidedException::CODE], [$answer['status'], $answer['refusal']]);
        self::assertSame(1, DB::table('payment_requests')->count());
    }

    public function test_a_wallet_is_topped_up_through_the_chosen_account_and_a_refusal_is_told(): void
    {
        $account = $this->aShopThatCollects('SA', 'SAR');

        $this->topUp()->assertRedirect(route(StartsAPayment::START, ['attempt' => PaymentAttempt::query()->sole()->id]));
        self::assertSame($account->id, PaymentAttempt::query()->sole()->account_id);

        PaymentAccountAssignment::query()->update(['channels' => json_encode(['ios'])]);
        $this->topUp(['payment_request_from' => 'web'])->assertRedirect()->assertSessionHas('error');
        self::assertSame(1, PaymentAttempt::query()->count());
    }

    public function test_a_refusal_goes_back_to_the_page_with_words_and_to_an_app_with_a_code(): void
    {
        foreach ([[new PaymentWayNotOfferedException(gateway: FakeConnector::KEY, reason: null), 422], [new PaymentIsStillDecidedException(attemptId: 'x', isTaken: false), 409]] as [$refusal, $status]) {
            self::assertInstanceOf(RedirectResponse::class, $refusal->render(Request::create('/customer/payment')));
            self::assertSame($refusal->getMessage(), session('error'));
            foreach ([Request::create('/api/v1/add-to-fund'), Request::create('/customer/payment', 'POST', ['payment_request_from' => 'app'])] as $ofAnApp) {
                $answer = $refusal->render($ofAnApp);
                self::assertInstanceOf(JsonResponse::class, $answer);
                self::assertSame([$status, ['code' => $refusal::CODE, 'message' => $refusal->getMessage()]], [$answer->getStatusCode(), $answer->getData(true)]);
            }
        }
    }

    public function test_a_page_that_was_open_sends_nobody_on_once_its_gateway_was_stopped_or_another_page_was_sent(): void
    {
        $this->aShopThatCollects();
        $order = $this->anOrderOf('AE', null);
        [$first, $second, $third] = [$this->anAttempt(order: $order), $this->anAttempt(order: $order), $this->anAttempt()];
        $this->fake->provider->losesTheNextAnswer = true;
        $start = static fn (string $attempt): string => app(AsksTheProvider::class)->start(attemptId: $attempt, returnTo: 'https://shop.test', notifyAt: '')->id;

        $start($first->id);
        self::assertSame($first->id, $start($second->id), 'The customer is shown what became of the one that was sent.');
        app(GatewayStops::class)->stop(gateway: FakeConnector::KEY, reason: 'It declines everything', by: 1);
        $start($third->id);

        self::assertSame(1, $this->fake->provider->timesCalled('start'));
        self::assertNull(app(PaymentAttempts::class)->ofPayment($third->paymentRequestId)->providerReference);
    }

    private function owes(int $order, float $amount): void
    {
        Schema::hasColumn('orders', 'edit_due_amount') || Schema::table('orders', static fn (Blueprint $table) => $table->decimal('edit_due_amount', 40, 20)->default(0));
        DB::table('orders')->where('id', $order)->update(['edit_due_amount' => $amount]);
    }

    /** @return array<string, mixed> */
    private function dueOf(int $order): array
    {
        $customer = ['id' => 1, 'f_name' => 'Noura', 'l_name' => 'Customer', 'email' => 'noura@example.test', 'phone' => '0500000000'];

        return $this->inStorefront('AE', static fn (): array => (new OrderDuePayingHost())->payEditOrderDueByDigitalPayment(
            request: new Request(['payment_method' => FakeConnector::KEY, 'payment_platform' => 'web']),
            order: (array) DB::table('orders')->where('id', $order)->first(),
            customer: $customer,
        ));
    }

    /** @param array<string, mixed> $instead */
    private function topUp(array $instead = []): TestResponse
    {
        Schema::hasTable('storages') || Schema::create('storages', static function (Blueprint $table): void {
            $table->id();
            $table->string('data_type');
            $table->unsignedBigInteger('data_id');
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });
        $customer = User::query()->find(DB::table('users')->value('id') ?? $this->aCustomer());
        $this->walletIs(on: true);
        foreach (['add_funds_to_wallet' => '1', 'maximum_add_fund_amount' => '100000'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();

        return $this->inStorefront('SA', fn (): TestResponse => $this->withoutMiddleware()->actingAs($customer, 'customer')->post(
            route('customer.add-fund-request'),
            ['amount' => 50, 'payment_method' => FakeConnector::KEY, 'payment_platform' => 'web', ...$instead],
        ));
    }
}
