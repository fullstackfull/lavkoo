<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Models\DirectParcel;
use App\Models\DirectPickup;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Centre\AskingACompany;
use App\Services\Fulfillment\Centre\PageOfAnAccount;
use App\Services\Fulfillment\Centre\PageOfTheCourier;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexBooking;
use App\Services\Fulfillment\Providers\Aramex\AramexPickups;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** The visits of Aramex's courier, and the parcels whose price went up before they left. Whoever presses a button here has approved that one step. */
class CourierController extends WhoShipsController
{
    public function __construct(StandingOfAccounts $standing, private readonly PageOfAnAccount $page, private readonly PageOfTheCourier $courier, private readonly AramexPickups $pickups)
    {
        parent::__construct($standing);
        $this->middleware(static fn (Request $request, Closure $next): mixed => DirectSchema::ready() ? $next($request) : self::waitsFor('2027_09_13_100000_create_the_parcels_of_direct_carriers'));
    }

    public function show(string $carrier, int $account): View
    {
        $standing = $this->aramex($carrier, $account);

        return view('admin-views.fulfillment.who-ships.courier', $this->page->head($standing) + $this->courier->of(AramexAccount::numbered($account)));
    }

    public function ask(Request $request, string $carrier, int $account): RedirectResponse
    {
        $this->aramex($carrier, $account);
        $asked = $request->validate([
            'place' => ['required', 'string', 'max:60'], 'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ready_at' => ['required', 'date_format:H:i'], 'latest_at' => ['required', 'date_format:H:i'], 'closes_at' => ['required', 'date_format:H:i'],
        ]);
        $at = static fn (string $hour): Carbon => Carbon::createFromFormat('Y-m-d H:i', $asked['day'] . ' ' . $asked[$hour]);

        return AskingACompany::through(function () use ($account, $asked, $at): string {
            $visit = $this->pickups->ask(
                account: AramexAccount::numbered($account), placeCode: $asked['place'], parcels: $this->courier->waiting($account)->where('place_code', $asked['place'])->get(),
                readyAt: $at('ready_at'), latestAt: $at('latest_at'), closesAt: $at('closes_at'), madeBy: $this->by(), isApproved: true,
            );

            return match ($visit->state) {
                DirectParcel::MADE => translate('the_courier_was_asked_to_come'),
                DirectParcel::ASKED => throw DirectRefusal::because('entrusted_waits_for_the_company'),
                default => throw new DirectRefusal($visit->status_text ?: translate('direct_carrier_refused')),
            };
        });
    }

    public function look(string $carrier, int $account, int $visit): RedirectResponse
    {
        $asked = $this->visitOf($carrier, $account, $visit);

        return AskingACompany::through(fn (): string => translate('pickup_state_' . $this->pickups->lookForIt($asked, AramexAccount::numbered($account))->state));
    }

    /** A person looked at Aramex and found no visit, so the parcels may be asked for again. */
    public function notAsked(string $carrier, int $account, int $visit, AuditLogger $audit): RedirectResponse
    {
        $asked = $this->visitOf($carrier, $account, $visit);

        return AskingACompany::through(function () use ($asked, $audit): string {
            $this->pickups->confirmNotAsked($asked);
            $audit->record(action: 'shipping.courier_was_not_asked', subject: ['type' => 'direct_pickup', 'id' => $asked->id], after: ['reference' => $asked->reference]);

            return translate('the_parcels_wait_for_a_new_visit');
        });
    }

    public function callOff(Request $request, string $carrier, int $account, int $visit): RedirectResponse
    {
        $asked = $this->visitOf($carrier, $account, $visit);
        $why = $request->validate(['why' => ['required', 'string', 'max:200']])['why'];

        return AskingACompany::through(function () use ($asked, $account, $why): string {
            $answer = $this->pickups->callOff(pickup: $asked, account: AramexAccount::numbered($account), why: $why, isApproved: true);

            return match ($answer->cancel_state) {
                DirectParcel::MADE => translate('pickup_state_cancelled'),
                DirectParcel::ASKED => throw DirectRefusal::because('entrusted_waits_for_the_company'),
                default => throw new DirectRefusal($answer->status_text ?: translate('direct_carrier_refused')),
            };
        });
    }

    /** The dearer price is taken exactly as it was read: one that moved again is read again first. */
    public function takePrice(Request $request, string $carrier, int $account, int $parcel, AramexBooking $booking, AuditLogger $audit): RedirectResponse
    {
        $this->aramex($carrier, $account);
        $dearer = $this->courier->dearer($account)->findOrFail($parcel);
        $read = (float) $request->validate(['price' => ['required', 'numeric', 'min:0', 'max:9999999']])['price'];

        return AskingACompany::through(static function () use ($dearer, $read, $booking, $audit): string {
            if (abs($read - $dearer->price_to_review) > 0.0001 || !$booking->acceptPrice($dearer)) {
                throw DirectRefusal::because('the_price_moved_again_read_it_first');
            }
            $audit->record(
                action: 'shipping.dearer_price_taken', subject: ['type' => 'order', 'id' => $dearer->order_id],
                before: ['price' => $dearer->price, 'currency' => $dearer->price_currency], after: ['price' => $dearer->price_to_review, 'currency' => $dearer->price_currency],
            );

            return translate('the_new_price_is_taken_send_the_parcel_again');
        });
    }

    private function aramex(string $carrier, int $account): StandingOfAnAccount
    {
        abort_unless($carrier === AramexAccount::CODE, 404);

        return $this->standingOf($carrier, $account);
    }

    private function visitOf(string $carrier, int $account, int $visit): DirectPickup
    {
        $this->aramex($carrier, $account);

        return $this->courier->visits($account)->findOrFail($visit);
    }
}
