<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\PaymobTransactionInquiry;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\TestCase;

/** Paymob's questions about a transaction are asked with a token made from the API key. A shop that has written none goes on as it was. */
class PaymobIsAskedWithATokenOfTheApiKeyTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;

    /** @var list<array{string, ?string, ?string}> the path, the identity and the API key of everything that was asked */
    private array $asked = [];

    private bool $givesAToken = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheCompanyAndAccountTables();
        $this->thePlatformPaymobRow();
        Http::preventStrayRequests();
        Http::fake(function (Request $request): mixed {
            $this->asked[] = [parse_url($request->url(), PHP_URL_HOST) . parse_url($request->url(), PHP_URL_PATH), $request->header('Authorization')[0] ?? null, $request->data()['api_key'] ?? null];

            return match (true) {
                !str_ends_with($request->url(), '/api/auth/tokens') => Http::response(['id' => 7, 'success' => true, 'pending' => false, 'amount_cents' => 10000, 'currency' => 'SAR']),
                $this->givesAToken => Http::response(['token' => 'short-lived']),
                default => Http::response(status: 403),
            };
        });
    }

    public function test_a_shop_without_an_api_key_is_asked_for_as_before(): void
    {
        $this->assertTrue($this->transaction(account: null));
        $this->assertSame([['ksa.paymob.com/api/acceptance/transactions/7', 'Token platform-secret-key', null]], $this->asked);
    }

    public function test_a_shop_with_an_api_key_asks_both_questions_with_a_token_and_tells_nobody_its_secret_key(): void
    {
        $this->thePlatformHasTheApiKey();

        $this->assertTrue($this->transaction(account: null));
        $this->assertTrue(app(PaymobTransactionInquiry::class)->transactionOfOurReference(account: null, ourReference: 'ours')->isPaid());

        $token = ['ksa.paymob.com/api/auth/tokens', null, 'platform-api-key'];
        $this->assertSame([
            $token, ['ksa.paymob.com/api/acceptance/transactions/7', 'Bearer short-lived', null],
            $token, ['ksa.paymob.com/api/ecommerce/orders/transaction_inquiry', 'Bearer short-lived', null],
        ], $this->asked);
    }

    public function test_an_api_key_paymob_gives_no_token_for_changes_nothing(): void
    {
        $this->thePlatformHasTheApiKey();
        $this->givesAToken = false;

        $this->assertTrue($this->transaction(account: null));
        $this->assertSame(['ksa.paymob.com/api/acceptance/transactions/7', 'Token platform-secret-key', null], $this->asked[1]);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function keysOfAnAccount(): array
    {
        return [
            'a secret key alone' => [['secret_key' => 'its-secret'], 'Token its-secret'],
            'an API key as well' => [['secret_key' => 'its-secret', 'api_key' => 'its-api-key'], 'its-api-key'],
        ];
    }

    /** @param array<string, string> $keys */
    #[DataProvider('keysOfAnAccount')]
    public function test_the_payment_of_an_account_is_never_asked_about_with_a_key_of_the_platform(array $keys, string $first): void
    {
        $this->thePlatformHasTheApiKey();

        $this->assertTrue($this->transaction(account: $this->anAccountFor(country: 'AE', secrets: $keys)));
        $this->assertSame($first, $this->asked[0][1] ?? $this->asked[0][2]);
    }

    private function thePlatformHasTheApiKey(): void
    {
        $values = json_decode(DB::table('addon_settings')->where('key_name', self::PAYMOB)->value('test_values'), true);
        DB::table('addon_settings')->where('key_name', self::PAYMOB)->update(['test_values' => json_encode($values + ['api_key' => 'platform-api-key'])]);
    }

    private function transaction(?PaymentGatewayAccount $account): bool
    {
        return app(PaymobTransactionInquiry::class)->transaction(account: $account, reference: '7')->isPaid();
    }
}
