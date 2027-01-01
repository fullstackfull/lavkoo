<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Models\EntrustedParcel;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Centre\AskingACompany;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Centre\PageOfWhatWasBookedThere;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedParcels;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedSchema;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** A parcel somebody booked on the company's own page, brought here to be followed, and the code Flextock shows there for an order. Nothing is booked from here. */
class BookedThereController extends WhoShipsController
{
    public function __construct(StandingOfAccounts $standing, private readonly PageOfWhatWasBookedThere $booked, private readonly EntrustedParcels $parcels, private readonly AuditLogger $audit)
    {
        parent::__construct($standing);
        $this->middleware(static fn (Request $request, Closure $next): mixed => EntrustedSchema::ready() ? $next($request) : self::waitsFor('2027_09_12_100000_create_what_entrusted_parcels_need'));
    }

    public function show(Request $request, PageOfAnAccount $page, string $carrier, int $account): View
    {
        $standing = $this->entrusted($carrier, $account);

        return view('admin-views.fulfillment.who-ships.booked', $page->head($standing) + $this->booked->of($standing, $request->integer('order') ?: null));
    }

    public function follow(Request $request, string $carrier, int $account): RedirectResponse
    {
        $standing = $this->entrusted($carrier, $account);
        $said = $request->validate([
            'order' => ['required', 'integer', 'min:1'], 'service' => ['required', Rule::in(array_column(EntrustedCompanies::servicesOf($carrier), 'value'))], 'number' => ['required', 'string', 'max:120'],
            'units' => ['required', 'array'], 'units.*' => ['nullable', 'integer', 'min:0'],
        ]);
        $order = $this->booked->orderOf($standing, (int) $said['order']) ?? throw ValidationException::withMessages(['order' => translate('this_shop_has_no_order_with_this_number')]);
        $units = array_filter(array_map(intval(...), $said['units']));
        $units !== [] || throw ValidationException::withMessages(['units' => translate('say_what_is_in_the_parcel')]);

        return AskingACompany::through(function () use ($order, $account, $said, $units): string {
            $shipment = $this->parcels->follow(order: $order, accountId: $account, service: EntrustedService::from($said['service']), number: $said['number'], units: $units, madeBy: $this->by());
            $this->audit->record(action: 'shipping.parcel_booked_there_is_followed', subject: ['type' => 'order', 'id' => $order->id], after: ['shipment' => $shipment->id, 'number' => $said['number']]);

            return translate('the_parcel_is_followed_from_now_on');
        }, typed: $said);
    }

    public function code(Request $request, string $carrier, int $account, int $fulfillment): RedirectResponse
    {
        $this->entrusted($carrier, $account);
        $parcel = EntrustedParcel::query()->where('carrier_account_id', $account)->where('provider_fulfillment_id', $fulfillment)->firstOrFail();
        $code = $request->validate(['code' => ['required', 'string', 'max:60']])['code'];

        return AskingACompany::through(function () use ($parcel, $code): string {
            $before = $parcel->remote_code;
            $this->parcels->learnCode(fulfillmentId: (int) $parcel->provider_fulfillment_id, code: $code);
            $this->audit->record(action: 'shipping.code_of_the_company_written', subject: ['type' => 'provider_fulfillment', 'id' => $parcel->provider_fulfillment_id], before: ['code' => $before], after: ['code' => $parcel->refresh()->remote_code]);

            return translate('the_company_knows_this_code_and_it_is_kept');
        });
    }

    private function entrusted(string $carrier, int $account): StandingOfAnAccount
    {
        abort_unless(in_array($carrier, EntrustedCompanies::codes(), true), 404);

        return $this->standingOf($carrier, $account);
    }
}
