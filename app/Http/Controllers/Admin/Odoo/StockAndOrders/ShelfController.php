<?php

namespace App\Http\Controllers\Admin\Odoo\StockAndOrders;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\WhenOdooIsSilent;
use App\Http\Controllers\Controller;
use App\Models\InventoryLocation;
use App\Models\OdooStockPlace;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\StockAndOrders\Panel\NamesInOdoo;
use App\Services\Odoo\StockAndOrders\Panel\ShelfPages;
use App\Services\Odoo\StockAndOrders\Stock\PlaceRefused;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaceDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The shelves of the store, who counts each, and who does each stage of a sale from it. */
class ShelfController extends Controller
{
    use SaysWhatHappened;

    public function __construct(
        private readonly ShelfPages $pages,
        private readonly StockPlaceDesk $desk,
        private readonly NamesInOdoo $names,
        private readonly Scopes $scopes,
    ) {
    }

    public function index(): View
    {
        if (!$this->pages->isMigrated()) {
            return view('admin-views.odoo.stock-and-orders.not-ready');
        }

        return view('admin-views.odoo.stock-and-orders.shelves', ['shelves' => $this->pages->shelves(), 'waiting' => $this->pages->waiting(), 'scopes' => $this->pages->scopes()]);
    }

    public function show(Request $request, InventoryLocation $location): View
    {
        $place = OdooStockPlace::query()->where('location_id', $location->id)->first();
        $scopes = $this->pages->scopes();
        $chosen = (int) $request->query('scope', $place?->scope_id ?? $scopes->keys()->first());

        return view('admin-views.odoo.stock-and-orders.shelf', [
            'location' => $location,
            'place' => $place ?? new OdooStockPlace(['location_id' => $location->id]),
            'scopes' => $scopes,
            'chosen' => $chosen,
            'names' => $this->names->of($scopes->has($chosen) ? $this->scopes->byId($chosen) : null),
            'contents' => $place?->isOpen() ? $this->pages->contents($place) : null,
        ]);
    }

    public function save(Request $request, InventoryLocation $location): RedirectResponse
    {
        $number = ['nullable', 'integer', 'min:1'];
        $values = $request->validate([
            'scope_id' => ['required', 'integer', Rule::exists('odoo_scopes', 'id')],
            'remote_location_id' => ['required', 'integer', 'min:1', Rule::unique('odoo_stock_places')->where('scope_id', $request->integer('scope_id'))->ignore($location->id, 'location_id')],
            'remote_unfit_location_id' => [...$number, 'different:remote_location_id'],
            'remote_delivery_type_id' => $number,
            'remote_receipt_type_id' => $number,
            'remote_customer_location_id' => $number,
            ...array_fill_keys(['balance_owner', 'hold_owner', 'shipping_owner', 'receiving_owner'], ['required', Rule::enum(KeptBy::class)]),
            'sharing' => ['required', Rule::enum(StockSharing::class)],
            'when_silent' => ['required', Rule::enum(WhenOdooIsSilent::class)],
            'silent_margin' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'longest_age_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'],
            'shelf_life_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);
        $values['silent_margin'] ??= 0;
        $values['shelf_life_days'] ??= 0;

        return $this->done(fn () => $this->desk->save(locationId: $location->id, values: $values), 'the_shelf_was_saved');
    }

    public function open(InventoryLocation $location): RedirectResponse
    {
        return $this->done(fn () => $this->desk->open(place: $this->placeOf($location)), 'odoo_counts_this_shelf_now');
    }

    public function close(InventoryLocation $location): RedirectResponse
    {
        return $this->done(fn () => $this->desk->close(place: $this->placeOf($location)), 'the_shelf_is_counted_as_before');
    }

    public function names(int $scope): RedirectResponse
    {
        return $this->done(fn () => $this->names->read($this->scopes->byId($scope) ?? throw new PlaceRefused('the_connection_with_odoo_is_not_known')), 'the_names_were_read_from_odoo');
    }

    private function placeOf(InventoryLocation $location): OdooStockPlace
    {
        return OdooStockPlace::query()->where('location_id', $location->id)->first() ?? throw new PlaceRefused('say_first_that_odoo_keeps_this_balance');
    }
}
