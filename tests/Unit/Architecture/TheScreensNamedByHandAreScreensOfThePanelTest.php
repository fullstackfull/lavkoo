<?php

namespace Tests\Unit\Architecture;

use App\Services\Staff\StaffMarketScreens;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * {@see StaffMarketScreens} names by hand the few screens whose own registry does not say whether one country of an employee is enough to
 * open them (GCC-14, g:254). A name that no route reaches decides nothing, and nothing else would say so: a renamed action would fall back
 * to the rule for a screen nobody described, and a list of rows of no country would open with one country's role.
 */
class TheScreensNamedByHandAreScreensOfThePanelTest extends TestCase
{
    public function test_every_screen_named_by_hand_is_reached_by_a_route_that_asks_for_a_permission(): void
    {
        $reached = array_unique(array_map(
            static fn (RegisteredRoute $route): string => ltrim((string) $route->getControllerClass(), '\\') . '::' . $route->getActionMethod(),
            array_filter(Route::getRoutes()->getRoutes(), static fn (RegisteredRoute $route): bool => self::asksForAPermission($route)),
        ));

        $this->assertGreaterThan(700, count($reached), 'the premise: the screens of the panel were read');
        $this->assertSame([], array_values(array_diff(self::namedIn(StaffMarketScreens::PARTS_OF_A_MARKET_SCREEN), $reached)));
        $this->assertSame([], array_values(array_diff(self::namedIn(StaffMarketScreens::ROWS_OF_NO_COUNTRY), $reached)));
    }

    public function test_no_screen_is_named_as_one_of_a_market_and_as_one_of_no_country(): void
    {
        $markets = self::namedIn(StaffMarketScreens::PARTS_OF_A_MARKET_SCREEN);
        $noCountry = self::namedIn(StaffMarketScreens::ROWS_OF_NO_COUNTRY);

        $this->assertSame([], array_values(array_intersect($markets, $noCountry)));
        $this->assertSame([$markets, $noCountry], [array_values(array_unique($markets)), array_values(array_unique($noCountry))], 'and each is named once');
    }

    private static function asksForAPermission(RegisteredRoute $route): bool
    {
        $middleware = array_filter((array) $route->middleware(), 'is_string');

        return array_filter($middleware, static fn (string $name): bool => str_starts_with($name, 'module:')) !== [];
    }

    /**
     * @param array<class-string, list<string>> $screens
     * @return list<string>
     */
    private static function namedIn(array $screens): array
    {
        return array_merge(...array_map(
            static fn (string $controller, array $actions): array => array_map(static fn (string $action): string => "{$controller}::{$action}", $actions),
            array_keys($screens),
            $screens,
        ));
    }
}
