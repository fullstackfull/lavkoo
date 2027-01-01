<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Models\CarrierDesk;
use App\Models\CarrierParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\OwnGoods\FrozenDecision;
use App\Services\Fulfillment\OwnGoods\ParcelPlan;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\ProviderConfig;
use Closure;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\Oto\OtoTestCase;
use Tests\Support\Fulfillment\SimulatedCarrier;

/** A shop that sends its own goods with two companies nobody knows, beside OTO. Every figure is made up for the test. */
abstract class OwnGoodsTestCase extends OtoTestCase
{
    protected const SWIFT = 'swift';

    protected const HILL = 'hill';

    protected SimulatedCarrier $swift;

    protected SimulatedCarrier $hill;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_14_100000_*', '2027_02_22_100100_*', '2027_09_05_*', '2027_09_14_*'] as $files) {
            foreach (glob(database_path("migrations/{$files}.php")) as $file) {
                (require $file)->up();
            }
        }
        CarrierParcelSchema::flush();
        DirectSchema::flush();
        $this->swift = SimulatedCarrier::declared(self::SWIFT);
        $this->hill = SimulatedCarrier::declared(self::HILL);
    }

    /** @param array<string, mixed> $settings */
    protected function carrierAccount(string $carrier = self::SWIFT, array $settings = [], ?string $country = null, array $switches = ['makes_parcels']): ProviderConfig
    {
        $identity = ConfiguredProvider::fromConfig($carrier);
        $connections = app(ProviderConnectionManager::class);
        $connections->save(provider: $identity, enabled: true, baseUrl: null, settings: $settings + ['dispatch_enabled' => true, 'auto_dispatch' => true, 'dry_run' => false, 'cod_verified' => true], secrets: ['api_key' => 'made-up'], country: $country);
        $account = $connections->config($identity, $country);
        app(CarrierDesks::class)->save($carrier, CarrierDesks::keyOf($account), array_fill_keys($switches, true) + array_fill_keys(CarrierDesk::SWITCHES_OF_RUNNING, false) + ['money_currency' => $account->list('settlement_currencies')[0] ?? 'SAR'], by: 1);

        return $account;
    }

    protected function parcels(): ParcelsOfOwnGoods
    {
        return app(ParcelsOfOwnGoods::class);
    }

    /** @param array<int, int> $units by product */
    protected function directPlan(Order $order, ProviderConfig $account, array $units = [], mixed ...$more): ParcelPlan
    {
        $lineOf = DB::table('order_details')->where('order_id', $order->id)->pluck('id', 'product_id');

        return new ParcelPlan(...$more + [
            'order' => $order, 'account' => $account, 'decision' => new FrozenDecision(role: 'shipping_only', service: 'next_day', ruleReference: 'rule:1:v2', reason: 'made up', price: '21.5', priceCurrency: 'SAR'),
            'units' => array_combine(array_map(static fn (int $productId): int => $lineOf[$productId], array_keys($units)), $units),
        ]);
    }

    /** @param array<int, int> $units by product */
    protected function direct(Order $order, ProviderConfig $account, array $units = [], mixed ...$more): ProviderFulfillment
    {
        return $this->parcels()->make($this->directPlan($order, $account, $units, ...$more));
    }

    protected function decisionOf(ProviderFulfillment $shipment): CarrierParcel
    {
        return CarrierParcel::where('provider_fulfillment_id', $shipment->id)->firstOrFail();
    }

    protected function assertNotDone(Closure $ask): void
    {
        try {
            $ask();
        } catch (NotDone) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('it was done');
    }

    /** @return array<string, mixed> an order of 1,000 of which 300 is paid, the rest owed at the door */
    protected function partPaid(): array
    {
        return ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_amount' => 1000, 'paid_amount' => 300];
    }
}
