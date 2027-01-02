<?php

namespace Tests\Feature\StaffScope;

use App\Services\Staff\StaffCostRoutes;
use App\Services\Staff\StaffIntegrationRoutes;
use App\Services\Staff\StaffOrderRoutes;
use App\Services\Staff\StaffProductRoutes;
use App\Services\Staff\StaffMarketplaceRoutes;
use App\Services\Staff\StaffPromotionRoutes;
use Illuminate\Support\Facades\Route;
use Tests\Support\StaffOrderInventory;
use Tests\Support\StaffOrderRouteScanner;
use Tests\Support\StaffProductInventory;
use Tests\Support\StaffProductRouteScanner;
use Tests\TestCase;

/**
 * docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md holds the surveys of the admin routes that read products and of the ones that read orders, and the rules of the covered screens (slice 1:
 * the product screens, slice 2: the order, POS and refund screens, slice 3: the screens that read orders). The tables are written from the same data as the guards, and this test
 * keeps them from drifting: a controller, a route or a rule the doc does not carry, or a count it states wrongly, fails. Slice 4 (the promotion screens) is in it too, with
 * its own registry, so a promotion route that gains or loses a rule shows up here as well.
 */
class StaffScopeDocTest extends TestCase
{
    private const DOC = 'docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md';

    private string $doc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->doc = (string) file_get_contents(base_path(self::DOC));
    }

    private function displayOf(string $controller): string
    {
        return str_replace(['App\Http\Controllers\\', 'Modules\AI\app\Http\Controllers\\', 'Modules\TaxModule\app\Http\Controllers\\'], ['', 'Modules\AI\\', 'Modules\TaxModule\\'], $controller);
    }

    private function statusOf(array $entry): string
    {
        return match ($entry['class']) {
            StaffProductInventory::SCOPED => 'scoped in ' . ($entry['slice'] ?? 'slice 1'),
            StaffProductInventory::NOT_NEEDED => 'not needed',
            default => 'out of slice 6 (' . $entry['slice'] . ')',
        };
    }

    /** @param array{slice: string, class?: string} $entry */
    private function statusOfAControllerFoundByHand(array $entry): string
    {
        return ($entry['class'] ?? null) === StaffProductInventory::SCOPED ? 'scoped in ' . $entry['slice'] : 'out of slice 6 (' . $entry['slice'] . ')';
    }

    public function test_the_doc_exists_and_names_the_switch_the_table_the_migration_and_the_commands(): void
    {
        foreach ([
            'gcc.staff.country_scopes', 'GCC_STAFF_COUNTRY_SCOPES', 'admin_country_scopes', '2026_11_28_100000_create_admin_country_scopes_table',
            'gcc:staff-country:assign', 'gcc:staff-country:revoke', 'gcc:staff-country:list', 'ScopeProductsToStaffCountries', 'StaffCountryProductScope',
            'StaffProductRoutes', 'NewProductCountryInStaffScope', 'StaffCountryScope', 'GCC-14', 'GCC-20',
        ] as $name) {
            $this->assertStringContainsString($name, $this->doc, $name);
        }

        $this->assertFileExists(database_path('migrations/2026_11_28_100000_create_admin_country_scopes_table.php'));
    }

    public function test_the_doc_records_the_owner_decision_about_the_platform_admin_grants(): void
    {
        $this->assertStringContainsString('Owner decision recorded and built: a platform admin\'s grant country list is intersected with the staff scope', $this->doc);
    }

    public function test_every_controller_of_the_table_is_in_the_doc_with_its_counts_and_its_status(): void
    {
        $found = (new StaffProductRouteScanner())->controllers();

        foreach (StaffProductInventory::CONTROLLERS as $controller => $entry) {
            $row = sprintf('| `%s` | %d | %d | %s |', $this->displayOf($controller), count($found[$controller]['routes']), count($found[$controller]['productRoutes']), $this->statusOf($entry));

            $this->assertStringContainsString($row, $this->doc, $controller);
        }
    }

    public function test_the_doc_states_the_counts_the_table_and_the_routes_add_up_to(): void
    {
        $found = (new StaffProductRouteScanner())->controllers();
        $counts = StaffProductInventory::countsByStatus();
        $routes = ['slice 1' => 0, 'slice 2' => 0, 'slice 3' => 0, 'slice 4' => 0, 'slice 5' => 0, 'slice 6' => 0, StaffProductInventory::NOT_NEEDED => 0, StaffProductInventory::OUT => 0];
        foreach (StaffProductInventory::CONTROLLERS as $controller => $entry) {
            $routes[StaffProductInventory::statusKeyOf($entry)] += count($found[$controller]['productRoutes']);
        }

        $this->assertStringContainsString(sprintf('**%d controllers: %d scoped in slice 1, %d scoped in slice 2, %d scoped in slice 3, %d scoped in slice 4, %d scoped in slice 5, %d scoped in slice 6, %d not needed, %d out of slice 6.**', array_sum($counts), $counts['slice 1'], $counts['slice 2'], $counts['slice 3'], $counts['slice 4'], $counts['slice 5'], $counts['slice 6'], $counts['not_needed'], $counts['out']), $this->doc);
        $this->assertStringContainsString(sprintf('**%d routes read or name a product: %d scoped in slice 1, %d scoped in slice 2, %d scoped in slice 3, %d scoped in slice 4, %d scoped in slice 5, %d scoped in slice 6, %d not needed, %d out of slice 6.**', array_sum($routes), $routes['slice 1'], $routes['slice 2'], $routes['slice 3'], $routes['slice 4'], $routes['slice 5'], $routes['slice 6'], $routes['not_needed'], $routes['out']), $this->doc);
        // Slice 1 is seven: the product screens, the moderation screen, the shipping destination permissions (H1-03, H1-04), whose two
        // actions take a product id in the request and so are judged by it, and since then what a seller wants changed on a product, the
        // deleted products, the products as a sheet and one change for many products. Slice 2 is five order and POS controllers, and
        // `POS\POSOrderController` is one of them again: it reads products only through `Services\Pos\TillSaleWriter`, so while the scan
        // read an action's own source alone it was listed among the controllers found by hand, and it came back to this table when the
        // scan began following the markers that name a call one delegation hop out. Its routes are scoped exactly as they were throughout.
        $this->assertSame([7, 5], [$counts['slice 1'], $counts['slice 2']], 'the product screens and the order and POS controllers the scan finds');
    }

    public function test_every_route_that_reads_products_or_names_one_is_in_the_doc(): void
    {
        $missing = [];
        foreach ((new StaffProductRouteScanner())->controllers() as $controller => $info) {
            foreach ($info['productRoutes'] as $key) {
                if (!str_contains($this->doc, '`' . str_replace('|', '\|', $key) . '`')) {
                    $missing[] = $key . ' (' . $controller . ')';
                }
            }
        }

        $this->assertSame([], $missing, "Routes the survey finds that the doc does not list:\n" . implode("\n", $missing));
    }

    public function test_every_rule_of_the_covered_screens_is_in_the_doc(): void
    {
        $scanner = new StaffProductRouteScanner();
        $missing = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $controller = ltrim((string) $route->getControllerClass(), '\\');
            $method = $route->getActionMethod();
            $rule = match (true) {
                in_array($controller, StaffProductRoutes::controllers(), true) => '`' . StaffProductRoutes::ruleOf($controller, $method) . '`',
                in_array($controller, StaffOrderRoutes::controllers(), true) => implode(' + ', array_map(static fn (string $part): string => '`' . $part . '`', StaffOrderRoutes::ruleOf($controller, $method) ?? [])),
                in_array($controller, StaffPromotionRoutes::controllers(), true) => implode(' + ', array_map(static fn (string $part): string => '`' . $part . '`', StaffPromotionRoutes::ruleOf($controller, $method) ?? [])),
                in_array($controller, StaffMarketplaceRoutes::controllers(), true) => implode(' + ', array_map(static fn (string $part): string => '`' . $part . '`', StaffMarketplaceRoutes::ruleOf($controller, $method) ?? [])),
                default => null,
            };
            if ($rule === null) {
                continue;
            }
            $short = substr($controller, (int) strrpos($controller, '\\') + 1);
            $row = sprintf('| `%s` | `%s::%s` | %s |', str_replace('|', '\|', $scanner->keyOf($route)), $short, $method, $rule);
            if (!str_contains($this->doc, $row)) {
                $missing[] = $row;
            }
        }

        $this->assertSame([], $missing);
        // 45 since the product-identity lane added POST admin/products/copy-to-country/{id}, 46 with a product read beside its list (F-062),
        // 47 with the price a customer will read while a product is still being made, which names no product.
        // 66 with what a seller wants changed (four), the deleted products (two), the products as a sheet (five), one change for many
        // products (six) and the shipping destination permissions (two), which stood in the table and not in the figure.
        $this->assertStringContainsString('The rules of the 66 routes', $this->doc);
        // 52 since D2-09 put the three actions of an order paid later beside them, 54 with an order and a refund request read beside their lists (F-062).
        // 68 with what the couriers owe the shop (seven), the money of a cancelled order (two), and one each for a word of the staff, the
        // papers of many orders, a mark on an order, the second order of an exchange and the number of a Delivery Syria shipment.
        $this->assertStringContainsString('The rules of the 68 routes', $this->doc);
        $this->assertStringContainsString('The rules of the 145 routes', $this->doc);
        // 64 since the gateway routing rules came inside the regime (D2-06): the four stock screens' 17 actions, plus the reviews, the
        // returns, the fulfilments, the commission rules, the scorecard, the settlements and the brand registry that it settles by a
        // refusal, the payouts screen's six, and the routing screen's four. 65 with the finder of the goods the forms of these screens name.
        // 75 with the page of a batch and its calling back, what a commission rule is about, the four papers of the settlements and the
        // questions about a product.
        $this->assertStringContainsString('the rule of each of their 105 actions', $this->doc);
        $this->assertSame(105, array_sum(array_map(static fn (string $controller): int => count(StaffMarketplaceRoutes::rulesOf($controller)), StaffMarketplaceRoutes::controllers())));
        // And the count does not move with the money switch: with it on the payout actions take their own rules in place of `none`, so the
        // doc's figure describes the registry in either state.
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);
        $this->assertSame(105, array_sum(array_map(static fn (string $controller): int => count(StaffMarketplaceRoutes::rulesOf($controller)), StaffMarketplaceRoutes::controllers())));
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => false]);
        // Slice 6: the ten integration controllers and the four cost controllers, and the doc states both figures beside the registries.
        $integrations = array_sum(array_map(static fn (string $controller): int => count(StaffIntegrationRoutes::rulesOf($controller)), StaffIntegrationRoutes::controllers()));
        $costs = array_sum(array_map(static fn (string $controller): int => count(StaffCostRoutes::rulesOf($controller)), StaffCostRoutes::controllers()));
        $this->assertStringContainsString(sprintf('the rule of each of their %d actions', $integrations), $this->doc);
        $this->assertStringContainsString(sprintf('the rule of each of their %d cost actions', $costs), $this->doc);
        // 113 since F-15 put the last two theme screens in this registry as well: the global styles, whose two actions name a version by
        // id, and the App Builder, whose nine include the two page writes that name a page. G-10 had put ThemeManagementController's
        // fifteen actions here before them -- the library, the versions, the assets and the version export, each judged by the market of
        // the theme it names rather than by the employee's list. 118 since a:234 put the featured deals' five actions beside the flash
        // deals', whose table they share, and 129 with the shops' clearance sales, their order and the box that orders the deals' products.
        // 133 with the theme studio's four: the look of a version, the step back, the step forward and the copy to another market.
        // 138 with the five of the sections a team keeps by name: the list, what is taken, kept, put on a page and taken out of the list.
        // 141 with the three of the media manager: a picture described, cropped into a new one and exchanged for another in a draft.
        // 142 with the playground, which reads one version and writes nothing.
        // 143 with what fits the pictures of a version, which writes nothing either.
        // 144 with a picture that came with the theme, copied to the theme's own; 145 with the way back to the shared theme.
        $this->assertSame(145, array_sum(array_map(static fn (string $controller): int => count(StaffPromotionRoutes::rulesOf($controller)), StaffPromotionRoutes::controllers())));
        $this->assertSame(68, array_sum(array_map(static fn (string $controller): int => count(StaffOrderRoutes::rulesOf($controller)), StaffOrderRoutes::orderScreenControllers())));
    }

    public function test_the_doc_carries_the_permission_each_covered_route_asks_for(): void
    {
        $scanner = new StaffProductRouteScanner();
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $controller = ltrim((string) $route->getControllerClass(), '\\');
            if (!in_array($controller, StaffOrderRoutes::controllers(), true)) {
                continue;
            }
            $modules = array_values(array_diff(array_values(array_filter(array_map(static fn ($middleware): string => is_string($middleware) ? $middleware : '', $route->gatherMiddleware()), static fn (string $middleware): bool => str_starts_with($middleware, 'module:'))), array_map('strval', $route->excludedMiddleware())));
            $row = sprintf('| `%s` | `%s::%s` | %s | %s |', str_replace('|', '\|', $scanner->keyOf($route)), substr($controller, (int) strrpos($controller, '\\') + 1), $route->getActionMethod(), implode(' + ', array_map(static fn (string $part): string => '`' . $part . '`', StaffOrderRoutes::ruleOf($controller, $route->getActionMethod()) ?? [])), $modules === [] ? 'none' : implode(', ', $modules));

            $this->assertStringContainsString($row, $this->doc);
        }
    }

    public function test_the_doc_names_every_slice_and_every_controller_found_by_hand(): void
    {
        foreach (StaffProductInventory::SLICES as $slice => $what) {
            if (!in_array($slice, ['slice 3', 'slice 4', 'slice 5'], true)) {
                $this->assertStringContainsString("| {$slice} | {$what} |", $this->doc, $slice);
            }
        }
        foreach (StaffProductInventory::READ_THROUGH_SERVICES as $controller => $entry) {
            $this->assertStringContainsString(sprintf('| `%s` | %s | %s |', $this->displayOf($controller), $this->statusOfAControllerFoundByHand($entry), $entry['reason']), $this->doc, $controller);
        }
        foreach (StaffProductInventory::SCOPED_WITHOUT_PRODUCTS as $controller => $entry) {
            $this->assertStringContainsString(sprintf('| `%s` | scoped in %s | %s |', $this->displayOf($controller), $entry['slice'], $entry['reason']), $this->doc, $controller);
        }
    }

    // ---- the survey of the orders ---------------------------------------------------------------------------------------------------

    public function test_every_controller_of_the_order_survey_is_in_the_doc_with_its_counts_and_its_status(): void
    {
        $found = (new StaffOrderRouteScanner())->controllers();

        foreach (StaffOrderInventory::CONTROLLERS as $controller => $entry) {
            $row = sprintf('| `%s` | %d | %d | %s | %s |', $this->displayOf($controller), count($found[$controller]['routes']), count($found[$controller]['orderRoutes']), $this->statusOf($entry), $entry['reason']);

            $this->assertStringContainsString($row, $this->doc, $controller);
        }
    }

    public function test_the_doc_states_the_counts_the_order_survey_and_the_routes_add_up_to(): void
    {
        $found = (new StaffOrderRouteScanner())->controllers();
        $counts = StaffOrderInventory::countsByStatus();
        $routes = ['slice 2' => 0, 'slice 3' => 0, 'slice 4' => 0, 'slice 5' => 0, 'slice 6' => 0, StaffOrderInventory::NOT_NEEDED => 0, StaffOrderInventory::OUT => 0];
        foreach (StaffOrderInventory::CONTROLLERS as $controller => $entry) {
            $routes[StaffOrderInventory::statusKeyOf($entry)] += count($found[$controller]['orderRoutes']);
        }

        $this->assertStringContainsString(sprintf('**%d controllers: %d scoped in slice 2, %d scoped in slice 3, %d scoped in slice 4, %d scoped in slice 5, %d scoped in slice 6, %d not needed, %d out of slice 6.**', array_sum($counts), $counts['slice 2'], $counts['slice 3'], $counts['slice 4'], $counts['slice 5'], $counts['slice 6'], $counts['not_needed'], $counts['out']), $this->doc);
        $this->assertStringContainsString(sprintf('**%d routes read or name an order: %d scoped in slice 2, %d scoped in slice 3, %d scoped in slice 4, %d scoped in slice 5, %d scoped in slice 6, %d not needed, %d out of slice 6.**', array_sum($routes), $routes['slice 2'], $routes['slice 3'], $routes['slice 4'], $routes['slice 5'], $routes['slice 6'], $routes['not_needed'], $routes['out']), $this->doc);
    }

    public function test_every_route_that_reads_orders_or_names_one_is_in_the_doc(): void
    {
        $missing = [];
        foreach ((new StaffOrderRouteScanner())->controllers() as $controller => $info) {
            foreach ($info['orderRoutes'] as $key) {
                if (!str_contains($this->doc, '`' . str_replace('|', '\|', $key) . '`')) {
                    $missing[] = $key . ' (' . $controller . ')';
                }
            }
        }

        $this->assertSame([], $missing, "Routes the order survey finds that the doc does not list:\n" . implode("\n", $missing));
    }

    public function test_the_doc_names_every_slice_and_every_controller_of_the_order_survey_found_by_hand(): void
    {
        foreach (StaffOrderInventory::SLICES as $slice => $what) {
            $this->assertStringContainsString("| {$slice} | {$what} |", $this->doc, $slice);
        }
        foreach (StaffOrderInventory::READ_THROUGH_SERVICES as $controller => $entry) {
            $this->assertStringContainsString(sprintf('| `%s` | %s | %s |', $this->displayOf($controller), $this->statusOfAControllerFoundByHand($entry), $entry['reason']), $this->doc, $controller);
        }
        foreach (StaffOrderInventory::SCOPED_WITHOUT_ORDER_READS as $controller => $entry) {
            $this->assertStringContainsString(sprintf('| `%s` | scoped in %s | %s |', $this->displayOf($controller), $entry['slice'], $entry['reason']), $this->doc, $controller);
        }
    }

    public function test_the_doc_records_the_owner_decisions_of_slice_2(): void
    {
        foreach (['Unattributed orders', 'Mixed-country orders', 'Refund requests about a line of a mixed order', 'The screens of a customer and of a delivery man list their orders'] as $decision) {
            $this->assertStringContainsString($decision, $this->doc, $decision);
        }
    }

    public function test_the_doc_describes_what_slice_3_enforces_and_records_its_decisions_and_its_measure(): void
    {
        foreach ([
            'What slice 3 enforces', 'StaffCountryScope::narrowLayout', 'StaffCountryScope::narrowRawOrders', 'StaffCountryScope::countriesOf', 'StaffSearchHits', '`unavailable`',
            '`order_lines`', '`order_transactions`', '`refund_transactions`', 'StaffOrderRouteInventoryTest', 'StaffSixCountryReportMatrixTest', 'Measured once on MySQL 8.0.46',
            'What a restricted employee may see of the money that cannot be told apart by country', 'The sales of a product in a mixed order', 'The ratings of a delivery man',
            'The recent searches', 'The wallet and loyalty reports and the wallet bonus tab', 'App\\Http\\Controllers\\Admin\\TransactionController',
        ] as $text) {
            $this->assertStringContainsString($text, $this->doc, $text);
        }
        $this->assertStringContainsString('The screens of a customer and of a delivery man list their orders', $this->doc, 'the decision of slice 2 that slice 3 took');
    }

    public function test_the_doc_carries_the_rules_of_every_screen_of_slice_3_in_one_table_with_a_row_for_each_route(): void
    {
        $routes = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $routes += in_array(ltrim((string) $route->getControllerClass(), '\\'), StaffOrderRoutes::readScreenControllers(), true) ? 1 : 0;
        }
        $start = (int) strpos($this->doc, '<!-- slice-3-rules-start -->');
        $end = (int) strpos($this->doc, '<!-- slice-3-rules-end -->');

        $this->assertGreaterThan($start, $end);
        $this->assertSame($routes, substr_count(substr($this->doc, $start, $end - $start), "\n| `"));
    }

    /**
     * What slice 5 decided about the gateway routing rules, and what it decided to leave OUT beside them (D2-06).
     *
     * Both halves are a decision somebody has to be able to read: that a routing rule is judged by the market it carries itself, and that
     * the exchange rates and the address catalogue are not narrowed, with the reason each and the question each waits on. A decision only
     * this session knows is the thing these documents exist to stop.
     */
    public function test_the_doc_records_what_slice_5_decided_about_the_routing_rules_and_what_stays_out(): void
    {
        foreach ([
            'The gateway routing rules (D2-06)', '`payment_routing_rules.storefront`', 'StaffCountryPaymentRoutingScope',
            'PaymentRoutingRule::storefrontMatches()', 'the exchange rates', '`ExchangeRateController`', 'The address catalogue',
            'is a DESTINATION, not a market', 'POST admin/marketplace/exchange-rates/bulk-update',
        ] as $text) {
            $this->assertStringContainsString(
                $text,
                $this->doc,
                "the document does not carry \"{$text}\". If those words ARE in the document but a line wrap falls inside them, rewrap "
                . 'the paragraph: a needle has to sit on one line, because the reader who checks a decision finds it with `grep` and not '
                . 'with a parser. That is what went wrong here twice in round 20.',
            );
        }
    }

    public function test_the_doc_carries_no_placeholder_of_its_generator(): void
    {
        $this->assertStringNotContainsString('{{', $this->doc);
        $this->assertStringNotContainsString('PLACEHOLDER', $this->doc);
    }
}
