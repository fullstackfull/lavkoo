<?php

namespace Tests\Support\PublicAnswers;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/** Every address of the platform that somebody other than its staff can ask, read from the router, and what is put in the places of its path. */
final class PublicAddresses
{
    /** Not a shop's answer: the framework's own tools, which a test of their own closes. */
    private const NOT_THE_SHOPS = ['_debugbar', '_ignition', 'oauth', 'sanctum', 'telescope', 'horizon'];

    /** Addresses that hand the caller over to a payment company or to the sign-in of another company, which a test may not reach. */
    private const LEAVES_THE_SHOP = ['payment/', 'customer/auth/login/{service}'];

    /** Posts that start a payment at a company. */
    private const STARTS_A_PAYMENT = '#payment|add-fund|due-amount|add-to-fund#';

    private const PANELS = ['admin', 'vendor', 'seller'];

    /**
     * What each place in a path is filled with: first what belongs to the caller or to everybody, then what belongs to somebody else.
     *
     * @var array<string, list<string|int>>
     */
    private const PLACES = [
        'api/v1/shipping-method/detail/{id}' => [1],
        'api/v1/shipping-method/by-seller/{id}/{seller_is}' => ['21/seller', '1/admin'],
        'api/v1/flash-deals/products/{deal_id}' => [1, 2],
        'api/v1/products/review/{product_id}/{order_id}' => ['12/100101', '12/100102'],
        'api/v1/products/{x}/{product_id}' => [12],
        'api/v1/{x}/page-header/{x}' => [1],
        'api/v1/seller/list/{type}' => ['all', 'top', 'new'],
        'api/v1/coupons/{slug}/seller-wise-coupons' => ['shop-21', 'the-shop'],
        'login/{loginUrl}' => ['admin', 'employee', 'vendor'],
        'cart/recover/{reminder}' => [1],
        'marketing/unsubscribe/{token}' => ['nobodys-token'],
        'customer/set-payment-method/{name}' => ['cash_on_delivery'],
        '{x}/{id}/{fileName?}' => ['1', '2'],
        'digital-product-download/{id}' => [1, 2],
        'generate-invoice/{id}' => [100101, 100102, 100103],
        'refund-request/{id}' => [1, 2],
        'refund-details/{id}' => [1, 2],
        'order-cancel/{id}' => [100101, 100102],
        'seller-profile/{id}' => [21, 0],
        'flash-deals/{id}' => [1, 2],
        'category-ajax/{id}' => [1],
        'go/{code}' => ['nobodys-code'],
        'business-page/{slug}' => ['about-us'],
        'p/{slug}' => ['a-page'],
        'brand/{slug}' => ['brand-1'],
        'category/{slug}' => ['category-1'],
        'blog/{slug}' => ['a-post'],
        'app/blog/{slug}' => ['a-post'],
        'vendor-shop/{slug}' => ['shop-21', 'the-shop'],
        'vendor-shop/{id}' => [21, 0],
        'chat/{type}' => ['vendor', 'delivery-man', 'nobody'],
        '{slug}' => ['lamp-12', 'lamp-11'],
        '{product_id}' => [12],
        '{category_id}' => [1],
        '{brand_id}' => [1],
        '{ticket_id}' => [5, 6],
        '{type}/{id}' => ['seller/21', 'delivery-man/31', 'customer/5', 'customer/6', 'vendor/21'],
        '{type}' => ['seller', 'delivery-man', 'customer', 'vendor', 'admin'],
        '{id}' => [5, 6],
    ];

    public function __construct(private readonly Router $router)
    {
    }

    /** @return array<string, list<string>> each address as the router holds it, with the paths it is asked at */
    public function ofTheShop(): array
    {
        return $this->filled(fn (Route $route): bool => !$this->isOfStaff($route->uri()));
    }

    /**
     * The addresses of the shop that are only posted to. Some of them are read: the filters of the lists, the small cart, the tracking of an order.
     *
     * @return array<string, list<string>>
     */
    public function postedToTheShop(): array
    {
        return $this->filled(
            wanted: fn (Route $route): bool => !in_array('GET', $route->methods(), true) && !$this->isOfStaff($route->uri()) && preg_match(self::STARTS_A_PAYMENT, $route->uri()) === 0,
            method: 'POST',
        );
    }

    /** @return array<string, list<string>> */
    public function ofTheSellersApps(): array
    {
        return $this->filled(static fn (Route $route): bool => preg_match('#^api/v[23]/seller/#', $route->uri()) === 1);
    }

    /** @return array<string, list<string>> */
    public function ofTheRidersApp(): array
    {
        return $this->filled(static fn (Route $route): bool => str_starts_with($route->uri(), 'api/v2/delivery-man/'));
    }

    /** @return array<string, list<string>> */
    private function filled(callable $wanted, string $method = 'GET'): array
    {
        $addresses = [];
        foreach ($this->router->getRoutes() as $route) {
            if (in_array($method, $route->methods(), true) && $wanted($route)) {
                $addresses[$route->uri()] = $this->pathsOf($route->uri());
            }
        }

        return $addresses;
    }

    private function isOfStaff(string $uri): bool
    {
        $first = explode('/', $uri)[0];

        return in_array($first, [...self::PANELS, ...self::NOT_THE_SHOPS], true)
            || preg_match('#^api/(v2|v3|platform-admin)/#', $uri) === 1
            || array_filter(self::LEAVES_THE_SHOP, static fn (string $start): bool => str_starts_with($uri, $start)) !== [];
    }

    /** @return list<string> */
    private function pathsOf(string $uri): array
    {
        if (!str_contains($uri, '{')) {
            return [$uri];
        }
        foreach (self::PLACES as $pattern => $values) {
            if ($pattern === $uri) {
                return array_map(static fn (string|int $value): string => preg_replace('/\{.+\}/', (string) $value, $uri), $values);
            }
        }
        foreach (self::PLACES as $pattern => $values) {
            if (str_starts_with($pattern, '{') && !str_starts_with($pattern, '{x}') && preg_match('/\{.+\}/', $uri, $places) === 1 && str_replace('?', '', $places[0]) === $pattern) {
                return array_map(static fn (string|int $value): string => preg_replace('/\{.+\}/', (string) $value, $uri), $values);
            }
        }
        if (str_ends_with($uri, '/{id}/{fileName?}')) {
            return array_map(static fn (string $value): string => str_replace('{id}/{fileName?}', $value, $uri), self::PLACES['{x}/{id}/{fileName?}']);
        }

        return array_map(static fn (int $value): string => preg_replace('/\{[^}]+\}/', (string) $value, $uri), [1, 2]);
    }
}
