<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CountsQueries;
use Tests\Support\RendersNoViews;

/**
 * Two switches open the vendor panel's till, and until this pass only one screen of it asked.
 *
 * `Vendor/POS/POSController::index` read the platform's `seller_pos` and the seller's own `pos_status`, answered
 * `ToastMagic::warning(translate('access_denied!!'))` when either was off -- and then returned the till view anyway. It was the
 * only reading of either switch in the whole vendor till: the `pos` group's nineteen routes reach three controllers, and
 * `CartController` (nine routes) and `POSOrderController` (three, `placeOrder` among them) read neither. A seller the platform
 * had not opened the till to could therefore add lines, take cash and place a sale, through the very screen the warning had
 * just appeared on; only the sidebar hid the link (`layouts/vendor/partials/_side-bar` asks
 * `$sellerPOS == 1 && $seller['pos_status'] == 1`), and a hidden link is not a closed door.
 *
 * `sellers.pos_status` is `$table->boolean('pos_status')->default(0)`
 * (`2022_02_01_214654_add_pos_status_to_sellers_table`), so OFF is the state of every newly approved seller: this is the
 * ordinary case rather than an edge of it.
 *
 * The gate is now `App\Http\Middleware\EnsureTheTillIsOpenToThisSeller`, aliased `vendor.till` and carried by the route GROUP,
 * which is why these statements are written against the group rather than against the one screen that used to ask. The admin
 * panel's till is deliberately not gated this way -- the platform's own till is not opened per seller -- and
 * `test_no_route_outside_the_vendor_till_carries_this_gate` is what holds that line.
 */
class TheVendorTillOpensOnlyWhenBothSwitchesDoTest extends PosTillTestCase
{
    use CountsQueries;
    use RendersNoViews;

    /** What `access_Denied` reads as in the locale these tests run in, which is the key the seller app's own twin answers. */
    private const REFUSAL = 'Access denied';

    /** @return array<string, array{0: string}> */
    public static function theSwitchThatIsOff(): array
    {
        return [
            'the platform has not turned the vendor till on' => ['seller_pos'],
            "this seller's own till is not open" => ['pos_status'],
        ];
    }

    // ---- where the gate is ----

    public function test_the_gate_is_carried_by_the_whole_till_group_and_not_by_one_screen(): void
    {
        $till = $this->theRoutesOfTheVendorTill();

        $this->assertCount(
            19,
            $till,
            'The vendor till is nineteen routes across three controllers. If that count moved, read the group again and make '
            . 'sure the route that joined it is one a closed till should refuse.',
        );
        foreach ($till as $name => $route) {
            $this->assertContains('vendor.till', $route->middleware(), $name . ' is a till route that no switch closes.');
        }
    }

    public function test_no_route_outside_the_vendor_till_carries_this_gate(): void
    {
        // The route's OWN middleware, which is where a group's alias lands at registration. `gatherMiddleware()` would be
        // the fuller answer and cannot be asked of every route in the table: it instantiates each controller to read the
        // middleware declared inside it, and the first one that reaches a service provider needing credentials ends the run.
        $gated = [];
        foreach (Route::getRoutes() as $route) {
            if (in_array('vendor.till', $route->middleware(), true)) {
                $gated[] = $route->getName() ?? $route->uri();
            }
        }

        $this->assertSame(
            array_keys($this->theRoutesOfTheVendorTill()),
            $gated,
            'Only the vendor panel\'s till is opened per seller. The admin panel\'s till has no such switch, by design.',
        );
    }

    // ---- what a closed switch does ----

    #[DataProvider('theSwitchThatIsOff')]
    public function test_a_closed_till_refuses_its_own_page(string $switch): void
    {
        $this->closeTheTill(by: $switch);

        $response = $this->actingAtTill(self::VENDOR_TILL)->get(route('vendor.pos.index'));

        $response->assertRedirect(route('vendor.dashboard.index'));
        $this->assertSame(['warning'], $this->toastTypes());
        $this->assertSame([self::REFUSAL], array_column(session('laravel-toaster-magic::messages', []), 'message'));
    }

    #[DataProvider('theSwitchThatIsOff')]
    public function test_a_closed_till_refuses_every_route_of_the_group_and_not_only_the_page(string $switch): void
    {
        $this->closeTheTill(by: $switch);

        $answered = [];
        foreach ($this->theRoutesOfTheVendorTill() as $name => $route) {
            $method = in_array('GET', $route->methods(), true) ? 'get' : 'post';
            $answered[$name] = $this->actingAtTill(self::VENDOR_TILL)->{$method}('/' . $route->uri())->status();
        }

        $this->assertSame(
            array_fill_keys(array_keys($answered), 302),
            $answered,
            'Every route of a closed till is turned away before its controller runs.',
        );
    }

    #[DataProvider('theSwitchThatIsOff')]
    public function test_a_closed_till_answers_a_request_that_expects_json_with_403(string $switch): void
    {
        $this->shelfProduct(id: 31, stock: 5, till: self::VENDOR_TILL);
        $this->closeTheTill(by: $switch);

        $this->actingAtTill(self::VENDOR_TILL)
            ->withSession([SessionKey::CURRENT_USER => 'walk-in-customer-1', SessionKey::CART_NAME => ['walk-in-customer-1']])
            ->postJson('/vendor/pos/add-to-cart', ['id' => 31, 'quantity' => 1])
            ->assertForbidden()
            ->assertExactJson(['message' => self::REFUSAL]);

        $this->assertNull(session('walk-in-customer-1'), 'A refused add-to-cart leaves no line behind it.');
    }

    public function test_a_sale_posted_at_a_closed_till_is_not_written(): void
    {
        $this->shelfProduct(id: 32, stock: 5, till: self::VENDOR_TILL);
        $this->givenCartAtTill(self::VENDOR_TILL, [32 => 2]);
        $this->closeTheTill(by: 'pos_status');

        $this->placeSaleAtTill(self::VENDOR_TILL, 200.0)->assertRedirect(route('vendor.dashboard.index'));

        $this->assertSame(0, Order::query()->count(), 'A closed till sells nothing.');
        $this->assertSame(0, DB::table('order_details')->count());
        $this->assertSame(5, (int) Product::query()->whereKey(32)->value('current_stock'), 'And takes no stock.');
    }

    public function test_a_freshly_approved_seller_has_no_till(): void
    {
        DB::table('sellers')->insert(['id' => 8, 'f_name' => 'Newly approved', 'status' => 'approved']);

        $this->assertSame(
            0,
            (int) DB::table('sellers')->where('id', 8)->value('pos_status'),
            'A seller nobody has opened the till to carries the column default, which production sets to 0.',
        );

        $this->actingAs((new Seller())->forceFill(['id' => 8, 'f_name' => 'Newly approved']), 'seller')
            ->get(route('vendor.pos.index'))
            ->assertRedirect(route('vendor.dashboard.index'));
    }

    // ---- and what an open one still does ----

    public function test_both_switches_open_let_the_till_take_a_line(): void
    {
        $this->shelfProduct(id: 33, stock: 5, till: self::VENDOR_TILL);

        $added = $this->addToCartAtTill(self::VENDOR_TILL, ['id' => 33, 'quantity' => 2]);

        $this->assertSame(200, $added['http']);
        $this->assertSame(33, (int) $added['cart'][0]['id']);
    }

    public function test_the_shelf_of_the_till_asks_no_more_for_many_goods_than_for_two(): void
    {
        $this->renderNoViews();
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('currency_code')->nullable();
            $table->decimal('currency_rate', 16, 6)->nullable();
        });
        $goods = fn (): LengthAwarePaginator => $this->actingAtTill(self::VENDOR_TILL)->get(route('vendor.pos.index'))->assertOk()->viewData('products');
        $this->goodsOnTheShelf(from: 41, to: 42);
        $goods();
        $ofTwo = $this->queriesOf($goods);
        $this->goodsOnTheShelf(from: 43, to: 50);
        $shelf = null;

        $ofMany = $this->queriesOf(static function () use ($goods, &$shelf): void {
            $shelf = $goods();
        });

        $this->assertCount(10, $shelf);
        $this->assertSame($ofTwo, $ofMany);
        $this->assertSame(0, $this->queriesOf(static fn () => collect($shelf->items())->each(static fn (Product $product): array => [$product->seller, $product->clearanceSale])));
    }

    private function goodsOnTheShelf(int $from, int $to): void
    {
        foreach (range($from, $to) as $product) {
            $this->shelfProduct(id: $product, stock: 5, till: self::VENDOR_TILL);
        }
    }

    public function test_the_admin_till_takes_a_line_with_both_of_the_vendors_switches_off(): void
    {
        $this->shelfProduct(id: 34, stock: 5);
        $this->closeTheTill(by: 'seller_pos');
        $this->closeTheTill(by: 'pos_status');

        $added = $this->addToCartAtTill(self::ADMIN_TILL, ['id' => 34, 'quantity' => 2]);

        $this->assertSame(200, $added['http'], 'The platform\'s own till is not opened per seller.');
        $this->assertSame(34, (int) $added['cart'][0]['id']);
    }

    /** Turns one of the two switches off, leaving the other as the open world left it. */
    private function closeTheTill(string $by): void
    {
        if ($by === 'seller_pos') {
            DB::table('business_settings')->where('type', 'seller_pos')->update(['value' => 0]);
            Cache::flush();

            return;
        }

        DB::table('sellers')->where('id', self::SELLER_ID)->update(['pos_status' => 0]);
    }

    /**
     * The registered routes of the vendor panel's till, by name.
     *
     * Read from the router rather than listed here, so a route added to the group is a route these statements cover.
     *
     * @return array<string, RegisteredRoute>
     */
    private function theRoutesOfTheVendorTill(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'vendor.pos.')) {
                $routes[(string) $route->getName()] = $route;
            }
        }

        return $routes;
    }
}
