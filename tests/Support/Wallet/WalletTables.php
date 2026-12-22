<?php

namespace Tests\Support\Wallet;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The tables the customer wallet writers read and write, with the columns the wallet code uses.
 *
 * The money columns carry the precision the shipped schema carries after
 * 2026_05_07_000001_update_all_decimal_columns_to_40_20, because a narrower column here would round a figure the application
 * never rounds and the test would be measuring the helper.
 *
 * Changing them is refused on a non-SQLite connection unless the database name says it is a test database and APP_ENV is
 * testing, the same guard the address and MyFatoorah schema helpers use. A run pointed at a real database cannot drop its customers.
 */
final class WalletTables
{
    /** A clean set of tables, whatever the last test left behind. A real engine keeps them between tests; SQLite in memory does not. */
    public static function reset(): void
    {
        self::drop();
        self::create();
    }

    public static function create(): void
    {
        self::guardTestDatabase();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->decimal('wallet_balance', 40, 20)->default(0);
            $table->decimal('loyalty_point', 40, 20)->nullable()->default(0);
            $table->timestamps();
        });
        self::createLedger();
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code', 10);
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        Schema::create('add_fund_bonus_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('bonus_type', 50);
            $table->decimal('bonus_amount', 40, 20)->default(0);
            $table->decimal('min_add_money_amount', 40, 20)->default(0);
            $table->decimal('max_bonus_amount', 40, 20)->default(0);
            $table->dateTime('start_date_time')->nullable();
            $table->dateTime('end_date_time')->nullable();
            $table->boolean('is_active')->default(0);
            $table->timestamps();
        });
    }

    /** The ledger alone, for a test whose base case already builds the customers and the settings. */
    public static function createLedger(): void
    {
        self::guardTestDatabase();

        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->uuid('transaction_id');
            $table->decimal('credit', 40, 20)->default(0);
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('admin_bonus', 40, 20)->default(0);
            $table->decimal('balance', 40, 20)->default(0);
            $table->string('transaction_type', 191)->nullable();
            $table->string('reference', 191)->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });
    }

    public static function drop(): void
    {
        self::guardTestDatabase();

        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('add_fund_bonus_categories');
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('business_settings');
        Schema::dropIfExists('users');
    }

    public static function seedCustomer(int $customerId, float $walletBalance): void
    {
        DB::table('users')->insert([
            'id' => $customerId,
            'wallet_balance' => $walletBalance,
            'loyalty_point' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function setSetting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => $type],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()],
        );
        Cache::flush();
    }

    /** @return int the currency's id, which `system_default_currency` is set to when it is the default. */
    public static function addCurrency(string $code, float $exchangeRate): int
    {
        return (int) DB::table('currencies')->insertGetId([
            'name' => $code,
            'symbol' => $code,
            'code' => $code,
            'exchange_rate' => $exchangeRate,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A store of several currencies: its figures are kept in dollars and it sells in `code`, at so many of them to the dollar. */
    public static function sellIn(string $code, float $perDollar): void
    {
        $default = self::addCurrency(code: $code, exchangeRate: $perDollar);
        self::addCurrency(code: 'USD', exchangeRate: 1.0);
        self::setSetting('currency_model', 'multi_currency');
        self::setSetting('system_default_currency', (string) $default);
        self::forgetTheRateOfTheSession();
    }

    /** What a session remembers of the rates, which it goes on answering after they have moved. */
    public static function forgetTheRateOfTheSession(): void
    {
        session()->forget(['default', 'usd', 'system_default_currency_info']);
    }

    /** A live add-fund bonus band: everything from `minimumAmount` earns `amount`, as a percentage or a flat figure. */
    public static function addFundBonus(string $bonusType, float $amount, float $minimumAmount, float $maximumBonus): void
    {
        DB::table('add_fund_bonus_categories')->insert([
            'title' => 'test bonus',
            'bonus_type' => $bonusType,
            'bonus_amount' => $amount,
            'min_add_money_amount' => $minimumAmount,
            'max_bonus_amount' => $maximumBonus,
            'start_date_time' => now()->subDay(),
            'end_date_time' => now()->addDay(),
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return object the one ledger row, or the row at `$index` when a case wrote more than one. */
    public static function ledgerRow(int $index = 0): object
    {
        return DB::table('wallet_transactions')->orderBy('id')->get()[$index];
    }

    public static function walletBalance(int $customerId): float
    {
        return (float) DB::table('users')->where('id', $customerId)->value('wallet_balance');
    }

    public static function guardTestDatabase(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            return;
        }

        $database = (string) $connection->getDatabaseName();
        if (!app()->environment('testing') || !preg_match('/(^|_)test(s|ing)?($|_)/i', $database)) {
            throw new RuntimeException("Refusing to change the wallet tables of '{$database}': the test database name must contain 'test' and APP_ENV must be 'testing'.");
        }
    }
}
