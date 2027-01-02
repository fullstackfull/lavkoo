<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Enums\Odoo\InboundResult;
use App\Models\Admin;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxTie;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\Matching\TaxesToMatch;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Ties\HearsTaxes;
use App\Services\Odoo\Taxes\Ties\KindsWithoutALine;
use App\Services\Odoo\Taxes\Ties\OdooTaxBook;
use App\Services\Odoo\Taxes\Ties\TaxesOfADocument;
use Tests\Support\BuildsTaxFiles;
use Tests\Support\Odoo\OdooOfTheTaxTests;
use Tests\TestCase;

class ARuleIsTiedToATaxOfOdooTest extends TestCase
{
    use BuildsTaxFiles;

    private const TAX = 71;

    private OdooOfTheTaxTests $odoo;

    private OdooScope $scope;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxFiles();
        $this->odoo = new OdooOfTheTaxTests(models: ['account.fiscal.position.tax']);
        $this->odoo->records['account.tax'][self::TAX] = $this->taxOfOdoo();
        $this->app->instance(ReadsOdoo::class, $this->odoo);
        $this->app->instance(LinkBook::class, $this->odoo);
        $this->scope = new OdooScope(id: 5, installation: 'here', accountId: 9, database: 'books', companyId: 3, legalEntityId: self::COMPANY);
    }

    public function test_a_tie_that_says_the_same_gives_the_document_its_tax(): void
    {
        $this->sold();
        $this->assertStringStartsWith('tax_not_tied:', $this->document()['held']);

        $this->assertSame([], $this->tie()->differences);

        $document = $this->document();
        $this->assertNull($document['held']);
        $this->assertSame([self::TAX], $document['lines']['1']['tax_ids']);
        $this->assertMoney('100', $document['lines']['1']['net']);
        $this->assertMoney('10', $document['lines']['1']['tax']);
    }

    public function test_a_document_that_would_ask_for_another_total_than_was_paid_waits(): void
    {
        $this->sold();
        $this->tie();
        $beside = ['amount' => '100', 'priceIncludesTax' => false];
        app(TaxDesk::class)->ask([$this->line(['id' => '21', 'chargedTax' => '9'] + $beside), $this->line(['id' => '22', 'chargedTax' => '10.004'] + $beside), $this->line(['id' => '23', 'chargedTax' => '9'])]);

        $this->assertSame('tax_total_is_not_what_was_charged', $this->document('21')['held']);
        $this->assertNull($this->document('22')['held']);
        $this->assertNull($this->document('23')['held'], 'a tax inside the price changes no total');
        $this->assertFalse($this->document('22')['lines']['1']['includes_tax_there']);
    }

    public function test_goods_whose_tax_the_seller_owes_bring_no_tax_of_ours_into_the_document(): void
    {
        $this->sold();
        $this->tie();
        app(TaxDesk::class)->ask([$this->line(['id' => '31', 'collectedBy' => TaxQuestion::BY_THE_SELLER])]);

        $document = $this->document('31');
        $this->assertNull($document['held']);
        $this->assertSame([], $document['lines']['1']['tax_ids']);
        $this->assertMoney('100', $document['lines']['1']['net']);
        $this->assertMoney('0', $document['lines']['1']['tax']);
    }

    public function test_a_kind_without_a_rate_waits_until_a_person_says_it_has_no_line_there(): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->registeredFor();
        $exempt = $this->taxRule(['treatment' => 'exempt', 'rate' => null]);
        $ordinary = $this->taxRule(['rate' => '10', 'conditions' => ['goods_class' => ['soap']]]);
        app(TaxDesk::class)->ask([$this->line(['facts' => ['goods_class' => 'medicine']])]);
        $kinds = app(KindsWithoutALine::class);
        $by = (new Admin())->forceFill(['id' => 1]);

        $this->assertStringStartsWith('tax_not_tied:', $this->document()['held']);
        $this->assertFalse($kinds->say(scope: $this->scope, rule: $ordinary, hasNone: true, by: $by), 'a rate needs its tax');
        $this->assertTrue($kinds->say(scope: $this->scope, rule: $exempt, hasNone: true, by: $by));

        $document = $this->document();
        $this->assertNull($document['held']);
        $this->assertSame([], $document['lines']['1']['tax_ids']);
        $this->assertMoney('110', $document['lines']['1']['net']);
        $elsewhere = new OdooScope(id: 6, installation: 'here', accountId: 9, database: 'books', companyId: 4, legalEntityId: self::COMPANY);
        $this->assertStringStartsWith('tax_not_tied:', app(TaxesOfADocument::class)->of($elsewhere, 'order', '1')['held']);

        $kinds->say(scope: $this->scope, rule: $exempt, hasNone: false, by: $by);
        $this->assertStringStartsWith('tax_not_tied:', $this->document()['held']);
    }

    public function test_every_way_a_tax_can_differ_is_named(): void
    {
        $rule = $this->taxRule();
        foreach (['company' => ['company_id' => [4, 'Other']], 'active' => ['active' => false], 'use' => ['type_tax_use' => 'purchase'], 'method' => ['amount_type' => 'division'], 'rate' => ['amount' => '12.0'], 'next_base' => ['include_base_amount' => true]] as $what => $values) {
            $this->assertSame([$what], app(OdooTaxBook::class)->differences(rule: $rule, scope: $this->scope, tax: $values + $this->taxOfOdoo()));
        }
    }

    public function test_a_rule_of_another_company_and_a_tax_that_is_not_there_are_not_tied(): void
    {
        $theirs = $this->taxRule(['legal_entity_id' => 2]);
        $this->assertNull(app(OdooTaxBook::class)->tie(scope: $this->scope, rule: $theirs, taxId: self::TAX, positionId: null, by: 1));
        $this->assertNull(app(OdooTaxBook::class)->tie(scope: $this->scope, rule: $this->taxRule(), taxId: 999, positionId: null, by: 1));
        $this->assertSame(0, OdooTaxTie::query()->count());
    }

    public function test_a_rate_changed_in_odoo_stops_the_tie_and_changes_no_rule(): void
    {
        $this->sold();
        $this->tie();
        $hears = app(HearsTaxes::class);
        $changed = new RemoteRecord(ref: new RemoteRef(model: 'account.tax', id: self::TAX), values: ['amount' => '12.0'] + $this->taxOfOdoo());

        $this->assertSame(InboundResult::Conflict, $hears->preview($this->scope, $changed));
        $this->assertNull($this->document()['held'], 'a preview changes nothing');
        $this->assertSame(InboundResult::Conflict, $hears->take($this->scope, $changed));
        $this->assertStringStartsWith('tax_tie_differs:', $this->document()['held']);
        $this->assertMoney('10', (string) OdooTaxRule::query()->sole()->rate);
        $this->assertSame(InboundResult::OutOfScope, $hears->take($this->scope, new RemoteRecord(ref: new RemoteRef(model: 'account.tax', id: 8), values: $this->taxOfOdoo())));
    }

    public function test_a_tax_that_is_gone_is_a_difference_and_removes_nothing(): void
    {
        $this->taxRule();
        $this->tie();
        unset($this->odoo->records['account.tax'][self::TAX]);

        app(OdooTaxBook::class)->readAgain($this->scope);
        $this->assertSame(['gone'], OdooTaxTie::query()->sole()->differences);
    }

    public function test_a_server_is_known_by_what_it_has(): void
    {
        $this->odoo->records['res.company'][3] = ['tax_calculation_rounding_method' => 'round_globally'];

        $this->assertSame(['positions_name_taxes' => false, 'rounding' => 'document'], app(OdooTaxBook::class)->habits($this->scope));
    }

    public function test_a_company_there_that_rounds_another_way_stops_the_tie(): void
    {
        $this->taxRule();
        $this->odoo->records['res.company'][3] = ['tax_calculation_rounding_method' => 'round_per_line'];
        $this->assertSame([], $this->tie()->differences);

        $this->odoo->records['res.company'][3] = ['tax_calculation_rounding_method' => 'round_globally'];
        app(OdooTaxBook::class)->readAgain($this->scope);
        $this->assertSame(['rounding'], OdooTaxTie::query()->sole()->differences);
    }

    /** What a real Odoo made of these lines: 18.0 rounds by line as it is installed, 19.0 by document (docs/odoo/taxes.md). */
    public function test_three_decimals_come_to_what_a_real_odoo_answered(): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->registeredFor();
        $rule = $this->taxRule();
        foreach (['line' => '0.381', 'document' => '0.376'] as $rounding => $tax) {
            $rule->update(['rounding' => $rounding]);
            $lines = array_map(fn (int $number): TaxQuestion => $this->line(['id' => $rounding, 'number' => (string) $number, 'amount' => $number === 11 ? '3.705' : '0.005', 'priceIncludesTax' => false, 'decimals' => 3]), range(1, 11));

            $this->assertMoney($tax, (string) app(TaxDesk::class)->ask($lines)->sum('tax'));
        }
    }

    public function test_the_same_document_gives_the_same_tax_from_both_sides(): void
    {
        $this->sold();
        $this->taxesAreOn(self::COMPANY, TaxSwitches::COMPARE);
        $this->invoice(id: 500, type: 'out_invoice', tax: '-10.0', net: '-100.0');
        $this->odoo->tie($this->scope, new LocalRef(type: 'order', id: '1'), new RemoteRef(model: 'account.move', id: 500));
        $this->invoice(id: 501, type: 'out_refund', tax: '5.0', net: '50.0');
        $this->invoice(id: 502, type: 'in_invoice', tax: '7.0', net: '70.0', state: 'draft');

        $rows = $this->rows();
        $this->assertSame(['shop order:1', 'odoo order:1', 'odoo odoo:account.move:501', 'odoo odoo:account.move:502'], array_map(static fn (MatchingRow $row): string => $row->side . ' ' . $row->event, $rows));
        $this->assertMoney('10', $rows[0]->amount);
        $this->assertMoney('10', $rows[1]->amount);
        $this->assertMoney('100', $rows[1]->figures['net']);
        $this->assertMoney('-5', $rows[2]->amount);
        $this->assertMoney('7', $rows[3]->amount);
        $this->assertFalse($rows[3]->isFinal);
    }

    public function test_an_open_document_is_never_final_and_shows_no_figure(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::COMPARE);
        app(TaxDesk::class)->ask([$this->line()]);

        $row = $this->rows()[0];
        $this->assertFalse($row->isFinal);
        $this->assertSame([], $row->figures);
    }

    public function test_with_comparing_off_nothing_is_read_from_odoo(): void
    {
        $this->sold();
        $this->invoice(id: 500, type: 'out_invoice', tax: '-10.0', net: '-100.0');

        $this->assertSame([], $this->rows());
        $this->assertSame([], iterator_to_array(app(TaxesToMatch::class)->rowsOf($this->scope, new LocalRef(type: 'order', id: '1')), false));
        $this->assertSame(0, $this->odoo->calls);
    }

    private function sold(): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->taxRule();
        $this->registeredFor();
        app(TaxDesk::class)->ask([$this->line()]);
    }

    private function tie(): OdooTaxTie
    {
        return app(OdooTaxBook::class)->tie(scope: $this->scope, rule: OdooTaxRule::query()->firstOrFail(), taxId: self::TAX, positionId: null, by: 1);
    }

    /** @return array<string, mixed> */
    private function document(string $id = '1'): array
    {
        return app(TaxesOfADocument::class)->of($this->scope, 'order', $id);
    }

    /** @return list<MatchingRow> */
    private function rows(): array
    {
        return iterator_to_array(app(TaxesToMatch::class)->rows($this->scope, new MatchingPeriod(from: '2026-06-01', until: '2026-06-30', timezone: 'UTC')), false);
    }

    private function invoice(int $id, string $type, string $tax, string $net, string $state = 'posted'): void
    {
        $this->odoo->records['account.move'][$id] = ['name' => "M/{$id}", 'move_type' => $type, 'state' => $state, 'date' => '2026-06-20'];
        $this->odoo->records['account.move.line'][$id * 10] = ['move_id' => [$id, "M/{$id}"], 'amount_currency' => $tax, 'currency_id' => [1, 'XXD'], 'tax_line_id' => [self::TAX, 'T'], 'display_type' => 'tax'];
        $this->odoo->records['account.move.line'][$id * 10 + 1] = ['move_id' => [$id, "M/{$id}"], 'amount_currency' => $net, 'currency_id' => [1, 'XXD'], 'tax_line_id' => false, 'display_type' => 'product'];
    }

    /** @return array<string, mixed> */
    private function taxOfOdoo(): array
    {
        return ['name' => 'Ten', 'type_tax_use' => 'sale', 'amount_type' => 'percent', 'amount' => '10.0', 'price_include' => false, 'include_base_amount' => false, 'active' => true, 'company_id' => [3, 'Ours'], 'country_id' => false];
    }
}
