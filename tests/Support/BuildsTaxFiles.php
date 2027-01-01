<?php

namespace Tests\Support;

use App\Enums\Odoo\TaxDirection;
use App\Models\OdooTaxAnswer;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxSellingCompany;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use Illuminate\Support\Facades\Schema;

/** A company with a tax file in a country that does not exist, XX, at rates that were made up. No figure here is anybody's law. */
trait BuildsTaxFiles
{
    use BuildsAuditLogTable;
    use BuildsLegalEntityWorld;

    protected const COMPANY = 1;

    protected function buildTaxFiles(): void
    {
        $this->buildLegalEntityWorld();
        $this->buildTaxTables();
    }

    /** Only the tables of the taxes, for a test that brings the rest of its world with it. */
    protected function buildTaxTables(): void
    {
        $this->buildAuditLogTable();
        foreach (['odoo_tax_party_seats', 'odoo_tax_kinds_without_a_line', 'odoo_tax_answers', 'odoo_tax_selling_companies', 'odoo_tax_party_registrations', 'odoo_tax_decisions', 'odoo_tax_sending_settings', 'odoo_tax_ties', 'odoo_tax_goods_classes', 'odoo_tax_rules', 'odoo_tax_registrations'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (['2027_07_08_100000_create_the_tax_rules_of_every_company.php', '2027_07_08_100100_create_the_tax_decisions_of_every_line.php', '2027_07_08_100200_say_who_sells_and_who_owes_the_tax.php', '2027_07_08_100300_say_where_a_supplier_is_and_what_needs_no_tax_line.php'] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
    }

    protected function taxesAreOn(int $company = self::COMPANY, string ...$abilities): void
    {
        foreach ($abilities ?: [TaxSwitches::DECIDE] as $ability) {
            app(TaxSwitches::class)->set(ability: $ability, legalEntityId: $company, isOn: true);
        }
    }

    /** @param array<string, mixed> $of */
    protected function ownerSays(string $about, string $answer, string $country = 'XX', string $from = '2026-01-01', array $of = []): OdooTaxAnswer
    {
        return OdooTaxAnswer::query()->create($of + ['about' => $about, 'country' => $country, 'answer' => $answer, 'begins_on' => $from, 'confirmed_by' => 1]);
    }

    /** The company of the books sells in the shop of its country, and pays the tax of the website and of the app. */
    protected function ownerSaysOurCompanySellsAndPays(string $country): OdooTaxSellingCompany
    {
        $company = OdooTaxSellingCompany::query()->create(['storefront' => $country, 'country' => $country, 'legal_name' => 'A company that was made up', 'legal_entity_id' => self::COMPANY, 'written_by' => 1]);
        $this->ownerSays(about: TaxAnswers::SELLING_COMPANY, answer: (string) $company->id, country: $country, of: ['storefront' => $country]);
        foreach (TaxAnswers::OWN_CHANNELS as $channel) {
            $this->ownerSays(about: TaxAnswers::COLLECTOR, answer: TaxAnswers::BY_OUR_COMPANY, country: $country, of: ['channel' => $channel]);
        }

        return $company;
    }

    /** @param array<string, mixed> $as */
    protected function taxRule(array $as = []): OdooTaxRule
    {
        static $number = 0;
        $number++;

        return OdooTaxRule::query()->create($as + [
            'legal_entity_id' => self::COMPANY,
            'country' => 'XX',
            'code' => "made-up-{$number}",
            'title' => 'Made up',
            'tax_kind' => 'consumption',
            'direction' => 'sale',
            'treatment' => 'ordinary',
            'method' => 'percent',
            'rate' => '10',
            'rounding' => 'line',
            'state' => 'documented',
            'is_on' => true,
            'approved_at' => now(),
            'approved_by' => 1,
            'begins_on' => '2026-01-01',
        ])->fresh();
    }

    /** @param array<string, mixed> $as */
    protected function registeredFor(array $as = []): OdooTaxRegistration
    {
        return OdooTaxRegistration::query()->create($as + [
            'legal_entity_id' => self::COMPANY,
            'country' => 'XX',
            'tax_kind' => 'consumption',
            'state' => 'registered',
            'begins_on' => '2026-01-01',
            'currency' => 'XXD',
            'return_period' => 'quarterly',
            'confirmed_by' => 1,
            'confirmed_at' => now(),
        ])->fresh();
    }

    /** @param array<string, mixed> $as */
    protected function line(array $as = []): TaxQuestion
    {
        $as += ['id' => '1', 'number' => '1', 'version' => '', 'type' => 'order'];
        $of = new LocalRef(type: $as['type'], id: $as['id'], line: $as['number'], version: $as['version']);
        unset($as['id'], $as['number'], $as['version'], $as['type']);

        return new TaxQuestion(...($as + [
            'of' => $of,
            'direction' => TaxDirection::Sale,
            'subject' => TaxQuestion::GOODS,
            'amount' => '110',
            'legalEntityId' => self::COMPANY,
            'country' => 'XX',
            'taxDate' => '2026-06-15',
            'currency' => 'XXD',
            'decimals' => 2,
            'priceIncludesTax' => true,
        ]));
    }

    protected function assertMoney(string $expected, ?string $actual, string $message = ''): void
    {
        $this->assertNotNull($actual, $message ?: "expected {$expected} and nothing was decided");
        $this->assertSame(0, bccomp($expected, $actual, 6), $message ?: "expected {$expected}, got {$actual}");
    }
}
