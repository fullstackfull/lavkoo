<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectParcel;
use App\Models\DirectPickup;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use Illuminate\Database\Eloquent\Builder;

/** What waits for Aramex's courier, when they come, and which parcels wait because their price went up. To show it asks nobody. */
final readonly class PageOfTheCourier
{
    private const VISITS = 12;
    private const PRICES = 50;

    /** @return array<string, mixed> */
    public function of(AramexAccount $account): array
    {
        $id = (int) $account->config->accountId;

        return [
            'places' => collect((array) $account->config->get('pickup_places'))->pluck('code')->filter(static fn (mixed $code): bool => is_string($code) && $account->place($code) !== null)
                ->mapWithKeys(static fn (string $code): array => [$code => (string) ($account->place($code)['name'] ?? '') ?: $code]),
            'waiting' => $this->waiting($id)->selectRaw('place_code, count(*) as many')->groupBy('place_code')->pluck('many', 'place_code'),
            'visits' => $this->visits($id)->withCount('parcels')->latest('id')->limit(self::VISITS)->get(),
            'dearer' => $this->dearer($id)->oldest('id')->limit(self::PRICES)->get(),
            'mayAsk' => $account->lets(CarrierOperation::AskPickup),
            'mayCallOff' => $account->lets(CarrierOperation::CancelPickup),
        ];
    }

    /** Booked, still with us and in no visit. */
    public function waiting(int $accountId): Builder
    {
        return $this->deliveries($accountId)->where('booking_state', DirectParcel::MADE)->whereNull('pickup_id')
            ->whereHas('fulfillment', static fn (Builder $shipment): Builder => $shipment->where('status', FulfillmentStatus::Submitted->value));
    }

    public function dearer(int $accountId): Builder
    {
        return $this->deliveries($accountId)->where('booking_state', DirectParcel::NONE)->whereNotNull('price_to_review');
    }

    public function visits(int $accountId): Builder
    {
        return DirectPickup::query()->where('provider', AramexAccount::CODE)->where('account_id', $accountId);
    }

    private function deliveries(int $accountId): Builder
    {
        return DirectParcel::query()->where('provider', AramexAccount::CODE)->where('account_id', $accountId)->where('direction', DirectParcel::DELIVERY);
    }
}
