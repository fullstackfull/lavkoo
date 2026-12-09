<?php

namespace Tests\Feature\Money;

use App\Models\User;
use App\Utils\Helpers;
use App\Utils\ProductManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * A product whose own `tax_type` says `flat` is charged that tax as a PERCENTAGE of the price, and that is money.
 *
 * `products` carries two columns for the tax the platform shipped with: `tax`, the figure, and `tax_type`, the word `percent` or `flat`.
 * `Helpers::tax_calculation($product, $price, $tax, $tax_type)` is the one place that turns them into an amount, and from the first commit
 * its whole body was `($price / 100) * $tax`: it read neither the type it was handed nor the product it was handed, and all four of its
 * callers handed it the literal `'percent'`, so even a function that asked would have been told the wrong thing. A product carrying `flat`
 * and 15 is therefore charged 15 PER CENT -- 30 on a price of 200, 150 on a price of 1,000. Its sibling in the same file,
 * `Helpers::getProductDiscount()`, asks exactly this question of `discount_type` and answers it, which is what makes this an omission
 * rather than a reading of the column.
 *
 * WHERE THE MONEY IS. `ProductManager::updateProductPriceInCartList()` refreshes `carts.tax` from the product on every cart read -- the
 * website cart page (`WebController`), the API cart list (`RestAPI/v1/CartController`) and `CartManager::cart_list()` -- and the order
 * copies the cart line, so the figure this function returns is the tax a customer is charged and the tax the books record.
 *
 * THAT THE COLUMN IS REACHABLE. `ProductService` writes `tax_type` from the admin and vendor forms and converts a flat tax into the
 * platform's money as it saves it; `RestAPI/v2/seller/ProductController` assigns `$product->tax_type = $request->tax_type` with no
 * validation, so the legacy seller app can put `flat` on any product -- and, unlike `discount`, does not convert the amount either.
 *
 * SO THE CORRECTION IS BEHIND A SWITCH, `gcc.tax.a_flat_product_tax_is_an_amount`, off as it ships: what the live Saudi rows hold cannot be
 * read from a branch, and on a shop whose rows all say `percent` turning it on changes nothing whatever. With it off this file is the
 * characterisation of today, figure by figure, so the day somebody turns it on they can see exactly which number moves.
 *
 * The tax module's own percentages (`system_tax_setups`, `tax_rate`) are a later and separate mechanism, computed in `CartManager`, and
 * nothing here touches them.
 */
class AFlatProductTaxIsAnAmountTest extends ApiAddressTestCase
{
    private const FLAT_TAX_PRODUCT = 801;

    private const PERCENT_TAX_PRODUCT = 802;

    private const LEGACY_PRODUCT = 803;

    private const PRICE = 200.0;

    private const TAX = 15.0;

    private const ON = ['gcc.tax.a_flat_product_tax_is_an_amount' => true];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();

        // `carts.tax` is a production column the shared fixture does not build, and it is the column this defect is written into.
        if (!Schema::hasColumn('carts', 'tax')) {
            Schema::table('carts', fn ($table) => $table->decimal('tax', 24, 3)->default(0));
        }

        DB::table('products')->insert([
            $this->product(id: self::FLAT_TAX_PRODUCT, name: 'Flat tax', taxType: 'flat'),
            $this->product(id: self::PERCENT_TAX_PRODUCT, name: 'Percentage tax', taxType: 'percent'),
            $this->product(id: self::LEGACY_PRODUCT, name: 'No type at all', taxType: null),
        ]);
    }

    /** @return array<string, mixed> */
    private function product(int $id, string $name, ?string $taxType): array
    {
        return [
            'id' => $id, 'name' => $name, 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => self::PRICE,
            'current_stock' => 10, 'variation' => '[]', 'discount' => 0, 'discount_type' => 'flat',
            'product_type' => 'physical', 'status' => 1, 'request_status' => 1,
            'tax' => self::TAX, 'tax_type' => $taxType,
        ];
    }

    private function cartRowOf(User $customer, int $productId): int
    {
        return DB::table('carts')->insertGetId([
            'customer_id' => $customer->id, 'is_guest' => 0, 'cart_group_id' => 'group-' . $customer->id,
            'product_id' => $productId, 'quantity' => 1, 'price' => self::PRICE, 'tax' => 0,
            'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The tax the cart line is left carrying after a cart read, which is the tax the order copies. */
    private function taxOnTheLineAfterACartRead(int $productId): float
    {
        $customer = $this->makeCustomer();
        $row = $this->cartRowOf($customer, $productId);
        $this->actingAs($customer, 'customer');

        ProductManager::updateProductPriceInCartList(request: Request::create('/cart', 'GET'));

        return (float) DB::table('carts')->where('id', $row)->value('tax');
    }

    public function test_the_switch_ships_off(): void
    {
        $this->assertFalse(
            (bool) config('gcc.tax.a_flat_product_tax_is_an_amount'),
            'turning this on changes the tax charged on a cart line, so it is an operator decision and not a deployment',
        );
    }

    public function test_as_it_ships_a_flat_product_tax_is_charged_as_a_percentage_of_the_price(): void
    {
        $this->assertSame(
            30.0,
            (float) Helpers::tax_calculation(product: ['tax_type' => 'flat'], price: self::PRICE, tax: self::TAX, tax_type: 'flat'),
            'today a flat tax of 15 on a price of 200 is 15 per cent of it',
        );
    }

    public function test_as_it_ships_the_cart_line_of_a_flat_tax_product_is_given_that_percentage(): void
    {
        $this->assertSame(30.0, $this->taxOnTheLineAfterACartRead(self::FLAT_TAX_PRODUCT));
    }

    public function test_with_the_switch_on_a_flat_product_tax_is_the_amount_the_row_states(): void
    {
        config(self::ON);

        $this->assertSame(
            15.0,
            (float) Helpers::tax_calculation(product: ['tax_type' => 'flat'], price: self::PRICE, tax: self::TAX, tax_type: 'flat'),
        );
    }

    public function test_with_the_switch_on_the_cart_line_of_a_flat_tax_product_is_given_that_amount(): void
    {
        config(self::ON);

        $this->assertSame(15.0, $this->taxOnTheLineAfterACartRead(self::FLAT_TAX_PRODUCT));
    }

    public function test_with_the_switch_on_the_amount_does_not_follow_the_price(): void
    {
        config(self::ON);

        $this->assertSame(
            [15.0, 15.0, 15.0],
            [
                (float) Helpers::tax_calculation(product: [], price: 1.0, tax: self::TAX, tax_type: 'flat'),
                (float) Helpers::tax_calculation(product: [], price: self::PRICE, tax: self::TAX, tax_type: 'flat'),
                (float) Helpers::tax_calculation(product: [], price: 1000.0, tax: self::TAX, tax_type: 'flat'),
            ],
            'an amount is an amount: today those three prices are charged 0.15, 30 and 150',
        );
    }

    public function test_a_percentage_tax_is_the_same_figure_whichever_way_the_switch_is_set(): void
    {
        $withItOff = $this->taxOnTheLineAfterACartRead(self::PERCENT_TAX_PRODUCT);
        config(self::ON);
        $withItOn = $this->taxOnTheLineAfterACartRead(self::PERCENT_TAX_PRODUCT);

        $this->assertSame([30.0, 30.0], [$withItOff, $withItOn], 'the switch is about the word flat and nothing else');
    }

    public function test_a_row_that_states_no_tax_type_is_a_percentage_either_way(): void
    {
        $withItOff = $this->taxOnTheLineAfterACartRead(self::LEGACY_PRODUCT);
        config(self::ON);
        $withItOn = $this->taxOnTheLineAfterACartRead(self::LEGACY_PRODUCT);

        $this->assertSame(
            [30.0, 30.0],
            [$withItOff, $withItOn],
            '`tax_type` is nullable since 2025_08_23_235027, so a legacy row holds null and must stay a percentage',
        );
    }

    /**
     * The census that keeps the correction reachable: a caller that hands the function a literal type instead of the product's own column
     * cannot be corrected by any switch, which is how this defect survived four call sites.
     */
    public function test_every_caller_hands_the_function_the_products_own_tax_type(): void
    {
        $literal = [];
        foreach ($this->sourceFiles() as $file) {
            foreach (preg_split('/\r?\n/', (string) file_get_contents($file)) as $number => $line) {
                if (!str_contains($line, 'tax_calculation(') || str_contains($line, 'function tax_calculation')) {
                    continue;
                }
                if (preg_match("/tax_type:\s*'[a-z]*'/", $line) === 1) {
                    $literal[] = $file . ':' . ($number + 1);
                }
            }
        }

        $this->assertSame(
            [],
            $literal,
            'a caller naming the tax type itself tells the function what it already decided, so the row\'s own type is never read: '
                . implode(', ', $literal),
        );
    }

    /** @return list<string> */
    private function sourceFiles(): array
    {
        $files = [];
        foreach (['app', 'Modules'] as $root) {
            $directory = base_path($root);
            if (!is_dir($directory)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);

        return $files;
    }
}
