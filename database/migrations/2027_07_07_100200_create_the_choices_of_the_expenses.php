<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What only the owner of the shop can decide about its expenses, and what was prepared by such a decision.
 *
 * A setting holds the last answer only. Here every answer stays with its day, its person and its reason, and what was prepared names the answer it rests on, so that it can
 * still be explained after another was given.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('shop_expense_choices')) {
            Schema::create('shop_expense_choices', static function (Blueprint $table): void {
                $table->id();
                $table->string('country', 8);
                $table->string('question', 24);
                $table->string('answer', 24);
                $table->date('starts_on')->nullable();
                $table->text('facts')->nullable();
                $table->string('reason', 500);
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamps();
                $table->index(['country', 'question'], 'shop_expense_choices_standing_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_goods_parts')) {
            Schema::create('shop_expense_goods_parts', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->unsignedBigInteger('choice_id');
                $table->unsignedBigInteger('purchase_order_id');
                $table->unsignedBigInteger('purchase_order_item_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedInteger('quantity');
                // What the cost was divided by: the value or the quantity of the line.
                $table->decimal('weight', 20, 6);
                $table->string('currency', 8);
                $table->decimal('cost', 20, 6);
                $table->unsignedBigInteger('prepared_by')->nullable();
                $table->timestamps();
                $table->unique(['expense_id', 'purchase_order_item_id'], 'shop_expense_goods_once_unique');
                $table->index(['purchase_order_id'], 'shop_expense_goods_order_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_company_papers')) {
            Schema::create('shop_expense_company_papers', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->unsignedBigInteger('share_id')->unique('shop_expense_company_papers_once_unique');
                $table->unsignedBigInteger('choice_id');
                $table->string('from_country', 8);
                $table->string('to_country', 8);
                $table->string('currency', 8);
                $table->decimal('cost', 20, 6);
                $table->decimal('margin_percent', 14, 6)->default(0);
                $table->decimal('net', 20, 6);
                $table->unsignedBigInteger('prepared_by')->nullable();
                $table->timestamps();
                $table->index(['expense_id'], 'shop_expense_company_papers_expense_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['shop_expense_company_papers', 'shop_expense_goods_parts', 'shop_expense_choices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
