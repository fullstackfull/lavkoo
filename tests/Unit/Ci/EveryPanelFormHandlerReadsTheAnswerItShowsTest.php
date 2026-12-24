<?php

namespace Tests\Unit\Ci;

use Tests\TestCase;

/**
 * A panel form submitted over AJAX whose handler shows the answer without reading it.
 *
 * `public/assets/backend/admin/js/custom.js` binds `.no-reload-form`, a class 39 forms across 34 admin views carry. Its success
 * callback was one line -- `toastMagic.success(response.message)` -- so every answer the server gave was painted as a green success,
 * and with no `error` callback a non-2xx answer was painted as nothing at all.
 *
 * Five of the 29 routes those forms post to answer a refusal as HTTP 200 with a falsy key, which is to say five refusals were shown
 * to an operator as a success:
 *
 *   admin.reviews.status                             Admin\Product\ReviewController::updateStatus       ['status' => 0] review_not_found
 *   admin.delivery-man.emergency-contact.ajax-...    Admin\Deliveryman\EmergencyContactController       ['fail' => 1]   access_Denied
 *   admin.system-setup.currency.status               Admin\Settings\CurrencyController::status          ['status' => 0] twice: the last
 *                                                                                                       currency, and a gateway that
 *                                                                                                       depends on this one
 *   admin.deal.clearance-sale.status-update          Admin\Promotion\ClearanceSaleController            ['status' => 0] no configuration
 *   admin.deal.clearance-sale.product-status-update  ClearanceSaleController::updateProductStatus       ['status' => 0] unit price below
 *                                                                                                       the offer, and a 404 beside it
 *
 * The 200 is deliberate on each of them, and it stays: these screens share one handler, and a 4xx was invisible when they were written.
 * What changed is the handler -- it reads `fail`, reads `status` when the answer carries one, and has an `error` branch -- so the refusal
 * is a warning toast and a 4xx says something. A response carrying neither key is still a success, which is what most of the 29 answer.
 *
 * Two handlers did this job before, in the same file: `.status-update-form` at :344 already branched on `status`, and exactly one view
 * carried it. They are now one handler bound to both classes. Its `error` branch also takes 422's `errors` before the generic `message`,
 * which the old one could not reach: Laravel's 422 carries both, and the generic branch returned first.
 *
 * The third class of the family is why this guard exists rather than a comment. The admin emergency-contact page was moved from
 * `.contact_status_form` to `.no-reload-form` at some point, and `.contact_status_form`'s handler -- the only one in the tree that read
 * `fail` -- stayed behind in `js/admin/emergency-contact.js`, bound to a class no admin view carries. The screen kept working, because
 * the layout's handler took the form; the refusal simply stopped being coloured, and nothing in the tree could tell.
 *
 * So the binding is checked in both directions, per panel, which is the question that would have caught it. A class a panel's views carry
 * and none of its scripts bind is a screen whose form does nothing. A class a panel's scripts bind and none of its views carry is a
 * handler that has been orphaned -- which is what happened here, and is the only one of the two that is silent.
 *
 * The walk covers `Modules/<module>/resources/views` as well as the application's own. A module's admin views `@extends` the same
 * `layouts.admin.app`, so they load the same `custom.js` and are the same screen to an operator; when this guard only read
 * `resources/views`, the blog module's two status forms sat outside it carrying their own copy of the one-line handler.
 */
class EveryPanelFormHandlerReadsTheAnswerItShowsTest extends TestCase
{
    /** The shipped copies of the shared handler. `resources/assets/back-end/js/custom.js` carries neither class: these are hand-maintained. */
    private const SHIPPED_COPIES = [
        'public/assets/backend/admin/js/custom.js',
        'public/assets/new/back-end/js/custom.js',
    ];

    /** The classes of this family, and the panel whose layout has to serve each view that carries one. */
    private const FAMILY = ['no-reload-form', 'status-update-form', 'contact_status_form'];

    private const LAYOUT_SCRIPTS = [
        'admin' => 'resources/views/layouts/admin/partials/_script-partials.blade.php',
        'vendor' => 'resources/views/layouts/vendor/partials/_script-partials.blade.php',
    ];

    public function test_the_shared_handler_binds_both_classes_in_every_shipped_copy(): void
    {
        foreach (self::SHIPPED_COPIES as $copy) {
            $handler = $this->sharedHandlerIn(copy: $copy);

            $this->assertStringContainsString(
                needle: "\$('.no-reload-form, .status-update-form').on('submit'",
                haystack: $handler,
                message: "{$copy} does not bind both classes with one handler",
            );
            $this->assertCount(
                expectedCount: 1,
                haystack: $this->selectorsBinding(js: $this->read(path: $copy), cssClass: 'no-reload-form'),
                message: "{$copy} binds .no-reload-form from more than one selector, so which handler runs depends on load order",
            );
        }
    }

    public function test_the_success_callback_reads_both_keys_a_refusal_arrives_under(): void
    {
        foreach (self::SHIPPED_COPIES as $copy) {
            $success = $this->callbackOf(handler: $this->sharedHandlerIn(copy: $copy), name: 'success');

            $this->assertStringContainsString(needle: 'answer.fail', haystack: $success, message: "{$copy}: the success callback never reads `fail`");
            $this->assertStringContainsString(needle: 'answer.status', haystack: $success, message: "{$copy}: the success callback never reads `status`");
            $this->assertStringContainsString(
                needle: 'toastMagic.warning(',
                haystack: $success,
                message: "{$copy}: a refusal read out of the answer is still shown with the success toast",
            );
        }
    }

    public function test_a_non_2xx_answer_is_not_shown_as_nothing_at_all(): void
    {
        foreach (self::SHIPPED_COPIES as $copy) {
            $handler = $this->sharedHandlerIn(copy: $copy);
            $error = $this->callbackOf(handler: $handler, name: 'error');

            $this->assertNotSame('', $error, message: "{$copy}: the handler has no error callback");
            $this->assertStringContainsString(needle: 'toastMagic.error(', haystack: $error, message: "{$copy}: the error callback shows nothing");

            $fieldErrors = strpos($error, 'answer.errors');
            $plainMessage = strpos($error, 'answer.message');
            $this->assertIsInt($fieldErrors, message: "{$copy}: the error callback never reads 422's `errors`");
            $this->assertIsInt($plainMessage, message: "{$copy}: the error callback never reads `message`");
            $this->assertLessThan(
                $plainMessage,
                $fieldErrors,
                message: "{$copy}: the generic `message` branch returns before 422's `errors` is read, so the per-field refusals never show",
            );
        }
    }

    public function test_the_shipped_copies_do_not_drift_apart(): void
    {
        $handlers = [];
        foreach (self::SHIPPED_COPIES as $copy) {
            $handlers[$copy] = $this->sharedHandlerIn(copy: $copy);
        }

        $this->assertCount(
            expectedCount: 1,
            haystack: array_unique($handlers),
            message: 'the shipped copies of the shared handler have drifted apart: ' . implode(', ', array_keys($handlers)),
        );
    }

    public function test_every_view_carrying_one_of_these_classes_is_served_by_a_script_it_loads(): void
    {
        $unserved = [];

        foreach (self::FAMILY as $class) {
            foreach ($this->viewsCarrying(cssClass: $class) as $view) {
                $panel = $this->panelOf(view: $view);
                if ($panel === null) {
                    continue;
                }

                $served = false;
                foreach ($this->scriptsReaching(view: $view, panel: $panel) as $script) {
                    if ($this->selectorsBinding(js: $this->read(path: $script), cssClass: $class) !== []) {
                        $served = true;
                        break;
                    }
                }

                if (!$served) {
                    $unserved[] = "{$view} carries .{$class}, which no script the {$panel} panel loads for it binds";
                }
            }
        }

        $this->assertSame([], $unserved, message: implode("\n", $unserved));
    }

    public function test_no_panel_keeps_a_handler_for_a_class_none_of_its_views_carry(): void
    {
        $orphaned = [];

        foreach (self::FAMILY as $class) {
            foreach (array_keys(self::LAYOUT_SCRIPTS) as $panel) {
                $carried = $this->viewsOfPanelCarrying(panel: $panel, cssClass: $class) !== [];
                $bound = $this->scriptsOfPanelBinding(panel: $panel, cssClass: $class);

                if (!$carried && $bound !== []) {
                    $orphaned[] = ".{$class} is bound by " . implode(', ', $bound) . ", which the {$panel} panel loads, and carried by no {$panel} view";
                }
                if ($carried && $bound === []) {
                    $orphaned[] = ".{$class} is carried by a {$panel} view and bound by no script the {$panel} panel loads";
                }
            }
        }

        $this->assertSame([], $orphaned, message: implode("\n", $orphaned));
    }

    public function test_the_classes_this_guard_watches_are_all_still_bound_somewhere(): void
    {
        foreach (self::FAMILY as $class) {
            $this->assertNotSame(
                [],
                $this->viewsCarrying(cssClass: $class),
                message: ".{$class} is carried by no view at all: drop it from this guard's list rather than leaving it unchecked",
            );
        }
    }

    /** @return list<string> */
    private function viewsOfPanelCarrying(string $panel, string $cssClass): array
    {
        return array_values(array_filter(
            $this->viewsCarrying(cssClass: $cssClass),
            fn (string $view): bool => $this->panelOf(view: $view) === $panel,
        ));
    }

    /** Every script this panel loads -- from any of its own views, or from its layout -- that binds the class. @return list<string> */
    private function scriptsOfPanelBinding(string $panel, string $cssClass): array
    {
        $binding = [];
        foreach ($this->scriptsOfPanel(panel: $panel) as $script) {
            if ($this->selectorsBinding(js: $this->read(path: $script), cssClass: $cssClass) !== []) {
                $binding[] = $script;
            }
        }

        return $binding;
    }

    /** @return list<string> */
    private function scriptsOfPanel(string $panel): array
    {
        static $cache = [];
        if (isset($cache[$panel])) {
            return $cache[$panel];
        }

        $sources = [self::LAYOUT_SCRIPTS[$panel]];
        foreach ($this->bladeFilesUnder(directories: $this->viewDirectories()) as $view) {
            if ($this->panelOf(view: $view) === $panel) {
                $sources[] = $view;
            }
        }

        $paths = [];
        foreach ($sources as $source) {
            preg_match_all("#public/assets/[\w/\-.]+\.js#", $this->read(path: $source), $matches);
            $paths = array_merge($paths, $matches[0]);
        }

        $cache[$panel] = array_values(array_filter(
            array_unique($paths),
            fn (string $path): bool => is_file($this->repositoryRoot() . '/' . $path),
        ));

        return $cache[$panel];
    }

    /** @return list<string> */
    private function viewsCarrying(string $cssClass): array
    {
        $found = [];
        foreach ($this->bladeFilesUnder(directories: $this->viewDirectories()) as $view) {
            if (str_contains($this->read(path: $view), $cssClass)) {
                $found[] = $view;
            }
        }

        sort($found);

        return $found;
    }

    /**
     * Every tree a panel renders from: the application's own, and each module's. A module's admin views extend
     * `layouts.admin.app` like any other admin screen, so they load the same `custom.js` and belong to the same question.
     *
     * @return list<string>
     */
    private function viewDirectories(): array
    {
        $directories = [$this->repositoryRoot() . '/resources/views'];
        foreach ((array) glob($this->repositoryRoot() . '/Modules/*/resources/views', GLOB_ONLYDIR) as $moduleViews) {
            $directories[] = $moduleViews;
        }

        return $directories;
    }

    /** @param list<string> $directories @return list<string> */
    private function bladeFilesUnder(array $directories): array
    {
        $found = [];
        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')) {
                    $found[] = ltrim(str_replace($this->repositoryRoot(), '', $file->getPathname()), '/');
                }
            }
        }

        return $found;
    }

    private function panelOf(string $view): ?string
    {
        if (str_contains($view, '/admin-views/') || str_contains($view, 'resources/views/layouts/admin/')) {
            return 'admin';
        }
        if (str_contains($view, '/vendor-views/') || str_contains($view, 'resources/views/layouts/vendor/')) {
            return 'vendor';
        }

        return null;
    }

    /** The scripts a view can rely on: the ones it loads itself, and the ones its panel's layout loads for every page. @return list<string> */
    private function scriptsReaching(string $view, string $panel): array
    {
        $paths = [];
        foreach ([$view, self::LAYOUT_SCRIPTS[$panel]] as $source) {
            preg_match_all("#public/assets/[\w/\-.]+\.js#", $this->read(path: $source), $matches);
            $paths = array_merge($paths, $matches[0]);
        }

        return array_values(array_filter(
            array_unique($paths),
            fn (string $path): bool => is_file($this->repositoryRoot() . '/' . $path),
        ));
    }

    /**
     * Every quoted jQuery selector in this script that names the class, whichever other classes it names beside it.
     *
     * The character classes exclude a newline on purpose. Without that, an unquoted mention of the class in a comment is matched by
     * pairing a quote from some line above it with one from a line below, and a handler that has just been deleted still reads as bound.
     *
     * @return list<string>
     */
    private function selectorsBinding(string $js, string $cssClass): array
    {
        preg_match_all('/[\'"][^\'"\n]*\.' . preg_quote($cssClass, '/') . '\b[^\'"\n]*[\'"]/', $js, $matches);

        return $matches[0];
    }

    private function sharedHandlerIn(string $copy): string
    {
        $text = $this->read(path: $copy);
        $opening = strpos($text, "\$('.no-reload-form");
        $this->assertIsInt($opening, message: "{$copy} binds .no-reload-form nowhere");

        $closing = strpos($text, "\n});", $opening);
        $this->assertIsInt($closing, message: "{$copy}: the handler bound to .no-reload-form is never closed");

        return substr($text, $opening, $closing - $opening + 4);
    }

    /** The body of one of jQuery's callbacks, brace-matched from its `name: function` through the brace that closes it. */
    private function callbackOf(string $handler, string $name): string
    {
        $declaration = strpos($handler, $name . ': function');
        if ($declaration === false) {
            return '';
        }

        $open = strpos($handler, '{', $declaration);
        $depth = 0;
        for ($at = $open; $at < strlen($handler); $at++) {
            $depth += (int) ($handler[$at] === '{') - (int) ($handler[$at] === '}');
            if ($depth === 0) {
                return substr($handler, $open, $at - $open + 1);
            }
        }

        return substr($handler, $open);
    }

    private function read(string $path): string
    {
        $absolute = $this->repositoryRoot() . '/' . $path;
        $this->assertFileExists($absolute, message: "{$path} is named by this guard and is not in the tree");

        return (string) file_get_contents($absolute);
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
