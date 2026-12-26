<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\Storefront\MarketSupportTelephone;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsPlatformMarketData;

/** The number an operator wrote for a market stands on that market's shop front; every other market, and every market while the switch is off, shows the platform's. */
class AMarketShowsItsOwnSupportTelephoneTest extends PlatformAdminTestCase
{
    use SeedsPlatformMarketData;

    private const SETTINGS = self::PREFIX . '/market-settings';

    private const OF_THE_PLATFORM = '+966 11 000 0000';

    private const OF_KUWAIT = '+965 1 800 100';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
        DB::table('business_settings')->updateOrInsert(['type' => 'company_phone'], ['value' => self::OF_THE_PLATFORM]);
        Cache::flush();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.own_support_telephone' => true]);
    }

    public function test_the_number_a_market_wrote_is_on_its_own_shop_front_alone(): void
    {
        $this->write(self::OF_KUWAIT);

        $this->assertSame(self::OF_KUWAIT, $this->shownIn('KW'));
        $this->assertSame(self::OF_THE_PLATFORM, $this->shownIn('AE'));
        $this->assertSame(self::OF_THE_PLATFORM, $this->shownIn('SA'));

        $foot = $this->theContactLinesOf('KW');
        $this->assertStringContainsString('tel:' . self::OF_KUWAIT, $foot);
        $this->assertStringNotContainsString(self::OF_THE_PLATFORM, $foot);
    }

    public function test_the_market_the_platform_started_in_may_write_its_own_too(): void
    {
        $this->write('+966 800 100 200', market: 'SA');

        $this->assertSame('+966 800 100 200', app(MarketSupportTelephone::class)->shown());
        $this->assertSame(self::OF_THE_PLATFORM, $this->shownIn('KW'));
    }

    public function test_a_number_that_was_cleared_gives_the_platforms_back(): void
    {
        $this->write(self::OF_KUWAIT);
        $this->write(null);

        $this->assertSame(self::OF_THE_PLATFORM, $this->shownIn('KW'));
    }

    public function test_while_the_switch_is_off_every_market_shows_the_platforms(): void
    {
        $this->assertFalse(filter_var(env('GCC_STOREFRONTS_OWN_SUPPORT_TELEPHONE', false), FILTER_VALIDATE_BOOLEAN), 'it ships off');
        config(['gcc.storefronts.own_support_telephone' => false]);
        $this->write(self::OF_KUWAIT);

        $this->assertSame(self::OF_THE_PLATFORM, $this->shownIn('KW'));
    }

    private function write(?string $number, string $market = 'KW'): void
    {
        $admin = $this->platformAdmin(['KW', 'SA'], grantOverrides: [
            'level' => PlatformAdminGrant::LEVEL_DAILY_OPERATIONS,
            'capabilities' => json_encode(PlatformAdminGrant::CAPABILITIES),
        ]);
        $this->postJson(self::SETTINGS . '?market=' . $market, ['setting' => 'support_telephone', 'value' => $number], $this->bearer($this->mintToken($admin)))->assertOk();
    }

    private function shownIn(string $market): string
    {
        return withinTheMarketOf(market: $market, callback: static fn (): string => app(MarketSupportTelephone::class)->shown());
    }

    private function theContactLinesOf(string $market): string
    {
        $lines = explode("@if ((\$whatsapp", file_get_contents(resource_path('themes/default/web-views/partials/_contact-lines.blade.php')))[0];

        return withinTheMarketOf(market: $market, callback: static fn (): string => Blade::render($lines));
    }
}
