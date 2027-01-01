<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Fawry\FawryConnector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** A shop that collects through Fawry, beside {@see BuildsPaymentEngineWorld}, {@see OpensLocalAccounts} and {@see WalksALocalPayment}. Every name and key is made up. */
trait PaysThroughFawry
{
    protected SimulatedFawry $fawry;

    /** @param array<string, string> $secrets */
    protected function aShopWithFawry(string $code = 'M+ONE/1==', string $key = 'made-up-key-one', array $secrets = [], string $market = 'EG'): PaymentGatewayAccount
    {
        $this->connectors(app(FawryConnector::class));
        $this->fawry ??= SimulatedFawry::open();
        $this->fawry->merchant($code, $key);

        return $this->aLocalShop(
            market: $market,
            currency: 'EGP',
            gateway: FawryConnector::KEY,
            merchant: $code,
            secrets: ['merchant_code' => $code, 'secure_key' => $key, ...$secrets],
            methods: [PaymentMethodKind::PAY_CODE],
        );
    }

    /** @param list<int> $lines */
    protected function aFawryAttempt(float $amount = 125.50, ?int $order = null, array $lines = [], string $phone = '+201001234567'): Attempt
    {
        $payment = $this->aPaymentFor(currency: 'EGP', amount: $amount, order: $order, lines: $lines, gateway: FawryConnector::KEY);
        $payment->payer_information = json_encode(['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => $phone]);
        $this->inStorefront('EG', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        return PaymentAttempt::query()->where('payment_request_id', $payment->id)->firstOrFail()->toAttempt();
    }

    protected function theGoodsAreHeldFor(int $minutes): void
    {
        DB::table('checkout_holds')->insert(['product_id' => 1, 'quantity' => 1, 'customer_id' => 1, 'is_guest' => 0, 'expires_at' => now()->addMinutes($minutes), 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function openTheDoorOfNotifications(): void
    {
        Schema::dropIfExists('payment_notices');
        (require database_path('migrations/2027_08_03_100000_create_payment_notices_table.php'))->up();
    }

    protected function isTold(string $body, PaymentGatewayAccount $account): TestResponse
    {
        return $this->call(
            method: 'POST',
            uri: '/api/payments/notifications/' . FawryConnector::KEY . '/' . $account->webhook_path_token,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: $body,
        );
    }
}
