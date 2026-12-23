<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Events\DigitalProductDownloadEvent;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsPosSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\HoldsMoneyInAMarketsWallet;
use Tests\TestCase;

/**
 * Base for the tests that drive the two point-of-sale tills through their own routes.
 *
 * Both panels place a sale with a POST the panel's own JavaScript makes: `admin/pos/order-place` and `vendor/pos/order-place`.
 * No service is called directly and nothing builds the state the guard under test is supposed to detect.
 *
 * The cart the sale is placed from lives in the session. Two helpers put it there. `addToCartAtTill()` drives the till's own
 * add-to-cart route, which is where the panel's own cart comes from, and is what the tests of a quantity or a variant the
 * cashier could actually enter use. `givenCartAtTill()` writes the cart into the session directly, for the states that route
 * cannot produce — a variant renamed off the product after the line was added, a line for a product since deleted — and it
 * writes the keys `CartService::addCartDataOnSession` writes.
 *
 * The heavy request middleware of the panels is switched off, as the panel address tests do; the authentication guard and the
 * controller are not. `AdminMiddleware`, `SellerMiddleware`, `SellerStaffAccessMiddleware`, `ActivationCheckMiddleware` and
 * `ModulePermissionMiddleware` are among those switched off, so these tests say nothing about who may reach the two routes.
 */
abstract class PosTillTestCase extends TestCase
{
    use BuildsPosSchema;
    use HoldsMoneyInAMarketsWallet;
    use RestoresLanguageFiles;

    protected const ADMIN_TILL = 'admin';

    protected const VENDOR_TILL = 'vendor';

    protected const SELLER_ID = 7;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();

        Http::preventStrayRequests();
        Event::fake([DigitalProductDownloadEvent::class]);
        $this->withoutMiddleware([
            AdminMiddleware::class, SellerMiddleware::class, SellerStaffAccessMiddleware::class, ActivationCheckMiddleware::class,
            MaintenanceModeMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->createPosStoreTables();
        // `pos_status` is the seller's half of what `vendor.till` asks of every `vendor/pos/*` route; it defaults to 0, as
        // production's column does, so a till world states that the till is open to this seller.
        DB::table('sellers')->insert(['id' => self::SELLER_ID, 'f_name' => 'Vendor', 'status' => 'approved', 'pos_status' => 1]);
        DB::table('shops')->insert(['id' => 2, 'seller_id' => self::SELLER_ID, 'author_type' => 'vendor', 'name' => 'Vendor shop']);

        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** Signs in as the panel the till belongs to. */
    protected function actingAtTill(string $till): static
    {
        return $till === self::ADMIN_TILL
            ? $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Master Admin']), 'admin')
            : $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor']), 'seller');
    }

    /** The till's own URLs, as its JavaScript posts to them. */
    protected function addToCartUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/add-to-cart' : '/vendor/pos/add-to-cart';
    }

    protected function placeOrderUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/order-place' : '/vendor/pos/order-place';
    }

    /** A product on the shelf, physical unless another type is named, owned by whichever panel's till will sell it. */
    protected function shelfProduct(int $id, int $stock, string $till = self::ADMIN_TILL, float $price = 100.0, ?string $variation = null, string $productType = 'physical'): void
    {
        DB::table('products')->insert([
            'id' => $id,
            'name' => 'Product ' . $id,
            'slug' => 'product-' . $id,
            'code' => 'CODE' . $id,
            'added_by' => $till === self::ADMIN_TILL ? 'admin' : 'seller',
            'user_id' => $till === self::ADMIN_TILL ? 0 : self::SELLER_ID,
            'seller_id' => $till === self::ADMIN_TILL ? 1 : 2,
            'seller_is' => $till === self::ADMIN_TILL ? 'admin' : 'seller',
            'product_type' => $productType,
            'current_stock' => $stock,
            'unit_price' => $price,
            // No discount, declared the way every storefront fixture declares it. `products.discount_type` is nullable in the
            // harness as it is in production's dump, and the quick view's variant price asks for it as a string
            // (`getProductPriceByType(type: 'discount_type')` returns `string|int|float`), so a shelf left with a null there is a
            // fixture that cannot be priced rather than a product a cashier could meet.
            'discount' => 0,
            'discount_type' => 'flat',
            'variation' => $variation ?? json_encode([]),
            'choice_options' => json_encode([]),
            'colors' => json_encode([]),
            'images' => json_encode([]),
            'status' => 1,
            'request_status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Adds a line through the till's OWN add-to-cart route, which is where the panel's cart comes from.
     *
     * @param array<string, mixed> $body the request body the panel's JavaScript posts (id, quantity, colour, choices)
     * @return array{http: int, cart: mixed}
     */
    protected function addToCartAtTill(string $till, array $body, string $cartId = 'walk-in-customer-1'): array
    {
        $this->withSession([SessionKey::CURRENT_USER => $cartId, SessionKey::CART_NAME => [$cartId]]);
        $response = $this->actingAtTill($till)->post($this->addToCartUrl($till), $body);

        return ['http' => $response->status(), 'cart' => session($cartId)];
    }

    /**
     * Puts the cart in the session the way the till's own page does: one line per product.
     *
     * A walk-in customer unless a customer id is given, in which case the cart is the one the till keeps for a saved
     * customer, under the key `CartService::getUserId()` reads the id back out of.
     *
     * A line may name its own `productType`, because `CartService::checkProductTypeDigital()` reads the cart rather than the
     * product row, and the digital branch of the sale is reached by what the cart says.
     */
    protected function givenCartAtTill(string $till, array $lines, int $customerId = 0): string
    {
        $cartId = $customerId === 0 ? 'walk-in-customer-1' : 'saved-customer-' . $customerId;
        $cart = [];
        foreach ($lines as $productId => $line) {
            $quantity = is_array($line) ? (int) $line['quantity'] : (int) $line;
            $cart[] = [
                'id' => $productId,
                'name' => 'Product ' . $productId,
                'quantity' => $quantity,
                'price' => is_array($line) ? (float) ($line['price'] ?? 100.0) : 100.0,
                'discount' => 0,
                'tax' => 0,
                'variant' => is_array($line) ? ($line['variant'] ?? null) : null,
                'variations' => is_array($line) ? ($line['variations'] ?? []) : [],
                'productType' => is_array($line) ? ($line['productType'] ?? 'physical') : 'physical',
                'customerId' => $customerId,
                'customerOnHold' => false,
                'image' => null,
                'maximum_order_quantity' => 1000,
            ];
        }

        // The real writer leaves one top-level `add_to_cart_time` beside the numeric line entries, not one per line.
        $this->withSession([
            SessionKey::CURRENT_USER => $cartId,
            SessionKey::CART_NAME => [$cartId],
            $cartId => $cart + ['add_to_cart_time' => now()],
        ]);

        return $cartId;
    }

    /**
     * The figures a till's own screen is printed from, taken through the controller the screen is served by.
     *
     * The four screen controllers declare ONE method for this, `getCartData()`, and it is `protected`, which is what a screen reaches it
     * as, so it is called bound to the instance rather than made public for a test's convenience. It runs through
     * `Services\Pos\TillCounter`, and calling the panel rather than the service is deliberate -- it is the panel's own answer that is
     * measured, scope rule included.
     *
     * The two SALE controllers are not among them any more. They used to declare `getHoldOrderCalculationData()` for the same purpose,
     * and this helper called it where `getCartData()` was absent; both of their hold-carts actions are
     * `Services\Pos\TillCart`'s now, so they declare no counter read at all and there is nothing here to bind to. What those two panels
     * answer is measured through their own routes instead, by `TheTwoTillsHoldCartsAlikeTest`.
     *
     * What comes back is the whole counter: the customer's three details merged with the figures, which is the array the screens have
     * always read and which `getCartData()` has always returned. It is a strict superset of the item half this helper used to return --
     * `customerName`, `customerPhone` and `customerId` are the only keys the customer half carries, and none of them is a figure -- so
     * every statement written against the item half reads the same values off it.
     *
     * @return array<string, mixed>
     */
    protected function priceTheCounterWith(string $controller, string $till, string $cartName): array
    {
        $this->actingAtTill($till);
        $instance = app($controller);

        $theCounterAsThisTillReadsIt = \Closure::bind(
            fn (string $name): array => $this->getCartData(cartName: $name),
            $instance,
            $controller,
        );

        return $theCounterAsThisTillReadsIt($cartName);
    }

    /** Posts the sale through the till's own place-order route. */
    protected function placeSaleAtTill(string $till, float $amount, array $extra = []): TestResponse
    {
        return $this->actingAtTill($till)->post($this->placeOrderUrl($till), array_merge([
            'amount' => $amount,
            'type' => 'cash',
            'fulfillment' => 'instant',
            'paid_amount' => $amount,
        ], $extra));
    }

    /**
     * The four readings the slice is judged on, taken after a sale was posted.
     *
     * @return array{orders: int, order_details: int, charged: float|null, current_stock: int, movements: list<array{qty_change: int, balance_after: int|null}>}
     */
    protected function readings(int $productId): array
    {
        $order = Order::query()->orderByDesc('id')->first();

        return [
            'orders' => Order::query()->count(),
            'order_details' => DB::table('order_details')->count(),
            'charged' => $order ? (float) $order->order_amount : null,
            'current_stock' => (int) Product::query()->whereKey($productId)->value('current_stock'),
            'movements' => StockMovement::query()->where('product_id', $productId)->orderBy('id')
                ->get(['qty_change', 'balance_after'])
                ->map(static fn (StockMovement $movement): array => [
                    'qty_change' => (int) $movement->qty_change,
                    'balance_after' => $movement->balance_after === null ? null : (int) $movement->balance_after,
                ])->all(),
        ];
    }

    /** The variant quantities of a product's variation JSON, by variant type. */
    protected function variantQuantities(int $productId): array
    {
        $variation = json_decode((string) Product::query()->whereKey($productId)->value('variation'), true) ?: [];

        return collect($variation)->mapWithKeys(static fn (array $variant): array => [$variant['type'] => (int) $variant['qty']])->all();
    }

    /** @return list<string> the kinds of toast (success, error...) the last response asked the next page to show */
    protected function toastTypes(): array
    {
        return array_column(session('laravel-toaster-magic::messages', []), 'type');
    }

    /** A saved customer with money in their wallet, which is what a wallet sale is refused or allowed on. */
    protected function walletCustomer(int $id, float $balance): void
    {
        DB::table('users')->insert([
            'id' => $id, 'f_name' => 'Sara', 'l_name' => 'Alharbi', 'email' => "customer{$id}@example.test",
            'phone' => '0551234567', 'wallet_balance' => $balance, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
