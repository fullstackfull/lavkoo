<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Enums\Fulfillment\DeliveryShare;
use App\Enums\Fulfillment\WarehouseChoice;
use App\Models\Warehouse;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Prices\DeliveryOfSeveralParcels;
use App\Services\Fulfillment\Decision\Warehouses\ChoiceOfAWarehouse;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\ProductCountry;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** An order whose goods lie in several places, for one market at a time: which warehouse sends, and how the one price of the delivery is shared among the parcels. */
class WarehousesController extends WhoShipsController
{
    private const MOST = 500;

    public function __construct(StandingOfAccounts $standing, private readonly ChoiceOfAWarehouse $choices, private readonly DeliveryOfSeveralParcels $delivery, TablesOfTheShop $tables)
    {
        parent::__construct($standing);
        $this->middleware(static fn (Request $request, Closure $next): mixed => $tables->has('warehouses') ? $next($request) : self::waitsFor('2026_08_09_700007_create_warehouses_table'));
    }

    public function show(Request $request): View
    {
        $markets = ProductCountry::offered();
        $market = $request->string('market')->toString() ?: $markets[0];
        abort_unless(in_array($market, $markets, true), 404);
        $kept = $this->choices->of($market);

        return view('admin-views.fulfillment.who-ships.warehouses', [
            'market' => $market,
            'chosen' => array_combine($markets, array_map(fn (string $one): WarehouseChoice => $this->choices->of($one)['choice'], $markets)),
            'share' => $this->delivery->of($market),
            'ranks' => array_map(static fn (int $at): int => $at + 1, array_flip($kept['order'])),
            'warehouses' => Warehouse::query()->where('status', Warehouse::STATUS_ACTIVE)->where(static fn ($those) => $those->whereNull('seller_id')->orWhereIn('id', $kept['order']))
                ->orderBy('name')->limit(self::MOST)->get(),
        ]);
    }

    public function choose(Request $request, string $market): RedirectResponse
    {
        $said = $request->validate([
            'choice' => ['required', Rule::enum(WarehouseChoice::class)],
            'rank' => ['array', 'max:' . self::MOST], 'rank.*' => ['nullable', 'integer', 'min:1', 'max:' . self::MOST, 'distinct'],
        ]);
        $ranks = array_filter($said['rank'] ?? []);
        asort($ranks);

        return $this->saving(fn () => $this->choices->write(market: $market, choice: WarehouseChoice::from($said['choice']), order: array_keys($ranks)));
    }

    public function share(Request $request, string $market): RedirectResponse
    {
        $said = $request->validate(['share' => ['required', Rule::enum(DeliveryShare::class)]]);

        return $this->saving(fn () => $this->delivery->write($market, DeliveryShare::from($said['share'])));
    }
}
