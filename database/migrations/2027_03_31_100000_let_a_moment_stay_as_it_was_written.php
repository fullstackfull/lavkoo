<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL 5.7, and MariaDB before 10.10, make the first `timestamp` of a table renew itself at every change of its row, unless its migration says that it may be empty or what it is otherwise.
 * On such a server a visit began at its last page, the requests of one minute were spread over several rows, and the second step of an admin's sign-in was over after one mistyped code.
 * A table made there keeps this when its dump is restored on a newer server.
 *
 * The moments our migrations left open are told to stay. Only their definition changes, in place: a moment that has moved already cannot be told from one that has not.
 */
return new class extends Migration {
    private const MOMENTS = [
        'analytics_campaign_clicks' => ['clicked_at'],
        'analytics_events' => ['occurred_at'],
        'analytics_health' => ['occurred_at'],
        'analytics_sessions' => ['started_at', 'last_activity_at'],
        'analytics_visitors' => ['first_seen_at', 'last_seen_at'],
        'api_changes' => ['detected_at'],
        'api_response_shapes' => ['first_seen_at', 'last_seen_at'],
        'api_snapshots' => ['captured_at'],
        'channel_attention_reviews' => ['reviewed_at'],
        'customer_marketing_consents' => ['recorded_at'],
        'monitoring_backups' => ['started_at'],
        'monitoring_check_results' => ['checked_at'],
        'monitoring_dependency_buckets' => ['bucket_at'],
        'monitoring_deployments' => ['deployed_at'],
        'monitoring_errors' => ['created_at'],
        'monitoring_events' => ['occurred_at'],
        'monitoring_incidents' => ['started_at'],
        'monitoring_request_buckets' => ['bucket_at'],
        'monitoring_scheduled_runs' => ['started_at'],
        'monitoring_series' => ['bucket_at'],
        'monitoring_slow_queries' => ['bucket_at'],
        'monitoring_traces' => ['started_at'],
        'myfatoorah_webhook_events' => ['received_at'],
        'platform_admin_mfa_challenges' => ['expires_at'],
        'platform_admin_tokens' => ['expires_at'],
        'platform_alert_acknowledgements' => ['acknowledged_at'],
        'platform_market_notes' => ['written_at'],
        'platform_market_settings' => ['changed_at'],
        'platform_seller_task_approvals' => ['decided_at'],
        'platform_stock_reviews' => ['requested_at'],
        'storefront_legal_acceptances' => ['accepted_at'],
        'telemetry_requests' => ['created_at'],
        'visit_sessions' => ['started_at', 'last_activity_at'],
    ];

    public function up(): void
    {
        foreach (array_unique(array_filter([config('database.default'), config('analytics.connection'), config('monitoring.connection')])) as $connection) {
            DB::usingConnection($connection, $this->letThemStay(...));
        }
    }

    /** Nothing is taken back: a moment that renews itself is of no use to any of these tables. */
    public function down(): void
    {
    }

    private function letThemStay(): void
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::MOMENTS as $table => $moments) {
            foreach ($moments as $moment) {
                if ($this->renewsItself($table, $moment)) {
                    Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->timestamp($moment)->useCurrent()->change());
                }
            }
        }
    }

    private function renewsItself(string $table, string $moment): bool
    {
        return DB::selectOne(
            "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND extra LIKE '%on update%'",
            [$table, $moment],
        ) !== null;
    }
};
