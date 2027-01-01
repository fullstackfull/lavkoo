<?php

namespace App\Services\Staff;

use App\Models\Admin;
use App\Services\AdminService;
use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\DeveloperPortal\DeveloperPortalPermissionService;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Geography\GeographyPermissionService;
use App\Services\Monitoring\MonitoringPermissionService;
use App\Services\Payments\Panel\PaymentPanelPermissionService;
use App\Services\Payments\Panel\PaymentPanelSwitch;
use App\Services\Payments\Panel\WordsOfPaying;
use App\Services\Storefront\StorefrontPermissionService;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\ThemePermissionService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a role may do, told as people tell it: the doors it opens and what it may do behind them.
 *
 * It only reads and names. What a role holds is decided where it always was: {@see EmployeeRoleModules} lists the keys, the permission services answer for them.
 */
final class DoorsOfTheRoles
{
    /** The room of what somebody may read of the countries they do not work in. */
    private const OTHER_COUNTRIES = 'staff_scope';

    /** The room of the gateways of paying, which is asked about once their pages are switched on. */
    private const GATEWAYS = 'payments';

    /** @return array<string, array{name: string, what: string, icon: string}> by module */
    public static function doors(): array
    {
        return [
            'dashboard' => ['name' => translate('dashboard'), 'what' => translate('door_what_dashboard'), 'icon' => 'home'],
            'pos' => ['name' => translate('door_pos'), 'what' => translate('door_what_pos'), 'icon' => 'scan'],
            'catalog' => ['name' => translate('catalog'), 'what' => translate('door_what_catalog'), 'icon' => 'catalog'],
            'orders' => ['name' => translate('orders'), 'what' => translate('door_what_orders'), 'icon' => 'orders'],
            'marketing' => ['name' => translate('marketing'), 'what' => translate('door_what_marketing'), 'icon' => 'marketing'],
            'people' => ['name' => translate('people'), 'what' => translate('door_what_people'), 'icon' => 'customers'],
            'reports' => ['name' => translate('reports'), 'what' => translate('door_what_reports'), 'icon' => 'reports'],
            'marketplace' => ['name' => translate('door_marketplace'), 'what' => translate('door_what_marketplace'), 'icon' => 'store'],
            'business_settings' => ['name' => translate('door_business_settings'), 'what' => translate('door_what_business_settings'), 'icon' => 'sliders'],
            'system_settings' => ['name' => translate('system_settings'), 'what' => translate('door_what_system_settings'), 'icon' => 'settings'],
            '3rd_party_setup' => ['name' => translate('door_3rd_party_setup'), 'what' => translate('door_what_3rd_party_setup'), 'icon' => 'plug'],
            'sales_channels' => ['name' => translate('door_sales_channels'), 'what' => translate('door_what_sales_channels'), 'icon' => 'link'],
            'operational_costs' => ['name' => translate('door_operational_costs'), 'what' => translate('door_what_operational_costs'), 'icon' => 'receipt'],
            'themes_and_addons' => ['name' => translate('door_themes_and_addons'), 'what' => translate('door_what_themes_and_addons'), 'icon' => 'palette'],
            'creator_commissions' => ['name' => translate('what_people_earn'), 'what' => translate('door_what_creator_commissions'), 'icon' => 'coins'],
            'wholesale' => ['name' => translate('wholesale_prices'), 'what' => translate('door_what_wholesale'), 'icon' => 'store'],
            'creator_advice' => ['name' => translate('advice_from_the_figures'), 'what' => translate('door_what_creator_advice'), 'icon' => 'bulb'],
            'shop_features' => ['name' => translate('features_of_the_shop'), 'what' => translate('door_what_shop_features'), 'icon' => 'sliders'],
        ];
    }

    /**
     * What is asked for beside a door. `door` is the module the screens stand behind, `look` the one right that only looks, `given` what the door brings with it.
     *
     * @return array<string, array{name: string, icon: string, door: ?string, look: ?string, given: list<string>, rights: array<string, string>}>
     */
    public static function behindTheDoors(): array
    {
        $several = StorefrontResolver::fromConfig()->isEnabled();

        return [
            'analytics' => [
                'name' => translate('analytics'), 'icon' => 'chart', 'door' => 'reports', 'look' => AnalyticsPermissionService::VIEW, 'given' => [AnalyticsPermissionService::VIEW],
                'rights' => [
                    AnalyticsPermissionService::VIEW => translate('may_read_the_visits_of_the_shop'),
                    AnalyticsPermissionService::EXPORT => translate('may_download_the_figures'),
                    AnalyticsPermissionService::CAMPAIGNS => translate('may_make_links_for_campaigns'),
                    AnalyticsPermissionService::JOURNEYS => translate('may_follow_the_visit_of_one_person'),
                    AnalyticsPermissionService::SETTINGS => translate('may_change_what_is_counted'),
                ],
            ],
            'app_builder' => [
                'name' => translate('look_of_the_shop_and_the_app'), 'icon' => 'layers', 'door' => 'themes_and_addons', 'look' => ThemePermissionService::VIEW,
                'given' => [ThemePermissionService::VIEW, ThemePermissionService::EDIT, ThemePermissionService::RESTORE, ThemePermissionService::STYLES],
                'rights' => [
                    ThemePermissionService::VIEW => translate('may_look_into_the_builder'),
                    ThemePermissionService::EDIT => translate('may_change_pages_and_their_parts'),
                    ThemePermissionService::STYLES => translate('may_change_colours_and_type'),
                    ThemePermissionService::RESTORE => translate('may_bring_an_older_look_back'),
                    ThemePermissionService::PUBLISH => translate('may_put_the_new_look_before_customers'),
                ],
            ],
            'monitoring' => [
                'name' => translate('health_of_the_system'), 'icon' => 'pulse', 'door' => 'system_settings', 'look' => MonitoringPermissionService::VIEW,
                'given' => [MonitoringPermissionService::VIEW, MonitoringPermissionService::ERRORS],
                'rights' => [
                    MonitoringPermissionService::VIEW => translate('may_see_whether_everything_runs'),
                    MonitoringPermissionService::ERRORS => translate('may_read_faults_and_slow_requests'),
                    MonitoringPermissionService::LOGS => translate('may_read_the_logs'),
                    MonitoringPermissionService::SECURITY => translate('may_see_attempts_to_break_in'),
                    MonitoringPermissionService::INFRASTRUCTURE => translate('may_see_servers_and_backups'),
                    MonitoringPermissionService::SETTINGS => translate('may_set_when_an_alarm_rings'),
                ],
            ],
            'geography' => [
                'name' => translate('directory_of_places'), 'icon' => 'globe', 'door' => 'business_settings', 'look' => GeographyPermissionService::VIEW, 'given' => [GeographyPermissionService::VIEW],
                'rights' => [
                    GeographyPermissionService::VIEW => translate('may_look_into_the_directory_of_places'),
                    GeographyPermissionService::EDIT => translate('may_change_places'),
                    GeographyPermissionService::IMPORT => translate('may_bring_in_and_restore_countries'),
                ],
            ],
            'shipping_companies' => [
                'name' => translate('Fulfillment_Providers'), 'icon' => 'truck', 'door' => '3rd_party_setup', 'look' => null, 'given' => [],
                'rights' => array_map(static fn (string $label): string => translate($label), LogisticsRight::all()),
            ],
            'interface' => [
                'name' => translate('for_developers'), 'icon' => 'code', 'door' => 'system_settings', 'look' => DeveloperPortalPermissionService::VIEW, 'given' => [DeveloperPortalPermissionService::VIEW],
                'rights' => [
                    DeveloperPortalPermissionService::VIEW => translate('may_read_how_the_interface_works'),
                    DeveloperPortalPermissionService::CONSOLE => translate('may_send_real_requests_from_the_console'),
                    DeveloperPortalPermissionService::SNAPSHOT => translate('may_keep_a_copy_of_the_interface'),
                ],
            ],
            'storefronts' => [
                'name' => translate($several ? 'markets_and_their_legal_texts' : 'legal_texts_and_selling_in_several_countries'), 'icon' => 'globe', 'door' => null, 'look' => null, 'given' => [],
                'rights' => [
                    StorefrontPermissionService::LIFECYCLE => translate($several ? 'may_open_and_pause_a_market' : 'may_prepare_the_countries_to_sell_in_later'),
                    StorefrontPermissionService::LEGAL_WRITE => translate('may_write_legal_texts'),
                    StorefrontPermissionService::LEGAL_APPROVE => translate('may_approve_and_withdraw_legal_texts'),
                    StorefrontPermissionService::DEFAULT_STOREFRONT => translate($several ? 'may_choose_the_market_a_visitor_lands_in' : 'may_start_selling_in_several_countries'),
                ],
            ],
            self::OTHER_COUNTRIES => [
                'name' => translate('money_of_every_country'), 'icon' => 'coins', 'door' => null, 'look' => null, 'given' => [],
                'rights' => [StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY => translate('may_read_transactions_of_countries_that_are_not_theirs')],
            ],
            self::GATEWAYS => [
                'name' => translate('payment_gateways'), 'icon' => 'card', 'door' => null, 'look' => null, 'given' => [],
                'rights' => array_map(WordsOfPaying::named(...), PaymentPanelPermissionService::all()),
            ],
        ];
    }

    /**
     * The money of the other countries is a question only where the shop sells in several. The form of a role holds the box all the same, out of sight: a role is saved whole,
     * and saving it takes nothing away.
     */
    public static function isAskedAbout(string $room): bool
    {
        return match ($room) {
            self::OTHER_COUNTRIES => StorefrontResolver::fromConfig()->isEnabled(),
            self::GATEWAYS => PaymentPanelSwitch::isOn(),
            default => true,
        };
    }

    /**
     * @param string|null $moduleAccess what the role keeps
     * @return array{open: list<string>, rights: list<string>} the doors it opens, and what it may do beside them, what a door brings with it included
     */
    public static function readingOf(?string $moduleAccess): array
    {
        $held = array_filter((array) json_decode((string) $moduleAccess, true), is_string(...));
        $rights = [];
        foreach (self::behindTheDoors() as $room) {
            $brought = in_array($room['door'], $held, true) ? $room['given'] : [];
            $rights = [...$rights, ...array_filter(array_keys($room['rights']), static fn (string $right): bool => in_array($right, $held, true) || in_array($right, $brought, true))];
        }

        return ['open' => array_values(array_intersect(array_keys(self::doors()), $held)), 'rights' => $rights];
    }

    /** @return Collection<int, int> how many people have each role; the master admin is on no list and in no count */
    public function people(): Collection
    {
        return Admin::query()->where('id', '!=', AdminService::MASTER_ADMIN_ID)->groupBy('admin_role_id')->pluck(DB::raw('count(*)'), 'admin_role_id')->map(static fn (mixed $count): int => (int) $count);
    }
}
