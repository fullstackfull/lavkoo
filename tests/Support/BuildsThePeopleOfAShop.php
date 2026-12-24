<?php

namespace Tests\Support;

use App\Services\AuditLogger;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * A shop with an owner and staff who sign in to the real seller API, on top of the order-notification world, which has the push service faked and
 * the texts of the messages. The devices and the market grants come from their own migrations; the staff tables, which come from the installation
 * dump, are the shape `BuildsSellerMarketWorld` gives them.
 */
trait BuildsThePeopleOfAShop
{
    use BuildsAuditLogTable;

    protected const SHOP = 1;

    protected const ANOTHER_SHOP = 2;

    protected const OWNER = 'the-owner-of-shop-one-signed-in-to-the-app';

    protected const ANOTHER_OWNER = 'the-owner-of-shop-two-signed-in-to-the-app';

    protected const OWNERS_PHONE = 'phone-of-the-owner';

    protected const DEVICES_MIGRATION = 'migrations/2027_03_12_110000_create_seller_devices_table.php';

    protected function buildTheShops(): void
    {
        foreach ([
            'sellers' => ['l_name', 'phone', 'image', 'password', 'auth_token', 'cm_firebase_token_web', 'remember_token', 'bank_name', 'branch', 'account_no', 'holder_name'],
            'shops' => ['slug'],
        ] as $table => $columns) {
            Schema::table($table, static function (Blueprint $blueprint) use ($columns): void {
                foreach ($columns as $column) {
                    $blueprint->string($column)->nullable();
                }
            });
        }
        $this->buildTheStaffTables();
        $this->buildAuditLogTable();
        AuditLogger::forget();

        foreach ([self::SHOP => self::OWNER, self::ANOTHER_SHOP => self::ANOTHER_OWNER] as $id => $token) {
            DB::table('sellers')->insert([
                'id' => $id, 'f_name' => 'Owner ' . $id, 'status' => 'approved', 'email' => "owner{$id}@example.test", 'auth_token' => $token,
                'app_language' => 'en', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('shops')->insert(['seller_id' => $id, 'author_type' => 'vendor', 'name' => 'Pharmacy ' . $id, 'slug' => 'pharmacy-' . $id]);
        }
    }

    protected function buildTheStaffTables(): void
    {
        Schema::create('seller_roles', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('name');
            $table->text('permissions')->nullable();
            $table->string('status')->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('seller_staff', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('seller_role_id')->nullable();
            $table->string('name');
            $table->string('email');
            $table->string('password')->nullable();
            $table->string('auth_token')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
        Schema::create('seller_api_keys', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('created_by_staff_id')->nullable();
            $table->string('name');
            $table->string('prefix', 12);
            $table->string('token_hash');
            $table->text('scopes')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    protected function giveEachPersonPhonesOfTheirOwn(): void
    {
        (require database_path(self::DEVICES_MIGRATION))->up();
        config(['gcc.seller.staff_phones' => true]);
    }

    protected function useMarketGrants(): void
    {
        (require database_path('migrations/2026_12_10_100000_create_seller_market_scopes_table.php'))->up();
        config([SellerMarketScope::SWITCH => true]);
    }

    protected function grantTheMarket(string $country, int $staffId = SellerMarketScope::OWNER_STAFF_ID, ?int $roleId = null): void
    {
        DB::table(SellerMarketScope::TABLE)->insert([
            'seller_id' => self::SHOP, 'staff_id' => $staffId, 'country' => $country, 'seller_role_id' => $roleId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param list<string> $permissions */
    protected function insertARole(array $permissions, int $sellerId = self::SHOP): int
    {
        return DB::table('seller_roles')->insertGetId([
            'seller_id' => $sellerId, 'name' => 'Role', 'permissions' => json_encode($permissions), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * A staff member signed in to the seller app.
     *
     * @param list<string> $permissions
     *
     * @return array{id: int, session: string}
     */
    protected function staffWhoMay(array $permissions, string $name = 'cashier', int $sellerId = self::SHOP): array
    {
        $session = $name . '-of-shop-' . $sellerId . '-signed-in-to-the-seller-app';

        return ['session' => $session, 'id' => DB::table('seller_staff')->insertGetId([
            'seller_id' => $sellerId, 'seller_role_id' => $this->insertARole(permissions: $permissions, sellerId: $sellerId), 'name' => $name,
            'email' => $name . $sellerId . '@example.test', 'auth_token' => $session, 'created_at' => now(), 'updated_at' => now(),
        ])];
    }

    /** @param array<string, mixed> $data */
    protected function inTheSellerApp(string $session, string $method, string $uri, array $data = [], string $language = 'en'): TestResponse
    {
        // An earlier step that signed a customer in left their guard as the default one, and that guard takes the token of a request it cannot read.
        auth()->forgetGuards();
        auth()->shouldUse('web');

        return $this->withHeaders(['Authorization' => 'Bearer ' . $session, 'Accept' => 'application/json', 'lang' => $language])
            ->json($method, '/api/v3/seller/' . $uri, $data);
    }

    /** What the seller app does after every sign-in and on every start: a POST that names itself a PUT. */
    protected function registerThePhone(string $session, string $phone, string $language = 'en', array $more = []): TestResponse
    {
        return $this->inTheSellerApp($session, 'POST', 'cm-firebase-token', ['_method' => 'put', 'cm_firebase_token' => $phone] + $more, $language);
    }

    /** @return list<string> the phones and browsers that rang since the last call, each as often as it rang */
    protected function whatRang(): array
    {
        return array_column($this->whatWasSaid(), 'phone');
    }

    private int $pushesHeard = 0;

    /** @return list<array{phone: string, title: string, body: string}> */
    protected function whatWasSaid(): array
    {
        $new = array_slice($this->pushesSent(), $this->pushesHeard);
        $this->pushesHeard += count($new);

        return array_map(static fn (Request $push): array => [
            'phone' => $push['message']['token'], 'title' => $push['message']['notification']['title'], 'body' => $push['message']['notification']['body'],
        ], array_values(array_filter($new, static fn (Request $push): bool => isset($push['message']['token']))));
    }

    /** The push service was faked afresh, so what it has heard is counted from nothing. */
    protected function forgetWhatRang(): void
    {
        $this->pushesHeard = 0;
    }
}
