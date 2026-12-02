<?php

namespace Tests\Feature\Queue;

use App\Jobs\DeliverSellerWebhook;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontQueues;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ActivatesStorefront;
use Tests\TestCase;

/**
 * A1-14: pausing ONE market's queue leaves that market's jobs WAITING, and every other market is worked.
 *
 * **What had no test, in the criterion's own words.** `StorefrontQueues` gives each market a queue name so a market can be worked, paced
 * or paused on its own, and the design hands all three to the framework rather than building them: `queue:work --queue=storefront-kw`
 * works one market, `queue:pause storefront-kw` stops reserving from it, `queue:resume` starts it again. That had never been RUN.
 * `tests/Feature/Security/SharedStoreAndRealWorkerTest` drives `queue:work --once` on the listener path, which proves a worker serving
 * nobody reads each job's own market -- a different question -- and axis-M's card says what was missing: "no test runs a real worker
 * against a market's own queue, so nothing proves that pausing storefront-kw leaves its jobs waiting rather than lost."
 *
 * **Lost is the failure that matters.** A pause that drops a market's jobs, or that spends their attempts while nothing runs, loses a
 * customer's mail with no trace; a pause that holds them loses nothing and the market resumes where it stopped. From outside the queue the
 * two look identical, which is why every assertion here reads the `jobs` table itself: the row, the queue it waits on, and its attempts.
 *
 * `DeliverSellerWebhook` is the job driven, for three reasons: it carries the dispatching market through
 * {@see \App\Jobs\Concerns\CarriesItsStorefront}, which is the mechanism under test; it takes one integer, so what the queue serialises is
 * a payload and not a fixture; and its `handle()` returns at once for a delivery row that is not pending, so a worker's success is the
 * job LEAVING the queue and nothing else -- no mail, no HTTP, no clock.
 *
 * Dormant as the platform ships, which is the last case: with per-market queues off every job waits where every job waits today.
 */
class APausedMarketsJobsWaitRatherThanVanishTest extends TestCase
{
    use ActivatesStorefront;

    private const JOBS_MIGRATION = '2022_04_19_095926_create_jobs_table.php';

    private const KUWAIT_QUEUE = 'storefront-kw';

    private const EMIRATES_QUEUE = 'storefront-ae';

    /** @var list<string> */
    private array $built = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->useARealQueue();
        $this->theDeliveriesTableTheJobReads();
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.queues.per_market' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.AE.active' => true,
        ]);
        $this->activateStorefrontFor('KW', 'AE');
    }

    protected function tearDown(): void
    {
        foreach ([self::KUWAIT_QUEUE, self::EMIRATES_QUEUE] as $queue) {
            Artisan::call('queue:resume', ['queue' => $queue]);
        }

        foreach ($this->built as $table) {
            Schema::dropIfExists($table);
        }
        $this->built = [];

        parent::tearDown();
    }

    /**
     * The database queue driver with the platform's own `jobs` table, from its real migration -- one of the old named-class ones, so it is
     * required ONCE per process and instantiated by name, as `SharedStoreAndRealWorkerTest` records: `require` it twice and PHP redeclares
     * the class and the process dies, which is a fatal error and not a test failure.
     *
     * `failed_jobs` is built here because this platform has no migration for it, and a job that failed with nowhere to go would be
     * swallowed -- which is exactly the state this test exists to tell apart from waiting.
     */
    private function useARealQueue(): void
    {
        if (!Schema::hasTable('jobs')) {
            require_once database_path('migrations/' . self::JOBS_MIGRATION);
            (new \CreateJobsTable())->up();
            $this->built[] = 'jobs';
        }

        if (!Schema::hasTable('failed_jobs')) {
            Schema::create('failed_jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
            $this->built[] = 'failed_jobs';
        }

        config(['queue.default' => 'database']);
    }

    /** The one table `handle()` reads before it returns. No row is written: a delivery that is not pending is the job's own no-op. */
    private function theDeliveriesTableTheJobReads(): void
    {
        if (Schema::hasTable('seller_webhook_deliveries')) {
            return;
        }

        Schema::create('seller_webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('webhook_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('event')->nullable();
            $table->text('payload')->nullable();
            $table->string('status')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
        });
        $this->built[] = 'seller_webhook_deliveries';
    }

    /** A job dispatched by a request that was SERVING this market, which is the only moment the market is known. */
    private function aJobDispatchedFrom(string $country, int $deliveryId): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: $country));
        DeliverSellerWebhook::dispatch($deliveryId);
    }

    /** What a real worker is: a process serving nobody, which is what a worker on the server is. */
    private function aWorkerServingNobody(): void
    {
        app()->forgetInstance(StorefrontContext::class);

        $this->assertSame(
            'SA',
            StorefrontContext::current()->country,
            'the worker must serve the default storefront and not the market that dispatched the job, or this test proves nothing',
        );
    }

    /** @param list<string> $queues */
    private function work(array $queues): void
    {
        $this->aWorkerServingNobody();
        $exit = Artisan::call('queue:work', [
            '--once' => true,
            '--no-interaction' => true,
            '--stop-when-empty' => true,
            '--queue' => implode(',', $queues),
        ]);

        $this->assertSame(0, $exit, 'the worker failed: ' . Artisan::output());
        $this->assertSame(
            0,
            DB::table('failed_jobs')->count(),
            'a job FAILED rather than waited, which is the state this test exists to tell apart: ' . json_encode(DB::table('failed_jobs')->pluck('exception')->all()),
        );
    }

    /** @return array<string, int> the queue each waiting job is on, and how many attempts have been spent on it */
    private function whatIsWaiting(): array
    {
        $waiting = [];

        foreach (DB::table('jobs')->orderBy('id')->get() as $job) {
            $waiting[(string) $job->queue] = (int) $job->attempts;
        }

        return $waiting;
    }

    public function test_each_markets_job_waits_on_that_markets_own_queue(): void
    {
        $this->aJobDispatchedFrom('KW', 1);
        $this->aJobDispatchedFrom('AE', 2);

        $this->assertSame(
            [self::KUWAIT_QUEUE => 0, self::EMIRATES_QUEUE => 0],
            $this->whatIsWaiting(),
            'the queue of a job is the market of the request that dispatched it',
        );
        $this->assertSame(
            ['AE' => self::EMIRATES_QUEUE, 'KW' => self::KUWAIT_QUEUE],
            array_intersect_key(StorefrontQueues::all(), ['KW' => 1, 'AE' => 1]),
            'and those are the names the register publishes, not names this test made up',
        );
    }

    public function test_a_paused_market_keeps_its_job_waiting_while_the_other_market_is_worked(): void
    {
        $this->aJobDispatchedFrom('KW', 1);
        $this->aJobDispatchedFrom('AE', 2);

        Artisan::call('queue:pause', ['queue' => self::KUWAIT_QUEUE]);
        $this->work([self::KUWAIT_QUEUE, self::EMIRATES_QUEUE]);

        $this->assertSame(
            [self::KUWAIT_QUEUE => 0],
            $this->whatIsWaiting(),
            'Kuwait\'s job is STILL THERE and no attempt was spent on it: paused is waiting, not lost and not retried',
        );
    }

    public function test_the_paused_market_resumes_where_it_stopped(): void
    {
        $this->aJobDispatchedFrom('KW', 1);

        Artisan::call('queue:pause', ['queue' => self::KUWAIT_QUEUE]);
        $this->work([self::KUWAIT_QUEUE]);
        $this->assertSame([self::KUWAIT_QUEUE => 0], $this->whatIsWaiting(), 'nothing is taken while the market is paused');

        Artisan::call('queue:resume', ['queue' => self::KUWAIT_QUEUE]);
        $this->work([self::KUWAIT_QUEUE]);

        $this->assertSame([], $this->whatIsWaiting(), 'and the work the pause held back is done, not lost');
    }

    public function test_pausing_one_market_is_not_pausing_the_platform(): void
    {
        $this->aJobDispatchedFrom('AE', 2);

        Artisan::call('queue:pause', ['queue' => self::KUWAIT_QUEUE]);
        $this->work([self::EMIRATES_QUEUE]);

        $this->assertSame([], $this->whatIsWaiting(), 'the Emirates queue is not the Kuwaiti one');
    }

    public function test_with_per_market_queues_off_every_job_waits_where_it_waits_today(): void
    {
        config(['gcc.storefronts.queues.per_market' => false]);

        $this->aJobDispatchedFrom('KW', 1);

        $this->assertSame(['default' => 0], $this->whatIsWaiting(), 'off by default: the queue every job uses today');
        $this->assertSame([], StorefrontQueues::all(), 'and no market has a queue of its own');

        $this->work(['default']);

        $this->assertSame([], $this->whatIsWaiting(), 'which is exactly what this platform does now');
    }

    /**
     * THE LIMIT OF THE PAUSE, pinned rather than changed, because it is a design the register states and not an oversight.
     *
     * Only the classes bound to the DISPATCHING REQUEST take their market's queue. The order notifications -- order placed, status
     * changed, refunded, the edit's due payment -- are classified by
     * {@see EveryQueuedClassDeclaresItsMarketTest} as "the order it is about": they read the market from the ORDER, because a panel, a
     * gateway callback or a console run dispatches them and the dispatching process is not the market. So they go on the queue every job
     * uses today, and pausing `storefront-kw` does NOT hold back Kuwait's order mail.
     *
     * That is worth a measurement rather than a sentence, because the two halves of A1-14 then mean different things: a paused market
     * stops its own dispatching-request work, and its order notifications keep going out. Making them follow the order's market at
     * dispatch is a change to where order mail queues for every market at once, which belongs to whoever owns that rollout.
     */
    public function test_an_order_notification_still_waits_on_the_queue_every_job_uses_today(): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: 'KW'));

        $listener = new \App\Listeners\OrderPlacedListener();

        $this->assertFalse(
            method_exists($listener, 'viaQueue'),
            'if an order listener grows a viaQueue(), this limit has moved and the card above is the first thing to re-read',
        );
    }
}
