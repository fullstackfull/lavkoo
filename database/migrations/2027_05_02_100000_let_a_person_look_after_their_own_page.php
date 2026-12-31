<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may sign in to look after a public page and what they asked to change on it. `profile_members` joins one account (`sellers`, status `member`) to one
 * profile and lists what this person may change; the invitation stands in it as a digest only. `profile_change_requests` holds the words, pictures, look and
 * goods a person wants, beside the page, until the administration approves them.
 *
 * **Additive.** Two new tables, empty: nobody is a member and nothing waits.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_members')) {
            Schema::create('profile_members', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('seller_id')->unique();
                $table->foreignId('profile_id')->unique()->constrained('public_profiles')->restrictOnDelete();
                $table->json('abilities');
                $table->string('state', 12)->default('invited');
                $table->char('invitation', 64)->nullable()->unique();
                $table->dateTime('invited_until')->nullable();
                $table->dateTime('joined_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('profile_change_requests')) {
            Schema::create('profile_change_requests', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('profile_id')->constrained('public_profiles')->cascadeOnDelete();
                $table->unsignedBigInteger('seller_id')->index();
                $table->string('state', 12)->default('draft');
                $table->json('content');
                $table->string('reason', 500)->nullable();
                $table->dateTime('sent_at')->nullable();
                $table->dateTime('decided_at')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamps();
                $table->index(['state', 'sent_at'], 'profile_change_requests_that_wait_index');
            });
        }
    }

    /** Who was let in, and what they wrote, exists nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        foreach (['profile_members', 'profile_change_requests'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("The people who look after their own page are kept in {$table}. Rolling this migration back would lose them.");
            }
        }

        Schema::dropIfExists('profile_change_requests');
        Schema::dropIfExists('profile_members');
    }
};
