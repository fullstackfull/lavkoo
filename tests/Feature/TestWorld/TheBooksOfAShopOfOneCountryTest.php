<?php

declare(strict_types=1);

namespace Tests\Feature\TestWorld;

use App\Services\Storefront\HomeCountry;
use App\Services\TestWorld\WorldReconciliation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/** A shop of one country writes no country, no currency and no company on an order, for there is none to choose from. Its books called every new order a difference. */
class TheBooksOfAShopOfOneCountryTest extends TestCase
{
    private const AN_ORDER_OF_ITS_MARKET = 'An order is in the money and of the company of its market';

    private const THE_COMMISSION = 'The commission the platform holds is that of the delivered orders, less what was given back';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', static fn (mixed ...$parts): ?string => in_array(null, $parts, true) ? null : implode('', $parts));

        $market = static function (Blueprint $table): void {
            $table->string('storefront_country')->nullable();
            $table->string('currency_code')->nullable();
            $table->unsignedBigInteger('legal_entity_id')->nullable();
        };
        Schema::create('orders', static function (Blueprint $table) use ($market): void {
            $table->id();
            $market($table);
            $table->string('order_status')->default('delivered');
            $table->string('order_type')->default('default_type');
            $table->string('seller_is')->nullable()->default('seller');
            $table->decimal('admin_commission', 24, 10)->default(0);
        });
        Schema::create('order_details', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
        });
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->string('storefront_country');
        });
        Schema::create('legal_entities', static function (Blueprint $table): void {
            $table->id();
            $table->string('country');
        });
        Schema::create('wallet_transactions', static function (Blueprint $table) use ($market): void {
            $table->id();
            $market($table);
        });
        Schema::create('refund_transactions', static function (Blueprint $table) use ($market): void {
            $table->id();
            $market($table);
            $table->decimal('commission_given_back', 24, 10)->nullable();
        });
        Schema::create('admin_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->string('currency_code')->nullable();
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->decimal('commission_earned', 24, 10)->default(0);
        });
        Schema::create('legal_entity_invoice_numbers', static function (Blueprint $table): void {
            $table->id();
            $table->string('series_key');
            $table->unsignedBigInteger('number');
        });
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        DB::table('currencies')->insert(['id' => 7, 'code' => HomeCountry::currency()]);
        DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => '7']);
        DB::table('legal_entities')->insert([['id' => 1, 'country' => HomeCountry::code()], ['id' => 2, 'country' => 'QA']]);
    }

    public function test_an_order_that_names_no_country_is_the_shops_own_where_there_is_one_country(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        DB::table('orders')->insert(['id' => 1]);
        DB::table('orders')->insert(['id' => 2, 'storefront_country' => HomeCountry::code(), 'currency_code' => HomeCountry::currency(), 'legal_entity_id' => 1]);

        self::assertSame(['compared' => 2, 'differences' => 0, 'first' => ''], $this->answer(self::AN_ORDER_OF_ITS_MARKET));

        DB::table('orders')->insert(['id' => 3, 'storefront_country' => HomeCountry::code(), 'currency_code' => HomeCountry::currency(), 'legal_entity_id' => 2]);
        self::assertSame(['compared' => 3, 'differences' => 1, 'first' => 'row 3: ' . HomeCountry::code() . ' ' . HomeCountry::currency() . ', company of QA'], $this->answer(self::AN_ORDER_OF_ITS_MARKET));
    }

    public function test_where_there_are_several_countries_an_order_names_its_own(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        DB::table('orders')->insert(['id' => 1]);

        self::assertSame(['compared' => 1, 'differences' => 1, 'first' => 'row 1: no country no currency, company of nobody'], $this->answer(self::AN_ORDER_OF_ITS_MARKET));
    }

    public function test_the_commission_of_rows_that_name_no_currency_and_no_company_adds_up(): void
    {
        DB::table('admin_wallets')->insert([['id' => 1, 'legal_entity_id' => null, 'commission_earned' => 12], ['id' => 2, 'legal_entity_id' => 1, 'commission_earned' => 5]]);
        DB::table('orders')->insert([
            ['currency_code' => null, 'legal_entity_id' => null, 'admin_commission' => 10],
            ['currency_code' => HomeCountry::currency(), 'legal_entity_id' => null, 'admin_commission' => 6],
            ['currency_code' => HomeCountry::currency(), 'legal_entity_id' => 1, 'admin_commission' => 5],
        ]);
        DB::table('refund_transactions')->insert(['commission_given_back' => 4]);

        self::assertSame(['compared' => 2, 'differences' => 0, 'first' => ''], $this->answer(self::THE_COMMISSION));

        DB::table('admin_wallets')->where('id', 1)->update(['commission_earned' => 13]);
        self::assertSame(1, $this->answer(self::THE_COMMISSION)['differences']);
    }

    /** @return array{compared: int, differences: int, first: string} what the books say of one of their questions */
    private function answer(string $check): array
    {
        $books = app(WorldReconciliation::class);
        $answers = [...(new ReflectionMethod($books, 'owners'))->invoke($books), ...(new ReflectionMethod($books, 'money'))->invoke($books)];
        $answer = array_values(array_filter($answers, static fn (array $answer): bool => $answer['check'] === $check))[0];
        unset($answer['check']);

        return $answer;
    }
}
