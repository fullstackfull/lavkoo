<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\LegalEntity;
use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooConflict;
use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooHeard;
use App\Models\Odoo\OdooInstallation;
use App\Models\Odoo\OdooLink;
use App\Models\Odoo\OdooPolicy;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooStop;
use App\Models\Odoo\OdooTrailLine;
use App\Models\Odoo\OdooWriteRow;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\ProposesTies;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\TieProposal;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\Outbox;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\Engine\Ties;
use App\Services\Odoo\Engine\WaitingRoom;
use App\Services\Staff\StaffIntegrationRoutes;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\NumbersInvoicesPerCompany;
use Tests\Support\Odoo\HearsAlone;
use Tests\Support\Odoo\OdooInMemory;
use Tests\Support\Odoo\OpensOdooScopes;

/** The pages of the shops and Odoo. Opening one calls nobody and writes nothing; every press does what it says and is written in the trail. */
class TheCentreTest extends AdminPagesTestCase
{
    use HearsAlone;
    use BuildsOdooWorld;
    use NumbersInvoicesPerCompany;
    use OpensOdooScopes;

    private const KEY = 'a-key-nobody-may-see';

    private OdooInMemory $odoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-10 08:00:00 UTC');
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        $this->odoo = (new OdooInMemory(self::ODOO_HOST))->listen();
    }

    private function to(string $page, array|int $with = []): string
    {
        return route('admin.accounting.odoo.shops.' . $page, $with);
    }

    private function press(string $page, array|int $with = [], array $says = []): void
    {
        $this->forgetToasts();
        $this->from($this->to('index'))->post($this->to($page, $with), $says)->assertSessionHasNoErrors()->assertRedirect();
    }

    private function aPartThatHearsAndTies(): void
    {
        $this->app->instance('test.hearer', new class implements HearsOdoo {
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
                return [];
            }

            public function alsoChangesWith(): array
            {
                return [];
            }

            public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                return $record->values['name'] === 'Nameless' ? InboundResult::Refused : InboundResult::Created;
            }

            public function take(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                return InboundResult::NeedsTying;
            }
        });
        $this->onlyHears('test.hearer');
        $this->app->instance('test.ties', new class implements ProposesTies {
            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function type(): string
            {
                return 'customer';
            }

            public function model(): string
            {
                return 'res.partner';
            }

            public function untied(OdooScope $scope, string $search, int $limit): array
            {
                return [
                    new TieProposal(new LocalRef('customer', '7'), 'Certain <b>customer</b>', new RemoteRef('res.partner', 1), 'Their customer', 'same_tax_number', true),
                    new TieProposal(new LocalRef('customer', '8'), 'Doubtful customer', null, '', 'none', false),
                ];
            }

            public function mayTie(OdooScope $scope, string $localId, string $localLine): bool
            {
                return true;
            }
        });
        $this->app->tag(['test.ties'], Ties::TAG);
    }

    public function test_every_page_opens_before_anything_is_set_up_and_calls_nobody(): void
    {
        foreach (['index', 'connections.create', 'ties.index', 'waiting.index', 'trail'] as $page) {
            $this->get($this->to($page))->assertOk();
        }
        $this->get($this->to('index'))->assertSee(translate('odoo_no_connection_yet'))->assertSee($this->to('connections.create'));
        $this->assertSame([0, 0, 0], [OdooConnection::query()->count(), OdooScopeRow::query()->count(), OdooTrailLine::query()->count()], 'looking writes nothing');
        Http::assertNothingSent();
    }

    public function test_the_books_keep_their_page_and_lead_to_the_shops_once_the_tables_stand(): void
    {
        $this->get('/admin/accounting/odoo')->assertOk()->assertSee($this->to('index'));
        $this->assertSame(url('/admin/accounting/odoo'), route('admin.accounting.odoo.index'));
    }

    public function test_from_an_address_to_an_open_stream(): void
    {
        $this->aPartThatHearsAndTies();
        OdooInstallation::query()->update(['is_on' => false]);
        $this->odoo->put('res.partner', ['name' => 'Somebody', 'company_id' => 1]);
        $this->odoo->put('res.partner', ['name' => 'Nameless', 'company_id' => 1]);
        $this->press('turn', says: ['is_on' => 1, 'reason' => 'We begin']);

        $this->press('connections.store', says: ['name' => 'Shops', 'base_url' => self::ODOO_HOST, 'database' => '', 'login' => '', 'api_key' => self::KEY]);
        $account = SalesChannelAccount::query()->where('channel', OdooConnections::SHOP_CHANNEL)->sole();
        $this->get($this->to('connections.show', $account->id))->assertOk()->assertDontSee(self::KEY)->assertSee(translate('odoo_look_at_it'));
        $this->assertSame(0, OdooConnection::query()->whereNotNull('looked_at')->count(), 'nobody asked for it');

        $this->press('connections.look', $account->id);
        $this->get($this->to('connections.show', $account->id))->assertOk()->assertSee(translate('odoo_a_new_stream'));
        $this->press('connections.streams', $account->id, ['company_id' => 1]);
        $row = OdooScopeRow::query()->sole();
        $this->assertFalse($row->is_open);

        $decided = ['version' => 0, 'direction' => 'from_odoo', 'starts_on' => '2027-07-01', 'decides' => 'ask', 'batch_size' => 50, 'every_minutes' => 10, 'fields' => [['name' => 'email', 'direction' => 'off', 'decides' => ''], ['name' => '', 'direction' => '', 'decides' => '']]];
        $this->press('streams.decide', [$row->id, 'partners'], $decided);
        $this->assertSame(['email' => ['direction' => 'off']], OdooPolicy::query()->sole()->fields);
        $this->press('streams.decide', [$row->id, 'partners'], $decided);
        $this->assertToastContains(translate('odoo_somebody_changed_it_meanwhile'));

        $this->press('streams.open', $row->id, ['is_open' => 1, 'reason' => 'Ready']);
        $this->press('streams.accept', [$row->id, 'partners']);
        $this->assertNull(OdooPolicy::query()->sole()->previewed_at, 'nobody saw what it would do');
        $this->press('streams.preview', [$row->id, 'partners']);
        $this->get($this->to('streams.show', $row->id))->assertOk()
            ->assertSeeInOrder([translate('odoo_what_a_first_reading_would_do'), translate('odoo_would_be_made'), '1', translate('odoo_i_saw_it_begin')])->assertSee(translate('odoo_would_be_refused'));
        $this->assertSame(0, OdooHeard::query()->count(), 'a preview takes nothing in');
        $policy = OdooPolicy::query()->sole();
        $policy->update(['preview' => ['not_there' => ['product.packaging']] + $policy->preview]);
        $this->get($this->to('streams.show', $row->id))->assertOk()->assertSeeInOrder([translate('odoo_this_release_has_not'), 'product.packaging']);
        $this->press('streams.accept', [$row->id, 'partners']);
        $this->assertNotNull(OdooPolicy::query()->sole()->previewed_at);

        $this->get($this->to('index'))->assertOk()->assertSee($this->to('streams.show', $row->id));
        $this->get($this->to('trail'))->assertOk()->assertSee('We begin')->assertSee(translate('odoo_trail_preview_accepted'))->assertDontSee(self::KEY);
        $this->assertSame([], array_filter($this->odoo->records['res.partner'], static fn (array $record): bool => !in_array($record['name'], ['Somebody', 'Nameless'], true)), 'setting up wrote nothing in Odoo');
    }

    public function test_a_refusal_is_said_in_words(): void
    {
        $this->press('turn', says: ['is_on' => 1, 'reason' => 'We begin']);
        $this->press('connections.store', says: ['name' => 'Shops', 'base_url' => self::ODOO_HOST, 'api_key' => self::KEY]);
        $account = SalesChannelAccount::query()->sole();
        $this->press('connections.look', $account->id);
        $this->press('connections.streams', $account->id, ['company_id' => 1]);
        $this->press('connections.streams', $account->id, ['company_id' => 1]);
        $this->assertToastContains(translate('why_odoo_the_stream_is_there_already'));
        $this->from($this->to('index'))->post($this->to('connections.streams', $account->id), ['company_id' => 1, 'storefront_country' => 'XX'])->assertSessionHasErrors('storefront_country');
        $this->from($this->to('index'))->post($this->to('connections.store'), ['name' => 'No key', 'base_url' => 'not an address'])->assertSessionHasErrors(['base_url', 'api_key']);
        $this->from($this->to('index'))->post($this->to('connections.store'), ['name' => 'A slip', 'base_url' => 'not an address', 'api_key' => self::KEY])->assertSessionHasErrors('base_url');
        $this->assertSame('A slip', session()->getOldInput('name'));
        $this->assertStringNotContainsString(self::KEY, serialize(session()->all()), 'a key is kept sealed, and nowhere else');
    }

    public function test_a_stream_names_the_company_that_sells_where_the_shop_has_companies(): void
    {
        $this->runTheMigrationsOfInvoiceNumbers();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.legal_entities.enabled' => true]);
        $company = $this->aCompanyThatNumbersItsInvoices(country: 'SA', series: 'A');
        $this->press('turn', says: ['is_on' => 1, 'reason' => 'We begin']);
        $this->press('connections.store', says: ['name' => 'Shops', 'base_url' => self::ODOO_HOST, 'api_key' => self::KEY]);
        $account = SalesChannelAccount::query()->where('channel', OdooConnections::SHOP_CHANNEL)->sole();
        $this->press('connections.look', $account->id);

        $this->get($this->to('connections.show', $account->id))->assertOk()->assertSee(translate('odoo_choose_the_selling_company'));
        $this->from($this->to('index'))->post($this->to('connections.streams', $account->id), ['company_id' => 1])->assertSessionHasErrors('legal_entity_id');
        $this->assertSame(0, OdooScopeRow::query()->count());
        $this->press('connections.streams', $account->id, ['company_id' => 1, 'legal_entity_id' => $company->id]);
        $this->assertSame($company->id, OdooScopeRow::query()->sole()->legal_entity_id);
    }

    public function test_a_stream_from_before_the_companies_holds_their_papers_until_it_names_one(): void
    {
        $this->runTheMigrationsOfInvoiceNumbers();
        $scope = $this->openOdooScope(account: $this->odooEngineConnection());
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo);
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.legal_entities.enabled' => true]);
        $this->app->instance('test.teller', new class implements TellsOdoo {
            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function hears(): array
            {
                return ['somebody.bought'];
            }

            public function steps(OdooScope $scope, ShopEvent $event): iterable
            {
                return [];
            }
        });
        $this->app->tag(['test.teller'], Outbox::TELLERS);
        [$ours, $theirs] = [$this->aCompanyThatNumbersItsInvoices(country: 'SA', series: 'A'), $this->aCompanyThatNumbersItsInvoices(country: 'AE', series: 'B')];
        array_map(static fn (LegalEntity $company) => app(ShopOutbox::class)->record(new ShopEvent(
            domain: OdooDomain::Partners, name: 'somebody.bought', of: new LocalRef(type: 'customer', id: (string) $company->id), storefrontCountry: $company->country, legalEntityId: $company->id,
        )), [$ours, $theirs]);
        $reasons = static fn (): array => OdooEvent::query()->orderBy('id')->get()->map(static fn (OdooEvent $event): array => [$event->state, $event->reason])->all();

        app(TellingRun::class)->run();
        $this->assertSame([[OdooEvent::HELD, 'stream_names_no_company'], [OdooEvent::HELD, 'stream_names_no_company']], $reasons());

        $this->get($this->to('streams.show', $scope->id))->assertOk()->assertSee(translate('why_odoo_the_stream_names_no_company'));
        config(['gcc.staff.step_up.enabled' => true]);
        $this->get($this->to('streams.show', $scope->id))->assertOk()->assertSee('odoo-company-password', false);
        config(['gcc.staff.step_up.enabled' => false]);
        $this->press('streams.company', $scope->id, ['legal_entity_id' => $ours->id]);
        $this->post($this->to('streams.company', $scope->id), ['legal_entity_id' => $theirs->id]);
        $this->assertSame($ours->id, OdooScopeRow::query()->sole()->legal_entity_id, 'it is said once');

        $this->travel(11)->minutes();
        app(TellingRun::class)->run();
        $this->assertSame([[OdooEvent::TOLD, null], [OdooEvent::NEEDS_PERSON, 'another_company']], $reasons());
        $this->get($this->to('streams.show', $scope->id))->assertOk()->assertDontSee(translate('why_odoo_the_stream_names_no_company'));
    }

    public function test_the_connection_of_the_books_is_not_changed_from_here_and_no_other_kind_is_found(): void
    {
        $books = $this->odooEngineConnection();
        $this->get($this->to('connections.show', $books->id))->assertOk()->assertSee(translate('odoo_this_one_keeps_the_books'))->assertDontSee('name="api_key"', false);
        $this->post($this->to('connections.update', $books->id), ['name' => 'Mine', 'base_url' => 'https://elsewhere.example.com', 'api_key' => self::KEY])->assertNotFound();
        $other = $this->noonAccount();
        $this->get($this->to('connections.show', $other->id))->assertNotFound();
        $this->post($this->to('connections.look', $other->id))->assertNotFound();
    }

    public function test_a_stop_is_one_press_and_names_its_reason(): void
    {
        $scope = $this->openOdooScope($this->odooEngineConnection());
        $this->get($this->to('index'))->assertOk()->assertSee(translate('odoo_a_market'));
        $this->from($this->to('index'))->post($this->to('stop'), ['level' => 'everything'])->assertSessionHasErrors('reason');
        $this->press('stop', says: ['level' => 'everything', 'reason' => 'Prices look wrong']);
        $this->get($this->to('index'))->assertOk()->assertSee('Prices look wrong')->assertSee(translate('odoo_a_person_stopped_everything'));
        $this->press('lift', OdooStop::query()->sole()->id, ['reason' => 'Repaired']);
        $this->assertSame(0, OdooStop::query()->count());
        foreach (['scope' => (string) $scope->id, 'domain' => 'prices', 'direction' => 'to_odoo', 'account' => (string) $scope->accountId] as $level => $of) {
            $this->press('stop', says: ['level' => $level, 'of' => $of, 'reason' => 'One part']);
        }
        $this->get($this->to('index'))->assertOk()->assertSee(translate('odoo_domain_prices'));
        $this->get($this->to('streams.show', $scope->id))->assertOk()->assertDontSee(translate('odoo_stop_it_now'));
    }

    public function test_an_address_for_notices_is_shown_once(): void
    {
        $account = $this->odooEngineConnection();
        $this->press('connections.notices', $account->id);
        $address = session('odoo_notice_address');
        $this->get($this->to('connections.show', $account->id))->assertOk()->assertSee($address);
        $this->get($this->to('connections.show', $account->id))->assertOk()->assertDontSee($address);
        $this->delete($this->to('connections.notices.close', $account->id))->assertRedirect();
        $this->assertNull(OdooConnection::query()->where('account_id', $account->id)->value('notice_key'));
    }

    public function test_what_is_ticked_is_tied_and_a_tie_is_undone_with_a_reason(): void
    {
        $this->aPartThatHearsAndTies();
        $scope = $this->openOdooScope($this->odooEngineConnection());
        $remote = $this->odoo->put('res.partner', ['name' => 'Their customer', 'company_id' => 1]);
        $foreign = $this->odoo->put('res.partner', ['name' => 'Of another company', 'company_id' => 2]);
        $this->get($this->to('ties.index', ['part' => 'customer,res.partner']))->assertOk()->assertSee('Certain <b>customer</b>')->assertSee(translate('odoo_the_same_tax_number'));

        $pairs = [['tie' => 1, 'id' => '7', 'line' => '', 'remote' => $remote], ['tie' => 1, 'id' => '8', 'line' => '', 'remote' => $foreign], ['id' => '9', 'line' => '', 'remote' => $remote]];
        $this->press('ties.store', says: ['stream' => $scope->id, 'part' => 'customer,res.partner', 'pairs' => $pairs]);
        $this->assertToastContains(translate('why_odoo_it_belongs_to_another_company'));
        $tie = OdooLink::query()->sole();
        $this->assertSame('7', $tie->local_id);
        $this->get($this->to('ties.index', ['part' => 'customer,res.partner']))->assertOk()->assertSee($this->to('ties.destroy', $tie->id));
        $this->delete($this->to('ties.destroy', $tie->id), ['reason' => 'The wrong one'])->assertRedirect();
        $this->assertSame(0, OdooLink::query()->count());
    }

    public function test_every_kind_of_what_waits_is_shown_and_ended(): void
    {
        $scope = $this->openOdooScope($this->odooEngineConnection());
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::Both);
        $of = ['scope_id' => $scope->id, 'domain' => 'partners', 'local_type' => 'customer', 'local_id' => '7'];
        $event = OdooEvent::query()->create($of + ['name' => 'customer.changed', 'state' => OdooEvent::NEEDS_PERSON, 'reason' => 'odoo_refused_the_values']);
        $homeless = OdooEvent::query()->create(['scope_id' => null, 'local_id' => '8'] + $of + ['name' => 'customer.changed', 'state' => OdooEvent::NEEDS_PERSON, 'reason' => 'a_code_without_words']);
        $conflict = OdooConflict::query()->create($of + ['field' => 'name', 'agreed' => '"Before"', 'here' => '"Here"', 'there' => '"There"', 'model' => 'res.partner', 'remote_id' => 1, 'state' => 'open']);

        $this->get($this->to('index'))->assertOk()->assertSee(translate('odoo_events_that_found_no_way'));
        $page = $this->get($this->to('waiting.index', ['kind' => 'events']))->assertOk();
        $page->assertSee(translate('why_odoo_it_refused_the_values'))->assertSee('a_code_without_words')->assertSee(translate('odoo_it_belongs_here'));
        $this->press('waiting.event', $event->id, ['do' => 'leave', 'reason' => 'A test customer']);
        $this->press('waiting.event', $homeless->id, ['do' => 'stream', 'stream' => $scope->id]);
        $this->assertSame([OdooEvent::LEFT_OUT, $scope->id], [$event->fresh()->state, $homeless->fresh()->scope_id]);

        $this->get($this->to('waiting.index', ['kind' => 'conflicts']))->assertOk()->assertSee('There');
        $this->press('waiting.conflict', $conflict->id, ['wins' => 'odoo', 'shown' => str_repeat('0', 64)]);
        $this->assertToastContains(translate('odoo_it_stands_differently_now'));
        $this->press('waiting.conflict', $conflict->id, ['wins' => 'odoo', 'shown' => WaitingRoom::shown($conflict->fresh())]);
        $this->assertToastContains(translate('saved'));
    }

    public function test_an_approval_and_a_write_whose_answer_was_lost_are_answered_on_the_page(): void
    {
        $scope = $this->openOdooScope($this->odooEngineConnection());
        $of = ['scope_id' => $scope->id, 'name' => 'partners.create', 'local_type' => 'customer'];
        [$given, $refused] = array_map(static fn (string $id): OdooApproval => OdooApproval::query()->create($of + ['local_id' => $id, 'kind' => 'large_amount', 'digest' => str_repeat($id, 64), 'amount' => 1500, 'currency' => 'SAR']), ['1', '2']);
        $lost = OdooWriteRow::query()->create($of + ['local_id' => '3', 'domain' => 'partners', 'model' => 'res.partner', 'method' => 'create', 'digest' => str_repeat('3', 64), 'state' => OdooWriteRow::UNKNOWN, 'reason' => 'odoo_answer_was_lost', 'sent_at' => now()]);

        $this->get($this->to('waiting.index'))->assertOk()->assertSee('large_amount')->assertSee('1,500');
        $this->press('waiting.approval', $given->id, ['is_given' => 1]);
        $this->from($this->to('index'))->post($this->to('waiting.approval', $refused->id), ['is_given' => 0])->assertSessionHasErrors('reason');
        $this->press('waiting.approval', $refused->id, ['is_given' => 0, 'reason' => 'Too much']);
        $this->assertSame(['given', 'refused'], [$given->fresh()->state, $refused->fresh()->state]);

        $this->get($this->to('waiting.index', ['kind' => 'unknown']))->assertOk()->assertSee(translate('why_odoo_the_answer_was_lost'));
        $this->from($this->to('index'))->post($this->to('waiting.unknown', $lost->id), ['is_there' => 1, 'reason' => 'I saw it'])->assertSessionHasErrors('remote_id');
        $this->press('waiting.unknown', $lost->id, ['is_there' => 0, 'reason' => 'Looked by name and by phone']);
        $this->assertSame(OdooWriteRow::NOT_DONE, $lost->fresh()->state);
        $this->get($this->to('trail'))->assertOk()->assertSee('Too much')->assertSee('Looked by name and by phone');
    }

    public function test_who_reaches_it_and_what_asks_for_the_password_again(): void
    {
        $asks = [];
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (!str_starts_with($name, 'admin.accounting.odoo.shops.')) {
                continue;
            }
            $middleware = $route->gatherMiddleware();
            $this->assertSame([], array_diff(['admin', 'module:operational_costs', ScopeIntegrationsToStaffCountries::class], $middleware), $name);
            $this->assertSame(['unavailable'], StaffIntegrationRoutes::ruleOf($route->getControllerClass(), $route->getActionMethod()), $name . ' is for all the markets together');
            if (in_array('admin_step_up', $middleware, true)) {
                $asks[] = substr($name, strlen('admin.accounting.odoo.shops.'));
            }
        }
        sort($asks);
        $this->assertSame([
            'connections.another', 'connections.destroy', 'connections.notices', 'connections.store', 'connections.update', 'connections.writes', 'lift', 'settle',
            'streams.accept', 'streams.company', 'streams.decide', 'streams.open', 'turn', 'waiting.approval',
        ], $asks, 'a stop asks for nothing');
    }

    public function test_the_pages_say_what_to_run_while_the_tables_are_not_there(): void
    {
        Schema::drop('odoo_installations');
        Installation::forget();
        foreach (['index', 'ties.index', 'waiting.index', 'trail', 'connections.create'] as $page) {
            $this->get($this->to($page))->assertOk()->assertSee('create_the_odoo_engine');
        }
        $this->get('/admin/accounting/odoo')->assertOk()->assertDontSee($this->to('index'));
    }
}
