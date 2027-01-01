<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\PaymentMode;
use App\Models\Order;
use App\Models\CarrierParcel;
use App\Models\OtoParcel;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Contracts\CarriesOwnGoods;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\FulfillmentMoney;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/**
 * What a parcel of the shop's own goods is worth, and the cash collected with it, whichever company brings it.
 *
 * What the order owes is read where it always was, `FulfillmentMoney` and `CodPolicy`, as if all goods went in one parcel. Here it is only divided. A
 * parcel that has left keeps its figure, since a courier is already told to collect it; the rest is shared among those that have not, by what is in
 * them, and the one that completes the order takes what is left, so the parts always make the whole. An order paid by card, wallet or a later payment
 * owes nothing and every part of it is nothing.
 */
class MoneyOfOwnGoods implements CarriesOwnGoods
{
    public function __construct(private readonly UnitsOfAnOrder $units, private readonly CashInSeveralParcels $several)
    {
    }

    public function moneyOf(Order $order, ProviderFulfillment $shipment, ProviderConfig $account): MoneyAssessment
    {
        $lines = $this->units->linesOf($order);
        $whole = $this->whole($order, $lines, $account);
        $worth = round((float) $this->units->of($shipment)->sum('line_total'), $whole->decimals);

        if (self::replacesAnother($shipment)) {
            return $this->withoutCash($this->assessment($whole, $whole->blockedReason, 0.0, $worth, $worth));
        }

        $cash = $this->share($order, $shipment, $lines, $whole->codAmount, 'cod_amount', $whole->decimals);
        $total = $this->share($order, $shipment, $lines, $whole->totalAmount, 'total_amount', $whole->decimals);

        return $this->assessment($whole, $whole->blockedReason ?? $this->several->refusal($order, $account, $cash, $shipment), $cash, $worth, $total);
    }

    /** What a parcel that is not made yet would be worth, with these units in it. */
    public function ofPlan(Order $order, Collection $lines, array $units, ProviderConfig $account): MoneyAssessment
    {
        $whole = $this->whole($order, $lines, $account);
        $taken = $this->units->everywhere((int) $order->id)->groupBy('order_detail_id');
        $worth = 0.0;
        $after = collect();
        foreach ($lines as $line) {
            $now = (int) ($units[$line->id] ?? 0);
            $worth += $now > 0 ? self::worthOfUnits($line, $now, (float) ($taken[$line->id] ?? collect())->sum('line_total'), $whole->decimals) : 0.0;
            $after[$line->id] = (object) (['left' => $line->left - $now] + (array) $line);
        }
        $worth = round($worth, $whole->decimals);

        $cash = $this->share($order, null, $after, $whole->codAmount, 'cod_amount', $whole->decimals, $worth);
        $isTheLast = $after->every(static fn (object $line): bool => $line->left <= 0);

        return $this->assessment(
            whole: $whole,
            blocked: $whole->blockedReason ?? $this->several->refusal($order, $account, $cash, leavesGoodsBehind: !$isTheLast),
            cash: $cash,
            worth: $worth,
            total: $this->share($order, null, $after, $whole->totalAmount, 'total_amount', $whole->decimals, $worth),
        );
    }

    /** For goods sent again: the sale was paid, or its cash was collected, with the parcel they replace. */
    public function withoutCash(MoneyAssessment $money): MoneyAssessment
    {
        return $this->assessment($money, $money->blockedReason === HoldReason::MIXED_COD_BLOCKED ? null : $money->blockedReason, 0.0, $money->itemsTotal, $money->itemsTotal);
    }

    public function everyUnitIsInAParcel(int $orderId): bool
    {
        $order = Order::find($orderId);

        return $order !== null && $this->units->linesOf($order)->every(static fn (object $line): bool => $line->left <= 0);
    }

    private static function replacesAnother(ProviderFulfillment $shipment): bool
    {
        $book = match (true) {
            $shipment->provider === OtoAccounts::CODE => OtoParcel::query(),
            CarrierParcelSchema::ready() => CarrierParcel::query(),
            default => null,
        };

        return $book !== null && $book->where('provider_fulfillment_id', $shipment->id)->whereNotNull('replaces_fulfillment_id')->exists();
    }

    private function assessment(MoneyAssessment $whole, ?string $blocked, float $cash, float $worth, float $total): MoneyAssessment
    {
        return new MoneyAssessment(
            blockedReason: $blocked,
            paymentMode: $cash > 0 ? PaymentMode::CashOnDelivery : PaymentMode::Prepaid,
            codAmount: $cash,
            itemsTotal: $worth,
            shippingAllocation: round($total - $worth, $whole->decimals),
            totalAmount: $total,
            currency: $whole->currency,
            decimals: $whole->decimals,
        );
    }

    /** @param Collection<int, object> $lines */
    private function whole(Order $order, Collection $lines, ProviderConfig $account): MoneyAssessment
    {
        $code = $account->provider->code();
        $own = $lines->map(static fn (object $line): ProviderFulfillmentItem => (new ProviderFulfillmentItem())->forceFill([
            'provider' => $code, 'order_detail_id' => $line->id, 'line_total' => $line->total ?? 0,
            'snapshot' => ['currency' => $line->currency, 'currency_converted' => $line->total !== null],
        ]))->values();
        $money = app(FulfillmentMoney::class);
        $others = $money->allItems((int) $order->id)->reject(static fn (ProviderFulfillmentItem $item): bool => $item->provider === ProviderFulfillmentItem::SOURCE_IN_HOUSE);

        return $money->assess($order, $account->provider, $own, $own->concat($others->all()), $account);
    }

    /** @param Collection<int, object> $lines */
    private function share(Order $order, ?ProviderFulfillment $shipment, Collection $lines, float $whole, string $column, int $decimals, float $planned = 0.0): float
    {
        $inParcels = $this->units->inParcels((int) $order->id)->groupBy('provider_fulfillment_id');
        $parcels = ProviderFulfillment::whereIn('id', $inParcels->keys())->orderBy('id')->get(['id', 'status', $column]);
        [$waiting, $left] = $parcels->partition(static fn (ProviderFulfillment $one): bool => $one->id === $shipment?->id || $one->status->isCancellableLocally());

        // What travels another way keeps its figure too, whether it has left or not: two carriers never collect the same cash.
        $elsewhere = $this->units->heldElsewhere((int) $order->id);
        $takenElsewhere = $elsewhere->isEmpty() ? 0.0 : (float) ProviderFulfillment::whereIn('id', $elsewhere->pluck('provider_fulfillment_id')->unique())->sum($column);
        $pool = max(0.0, round($whole - (float) $left->sum($column) - $takenElsewhere, $decimals));
        $worth = $waiting->mapWithKeys(static fn (ProviderFulfillment $one): array => [$one->id => (float) $inParcels[$one->id]->sum('line_total')]);
        if ($shipment === null) {
            $worth[0] = $planned;
        }
        $everything = (float) $lines->sum('total') - (float) $elsewhere->sum('line_total') - (float) $left->sum(static fn (ProviderFulfillment $one): float => (float) $inParcels[$one->id]->sum('line_total'));
        $isComplete = $lines->every(static fn (object $line): bool => $line->left <= 0);

        $given = 0.0;
        foreach ($worth as $id => $value) {
            $part = $isComplete && $id === $worth->keys()->last()
                ? round($pool - $given, $decimals)
                : ($everything > 0 ? round($pool * $value / $everything, $decimals) : 0.0);
            if ($id === ($shipment->id ?? 0)) {
                return $part;
            }
            $given += $part;
        }

        return 0.0;
    }

    /** What these units of a line are worth: the last ones of it take what rounding left, so the parcels of a line make up the line. */
    public static function worthOfUnits(object $line, int $quantity, float $alreadyInParcels, int $decimals): float
    {
        $total = (float) ($line->total ?? 0);

        return $quantity >= $line->left ? round($total - $alreadyInParcels, $decimals) : round($total * $quantity / max(1, $line->quantity), $decimals);
    }
}
