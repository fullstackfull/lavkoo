<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelUnit;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\OrderEligibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Makes a parcel of the shop's own goods for any shipping company, and writes down with it the decision it was made by. Nothing is sent here: what is made
 * waits like every other shipment until it is released, and then goes through the one dispatcher, which books it once.
 *
 * The order is locked while its units are taken. Of two that want the same unit at the same moment, directly or through a platform, one gets it.
 */
class ParcelsOfOwnGoods
{
    public const SWITCH = 'makes_parcels';

    public function __construct(
        private readonly CarrierDesks $desks,
        private readonly WhoHoldsAnOrder $holders,
        private readonly UnitsOfAnOrder $units,
        private readonly MoneyOfOwnGoods $money,
        private readonly OrderEligibility $eligibility,
        private readonly FulfillmentRouter $router,
    ) {
    }

    /**
     * What the parcel would be: its units, what it is worth and what is collected with it. Writes nothing.
     *
     * @return array{lines: Collection, units: array<int, int>, money: MoneyAssessment}
     *
     * @throws NotDone
     */
    public function look(ParcelPlan $plan): array
    {
        if (!CarrierParcelSchema::ready() || !FulfillmentSchema::shipmentsNameTheirAccount() || !self::isFor($plan->account->provider->code())) {
            throw new NotDone(translate('this_carrier_takes_no_goods_of_the_shop_here'));
        }
        $this->desks->mustBeOn($plan->account->provider->code(), CarrierDesks::keyOf($plan->account), self::SWITCH);
        $holder = $this->holders->insteadOfTheShop($plan->order);
        if ($holder !== null) {
            throw new NotDone(translate($holder . '_is_not_sent_by_the_shop'));
        }
        if (!$this->eligibility->isEligible($plan->order, $plan->account)) {
            throw new NotDone(translate('this_order_is_not_ready_to_be_sent'));
        }

        $lines = $plan->replaces === null ? $this->units->linesOf($plan->order) : $this->linesOfWhatIsReplaced($plan->order, $plan->replaces);
        $units = self::unitsOf($plan, $lines);
        $money = $this->money->ofPlan($plan->order, $lines, $units, $plan->account);
        $money = $plan->replaces === null ? $money : $this->money->withoutCash($money);
        if ($money->blockedReason !== null) {
            throw new NotDone(translate($money->blockedReason));
        }

        return ['lines' => $lines, 'units' => $units, 'money' => $money];
    }

    /** @throws NotDone where nothing was made */
    public function make(ParcelPlan $plan): ProviderFulfillment
    {
        return DB::transaction(function () use ($plan): ProviderFulfillment {
            $order = Order::whereKey($plan->order->id)->lockForUpdate()->firstOrFail();
            $plan = new ParcelPlan($order, $plan->account, $plan->decision, $plan->units, $plan->leavesFrom, $plan->replaces, $plan->madeBy);
            ['lines' => $lines, 'units' => $units, 'money' => $money] = $this->look($plan);

            $shipment = $this->router->parcelOfOwnGoods(
                order: $order,
                provider: $plan->account->provider,
                account: $plan->account,
                contents: json_encode([$units, CarrierDesks::keyOf($plan->account), $plan->leavesFrom, $plan->replaces], JSON_THROW_ON_ERROR),
                madeBy: $plan->madeBy,
            );
            $shipment->forceFill($money->columns())->save();
            $this->writeUnits($shipment, $units, $lines, $money->decimals);
            CarrierParcel::create([
                'provider_fulfillment_id' => $shipment->id, 'order_id' => $order->id, 'provider' => $shipment->provider, 'account_key' => CarrierDesks::keyOf($plan->account),
                'booking_reference' => $plan->account->string('order_prefix') . $shipment->reference, 'replaces_fulfillment_id' => $plan->replaces,
                'leaves_from' => $plan->leavesFrom, 'address_seal' => AddressSeal::of($order), 'made_by' => $plan->madeBy,
            ] + $plan->decision->asColumns());

            return $shipment;
        }, attempts: 3);
    }

    /**
     * Somebody decided anew for a parcel that waits, because its address changed or its price did. The account stays: another account is another parcel.
     *
     * @throws NotDone once a company may have the parcel
     */
    public function decideAgain(CarrierParcel $parcel, FrozenDecision $decision): void
    {
        DB::transaction(static function () use ($parcel, $decision): void {
            $shipment = ProviderFulfillment::whereKey($parcel->provider_fulfillment_id)->lockForUpdate()->firstOrFail();
            if (!$shipment->status->isCancellableLocally()) {
                throw new NotDone(translate('a_booked_parcel_keeps_its_decision'));
            }
            $parcel->fill($decision->asColumns() + ['address_seal' => AddressSeal::of(Order::findOrFail($parcel->order_id))])->save();
        });
    }

    /** A company that brings the shop's own goods, and whose parcels are kept in the book all such companies share. */
    public static function isFor(string $provider): bool
    {
        return config("fulfillment.providers.{$provider}.money_of_own_goods") === MoneyOfOwnGoods::class && config("carrier_desks.{$provider}.parcels") === null;
    }

    /** @return array<int, int> */
    private static function unitsOf(ParcelPlan $plan, Collection $lines): array
    {
        $units = array_filter($plan->units === [] ? $lines->pluck('left', 'id')->all() : array_map(intval(...), $plan->units), static fn (int $quantity): bool => $quantity !== 0);
        foreach ($units as $lineId => $quantity) {
            if (!$lines->has($lineId) || $quantity < 0 || $quantity > $lines[$lineId]->left) {
                throw new NotDone(translate('these_units_are_in_another_parcel_or_not_the_shops') . ': ' . ($lines[$lineId]->title ?? '#' . $lineId));
            }
        }
        ksort($units);

        return $units === [] ? throw new NotDone(translate('nothing_of_this_order_is_left_to_send')) : $units;
    }

    /** What may go out again: the units of a parcel that came to its end, as often as they are not already in another replacement of it. */
    private function linesOfWhatIsReplaced(Order $order, int $replaced): Collection
    {
        $first = ProviderFulfillment::where('order_id', $order->id)->find($replaced);
        if ($first === null || !in_array($first->status, [FulfillmentStatus::Delivered, FulfillmentStatus::Returned, FulfillmentStatus::NeedsAttention], true)) {
            throw new NotDone(translate('only_a_finished_parcel_is_replaced'));
        }
        $sent = $this->units->of($first)->pluck('quantity', 'order_detail_id');
        $again = CarrierParcelUnit::whereIn('provider_fulfillment_id', CarrierParcel::where('replaces_fulfillment_id', $replaced)
            ->whereHas('fulfillment', static fn ($other) => $other->where('status', '!=', FulfillmentStatus::Cancelled->value))->pluck('provider_fulfillment_id'))->get()->groupBy('order_detail_id');

        return $this->units->linesOf($order)->only($sent->keys()->all())
            ->map(static fn (object $line): object => (object) (['left' => (int) $sent[$line->id] - (int) ($again[$line->id] ?? collect())->sum('quantity')] + (array) $line));
    }

    private function writeUnits(ProviderFulfillment $shipment, array $units, Collection $lines, int $decimals): void
    {
        $taken = $this->units->everywhere((int) $shipment->order_id)->groupBy('order_detail_id');
        foreach ($units as $lineId => $quantity) {
            $line = $lines[$lineId];
            CarrierParcelUnit::create([
                'provider_fulfillment_id' => $shipment->id, 'order_id' => $shipment->order_id, 'order_detail_id' => $lineId, 'product_id' => $line->product_id,
                'variant_key' => $line->variant_key, 'quantity' => $quantity, 'sku' => $line->sku, 'title' => $line->title,
                'line_total' => MoneyOfOwnGoods::worthOfUnits($line, $quantity, (float) ($taken[$lineId] ?? collect())->sum('line_total'), $decimals),
            ]);
        }
    }
}
