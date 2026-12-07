<?php

namespace Tests\Unit\Architecture;

use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Every route this platform registers can be served: the method it points at exists, and every collaborator that method asks for can be
 * built.
 *
 * A route is a promise made at boot and kept at the request. Laravel checks neither half of it: a route may name a controller method that
 * was never written, or a method may type-hint an interface nothing binds, and the application boots, the route list prints it, and the
 * first visitor gets a 500. Neither half is visible in a diff -- the route and the signature are usually in different files, often in
 * different modules -- and a test that drives a screen covers only the screens somebody wrote a test for.
 *
 * ## What it found when it was written
 *
 * Four routes of the route table named methods that do not exist, and every request to any of them raised
 * `BadMethodCallException` and answered 500:
 *
 *   - `ai/{ai}` as POST, PATCH/PUT and DELETE -- `Route::resource('ai', AIController::class)` in the AI module registered the seven
 *     actions of a resource against a controller that had been scaffolded with four. The same registration served `GET ai`, the
 *     scaffold's "Hello World" page, on the public domain behind no middleware at all, and `ai/create`, `ai/{ai}` and `ai/{ai}/edit`
 *     answered 500 for want of the views the scaffold never came with. All seven were removed, with the scaffolded controller and its
 *     views: nothing in the application named one of them, and the module's real screens are its AI settings, which this did not touch.
 *   - `admin/blog/section-view`, a POST to `BlogController::sectionView`, written nowhere in the module and called by no screen or script
 *     of the panel. Removed.
 *
 * The departures are declared in {@see \Tests\Feature\Storefront\SaudiRouteSurfaceTest}, which is what holds the shape of the route
 * surface against main; this case holds that each surviving route can answer.
 *
 * ## What the second half checks, and what it cannot
 *
 * The collaborators are read from the signature and checked against the container WITHOUT building them: a concrete class the autoloader
 * can find is buildable, an interface or an abstract class is buildable only if something binds it. Nothing is instantiated, because
 * instantiating a controller's dependencies here would run their constructors -- settings read, connections opened -- and this case is
 * about the signature, not about the state of a database. So it catches the hint that names nothing and the interface nobody bound; it
 * does not catch a binding that throws when it is used.
 */
final class EveryRouteCanBeServedTest extends TestCase
{
    /** Parameters whose type is a framework request, a route model or a value the router itself fills: they are not asked of the container. */
    private const FILLED_BY_THE_ROUTER = [
        \Illuminate\Http\Request::class,
        \Illuminate\Foundation\Http\FormRequest::class,
    ];

    public function test_every_route_points_at_a_method_that_exists(): void
    {
        $missing = [];

        foreach ($this->everyControllerAction() as $route => [$class, $method]) {
            if (!class_exists($class)) {
                $missing[$route] = "no class {$class}";

                continue;
            }

            if (!method_exists($class, $method)) {
                $missing[$route] = "no method {$method}()";
            }
        }

        $this->assertSame([], $missing, 'these routes are registered and cannot be served: every request to one of them answers 500');
    }

    public function test_every_collaborator_a_route_action_asks_for_can_be_built(): void
    {
        $unbuildable = [];

        foreach ($this->everyControllerAction() as $route => [$class, $method]) {
            if (!class_exists($class) || !method_exists($class, $method)) {
                continue;
            }

            foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
                $type = $parameter->getType();

                if (!$type instanceof ReflectionNamedType || $type->isBuiltin() || in_array($type->getName(), self::FILLED_BY_THE_ROUTER, true)) {
                    continue;
                }

                $reason = $this->whyItCannotBeBuilt($type->getName());

                if ($reason !== null) {
                    $unbuildable["{$route} asks for {$type->getName()}"] = $reason;
                }
            }
        }

        $this->assertSame([], $unbuildable, 'these route actions ask the container for something it cannot give them');
    }

    private function whyItCannotBeBuilt(string $type): ?string
    {
        if (interface_exists($type)) {
            return app()->bound($type) ? null : 'an interface nothing binds';
        }

        if (!class_exists($type)) {
            return 'neither a class nor an interface';
        }

        return (new ReflectionClass($type))->isAbstract() && !app()->bound($type) ? 'abstract and nothing binds it' : null;
    }

    /**
     * Every route whose action is a controller method, by `METHOD uri`. A route served by a closure has no signature to read and is left
     * out; the router has already resolved an invokable controller to its `__invoke`.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function everyControllerAction(): array
    {
        $actions = [];

        foreach (app('router')->getRoutes() as $route) {
            $uses = $route->getAction('uses');

            if (!is_string($uses) || !str_contains($uses, '@')) {
                continue;
            }

            [$class, $method] = explode('@', $uses, 2);
            $actions[implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri()] = [$class, $method];
        }

        ksort($actions);

        return $actions;
    }
}
