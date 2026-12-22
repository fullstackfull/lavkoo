<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `seller_sla_breaches`, `approval_requests` and the two tables of a shop's webhooks, defined once for the tests that need them.
 *
 * None has a create migration in this repository: they arrive with the installation dump, as `payment_requests` does. So a test that needs
 * them has to build them, and the definition lives here rather than in each test -- two drifting copies of a table the dump owns is how a test
 * comes to pass against a shape production does not have. The columns are the ones `App\Models\SellerSlaBreach`, `App\Models\ApprovalRequest`,
 * `App\Models\SellerWebhook` and `App\Models\SellerWebhookDelivery` declare fillable or cast or their dispatcher sets, which is all the application
 * reads or writes.
 */
trait BuildsSellerIssueTables
{
    protected function createSellerSlaBreachesTable(): void
    {
        if (Schema::hasTable('seller_sla_breaches')) {
            return;
        }

        Schema::create('seller_sla_breaches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('metric');
            $table->decimal('threshold', 12, 4)->nullable();
            $table->decimal('actual_value', 12, 4)->nullable();
            $table->string('status')->default('open');
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
        });
    }

    protected function createApprovalRequestsTable(): void
    {
        if (Schema::hasTable('approval_requests')) {
            return;
        }

        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference')->unique();
            $table->string('workflow');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('status')->default('pending');
            $table->decimal('amount', 21, 12)->nullable();
            $table->string('currency', 8)->nullable();
            $table->unsignedInteger('required_approvals')->default(1);
            $table->unsignedInteger('approvals_count')->default(0);
            $table->string('requested_by_type')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->text('request_note')->nullable();
            $table->text('payload')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });
    }

    /** Where a shop asked to be told, and each attempt to tell it. */
    protected function createSellerWebhookTables(): void
    {
        if (!Schema::hasTable('seller_webhooks')) {
            Schema::create('seller_webhooks', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('seller_id');
                $table->string('name')->nullable();
                $table->string('url', 500);
                $table->text('events')->nullable();
                $table->string('secret');
                $table->string('status')->default('active');
                $table->unsignedInteger('consecutive_failures')->default(0);
                $table->timestamp('last_success_at')->nullable();
                $table->timestamp('last_failure_at')->nullable();
                $table->timestamp('disabled_at')->nullable();
                $table->string('disabled_reason')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('seller_webhook_deliveries')) {
            Schema::create('seller_webhook_deliveries', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('webhook_id');
                $table->unsignedBigInteger('seller_id');
                $table->string('event');
                $table->text('payload')->nullable();
                $table->string('status')->default('pending');
                $table->unsignedInteger('attempts')->default(0);
                $table->unsignedSmallInteger('response_code')->nullable();
                $table->text('response_body')->nullable();
                $table->string('error', 500)->nullable();
                $table->timestamp('next_attempt_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();
            });
        }
    }
}
