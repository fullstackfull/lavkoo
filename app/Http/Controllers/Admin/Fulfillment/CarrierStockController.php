<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Enums\Fulfillment\StateOfAnAsk;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\CarrierGood;
use App\Models\CarrierGoodsSent;
use App\Models\CarrierPlace;
use App\Models\CarrierStockReading;
use App\Models\CarrierStockWrite;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CountsToldToACarrier;
use App\Services\Fulfillment\Depots\DeskOfThePage;
use App\Services\Fulfillment\Depots\GoodsSentToAPlace;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\Depots\PackingAtACarrier;
use App\Services\Fulfillment\Depots\PromisesAtAPlace;
use App\Services\Fulfillment\Depots\StockInPlaces;
use App\Services\Fulfillment\Depots\StockPlaces;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What stands in one place of a carrier, what is on its way there, and what waits to be packed. */
class CarrierStockController extends CarrierDeskController
{
    private const A_PAGE = 30;

    public function __construct(
        private readonly StockInPlaces $stock,
        private readonly StockPlaces $places,
        private readonly CountsToldToACarrier $counts,
        private readonly GoodsSentToAPlace $sent,
        private readonly PackingAtACarrier $packing,
        private readonly PromisesAtAPlace $promises,
    ) {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $here = DeskOfThePage::in($request);
        $places = CarrierPlace::query()->ofAccount($here->provider(), $here->accountKey())->whereNotNull('inventory_location_id')->where('is_active', true)->orderBy('name')->get();
        $place = $places->firstWhere('id', (int) $request->query('place')) ?? $places->first();
        $goods = CarrierGood::query()->ofAccount($here->provider(), $here->accountKey())->where('state', CarrierGood::MATCHED)->orderBy('sku')->paginate(self::A_PAGE)->withQueryString();

        return view('admin-views.fulfillment.desk.stock', [
            'here' => $here,
            'desk' => $here->desk,
            'places' => $places,
            'place' => $place,
            'goods' => $goods,
            'standing' => $place === null ? [] : $goods->getCollection()->mapWithKeys(fn (CarrierGood $good): array => [$good->id => [
                'is' => $this->stock->of($place, $good->product_id, $good->variant_key),
                'owner' => $this->places->ownerOf($place, $good->product_id, $good->variant_key),
            ]])->all(),
            'readings' => $place === null ? collect() : CarrierStockReading::query()->ofAccount($here->provider(), $here->accountKey())->where('scope', CarrierStockReading::PLACE)
                ->whereIn('place_code', [$place->place_code, ''])->whereIn('sku', $goods->pluck('sku'))->get()->groupBy('sku'),
            'names' => DB::table('products')->whereIn('id', $goods->pluck('product_id')->unique())->pluck('name', 'id'),
            'unknown' => $place === null ? collect() : CarrierStockWrite::query()->where('carrier_place_id', $place->id)->where('state', StateOfAnAsk::Unknown)->latest('id')->get(),
            'sendings' => $place === null ? collect() : CarrierGoodsSent::query()->where('carrier_place_id', $place->id)->whereNull('closed_at')->with('lines')->latest('id')->limit(self::A_PAGE)->get(),
            'batches' => $place === null ? collect() : $this->sent->batchesIn($place)->take(self::A_PAGE),
            'toPack' => session('carrier_to_pack'),
            'compared' => session('carrier_compared'),
            'branches' => session('carrier_branches'),
            'form' => (string) Str::uuid(),
        ]);
    }

    public function read(Request $request, string $carrier, int $place): RedirectResponse
    {
        $held = $this->placeOf(DeskOfThePage::in($request), $place);

        return $this->done(function () use ($held): string {
            $counts = $this->stock->read($held);

            return translate('the_stock_was_read') . ': ' . number_format($counts['read']);
        });
    }

    public function compare(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);

        return $this->done(function () use ($here): ?string {
            $compared = $this->stock->compareWithTheWhole($here->provider(), $here->accountKey());
            session()->flash('carrier_compared', array_slice(array_values(array_filter($compared, static fn (array $row): bool => $row['difference'] !== 0)), 0, self::A_PAGE));

            return null;
        });
    }

    public function tell(Request $request, string $carrier, int $place): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $held = $this->placeOf($here, $place);
        $said = $request->validate(['thing' => ['required', 'string', 'max:190'], 'units' => ['required', 'integer', 'min:0', 'max:100000000']]);
        [$product, $variant] = $this->thingOf($here, $said['thing']);

        return $this->done(function () use ($held, $product, $variant, $said): string {
            $write = $this->counts->tell($held, $product, $variant, (int) $said['units'], by: auth('admin')->id());

            return translate($write->state->labelKey());
        });
    }

    public function settle(Request $request, string $carrier, int $place, int $write): RedirectResponse
    {
        $held = CarrierStockWrite::query()->where('carrier_place_id', $this->placeOf(DeskOfThePage::in($request), $place)->id)->findOrFail($write);
        $wasDone = (bool) $request->validate(['was_done' => ['required', 'boolean']])['was_done'];

        return $this->done(function () use ($held, $wasDone): string {
            $this->counts->settle($held, $wasDone, by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    public function send(Request $request, string $carrier, int $place): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $held = $this->placeOf($here, $place);
        $said = $request->validate([
            'form' => ['required', 'uuid'], 'direction' => ['required', Rule::in([CarrierGoodsSent::IN, CarrierGoodsSent::OUT])], 'waybill' => ['nullable', 'string', 'max:100'],
            'day' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:500'], 'lines' => ['required', 'array', 'max:200'],
            'lines.*.thing' => ['nullable', 'string', 'max:190'], 'lines.*.units' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:100'], 'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $lines = [];
        foreach ($said['lines'] as $line) {
            if (isset($line['thing'], $line['units'])) {
                [$product, $variant] = $this->thingOf($here, $line['thing']);
                $lines[] = ['product_id' => $product, 'variant_key' => $variant, 'units' => (int) $line['units'], 'batch_number' => $line['batch_number'] ?? null, 'expiry_date' => $line['expiry_date'] ?? null];
            }
        }

        return $this->done(function () use ($held, $said, $lines): string {
            $sent = $this->sent->announce($held, $said['direction'], $said['form'], $lines, $said['waybill'] ?? null, isset($said['day']) ? Carbon::parse($said['day']) : null, $said['note'] ?? null, by: auth('admin')->id());

            return translate($sent->state->labelKey());
        });
    }

    public function arrived(Request $request, string $carrier, int $place, int $sending): RedirectResponse
    {
        $held = CarrierGoodsSent::query()->where('carrier_place_id', $this->placeOf(DeskOfThePage::in($request), $place)->id)->findOrFail($sending);
        $said = $request->validate([
            'counted' => ['required', 'array'], 'counted.*.arrived' => ['required', 'integer', 'min:0'], 'counted.*.unfit' => ['required', 'integer', 'min:0'],
            'counted.*.batch_number' => ['nullable', 'string', 'max:100'], 'counted.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return $this->done(function () use ($held, $said): string {
            $this->sent->arrived($held, array_map(static fn (array $line): array => ['arrived' => (int) $line['arrived'], 'unfit' => (int) $line['unfit']] + $line, $said['counted']), by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    /** The unfit units of a thing were taken out of the place. */
    public function unfitLeft(Request $request, string $carrier, int $place): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $held = $this->placeOf($here, $place);
        [$product, $variant] = $this->thingOf($here, $request->validate(['thing' => ['required', 'string', 'max:190']])['thing']);

        return $this->done(function () use ($held, $product, $variant): string {
            $this->stock->unfitGoodsLeft($held, $product, $variant);

            return translate('it_is_written_down');
        });
    }

    public function waiting(Request $request, string $carrier, int $place): RedirectResponse
    {
        $held = $this->placeOf(DeskOfThePage::in($request), $place);

        return $this->done(function () use ($held): ?string {
            session()->flash('carrier_to_pack', $this->packing->waiting($held));

            return null;
        });
    }

    public function packed(Request $request, string $carrier, int $place): RedirectResponse
    {
        $held = $this->placeOf(DeskOfThePage::in($request), $place);
        $said = $request->validate(['order' => ['required', 'string', 'max:120'], 'step' => ['required', Rule::in(['picked', 'packed'])]]);

        return $this->done(function () use ($held, $said): string {
            $state = $this->packing->say($held, $said['order'], isPickedOnly: $said['step'] === 'picked', by: auth('admin')->id())->state;

            return translate($state->labelKey());
        });
    }

    public function branches(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $said = $request->validate(['city' => ['required', 'string', 'max:120'], 'sku' => ['required', 'string', 'max:150'], 'units' => ['required', 'integer', 'min:1', 'max:100000']]);

        return $this->done(function () use ($here, $said): ?string {
            $branches = $this->packing->branchesWith($here->provider(), $here->accountKey(), $said['city'], [['sku' => $said['sku'], 'units' => (int) $said['units']]]);
            session()->flash('carrier_branches', $branches->pluck('name')->all());

            return null;
        });
    }

    /** A parcel is sent from this place: its units are promised here, or it is not. */
    public function promise(Request $request, string $carrier, int $place): RedirectResponse
    {
        $held = $this->placeOf(DeskOfThePage::in($request), $place);
        $reference = $request->validate(['parcel' => ['required', 'string', 'max:40']])['parcel'];
        $parcel = ProviderFulfillment::query()->where('provider', $held->provider)->where('reference', $reference)->first();

        return $this->done(fn (): string => $parcel !== null && $this->promises->promiseParcel($held, $parcel)
            ? translate('the_units_of_this_parcel_are_promised_here')
            : throw new NotDone(translate('this_place_has_not_enough_of_every_product')));
    }

    private function placeOf(DeskOfThePage $here, int $place): CarrierPlace
    {
        return CarrierPlace::query()->ofAccount($here->provider(), $here->accountKey())->findOrFail($place);
    }
}
