<?php

namespace Tests\Feature\Fulfillment\Mylerz;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\OperationMode;
use App\Models\DirectFile;
use App\Models\DirectFileRow;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Providers\Direct\DirectFileDesk;
use App\Services\Fulfillment\Providers\Direct\DirectParcelRequest;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\SheetsOfACarrier;
use App\Services\Fulfillment\Providers\Mylerz\MylerzAccount;
use App\Services\Fulfillment\Providers\Mylerz\MylerzAdapter;
use App\Services\Fulfillment\Providers\Mylerz\MylerzDesk;
use App\Services\Fulfillment\Providers\Mylerz\MylerzPlanner;
use App\Services\Fulfillment\Support\ExternalOperations;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\Aramex\AramexTestCase;

/** Mylerz has no public interface, so nothing is ever sent to it. What a person carries between the two in a file is counted once. */
class MylerzIsWorkedWithByHandTest extends AramexTestCase
{
    private const ALL = [CarrierOperation::BookParcel, CarrierRole::DeliveryInside, CarrierRole::CashAtTheDoor, CarrierRole::Tracking, CarrierRole::ReadingStatements];

    private string $folder;

    private MylerzAccount $byHand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/mylerz-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder . '/*'));
        rmdir($this->folder);
        parent::tearDown();
    }

    public function test_with_every_switch_on_it_still_sends_nothing_and_says_it_is_not_connected(): void
    {
        $account = new AccountOfACompany(provider: MylerzAccount::CODE, id: (int) $this->mylerz(settings: ['dispatch_enabled' => true, 'auto_dispatch' => true, 'dry_run' => false])->config->accountId);
        foreach (CarrierOperation::cases() as $operation) {
            foreach ([OperationMode::ReadOnly, OperationMode::AfterApproval, OperationMode::ByItself] as $mode) {
                $this->assertThrows(fn () => app(WhatAnAccountMayDo::class)->setMode($account, $operation, $mode), NotAllowed::class);
            }
        }
        $parcel = $this->planned($this->orderOf([1 => [1, 400.0]]));
        $shipment = $this->release($parcel);
        $adapter = app(ProviderRegistry::class)->adapter(MylerzAccount::CODE);

        $this->assertNotSame(FulfillmentStatus::Submitted, $shipment->status);
        $this->assertSame([null, DirectParcel::NONE, DirectParcel::BY_HAND], [$parcel->waybill_number, $parcel->booking_state, $parcel->channel]);
        $this->assertSame([false, false], [$adapter->testConnection()->ok, $adapter->readiness()->configured]);
        $this->assertFalse($adapter->submit($shipment, dryRun: false)->isAccepted());
        $this->assertSame([], array_filter([...ExternalOperations::registered(), ...array_keys(ExternalOperations::declaredBy())], static fn (string $operation): bool => str_contains($operation, 'mylerz')));
        Http::assertNothingSent();
    }

    public function test_every_thing_the_company_has_to_give_has_its_words(): void
    {
        foreach (MylerzAdapter::TO_ASK as $thing) {
            $this->assertArrayHasKey('mylerz_ask_' . $thing, require base_path('resources/lang/en/new-messages.php'));
        }
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function shutThings(): array
    {
        return [
            'nothing open' => [['open' => []], 'direct_this_ability_is_closed'],
            'no road' => [['roads' => []], 'direct_this_road_is_closed'],
            'a road abroad' => [['roads' => ['SA:EG'], 'settings' => ['pickup_places' => [['code' => 'MAIN', 'is_used' => true, 'country' => 'SA']]]], 'direct_this_road_is_closed'],
            'cash shut' => [['open' => [CarrierOperation::BookParcel, CarrierRole::DeliveryInside]], 'direct_cash_is_closed'],
            'a place not used' => [['settings' => ['pickup_places' => []]], 'direct_this_place_is_not_used'],
        ];
    }

    #[DataProvider('shutThings')]
    public function test_it_is_shut_until_opened(array $opened, string $reason): void
    {
        $this->mylerz(...$opened);

        $this->expectExceptionMessage(translate($reason));
        try {
            $this->planned($this->orderOf([1 => [1, 400.0]]));
        } finally {
            $this->assertSame(0, DirectParcel::count());
        }
    }

    /** @return array<string, array{0: string}> */
    public static function kindsOfFile(): array
    {
        return ['csv' => ['csv'], 'xlsx' => ['xlsx']];
    }

    #[DataProvider('kindsOfFile')]
    public function test_the_file_for_review_holds_each_waiting_parcel_and_no_formula(string $kind): void
    {
        $account = $this->mylerz();
        $address = ['contact_person_name' => '=HYPERLINK("http://x.test")', 'phone' => '01012345678', 'address' => '+Tahrir 9', 'city' => 'Cairo', 'country' => 'EG', 'place_id' => 1];
        $parcel = $this->planned($this->orderOf([1 => [2, 400.0]], overrides: ['shipping_address_data' => json_encode($address)]));
        $path = "{$this->folder}/review.{$kind}";

        $this->assertSame(1, app(MylerzDesk::class)->write($account, $path));
        $row = SheetsOfACarrier::read($path, MylerzDesk::COLUMNS)[0];
        $this->assertSame([$parcel->reference, '100', '400.00', 'EGP', 'Cairo'], [$row['reference'], $row['order_number'], $row['cash_to_collect'], $row['currency'], $row['city']]);
        $this->assertSame($kind === 'csv' ? "'=" : '=H', substr($row['customer'], 0, 2), 'a CSV marks it, an XLSX keeps it as text');
        if ($kind === 'xlsx') {
            $cell = IOFactory::load($path)->getActiveSheet()->getCell('C2');
            $this->assertSame('s', $cell->getDataType());
        }
    }

    public function test_waybills_steps_and_a_statement_come_back_in_files_and_each_row_counts_once(): void
    {
        $account = $this->mylerz();
        $desk = app(MylerzDesk::class);
        $one = $this->planned($this->orderOf([1 => [1, 400.0]]));
        $two = $this->planned($this->orderOf([2 => [1, 250.0]], 101));

        $file = $this->look($account, DirectFileDesk::WAYBILLS, [[$one->reference, '00123'], [$two->reference, '00124'], ['ELSEWHERE-1', '00125'], [$one->reference, '00126'], [$two->reference, '']]);
        $this->assertSame(['new', 'new', 'unknown_parcel', 'new', 'unreadable'], $this->verdicts($file));
        $this->assertNull($one->refresh()->waybill_number, 'looking changes nothing');
        $this->assertSame(2, $desk->take($account, $file), 'a second waybill for one parcel is not taken');
        $this->assertSame(['00123', '00124', DirectParcel::MADE], [$one->refresh()->waybill_number, $two->refresh()->waybill_number, $one->booking_state]);
        $this->assertSame([FulfillmentStatus::Submitted, '00123'], [$one->fulfillment->status, $one->fulfillment->tracking_number]);
        $this->assertCount(0, $desk->waiting($account));
        $this->assertThrows(fn () => $desk->take($account, $file->refresh()), DirectRefusal::class);

        $this->travel(5)->hours();
        $at = static fn (int $hoursAgo): string => now()->subHours($hoursAgo)->format('Y-m-d H:i:s');
        $steps = $this->look($account, DirectFileDesk::STEPS, [['00123', 'delivered', $at(1)], ['00123', 'in_transit', $at(3)], ['00124', 'gone fishing', $at(1)], ['00124', 'delivered', '01/02/2027']]);
        $this->assertSame(['new', 'new', 'unreadable', 'unreadable'], $this->verdicts($steps));
        $desk->take($account, $steps);
        $late = $this->look($account, DirectFileDesk::STEPS, [['00123', 'out_for_delivery', $at(2)], ['00123', 'delivered', $at(1)]]);
        $this->assertSame(['new', 'repeated'], $this->verdicts($late));
        $desk->take($account, $late);
        $this->assertSame([FulfillmentStatus::Delivered, 'delivered'], [$one->fulfillment->refresh()->status, $one->refresh()->status_word]);

        $order = Order::find(100)->getAttributes();
        $statement = $this->look($account, DirectFileDesk::STATEMENT, [
            ['ST-1', '00123', '400', '30', '370', 'EGP', '2027-01-01'], ['ST-1', '00124', '200', '30', '170', 'EGP', '2027-01-01'], ['ST-1', '00124', '200', '30', '170', 'SAR', '2027-01-01'], ['ST-1', '00123', '', '30', '', 'EGP', '2027-01-01'],
        ]);
        $this->assertSame(['new', 'differs', 'conflict', 'unreadable'], $this->verdicts($statement));
        $this->assertSame(2, $desk->take($account, $statement));
        $again = $this->look($account, DirectFileDesk::STATEMENT, [['ST-1', '00123', '400', '30', '370', 'EGP', '2027-01-01'], ['ST-2', '00999', '5', '0', '5', 'EGP', '2027-01-01']]);
        $this->assertSame(['repeated', 'unknown_parcel'], $this->verdicts($again));
        $this->assertSame(250.0, (float) DirectFileRow::where('verdict', 'differs')->sole()->expected);
        $this->assertSame($order, Order::find(100)->getAttributes(), 'a statement pays no order');
        Http::assertNothingSent();
    }

    public function test_a_statement_the_desk_of_the_carrier_reads_is_not_taken_here(): void
    {
        foreach (['2027_09_05_*', '2027_09_14_*'] as $files) {
            array_map(static fn (string $file) => (require $file)->up(), glob(database_path("migrations/{$files}.php")));
        }
        $account = $this->mylerz();
        $one = $this->planned($this->orderOf([1 => [1, 400.0]]));
        app(MylerzDesk::class)->take($account, $this->look($account, DirectFileDesk::WAYBILLS, [[$one->reference, '00123']]));
        $rows = [['ST-1', '00123', '400', '30', '370', 'EGP', '2027-01-01']];
        $looked = $this->look($account, DirectFileDesk::STATEMENT, $rows);
        app(CarrierDesks::class)->save(MylerzAccount::CODE, CarrierDesks::keyOf($account->config), ['takes_statements' => true, 'money_currency' => 'EGP'], by: 1);

        $this->assertThrows(fn () => app(MylerzDesk::class)->take($account, $looked), DirectRefusal::class);
        $this->assertThrows(fn () => $this->look($account, DirectFileDesk::STATEMENT, $rows), DirectRefusal::class);
        $this->assertSame(0, DirectFileRow::whereNotNull('taken_once')->where('statement_number', 'ST-1')->count());
    }

    public function test_a_file_that_is_none_of_ours_is_turned_away(): void
    {
        $account = $this->mylerz();
        file_put_contents("{$this->folder}/bad.xlsx", 'no sheet');
        SheetsOfACarrier::write("{$this->folder}/other.csv", ['a', 'b'], [['1', '2']]);

        foreach (['bad.xlsx', 'other.csv', 'absent.csv'] as $name) {
            $this->assertThrows(fn () => app(MylerzDesk::class)->look($account, DirectFileDesk::WAYBILLS, "{$this->folder}/{$name}", $name), DirectRefusal::class);
        }
        $this->assertSame(0, DirectFile::count());
    }

    public function test_one_waybill_number_at_mylerz_and_at_aramex_is_two_parcels(): void
    {
        $this->accountThatSends();
        $aramex = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($aramex);
        $account = $this->mylerz();
        $mine = $this->planned($this->orderOf([2 => [1, 250.0]], 101));

        app(MylerzDesk::class)->take($account, $this->look($account, DirectFileDesk::WAYBILLS, [[$mine->reference, '44000000001'], [$aramex->reference, '9']]));
        $this->assertSame(['44000000001', '44000000001'], [$aramex->refresh()->waybill_number, $mine->refresh()->waybill_number]);
        $this->assertSame(1, $this->aramex->callsTo('CreateShipments'));
    }

    /** @param list<CarrierOperation|CarrierRole>|null $open @param array<string, mixed> $settings @param list<string> $roads */
    private function mylerz(array $settings = [], ?array $open = null, array $roads = ['EG:EG']): MylerzAccount
    {
        return $this->byHand = $this->mylerzAccount(open: $open ?? self::ALL, settings: $settings, roads: $roads);
    }

    private function planned(Order $order): DirectParcel
    {
        return app(DirectParcels::class)->make(new DirectParcelRequest(order: $order, accountId: $this->byHand->config->accountId, placeCode: 'MAIN'), app(MylerzPlanner::class));
    }

    /** @param list<list<string>> $rows */
    private function look(MylerzAccount $account, string $kind, array $rows): DirectFile
    {
        $path = "{$this->folder}/{$kind}-" . bin2hex(random_bytes(3)) . '.csv';
        SheetsOfACarrier::write($path, DirectFileDesk::COLUMNS[$kind], $rows);

        return app(MylerzDesk::class)->look($account, $kind, $path, basename($path));
    }

    /** @return list<string> */
    private function verdicts(DirectFile $file): array
    {
        return $file->rows()->orderBy('line')->pluck('verdict')->all();
    }
}
