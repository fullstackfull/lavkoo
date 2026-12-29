<?php

namespace Tests\Feature\Settings;

use App\Providers\ConfigServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\TestCase;

/**
 * Every shop went by the clock of Bangladesh, where the platform was first written, until somebody chose a time zone in its panel; and where one was chosen only
 * half of the platform followed: a sale was stamped on the new clock while the work of the night went on by the old one.
 */
final class AShopGoesByTheClockOfItsOwnCountryTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;

    private const ZONE = 'APP_TIMEZONE';

    protected function setUp(): void
    {
        parent::setUp();

        $zone = date_default_timezone_get();
        $named = $_SERVER[self::ZONE] ?? null;
        unset($_SERVER[self::ZONE], $_ENV[self::ZONE]);
        $this->beforeApplicationDestroyed(static function () use ($zone, $named): void {
            date_default_timezone_set($zone);
            unset($_ENV[self::ZONE]);
            $named === null ? null : $_SERVER[self::ZONE] = $named;
        });
    }

    /** @return array<string, array{string, string}> */
    public static function shops(): array
    {
        return ['Saudi Arabia' => ['SA', 'Asia/Riyadh'], 'Iraq' => ['IQ', 'Asia/Baghdad'], 'Syria' => ['SY', 'Asia/Damascus'], 'Kuwait' => ['KW', 'Asia/Kuwait']];
    }

    #[DataProvider('shops')]
    public function test_the_clock_is_that_of_the_country_until_another_is_chosen(string $country, string $zone): void
    {
        $this->nameTheCountry($country);

        $this->assertSame($zone, $this->zoneOfTheConfiguration());
    }

    public function test_the_server_may_name_the_clock_and_an_empty_line_names_none(): void
    {
        $this->nameTheCountry('IQ');

        $_SERVER[self::ZONE] = 'Europe/Berlin';
        $this->assertSame('Europe/Berlin', $this->zoneOfTheConfiguration());

        $_SERVER[self::ZONE] = '';
        $this->assertSame('Asia/Baghdad', $this->zoneOfTheConfiguration());
    }

    public function test_the_whole_platform_goes_by_the_time_zone_chosen_in_the_panel(): void
    {
        $this->startWhereThePanelSays('Asia/Damascus');

        $this->assertSame('Asia/Damascus', date_default_timezone_get(), 'what is stamped');
        $this->assertSame('Asia/Damascus', config('app.timezone'), 'what asks for the zone of the platform');
        $this->assertSame('Asia/Damascus', (new Schedule(config('app.timezone')))->command('list')->dailyAt('03:00')->timezone, 'the work of the night');
    }

    public function test_a_time_zone_nobody_knows_changes_neither_half(): void
    {
        $this->startWhereThePanelSays('Nowhere/At_all');

        $this->assertSame('Asia/Riyadh', date_default_timezone_get());
        $this->assertSame('Asia/Riyadh', config('app.timezone'));
    }

    private function zoneOfTheConfiguration(): string
    {
        return (require config_path('app.php'))['timezone'];
    }

    private function startWhereThePanelSays(string $zone): void
    {
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        DB::table('business_settings')->insert(['type' => 'timezone', 'value' => $zone]);
        config(['app.timezone' => 'Asia/Riyadh']);
        date_default_timezone_set('Asia/Riyadh');

        (new ConfigServiceProvider($this->app))->boot();
    }
}
