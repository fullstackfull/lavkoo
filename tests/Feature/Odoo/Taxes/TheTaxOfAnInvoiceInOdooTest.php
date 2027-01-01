<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxTie;
use App\Models\Odoo\OdooScopeRow;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Taxes\Matching\TaxesToMatch;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Ties\OdooTaxBook;
use App\Services\Odoo\Taxes\Ties\TaxesOfADocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxFiles;
use Tests\Support\Odoo\StandsOnFakeOdoo;
use Tests\TestCase;

/** A decision of the shop goes into an invoice of Odoo 17, 18 and 19 as the documents part would send it, and both sides come to the same tax. */
class TheTaxOfAnInvoiceInOdooTest extends TestCase
{
    use BuildsTaxFiles;
    use StandsOnFakeOdoo;

    private OdooScope $scope;

    private OdooTaxRule $rule;

    private function stand(string $release, string $company = 'north'): void
    {
        $opened = $this->standOnFakeOdoo(release: $release, company: $company, as: 'catalogue');
        $this->buildTaxFiles();
        OdooScopeRow::query()->whereKey($opened->id)->update(['legal_entity_id' => self::COMPANY]);
        $this->scope = app(Scopes::class)->byId($opened->id);
        $this->setOdooPolicy($this->scope, OdooDomain::Taxes, SyncDirection::FromOdoo);
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::COMPARE);
        $this->registeredFor();
        $this->rule = $this->taxRule(['rounding' => app(OdooTaxBook::class)->habits($this->scope)['rounding']]);
        app(TaxPolicies::class)->save(legalEntityId: self::COMPANY, answers: ['side' => TaxPolicies::SHOP]);
    }

    private function tie(string $tax): OdooTaxTie
    {
        return app(OdooTaxBook::class)->tie(scope: $this->scope, rule: $this->rule, taxId: $this->fakeOdoo->where()['taxes'][$tax], positionId: null, by: 1);
    }

    /** The document as it was decided, made and posted by a person in Odoo, and tied to ours. */
    private function invoice(string $id, string $type = 'order', string $kind = 'out_invoice'): int
    {
        $document = app(TaxesOfADocument::class)->of($this->scope, $type, $id);
        $this->assertNull($document['held']);
        $lines = array_map(static fn (array $line): array => [0, 0, [
            'name' => 'Line', 'quantity' => 1, 'price_unit' => (float) ($line['includes_tax_there'] ? bcadd($line['net'], $line['tax'], 6) : $line['net']), 'tax_ids' => [[6, 0, $line['tax_ids']]],
        ]], array_values($document['lines']));
        $hand = $this->fakeOdoo->as('catalogue', $this->scope->companyId);
        $move = $hand->create('account.move', ['move_type' => $kind, 'partner_id' => $this->fakeOdoo->where()['partners']['customer'], 'company_id' => $this->scope->companyId, 'invoice_date' => '2026-12-30', 'invoice_line_ids' => $lines]);
        $hand->call('account.move', 'action_post', [$move]);
        app(LinkBook::class)->tie($this->scope, new LocalRef(type: $type, id: $id), new RemoteRef(model: 'account.move', id: $move));

        return $move;
    }

    private function assertBothSay(string $tax, string $net, string $id, string $type = 'order'): void
    {
        $rows = collect(iterator_to_array(app(TaxesToMatch::class)->rowsOf($this->scope, new LocalRef(type: $type, id: $id)), false))->keyBy(static fn (MatchingRow $row): string => $row->side);
        foreach (['shop', 'odoo'] as $side) {
            $this->assertMoney($tax, $rows[$side]->figures['tax'], "the tax {$side} says: {$rows[$side]->figures['tax']}");
            $this->assertMoney($net, $rows[$side]->figures['net'], "the net {$side} says: {$rows[$side]->figures['net']}");
            $this->assertTrue($rows[$side]->isFinal);
        }
    }

    #[DataProvider('releasesOfOdoo')]
    public function test_a_sale_and_half_of_it_given_back_come_to_the_same_on_both_sides(string $release): void
    {
        $this->stand($release);
        $this->assertSame([], $this->tie('north.sale.excluded')->differences);
        $question = $this->line(['id' => '900']);
        app(TaxDesk::class)->ask([$question]);
        app(TaxDesk::class)->giveBack(legalEntityId: self::COMPANY, original: $question->of, correction: new LocalRef(type: 'refund', id: '40', line: '1'), amount: '55', taxDate: '2026-06-20');

        $move = $this->invoice('900');
        $this->invoice('40', type: 'refund', kind: 'out_refund');

        $this->assertMoney('110', (string) $this->fakeOdoo->value('account.move', $move, 'amount_total'));
        $this->assertBothSay(tax: '10', net: '100', id: '900');
        $this->assertBothSay(tax: '-5', net: '-50', id: '40', type: 'refund');
    }

    #[DataProvider('releasesOfOdoo')]
    public function test_a_tax_odoo_expects_inside_the_price_is_sent_inside_it(string $release): void
    {
        $this->stand($release);
        $this->tie('north.sale.included');
        app(TaxDesk::class)->ask([$this->line(['id' => '901'])]);

        $move = $this->invoice('901');

        $this->assertMoney('110', (string) $this->fakeOdoo->value('account.move', $move, 'amount_total'));
        $this->assertBothSay(tax: '10', net: '100', id: '901');
    }

    /** Not on 17.0: there the prices are cut to two decimals before any tax, until `Product Price` is raised (docs/odoo/lab/README.md, 29). */
    #[DataProvider('releasesThatKeepThreeDecimals')]
    public function test_many_lines_of_three_decimals_round_as_the_company_there_does(string $release, string $tax): void
    {
        $this->stand($release, company: 'gulf');
        $this->tie('gulf.sale.excluded');
        app(TaxDesk::class)->ask(array_map(fn (int $number) => $this->line(['id' => '902', 'number' => (string) $number, 'amount' => $number === 11 ? '3.705' : '0.005', 'priceIncludesTax' => false, 'decimals' => 3]), range(1, 11)));

        $this->invoice('902');

        $this->assertBothSay(tax: $tax, net: '3.755', id: '902');
    }

    /** @return array<string, array{string, string}> */
    public static function releasesThatKeepThreeDecimals(): array
    {
        return ['19.0 by document' => ['19.0', '0.376'], '18.0 by line' => ['18.0', '0.381']];
    }

    #[DataProvider('releasesOfOdoo')]
    public function test_a_rate_changed_there_stops_the_documents_and_changes_no_rule(string $release): void
    {
        $this->stand($release);
        $tie = $this->tie('north.sale.excluded');
        app(TaxDesk::class)->ask([$this->line(['id' => '903'])]);

        $this->travel(1)->minutes();
        $this->fakeOdoo->as('catalogue', $this->scope->companyId)->write('account.tax', [$tie->odoo_tax_id], ['amount' => 12]);
        $this->fakeOdoo->calls = [];
        $this->travel(5)->minutes();
        app(HearingRun::class)->run(evenIfNotDue: true);

        $this->assertSame(['rate'], $tie->fresh()->differences);
        $this->assertStringStartsWith('tax_tie_differs:', app(TaxesOfADocument::class)->of($this->scope, 'order', '903')['held']);
        $this->assertMoney('10', (string) $this->rule->fresh()->rate);
        $this->fakeOdoo->assertNothingWritten();
    }
}
