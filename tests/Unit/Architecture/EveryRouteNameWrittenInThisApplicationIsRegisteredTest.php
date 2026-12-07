<?php

namespace Tests\Unit\Architecture;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every route name this application's own text writes is a name the router registers.
 *
 * `route('a.b.c')` of a name nothing registered throws `RouteNotFoundException` while the page is being rendered, so the screen that
 * writes it answers 500 and takes everything around it down with it. Nothing checks these names: they are strings in Blade, the router
 * never sees them until somebody opens the screen, and a screen rendered into JSON for a modal -- which is how this panel builds half of
 * its forms -- turns no page red and shows up in no test.
 *
 * It found one: the modal that edits a reason a seller is shown for selling here posted to
 * `admin.business-settings.vendor-registration-reason.update`, which does not exist and never did, so the request that asks for the modal
 * answered 500 and nobody could edit a reason at all
 * ({@see \Tests\Feature\Web\TheVendorRegistrationReasonEditModalOpensTest}).
 *
 * ## What it reads
 *
 * The `route(` helper with a literal name, in every PHP and Blade file of `app`, `Modules`, `resources/views` and `routes`. Two things
 * are deliberately not read, and both would be noise rather than findings: `$request->route('id')` and its kin, which is a different
 * method that reads a route parameter, and `redirect()->route('a.b')`, which cannot be told apart from it by the text alone. The names
 * reached through this platform's own helpers -- `SellerCenter\Shell::route()` above all -- are not read either, because answering null
 * for a name that is not registered is what that helper is for.
 *
 * ## The names that are written and not registered
 *
 * Thirty-two, and none of them is a defect here. They are declared below in the four groups that explain them, and the whole set is
 * compared, so a thirty-third fails this case whichever group it would belong to, and a name that becomes registered fails it too --
 * which is the moment to take it off the list.
 */
final class EveryRouteNameWrittenInThisApplicationIsRegisteredTest extends TestCase
{
    /**
     * Routes of the two modules this repository does not carry: `Modules/Auction` and `Modules/Gateways`, which are installed on the
     * server and kept outside this tree (Gateways is in .gitignore; Auction is simply not here, although CLAUDE.md names it). Every
     * reference to one of their routes sits behind an add-on check -- `getCheckAddonPublishedStatus(moduleName: 'Auction')` and the
     * `auction_feature_status` setting for the auction screens -- so the panel does not write the link at all where the module is
     * absent. A test boot has no module, which is why they are all here.
     *
     * @var list<string>
     */
    private const IN_A_MODULE_THIS_REPOSITORY_DOES_NOT_CARRY = [
        'admin.auction.auction-withdraw',
        'admin.auction.company-reliability',
        'admin.auction.entry-fee-payments',
        'admin.business-settings.auction-config',
        'auction.brands-products',
        'auction.ending-soon-products',
        'auction.trending-products',
        'auction.upcoming-products',
        'paystack.payment',
        'vendor.auction.auction-withdraw',
        'vendor.auction.products.view',
        'vendor.auction.reports.sales',
        'vendor.auction.reports.transaction-history',
        'vendor.auction.reports.vat-report',
    ];

    /**
     * The installer and the updater. Their route groups are commented out in `RouteServiceProvider::map()`
     * (`//$this->mapInstallRoutes(); //$this->mapUpdateRoutes();`), so these names are registered in no environment of this application,
     * and their views are reachable from nowhere. The platform is installed; re-registering an installer on a live platform is not a
     * repair, which is why these stay as they are and are named here instead.
     *
     * @var list<string>
     */
    private const IN_THE_INSTALLER_AND_THE_UPDATER = [
        'force-import-sql',
        'import_sql',
        'install.db',
        'purchase.code',
        'step1',
        'step2',
        'system_settings',
        'update-system',
    ];

    /**
     * Views that no routed action renders. Each of these writes a name that does not exist, and the screen cannot be opened to find out.
     *
     * The list is three names shorter than it was. {@see EveryControllerIsReachableTest} formalised the reachability of every class under
     * a `Http/Controllers` folder, and the fourteen it proved superseded were removed with the views only they rendered -- which took
     * `admin.third-party.captcha` (in `Admin\ThirdParty\RecaptchaController`'s view, superseded by
     * `Admin\Settings\AuthenticationSecurityController`), `admin.transaction.transaction-export` (in `Admin\TransactionController`'s,
     * superseded by `Admin\TransactionReportController`) and `admin.delivery-syria.settings.update` (in
     * `Admin\DeliverySyriaSettingController`'s, superseded by `Admin\ThirdParty\DeliverySyriaController`, whose live screen is a
     * different view) off it. A name written in a screen nobody can open is not a route somebody is waiting for when the screen itself
     * is a second copy of a live one.
     *
     * What is left belongs to the three classes that census declares unreachable AND unreplaced -- `Admin\IntegrationController` and
     * `Admin\IntegrationTemplateController` are two of them -- plus two names written in screens that ARE reachable and whose route is
     * genuinely missing. They are unfinished screens, not broken ones: nothing links to any of them, and wiring one up means registering
     * its route. This is the list that says which name each is waiting for.
     *
     * @var list<string>
     */
    private const IN_A_SCREEN_NO_ROUTE_RENDERS = [
        'admin.auction.time.update',
        'admin.business-settings.payment-method.payment-option',
        'admin.integrations.chatwoot.save',
        'admin.integrations.templates.index',
        'admin.integrations.templates.save',
        'admin.pages-and-media.page-update',
    ];

    /**
     * Asked of the router first, on the same line. `SellerCenter\Search` writes
     * `Route::has('seller.returns.index') ? route('seller.returns.index', ...) : '#'`, which is the shape that makes a name optional: the
     * seller centre's returns screen is a lane of its own and the search result links to it only where it exists.
     *
     * @var list<string>
     */
    private const ASKED_OF_THE_ROUTER_BEFORE_IT_IS_WRITTEN = [
        'seller.returns.index',
    ];

    public function test_every_route_name_written_in_this_application_is_registered_or_declared(): void
    {
        $declared = array_merge(
            self::IN_A_MODULE_THIS_REPOSITORY_DOES_NOT_CARRY,
            self::IN_THE_INSTALLER_AND_THE_UPDATER,
            self::IN_A_SCREEN_NO_ROUTE_RENDERS,
            self::ASKED_OF_THE_ROUTER_BEFORE_IT_IS_WRITTEN,
        );
        sort($declared);

        $this->assertSame($declared, array_keys($this->everyNameWrittenAndNotRegistered()), 'a route name written in this application is not registered and not declared: the screen that writes it answers 500 when it is rendered. If it belongs on the list, put it in the group that explains it; if it is a defect, repair it. A name that has become registered belongs off the list.');
    }

    /** The places each undeclared name is written, so a failure names the file and the line rather than only the name. */
    public function test_the_places_of_an_undeclared_name_are_reported(): void
    {
        $undeclared = array_diff_key(
            $this->everyNameWrittenAndNotRegistered(),
            array_flip(array_merge(
                self::IN_A_MODULE_THIS_REPOSITORY_DOES_NOT_CARRY,
                self::IN_THE_INSTALLER_AND_THE_UPDATER,
                self::IN_A_SCREEN_NO_ROUTE_RENDERS,
                self::ASKED_OF_THE_ROUTER_BEFORE_IT_IS_WRITTEN,
            )),
        );

        $this->assertSame([], $undeclared, 'these route names are written where the router does not know them');
    }

    /**
     * @return array<string, list<string>> name => the places it is written, sorted by name
     */
    private function everyNameWrittenAndNotRegistered(): array
    {
        $registered = [];

        foreach (app('router')->getRoutes() as $route) {
            if ($route->getName() !== null) {
                $registered[$route->getName()] = true;
            }
        }

        $written = [];

        foreach ($this->everyFileOfThisApplication() as $file => $source) {
            foreach (explode("\n", $source) as $number => $line) {
                // `route(` as the helper: not `->route(`, which reads a route parameter off a request, and not `::route(`, which is this
                // platform's own optional-name helper.
                if (preg_match_all('/(?<![:>$\w])route\(\s*[\'"]([a-zA-Z0-9_.\-]+)[\'"]\s*[,)]/', $line, $matches) === 0) {
                    continue;
                }

                foreach ($matches[1] as $name) {
                    if (!isset($registered[$name]) && !Route::has($name)) {
                        $written[$name][] = $file . ':' . ($number + 1);
                    }
                }
            }
        }

        ksort($written);

        return $written;
    }

    /** @return array<string, string> file => contents */
    private function everyFileOfThisApplication(): array
    {
        $files = [];

        foreach (['app', 'Modules', 'resources/views', 'routes'] as $tree) {
            $directory = base_path($tree);

            if (!is_dir($directory)) {
                continue;
            }

            /** @var \SplFileInfo $entry */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $entry) {
                if ($entry->isFile() && $entry->getExtension() === 'php') {
                    $files[str_replace(base_path() . '/', '', $entry->getPathname())] = file_get_contents($entry->getPathname());
                }
            }
        }

        ksort($files);

        return $files;
    }
}
