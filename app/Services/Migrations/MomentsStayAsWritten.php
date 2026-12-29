<?php

namespace App\Services\Migrations;

use App\Services\AuditLogger;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArgvInput;

/**
 * MySQL 5.7, and MariaDB before 10.10, make the first `timestamp` of a table renew itself at every change of its row, unless its migration says that it may be empty or what it is otherwise.
 * On such a server a visit began at its last page, the requests of one minute were spread over several rows, and the second step of an admin's sign-in was over after one mistyped code.
 * A table made there keeps this when its dump is restored on a newer server.
 *
 * So the moments our migrations left open are told to stay, each time somebody migrates. Only their definition changes, in place, and no row is written: a moment that has moved already
 * cannot be told from one that has not.
 *
 * It is not a migration, because what there is to do depends on the server and not on the release: on a newer server it is nothing. A way back takes nothing of it back: a moment that
 * renews itself is of no use to any of these tables, whichever release reads them.
 */
final class MomentsStayAsWritten
{
    /** @var array<string, list<string>> table => the moments its migration left open */
    public const MOMENTS = [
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

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** A database with nothing left to migrate is looked at as well: it may have come from an older server with its dump. */
    public function handle(MigrationsEnded|NoPendingMigrations $done): void
    {
        if ($done->method !== 'up' || ($done->options['pretend'] ?? $this->theShellOnlyPretends())) {
            return;
        }

        $told = [];
        foreach (array_unique(array_filter([config('database.default'), config('analytics.connection'), config('monitoring.connection')])) as $connection) {
            array_push($told, ...DB::usingConnection($connection, $this->letThemStay(...)));
        }

        if ($told !== []) {
            $this->audit->record(
                action: 'migration.moments_told_to_stay',
                subject: ['type' => 'database', 'id' => DB::connection()->getDatabaseName()],
                context: ['moments' => $told],
            );
        }
    }

    /** The framework says that nothing is left to migrate without the options of the run. */
    private function theShellOnlyPretends(): bool
    {
        return (new ArgvInput())->hasParameterOption(values: '--pretend', onlyParams: true);
    }

    /** @return list<string> the moments that were told, as table.moment */
    private function letThemStay(): array
    {
        return array_map(static function (array $column): string {
            [$table, $moment] = $column;
            Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->timestamp($moment)->useCurrent()->change());

            return "{$table}.{$moment}";
        }, $this->thatRenewThemselves());
    }

    /** @return list<array{string, string}> table and moment, of those we listed */
    private function thatRenewThemselves(): array
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return [];
        }

        $renewing = DB::select(
            "SELECT table_name AS made_in, column_name AS called FROM information_schema.columns WHERE table_schema = DATABASE() AND extra LIKE '%on update%' ORDER BY table_name, ordinal_position",
        );

        return array_values(array_filter(
            array_map(static fn (object $column): array => [$column->made_in, $column->called], $renewing),
            static fn (array $column): bool => in_array($column[1], self::MOMENTS[$column[0]] ?? [], true),
        ));
    }
}
