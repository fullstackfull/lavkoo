<?php

namespace Tests\Feature\StaffScope;

use App\Http\Controllers\Admin\CartMarketingController;
use App\Http\Controllers\Admin\AdvertisingController;
use App\Http\Controllers\Admin\ManualMessageController;
use App\Http\Controllers\Admin\Notification\NotificationAccountController;
use App\Http\Controllers\Admin\Settings\BusinessSettingsController;
use App\Http\Controllers\Admin\ThirdParty\SocialMediaChatController;
use App\Http\Controllers\Admin\ThirdParty\WithdrawalMethodController;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Services\Staff\StaffCostRoutes;
use App\Services\Staff\StaffGatewayRoutes;
use App\Services\Staff\StaffIntegrationRoutes;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/**
 * g:342 -- every route of the gateway, messaging, marketplace, provider and Odoo screens says whose it is.
 *
 * It walks the ROUTE TABLE and not the registers of rules. A register can only be asked about a controller somebody entered in it, and the screen
 * nobody entered is exactly the one that stays open to an employee of every country without anybody having decided so.
 *
 * A route is judged when it runs one of the two scope middlewares AND the register behind that middleware has a rule for its action; the middleware
 * alone would refuse it and the rule alone would never be read. What a rule answers is driven elsewhere: the companies' own accounts, the
 * marketplaces and Odoo in `ARestrictedEmployeeReachesOnlyTheirCountrysIntegrationSettingsTest`, the installation's one set of settings for each
 * provider in `StaffGatewaySettingsTest`. A route that is not judged has to be written down here with the reason, action by action.
 */
class EveryIntegrationSettingsRouteSaysWhoseItIsTest extends TestCase
{
    use BuildsStaffScopeWorld;

    /** The permissions these screens are behind. */
    private const PERMISSIONS = ['module:3rd_party_setup', 'module:sales_channels'];

    /** Where they live, so that one put behind another permission -- as the Odoo screens are, behind the costs' own -- or behind none is walked as well. */
    private const PLACES = [
        'admin/accounting/odoo', 'admin/fulfillment-providers', 'admin/integrations', 'admin/meta-app', 'admin/notification-accounts', 'admin/otp', 'admin/sales-channels',
        'admin/third-party', 'admin/zender',
    ];

    /** The actions among them that hold no provider's settings, or that ask the employee's countries themselves. */
    private const NOT_JUDGED_BY_A_RULE = [
        WithdrawalMethodController::class => [
            'why' => 'the ways a seller may ask to be paid out: the fields a seller fills in, with no credential of the platform and no account of a company in them',
            'actions' => ['index', 'getAddView', 'getUpdateView', 'add', 'update', 'updateDefaultStatus', 'updateStatus', 'delete'],
        ],
        SocialMediaChatController::class => ['why' => 'the chat links every visitor of the shop is shown', 'actions' => ['update']],
        BusinessSettingsController::class => ['why' => 'the ids of the analytics tags, which stand in the source of every page of the shop', 'actions' => ['getAnalyticsView', 'updateAnalytics']],
        ManualMessageController::class => ['why' => 'writes a message to one telephone number: it shows no setting and changes none', 'actions' => ['index', 'check', 'send']],
        AdvertisingController::class => ['why' => 'a market\'s own key of an advertising house, and it asks which markets the employee holds itself (MarketOfASettingsRow)', 'actions' => ['keepKey']],
        CartMarketingController::class => ['why' => 'a campaign, and it asks which markets the employee may write to itself (CartMarketingMarkets)', 'actions' => ['index', 'send']],
        NotificationAccountController::class => [
            'why' => 'a market\'s own mail account, and it asks which markets the employee holds itself, when it lists and again when it writes (NotificationAccountBoard, NotificationAccountWriter)',
            'actions' => ['index', 'saveMailAccount', 'sendTestMail'],
        ],
        \App\Http\Controllers\Admin\Accounting\SettlementController::class => ['why' => 'the statements of one company: ScopeStatementsToStaffCountries answers 404 for another', 'actions' => ['index', 'open', 'source', 'needs', 'example', 'change', 'preview', 'look', 'again', 'take', 'takeFromTheInterface', 'statement', 'decideKind', 'decideRepeat', 'approve', 'takeBack', 'announce', 'share', 'endPayout']],
        \App\Http\Controllers\Admin\Accounting\BankLineController::class => ['why' => 'the bank lines of one company, by the same middleware', 'actions' => ['index', 'open', 'account', 'take', 'payout', 'fee', 'reverse', 'decideRepeat', 'takeBack']],
        \App\Http\Controllers\Admin\Odoo\MatchingController::class => ['why' => 'what differs at one company: NarrowOdooMatchingToStaff answers 404 for another', 'actions' => ['index', 'file', 'record', 'compare']],
        \App\Http\Controllers\Admin\Odoo\MatchingEventController::class => ['why' => 'one event of one company, by the same middleware', 'actions' => ['show', 'again', 'describe', 'ask', 'tie']],
        \App\Http\Controllers\Admin\Odoo\MatchingRulesController::class => ['why' => 'the rules of one company, by the same middleware', 'actions' => ['index', 'answer', 'switches', 'limit']],
        \App\Http\Controllers\Admin\Odoo\MatchingClosingController::class => ['why' => 'the months of one company, by the same middleware', 'actions' => ['ask', 'index', 'show', 'file', 'freeze']],
    ];

    /** The actions a rule lets through whoever asks, and what makes that true of each. */
    private const NOBODYS_IN_PARTICULAR = [
        'ChannelAccountController@create' => 'an empty form',
        'ChannelRoutingController@index' => 'a rule that names no product and no country decides for every market, and is shown to whoever its rule is followed for',
        'ChannelTaxonomyController@index' => 'which category of a marketplace one of ours is, which is nobody\'s data',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Reading the middleware of a route builds its controller, and some of them read their settings as they are built.
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        config([StaffGatewayRoutes::SWITCH => true]);
    }

    public function test_every_route_of_these_screens_is_judged_by_a_rule_or_written_down_with_the_reason(): void
    {
        $unjudged = [];
        foreach ($this->routesOfTheseScreens() as $route) {
            [$controller, $action] = $this->actionOf($route);
            if (!in_array($action, self::NOT_JUDGED_BY_A_RULE[$controller]['actions'] ?? [], true) && $this->rulesOf($route) === []) {
                $unjudged[] = implode('|', $route->methods()) . ' ' . $route->uri() . ' ' . class_basename($controller) . '@' . $action;
            }
        }

        $this->assertSame([], $unjudged, 'an employee of one country reaches these, and nobody has said whose they are');
    }

    /** `none` is an answer, and the one to be sparing with: it lets every employee through. So what has it is written down as well. */
    public function test_a_rule_that_lets_everybody_through_is_written_down_with_the_reason(): void
    {
        $open = [];
        foreach ($this->routesOfTheseScreens() as $route) {
            [$controller, $action] = $this->actionOf($route);
            if (in_array(StaffGatewayRoutes::NONE, $this->rulesOf($route), true)) {
                $open[] = class_basename($controller) . '@' . $action;
            }
        }
        sort($open);

        $this->assertSame(array_keys(self::NOBODYS_IN_PARTICULAR), $open);
    }

    /** An entry that no longer names a route of these screens would excuse the next action to take that name. */
    public function test_what_is_written_down_is_still_a_route_of_these_screens_that_no_rule_judges(): void
    {
        $written = [];
        foreach (self::NOT_JUDGED_BY_A_RULE as $controller => $entry) {
            foreach ($entry['actions'] as $action) {
                $written[] = $controller . '@' . $action;
            }
        }
        $found = [];
        foreach ($this->routesOfTheseScreens() as $route) {
            [$controller, $action] = $this->actionOf($route);
            if (isset(self::NOT_JUDGED_BY_A_RULE[$controller]) && $this->rulesOf($route) === []) {
                $found[] = $controller . '@' . $action;
            }
        }
        sort($written);
        $found = array_values(array_unique($found));
        sort($found);

        $this->assertSame($written, $found);
    }

    /** A walk that finds nothing would pass everything above, so each family is found first. */
    public function test_the_walk_finds_every_family_of_the_criterion(): void
    {
        $found = array_map(static fn (RoutingRoute $route): string => (string) $route->getName(), $this->routesOfTheseScreens());

        foreach ([
            'the gateway account of a company' => 'admin.third-party.payment-method.accounts.update',
            'the shared gateway page' => 'admin.third-party.payment-method.index',
            'a messaging provider' => 'admin.third-party.sms-module',
            'a marketplace account' => 'admin.sales-channels.accounts.update',
            'a fulfilment provider' => 'admin.fulfillment-providers.index',
            'the books' => 'admin.accounting.odoo.mapping.destroy',
        ] as $family => $name) {
            $this->assertContains($name, $found, $family);
        }
    }

    /** @return list<RoutingRoute> */
    private function routesOfTheseScreens(): array
    {
        $found = array_values(array_filter(Route::getRoutes()->getRoutes(), static fn (RoutingRoute $route): bool => array_intersect(self::PERMISSIONS, $route->middleware()) !== []
            || Str::is([...self::PLACES, ...array_map(static fn (string $place): string => $place . '/*', self::PLACES)], $route->uri())));

        $this->assertNotSame([], $found, 'the route table is empty');

        return $found;
    }

    /** @return array{0: string, 1: string} */
    private function actionOf(RoutingRoute $route): array
    {
        return [ltrim((string) $route->getControllerClass(), '\\'), $route->getActionMethod()];
    }

    /** @return list<string> the parts of the rule that judges the route, or none when either half of the judgement is missing */
    private function rulesOf(RoutingRoute $route): array
    {
        [$controller, $action] = $this->actionOf($route);
        $middleware = $route->gatherMiddleware();

        return [
            ...in_array(ScopeGatewaySettingsToStaffCountries::class, $middleware, true) ? array_filter([StaffGatewayRoutes::ruleOf(controller: $controller, method: $action)]) : [],
            ...in_array(ScopeIntegrationsToStaffCountries::class, $middleware, true)
                ? StaffCostRoutes::ruleOf(controller: $controller, method: $action) ?? StaffIntegrationRoutes::ruleOf(controller: $controller, method: $action) ?? []
                : [],
        ];
    }
}
