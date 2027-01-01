<?php

namespace Tests\Feature\Fulfillment\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Geography\PlaceService;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelStep;
use App\Models\CarrierStatement;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use App\Services\Fulfillment\Providers\Direct\SheetsOfACarrier;
use App\Services\Fulfillment\Statements\CashOfAParcel;
use App\Services\Fulfillment\Statements\CashOfParcels;
use App\Services\Fulfillment\Statements\StatementsOfACarrier;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\AramexSimulator;
use Tests\Support\Fulfillment\OpensDirectAccounts;

/** A shop with the tables of the direct carriers, and Aramex itself played by the simulator. No account, until a test opens one. */
abstract class AramexTestCase extends FulfillmentTestCase
{
    use OpensDirectAccounts;

    protected AramexSimulator $aramex;

    /** The one that was opened last. */
    protected ?AramexAccount $account = null;

    protected function setUp(): void
    {
        parent::setUp();
        OtoSchema::flush();
        DirectSchema::flush();
        foreach ([...glob(database_path('migrations/2027_02_22_100000_*.php')), ...glob(database_path('migrations/2027_09_04_*.php'))] as $file) {
            (require $file)->up();
        }
        $this->directTables();
        FulfillmentSchema::flush();
        $this->aramex = AramexSimulator::start();
        config(['gcc.storefronts.phone.EG' => ['country_code' => '20', 'national_length' => 10, 'trunk_zero' => true, 'pattern' => '/^1[0125]\d{8}$/'], 'fulfillment.currency' => 'EGP']);
        DB::table('currencies')->update(['name' => 'Egyptian Pound', 'code' => 'EGP', 'symbol' => 'EGP']);
        $this->linkPlaces([1 => ['City' => 'Cairo', 'StateOrProvinceCode' => 'C'], 2 => ['City' => 'El Salam', 'StateOrProvinceCode' => 'GZ']]);
    }

    /** What the links a person made say, in place of the whole engine that keeps them. @param array<int, array<string, string>> $fields by our number of the place */
    protected function linkPlaces(array $fields): void
    {
        $this->app->instance(ResolvesPlacesForCarriers::class, new class($fields) implements ResolvesPlacesForCarriers {
            /** @param array<int, array<string, string>> $fields */
            public function __construct(private array $fields)
            {
            }

            public function resolve(CarrierScope $scope, int $placeId): CarrierPlace
            {
                return isset($this->fields[$placeId]) ? new CarrierPlace(service: PlaceService::Unknown, fields: $this->fields[$placeId]) : new CarrierPlace(service: PlaceService::NeedsLink);
            }
        });
    }

    /** @param list<CarrierOperation|CarrierRole> $open @param array<string, mixed> $settings @param array<string, mixed> $facts of the account at Aramex */
    protected function accountOf(array $open = [], array $settings = [], string $number = '20001', array $facts = [], array $roads = ['EG:EG']): AramexAccount
    {
        $this->aramex->account($number, $facts);

        return $this->account = $this->aramexAccount(open: $open, settings: $settings, number: $number, roads: $roads);
    }

    protected function accountThatSends(array $settings = [], array $facts = [], array $roads = ['EG:EG']): AramexAccount
    {
        return $this->accountOf(open: self::everythingOfAramex(), settings: $settings, facts: $facts, roads: $roads);
    }

    /** @param array<int, array{0: int, 1: float}> $lines quantity and total by product */
    protected function orderOf(array $lines, int $orderId = 100, array $overrides = [], int $placeId = 1): Order
    {
        $order = $this->makeOrder($orderId, $overrides + [
            'order_amount' => array_sum(array_column($lines, 1)), 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid',
            'shipping_address_data' => json_encode(['contact_person_name' => 'Mona Adel', 'phone' => '01012345678', 'address' => 'Tahrir St 9', 'city' => 'Cairo', 'country' => 'EG', 'place_id' => $placeId]),
        ]);
        foreach ($lines as $productId => [$quantity, $total]) {
            DB::table('products')->where('id', $productId)->exists() || $this->makeProduct($productId);
            $lineId = $this->addLine($orderId, $productId, $quantity, $total);
            DB::table('order_details')->where('id', $lineId)->update(['product_details' => json_encode(['id' => $productId, 'name' => "Product {$productId}", 'code' => "SKU{$productId}", 'weight_grams' => 500])]);
        }

        return $order;
    }

    /** @param array<int, int> $units by product */
    protected function parcelOf(Order $order, array $units = [], ?int $accountId = null, string $placeCode = 'MAIN', mixed ...$box): DirectParcel
    {
        return $this->directParcel($order, AramexAccount::numbered($accountId ?? (int) $this->account?->config->accountId)->config, $this->byLine($order, $units), $placeCode, ...$box);
    }

    /** Somebody of the shop asks for goods that were delivered. @param array<int, int> $units by product */
    protected function bringBack(DirectParcel $sent, array $units = [], ?string $form = null): CarrierParcelStep
    {
        return app(StepsOfAParcel::class)->ask($sent->fulfillment()->first(), StepOfAParcel::BringBack, $form ?? bin2hex(random_bytes(4)), $this->byLine(Order::find($sent->order_id), $units), by: 1);
    }

    protected function returnOf(CarrierParcelStep $step): DirectParcel
    {
        return DirectParcel::where('carrier_parcel_step_id', $step->id)->firstOrFail();
    }

    /** A statement of the company in a file, looked at. @param list<list<string>> $rows waybill, transfer, cash, fee, currency, day */
    protected function statementOf(ProviderConfig $account, array $rows): CarrierStatement
    {
        $path = tempnam(sys_get_temp_dir(), 'statement') . '.csv';
        SheetsOfACarrier::write($path, ['awb', 'transfer_reference', 'cod_amount', 'shipping_fee', 'currency', 'date'], $rows);
        try {
            return app(StatementsOfACarrier::class)->preview($account->provider->code(), (string) $account->accountId, $path, 'statement.csv', by: 1);
        } finally {
            unlink($path);
        }
    }

    protected function cashOf(DirectParcel $parcel): CashOfAParcel
    {
        return app(CashOfParcels::class)->of(collect([$parcel->fulfillment()->first()]))[$parcel->provider_fulfillment_id];
    }

    /** @param array<int, int> $units by product @return array<int, int> by order line */
    private function byLine(Order $order, array $units): array
    {
        $lineOf = DB::table('order_details')->where('order_id', $order->id)->pluck('id', 'product_id');

        return array_combine(array_map(static fn (int $productId): int => $lineOf[$productId], array_keys($units)), $units);
    }

    protected function release(DirectParcel $parcel): ProviderFulfillment
    {
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $parcel->provider_fulfillment_id, manual: true);
        $parcel->refresh();

        return ProviderFulfillment::findOrFail($parcel->provider_fulfillment_id);
    }

    protected function poll(): void
    {
        ProviderFulfillment::query()->update(['last_synced_at' => null]);
        app(FulfillmentRecovery::class)->pollCarrier(AramexAccount::identity());
    }

    protected function handle(AramexAccount $account): ProviderAccount
    {
        return $account->config->account();
    }
}
