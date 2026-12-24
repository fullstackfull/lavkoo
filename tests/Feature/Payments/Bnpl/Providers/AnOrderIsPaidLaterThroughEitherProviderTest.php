<?php

namespace Tests\Feature\Payments\Bnpl\Providers;

use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\ThreeDecimalGateways;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAPayLaterCheckout;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;

/**
 * One Kuwaiti order from the basket to the refund, through the adapter the application ships for Tabby and through the one it ships for Tamara
 * (D2-09, all three criteria): the same platform, the same figures, and two providers whose words for them have nothing in common.
 *
 * Each provider here keeps a book of the one payment it is asked about and answers from it in the shape its documentation gives. What it does with a
 * request is not proved by that and cannot be: it is seen in its own sandbox, with a company's own test account.
 */
class AnOrderIsPaidLaterThroughEitherProviderTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;
    use BuildsAuditLogTable;
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;

    private const SECRETS = [
        'tabby' => ['secret_key' => 'sk_test_of-kuwait', 'merchant_id' => 'lavkoo_kw', 'webhook_secret' => 'said-between-us'],
        'tamara' => ['api_key' => 'token-of-kuwait', 'webhook_secret' => 'said-between-us'],
    ];

    /** @var array{name: ?string, promised: ?float, currency: ?string, says: string, captures: array<string, float>, refunds: array<string, float>} */
    private array $book = ['name' => null, 'promised' => null, 'currency' => null, 'says' => 'open', 'captures' => [], 'refunds' => []];

    /** The next answer to a request that moves money is lost on the way back: it was done, and nobody here was told. */
    private bool $losesTheNextAnswer = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterCheckout();
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_methods')->insert(['creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Courier', 'cost' => 25, 'status' => 1]);
        $this->createInvoicePageTables();
        $this->createOrderScreenTables();
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
        $this->buildAuditLogTable();
    }

    /** @return array<string, array{string}> */
    public static function providers(): array
    {
        return ['Tabby' => [TabbyProvider::GATEWAY], 'Tamara' => [TamaraProvider::GATEWAY]];
    }

    // ---- the two providers -------------------------------------------------------------------------------------------------------

    /** The shop's Kuwaiti company has an account with this provider, and what speaks to it is what the application binds. */
    private function theCompanyHasAnAccountWith(string $gateway): void
    {
        app()->forgetInstance("bnpl.provider.{$gateway}");
        $account = $this->provider->gateway() === $gateway
            ? app(GatewayAccountRegistry::class)->forStorefront(country: 'KW', gateway: $gateway, environment: 'test')
            : $this->anAccountWithTheProvider('KW', $gateway);
        app(GatewayAccountSecrets::class)->put(account: $account, secrets: self::SECRETS[$gateway]);
        app(GatewayAccountRegistry::class)->flush();
        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '10.000', maximum: '500.000', gateway: $gateway);
        config([ThreeDecimalGateways::SETTING => [$gateway]]);

        Http::preventStrayRequests();
        Http::fake(fn (OutgoingRequest $request) => match ($gateway) {
            TabbyProvider::GATEWAY => $this->tabbyAnswers($request),
            TamaraProvider::GATEWAY => $this->tamaraAnswers($request),
        });
    }

    private function tabbyAnswers(OutgoingRequest $request): PromiseInterface
    {
        $this->assertSame('Bearer sk_test_of-kuwait', $request->header('Authorization')[0]);

        switch ($request->method() . ' ' . Str::after($request->url(), 'https://api.tabby.ai/api/v2/')) {
            case 'POST checkout':
                $payment = $request['payment'];
                $this->book = ['name' => $payment['order']['reference_id'], 'promised' => (float) $payment['amount'], 'currency' => $payment['currency']] + $this->book;

                return Http::response([
                    'id' => 'ses-1', 'status' => 'created', 'payment' => $this->asTabbyWritesIt(),
                    'configuration' => ['available_products' => ['installments' => [['web_url' => self::THE_PROVIDERS_PAGE]]]],
                ]);
            case 'GET payments/pay-1':
                return Http::response($this->asTabbyWritesIt());
            case 'POST payments/pay-1/captures':
                return $this->written('captures', $request['reference_id'], (float) $request['amount'], fn (): array => $this->asTabbyWritesIt());
            case 'POST payments/pay-1/refunds':
                return $this->written('refunds', $request['reference_id'], (float) $request['amount'], fn (): array => $this->asTabbyWritesIt());
        }

        return Http::response(['error' => "nobody asked for {$request->url()}"], 404);
    }

    /** @return array<string, mixed> */
    private function asTabbyWritesIt(): array
    {
        $movements = fn (array $movements): array => array_map(
            static fn (string $key, float $amount): array => ['id' => "mov-{$key}", 'amount' => number_format($amount, 3, '.', ''), 'reference_id' => $key],
            array_keys($movements),
            $movements,
        );

        return [
            'id' => 'pay-1',
            'amount' => number_format((float) $this->book['promised'], 3, '.', ''),
            'currency' => $this->book['currency'],
            'status' => match (true) {
                $this->book['says'] === 'open' => 'CREATED',
                array_sum($this->book['captures']) >= $this->book['promised'] => 'CLOSED',
                default => 'AUTHORIZED',
            },
            'order' => ['reference_id' => $this->book['name']],
            'captures' => $movements($this->book['captures']),
            'refunds' => $movements($this->book['refunds']),
        ];
    }

    private function tamaraAnswers(OutgoingRequest $request): PromiseInterface
    {
        $this->assertSame('Bearer token-of-kuwait', $request->header('Authorization')[0]);

        switch ($request->method() . ' ' . Str::after($request->url(), 'https://api-sandbox.tamara.co/')) {
            case 'POST checkout':
                $total = $request['total_amount'];
                $this->book = ['name' => $request['order_reference_id'], 'promised' => $total['amount'], 'currency' => $total['currency']] + $this->book;

                return Http::response(['order_id' => 'pay-1', 'checkout_id' => 'visit-1', 'checkout_url' => self::THE_PROVIDERS_PAGE, 'status' => 'new']);
            case 'GET merchants/orders/pay-1':
                return Http::response($this->asTamaraWritesIt());
            case 'POST orders/pay-1/authorise':
                $this->book['says'] = 'accepted';

                return Http::response(['order_id' => 'pay-1', 'status' => 'authorised', 'order_expiry_time' => now()->addDays(180)->toIso8601ZuluString()]);
            case 'POST payments/capture':
                // It is handed no key of the shop's, so asked twice it takes the money twice.
                $number = count($this->book['captures']) + 1;

                return $this->written('captures', "cap-{$number}", $request['total_amount']['amount'], static fn (): array => ['capture_id' => "cap-{$number}", 'order_id' => 'pay-1']);
            case 'POST payments/simplified-refund/pay-1':
                $key = $request['merchant_refund_id'];

                return $this->written('refunds', $key, $request['total_amount']['amount'], static fn (): array => ['refund_id' => "ref-{$key}", 'order_id' => 'pay-1']);
        }

        return Http::response(['message' => "nobody asked for {$request->url()}"], 404);
    }

    /** @return array<string, mixed> */
    private function asTamaraWritesIt(): array
    {
        $money = fn (float $amount): array => ['amount' => $amount, 'currency' => $this->book['currency']];
        $taken = array_sum($this->book['captures']);

        return [
            'order_id' => 'pay-1',
            'order_reference_id' => $this->book['name'],
            'status' => match (true) {
                $this->book['says'] === 'open' => 'new',
                $this->book['says'] === 'promised' => 'approved',
                $this->book['refunds'] !== [] => 'partially_refunded',
                $taken >= $this->book['promised'] => 'fully_captured',
                $taken > 0 => 'partially_captured',
                default => 'authorised',
            },
            'total_amount' => $money((float) $this->book['promised']),
            'captured_amount' => $money($taken),
            'canceled_amount' => $money(0),
            'transactions' => [
                'captures' => array_map(static fn (string $id, float $amount): array => ['capture_id' => $id, 'total_amount' => $money($amount)], array_keys($this->book['captures']), $this->book['captures']),
                'refunds' => array_map(static fn (string $id, float $amount): array => ['refund_id' => "ref-{$id}", 'total_amount' => $money($amount)], array_keys($this->book['refunds']), $this->book['refunds']),
            ],
        ];
    }

    /** One movement goes into the provider's book, once for a key, and is answered unless the answer is lost. */
    private function written(string $list, string $key, float $amount, callable $answer): PromiseInterface
    {
        $this->book[$list][$key] ??= $amount;
        if ($this->losesTheNextAnswer) {
            $this->losesTheNextAnswer = false;

            return Http::response('', 504);
        }

        return Http::response($answer());
    }

    /** The provider writes to the shop, in its own words and with its own proof of who it is. */
    private function theProviderNotifies(string $gateway, string $secret = 'said-between-us'): TestResponse
    {
        $part = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $signed = $part('{"alg":"HS256","typ":"JWT"}') . '.' . $part(json_encode(['iss' => 'Tamara', 'exp' => now()->getTimestamp() + 300]));

        return $gateway === TabbyProvider::GATEWAY
            ? $this->postJson('/api/payments/bnpl/tabby/notification', $this->asTabbyWritesIt(), [TabbyProvider::NOTIFICATION_HEADER => $secret])
            : $this->postJson('/api/payments/bnpl/tamara/notification', ['order_id' => 'pay-1', 'order_reference_id' => $this->book['name'], 'event_type' => 'order_approved'], [
                'Authorization' => "Bearer {$signed}." . $part(hash_hmac('sha256', $signed, $secret, true)),
            ]);
    }

    // ---- the shop ----------------------------------------------------------------------------------------------------------------

    /** The customer starts paying in the app and is sent to the provider's page. */
    private function aCustomerGoesToTheProvider(string $gateway): BnplPaymentAttempt
    {
        $this->theCompanyHasAnAccountWith($gateway);
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $address = $this->makeLegacyAddress($customer->id);
        $payment = $this->thePaymentOf($this->startInTheApp($customer, overrides: ['payment_method' => $gateway, 'address_id' => $address->id])->assertOk());
        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        return $this->theLastAttempt();
    }

    private function aPromisedOrder(string $gateway): BnplPaymentAttempt
    {
        $attempt = $this->aCustomerGoesToTheProvider($gateway);
        $this->book['says'] = 'promised';
        $this->theProviderNotifies($gateway)->assertOk();
        $this->assertSame(['authorised', 1], [$attempt->refresh()->status, $this->ordersPlaced()]);
        $this->openTheAdminPanel();

        return $attempt;
    }

    private function theOperatorAsks(string $operation, string $amount): void
    {
        $order = DB::table('orders')->sole()->id;
        $this->post("/admin/orders/pay-later/{$order}/{$operation}", ['request_key' => (string) Str::uuid(), 'amount' => $amount])->assertRedirect();
    }

    /** @return list<array{string, string, string, bool}> every movement on record, and whether the provider's name for it is on record too */
    private function whatIsOnRecord(): array
    {
        return BnplAttemptOperation::query()->orderBy('id')->get()
            ->map(static fn (BnplAttemptOperation $row): array => [$row->operation, $row->amount, $row->state, $row->provider_reference !== null])
            ->all();
    }

    // ---- what happens ------------------------------------------------------------------------------------------------------------

    #[DataProvider('providers')]
    public function test_an_order_is_promised_placed_taken_in_two_parts_and_partly_given_back(string $gateway): void
    {
        $attempt = $this->aCustomerGoesToTheProvider($gateway);
        $this->assertSame([$attempt->external_identifier, 55.0, 'KWD'], [$this->book['name'], $this->book['promised'], $this->book['currency']], 'the goods and their delivery');

        $this->comeBackFrom($attempt);
        $this->assertSame(0, $this->ordersPlaced(), 'the customer came back without a yes');
        $this->book['says'] = 'promised';
        $this->theProviderNotifies($gateway, secret: 'of-somebody-else')->assertUnauthorized();
        $this->assertSame(0, $this->ordersPlaced(), 'and somebody else said that there was one');

        $this->theProviderNotifies($gateway)->assertOk();
        $this->theProviderNotifies($gateway)->assertOk();
        $order = DB::table('orders')->sole();
        $this->assertSame([$gateway, 'pay-1', 'paid', 'KWD', 55.0], [
            $order->payment_method, $order->transaction_ref, $order->payment_status, $order->currency_code, round((float) $order->order_amount, 3),
        ]);

        $this->openTheAdminPanel();
        $this->theOperatorAsks('capture', '30.000');
        $this->theOperatorAsks('capture', '25.000');
        $this->theOperatorAsks('refund', '12.345');

        $this->assertSame([[30.0, 25.0], [12.345]], [array_values($this->book['captures']), array_values($this->book['refunds'])], 'the provider\'s book');
        $this->assertSame([['capture', '30.000', 'succeeded', true], ['capture', '25.000', 'succeeded', true], ['refund', '12.345', 'succeeded', true]], $this->whatIsOnRecord(), 'and the shop\'s');
        $this->assertSame(['captured', '55.000', '12.345'], array_values($attempt->refresh()->only(['status', 'captured_amount', 'refunded_amount'])));
    }

    /** A dinar has a thousand fils, and one of them is enough. */
    #[DataProvider('providers')]
    public function test_a_promise_of_another_amount_places_no_order(string $gateway): void
    {
        $attempt = $this->aCustomerGoesToTheProvider($gateway);
        $this->book = ['promised' => 54.999, 'says' => 'promised'] + $this->book;

        $this->theProviderNotifies($gateway)->assertOk();

        $this->assertSame(['mismatch', 0], [$attempt->refresh()->status, $this->ordersPlaced()]);
    }

    /** @return array<string, array{string, string}> */
    public static function movementsOfEither(): array
    {
        return [
            'a capture of Tabby' => ['tabby', 'capture'], 'a refund of Tabby' => ['tabby', 'refund'],
            'a capture of Tamara' => ['tamara', 'capture'], 'a refund of Tamara' => ['tamara', 'refund'],
        ];
    }

    /** The money moved and the answer never came. Nobody asks for it a second time: the sweep asks what became of it. */
    #[DataProvider('movementsOfEither')]
    public function test_a_movement_whose_answer_was_lost_is_found_and_not_asked_for_again(string $gateway, string $operation): void
    {
        $attempt = $this->aPromisedOrder($gateway);
        if ($operation === 'refund') {
            $this->theOperatorAsks('capture', '55.000');
        }
        $this->losesTheNextAnswer = true;
        $this->theOperatorAsks($operation, '20.000');
        $this->theOperatorAsks($operation, '20.000');
        $before = $this->whatIsOnRecord();
        $this->assertContains([$operation, '20.000', 'requested', false], $before);

        $this->travel(20)->minutes();
        $this->artisan('payments:reconcile-bnpl')->assertSuccessful();

        $movements = array_values(array_filter($this->whatIsOnRecord(), static fn (array $row): bool => $row[0] === $operation));
        $this->assertSame(array_fill(0, count($movements), [$operation, '20.000', 'succeeded', true]), $movements);
        $this->assertCount(count($movements), $this->book["{$operation}s"], 'as often in the provider\'s book as in the shop\'s');
        $this->assertSame(round(20.0 * count($movements), 3), (float) $attempt->refresh()->getRawOriginal($operation === 'refund' ? 'refunded_amount' : 'captured_amount'));
    }

    /** Either provider may take the rest by itself some weeks later, and what it took can be given back. */
    #[DataProvider('providers')]
    public function test_what_the_provider_took_by_itself_is_on_record_and_can_be_given_back(string $gateway): void
    {
        $attempt = $this->aPromisedOrder($gateway);
        $this->theOperatorAsks('capture', '30.000');
        $this->book['captures']['taken by the provider'] = 25.0;

        $this->travel(25)->hours();
        $this->artisan('payments:reconcile-bnpl')->assertSuccessful();
        $this->assertSame(['captured', '55.000'], array_values($attempt->refresh()->only(['status', 'captured_amount'])));

        $this->theOperatorAsks('refund', '55.000');
        $this->assertSame([['capture', '30.000'], ['capture', '25.000'], ['refund', '55.000']], array_map(static fn (array $row): array => [$row[0], $row[1]], $this->whatIsOnRecord()));
        $this->assertSame([55.0], array_values($this->book['refunds']));
    }
}
