<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The sales the server tells to the houses the shop advertises with, and the key each of them gave for it. No table fits: `orders` is kept for years while the marks of a
 * browser have to be gone as soon as the sale is told, and `analytics_events` is thinned out by its age and knows nothing of who was told and how often it was tried.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ad_sales')) {
            Schema::create('ad_sales', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->unique();
                $table->string('market', 8)->nullable();
                // What the browser of the buyer carries of these houses. Encrypted, and emptied as soon as the sale is told.
                $table->text('marks')->nullable();
                $table->string('status', 16)->default('waiting');
                $table->unsignedTinyInteger('tried')->default(0);
                $table->json('answers')->nullable();
                $table->timestamps();

                $table->index(['status', 'updated_at'], 'ad_sales_waiting_idx');
            });
        }

        if (Schema::hasTable('analytic_scripts') && !Schema::hasColumn('analytic_scripts', 'server_key')) {
            Schema::table('analytic_scripts', static function (Blueprint $table): void {
                $table->text('server_key')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('analytic_scripts', 'server_key')) {
            Schema::table('analytic_scripts', static function (Blueprint $table): void {
                $table->dropColumn('server_key');
            });
        }
        Schema::dropIfExists('ad_sales');
    }
};
