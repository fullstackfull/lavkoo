<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a shop tells of its products in fields of their own: ingredients, how to use, skin type. A name and a text are kept by language. Nothing is shown before the shop switches it on. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('product_facts')) {
            Schema::create('product_facts', function (Blueprint $table): void {
                $table->id();
                $table->json('names');
                $table->string('kind', 10)->default('words');
                $table->json('category_ids')->nullable();
                $table->boolean('may_narrow')->default(false);
                $table->boolean('is_on')->default(true);
                $table->unsignedInteger('place')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('product_fact_choices')) {
            Schema::create('product_fact_choices', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_fact_id')->index();
                $table->json('names');
                $table->unsignedInteger('place')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('product_fact_values')) {
            Schema::create('product_fact_values', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('product_fact_id');
                $table->unsignedBigInteger('product_fact_choice_id')->nullable();
                $table->json('words')->nullable();
                $table->timestamps();
                $table->index(['product_id', 'product_fact_id']);
                $table->index(['product_fact_choice_id', 'product_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_fact_values');
        Schema::dropIfExists('product_fact_choices');
        Schema::dropIfExists('product_facts');
    }
};
