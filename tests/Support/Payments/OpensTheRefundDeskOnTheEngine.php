<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\DrivesASecondApprover;
use Tests\Support\DrivesTheAdminRefund;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\Wallet\WalletTables;

/** The refund desk in front of two employees of the orders module, with an order of 100 riyals paid through the payments engine by a provider that does not exist. */
trait OpensTheRefundDeskOnTheEngine
{
    use BuildsPaymentEngineWorld;
    use DrivesASecondApprover;
    use DrivesTheAdminRefund;

    protected const THE_ONE_WHO_ASKS = 2;

    protected const THEIR_COLLEAGUE = 3;

    protected PaymentAttempt $paid;

    protected function openTheRefundDeskOnTheEngine(float $amount = RefundFlows::ORDER_AMOUNT): void
    {
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        WalletTables::setSetting('system_default_currency', (string) WalletTables::addCurrency('SAR', 1));
        $this->addTheRefundingAdmin();
        DB::table('admin_roles')->insert(['id' => 2, 'name' => 'Orders', 'module_access' => json_encode(['orders']), 'status' => 1]);
        foreach ([self::THE_ONE_WHO_ASKS, self::THEIR_COLLEAGUE] as $id) {
            DB::table('admins')->insert(['id' => $id, 'name' => 'Employee ' . $id, 'email' => "employee-{$id}@example.test", 'admin_role_id' => 2]);
        }
        $this->letTheAdministratorsIn();
        Event::fake();
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1, paymentMethod: FakeConnector::KEY);
        RefundFlows::seedRefundRequest();
        $this->installThePaymentsOfAnOrder();
        $this->paid = $this->theOrderWasPaidThroughTheEngine(order: RefundFlows::ORDER_ID, amount: $amount);
    }

    private function installThePaymentsOfAnOrder(): void
    {
        $this->installTheCompanyAndAccountTables();
        Schema::create('payment_requests', static function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            foreach (['payer_id', 'currency_code', 'payment_method', 'attribute', 'attribute_id', 'transaction_id', 'success_hook', 'failure_hook'] as $column) {
                $table->string($column)->nullable();
            }
            $table->decimal('payment_amount', 40, 20)->default(0);
            $table->text('additional_data')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_02_100000_create_payment_routing_rules_table.php'))->up();
        $this->installTheTablesOfTheEngine();
        if (!Schema::hasColumn('orders', 'transaction_ref')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->string('transaction_ref')->nullable());
        }
        $this->fake = new FakeConnector();
        $this->connectors($this->fake);
    }

    protected function theOrderWasPaidThroughTheEngine(int $order, float $amount): PaymentAttempt
    {
        $account = $this->aMerchant(company: $this->aCompanyIn('SA'), country: 'SA', merchant: 'M-' . $order);
        $payment = new PaymentRequest();
        $payment->forceFill([
            'id' => (string) Str::uuid(),
            'payment_amount' => $amount, 'currency_code' => 'SAR', 'payment_method' => FakeConnector::KEY, 'is_paid' => 1, 'transaction_id' => 'PAID-' . $order,
        ])->save();
        $attempt = (new PaymentAttempt())->forceFill([
            'id' => (string) Str::uuid(), 'payment_request_id' => $payment->id, 'order_id' => $order, 'market' => 'SA', 'company_id' => $account->legal_entity_id,
            'gateway' => FakeConnector::KEY, 'account_id' => $account->id, 'external_merchant' => 'M-' . $order, 'environment' => 'test',
            'credentials_version' => $account->credentials_version, 'amount' => (string) $amount, 'currency' => 'SAR', 'units' => (int) round($amount * 100),
            'channel' => 'web', 'state' => PaymentState::COLLECTED, 'provider_reference' => 'PAID-' . $order, 'collected_at' => now(),
        ]);
        $attempt->save();
        DB::table('orders')->where('id', $order)->update(['transaction_ref' => 'PAID-' . $order, 'payment_method' => FakeConnector::KEY]);

        return $attempt->refresh();
    }

    /** The setting of the shop under which a refund is a share of the money that was paid and is recorded payment by payment. */
    protected function aRefundIsAShareOfTheOriginalPayment(): void
    {
        foreach (['2027_03_02_143000_create_order_payment_shares_table.php', '2027_03_02_143100_create_order_payment_returns_table.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        config(['gcc.storefronts.payment_accounts.enabled' => true, 'gcc.storefronts.legal_entities.enabled' => true, 'gcc.storefronts.refunds.from_original_payment' => true]);
    }

    /** The provider says of itself what it can do. @param array<string, mixed> $described */
    protected function theProviderIs(array $described): void
    {
        $this->fake = new FakeConnector(described: $described, provider: $this->fake->provider);
        $this->connectors($this->fake);
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }
    }

    protected function theDeskSays(
        string $status = 'refunded',
        string $paidBy = 'digitally_paid',
        int $refund = RefundFlows::REFUND_ID,
        ?int $who = null,
        array $typed = [],
    ): TestResponse {
        return $this->signedInAs($who ?? self::THE_ONE_WHO_ASKS)->postJson(self::UPDATE_REFUND_STATUS, [
            'id' => $refund, 'refund_status' => $status, 'payment_method' => $paidBy, 'payment_info' => 'sent back', 'approved_note' => 'agreed',
            'rejected_note' => 'not agreed', ...$typed,
        ]);
    }

    protected function statusOf(int $refund = RefundFlows::REFUND_ID): string
    {
        return (string) DB::table('refund_requests')->where('id', $refund)->value('status');
    }

    protected function accountThatTookIt(): PaymentGatewayAccount
    {
        return PaymentGatewayAccount::query()->findOrFail($this->paid->account_id);
    }
}
