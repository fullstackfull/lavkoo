<?php

namespace Tests\Support;

use App\Models\PaymentRequest;
use App\Services\Payments\AuctionCommissionRegister;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * An installation that has the Auction add-on, as far as the platform's own code can see it: published where `getCheckAddonPublishedStatus()` looks, with the
 * classes of `tests/Fixtures/auction-addon/classes.php` and the columns the hooks write. The add-on's files stand in a directory of their own, because
 * other tests hold that `Modules/Auction` is not in this tree.
 */
trait StandsInForTheAuctionAddon
{
    use BuildsPaymentRequestsTable;

    private const TABLES_OF_THE_AUCTION_WORLD = ['auction_products', 'auction_transactions', 'auction_commission_payments', 'admin_wallets', AuctionCommissionRegister::TABLE];

    private ?string $installation = null;

    private ?string $basePathOfTheTree = null;

    protected function publishTheAuctionAddon(): void
    {
        require_once base_path('tests/Fixtures/auction-addon/classes.php');

        $this->installation = sys_get_temp_dir() . '/auction-addon-' . uniqid();
        File::ensureDirectoryExists("{$this->installation}/Modules/Auction/Addon");
        file_put_contents("{$this->installation}/Modules/Auction/Addon/info.php", "<?php return ['is_published' => 1];");
        $this->basePathOfTheTree = $this->app->basePath();
        $this->app->setBasePath($this->installation);
    }

    protected function withdrawTheAuctionAddon(): void
    {
        if ($this->installation !== null) {
            $this->app->setBasePath($this->basePathOfTheTree);
            File::deleteDirectory($this->installation);
            $this->installation = null;
        }
    }

    protected function buildTheAuctionTables(): void
    {
        $this->dropTheAuctionTables();
        $this->createPaymentRequestsTable(fresh: true);

        Schema::create('auction_products', function (Blueprint $table): void {
            $table->id();
            $table->string('owner_type');
            $table->unsignedBigInteger('owner_id');
            $table->decimal('admin_commission', 24, 3)->default(0);
            $table->boolean('admin_commission_given')->default(false);
            $table->timestamps();
        });
        Schema::create('auction_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('auction_product_id');
            $table->unsignedBigInteger('user_id');
            $table->string('type');
            $table->decimal('amount', 24, 3)->default(0);
            $table->string('payment_method')->nullable();
            $table->string('payment_status');
            $table->string('transaction_ref')->nullable();
            $table->timestamps();
        });
        Schema::create('auction_commission_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('auction_product_id');
            $table->string('owner_type');
            $table->unsignedBigInteger('owner_id');
            $table->decimal('amount', 24, 3)->default(0);
            $table->string('payment_method')->nullable();
            $table->string('payment_status');
            $table->string('transaction_ref')->nullable();
            $table->timestamps();
        });
        Schema::create('admin_wallets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('commission_earned', 40, 20)->default(0);
            $table->decimal('inhouse_earning', 40, 20)->default(0);
            $table->decimal('delivery_charge_earned', 40, 20)->default(0);
            $table->decimal('pending_amount', 40, 20)->default(0);
            $table->decimal('total_tax_collected', 40, 20)->default(0);
            $table->timestamps();
        });
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'commission_earned' => 100]);
    }

    protected function dropTheAuctionTables(): void
    {
        foreach (self::TABLES_OF_THE_AUCTION_WORLD as $table) {
            Schema::dropIfExists($table);
        }
    }

    protected function receiptsMigration(): object
    {
        return require $this->basePathOfTheTree() . '/database/migrations/2027_03_12_090000_create_auction_commission_receipts_table.php';
    }

    private function basePathOfTheTree(): string
    {
        return $this->basePathOfTheTree ?? $this->app->basePath();
    }

    protected function anAuctionProduct(float $commission = 12.5, string $ownerType = 'customer', int $ownerId = 7): int
    {
        return (int) DB::table('auction_products')->insertGetId(['owner_type' => $ownerType, 'owner_id' => $ownerId, 'admin_commission' => $commission]);
    }

    protected function aPaymentOfTheCommission(int $auctionProductId, string $reference, float $commission = 12.5, int $payer = 7, bool $isPaid = true): PaymentRequest
    {
        $id = (string) Str::uuid();
        DB::table('payment_requests')->insert([
            'id' => $id,
            'payer_id' => $payer,
            'payment_amount' => 47.0,
            'currency_code' => 'SAR',
            'payment_method' => 'stripe',
            'transaction_id' => $reference,
            'is_paid' => $isPaid ? 1 : 0,
            'additional_data' => json_encode(['auction_product_id' => $auctionProductId, 'base_amount' => $commission]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return PaymentRequest::findOrFail($id);
    }
}
