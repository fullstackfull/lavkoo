<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which customer accounts were closed, and when: a number and a date, and nothing of the person. What is still open between the shop and the customer keeps their
 * conversations for a while, and the daily round reads here whose they are ({@see \App\Services\Privacy\ClosedAccounts}).
 */
return new class extends Migration {
    private const TABLE = 'closed_customer_accounts';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id')->unique();
            $table->timestamp('closed_at')->nullable()->useCurrent();
            // Whether the empty row in `users` was kept for what was open and for nothing else.
            $table->boolean('is_row_kept_for_what_is_open')->default(false);
            // Found later by what it had left behind, and cleared only while the rule of the panel is on.
            $table->boolean('was_closed_before_the_list')->default(false);
            $table->timestamp('settled_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
