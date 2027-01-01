<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Http\Middleware\EnsureLogisticsRight;
use App\Models\AuditLog;
use App\Models\CarrierAccount;
use App\Services\Fulfillment\Centre\CompaniesOfTheShop;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fulfillment\SimulatedConnector;

/** An account is opened closed, given its work by name, and stopped with one press. Opening a page or saving one asks no company anything. */
class TheAccountsOfShippingCompaniesTest extends WhoShipsTestCase
{
    public function test_the_card_says_who_changed_what_and_never_a_key(): void
    {
        $account = $this->carrierAccount('bosta', 'Bosta Cairo');
        $this->post($this->at($account, 'update'), ['name' => 'Bosta of the delta', 'contract_number' => 'EG-7']);
        $this->post($this->at($account, 'keys'), ['secrets' => ['api_key' => 'made-up-key-of-a-test']]);

        $page = $this->get($this->at($account, 'account'))->assertOk();

        $page->assertSee(translate('the_account_was_changed'))->assertSee(translate('contract_number'))->assertDontSee('made-up-key-of-a-test');
        $this->assertContains(translate('keys_of_the_account'), array_column($page->viewData('history'), 'more'));
        $this->assertNotContains('', array_column($page->viewData('history'), 'who'));
    }

    public function test_before_the_tables_are_there_the_page_says_what_to_run(): void
    {
        Schema::drop('carrier_account_roads');
        app(TablesOfTheShop::class)->forget();

        $this->get(route('admin.fulfillment-providers.who-ships.index'))->assertStatus(503)->assertSee('2027_09_10_100000_create_the_accounts_of_the_carriers');
    }

    public function test_the_companies_stand_by_name_and_a_new_one_is_not_assigned(): void
    {
        $this->carrierAccount('bosta', 'Cairo account');

        $html = $this->get(route('admin.fulfillment-providers.who-ships.index'))->assertOk()
            ->assertSee(translate('account_stands_unassigned'))->assertSee(translate('this_company_has_no_account_yet'))->assertSee('Cairo account')->getContent();

        preg_match_all('/id="company-([a-z0-9_]+)"/', $html, $found);
        $labels = array_map(static fn (string $code): string => mb_strtolower((string) config("fulfillment.providers.{$code}.label", $code)), $found[1]);
        $sorted = $labels;
        natcasesort($sorted);
        $this->assertSame(array_values($sorted), $labels);
        Http::assertNothingSent();
    }

    public function test_an_account_is_opened_switched_off_with_no_work_and_no_road(): void
    {
        $this->post(route('admin.fulfillment-providers.who-ships.store'), ['branch' => 'bosta:EG', 'name' => 'Cairo', 'environment' => 'test', 'storefront_country' => ''])->assertSessionHasNoErrors()->assertRedirect();

        $row = CarrierAccount::sole();
        $standing = $this->standing(new AccountOfACompany('bosta', $row->id));
        $this->assertFalse($row->enabled);
        $this->assertNotSame([], $standing->whyNotInRole(CarrierRole::DeliveryInside, null));
        $this->assertFalse($standing->road('EG', 'EG')->isOpen);
        $this->assertSame(OperationMode::Closed, $standing->modeOf(CarrierOperation::BookParcel));
        Http::assertNothingSent();
    }

    public function test_a_branch_the_company_does_not_have_opens_nothing(): void
    {
        $this->post(route('admin.fulfillment-providers.who-ships.store'), ['branch' => 'bosta:SA', 'name' => 'x', 'environment' => 'test'])->assertSessionHasErrors('branch');

        $this->assertSame(0, CarrierAccount::count());
    }

    public function test_the_card_shows_what_is_missing_and_never_a_key(): void
    {
        $account = $this->carrierAccount('bosta', 'Cairo', secrets: ['api_key' => self::KEY]);

        $this->get($this->at($account, 'account'))->assertOk()
            ->assertSee('name="secrets[api_key]"', false)->assertDontSee(self::KEY)
            ->assertSee(translate('step_the_contract_was_seen'))->assertSee(translate('stop_new_bookings_now'));
        Http::assertNothingSent();
    }

    public function test_saving_the_card_keeps_the_facts_and_writes_them_down_without_a_key(): void
    {
        $account = $this->carrierAccount('bosta', 'Cairo', secrets: ['api_key' => self::KEY]);

        $this->post($this->at($account, 'update'), ['name' => 'Cairo two', 'contract_number' => 'C-9', 'cash_currency' => 'egp'])->assertSessionHasNoErrors();
        $this->post($this->at($account, 'keys'), ['secrets' => ['api_key' => 'another-SECRET-1']])->assertSessionHasNoErrors();

        $row = $this->row($account);
        $this->assertSame(['Cairo two', 'C-9', 'EGP'], [$row->name, $row->contract_number, $row->cash_currency]);
        $this->assertSame('another-SECRET-1', $this->standing($account)->config->secret('api_key'));
        $lines = AuditLog::query()->get()->toJson();
        $this->assertStringContainsString('Cairo two', $lines);
        $this->assertStringNotContainsString('another-SECRET-1', $lines);
        $this->assertStringNotContainsString(self::KEY, $lines);
        Http::assertNothingSent();
    }

    public function test_a_company_without_a_link_answers_a_look_honestly_and_nothing_is_sent(): void
    {
        $account = $this->carrierAccount('bosta', 'Cairo');

        $this->post($this->at($account, 'check'))->assertRedirect();

        $row = $this->row($account);
        $this->assertFalse($row->check_passed);
        $this->assertNotNull($row->checked_at);
        Http::assertNothingSent();
    }

    public function test_one_press_stops_new_bookings_and_leaves_cancelling_and_following(): void
    {
        $account = $this->carrierAccount('bosta', 'Cairo');
        $this->opensRoad($account, 'EG', 'EG');
        $this->post($this->at($account, 'work.operations'), ['modes' => ['cancel_parcel' => 'by_itself', 'track' => 'read_only']])->assertSessionHasNoErrors();

        $this->post($this->at($account, 'stop'), ['because' => 'The parcels arrive broken'])->assertSessionHasNoErrors();

        $standing = $this->standing($account);
        $this->assertSame(OperationMode::Closed, $standing->modeOf(CarrierOperation::BookParcel));
        $this->assertSame(OperationMode::ByItself, $standing->modeOf(CarrierOperation::CancelParcel));
        $this->assertSame(OperationMode::ReadOnly, $standing->modeOf(CarrierOperation::Track));
        $this->get($this->at($account, 'account'))->assertSee('The parcels arrive broken')->assertSee(translate('let_bookings_go_on'));

        $this->post($this->at($account, 'go-on'));
        $this->assertSame(OperationMode::ByItself, $this->standing($account)->modeOf(CarrierOperation::BookParcel));
    }

    public function test_work_is_given_by_name_for_one_service_and_what_the_company_does_not_offer_says_why(): void
    {
        $this->bosta = SimulatedConnector::as('bosta', services: $this->bosta->describe()->services, waiting: [CarrierRole::CashAtTheDoor], roles: [CarrierRole::DeliveryInside, CarrierRole::CashAtTheDoor]);
        $account = $this->carrierAccount('bosta', 'Cairo');

        $this->get($this->at($account, 'work', ['service' => 'shipping']))->assertOk()
            ->assertSee($this->standing($account)->whyRoleCannotBeChosen(CarrierRole::Storage, 'shipping')->text())
            ->assertSee($this->standing($account)->whyRoleCannotBeChosen(CarrierRole::CashAtTheDoor, 'shipping')->text());
        $this->post($this->at($account, 'work.roles', ['service' => 'shipping']), ['roles' => ['delivery_inside']])->assertSessionHasNoErrors();

        $this->assertSame([], $this->standing($account)->whyNotInRole(CarrierRole::DeliveryInside, 'shipping'));
        $this->assertNotSame([], $this->standing($account)->whyNotInRole(CarrierRole::DeliveryInside, 'fulfilment'));

        $this->post($this->at($account, 'work.roles', ['service' => 'shipping']), ['roles' => ['delivery_inside', 'storage']]);
        $this->assertNotSame([], $this->standing($account)->whyNotInRole(CarrierRole::Storage, 'shipping'));

        $this->post($this->at($account, 'work.roles', ['service' => 'shipping']), []);
        $this->assertNotSame([], $this->standing($account)->whyNotInRole(CarrierRole::DeliveryInside, 'shipping'));
    }

    public function test_one_heap_of_switches_leaves_the_others_alone(): void
    {
        $account = $this->carrierAccount('bosta', 'Cairo');
        $this->post($this->at($account, 'work.operations'), ['modes' => ['book_parcel' => 'after_approval', 'cancel_parcel' => 'by_itself', 'track' => 'read_only']]);

        $this->post($this->at($account, 'work.operations'), ['modes' => ['book_parcel' => 'closed']])->assertSessionHasNoErrors();

        $standing = $this->standing($account);
        $this->assertSame([OperationMode::Closed, OperationMode::ByItself, OperationMode::ReadOnly], array_map($standing->modeOf(...), [CarrierOperation::BookParcel, CarrierOperation::CancelParcel, CarrierOperation::Track]));
    }

    public function test_a_road_keeps_its_three_facts_apart_and_cash_is_a_choice_of_its_own(): void
    {
        $account = $this->carrierAccount('bosta', 'Cairo');
        $known = ['from' => 'EG', 'to' => 'EG', 'terms_say' => 'yes', 'terms_source' => 'https://carrier.example.test/docs', 'is_proved' => 'yes', 'proof' => 'The contract, page 4', 'cash_terms_say' => 'yes', 'cash_is_proved' => 'yes', 'cash_proof' => 'page 5', 'cash_currency' => 'egp', 'most_cash' => '9000'];

        $this->post($this->at($account, 'roads.write'), $known)->assertSessionHasNoErrors();
        $this->assertFalse($this->standing($account)->road('EG', 'EG')->isOpen);

        $this->post($this->at($account, 'roads.choose'), ['from' => 'EG', 'to' => 'EG', 'what' => 'road', 'is_open' => 1])->assertSessionHasNoErrors();
        $road = $this->standing($account)->road('EG', 'EG');
        $this->assertTrue($road->isOpen);
        $this->assertFalse($road->takesCash);

        $this->post($this->at($account, 'roads.choose'), ['from' => 'EG', 'to' => 'EG', 'what' => 'cash', 'is_open' => 1]);
        $this->assertFalse($this->standing($account)->road('EG', 'EG')->takesCash, 'nobody proved that the account pays out its cash');
        $this->provesCash('bosta', $account->id);
        $this->assertTrue($this->standing($account)->road('EG', 'EG')->takesCash);
        $this->get($this->at($account, 'roads'))->assertOk()->assertSee('The contract, page 4')->assertSee(translate('cash_at_the_door'));
    }

    public function test_an_account_that_stood_before_keeps_its_own_page_and_its_way(): void
    {
        $old = collect(app(CompaniesOfTheShop::class)->all())->firstWhere('code', 'm5azn')['accounts'][0]['standing'];

        $this->get($this->at($old->account, 'account'))->assertRedirect(route('admin.fulfillment-providers.show', 'm5azn'));
        $this->get($this->at($old->account, 'work'))->assertOk();
        $this->get($this->at($old->account, 'roads'))->assertOk();
        $this->post($this->at($old->account, 'update'), ['name' => 'x'])->assertNotFound();
        $this->assertSame([], $this->standing($old->account)->whyNotInRole(CarrierRole::Supply, null));
    }

    public function test_an_account_of_another_company_or_none_is_not_found(): void
    {
        $account = $this->carrierAccount('bosta', 'Cairo');

        $this->get(route('admin.fulfillment-providers.who-ships.account', ['mylerz', $account->id]))->assertNotFound();
        $this->get(route('admin.fulfillment-providers.who-ships.account', ['nobody', $account->id]))->assertNotFound();
        $this->get(route('admin.fulfillment-providers.who-ships.work', ['bosta', $account->id + 1]))->assertNotFound();
    }

    #[DataProvider('steps')]
    public function test_every_step_asks_for_its_right_though_the_standing_pages_do_not_yet(string $page, LogisticsRight $needed, array $sent): void
    {
        $account = $this->carrierAccount('bosta', 'Cairo');
        $before = $this->kept();

        $this->asAnEmployeeWith('3rd_party_setup', ...array_diff(array_keys(LogisticsRight::all()), [$needed->value]));
        $this->post($this->at($account, $page), $sent)->assertRedirect(route('admin.fulfillment-providers.index'));
        $this->assertSame($before, $this->kept());

        $this->asAnEmployeeWith('3rd_party_setup', $needed->value);
        $this->post($this->at($account, $page), $sent)->assertSessionHasNoErrors();
        $this->assertNotSame($before, $this->kept());
    }

    public static function steps(): array
    {
        return [
            'the card' => ['update', LogisticsRight::Accounts, ['name' => 'Another']],
            'a key' => ['keys', LogisticsRight::Secrets, ['secrets' => ['api_key' => 'typed']]],
            'the contract' => ['contract', LogisticsRight::Accounts, ['proof' => 'page 4']],
            'off' => ['turn', LogisticsRight::Accounts, ['enabled' => 0]],
            'the stop' => ['stop', LogisticsRight::Accounts, ['because' => 'why not']],
            'a role' => ['work.roles', LogisticsRight::Accounts, ['roles' => ['delivery_inside']]],
            'an operation' => ['work.operations', LogisticsRight::Accounts, ['modes' => ['track' => 'read_only']]],
            'a road' => ['roads.choose', LogisticsRight::Accounts, ['from' => 'EG', 'to' => 'EG', 'what' => 'road', 'is_open' => 1]],
        ];
    }

    public function test_every_route_that_changes_something_names_its_right(): void
    {
        $changing = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route): bool => str_starts_with((string) $route->getName(), 'admin.fulfillment-providers.who-ships.') && !in_array('GET', $route->methods(), true));

        $this->assertGreaterThan(10, $changing->count());
        foreach ($changing as $route) {
            $this->assertNotEmpty(array_filter($route->gatherMiddleware(), static fn (mixed $one): bool => is_string($one) && str_starts_with($one, EnsureLogisticsRight::class . ':')), $route->getName());
        }
    }

    private function kept(): string
    {
        return collect(['carrier_accounts', 'carrier_account_roles', 'carrier_account_operations', 'carrier_account_roads'])
            ->map(static fn (string $table): string => DB::table($table)->get()->map(static fn (object $row): array => array_diff_key((array) $row, ['created_at' => 1, 'updated_at' => 1]))->toJson())->implode('|');
    }
}
