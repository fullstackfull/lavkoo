<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\CarrierAccount;
use App\Models\IntegrationSetting;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\OperationGate;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\Decision\Data\DocumentedRoad;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ExternalOperations;
use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderHttp;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\CarrierSimulator;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\Fulfillment\SimulatedConnector;

/** An account is a row with its own keys, roles, operations and roads; a new one may do nothing, and an old one goes on as it did. */
class AnAccountIsARowTest extends FulfillmentTestCase
{
    use OpensCarrierAccounts;

    private WhatAnAccountMayDo $may;

    private StandingOfAccounts $standing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carrierAccountTables();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        config(['fulfillment.providers.bosta.secret_keys' => ['api_key'], 'fulfillment.providers.m5azn.secret_keys' => ['api_key']]);
        $this->may = app(WhatAnAccountMayDo::class);
        $this->standing = app(StandingOfAccounts::class);
    }

    public function test_a_shop_that_wrote_nothing_is_asked_nothing(): void
    {
        getWebConfig(name: 'carrier_accounts_began');
        $old = new AccountOfACompany(provider: 'm5azn', id: 0);
        $connections = app(ProviderConnectionManager::class);
        DB::enableQueryLog();
        $standing = $this->standing->of($old);
        $this->assertTrue($standing->road('SA', 'SA')->isOpen);
        $this->assertSame([], CarrierAccountBook::of('bosta')->accounts());
        $asked = array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'carrier_account'));

        $this->assertSame([], $asked);
        $this->assertCount(1, $connections->accounts(ProviderCode::M5azn));
    }

    public function test_an_old_account_goes_on_by_its_configuration(): void
    {
        $this->enableProvider(ProviderCode::M5azn);
        $standing = $this->standing->of(new AccountOfACompany(provider: 'm5azn', id: IntegrationSetting::query()->value('id')));

        $road = $standing->road('SA', 'SA');
        $this->assertTrue($road->isOpen && $road->isAsBefore && $road->takesCash);
        $this->assertNull($road->chosen);
        $this->assertFalse($standing->road('SA', 'EG')->isOpen);
        $this->assertSame(OperationMode::ByItself, $standing->modeOf(CarrierOperation::OrderPreparing));
        $this->assertSame([], $standing->whyNotInRole(CarrierRole::Supply, null));
    }

    public function test_a_road_the_owner_closed_never_falls_back_to_the_configuration(): void
    {
        $this->enableProvider(ProviderCode::M5azn);
        $old = new AccountOfACompany(provider: 'm5azn', id: IntegrationSetting::query()->value('id'));
        $this->may->chooseRoad($old, 'SA', 'SA', isOpen: false);

        $road = $this->standing->of($old)->road('SA', 'SA');
        $this->assertFalse($road->isOpen);
        $this->assertContains('the_owner_closed_this_road', array_column($road->reasons, 'key'));
    }

    public function test_a_new_account_has_no_road_no_role_and_no_operation(): void
    {
        SimulatedConnector::as('bosta');
        $account = $this->carrierAccount('bosta', 'First');
        config(['fulfillment.providers.bosta.routes' => ['EG:EG', '*:*']]);

        $standing = $this->standing->of($account);
        $this->assertFalse($standing->road('EG', 'EG')->isOpen);
        $this->assertNotSame([], $standing->whyNotInRole(CarrierRole::DeliveryInside, null));
        foreach (CarrierOperation::cases() as $operation) {
            $this->assertSame(OperationMode::Closed, $standing->modeOf($operation), $operation->value);
        }
        $this->assertFalse($standing->config->bool('dispatch_enabled', true));
        $this->assertTrue($standing->config->bool('dry_run'));
    }

    public function test_a_road_is_open_only_where_all_three_facts_say_yes(): void
    {
        $connector = SimulatedConnector::as('bosta');
        $connector->roads = [new DocumentedRoad(branch: 'EG', from: 'EG', to: 'EG', evidence: SimulatedConnector::readHere())];
        $account = $this->carrierAccount('bosta', 'First');
        $isOpen = fn (): bool => $this->standing->of($account)->road('eg', ' EG ')->isOpen;

        $this->assertTrue($this->standing->of($account)->road('EG', 'EG')->termsSay);
        $this->assertFalse($isOpen());
        $this->may->chooseRoad($account, 'EG', 'EG', isOpen: true);
        $this->assertFalse($isOpen());
        $this->may->writeRoad($account, 'EG', 'EG', ['is_proved' => true]);
        $this->assertTrue($isOpen());
        $this->assertFalse($this->standing->of($account)->road('EG', 'EG')->takesCash);
        $this->may->writeRoad($account, 'EG', 'EG', ['valid_until' => now()->subDay()->toDateString()]);
        $this->assertFalse($isOpen());
        $this->may->writeRoad($account, 'EG', 'EG', ['valid_until' => now()->toDateString()]);
        $this->assertTrue($isOpen());
    }

    public function test_a_service_has_its_own_road_and_a_no_of_the_account_stands_above_it(): void
    {
        SimulatedConnector::as('bosta', services: [new CarrierService('shipping', 's'), new CarrierService('fulfilment', 'f')]);
        $account = $this->carrierAccount('bosta', 'First');
        $this->opensRoad($account, 'EG', 'EG', service: 'shipping', cash: true);

        $this->assertTrue($this->standing->of($account)->road('EG', 'EG', 'shipping')->takesCash);
        $this->assertFalse($this->standing->of($account)->road('EG', 'EG', 'fulfilment')->isOpen);
        $this->assertSame(OperationMode::Closed, $this->standing->of($account)->modeOf(CarrierOperation::BookParcel, 'fulfilment'));
        $this->may->chooseRoad($account, 'EG', 'EG', isOpen: false);
        $this->assertFalse($this->standing->of($account)->road('EG', 'EG', 'shipping')->isOpen);
    }

    public function test_two_accounts_in_one_branch_never_share_a_key(): void
    {
        SimulatedConnector::as('bosta');
        $one = $this->carrierAccount('bosta', 'One', secrets: ['api_key' => 'key-of-one']);
        $two = $this->carrierAccount('bosta', 'Two', secrets: ['api_key' => 'key-of-two']);
        $connections = app(ProviderConnectionManager::class);
        $bosta = app(ProviderRegistry::class)->declared('bosta');

        foreach ([[$one, 'key-of-one'], [$two, 'key-of-two']] as [$account, $key]) {
            $this->assertSame($key, $connections->forAccount(ProviderAccount::recorded(provider: $bosta, id: $account->id, country: 'EG'))->config($bosta)->secret('api_key'));
        }
        $this->assertGreaterThanOrEqual(CarrierAccount::FIRST_NUMBER, $one->id);
        $this->assertStringNotContainsString('key-of', CarrierAccount::query()->get()->toJson() . DB::table('carrier_accounts')->get()->toJson());
        $this->assertStringNotContainsString('key-of', DB::table('audit_logs')->get()->toJson());
    }

    public function test_a_company_that_stood_before_has_further_accounts_beside_its_own(): void
    {
        SimulatedConnector::as('m5azn', country: 'AE');
        $this->enableProvider(ProviderCode::M5azn, secrets: ['api_key' => 'old']);
        $emirates = $this->carrierAccount('m5azn', 'Emirates', branch: 'AE', facts: ['catalogue_currency' => 'AED'], secrets: ['api_key' => 'new']);
        $connections = app(ProviderConnectionManager::class);

        $this->assertSame('old', $connections->config(ProviderCode::M5azn)->secret('api_key'));
        $this->assertSame('old', $connections->config(ProviderCode::M5azn, 'AE')->secret('api_key'), 'A country never picks one of the new accounts.');
        $this->assertSame(['old', 'new'], array_map(static fn (ProviderConfig $config): ?string => $config->secret('api_key'), $connections->accounts(ProviderCode::M5azn)));
        $named = ProviderAccount::recorded(provider: ProviderCode::M5azn, id: $emirates->id, country: 'AE');
        $this->assertSame('new', $connections->forAccount($named)->config(ProviderCode::M5azn)->secret('api_key'));
        $this->expectException(ProviderAccountMissingException::class);
        $connections->forAccount(ProviderAccount::recorded(provider: ProviderCode::M5azn, id: $emirates->id + 7, country: 'AE'))->config(ProviderCode::M5azn);
    }

    public function test_a_stopped_account_books_nothing_new_and_is_still_followed(): void
    {
        SimulatedConnector::as('bosta');
        $account = $this->carrierAccount('bosta', 'First');
        $this->opensRoad($account, 'EG', 'EG');
        $this->may->setMode($account, CarrierOperation::Track, OperationMode::ReadOnly);
        $this->may->setMode($account, CarrierOperation::CancelParcel, OperationMode::ByItself);
        CarrierAccountBook::of('bosta')->stop($account->id, 'too many lost', by: 1);

        $standing = $this->standing->of($account);
        $this->assertSame(OperationMode::Closed, $standing->modeOf(CarrierOperation::BookParcel));
        $this->assertSame(OperationMode::ReadOnly, $standing->modeOf(CarrierOperation::Track));
        $this->assertSame(OperationMode::ByItself, $standing->modeOf(CarrierOperation::CancelParcel));
        $this->assertSame(['new_bookings_of_this_account_are_stopped'], array_column($standing->whyItCannotBook(), 'key'));
    }

    public function test_a_role_the_company_does_not_offer_cannot_be_given(): void
    {
        SimulatedConnector::as('bosta', waiting: [CarrierRole::Storage], roles: [CarrierRole::DeliveryInside, CarrierRole::Storage]);
        $account = $this->carrierAccount('bosta', 'First');
        $this->may->giveRole($account, CarrierRole::DeliveryInside, isGiven: true);
        $this->assertSame([], $this->standing->of($account)->whyNotInRole(CarrierRole::DeliveryInside, null));
        $this->assertNotSame([], $this->standing->of($account)->whyNotInRole(CarrierRole::Tracking, null), 'One role never brings another.');

        foreach ([CarrierRole::Supply, CarrierRole::Storage] as $role) {
            try {
                $this->may->giveRole($account, $role, isGiven: true);
                $this->fail($role->value);
            } catch (NotAllowed $refused) {
                $this->assertNotSame('', $refused->getMessage());
            }
        }
        $this->may->proveRole($account, CarrierRole::Storage, isProved: true, proof: 'contract page 3', on: '2027-01-01');
        $this->may->giveRole($account, CarrierRole::Storage, isGiven: true);
        $this->assertSame([], $this->standing->of($account)->whyNotInRole(CarrierRole::Storage, null));
    }

    public function test_what_is_closed_or_waits_does_not_leave(): void
    {
        SimulatedConnector::as('bosta', calls: ['book_parcel' => ['bosta_book'], 'track' => ['bosta_track']]);
        config(['fulfillment.providers.bosta.operations' => ['bosta_book' => ['write', ['POST']], 'bosta_track' => ['read', ['GET']], 'aramex_book' => ['read', ['POST']]]]);
        $address = SimulatedConnector::addressOf('bosta', CarrierEnvironment::Test);
        $simulator = CarrierSimulator::start([$address], static fn (Request $request): ?string => $request->header('Authorization')[0] ?? null);
        $simulator->account($address, 'k1');
        $simulator->on('book', 'POST', '/deliveries', static function (array &$account): array {
            $account['parcels'] = ($account['parcels'] ?? 0) + 1;

            return ['number' => $account['parcels']];
        });
        $account = $this->carrierAccount('bosta', 'First');
        $bosta = app(ProviderRegistry::class)->declared('bosta');
        $book = fn () => app(ProviderHttp::class)->send(provider: $bosta, operation: 'bosta_book', method: 'POST', url: $address . '/deliveries', headers: ['Authorization' => 'k1'], json: ['a' => 1], accountId: $account->id);
        $gate = app(OperationGate::class);

        foreach ([OperationMode::Closed, OperationMode::Simulated] as $mode) {
            $this->may->setMode($account, CarrierOperation::BookParcel, $mode);
            $this->assertRefused(NotAllowed::class, fn () => $gate->mustBeOpen($account, CarrierOperation::BookParcel, isApproved: true));
            $this->assertRefused(ProviderUnavailableException::class, $book);
        }
        $this->may->setMode($account, CarrierOperation::BookParcel, OperationMode::AfterApproval);
        $this->assertRefused(NotAllowed::class, fn () => $gate->mustBeOpen($account, CarrierOperation::BookParcel));
        $gate->mustBeOpen($account, CarrierOperation::BookParcel, isApproved: true);
        $this->assertSame([], $simulator->calls);

        $this->assertTrue($book()->ok());
        $simulator->loseAnswerOf('book');
        $this->assertSame(HttpResult::AMBIGUOUS, $book()->kind);
        $simulator->dropBefore('book');
        $this->assertSame(HttpResult::AMBIGUOUS, $book()->kind);
        $this->assertSame(2, $simulator->facts($address, 'k1')['parcels']);
        $this->assertSame(2, $simulator->callsTo('book', 'k1'));

        config(['fulfillment.external_writes_enabled' => false]);
        $this->assertRefused(ProviderUnavailableException::class, $book);
        $this->assertTrue(ExternalOperations::isWrite(operation: 'aramex_book', method: 'POST'), 'A company never classes the call of another.');
    }

    private function assertRefused(string $with, callable $does): void
    {
        try {
            $does();
        } catch (\Throwable $thrown) {
            $this->assertInstanceOf($with, $thrown, (string) $thrown);

            return;
        }
        $this->fail('It was not refused.');
    }
}
