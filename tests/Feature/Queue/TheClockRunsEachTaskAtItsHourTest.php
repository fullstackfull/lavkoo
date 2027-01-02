<?php

namespace Tests\Feature\Queue;

use App\Console\ScheduleDefinition;
use App\Models\BusinessSetting;
use App\Services\Payments\Bnpl\BnplMode;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Which command runs, with which options and at which minute: a task that moved or lost an option is a change somebody has to have meant. */
class TheClockRunsEachTaskAtItsHourTest extends TestCase
{
    private const ALWAYS = [
        'cart:remind-abandoned' => '*/30 * * * *',
        'marketplace:settle --release' => '0 2 * * *',
        'cart:remind-abandoned --stage=2' => '0 10 * * *',
        'marketplace:evaluate-sla' => '0 3 * * *',
        'seller:refresh-insights' => '0 * * * *',
        'theme:publish-due' => '*/5 * * * *',
        'seller:escalate-issues' => '0 */4 * * *',
        'seller:run-automation' => '*/15 * * * *',
        'seller:retry-webhooks' => '*/5 * * * *',
        'seller:run-stuck-bulk-jobs' => '* * * * *',
        'search:reindex-products' => '0 4 * * 0',
        'fulfillment:recover' => '* * * * *',
        'fulfillment:poll' => '*/15 * * * *',
        'fulfillment:sync --only=products,inventory --due' => '*/5 * * * *',
        'fulfillment:sync --only=cities' => '30 3 * * 0',
        'fulfillment:prune' => '50 3 * * *',
        'channels:sync --due' => '*/5 * * * *',
        'channels:publish --only=stock,price,shipments' => '*/15 * * * *',
        'channels:publish --only=allocate' => '2-59/5 * * * *',
        'channels:stock-events' => '* * * * *',
        'channels:publish --only=settle' => '*/10 * * * *',
        'odoo:enqueue' => '*/5 * * * *',
        'odoo:drain' => '*/10 * * * *',
        'odoo:reconcile' => '25 5 * * *',
        'channels:prune' => '55 3 * * *',
        'channels:dispatch' => '*/5 * * * *',
        'channels:dispatch-sync' => '*/5 * * * *',
        'channels:purge-buyer-data' => '23 * * * *',
        'channels:find-shipments' => '*/10 * * * *',
        'channels:amazon-reports --discover' => '40 4 * * *',
        'channels:amazon-reports' => '*/30 * * * *',
        'channels:decisions' => '*/5 * * * *',
        'scheduler-heartbeat' => '*/5 * * * *',
        'monitoring:flush' => '* * * * *',
        'monitoring:check' => '*/5 * * * *',
        'monitoring:evaluate' => '* * * * *',
        'monitoring:rollup' => '3 * * * *',
        'monitoring:rollup --prune' => '45 1 * * *',
        'analytics:rollup' => '12 * * * *',
        'analytics:rollup --days=2 --prune' => '15 2 * * *',
        'commerce:metrics-refresh' => '22 * * * *',
        'commerce:campaigns-tick' => '*/5 * * * *',
        'telemetry:rollup' => '7 * * * *',
        'telemetry:rollup --date=yesterday' => '20 0 * * *',
        'telemetry:rollup --prune' => '30 1 * * *',
        'api:snapshot' => '10 4 * * 1',
        'customer-messages:gather' => '12 * * * *',
        'customer-messages:send' => '* * * * *',
        'ads:tell-sales' => '* * * * *',
        'product-feed:write' => '41 * * * *',
        'creators:commissions' => '40 2 * * *',
        'profiles:hide-quiet' => '55 2 * * *',
        'creators:write-figures' => '20 9 1 * *',
        'profiles:publish-due' => '*/5 * * * *',
        'sitemap:write' => '50 4 * * *',
        'pictures:sizes' => '40 */2 * * *',
        'payments:follow-up' => '*/10 * * * *',
        'orders:reconcile --allow-production-read-only --only-new' => '20 4 * * *',
        'orders:tax-rows-reconcile --only-new' => '35 4 * * *',
        'gcc:audit:verify' => '20 3 * * *',
        'gcc:guests:forget' => '35 3 * * *',
        'cache:forget-expired' => '10 4 * * *',
        'sheets:write' => '* * * * *',
        'product-cards:keep' => '*/10 * * * *',
        'product-cards:keep --find' => '27 * * * *',
        'buying:count-paces' => '50 0 * * *',
        'geography:carrier-places' => '*/5 * * * *',
        'geography:go-on' => '* * * * *',
        'geography:refresh' => '40 2 5 * *',
        'odoo:tell' => '* * * * *',
        'odoo:hear' => '* * * * *',
        'odoo:trade-sweep' => '40 3 * * *',
        'odoo:trade-prices' => '*/10 * * * *',
        'payments:settlements' => '47 * * * *',
        'odoo:read-stock' => '*/10 * * * *',
        'odoo:let-holds-go' => '* * * * *',
        'odoo:note-sales' => '23 * * * *',
        'odoo:note-money' => '41 * * * *',
        'expenses:contracts' => '25 3 * * *',
        'odoo:taxes:decide' => '10 4 * * *',
        'odoo:match' => '40 * * * *',
    ];

    public function test_the_tasks_of_every_installation(): void
    {
        foreach (self::switches() as [$configuration]) {
            config(array_map(static fn (mixed $on): mixed => $on === BnplMode::PREPARED ? BnplMode::OFF : false, $configuration));
        }

        $this->assertEquals(self::ALWAYS, $this->tasks());
    }

    /** @return array<string, array{array<string, mixed>, array<string, string>}> */
    public static function switches(): array
    {
        return [
            'the operational costs' => [['operational_costs.enabled' => true, 'operational_costs.schedule_enabled' => true], ['costs:refresh --days=3' => '37 * * * *', 'costs:accrue-storage' => '20 1 * * *']],
            'MyFatoorah' => [['myfatoorah.enabled' => true, 'myfatoorah.schedule_enabled' => true], ['myfatoorah:reconcile' => '*/10 * * * *']],
            'pay later' => [['gcc.payments.bnpl.mode' => BnplMode::PREPARED], ['payments:reconcile-bnpl' => '*/10 * * * *']],
            'the numbers of the invoices' => [['gcc.invoice.series.enabled' => true], ['gcc:invoice-numbers:issue' => '*/5 * * * *']],
            'the alerts to the phones' => [['gcc.platform_admin.alerts.push.enabled' => true], ['gcc:platform-admin:alerts:push' => '*/15 * * * *']],
        ];
    }

    /**
     * @param array<string, mixed>  $configuration
     * @param array<string, string> $added
     */
    #[DataProvider('switches')]
    public function test_a_switch_adds_its_own_tasks_and_nothing_else(array $configuration, array $added): void
    {
        foreach (self::switches() as [$others]) {
            config(array_map(static fn (mixed $on): mixed => $on === BnplMode::PREPARED ? BnplMode::OFF : false, $others));
        }
        config($configuration);

        $this->assertEquals($added, array_diff_key($this->tasks(), self::ALWAYS));
    }

    public function test_the_heartbeat_writes_when_the_clock_last_ran(): void
    {
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        $this->travelTo('2026-12-20 10:35:00');
        $heartbeat = collect($this->schedule()->events())->sole(static fn (Event $event): bool => $event instanceof CallbackEvent);

        $heartbeat->run($this->app);
        $this->travel(5)->minutes();
        $heartbeat->run($this->app);

        $this->assertSame('2026-12-20 10:40:00', BusinessSetting::query()->where('type', 'scheduler_last_run_at')->sole()->value);
        Schema::drop('business_settings');
    }

    private function schedule(): Schedule
    {
        $schedule = new Schedule();
        ScheduleDefinition::define($schedule);

        return $schedule;
    }

    /** @return array<string, string> what is run => when */
    private function tasks(): array
    {
        return collect($this->schedule()->events())->mapWithKeys(static fn (Event $event): array => [
            $event->command === null ? $event->description : trim(str_replace("'", '', substr($event->command, strpos($event->command, "'artisan'") + 9))) => $event->expression,
        ])->all();
    }
}
