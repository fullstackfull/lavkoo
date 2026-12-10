<?php

namespace Tests\Support;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use LogicException;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Which routes of the admin panel read a kind of data a staff country scope has to narrow, read from the real route table and the source of the controllers (GCC-14c). It is a
 * pattern check over source text, so it has blind spots -- a controller that reaches the data only through a TRAIT the markers do not name is not seen, because a trait's source
 * lives in its own file -- and the guards that use it keep a hand table for the ones found by hand.
 *
 * Two readings, both over the routes whose middleware holds `admin`:
 *  - a route reads the data when the source of its own action, its path or its parameters say so;
 *  - a controller reads it when its file does, in any of its actions or helpers, so that a route that delegates to a helper of its controller is not missed.
 *
 * A survey may ask for its action source to be read ONE HOP DEEP, with `markersThroughOneDelegationHop()`. Without the hop, an action whose whole body is
 * `return $this->someService->doIt($request);` reads as touching nothing at all, however much the service touches -- a blind spot that grows every time a controller is
 * thinned, and this programme thins controllers. With it, the source of each method the action calls on a typed property or a typed parameter of its own is read too, and
 * only when that method is declared under `app/` or `Modules/`: a call into the framework or a package is not followed, and neither is the hop's own hop, so the walk still
 * terminates on one file per call. A service that reaches the data through a service of ITS own is still a blind spot, and still the hand table's business.
 *
 * **The hop is named per MARKER, not per survey, and that is a measurement and not caution.** A marker that names a CALL means the same thing one hop out: a route whose
 * service calls `Order::`, `productRepo` or `Excel::download` reads orders, reads products, exports. A marker that matches a bare STRING does not, because one hop out the
 * strings land in field schemas, column headings, option lists and view keys that no route reads. Every false positive measured when the hop was a per-survey switch was
 * one of those two kinds: the governance survey's `audit trail` marker, narrowed ON PURPOSE to exclude the `AuditLogger` forty controllers WRITE through, put 21 recording
 * controllers into a survey of the screens that SHOW the trail; the export survey's `file response` pattern matched `$request->file(...)`, an upload being read; the order
 * survey's `relation` matched `translate('orders')` in a spreadsheet heading, `'orders'` in a theme block's option list and `'orders' => $shipments->count()` in view
 * data; and the product survey's `product id in the request` matched `'product_ids'` in the theme builder's field schema. So a survey names the markers it stands behind
 * one hop out, and a marker not named is still read in the action's own source, exactly as before.
 */
abstract class StaffRouteScanner
{
    /** @return array<string, string> what in the source of a file or an action means that it reads the data, by name: a regular expression each */
    abstract protected function sourceMarkers(): array;

    /** @return list<string> why the path or the parameters of a route say that it names the data */
    abstract protected function nameReasons(RoutingRoute $route): array;

    /** @return list<string> the names of this survey's markers that mean the same thing one delegation hop out: see the note on the class. */
    protected function markersThroughOneDelegationHop(): array
    {
        return [];
    }

    /**
     * @param string $readingKey the key under which the routes that read the data are listed for each controller
     * @return array<string, array<string, mixed>> the admin controllers that read the data, by class: `file`, `routes` (all of them), the reading routes, the markers of the file
     */
    protected function scan(string $readingKey): array
    {
        $found = [];
        foreach ($this->adminRoutes() as $route) {
            $class = ltrim((string) $route->getControllerClass(), '\\');
            if ($class === '' || !class_exists($class)) {
                continue;
            }

            $found[$class]['routes'][] = $this->keyOf(route: $route);
            if ($this->routeReasons(route: $route) !== []) {
                $found[$class][$readingKey][] = $this->keyOf(route: $route);
            }
        }

        $controllers = [];
        foreach ($found as $class => $routes) {
            $file = (string) (new ReflectionClass($class))->getFileName();
            $markers = array_keys(array_filter($this->sourceMarkers(), static fn (string $pattern): bool => preg_match($pattern, (string) file_get_contents($file)) === 1));
            if ($markers !== [] || ($routes[$readingKey] ?? []) !== []) {
                $controllers[$class] = ['file' => $file, 'routes' => $routes['routes'], $readingKey => $routes[$readingKey] ?? [], 'markers' => $markers];
            }
        }
        ksort($controllers);

        return $controllers;
    }

    /** @return list<RoutingRoute> */
    public function adminRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (RoutingRoute $route): bool => in_array('admin', $this->declaredMiddleware(route: $route), true)));
    }

    /** @return list<string> why a route reads the data or names it: empty when it does not */
    protected function routeReasons(RoutingRoute $route): array
    {
        $markers = $this->sourceMarkers();
        $throughHop = $this->markersThroughOneDelegationHop();
        $unknown = array_diff($throughHop, array_keys($markers));
        if ($unknown !== []) {
            throw new LogicException(static::class . ' sends markers through a delegation hop that it does not define: ' . implode(', ', $unknown));
        }

        $own = $this->actionSource(route: $route);
        $delegated = $throughHop === [] ? '' : $this->delegatedSource(route: $route, body: $own);

        $reasons = [];
        foreach ($markers as $name => $pattern) {
            $source = in_array($name, $throughHop, true) ? $own . $delegated : $own;
            if (preg_match($pattern, $source) === 1) {
                $reasons[] = $name;
            }
        }

        return [...$reasons, ...$this->nameReasons(route: $route)];
    }

    public function keyOf(RoutingRoute $route): string
    {
        return implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri();
    }

    /** @return list<string> the middleware the route really runs: what is declared on it and its groups, less what it opts out of with withoutMiddleware() */
    private function declaredMiddleware(RoutingRoute $route): array
    {
        $declared = array_map(static fn ($middleware): string => is_string($middleware) ? $middleware : 'closure', (array) $route->middleware());

        return array_values(array_diff($declared, array_map('strval', $route->excludedMiddleware())));
    }

    private function actionSource(RoutingRoute $route): string
    {
        $action = $route->getActionName();
        if (!str_contains($action, '@')) {
            return '';
        }

        [$class, $method] = explode('@', $action, 2);

        return $this->sourceOfMethod(class: $class, method: $method);
    }

    /** What the action's own body delegates to, one hop deep: read for the markers the survey sends through the hop, and for no others. */
    private function delegatedSource(RoutingRoute $route, string $body): string
    {
        $action = $route->getActionName();
        if (!str_contains($action, '@')) {
            return '';
        }

        [$class, $method] = explode('@', $action, 2);

        return $this->sourceOneHopOn(class: $class, method: $method, body: $body);
    }

    /** The source of a method of this application, or '' when it is not declared under `app/` or `Modules/` -- which is how the hop refuses to follow the framework. */
    private function sourceOfMethod(string $class, string $method): string
    {
        if (!class_exists($class) || !method_exists($class, $method)) {
            return '';
        }

        $reflection = new ReflectionMethod($class, $method);
        $file = (string) $reflection->getFileName();
        if (!str_starts_with($file, base_path('app') . '/') && !str_starts_with($file, base_path('Modules') . '/')) {
            return '';
        }

        $lines = (array) file($file);

        return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
    }

    /** The source of every method the action calls on a typed property or a typed parameter of its own, each once. */
    private function sourceOneHopOn(string $class, string $method, string $body): string
    {
        if (preg_match_all('/\$(this->)?(\w+)->(\w+)\(/', $body, $calls, PREG_SET_ORDER) === 0) {
            return '';
        }

        $hop = '';
        $seen = [];
        foreach ($calls as [, $onThis, $holder, $called]) {
            if (isset($seen[$holder . '::' . $called])) {
                continue;
            }
            $seen[$holder . '::' . $called] = true;
            $type = $onThis === '' ? $this->typeOfParameter(class: $class, method: $method, parameter: $holder) : $this->typeOfProperty(class: $class, property: $holder);
            if ($type !== null) {
                $delegated = $this->sourceOfMethod(class: $type, method: $called);
                $hop .= $delegated . $this->sourceOfOwnHelpers(class: $type, body: $delegated);
            }
        }

        return $hop;
    }

    /**
     * The bodies of the hop's OWN methods that the hop calls on `$this`, which are not a second hop: they are the same class in the same
     * file, and the scan already reads a controller's whole file for exactly this reason.
     *
     * A service that extracts the read it shares between two of its actions into a private helper would otherwise take the read out of the
     * survey's sight -- which is what happened when `Services\Pos\TillCart` gave its four cart actions one `productOnTheShelf()`, and the
     * admin till's cart controller stopped reading products as far as this scan could tell. One level only: a helper's own
     * `$this->property->method()` is a further hop and is still not followed.
     */
    private function sourceOfOwnHelpers(string $class, string $body): string
    {
        if (preg_match_all('/\$this->(\w+)\(/', $body, $calls) === 0) {
            return '';
        }

        $source = '';
        foreach (array_unique($calls[1]) as $called) {
            $source .= $this->sourceOfMethod(class: $class, method: $called);
        }

        return $source;
    }

    /** The class a property of the controller holds, or null when it has no class type: a union, a built-in and an untyped property are all not followed. */
    private function typeOfProperty(string $class, string $property): ?string
    {
        try {
            $type = (new ReflectionProperty($class, $property))->getType();
        } catch (ReflectionException) {
            return null;
        }

        return $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
    }

    /** The class a parameter of the action holds, so that a service injected into the method is followed as one injected into the constructor is. */
    private function typeOfParameter(string $class, string $method, string $parameter): ?string
    {
        if (!class_exists($class) || !method_exists($class, $method)) {
            return null;
        }

        foreach ((new ReflectionMethod($class, $method))->getParameters() as $candidate) {
            if ($candidate->getName() !== $parameter) {
                continue;
            }
            $type = $candidate->getType();

            return $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
        }

        return null;
    }
}
