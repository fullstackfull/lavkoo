<?php

namespace Tests\Support\Payments;

use App\Enums\MyFatoorah\AttemptStatus;
use App\Models\Admin;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\PaymentAttempt;
use App\Services\AuditLogger;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Refund\NotHandedOver;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsMyFatoorahSchema;
use Tests\Support\Refund\RefundFlows;

/** The order of 100 riyals of {@see OpensTheRefundDeskOnTheEngine}, paid through MyFatoorah instead: its page of the panel sends any amount back. */
trait SendsMoneyBackFromThePageOfMyFatoorah
{
    use BuildsMyFatoorahSchema;
    use OpensTheRefundDeskOnTheEngine;
    use BuildsAuditLogTable;

    protected MyFatoorahPaymentAttempt $taken;

    protected function theOrderWasPaidThroughMyFatoorah(): void
    {
        $this->openTheRefundDeskOnTheEngine();
        $this->buildAuditLogTable();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        AuditLogger::forget();
        PaymentAttempt::query()->delete();
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
        if (!Schema::hasTable('addon_settings')) {
            $this->createAddonSettingsTable();
        }
        $this->runMyFatoorahMigrations();
        config(['myfatoorah.enabled' => true, 'myfatoorah.http.max_retries' => 0, 'myfatoorah.http.retry_base_ms' => 1]);
        $keys = app(GatewayConfigRepository::class);
        $keys->save(active: true, mode: 'test', secrets: ['api_key' => 'test-api-key', 'webhook_secret' => 'test-webhook-secret'], secretsMode: 'test');
        $keys->forget();
        $this->taken = MyFatoorahPaymentAttempt::query()->create([
            'payment_request_id' => $this->paid->payment_request_id, 'attempt_number' => 1, 'external_identifier' => 'pk-1', 'expected_amount' => '100.00',
            'expected_currency' => 'SAR', 'captured_amount' => '100.00', 'captured_currency' => 'SAR', 'status' => AttemptStatus::Paid->value, 'mode' => 'test',
            'payment_id' => 'PAY-1', 'invoice_id' => 'INV-1', 'verified_at' => now(), 'settled_at' => now(), 'hook_completed_at' => now(),
        ]);
        $this->myFatoorahAnswers();
    }

    protected function myFatoorahAnswers(bool $yes = true): void
    {
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake(['*/v3/refunds' => $yes
            ? Http::response(['IsSuccess' => true, 'Data' => ['Refund' => ['Id' => 'RF-1', 'Reference' => '2026000001', 'Status' => 'Pending']]], 201)
            : Http::response(['IsSuccess' => false, 'Message' => 'No', 'ValidationErrors' => [['Name' => 'Amount', 'Error' => 'No']]], 400)]);
    }

    /** @return array{amount: float, comment: string, not_handed_over: list<string>, why_not_handed_over: ?string} */
    protected function typedOnThePage(float $amount, array $ticked, ?string $why, string $comment): array
    {
        return ['amount' => $amount, 'comment' => $comment, NotHandedOver::RECORDS_FIELD => $ticked, NotHandedOver::REASON_FIELD => $why];
    }

    /** @param list<string> $ticked */
    protected function thePageSends(float $amount, array $ticked = [], ?string $why = null, string $comment = 'sent back', int $who = 1): TestResponse
    {
        $this->flushSession();

        return $this->actingAs(Admin::query()->findOrFail($who), 'admin')->post($this->thePageOfTheRefund(), $this->typedOnThePage($amount, $ticked, $why, $comment));
    }

    protected function thePageOfTheRefund(): string
    {
        return route('admin.third-party.payment-method.myfatoorah.attempts.refund', $this->taken->id);
    }

    /** The desk wrote that this much of the order was given back. */
    protected function theDeskWrote(float $amount, string $way): void
    {
        DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->update(['amount' => $amount]);
        $this->theDeskSays(paidBy: $way)->assertJsonMissingPath('error');
    }

    protected function theOrderIsCancelled(): void
    {
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['order_status' => 'canceled', 'payment_status' => 'paid']);
    }

    /** @return list<float> what MyFatoorah was asked for and did not refuse */
    protected function sentBack(): array
    {
        return DB::table('myfatoorah_refunds')->where('status', '!=', 'failed')->orderBy('id')->pluck('amount')->map(static fn (mixed $amount): float => (float) $amount)->all();
    }
}
