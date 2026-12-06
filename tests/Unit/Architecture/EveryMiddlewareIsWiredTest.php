<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every middleware class the application declares is named somewhere that could put it in front of a request.
 *
 * A middleware nobody wires up is not merely dead: it is a trap with a name on it. `bootstrap/app.php` is the one place a
 * middleware becomes real in this application -- as a global entry, a group entry, or an alias -- and a class that appears in
 * none of it, in no route file and in nothing else the application loads, runs for nobody. The next person to read the
 * directory cannot tell that from the ones that do run, and the names are the problem:
 *
 *   - `SellerApiMiddleware` was `return $next($request);` and nothing else -- a pass-through sitting one word away from
 *     `SellerApiAuthMiddleware`, which is the actual seller API gate (`seller_api_auth`). Aliasing the wrong one of those two
 *     onto the seller routes would have authenticated nobody, and it would have done it silently.
 *   - `AuthorizationToolMiddleware` set `Authorization` from the `X-Access-Token` header unconditionally, so a request that
 *     did not send that header had its `Authorization` header overwritten with nothing. Neither Flutter application sends that
 *     header and nothing in the backend read it but the middleware itself.
 *
 * Both were deleted rather than wired, because nothing wanted either of them. **The fix for a class this test names is to wire
 * it or to delete it, not to add it to a list here** -- which is why there is no list.
 *
 * A middleware applied only through its alias still passes: the alias map in `bootstrap/app.php` names the class to alias it.
 */
class EveryMiddlewareIsWiredTest extends TestCase
{
    public function test_no_middleware_class_is_left_where_nothing_can_reach_it(): void
    {
        $root = dirname(__DIR__, 3);
        $middleware = $this->middlewareClassesIn($root);

        $this->assertNotEmpty($middleware, 'the scan found no middleware at all, so it is measuring nothing');

        $wiring = $this->everythingThatCouldWireAMiddleware($root);
        $unwired = array_values(array_filter(
            $middleware,
            static fn (string $class): bool => preg_match('/\b' . preg_quote($class, '/') . '\b/', $wiring) !== 1,
        ));

        $this->assertSame([], $unwired);
    }

    /** @return list<string> the class name of every middleware under any `Http/Middleware` directory of the application */
    private function middlewareClassesIn(string $root): array
    {
        $classes = [];
        foreach ($this->phpFilesIn($root, ['app', 'Modules']) as $file) {
            if (str_contains(str_replace('\\', '/', $file), '/Http/Middleware/')) {
                $classes[] = basename($file, '.php');
            }
        }

        return $classes;
    }

    /**
     * Everything outside the middleware directories that could name a middleware: the one wiring file, the route tables, and
     * the rest of the application -- a controller's constructor, a service provider, a module's own route provider.
     */
    private function everythingThatCouldWireAMiddleware(string $root): string
    {
        $text = file_get_contents($root . '/bootstrap/app.php');

        foreach ($this->phpFilesIn($root, ['routes', 'app', 'Modules', 'config']) as $file) {
            if (str_contains(str_replace('\\', '/', $file), '/Http/Middleware/')) {
                continue;
            }

            $text .= "\n" . file_get_contents($file);
        }

        return $text;
    }

    /** @return list<string> */
    private function phpFilesIn(string $root, array $directories): array
    {
        $files = [];
        foreach ($directories as $directory) {
            $path = $root . DIRECTORY_SEPARATOR . $directory;
            if (!is_dir($path)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }
}
