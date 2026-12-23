<?php

namespace Tests\Support\Refund;

use App\Enums\MyFatoorah\AttemptStatus;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\PaymentAccountBinding;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsMyFatoorahSchema;

/**
 * The other half of a refund that goes back through a gateway: an operator sends the money on the gateway's own screen, before or after the refund
 * desk or an order page records what it was sent for. The screen, its route, the link and the refund's row are the shop's; only the gateway's answer
 * is made up.
 */
trait SendsMoneyBackThroughTheGateway
{
    use BuildsMyFatoorahSchema;
    use SellsPaysEditsAndGivesBack;

    /** The gateway these payments came through can send money back, from the screen the panel has for it. Only its own answer is made up. */
    protected function theGatewayCanSendMoneyBack(): void
    {
        if (!Schema::hasTable('addon_settings')) {
            Schema::create('addon_settings', function (Blueprint $table): void {
                $table->string('id', 36)->primary();
                $table->string('key_name')->nullable();
                $table->text('live_values')->nullable();
                $table->text('test_values')->nullable();
                $table->string('settings_type')->nullable();
                $table->string('mode')->default('test');
                $table->integer('is_active')->default(0);
                $table->text('additional_data')->nullable();
                $table->timestamps();
            });
        }
        $this->runMyFatoorahMigrations();

        config(['myfatoorah.enabled' => true, 'myfatoorah.http.max_retries' => 0, 'myfatoorah.http.retry_base_ms' => 1]);
        $keys = app(GatewayConfigRepository::class);
        $keys->save(active: true, mode: 'test', secrets: ['api_key' => 'test-api-key', 'webhook_secret' => 'test-webhook-secret'], secretsMode: 'test');
        $keys->forget();
        $this->thePaymentsWereTakenThroughThatGatewaysAccounts();

        Http::preventStrayRequests();
        Http::fake(['*/v3/refunds' => Http::response([
            'IsSuccess' => true, 'Message' => 'Refund Created Successfully!',
            'Data' => ['Refund' => ['Id' => 'RF-1', 'Reference' => '2026000001', 'Status' => 'Pending', 'InvoiceId' => 'INV-1']],
        ], 201)]);
    }

    /** A refund is refused on an account of another gateway, so the accounts and the payments stamped with them name this one. */
    private function thePaymentsWereTakenThroughThatGatewaysAccounts(): void
    {
        PaymentGatewayAccount::query()->get()->each(static function (PaymentGatewayAccount $account): void {
            $account->forceFill(['gateway' => GatewayConfigRepository::KEY])->save();
            app(GatewayAccountSecrets::class)->put(account: $account, secrets: ['api_key' => 'test-api-key', 'webhook_secret' => 'test-webhook-secret']);
        });
        DB::table('payment_requests')->get(['id', 'additional_data'])->each(static function (object $payment): void {
            $data = json_decode((string) $payment->additional_data, true);

            if (isset($data[PaymentAccountBinding::KEY])) {
                $data[PaymentAccountBinding::KEY]['gateway'] = GatewayConfigRepository::KEY;
                DB::table('payment_requests')->where('id', $payment->id)->update(['additional_data' => json_encode($data)]);
            }
        });
    }

    /** An operator sends money of one payment back on the gateway's own screen. */
    protected function sendBackThroughTheGateway(string $transaction, float $amount, string $comment = 'sent back'): TestResponse
    {
        $payment = DB::table('payment_requests')->where('transaction_id', $transaction)->sole();
        $attempt = MyFatoorahPaymentAttempt::query()->firstWhere('payment_request_id', $payment->id) ?? MyFatoorahPaymentAttempt::create([
            'payment_request_id' => $payment->id, 'attempt_number' => 1, 'external_identifier' => 'pk-' . $transaction,
            'expected_amount' => $payment->payment_amount, 'expected_currency' => $payment->currency_code,
            'captured_amount' => $payment->payment_amount, 'captured_currency' => $payment->currency_code,
            'status' => AttemptStatus::Paid->value, 'mode' => 'test', 'payment_id' => 'PAY-' . $transaction, 'invoice_id' => 'INV-' . $transaction,
            'verified_at' => now(), 'settled_at' => now(), 'hook_completed_at' => now(),
        ]);

        return $this->onThePanel('admin')
            ->post(route('admin.third-party.payment-method.myfatoorah.attempts.refund', $attempt->id), ['amount' => $amount, 'comment' => $comment]);
    }

    protected function dropWhatTheGatewayKeeps(): void
    {
        foreach (['myfatoorah_refunds', 'myfatoorah_webhook_events', 'myfatoorah_payment_attempts', 'addon_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
}
