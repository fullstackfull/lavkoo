<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Http\Controllers\Payment_Methods\PaymobController;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\PaymobTransactionInquiry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\PaysLocally;
use Tests\Support\Payments\SimulatedPaymob;
use Tests\TestCase;

/** Where Paymob is called: once by two settings of the shop that can differ, and with the connector by the region of the account alone. */
class APaymobAccountHasOneRegionTest extends TestCase
{
    use PaysLocally;

    private const EGYPT = 'https://accept.paymob.com';

    private const SAUDI = 'https://ksa.paymob.com';

    /** What the order described. The connector does not go this way, and what stands is left as it is for the payments it takes today. */
    public function test_what_stands_creates_by_one_setting_and_asks_by_another(): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->uuid('id')->nullable();
            $table->string('key_name');
            $table->string('settings_type');
            $table->string('mode')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('payment_requests');
        Schema::create('payment_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->decimal('payment_amount', 24, 2);
            $table->string('currency_code');
            $table->string('payment_method')->nullable();
            $table->text('additional_data')->nullable();
            $table->text('payer_information')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->timestamps();
        });
        DB::table('addon_settings')->insert([
            'key_name' => 'paymob_accept', 'settings_type' => 'payment_config', 'mode' => 'test',
            'test_values' => json_encode(['supported_country' => 'egypt', 'secret_key' => 'made-up', 'public_key' => 'made-up', 'integration_id' => '11', 'hmac' => 'made-up']),
        ]);
        $payment = '11111111-1111-4111-8111-111111111111';
        DB::table('payment_requests')->insert(['id' => $payment, 'payment_amount' => 125.50, 'currency_code' => 'EGP', 'payer_information' => '{}']);
        $hosts = [];
        Http::preventStrayRequests();
        Http::fake(function (Sent $sent) use (&$hosts) {
            $hosts[] = 'https://' . parse_url($sent->url(), PHP_URL_HOST);

            return Http::response(['client_secret' => 'made-up', 'success' => false, 'pending' => false]);
        });
        $this->app['request']->setLaravelSession($this->app['session.store']);

        (new PaymobController(new PaymentRequest(), new User()))->credit(Request::create('/pay', 'GET', ['payment_id' => $payment]));
        app(PaymobTransactionInquiry::class)->transaction(account: null, reference: '4455667');

        $this->assertSame([self::EGYPT, self::SAUDI], $hosts);
    }

    public function test_egypt_and_saudi_arabia_pay_at_the_same_moment_each_at_its_own_host(): void
    {
        $paymob = $this->paymob();
        $egyptian = $this->attemptThrough($this->egypt(), '1250.50', 'EGP', 'EG');
        $saudi = $this->attemptThrough($this->saudi(), '80.00', 'SAR', 'SA');

        $inEgypt = $this->start($this->egypt(), $egyptian);
        $inSaudi = $this->start($this->saudi(), $saudi);
        $this->assertStringStartsWith('https://eg.checkout.paymob.com/?publicKey=egy_pk_test_1&clientSecret=', $inEgypt->redirectTo);
        $this->assertStringStartsWith('https://ksa.paymob.com/unifiedcheckout/?publicKey=', $inSaudi->redirectTo);

        $this->assertSame([[self::EGYPT, 125050, 'EGP'], [self::SAUDI, 8000, 'SAR']], array_map(static fn (array $one): array => [$one['host'], $one['body']['amount'], $one['body']['currency']], $paymob->asked));

        $toldOfEgypt = $paymob->notification($paymob->pay($egyptian->id));
        $toldOfSaudi = $paymob->notification($paymob->pay($saudi->id));
        $this->assertTrue($this->connector()->vouchesFor($this->egypt(), $toldOfEgypt) && $this->connector()->vouchesFor($this->saudi(), $toldOfSaudi));
        $this->assertFalse($this->connector()->vouchesFor($this->egypt(), $toldOfSaudi) || $this->connector()->vouchesFor($this->saudi(), $toldOfEgypt), 'neither account hears for the other');
        $this->assertSame([$egyptian->id, $saudi->id], [$this->connector()->noticeOf($toldOfEgypt)->ourReference, $this->connector()->noticeOf($toldOfSaudi)->ourReference]);

        // In the meantime every setting of the shop that names a host says something else.
        config(['gcc.storefronts.payment_accounts.inquiry.paymob_host' => 'https://uae.paymob.com']);
        $egyptian = $this->after($egyptian, $inEgypt);
        $saudi = $this->after($saudi, $inSaudi);

        foreach ([[$this->saudi(), $saudi, self::SAUDI, 8000, 'SAR'], [$this->egypt(), $egyptian, self::EGYPT, 125050, 'EGP']] as [$account, $attempt, $host, $units, $currency]) {
            $paymob->asked = [];
            $answer = $this->connector()->read($account, $attempt);
            $this->assertSame([PaymentState::COLLECTED, $units, $currency], [$answer->state, $answer->units, $answer->currency]);

            // By number from now on, then money given back, then that read again: one host for all of it.
            $attempt = $this->after($attempt, $answer);
            $this->assertSame(PaymentState::COLLECTED, $this->connector()->read($account, $attempt)->state);
            $refund = $this->connector()->refund($account, $attempt, ExactAmount::of('10', $currency, 2), 'key-1');
            $this->assertSame([RefundState::GIVEN_BACK, 1000], [$refund->state, $refund->units]);
            $this->assertSame(RefundState::GIVEN_BACK, $this->connector()->readRefund($account, $attempt, $refund->reference)->state);
            $this->assertSame([$host], array_values(array_unique(array_column($paymob->asked, 'host'))));
        }
    }

    /** @return array<string, array{?string, array<string, string>, string, string}> */
    public static function accountsThatDoNotFit(): array
    {
        return [
            'no region' => [null, [], 'test', 'not_sent_region_unknown'],
            'a region Paymob names no host for' => ['pakistan', [], 'test', 'not_sent_region_unknown'],
            'Egyptian keys in Saudi Arabia' => ['saudi_arabia', [], 'test', 'not_sent_keys_of_another_region'],
            'test keys in a live account' => ['egypt', [], 'live', 'not_sent_keys_of_another_environment'],
            'no key to ask with' => ['egypt', ['api_key' => ''], 'test', 'not_sent_keys_missing'],
            'no number of an integration' => ['egypt', ['integration_id' => ''], 'test', 'not_sent_integration_missing'],
        ];
    }

    /** @param array<string, string> $with */
    #[DataProvider('accountsThatDoNotFit')]
    public function test_a_start_is_refused_where_the_account_does_not_fit(?string $region, array $with, string $environment, string $reason): void
    {
        $paymob = $this->paymob();
        $account = $this->accountOf(PaymobConnector::KEY, $with + $this->keysOfEgypt(), region: $region, environment: $environment);

        $answer = $this->start($account, $this->attemptThrough($account, '125.50', 'EGP', 'EG'));

        $this->assertSame([PaymentState::FAILED, $reason, null], [$answer->state, $answer->said, $answer->redirectTo]);
        $this->assertSame([], $paymob->asked);
    }

    public function test_an_account_moved_to_another_region_is_not_asked_about_an_old_attempt(): void
    {
        $paymob = $this->paymob();
        $attempt = $this->attemptThrough($this->egypt(), '125.50', 'EGP', 'EG');
        $attempt = $this->after($attempt, $this->start($this->egypt(), $attempt));
        $paymob->pay($attempt->id);
        $paymob->asked = [];

        $moved = $this->accountOf(PaymobConnector::KEY, $this->keysOfEgypt(), region: 'uae', merchant: '501');
        $of_another_company = $this->accountOf(PaymobConnector::KEY, $this->keysOfEgypt(), id: 8, region: 'egypt', merchant: '501');

        $this->assertSame([PaymentState::UNKNOWN, 'another_region'], [$this->connector()->read($moved, $attempt)->state, $this->connector()->read($moved, $attempt)->said]);
        $this->assertSame('another_account', $this->connector()->read($of_another_company, $attempt)->said);
        $this->assertSame(RefundState::REFUSED, $this->connector()->refund($moved, $attempt, ExactAmount::of('1', 'EGP', 2), 'k')->state);
        $this->assertSame([], $paymob->asked);
    }

    public function test_the_connection_is_looked_at_in_the_region_of_the_account_and_makes_nothing(): void
    {
        $paymob = $this->paymob();

        $check = $this->connector()->check($this->egypt());
        $other = $this->connector()->check($this->accountOf(PaymobConnector::KEY, $this->keysOfEgypt(), region: 'egypt', merchant: '999'));

        $this->assertSame([true, true, '501'], [$check->asked, $check->passed, $check->externalMerchant]);
        $this->assertSame([false, 'paymob_check_another_merchant'], [$other->passed, $other->words]);
        $this->assertSame([self::EGYPT . '/api/auth/tokens'], array_values(array_unique(array_map(static fn (array $one): string => $one['host'] . $one['path'], $paymob->asked))));
    }

    private function paymob(): SimulatedPaymob
    {
        $paymob = SimulatedPaymob::open();
        $paymob->merchant('501', self::EGYPT, 'egy_sk_test_1', 'api-eg', 'hmac-eg', [11 => ['currency' => 'EGP', 'live' => false]]);
        $paymob->merchant('966', self::SAUDI, 'made-up-sa', 'api-sa', 'hmac-sa', [44 => ['currency' => 'SAR', 'live' => false]]);

        return $paymob;
    }

    /** @return array<string, string> */
    private function keysOfEgypt(): array
    {
        return ['public_key' => 'egy_pk_test_1', 'secret_key' => 'egy_sk_test_1', 'api_key' => 'api-eg', 'hmac' => 'hmac-eg', 'integration_id' => '11'];
    }

    private function egypt(): AccountInUse
    {
        return $this->accountOf(PaymobConnector::KEY, $this->keysOfEgypt(), region: 'egypt', merchant: '501');
    }

    private function saudi(): AccountInUse
    {
        return $this->accountOf(PaymobConnector::KEY, ['public_key' => 'made-up-pk', 'secret_key' => 'made-up-sa', 'api_key' => 'api-sa', 'hmac' => 'hmac-sa', 'integration_id' => '44'], id: 3, region: 'saudi_arabia', merchant: '966');
    }

    private function start(AccountInUse $account, Attempt $attempt): mixed
    {
        return $this->connector()->start($account, $attempt, 'https://shop.example/back', 'https://shop.example/told');
    }

    private function connector(): PaymobConnector
    {
        return $this->aPaymobConnector();
    }
}
