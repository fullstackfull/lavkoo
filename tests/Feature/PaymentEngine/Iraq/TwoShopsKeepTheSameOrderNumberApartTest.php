<?php

namespace Tests\Feature\PaymentEngine\Iraq;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Iraq\AsiaPay\AsiaPayConnector;
use App\Services\Payments\Iraq\AsiaPay\AsiaPayReference;
use App\Services\Payments\Iraq\FastPay\FastPayConnector;
use App\Services\Payments\Iraq\FastPay\FastPayOrder;
use App\Services\Payments\Iraq\Fib\FibConnector;
use App\Services\Payments\Iraq\QiCard\QiCardConnector;
use App\Services\Payments\Iraq\Wayl\WaylConnector;
use App\Services\Payments\Iraq\ZainCash\ZainCashConnector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\SimulatedAsiaPay;
use Tests\Support\Payments\SimulatedFastPay;
use Tests\Support\Payments\SimulatedFib;
use Tests\Support\Payments\SimulatedQiCard;
use Tests\Support\Payments\SimulatedWayl;
use Tests\Support\Payments\SimulatedZainCash;

/**
 * Two shops, each with its own database, encryption key and merchant, collect for an order of the same number through the same provider. They are two
 * installations of one code, as Lavkoo and the shop of Iraq are. The provider is a simulator: nothing here was asked of a real one.
 */
class TwoShopsKeepTheSameOrderNumberApartTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;

    private const NOTICES = '2027_08_03_100000_create_payment_notices_table.php';

    private const ONE = 'one_shop';

    private const OTHER = 'other_shop';

    private const MERCHANTS = [self::ONE => 'merchant-1', self::OTHER => 'merchant-2'];

    private SimulatedQiCard|SimulatedZainCash|SimulatedFastPay|SimulatedFib|SimulatedAsiaPay|SimulatedWayl $provider;

    private string $gateway;

    private string $databaseOfTheTest;

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->databaseOfTheTest);
        parent::tearDown();
    }

    /** @return array<string, array{string, class-string}> */
    public static function theSix(): array
    {
        return [
            'Qi Card' => [QiCardConnector::class, SimulatedQiCard::class],
            'ZainCash' => [ZainCashConnector::class, SimulatedZainCash::class],
            'FastPay' => [FastPayConnector::class, SimulatedFastPay::class],
            'FIB' => [FibConnector::class, SimulatedFib::class],
            'AsiaPay' => [AsiaPayConnector::class, SimulatedAsiaPay::class],
            'Wayl' => [WaylConnector::class, SimulatedWayl::class],
        ];
    }

    #[DataProvider('theSix')]
    public function test_money_notices_and_refunds_of_one_shop_never_reach_the_other(string $connector, string $provider): void
    {
        $this->gateway = $connector::KEY;
        $this->databaseOfTheTest = DB::getDefaultConnection();
        $this->provider = $provider::open();
        foreach (array_keys(self::MERCHANTS) as $shop) {
            $this->buildsTheShop($shop, $connector);
        }

        $accountOfTheOther = $this->opensTheGateway(self::OTHER);
        $company = (int) $accountOfTheOther->legal_entity_id;
        $this->assertSame([$this->gateway], $this->offeredHere($company));
        $this->enters(self::ONE);
        $this->assertSame([0, []], [PaymentGatewayAccount::query()->count(), $this->offeredHere($company)], 'opened in one shop, it is not seen in the other');
        $accountOfTheOne = $this->opensTheGateway(self::ONE);

        [$orderOfTheOne, $one] = $this->beginsAnOrder(self::ONE);
        [$orderOfTheOther, $other] = $this->beginsAnOrder(self::OTHER);
        $this->assertSame($orderOfTheOne, $orderOfTheOther, 'both shops gave the order one number');
        $this->assertNotSame($this->numberAtTheProvider($one), $this->numberAtTheProvider($other));

        $this->pays($other);
        $notice = $this->noticeOf($other);
        $this->enters(self::ONE);
        $this->isTold($accountOfTheOne, $notice);
        $this->assertSame(PaymentState::WAITING, app(AsksTheProvider::class)->read(attemptId: $one->id)->state);
        $this->assertPaid($one, times: 0);

        $this->enters(self::OTHER);
        $this->isTold($accountOfTheOther, $notice)->assertOk();
        $this->assertPaid($other, times: 1);
        $this->enters(self::ONE);
        $this->assertPaid($one, times: 0);

        $this->pays($one);
        $this->isTold($accountOfTheOne, $this->noticeOf($one))->assertOk();
        $this->assertPaid($one, times: 1);

        $this->enters(self::OTHER);
        app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($other), amount: '25000', askedAs: 'one'));
        $this->assertSame(1, PaymentAttemptRefund::query()->count());
        $this->assertSame(0.0, (float) app(GivesMoneyBack::class)->left(attempt: $this->rowOf($other)));
        $this->enters(self::ONE);
        $this->assertSame(0, PaymentAttemptRefund::query()->count());
        $this->assertSame(25000.0, (float) app(GivesMoneyBack::class)->left(attempt: $this->rowOf($one)));
    }

    private function buildsTheShop(string $shop, string $connector): void
    {
        config(["database.connections.{$shop}" => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        $this->app->bind("{$shop}.connector", $connector);
        $this->enters($shop);
        $this->buildThePaymentEngineWorld();
        $this->enters($shop);
        Schema::dropIfExists('payment_notices');
        (require database_path('migrations/' . self::NOTICES))->up();
    }

    /** Its database, its key and nothing remembered of the other. */
    private function enters(string $shop): void
    {
        DB::setDefaultConnection($shop);
        config(['app.key' => 'base64:' . base64_encode(hash('sha256', $shop, binary: true))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        Cache::flush();
        $this->app->forgetScopedInstances();
        $this->connectors(app("{$shop}.connector"));
    }

    private function opensTheGateway(string $shop): PaymentGatewayAccount
    {
        $this->enters($shop);

        return $this->aLocalShop(
            market: 'IQ',
            currency: 'IQD',
            gateway: $this->gateway,
            merchant: self::MERCHANTS[$shop],
            secrets: $this->keysOf(self::MERCHANTS[$shop]),
            methods: [$this->gateway === FibConnector::KEY ? PaymentMethodKind::PROVIDER_APP : PaymentMethodKind::HOSTED_PAGE],
        );
    }

    /** @return list<string> */
    private function offeredHere(int $company): array
    {
        return $this->offered($this->decide($this->aContext(market: 'IQ', company: $company, currency: 'IQD', amount: '25000')));
    }

    /** @return array{int, Attempt} */
    private function beginsAnOrder(string $shop): array
    {
        $this->enters($shop);
        $order = $this->anOrderOf(market: 'IQ', company: PaymentGatewayAccount::query()->sole()->legal_entity_id, amount: 25000);
        $attempt = $this->anAttempt(market: 'IQ', currency: 'IQD', amount: 25000, order: $order, gateway: $this->gateway);
        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]));
        $begun = $this->rowOf($attempt);
        $this->assertSame(PaymentState::WAITING, $begun->state);

        return [$order, $begun->toAttempt()];
    }

    /** @return array<string, string> what the provider gave this merchant */
    private function keysOf(string $merchant): array
    {
        return match ($this->gateway) {
            QiCardConnector::KEY => $this->provider->terminal($merchant),
            ZainCashConnector::KEY => $this->provider->client($merchant),
            FastPayConnector::KEY => $this->keysOfFastPay($merchant),
            FibConnector::KEY => $this->keysOfFib($merchant),
            AsiaPayConnector::KEY => $this->keysOfAsiaPay($merchant),
            WaylConnector::KEY => $this->keysOfWayl($merchant),
        };
    }

    /** @return array<string, string> */
    private function keysOfFastPay(string $merchant): array
    {
        $this->provider->store(id: $merchant, password: "password-of-$merchant", refund: "refund-secret-of-$merchant");

        return ['store_id' => $merchant, 'store_password' => "password-of-$merchant", 'refund_secret_key' => "refund-secret-of-$merchant", 'api_url' => SimulatedFastPay::ADDRESS];
    }

    /** @return array<string, string> */
    private function keysOfFib(string $merchant): array
    {
        $this->provider->client(id: $merchant, secret: "secret-of-$merchant");

        return ['client_id' => $merchant, 'client_secret' => "secret-of-$merchant", 'refundable_for' => 'P7D'];
    }

    /** @return array<string, string> */
    private function keysOfAsiaPay(string $merchant): array
    {
        $this->provider->merchant(code: $merchant, app: "app-$merchant", key: "key-$merchant", secret: "secret-$merchant", signs: "signs-$merchant");

        return ['merchant_code' => $merchant, 'app_id' => "app-$merchant", 'app_key' => "key-$merchant", 'app_secret' => "secret-$merchant", 'private_key' => "signs-$merchant"];
    }

    /** @return array<string, string> */
    private function keysOfWayl(string $merchant): array
    {
        $this->provider->merchant(key: "key-$merchant", signs: "signs-with-$merchant");

        return ['api_key' => "key-$merchant", 'webhook_secret' => "signs-with-$merchant"];
    }

    /** The number the provider knows this payment by. */
    private function numberAtTheProvider(Attempt $attempt): string
    {
        return match ($this->gateway) {
            QiCardConnector::KEY, ZainCashConnector::KEY => $this->provider->numberOf($attempt->id),
            FastPayConnector::KEY => FastPayOrder::of(attemptId: $attempt->id),
            FibConnector::KEY => $attempt->providerReference,
            AsiaPayConnector::KEY => AsiaPayReference::of(id: $attempt->id),
            WaylConnector::KEY => $attempt->id,
        };
    }

    private function pays(Attempt $attempt): void
    {
        match ($this->gateway) {
            QiCardConnector::KEY, ZainCashConnector::KEY => $this->provider->becomes($attempt->id, 'SUCCESS'),
            default => $this->provider->pay($this->numberAtTheProvider($attempt)),
        };
    }

    /** @return array{content: string, headers?: array<string, string>} */
    private function noticeOf(Attempt $attempt): array
    {
        $notice = $this->provider->notification($this->numberAtTheProvider($attempt));

        return match ($this->gateway) {
            QiCardConnector::KEY, ZainCashConnector::KEY => $notice,
            FastPayConnector::KEY, FibConnector::KEY => ['content' => json_encode($notice)],
            AsiaPayConnector::KEY => ['content' => $notice],
            WaylConnector::KEY => ['content' => $notice[0], 'headers' => ['HTTP_X_WAYL_SIGNATURE_256' => $notice[1]]],
        };
    }

    /** @param array{content: string, headers?: array<string, string>} $notice */
    private function isTold(PaymentGatewayAccount $at, array $notice): TestResponse
    {
        return $this->call('POST', route(NotificationAddress::ROUTE, ['gateway' => $at->gateway, 'account' => $at->webhook_path_token]), server: [
            'CONTENT_TYPE' => 'application/json', ...$notice['headers'] ?? [],
        ], content: $notice['content']);
    }

    private function assertPaid(Attempt $attempt, int $times): void
    {
        $isPaid = $times > 0;
        $this->assertSame(
            [$isPaid ? PaymentState::COLLECTED : PaymentState::WAITING, $isPaid, $times],
            [$this->rowOf($attempt)->state, (bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0],
        );
    }
}
