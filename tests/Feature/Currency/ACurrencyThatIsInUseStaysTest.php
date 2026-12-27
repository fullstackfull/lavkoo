<?php

namespace Tests\Feature\Currency;

use App\Http\Controllers\Admin\Settings\CurrencyController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

class ACurrencyThatIsInUseStaysTest extends TestCase
{
    use RestoresLanguageFiles;

    private const MONEY_OF_A_MARKET = 20;

    private const RECORDED_ON_AN_ORDER = 21;

    private const NOBODYS = 22;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'symbol', 'code'] as $column) {
                $table->string($column)->nullable();
            }
            $table->decimal('exchange_rate', 20, 8)->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('currency_code')->nullable();
        });
        foreach ([1 => 'SAR', self::MONEY_OF_A_MARKET => 'EGP', self::RECORDED_ON_AN_ORDER => 'SEK', self::NOBODYS => 'NOK'] as $id => $code) {
            DB::table('currencies')->insert(['id' => $id, 'name' => $code, 'symbol' => $code, 'code' => $code]);
        }
        DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => '1']);
        DB::table('orders')->insert(['currency_code' => 'SEK']);
        config(['gcc.storefronts.countries.EG' => ['path' => 'eg', 'currency' => 'EGP', 'active' => true]]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        foreach (['orders', 'currencies', 'business_settings'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_the_currency_of_a_market_and_one_that_orders_are_recorded_in_are_not_deleted(): void
    {
        foreach ([self::MONEY_OF_A_MARKET, self::RECORDED_ON_AN_ORDER] as $id) {
            app(CurrencyController::class)->delete(new Request(['id' => $id]));

            $this->assertTrue(DB::table('currencies')->where('id', $id)->exists());
        }
    }

    public function test_a_currency_nothing_is_counted_in_is_deleted(): void
    {
        app(CurrencyController::class)->delete(new Request(['id' => self::NOBODYS]));

        $this->assertFalse(DB::table('currencies')->where('id', self::NOBODYS)->exists());
    }

    public function test_a_currency_in_use_keeps_its_code_and_may_change_its_name(): void
    {
        $change = static fn (array $of): Request => new Request(['id' => self::MONEY_OF_A_MARKET, 'name' => 'Egyptian pound', 'symbol' => 'E£', 'exchange_rate' => 1] + $of);

        app(CurrencyController::class)->update($change(['code' => 'XYZ']));
        $this->assertSame('EGP', DB::table('currencies')->where('id', self::MONEY_OF_A_MARKET)->value('code'));

        app(CurrencyController::class)->update($change(['code' => 'EGP']));
        $this->assertSame('Egyptian pound', DB::table('currencies')->where('id', self::MONEY_OF_A_MARKET)->value('name'));
    }
}
