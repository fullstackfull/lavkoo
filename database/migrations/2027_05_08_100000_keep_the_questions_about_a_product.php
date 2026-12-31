<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What customers ask about a product and what the shop answers. Nobody but the shop reads a question before its answer was approved.
 * A review says what a buyer thought after an order and carries stars, a ticket is between one customer and the team: neither can wait for an answer, be approved and then stand on the page.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('product_questions')) {
            Schema::create('product_questions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('customer_id')->nullable()->index();
                $table->string('question', 500);
                $table->text('answer')->nullable();
                $table->string('answered_by', 10)->nullable();
                $table->unsignedBigInteger('answered_by_id')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->string('status', 10)->default('waiting');
                $table->timestamps();
                $table->index(['product_id', 'status']);
                $table->index(['status', 'id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_questions');
    }
};
