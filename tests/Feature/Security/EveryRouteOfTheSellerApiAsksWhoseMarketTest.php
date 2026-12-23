<?php

namespace Tests\Feature\Security;

use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * k:206 and k:207 asked of the whole routing table and not of the surfaces somebody named: every route of the seller API that asks for a token, called
 * by the owner of a shop and by a member of its staff, naming a market they were not granted. The answer is 403, holds nothing but the refusal, and no row
 * is written. A route added tomorrow is asked too.
 *
 * What a request that names NO market may change is not a question the table can answer, and is asked act by act in `WritesFoundByTheShopAloneTest`.
 */
class EveryRouteOfTheSellerApiAsksWhoseMarketTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const STAFF_TOKEN = 'staff-of-one-market-token-that-is-longer-than-thirty-characters';

    /** The Emirates, in every place a request may name a market: the last two hide it from a gate that reads only the first place that is there. */
    private const WAYS_OF_NAMING_IT = [
        'the header' => [[], ['X-Storefront' => 'AE']],
        'the field, the header empty' => [[SellerMarketScope::REQUEST_FIELD => 'AE'], ['X-Storefront' => '']],
        'the field, the header its own' => [[SellerMarketScope::REQUEST_FIELD => 'AE'], ['X-Storefront' => 'SA']],
    ];

    /** Everything a role can hold, so that no refusal below is the permission's. */
    private const EVERY_PERMISSION = ['products.manage', 'orders.manage', 'payouts.request', 'staff.manage', 'shop_settings.manage', 'promotions.manage'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->switchMarketScopesOn();
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_owner_of_a_shop_of_one_market_reads_and_changes_nothing_in_another(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $this->assertEveryRouteRefuses(token: self::SELLER_TOKEN);
    }

    public function test_a_staff_member_of_one_market_reads_and_changes_nothing_in_another_of_the_shops(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $this->insertRole(self::SELLER, 'All', self::EVERY_PERMISSION), token: self::STAFF_TOKEN);
        $this->grantMarket(sellerId: self::SELLER, market: 'SA', staffId: $staffId);

        $this->assertEveryRouteRefuses(token: self::STAFF_TOKEN);
    }

    private function assertEveryRouteRefuses(string $token): void
    {
        $routes = $this->routesOfTheSellerApi();
        $this->assertGreaterThan(240, count($routes), 'the table has shrunk unrecognisably');

        $wrote = [];
        DB::listen(static function ($query) use (&$wrote): void {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql) === 1) {
                $wrote[] = $query->sql;
            }
        });
        $answered = [];

        foreach ($routes as $route) {
            $uri = substr((string) preg_replace('/\{[^}]+\}/', '1', $route->uri()), strlen('api/v3/seller/'));

            foreach (self::WAYS_OF_NAMING_IT as $how => [$field, $header]) {
                $answer = $this->sellerApi($route->methods()[0], $uri, $field + ['id' => 101, 'order_id' => 101], $token, $header);

                if ($answer->status() !== 403 || array_keys((array) $answer->json()) !== ['errors'] || $answer->json('errors.*.code') !== ['market_scope']) {
                    $answered[] = "{$route->methods()[0]} {$route->uri()} by {$how} answered {$answer->status()}: " . mb_substr((string) $answer->content(), 0, 120);
                }
            }
        }

        $this->assertSame([], $answered);
        $this->assertSame([], $wrote);
    }

    /** @return list<RoutingRoute> every route that asks for a seller's token; signing out is the one that asks no market */
    private function routesOfTheSellerApi(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(static fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v3/seller/')
                && in_array('seller_api_auth', (array) $route->middleware(), true)
                && $route->uri() !== 'api/v3/seller/auth/logout')
            ->values()
            ->all();
    }
}
