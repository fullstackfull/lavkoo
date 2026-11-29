<?php

namespace Tests\Feature\Accounting;

use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\OdooPosting;
use App\Models\OperationalCostEntry;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Accounting\Odoo\OdooEntryAttribution;
use App\Services\Accounting\Odoo\OdooOutbox;
use App\Services\Accounting\Odoo\OdooPostingKey;
use App\Services\Accounting\Odoo\OdooPostingRun;
use App\Services\Accounting\Odoo\OdooPreflight;
use App\Services\SalesChannels\ChannelAccountService;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\ActivatesStorefront;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesOperationalCostData;
use Tests\TestCase;

/**
 * Whose books an Odoo entry belongs in, and the connection it goes through (H2-10, H2-11).
 *
 * There was ONE connection for the whole platform -- `where('channel', 'odoo')->orderBy('id')->first()`, written out in four controllers and
 * a command -- and nothing recording whose books it was. With one selling company that is right and is what every installation has. With a
 * company per country it is the fault this closes: a Kuwaiti cost settled by a Kuwaiti channel account would have been drafted into the Saudi
 * company's journal, under the Saudi company's reference series, and reconciled against a riyal figure. Each of those three is a test here.
 *
 * The Saudi platform is the first thing asserted in each group, because every one of these changes has to leave a one-company installation
 * answering byte for byte as it did.
 */
class OdooBooksPerCompanyTest extends TestCase
{
    use ActivatesStorefront;
    use BuildsLegalEntityWorld;
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;
    use CreatesOperationalCostData;

    private const MIGRATION = '2027_01_22_100100_add_legal_entity_to_odoo_posting_queue.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        $this->buildOdooSchema();
        Http::preventStrayRequests();
        Sleep::fake();
        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-11-16 09:00:00 UTC'));
        config(['odoo.enabled' => true, 'odoo.external_writes_enabled' => true, 'odoo.draft_creation_enabled' => true]);
        $this->mapOdooComponent(CostComponent::Shipping->value);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entities');
        parent::tearDown();
    }

    // ---- the connection a company's books go to ----------------------------------------------------------------

    public function test_one_connection_naming_no_company_is_what_every_caller_gets(): void
    {
        $connection = $this->odooConnection();

        $connections = app(OdooConnections::class);

        $this->assertSame($connection->id, $connections->forEntity(null)?->id);
        $this->assertSame($connection->id, $connections->forEntity(7)?->id, 'a company with no connection of its own keeps the platform-wide books');
        $this->assertNull($connections->entityOf($connection));
        $this->assertFalse($connections->areSeveral());
    }

    public function test_a_connection_records_the_company_whose_books_it_keeps_and_takes_that_companys_country(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $connection = $this->odooConnection();

        app(OdooConnections::class)->attributeTo($connection, $kuwait->id);

        $stored = $connection->fresh();
        $this->assertSame((int) $kuwait->id, $stored->legal_entity_id);
        $this->assertSame('KW', $stored->storefront_country, 'the market follows the company, not the other way round');
        $this->assertSame((int) $kuwait->id, (int) app(OdooConnections::class)->entityOf($stored)?->id);
    }

    public function test_one_company_keeps_one_set_of_books(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $first = $this->odooConnection();
        $second = $this->secondConnection();
        app(OdooConnections::class)->attributeTo($first, $kuwait->id);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already posts through the connection');
        app(OdooConnections::class)->attributeTo($second, $kuwait->id);
    }

    public function test_a_company_that_is_not_an_active_row_of_the_registry_is_refused(): void
    {
        $this->turnTheRegistryOn();
        $connection = $this->odooConnection();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not an active company');
        app(OdooConnections::class)->attributeTo($connection, 4242);
    }

    public function test_each_company_is_answered_its_own_connection_and_an_unattributed_one_the_platform_wide_books(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $kuwait = $this->registerEntity('KW');
        $platformWide = $this->odooConnection();
        $kuwaiti = $this->secondConnection();
        app(OdooConnections::class)->attributeTo($kuwaiti, $kuwait->id);

        $connections = app(OdooConnections::class);

        $this->assertSame($kuwaiti->id, $connections->forEntity($kuwait->id)?->id);
        $this->assertSame($platformWide->id, $connections->forEntity($saudi->id)?->id, 'a company with no connection of its own keeps the platform-wide books');
        $this->assertSame($platformWide->id, $connections->forEntity(null)?->id);
        $this->assertTrue($connections->areSeveral());
    }

    // ---- what a fact is attributed to ---------------------------------------------------------------------------

    public function test_a_cost_entry_is_attributed_to_the_company_of_the_account_that_produced_it(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $kuwait = $this->registerEntity('KW');
        $saudiAccount = $this->channelAccount(storefront: 'SA', sellerId: 'SA-SELLER', entityId: (int) $saudi->id);
        $kuwaitiAccount = $this->channelAccount(storefront: 'KW', sellerId: 'KW-SELLER', entityId: (int) $kuwait->id);

        $attribution = app(OdooEntryAttribution::class);

        $this->assertSame((int) $saudi->id, (int) $attribution->ofCostEntry($this->settledCost('10', $saudiAccount->id))?->id);
        $this->assertSame((int) $kuwait->id, (int) $attribution->ofCostEntry($this->settledCost('20', $kuwaitiAccount->id))?->id);
        $this->assertNull($attribution->ofCostEntry($this->settledCost('30', null)), 'a cost of the platform itself names no company');
    }

    public function test_while_legal_entities_are_off_nothing_is_attributed(): void
    {
        $this->runLegalEntityMigrations();
        $this->registerEntity('KW');
        $account = $this->channelAccount(storefront: 'KW', sellerId: 'KW-SELLER', entityId: null);

        $this->assertFalse(app(OdooEntryAttribution::class)->isRecorded());
        $this->assertNull(app(OdooEntryAttribution::class)->ofCostEntry($this->settledCost('10', $account->id)));
    }

    public function test_a_channel_order_and_a_statement_row_are_attributed_through_the_same_account(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $account = $this->channelAccount(storefront: 'KW', sellerId: 'KW-SELLER', entityId: (int) $kuwait->id);
        // A channel order and a statement row both name an account and nothing else about a company, so the attribution is the account's
        // and no table gains a second record of it -- which is the point: two records of one fact can disagree.
        DB::table('external_order_mappings')->insert(['id' => 601, 'account_id' => $account->id, 'sales_channel' => 'trendyol', 'external_order_id' => 'KW-1', 'status' => 'new']);
        $statementRow = $this->settledCost('5.500', $account->id);

        $attribution = app(OdooEntryAttribution::class);
        $channelOrder = DB::table('external_order_mappings')->where('id', 601)->value('account_id');

        $this->assertSame((int) $kuwait->id, (int) $attribution->ofAccount($channelOrder)?->id);
        $this->assertSame((int) $kuwait->id, (int) $attribution->ofCostEntry($statementRow)?->id);
        $this->assertNull($attribution->ofAccount(null), 'a row of the platform itself names no company');
    }

    public function test_the_attribution_is_read_for_the_account_and_not_for_the_employee_asking(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $account = $this->channelAccount(storefront: 'KW', sellerId: 'KW-SELLER', entityId: (int) $kuwait->id);
        config(['gcc.staff.country_scope.enabled' => true]);
        // `SalesChannelAccount` carries a staff country scope, so an account outside a restricted employee's markets reads as nothing
        // through the model -- and the attribution would silently become "no company" on exactly the screens where somebody is looking
        // at another market's figures.
        request()->attributes->set('staff_countries', ['SA']);

        $this->assertSame((int) $kuwait->id, (int) app(OdooEntryAttribution::class)->ofCostEntry($this->settledCost('10', $account->id))?->id);
    }

    // ---- the queue row, and the reference it carries ------------------------------------------------------------

    public function test_a_queued_entry_freezes_the_company_and_names_it_in_the_reference(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $account = $this->channelAccount(storefront: 'KW', sellerId: 'KW-SELLER', entityId: (int) $kuwait->id);
        $this->odooConnection();
        $entry = $this->settledCost('12.345', $account->id);

        $row = app(OdooOutbox::class)->enqueue($entry, self::ODOO_COMPANY);

        $this->assertSame((int) $kuwait->id, $row->fresh()->legal_entity_id);
        $this->assertSame('PKSA-COST-INV-KW-' . $entry->id . '-' . $this->versionIn($row), $row->odoo_ref);
    }

    public function test_an_entry_of_no_company_keeps_the_reference_it_has_always_had(): void
    {
        $this->odooConnection();
        $entry = $this->settledCost('10', null);

        $row = app(OdooOutbox::class)->enqueue($entry, self::ODOO_COMPANY);

        $this->assertSame('PKSA-COST-' . $entry->id . '-' . $this->versionIn($row), $row->odoo_ref, 'nothing already in anybody books changes name');
        $this->assertNull($row->fresh()->legal_entity_id);
    }

    public function test_the_company_changes_the_reference_and_never_the_version(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $entry = $this->settledCost('10', null);

        $withoutCompany = OdooPostingKey::forCostEntry($entry);
        $withCompany = OdooPostingKey::forCostEntry($entry, $kuwait);

        $this->assertSame($withoutCompany->sourceVersion, $withCompany->sourceVersion, 'a fact later attributed to a company is the SAME fact');
        $this->assertNotSame($withoutCompany->reference, $withCompany->reference);
        $this->assertStringStartsWith(OdooPostingKey::PREFIX, $withCompany->reference);
    }

    // ---- an entry of one company never reaches another company's books -----------------------------------------

    public function test_a_queued_entry_of_one_company_is_never_posted_through_another_companys_connection(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $kuwait = $this->registerEntity('KW');
        $saudiConnection = $this->odooConnection();
        app(OdooConnections::class)->attributeTo($saudiConnection, $saudi->id);
        $kuwaitiAccount = $this->channelAccount(storefront: 'KW', sellerId: 'KW-SELLER', entityId: (int) $kuwait->id);
        $row = app(OdooOutbox::class)->enqueue($this->settledCost('10', $kuwaitiAccount->id), self::ODOO_COMPANY);

        $stats = app(OdooPostingRun::class)->drain($saudiConnection->fresh(), $this->preflight(), limit: 10);

        $this->assertSame(0, $stats['posted'], 'nothing was drafted');
        $this->assertSame(0, $stats['claimed'], "the Saudi run does not even claim Kuwait's rows");
        $this->assertSame(OdooPosting::PENDING, $row->fresh()->state, 'the row waits for the run that keeps its own books');
        $this->assertSame(0, (int) $row->fresh()->attempts, 'and no attempt is counted against it');
        Http::assertNothingSent();
    }

    /**
     * **The guard inside `work()` cannot be reached through `drain()`, and that is recorded here rather than left to be discovered.**
     *
     * `claim()` narrows to the connection's own company, so a row of another company is never returned to be worked -- which is the test
     * above, and is the rule that actually keeps two companies' books apart. The guard in `work()` is the thing that makes the claim's
     * correctness not load-bearing: a caller that resolves a connection some other way, or a row whose attribution changed under a
     * long-running batch, is refused before anything is sent and before Odoo is even ASKED about the reference -- a lagging or empty
     * answer from the wrong instance is worse than no answer.
     *
     * Narrowing in `claim()` is deliberate and is why this is a reflection call: without it, a two-company platform's runs would claim
     * each other's rows and write `another_companys_books` into their `failure_code` on every pass, which is noise in the one column an
     * operator reads to find a real problem. So the guard is asked directly, and what it answers is asserted in all four combinations.
     */
    public function test_a_connection_keeps_only_the_books_of_its_own_company(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $kuwait = $this->registerEntity('KW');
        $saudiConnection = $this->odooConnection();
        app(OdooConnections::class)->attributeTo($saudiConnection, $saudi->id);
        $platformWide = $this->secondConnection();
        $row = app(OdooOutbox::class)->enqueue($this->settledCost('10', null), self::ODOO_COMPANY);

        $keepsTheBooks = function (OdooPosting $queued, SalesChannelAccount $connection): bool {
            $method = new \ReflectionMethod(OdooPostingRun::class, 'keepsTheBooksFor');

            return (bool) $method->invoke(app(OdooPostingRun::class), $queued, $connection);
        };

        $this->assertTrue($keepsTheBooks($row, $platformWide), 'a row of no company belongs in the platform-wide books');
        $this->assertFalse($keepsTheBooks($row, $saudiConnection->fresh()), "and never in a named company's");

        $row->forceFill(['legal_entity_id' => (int) $kuwait->id])->save();

        $this->assertFalse($keepsTheBooks($row->fresh(), $saudiConnection->fresh()), 'a Kuwaiti entry never reaches the Saudi company');
        $this->assertFalse($keepsTheBooks($row->fresh(), $platformWide), 'nor the platform-wide books');

        app(OdooConnections::class)->attributeTo($platformWide, $kuwait->id);

        $this->assertTrue($keepsTheBooks($row->fresh(), $platformWide->fresh()), 'only the connection that keeps its own company books');
    }

    public function test_before_the_queue_records_a_company_an_attributed_connection_posts_as_it_always_did(): void
    {
        $this->turnTheRegistryOn();
        $saudi = $this->registerEntity('SA');
        $connection = $this->odooConnection();
        app(OdooConnections::class)->attributeTo($connection, $saudi->id);
        $row = app(OdooOutbox::class)->enqueue($this->settledCost('10', null), self::ODOO_COMPANY);
        // An installation that has attributed its connection and not yet run the queue migration: there is no fact to disagree with, and
        // refusing every row would be a worse answer than the one it had before any of this existed.
        (require database_path('migrations/' . self::MIGRATION))->down();

        $method = new \ReflectionMethod(OdooPostingRun::class, 'keepsTheBooksFor');
        $keeps = (bool) $method->invoke(app(OdooPostingRun::class), $row, $connection->fresh());

        (require database_path('migrations/' . self::MIGRATION))->up();

        $this->assertTrue($keeps);
    }

    // ---- the money the books are kept in (H2-11) ---------------------------------------------------------------

    public function test_the_platform_wide_books_are_reconciled_in_the_configured_currency_exactly_as_before(): void
    {
        $connection = $this->odooConnection();

        $this->assertSame('SAR', app(OdooConnections::class)->currencyOf($connection));
    }

    public function test_a_companys_books_are_reconciled_in_that_companys_own_money_and_not_a_global_sar(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $bahrain = $this->registerEntity('BH');
        $kuwaiti = $this->odooConnection();
        $bahraini = $this->secondConnection();
        app(OdooConnections::class)->attributeTo($kuwaiti, $kuwait->id);
        app(OdooConnections::class)->attributeTo($bahraini, $bahrain->id);

        $connections = app(OdooConnections::class);

        $this->assertSame('KWD', $connections->currencyOf($kuwaiti->fresh()));
        $this->assertSame('BHD', $connections->currencyOf($bahraini->fresh()));
    }

    public function test_the_reconcile_command_reads_the_companys_currency_and_still_takes_one_given_by_hand(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $connection = $this->odooConnection();
        app(OdooConnections::class)->attributeTo($connection, $kuwait->id);

        $this->artisan('odoo:reconcile', ['--entity' => $kuwait->id, '--component' => [CostComponent::Shipping->value]])->assertSuccessful();

        $this->assertSame('KWD', (string) \DB::table('odoo_reconciliations')->orderByDesc('id')->value('currency'));

        $this->artisan('odoo:reconcile', ['--entity' => $kuwait->id, '--currency' => 'SAR', '--component' => [CostComponent::Shipping->value]])->assertSuccessful();

        $this->assertSame('SAR', (string) \DB::table('odoo_reconciliations')->orderByDesc('id')->value('currency'));
    }

    public function test_several_connections_coexist_each_with_its_own_switches_approvals_and_credentials(): void
    {
        $this->turnTheRegistryOn();
        $kuwait = $this->registerEntity('KW');
        $bahrain = $this->registerEntity('BH');
        $kuwaiti = $this->odooConnection();
        $bahraini = $this->secondConnection();
        app(OdooConnections::class)->attributeTo($kuwaiti, $kuwait->id);
        app(OdooConnections::class)->attributeTo($bahraini, $bahrain->id);
        app(ChannelCredentialStore::class)->save($bahraini, ['api_key' => 'key-bh-only']);

        // The switches, the approvals and the credentials are the ACCOUNT's columns, so each set of books has its own already; what was
        // missing was any way to tell which company a connection was for. Switching one off leaves the other exactly as it was.
        app(ChannelAccountService::class)->setEnabled($bahraini, false, 1);

        $this->assertTrue((bool) $kuwaiti->fresh()->enabled, 'the Kuwaiti books are untouched');
        $this->assertFalse((bool) $bahraini->fresh()->enabled);
        $this->assertNotSame([], (array) $kuwaiti->fresh()->capability_approvals);
        $this->assertSame([], (array) $bahraini->fresh()->capability_approvals, 'an approval given for one company is not an approval for another');
        $this->assertSame('key-abc', app(ChannelCredentialStore::class)->get($kuwaiti->fresh())->secret('api_key'));
        $this->assertSame('key-bh-only', app(ChannelCredentialStore::class)->get($bahraini->fresh())->secret('api_key'));
    }

    // ---- the application queues and drains by itself (H2-04) ---------------------------------------------------

    public function test_with_the_queueing_switch_off_nothing_is_queued_and_nothing_is_drained(): void
    {
        $this->odooConnection();
        $this->settledCost('10', null);
        config(['odoo.auto_enqueue_enabled' => false]);

        $this->artisan('odoo:enqueue')->expectsOutputToContain('switched off')->assertSuccessful();
        $this->artisan('odoo:drain')->expectsOutputToContain('switched off')->assertSuccessful();

        $this->assertSame(0, OdooPosting::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_settled_cost_is_queued_by_the_application_itself(): void
    {
        $this->connectionKeepingCompany(self::ODOO_COMPANY);
        config(['odoo.auto_enqueue_enabled' => true]);
        $settled = $this->settledCost('10', null);

        $this->artisan('odoo:enqueue')->expectsOutputToContain('1 settled cost(s) queued')->assertSuccessful();

        $row = OdooPosting::query()->sole();
        $this->assertSame((int) $settled->id, (int) $row->source_id);
        $this->assertSame(OdooPosting::PENDING, $row->state);
        $this->assertSame(self::ODOO_COMPANY, (int) $row->odoo_company_id, "the Odoo company of the connection that keeps this cost's books");
        // Queueing is a row in our own table. Whether anything reaches Odoo is the drain's business and its own switches'.
        Http::assertNothingSent();
    }

    public function test_a_second_pass_queues_nothing_again_and_a_corrected_figure_is_a_new_row(): void
    {
        $this->odooConnection();
        config(['odoo.auto_enqueue_enabled' => true]);
        $settled = $this->settledCost('10', null);
        $this->artisan('odoo:enqueue')->assertSuccessful();

        $this->artisan('odoo:enqueue')->expectsOutputToContain('0 settled cost(s) queued; 1 were already in the queue')->assertSuccessful();
        $this->assertSame(1, OdooPosting::query()->count());

        // A corrected figure is a NEW version, and the accounting policy's answer to one is another entry rather than an edit.
        $settled->forceFill(['amount' => '11.000'])->save();
        $this->artisan('odoo:enqueue')->expectsOutputToContain('1 settled cost(s) queued')->assertSuccessful();

        $this->assertSame(2, OdooPosting::query()->count());
        $this->assertCount(2, OdooPosting::query()->pluck('source_version')->unique());
    }

    public function test_an_estimate_is_never_queued(): void
    {
        $this->odooConnection();
        config(['odoo.auto_enqueue_enabled' => true]);
        $this->recordCost(CostState::Estimated, '10', CostComponent::Shipping, '2026-11-10');

        $this->artisan('odoo:enqueue')->expectsOutputToContain('0 settled cost(s) queued')->assertSuccessful();

        $this->assertSame(0, OdooPosting::query()->count());
    }

    public function test_each_companys_cost_is_queued_into_its_own_books(): void
    {
        $this->turnTheRegistryOn();
        config(['odoo.auto_enqueue_enabled' => true]);
        $kuwait = $this->registerEntity('KW');
        $platformWide = $this->connectionKeepingCompany(self::ODOO_COMPANY);
        $kuwaiti = $this->secondConnection();
        $kuwaiti->forceFill(['settings' => ['base_url' => 'https://books-kw.example.test', 'company_id' => 77]])->save();
        app(OdooConnections::class)->attributeTo($kuwaiti, $kuwait->id);
        $account = $this->channelAccount(storefront: 'KW', sellerId: 'KW-SELLER', entityId: (int) $kuwait->id);
        $kuwaitiCost = $this->settledCost('5.500', $account->id);
        $platformCost = $this->settledCost('10', null);

        $this->artisan('odoo:enqueue')->assertSuccessful();

        $forKuwait = OdooPosting::query()->where('source_id', $kuwaitiCost->id)->sole();
        $forThePlatform = OdooPosting::query()->where('source_id', $platformCost->id)->sole();
        $this->assertSame((int) $kuwait->id, (int) $forKuwait->legal_entity_id);
        $this->assertSame(77, (int) $forKuwait->odoo_company_id, "the Kuwaiti instance's own company id, not the platform-wide connection's");
        $this->assertNull($forThePlatform->legal_entity_id);
        $this->assertSame(self::ODOO_COMPANY, (int) $forThePlatform->odoo_company_id);
        $this->assertNotNull($platformWide->fresh());
    }

    public function test_the_drain_walks_every_companys_books_and_one_refusal_does_not_stop_the_rest(): void
    {
        $this->turnTheRegistryOn();
        config(['odoo.auto_enqueue_enabled' => true]);
        $kuwait = $this->registerEntity('KW');
        $platformWide = $this->connectionKeepingCompany(self::ODOO_COMPANY);
        // A second set of books with no credentials, so its preflight is refused before anything leaves: the first must still be worked,
        // which is the property a schedule depends on -- one company's instance being unreachable must not stop the others' queues.
        $kuwaiti = $this->secondConnection();
        app(OdooConnections::class)->attributeTo($kuwaiti, $kuwait->id);
        // The first instance answers, incompletely, so its line says why rather than sending a draft.
        Http::fake([self::ODOO_COMMON => Http::response($this->odooXml(['server_version' => '18.0'])), '*' => Http::response($this->odooXml([]))]);

        $this->artisan('odoo:drain')
            ->expectsOutputToContain($platformWide->name . ' #' . $platformWide->id)
            ->expectsOutputToContain($kuwaiti->name . ' #' . $kuwaiti->id)
            ->assertSuccessful();
    }

    /**
     * That the three are SCHEDULED is pinned by `EveryScheduledTaskDeclaresItsMarketTest`, which is a stronger guard than a string
     * check here: it reads `ScheduleDefinition` the way the monitoring page does, pins the number of entries a default install
     * registers, and FAILS until each new entry says where its market comes from -- so none of the three can be added, renamed or
     * dropped without that register agreeing. Nothing is duplicated here.
     */
    // ---- the schema ---------------------------------------------------------------------------------------------

    public function test_the_migration_adds_the_column_runs_twice_and_refuses_to_forget_a_company(): void
    {
        $this->assertTrue(Schema::hasColumn('odoo_posting_queue', 'legal_entity_id'));

        (require database_path('migrations/' . self::MIGRATION))->up();
        $this->assertTrue(Schema::hasColumn('odoo_posting_queue', 'legal_entity_id'), 'a second run changes nothing');

        $this->odooConnection();
        $row = app(OdooOutbox::class)->enqueue($this->settledCost('10', null), self::ODOO_COMPANY);
        $row->forceFill(['legal_entity_id' => 9])->save();

        try {
            (require database_path('migrations/' . self::MIGRATION))->down();
            $this->fail('the rollback should have been refused');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('name the company whose books they belong in', $refusal->getMessage());
        }

        $row->forceFill(['legal_entity_id' => null])->save();
        (require database_path('migrations/' . self::MIGRATION))->down();
        $this->assertFalse(Schema::hasColumn('odoo_posting_queue', 'legal_entity_id'));
        (require database_path('migrations/' . self::MIGRATION))->up();
    }

    // ---- helpers ------------------------------------------------------------------------------------------------

    /** The accounting connection with an Odoo company id on it, which is what a cost is stamped with. `BuildsOdooWorld` leaves it unset. */
    private function connectionKeepingCompany(int $companyId): SalesChannelAccount
    {
        $connection = $this->odooConnection();
        $connection->forceFill(['settings' => array_replace((array) $connection->settings, ['company_id' => $companyId])])->save();

        return $connection->fresh();
    }

    private function turnTheRegistryOn(): void
    {
        $this->runLegalEntityMigrations();
        $this->activateStorefrontFor('AE', 'KW', 'QA', 'BH', 'OM');
        $this->turnLegalEntitiesOn();
    }

    private function settledCost(string $amount, int|string|null $accountId): OperationalCostEntry
    {
        return $this->recordCost(CostState::Actual, $amount, CostComponent::Shipping, '2026-11-10', ['accountId' => $accountId]);
    }

    private function channelAccount(string $storefront, string $sellerId, ?int $entityId): SalesChannelAccount
    {
        return app(ChannelAccountService::class)->create(
            array_filter([
                'channel' => 'trendyol',
                'name' => 'Trendyol ' . $storefront,
                'external_account_id' => $sellerId,
                'settings' => ['storefront_code' => $storefront, 'integration_name' => 'PharmacyHub'],
                'legal_entity_id' => $entityId,
            ], static fn (mixed $value): bool => $value !== null),
            ['api_key' => 'key-abc-123', 'api_secret' => 'secret-xyz-789'],
            adminId: 1,
        );
    }

    /** A second set of books, saved exactly as the screen saves one. */
    private function secondConnection(): SalesChannelAccount
    {
        return SalesChannelAccount::create([
            'channel' => 'odoo',
            'name' => 'Odoo accounting, the second company',
            'accounting_destination' => 'odoo',
            'enabled' => false,
            'write_enabled' => false,
            'dry_run' => true,
            'capabilities' => ['connection_test', 'financial_reconciliation'],
            'settings' => ['base_url' => 'https://books-two.example.test', 'database' => 'books-two'],
        ]);
    }

    private function preflight(): OdooPreflight
    {
        return $this->odooPreflight();
    }

    /**
     * One row worked through a connection that was never asked whether it keeps its books: the claim is done by hand so the guard inside
     * the run is what answers, which is the whole point of its being there as well as in the claim.
     *
     * @return array<string, mixed>
     */
    private function drainWithoutNarrowing(SalesChannelAccount $connection, OdooPosting $row): array
    {
        $row->forceFill(['claimed_at' => now(), 'claimed_by' => 'by-hand'])->save();

        return app(OdooPostingRun::class)->drain($connection, $this->preflight(), limit: 10);
    }

    private function versionIn(OdooPosting $row): string
    {
        return (string) $row->source_version;
    }
}
