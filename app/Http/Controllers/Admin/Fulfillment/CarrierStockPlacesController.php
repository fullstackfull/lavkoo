<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Enums\Fulfillment\WayToShareStorage;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\CarrierDesk;
use App\Models\CarrierGoodsClearance;
use App\Models\CarrierPlace;
use App\Models\OtoGoodsKind;
use App\Models\Warehouse;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\DeskOfThePage;
use App\Services\Fulfillment\Depots\StockPlaces;
use App\Services\Fulfillment\OwnGoods\TransportClearance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What an account is used for, the places it knows, and whose count is the true one in each. */
class CarrierStockPlacesController extends CarrierDeskController
{
    public function __construct(private readonly CarrierDesks $desks, private readonly StockPlaces $places)
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $here = DeskOfThePage::in($request);

        return view('admin-views.fulfillment.desk.places', [
            'here' => $here,
            'desk' => $here->desk,
            'places' => CarrierPlace::query()->ofAccount($here->provider(), $here->accountKey())->with('warehouse')->orderByDesc('is_active')->orderBy('name')->get(),
            'waysToShareStorage' => CarrierDesks::canShareStorage() ? WayToShareStorage::cases() : [],
            'switches' => $this->desks->switchesOf($here->provider()),
            'clearances' => $this->makesParcels($here) ? CarrierGoodsClearance::query()->where('provider', $here->provider())->where('account_key', $here->accountKey())->orderBy('kind')->get() : null,
            'knownPlaces' => $this->desks->parcels($here->provider())?->placesOf($here->accountKey()) ?? [],
            'warehouses' => Schema::hasTable('warehouses') ? Warehouse::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function switches(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $offered = $this->desks->switchesOf($here->provider());
        $said = $request->validate(array_fill_keys($offered, ['boolean']) + [
            'fees_in_package' => ['nullable', 'array'], 'fees_in_package.*' => [Rule::in(CarrierDesk::FEES)], 'paid_through' => ['nullable', 'string', 'max:32', Rule::in(array_keys((array) config('fulfillment.providers')))],
            'owner' => ['required', Rule::enum(OwnerOfTheCount::class)], 'money_currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
        ] + (CarrierDesks::canShareStorage() ? ['storage_shared_by' => ['nullable', Rule::enum(WayToShareStorage::class)]] : [])
            + array_map(static fn (array $answers): array => ['nullable', Rule::in($answers)], CarrierDesk::DECISIONS));

        return $this->done(function () use ($here, $request, $said, $offered): string {
            $switches = array_combine($offered, array_map($request->boolean(...), $offered));
            $whereFees = $request->boolean('tells_where_fees_are_paid') ? ['fees_in_package' => $said['fees_in_package'] ?? null, 'paid_through' => $said['paid_through'] ?? null] : [];
            $this->desks->save($here->provider(), $here->accountKey(), $switches + $whereFees + array_intersect_key($said, CarrierDesk::DECISIONS + ['storage_shared_by' => 0]) + ['owner' => $said['owner'], 'money_currency' => $said['money_currency'] ?? null], by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    public function clear(Request $request, TransportClearance $clearance): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        abort_unless($this->makesParcels($here), 404);
        $said = $request->validate([
            'kind' => ['required', Rule::in(OtoGoodsKind::KINDS)], 'service' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'required_with:to', 'string', 'regex:/^[A-Z]{2}$/'], 'to' => ['nullable', 'required_with:from', 'string', 'regex:/^[A-Z]{2}$/'],
            'proof' => ['required', 'string', 'max:500'], 'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        return $this->done(function () use ($clearance, $here, $said): string {
            $clearance->clear(
                $here->provider(), $here->accountKey(), $said['kind'], $said['proof'], service: $said['service'] ?? '', road: isset($said['from']) ? $said['from'] . ':' . $said['to'] : '',
                validUntil: isset($said['valid_until']) ? Carbon::parse($said['valid_until']) : null, by: auth('admin')->id(),
            );

            return translate('it_is_written_down');
        });
    }

    public function withdraw(Request $request, string $carrier, int $clearance, TransportClearance $clearances): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        abort_unless($this->makesParcels($here), 404);
        $held = CarrierGoodsClearance::query()->where('provider', $here->provider())->where('account_key', $here->accountKey())->findOrFail($clearance);

        return $this->done(function () use ($clearances, $held): string {
            $clearances->withdraw($held);

            return translate('it_is_written_down');
        });
    }

    public function save(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $said = $request->validate([
            'place_code' => ['required', 'string', 'max:100'], 'name' => ['required', 'string', 'max:160'], 'pattern' => ['required', Rule::enum(PatternOfAPlace::class)],
            'owner' => ['nullable', Rule::enum(OwnerOfTheCount::class)], 'warehouse_id' => ['nullable', 'integer', 'min:1'], 'is_active' => ['boolean'],
            'contract_with' => ['nullable', 'string', 'max:160'], 'contract_number' => ['nullable', 'string', 'max:100'],
            'contract_from' => ['nullable', 'date_format:Y-m-d'], 'contract_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:contract_from'],
        ]);

        return $this->done(function () use ($here, $request, $said): string {
            $this->places->save($here->provider(), $here->accountKey(), ['is_active' => $request->boolean('is_active')] + $said, by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    public function prove(Request $request, string $carrier, int $place): RedirectResponse
    {
        $held = $this->placeOf(DeskOfThePage::in($request), $place);
        $proof = $request->validate(['proof' => ['required', 'string', 'max:500']])['proof'];

        return $this->done(function () use ($held, $proof): string {
            $this->places->proveContract($held, $proof, by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    public function owner(Request $request, string $carrier, int $place): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $held = $this->placeOf($here, $place);
        $said = $request->validate(['thing' => ['required', 'string', 'max:190'], 'owner' => ['required', Rule::enum(OwnerOfTheCount::class)]]);
        [$product, $variant] = $this->thingOf($here, $said['thing']);

        return $this->done(function () use ($held, $product, $variant, $said): string {
            $this->places->sayOwner($held, $product, $variant, OwnerOfTheCount::from($said['owner']), by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    private function placeOf(DeskOfThePage $here, int $place): CarrierPlace
    {
        return CarrierPlace::query()->ofAccount($here->provider(), $here->accountKey())->findOrFail($place);
    }

    private function makesParcels(DeskOfThePage $here): bool
    {
        return in_array('makes_parcels', $this->desks->switchesOf($here->provider()), true);
    }
}
