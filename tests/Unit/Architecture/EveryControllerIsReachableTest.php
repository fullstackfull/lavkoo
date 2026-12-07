<?php

namespace Tests\Unit\Architecture;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every class under a `Http/Controllers` folder is either the target of a registered route or named by something that is.
 *
 * {@see EveryRouteCanBeServedTest} asks the other direction -- that each route in the table can answer -- and nothing asked this one.
 * So a controller could be superseded by a newer one, lose its route, and stay in the tree indefinitely: hundreds of lines that read
 * like the live screen, that a search finds first, that a reviewer has to decide about, and that go on being updated by anyone doing a
 * sweep. Two of the ones this found had been overtaken twice over.
 *
 * ## What it found when it was written
 *
 * Nineteen classes that no route points at and that nothing else names. Fourteen were removed in the commit that added this case, each
 * one superseded by a named, routed successor or holding nothing at all:
 *
 *   - the six `App\Http\Controllers\Auth\*` controllers of Laravel's own authentication scaffold, registered by an `Auth::routes()`
 *     this application never calls: its administrator sign-in is `Admin\Auth\LoginController`, its shopper sign-in is under `Web\`,
 *     and both Flutter applications authenticate through the API controllers;
 *   - `App\Http\Controllers\LoginController`, the scaffold's successor and itself superseded: it built a captcha and rendered
 *     `admin-views.auth.login`, which `Admin\Auth\LoginController` serves;
 *   - `Customer\newcontroller` and `RestAPI\v3\newcontroller`, two files left by whoever ran the generator;
 *   - `Web\CompareController`, superseded by `Web\ProductCompareController`;
 *   - `Vendor\PaymentInformationController`, superseded by `Vendor\VendorPaymentInfoController` (its view is still served, by that
 *     controller and by `Vendor\ShopController`, so the view stayed);
 *   - `Admin\ThirdParty\RecaptchaController`, superseded by `Admin\Settings\AuthenticationSecurityController`, which reads and writes
 *     the same `business_settings` row of type `recaptcha`. Its view and its `ViewPaths\Admin\Recaptcha` enum went with it, both named
 *     by nothing else;
 *   - `Admin\PaymentMethodController`, superseded by `Admin\ThirdParty\PaymentMethodController`, and its own `index` view;
 *   - `Admin\DeliverySyriaSettingController`, superseded by `Admin\ThirdParty\DeliverySyriaController`;
 *   - `Admin\TransactionController`, superseded by `Admin\TransactionReportController`, and its own `list` view -- not the
 *     `total_orders_report_pdf` beside it, which three live controllers render;
 *   - `Modules\TaxModule\...\TaxModuleController`, the module generator's scaffold, with its `index` and `layouts/master` views. The
 *     module's real screens are all under `taxmodule::6valley`, and none of them extends that layout. The AI module's identical
 *     scaffold had already been removed for the same reason, with the seven routes it was serving 500s on.
 *
 * Each successor was checked to be in the route table before its predecessor was removed, and each view to be rendered or included by
 * nothing else.
 *
 * ## The three that stayed, and why they are not a deletion
 *
 * The other five of the nineteen are three classes and two views that no successor replaces: they are the whole of a capability, not a
 * second copy of one. Removing them would remove the capability, and wiring them up would start serving a screen the owner has not
 * asked for -- a product decision either way, so they are declared here rather than decided. They are listed in UNREACHABLE_AND_UNREPLACED
 * with what each is.
 *
 * ## How reachable is read
 *
 * A class is reachable if a registered route names it, or if any other file of `app/`, `Modules/`, `routes/`, `resources/`, `database/`
 * or `config/` names it -- by its fully-qualified name, which is how an import spells it, or by its short name from a file in its own
 * namespace, which needs no import. That second rule is not decoration: `OperationalCosts\ReportExports`,
 * `OperationalCosts\CsvDownload` and `SalesChannels\Support\StockAttention` are each constructor-injected by a neighbour under the same
 * namespace and would read as dead without it. It is why this case says "named by something that is routed" rather than "routed": this
 * tree deliberately puts the support classes of a screen beside the controller that serves it, and they are no less live for having no
 * route of their own.
 *
 * Nothing is instantiated and no file is executed: this is a scan of the route table and of the text of the tree.
 */
final class EveryControllerIsReachableTest extends TestCase
{
    /** The folders whose `*.php` files could name a controller. */
    private const SCANNED = ['app', 'Modules', 'routes', 'resources', 'database', 'config'];

    /**
     * The classes under a `Http/Controllers` folder that nothing routes and nothing names, and what each one is.
     *
     * Every one is the whole of a capability rather than a second copy of one, so there is no successor to point at: the panel offers no
     * other screen for any of the three. Deleting them removes the capability from the tree; wiring them up starts serving a screen
     * nobody asked for. Both are the owner's call, so they are declared.
     *
     * @var array<string, string>
     */
    private const UNREACHABLE_AND_UNREPLACED = [
        // The only screen for the SMS gateway credentials. No route reaches it and no other controller renders
        // `admin-views.business-settings.sms-gateway.index`, so an operator cannot configure an SMS gateway at all today.
        'App\Http\Controllers\Admin\SmsGatewayController' => 'the only SMS gateway screen, unreachable and unreplaced',

        // The only screen that lists the platform's integrations (`admin-views.integrations.index`). The fulfillment integration centre
        // (`Admin\Fulfillment\IntegrationCenterController`) is routed and live, but it is a different screen over different data.
        'App\Http\Controllers\Admin\IntegrationController' => 'the only integrations list screen, unreachable and unreplaced',

        // The only screen that maps a provider's message templates. Nothing else reads or writes those mappings.
        'App\Http\Controllers\Admin\IntegrationTemplateController' => 'the only provider message-template screen, unreachable and unreplaced',
    ];

    public function test_every_controller_is_reachable_or_declared(): void
    {
        $unreachable = $this->theControllersNothingReaches();

        $declared = array_keys(self::UNREACHABLE_AND_UNREPLACED);
        sort($declared);

        $this->assertSame(
            $declared,
            $unreachable,
            'a class under Http/Controllers is reached by nothing: no route points at it and no file names it. If it was superseded, '
            . 'delete it with any view only it rendered; if it is the whole of a capability, declare it in UNREACHABLE_AND_UNREPLACED '
            . 'with what it is, so that the decision is somebody\'s rather than nobody\'s.',
        );
    }

    /**
     * And the declarations are honest: a class declared unreachable that something now reaches is a stale declaration, and the list is
     * where the next reader looks to decide what to do about it.
     */
    public function test_nothing_is_declared_unreachable_that_is_reached(): void
    {
        $this->assertSame(
            [],
            array_values(array_diff(array_keys(self::UNREACHABLE_AND_UNREPLACED), $this->theControllersNothingReaches())),
            'this class is declared unreachable and something reaches it now: take it off the list',
        );
    }

    /** @return list<string> the fully-qualified names, sorted, of the controller classes nothing routes and nothing names */
    private function theControllersNothingReaches(): array
    {
        $routed = $this->theClassesTheRouteTableNames();
        $sources = $this->theTextOfTheTree();
        $unreachable = [];

        foreach ($this->theClassesDeclaredUnderAControllersFolder() as $path => $class) {
            if (isset($routed[$class['name']]) || $this->isNamedBySomethingElse(class: $class, itsOwnPath: $path, sources: $sources)) {
                continue;
            }

            $unreachable[] = $class['name'];
        }

        sort($unreachable);

        return $unreachable;
    }

    /** @return array<string, true> */
    private function theClassesTheRouteTableNames(): array
    {
        $named = [];

        foreach (Route::getRoutes() as $route) {
            $class = explode('@', $route->getActionName(), 2)[0];

            if ($class !== '' && $class !== 'Closure') {
                $named[$class] = true;
            }
        }

        return $named;
    }

    /** @return array<string, array{name: string, namespace: string, short: string}> path => class, for every class under a Http/Controllers folder */
    private function theClassesDeclaredUnderAControllersFolder(): array
    {
        $classes = [];

        foreach ($this->theTextOfTheTree() as $path => $source) {
            if (!str_contains($path, 'Http/Controllers/') || !str_ends_with($path, '.php')) {
                continue;
            }

            if (
                preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1
                || preg_match('/^(?:final\s+|abstract\s+)*class\s+(\w+)/m', $source, $short) !== 1
            ) {
                continue;
            }

            $classes[$path] = [
                'namespace' => trim($namespace[1]),
                'short' => $short[1],
                'name' => trim($namespace[1]) . '\\' . $short[1],
            ];
        }

        return $classes;
    }

    /**
     * @param array{name: string, namespace: string, short: string} $class
     * @param array<string, string> $sources
     */
    private function isNamedBySomethingElse(array $class, string $itsOwnPath, array $sources): bool
    {
        $shortName = '/\b' . preg_quote($class['short'], '/') . '\b/';

        foreach ($sources as $path => $source) {
            if ($path === $itsOwnPath) {
                continue;
            }

            if (str_contains($source, $class['name'])) {
                return true;
            }

            if (
                preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) === 1
                && trim($namespace[1]) === $class['namespace']
                && preg_match($shortName, $source) === 1
            ) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> relative path => contents, for every PHP and Blade file of the application */
    private function theTextOfTheTree(): array
    {
        static $tree = null;

        if ($tree !== null) {
            return $tree;
        }

        $tree = [];

        foreach (self::SCANNED as $folder) {
            $directory = new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS);

            foreach (new \RecursiveIteratorIterator($directory) as $file) {
                $path = str_replace(base_path() . '/', '', $file->getPathname());

                if (str_ends_with($path, '.php') || str_ends_with($path, '.blade.php')) {
                    $tree[$path] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        ksort($tree);

        return $tree;
    }
}
