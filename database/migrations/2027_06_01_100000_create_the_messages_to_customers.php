<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the shop has to say to one customer about one thing, from the moment it happened to the moment it was said.
 *
 * The unique `once` is what keeps a thing from being said twice, whoever noticed it and however often. No text and no address stands here: both are read when the
 * message leaves.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customer_messages')) {
            Schema::create('customer_messages', static function (Blueprint $table): void {
                $table->id();
                $table->char('once', 64)->unique('customer_messages_once_unique');
                $table->string('kind', 40);
                $table->unsignedBigInteger('customer_id')->nullable();
                // The person whichever way they are known: the hash the consent record names them by.
                $table->char('recipient', 64);
                $table->string('market', 8)->nullable();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->text('facts')->nullable();
                $table->string('status', 16)->default('waiting');
                $table->string('reason', 40)->nullable();
                $table->string('channel', 16)->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('not_before')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('opened_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'not_before'], 'customer_messages_waiting_idx');
                $table->index(['recipient', 'kind', 'sent_at'], 'customer_messages_of_a_person_idx');
                $table->index(['kind', 'subject_id', 'status'], 'customer_messages_of_a_subject_idx');
                $table->index('customer_id', 'customer_messages_customer_idx');
            });
        }

        if (Schema::hasTable('restock_products') && !Schema::hasColumn('restock_products', 'told_at')) {
            Schema::table('restock_products', static function (Blueprint $table): void {
                $table->timestamp('told_at')->nullable();
                $table->index(['product_id', 'told_at'], 'restock_products_waiting_idx');
            });
        }

        if (Schema::hasTable('restock_product_customers') && !Schema::hasColumn('restock_product_customers', 'told_at')) {
            Schema::table('restock_product_customers', static function (Blueprint $table): void {
                $table->timestamp('told_at')->nullable();
                $table->index(['restock_product_id', 'told_at'], 'restock_customers_waiting_idx');
            });
        }
    }

    /** The requests that were answered go with the column that says so: without it they would stand as waiting again. */
    public function down(): void
    {
        foreach (['restock_product_customers' => 'restock_customers_waiting_idx', 'restock_products' => 'restock_products_waiting_idx'] as $table => $index) {
            if (Schema::hasColumn($table, 'told_at')) {
                DB::table($table)->whereNotNull('told_at')->delete();
                Schema::table($table, static function (Blueprint $blueprint) use ($index): void {
                    $blueprint->dropIndex($index);
                    $blueprint->dropColumn('told_at');
                });
            }
        }
        Schema::dropIfExists('customer_messages');
    }
};
