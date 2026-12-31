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
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SalesChannels\Support\ChannelOperations;
use Closure;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The engine against the test Odoo of docs/odoo/lab/README.md, and against nothing else: it runs only where `ODOO_LAB_WHERE` names the file that `lab.sh where <release>`
 * wrote, and only if the address in it is this machine. It makes contacts and one order in the invented company.
 */
class AgainstARealOdooTest extends OdooEngineTestCase
{
    /** @var array<string, mixed> */
    private array $lab;

    private OdooScope $scope;

    protected function setUp(): void
    {
        parent::setUp();
        $file = (string) getenv('ODOO_LAB_WHERE');
        if ($file === '') {
            $this->markTestSkipped('Needs the test Odoo of scripts/odoo-lab: ODOO_LAB_WHERE is not set.');
        }
        $this->lab = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('127.0.0.1', parse_url($this->lab['base_url'], PHP_URL_HOST));

        // The Odoo in memory steps aside for this one address.
        Http::swap(new HttpFactory());
        $this->declareWrites(
            new OdooOperation(name: 'partners.create', domain: OdooDomain::Partners, model: 'res.partner', method: 'create'),
            new OdooOperation(name: 'partners.change', domain: OdooDomain::Partners, model: 'res.partner', method: 'write'),
            new OdooOperation(name: 'sales.create', domain: OdooDomain::Partners, model: 'sale.order', method: 'create'),
            new OdooOperation(name: 'sales.confirm', domain: OdooDomain::Partners, model: 'sale.order', method: 'action_confirm'),
            new OdooOperation(name: 'sales.cancel', domain: OdooDomain::Partners, model: 'sale.order', method: 'action_cancel'),
        );
        $this->scope = $this->openOdooScope($this->labConnection(), companyId: $this->lab['companies']['north']);
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::Both, ['batch_size' => 3]);
    }

    public function test_a_look_finds_the_companies_the_warehouses_and_what_the_user_may_do(): void
    {
        $found = app(Discovery::class)->look($this->scope->accountId)->found;

        $this->assertContains($this->lab['companies']['north'], array_column($found['companies'], 'id'));
        $this->assertContains($this->lab['companies']['north'], array_column($found['warehouses'], 'company'));
        $this->assertSame(['read' => true, 'create' => true, 'write' => true], $found['rights']['sale.order']);
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->findOrFail($this->scope->accountId);
        $this->assertFalse(app(OdooClient::class)->mayDo($account, 'res.groups', 'write', (int) $found['version'])->value);
    }

    private function labConnection(): SalesChannelAccount
    {
        $user = $this->lab['users']['shop'];
        $account = $this->odooConnection(signedIn: false);
        $account->update([
            'settings' => ['base_url' => $this->lab['base_url'], 'database' => $this->lab['database'], 'login' => $user['login']],
            'capability_approvals' => [ChannelOperations::SCOPE_ODOO_BUSINESS => ['by' => 1, 'at' => '2027-07-01T00:00:00Z']],
        ]);
        app(ChannelCredentialStore::class)->save($account, ['api_key' => $user['key']]);
        app(OdooClient::class)->discover($account->fresh());

        return $account->fresh();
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

    /** What is lost is the answer alone: the request reaches Odoo and Odoo acts. */
    private function loseTheAnswerOf(string $method): void
    {
        Http::globalMiddleware(static fn (callable $next): callable => static function ($request, array $options) use ($next, $method) {
            $isIt = str_ends_with($request->getUri()->getPath(), '/' . $method) || str_contains((string) $request->getBody(), "<string>{$method}</string>");

            return $isIt
                ? $next($request, $options)->then(static fn () => throw new ConnectException('cURL error 28: Operation timed out', $request))
                : $next($request, $options);
        });
    }

    public function test_a_contact_is_made_once_read_back_and_found_after_a_lost_answer(): void
    {
        $id = (string) random_int(1, 999999999);
        $made = app(WritesToOdoo::class)->perform($this->scope, $this->partner($id, 'Noura'));
        $this->assertSame([WriteResult::Done, null], [$made->result, $made->reason]);
        $this->assertSame($made->ref->id, app(WritesToOdoo::class)->perform($this->scope, $this->partner($id, 'Noura'))->ref->id);
        $this->assertSame('Noura', app(LinkBook::class)->lastAgreed($this->scope, new LocalRef('customer', $id), 'res.partner')['name']);

        $this->loseTheAnswerOf('create');
        $lost = app(WritesToOdoo::class)->perform($this->scope, $this->partner($id . '0', 'Sara'));
        $this->assertSame(WriteResult::FoundThere, $lost->result, (string) $lost->reason);
        $this->assertSame([1, 1], [$this->partnersOf($id), $this->partnersOf($id . '0')]);
    }

    public function test_what_odoo_refuses_and_a_company_that_is_not_ours(): void
    {
        $of = new LocalRef('customer', (string) random_int(1, 999999999));
        $nobody = $this->write('partners.create', 'res.partner', 'create', ['name' => false, 'company_id' => $this->scope->companyId], [['ref', '=', 'nobody-has-this']], static fn (): bool => false, $of);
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
        $this->app->tag(['lab.hearer'], HearingRun::HEARERS);

        $this->assertSame(['created' => 8], app(HearingRun::class)->run(evenIfNotDue: true));
        $this->assertEqualsCanonicalizing(array_map(static fn (int $one): string => $mark . $one, range(1, 8)), $taken);
        $this->assertSame(['as_before' => 8], app(HearingRun::class)->run(evenIfNotDue: true));
        $this->assertNull(OdooCursor::query()->where('model', 'res.partner')->sole()->reason);
    }
}
