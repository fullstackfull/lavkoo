<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\StockPlaceRule;
use App\Services\Fulfillment\Stock\GoodsInEveryPlace;
use App\Services\Fulfillment\Stock\RulesOfPlaces;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Where the units of a product are, each counted once, and how far the count of a place is trusted. */
class WhereGoodsStandController extends CarrierDeskController
{
    private const MOST_OF_ONE_CODE = 20;

    public function __construct()
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request, GoodsInEveryPlace $goods): View
    {
        $this->mustBeMigrated();
        $asked = trim((string) ($request->validate(['sku' => ['nullable', 'string', 'max:190'], 'variant' => ['nullable', 'string', 'max:190'], 'product' => ['nullable', 'integer']])['sku'] ?? ''));
        // Two markets may each sell a product under one code, so the others stand beside the one that is shown.
        $called = $asked === '' ? collect() : Product::withoutGlobalScopes()->where('code', $asked)->orderBy('id')->limit(self::MOST_OF_ONE_CODE)->get();
        $product = $called->firstWhere('id', $request->integer('product')) ?? $called->first();
        $variant = (string) $request->input('variant', '');
        $places = $product === null ? collect() : $goods->of($product, $variant);

        return view('admin-views.fulfillment.where-goods-stand', [
            'asked' => $asked, 'variant' => $variant, 'product' => $product, 'called' => $called, 'places' => $places, 'together' => GoodsInEveryPlace::together($places),
            'locations' => InventoryLocation::query()->active()->orderBy('name')->get(), 'rules' => StockPlaceRule::query()->get()->keyBy('inventory_location_id'),
        ]);
    }

    public function save(Request $request, int $location, RulesOfPlaces $rules): RedirectResponse
    {
        $this->mustBeMigrated();
        $place = InventoryLocation::query()->findOrFail($location);
        $said = $request->validate([
            'image_of_location_id' => ['nullable', 'integer', 'min:1'], 'goods_of' => ['nullable', 'string', 'max:60'], 'trusted_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'shortest_life_days' => ['nullable', 'integer', 'min:0', 'max:3650'], 'stops_when_old' => ['boolean'],
        ]);

        return $this->done(function () use ($place, $request, $said, $rules): string {
            $numbers = array_map(static fn (string $field): ?int => isset($said[$field]) ? (int) $said[$field] : null, ['image_of_location_id' => 'image_of_location_id', 'trusted_hours' => 'trusted_hours', 'shortest_life_days' => 'shortest_life_days']);
            $rules->save($place, $numbers + ['goods_of' => $said['goods_of'] ?? '', 'stops_when_old' => $request->boolean('stops_when_old')], by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    private function mustBeMigrated(): void
    {
        abort_unless(StockPlaceRule::isReady(), 404);
    }
}
