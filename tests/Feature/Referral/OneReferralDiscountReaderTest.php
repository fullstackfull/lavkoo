<?php

namespace Tests\Feature\Referral;

use App\Models\User;
use App\Services\Referral\ReferralDiscount;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use App\Utils\CustomerManager;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * The welcome discount a referred customer is QUOTED is the welcome discount they are CHARGED.
 *
 * It was asked in two places. `CustomerManager::getReferralDiscountAmount()` answers the customer app's cart screen
 * (`GET api/v1/cart/referral-discount-redeem`, `RestAPI/v1/CartController::getReferralDiscountRedeem`), and
 * `OrderManager::redeemReferralDiscount()` answers the order writer, once per cart group. Both held the same validity rule and the same two
 * branches, copied -- and `dd1ea036` then corrected ONE of them: a FLAT referral discount is a figure typed in the platform's money and
 * applied pro rata to the cart, so it is zero while a storefront's own currency is in force, and that commit changed the order writer
 * alone. With `gcc.storefronts.currency.enabled` on, the app quoted a Kuwaiti customer a discount of 25 and the order took nothing off.
 *
 * `App\Services\Referral\ReferralDiscount` is the one reader now, and both names call it. The arithmetic of both branches is the
 * arithmetic that was already here, so a cart of one group -- every cart with one seller in it -- answers the identical figure to the
 * identical input, and a Saudi riyal cart is where it was.
 *
 * ## The word the column actually holds
 *
 * `referral_customers.customer_discount_amount_type` is written in exactly two places: the admin's customer settings form, whose select
 * offers `percentage` and `flat` (`admin-views/customer/customer-settings.blade.php`) and which `CustomerUpdateSettingsRequest` validates
 * `in:percentage,flat`, and `ReferByEarnCustomerService::addReferralCustomerData()`, which falls back to `percentage` when the setting
 * carries no type. So `flat` is the money word and `percentage` is the share word; `amount`, which belongs to `coupons.discount_type`, is
 * written by nothing. The two halves disagreed about anything else: the app read everything that was not `flat` as a percentage and the
 * order writer read everything that was not `percentage` as an amount. The app's reading is the one kept, which is also the fallback the
 * writer uses, so a row somebody corrupts is charged what the customer was shown.
 */
class OneReferralDiscountReaderTest extends ApiAddressTestCase
{
    private const PRODUCT = 901;

    private const PRICE = 200.0;

    private const FIGURE = 25.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();

        if (!Schema::hasColumn('carts', 'tax')) {
            Schema::table('carts', fn ($table) => $table->decimal('tax', 24, 3)->default(0));
        }

        // A cart row is visible to the storefront its PRODUCT belongs to (`StorefrontCartScope`), so the product carries the market the
        // Kuwaiti cases read it from. Without the column every non-default storefront reads `1 = 0` and the cart would be empty for a
        // reason that has nothing to do with the figure under test.
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            Schema::table('products', fn ($table) => $table->string(StorefrontCatalog::COLUMN, 2)->nullable());
        }

        Schema::dropIfExists('referral_customers');
        (require database_path('migrations/2025_06_03_171327_create_referral_customers_table.php'))->up();

        DB::table('products')->insert([[
            'id' => self::PRODUCT, 'name' => 'A product a referred customer buys', 'added_by' => 'admin', 'user_id' => 1,
            'unit_price' => self::PRICE, 'current_stock' => 10, 'variation' => '[]', 'discount' => 0, 'discount_type' => 'flat',
            'product_type' => 'physical', 'status' => 1, 'request_status' => 1, 'tax' => 0, 'tax_type' => 'percent',
            StorefrontCatalog::COLUMN => 'KW',
        ]]);
    }

    /** A row of `referral_customers` as the registration writes one, with the type and the figure under test. */
    private function referralRow(string $type, float $figure = self::FIGURE, string $validityType = 'day', int $validity = 30): object
    {
        return (object) [
            'customer_discount_amount' => $figure,
            'customer_discount_amount_type' => $type,
            'customer_discount_validity' => $validity,
            'customer_discount_validity_type' => $validityType,
            'created_at' => now()->subDay(),
        ];
    }

    /** A signed-in referred customer with one line of 200 in their cart. */
    private function aReferredCustomerWithACartOfOneLine(string $type): User
    {
        $customer = $this->makeCustomer();
        DB::table('carts')->insert([
            'customer_id' => $customer->id, 'is_guest' => 0, 'cart_group_id' => 'group-' . $customer->id,
            'product_id' => self::PRODUCT, 'quantity' => 1, 'price' => self::PRICE, 'tax' => 0,
            'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('referral_customers')->insert([
            'user_id' => $customer->id, 'refer_by' => 1, 'is_used' => 0,
            'customer_discount_amount' => self::FIGURE, 'customer_discount_amount_type' => $type,
            'customer_discount_validity' => 30, 'customer_discount_validity_type' => 'day',
            'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ]);
        $this->actingAs($customer, 'customer');

        return User::find($customer->id);
    }

    /** The figure the cart screen quotes them, read as the app's endpoint reads it. */
    private function quotedTo(User $customer): float
    {
        return (float) CustomerManager::getReferralDiscountAmount(user: $customer, couponDiscount: 0);
    }

    private function quotedOnACartOfOneLine(string $type): float
    {
        return $this->quotedTo($this->aReferredCustomerWithACartOfOneLine(type: $type));
    }

    /** Serves the callback as a customer of that storefront, with the money switches on and its currency active. */
    private function inStorefront(string $country, callable $callback): mixed
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.' . $country . '.active' => true,
        ]);
        $code = StorefrontResolver::fromConfig()->currencyOf($country);

        if (DB::table('currencies')->where('code', $code)->doesntExist()) {
            DB::table('currencies')->insert(['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => 1, 'status' => 1]);
        }
        Cache::forget('active_currency_list');
        clearWebConfigCacheKeys();

        return StorefrontResolver::fromConfig()->context(explicitChoice: $country)->serve($callback);
    }

    public function test_a_percentage_referral_discount_is_the_same_figure_quoted_and_charged(): void
    {
        $this->assertEqualsWithDelta(
            50.0,
            OrderManager::redeemReferralDiscount(referralCustomer: $this->referralRow(type: 'percentage'), totalAmount: self::PRICE, groupAmount: self::PRICE),
            0.000001,
            '25 per cent of a cart of 200',
        );
        $this->assertEqualsWithDelta(50.0, $this->quotedOnACartOfOneLine(type: 'percentage'), 0.000001, 'and the cart screen says the same');
    }

    public function test_a_flat_referral_discount_is_the_same_figure_quoted_and_charged(): void
    {
        $this->assertEqualsWithDelta(
            self::FIGURE,
            OrderManager::redeemReferralDiscount(referralCustomer: $this->referralRow(type: 'flat'), totalAmount: self::PRICE, groupAmount: self::PRICE),
            0.000001,
            'the whole cart is one group, so the pro-rata slice is the whole figure',
        );
        $this->assertEqualsWithDelta(self::FIGURE, $this->quotedOnACartOfOneLine(type: 'flat'), 0.000001, 'and the cart screen says the same');
    }

    public function test_a_flat_referral_discount_is_split_across_the_groups_of_a_cart_with_two_sellers(): void
    {
        $row = $this->referralRow(type: 'flat');
        $firstGroup = OrderManager::redeemReferralDiscount(referralCustomer: $row, totalAmount: 400, groupAmount: 300);
        $secondGroup = OrderManager::redeemReferralDiscount(referralCustomer: $row, totalAmount: 400, groupAmount: 100);

        $this->assertEqualsWithDelta(18.75, $firstGroup, 0.000001, 'three quarters of the cart bears three quarters of the discount');
        $this->assertEqualsWithDelta(6.25, $secondGroup, 0.000001);
        $this->assertEqualsWithDelta(self::FIGURE, $firstGroup + $secondGroup, 0.000001, 'and the two groups together are the figure');
    }

    public function test_with_a_storefronts_own_currency_in_force_a_flat_referral_discount_is_charged_as_nothing(): void
    {
        $this->assertSame(
            0,
            $this->inStorefront('KW', fn () => OrderManager::redeemReferralDiscount(referralCustomer: $this->referralRow(type: 'flat'), totalAmount: self::PRICE, groupAmount: self::PRICE)),
            'the decision of dd1ea036: a figure typed in riyals is not an amount off a cart priced in dinars',
        );
    }

    /** The defect: the half `dd1ea036` did not reach. */
    public function test_with_a_storefronts_own_currency_in_force_the_cart_screen_quotes_nothing_either(): void
    {
        $customer = $this->aReferredCustomerWithACartOfOneLine(type: 'flat');

        $this->assertEqualsWithDelta(self::FIGURE, $this->quotedTo($customer), 0.000001, 'the same cart, quoted on the platform');
        $this->assertSame(
            0.0,
            $this->inStorefront('KW', fn () => $this->quotedTo($customer)),
            'the app quoted 25 and the order took nothing off',
        );
    }

    public function test_a_percentage_referral_discount_is_unchanged_by_a_storefronts_own_currency(): void
    {
        $this->assertEqualsWithDelta(
            50.0,
            $this->inStorefront('KW', fn () => OrderManager::redeemReferralDiscount(referralCustomer: $this->referralRow(type: 'percentage'), totalAmount: self::PRICE, groupAmount: self::PRICE)),
            0.000001,
            'a share of the cart is a share of the cart in any currency',
        );
        $customer = $this->aReferredCustomerWithACartOfOneLine(type: 'percentage');

        $this->assertEqualsWithDelta(50.0, $this->quotedTo($customer), 0.000001, 'on the platform');
        $this->assertEqualsWithDelta(50.0, $this->inStorefront('KW', fn () => $this->quotedTo($customer)), 0.000001, 'and on a Kuwaiti storefront');
    }

    public function test_a_type_that_is_neither_word_is_read_as_a_percentage_on_both_sides(): void
    {
        $this->assertEqualsWithDelta(
            50.0,
            OrderManager::redeemReferralDiscount(referralCustomer: $this->referralRow(type: 'amount'), totalAmount: self::PRICE, groupAmount: self::PRICE),
            0.000001,
            'the order writer used to read anything but `percentage` as a flat amount, and the cart screen did not',
        );
        $this->assertEqualsWithDelta(50.0, $this->quotedOnACartOfOneLine(type: 'amount'), 0.000001);
        $this->assertEqualsWithDelta(
            50.0,
            OrderManager::redeemReferralDiscount(referralCustomer: $this->referralRow(type: ''), totalAmount: self::PRICE, groupAmount: self::PRICE),
            0.000001,
            'and an empty type is the same question',
        );
    }

    public function test_an_expired_referral_discount_is_nothing_on_both_sides(): void
    {
        $expired = $this->referralRow(type: 'percentage', validityType: 'day', validity: 0);

        $this->assertSame(0, OrderManager::redeemReferralDiscount(referralCustomer: $expired, totalAmount: self::PRICE, groupAmount: self::PRICE));
        $this->assertSame(0, ReferralDiscount::of(referralCustomer: $expired, totalAmount: self::PRICE, groupAmount: self::PRICE));
    }

    public function test_a_validity_type_the_platform_does_not_write_grants_nothing(): void
    {
        $this->assertSame(
            0,
            OrderManager::redeemReferralDiscount(referralCustomer: $this->referralRow(type: 'percentage', validityType: 'year'), totalAmount: self::PRICE, groupAmount: self::PRICE),
            'a row that says `year` grants nothing rather than granting for ever, which is what both copies did',
        );
    }

    public function test_no_referral_row_is_no_discount(): void
    {
        $this->assertSame(0, OrderManager::redeemReferralDiscount(referralCustomer: null, totalAmount: self::PRICE, groupAmount: self::PRICE));
    }

    public function test_a_cart_a_coupon_has_covered_in_full_does_not_divide_by_zero(): void
    {
        $this->assertSame(
            0,
            OrderManager::redeemReferralDiscount(referralCustomer: $this->referralRow(type: 'flat'), totalAmount: 0, groupAmount: 0),
            'the copied line divided the figure by the cart total with no guard, and the total is a sum less the coupon discount',
        );
    }

    /** Nothing else in the application works a referral discount out: one reader, two surfaces. */
    public function test_one_reader_answers_both_surfaces(): void
    {
        $readers = [];

        foreach ($this->phpFilesUnder(directory: base_path('app')) as $file) {
            $source = file_get_contents($file);

            if (str_contains($source, 'customer_discount_amount_type')) {
                $readers[] = str_replace(base_path() . '/', '', $file);
            }
        }

        sort($readers);

        $this->assertSame(
            [
                'app/Models/ReferralCustomer.php',
                'app/Repositories/ReferByEarnCustomerRepository.php',
                'app/Services/ReferByEarnCustomerService.php',
                'app/Services/Referral/ReferralDiscount.php',
            ],
            $readers,
            'the column is named by the model, by the one reader, by the writer and by the panel search filter -- and by nothing that computes money',
        );
    }

    /** @return list<string> */
    private function phpFilesUnder(string $directory): array
    {
        $files = [];
        $tree = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($tree as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
