<?php

namespace Tests\Unit\Architecture;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The product picker an employee searches when editing an order: one handler per panel, and every render of its rows given the order those
 * rows are priced against.
 *
 * `admin-views.order.partials._search-product` and its vendor twin print `data-order-id="{{ $orderId }}"` on every row and price each row
 * with `orderMoney(order: $order, ...)` -- the order's own currency, because an order of a market with its own money was written in that
 * money and a picker that prices its rows in another is offering goods at the wrong price. The partial therefore cannot be rendered with the
 * products alone: `$orderId` is what the row hands back when it is clicked, and `$order` is the money the figure is in. A renderer that
 * passes neither raises `Undefined variable $order` and the panel's search box answers nothing at all.
 *
 * The repository had exactly that renderer. `Admin\Order\OrderController::getSearchEditOrderProductsView` was a copy of the method both
 * panels' `search-for-edit-order-product` routes actually name, left behind on the older controller when the order-edit screens moved to
 * `OrderEditController`: no route reached it, it filtered by `added_by` alone -- no seller, no market -- and it rendered the partial with
 * `compact('products')`. Nothing called it, so nothing broke; it is deleted here, and these three statements are what stop the next copy
 * arriving unnoticed.
 *
 * The census is a weaker instrument than a render, and the live handlers are rendered by `OrderEditPickerCountryTest` and
 * `PickerCountryLabelTest`. What a census adds is reach: it reads every call site in the application, the add-on modules and the two
 * panels' templates, including the two offcanvas includes that no test renders because they need a controller's worth of view data.
 */
final class TheOrderEditProductPickerHasOneOwnerTest extends TestCase
{
    /** The one handler of the picker search, per panel. */
    private const OWNERS = [
        'admin' => 'App\Http\Controllers\Admin\Order\OrderEditController',
        'vendor' => 'App\Http\Controllers\Vendor\Order\OrderEditController',
    ];

    private const HANDLER = 'getSearchEditOrderProductsView';

    /**
     * The partial every picker row is printed by, as the two panels name it. Both panels keep a `_search-product` of their own under
     * `product/`, `reviews/` and `deal/` as well -- different partials that take the products alone -- so the name is anchored on the
     * `order/` directory it belongs to, in both the dotted and the slashed spelling of a view name.
     */
    private const PICKER = ['order.partials._search-product', 'order/partials/_search-product'];

    /**
     * What a renderer has to hand it, as the quoted keys a `compact()` or an `@include` array carries: the row's order id and the order its
     * prices are read in. `'orderId'` does not satisfy `'order'`, because the closing quote is part of the string looked for.
     */
    private const MUST_PASS = ["'orderId'", "'order'"];

    public function test_both_panels_search_the_picker_through_the_order_edit_controller(): void
    {
        $handlers = [];

        foreach (Route::getRoutes() as $route) {
            if (!str_ends_with((string) $route->getActionName(), '@' . self::HANDLER)) {
                continue;
            }

            $handlers[(string) $route->uri()] = (string) strtok((string) $route->getActionName(), '@');
        }

        $this->assertCount(2, $handlers, "the picker search is not registered once per panel:\n" . var_export($handlers, true));

        foreach ($handlers as $uri => $class) {
            $panel = (string) strtok($uri, '/');

            $this->assertArrayHasKey($panel, self::OWNERS, "a third panel registered the picker search at {$uri}");
            $this->assertSame(self::OWNERS[$panel], $class, "{$uri} is handled outside the order-edit controller, so its rows are built by a second copy");
        }
    }

    /**
     * No class outside those two declares the handler.
     *
     * A second copy is dead the moment it is written -- no route names it -- and dead code is what the deleted one was: a handler whose
     * filters and view data had drifted years behind the routed one's while reading as though it served the screen.
     */
    public function test_no_second_copy_of_the_picker_search_is_declared(): void
    {
        $declaredBy = [];

        foreach ($this->sourceFiles(['app', 'Modules'], 'php') as $file) {
            $source = (string) file_get_contents($file);

            if (preg_match('/function\s+' . self::HANDLER . '\s*\(/', $source) !== 1) {
                continue;
            }

            $declaredBy[] = $this->classDeclaredIn($source) ?? $file;
        }

        sort($declaredBy);

        $this->assertSame(array_values(self::OWNERS), $declaredBy, 'the picker search is declared outside the two order-edit controllers');
    }

    /**
     * Every render of the picker passes both.
     *
     * Read as the text of the call rather than as a rendered page, so it reaches the controllers, the two offcanvas includes and anything an
     * add-on module renders. It cannot pass by finding nothing: the four renderers left once the dead copy went -- a handler and an
     * offcanvas include per panel -- are pinned as a floor.
     */
    public function test_every_render_of_the_picker_passes_the_order_it_prices_against(): void
    {
        $renderers = [];
        $missing = [];

        foreach ($this->sourceFiles(['app', 'Modules', 'resources/views'], 'php') as $file) {
            $source = (string) file_get_contents($file);

            foreach (self::PICKER as $name) {
                $offset = 0;

                while (($at = strpos($source, $name . "'", $offset)) !== false) {
                    $offset = $at + 1;
                    $call = substr($source, $at, 300);
                    $where = sprintf('%s => %s', $this->relative($file), trim((string) strtok($call, "\n")));
                    $renderers[] = $where;

                    foreach (self::MUST_PASS as $key) {
                        if (!str_contains($call, $key)) {
                            $missing[] = $where . ' (no ' . $key . ')';
                        }
                    }
                }
            }
        }

        $this->assertSame([], $missing, "these renders of the order-edit picker are missing the order they price against:\n" . implode("\n", $missing));
        $this->assertGreaterThanOrEqual(4, count($renderers), "fewer renders than when this was measured, so the scan is reading less than it was written against:\n" . implode("\n", $renderers));
    }

    /** @return list<string> */
    private function sourceFiles(array $directories, string $extension): array
    {
        $files = [];

        foreach ($directories as $directory) {
            $path = base_path($directory);

            if (!is_dir($path)) {
                continue;
            }

            /** @var iterable<\SplFileInfo> $found */
            $found = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

            foreach ($found as $file) {
                if ($file->getExtension() === $extension) {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }

    private function classDeclaredIn(string $source): ?string
    {
        if (preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1) {
            return null;
        }

        if (preg_match('/^(?:abstract\s+|final\s+|readonly\s+)*class\s+(\w+)/m', $source, $class) !== 1) {
            return null;
        }

        return trim($namespace[1]) . '\\' . $class[1];
    }

    private function relative(string $file): string
    {
        return str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file);
    }
}
