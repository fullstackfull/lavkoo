<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The coupons a campaign offers: each redeems only while a campaign that names it runs in the coupon's own market
 * (App\Services\Commerce\CampaignCoupons). A row whose campaign is null is of a campaign that was deleted, and keeps its coupon closed.
 */
return new class extends Migration {
    private const TABLE = 'experience_campaign_coupons';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('experience_campaign_id')->nullable();
            $table->unsignedBigInteger('coupon_id')->index();
            $table->timestamps();
            $table->unique(['experience_campaign_id', 'coupon_id'], 'campaign_coupon_unique');
        });
    }

    /** Without its row a coupon is an ordinary one again and redeems outside its campaign, so a table that holds one is not dropped. */
    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('The table holds coupons that are kept to a campaign. Unlink or pause them before removing it.');
        }

        Schema::dropIfExists(self::TABLE);
    }
};
