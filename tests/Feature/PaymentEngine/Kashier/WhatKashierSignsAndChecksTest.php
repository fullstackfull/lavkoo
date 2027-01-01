<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Kashier\KashierConnector;
use App\Services\Payments\Kashier\KashierMoney;
use App\Services\Payments\Kashier\KashierSignature;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\SimulatedKashier;
use Tests\TestCase;

/** The two signatures against the examples Kashier publishes, its amounts, and the check of an account that writes nothing. */
final class WhatKashierSignsAndChecksTest extends TestCase
{
    public function test_the_hash_of_an_order_is_the_published_one(): void
    {
        // https://developers.kashier.io/docs/direct-api/hashing
        $this->assertSame(
            '606a8a1307d64caf4e2e9bb724738f115a8972c27eccb2a8acd9194c357e4bec',
            KashierSignature::ofAnOrder(merchant: 'mid-0-1', reference: '99', amount: '20', currency: 'EGP', paymentKey: '11111'),
        );
    }

    public function test_the_signature_of_a_notification_is_the_published_one_and_covers_what_is_relied_on(): void
    {
        // https://developers.kashier.io/docs/webhooks
        $signature = '9610477b2255b2a8ef84fd89adfaa5f1305ff9c20324205851890f1ea03109f4';
        $data = [
            'merchantOrderId' => '1653481557813', 'kashierOrderId' => '9ad06b17-755b-4e21-9774-aff3e2726ac9', 'orderReference' => 'TEST-ORD-38855', 'transactionId' => 'TX-249893963',
            'status' => 'SUCCESS', 'method' => 'card', 'amount' => 1, 'currency' => 'EGP', 'transactionResponseCode' => '00', 'channel' => 'online | e-commerce',
            'signatureKeys' => ['transactionId', 'amount', 'channel', 'currency', 'kashierOrderId', 'merchantOrderId', 'method', 'orderReference', 'status', 'transactionResponseCode'],
        ];

        $this->assertTrue(KashierSignature::holds(data: $data, signature: $signature, paymentKey: '11111'));
        $this->assertFalse(KashierSignature::holds(data: ['amount' => 2] + $data, signature: $signature, paymentKey: '11111'));
        foreach ([null, '', '22222'] as $key) {
            $this->assertFalse(KashierSignature::holds(data: $data, signature: $signature, paymentKey: $key));
        }
        foreach ([null, ['method'], [['method']], 'method'] as $names) {
            $text = is_array($names) && $names === ['method'] ? 'method=card' : '';
            $this->assertFalse(KashierSignature::holds(data: ['signatureKeys' => $names] + $data, signature: hash_hmac('sha256', $text, '11111'), paymentKey: '11111'));
        }
    }

    public function test_an_amount_is_the_same_in_the_signature_and_in_the_body_or_is_refused(): void
    {
        foreach (['100.00' => '100', '99.50' => '99.5', '99.20' => '99.2', '0.01' => '0.01', '1234567.89' => '1234567.89'] as $amount => $text) {
            $exact = KashierMoney::of(amount: (string) $amount, currency: 'EGP');
            $this->assertSame([$text, $text], [KashierMoney::text(amount: $exact), json_encode(KashierMoney::number(amount: $exact))]);
        }
        foreach ([['1.005', 'EGP'], ['1', 'SAR']] as [$amount, $currency]) {
            try {
                app(KashierConnector::class)->amount(amount: $amount, currency: $currency);
                $this->fail('An amount Kashier has no unit for was taken.');
            } catch (AmountNotExact $refused) {
                $this->assertInstanceOf(AmountNotExact::class, $refused);
            }
        }
    }

    public function test_an_account_says_what_it_needs_and_hides_its_two_keys(): void
    {
        $fields = app(KashierConnector::class)->describe()->fields;

        $this->assertSame(['secret_key', 'payment_api_key'], array_values(array_column(array_filter($fields, static fn (CredentialField $one): bool => $one->isSecret), 'name')));
        $this->assertSame(['merchant_id', 'secret_key', 'payment_api_key'], array_values(array_column(array_filter($fields, static fn (CredentialField $one): bool => $one->isRequired), 'name')));
        foreach (['sa', 'ae', 'ks', 'en', 'es', 'in', 'bd'] as $folder) {
            $words = require resource_path("lang/{$folder}/new-messages.php");
            foreach ($fields as $field) {
                $this->assertArrayHasKey($field->help, $words, $folder);
            }
        }
    }

    /** @param array<string, string> $instead */
    #[DataProvider('accounts')]
    public function test_a_check_reads_and_makes_nothing(array $instead, string $environment, bool $asked, bool $passed, string $words): void
    {
        $kashier = SimulatedKashier::open();
        $kashier->merchant(id: 'MID-1-1', secret: 'ksk_test_1', payment: 'payment-key');
        $kashier->merchant(id: 'MID-7-7', secret: 'ksk_live_7', payment: 'payment-key', mode: 'live');
        $account = new AccountInUse(id: 1, gateway: 'kashier', environment: $environment, region: null, externalMerchant: $instead['at'] ?? null, credentials: [
            'merchant_id' => 'MID-1-1', 'secret_key' => 'ksk_test_1', 'payment_api_key' => 'payment-key', ...$instead,
        ]);

        $check = app(KashierConnector::class)->check(account: $account);

        $this->assertSame([$asked, $passed, $words], [$check->asked, $check->passed, $check->words]);
        $this->assertSame($asked ? ['GET'] : [], array_column($kashier->asked, 'method'));
        $this->assertSame([[], []], [$kashier->orders, $kashier->sessions]);
        $this->assertNotSame($check->words, (require resource_path('lang/en/new-messages.php'))[$check->words]);
    }

    public static function accounts(): array
    {
        return [
            'ready' => [[], 'test', true, true, 'kashier_check_passed_the_first_payment_proves_the_rest'],
            'ready and live' => [['merchant_id' => 'MID-7-7', 'secret_key' => 'ksk_live_7'], 'live', true, true, 'kashier_check_passed_the_first_payment_proves_the_rest'],
            'a key nobody knows' => [['secret_key' => 'ksk_test_9'], 'test', true, false, 'kashier_check_key_refused'],
            'no merchant' => [['merchant_id' => ' '], 'test', false, false, 'kashier_check_merchant_missing'],
            'no payment key' => [['payment_api_key' => ''], 'test', false, false, 'kashier_check_keys_missing'],
            'a key with a space' => [['secret_key' => 'ksk test'], 'test', false, false, 'kashier_check_keys_missing'],
            'a live key in test' => [['secret_key' => 'ksk_live_7'], 'test', false, false, 'kashier_check_keys_of_another_environment'],
            'a test key in live' => [[], 'live', false, false, 'kashier_check_keys_of_another_environment'],
            'another merchant' => [['at' => 'MID-2-2'], 'test', false, false, 'kashier_check_another_merchant'],
        ];
    }

    public function test_a_check_without_an_answer_says_so(): void
    {
        Http::preventStrayRequests();
        Http::fake(static fn () => Http::response('', 503));
        $account = new AccountInUse(id: 1, gateway: 'kashier', environment: 'test', region: null, externalMerchant: null, credentials: ['merchant_id' => 'MID-1-1', 'secret_key' => 'a', 'payment_api_key' => 'b']);

        $this->assertSame('kashier_check_no_answer', app(KashierConnector::class)->check(account: $account)->words);
    }
}
