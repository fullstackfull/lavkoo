<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Models\DirectParcel;
use App\Models\DirectPickup;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Support\AppTime;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asks Aramex to come for parcels that have their waybills already, and calls it off (CreatePickup, CancelPickup and TrackPickup, read 2027-01-01).
 *
 * The parcels are named as shipments that exist, so no shipment is made by it; and what is called off is the visit. The parcels stay booked.
 */
class AramexPickups
{
    public function __construct(private readonly AramexClient $client, private readonly AramexShipment $shipment)
    {
    }

    /**
     * @param Collection<int, DirectParcel> $parcels
     * @param bool $isApproved a person said yes to this very visit
     * @throws DirectRefusal
     */
    public function ask(AramexAccount $account, string $placeCode, Collection $parcels, CarbonInterface $readyAt, CarbonInterface $latestAt, CarbonInterface $closesAt, ?int $madeBy = null, bool $isApproved = false): DirectPickup
    {
        $account->mustLet(CarrierOperation::AskPickup, $isApproved);
        $account->mustBeInRole(CarrierRole::Pickup);
        $account->mustTakeBookings();
        $place = $account->place($placeCode) ?? throw DirectRefusal::because('direct_this_place_is_not_used');
        $missing = array_values(array_filter(['pickup_package_type', 'weight_unit', 'volume_unit'], static fn (string $term): bool => $account->term($term) === null));
        if ($missing !== []) {
            throw DirectRefusal::because('direct_account_is_not_complete', implode(', ', $missing));
        }
        if ($readyAt->isPast() || $latestAt->lt($readyAt) || $closesAt->lt($latestAt)) {
            throw DirectRefusal::because('direct_these_hours_do_not_fit');
        }

        $pickup = DB::transaction(function () use ($account, $placeCode, $parcels, $readyAt, $latestAt, $closesAt, $madeBy): DirectPickup {
            $mine = DirectParcel::whereIn('id', $parcels->pluck('id'))->lockForUpdate()->get();
            $fits = $mine->isNotEmpty() && $mine->every(static fn (DirectParcel $parcel): bool => $parcel->provider === AramexAccount::CODE && $parcel->account_id === $account->config->accountId
                && $parcel->place_code === $placeCode && !$parcel->isReturn() && $parcel->booking_state === DirectParcel::MADE && $parcel->pickup_id === null);
            if (!$fits) {
                throw DirectRefusal::because('direct_these_parcels_cannot_be_collected');
            }
            $nth = (int) DirectPickup::where('provider', AramexAccount::CODE)->where('account_id', $account->config->accountId)->lockForUpdate()->count() + 1;
            $pickup = DirectPickup::create([
                'provider' => AramexAccount::CODE, 'account_id' => $account->config->accountId, 'reference' => $account->config->string('reference_prefix') . "P{$nth}", 'place_code' => $placeCode,
                'ready_at' => AppTime::local($readyAt), 'latest_at' => AppTime::local($latestAt), 'closes_at' => AppTime::local($closesAt), 'made_by' => $madeBy,
            ]);
            DirectParcel::whereIn('id', $mine->pluck('id'))->update(['pickup_id' => $pickup->id]);

            return $pickup;
        });

        return $this->send($pickup->refresh(), $account, $place);
    }

    /** What became of a request whose answer was lost, by our own reference. Where Aramex does not know it, a person looks; it is not asked for again. */
    public function lookForIt(DirectPickup $pickup, AramexAccount $account): DirectPickup
    {
        $answer = $this->client->ask($account, AramexOperation::TrackPickup, ['Reference' => $pickup->carrier_number ?? $pickup->reference], $pickup->reference);
        if ($answer->ok() && in_array($answer->text('Reference'), [$pickup->carrier_number ?? $pickup->reference, $pickup->reference], true)) {
            $pickup->step('state', DirectParcel::ASKED, DirectParcel::MADE);
            $pickup->update(['status_word' => mb_substr((string) $answer->text('LastStatus'), 0, 100) ?: null, 'status_text' => mb_substr((string) $answer->text('LastStatusDescription'), 0, 255) ?: null]);
        }

        return $pickup;
    }

    /** Somebody looked at Aramex and no courier was asked for. The parcels are free for another visit. */
    public function confirmNotAsked(DirectPickup $pickup): void
    {
        DB::transaction(static function () use ($pickup): void {
            if ($pickup->step('state', DirectParcel::ASKED, 'refused')) {
                DirectParcel::where('pickup_id', $pickup->id)->update(['pickup_id' => null]);
            }
        });
    }

    /** @throws DirectRefusal where there is nothing that could be called off */
    public function callOff(DirectPickup $pickup, AramexAccount $account, string $why, bool $isApproved = false): DirectPickup
    {
        $account->mustLet(CarrierOperation::CancelPickup, $isApproved);
        if ($pickup->state !== DirectParcel::MADE || $pickup->carrier_guid === null || $pickup->cancel_state === DirectParcel::MADE) {
            throw DirectRefusal::because('direct_this_visit_cannot_be_called_off');
        }
        $pickup->update(['cancel_state' => DirectParcel::ASKED]);
        $answer = $this->client->ask($account, AramexOperation::CancelPickup, ['PickupGUID' => $pickup->carrier_guid, 'Comments' => $why], $pickup->reference);
        if ($answer->ok()) {
            DB::transaction(static function () use ($pickup): void {
                $pickup->update(['cancel_state' => DirectParcel::MADE]);
                DirectParcel::where('pickup_id', $pickup->id)->update(['pickup_id' => null]);
            });
        } elseif (!$answer->isUnknown()) {
            $pickup->update(['cancel_state' => DirectParcel::NONE, 'status_text' => mb_substr((string) $answer->message, 0, 255) ?: null]);
        }

        return $pickup;
    }

    /** @param array<string, mixed> $place */
    private function send(DirectPickup $pickup, AramexAccount $account, array $place): DirectPickup
    {
        if (!$pickup->step('state', DirectParcel::NONE, DirectParcel::ASKED)) {
            return $pickup;
        }
        $answer = $this->client->ask($account, AramexOperation::CreatePickup, ['Pickup' => $this->bodyOf($pickup, $account, $place)], $pickup->reference);
        $number = $answer->text('ProcessedPickup.ID');
        $guid = $answer->text('ProcessedPickup.GUID');
        if ($answer->ok() && ($number !== null || $guid !== null)) {
            $pickup->update(['state' => DirectParcel::MADE, 'carrier_number' => $number, 'carrier_guid' => $guid]);
        } elseif (in_array($answer->kind, [AramexAnswer::REFUSED, AramexAnswer::NOT_DONE], true)) {
            DB::transaction(static function () use ($pickup, $answer): void {
                $pickup->update(['state' => 'refused', 'status_text' => mb_substr((string) $answer->message, 0, 255) ?: null]);
                DirectParcel::where('pickup_id', $pickup->id)->update(['pickup_id' => null]);
            });
        }

        return $pickup->refresh();
    }

    /** @param array<string, mixed> $place @return array<string, mixed> `Pickup` of the contract, in its order */
    private function bodyOf(DirectPickup $pickup, AramexAccount $account, array $place): array
    {
        $written = static fn (CarbonInterface $at): string => $at->format('Y-m-d\TH:i:s');
        $parcels = $pickup->parcels()->orderBy('id')->get();
        $cubic = static fn (DirectParcel $one): float => ($one->length_cm ?? 0) * ($one->width_cm ?? 0) * ($one->height_cm ?? 0) * $one->boxes;

        return [
            'PickupAddress' => AramexShipment::addressOfAPlace($place),
            'PickupContact' => $this->shipment->contactOfAPlace($account, $place),
            'PickupLocation' => (string) ($place['stands_at'] ?? ''),
            'PickupDate' => $written($pickup->ready_at),
            'ReadyTime' => $written($pickup->ready_at),
            'LastPickupTime' => $written($pickup->latest_at),
            'ClosingTime' => $written($pickup->closes_at),
            'Comments' => '',
            'Reference1' => $pickup->reference,
            'Vehicle' => null,
            'PickupItems' => ['PickupItemDetail' => $parcels->groupBy(static fn (DirectParcel $one): string => $one->service . '|' . $one->service_kind)->map(static fn (Collection $alike): array => [
                'ProductGroup' => $alike[0]->service,
                'ProductType' => $alike[0]->service_kind,
                'NumberOfShipments' => $alike->count(),
                'PackageType' => $account->term('pickup_package_type'),
                'Payment' => $account->term('payment_type'),
                'ShipmentWeight' => ['Unit' => $account->term('weight_unit'), 'Value' => round($alike->sum('weight_kg'), 3)],
                'ShipmentVolume' => $alike->sum($cubic) > 0 ? ['Unit' => $account->term('volume_unit'), 'Value' => $alike->sum($cubic)] : null,
                'NumberOfPieces' => (int) $alike->sum('boxes'),
                'CashAmount' => null,
                'ExtraCharges' => null,
                'ShipmentDimensions' => null,
                'Comments' => null,
            ])->values()->all()],
            'ExistingShipments' => ['ExistingShipment' => $parcels->map(static fn (DirectParcel $one): array => [
                'Number' => $one->waybill_number, 'OriginEntity' => $one->account_entity, 'ProductGroup' => $one->service,
            ])->all()],
        ];
    }
}
