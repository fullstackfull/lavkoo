<?php

namespace Tests\Feature\Storefront;

use App\Models\LegalEntity;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\OneInvoiceSeriesPerCompany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\TestCase;

/**
 * "The invoice is numbered PER ENTITY" (d:77), at the place it could stop being true: nothing stopped two companies being given one series key, and the next
 * number is worked out from the key alone, so the two would have been numbered in one sequence.
 *
 * Asked three ways, because each stands without the others: the command that writes the key refuses it, the readiness reports name two companies that share
 * one already, and the database holds a unique key wherever its rows allow one.
 */
class OneInvoiceSeriesPerCompanyTest extends TestCase
{
    use BuildsLegalEntityWorld;

    private const KEY_OF_THE_DATABASE = 'legal_entities_invoice_series_unique';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildLegalEntityWorld();
    }

    protected function tearDown(): void
    {
        $this->tearDownLegalEntityWorld();

        parent::tearDown();
    }

    /** @return array{0: int, 1: string} */
    private function execute(string $command, array $options = []): array
    {
        $exit = Artisan::call($command, $options);

        return [$exit, Artisan::output()];
    }

    /** @return array{0: int, 1: string} */
    private function giveTheSeries(string $series, string $country): array
    {
        return $this->execute('gcc:legal-entity:upsert', ['country' => $country, '--legal-name' => "Example {$country}", '--invoice-series' => $series]);
    }

    private function seriesOf(string $country): ?string
    {
        return LegalEntity::query()->where('country', $country)->value('invoice_series_key');
    }

    /** An order sold by the company of a country while its series was this one, as the order's own frozen copy says. */
    private function anOrderSoldUnder(string $series, string $country, int $orderId): void
    {
        $this->orderOf($orderId, $country);
        DB::table('orders')->where('id', $orderId)->update([
            'legal_entity_id' => 1, 'entity_snapshot' => json_encode(['country' => $country, 'invoice_series_key' => $series]),
        ]);
    }

    private function theMigration(): object
    {
        return require database_path('migrations/2027_03_01_100000_add_invoice_series_unique_key_to_legal_entities_table.php');
    }

    // ── the command that writes the key ─────────────────────────────────────────────────────────────────────────

    public function test_a_second_company_is_refused_the_series_of_the_first_and_nothing_is_written(): void
    {
        $this->giveTheSeries(series: 'INV-1', country: 'KW');

        // The second spelling is the same series to the engine that keeps the numbers, so it is refused as the same one.
        foreach (['INV-1', 'inv-1'] as $series) {
            [$exit, $output] = $this->giveTheSeries(series: $series, country: 'QA');

            $this->assertSame(1, $exit, $output);
            $this->assertStringContainsString("The invoice series {$series} belongs to the company of KW", $output);
        }

        $this->assertSame(['KW'], LegalEntity::query()->pluck('country')->all(), 'the refused company was not registered at all, not even without its series');
    }

    public function test_a_company_that_is_switched_off_keeps_its_series(): void
    {
        $this->registerEntity('KW', ['invoice_series_key' => 'INV-1', 'status' => false]);

        [$exit] = $this->giveTheSeries(series: 'INV-1', country: 'QA');

        $this->assertSame(1, $exit, 'the invoices it printed are in the series whether or not it still sells');
    }

    public function test_a_company_may_be_given_the_series_it_has_and_may_change_it(): void
    {
        $this->giveTheSeries(series: 'INV-1', country: 'KW');

        $this->assertSame(0, $this->giveTheSeries(series: 'INV-1', country: 'KW')[0], 'its own series is no other company\'s');
        $this->assertSame(0, $this->giveTheSeries(series: 'INV-KW', country: 'KW')[0]);
        $this->assertSame(0, $this->giveTheSeries(series: 'INV-1', country: 'QA')[0], 'a series that nobody sold under is free once its company gave it up');
        $this->assertSame(['INV-KW', 'INV-1'], [$this->seriesOf('KW'), $this->seriesOf('QA')]);
    }

    /** An order is numbered under the key it was stamped with, whenever its invoice is first printed: a key a company sold under is not free when it moves on. */
    public function test_a_series_that_a_company_has_sold_under_stays_its_own_after_it_changes(): void
    {
        $this->registerEntity('KW', ['invoice_series_key' => 'INV-KW']);
        $this->anOrderSoldUnder(series: 'INV-1', country: 'KW', orderId: 501);

        [$exit, $output] = $this->giveTheSeries(series: 'inv-1', country: 'QA');

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('belongs to the company of KW, which has it or has sold under it', $output);
        $this->assertSame(0, $this->giveTheSeries(series: 'INV-1', country: 'KW')[0], 'and its own company may take it back');
    }

    // ── the readiness reports ───────────────────────────────────────────────────────────────────────────────────

    public function test_the_list_names_the_companies_that_share_a_series_and_is_not_ready(): void
    {
        foreach (['AE' => 'INV-AE', 'KW' => 'INV-1', 'QA' => ' inv-1', 'BH' => null, 'OM' => null] as $country => $series) {
            $this->registerEntity($country, ['invoice_series_key' => $series]);
        }

        [$exit, $output] = $this->execute('gcc:legal-entity:list');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Not ready: the companies of KW, QA share the invoice series INV-1', $output);
        $this->assertStringNotContainsString('Nothing is missing', $output);
        $this->assertStringNotContainsString('has no active company', $output, 'every storefront that is on has one: the series is the only thing wrong');

        [, $json] = $this->execute('gcc:legal-entity:list', ['--json' => true]);
        $shared = json_decode($json, true)['shared_invoice_series'];
        $this->assertSame(['INV-1'], array_column($shared, 'series'), 'two companies with no series share nothing');
        $this->assertSame([['KW', 'QA']], array_column($shared, 'countries'));
    }

    /** Named before the switch is turned on, which is when it can still be put right: an order's copy of the key is never rewritten. */
    public function test_a_shared_series_is_named_while_legal_entities_are_off_and_does_not_fail_the_report(): void
    {
        config(['gcc.storefronts.legal_entities.enabled' => false]);
        $this->registerEntity('KW', ['invoice_series_key' => 'INV-1']);
        $this->registerEntity('QA', ['invoice_series_key' => 'INV-1']);

        [$exit, $output] = $this->execute('gcc:legal-entity:list');

        $this->assertSame(0, $exit, 'the report is informational while the switch is off, as it is for a missing company');
        $this->assertStringContainsString('the companies of KW, QA share the invoice series INV-1', $output);
    }

    public function test_the_state_of_a_storefront_names_the_company_that_shares_its_series(): void
    {
        $this->registerEntity('KW', ['invoice_series_key' => 'INV-1']);
        $this->registerEntity('QA', ['invoice_series_key' => 'INV-1']);
        $this->registerEntity('OM');

        [, $kuwait] = $this->execute('gcc:storefront:state', ['country' => 'KW']);
        [, $oman] = $this->execute('gcc:storefront:state', ['country' => 'OM']);

        $this->assertStringContainsString('advisory: its company shares its invoice series with the company of QA', $kuwait);
        $this->assertStringNotContainsString('invoice series', $oman);
    }

    public function test_the_reports_say_nothing_before_the_companies_table_exists(): void
    {
        Schema::drop('legal_entities');
        app(LegalEntityRegistry::class)->flush();

        $this->assertSame([], app(OneInvoiceSeriesPerCompany::class)->shared());
        $this->assertSame([], app(OneInvoiceSeriesPerCompany::class)->countriesSharingTheSeriesOf('KW'));
    }

    // ── the key of the database ─────────────────────────────────────────────────────────────────────────────────

    public function test_the_database_refuses_a_second_company_with_the_series_whoever_writes_it(): void
    {
        $this->registerEntity('BH', ['invoice_series_key' => null]);
        $this->registerEntity('OM', ['invoice_series_key' => null]);
        $this->registerEntity('KW', ['invoice_series_key' => 'INV-1']);
        $this->theMigration()->up();
        $this->theMigration()->up();

        $this->assertTrue(Schema::hasIndex('legal_entities', self::KEY_OF_THE_DATABASE), 'companies with no series are outside the key, so they do not stop it');

        try {
            $this->registerEntity('QA', ['invoice_series_key' => 'INV-1']);
            $this->fail('a writer that is not the command gave two companies one series');
        } catch (QueryException) {
            $this->assertNull($this->seriesOf('QA'));
        }

        $this->theMigration()->down();
        $this->theMigration()->down();

        $this->assertFalse(Schema::hasIndex('legal_entities', self::KEY_OF_THE_DATABASE));
        $this->assertSame('INV-1', $this->seriesOf('KW'), 'rolling the key back loses no row');
    }

    /** A migration that threw here would stop every migration behind it, and deciding which company keeps the series is not a migration's to do. */
    public function test_the_key_is_left_out_and_every_row_kept_where_two_companies_share_a_series_already(): void
    {
        $this->registerEntity('KW', ['invoice_series_key' => 'INV-1']);
        $this->registerEntity('QA', ['invoice_series_key' => 'INV-1']);

        $this->theMigration()->up();

        $this->assertFalse(Schema::hasIndex('legal_entities', self::KEY_OF_THE_DATABASE));
        $this->assertSame(['INV-1', 'INV-1'], [$this->seriesOf('KW'), $this->seriesOf('QA')]);
    }

    public function test_the_migration_does_nothing_before_the_companies_table_exists(): void
    {
        Schema::drop('legal_entities');

        $this->theMigration()->up();
        $this->theMigration()->down();

        $this->assertFalse(Schema::hasTable('legal_entities'));
    }
}
