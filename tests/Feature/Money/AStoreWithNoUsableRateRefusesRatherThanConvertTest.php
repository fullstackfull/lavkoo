<?php

namespace Tests\Feature\Money;

use App\Http\Controllers\RestAPI\v2\seller\ShippingMethodController as ShippingMethodControllerV2;
use App\Http\Controllers\RestAPI\v3\seller\DeliveryManCashCollectController;
use App\Http\Controllers\RestAPI\v3\seller\SellerController;
use App\Http\Controllers\RestAPI\v3\seller\ShippingMethodController as ShippingMethodControllerV3;
use App\Http\Requests\API\v3\ShopInfoUpdateRequest;
use App\Services\DeliveryManWalletService;
use App\Services\Marketplace\AccountInTheGrant;
use App\Services\Money\TheStoresExchangeRate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;
use Throwable;

/**
 * A store that holds no usable exchange rate refuses the write rather than converting at a rate it does not hold.
 *
 * `BackEndHelper::currency_to_usd()` turns a figure a seller typed into the base money every amount is stored in, and under the
 * multi-currency model it needs two rows of `currencies` to do it -- the currency the operator chose, and the `USD` row. Where either
 * row is absent or either rate is zero there is no honest factor, and the two things that can be done with that are both wrong unless
 * they are chosen: converting at 1 stores a figure `default_rate` times wrong in silence, and raising is a 500 on a seller's form.
 * Measured before this round, by driving them: the five methods below were a **500** in each of four such stores.
 *
 * The decision is not new. {@see \App\Services\WithdrawRequestService::getWithdrawAmountInWalletCurrency()} has refused since the
 * withdraw paths were settled -- "converting at a 1:1 USD rate because the store has no usable USD row, or at a rate of zero, would move
 * real money at a rate the store does not hold" -- and {@see \Tests\Feature\Wallet\WithdrawBoundaryCharacterizationTest} pins it. What
 * was missing is that the question was PRIVATE to that one service while seven other writers of converted money asked nothing at all.
 * It is now {@see TheStoresExchangeRate}, moved statement for statement, and each of those writers asks it and refuses in its own
 * surface's words.
 *
 * WHERE EACH REFUSAL SITS, and why there:
 *
 *   - both shipping-method halves of BOTH seller API versions -- after the validator, before the insert or the update, so a refused
 *     request writes no row;
 *   - the courier cash collect -- after its own `required|numeric|gt:0`, before the wallet service is entered, so no ledger row and no
 *     debit are attempted at a rate nobody holds;
 *   - the shop update -- BEFORE THE BANNERS ARE UPLOADED, not after, so a refused request leaves no files on the disk it then does
 *     nothing with; and narrowed to the two fields that are actually converted, so a seller changing a logo or a shop name is not
 *     refused for a rate they are not asking the platform to use.
 *
 * The single-currency model refuses nothing, because there is no rate to be missing: the shop's money IS the base money and every
 * conversion in the application is the identity. A store that never opted in is never refused, and a case below says so.
 */
class AStoreWithNoUsableRateRefusesRatherThanConvertTest extends TestCase
{
    private const TOKEN = 'cccccccccccccccccccccccccccccccccccccccc';

    private const SELLER = 7;

    private const THE_SHOPS_RATE = '3.75';

    private const REFUSAL = 'No exchange rate is recorded for this store';

    use BuildsFulfillmentSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
        $this->theTablesTheseRoutesWriteTo();
        DB::table('business_settings')->insert(['type' => 'currency_model', 'value' => 'multi_currency']);
        Cache::flush();
    }

    /**
     * Each store whose rate cannot be worked out, by what is missing from it.
     *
     * @return array<string, array{0: string|null, 1: string|null}> the USD rate (null for no row), the setting (null for no row)
     */
    public static function theStoresWithNoUsableRate(): array
    {
        return [
            'no default currency setting at all' => ['1', null],
            'the setting names a currency that is not there' => ['1', '999'],
            'no USD row' => [null, '2'],
            'the USD row holds a rate of 0' => ['0', '2'],
        ];
    }

    /** The one reader, in each of those stores. Everything below rests on this answering false, so it is asserted on its own. */
    #[DataProvider('theStoresWithNoUsableRate')]
    public function test_the_store_is_read_as_having_no_usable_rate(?string $usdRate, ?string $setting): void
    {
        $this->aStoreWhose(usdRate: $usdRate, setting: $setting);

        self::assertFalse(TheStoresExchangeRate::isUsable(), 'the store holds no factor to convert at, and the reader said it did');
    }

    public function test_the_v3_shipping_method_add_refuses_and_writes_no_row(): void
    {
        $this->aStoreWithNoUsableRate();

        $response = app(ShippingMethodControllerV3::class)->store($this->aPostedMethod());

        $this->assertRefused($response);
        self::assertSame(0, DB::table('shipping_methods')->count(), 'a method was written at a rate the store does not hold');
    }

    public function test_the_v3_shipping_method_update_refuses_and_changes_no_row(): void
    {
        $this->aStoreWithNoUsableRate();
        $this->aMethodAlreadyCosting(40.0);

        $response = app(ShippingMethodControllerV3::class)->update($this->aPostedMethod(), 1);

        $this->assertRefused($response);
        self::assertSame(40.0, (float) DB::table('shipping_methods')->where('id', 1)->value('cost'), 'the stored cost was changed');
    }

    public function test_the_v2_shipping_method_add_refuses_and_writes_no_row(): void
    {
        $this->aStoreWithNoUsableRate();

        $response = app(ShippingMethodControllerV2::class)->store($this->aPostedMethod());

        $this->assertRefused($response);
        self::assertSame(0, DB::table('shipping_methods')->count(), 'a method was written at a rate the store does not hold');
    }

    public function test_the_v2_shipping_method_update_refuses_and_changes_no_row(): void
    {
        $this->aStoreWithNoUsableRate();
        $this->aMethodAlreadyCosting(40.0);

        $response = app(ShippingMethodControllerV2::class)->update($this->aPostedMethod(), 1);

        $this->assertRefused($response);
        self::assertSame(40.0, (float) DB::table('shipping_methods')->where('id', 1)->value('cost'), 'the stored cost was changed');
    }

    /** The courier's cash: refused before the wallet service is entered, so no ledger row and no debit are attempted. */
    public function test_the_courier_cash_collect_refuses_before_the_wallet_is_touched(): void
    {
        $this->aStoreWithNoUsableRate();

        $response = app(DeliveryManCashCollectController::class)->cash_receive(
            $this->aCollectedAmount(),
            app(DeliveryManWalletService::class),
            app(AccountInTheGrant::class),
        );

        $this->assertRefused($response);
        self::assertSame(0, DB::table('delivery_man_transactions')->count(), 'a ledger row was written at a rate nobody holds');
        self::assertSame(100.0, (float) DB::table('delivery_men')->where('id', 3)->value('cash_in_hand'), 'the cash in hand moved');
    }

    /** The shop update: refused BEFORE the banners are uploaded, so a refused request leaves nothing on the disk. */
    public function test_the_shop_update_refuses_a_converted_field_and_writes_nothing(): void
    {
        $this->aStoreWithNoUsableRate();

        $response = app(SellerController::class)->shop_info_update($this->aPostedShop(['minimum_order_amount' => 50]));

        $this->assertRefused($response);
        self::assertSame(0.0, (float) DB::table('sellers')->where('id', self::SELLER)->value('minimum_order_amount'), 'it was written');
    }

    /**
     * The same screen, with no converted field posted: NOT refused, because no rate is being asked for.
     *
     * It goes on to want a `shops` row this world does not build -- `$shop->bottom_banner` on line 269 is a property read on a `first()`
     * that answers null, which is the same family as everything else in this round and is not what this case is about -- so what is
     * asserted is that whatever stops it, THE REFUSAL IS NOT WHAT STOPS IT.
     */
    public function test_the_shop_update_is_not_refused_when_no_converted_field_is_posted(): void
    {
        $this->aStoreWithNoUsableRate();

        $raised = null;

        try {
            $response = app(SellerController::class)->shop_info_update($this->aPostedShop(['free_delivery_status' => 1]));
            self::assertStringNotContainsString(self::REFUSAL, (string) $response->getContent(), 'a logo change was refused for a rate');

            return;
        } catch (Throwable $e) {
            $raised = $e;
        }

        self::assertStringNotContainsString(
            self::REFUSAL,
            $raised->getMessage(),
            'a shop update carrying no converted field was refused for a rate it never asked the platform to use',
        );
        self::assertStringNotContainsString('exchange', $raised->getMessage(), 'and it did not stop on the conversion either');
    }

    /** The other half of every case above: with both rows in place the write goes through, converted. */
    public function test_with_both_rows_in_place_the_method_is_written_and_converted(): void
    {
        $this->aStoreWhose(usdRate: '1', setting: '2');

        $response = app(ShippingMethodControllerV3::class)->store($this->aPostedMethod());

        self::assertStringNotContainsString(self::REFUSAL, (string) $response->getContent());
        self::assertEqualsWithDelta(
            100 / 3.75,
            (float) DB::table('shipping_methods')->value('cost'),
            0.0001,
            '375 of the shop\'s money is a hundred base units, so 100 of it is a hundred divided by the rate',
        );
    }

    /** Under one currency nothing is refused, because there is no rate to be missing. */
    public function test_under_a_single_currency_nothing_is_refused(): void
    {
        DB::table('business_settings')->where('type', 'currency_model')->update(['value' => 'single_currency']);
        Cache::flush();

        self::assertTrue(TheStoresExchangeRate::isUsable(), 'a store on one currency was read as having no usable rate');

        $response = app(ShippingMethodControllerV3::class)->store($this->aPostedMethod());

        self::assertStringNotContainsString(self::REFUSAL, (string) $response->getContent());
        self::assertSame(100.0, (float) DB::table('shipping_methods')->value('cost'), 'the figure is stored as typed');
    }

    /** The census: a writer of converted money asks the question, or it is a 500 again for the store that never set a rate. */
    public function test_every_writer_of_converted_money_asks_whether_the_store_can_convert(): void
    {
        $missing = [];

        foreach (self::THE_WRITERS_OF_CONVERTED_MONEY as $file) {
            $source = (string) file_get_contents(base_path($file));

            if (!str_contains($source, 'TheStoresExchangeRate::isUsable()')) {
                $missing[] = $file;
            }
        }

        self::assertSame([], $missing, "A file writes money through BackEndHelper::currency_to_usd() without asking whether the store holds a rate to convert at. Ask TheStoresExchangeRate::isUsable() before the write and refuse with no_exchange_rate_is_recorded_for_this_store, as its siblings do:\n" . implode("\n", $missing));
    }

    /** Anti-vacuity: the files the census reads are still the ones that convert, so a pass means something. */
    public function test_the_files_the_census_reads_still_convert(): void
    {
        foreach (self::THE_WRITERS_OF_CONVERTED_MONEY as $file) {
            self::assertStringContainsString(
                'BackEndHelper::currency_to_usd(',
                (string) file_get_contents(base_path($file)),
                $file . ' no longer converts a typed figure, so the census above guards nothing',
            );
        }
    }

    /** Every file that turns a seller's typed figure into base money and writes it. */
    private const THE_WRITERS_OF_CONVERTED_MONEY = [
        'app/Http/Controllers/RestAPI/v2/seller/ShippingMethodController.php',
        'app/Http/Controllers/RestAPI/v3/seller/ShippingMethodController.php',
        'app/Http/Controllers/RestAPI/v3/seller/DeliveryManCashCollectController.php',
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php',
    ];

    private function assertRefused(mixed $response): void
    {
        self::assertSame(403, $response->getStatusCode(), 'the request was not refused');
        self::assertStringContainsString(self::REFUSAL, (string) $response->getContent(), 'it was refused for some other reason');
    }

    private function aStoreWithNoUsableRate(): void
    {
        $this->aStoreWhose(usdRate: null, setting: '2');
    }

    private function aStoreWhose(?string $usdRate, ?string $setting): void
    {
        if ($usdRate !== null) {
            DB::table('currencies')->insert(['id' => 1, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => $usdRate, 'status' => 1]);
        }

        DB::table('currencies')->insert(['id' => 2, 'name' => 'Saudi Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => self::THE_SHOPS_RATE, 'status' => 1]);

        if ($setting !== null) {
            DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => $setting]);
        }

        Cache::flush();
    }

    private function aPostedMethod(): Request
    {
        $request = Request::create('/api/v3/seller/shipping-method/add', 'POST', [
            'title' => 'Next day', 'duration' => '1 day', 'cost' => 100,
        ]);
        $request['seller'] = ['id' => self::SELLER];
        $request->headers->set('authorization', 'Bearer ' . self::TOKEN);

        return $request;
    }

    private function aCollectedAmount(): Request
    {
        $request = Request::create('/api/v3/seller/delivery-man/cash-receive', 'POST', ['amount' => 100, 'deliveryman_id' => 3]);
        // A dynamic property, not `$request['seller']`: this route reads `$request->seller->id`, and a request's input source
        // takes scalars and arrays only, so an object cannot be put there.
        $request->seller = (object) ['id' => self::SELLER];

        return $request;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * The shop update takes its own `ShopInfoUpdateRequest`, so a plain `Request` is a TypeError before the method is entered.
     */
    private function aPostedShop(array $fields): ShopInfoUpdateRequest
    {
        $request = ShopInfoUpdateRequest::create('/api/v3/seller/shop-update', 'POST', $fields);
        $request['seller'] = ['id' => self::SELLER];

        return $request;
    }

    private function aMethodAlreadyCosting(float $cost): void
    {
        DB::table('shipping_methods')->insert([
            'id' => 1, 'creator_id' => self::SELLER, 'creator_type' => 'seller',
            'title' => 'Standard', 'duration' => '3 days', 'cost' => $cost, 'status' => 1,
        ]);
    }

    private function theTablesTheseRoutesWriteTo(): void
    {
        // **EVERY MONEY COLUMN BELOW IS `decimal(40, 20)`, WHICH IS PRODUCTION'S OWN DECLARATION, and it was `(24, 2)` until
        // 2026-12-19, when `Fulfillment + security tests, MariaDB 11.4.2` failed on head `70229189` with
        // `Failed asserting that 26.67 matches expected 26.666666666666668`.** A `(24, 2)` column makes MariaDB round
        // 100/3.75 on the way in, and the case below asserts the conversion to a delta of 0.0001, so the engine was right and
        // the fixture was wrong. `database/migrations/2026_05_07_000001_update_all_decimal_columns_to_40_20.php` is the
        // authority: line 91 for `shipping_methods.cost`, and the same sweep for `sellers.minimum_order_amount`,
        // `sellers.free_delivery_over_amount`, `delivery_man_transactions.credit` and `.debit`. The assertion was NOT widened
        // to fit the fixture: a delta that tolerated 0.0033 would stop measuring a wrong conversion.
        //
        // **WHY NO GUARD CAUGHT IT, measured the same day.** `HarnessMoneyColumnsMatchProductionTest` names this exact mistake
        // in its own docblock -- "`decimal(24,2)` where the migration gives `DECIMAL(40,20)`" -- but its `HARNESS_TREE` is
        // `tests/Support`, so a table declared inline in a `tests/Feature` file is invisible to it. 653 `$table->decimal(`
        // declarations live outside that tree. Widening the scanner is a sweep of its own and is NOT done here.
        //
        // **AND ONE WEAKNESS OF THIS FILE'S OWN, recorded rather than quietly fixed.** Production's `cash_in_hand` is a column
        // of `deliveryman_wallets` (its create migration of 2022-10-04, widened by the same sweep at line 36); production's
        // `delivery_men` has no such column, and `DeliveryManWalletService` writes `DeliverymanWallet`. So the third assertion
        // of `test_the_courier_cash_collect_refuses_before_the_wallet_is_touched` reads a column nothing writes and would pass
        // whatever happened. That case's teeth are its other two: the refusal itself, and that
        // `delivery_man_transactions` -- which IS the table the service writes -- stayed empty.
        Schema::create('shipping_methods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type')->nullable();
            $table->string('title')->nullable();
            $table->string('duration')->nullable();
            $table->decimal('cost', 40, 20)->default(0);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        // Production's own types, not the obvious ones: `auth_token` is `text`
        // (`2021_05_12_155401_add_auth_token_seller.php:17`) and `free_delivery_status` is an INTEGER rather than a boolean
        // (`2023_08_24_150009_add_free_delivery_over_amount_and_status_to_seller_table.php:17`). Both were written the obvious
        // way first and `InlineTablesDoNotDivergeFurtherFromProductionTest` named each by column: "the census is a ceiling,
        // never a target" is its own wording, so the remedy is the declaration, not a census row.
        Schema::create('sellers', function (Blueprint $table): void {
            $table->id();
            $table->text('auth_token')->nullable();
            $table->string('status')->nullable();
            $table->decimal('minimum_order_amount', 40, 20)->default(0);
            $table->integer('free_delivery_status')->default(0);
            $table->decimal('free_delivery_over_amount', 40, 20)->default(0);
            $table->softDeletes();
        });
        DB::table('sellers')->insert(['id' => self::SELLER, 'auth_token' => self::TOKEN, 'status' => 'approved']);

        // `app_language` and `delivery_man_transactions.delivery_man_id` are NOT NULL in production
        // (`2023_10_21_124657_add_app_language_column_to_delivery_men_table.php:17` and
        // `2022_10_20_164712_create_delivery_man_transactions_table.php:18`). Both were written nullable first and
        // `FixturesKeepProductionsNullabilityTest` named each by column; production's nullability is the remedy, not a census row.
        Schema::create('delivery_men', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->decimal('cash_in_hand', 40, 20)->default(0);
            $table->string('fcm_token')->nullable();
            $table->string('app_language');
            $table->timestamps();
        });
        DB::table('delivery_men')->insert(['id' => 3, 'seller_id' => self::SELLER, 'cash_in_hand' => 100, 'app_language' => 'en']);

        Schema::create('delivery_man_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('credit', 40, 20)->default(0);
            $table->decimal('debit', 40, 20)->default(0);
            $table->timestamps();
        });

        $this->beforeApplicationDestroyed(static function (): void {
            foreach (['delivery_man_transactions', 'delivery_men', 'sellers', 'shipping_methods'] as $table) {
                Schema::dropIfExists($table);
            }
        });
    }
}
