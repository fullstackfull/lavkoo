<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What is shown of paying later under a price: its settings in versions, a draft of each employee, plans a provider confirmed on paper, and its marks.
 *
 * No table that stands can hold them. `payment_settings_versions` decides who may be paid with and goes live with the money; what a page shows is
 * published, and taken back, without touching a way to pay, so it has versions of its own. A draft belongs to one employee, and a draft of the
 * gateways is published as a whole. A plan on paper needs its source, its dates and the second person who approved it, and no table knows any of them.
 * A logo is one file for a light and one for a dark ground with where it came from, which a row of `business_settings` or `addon_settings` cannot say.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!FinishedTable::stands('pay_plan_versions', lastKey: 'pay_plan_versions_market_number_unique')) {
            Schema::create('pay_plan_versions', static function (Blueprint $table): void {
                $table->id();
                $table->string('market', 16);
                $table->unsignedInteger('number');
                $table->longText('content');
                $table->string('words', 191)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();
                $table->unique(['market', 'number'], 'pay_plan_versions_market_number_unique');
            });
        }

        if (!FinishedTable::stands('pay_plan_drafts', lastKey: 'pay_plan_drafts_admin_market_unique')) {
            Schema::create('pay_plan_drafts', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('admin_id');
                $table->string('market', 16);
                $table->unsignedInteger('based_on');
                $table->longText('content');
                $table->timestamps();
                $table->unique(['admin_id', 'market'], 'pay_plan_drafts_admin_market_unique');
            });
        }

        if (!FinishedTable::stands('pay_plan_papers', lastKey: 'pay_plan_papers_gateway_market_index')) {
            Schema::create('pay_plan_papers', static function (Blueprint $table): void {
                $table->id();
                $table->string('gateway', 64);
                $table->string('market', 16);
                $table->string('currency', 3);
                $table->string('product', 64);
                $table->unsignedTinyInteger('payments');
                // The share of the first payment in hundredths; null where all of them are alike.
                $table->decimal('first_share', 12, 4)->nullable();
                // Who pays the last coins where the price does not divide. Null: then such a price has no plan.
                $table->string('remainder', 8)->nullable();
                $table->string('gap_unit', 8);
                $table->unsignedSmallInteger('gap_count');
                // Null says that the provider said nothing of a fee, which is not the same as none.
                $table->decimal('fees', 24, 3)->nullable();
                $table->decimal('minimum', 24, 3)->nullable();
                $table->decimal('maximum', 24, 3)->nullable();
                $table->date('valid_from');
                $table->date('valid_until');
                $table->string('source', 500);
                $table->string('terms_url', 500)->nullable();
                $table->unsignedBigInteger('written_by');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
                $table->index(['gateway', 'market', 'currency'], 'pay_plan_papers_gateway_market_index');
            });
        }

        if (!FinishedTable::stands('pay_plan_marks', lastKey: 'pay_plan_marks_gateway_unique')) {
            Schema::create('pay_plan_marks', static function (Blueprint $table): void {
                $table->id();
                $table->string('gateway', 64)->unique('pay_plan_marks_gateway_unique');
                $table->string('light', 191)->nullable();
                $table->string('dark', 191)->nullable();
                $table->string('source', 500);
                $table->string('terms', 500)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['pay_plan_marks', 'pay_plan_papers', 'pay_plan_drafts', 'pay_plan_versions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
