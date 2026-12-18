<?php

namespace Tests\Unit\Ci;

use App\Services\Storefront\OrderStorefrontSnapshot;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A1-13's third and fourth surfaces, held to what was actually measured on 2026-12-17.
 *
 * The criterion "Fulfillment and Delivery Syria webhooks, the POS and the marketplace order materializer resolve their storefront from their account
 * or order" was re-measured in round 9 and its note then said two things this guard now keeps true, because both have moved:
 *
 *   (3) THE FULFILLMENT WEBHOOK IS BUILT. The note prescribed the work: "this surface's work belongs in `WebhookEventProcessor`'s apply path and is
 *       resolvable from the shipment's own order". That is exactly what `ProcessProviderEvent` -- the job the webhook queues, which calls the
 *       processor in `handle()` -- now does, by overriding `storefrontToServe()` with `MarketOfTheWork::ofFulfillmentEvent()`. The note was stale.
 *
 *   (4) THE COURIER WEBHOOK NEEDS NO BINDING, and that is a measurement rather than an omission. `DeliverySyriaWebhookController::updateStatus`
 *       binds no storefront, and binding one today would change nothing observable: of its three writes, neither table carries a market column, the
 *       order write goes through the query builder deliberately so that no model event fires, and the controller sends no notification and raises no
 *       event -- so there is nothing downstream that would read a bound context. A `StorefrontContext::serve()` wrapper there would be ceremony.
 *
 * The premises of (4) are what this guard holds, one test each. The day any of them stops being true -- a market column on either table, a
 * notification, a model event, a second writer -- the exemption is over and the order's own market has to be bound, the way `PaymentStorefront` and
 * `OrderNotificationContext` bind it. That is what a failure here means; it is not a licence to delete the assertion.
 *
 * What this does NOT claim: that A1-13 is closed. Its two remaining surfaces -- the marketplace materializer (I2-09.1) and the three point-of-sale
 * writers (I2-09.0) -- are owner decisions already recorded as such, and this guard says nothing about them.
 */
#[CoversNothing]
class TheCourierWebhooksMarketIsAMeasuredExemptionTest extends TestCase
{
    private const CONTROLLER = 'app/Http/Controllers/Api/DeliverySyriaWebhookController.php';

    private const FULFILLMENT_JOB = 'app/Jobs/Fulfillment/ProcessProviderEvent.php';

    /** The tables the courier webhook writes. A market column on either one ends the exemption. */
    private const TABLES_IT_WRITES = ['order_status_histories', 'delivery_syria_parcels'];

    /**
     * Of the two, the one a migration in this repository actually builds. `delivery_syria_parcels` is built by none, which
     * `docs/gcc/audits/2026-11-22-tables-guarded-but-not-migrated.md` records, so an empty scan for it is the expected answer and not a broken scan.
     */
    private const TABLES_A_MIGRATION_BUILDS = ['order_status_histories'];

    /** Where the code learns each of those tables' columns, which for the parcel ledger is the only place: no migration creates it. */
    private const MODELS_OF_THE_TABLES_IT_WRITES = [
        'order_status_histories' => 'app/Models/OrderStatusHistory.php',
        'delivery_syria_parcels' => 'app/Models/DeliverySyriaParcel.php',
    ];

    /** The ways this codebase binds a market for one operation. The controller uses none of them, on purpose. */
    private const WAYS_TO_BIND_A_MARKET = ['StorefrontContext', 'PaymentStorefront', 'OrderNotificationContext', 'MarketOfTheWork'];

    public function test_the_fulfillment_webhooks_work_is_built_in_the_job_that_applies_the_event(): void
    {
        $job = $this->source(self::FULFILLMENT_JOB);

        $this->assertStringContainsString(
            'MarketOfTheWork::ofFulfillmentEvent(eventId: $this->eventId)',
            $job,
            'surface (3) of A1-13: the job that applies a fulfillment event resolves the market from the event itself',
        );
        $this->assertStringContainsString(
            'protected function storefrontToServe(): ?string',
            $job,
            'and it does so through the seam A1-14 built for a job that derives its market from its own record',
        );
        $this->assertStringContainsString(
            '$processor->process($this->eventId)',
            $job,
            'this is the apply path the criterion named: the job calls WebhookEventProcessor, so the binding wraps the apply',
        );
    }

    /** Premise one: the controller binds nothing. Stated here so a reader finds the measurement rather than assuming an oversight. */
    public function test_the_courier_webhook_binds_no_market(): void
    {
        $controller = $this->source(self::CONTROLLER);

        foreach (self::WAYS_TO_BIND_A_MARKET as $binder) {
            $this->assertStringNotContainsString(
                $binder,
                $controller,
                "the courier webhook is recorded as binding no market; it now names {$binder}, so either the record or the code is wrong",
            );
        }
    }

    /** Premise two: nothing downstream of its writes could read a bound market, because it notifies nobody and raises nothing. */
    public function test_the_courier_webhook_sends_no_notification_and_raises_no_event(): void
    {
        $controller = $this->source(self::CONTROLLER);

        foreach (['Notification', '->notify(', 'event(', '::dispatch('] as $downstream) {
            $this->assertStringNotContainsString(
                $downstream,
                $controller,
                "the exemption rests on nothing downstream reading a market; `{$downstream}` has appeared, so the order's market has to be bound now",
            );
        }
    }

    /** Premise three: the order write stays a query-builder write, which is what keeps every model-event listener out of this path. */
    public function test_the_order_status_is_written_without_firing_a_model_event(): void
    {
        $this->assertStringContainsString(
            "Order::where('id', \$order->id)->update(['order_status' => \$target",
            $this->source(self::CONTROLLER),
            'the order write is deliberately a query-builder update: a save() here would fire the observers and the exemption would end',
        );
    }

    /**
     * Premise four: neither table it writes carries a market, so there is no column a bound context would fill.
     *
     * Read from the migrations that build or alter each table -- the block itself, brace-matched, because a migration file commonly touches several
     * tables and the whole file would answer for its neighbours. `delivery_syria_parcels` has no migration at all in this repository, so for that
     * one the model's own `$fillable` and `$casts` are what the code knows of its columns, and they are read too.
     */
    public function test_neither_table_the_courier_webhook_writes_carries_a_market_column(): void
    {
        foreach (self::TABLES_IT_WRITES as $table) {
            $declared = $this->whatTheMigrationsDeclareFor($table);

            if (in_array($table, self::TABLES_A_MIGRATION_BUILDS, true)) {
                $this->assertNotSame(
                    '',
                    $declared,
                    "no migration block was found for {$table}, so this scan is reading nothing and would pass whatever the schema said",
                );
            }

            $this->assertStringNotContainsString(
                OrderStorefrontSnapshot::COLUMN,
                $declared,
                "a migration now gives {$table} a " . OrderStorefrontSnapshot::COLUMN
                    . ' column; the courier webhook writes that table and binds no market, so the exemption is over and the order\'s market has to be bound',
            );
        }

        foreach (self::MODELS_OF_THE_TABLES_IT_WRITES as $table => $model) {
            $this->assertStringNotContainsString(
                OrderStorefrontSnapshot::COLUMN,
                $this->source($model),
                "{$model} now names " . OrderStorefrontSnapshot::COLUMN . ", so {$table} carries a market and the exemption is over",
            );
        }
    }

    /** And the record itself says so, in the criterion a reader reaches first. */
    public function test_the_criterion_records_the_exemption_and_names_this_guard(): void
    {
        $card = $this->source('docs/gcc/tracker/axis-a-six-country-base-and-customer-identity.md');

        $this->assertStringContainsString(
            'TheCourierWebhooksMarketIsAMeasuredExemptionTest',
            $card,
            'A1-13 has to name the guard that holds its surface-(3) and surface-(4) measurements, or the measurement is a claim in a commit message',
        );
        $this->assertStringContainsString(
            'ProcessProviderEvent',
            $card,
            'and it has to name the job that already does surface (3), so the stale prescription is not read as outstanding work',
        );
    }

    /** Every `Schema::create`/`Schema::table` block for one table across the migrations, each cut at its own closing brace. */
    private function whatTheMigrationsDeclareFor(string $table): string
    {
        $declared = '';
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(base_path('database/migrations'), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            foreach (["Schema::create('{$table}'", "Schema::table('{$table}'"] as $opening) {
                $at = 0;

                while (($at = strpos($contents, $opening, $at)) !== false) {
                    $declared .= $this->blockAt($contents, $at);
                    $at += strlen($opening);
                }
            }
        }

        return $declared;
    }

    /** The source from $at to the brace that closes the first `{` after it, so one table's declaration does not answer for its neighbour's. */
    private function blockAt(string $source, int $at): string
    {
        $open = strpos($source, '{', $at);

        if ($open === false) {
            return '';
        }

        $depth = 0;

        for ($position = $open; $position < strlen($source); $position++) {
            $depth += match ($source[$position]) {
                '{' => 1,
                '}' => -1,
                default => 0,
            };

            if ($depth === 0) {
                return substr($source, $at, $position - $at + 1);
            }
        }

        return substr($source, $at);
    }

    private function source(string $path): string
    {
        $full = base_path($path);
        $this->assertFileExists($full);

        return (string) file_get_contents($full);
    }
}
