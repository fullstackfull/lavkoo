<?php

namespace Tests\Support;

use App\Models\Market;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The register of markets, built by its own migration and switched on, and three markets that exist in tests only: Egypt, which moves its clock twice a year;
 * Jordan, whose money has three decimals; and a second shop inside Egypt. None of them is known to any configuration or seeder of the platform.
 */
trait BuildsTheRegisterOfMarkets
{
    use BuildsStorefrontDecisionTables;

    private const REGISTRAR = 'Owner of the test world';

    protected function buildTheRegisterOfMarkets(bool $isOn = true): void
    {
        // Before the tables of a decision register theirs: what was registered first is undone first, and the settings have to be there still.
        $this->beforeApplicationDestroyed(static function (): void {
            Schema::dropIfExists('markets');
            if (Schema::hasTable('business_settings')) {
                DB::table('business_settings')->where('type', 'language')->delete();
            }
        });
        $migration = require base_path('database/migrations/2027_03_23_100000_create_markets_table.php');
        Schema::dropIfExists('markets');
        $migration->up();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_');
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'English', 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true],
            ['id' => 2, 'name' => 'Arabic', 'direction' => 'rtl', 'code' => 'sa', 'status' => 1, 'default' => false],
        ])]);
        clearWebConfigCacheKeys();
        LocalisedSettings::forget();

        config([MarketRegister::SWITCH => $isOn]);
    }

    /** @param array<string, mixed> $attributes */
    protected function addMarket(array $attributes): Market
    {
        return app(MarketRegisterWriter::class)->add(attributes: $attributes, by: self::REGISTRAR);
    }

    /** @return array<string, mixed> */
    protected function egypt(): array
    {
        return [
            'code' => 'EG', 'country' => 'EG', 'path' => 'eg', 'currency' => 'EGP', 'decimals' => 2,
            'name' => 'Egypt', 'names' => ['en' => 'Egypt', 'sa' => 'مصر'], 'timezone' => 'Africa/Cairo',
            'default_language' => 'sa', 'languages' => ['sa', 'en'],
            'phone' => ['country_code' => '20', 'national_length' => 10, 'trunk_zero' => true, 'pattern' => null],
            'postal_code_pattern' => '/^\d{5}$/', 'address_places' => 'free_text',
        ];
    }

    /** @return array<string, mixed> */
    protected function jordan(): array
    {
        return [
            'code' => 'JO', 'country' => 'JO', 'path' => 'jo', 'currency' => 'JOD', 'decimals' => 3,
            'name' => 'Jordan', 'names' => null, 'timezone' => 'Asia/Amman',
            'default_language' => 'sa', 'languages' => ['sa'],
            'phone' => ['country_code' => '962', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => '/^7\d{8}$/'],
            'postal_code_pattern' => null, 'address_places' => 'from_the_list',
        ];
    }

    /** @return array<string, mixed> */
    protected function wholesaleShopInEgypt(): array
    {
        return [...$this->egypt(), 'code' => 'XE', 'path' => 'eg-wholesale', 'name' => 'Egypt wholesale', 'names' => null, 'phone' => null, 'postal_code_pattern' => null, 'address_places' => null];
    }
}
