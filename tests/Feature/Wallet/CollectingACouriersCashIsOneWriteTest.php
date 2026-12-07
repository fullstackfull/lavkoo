<?php

namespace Tests\Feature\Wallet;

use App\Enums\Wallet\CourierCashCollection;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManWalletController;
use App\Http\Requests\Vendor\DeliveryManWalletRequest;
use App\Models\Seller;
use App\Services\DeliveryManWalletService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\TestCase;

/**
 * Taking cash off a delivery man is ONE write: the ledger row and the balance, or neither (E-12).
 *
 * Three screens collect this cash -- the admin panel, the vendor panel and the seller app -- and all three read the wallet with nothing
 * holding it, compared the typed figure, wrote the `delivery_man_transactions` row and only THEN wrote `cash_in_hand` less the amount.
 * Two consequences, both of them money:
 *
 *  - Two collections sent together both passed the guard and both wrote a row, while the balance fell once, because the second write was
 *    worked out from the same stale read. The books then said twice as much cash had been handed over as the courier was holding, and the
 *    shop is the party out of pocket.
 *  - The row went in BEFORE the balance and outside any transaction, so a save that failed left a recorded hand-over that moved no money.
 *    The seller app answered `amount_receive_failed` with the row standing.
 *
 * `DeliveryManWalletService::collect()` is the one place that subtracts now: the wallet row is read under its own lock inside the
 * transaction that writes it, the row and the balance are written together, and whose courier it is, is asked under that same lock. The
 * screens keep their own converters and their own wording -- `TheRidersCashInHandMovesInOneMoneyTest` reads their source for that -- and
 * the RACE is in `tests/Feature/Concurrency/CourierCashCollectionConcurrencyTest`, which needs a real engine.
 */
class CollectingACouriersCashIsOneWriteTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;

    private const CASH_RECEIVE = 'delivery-man/cash-receive';

    private const COURIER = 7;

    private const OTHER_COURIER = 8;

    private const HELD = 500.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheLedger();
        $this->setSetting('currency_model', 'single_currency');
        $this->giveEachShopACourierHoldingCash();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('delivery_man_transactions');
        Schema::dropIfExists('deliveryman_wallets');
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    private function cashInHand(int $courier = self::COURIER): float
    {
        return (float) DB::table('deliveryman_wallets')->where('delivery_man_id', $courier)->value('cash_in_hand');
    }

    /** @return array{rows: int, collected: float} */
    private function theLedgerOf(int $courier = self::COURIER): array
    {
        $rows = DB::table('delivery_man_transactions')->where('delivery_man_id', $courier);

        return ['rows' => $rows->count(), 'collected' => (float) $rows->sum('credit')];
    }

    private function collect(float|int|string|null $amount, int $courier = self::COURIER, int $shop = self::SELLER): CourierCashCollection
    {
        return app(DeliveryManWalletService::class)->collect(
            deliveryManId: $courier,
            collectedBy: 'seller',
            collectorId: $shop,
            forSellerId: $shop,
            amountInBaseMoney: $amount,
        );
    }

    public function test_a_collection_writes_the_row_and_the_balance_together(): void
    {
        $this->sellerApi('POST', self::CASH_RECEIVE, ['deliveryman_id' => self::COURIER, 'amount' => 200])->assertOk();

        $this->assertSame(300.0, $this->cashInHand(), 'the courier is holding what is left');
        $this->assertSame(['rows' => 1, 'collected' => 200.0], $this->theLedgerOf(), 'and the ledger says exactly what left them');
    }

    /** The shop cannot collect the same cash twice: the second reads what the first took. */
    public function test_the_same_cash_cannot_be_collected_twice(): void
    {
        $this->sellerApi('POST', self::CASH_RECEIVE, ['deliveryman_id' => self::COURIER, 'amount' => self::HELD])->assertOk();
        $this->sellerApi('POST', self::CASH_RECEIVE, ['deliveryman_id' => self::COURIER, 'amount' => self::HELD])->assertStatus(403);

        $this->assertSame(0.0, $this->cashInHand(), 'the courier holds nothing');
        $this->assertSame(['rows' => 1, 'collected' => self::HELD], $this->theLedgerOf(), 'and one hand-over is recorded, not two');
    }

    public function test_more_than_the_courier_holds_writes_nothing(): void
    {
        $this->assertSame(CourierCashCollection::MoreThanCashInHand, $this->collect(self::HELD + 0.01));

        $this->assertSame(self::HELD, $this->cashInHand(), 'nothing left the courier');
        $this->assertSame(['rows' => 0, 'collected' => 0.0], $this->theLedgerOf(), 'and nothing was recorded');
    }

    /** @return array<string, array{float|int|string|null}> */
    public static function amountsThatAreNotAnAmount(): array
    {
        return ['zero' => [0], 'negative' => [-50], 'not a number' => ['all of it'], 'nothing at all' => [null]];
    }

    #[DataProvider('amountsThatAreNotAnAmount')]
    public function test_an_amount_that_is_not_an_amount_writes_nothing(float|int|string|null $amount): void
    {
        $this->assertSame(CourierCashCollection::NotAnAmount, $this->collect($amount));

        $this->assertSame(self::HELD, $this->cashInHand(), 'nothing left the courier for [' . var_export($amount, true) . ']');
        $this->assertSame(['rows' => 0, 'collected' => 0.0], $this->theLedgerOf(), 'and nothing was recorded');
    }

    public function test_a_courier_with_no_wallet_row_is_refused_rather_than_failing(): void
    {
        DB::table('deliveryman_wallets')->where('delivery_man_id', self::COURIER)->delete();

        $this->assertSame(CourierCashCollection::MoreThanCashInHand, $this->collect(10));
        $this->assertSame(['rows' => 0, 'collected' => 0.0], $this->theLedgerOf(), 'nothing was recorded');
    }

    /** Another shop's courier holds another shop's cash: the id a device sends does not make it collectable. */
    public function test_another_shops_courier_cannot_be_collected_from(): void
    {
        $this->assertSame(CourierCashCollection::NotThisSellersCourier, $this->collect(100, courier: self::OTHER_COURIER));

        $this->assertSame(self::HELD, $this->cashInHand(self::OTHER_COURIER), 'the other shop\'s courier still holds their cash');
        $this->assertSame(['rows' => 0, 'collected' => 0.0], $this->theLedgerOf(self::OTHER_COURIER), 'and nothing was recorded against them');
    }

    public function test_the_seller_app_refuses_another_shops_courier(): void
    {
        $this->sellerApi('POST', self::CASH_RECEIVE, ['deliveryman_id' => self::OTHER_COURIER, 'amount' => 100])->assertStatus(403);

        $this->assertSame(self::HELD, $this->cashInHand(self::OTHER_COURIER));
        $this->assertSame(['rows' => 0, 'collected' => 0.0], $this->theLedgerOf(self::OTHER_COURIER));
    }

    public function test_the_vendor_panel_refuses_another_shops_courier(): void
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER, 'f_name' => 'Shop']), 'seller');

        app(DeliveryManWalletController::class)->collectCash(
            DeliveryManWalletRequest::create('/', 'POST', ['amount' => 100]),
            self::OTHER_COURIER,
        );

        $this->assertSame(self::HELD, $this->cashInHand(self::OTHER_COURIER), 'the other shop\'s courier still holds their cash');
        $this->assertSame(['rows' => 0, 'collected' => 0.0], $this->theLedgerOf(self::OTHER_COURIER), 'and nothing was recorded against them');
    }

    /** The platform collects from any courier, which is what the admin screen does, and the row says the platform did it. */
    public function test_the_platform_may_collect_from_any_courier_and_the_row_says_so(): void
    {
        $collection = app(DeliveryManWalletService::class)->collect(
            deliveryManId: self::OTHER_COURIER,
            collectedBy: 'admin',
            collectorId: 0,
            forSellerId: null,
            amountInBaseMoney: 150,
        );

        $this->assertSame(CourierCashCollection::Collected, $collection);
        $this->assertSame(350.0, $this->cashInHand(self::OTHER_COURIER));
        $this->assertSame(
            ['user_id' => 0, 'user_type' => 'admin'],
            (array) DB::table('delivery_man_transactions')->where('delivery_man_id', self::OTHER_COURIER)->first(['user_id', 'user_type']),
            'the row names the platform rather than a shop',
        );
    }

    /**
     * The row names the shop that collected, and carries its own reference.
     *
     * The seller app signs its seller in with a bearer token rather than the `seller` guard, and the row's `user_id` came from asking that
     * guard: every collection through the app was recorded against user 0, which is what the admin screen writes. Two of the three
     * screens also left `transaction_id` empty, so a row had no reference of its own to be found by.
     */
    public function test_the_row_names_the_shop_that_collected_and_carries_a_reference(): void
    {
        $this->sellerApi('POST', self::CASH_RECEIVE, ['deliveryman_id' => self::COURIER, 'amount' => 120])->assertOk();

        $row = DB::table('delivery_man_transactions')->where('delivery_man_id', self::COURIER)->sole();

        $this->assertSame(['user_id' => self::SELLER, 'user_type' => 'seller'], ['user_id' => (int) $row->user_id, 'user_type' => $row->user_type]);
        $this->assertNotEmpty($row->transaction_id, 'the hand-over has a reference of its own');
        $this->assertSame('cash_in_hand', $row->transaction_type);
    }

    private function giveEachShopACourierHoldingCash(): void
    {
        foreach ([self::COURIER => self::SELLER, self::OTHER_COURIER => self::OTHER_SELLER] as $courier => $shop) {
            DB::table('delivery_men')->insert([
                'id' => $courier, 'seller_id' => $shop, 'f_name' => 'Rider', 'l_name' => (string) $courier,
                'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
            ]);
            DB::table('deliveryman_wallets')->insert([
                'delivery_man_id' => $courier, 'cash_in_hand' => self::HELD,
                'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
            ]);
        }
    }

    private function createTheLedger(): void
    {
        Schema::dropIfExists('deliveryman_wallets');
        Schema::dropIfExists('delivery_man_transactions');

        Schema::create('deliveryman_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('current_balance', 40, 20)->default(0);
            $table->decimal('cash_in_hand', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->decimal('total_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('delivery_man_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('delivery_man_id');
            $table->bigInteger('user_id');
            $table->string('user_type', 20);
            $table->uuid('transaction_id');
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('credit', 40, 20)->default(0);
            $table->string('transaction_type', 20);
            $table->timestamps();
        });

        // Whose courier this is, and how they are told. The world builds `delivery_men` without them.
        foreach (['seller_id', 'fcm_token', 'app_language'] as $column) {
            if (Schema::hasColumn('delivery_men', $column)) {
                continue;
            }

            Schema::table('delivery_men', static function (Blueprint $table) use ($column): void {
                $column === 'seller_id'
                    ? $table->unsignedBigInteger($column)->nullable()
                    : $table->string($column)->nullable();
            });
        }
    }

    private function setSetting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        clearWebConfigCacheKeys();
    }
}
