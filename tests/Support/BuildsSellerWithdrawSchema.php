<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The minimal tables the seller withdraw paths read and write, shared by the SQLite feature tests and the MySQL concurrency tests, and
 * the rows those paths are driven against: a seller with a token, a wallet, a request, a withdrawal method and the currency model.
 *
 * On a real server the tables are dropped and rebuilt first, and only in a database whose name says it is a test database.
 */
trait BuildsSellerWithdrawSchema
{
    private const SELLER_WITHDRAW_TABLES = ['business_settings', 'currencies', 'sellers', 'seller_wallets', 'withdraw_requests', 'withdrawal_methods'];

    protected function buildSellerWithdrawSchema(): void
    {
        $this->dropSellerWithdrawTables();

        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code');
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('status')->default('approved');
            $table->text('auth_token')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_no')->nullable();
            $table->string('app_language')->nullable();
            $table->string('cm_firebase_token')->nullable();
            $table->string('remember_token')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('seller_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->decimal('total_earning', 40, 20)->default(0);
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('commission_given', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });

        $this->createTheWithdrawalTables();
    }

    /**
     * What a withdrawal writes and the methods it may name, apart from the store around them: a world that already has its sellers, their
     * wallets and its settings takes these two and drives the same withdrawal.
     */
    protected function createTheWithdrawalTables(): void
    {
        Schema::create('withdraw_requests', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('amount')->default(0);
            $table->unsignedBigInteger('withdrawal_method_id')->nullable();
            $table->json('withdrawal_method_fields')->nullable();
            $table->text('transaction_note')->nullable();
            $table->unsignedTinyInteger('approved')->default(0);
            $table->string('request_method_type')->nullable();
            $table->timestamps();
        });

        Schema::create('withdrawal_methods', static function (Blueprint $table): void {
            $table->id();
            $table->string('method_name');
            $table->text('method_fields')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('vendor_status')->default(true);
            $table->timestamps();
        });
    }

    protected function insertSeller(int $id, string $token): void
    {
        DB::table('sellers')->insert([
            'id' => $id, 'f_name' => 'Seller ' . $id, 'email' => "seller{$id}@example.test", 'password' => 'unused', 'status' => 'approved',
            'auth_token' => $token, 'bank_name' => 'Bank', 'account_no' => 'SA00', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function insertWallet(int $sellerId, float $totalEarning, float $pendingWithdraw): void
    {
        DB::table('seller_wallets')->insert([
            'seller_id' => $sellerId, 'total_earning' => $totalEarning, 'pending_withdraw' => $pendingWithdraw, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function insertRequest(int $id, int $sellerId, float $amount, int $approved, int $methodId = 1): void
    {
        DB::table('withdraw_requests')->insert([
            'id' => $id, 'seller_id' => $sellerId, 'amount' => $amount, 'withdrawal_method_id' => $methodId,
            'withdrawal_method_fields' => json_encode(['method_name' => 'Bank']), 'approved' => $approved, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A withdrawal method as an admin may have left it: offered to vendors, switched off, or kept from vendors. */
    protected function insertWithdrawalMethod(int $id, string $name, int $isActive = 1, int $vendorStatus = 1): void
    {
        DB::table('withdrawal_methods')->insert([
            'id' => $id, 'method_name' => $name, 'method_fields' => json_encode([['input_name' => 'account']]),
            'is_active' => $isActive, 'vendor_status' => $vendorStatus, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function useSingleCurrency(): void
    {
        $this->setBusinessSetting('currency_model', 'single_currency');
    }

    protected function useMultiCurrency(float $defaultRate): void
    {
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'USD', 'exchange_rate' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'code' => 'SAR', 'exchange_rate' => $defaultRate, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->setBusinessSetting('system_default_currency', '2');
        $this->setBusinessSetting('currency_model', 'multi_currency');
    }

    protected function setBusinessSetting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    protected function setWallet(int $sellerId, float $totalEarning, float $pendingWithdraw): void
    {
        DB::table('seller_wallets')->where('seller_id', $sellerId)->update(['total_earning' => $totalEarning, 'pending_withdraw' => $pendingWithdraw]);
    }

    /** @return array{total_earning: float, pending_withdraw: float} */
    protected function wallet(int $sellerId): array
    {
        $row = DB::table('seller_wallets')->where('seller_id', $sellerId)->first();

        return ['total_earning' => (float) $row->total_earning, 'pending_withdraw' => (float) $row->pending_withdraw];
    }

    /** @return array{seller_id: int, amount: float, approved: int}|null */
    protected function request(int $id): ?array
    {
        $row = DB::table('withdraw_requests')->where('id', $id)->first();

        return $row === null ? null : ['seller_id' => (int) $row->seller_id, 'amount' => (float) $row->amount, 'approved' => (int) $row->approved];
    }

    /** @return list<string> */
    protected function toastTypes(): array
    {
        return array_column(session('laravel-toaster-magic::messages', []), 'type');
    }

    protected function dropSellerWithdrawTables(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            return;
        }

        $database = (string) $connection->getDatabaseName();
        if (!app()->environment('testing') || !preg_match('/(^|_)test(s|ing)?($|_)/i', $database)) {
            throw new RuntimeException("Refusing to drop tables of '{$database}': the test database name must contain 'test' and APP_ENV must be 'testing'.");
        }

        foreach (self::SELLER_WITHDRAW_TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
}
