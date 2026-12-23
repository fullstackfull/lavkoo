<?php

namespace Tests\Support;

use App\Models\ExperienceCampaign;
use App\Services\Commerce\CampaignCoupons;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Campaigns, in the shape the installation dump gives their table, and the coupons they name, from the migration of the links. */
trait BuildsCampaignCoupons
{
    protected function buildTheCampaignTables(): void
    {
        Schema::dropIfExists('experience_campaigns');
        Schema::create('experience_campaigns', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('status')->default('draft');
            $table->string('page')->default('home');
            $table->integer('priority')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->text('overrides')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2027_03_16_100000_create_experience_campaign_coupons_table.php'))->up();
        CampaignCoupons::forget();
        config([CampaignCoupons::SETTING => true]);
    }

    protected function dropTheCampaignTables(): void
    {
        Schema::dropIfExists(CampaignCoupons::TABLE);
        Schema::dropIfExists('experience_campaigns');
        CampaignCoupons::forget();
    }

    /** A campaign of this status, which names no market, and the coupon of this code as its one coupon. */
    protected function giveTheCouponToACampaign(string $code, string $status): ExperienceCampaign
    {
        $campaign = ExperienceCampaign::query()->create(['name' => 'Ramadan', 'status' => $status, 'page' => 'home', 'starts_at' => now()->subHour()]);
        DB::table(CampaignCoupons::TABLE)->insert(['experience_campaign_id' => $campaign->id, 'coupon_id' => DB::table('coupons')->where('code', $code)->value('id')]);

        return $campaign;
    }
}
