<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectParcel;
use App\Models\DirectParcelUnit;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;
use App\Services\Fulfillment\Providers\Oto\OtoOrderGuard;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Plans a parcel for a carrier without a platform between, and makes it here. Nothing is sent by it: a delivery waits, like every other shipment of this
 * shop, until it is released and goes through the one dispatcher; a return waits until somebody books it.
 */
class DirectParcels
{
    /** Written with the first parcel, so that a shop without one is never asked about any. */
    private const USED = 'direct_carriers_were_used';

    public function __construct(
        private readonly OtoOrderGuard $guard,
        private readonly DirectUnits $units,
        private readonly DirectMoney $money,
        private readonly OrderEligibility $eligibility,
        private readonly FulfillmentRouter $router,
        private readonly BusinessSettingRepositoryInterface $settings,
    ) {
    }

    public static function wereEverMade(): bool
    {
        return (int) getWebConfig(name: self::USED) === 1;
    }

    /**
     * What the parcel would be: its units, its cash and what the carrier says of it. Nothing is written.
     *
     * @return array{plan: DirectPlan, columns: array<string, mixed>}
     * @throws DirectRefusal
     */
    public function plan(DirectParcelRequest $request, PlansForACarrier $carrier): array
    {
        if (!DirectSchema::ready() || !FulfillmentSchema::shipmentsNameTheirAccount()) {
            throw DirectRefusal::because('hold_provider_not_ready');
        }

        $plan = $this->planOf($request, $carrier);

        return ['plan' => $plan, 'columns' => $carrier->columnsOf($plan)];
    }

    /** @throws DirectRefusal where nothing was made */
    public function make(DirectParcelRequest $request, PlansForACarrier $carrier): DirectParcel
    {
        ['plan' => $plan, 'columns' => $columns] = $this->plan($request, $carrier);
        if ($request->seenPrice !== null && ($columns['price'] ?? null) !== null && $columns['price'] > $request->seenPrice) {
            throw DirectRefusal::because('direct_price_changed');
        }

        return DB::transaction(function () use ($request, $carrier, $plan, $columns): DirectParcel {
            // Everybody who puts units of an order in a parcel waits here for the others, the platform too, so what is free is judged once more.
            $order = Order::whereKey($request->order->id)->lockForUpdate()->firstOrFail();
            $now = $this->planOf(new DirectParcelRequest(...['order' => $order] + get_object_vars($request)), $carrier);
            if ($now->units !== $plan->units || $now->money->columns() !== $plan->money->columns()) {
                throw DirectRefusal::because('direct_order_changed_meanwhile');
            }

            return $plan->isReturn() ? $this->writeReturn($now, $columns) : $this->writeDelivery($now, $columns);
        });
    }

    private function planOf(DirectParcelRequest $request, PlansForACarrier $carrier): DirectPlan
    {
        $order = $request->order;
        $account = $carrier->account($request->accountId);
        $this->refuseTheAccountOfAnotherShop($order, $account);
        $isReturn = $request->returns !== null;
        $refusal = $isReturn ? null : $this->guard->refusal($order);
        if ($refusal !== null) {
            throw DirectRefusal::because(str_replace('oto_refuses_', 'direct_refuses_', $refusal));
        }
        if (!$isReturn && !$this->eligibility->isEligible($order, $account)) {
            throw DirectRefusal::because('direct_order_is_not_ready_to_be_sent');
        }

        $lines = $isReturn ? $this->linesThatCanComeBack($order, (int) $request->returns) : $this->units->linesOf($order);
        $units = $this->unitsOf($request, $lines);
        $money = $this->money->ofPlan($order, $lines, $units, $account);
        $money = $isReturn ? $this->money->withoutCash($money) : $money;
        if ($money->blockedReason !== null) {
            throw DirectRefusal::because($money->blockedReason);
        }

        return new DirectPlan(
            request: $request,
            account: $account,
            lines: $lines,
            units: $units,
            money: $money,
            weightKg: $request->weightKg ?? $this->weightOf($lines, $units),
            country: DestinationCountry::deliveryOf($order->id) ?? throw DirectRefusal::because('hold_address_incomplete'),
        );
    }

    /** An account that serves one shop carries nothing of another, nor an order whose shop is not recorded, wherever the parcel would go. */
    private function refuseTheAccountOfAnotherShop(Order $order, ProviderConfig $account): void
    {
        $serves = strtoupper($account->string('storefront_country'));
        $sells = strtoupper((string) data_get($order, 'storefront_country'));
        if ($serves !== '' && $serves !== $sells) {
            throw DirectRefusal::because('direct_this_account_serves_another_shop');
        }
    }

    /** Goods that came to the customer, in whichever parcel and by whichever carrier of these, less what is on its way back already. */
    private function linesThatCanComeBack(Order $order, int $fulfillmentId): Collection
    {
        $delivered = ProviderFulfillment::where('order_id', $order->id)->find($fulfillmentId);
        $parcel = $delivered === null ? null : DirectParcel::where('provider_fulfillment_id', $delivered->id)->first();
        if ($parcel === null || !in_array($delivered->status, [FulfillmentStatus::Delivered, FulfillmentStatus::PartiallyDelivered], true)) {
            throw DirectRefusal::because('direct_only_delivered_goods_come_back');
        }
        $sent = $this->units->of($delivered)->keyBy('order_detail_id');
        $coming = DirectParcelUnit::whereIn('direct_parcel_id', DirectParcel::where('returns_fulfillment_id', $delivered->id)->pluck('id'))->get()->groupBy('order_detail_id');

        return $this->units->linesOf($order)->only($sent->keys()->all())
            ->map(static fn (object $line): object => (object) (['left' => $sent[$line->id]->quantity - (int) ($coming[$line->id] ?? collect())->sum('quantity')] + (array) $line));
    }

    /** @return array<int, int> */
    private function unitsOf(DirectParcelRequest $request, Collection $lines): array
    {
        $units = array_filter($request->units === [] ? $lines->pluck('left', 'id')->all() : array_map(intval(...), $request->units), static fn (int $quantity): bool => $quantity !== 0);
        foreach ($units as $lineId => $quantity) {
            if (!$lines->has($lineId) || $quantity < 0 || $quantity > $lines[$lineId]->left) {
                throw DirectRefusal::because('direct_these_units_are_not_free', $lines[$lineId]->title ?? '#' . $lineId);
            }
        }
        ksort($units);

        return $units === [] ? throw DirectRefusal::because('direct_nothing_left_to_send') : $units;
    }

    private function weightOf(Collection $lines, array $units): float
    {
        $grams = 0;
        foreach ($units as $lineId => $quantity) {
            $grams += ($lines[$lineId]->weight_grams ?? 0) > 0 ? $lines[$lineId]->weight_grams * $quantity : throw DirectRefusal::because('direct_weight_is_not_known', $lines[$lineId]->title);
        }

        return round($grams / 1000, 3);
    }

    /** @param array<string, mixed> $columns */
    private function writeDelivery(DirectPlan $plan, array $columns): DirectParcel
    {
        $shipment = $this->router->parcelOfOwnGoods(
            order: $plan->request->order,
            provider: $plan->account->provider,
            account: $plan->account,
            contents: json_encode([$plan->units, $plan->request->placeCode], JSON_THROW_ON_ERROR),
            madeBy: $plan->request->madeBy,
        );
        $shipment->forceFill($plan->money->columns())->save();

        return $this->write($plan, $columns, $shipment->id, DirectParcel::DELIVERY, $shipment->reference);
    }

    /** @param array<string, mixed> $columns */
    private function writeReturn(DirectPlan $plan, array $columns): DirectParcel
    {
        $sent = ProviderFulfillment::findOrFail($plan->request->returns);
        $nth = DirectParcel::where('returns_fulfillment_id', $sent->id)->count() + 1;

        return $this->write($plan, $columns, null, DirectParcel::RETURN, "{$sent->reference}-R{$nth}");
    }

    /** @param array<string, mixed> $columns */
    private function write(DirectPlan $plan, array $columns, ?int $shipmentId, string $direction, string $reference): DirectParcel
    {
        $request = $plan->request;
        $parcel = DirectParcel::create($columns + [
            'provider_fulfillment_id' => $shipmentId, 'order_id' => $request->order->id, 'direction' => $direction, 'returns_fulfillment_id' => $request->returns,
            'provider' => $plan->account->provider->code(), 'account_id' => $plan->account->accountId, 'reference' => $plan->account->string('reference_prefix') . $reference,
            'place_code' => $request->placeCode, 'weight_kg' => $plan->weightKg, 'length_cm' => $request->lengthCm, 'width_cm' => $request->widthCm, 'height_cm' => $request->heightCm,
            'boxes' => max(1, $request->boxes), 'made_by' => $request->madeBy,
        ]);
        $taken = $this->units->everywhere((int) $request->order->id)->groupBy('order_detail_id');
        foreach ($plan->units as $lineId => $quantity) {
            $line = $plan->lines[$lineId];
            $already = $plan->isReturn() ? 0.0 : (float) ($taken[$lineId] ?? collect())->sum('line_total');
            DirectParcelUnit::create([
                'direct_parcel_id' => $parcel->id, 'provider_fulfillment_id' => $shipmentId, 'order_id' => $request->order->id, 'order_detail_id' => $lineId,
                'product_id' => $line->product_id, 'quantity' => $quantity, 'sku' => $line->sku, 'title' => $line->title,
                'line_total' => MoneyOfOwnGoods::worthOfUnits($line, $quantity, $already, $plan->money->decimals),
            ]);
        }

        if (!self::wereEverMade()) {
            $this->settings->updateOrInsert(type: self::USED, value: 1);
        }

        return $parcel->refresh();
    }
}
