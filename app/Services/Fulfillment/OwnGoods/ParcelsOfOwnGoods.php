<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelUnit;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\KnowsMoreOfItsParcels;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Fulfillment\Support\ProviderConfig;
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
     * What the parcel would be: its units, what it is worth, what is collected with it, and what the company itself says of it. Writes nothing. The company
     * may be asked by it, so it is not called under a lock.
     *
     * @return array{lines: Collection, units: array<int, int>, money: MoneyAssessment, facts: FactsOfAParcel|null}
     *
     * @throws NotDone
     */
    public function look(ParcelPlan $plan): array
    {
        $judged = $this->judge($plan);

        return $judged + ['facts' => self::factsFrom($plan->account->provider->code())?->factsOf($plan, $judged['lines'], $judged['units'], $judged['money'])];
    }

    /**
     * @return array{lines: Collection, units: array<int, int>, money: MoneyAssessment}
     *
     * @throws NotDone
     */
    private function judge(ParcelPlan $plan): array
    {
        if (!CarrierParcelSchema::ready() || !FulfillmentSchema::shipmentsNameTheirAccount() || !self::isFor($plan->account->provider->code())) {
            throw new NotDone(translate('this_carrier_takes_no_goods_of_the_shop_here'));
        }
        $this->desks->mustBeOn($plan->account->provider->code(), CarrierDesks::keyOf($plan->account), self::SWITCH);
        self::refuseTheAccountOfAnotherShop($plan);
        $holder = $this->holders->insteadOfTheShop($plan->order);
        if ($holder !== null) {
            throw new NotDone(translate($holder . '_is_not_sent_by_the_shop'));
        }
        if (!$this->eligibility->isEligible($plan->order, $plan->account)) {
            throw new NotDone(translate('this_order_is_not_ready_to_be_sent'));
        }

        $lines = $plan->replaces === null ? $this->units->linesOf($plan->order) : $this->linesOfWhatIsReplaced($plan->order, $plan->replaces);
        $units = self::unitsOf($plan, $lines);
        $money = $this->money->ofPlan($plan->order, $lines, $units, $plan->account, $plan->decision->service);
        $money = $plan->replaces === null ? $money : $this->money->withoutCash($money);
        if ($money->blockedReason !== null) {
            throw new NotDone(translate($money->blockedReason));
        }

        return ['lines' => $lines, 'units' => $units, 'money' => $money];
    }

    /**
     * @param array{units: array<int, int>, money: MoneyAssessment, facts: FactsOfAParcel|null}|null $seen what {@see look()} answered for this plan; asked here where nobody did
     *
     * @throws NotDone where nothing was made
     */
    public function make(ParcelPlan $plan, ?array $seen = null): ProviderFulfillment
    {
        $seen ??= $this->look($plan);

        return DB::transaction(function () use ($plan, $seen): ProviderFulfillment {
            $order = Order::whereKey($plan->order->id)->lockForUpdate()->firstOrFail();
            $plan = new ParcelPlan($order, $plan->account, $plan->decision, $plan->units, $plan->leavesFrom, $plan->replaces, $plan->madeBy, $plan->box);
            ['lines' => $lines, 'units' => $units, 'money' => $money] = $this->judge($plan);
            $facts = $seen['facts'];
            if ($facts !== null && ($units !== $seen['units'] || $money->columns() !== $seen['money']->columns())) {
                throw new NotDone(translate('direct_order_changed_meanwhile'));
            }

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
                'booking_reference' => self::prefixOf($plan->account) . $shipment->reference, 'replaces_fulfillment_id' => $plan->replaces,
                'leaves_from' => $plan->leavesFrom, 'address_seal' => AddressSeal::of($order), 'made_by' => $plan->madeBy,
            ] + self::decided($plan->decision, $facts));
            $facts === null || self::factsFrom($shipment->provider)->keep($shipment, $facts);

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
        $facts = $this->factsAnew($parcel, $decision);
        DB::transaction(static function () use ($parcel, $decision, $facts): void {
            $shipment = ProviderFulfillment::whereKey($parcel->provider_fulfillment_id)->lockForUpdate()->firstOrFail();
            $parcel->refresh();
            if (!$parcel->mayStillChange()) {
                throw new NotDone(translate('a_booked_parcel_keeps_its_decision'));
            }
            $parcel->fill(self::decided($decision, $facts) + ['address_seal' => AddressSeal::of(Order::findOrFail($parcel->order_id))])->save();
            $facts === null || self::factsFrom($parcel->provider)->keep($shipment, $facts);
        });
    }

    /**
     * Somebody said what the company should know of a parcel that waits: the decision, the units and the money stay as they are.
     *
     * @param array<string, mixed> $wishes by the names the planner of the company gives
     *
     * @throws NotDone where the company does not take it so, or may have the parcel already
     */
    public function wish(CarrierParcel $parcel, array $wishes): void
    {
        $facts = $this->factsAnew($parcel, new FrozenDecision(role: $parcel->role, service: $parcel->service, price: $parcel->price, priceCurrency: $parcel->price_currency), $wishes);
        DB::transaction(static function () use ($parcel, $facts): void {
            $shipment = ProviderFulfillment::whereKey($parcel->provider_fulfillment_id)->lockForUpdate()->firstOrFail();
            if ($facts === null || !$parcel->refresh()->mayStillChange()) {
                throw new NotDone(translate('a_booked_parcel_keeps_its_decision'));
            }
            self::factsFrom($parcel->provider)->keep($shipment, $facts);
        });
    }

    /** A company that brings the shop's own goods, and whose parcels are kept in the book all such companies share. */
    public static function isFor(string $provider): bool
    {
        return config("fulfillment.providers.{$provider}.money_of_own_goods") === MoneyOfOwnGoods::class && config("carrier_desks.{$provider}.parcels") === null;
    }

    /** The company is asked once more, for the address of now: its word for the city is another one. @param array<string, mixed> $wishes */
    private function factsAnew(CarrierParcel $parcel, FrozenDecision $decision, array $wishes = []): ?FactsOfAParcel
    {
        $keeper = self::factsFrom($parcel->provider);
        if ($keeper === null || !$parcel->mayStillChange()) {
            return null;
        }
        $order = Order::findOrFail($parcel->order_id);
        $account = $this->desks->account($parcel->provider, $parcel->account_key);
        $plan = new ParcelPlan(
            order: $order, account: $account, decision: $decision, units: $parcel->units->pluck('quantity', 'order_detail_id')->all(),
            leavesFrom: $parcel->leaves_from, replaces: $parcel->replaces_fulfillment_id, madeBy: $parcel->made_by, box: $keeper->boxOf($parcel->fulfillment)->wishing($wishes),
        );

        return $keeper->factsOf($plan, $this->units->linesOf($order), $plan->units, $this->money->moneyOf($order, $parcel->fulfillment, $account));
    }

    /** @return array<string, mixed> what was decided, with the service and the price of the company itself where the decision names none */
    private static function decided(FrozenDecision $decision, ?FactsOfAParcel $facts): array
    {
        $columns = $decision->asColumns();
        if ($facts === null) {
            return $columns;
        }

        return ['service' => $decision->service === '' ? $facts->service : $decision->service]
            + ($decision->price === null && $facts->price !== null ? ['price' => $facts->price, 'price_currency' => $facts->currency] : [])
            + $columns;
    }

    private static function factsFrom(string $provider): ?KnowsMoreOfItsParcels
    {
        $class = config("fulfillment.providers.{$provider}.facts_of_a_parcel");

        return $class === null ? null : app($class);
    }

    private static function prefixOf(ProviderConfig $account): string
    {
        return $account->string('reference_prefix') ?: $account->string('order_prefix');
    }

    /** An account that serves one shop carries nothing of another, nor an order whose shop is not recorded, wherever the parcel would go. */
    private static function refuseTheAccountOfAnotherShop(ParcelPlan $plan): void
    {
        $serves = strtoupper($plan->account->string('storefront_country'));
        if ($serves !== '' && $serves !== strtoupper((string) data_get($plan->order, 'storefront_country'))) {
            throw new NotDone(translate('direct_this_account_serves_another_shop'));
        }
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
        $taken = $this->units->inParcels((int) $shipment->order_id)->groupBy('order_detail_id');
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
