<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\OtoParcel;
use App\Models\OtoReturn;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FulfillmentRecovery;
use Illuminate\Database\Eloquent\Builder;

/** The net under everything OTO should have told and did not. A shop without an account of OTO is known by its settings, and its database is asked nothing. */
class OtoSweep
{
    private const AT_ONCE = 50;

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly FulfillmentRecovery $recovery,
        private readonly OtoNotifications $notifications,
        private readonly OtoReturns $returns,
        private readonly OtoBooking $booking,
        private readonly OtoRates $rates,
        private readonly OtoCheckout $checkout,
        private readonly OtoMoneyNotices $moneyNotices,
    ) {
    }

    /** @return int how many things were looked at */
    public function run(): int
    {
        if (!config('fulfillment.enabled') || !OtoAccounts::wereEverOpened() || $this->accounts->accounts() === []) {
            return 0;
        }
        $looked = $this->notifications->workOnWaiting(self::AT_ONCE)
            + $this->recovery->pollCarrier(OtoAccounts::identity(), self::AT_ONCE)
            + $this->closeWhatNobodyWaitsFor()
            + $this->followReturns()
            + $this->moneyNotices->work();
        $this->rates->forgetOld();
        $this->checkout->forgetOld();

        return $looked;
    }

    private function closeWhatNobodyWaitsFor(): int
    {
        return $this->each(
            OtoParcel::whereIn('order_state', [OtoParcel::ASKED, OtoParcel::MADE])->whereIn('shipment_state', [OtoParcel::NONE, OtoParcel::REFUSED, OtoParcel::CANCELLED])
                ->whereHas('fulfillment', static fn (Builder $shipment): Builder => $shipment->where('status', FulfillmentStatus::Cancelled->value)->orWhereNotNull('cancel_requested_at')),
            function (OtoParcel $parcel): void {
                $account = $this->accounts->account($parcel->oto_account_id);
                if ($account !== null && $this->accounts->isOpen($account, OtoSwitch::Cancelling)) {
                    $this->booking->closeOrder($parcel, $account);
                }
            },
        );
    }

    private function followReturns(): int
    {
        return $this->each(
            OtoReturn::whereIn('state', [OtoReturn::ASKED, OtoReturn::MADE])->where('updated_at', '<', now()->subMinutes(30))
                ->where(static fn (Builder $open): Builder => $open->whereNull('status_word')->orWhereNotIn('status_word', ['reverseReturned', 'reverseConfirmReturn', 'confirmedReturn', 'returned', 'canceledReturn', 'canceled'])),
            function (OtoReturn $return): void {
                $this->returns->refresh($return);
                $return->touch();
            },
        );
    }

    /** One account that is shut or does not answer does not stop the others. */
    private function each(Builder $rows, callable $work): int
    {
        return $rows->orderBy('updated_at')->limit(self::AT_ONCE)->get()->each(static function (OtoParcel|OtoReturn $row) use ($work): void {
            try {
                $work($row);
            } catch (ProviderUnavailableException|OtoRefusal) {
                $row->touch();
            }
        })->count();
    }
}
