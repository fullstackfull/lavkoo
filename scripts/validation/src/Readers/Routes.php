<?php

namespace Lavkoo\Validation\Readers;

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Lavkoo\Validation\Feature;

/** Every address of the router, with who may ask for it. The routes of the debug tools are left out: they are of the installation, not of LAVKOO. */
final class Routes
{
    private const TOOLS = '#^(_debugbar|_ignition|sanctum/csrf-cookie|telescope)#';

    /** Guards that say who, or on what condition; the others are plumbing. */
    private const SAYS_WHO = '/^(module:|seller_can:|platform_admin_can:|platform_admin_level:|admin_step_up|platform_admin_step_up|second_approver|seller_owner|seller_all_markets|vendor\.till|storefront\.method|storefront\.wallet|storefront\.sellable|signed|deliverysyria_auth|auth:)/';

    /** A permission of the panel whose screens belong to the platform as a whole and not to one country. */
    private const OF_THE_PLATFORM = ['module:business_settings', 'module:3rd_party_setup', 'module:system_settings', 'module:dashboard'];

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        $features = [];
        foreach (Route::getRoutes() as $route) {
            if (preg_match(self::TOOLS, $route->uri())) {
                continue;
            }
            $features[] = $this->feature($route);
        }

        return $features;
    }

    public static function keyOf(RegisteredRoute $route): string
    {
        $methods = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
        sort($methods);

        return (count($methods) > 4 ? 'ANY' : implode('|', $methods)) . ' ' . $route->uri();
    }

    public static function surfaceOf(string $uri): string
    {
        return match (true) {
            (bool) preg_match('#^admin/(theme|app-builder|app-carousel)\b#', $uri) => 'theme-studio',
            (bool) preg_match('#^(admin|login)(/|$)#', $uri) => 'admin',
            str_starts_with($uri, 'api/platform-admin') => 'super-admin',
            (bool) preg_match('#^api/v[23]/(delivery-?man|deliveryman)#', $uri) => 'delivery',
            (bool) preg_match('#^api/v[23]/(seller|ls-lib-update)|^api/v3/#', $uri) => 'seller-app',
            (bool) preg_match('#^api/v[12]/#', $uri) => 'customer-app',
            str_starts_with($uri, 'api/') || str_starts_with($uri, 'oauth/') => 'platform',
            (bool) preg_match('#^(vendor|seller)(/|$)#', $uri) => 'vendor',
            default => 'website',
        };
    }

    /** @return array<string, mixed> */
    private function feature(RegisteredRoute $route): array
    {
        $uri = $route->uri();
        $guards = array_values(array_filter((array) $route->middleware(), 'is_string'));
        $who = array_values(array_filter($guards, static fn (string $guard): bool => (bool) preg_match(self::SAYS_WHO, $guard)));
        foreach ($guards as $guard) {
            if (preg_match('/^App\\\\Http\\\\Middleware\\\\(?:EnsureStorefrontPermission:(.+)|(EnsureMasterAdmin))$/', $guard, $found)) {
                $who[] = ($found[1] ?? '') !== '' ? 'storefront_permission:' . $found[1] : 'master_admin';
            }
        }
        $surface = self::surfaceOf($uri);
        preg_match_all('/\{(\w+)\??\}/', $uri, $parameters);
        $action = $route->getActionName();

        return Feature::of(
            kind: 'route',
            surface: $surface,
            key: self::keyOf($route),
            name: $route->getName() ?: $uri,
            source: $action === 'Closure' ? 'routes' : str_replace(['App\\Http\\Controllers\\', 'Modules\\'], ['', 'Modules/'], $action),
            facts: [
                'market' => $surface === 'platform' || array_intersect($who, self::OF_THE_PLATFORM) !== [] ? Feature::PLATFORM : Feature::EACH_MARKET,
                'role' => $this->role($guards, $surface, $uri),
                'permission' => implode(', ', array_diff($who, ['auth:api', 'auth:web', 'auth:customer'])),
                'needs' => implode('; ', array_filter([
                    $parameters[1] === [] ? '' : 'a record for {' . implode('}, {', $parameters[1]) . '}',
                    in_array('App\\Http\\Middleware\\EnsureGatewayTakesThisPayment', $guards, true) ? 'the gateway switched on and a payment begun with it' : '',
                    str_contains($uri, 'auction') ? 'the Auction add-on, which is not in this repository' : '',
                ])),
                'untestable' => str_starts_with($uri, 'admin/auction') || str_starts_with($uri, 'customer/auction') || str_starts_with($uri, 'vendor/auction') ? 'The Auction add-on is not in the repository' : '',
            ],
        );
    }

    /** @param list<string> $guards */
    private function role(array $guards, string $surface, string $uri): string
    {
        $has = static fn (string ...$names): bool => array_intersect($names, $guards) !== [];

        return match (true) {
            $has('admin') => 'employee',
            $has('platform_admin_auth') => 'platform owner',
            $has('seller', 'seller_api_auth') => 'shop owner or staff',
            $has('delivery_man_auth') => 'courier',
            $has('auth:api', 'customer', 'auth:customer') => 'customer',
            $has('apiGuestCheck', 'guestCheck') => 'customer or guest',
            $has('auth:web', 'auth:sanctum') => 'signed-in user',
            (bool) preg_match('#webhook|callback|notification$#', $uri) => 'outside system',
            in_array($surface, ['admin', 'theme-studio'], true) => 'visitor of the sign-in page',
            default => 'anyone',
        };
    }
}
