<?php

namespace Tests\Feature\Pos;

use App\Models\Product;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use Closure;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\ActivatesStorefront;
use Tests\Support\ApprovesStorefrontTax;

/**
 * Base for the tests that drive the THIRD till, the seller app's, through its own three requests: `coupon/check-coupon` when a code is typed,
 * `pos/get-tax-amount` when the cart is drawn and `pos/place-order` when it is sold.
 *
 * It stands in the world of the two panel tills ({@see PosTillTestCase}) and not in `Security\BuildsSellerApiPosWorld`, because one cart is
 * asked for at every till here, and because that world has neither a coupons table nor the tax module's.
 *
 * The bodies are the ones the app sends (`lavkooappseller/lib/features/pos/domain/models/place_order_body.dart`): `cart` is a LIST of lines,
 * `modified_cart` is the quote's own answer sent back, `coupon_discount_amount` is what `check-coupon` told the app, and `paid_amount` is
 * whatever stands in the paid field, which the app fills with the total it shows.
 */
abstract class SellerAppTillTestCase extends PosTillTestCase
{
    use ActivatesStorefront;
    use ApprovesStorefrontTax;

    protected const CUSTOMER = 91;

    protected const PRODUCT = 901;

    /** The three storefronts whose own money has three decimals: its code, its name, its sign and what a dollar is worth in it. */
    protected const MONEY_OF_THREE_DECIMALS = [
        'KW' => ['code' => 'KWD', 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'exchange_rate' => 0.307],
        'BH' => ['code' => 'BHD', 'name' => 'Bahraini Dinar', 'symbol' => 'BD', 'exchange_rate' => 0.376],
        'OM' => ['code' => 'OMR', 'name' => 'Omani Rial', 'symbol' => 'OR', 'exchange_rate' => 0.385],
    ];

    /** The code of the one coupon a test makes ({@see makeTheShopsCoupon()}). */
    protected const COUPON = 'SHOPSOWN';

    /** The two kinds of row a tax can hang on, for a platform that taxes by product or by category. */
    private const TAXABLE_TYPES = ['App\Models\Product', 'App\Models\Category'];

    /** The seller API reads a bearer token of more than thirty characters. */
    private const TOKEN = 'seller-seven-token-that-is-longer-than-thirty-characters';

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_11_23_110000_create_pos_sale_idempotency_keys_table.php'))->up();
        Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());
        DB::table('sellers')->where('id', self::SELLER_ID)->update(['auth_token' => self::TOKEN]);
        $this->walletCustomer(id: self::CUSTOMER, balance: 1000.0);
    }

    // ---- the app's requests -------------------------------------------------------------------------------------------

    /** @param array<string, string> $headers */
    protected function asTheApp(string $path, array $body, array $headers = []): TestResponse
    {
        return $this->withHeaders(['Accept' => 'application/json', 'Authorization' => 'Bearer ' . self::TOKEN] + $headers)
            ->json('POST', '/api/v3/seller/' . $path, $body);
    }

    /** One line of the app's cart. */
    protected function lineOf(int $productId, int|float|string $quantity = 1): array
    {
        return [
            'id' => $productId, 'quantity' => $quantity, 'price' => 1, 'discount' => 0, 'variant' => '', 'variant_key' => null,
            'digital_variation_price' => 0, 'variation' => [],
        ];
    }

    /**
     * What the app shows for this cart: the server's quote, and the total the app adds up from it in the money of the goods.
     *
     * @param list<array<string, mixed>> $cart
     * @param array<string, mixed> $discounts the coupon and extra discount fields of the body
     * @return array{lines: list<array<string, mixed>>, tax: float, total: float}
     */
    protected function quotedByTheApp(array $cart, array $discounts = []): array
    {
        $quote = $this->asTheApp('pos/get-tax-amount', ['cart' => $cart] + $discounts)->assertOk();
        $lines = $quote->json('modified_cart');
        $tax = (float) $quote->json('total_tax_amount');
        $goods = collect($lines)->sum(static fn (array $line): float => ($line['price'] - $line['discount']) * $line['quantity']);

        return [
            'lines' => $lines,
            'tax' => $tax,
            'total' => withinTheMarketOf(
                market: StorefrontCatalog::soleMarketOf(products: Product::query()->whereIn('id', array_column($lines, 'id'))->get()),
                callback: fn (): float => $this->theTotalTheAppAddsUp(
                    afterTheCoupon: $goods - ($discounts['coupon_discount_amount'] ?? 0),
                    discounts: $discounts,
                    tax: $tax,
                ),
            ),
        ];
    }

    /**
     * The app's own arithmetic (`pos_screen.dart`, `price_converter.dart`): the extra discount is worked out and written with its decimals in the
     * money on the screen, turned back, taken off with the rest, and the sum is shown to the nearest unit. Dart rounds the float it holds as it is,
     * where PHP's `round()` first forgives it some noise, so it is written out here.
     */
    private function theTotalTheAppAddsUp(float $afterTheCoupon, array $discounts, float $tax): float
    {
        $rate = defaultCurrencyRate();
        $places = defaultCurrencyDecimalPoints();
        $extraDiscount = $discounts['extra_discount'] ?? 0;
        if (($discounts['extra_discount_type'] ?? 'amount') === 'percent') {
            $isInAMarketsOwnMoney = app(StorefrontCurrency::class)->currencyCodeInForce() !== null;
            $extraDiscount = (float) sprintf('%.' . ($isInAMarketsOwnMoney ? $places : 2) . 'f', $extraDiscount / 100 * $afterTheCoupon * $rate);
        }

        return floor(($afterTheCoupon - $extraDiscount / $rate + $tax) * $rate * 10 ** $places + 0.5) / 10 ** $places;
    }

    /**
     * @param list<array<string, mixed>> $cart
     * @param array<string, mixed> $body what this sale says beside the app's defaults: a wallet sale to the customer, with no discount
     */
    protected function sellInTheApp(array $cart, array $body = [], ?string $idempotencyKey = null): TestResponse
    {
        return $this->asTheApp(
            path: 'pos/place-order',
            body: $body + [
                'cart' => $cart, 'modified_cart' => $cart, 'customer_id' => self::CUSTOMER, 'payment_method' => 'wallet', 'paid_amount' => 0,
                'coupon_code' => null, 'coupon_discount_amount' => 0, 'extra_discount' => 0, 'extra_discount_type' => 'amount',
                'fulfillment' => 'instant',
            ],
            headers: $idempotencyKey === null ? [] : ['Idempotency-Key' => $idempotencyKey],
        );
    }

    /** The refusal the app shows a cashier and keeps the cart for: a 200 that names no order. */
    protected function assertRefusedOnTheScreen(TestResponse $answer, string $message): void
    {
        $answer->assertOk();
        $this->assertSame($message, $answer->json('message'));
        $this->assertNull($answer->json('order_id'), 'an answer that names an order is a sale to the app');
        $this->assertNothingWasSold();
    }

    protected function assertNothingWasSold(int $stock = 100): void
    {
        $this->assertSame(0, DB::table('orders')->count(), 'an order was written');
        $this->assertSame(0, DB::table('order_details')->count(), 'an order line was written');
        $this->assertSame(0, DB::table('order_taxes')->count(), 'a tax row was written');
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'the wallet moved');
        $this->assertSame(0, DB::table('pos_sale_idempotency_keys')->count(), 'the key of a refused sale was used up');
        $this->assertSame($stock, (int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock'), 'stock was taken');
    }

    /**
     * Whether a request began to write a sale, whatever became of it. The wallet's own writer refuses a short balance with the answer a till's
     * check gives, once the sale is under way, so only a refusal that began nothing says what the till measured the balance against.
     */
    protected function beginsASale(Closure $request): bool
    {
        $hasBegun = false;
        DB::connection()->getEventDispatcher()->listen(TransactionBeginning::class, static function () use (&$hasBegun): void {
            $hasBegun = true;
        });
        $request();

        return $hasBegun;
    }

    // ---- the platform the sale is made on ------------------------------------------------------------------------------

    /**
     * A coupon the shop made and bears: 10.00 off, open to every customer and in date, unless the columns say otherwise.
     *
     * @param array<string, mixed> $columns
     */
    protected function makeTheShopsCoupon(array $columns = []): void
    {
        DB::table('coupons')->insert($columns + [
            'added_by' => 'seller', 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'seller', 'seller_id' => self::SELLER_ID,
            'customer_id' => 0, 'title' => 'An amount off', 'code' => self::COUPON, 'discount' => 10, 'discount_type' => 'amount',
            'min_purchase' => 0, 'max_discount' => 0, 'limit' => 1000, 'status' => 1,
            'start_date' => now()->subDays(3)->toDateString(), 'expire_date' => now()->addDays(3)->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Charges every product on the shelf these rates, by the platform's one way of taxing: by order, by product or by category.
     *
     * @param array<string, float> $rates the rate of each tax by its name
     */
    protected function taxTheShelf(string $type, array $rates = ['VAT' => 15.0], bool $included = false): void
    {
        DB::table('taxes')->insert(array_map(
            static fn (string $name, float $rate, int $index): array => [
                'id' => $index + 1, 'name' => $name, 'tax_rate' => $rate, 'is_active' => 1, 'is_default' => 1,
            ],
            array_keys($rates),
            $rates,
            range(0, count($rates) - 1),
        ));
        $taxIds = range(1, count($rates));
        DB::table('system_tax_setups')->insert([
            'id' => 1, 'tax_type' => $type, 'tax_payer' => 'vendor', 'tax_ids' => json_encode($taxIds), 'is_default' => 1, 'is_active' => 1,
            'is_included' => $included ? 1 : 0,
        ]);

        foreach (DB::table('products')->pluck('id') as $productId) {
            DB::table('categories')->insertOrIgnore(['id' => $productId, 'name' => 'Category ' . $productId, 'slug' => 'category-' . $productId]);
            DB::table('products')->where('id', $productId)->update([
                'category_id' => $productId, 'category_ids' => json_encode([['id' => (string) $productId, 'position' => 1]]),
            ]);
            foreach ($taxIds as $taxId) {
                DB::table('taxables')->insert(array_map(
                    static fn (string $taxable): array => [
                        'taxable_type' => $taxable, 'taxable_id' => $productId, 'tax_id' => $taxId, 'system_tax_setup_id' => 1,
                    ],
                    self::TAXABLE_TYPES,
                ));
            }
        }

        Cache::flush();
    }

    /**
     * Gives a storefront a tax of its own beside the platform's, approved, which is what its website charges. The rate is by order and is the one
     * tax its setup names.
     */
    protected function giveTheStorefrontATaxOfItsOwn(string $country, float $rate): void
    {
        $taxId = DB::table('taxes')->insertGetId(['name' => "The tax of {$country}", 'tax_rate' => $rate, 'is_active' => 1, 'is_default' => 1]);
        DB::table('system_tax_setups')->insert([
            'tax_type' => 'order_wise', 'tax_payer' => 'vendor', 'tax_ids' => json_encode([$taxId]), 'country_code' => $country, 'is_default' => 1,
            'is_active' => 1, 'is_included' => 0,
        ]);
        $this->approveTheTaxSetupOf($country);
        Cache::flush();
    }

    /** The multi-currency model: prices are kept in dollars and the shop shows riyals, 3.75 to the dollar. */
    protected function showTheShopInRiyalsAtARate(): void
    {
        DB::table('currencies')->where('id', 1)->update(['exchange_rate' => 3.75]);
        DB::table('currencies')->insert(['id' => 2, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'status' => 1]);
        $this->setTheShopsSetting(type: 'currency_model', value: 'multi_currency');
        $this->setTheShopsSetting(type: 'decimal_point_settings', value: 2);
    }

    protected function sellTheShelfInKuwaitsOwnMoney(): void
    {
        $this->sellTheShelfInTheOwnMoneyOf('KW');
    }

    /**
     * One storefront served and selling in its own money, which has three decimals, and everything on the shelf belonging to it. The platform beside
     * it keeps dollars and shows riyals, so a figure of that storefront that took the platform's rate would not go unseen.
     */
    protected function sellTheShelfInTheOwnMoneyOf(string $country): void
    {
        $this->showTheShopInRiyalsAtARate();
        DB::table('currencies')->insert(['id' => 3, 'status' => 1] + self::MONEY_OF_THREE_DECIMALS[$country]);
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            Schema::table('products', static fn (Blueprint $table) => $table->string(StorefrontCatalog::COLUMN, 2)->nullable());
        }
        if (!Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN)) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        }
        app()->forgetInstance(OrderStorefrontSnapshot::class);

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            "gcc.storefronts.countries.{$country}.active" => true,
            'gcc.storefronts.legal.grandfathered' => ['SA', $country],
        ]);
        $this->approveNoTaxFor($country);
        $this->activateStorefrontFor($country);
        DB::table('products')->update([StorefrontCatalog::COLUMN => $country]);
        StorefrontCatalog::flush();
        Cache::flush();
    }

    protected function setTheShopsSetting(string $type, string|int $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => json_encode($value)]);
        Cache::flush();
    }

    // ---- what the sale wrote --------------------------------------------------------------------------------------------

    protected function lastOrder(): object
    {
        $order = DB::table('orders')->orderByDesc('id')->first();
        $this->assertNotNull($order, 'no order was written');

        return $order;
    }

    /** @return list<float> one figure of every line of the last order, in the order the lines were written */
    protected function linesOfTheLastOrder(string $column): array
    {
        return $this->figures(DB::table('order_details')->where('order_id', $this->lastOrder()->id)->orderBy('id')->pluck($column)->all());
    }

    /** @return list<float> the amount of every tax row of the last order */
    protected function taxRowsOfTheLastOrder(): array
    {
        return $this->figures(DB::table('order_taxes')->where('order_id', $this->lastOrder()->id)->orderBy('id')->pluck('tax_amount')->all());
    }

    protected function takenFromTheWallet(): float
    {
        return $this->figures([DB::table('wallet_transactions')->sum('debit')])[0];
    }

    /** A money column has twenty decimals and a float sixteen digits, so what a row answers is read at a figure's own precision. */
    private function figures(array $amounts): array
    {
        return array_map(static fn (mixed $amount): float => round((float) $amount, 9), array_values($amounts));
    }
}
