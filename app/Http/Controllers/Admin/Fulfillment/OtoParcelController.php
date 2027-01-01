<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\Order;
use App\Models\OtoAccount;
use App\Models\OtoParcel;
use App\Models\OtoReturn;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoBooking;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use App\Services\Fulfillment\Providers\Oto\OtoPanel;
use App\Services\Fulfillment\Providers\Oto\OtoParcelRequest;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use App\Services\Fulfillment\Providers\Oto\OtoPickupPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoRefusal;
use App\Services\Fulfillment\Providers\Oto\OtoReturns;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\SafeToast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Prepares a parcel for OTO, shows it, and makes it here. It leaves the shop only when somebody releases it on its own page. */
class OtoParcelController extends Controller
{
    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoParcels $parcels,
    ) {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
        $this->middleware(static function (Request $request, callable $next): mixed {
            abort_unless(OtoPanel::takesParcels(), 404);

            return $next($request);
        });
    }

    public function prepare(Request $request, int $order): View
    {
        return $this->form($request, Order::findOrFail($order));
    }

    public function preview(Request $request, int $order): View
    {
        $found = Order::findOrFail($order);
        try {
            return $this->form($request, $found, plan: $this->parcels->plan($this->asked($request, $found), anew: $request->boolean('anew')));
        } catch (OtoRefusal|ProviderUnavailableException $refusal) {
            return $this->form($request, $found, said: $refusal->getMessage());
        }
    }

    public function make(Request $request, int $order): RedirectResponse
    {
        try {
            $shipment = $this->parcels->make($this->asked($request, Order::findOrFail($order)));
        } catch (OtoRefusal|ProviderUnavailableException $refusal) {
            SafeToast::warning('', $refusal->getMessage());

            return redirect()->route('admin.fulfillment-providers.oto.parcels.prepare', $order)->withInput($request->except(['_token']));
        }
        SafeToast::success(translate('oto_parcel_is_ready_to_be_sent'));

        return redirect()->route('admin.fulfillment-providers.fulfillments.show', $shipment->id);
    }

    public function acceptPrice(int $id): RedirectResponse
    {
        return $this->telling(function () use ($id): string {
            $this->parcels->acceptPrice($this->parcelOf($id));

            return translate('action_done');
        });
    }

    public function offers(int $id): RedirectResponse
    {
        try {
            return back()->with('oto_offers', array_map(static fn ($offer): array => $offer->toArray(), $this->parcels->offersFor($this->parcelOf($id))));
        } catch (OtoRefusal|ProviderUnavailableException $refusal) {
            SafeToast::warning('', $refusal->getMessage());

            return back();
        }
    }

    public function bookAgain(Request $request, int $id, OtoBooking $booking): RedirectResponse
    {
        $option = (int) $request->validate(['option_id' => ['required', 'integer']])['option_id'];

        return $this->telling(function () use ($id, $option, $booking): string {
            $parcel = $this->parcelOf($id);
            $offer = collect($this->parcels->offersFor($parcel))->firstWhere('optionId', $option) ?? throw OtoRefusal::because('oto_this_offer_is_gone');
            $account = $this->accounts->account($parcel->oto_account_id) ?? throw OtoRefusal::because('provider_account_missing');
            $result = $booking->bookAgain(ProviderFulfillment::findOrFail($id), $parcel, $account, $offer);
            if (!$result->isAccepted()) {
                throw new OtoRefusal((string) $result->message);
            }

            return translate('send_result_accepted');
        });
    }

    public function bringBack(Request $request, int $id, OtoReturns $returns): RedirectResponse
    {
        $asked = $request->validate(['pickup_code' => ['required', 'string', 'max:100'], 'units' => ['nullable', 'array'], 'units.*' => ['nullable', 'integer', 'min:0']]);

        return $this->telling(function () use ($asked, $id, $returns): string {
            $return = $returns->ask(shipment: ProviderFulfillment::findOrFail($id), pickupCode: $asked['pickup_code'], units: array_map(intval(...), $asked['units'] ?? []), madeBy: auth('admin')->id());

            return translate('oto_return_state_' . $return->refresh()->state);
        });
    }

    public function returnNotMade(int $id, int $return, OtoReturns $returns): RedirectResponse
    {
        return $this->telling(static function () use ($id, $return, $returns): string {
            $returns->notMade(OtoReturn::where('provider_fulfillment_id', $id)->findOrFail($return)) || throw OtoRefusal::because('oto_this_was_asked_already');

            return translate('action_done');
        });
    }

    private function form(Request $request, Order $order, ?array $plan = null, ?string $said = null): View
    {
        $accounts = OtoAccount::where('enabled', true)->orderBy('id')->get();
        $replaces = $request->integer('replaces') ?: null;
        $address = OtoOrderBody::addressOf($order);
        $cityWord = trim((string) $request->input('city_word', $address['city'] ?? ''));

        return view('admin-views.fulfillment.oto.prepare', [
            'order' => $order, 'plan' => $plan, 'said' => $said, 'replaces' => $replaces,
            'places' => $accounts->mapWithKeys(static fn (OtoAccount $account): array => [$account->id => ['account' => $account, 'places' => app(OtoPickupPlaces::class)->usable($account->id)]]),
            'lines' => app(UnitsOfAnOrder::class)->linesOf($order),
            'address' => $address,
            'cityWord' => $cityWord,
            'cities' => app(OtoPlaces::class)->like(accountIds: $accounts->modelKeys(), country: DestinationCountry::deliveryOf($order->id), word: $cityWord),
        ]);
    }

    private function asked(Request $request, Order $order): OtoParcelRequest
    {
        $asked = $request->validate([
            'from' => ['required', 'string', 'regex:/^\d+:.+$/'],
            'units' => ['nullable', 'array'], 'units.*' => ['nullable', 'integer', 'min:0'],
            'weight_kg' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'length_cm' => ['nullable', 'numeric', 'gt:0', 'max:1000'], 'width_cm' => ['nullable', 'numeric', 'gt:0', 'max:1000'], 'height_cm' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'boxes' => ['nullable', 'integer', 'between:1,100'],
            'place' => ['nullable', 'string', 'max:40'],
            'option_id' => ['nullable', 'integer'], 'seen' => ['nullable', 'array'], 'seen.*' => ['numeric'],
            'customs_description' => ['nullable', 'string', 'max:191'], 'customs_value' => ['nullable', 'numeric', 'gt:0'], 'customs_currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'replaces' => ['nullable', 'integer'],
        ]);
        [$accountId, $pickupCode] = explode(':', $asked['from'], 2);
        $figure = static fn (string $field): ?float => isset($asked[$field]) ? (float) $asked[$field] : null;

        return new OtoParcelRequest(
            order: $order,
            accountId: (int) $accountId,
            pickupCode: $pickupCode,
            units: array_map(intval(...), $asked['units'] ?? []),
            weightKg: $figure('weight_kg'),
            lengthCm: $figure('length_cm'),
            widthCm: $figure('width_cm'),
            heightCm: $figure('height_cm'),
            boxes: (int) ($asked['boxes'] ?? 1),
            placeIdentity: $asked['place'] ?? null,
            optionId: isset($asked['option_id']) ? (int) $asked['option_id'] : null,
            customsDescription: $asked['customs_description'] ?? null,
            customsValue: $figure('customs_value'),
            customsCurrency: isset($asked['customs_currency']) ? strtoupper($asked['customs_currency']) : null,
            replaces: isset($asked['replaces']) ? (int) $asked['replaces'] : null,
            madeBy: auth('admin')->id(),
            seenPrice: isset($asked['option_id'], $asked['seen'][$asked['option_id']]) ? (float) $asked['seen'][$asked['option_id']] : null,
        );
    }

    private function parcelOf(int $shipmentId): OtoParcel
    {
        return OtoParcel::where('provider_fulfillment_id', $shipmentId)->firstOrFail();
    }

    /** @param callable(): string $work */
    private function telling(callable $work): RedirectResponse
    {
        try {
            SafeToast::success($work());
        } catch (OtoRefusal|ProviderUnavailableException $refusal) {
            SafeToast::warning('', $refusal->getMessage());
        }

        return back();
    }
}
