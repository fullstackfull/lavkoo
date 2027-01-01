<?php

namespace Tests\Feature\Fulfillment\Aramex;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Models\DirectParcel;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexClient;
use App\Services\Fulfillment\Providers\Aramex\AramexOperation;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Providers\Aramex\AramexPickups;
use App\Services\Fulfillment\Providers\Aramex\AramexPlanner;
use App\Services\Fulfillment\Providers\Aramex\AramexSweep;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Support\ExternalOperations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fulfillment\AramexSimulator;

/** Shut means that nothing is asked, whatever else is written in the account. */
class AnAccountOfAramexIsShutUntilOpenedTest extends AramexTestCase
{
    /** @return array<string, array{0: AramexOperation}> */
    public static function operations(): array
    {
        return array_column(array_map(static fn (AramexOperation $operation): array => [$operation->value, [$operation]], AramexOperation::cases()), 1, 0);
    }

    #[DataProvider('operations')]
    public function test_a_shut_account_asks_nothing(AramexOperation $operation): void
    {
        $account = $this->accountOf(open: []);

        $this->expectExceptionMessage('is not open on account');
        try {
            app(AramexClient::class)->ask($account, $operation);
        } finally {
            $this->assertSame([], $this->aramex->calls);
        }
    }

    #[DataProvider('operations')]
    public function test_every_operation_is_registered_with_the_guard_of_what_leaves_the_host(AramexOperation $operation): void
    {
        $writes = [AramexOperation::ReserveNumber, AramexOperation::CreateShipment, AramexOperation::CreatePickup, AramexOperation::CancelPickup];

        $this->assertSame(in_array($operation, $writes, true), ExternalOperations::isWrite($operation->value, 'POST'));
    }

    public function test_while_writing_outward_is_off_no_shipment_is_made_even_on_an_open_account(): void
    {
        $account = $this->accountThatSends();
        config(['fulfillment.external_writes_enabled' => false]);

        $answer = rescue(static fn () => app(AramexClient::class)->ask($account, AramexOperation::CreateShipment, ['Shipments' => null]), null, false);

        $this->assertNotTrue($answer?->ok());
        $this->assertSame(0, $this->aramex->callsTo('CreateShipments'));
    }

    public function test_a_new_account_has_nothing_open_and_no_road(): void
    {
        $new = CarrierAccountBook::of(AramexAccount::CODE)->open(name: 'New', branch: 'EG', environment: CarrierEnvironment::Live);
        $account = AramexAccount::numbered($new->id);

        $this->assertSame([false, false, true, 'live', AramexSimulator::LIVE], [
            $account->config->enabled, $account->config->bool('dispatch_enabled'), $account->config->bool('dry_run'), $account->environment(), $account->address(),
        ]);
        foreach (CarrierOperation::cases() as $operation) {
            $this->assertSame(OperationMode::Closed, $account->modeOf($operation));
        }
        $this->assertSame([false, false, false], [$account->road('EG', 'EG')->isOpen, $account->road('EG', 'SA')->isOpen, $account->isInRole(CarrierRole::DeliveryInside)]);
    }

    /** @return array<string, array{0: string}> */
    public static function addressesThatAreNotForTests(): array
    {
        return [
            'none' => [''], 'the live one' => [AramexSimulator::LIVE], 'the live one written otherwise' => ['https://WS.aramex.net:443/shippingapi.v2/'],
            'of somebody else' => ['https://aramex.net.example.test/ShippingAPI.V2'], 'not sealed' => ['http://sandbox.simulated.aramex.net/ShippingAPI.V2'],
        ];
    }

    #[DataProvider('addressesThatAreNotForTests')]
    public function test_without_the_test_address_of_aramex_nothing_goes_to_the_live_one_instead(string $written): void
    {
        $account = $this->accountThatSends(settings: ['test_address' => $written]);

        $this->assertContains('test_address', $account->missing());
        $this->expectException(ProviderUnavailableException::class);
        try {
            app(AramexClient::class)->ask($account, AramexOperation::States, ['CountryCode' => 'EG']);
        } finally {
            $this->assertSame([], $this->aramex->calls);
        }
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function shutThings(): array
    {
        return [
            'no road opened' => [['roads' => []], 'direct_this_road_is_closed'],
            'another road opened' => [['roads' => ['EG:SA', 'SA:EG']], 'direct_this_road_is_closed'],
            'booking shut' => [['open' => [CarrierOperation::ReadPlaces, CarrierRole::CashAtTheDoor]], 'direct_this_ability_is_closed'],
            'cash shut' => [['open' => [CarrierOperation::BookParcel]], 'direct_cash_is_closed'],
            'the service was not given' => [['settings' => ['product_type' => '']], 'direct_account_is_not_complete'],
            'the service for cash was not given' => [['settings' => ['cash_service_code' => '']], 'direct_account_is_not_complete'],
            'the entity was not given' => [['settings' => ['account_entity' => '']], 'direct_account_is_not_complete'],
        ];
    }

    #[DataProvider('shutThings')]
    public function test_a_parcel_is_refused_with_its_reason_and_nothing_is_written_or_asked(array $opened, string $reason): void
    {
        $order = $this->orderOf([1 => [1, 400.0]]);
        $this->accountOf(...$opened + ['open' => self::everythingOfAramex()]);

        $this->assertRefused($reason, fn () => $this->parcelOf($order));
        $this->assertSame([0, []], [DirectParcel::count(), $this->aramex->calls]);
    }

    public function test_a_parcel_that_crosses_a_border_needs_its_own_road_and_role_and_never_carries_cash(): void
    {
        $order = $this->orderOf([1 => [1, 400.0]]);
        $place = ['code' => 'MAIN', 'is_used' => true, 'contact' => 'Store', 'phone' => '0550000000', 'line1' => 'Zone 1', 'city' => 'Riyadh', 'country' => 'SA'];

        $this->accountThatSends(settings: ['pickup_places' => [$place]]);
        $this->assertRefused('direct_this_road_is_closed', fn () => $this->parcelOf($order));

        $this->accountThatSends(settings: ['pickup_places' => [$place]], roads: ['SA:EG']);
        $this->assertRefused('direct_no_cash_across_a_border', fn () => $this->parcelOf($order));

        $paid = $this->orderOf([2 => [1, 400.0]], 101, ['payment_status' => 'paid', 'payment_method' => 'card']);
        $this->assertThrows(fn () => $this->parcelOf($paid, customsValue: 400.0), DirectRefusal::class);
        $this->accountOf(open: [...self::everythingOfAramex(), CarrierRole::DeliveryAbroad], settings: ['pickup_places' => [$place]], roads: ['SA:EG']);
        $this->assertRefused('direct_customs_facts_are_missing', fn () => $this->parcelOf($paid));
        $parcel = $this->parcelOf($paid, customsValue: 400.0);
        $this->assertSame(['SA', 'EG', 400.0], [$parcel->origin_country, $parcel->destination_country, $parcel->customs_value]);
    }

    public function test_where_another_packs_a_waybill_of_ours_is_made_only_if_it_is_accepted_there(): void
    {
        $order = $this->orderOf([1 => [2, 400.0]]);
        $account = $this->accountThatSends();
        $this->assertRefused('direct_this_place_makes_its_own_waybill', fn () => $this->parcelOf($order, placeCode: 'HALL'));

        $places = array_map(static fn (array $place): array => $place + ($place['code'] === 'HALL' ? ['accepts_our_waybill' => true] : []), $account->config->get('pickup_places'));
        $this->accountThatSends(settings: ['pickup_places' => $places]);
        $this->assertSame('HALL', $this->parcelOf($order, placeCode: 'HALL')->place_code);
    }

    public function test_an_account_that_is_not_there_is_not_replaced_by_another(): void
    {
        $this->accountThatSends();

        $this->assertRefused('provider_account_missing', fn () => $this->parcelOf($this->orderOf([1 => [1, 400.0]]), accountId: $this->account->config->accountId + 1));
    }

    /** Seven shops, and an account in each: none of them carries a parcel of another. */
    public function test_an_account_of_one_shop_carries_nothing_of_another(): void
    {
        Schema::hasColumn('orders', 'storefront_country') || Schema::table('orders', static fn (Blueprint $table) => $table->string('storefront_country', 2)->nullable());
        $shops = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM', 'EG'];
        $accounts = [];
        foreach ($shops as $i => $shop) {
            $this->aramex->account("3000{$i}");
            $accounts[$shop] = $this->aramexAccount(open: self::everythingOfAramex(), number: "3000{$i}", facts: ['storefront_country' => $shop]);
        }

        foreach ($shops as $i => $shop) {
            $order = $this->orderOf([$i + 1 => [1, 400.0]], 200 + $i, ['storefront_country' => $shop]);
            foreach ($accounts as $serves => $account) {
                if ($serves !== $shop) {
                    $this->assertRefused('direct_this_account_serves_another_shop', fn () => $this->parcelOf($order, accountId: $account->config->accountId));
                }
            }
            $this->assertSame($accounts[$shop]->config->accountId, $this->parcelOf($order, accountId: $accounts[$shop]->config->accountId)->account_id);
        }
    }

    public function test_what_waits_for_an_approval_leaves_only_once_a_person_gave_it(): void
    {
        $this->aramex->account('20001');
        $account = $this->account = $this->aramexAccount(open: self::everythingOfAramex(), write: OperationMode::AfterApproval);
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $parcel->provider_fulfillment_id);
        $this->assertSame(0, $this->aramex->callsTo('CreateShipments'));
        $this->release($parcel);
        $this->assertSame(1, $this->aramex->callsTo('CreateShipments'));

        $visit = fn (bool $isApproved) => app(AramexPickups::class)->ask($account, 'MAIN', collect([$parcel]), now()->addHours(2), now()->addHours(5), now()->addHours(6), isApproved: $isApproved);
        $this->assertThrows(fn () => $visit(false), DirectRefusal::class);
        $this->assertSame(0, $this->aramex->callsTo('CreatePickup'));
        $this->assertSame(DirectParcel::MADE, $visit(true)->state);
    }

    public function test_a_rehearsal_sends_nothing(): void
    {
        $this->aramex->account('20001');
        $this->account = $this->aramexAccount(open: self::everythingOfAramex(), write: OperationMode::Simulated);
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($parcel);

        $this->assertSame([0, 0, null], [$this->aramex->callsTo('CreateShipments'), $this->aramex->callsTo('ReserveShipmentNumberRange'), $parcel->waybill_number]);
    }

    public function test_a_stopped_account_and_one_whose_contract_ended_book_nothing_and_are_still_followed(): void
    {
        $account = $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($parcel);
        $book = CarrierAccountBook::of(AramexAccount::CODE);

        $book->stop($account->config->accountId, 'the owner said so', by: 1);
        $this->assertThrows(fn () => $this->parcelOf($this->orderOf([2 => [1, 400.0]], 101)), DirectRefusal::class);
        $this->poll();
        $this->assertSame(1, $this->aramex->callsTo('TrackShipments'));

        $book->goOn($account->config->accountId);
        $book->save(id: $account->config->accountId, facts: ['contract_until' => now()->subDay()->toDateString()]);
        $this->assertThrows(fn () => $this->parcelOf($this->orderOf([3 => [1, 400.0]], 102)), DirectRefusal::class);
    }

    public function test_before_its_tables_stand_everything_says_it_is_not_ready(): void
    {
        $order = $this->orderOf([1 => [1, 400.0]]);
        $this->accountThatSends();
        Schema::disableForeignKeyConstraints();
        foreach (['direct_file_rows', 'direct_files', 'direct_parcel_units', 'direct_parcels', 'direct_pickups'] as $table) {
            Schema::drop($table);
        }
        DirectSchema::flush();

        $this->assertRefused('hold_provider_not_ready', fn () => app(DirectParcels::class)->plan($this->requestOf($order), app(AramexPlanner::class)));
        $this->assertSame(0, app(AramexSweep::class)->run());
        $this->assertSame([], $this->aramex->calls);
    }

    private function assertRefused(string $key, callable $ask): void
    {
        try {
            $ask();
            $this->fail("'{$key}' was expected");
        } catch (DirectRefusal $refusal) {
            $this->assertStringStartsWith(translate($key), $refusal->getMessage());
        }
    }
}
