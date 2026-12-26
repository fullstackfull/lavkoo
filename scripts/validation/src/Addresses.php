<?php

namespace Lavkoo\Validation;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Which function of the inventory an address of the running platform is, answered by the router itself. */
final class Addresses
{
    /**
     * The key of the route that answers this address, or null when none does. A market's segment (`/eg/products`) is taken off as the
     * platform takes it off, whatever markets this checkout is configured with.
     */
    public static function keyOf(string $method, string $address): ?string
    {
        $path = '/' . ltrim((string) parse_url($address, PHP_URL_PATH), '/');

        return self::answer($method, $path) ?? (preg_match('#^/[a-z]{2}(/.*)?$#', $path, $within) ? self::answer($method, $within[1] ?? '/') : null);
    }

    public static function idOf(string $method, string $address): ?string
    {
        $key = self::keyOf(method: $method, address: $address);

        return $key === null ? null : Feature::id('route', $key);
    }

    private static function answer(string $method, string $path): ?string
    {
        try {
            $route = Route::getRoutes()->match(Request::create($path, $method));
        } catch (HttpExceptionInterface) {
            return null;
        }

        return $route->isFallback ? null : Readers\Routes::keyOf($route);
    }
}
