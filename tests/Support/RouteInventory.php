<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Route;

/** Every route with its name and the middleware its declaration puts on it, one line each: `METHOD uri | name | middleware, middleware`. */
final class RouteInventory
{
    /** @return list<string> */
    public static function lines(): array
    {
        $lines = [];
        foreach (Route::getRoutes() as $route) {
            $guards = implode(', ', array_map(static fn (mixed $guard): string => is_string($guard) ? $guard : 'closure', (array) $route->middleware()));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $lines[] = "$method {$route->uri()} | " . ($route->getName() ?: '(none)') . ' | ' . ($guards ?: '(none)');
            }
        }
        $lines = array_values(array_unique($lines));
        sort($lines);

        return $lines;
    }
}
