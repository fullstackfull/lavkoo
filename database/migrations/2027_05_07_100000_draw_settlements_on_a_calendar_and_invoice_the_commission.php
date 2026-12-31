<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * On which days the settlements of a shop are drawn, and the invoices the platform writes to a shop for its commission.
 *
 * Both are read only while their switch in the panel is on. An invoice keeps everything its paper prints, so it reads the same when it is opened again,
 * and `(series_key, number)` is unique, so a number is never used twice.
 */
return new class extends Migration {
    private const CALENDARS = 'settlement_calendars';

    private const INVOICES = 'legal_entity_commission_invoices';

    public function up(): void
    {
        if (!Schema::hasTable(self::CALENDARS)) {
            Schema::create(self::CALENDARS, static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('seller_id');
                $table->string('seller_is', 20)->default('seller');
                // Empty while the shop follows the calendar of the platform.
                $table->string('rhythm', 20)->nullable();
                $table->unsignedTinyInteger('weekday')->nullable();
                $table->unsignedTinyInteger('day_of_month')->nullable();
                // The last day of the calendar that was looked after, whether or not there was anything to draw.
                $table->date('last_turn_on')->nullable();
                $table->timestamps();
                $table->unique(['seller_id', 'seller_is']);
            });
        }

        if (!Schema::hasTable(self::INVOICES)) {
            Schema::create(self::INVOICES, static function (Blueprint $table): void {
                $table->id();
                $table->string('series_key', 16);
                $table->unsignedBigInteger('number');
                $table->unsignedBigInteger('settlement_id')->unique('commission_invoices_settlement_unique');
                $table->string('settlement_reference', 60);
                $table->unsignedBigInteger('seller_id');
                $table->string('seller_is', 20)->default('seller');
                $table->unsignedBigInteger('legal_entity_id')->nullable()->index('commission_invoices_entity_index');
                $table->string('formatted', 64);
                $table->string('currency', 8);
                $table->decimal('charged', 24, 4);
                $table->decimal('given_back', 24, 4);
                $table->decimal('net_amount', 24, 4);
                $table->decimal('tax_percent', 8, 4)->default(0);
                $table->decimal('tax_amount', 24, 4)->default(0);
                $table->decimal('total_amount', 24, 4);
                $table->text('issuer');
                $table->text('recipient');
                $table->timestamp('period_start')->nullable();
                $table->timestamp('period_end')->nullable();
                $table->timestamp('allocated_at')->nullable();
                $table->timestamps();
                $table->unique(['series_key', 'number'], 'commission_invoices_series_number_unique');
                $table->index(['seller_id', 'seller_is'], 'commission_invoices_seller_index');
            });
        }
    }

    /** A number that was handed to a shop must not be given out again, so a table that holds any is not dropped. */
    public function down(): void
    {
        if (Schema::hasTable(self::INVOICES) && DB::table(self::INVOICES)->exists()) {
            throw new RuntimeException('Commission invoices have been issued. Rolling this migration back would forget their numbers and use them a second time.');
        }

        Schema::dropIfExists(self::INVOICES);
        Schema::dropIfExists(self::CALENDARS);
    }
};
