<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelStep;
use App\Models\DirectParcel;
use App\Models\DirectPickup;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Support\AppTime;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asks Aramex to come for parcels that have their waybills already, and calls it off (CreatePickup, CancelPickup and TrackPickup, read 2027-01-01).
 *
 * The parcels are named as shipments that exist, so no shipment is made by it; and what is called off is the visit. The parcels stay booked.
 */
class AramexPickups
{
    public function __construct(private readonly AramexClient $client, private readonly AramexShipment $shipment, private readonly StepsOfAParcel $steps)
    {
    }

    /**
     * @param Collection<int, DirectParcel> $parcels
     * @param bool $isApproved a person said yes to this very visit
     * @param bool $isWrittenDown the one parcel has its step already, by whoever asked there
     * @throws DirectRefusal
     */
    public function ask(AramexAccount $account, string $placeCode, Collection $parcels, CarbonInterface $readyAt, CarbonInterface $latestAt, CarbonInterface $closesAt, ?int $madeBy = null, bool $isApproved = false, bool $isWrittenDown = false): DirectPickup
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

        $pickup = DB::transaction(function () use ($account, $placeCode, $parcels, $readyAt, $latestAt, $closesAt, $madeBy, $isWrittenDown): DirectPickup {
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
            $isWrittenDown || $mine->each(fn (DirectParcel $parcel) => $this->steps->open($parcel->fulfillment, StepOfAParcel::Pickup, 'visit:' . $pickup->id, $readyAt, $madeBy));

            return $pickup;
        });

        return $this->send($pickup->refresh(), $account, $place);
    }

    /** One parcel, on the day somebody asked for and in the hours that are written with its place. */
    public function take(AramexAccount $account, ProviderFulfillment $shipment, CarrierParcelStep $step): DeskAnswer
    {
        $parcel = DirectParcel::where('provider_fulfillment_id', $shipment->id)->firstOrFail();
        $day = ($step->wanted_on ?? now())->toDateString();
        try {
            $before = $parcel->pickup_id === null ? null : DirectPickup::find($parcel->pickup_id);
            if ($before?->state === DirectParcel::ASKED) {
                // The first visit got no answer, and somebody wrote since that it was not asked for. Aramex is asked for it once more before another one.
                $before = $this->lookForIt($before, $account);
                if ($before->state === DirectParcel::MADE) {
                    return DeskAnswer::done($before->carrier_number ?? $before->reference);
                }
                $this->freeTheParcelsOf($before);
            }
            $hours = self::hoursOf($account->place((string) $parcel->place_code)) ?? throw DirectRefusal::because('direct_this_place_has_no_hours');
            $pickup = $this->ask($account, $parcel->place_code, collect([$parcel]), ...[...array_map(static fn (string $hour): Carbon => Carbon::parse($day . ' ' . $hour), $hours), 'madeBy' => $step->asked_by, 'isApproved' => $step->asked_by !== null, 'isWrittenDown' => true]);
        } catch (NotDone $refusal) {
            return DeskAnswer::refused($refusal->getMessage());
        }

        return match ($pickup->state) {
            DirectParcel::MADE => DeskAnswer::done($pickup->carrier_number ?? $pickup->carrier_guid),
            DirectParcel::ASKED => DeskAnswer::unknown(translate('direct_waits_for_the_booking_to_be_confirmed')),
            default => DeskAnswer::refused($pickup->status_text),
        };
    }

    /** @param array<string, mixed>|null $place @return list<string>|null from when it is ready, until when somebody may come, and when it closes */
    public static function hoursOf(?array $place): ?array
    {
        $hours = array_map(static fn (string $of): string => (string) ($place[$of] ?? ''), ['ready_from', 'collected_until', 'closes_at']);

        return array_filter($hours, static fn (string $hour): bool => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hour) !== 1) === [] ? $hours : null;
    }

    /** What became of a request whose answer was lost, by our own reference. Where Aramex does not know it, a person looks; it is not asked for again. */
    public function lookForIt(DirectPickup $pickup, AramexAccount $account): DirectPickup
    {
        $answer = $this->client->ask($account, AramexOperation::TrackPickup, ['Reference' => $pickup->carrier_number ?? $pickup->reference], $pickup->reference);
        if ($answer->ok() && in_array($answer->text('Reference'), [$pickup->carrier_number ?? $pickup->reference, $pickup->reference], true)) {
            $pickup->step('state', DirectParcel::ASKED, DirectParcel::MADE);
            $this->tellTheSteps($pickup, DeskAnswer::done($pickup->carrier_number ?? $pickup->reference));
            $pickup->update(['status_word' => mb_substr((string) $answer->text('LastStatus'), 0, 100) ?: null, 'status_text' => mb_substr((string) $answer->text('LastStatusDescription'), 0, 255) ?: null]);
        }

        return $pickup;
    }

    /** Somebody looked at Aramex and no courier was asked for. The parcels are free for another visit. */
    public function confirmNotAsked(DirectPickup $pickup): void
    {
        DB::transaction(function () use ($pickup): void {
            if ($pickup->step('state', DirectParcel::ASKED, 'refused')) {
                $this->tellTheSteps($pickup, DeskAnswer::refused(translate('direct_this_visit_was_not_asked_for')));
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
            DB::transaction(function () use ($pickup, $why): void {
                $pickup->update(['cancel_state' => DirectParcel::MADE]);
                $pickup->parcels->each(fn (DirectParcel $parcel) => $this->steps->calledOff(StepsOfAParcel::pickupOf($parcel->provider_fulfillment_id) ?? throw DirectRefusal::because('direct_this_visit_cannot_be_called_off'), $why));
                DirectParcel::where('pickup_id', $pickup->id)->update(['pickup_id' => null]);
            });
        } elseif (!$answer->isUnknown()) {
            $pickup->update(['cancel_state' => DirectParcel::NONE, 'status_text' => mb_substr((string) $answer->message, 0, 255) ?: null]);
        }

        return $pickup;
    }

    private function freeTheParcelsOf(DirectPickup $pickup): void
    {
        $pickup->step('state', DirectParcel::ASKED, 'refused') && DirectParcel::where('pickup_id', $pickup->id)->update(['pickup_id' => null]);
    }

    /** Every parcel of the visit has a step of its own in the shared book, and they are answered together. */
    private function tellTheSteps(DirectPickup $pickup, DeskAnswer $answer): void
    {
        foreach ($pickup->parcels()->get() as $parcel) {
            $step = StepsOfAParcel::pickupOf($parcel->provider_fulfillment_id);
            $step === null || $this->steps->learned($step, $answer);
        }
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
            $this->tellTheSteps($pickup, DeskAnswer::done($number ?? $guid));
        } elseif (in_array($answer->kind, [AramexAnswer::REFUSED, AramexAnswer::NOT_DONE], true)) {
            DB::transaction(function () use ($pickup, $answer): void {
                $this->tellTheSteps($pickup, DeskAnswer::refused($answer->message));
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
