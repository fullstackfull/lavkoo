<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The two tables of the approval engine (Phase 3 — spec item 82), which the code has read since it was written and no migration ever created.
 *
 * Each is created in the shape its model already names, and only where it is absent: an installation that has them keeps its own, rows and
 * columns, untouched. The unique key of the decisions is the half that matters most. It is what makes "one person counts once" hold whatever
 * two requests do at the same moment; `ApprovalEngine` asks the same question under its lock, for a table that was made without the key.
 *
 * A stored `payout_dual_control_amount` starts to count where this creates them: until then no request could be opened, and from then on a payout
 * from that amount up waits for two administrators. A shop that has only one switches it off first, or with `gcc:second-approver:switch-off`.
 */
return new class extends Migration {
    private const REQUESTS = 'approval_requests';

    private const DECISIONS = 'approval_decisions';

    public function up(): void
    {
        if (!Schema::hasTable(self::REQUESTS)) {
            Schema::create(self::REQUESTS, function (Blueprint $table): void {
                $table->id();
                $table->string('reference', 32)->unique();
                $table->string('workflow', 64);
                $table->string('subject_type', 191)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('status', 16)->default('pending');
                $table->decimal('amount', 20, 6)->nullable();
                $table->string('currency', 8)->nullable();
                $table->unsignedInteger('required_approvals')->default(1);
                $table->unsignedInteger('approvals_count')->default(0);
                $table->string('requested_by_type', 32)->nullable();
                $table->unsignedBigInteger('requested_by')->nullable();
                $table->text('request_note')->nullable();
                $table->text('payload')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
                $table->timestamps();

                $table->index(['status', 'workflow'], 'approval_requests_status_workflow_index');
                $table->index(['workflow', 'subject_type', 'subject_id'], 'approval_requests_subject_index');
            });
        }

        if (!Schema::hasTable(self::DECISIONS)) {
            Schema::create(self::DECISIONS, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('approval_request_id');
                $table->string('decision', 16);
                $table->string('actor_type', 32);
                $table->unsignedBigInteger('actor_id');
                $table->string('actor_name', 191)->nullable();
                $table->text('note')->nullable();
                $table->timestamps();

                $table->unique(['approval_request_id', 'actor_type', 'actor_id'], 'approval_decisions_one_per_actor_unique');
            });
        }
    }

    /**
     * Refused while either table holds a row. A payout waits for its request to be approved, and a row of the decisions is the only record of
     * who agreed to what: dropping them would let the money out and forget who said so.
     */
    public function down(): void
    {
        foreach ([self::REQUESTS, self::DECISIONS] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("{$table} holds approvals. Rolling this migration back would forget who agreed to what.");
            }
        }

        Schema::dropIfExists(self::DECISIONS);
        Schema::dropIfExists(self::REQUESTS);
    }
};
