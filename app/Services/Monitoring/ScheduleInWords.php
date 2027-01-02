<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Carbon;

/** A planned task as a person says it: what it does, when it runs, and where it stands on the dial (the day outside, the hour inside, the pulse in the middle). */
final class ScheduleInWords
{
    public const DAY = 'day';
    public const HOUR = 'hour';
    public const PULSE = 'pulse';

    /** What the task does for the shop, or null for one nobody gave a name. */
    public static function name(string $task): ?string
    {
        return match ($task) {
            'analytics:rollup' => translate('task_counts_the_visits'),
            'analytics:rollup --days=2 --prune' => translate('task_tidies_the_visits'),
            'api:snapshot' => translate('task_photographs_the_addresses_for_the_apps'),
            'buying:count-paces' => translate('task_counts_how_fast_the_goods_sell'),
            'cache:forget-expired' => translate('task_throws_away_what_was_remembered_too_long'),
            'cart:remind-abandoned' => translate('task_reminds_of_a_forgotten_basket'),
            'cart:remind-abandoned --stage=2' => translate('task_reminds_of_a_forgotten_basket_again'),
            'channels:amazon-reports' => translate('task_fetches_the_reports_of_amazon'),
            'channels:amazon-reports --discover' => translate('task_looks_for_new_reports_of_amazon'),
            'channels:decisions' => translate('task_decides_what_the_channels_sell'),
            'channels:dispatch' => translate('task_sends_the_work_of_the_channels'),
            'channels:dispatch-sync' => translate('task_sends_the_comparison_of_the_channels'),
            'channels:find-shipments' => translate('task_finds_the_parcels_of_the_channels'),
            'channels:prune' => translate('task_tidies_the_channels'),
            'channels:publish --only=allocate' => translate('task_shares_the_stock_among_the_channels'),
            'channels:publish --only=settle' => translate('task_closes_what_was_sent_to_the_channels'),
            'channels:publish --only=stock,price,shipments' => translate('task_tells_the_channels_stock_and_prices'),
            'channels:purge-buyer-data' => translate('task_deletes_the_data_of_buyers_of_the_channels'),
            'channels:stock-events' => translate('task_passes_on_every_change_of_the_stock'),
            'channels:sync --due' => translate('task_fetches_the_orders_of_the_channels'),
            'commerce:campaigns-tick' => translate('task_starts_and_ends_the_campaigns'),
            'commerce:metrics-refresh' => translate('task_counts_the_sales'),
            'costs:accrue-storage' => translate('task_counts_the_cost_of_storage'),
            'costs:refresh --days=3' => translate('task_counts_the_costs_of_the_last_days'),
            'expenses:contracts' => translate('task_writes_the_drafts_of_recurring_costs'),
            'fulfillment:poll' => translate('task_asks_the_carriers_for_news'),
            'fulfillment:prune' => translate('task_tidies_the_shipping'),
            'geography:carrier-places' => translate('task_reads_the_places_of_the_carriers'),
            'geography:go-on' => translate('task_goes_on_with_the_directory_of_places'),
            'geography:refresh' => translate('task_looks_for_newer_places'),
            'fulfillment:recover' => translate('task_picks_up_shipping_that_stopped'),
            'fulfillment:sync --only=cities' => translate('task_compares_the_cities_of_the_carriers'),
            'fulfillment:sync --only=products,inventory --due' => translate('task_compares_goods_with_the_warehouses'),
            'gcc:audit:verify' => translate('task_checks_that_the_log_of_the_panel_was_not_changed'),
            'gcc:guests:forget' => translate('task_forgets_the_addresses_of_visitors'),
            'gcc:invoice-numbers:issue' => translate('task_gives_the_invoices_their_numbers'),
            'gcc:platform-admin:alerts:push' => translate('task_sends_alarms_to_the_phones_of_the_team'),
            'marketplace:evaluate-sla' => translate('task_judges_how_punctual_the_shops_are'),
            'marketplace:settle --release' => translate('task_releases_the_money_of_the_shops'),
            'monitoring:check' => translate('task_asks_whether_everything_the_shop_stands_on_answers'),
            'monitoring:evaluate' => translate('task_looks_for_reasons_to_alarm'),
            'monitoring:flush' => translate('task_writes_the_measurements_down'),
            'monitoring:rollup' => translate('task_adds_up_the_measurements'),
            'monitoring:rollup --prune' => translate('task_tidies_the_measurements'),
            'myfatoorah:reconcile' => translate('task_compares_the_payments_of_myfatoorah'),
            'payments:reconcile-bnpl' => translate('task_compares_the_payments_by_instalments'),
            'odoo:drain' => translate('task_sends_the_books_to_odoo'),
            'odoo:enqueue' => translate('task_collects_what_odoo_is_to_know'),
            'odoo:hear' => translate('task_takes_in_what_changed_in_odoo'),
            'odoo:let-holds-go' => translate('task_lets_go_of_what_odoo_kept_for_payments_that_ended'),
            'odoo:match' => translate('task_compares_the_shop_with_odoo_company_by_company'),
            'odoo:note-money' => translate('task_looks_for_money_that_odoo_was_not_told'),
            'odoo:note-sales' => translate('task_looks_for_sales_that_odoo_was_not_told'),
            'odoo:read-stock' => translate('task_reads_the_shelves_that_odoo_counts'),
            'odoo:reconcile' => translate('task_compares_the_books_with_odoo'),
            'odoo:taxes:decide' => translate('task_decides_the_tax_of_what_was_sold'),
            'odoo:tell' => translate('task_tells_odoo_what_happened_in_the_shop'),
            'odoo:trade-prices' => translate('odoo_trade_task_prices'),
            'odoo:trade-sweep' => translate('odoo_trade_task_sweep'),
            'scheduler-heartbeat' => translate('task_says_that_the_plan_is_alive'),
            'search:reindex-products' => translate('task_writes_the_search_index_anew'),
            'seller:escalate-issues' => translate('task_reports_problems_nobody_answered'),
            'seller:refresh-insights' => translate('task_counts_the_figures_of_the_shops'),
            'seller:retry-webhooks' => translate('task_sends_messages_to_the_shops_again'),
            'seller:run-automation' => translate('task_follows_the_rules_of_the_shops'),
            'seller:run-stuck-bulk-jobs' => translate('task_finishes_stopped_mass_changes'),
            'sheets:write' => translate('task_writes_the_long_lists_people_asked_for'),
            'shop:backup --due' => translate('task_takes_the_copy_of_the_shop'),
            'telemetry:rollup' => translate('task_counts_the_use_of_the_addresses'),
            'telemetry:rollup --date=yesterday' => translate('task_counts_the_use_of_yesterday'),
            'telemetry:rollup --prune' => translate('task_tidies_the_use_of_the_addresses'),
            'theme:publish-due' => translate('task_publishes_a_planned_look'),
            default => null,
        };
    }

    /** When it runs: "every 5 minutes", "every hour at minute 12", "on Sunday at 03:30"; null when the expression says something rarer. */
    public static function when(?string $expression): ?string
    {
        $fields = self::fields(expression: $expression);
        if ($fields === null) {
            return null;
        }

        [$minute, $hour, $day, $month, $weekday] = $fields;
        if ($hour === '*' && $day === '*' && $month === '*' && $weekday === '*') {
            $every = $minute === '*' ? 1 : self::step(field: $minute);

            return match (true) {
                $every === 1 => translate('every_minute'),
                $every !== null => strtr(translate('every_:time'), [':time' => InWords::counted(of: 'minute', count: $every)]),
                ctype_digit($minute) => strtr(translate('every_hour_at_minute_:minute'), [':minute' => $minute]),
                default => null,
            };
        }
        if ($month !== '*' || !ctype_digit($minute)) {
            return null;
        }
        if (($hours = self::step(field: $hour)) !== null) {
            return $day === '*' && $weekday === '*' ? strtr(translate('every_:time'), [':time' => InWords::counted(of: 'hour', count: $hours)]) : null;
        }
        if (!ctype_digit($hour)) {
            return null;
        }

        $at = [':at' => sprintf('%02d:%02d', $hour, $minute)];

        return match (true) {
            $day === '*' && $weekday === '*' => strtr(translate('every_day_at_:at'), $at),
            $day === '*' && ctype_digit($weekday) => strtr(translate('on_:weekday_at_:at'), [':weekday' => dateForItsReaders(date: Carbon::parse('last Sunday')->addDays((int) $weekday % 7), format: 'l')] + $at),
            $weekday === '*' && ctype_digit($day) => strtr(translate('on_day_:day_of_the_month_at_:at'), [':day' => $day] + $at),
            default => null,
        };
    }

    /** @return array{0: string, 1: list<int>}|null the ring it stands on, and its minutes of the day or of the hour */
    public static function place(?string $expression): ?array
    {
        $fields = self::fields(expression: $expression);
        if ($fields === null) {
            return null;
        }

        [$minute, $hour] = $fields;
        $every = $minute === '*' ? 1 : self::step(field: $minute);
        if ($hour === '*') {
            return match (true) {
                $every !== null && $every < 10 => [self::PULSE, []],
                $every !== null => [self::HOUR, range(0, 59, $every)],
                ctype_digit($minute) => [self::HOUR, [(int) $minute]],
                default => null,
            };
        }
        if (!ctype_digit($minute)) {
            return null;
        }

        $hours = self::step(field: $hour);

        return match (true) {
            $hours !== null => [self::DAY, array_map(static fn (int $at): int => $at * 60 + (int) $minute, range(0, 23, $hours))],
            ctype_digit($hour) => [self::DAY, [(int) $hour * 60 + (int) $minute]],
            default => null,
        };
    }

    /** @return list<string>|null */
    private static function fields(?string $expression): ?array
    {
        $fields = preg_split('/\s+/', trim((string) $expression)) ?: [];

        return count($fields) === 5 ? $fields : null;
    }

    /** The step of "every so many" (a star or a range before the stroke). */
    private static function step(string $field): ?int
    {
        return preg_match('#^(?:\*|\d+-\d+)/([1-9]\d*)$#', $field, $found) === 1 ? (int) $found[1] : null;
    }
}
