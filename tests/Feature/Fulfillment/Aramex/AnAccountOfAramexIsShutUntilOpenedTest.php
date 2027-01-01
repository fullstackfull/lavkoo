<?php

namespace Tests\Feature\Fulfillment\Aramex;

use App\Models\DirectParcel;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexClient;
use App\Services\Fulfillment\Providers\Aramex\AramexOperation;
use App\Services\Fulfillment\Providers\Aramex\AramexPlanner;
use App\Services\Fulfillment\Providers\Aramex\AramexSwitch;
use App\Services\Fulfillment\Providers\Aramex\AramexSweep;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ExternalOperations;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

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

        $this->expectExceptionObject(new ProviderUnavailableException(translate('direct_this_ability_is_closed')));
        try {
            app(AramexClient::class)->ask($account, $operation);
        } finally {
            $this->assertSame([], $this->aramex->calls);
        }
    }

    #[DataProvider('operations')]
    public function test_every_operation_is_registered_with_the_guard_of_what_leaves_the_host(AramexOperation $operation): void
    {
        $writes = [AramexOperation::ReserveNumber, AramexOperation::CreateShipment, AramexOperation::PrintLabel, AramexOperation::CreatePickup, AramexOperation::CancelPickup];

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
        $settings = app(ProviderRegistry::class)->defaultSettings(AramexAccount::identity());

        $this->assertSame([[], [], false, true, 'test'], [$settings['switches'], $settings['roads'], $settings['dispatch_enabled'], $settings['dry_run'], $settings['environment']]);
        $this->assertFalse(AramexAccount::ofCountry('EG')->isOpen(AramexSwitch::Booking));
    }

    public function test_without_the_test_address_of_aramex_nothing_goes_to_the_live_one_instead(): void
    {
        $this->accountThatSends();
        app(ProviderConnectionManager::class)->save(provider: AramexAccount::identity(), enabled: true, baseUrl: 'https://ws.aramex.net/ShippingAPI.V2', settings: [], secrets: [], country: 'EG');
        $account = AramexAccount::ofCountry('EG');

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
            'no road written' => [['roads' => []], 'direct_this_road_is_closed'],
            'a road with a star opens nothing' => [['roads' => ['EG:*', '*:*']], 'direct_this_road_is_closed'],
            'booking shut' => [['switches' => ['places' => true, 'collecting' => true]], 'direct_this_ability_is_closed'],
            'cash shut' => [['switches' => ['booking' => true]], 'direct_cash_is_closed'],
            'the service was not given' => [['product_type' => ''], 'direct_account_is_not_complete'],
            'the service for cash was not given' => [['cash_service_code' => ''], 'direct_account_is_not_complete'],
            'the entity was not given' => [['account_entity' => ''], 'direct_account_is_not_complete'],
        ];
    }

    #[DataProvider('shutThings')]
    public function test_a_parcel_is_refused_with_its_reason_and_nothing_is_written_or_asked(array $settings, string $reason): void
    {
        $order = $this->orderOf([1 => [1, 400.0]]);
        $this->accountThatSends(settings: $settings);

        $this->assertRefused($reason, fn () => $this->parcelOf($order));
        $this->assertSame([0, []], [DirectParcel::count(), $this->aramex->calls]);
    }

    public function test_a_parcel_that_crosses_a_border_waits_for_the_international_switch_and_never_carries_cash(): void
    {
        $order = $this->orderOf([1 => [1, 400.0]]);
        $place = ['code' => 'MAIN', 'is_used' => true, 'contact' => 'Store', 'phone' => '0550000000', 'line1' => 'Zone 1', 'city' => 'Riyadh', 'country' => 'SA'];

        $this->accountThatSends(settings: ['roads' => ['SA:EG'], 'pickup_places' => [$place]]);
        $this->assertRefused('direct_this_road_is_closed', fn () => $this->parcelOf($order));

        $this->accountOf(open: AramexSwitch::cases(), settings: ['roads' => ['SA:EG'], 'pickup_places' => [$place]]);
        $this->assertRefused('direct_no_cash_across_a_border', fn () => $this->parcelOf($order));

        $paid = $this->orderOf([2 => [1, 400.0]], 101, ['payment_status' => 'paid', 'payment_method' => 'card']);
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

    public function test_an_account_of_one_country_never_stands_in_for_another(): void
    {
        $this->accountOf(country: 'AE', open: AramexSwitch::cases(), settings: ['roads' => ['EG:EG', 'AE:AE']]);

        $this->assertNull(AramexAccount::ofCountry('EG')->config->accountId);
        $this->assertRefused('provider_account_missing', fn () => $this->parcelOf($this->orderOf([1 => [1, 400.0]])));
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
