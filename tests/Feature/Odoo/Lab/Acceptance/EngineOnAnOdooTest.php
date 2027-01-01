<?php

namespace Tests\Feature\Odoo\Lab\Acceptance;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WriteResult;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\Outbox;
use App\Services\Odoo\Engine\PreviewRun;
use App\Services\Odoo\Engine\TellingRun;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Odoo\HearsAlone;
use Tests\Support\Odoo\OdooHand;
use Tests\Support\Odoo\PlainOdooWrite;
use Tests\Support\Odoo\StandsOnAnOdoo;
use Tests\TestCase;

/** The general cases of the acceptance table that are the engine's own, on the simulator and on a real test Odoo. */
class EngineOnAnOdooTest extends TestCase
{
    use HearsAlone;
    use StandsOnAnOdoo;

    private OdooHand $shop;

    private OdooScope $scope;

    /** @var array<string, OdooOperation> */
    private array $may;

    /** @var list<int> */
    private array $taken = [];

    private string $release;

    private string $mark;

    private function stand(string $release, string $as = 'shop'): void
    {
        $this->standOnAnOdoo($release);
        $this->release = $release;
        $this->mark = 'ENG-' . strtoupper(bin2hex(random_bytes(4)));
        $this->shop = $this->hand('shop');
        $this->may = [
            'order' => new OdooOperation(name: 'lab.create_order', domain: OdooDomain::Sales, model: 'sale.order', method: 'create'),
            'cancel' => new OdooOperation(name: 'lab.cancel_order', domain: OdooDomain::Sales, model: 'sale.order', method: 'action_cancel'),
            'cost' => new OdooOperation(name: 'lab.create_cost', domain: OdooDomain::Sales, model: 'account.move', method: 'create'),
        ];
        $this->declareOdooWrites(...array_values($this->may));
        $this->scope = $this->scopeOf($this->connectionOf($as), 'north', OdooDomain::Sales, OdooDomain::Partners);
    }

    private function referenceOf(string $type, string $id = '100'): string
    {
        return app(NamesReferences::class)->referenceOf($this->scope, new LocalRef($type, $id));
    }

    private function orderOf100(?string $reference = null): PlainOdooWrite
    {
        $reference ??= $this->referenceOf('order');
        $values = [
            'partner_id' => $this->here['partners']['customer'], 'company_id' => $this->scope->companyId, 'client_order_ref' => $reference,
            'order_line' => [[0, 0, ['product_id' => $this->here['products']['lipstick_variants'][0], 'product_uom_qty' => 1, 'price_unit' => 100, ...$this->untaxed()]]],
        ];

        return new PlainOdooWrite($this->may['order'], new LocalRef('order', '100'), $values, [['client_order_ref', '=', $reference]], ['amount_total' => '100']);
    }

    private function costOf7(): PlainOdooWrite
    {
        $reference = $this->referenceOf('cost');
        $values = [
            'move_type' => 'in_invoice', 'partner_id' => $this->here['partners']['supplier'], 'company_id' => $this->scope->companyId, 'invoice_date' => '2026-12-15', 'ref' => $reference,
            'invoice_line_ids' => [[0, 0, ['name' => 'Cost', 'quantity' => 1, 'price_unit' => 7, 'tax_ids' => [[6, 0, []]]]]],
        ];

        return new PlainOdooWrite($this->may['cost'], new LocalRef('cost', '100'), $values, [['ref', '=', $reference]], ['amount_total' => '7']);
    }

    /** @return array<string, mixed> the field of the taxes of a sold line was renamed in 19.0 */
    private function untaxed(): array
    {
        return [(int) $this->release >= 19 ? 'tax_ids' : 'tax_id' => [[6, 0, []]]];
    }

    /** @return list<array<string, mixed>> */
    private function ordersCalled(string $reference): array
    {
        return $this->shop->find('sale.order', [['client_order_ref', '=', $reference]], ['amount_total', 'state']);
    }

    /** @param (Closure(RemoteRecord): InboundResult)|null $take */
    private function hearPartners(?Closure $take = null): void
    {
        $take ??= function (RemoteRecord $record): InboundResult {
            $this->taken[] = $record->ref->id;

            return InboundResult::Updated;
        };
        $this->app->instance('lab.hearer', new class ($take, $this->mark) implements HearsOdoo {
            public function __construct(private readonly Closure $take, private readonly string $mark)
            {
            }

            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function model(): string
            {
                return 'res.partner';
            }

            public function fields(OdooScope $scope): array
            {
                return ['name', 'email'];
            }

            public function where(OdooScope $scope): array
            {
                return [['ref', '=', $this->mark]];
            }

            public function alsoChangesWith(): array
            {
                return [];
            }

            public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                app(LinkBook::class)->tie($scope, new LocalRef('customer', (string) $record->ref->id), $record->ref);

                return InboundResult::Created;
            }

            public function take(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                return ($this->take)($record);
            }
        });
        $this->onlyHears('lab.hearer');
    }

    private function tellOrders(): void
    {
        $this->app->instance('lab.teller', new class (fn (): PlainOdooWrite => $this->orderOf100()) implements TellsOdoo {
            public function __construct(private readonly Closure $order)
            {
            }

            public function domain(): OdooDomain
            {
                return OdooDomain::Sales;
            }

            public function hears(): array
            {
                return ['lab.order_placed'];
            }

            public function steps(OdooScope $scope, ShopEvent $event): iterable
            {
                yield ($this->order)();
            }
        });
        $this->app->tag(['lab.teller'], Outbox::TELLERS);
    }

    private function placeOrder100(): void
    {
        app(ShopOutbox::class)->record(new ShopEvent(domain: OdooDomain::Sales, name: 'lab.order_placed', of: new LocalRef('order', '100')));
    }

    #[DataProvider('releasesAtHand')]
    public function test_order_100_and_cost_7_of_two_shops_in_one_database_are_four_documents(string $release): void
    {
        $this->stand($release);
        $seen = [];
        foreach ([1, 2] as $shop) {
            $seen[] = [
                $this->referenceOf('order'), app(WritesToOdoo::class)->perform($this->scope, $this->orderOf100()),
                $this->referenceOf('cost'), app(WritesToOdoo::class)->perform($this->scope, $this->costOf7()),
            ];
            $this->scope = $this->asAnotherShop($this->scope);
        }

        $made = [];
        foreach ($seen as [$order, $sold, $cost, $paid]) {
            $this->assertSame([WriteResult::Done, WriteResult::Done], [$sold->result, $paid->result]);
            $this->assertEquals([['id' => $sold->ref->id, 'amount_total' => 100.0, 'state' => 'draft']], $this->ordersCalled($order));
            $this->assertEquals([['id' => $paid->ref->id, 'amount_total' => 7.0]], $this->shop->find('account.move', [['ref', '=', $cost]], ['amount_total']));
            array_push($made, (string) $sold->ref->id . 's', (string) $paid->ref->id . 'b');
        }
        $this->assertCount(4, array_unique($made));
    }

    #[DataProvider('releasesAtHand')]
    public function test_an_order_and_a_bill_cut_after_they_were_saved_and_sent_ten_times_are_one_each(string $release): void
    {
        $this->stand($release);
        $this->loseTheNextAnswerTo('sale.order', 'create');
        $this->loseTheNextAnswerTo('account.move', 'create');

        $ends = [];
        foreach (range(1, 10) as $ignored) {
            $ends['order'][] = app(WritesToOdoo::class)->perform($this->scope, $this->orderOf100())->result;
            $ends['cost'][] = app(WritesToOdoo::class)->perform($this->scope, $this->costOf7())->result;
        }

        $this->assertSame(array_fill(0, 10, WriteResult::FoundThere), $ends['order']);
        $this->assertSame(array_fill(0, 10, WriteResult::FoundThere), $ends['cost']);
        $this->assertCount(1, $this->ordersCalled($this->referenceOf('order')));
        $this->assertCount(1, $this->shop->find('account.move', [['ref', '=', $this->referenceOf('cost')]], ['state']));
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_job_queued_while_writing_was_open_writes_nothing_once_it_is_read_only(string $release): void
    {
        $this->stand($release);
        $this->tellOrders();
        $this->placeOrder100();
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::FromOdoo);

        app(TellingRun::class)->run();
        $this->assertSame(WriteResult::HeldBack, app(WritesToOdoo::class)->perform($this->scope, $this->orderOf100())->result);
        $this->assertSame([], $this->ordersCalled($this->referenceOf('order')));

        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::ToOdoo);
        $this->travel(2)->hours();
        app(TellingRun::class)->run();
        $this->assertCount(1, $this->ordersCalled($this->referenceOf('order')));
    }

    #[DataProvider('releasesAtHand')]
    public function test_preview_then_reading_then_one_write_then_its_match_and_its_way_back(string $release): void
    {
        $this->stand($release);
        $partner = $this->shop->create('res.partner', ['name' => $this->mark, 'ref' => $this->mark]);
        $this->hearPartners();

        $preview = app(PreviewRun::class)->run($this->scope, OdooDomain::Partners);
        $this->assertSame([true, 1, ['created' => 1]], [$preview['is_whole'], $preview['read'], $preview['results']]);
        $this->assertNull(app(LinkBook::class)->localOf($this->scope, new RemoteRef('res.partner', $partner), 'customer'), 'a preview keeps nothing');
        $this->assertSame([], $this->taken);

        app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertSame([$partner], $this->taken);

        $order = app(WritesToOdoo::class)->perform($this->scope, $this->orderOf100());
        $this->assertEquals([['id' => $order->ref->id, 'amount_total' => 100.0, 'state' => 'draft']], $this->ordersCalled($this->referenceOf('order')));
        $this->assertEquals($order->ref, app(LinkBook::class)->remoteOf($this->scope, new LocalRef('order', '100'), 'sale.order'));

        $back = new PlainOdooWrite($this->may['cancel'], new LocalRef('order', '100'), [], [['id', '=', $order->ref->id]], ['state' => 'cancel'], $order->ref);
        $this->assertTrue(app(WritesToOdoo::class)->perform($this->scope, $back)->isDone());
        $this->assertSame('cancel', $this->ordersCalled($this->referenceOf('order'))[0]['state']);
    }

    #[DataProvider('releasesAtHand')]
    public function test_seven_of_one_second_over_pages_of_two_are_each_taken_and_nothing_twice(string $release): void
    {
        $this->stand($release);
        $this->hearPartners();
        $made = array_map(fn (int $which): int => $this->shop->create('res.partner', ['name' => "{$this->mark} {$which}", 'ref' => $this->mark]), range(1, 7));

        app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertEqualsCanonicalizing($made, $this->taken);

        $this->taken = [];
        $this->shop->write('res.partner', $made[3], ['email' => 'changed@lab.invalid']);
        app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertSame([$made[3]], $this->taken);
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_user_who_may_only_read_is_refused_by_name_and_no_other_connection_steps_in(string $release): void
    {
        $this->stand($release, as: 'reader');

        $answer = app(WritesToOdoo::class)->perform($this->scope, $this->orderOf100());

        $this->assertFalse($answer->isDone());
        $this->assertSame('odoo_refused_the_right', $answer->reason);
        $this->assertSame([], $this->ordersCalled($this->referenceOf('order')));
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_document_of_one_company_is_not_changed_from_the_scope_of_another(string $release): void
    {
        $this->stand($release);
        $order = app(WritesToOdoo::class)->perform($this->scope, $this->orderOf100());
        $gulf = $this->scopeOf($this->connectionOf('shop'), 'gulf', OdooDomain::Sales);

        $cancel = new PlainOdooWrite($this->may['cancel'], new LocalRef('order', '100'), [], [['id', '=', $order->ref->id]], ['state' => 'cancel'], $order->ref);
        $this->assertFalse(app(WritesToOdoo::class)->perform($gulf, $cancel)->isDone());
        $this->assertSame('draft', $this->ordersCalled($this->referenceOf('order'))[0]['state']);
    }
}
