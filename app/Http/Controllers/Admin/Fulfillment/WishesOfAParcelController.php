<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\CarrierParcel;
use App\Services\Fulfillment\Centre\WishesOfAParcel;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\OwnGoods\ShipmentsOfTheDecisions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What a person tells the company of a parcel that waits: its size, whether it may be opened, a word for the courier, the courier of the shop. Nobody is asked. */
class WishesOfAParcelController extends CarrierDeskController
{
    public function __construct(private readonly WishesOfAParcel $wishes)
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function write(Request $request, ParcelsOfOwnGoods $parcels, int $id): RedirectResponse
    {
        $parcel = CarrierParcel::query()->where('provider_fulfillment_id', $id)->firstOrFail();
        $taken = array_keys($this->wishes->of($parcel));
        abort_if($taken === [], 404);
        $said = self::saidOf($request, $taken);

        return $this->done(static function () use ($parcels, $parcel, $said): string {
            $parcels->wish(parcel: $parcel, wishes: $said);

            return translate('it_is_written_down');
        }, typed: $said);
    }

    /** For a parcel that has no shipment yet, because its company takes none without these words. */
    public function make(Request $request, KeptDecisions $kept, ShipmentsOfTheDecisions $shipments, int $order): RedirectResponse
    {
        $name = $request->validate(['parcel' => ['required', 'string', 'max:64']])['parcel'];
        $row = $kept->ofOrder($order)->get($name);
        $chosen = $row === null ? null : WhoShips::fromArray($row->decision)->chosen;
        $taken = $chosen === null ? [] : $this->wishes->takenBy(provider: $chosen->account->provider, account: $chosen->account->id, service: $chosen->service);
        abort_if($taken === [], 404);
        $said = self::saidOf($request, $taken);

        return $this->done(static function () use ($shipments, $order, $name, $said): string {
            $shipments->makeWith(orderId: $order, name: $name, box: new BoxOfAParcel(wishes: $said));

            return translate('the_shipment_is_made_and_waits');
        }, typed: $said);
    }

    /** @param list<string> $taken @return array<string, mixed> an empty field takes back what was said before */
    private static function saidOf(Request $request, array $taken): array
    {
        $said = $request->validate(WishesOfAParcel::rules($taken)) + array_fill_keys($taken, null);

        return array_map(static fn (mixed $word): mixed => is_string($word) && trim($word) === '' ? null : $word, $said);
    }
}
