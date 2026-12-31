<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One piece of work on many products at once (their prices, their stock, a sheet that was brought) and a line for each product of it, which keeps what was
 * asked, what it was before and after, and why it was refused. A work that was cut off goes on where it stopped, and a change can be taken back from its lines.
 *
 * **Additive.** Two new tables, empty.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('product_works')) {
            Schema::create('product_works', static function (Blueprint $table): void {
                $table->id();
                $table->string('kind', 16);
                $table->string('state', 16)->default('waiting');
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->unsignedBigInteger('seller_id')->nullable()->index();
                $table->string('by_name', 120)->nullable();
                $table->json('settings');
                $table->unsignedInteger('total')->default(0);
                $table->unsignedInteger('done')->default(0);
                $table->unsignedInteger('refused')->default(0);
                $table->dateTime('finished_at')->nullable();
                $table->timestamps();
                $table->index(['state', 'updated_at'], 'product_works_that_wait_index');
            });
        }

        if (!Schema::hasTable('product_work_lines')) {
            Schema::create('product_work_lines', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('product_work_id')->constrained('product_works')->cascadeOnDelete();
                $table->unsignedBigInteger('product_id')->nullable()->index();
                $table->unsignedInteger('line')->nullable();
                $table->string('name', 191)->nullable();
                $table->string('state', 16)->default('waiting');
                $table->json('asked')->nullable();
                $table->json('change')->nullable();
                $table->string('reason', 191)->nullable();
                $table->timestamps();
                $table->index(['product_work_id', 'state'], 'product_work_lines_of_a_state_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_work_lines');
        Schema::dropIfExists('product_works');
    }
};
