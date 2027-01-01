<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxTie;
use App\Models\Odoo\OdooPolicy;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\PreviewRun;
use App\Services\Odoo\Taxes\Matching\TaxesToMatch;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Ties\OdooTaxBook;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Odoo\Engine\OdooEngineTestCase;
use Tests\Support\BuildsTaxFiles;

/** The taxes through the engine that stands: its doors, its links, its walk through what changed. */
class TheEngineReadsTheTaxesTest extends OdooEngineTestCase
{
    use BuildsTaxFiles;

    private const TAX = 71;

    private OdooScope $opened;

    private OdooTaxRule $rule;

    private function open(OdooTransport $transport): void
    {
        $this->buildTaxFiles();
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::COMPARE);
        $this->registeredFor();
        $this->rule = $this->taxRule();
        $of = static fn (string $type, ?string $relation = null): array => ['type' => $type] + ($relation === null ? [] : ['relation' => $relation]);
        $this->odoo->shapes += [
            'account.tax' => ['id' => $of('integer'), 'name' => $of('char'), 'type_tax_use' => $of('selection'), 'amount_type' => $of('selection'), 'amount' => $of('float'), 'price_include' => $of('boolean'),
                'include_base_amount' => $of('boolean'), 'active' => $of('boolean'), 'company_id' => $of('many2one', 'res.company'), 'country_id' => $of('many2one', 'res.country'), 'write_date' => $of('datetime')],
            'account.tax.repartition.line' => ['id' => $of('integer'), 'tax_id' => $of('many2one', 'account.tax'), 'company_id' => $of('many2one', 'res.company'), 'write_date' => $of('datetime')],
            'account.move' => ['id' => $of('integer'), 'move_type' => $of('selection'), 'state' => $of('selection'), 'date' => $of('date'), 'invoice_date' => $of('date'), 'name' => $of('char'),
                'currency_id' => $of('many2one', 'res.currency'), 'company_id' => $of('many2one', 'res.company'), 'write_date' => $of('datetime')],
            'account.move.line' => ['id' => $of('integer'), 'move_id' => $of('many2one', 'account.move'), 'tax_line_id' => $of('many2one', 'account.tax'), 'amount_currency' => $of('monetary'),
                'display_type' => $of('selection'), 'currency_id' => $of('many2one', 'res.currency'),
                'company_id' => $of('many2one', 'res.company'), 'write_date' => $of('datetime')],
            'res.currency' => ['id' => $of('integer'), 'name' => $of('char'), 'write_date' => $of('datetime')],
        ];
        $this->odoo->put('account.tax', ['name' => 'Ten', 'type_tax_use' => 'sale', 'amount_type' => 'percent', 'amount' => 10.0, 'price_include' => false, 'include_base_amount' => false, 'active' => true, 'company_id' => 1], self::TAX);
        $this->opened = $this->openOdooScope(account: $this->odooEngineConnection($transport), legalEntityId: self::COMPANY);
        $this->setOdooPolicy($this->opened, OdooDomain::Taxes, SyncDirection::FromOdoo);
        $this->travelTo('2027-07-10 08:05:00 UTC');
    }

    #[DataProvider('ways')]
    public function test_a_tax_is_tied_and_a_rate_changed_there_stops_the_tie(OdooTransport $transport): void
    {
        $this->open($transport);
        $this->assertSame([], app(OdooTaxBook::class)->tie(scope: $this->opened, rule: $this->rule, taxId: self::TAX, positionId: null, by: 1)->differences);

        $this->assertSame(0, OdooTaxTie::query()->where('differences', 'like', '%rate%')->count());
        $this->odoo->now = '2027-07-10 08:04:00.250000';
        $this->odoo->put('account.tax', ['amount' => 12.0], self::TAX);
        OdooPolicy::query()->update(['previewed_at' => now()]);
        app(HearingRun::class)->run(evenIfNotDue: true);

        $this->assertSame(['rate'], OdooTaxTie::query()->sole()->differences);
        $this->assertMoney('10', (string) $this->rule->fresh()->rate);
        $this->assertSame(0, $this->odoo->countCalls('write') + $this->odoo->countCalls('create'), 'nothing of a tax is ever written there');
    }

    #[DataProvider('ways')]
    public function test_the_tax_of_an_invoice_there_stands_beside_ours(OdooTransport $transport): void
    {
        $this->open($transport);
        app(TaxDesk::class)->ask([$this->line(['id' => '900'])]);
        $currency = $this->odoo->put('res.currency', ['name' => 'XXD']);
        $move = $this->odoo->put('account.move', ['move_type' => 'out_invoice', 'state' => 'posted', 'date' => '2026-06-15', 'invoice_date' => '2026-06-15', 'name' => 'INV/1', 'currency_id' => $currency, 'company_id' => 1]);
        $this->odoo->put('account.move.line', ['move_id' => $move, 'tax_line_id' => false, 'display_type' => 'product', 'currency_id' => $currency, 'amount_currency' => -100.0, 'company_id' => 1]);
        $this->odoo->put('account.move.line', ['move_id' => $move, 'tax_line_id' => self::TAX, 'display_type' => 'tax', 'currency_id' => $currency, 'amount_currency' => -9.5, 'company_id' => 1]);
        app(LinkBook::class)->tie($this->opened, new LocalRef(type: 'order', id: '900'), new RemoteRef(model: 'account.move', id: $move));

        $rows = collect(iterator_to_array(app(TaxesToMatch::class)->rows($this->opened, new MatchingPeriod(from: '2026-06-01', until: '2026-06-30', timezone: 'UTC')), false))->keyBy('side');

        $this->assertSame(['order:900'], $rows->pluck('event')->unique()->values()->all());
        $this->assertMoney('10', $rows['shop']->amount);
        $this->assertMoney('9.5', $rows['odoo']->amount);
        $this->assertMoney('100', $rows['odoo']->figures['net']);
    }

    public function test_a_preview_changes_nothing(): void
    {
        $this->open(OdooTransport::Json2);
        app(OdooTaxBook::class)->tie(scope: $this->opened, rule: $this->rule, taxId: self::TAX, positionId: null, by: 1);
        $this->odoo->put('account.tax', ['amount' => 12.0], self::TAX);

        app(PreviewRun::class)->run($this->opened, OdooDomain::Taxes);

        $this->assertSame([], OdooTaxTie::query()->sole()->differences);
    }

    /** @return array<string, array{OdooTransport}> */
    public static function ways(): array
    {
        return ['JSON-2' => [OdooTransport::Json2], 'XML-RPC' => [OdooTransport::XmlRpc]];
    }
}
