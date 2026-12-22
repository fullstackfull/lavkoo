<?php

namespace Tests\Feature\MyFatoorah;

use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\MyFatoorah\PaymentInitiationService;
use App\Services\Payments\GatewayAccountDirectory;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentTransactionRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Initiation tells the gateway the address the payment RECORDED, and not one resolved afresh (GCC-21, stage B).
 *
 * The value under test is the OUTGOING one: `IntegrationUrls.Webhook` of the body MyFatoorah is actually sent, read out of the recorded request rather
 * than out of the code that built it. Three cases, and the first of them is the one that must not move:
 *
 *   a payment carrying no stamp sends EXACTLY the platform address it sent before this change, byte for byte. That is every payment on a shipped
 *   configuration, because `config('gcc.storefronts.payment_accounts.enabled')` ships off and nothing is stamped while it is;
 *
 *   a payment stamped with a company account OF THIS GATEWAY sends THAT account's own address, and not the platform one;
 *
 *   a payment stamped with an account of ANOTHER gateway, or with one that is no longer there, sends nothing at all: this gateway cannot be called
 *   as that merchant, and an invoice created as any other would be collected by the wrong company;
 *
 *   and with the gateway list the repository actually ships, the switch over the accounts alone decides which address is sent — asserted, not assumed.
 */
class InitiationSendsTheRecordedConfirmationAddressTest extends CompanyAccountsTestCase
{
    private const KUWAIT_TOKEN = 'the-kuwait-notification-token';

    /** Every top-level key of the body this gateway is sent, so a value added or dropped beside the address under test cannot pass unseen. */
    private const THE_BODY_KEYS = ['Order', 'IntegrationUrls', 'Language', 'NotificationOption', 'PaymentExpiry', 'MetaData', 'Customer'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureGateway();
        $this->installTheCompanyAndAccountTables();
        $this->turnCompanyAccountsOn();

        Http::fake(['*/v3/payments' => Http::response([
            'IsSuccess' => true,
            'Data' => ['InvoiceId' => 'INV-1', 'PaymentId' => null, 'PaymentURL' => 'https://sa.myfatoorah.com/KSA/ie/1'],
        ], 201)]);
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    /** The case that must not move: a payment with no stamp is told the platform address, byte for byte what this line sent before. */
    public function test_a_payment_that_recorded_no_address_sends_exactly_the_platform_address(): void
    {
        $payment = $this->makePaymentRequest();

        $this->assertNull($this->theRecordOf($payment), 'this payment carries no stamp, which is the case under test');

        app(PaymentInitiationService::class)->start(PaymentRequest::find($payment));

        $this->assertSame(route('myfatoorah.webhook'), $this->theAddressSent());
        $this->assertSame('http://localhost/api/myfatoorah/webhook', $this->theAddressSent(), 'the public platform address, spelled out');
    }

    /** A payment stamped with a company account is told that account's own address, and the platform address is not sent at all. */
    public function test_a_payment_stamped_with_a_company_account_sends_that_accounts_own_address(): void
    {
        $account = $this->anAccountFor(country: 'KW', webhookSecret: 'kuwait-webhook-secret', token: self::KUWAIT_TOKEN);
        $payment = $this->aPaymentStampedWith($account);

        app(PaymentInitiationService::class)->start(PaymentRequest::find($payment));

        $this->assertSame(app(GatewayAccountDirectory::class)->webhookUrlOf(account: $account), $this->theAddressSent());
        $this->assertSame(route('payments.account.webhook', ['account' => self::KUWAIT_TOKEN]), $this->theAddressSent());
        $this->assertNotSame(route('myfatoorah.webhook'), $this->theAddressSent(), 'the platform address was not what the gateway was told');
    }

    /** Two companies' payments are told two different addresses, so what is sent is the payment's and not the installation's. */
    public function test_two_companies_payments_send_their_own_two_addresses(): void
    {
        $kuwait = $this->anAccountFor(country: 'KW', webhookSecret: 'kuwait-webhook-secret', token: self::KUWAIT_TOKEN);
        $emirates = $this->anAccountFor(country: 'AE', webhookSecret: 'emirates-webhook-secret', token: 'the-emirates-notification-token');

        app(PaymentInitiationService::class)->start(PaymentRequest::find($this->aPaymentStampedWith($kuwait)));
        app(PaymentInitiationService::class)->start(PaymentRequest::find($this->aPaymentStampedWith($emirates)));

        $this->assertSame(
            [route('payments.account.webhook', ['account' => self::KUWAIT_TOKEN]), route('payments.account.webhook', ['account' => 'the-emirates-notification-token'])],
            $this->theAddressesSent(),
        );
    }

    /**
     * What the payment recorded, and nothing fresher: the account's token is retyped and the account disabled after the payment started, and the
     * gateway is still told the address the payment began under.
     */
    public function test_an_account_retyped_after_the_payment_started_does_not_change_what_is_sent(): void
    {
        $account = $this->anAccountFor(country: 'KW', webhookSecret: 'kuwait-webhook-secret', token: self::KUWAIT_TOKEN);
        $payment = $this->aPaymentStampedWith($account);

        $account->forceFill(['webhook_path_token' => 'a-token-typed-later', 'status' => false])->save();
        app(GatewayAccountRegistry::class)->flush();

        app(PaymentInitiationService::class)->start(PaymentRequest::find($payment));

        $this->assertSame(route('payments.account.webhook', ['account' => self::KUWAIT_TOKEN]), $this->theAddressSent());
    }

    /** And a deleted account does not turn the payment back into a platform one on the way out either: it is refused, and no address is sent. */
    public function test_a_payment_whose_account_was_deleted_is_refused_and_sends_no_address(): void
    {
        $account = $this->anAccountFor(country: 'KW', webhookSecret: 'kuwait-webhook-secret', token: self::KUWAIT_TOKEN);
        $payment = $this->aPaymentStampedWith($account);

        PaymentGatewayAccount::query()->whereKey($account->id)->delete();
        app(GatewayAccountRegistry::class)->flush();

        $this->assertNull(
            app(PaymentAccountBinding::class)->accountOf(payment: (array) DB::table('payment_requests')->where('id', $payment)->first()),
            'the account row is gone, which is the state that would re-derive the wrong address',
        );

        $result = app(PaymentInitiationService::class)->start(PaymentRequest::find($payment));

        $this->assertFalse($result['ok']);
        $this->assertSame('account_gone', $result['code']);
        $this->assertSame([], $this->theAddressesSent(), 'no invoice was created as anybody, so neither address was sent');
    }

    /**
     * A payment stamped with an account of ANOTHER gateway is refused here, and neither the platform's address nor that account's is sent.
     *
     * The key that account holds is another provider's, and an address of its own is served only for its own gateway's deliveries. So there is no
     * merchant of this gateway to create the invoice as, and the platform's merchant is another company's.
     */
    public function test_a_payment_stamped_with_another_gateways_account_is_refused_and_sends_no_address(): void
    {
        $account = $this->anAccountFor(country: 'KW', webhookSecret: 'kuwait-webhook-secret', token: 'the-paymob-account-token', gateway: 'paymob_accept');
        $payment = $this->aPaymentStampedWith($account);

        $this->assertSame((int) $account->id, $this->theRecordOf($payment)?->accountId, 'the payment is stamped with the other gateway account');
        $this->assertNull($this->theRecordOf($payment)?->confirmationAddress, 'which is notified at no address of its own, so none was recorded');

        $result = app(PaymentInitiationService::class)->start(PaymentRequest::find($payment));

        $this->assertFalse($result['ok']);
        $this->assertSame('account_of_another_gateway', $result['code']);
        $this->assertSame([], $this->theAddressesSent());
    }

    /**
     * What the repository ships, asserted rather than assumed: the gateway is on the list, the switch over the accounts is off, and while it is off a
     * payment is stamped with nothing and the platform address is what the gateway is told, whatever accounts are registered.
     *
     * The same payment with the switch on is told the account's own address, so it is the switch that decides and not the list.
     */
    public function test_with_the_gateway_list_the_repository_ships_the_switch_alone_decides_which_address_is_sent(): void
    {
        $account = $this->anAccountFor(country: 'SA', webhookSecret: 'saudi-webhook-secret', token: 'the-saudi-notification-token');
        config(['gcc.storefronts.payment_accounts.gateways' => $this->shippedGatewayList, 'gcc.storefronts.payment_accounts.enabled' => false]);
        $this->flushTheAccountRegistries();

        $this->assertContains(GatewayConfigRepository::KEY, $this->shippedGatewayList, 'the shipped list covers this gateway');

        $stamped = $this->theProductionWriterRunFor($account);
        // MySQL keeps the keys of a JSON column in its own order, so the keys and values are compared and not their order.
        $this->assertEquals(['customer_id' => 7, 'order_note' => null], json_decode($stamped, true), 'nothing is stamped while the switch is off');

        app(PaymentInitiationService::class)->start(PaymentRequest::find($this->makePaymentRequest(['additional_data' => $stamped])));

        $this->assertSame(route('myfatoorah.webhook'), $this->theAddressSent());

        config(['gcc.storefronts.payment_accounts.enabled' => true]);
        $this->flushTheAccountRegistries();
        app(PaymentInitiationService::class)->start(PaymentRequest::find($this->aPaymentStampedWith($account)));

        $this->assertSame(route('payments.account.webhook', ['account' => 'the-saudi-notification-token']), $this->theAddressSent());
    }

    /** The rest of the body is what it was: changing the notification address changed the notification address and nothing beside it. */
    public function test_nothing_else_in_the_outgoing_body_changed(): void
    {
        $payment = $this->makePaymentRequest();

        app(PaymentInitiationService::class)->start(PaymentRequest::find($payment));

        $body = Http::recorded()->map(static fn (array $pair): array => $pair[0]->data())->last();

        $this->assertSame(self::THE_BODY_KEYS, array_keys($body), 'the whole body, key for key and in the order it was in');
        $this->assertSame(['Redirection', 'Webhook'], array_keys($body['IntegrationUrls']), 'the two addresses, in the order they were in');
        $this->assertStringContainsString('myfatoorah/callback', (string) $body['IntegrationUrls']['Redirection']);
        $this->assertSame(150.0, $body['Order']['Amount']);
        $this->assertSame('SAR', $body['Order']['Currency']);
        $this->assertSame('EN', $body['Language'], 'and every other value the same line sends beside the address');
        $this->assertSame('LINK', $body['NotificationOption']);
        $this->assertSame(['UDF1', 'UDF2', 'UDF3'], array_keys($body['MetaData']));
    }

    /** The outgoing notification address of the last request MyFatoorah was sent. */
    private function theAddressSent(): ?string
    {
        $sent = $this->theAddressesSent();

        return $sent === [] ? null : (string) end($sent);
    }

    /** @return list<string> the outgoing notification address of every request MyFatoorah was sent, in order */
    private function theAddressesSent(): array
    {
        return Http::recorded()
            ->map(static fn (array $pair): mixed => $pair[0]->data()['IntegrationUrls']['Webhook'] ?? null)
            ->filter(static fn (mixed $address): bool => is_string($address))
            ->values()
            ->all();
    }

    /** What the production reader makes of the stamp of a payment row. */
    private function theRecordOf(string $payment): ?PaymentTransactionRecord
    {
        return app(PaymentAccountBinding::class)->of(payment: (array) DB::table('payment_requests')->where('id', $payment)->first());
    }
}
