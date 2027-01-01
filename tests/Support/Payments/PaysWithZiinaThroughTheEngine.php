<?php

namespace Tests\Support\Payments;

use App\Models\LegalEntity;
use App\Models\PaymentAttempt;
use App\Models\PaymentFollowUp;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayMove;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Engine\Sellers\SellerAppointments;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Ziina\ZiinaConnector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Ziina on the real choice, the real accounts and the real attempts of the engine, with {@see SimulatedZiina} where Ziina would be.
 *
 * Two doors stand in for parts that are not built yet: `isNotified()` does what the door of notifications has to do (docs/payments/engine.md), and
 * `givesBack()` opens the account of an attempt and asks the connector, where the engine will have a service for money given back.
 */
trait PaysWithZiinaThroughTheEngine
{
    use BuildsPaymentEngineWorld;

    protected SimulatedZiina $ziina;

    protected function setUp(): void
    {
        parent::setUp();
        CountsWhatWasPaidFor::forget();
        $this->buildThePaymentEngineWorld();
        session(['local' => 'en']);
        $this->ziina = SimulatedZiina::open();
        $this->opensZiinaBeside();
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();
        parent::tearDown();
    }

    protected function opensZiinaBeside(PaymentConnector|GatewayDescription ...$others): void
    {
        $this->connectors(app(ZiinaConnector::class), ...$others);
    }

    protected function aZiinaAccount(LegalEntity $company, string $token = 'made-up-token', string $secret = 'made-up-secret', string $environment = 'test'): PaymentGatewayAccount
    {
        $merchant = $this->ziina->account(token: $token, webhookUrl: 'https://another-program.example.invalid/' . $token, secret: 'the secret of another program');

        return $this->aMerchant(
            company: $company,
            country: (string) $company->country,
            gateway: ZiinaConnector::KEY,
            merchant: $merchant,
            environment: $environment,
            secrets: [ZiinaConnector::TOKEN => $token, ZiinaConnector::WEBHOOK_SECRET => $secret],
        );
    }

    /** Ziina is on in this market, through this account, in this currency. */
    protected function ziinaTakes(PaymentGatewayAccount $account, string $market, LegalEntity $company, string $currency, ?int $position = null): void
    {
        $this->anAssignment(account: $account, market: $market, company: $company, currency: $currency);
        $this->isOffered(market: $market, gateway: ZiinaConnector::KEY, instead: ['position' => $position]);
        $this->isHandedToTheEngine(market: $market);
    }

    /**
     * The engine takes a gateway for an older one when PaymentGatewayCatalog::startRoutes() knows a page of it, and then governs it only where it was moved.
     * Ziina never ran another way (ONLY_THROUGH_THE_ENGINE), so this row is to go once the engine asks that list too (docs/payments/ziina.md).
     */
    protected function isHandedToTheEngine(string $market): void
    {
        PaymentGatewayMove::query()->firstOrCreate(['gateway' => ZiinaConnector::KEY, 'market' => $market], ['is_governed' => true, 'moved_at' => now()]);
    }

    protected function aShopWithZiina(): PaymentGatewayAccount
    {
        $company = $this->aCompanyIn('AE');
        $account = $this->aZiinaAccount(company: $company);
        $this->ziinaTakes(account: $account, market: 'AE', company: $company, currency: 'AED');

        return $account;
    }

    protected function sellsIn(LegalEntity $company, string $market): void
    {
        $appointments = app(SellerAppointments::class);
        $appointments->approve($appointments->write(companyId: (int) $company->id, market: $market, from: now()->subDay(), until: null, document: 'Paper', by: 1), by: 2);
    }

    /** @param list<int> $lines */
    protected function aZiinaPayment(string $market = 'AE', string $currency = 'AED', float $amount = 100, ?int $order = null, array $lines = []): Attempt
    {
        return $this->anAttempt(market: $market, currency: $currency, amount: $amount, order: $order, lines: $lines, gateway: ZiinaConnector::KEY);
    }

    /** The page of the shop that sends the customer to Ziina. */
    protected function opensThePage(Attempt $attempt): TestResponse
    {
        return $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]));
    }

    /** A payment whose customer is on Ziina's page. @param list<int> $lines */
    protected function onZiinasPage(string $market = 'AE', string $currency = 'AED', float $amount = 100, ?int $order = null, array $lines = []): Attempt
    {
        $attempt = $this->aZiinaPayment(market: $market, currency: $currency, amount: $amount, order: $order, lines: $lines);
        $page = $this->opensThePage(attempt: $attempt);
        $page->assertRedirect('https://pay.ziina.com/payment_intent/' . $this->rowOf($attempt)->provider_reference);

        return $this->asItStands(attempt: $attempt);
    }

    /** The customer follows the address Ziina was given for this outcome. */
    protected function comesBack(Attempt $attempt, string $by = 'success_url'): TestResponse
    {
        return $this->get($this->sentFor(attempt: $attempt)[$by]);
    }

    /** @return array<string, mixed> what Ziina was asked to take for this attempt */
    protected function sentFor(Attempt $attempt): array
    {
        foreach ($this->ziina->askedTo('POST', '/payment_intent') as $one) {
            if ($one['body']['message'] === $attempt->id) {
                return $one['body'];
            }
        }
        self::fail('Ziina was not asked for this payment.');
    }

    /** What the door of notifications does with a delivery. Null where it was not believed, or is of no payment of this account. */
    protected function isNotified(PaymentGatewayAccount $account, Request $delivery): ?Attempt
    {
        $connector = app(ZiinaConnector::class);
        if (!$connector->vouchesFor(account: app(MerchantAccounts::class)->open(account: $account), notification: $delivery)) {
            return null;
        }
        $notice = $connector->noticeOf(notification: $delivery);

        return $notice === null ? null : app(AsksTheProvider::class)->hearANotice(account: $account, notice: $notice);
    }

    protected function givesBack(Attempt $attempt, string $amount, string $askedAs): RefundAnswer
    {
        $connector = app(ZiinaConnector::class);
        $account = PaymentGatewayAccount::query()->findOrFail($attempt->route->accountId);

        return $connector->refund(
            account: app(MerchantAccounts::class)->open(account: $account),
            attempt: $this->asItStands(attempt: $attempt),
            amount: $connector->amount(amount: $amount, currency: $attempt->route->currency),
            idempotencyKey: $attempt->id . ':' . $askedAs,
        );
    }

    protected function asItStands(Attempt $attempt): Attempt
    {
        return PaymentAttempt::query()->findOrFail($attempt->id)->toAttempt();
    }

    protected function assertPaidOnce(Attempt $attempt): void
    {
        $row = $this->rowOf($attempt);
        $payment = DB::table('payment_requests')->where('id', $attempt->paymentRequestId)->first();
        self::assertSame(['collected', null], [$row->state->value, $row->raised?->value]);
        self::assertSame([1, $row->provider_reference, 1], [(int) $payment->is_paid, $payment->transaction_id, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0]);
    }

    protected function assertNotPaid(Attempt $attempt): void
    {
        self::assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->paymentRequestId)->value('is_paid'));
        self::assertArrayNotHasKey($attempt->paymentRequestId, CountsWhatWasPaidFor::$times);
    }

    protected function timesShownToAPerson(Attempt $attempt): int
    {
        return PaymentFollowUp::query()->where('payment_id', $attempt->paymentRequestId)->count();
    }
}
