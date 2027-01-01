<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\Order;
use App\Models\OtoParcel;
use App\Models\OtoParcelUnit;
use App\Models\OtoPickupPlace;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Plans a parcel, shows what it would be, and makes it here. Nothing is sent by it: what is made waits, like every other shipment of this shop, until
 * it is released, and then goes through the one dispatcher.
 */
class OtoParcels
{
    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoOrderGuard $guard,
        private readonly UnitsOfAnOrder $units,
        private readonly MoneyOfOwnGoods $money,
        private readonly OtoPlaces $places,
        private readonly OtoRates $rates,
        private readonly OtoChoice $choice,
        private readonly OrderEligibility $eligibility,
        private readonly FulfillmentRouter $router,
        private readonly OtoCheckout $checkout,
    ) {
    }

    /**
     * @return array{account: ProviderConfig, pickup: OtoPickupPlace, lines: Collection, units: array<int, int>, money: MoneyAssessment, destination: OtoDestination, weight: float, allowed: list<OtoOffer>, left_out: list<array{offer: OtoOffer, reason: string}>, valid_until: \Illuminate\Support\Carbon, customers: \App\Models\OtoCheckoutChoice|null}
     * @throws OtoRefusal
     */
    public function plan(OtoParcelRequest $request, bool $anew = false): array
    {
        $order = $request->order;
        $account = $this->accounts->account($request->accountId) ?? throw OtoRefusal::because('provider_account_missing');
        $pickup = OtoPickupPlace::where('oto_account_id', $request->accountId)->where('code', $request->pickupCode)->where('is_used', true)->whereNull('missing_since')->first()
            ?? throw OtoRefusal::because('oto_pickup_place_is_not_used');
        $refusal = $this->guard->refusal($order);
        if ($refusal !== null) {
            throw OtoRefusal::because($refusal);
        }
        if (!$this->eligibility->isEligible($order, $account)) {
            throw OtoRefusal::because('oto_order_is_not_ready_to_be_sent');
        }

        $lines = $request->replaces === null ? $this->units->linesOf($order) : $this->linesOfReplacement($order, $request->replaces);
        $units = $this->unitsOf($request, $lines);
        $money = $this->moneyOf($request, $lines, $units, $account);
        if ($money->blockedReason !== null) {
            throw OtoRefusal::because($money->blockedReason);
        }
        $country = DestinationCountry::deliveryOf($order->id) ?? $account->country;
        $origin = $pickup->country ?? $account->country;
        $destination = $this->places->destinationOf($account, OtoOrderBody::addressOf($order), $country, $request->placeIdentity)
            ?? throw OtoRefusal::because('oto_city_is_not_linked');
        if ($origin !== $country) {
            $this->refuseAnUnreadyBorder($request, $money, $lines, $units);
        }

        $weight = $request->weightKg ?? $this->weightOf($lines, $units);
        $quote = $this->rates->quote(account: $account, parcel: [
            'origin_city' => $pickup->city_word, 'origin_country' => $origin, 'pickup_code' => $pickup->code, 'destination_city' => $destination->cityWord, 'destination_country' => $country,
            'weight_kg' => $weight, 'length_cm' => $request->lengthCm, 'width_cm' => $request->widthCm, 'height_cm' => $request->heightCm, 'boxes' => $request->boxes,
            'cash' => $money->codAmount, 'currency' => $money->currency,
        ], orderId: (int) $order->id, anew: $anew) ?? throw OtoRefusal::because('oto_gives_no_price');

        $among = $this->choice->among(OtoRates::offersOf($quote), [
            'account_id' => $request->accountId, 'shop_id' => $order->seller_is === 'seller' ? (int) $order->seller_id : null, 'market' => DestinationCountry::ofOrder($order->id) ?? ($account->country ?: null),
            'pickup_code' => $pickup->code, 'destination_country' => $country, 'category_ids' => $lines->only(array_keys($units))->pluck('category_ids')->flatten()->unique()->values()->all(),
            'cash' => $money->codAmount, 'value' => $money->itemsTotal, 'currency' => $money->currency,
        ]);

        return ['account' => $account, 'pickup' => $pickup, 'lines' => $lines, 'units' => $units, 'money' => $money, 'destination' => $destination, 'weight' => $weight,
            'allowed' => $among['allowed'], 'left_out' => $among['left_out'], 'valid_until' => $quote->valid_until,
            'customers' => $request->replaces === null ? $this->checkout->ofOrder((int) $order->id) : null];
    }

    /** @throws OtoRefusal where nothing was made */
    public function make(OtoParcelRequest $request): ProviderFulfillment
    {
        if (!FulfillmentSchema::shipmentsNameTheirAccount()) {
            throw OtoRefusal::because('hold_provider_not_ready');
        }
        $plan = $this->plan($request);
        $offer = match (true) {
            $request->optionId !== null => collect($plan['allowed'])->firstWhere('optionId', $request->optionId),
            $plan['customers'] !== null => $plan['customers']->among($plan['allowed']) ?? throw OtoRefusal::because('oto_what_the_customer_chose_is_not_offered_now'),
            default => $plan['allowed'][0] ?? null,
        };
        if ($offer === null) {
            throw OtoRefusal::because('oto_no_allowed_carrier_for_this_parcel');
        }
        if ($request->seenPrice !== null && $offer->costs($plan['money']->codAmount) > $request->seenPrice) {
            throw OtoRefusal::because('oto_price_changed_look_again');
        }

        return DB::transaction(function () use ($request, $plan, $offer): ProviderFulfillment {
            $order = Order::whereKey($request->order->id)->lockForUpdate()->firstOrFail();
            $lines = $request->replaces === null ? $this->units->linesOf($order) : $this->linesOfReplacement($order, $request->replaces);
            $money = $this->moneyOf($request, $lines, $this->unitsOf($request, $lines), $plan['account']);
            if ($this->guard->refusal($order) !== null || $money->columns() !== $plan['money']->columns()) {
                throw OtoRefusal::because('oto_order_changed_meanwhile');
            }

            $shipment = $this->router->parcelOfOwnGoods(
                order: $order,
                provider: OtoAccounts::identity(),
                account: $plan['account'],
                contents: json_encode([$plan['units'], $request->pickupCode, $request->replaces], JSON_THROW_ON_ERROR),
                madeBy: $request->madeBy,
            );
            $shipment->forceFill($money->columns())->save();
            $this->writeParcel($shipment, $request, $plan, $offer);
            $this->writeUnits($shipment, $plan['units'], $lines, $money->decimals);

            return $shipment;
        });
    }

    /** A dearer price was seen before the parcel left. Somebody of the shop takes it; the customer is not asked for more. */
    public function acceptPrice(OtoParcel $parcel): void
    {
        $account = $this->accounts->account($parcel->oto_account_id) ?? throw OtoRefusal::because('provider_account_missing');
        $changed = OtoParcel::whereKey($parcel->id)->whereNotNull('price_to_review')->where('shipment_state', OtoParcel::NONE)->update([
            'carrier_price' => DB::raw('price_to_review'), 'price_to_review' => null, 'priced_at' => now(), 'price_valid_until' => $this->rates->validFrom($account),
        ]);
        if ($changed !== 1) {
            throw OtoRefusal::because('oto_no_price_to_review');
        }
    }

    /** What the same parcel could go with now that its carrier refused it. @return list<OtoOffer> */
    public function offersFor(OtoParcel $parcel): array
    {
        $account = $this->accounts->account($parcel->oto_account_id) ?? throw OtoRefusal::because('provider_account_missing');
        $shipment = ProviderFulfillment::findOrFail($parcel->provider_fulfillment_id);
        $order = Order::findOrFail($parcel->order_id);
        $quote = $this->rates->quote(account: $account, parcel: [
            'origin_city' => OtoPickupPlace::where('oto_account_id', $parcel->oto_account_id)->where('code', $parcel->pickup_location_code)->value('city_word'), 'origin_country' => $parcel->origin_country,
            'pickup_code' => $parcel->pickup_location_code, 'destination_city' => $parcel->destination_city_word, 'destination_country' => $parcel->destination_country, 'weight_kg' => (float) $parcel->weight_kg,
            'length_cm' => self::figure($parcel->length_cm), 'width_cm' => self::figure($parcel->width_cm), 'height_cm' => self::figure($parcel->height_cm), 'boxes' => (int) $parcel->boxes,
            'cash' => (float) $shipment->cod_amount, 'currency' => $shipment->currency,
        ], orderId: (int) $order->id) ?? throw OtoRefusal::because('oto_gives_no_price');

        return $this->choice->among(OtoRates::offersOf($quote), [
            'account_id' => (int) $parcel->oto_account_id, 'shop_id' => $order->seller_is === 'seller' ? (int) $order->seller_id : null, 'market' => DestinationCountry::ofOrder($order->id) ?? ($account->country ?: null),
            'pickup_code' => $parcel->pickup_location_code, 'destination_country' => $parcel->destination_country,
            'category_ids' => $this->units->linesOf($order)->only($parcel->units->pluck('order_detail_id')->all())->pluck('category_ids')->flatten()->unique()->values()->all(),
            'cash' => (float) $shipment->cod_amount, 'value' => (float) $shipment->items_total, 'currency' => $shipment->currency,
        ])['allowed'];
    }

    private static function figure(mixed $written): ?float
    {
        return $written === null ? null : (float) $written;
    }

    private function moneyOf(OtoParcelRequest $request, Collection $lines, array $units, ProviderConfig $account): MoneyAssessment
    {
        $money = $this->money->ofPlan($request->order, $lines, $units, $account);

        return $request->replaces === null ? $money : $this->money->withoutCash($money);
    }

    /** @return array<int, int> */
    private function unitsOf(OtoParcelRequest $request, Collection $lines): array
    {
        $units = $request->units === [] ? $lines->pluck('left', 'id')->all() : array_map(intval(...), $request->units);
        $units = array_filter($units, static fn (int $quantity): bool => $quantity !== 0);
        foreach ($units as $lineId => $quantity) {
            if (!$lines->has($lineId) || $quantity < 0 || $quantity > $lines[$lineId]->left) {
                throw OtoRefusal::because('oto_these_units_are_not_free', $lines[$lineId]->title ?? '#' . $lineId);
            }
        }
        ksort($units);

        return $units === [] ? throw OtoRefusal::because('oto_nothing_left_to_send') : $units;
    }

    /** What may go out again: the units of a parcel that came to its end, as often as they are not already in another replacement of it. */
    private function linesOfReplacement(Order $order, int $replaced): Collection
    {
        $first = ProviderFulfillment::where('order_id', $order->id)->where('provider', OtoAccounts::CODE)->find($replaced);
        if ($first === null || !in_array($first->status, [FulfillmentStatus::Delivered, FulfillmentStatus::Returned, FulfillmentStatus::NeedsAttention], true)) {
            throw OtoRefusal::because('oto_only_a_finished_parcel_is_replaced');
        }
        $sent = $this->units->of($first)->pluck('quantity', 'order_detail_id');
        $again = OtoParcelUnit::whereIn('provider_fulfillment_id', OtoParcel::where('replaces_fulfillment_id', $replaced)
            ->whereHas('fulfillment', static fn ($other) => $other->where('status', '!=', FulfillmentStatus::Cancelled->value))->pluck('provider_fulfillment_id'))->get()->groupBy('order_detail_id');

        return $this->units->linesOf($order)->only($sent->keys()->all())
            ->map(static fn (object $line): object => (object) (['left' => (int) $sent[$line->id] - (int) ($again[$line->id] ?? collect())->sum('quantity')] + (array) $line));
    }

    private function weightOf(Collection $lines, array $units): float
    {
        $grams = 0;
        foreach ($units as $lineId => $quantity) {
            $grams += ($lines[$lineId]->weight_grams ?? 0) > 0 ? $lines[$lineId]->weight_grams * $quantity : throw OtoRefusal::because('oto_weight_is_not_known', $lines[$lineId]->title);
        }

        return round($grams / 1000, 3);
    }

    private function refuseAnUnreadyBorder(OtoParcelRequest $request, MoneyAssessment $money, Collection $lines, array $units): void
    {
        if ($money->codAmount > 0) {
            throw OtoRefusal::because('oto_no_cash_across_a_border');
        }
        if (trim((string) $request->customsDescription) === '' || ($request->customsValue ?? 0) <= 0 || trim((string) $request->customsCurrency) === '') {
            throw OtoRefusal::because('oto_customs_facts_are_missing');
        }
        foreach (array_keys($units) as $lineId) {
            if ($lines[$lineId]->origin_country === null) {
                throw OtoRefusal::because('oto_country_of_making_is_missing', $lines[$lineId]->title);
            }
        }
    }

    private function writeParcel(ProviderFulfillment $shipment, OtoParcelRequest $request, array $plan, OtoOffer $offer): void
    {
        $account = $plan['account'];
        $crosses = ($plan['pickup']->country ?? $account->country) !== $plan['destination']->country;
        OtoParcel::create([
            'provider_fulfillment_id' => $shipment->id, 'order_id' => $shipment->order_id, 'oto_account_id' => $account->accountId, 'replaces_fulfillment_id' => $request->replaces,
            'order_number' => $account->string('order_prefix') . $shipment->reference,
            'booking_way' => $account->string('booking_way') === OtoParcel::WITH_THE_ORDER ? OtoParcel::WITH_THE_ORDER : OtoParcel::TWO_STEPS,
            'pickup_location_code' => $plan['pickup']->code, 'destination_identity' => $plan['destination']->identity, 'destination_city_word' => $plan['destination']->cityWord,
            'destination_state_word' => $plan['destination']->stateWord, 'origin_country' => $plan['pickup']->country ?? $account->country, 'destination_country' => $plan['destination']->country,
            'weight_kg' => $plan['weight'], 'length_cm' => $request->lengthCm, 'width_cm' => $request->widthCm, 'height_cm' => $request->heightCm, 'boxes' => $request->boxes,
            'customs_value' => $crosses ? $request->customsValue : null, 'customs_currency' => $crosses ? strtoupper((string) $request->customsCurrency) : null,
            'customs_description' => $crosses ? mb_substr(trim((string) $request->customsDescription), 0, 191) : null,
            'priced_at' => now(), 'price_valid_until' => $plan['valid_until'], 'made_by' => $request->madeBy,
        ] + $offer->asColumns());
    }

    private function writeUnits(ProviderFulfillment $shipment, array $units, Collection $lines, int $decimals): void
    {
        $taken = $this->units->everywhere((int) $shipment->order_id)->groupBy('order_detail_id');
        foreach ($units as $lineId => $quantity) {
            $line = $lines[$lineId];
            OtoParcelUnit::create([
                'provider_fulfillment_id' => $shipment->id, 'order_id' => $shipment->order_id, 'order_detail_id' => $lineId, 'product_id' => $line->product_id, 'quantity' => $quantity,
                'sku' => $line->sku, 'title' => $line->title, 'hs_code' => $line->hs_code, 'origin_country' => $line->origin_country,
                'line_total' => MoneyOfOwnGoods::worthOfUnits($line, $quantity, (float) ($taken[$lineId] ?? collect())->sum('line_total'), $decimals),
            ]);
        }
    }
}
