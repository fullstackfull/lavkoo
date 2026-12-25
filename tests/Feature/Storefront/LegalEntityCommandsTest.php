<?php

namespace Tests\Feature\Storefront;

use App\Models\LegalEntity;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\NumbersInvoicesPerCompany;
use Tests\TestCase;

/**
 * The two commands that fill and read the registry of selling companies: `gcc:legal-entity:upsert` writes it and `gcc:legal-entity:list` reports it,
 * with an exit code that says whether a storefront that is switched on lacks its company.
 */
class LegalEntityCommandsTest extends TestCase
{
    use BuildsLegalEntityWorld;
    use NumbersInvoicesPerCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildLegalEntityWorld();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entity_invoice_numbers');
        $this->tearDownLegalEntityWorld();

        parent::tearDown();
    }

    /** @return array{0: int, 1: string} */
    private function execute(string $command, array $options = []): array
    {
        $exit = Artisan::call($command, $options);

        return [$exit, Artisan::output()];
    }

    // ── upsert ──────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_a_company_is_registered_with_the_facts_it_is_given_and_nothing_else(): void
    {
        [$exit, $output] = $this->execute('gcc:legal-entity:upsert', [
            'country' => 'kw',
            '--legal-name' => 'Example Kuwait W.L.L.',
            '--tax-number' => 'TAX-123',
            '--registration-number' => 'CR-9',
            '--invoice-series' => 'KW-2026',
        ]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Registered KW: Example Kuwait W.L.L. (active).', $output);
        $entity = LegalEntity::where('country', 'KW')->firstOrFail();
        $this->assertSame(['TAX-123', 'CR-9', 'KW-2026', null, null], [$entity->tax_registration_number, $entity->commercial_registration_number, $entity->invoice_series_key, $entity->trade_name, $entity->address]);
        $this->assertTrue($entity->status);
    }

    public function test_a_second_run_changes_only_what_is_given_and_an_empty_value_clears_an_optional_field(): void
    {
        $this->execute('gcc:legal-entity:upsert', ['country' => 'QA', '--legal-name' => 'Example Qatar', '--tax-number' => 'T1', '--trade-name' => 'Qatar Shop']);

        [$exit, $output] = $this->execute('gcc:legal-entity:upsert', ['country' => 'QA', '--tax-number' => 'T2', '--trade-name' => '']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Updated QA: Example Qatar (active).', $output);
        $entity = LegalEntity::where('country', 'QA')->firstOrFail();
        $this->assertSame(['Example Qatar', 'T2', null], [$entity->legal_name, $entity->tax_registration_number, $entity->trade_name]);
        $this->assertSame(1, LegalEntity::count(), 'one company for a country');
    }

    public function test_a_company_is_deactivated_and_activated_without_losing_its_facts(): void
    {
        $this->execute('gcc:legal-entity:upsert', ['country' => 'BH', '--legal-name' => 'Example Bahrain']);

        [, $off] = $this->execute('gcc:legal-entity:upsert', ['country' => 'BH', '--deactivate' => true]);
        $this->assertStringContainsString('(inactive)', $off);
        $this->assertFalse(LegalEntity::where('country', 'BH')->firstOrFail()->status);

        [, $on] = $this->execute('gcc:legal-entity:upsert', ['country' => 'BH', '--activate' => true]);
        $this->assertStringContainsString('(active)', $on);
        $this->assertSame('Example Bahrain', LegalEntity::where('country', 'BH')->firstOrFail()->legal_name);
    }

    public function test_the_registry_the_commands_write_is_the_one_the_application_reads(): void
    {
        $this->execute('gcc:legal-entity:upsert', ['country' => 'OM', '--legal-name' => 'Example Oman']);

        $this->assertSame('Example Oman', app(\App\Services\Storefront\LegalEntityRegistry::class)->forCountry('OM')?->legal_name);

        $this->execute('gcc:legal-entity:upsert', ['country' => 'OM', '--deactivate' => true]);

        $this->assertNull(app(\App\Services\Storefront\LegalEntityRegistry::class)->forCountry('OM'), 'the registry is flushed by the write');
    }

    public function test_the_command_refuses_what_it_cannot_do_and_writes_nothing(): void
    {
        $cases = [
            [['country' => 'XX', '--legal-name' => 'Nobody'], 'XX is not one of the configured storefront countries'],
            [['country' => 'KW'], 'KW has no company yet: --legal-name is required.'],
            [['country' => 'KW', '--legal-name' => '   '], '--legal-name cannot be empty.'],
            [['country' => 'KW', '--legal-name' => str_repeat('a', 192)], '--legal-name is longer than 191 characters.'],
            [['country' => 'KW', '--legal-name' => 'X', '--tax-number' => str_repeat('1', 65)], '--tax-number is longer than 64 characters.'],
            [['country' => 'KW', '--legal-name' => 'X', '--invoice-series' => 'bad series!'], '--invoice-series takes letters, digits and dashes only.'],
            [['country' => 'KW', '--legal-name' => 'X', '--activate' => true, '--deactivate' => true], '--activate and --deactivate cannot be given together.'],
        ];

        foreach ($cases as [$arguments, $message]) {
            [$exit, $output] = $this->execute('gcc:legal-entity:upsert', $arguments);

            $this->assertSame(1, $exit, $message);
            $this->assertStringContainsString($message, $output);
        }

        $this->assertSame(0, LegalEntity::count());
    }

    // ── the day a company's own invoice numbers begin ───────────────────────────────────

    public function test_a_company_starts_its_own_invoice_numbers_on_a_day_and_stops_them_again(): void
    {
        $this->invoiceNumbersAreSwitchedOn();

        [$exit, $output] = $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--legal-name' => 'Example Kuwait', '--invoice-series' => 'KW01', '--invoices-from' => '2027-01-31']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Orders placed from 2027-01-31 take an invoice number of its own series, the first of which reads KW01-000001.', $output);
        $this->assertStringContainsString('its own invoice numbers from 2027-01-31', $this->execute('gcc:legal-entity:list')[1]);
        $this->assertSame('2027-01-31', $this->reportOf('KW')['invoices_numbered_from']);

        $this->assertStringContainsString('reads KW/2027/0001.', $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--invoice-format' => '{country}/{year}/{number:4}'])[1]);
        $this->assertStringContainsString('reads KW01-000001.', $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--invoice-format' => ''])[1], 'an empty shape is the platform\'s again');

        [$exit, $output] = $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--invoices-from' => '']);

        $this->assertSame(0, $exit);
        $this->assertStringNotContainsString('take an invoice number', $output);
        $this->assertNull($this->reportOf('KW')['invoices_numbered_from']);
    }

    /** What was sold before the day keeps the invoice its customer holds, so the day is one that nothing was sold on or after. */
    public function test_the_day_is_after_everything_the_company_sold(): void
    {
        $this->invoiceNumbersAreSwitchedOn();
        $company = $this->registerEntity('KW', ['invoice_series_key' => 'KW01']);
        $another = $this->registerEntity('QA', ['invoice_series_key' => 'QA01']);
        $this->anOrderIsPlaced(company: $company, at: '2027-02-01 23:30:00');
        $this->anOrderIsPlaced(company: $another, at: '2027-06-01 10:00:00');

        [$exit, $output] = $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--invoices-from' => '2027-02-01']);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Orders of KW were placed since 2027-02-01, and their customers hold invoices without a number. Choose a later day.', $output);
        $this->assertNull($company->fresh()->invoices_numbered_from);

        $this->assertSame(0, $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--invoices-from' => '2027-02-02'])[0], 'and what another company sold since is no matter');

        $this->anOrderIsPlaced(company: $company, at: '2027-02-03 10:00:00');
        $this->assertSame(0, $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--address' => 'Block 4', '--invoices-from' => '2027-02-02'])[0], 'a company that sells is still described');
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> what is asked of a company that has a series, and why it is refused */
    public static function numbersThatCannotBegin(): array
    {
        return [
            'on no day' => [['--invoices-from' => '2027-02-30'], '--invoices-from takes a day written as 2027-01-31.'],
            'on a day in words' => [['--invoices-from' => 'tomorrow'], '--invoices-from takes a day written as 2027-01-31.'],
            'with no series' => [['--invoices-from' => '2027-01-31', '--invoice-series' => ''], 'KW has no invoice series: give it one with --invoice-series.'],
            'in a shape without the number' => [['--invoices-from' => '2027-01-31', '--invoice-format' => 'INV-{year}'], 'has to hold {number}'],
            'in a shape no paper has room for' => [['--invoices-from' => '2027-01-31', '--invoice-format' => '{number:80}'], 'prints 64 characters at most'],
        ];
    }

    #[DataProvider('numbersThatCannotBegin')]
    public function test_numbers_that_cannot_begin_are_refused_and_nothing_is_written(array $asked, string $refusal): void
    {
        $this->invoiceNumbersAreSwitchedOn();
        $company = $this->registerEntity('KW', ['invoice_series_key' => 'KW01'])->fresh();

        [$exit, $output] = $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--legal-name' => 'Another name'] + $asked);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString($refusal, $output);
        $this->assertSame($company->getAttributes(), $company->fresh()->getAttributes());
    }

    /** With the numbers off, what is sold from that day until they are on would be handed an invoice without one, and be numbered behind its customer's back. */
    public function test_no_company_names_a_day_while_invoice_numbers_are_switched_off(): void
    {
        $this->invoiceNumbersAreSwitchedOn();
        config(['gcc.invoice.series.enabled' => false]);
        $company = $this->registerEntity('KW', ['invoice_series_key' => 'KW01']);

        [$exit, $output] = $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--invoices-from' => '2027-01-31']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Set GCC_INVOICE_SERIES_ENABLED first', $output);
        $this->assertNull($company->fresh()->invoices_numbered_from);
    }

    private function invoiceNumbersAreSwitchedOn(): void
    {
        $this->runTheMigrationsOfInvoiceNumbers();
        config(['gcc.invoice.series.enabled' => true]);
    }

    private function anOrderIsPlaced(LegalEntity $company, string $at): void
    {
        DB::table('orders')->insert([
            'id' => (int) DB::table('orders')->max('id') + 1,
            'legal_entity_id' => $company->id,
            'storefront_country' => $company->country,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /** @return array<string, mixed> the line of one country in the list, as the machines read it */
    private function reportOf(string $country): array
    {
        return array_column(json_decode($this->execute('gcc:legal-entity:list', ['--json' => true])[1], true)['entities'], null, 'country')[$country];
    }

    public function test_the_command_says_to_run_the_migrations_when_the_table_is_missing(): void
    {
        Schema::drop('legal_entities');
        app(\App\Services\Storefront\LegalEntityRegistry::class)->flush();

        [$exit, $output] = $this->execute('gcc:legal-entity:upsert', ['country' => 'KW', '--legal-name' => 'X']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('run the migrations first', $output);
    }

    // ── list ────────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_the_list_names_every_country_and_exits_1_while_a_storefront_that_is_on_has_no_company(): void
    {
        $this->registerEntity('KW');

        [$exit, $output] = $this->execute('gcc:legal-entity:list');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Legal entities: on', $output);
        $this->assertStringContainsString('KW   storefront on', $output);
        $this->assertStringContainsString('Lavkoo KW Trading Co. (tax TAX-KW-001)', $output);
        $this->assertStringContainsString('Not ready: a storefront that is switched on has no active company', $output);
    }

    public function test_the_list_exits_0_when_every_storefront_that_is_on_has_its_company_and_the_default_one_may_have_none(): void
    {
        foreach (['AE', 'KW', 'QA', 'BH', 'OM'] as $country) {
            $this->registerEntity($country);
        }

        [$exit, $output] = $this->execute('gcc:legal-entity:list');

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('Nothing is missing for a storefront that is switched on.', $output);
        $this->assertStringContainsString('SA   storefront on missing', $output);
    }

    public function test_the_list_is_informational_while_the_switch_is_off(): void
    {
        config(['gcc.storefronts.legal_entities.enabled' => false]);

        [$exit, $output] = $this->execute('gcc:legal-entity:list');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Legal entities: off', $output);
    }

    public function test_the_list_as_json_carries_the_flags_and_one_row_per_country(): void
    {
        $this->registerEntity('QA', ['status' => false]);
        config(['gcc.storefronts.legal_entities.required_to_sell' => true]);

        [, $output] = $this->execute('gcc:legal-entity:list', ['--json' => true]);
        $report = json_decode($output, true);

        $this->assertTrue($report['enabled']);
        $this->assertTrue($report['required_to_sell']);
        $this->assertSame(['SA', 'AE', 'KW', 'QA', 'BH', 'OM'], array_column($report['entities'], 'country'));
        $this->assertSame('inactive', array_column($report['entities'], 'status', 'country')['QA']);
    }

    /** One company sells in every shop of its country, so the shop beside the country's own is listed with that company and not as a shop without one. */
    public function test_the_list_names_the_company_of_the_country_beside_a_second_shop_there(): void
    {
        config(['gcc.storefronts.countries.XB' => ['path' => 'kw-outlet', 'currency' => 'KWD', 'active' => true, 'country' => 'KW']]);
        $this->registerEntity('KW');

        [, $output] = $this->execute('gcc:legal-entity:list', ['--json' => true]);
        $companies = array_column(json_decode($output, true)['entities'], 'legal_name', 'country');

        $this->assertSame('Lavkoo KW Trading Co.', $companies['KW']);
        $this->assertSame($companies['KW'], $companies['XB']);
    }

    public function test_the_list_says_to_run_the_migrations_when_the_table_is_missing(): void
    {
        Schema::drop('legal_entities');
        app(\App\Services\Storefront\LegalEntityRegistry::class)->flush();

        [$exit, $output] = $this->execute('gcc:legal-entity:list');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('The legal_entities table does not exist yet', $output);
    }
}
