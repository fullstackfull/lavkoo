<?php

namespace Tests\Support\Concurrency;

use App\Models\CarrierPlace;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CountsToldToACarrier;
use App\Services\Fulfillment\Depots\GoodsSentToAPlace;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\Depots\PromisesAtAPlace;
use App\Services\Fulfillment\Providers\Oto\AsksOto;
use App\Services\Fulfillment\Support\CurrencyRateSource;
use Carbon\CarbonImmutable;
use Closure;
use Tests\Support\FakeCurrencyRates;
use Tests\Support\Fulfillment\FakeGulfAdapter;
use Tests\Support\Fulfillment\SimulatedOto;

/** What two people, or a person and the clock, do at a carrier's desk in the same moment. Each worker has a simulated OTO of its own and says how often it asked it. */
final class CarrierDeskOperations
{
    /** @param array{place: int, parcel: int} $args */
    public static function promise(array $args): array
    {
        return self::tried(static fn () => app(PromisesAtAPlace::class)->promiseParcel(CarrierPlace::query()->findOrFail($args['place']), ProviderFulfillment::query()->findOrFail($args['parcel'])));
    }

    /** @param array{place: int, units: int} $args */
    public static function tell(array $args): array
    {
        return self::tried(static fn () => app(CountsToldToACarrier::class)->tell(CarrierPlace::query()->findOrFail($args['place']), 1, '', $args['units'], by: 1), slowly: 'updateStockQuantity');
    }

    /** @param array{place: int, key: string} $args */
    public static function send(array $args): array
    {
        return self::tried(static fn () => app(GoodsSentToAPlace::class)->announce(
            CarrierPlace::query()->findOrFail($args['place']), 'in', $args['key'], [['product_id' => 1, 'variant_key' => '', 'units' => 5]], null, null, null, by: 1,
        ), slowly: 'createInventoryOrder');
    }

    public static function readMoney(array $args): array
    {
        return self::tried(static fn () => app(MoneyOfACarrier::class)->read('oto', '', CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31')), lists: $args['lists']);
    }

    /** @param array<string, mixed> $lists */
    private static function tried(Closure $act, string $slowly = '', array $lists = []): array
    {
        config(['operational_costs.enabled' => true, 'operational_costs.base_currency' => 'SAR', 'fulfillment.enabled' => true, 'fulfillment.providers.oto' => ['label' => 'OTO', 'reference_code' => 'OT', 'adapter' => FakeGulfAdapter::class, 'routes' => ['SA:SA', 'KW:KW'], 'secret_keys' => ['refresh_token']]]);
        $oto = new SimulatedOto();
        $oto->products['']['SKU1'] = ['sku' => 'SKU1', 'name' => 'Product 1', 'barcode' => 'BC1'];
        $oto->lists[''] = $lists;
        if ($slowly !== '') {
            $oto->once($slowly, static function (array $with) {
                usleep(400000);

                return SimulatedOto::says(['success' => true, 'transactionID' => 'T-' . getmypid(), 'otoId' => getmypid()]);
            });
        }
        app()->instance(AsksOto::class, $oto);
        app()->bind(CurrencyRateSource::class, static fn () => new FakeCurrencyRates());

        try {
            $isDone = $act() !== false;
        } catch (NotDone) {
            $isDone = false;
        }

        return ['outcome' => $isDone ? 'done' : 'refused', 'asked' => count($oto->calls)];
    }
}
