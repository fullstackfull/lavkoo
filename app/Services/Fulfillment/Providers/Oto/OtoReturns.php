<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ParcelJob;
use App\Models\Order;
use App\Models\OtoParcel;
use App\Models\OtoParcelUnit;
use App\Models\OtoReturn;
use App\Models\OtoReturnUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\WhoGoesForIt;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Brings a delivered parcel, or some of its units, back through OTO.
 *
 * It is the way of the goods and nothing else: no stock is added, no credit note written and no money given back by it, also when OTO says it arrived.
 * Those are decided where they always were, after somebody has looked at the goods.
 */
class OtoReturns
{
    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoClient $client,
        private readonly WhoGoesForIt $whoGoes,
    ) {
    }

    /** @param array<int, int> $units by order line; empty for all that is still out */
    public function ask(ProviderFulfillment $shipment, string $pickupCode, array $units = [], ?int $optionId = null, ?int $madeBy = null): OtoReturn
    {
        $parcel = OtoParcel::where('provider_fulfillment_id', $shipment->id)->first() ?? throw OtoRefusal::because('oto_this_parcel_was_not_planned');
        $account = $this->accountOf($parcel->oto_account_id);
        if (!$this->accounts->isOpen($account, OtoSwitch::Returning)) {
            throw OtoRefusal::because('oto_switch_is_off', translate(OtoSwitch::Returning->labelKey()));
        }
        if ($account->bool('dry_run', true)) {
            throw OtoRefusal::because('oto_only_rehearses');
        }

        try {
            $way = $this->whoGoes->mustBeWhoBroughtIt(shipment: $shipment, job: ParcelJob::BringBack, nth: OtoReturn::where('provider_fulfillment_id', $shipment->id)->count() + 1, units: array_filter(array_map(intval(...), $units)), service: null, isByAPerson: $madeBy !== null);
        } catch (NotDone $waits) {
            throw new OtoRefusal($waits->getMessage());
        }

        $return = DB::transaction(function () use ($shipment, $parcel, $units, $pickupCode, $optionId, $madeBy, $way): OtoReturn {
            Order::whereKey($shipment->order_id)->lockForUpdate()->firstOrFail();
            if ($shipment->refresh()->status !== FulfillmentStatus::Delivered) {
                throw OtoRefusal::because('oto_only_a_delivered_parcel_comes_back');
            }
            $free = $this->stillOut($shipment->id);
            $units = array_filter($units === [] ? $free->pluck('left', 'line')->all() : array_map(intval(...), $units), static fn (int $quantity): bool => $quantity !== 0);
            foreach ($units as $lineId => $quantity) {
                if (!$free->has($lineId) || $quantity < 0 || $quantity > $free[$lineId]->left) {
                    throw OtoRefusal::because('oto_these_units_are_not_free', $free[$lineId]->title ?? '#' . $lineId);
                }
            }
            if ($units === []) {
                throw OtoRefusal::because('oto_nothing_left_to_bring_back');
            }
            $return = OtoReturn::create([
                'provider_fulfillment_id' => $shipment->id, 'order_id' => $shipment->order_id, 'oto_account_id' => $parcel->oto_account_id, 'pickup_location_code' => $pickupCode,
                'delivery_option_id' => $optionId, 'state' => OtoReturn::ASKED, 'made_by' => $madeBy,
            ]);
            foreach ($units as $lineId => $quantity) {
                OtoReturnUnit::create(['oto_return_id' => $return->id, 'order_detail_id' => $lineId, 'sku' => $free[$lineId]->sku, 'quantity' => $quantity]);
            }
            $this->whoGoes->noteAsked($way);

            return $return;
        });

        $answer = $this->client->ask($account->account(), OtoOperation::CreateReturn, array_filter([
            'orderId' => $parcel->order_number, 'pickupLocationCode' => $pickupCode, 'deliveryOptionId' => $optionId, 'approvalStatus' => 'approved',
            'items' => $return->units->map(static fn (OtoReturnUnit $unit): array => ['sku' => $unit->sku, 'quantity' => $unit->quantity])->all(),
        ], static fn (mixed $value): bool => $value !== null), fulfillmentId: $shipment->id);

        $return->update(match (true) {
            $answer->ok() && $answer->text('returnOrderId') !== null => ['state' => OtoReturn::MADE, 'return_reference' => $answer->text('returnOrderId')],
            $answer->ok(), $answer->isUnknown() => ['last_error_code' => 'oto_no_answer'],
            default => ['state' => OtoReturn::REFUSED, 'last_error_code' => mb_substr($answer->code ?? $answer->kind, 0, 40)],
        });

        return $return;
    }

    /** Where a return stands; and for one whose answer was lost, whether OTO has it. */
    public function refresh(OtoReturn $return): void
    {
        $parcel = OtoParcel::where('provider_fulfillment_id', $return->provider_fulfillment_id)->firstOrFail();
        $account = $this->accountOf($return->oto_account_id);
        if (!$this->accounts->isOpen($account, OtoSwitch::Returning)) {
            return;
        }
        if ($return->state === OtoReturn::MADE) {
            $answer = $this->client->ask($account->account(), OtoOperation::ReturnDetails, ['orderId' => $return->return_reference]);
            $word = $answer->text('status') ?? $answer->text('returnStatus');
            if ($answer->ok() && $word !== null) {
                $return->update(['status_word' => mb_substr($word, 0, 60)]);
            }

            return;
        }

        $answer = $this->client->ask($account->account(), OtoOperation::ReturnDetails, ['parentOrderId' => $parcel->order_number]);
        $known = OtoReturn::where('oto_account_id', $return->oto_account_id)->whereNotNull('return_reference')->pluck('return_reference')->all();
        $wanted = $return->units->pluck('quantity', 'sku')->sortKeys()->all();
        $found = collect($answer->ok() ? $answer->rows('returns') : [])->first(static fn (array $row): bool => !in_array($row['orderId'] ?? null, $known, true)
            && collect($row['items'] ?? [])->pluck('quantityOrdered', 'sku')->map(static fn (mixed $quantity): int => (int) $quantity)->sortKeys()->all() === $wanted);
        if ($found !== null) {
            $return->update(['state' => OtoReturn::MADE, 'return_reference' => (string) $found['orderId'], 'last_error_code' => null]);
        }
    }

    /** Somebody looked in OTO's panel and found no such return, so its units are free again. */
    public function notMade(OtoReturn $return): bool
    {
        return OtoReturn::whereKey($return->id)->where('state', OtoReturn::ASKED)->update(['state' => OtoReturn::REFUSED, 'last_error_code' => 'seen_not_made']) === 1;
    }

    /** @return Collection<int, object{line: int, left: int, sku: string, title: string}> by order line */
    public function stillOut(int $shipmentId): Collection
    {
        $units = OtoParcelUnit::where('provider_fulfillment_id', $shipmentId)->get();
        $back = OtoReturnUnit::whereIn('oto_return_id', OtoReturn::where('provider_fulfillment_id', $shipmentId)->where('state', '!=', OtoReturn::REFUSED)->pluck('id'))
            ->get()->groupBy('order_detail_id');

        return $units->map(static fn (OtoParcelUnit $unit): object => (object) [
            'line' => $unit->order_detail_id, 'left' => $unit->quantity - (int) ($back[$unit->order_detail_id] ?? collect())->sum('quantity'), 'sku' => OtoOrderBody::skuOf($unit, $units), 'title' => $unit->title,
        ])->keyBy('line');
    }

    private function accountOf(int $id): ProviderConfig
    {
        return $this->accounts->account($id) ?? throw OtoRefusal::because('provider_account_missing');
    }
}
