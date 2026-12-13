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
     * Every file under `routes/` is loaded by something (round 19).
     *
     * This application does not use Laravel's `withRouting()` conventions: `RouteServiceProvider` and five feature providers each name
     * the files they load, one at a time, so a route file is loaded only because somebody wrote its path down. A file nobody names
     * registers nothing -- which reads, to anyone who opens it, exactly like a file that does.
     *
     * Three such files were in the tree, and the second was a loaded gun. `routes/shared.php` held nothing but a header comment.
     * `routes/test.php` held three live routes: a `GET aws-data` that returns the string `bdsb`, a `GET order-email` that renders the
     * order-placed e-mail of the hardcoded order 100207 to whoever asks, and a `POST aws-upload`, named and therefore linkable, that
     * takes an uploaded image and puts it in the platform's S3 bucket -- behind no authentication, no market and no rate limit, because
     * the file was never inside any middleware group. None of it was reachable, because nothing loaded the file. Both are deleted: a
     * file that is one `->group()` away from an open upload endpoint should not be sitting in `routes/`.
     *
     * The third was found by this test on the head that added it, which is the reason it exists: `routes/console.php`, the file a Laravel
     * developer opens to add a closure command. It held `<?php` and nothing else, and nothing loaded it either -- `bootstrap/app.php`
     * never calls `withRouting()`, so the `commands:` argument that would load it is never given. Measured rather than reasoned: an
     * `Artisan::command('r19:probe', ...)` written into it does not appear in `php artisan list --raw`, which prints the same 308 commands
     * either way. Deleted, because a file that silently swallows a command is worse than no file: a console command here is a class under
     * `app/Console/Commands`, which discovery does find.
     *
     * Teeth: confirmed red with an empty `routes/nobody.php` in the tree, and red on `routes/console.php` itself before it went.
     */
    public function test_every_route_file_in_the_tree_is_loaded_by_something(): void
    {
        $unloaded = [];
        foreach ($this->everyRouteFile() as $relative) {
            if (!$this->anySourceNames('routes/' . $relative)) {
                $unloaded[] = 'routes/' . $relative;
            }
        }

        $this->assertSame(
            [],
            $unloaded,
            'a file under routes/ is named by no provider, so nothing it declares is ever registered: ' . implode(', ', $unloaded)
                . '. Load it, or delete it -- an unloaded route file is one line away from serving whatever it holds.',
        );
    }

    /** @return list<string> */
    private function everyRouteFile(): array
    {
        $root = base_path('routes');
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = str_replace($root . '/', '', $file->getPathname());
            }
        }
        sort($files);

        $this->assertNotEmpty($files, 'routes/ is empty, which would make this pass for the wrong reason');

        return $files;
    }

    private function anySourceNames(string $path): bool
    {
        foreach (['app', 'bootstrap', 'Modules', 'config'] as $directory) {
            $where = base_path($directory);
            if (!is_dir($where)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($where, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                if (str_contains((string) file_get_contents($file->getPathname()), $path)) {
                    return true;
                }
            }
        }

        return false;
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
