<?php

namespace Tests\Feature\Shipping;

use App\Http\Controllers\Admin\CategoryShippingCostController as AdminCategoryCosts;
use App\Http\Controllers\RestAPI\v2\seller\shippingController as SellerAppV2Costs;
use App\Http\Controllers\RestAPI\v2\seller\ShippingMethodController as SellerAppV2Methods;
use App\Http\Controllers\RestAPI\v3\seller\shippingController as SellerAppV3Costs;
use App\Http\Controllers\RestAPI\v3\seller\ShippingMethodController as SellerAppV3Methods;
use App\Http\Controllers\Vendor\Shipping\CategoryShippingCostController as VendorCategoryCosts;
use App\Http\Requests\Admin\ShippingMethodRequest as AdminShippingMethod;
use App\Http\Requests\Vendor\ShippingMethodRequest as VendorShippingMethod;
use App\Models\Seller;
use App\Utils\CartManager;
use App\Utils\Convert;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;
use TypeError;

/**
 * Delivery is money the customer pays, and not one of the ten screens that type a delivery figure asked that the figure be a number that is
 * not below zero.
 *
 * Two columns carry those figures. `category_shipping_costs.cost` is the per-category charge, and its FOUR writers asked NOTHING at all --
 * not that the figure is a number, not that it is not below zero. `shipping_methods.cost` is the order-wise charge, and its SIX writers all
 * asked `numeric` and none of them asked for a bound.
 *
 * Neither figure is clamped anywhere downstream. `CartManager::get_shipping_cost_for_product_category_wise()` answers `cost * quantity`
 * when the row's switch is on, and that is what goes on the cart line; `CartManager::get_shipping_cost()` SUMs those lines and adds the
 * cart's order-wise row, and `OrderManager` banks the total. A figure below zero therefore does not fail -- it quietly takes money off the
 * bill, multiplied by however many items the line holds. The last test here is that subtraction, driven.
 *
 * Both forms already say so in HTML: `type="number" min="0"` on the admin screen's input and on the vendor's. The browser refused what the
 * server took. And both panels already SHOW a refusal -- every layout turns `$errors` into a toast -- so the screens were not silent for
 * want of somewhere to speak.
 *
 * How each writer is measured, which is not the same for all ten. The four panel writers are driven at their own handler with a built
 * request, the way StaffShippingRoutesTest drives the admin one, because a real HTTP post would need the admin guard, the module
 * permission and the staff country scope and none of those is what is under test. The four seller app routes are driven at their handler
 * too, with the token their middleware reads. The two panel shipping-method writers are FormRequests, so their rule set IS the thing to
 * ask, and it is asked through a real Validator.
 */
class ADeliveryFigureIsNeverBelowZeroTest extends TestCase
{
    use RestoresLanguageFiles;

    /**
     * The two cost rows the forms post. The seller's own row is what the vendor panel and the seller app's two routes name by id; the admin
     * screen writes the PLATFORM's row of the same category, because its writer keys by `seller_id = 0` and the category rather than by
     * the id the form posted.
     */
    private const SELLERS_ROW = 1;

    private const PLATFORMS_ROW = 2;

    private const CATEGORY = 5;

    private const COST_ON_RECORD = 10.0;

    /** The order-wise method the update routes name, and the figure on it before the post. */
    private const METHOD = 3;

    private const SELLER = 1;

    private const TOKEN = 'a-seller-token-that-is-much-longer-than-thirty-characters';

    /** The four screens that write a per-category delivery charge. */
    private const CATEGORY_COST_WRITERS = ['admin panel', 'vendor panel', 'seller app v2', 'seller app v3'];

    /** The four of the six order-wise writers that are a handler rather than a rule set; the other two are in everyShippingMethodRuleSet(). */
    private const ORDER_WISE_WRITERS = ['seller app v2 store', 'seller app v2 update', 'seller app v3 store', 'seller app v3 update'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        // getWebConfig() reads the whole business_settings table through this one key; an empty answer is a platform of a single currency,
        // which is the short path both converters take. Seeded rather than built, so this test owns no table it does not write to.
        Cache::put(CACHE_BUSINESS_SETTINGS_TABLE, collect([]), CACHE_FOR_3_HOURS);

        Schema::dropIfExists('category_shipping_costs');
        Schema::create('category_shipping_costs', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedInteger('category_id')->nullable();
            $table->decimal('cost', 16, 2)->nullable();
            $table->boolean('multiply_qty')->nullable();
            $table->timestamps();
        });
        DB::table('category_shipping_costs')->insert([
            ['id' => self::SELLERS_ROW, 'seller_id' => self::SELLER, 'category_id' => self::CATEGORY, 'cost' => self::COST_ON_RECORD, 'multiply_qty' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => self::PLATFORMS_ROW, 'seller_id' => 0, 'category_id' => self::CATEGORY, 'cost' => self::COST_ON_RECORD, 'multiply_qty' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::dropIfExists('shipping_methods');
        Schema::create('shipping_methods', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type')->nullable();
            $table->string('title')->nullable();
            $table->decimal('cost', 16, 2)->nullable();
            $table->string('duration')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        DB::table('shipping_methods')->insert([
            'id' => self::METHOD, 'creator_id' => self::SELLER, 'creator_type' => 'seller', 'title' => 'Standard',
            'cost' => self::COST_ON_RECORD, 'duration' => '3 days', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::dropIfExists('sellers');
        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('status')->default('approved');
            $table->text('auth_token')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('sellers')->insert(['id' => self::SELLER, 'f_name' => 'Seller', 'status' => 'approved', 'auth_token' => self::TOKEN]);

        ToastMagic::clear();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function everyCategoryCostWriter(): array
    {
        return array_combine(self::CATEGORY_COST_WRITERS, array_map(static fn (string $writer): array => [$writer], self::CATEGORY_COST_WRITERS));
    }

    /** @return array<string, array{string}> */
    public static function everyOrderWiseWriter(): array
    {
        return array_combine(self::ORDER_WISE_WRITERS, array_map(static fn (string $writer): array => [$writer], self::ORDER_WISE_WRITERS));
    }

    /** @return array<string, array{class-string<FormRequest>}> the two panel rule sets that write the order-wise charge */
    public static function everyShippingMethodRuleSet(): array
    {
        return [
            'admin panel shipping method' => [AdminShippingMethod::class],
            'vendor panel shipping method' => [VendorShippingMethod::class],
        ];
    }

    #[DataProvider('everyCategoryCostWriter')]
    public function test_a_category_charge_below_zero_is_refused(string $writer): void
    {
        $this->assertSame(['cost'], $this->whatACategoryWriterRefuses(writer: $writer, cost: '-50'), $writer . ' took a delivery charge of -50');
    }

    #[DataProvider('everyCategoryCostWriter')]
    public function test_a_category_charge_that_is_not_a_number_is_refused(string $writer): void
    {
        $this->assertSame(['cost'], $this->whatACategoryWriterRefuses(writer: $writer, cost: 'free'), $writer . ' took the word "free" as a delivery charge');
    }

    #[DataProvider('everyCategoryCostWriter')]
    public function test_the_category_charge_an_operator_really_types_is_still_taken(string $writer): void
    {
        $this->assertSame([], $this->whatACategoryWriterRefuses(writer: $writer, cost: '25.50'), $writer . ' refused a delivery charge of 25.50');
        $this->assertSame(25.50, $this->categoryChargeWrittenBy($writer), $writer . ' did not write the charge that was typed');
    }

    #[DataProvider('everyCategoryCostWriter')]
    public function test_free_delivery_is_still_taken(string $writer): void
    {
        $this->assertSame([], $this->whatACategoryWriterRefuses(writer: $writer, cost: '0'), $writer . ' refused free delivery');
        $this->assertSame(0.0, $this->categoryChargeWrittenBy($writer), $writer . ' did not write the zero that was typed');
    }

    #[DataProvider('everyCategoryCostWriter')]
    public function test_a_refused_category_post_leaves_the_charge_on_record_alone(string $writer): void
    {
        $this->whatACategoryWriterRefuses(writer: $writer, cost: '-50');

        $this->assertSame(self::COST_ON_RECORD, $this->categoryChargeWrittenBy($writer), $writer . ' changed the row it refused');
        $this->assertSame(2, DB::table('category_shipping_costs')->count(), $writer . ' inserted a row for a charge it refused');
    }

    #[DataProvider('everyOrderWiseWriter')]
    public function test_an_order_wise_charge_below_zero_is_refused_by_the_seller_app(string $writer): void
    {
        $this->assertSame(['cost'], $this->whatAnOrderWiseWriterRefuses(writer: $writer, cost: '-50'), $writer . ' took an order-wise charge of -50');
        $this->assertSame(0, $this->methodsChargingBelowZero(), $writer . ' put a charge below zero on record -- written on the method it named, or inserted as a new one');
    }

    #[DataProvider('everyOrderWiseWriter')]
    public function test_the_order_wise_charge_a_seller_really_types_is_still_taken(string $writer): void
    {
        $this->assertSame([], $this->whatAnOrderWiseWriterRefuses(writer: $writer, cost: '25'), $writer . ' refused an order-wise charge of 25');
    }

    #[DataProvider('everyShippingMethodRuleSet')]
    public function test_an_order_wise_charge_below_zero_is_refused_by_the_panels(string $ruleSet): void
    {
        $this->assertSame(
            ['cost'],
            $this->whatARuleSetRefuses(ruleSet: $ruleSet, posted: ['title' => 'Standard', 'duration' => '3 days', 'cost' => '-50']),
            $ruleSet . ' took an order-wise delivery charge of -50',
        );
    }

    #[DataProvider('everyShippingMethodRuleSet')]
    public function test_the_order_wise_charge_an_operator_really_types_is_still_taken(string $ruleSet): void
    {
        $this->assertSame(
            [],
            $this->whatARuleSetRefuses(ruleSet: $ruleSet, posted: ['title' => 'Standard', 'duration' => '3 days', 'cost' => '25']),
            $ruleSet . ' refused an order-wise delivery charge of 25',
        );
    }

    public function test_the_platform_is_told_to_write_the_figure_it_left_out_and_not_that_it_is_no_number(): void
    {
        $said = fn (string $cost): string => AdminShippingMethod::create(uri: '/', method: 'POST', parameters: ['cost' => $cost])->messages()['cost.numeric'];

        $this->assertSame(translate('shipping_cost_is_required'), $said(''));
        $this->assertSame(translate('the_cost_must_be_a_number'), $said('ten'));
    }

    /**
     * What the two panels did with a word, and why the operator met a 500 rather than a message: the figure reaches
     * `currencyConverter(float|null $amount = 0, ...)`, and a word is a TypeError there. A TypeError is an `Error` and not an `Exception`,
     * so a controller's own `catch (Exception)` would not have seen it either.
     */
    public function test_a_word_in_a_delivery_charge_is_a_type_error_in_the_helper_the_panels_convert_with(): void
    {
        $this->expectException(TypeError::class);

        currencyConverter('free');
    }

    /**
     * And what the seller app's routes did with the same word: `Convert::usd()` is `floatval()`, which answers 0 for a word -- so the word
     * was stored as free delivery, silently, with a 200 and "successfully updated".
     */
    public function test_a_word_in_a_delivery_charge_is_silently_nothing_in_the_helper_the_seller_app_converts_with(): void
    {
        $this->assertSame(0.0, Convert::usd('free'));
    }

    /**
     * The consequence, at the reader that decides what a cart line costs: the charge is multiplied by the quantity, so a row of -50 takes
     * 100 off a basket of two. `get_shipping_cost()` then SUMs those lines with no clamp, and that total is what the order banks.
     */
    public function test_a_charge_below_zero_takes_money_off_the_bill(): void
    {
        Schema::dropIfExists('shipping_types');
        Schema::create('shipping_types', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('shipping_type')->nullable();
            $table->timestamps();
        });
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'category_wise']);
        DB::table('category_shipping_costs')->where('id', self::SELLERS_ROW)->delete();
        DB::table('category_shipping_costs')->where('id', self::PLATFORMS_ROW)->update(['cost' => -50, 'multiply_qty' => 1]);

        $line = CartManager::get_shipping_cost_for_product_category_wise(
            product: ['user_id' => self::SELLER, 'added_by' => 'admin', 'category_ids' => json_encode([['id' => self::CATEGORY, 'position' => 1]])],
            qty: 2,
        );

        $this->assertSame(-100.0, (float) $line, 'the charge below zero, doubled: this is what the bound exists to stop reaching a cart');
    }

    /** @return list<string> the fields the writer refused, each named once and without the index of the row it sat on */
    private function whatACategoryWriterRefuses(string $writer, string $cost): array
    {
        return $this->fieldsIn(match ($writer) {
            'admin panel' => $this->whatTheAdminPanelRefuses($cost),
            'vendor panel' => $this->whatTheVendorPanelRefuses($cost),
            'seller app v2' => $this->refusedByTheSellerApp(
                version: 'v2',
                write: fn (Request $request): JsonResponse => app(SellerAppV2Costs::class)->set_category_cost($request),
                uri: 'shipping/set-category-cost',
                posted: ['ids' => [self::SELLERS_ROW], 'cost' => [$cost], 'multiply_qty' => [1]],
            ),
            'seller app v3' => $this->refusedByTheSellerApp(
                version: 'v3',
                write: fn (Request $request): JsonResponse => app(SellerAppV3Costs::class)->set_category_cost($request),
                uri: 'shipping/set-category-cost',
                posted: ['ids' => [self::SELLERS_ROW], 'cost' => [$cost], 'multiply_qty' => [1]],
            ),
        });
    }

    /** @return list<string> */
    private function whatAnOrderWiseWriterRefuses(string $writer, string $cost): array
    {
        $posted = ['title' => 'Standard', 'duration' => '3 days', 'cost' => $cost];

        return $this->fieldsIn(match ($writer) {
            'seller app v2 store' => $this->refusedByTheSellerApp(
                version: 'v2',
                write: fn (Request $request): JsonResponse => app(SellerAppV2Methods::class)->store($request),
                uri: 'shipping-method/store',
                posted: $posted,
            ),
            'seller app v2 update' => $this->refusedByTheSellerApp(
                version: 'v2',
                write: fn (Request $request): JsonResponse => app(SellerAppV2Methods::class)->update($request, self::METHOD),
                uri: 'shipping-method/update/' . self::METHOD,
                posted: $posted,
            ),
            'seller app v3 store' => $this->refusedByTheSellerApp(
                version: 'v3',
                write: fn (Request $request): JsonResponse => app(SellerAppV3Methods::class)->store($request),
                uri: 'shipping-method/store',
                posted: $posted,
            ),
            'seller app v3 update' => $this->refusedByTheSellerApp(
                version: 'v3',
                write: fn (Request $request): JsonResponse => app(SellerAppV3Methods::class)->update($request, self::METHOD),
                uri: 'shipping-method/update/' . self::METHOD,
                posted: $posted,
            ),
        });
    }

    /** @return list<string> */
    private function whatTheAdminPanelRefuses(string $cost): array
    {
        $request = $this->bind(Request::create('/admin/business-settings/category-shipping-cost/store', 'POST', [
            'ids' => [self::PLATFORMS_ROW], 'category_ids' => [self::CATEGORY], 'cost' => [$cost],
        ]));

        return $this->refusalOf(static fn (): mixed => app(AdminCategoryCosts::class)->add($request));
    }

    /** @return list<string> */
    private function whatTheVendorPanelRefuses(string $cost): array
    {
        $seller = new Seller();
        $seller->id = self::SELLER;
        $this->actingAs($seller, 'seller');

        $request = $this->bind(Request::create('/vendor/business-settings/category-wise-shipping-cost/index', 'POST', [
            'ids' => [self::SELLERS_ROW], 'cost' => [$cost], 'multiplyQTY' => [self::SELLERS_ROW],
        ]));

        return $this->refusalOf(static fn (): mixed => app(VendorCategoryCosts::class)->update($request));
    }

    /**
     * A seller app route, driven at its handler with the token its middleware reads: v2 looks the seller up by that token itself, v3 is
     * handed the seller its middleware put on the request.
     *
     * @param callable(Request):JsonResponse $write
     * @param array<string, mixed> $posted
     * @return list<string>
     */
    private function refusedByTheSellerApp(string $version, callable $write, string $uri, array $posted): array
    {
        $request = $this->bind(Request::create('/api/' . $version . '/seller/' . $uri, 'POST', $posted));
        $request->headers->set('authorization', 'Bearer ' . self::TOKEN);
        $request->merge(['seller' => ['id' => self::SELLER]]);

        $answer = (array) json_decode($write($request)->getContent(), true);

        return array_values(array_column((array) ($answer['errors'] ?? []), 'code'));
    }

    /** @param callable():mixed $write @return list<string> */
    private function refusalOf(callable $write): array
    {
        try {
            $write();
        } catch (ValidationException $refusal) {
            return $refusal->validator->errors()->keys();
        }

        return [];
    }

    /** @param array<string, mixed> $posted @return list<string> */
    private function whatARuleSetRefuses(string $ruleSet, array $posted): array
    {
        $request = $ruleSet::create('/', 'POST', $posted);

        return $this->fieldsIn(Validator::make($request->all(), $request->rules())->errors()->keys());
    }

    /** The request the container hands to anything the handler calls, which is what a real request would be. */
    private function bind(Request $request): Request
    {
        $this->app->instance('request', $request);

        return $request;
    }

    /** @param list<string> $refused @return list<string> the field names alone: `cost.0` and `cost` are one field refused once */
    private function fieldsIn(array $refused): array
    {
        $fields = array_values(array_unique(array_map(static fn (string $key): string => explode('.', $key)[0], $refused)));
        sort($fields);

        return $fields;
    }

    /** The charge on the row this writer writes: the platform's for the admin screen, the seller's own for the other three. */
    private function categoryChargeWrittenBy(string $writer): float
    {
        $row = $writer === 'admin panel' ? self::PLATFORMS_ROW : self::SELLERS_ROW;

        return (float) DB::table('category_shipping_costs')->where('id', $row)->value('cost');
    }

    /** How many methods carry a charge below zero -- asked of the whole table, because one of these writers inserts and the other updates. */
    private function methodsChargingBelowZero(): int
    {
        return DB::table('shipping_methods')->where('cost', '<', 0)->count();
    }
}
