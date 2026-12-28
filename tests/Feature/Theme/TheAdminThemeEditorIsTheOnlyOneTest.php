<?php

namespace Tests\Feature\Theme;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\ReadsRouteMiddleware;
use Tests\TestCase;

/**
 * F-330: no new theme editor, route group or view tree is added.
 *
 * The record said "diff of routes/admin, admin theme views and admin Settings controllers is empty at PR 83; no test pins it". A diff is
 * a statement about two heads and goes stale the moment a third exists, which is exactly what a tracker line cannot carry. What is
 * testable, and what the criterion is FOR, is the state the diff was checking: that the admin theme editor is ONE surface. The reason it
 * matters is not tidiness. A second editor is a second place a market's live look can be changed, and the market guard (F-15,
 * `ThemePermissionService::mayWorkOn`) and the publish capability are wired into THIS one; an editor added beside it would start with
 * neither, and the first sign of that would be one market's employee repainting another market's storefront.
 *
 * So this class is an INVENTORY, in the same shape as the other registers in this repository: the admin routes of the theme surface
 * with the controller each is handled by, the Blade files of the editor's view tree, and the four controller classes that exist.
 * Adding an editor, a route group or a view tree fails it by name; removing one fails it too.
 *
 * It does NOT and cannot pin "by any PR": a test runs on one head. What it does is make the next addition visible on THIS head, which is
 * where a reviewer can act on it.
 *
 * TEETH: every assertion is an exact comparison against a hand-written list, so any addition or removal is a named failure rather than a
 * number that drifts. `test_every_theme_route_is_inside_the_one_module_gate` is the one that would catch the likeliest real mistake --
 * an editor route added OUTSIDE the `module:themes_and_addons` group, which is a theme editor reachable by any signed-in employee.
 */
class TheAdminThemeEditorIsTheOnlyOneTest extends TestCase
{
    use ReadsRouteMiddleware;

    private const MODULE_GATE = 'module:themes_and_addons';

    /** The one directory the editor's own screens live in, and every Blade file in it. */
    private const EDITOR_VIEW_TREE = 'resources/views/admin-views/theme';

    private const EDITOR_VIEWS = [
        'builder.blade.php',
        'components.blade.php',
        'index.blade.php',
        'partials/_before-publishing.blade.php',
        'partials/_demo-pictures.blade.php',
        'partials/_on-the-stage.blade.php',
        'partials/_pictures.blade.php',
        'partials/_publish-channel.blade.php',
        'partials/_ready-made-themes.blade.php',
        'partials/_show-to-customers.blade.php',
        'partials/_storefront-field.blade.php',
        'partials/_storefronts-served.blade.php',
        'partials/_studio-data.blade.php',
        'partials/_studio-media.blade.php',
        'partials/_studio-notices.blade.php',
        'partials/_studio-pages.blade.php',
        'partials/_studio-place.blade.php',
        'partials/_theme-choice.blade.php',
        'partials/_workshop.blade.php',
        'settings.blade.php',
    ];

    /** The classes that may handle an admin theme route. Theme Studio's saves the look of a draft for the builder's own screen; a fifth is a second editor. */
    private const EDITOR_CONTROLLERS = [
        'app/Http/Controllers/Admin/Settings/ThemeBuilderController.php',
        'app/Http/Controllers/Admin/Settings/ThemeManagementController.php',
        'app/Http/Controllers/Admin/Settings/ThemeSettingsController.php',
        'app/Http/Controllers/Admin/Settings/ThemeStudioController.php',
    ];

    /**
     * Every admin route of the theme surface, with the controller that handles it.
     *
     * @var array<string, string>
     */
    private const THEME_ROUTES = [
        'admin.theme.activate' => 'ThemeManagementController',
        'admin.theme.asset.delete' => 'ThemeManagementController',
        'admin.theme.asset.upload' => 'ThemeManagementController',
        'admin.theme.builder.block-schema' => 'ThemeBuilderController',
        'admin.theme.builder.block.add' => 'ThemeBuilderController',
        'admin.theme.builder.block.delete' => 'ThemeBuilderController',
        'admin.theme.builder.block.duplicate' => 'ThemeBuilderController',
        'admin.theme.builder.block.reorder' => 'ThemeBuilderController',
        'admin.theme.builder.block.toggle' => 'ThemeBuilderController',
        'admin.theme.builder.block.update' => 'ThemeBuilderController',
        'admin.theme.builder.components' => 'ThemeBuilderController',
        'admin.theme.builder.index' => 'ThemeBuilderController',
        'admin.theme.builder.link.compose' => 'ThemeBuilderController',
        'admin.theme.builder.media.delete' => 'ThemeBuilderController',
        'admin.theme.builder.media.library' => 'ThemeBuilderController',
        'admin.theme.builder.media.upload' => 'ThemeBuilderController',
        'admin.theme.builder.preview.link' => 'ThemeBuilderController',
        'admin.theme.builder.preview.start' => 'ThemeBuilderController',
        'admin.theme.builder.preview.stop' => 'ThemeBuilderController',
        'admin.theme.builder.resource-labels' => 'ThemeBuilderController',
        'admin.theme.builder.resources' => 'ThemeBuilderController',
        'admin.theme.builder.section-schema' => 'ThemeBuilderController',
        'admin.theme.builder.section.add' => 'ThemeBuilderController',
        'admin.theme.builder.section.delete' => 'ThemeBuilderController',
        'admin.theme.builder.section.delivery-rules' => 'ThemeBuilderController',
        'admin.theme.builder.section.duplicate' => 'ThemeBuilderController',
        'admin.theme.builder.section.reorder' => 'ThemeBuilderController',
        'admin.theme.builder.section.toggle' => 'ThemeBuilderController',
        'admin.theme.builder.section.update' => 'ThemeBuilderController',
        'admin.theme.copy-to-market' => 'ThemeManagementController',
        'admin.theme.delete' => 'ThemeManagementController',
        'admin.theme.example' => 'ThemeManagementController',
        'admin.theme.import' => 'ThemeManagementController',
        'admin.theme.import-preset' => 'ThemeManagementController',
        'admin.theme.index' => 'ThemeManagementController',
        'admin.theme.return-to-shared' => 'ThemeManagementController',
        'admin.theme.settings.index' => 'ThemeSettingsController',
        'admin.theme.settings.update' => 'ThemeSettingsController',
        'admin.theme.store' => 'ThemeManagementController',
        'admin.theme.studio.look' => 'ThemeStudioController',
        'admin.theme.studio.media.adopt' => 'ThemeStudioController',
        'admin.theme.studio.media.crop' => 'ThemeStudioController',
        'admin.theme.studio.media.describe' => 'ThemeStudioController',
        'admin.theme.studio.media.exchange' => 'ThemeStudioController',
        'admin.theme.studio.parts' => 'ThemeStudioController',
        'admin.theme.studio.parts.forget' => 'ThemeStudioController',
        'admin.theme.studio.parts.keep' => 'ThemeStudioController',
        'admin.theme.studio.parts.put' => 'ThemeStudioController',
        'admin.theme.studio.parts.take' => 'ThemeStudioController',
        'admin.theme.studio.pictures' => 'ThemeStudioController',
        'admin.theme.studio.redo' => 'ThemeStudioController',
        'admin.theme.studio.sections.copy' => 'ThemeStudioController',
        'admin.theme.studio.undo' => 'ThemeStudioController',
        'admin.theme.version.duplicate' => 'ThemeManagementController',
        'admin.theme.version.export' => 'ThemeManagementController',
        'admin.theme.version.publish' => 'ThemeManagementController',
        'admin.theme.version.restore' => 'ThemeManagementController',
        'admin.theme.version.schedule' => 'ThemeManagementController',
    ];

    /** @return list<string> the basenames of the classes that handle an admin theme route, sorted. */
    private function handlingControllers(): array
    {
        $controllers = array_values(array_unique(array_values($this->registeredThemeRoutes())));
        sort($controllers);

        return $controllers;
    }

    /** @return array<string, string> the registered admin theme routes, by name, with the basename of the class that handles each. */
    private function registeredThemeRoutes(): array
    {
        $routes = [];

        foreach ($this->themeRoutes() as $route) {
            $routes[$route->getName()] = class_basename(explode('@', $route->getActionName())[0]);
        }

        ksort($routes);

        return $routes;
    }

    /** @return list<RoutingRoute> */
    private function themeRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'admin.theme.')) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    public function test_the_admin_theme_surface_is_exactly_this_one_set_of_routes(): void
    {
        $this->assertSame(
            self::THEME_ROUTES,
            $this->registeredThemeRoutes(),
            'the admin theme surface has changed. A route ADDED here is a change to the one editor and belongs in this list with the '
            . 'controller that handles it; a route handled by a controller that is not one of the four is a SECOND editor, which F-330 '
            . 'says must not exist. A route removed is just as much a change: take it out of the list.',
        );
    }

    /** The likeliest real mistake: an editor route added beside the group instead of inside it, reachable by any signed-in employee. */
    public function test_every_theme_route_is_inside_the_one_module_gate(): void
    {
        $ungated = [];

        foreach ($this->themeRoutes() as $route) {
            if (!in_array(self::MODULE_GATE, $this->moduleMiddlewareOf(route: $route), true)) {
                $ungated[] = $route->getName();
            }
        }

        $this->assertSame([], $ungated, 'a theme editor route is not inside the themes_and_addons gate, so any signed-in employee reaches it');
    }

    public function test_only_four_controllers_handle_the_theme_surface(): void
    {
        $this->assertSame(
            ['ThemeBuilderController', 'ThemeManagementController', 'ThemeSettingsController', 'ThemeStudioController'],
            $this->handlingControllers(),
            'a controller other than the four that make up the one editor handles an admin theme route',
        );

        foreach (self::EDITOR_CONTROLLERS as $path) {
            $this->assertFileExists(base_path($path), 'the editor lost a controller, so this inventory no longer describes it');
        }
    }

    public function test_the_editor_has_one_view_tree_and_it_holds_exactly_these_screens(): void
    {
        $this->assertSame(
            self::EDITOR_VIEWS,
            $this->bladeFilesIn(base_path(self::EDITOR_VIEW_TREE)),
            'the editor\'s view tree has changed. A screen added here is a change to the one editor; a screen in a tree of its own is a '
            . 'second editor.',
        );
    }

    /** A second editor would most likely arrive as a directory of its own beside the one that exists. */
    public function test_no_second_admin_theme_editor_view_tree_exists(): void
    {
        $trees = [];

        foreach (glob(base_path('resources/views/admin-views/*theme*'), GLOB_ONLYDIR) ?: [] as $directory) {
            $trees[] = str_replace(base_path() . '/', '', $directory);
        }

        sort($trees);

        $this->assertSame(
            ['resources/views/admin-views/theme', 'resources/views/admin-views/theme-features'],
            $trees,
            'a second admin view tree whose name names the theme exists. `theme-features` is the OLD most-demanded-product screen and '
            . 'not an editor; anything else here is.',
        );
    }

    /** @return list<string> the Blade files under the directory, by path relative to it, sorted. */
    private function bladeFilesIn(string $directory): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = str_replace($directory . '/', '', $file->getPathname());
            }
        }

        sort($files);

        return $files;
    }
}
