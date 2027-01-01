<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\Doors\StartAtTheDoor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsApiConfigWorld;

class TheAppIsToldWhatIsDecidedTest extends DoorsTestCase
{
    use BuildsApiConfigWorld;

    private const ASK = '/api/v1/payment-options';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPaymentRequestsTable();
    }

    public function test_an_answer_says_the_ways_in_their_order_with_the_default_and_nothing_private(): void
    {
        $this->engine->offers(self::NOWHERE, self::ITS_GATEWAY)->offers(self::NOWHERE, 'stripe', isDefault: true)->decidesOf(self::NOWHERE, 'cash');
        $this->theEngineIsThere();

        $answer = $this->ask(self::NOWHERE)->assertOk();

        $this->assertSame([self::ITS_GATEWAY, 'stripe'], array_column($answer->json('methods'), 'key_name'));
        $this->assertSame([false, true], array_column($answer->json('methods'), 'is_default'));
        $this->assertSame([self::ITS_GATEWAY, 'stripe', 'wallet', 'offline_payment'], $answer->json('in_order'), 'cash is known to the engine and left out');
        $this->assertSame([self::NOWHERE, self::ITS_MONEY], [$answer->json('market'), $answer->json('currency')]);
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
        foreach ([MadeUpEngine::THE_OWNERS_ACCOUNT, 4321, 'a rule nobody', 'XTS', 'account', 'settlement', 'because'] as $private) {
            $this->assertStringNotContainsString((string) $private, $answer->getContent());
        }
    }

    public function test_an_empty_list_is_told_apart_from_a_market_that_is_not_asked(): void
    {
        $this->engine->offers('EG', 'stripe')->stopsOffering('EG');
        $this->theEngineIsThere();

        $this->assertSame([], $this->ask('EG')->assertOk()->json('methods'));
        $this->assertNull($this->ask('AE')->assertOk()->json('methods'));
    }

    /** @return array<string, array{?string, list<PaymentChannel>}> */
    public static function platforms(): array
    {
        return [
            'an android phone' => ['android', [PaymentChannel::ANDROID]],
            'an iphone' => ['ios', [PaymentChannel::IOS]],
            'an app that does not say' => [null, [PaymentChannel::ANDROID, PaymentChannel::IOS]],
        ];
    }

    /** @param list<PaymentChannel> $channels */
    #[DataProvider('platforms')]
    public function test_the_phone_in_hand_is_what_is_asked_for(?string $platform, array $channels): void
    {
        $this->engine->offers('EG', 'stripe');
        $this->theEngineIsThere();

        $this->ask('EG', with: $platform === null ? [] : ['X-Platform' => $platform])->assertOk();

        $this->assertSame($channels, array_map(static fn ($context) => $context->channel, $this->engine->asked));
        $this->assertNotEmpty($this->engine->asked[0]->goods);
        $this->assertNull($this->engine->asked[0]->site, 'an app stands in no domain');
    }

    public function test_the_payment_of_a_customer_is_told_to_them_alone(): void
    {
        $this->engine->offers('EG', 'stripe');
        $this->theEngineIsThere();
        $customer = $this->shopper();
        $payment = $this->paymentOf((int) $customer->id);
        $this->engine->holds($payment->id, PaymentState::UNKNOWN);

        $this->assertSame($payment->id, $this->ask('EG')->json('open_payment.payment_id'));
        $this->getJson(self::ASK . '/payment/' . $payment->id, ['X-Storefront' => 'SY'])->assertOk()->assertJsonPath('state', 'waiting');

        $this->asCustomer($this->makeCustomer(['email' => 'another@shop.test', 'phone' => '+966500000077']));
        $this->assertNull($this->ask('EG', isSignedIn: true)->json('open_payment'));
        $this->getJson(self::ASK . '/payment/' . $payment->id)->assertNotFound();
    }

    public function test_a_start_with_an_old_choice_is_refused_with_what_there_is_now(): void
    {
        $this->engine->offers('EG', self::ITS_GATEWAY);
        $this->theEngineIsThere();

        $answer = $this->start('EG', 'stripe')->assertForbidden();

        $this->assertSame('payment_way_not_offered', $answer->json('errors.0.code'));
        $this->assertSame([self::ITS_GATEWAY], array_column($answer->json('methods_available_now'), 'key_name'));
        $this->assertSame(0, PaymentRequest::query()->count());

        $this->start('EG', self::ITS_GATEWAY, [StartAtTheDoor::SEEN => 'EG:EGP:0.01'])->assertForbidden()->assertJsonPath('errors.0.code', 'payment-changed');
    }

    public function test_the_config_says_where_to_ask_only_where_it_is_asked(): void
    {
        Schema::drop('addon_settings');
        $this->addWhatTheConfigAnswerReads();
        $this->engine->offers('EG', self::ITS_GATEWAY);
        $this->theEngineIsThere();

        $this->shopIn('EG', '/api/v1/config');
        $governed = $this->getJson('/api/v1/config', ['X-Storefront' => 'EG'])->assertOk();
        $this->assertSame([self::ITS_GATEWAY], array_column($governed->json('storefront_payment_methods'), 'key_name'));
        $this->assertSame([self::ITS_GATEWAY], array_column($governed->json('payment_methods'), 'key_name'), 'an installed app that reads the old key');
        $this->assertStringContainsString(self::ASK, (string) $governed->json('payment_options.url'));

        $this->assertArrayNotHasKey('payment_options', $this->getJson('/api/v1/config', ['X-Storefront' => 'AE'])->assertOk()->json());
    }

    /** @param array<string, string> $with */
    private function ask(string $market, array $with = [], bool $isSignedIn = false): TestResponse
    {
        if (!$isSignedIn) {
            $this->shopper();
        }
        $this->shopIn($market, self::ASK);
        $this->app->forgetScopedInstances();

        return $this->getJson(self::ASK . '?for=basket', ['X-Storefront' => $market] + $with);
    }

    /** @param array<string, string> $with */
    private function start(string $market, string $gateway, array $with = []): TestResponse
    {
        $customer = $this->shopper();
        $address = $this->makeLegacyAddress((int) $customer->id);
        $this->shopIn($market, '/api/v1/digital-payment');
        DB::table('cart_shippings')->updateOrInsert(['cart_group_id' => 'group-' . $customer->id . 'c'], ['shipping_method_id' => 1, 'shipping_cost' => 0]);
        $this->app->forgetScopedInstances();

        return $this->postJson('/api/v1/digital-payment', [
            'payment_method' => $gateway, 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0,
            'address_id' => $address->id, 'billing_address_id' => $address->id,
        ] + $with, ['X-Storefront' => $market]);
    }

    private ?User $customer = null;

    private function shopper(): User
    {
        if ($this->customer === null) {
            $this->customer = $this->makeCustomer();
            $this->aCartReadyToPay((int) $this->customer->id);
        }
        $this->asCustomer($this->customer);

        return $this->customer;
    }

    private function paymentOf(int $customerId): PaymentRequest
    {
        DB::table('payment_requests')->insert([
            'id' => '11111111-1111-4111-8111-111111111111', 'payer_id' => (string) $customerId, 'payment_amount' => 250, 'currency_code' => 'EGP', 'payment_method' => 'stripe',
            'attribute' => 'order', 'attribute_id' => '1', 'is_paid' => 0, 'additional_data' => json_encode(['is_guest' => 0, 'storefront_country' => 'EG']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return PaymentRequest::query()->sole();
    }
}
