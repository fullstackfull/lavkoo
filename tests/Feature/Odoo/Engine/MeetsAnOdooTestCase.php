<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WriteResult;
use App\Models\Odoo\OdooCursor;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\Discovery;
use App\Services\Odoo\Engine\HearingRun;
use Closure;
use Illuminate\Support\Str;
use Tests\Support\Odoo\HearsAlone;

/** What the engine must do with any Odoo. The same lines are asked of the real one and of the simulator, so that neither is believed alone. */
abstract class MeetsAnOdooTestCase extends OdooEngineTestCase
{
    use HearsAlone;

    /** @var array<string, mixed> */
    protected array $lab;

    protected OdooScope $scope;

    /** @return array<string, mixed> its ids by name, as `lab.sh where` writes them */
    abstract protected function findTheOdoo(): array;

    abstract protected function connectToIt(): SalesChannelAccount;

    abstract protected function loseTheAnswerOf(string $method): void;

    /** A real one refuses a contact without a name by itself. */
    protected function expectNoContactWithoutAName(): void
    {
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->lab = $this->findTheOdoo();
        $this->declareWrites(
            new OdooOperation(name: 'partners.create', domain: OdooDomain::Partners, model: 'res.partner', method: 'create'),
            new OdooOperation(name: 'partners.change', domain: OdooDomain::Partners, model: 'res.partner', method: 'write'),
            new OdooOperation(name: 'sales.create', domain: OdooDomain::Partners, model: 'sale.order', method: 'create'),
            new OdooOperation(name: 'sales.confirm', domain: OdooDomain::Partners, model: 'sale.order', method: 'action_confirm'),
            new OdooOperation(name: 'sales.cancel', domain: OdooDomain::Partners, model: 'sale.order', method: 'action_cancel'),
        );
        $this->scope = $this->openOdooScope($this->connectToIt(), companyId: $this->lab['companies']['north']);
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::Both, ['batch_size' => 3]);
    }

    public function test_a_look_finds_the_companies_the_warehouses_and_what_the_user_may_do(): void
    {
        $found = app(Discovery::class)->look($this->scope->accountId)->found;

        $this->assertContains($this->lab['companies']['north'], array_column($found['companies'], 'id'));
        $this->assertContains($this->lab['companies']['north'], array_column($found['warehouses'], 'company'));
        $this->assertSame(['read' => true, 'create' => true, 'write' => true], $found['rights']['sale.order']);
    }

    /** @param array<string, mixed> $values */
    private function write(string $name, string $model, string $method, array $values, array $foundBy, Closure $is, LocalRef $of, ?RemoteRef $on = null): OdooWrite
    {
        return new class ($name, $model, $method, $values, $foundBy, $is, $of, $on) implements OdooWrite {
            public function __construct(
                private readonly string $name, private readonly string $model, private readonly string $method, private readonly array $values,
                private readonly array $foundBy, private readonly Closure $is, private readonly LocalRef $of, private readonly ?RemoteRef $on,
            ) {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function model(): string
            {
                return $this->model;
            }

            public function method(): string
            {
                return $this->method;
            }

            public function on(): ?RemoteRef
            {
                return $this->on;
            }

            public function of(): LocalRef
            {
                return $this->of;
            }

            public function mayFill(): array
            {
                return ['name', 'ref', 'company_id', 'comment', 'partner_id', 'client_order_ref', 'state', 'order_line', 'order_line.product_id', 'order_line.product_uom_qty', 'order_line.price_unit'];
            }

            public function values(): array
            {
                return $this->values;
            }

            public function wouldBeFoundBy(): array
            {
                return $this->foundBy;
            }

            public function is(RemoteRecord $found): bool
            {
                return ($this->is)($found);
            }

            public function needsApproval(): ?string
            {
                return null;
            }
        };
    }

    private function partner(string $id, string $name): OdooWrite
    {
        $of = new LocalRef('customer', $id);
        $reference = app(NamesReferences::class)->referenceOf($this->scope, $of);

        return $this->write('partners.create', 'res.partner', 'create', ['name' => $name, 'ref' => $reference, 'company_id' => $this->scope->companyId],
            [['ref', '=', $reference]], static fn (RemoteRecord $found): bool => $found->values['name'] === $name, $of);
    }

    private function partnersOf(string $id): int
    {
        return app(ReadsOdoo::class)->count($this->scope, 'res.partner', [['ref', '=', app(NamesReferences::class)->referenceOf($this->scope, new LocalRef('customer', $id))]]);
    }

    public function test_a_contact_is_made_once_read_back_and_found_after_a_lost_answer(): void
    {
        $id = (string) random_int(1, 999999999);
        $made = app(WritesToOdoo::class)->perform($this->scope, $this->partner($id, 'Noura'));
        $this->assertSame([WriteResult::Done, null], [$made->result, $made->reason]);
        $this->assertSame($made->ref->id, app(WritesToOdoo::class)->perform($this->scope, $this->partner($id, 'Noura'))->ref->id);
        $this->assertSame('Noura', app(LinkBook::class)->lastAgreed($this->scope, new LocalRef('customer', $id), 'res.partner')['name']);

        $this->loseTheAnswerOf('res.partner.create');
        $lost = app(WritesToOdoo::class)->perform($this->scope, $this->partner($id . '0', 'Sara'));
        $this->assertSame(WriteResult::FoundThere, $lost->result, (string) $lost->reason);
        $this->assertSame([1, 1], [$this->partnersOf($id), $this->partnersOf($id . '0')]);
    }

    public function test_what_odoo_refuses_and_a_company_that_is_not_ours(): void
    {
        $of = new LocalRef('customer', (string) random_int(1, 999999999));
        $nobody = $this->write('partners.create', 'res.partner', 'create', ['name' => false, 'company_id' => $this->scope->companyId], [['ref', '=', 'nobody-has-this']], static fn (): bool => false, $of);
        $this->expectNoContactWithoutAName();
        $answer = app(WritesToOdoo::class)->perform($this->scope, $nobody);
        $isJson = str_starts_with($this->lab['release'], '19');

        $this->assertSame([$isJson ? WriteResult::NotDone : WriteResult::Unknown, 'odoo_refused_the_values'], [$answer->result, $answer->reason]);
        $this->assertFalse(app(ReadsOdoo::class)->has($this->scope, 'no.such.model'));
        $this->assertFalse(app(ReadsOdoo::class)->has($this->scope, 'res.partner', ['no_such_field']));
        foreach (app(ReadsOdoo::class)->all($this->scope, 'sale.order', [], ['company_id']) as $order) {
            $this->assertSame($this->scope->companyId, $order->values['company_id'][0]);
        }
    }

    public function test_an_order_is_made_with_its_line_confirmed_and_cancelled(): void
    {
        $id = (string) random_int(1, 999999999);
        $customer = app(WritesToOdoo::class)->perform($this->scope, $this->partner($id, 'Buyer'))->ref;
        $product = iterator_to_array(app(ReadsOdoo::class)->all($this->scope, 'product.product', [['sale_ok', '=', true]], ['name']), false)[0]->ref->id;
        $of = new LocalRef('order', $id);
        $reference = app(NamesReferences::class)->referenceOf($this->scope, $of);
        $order = app(WritesToOdoo::class)->perform($this->scope, $this->write('sales.create', 'sale.order', 'create', [
            'partner_id' => $customer->id, 'company_id' => $this->scope->companyId, 'client_order_ref' => $reference,
            'order_line' => [[0, 0, ['product_id' => $product, 'product_uom_qty' => '2', 'price_unit' => '12.35']]],
        ], [['client_order_ref', '=', $reference]], static fn (RemoteRecord $found): bool => $found->values['partner_id'][0] === $customer->id, $of));
        $this->assertSame(WriteResult::Done, $order->result, (string) $order->reason);
        $this->assertSame('24.7', app(ReadsOdoo::class)->one($this->scope, $order->ref, ['amount_untaxed'])->values['amount_untaxed']);

        $act = fn (string $name, string $method, string $state, array $values = []) => app(WritesToOdoo::class)->perform($this->scope, $this->write(
            $name, 'sale.order', $method, $values, [['id', '=', $order->ref->id]], static fn (RemoteRecord $found): bool => $found->values['state'] === $state, $of, on: $order->ref,
        ));
        $confirmed = $act('sales.confirm', 'action_confirm', 'sale');
        $this->assertSame([true, null], [$confirmed->isDone(), $confirmed->reason]);

        // 17 and 18 open a window and cancel nothing, and 19 cancels at once.
        $cancelled = $act('sales.cancel', 'action_cancel', 'cancel');
        if (!str_starts_with($this->lab['release'], '19')) {
            $this->assertSame([WriteResult::NotDone, 'odoo_asks_back'], [$cancelled->result, $cancelled->reason]);
            $cancelled = $act('sales.cancel', 'action_cancel', 'cancel', ['context' => ['disable_cancel_warning' => true]]);
        }
        $this->assertSame([true, null], [$cancelled->isDone(), $cancelled->reason]);
        $this->assertSame('cancel', app(ReadsOdoo::class)->one($this->scope, $order->ref, ['state'])->values['state']);
    }

    public function test_every_contact_of_one_second_is_taken_once(): void
    {
        $mark = 'walk-' . Str::random(8);
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->findOrFail($this->scope->accountId);
        foreach (range(1, 8) as $one) {
            app(OdooClient::class)->change($account, 'res.partner', 'create', [], ['name' => $mark . $one, 'comment' => $mark, 'company_id' => $this->scope->companyId]);
        }
        $taken = [];
        $this->app->instance('lab.hearer', new class ($mark, $taken) implements HearsOdoo {
            public function __construct(private readonly string $mark, private array &$taken)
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
                return ['name'];
            }

            public function where(OdooScope $scope): array
            {
                return [['name', 'like', $this->mark]];
            }

            public function alsoChangesWith(): array
            {
                return ['sale.order:partner_id'];
            }

            public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                return InboundResult::Created;
            }

            public function take(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                $this->taken[] = $record->values['name'];

                return InboundResult::Created;
            }
        });
        $this->onlyHears('lab.hearer');

        $this->assertSame(['created' => 8], app(HearingRun::class)->run(evenIfNotDue: true));
        $this->assertEqualsCanonicalizing(array_map(static fn (int $one): string => $mark . $one, range(1, 8)), $taken);
        $this->assertSame(['as_before' => 8], app(HearingRun::class)->run(evenIfNotDue: true));
        $this->assertNull(OdooCursor::query()->where('model', 'res.partner')->sole()->reason);
    }
}
