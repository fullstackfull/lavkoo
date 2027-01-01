<?php

namespace Tests\Feature\Odoo\Trade;

use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\TradeQuestion;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\Odoo\FakeOdooServer;
use Tests\Support\Odoo\OpensOdooScopes;

/** The same journeys as {@see OnATestOdooTest}, against the simulator of each release, and what only a simulator does when it is told to. */
class OnTheSimulatorTest extends JourneysOfTheTrade
{
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;
    use OpensOdooScopes;

    private FakeOdooServer $fakeOdoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        $this->buildOdooSchema();
        $this->buildTheTrade(isOpen: false);
        $this->buildOdooEngine();
        cache()->flush();
        $this->fakeOdoo = FakeOdooServer::lab($this->release());
        $account = $this->odooEngineConnection(transport: $this->release() === '19.0' ? OdooTransport::Json2 : OdooTransport::XmlRpc);
        $this->fakeOdoo->serve($account, as: 'catalogue');
        $this->sayWhatTheSimulatorDoesNotWorkOut();
        foreach (['*.create', '*.write'] as $on) {
            $this->fakeOdoo->meanwhile($on, fn () => $this->sayWhatTheSimulatorDoesNotWorkOut(), times: PHP_INT_MAX, afterTheWork: true);
        }
        $this->openTheTrade($this->openOdooScope(account: $account->fresh(), companyId: $this->fakeOdoo->where()['companies']['north'], country: 'SA'));
    }

    protected function release(): string
    {
        return '19.0';
    }

    public function test_prices_go_into_a_list_and_come_back(): void
    {
        if ($this->release() === '19.0') {
            $this->markTestSkipped('The simulator of 19.0 does not work out product.pricelist.item.company_id, which it asks for while the line is made. OnATestOdooTest holds this on a real 19.0.');
        }
        parent::test_prices_go_into_a_list_and_come_back();
    }

    #[TestWith(['product.template.create'])]
    #[TestWith(['product.template.write'])]
    #[TestWith(['product.product.write'])]
    public function test_an_answer_that_is_lost_makes_no_second_article(string $on): void
    {
        $this->lampOfManyKinds()->update(['name' => 'Lamp of the cut']);
        $this->fakeOdoo->loseTheAnswer($on);
        $this->tellAll();

        $made = $this->fakeOdoo->rows('product.template', ['name' => 'Lamp of the cut']);
        $this->assertCount(1, $made);
        $this->assertCount(4, $this->fakeOdoo->rows('product.product', ['product_tmpl_id' => array_column($made, 'id')[0]]));
    }

    public function test_two_workers_at_once_make_one_article(): void
    {
        $this->lamp()->update(['name' => 'Lamp of two']);
        $this->fakeOdoo->meanwhile('product.template.create', static fn () => app(TellingRun::class)->run());
        $this->tellAll();
        $this->tellAll();

        $this->assertCount(1, $this->fakeOdoo->rows('product.template', ['name' => 'Lamp of two']));
    }

    public function test_the_same_thing_ten_times_writes_once(): void
    {
        $product = $this->lamp();
        $product->update(['name' => 'Lamp of ten']);
        $this->tellAll();
        $writes = count($this->fakeOdoo->writes());
        for ($time = 0; $time < 10; $time++) {
            $product->touch();
            $this->tellAll();
            $this->hearAll();
        }

        $this->assertCount($writes, $this->fakeOdoo->writes());
        $this->assertSame('Lamp of ten', DB::table('products')->value('name'));
        $this->assertSame([], TradeQuestion::where(['model' => 'product.template', 'remote_id' => $this->remote('product.template', 1)])->get(['model', 'kind', 'reason', 'details'])->toArray());
    }

    public function test_switched_off_nobody_calls_and_no_row_is_written(): void
    {
        app(Installation::class)->rowOrNew()->update(['is_on' => false]);
        config(['odoo.enabled' => false]);
        $this->fakeOdoo->calls = [];
        $this->lamp()->update(['name' => 'Lamp of a shop without Odoo']);
        app(TellingRun::class)->run();
        app(HearingRun::class)->run(evenIfNotDue: true);

        $this->fakeOdoo->assertNobodyCalled();
        $this->assertSame([0, 0], [OdooEvent::count(), TradeQuestion::count()]);
    }

    /** Fields that Odoo works out by itself and the simulator does not yet, with what the real servers of the three releases answered. */
    private function sayWhatTheSimulatorDoesNotWorkOut(): void
    {
        $records = $this->fakeOdoo->records;
        $answers = [
            'uom.uom' => static fn (array $row): array => ['factor' => 1.0, 'factor_inv' => 1.0, 'sequence' => 10],
            'product.template.attribute.line' => static fn (array $row): array => ['active' => true],
            'product.template' => static fn (array $row): array => ['weight_uom_name' => 'kg'],
            'product.product' => static fn (array $row): array => ['weight_uom_name' => 'kg'],
            'product.pricelist.item' => static fn (array $row): array => ['company_id' => $records->value('product.pricelist', $row['pricelist_id'], 'company_id')],
            'res.partner' => static fn (array $row): array => ['complete_name' => $row['name'] ?? ''],
        ];
        foreach ($answers as $model => $answer) {
            foreach ($records->ids($model) as $id) {
                $records->set($model, $id, array_diff_key($answer($records->row($model, $id)), $records->row($model, $id)));
            }
        }
    }

    protected function ask(string $model, string $method, array $given): mixed
    {
        $hand = $this->fakeOdoo->as('catalogue', $this->fakeOdoo->where()['companies']['north']);

        $answer = match ($method) {
            'create' => array_map(static fn (array $values): int => $hand->create($model, $values), $given['vals_list']),
            'write' => $hand->write($model, $given['ids'], $given['vals']),
            'read' => $hand->find($model, [['id', 'in', $given['ids']]], $given['fields']),
            default => $hand->find($model, $given['domain'], $given['fields']),
        };
        $this->sayWhatTheSimulatorDoesNotWorkOut();

        return $answer;
    }
}
