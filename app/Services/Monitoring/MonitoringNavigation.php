<?php

namespace App\Services\Monitoring;

/**
 * The map of the operations centre: which sections exist, what each is for, and who may see it.
 *
 * One declaration rather than a list repeated in the router, the sidebar and the controller — so a
 * section cannot exist in the menu without a route, or be reachable without a permission decision
 * having been made about it.
 *
 * Sections are grouped the way an investigation actually moves: start at the overview, narrow to
 * the layer that looks wrong, then drill into the evidence.
 */
class MonitoringNavigation
{
    /**
     * @return array<string, array{label: string, group: string, icon: string, hint: string}>
     */
    public static function sections(): array
    {
        return [
            // ---- where you start ------------------------------------------------------------
            'overview' => ['label' => 'overview', 'group' => 'situation', 'icon' => 'home', 'hint' => 'is_everything_running_and_if_not_what_comes_first'],
            'live' => ['label' => 'live_traffic', 'group' => 'situation', 'icon' => 'pulse', 'hint' => 'who_is_in_the_shop_now_and_what_do_they_open'],
            'incidents' => ['label' => 'incidents', 'group' => 'situation', 'icon' => 'alert', 'hint' => 'what_went_wrong_and_is_it_over'],
            'timeline' => ['label' => 'timeline', 'group' => 'situation', 'icon' => 'history', 'hint' => 'what_happened_and_in_which_order'],

            // ---- the application ------------------------------------------------------------
            'application' => ['label' => 'application', 'group' => 'application', 'icon' => 'layers', 'hint' => 'what_does_the_shop_run_on_and_is_it_made_ready_to_be_fast'],
            'requests' => ['label' => 'requests_to_the_server', 'group' => 'application', 'icon' => 'browser', 'hint' => 'which_pages_are_slow_and_which_fail'],
            'errors' => ['label' => 'errors', 'group' => 'application', 'icon' => 'close-circle', 'hint' => 'which_error_comes_again_and_since_when'],
            'traces' => ['label' => 'traces', 'group' => 'application', 'icon' => 'route', 'hint' => 'where_did_the_time_of_one_request_go'],
            'logs' => ['label' => 'logs', 'group' => 'application', 'icon' => 'file-text', 'hint' => 'what_did_the_shop_write_down_about_itself'],

            // ---- the machinery --------------------------------------------------------------
            'database' => ['label' => 'database', 'group' => 'infrastructure', 'icon' => 'database', 'hint' => 'which_questions_tire_the_database'],
            'redis' => ['label' => 'redis_and_cache', 'group' => 'infrastructure', 'icon' => 'bolt', 'hint' => 'what_does_the_fast_memory_hold_and_how_much_room_is_left'],
            'queues' => ['label' => 'queues', 'group' => 'infrastructure', 'icon' => 'list', 'hint' => 'who_waits_for_their_turn_and_since_when'],
            'scheduler' => ['label' => 'scheduler', 'group' => 'infrastructure', 'icon' => 'clock', 'hint' => 'did_the_tasks_of_the_day_run_on_time'],
            'server' => ['label' => 'server', 'group' => 'infrastructure', 'icon' => 'server', 'hint' => 'is_the_server_enough_for_what_is_asked_of_it'],
            'network' => ['label' => 'network', 'group' => 'infrastructure', 'icon' => 'globe', 'hint' => 'how_much_passes_through_the_network_and_does_any_of_it_get_lost'],
            'storage' => ['label' => 'storage', 'group' => 'infrastructure', 'icon' => 'archive', 'hint' => 'how_much_room_is_left'],
            'webserver' => ['label' => 'web_server', 'group' => 'infrastructure', 'icon' => 'cloud', 'hint' => 'how_is_every_request_at_the_door_answered'],
            'energy' => ['label' => 'energy_and_hardware', 'group' => 'infrastructure', 'icon' => 'sun', 'hint' => 'how_much_power_does_the_server_draw_and_what_does_it_cost'],

            // ---- the clients ----------------------------------------------------------------
            'web-vitals' => ['label' => 'web_performance', 'group' => 'clients', 'icon' => 'eye', 'hint' => 'how_long_does_a_customer_wait_until_the_page_is_there_and_answers'],
            'android' => ['label' => 'android_phones', 'group' => 'clients', 'icon' => 'smartphone', 'hint' => 'does_the_app_work_for_those_who_have_it'],
            'ios' => ['label' => 'iphones', 'group' => 'clients', 'icon' => 'smartphone', 'hint' => 'does_the_app_work_for_those_who_have_it'],
            'apis' => ['label' => 'apis', 'group' => 'clients', 'icon' => 'plug', 'hint' => 'how_do_the_endpoints_answer_the_apps'],

            // ---- the business ---------------------------------------------------------------
            'payments' => ['label' => 'payments', 'group' => 'business', 'icon' => 'card', 'hint' => 'does_the_money_arrive_and_is_it_booked'],
            'orders' => ['label' => 'order_integrity', 'group' => 'business', 'icon' => 'orders', 'hint' => 'where_does_an_order_contradict_itself'],
            'inventory' => ['label' => 'inventory_integrity', 'group' => 'business', 'icon' => 'bottle', 'hint' => 'does_the_book_say_what_lies_on_the_shelf'],
            'search' => ['label' => 'search_index', 'group' => 'business', 'icon' => 'search', 'hint' => 'does_a_customer_find_everything_you_sell'],
            'integrations' => ['label' => 'integrations', 'group' => 'business', 'icon' => 'link', 'hint' => 'do_the_services_you_rely_on_answer'],

            // ---- keeping it running ---------------------------------------------------------
            'security' => ['label' => 'security', 'group' => 'operations', 'icon' => 'lock', 'hint' => 'who_was_turned_away_and_what_did_your_people_change'],
            'deployments' => ['label' => 'deployments', 'group' => 'operations', 'icon' => 'upload', 'hint' => 'which_version_runs_and_since_when'],
            'backups' => ['label' => 'backups', 'group' => 'operations', 'icon' => 'copy', 'hint' => 'how_old_is_the_last_good_copy_and_does_it_come_back'],
            'synthetics' => ['label' => 'automatic_visitor', 'group' => 'operations', 'icon' => 'scan', 'hint' => 'does_a_visitor_get_through_the_shop_to_the_checkout'],
            'sla' => ['label' => 'uptime_of_the_shop', 'group' => 'operations', 'icon' => 'calendar', 'hint' => 'how_long_was_the_shop_there_for_its_customers'],
            'alerts' => ['label' => 'alerts', 'group' => 'operations', 'icon' => 'bell', 'hint' => 'what_rings_now_and_when_does_each_bell_ring'],
            'settings' => ['label' => 'monitoring_settings', 'group' => 'operations', 'icon' => 'sliders', 'hint' => 'from_when_are_you_warned_and_how_long_is_it_remembered'],
        ];
    }

    /**
     * @return array<string, string> group key => translation key
     */
    public static function groups(): array
    {
        return [
            'situation' => 'situation',
            'application' => 'application',
            'infrastructure' => 'infrastructure',
            'clients' => 'clients',
            'business' => 'business',
            'operations' => 'operations',
        ];
    }

    public static function exists(string $section): bool
    {
        return array_key_exists($section, self::sections());
    }

    /**
     * The sidebar, already filtered to what this admin may open.
     *
     * Filtering here rather than in the view means a section the user cannot enter is not
     * advertised to them, and the controller's own permission check is the second lock rather than
     * the only one.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function visibleGroups(MonitoringPermissionService $permissions, string $current): array
    {
        $grouped = [];

        foreach (self::sections() as $key => $section) {
            if (!$permissions->can($permissions->capabilityForTab($key))) {
                continue;
            }
            $grouped[$section['group']][] = [
                'key' => $key,
                'label' => $section['label'],
                'icon' => $section['icon'],
                'hint' => $section['hint'],
                'active' => $key === $current,
                // Seventeen of these thirty-three have no panel behind them yet. The page they
                // open says so honestly, but the rail did not, so more than half the sidebar was
                // an invitation to a dead end. Marked here rather than guessed at in the view.
                'built' => \App\Services\Monitoring\Panels\PanelRegistry::has($key),
            ];
        }

        return $grouped;
    }
}
