<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Contracts\Repositories\AddFundBonusCategoriesRepositoryInterface;
use App\Models\AddFundBonusCategories;
use App\Models\Coupon;
use App\Services\Coupon\CouponsByTheirDays;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Markets\MarketRegister;
use App\Services\Storefront\StorefrontMarketRows;
use App\Utils\Helpers;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\TestCase;

/** The lists of coupons and the bonus of the wallet end by the clock of a market that was added, and by the clock of the platform in the others, as before. */
class CouponsAndBonusesKeepTheDayOfAnAddedMarketTest extends TestCase
{
    use BuildsTheRegisterOfMarkets;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['coupons', 'add_fund_bonus_categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('coupons', static function (Blueprint $table): void {
            $table->id();
            $table->string('code')->nullable();
            $table->string('storefront_country', 2)->nullable();
            $table->dateTime('start_date')->nullable();
            $table->dateTime('expire_date')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        Schema::create('add_fund_bonus_categories', static function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('storefront_country', 2)->nullable();
            $table->string('bonus_type', 50)->default('fixed');
            $table->decimal('bonus_amount', 14, 2)->default(0);
            $table->decimal('min_add_money_amount', 14, 2)->default(0);
            $table->decimal('max_bonus_amount', 40, 20)->nullable();
            $table->dateTime('start_date_time')->nullable();
            $table->dateTime('end_date_time')->nullable();
            $table->boolean('is_active')->default(1);
            $table->timestamps();
        });
        $this->beforeApplicationDestroyed(static fn () => array_map(Schema::dropIfExists(...), ['coupons', 'add_fund_bonus_categories']));
        $this->buildTheRegisterOfMarkets();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true]);
        $this->addMarket($this->egypt());
        app(StorefrontMarketRows::class)->forget();

        // Half past midnight on the platform's clock, and the evening before in Cairo.
        $this->travelTo(Carbon::parse('2026-07-11 00:30:00', (string) config('app.timezone')));
        $this->assertSame(['2026-07-10', '2026-07-11', '2026-07-11'], [DayOfTheMarket::todayIn('EG'), DayOfTheMarket::todayIn('SA'), DayOfTheMarket::todayIn(null)]);
        foreach (['EG', 'SA', null] as $market) {
            foreach ([['ENDS', '2026-07-01', '2026-07-10'], ['BEGINS', '2026-07-11', '2026-07-20']] as [$code, $start, $end]) {
                DB::table('coupons')->insert(['code' => $code . '-' . ($market ?? 'NONE'), 'storefront_country' => $market, 'start_date' => $start, 'expire_date' => $end]);
            }
        }
    }

    /** @return list<string> */
    private function shown(string $days): array
    {
        return CouponsByTheirDays::narrow(coupons: Coupon::query()->withoutGlobalScopes(), days: $days)->orderBy('id')->pluck('code')->all();
    }

    public function test_a_list_of_several_markets_judges_each_coupon_by_the_day_of_its_own(): void
    {
        $this->assertSame(['ENDS-EG', 'BEGINS-SA', 'BEGINS-NONE'], $this->shown(CouponsByTheirDays::RUNNING));
        $this->assertSame(['BEGINS-EG'], $this->shown(CouponsByTheirDays::COMING));
        $this->assertSame(['ENDS-SA', 'ENDS-NONE'], $this->shown(CouponsByTheirDays::OVER));
        $this->assertSame(['running' => 3, 'coming' => 1, 'over' => 2, 'on' => 6, 'off' => 0], CouponsByTheirDays::count(Coupon::query()->withoutGlobalScopes()));
        $this->assertSame(['ENDS-EG', 'BEGINS-EG', 'BEGINS-SA', 'BEGINS-NONE'], CouponsByTheirDays::notOver(Coupon::query()->withoutGlobalScopes())->orderBy('id')->pluck('code')->all());
    }

    public function test_without_an_added_market_every_coupon_is_judged_by_the_clock_of_the_platform(): void
    {
        DB::table('markets')->delete();
        $this->refreshApplicationOfTheRegister();

        $this->assertSame(['BEGINS-EG', 'BEGINS-SA', 'BEGINS-NONE'], $this->shown(CouponsByTheirDays::RUNNING));
        $this->assertSame(['sql' => '?', 'bindings' => ['2026-07-11']], DayOfTheMarket::ofTheRow('storefront_country'));
    }

    public function test_the_bonus_of_the_wallet_runs_until_midnight_of_its_market_and_is_switched_off_after_it(): void
    {
        $bonus = ['bonus_amount' => 5, 'min_add_money_amount' => 10, 'start_date_time' => '2026-07-01 00:00:00', 'end_date_time' => '2026-07-10 00:00:00'];
        DB::table('add_fund_bonus_categories')->insert([['title' => 'EG', 'storefront_country' => 'EG'] + $bonus, ['title' => 'SA', 'storefront_country' => 'SA'] + $bonus]);
        $given = static fn (string $market): float => withinTheMarketOf(market: $market, callback: static fn (): float => (float) Helpers::add_fund_to_wallet_bonus(50));
        $running = static fn (): array => AddFundBonusCategories::query()->withoutGlobalScopes()->where('is_active', 1)->pluck('title')->all();

        $this->assertSame([5.0, 0.0], [$given('EG'), $given('SA')]);
        app(AddFundBonusCategoriesRepositoryInterface::class)->updatePastDateStatus();
        $this->assertSame(['EG'], $running(), 'looking at the list does not end what still runs in Cairo');

        $this->travelTo(Carbon::parse('2026-07-11 00:30:00', 'Africa/Cairo'));
        $this->assertSame(0.0, $given('EG'));
        app(AddFundBonusCategoriesRepositoryInterface::class)->updatePastDateStatus();
        $this->assertSame([], $running());
    }

    private function refreshApplicationOfTheRegister(): void
    {
        app(MarketRegister::class)->applyToConfig();
    }
}
