<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Enums\Fulfillment\DeliveryShare;
use App\Enums\Fulfillment\HowItIsPaid;
use App\Models\Order;
use App\Models\ProviderFulfillmentItem;
use App\Models\WhoShipsDecision;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\OwnershipHistory;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The parcels of an order that was placed. They are split once, when the order is placed, and stay the same from then on: what a warehouse holds tomorrow does
 * not move the goods of today. Only a place nobody knew is looked for again.
 */
final class ParcelsOfAnOrder
{
    private const TILL_SALE = 'POS';

    private const CASH_ON_DELIVERY = 'cash_on_delivery';

    public function __construct(
        private readonly ParcelsOfGoods $parcels,
        private readonly ProviderCurrency $currency,
        private readonly BnplMode $payLater,
        private readonly TablesOfTheShop $tables,
        private readonly FactsTheShopHolds $facts,
    ) {
    }

    /**
     * @param Collection<int, WhoShipsDecision> $kept what was decided about them, by the name of the parcel
     * @return array<string, ParcelOfGoods> by that name; none for a sale at the till
     */
    public function of(Order $order, Collection $kept): array
    {
        $lines = $this->linesOf($order);
        if ($lines->isEmpty()) {
            return [];
        }
        $address = self::address($order);
        $named = [];
        $places = [];
        foreach ($kept as $name => $row) {
            // The goods of a shipment that took only a part of a parcel are still in the parcel the order was split into.
            foreach (str_starts_with((string) $name, KeptDecisions::OF_A_SHIPMENT) ? [] : $row->goods['lines'] ?? [] as $line) {
                $named[$line['line']] = (string) $name;
                $place = PlaceOfGoods::fromArray($row->goods['place'] ?? []);
                if ($place->isCertain()) {
                    $places[$line['line']] = $place;
                }
            }
        }

        $split = $this->parcels->split($lines, ParcelsOfGoods::destination($address), [(string) $order->id => $this->sale($order, $kept)], $places);
        $namesOf = static fn (ParcelOfGoods $parcel): array => array_values(array_unique(array_map(static fn (GoodsLine $line): string => $named[$line->id] ?? '', $parcel->lines)));
        $times = array_count_values(array_merge([], ...array_map($namesOf, $split)));

        $parcels = [];
        foreach ($split as $parcel) {
            // It keeps the name it was kept under, and one that came apart or was put together since is named for its place.
            $names = $namesOf($parcel);
            $name = count($names) === 1 && $names[0] !== '' && $times[$names[0]] === 1 ? $names[0] : $parcel->key;
            $parcels[$name] = $parcel->named($name)->with($this->choiceOf($kept->get($name)), KeptDecisions::reference((int) $order->id, $name));
        }

        return $parcels;
    }

    /**
     * Just these units of an order, as a shipment takes them, out of the place its parcel was given.
     *
     * @param array<int, int> $units by order line
     * @param float $cash what the shipment collects, in the money it is told in
     */
    public function part(ParcelOfGoods $whole, Order $order, array $units, string $name, string $cash, string $currency, ?ManualChoice $choice): ParcelOfGoods
    {
        $taken = array_values(array_filter($whole->lines, static fn (GoodsLine $line): bool => isset($units[$line->id])));
        $lines = array_map(static fn (GoodsLine $line): GoodsLine => $line->only($units[$line->id]), $taken);

        return $whole->onlyWith(lines: $lines, name: $name, money: $this->currency->forOneReading()->forOrder($order), cash: $cash, currency: $currency)->with($choice, KeptDecisions::reference((int) $order->id, $name));
    }

    public function choiceOf(?WhoShipsDecision $row): ?ManualChoice
    {
        return $row?->choice === null ? null : ManualChoice::fromArray($row->choice);
    }

    /** @return Collection<int, GoodsLine> */
    private function linesOf(Order $order): Collection
    {
        if ($order->order_type === self::TILL_SALE) {
            return new Collection();
        }
        $rows = DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->get();
        $products = DB::table('products')->whereIn('id', $rows->pluck('product_id')->unique())->get()->keyBy('id');
        $held = $this->tables->has('provider_fulfillment_items') ? ProviderFulfillmentItem::query()->where('order_id', $order->id)->get()->keyBy('order_detail_id') : new Collection();

        return $rows->map(static function (object $row) use ($products, $held, $order): ?GoodsLine {
            // A product that was taken out of the shop since is still told by the copy its line keeps.
            $product = $products->get($row->product_id) ?? (object) ((json_decode((string) $row->product_details, true) ?: []) + ['id' => (int) $row->product_id]);
            if (($product->product_type ?? null) === 'digital') {
                return null;
            }
            $item = $held->get($row->id);

            return new GoodsLine(
                id: (int) $row->id, group: (string) $order->id, product: $product, quantity: (int) $row->qty, sellerId: $order->seller_is === 'seller' ? (int) $order->seller_id : 0,
                holder: $item?->provider, accountId: $item === null ? null : OwnershipHistory::accountIdOf($item), isPlaced: true,
                stored: (float) $row->price * (int) $row->qty - (float) ($row->discount ?? 0), variant: (string) ($row->variant ?? ''),
            );
        })->filter()->values();
    }

    /** @param Collection<int, WhoShipsDecision> $kept */
    private function sale(Order $order, Collection $kept): FactsOfASale
    {
        $isCash = $order->payment_method === self::CASH_ON_DELIVERY;
        $paid = (float) $order->paid_amount;

        return new FactsOfASale(
            how: match (true) {
                $isCash && $order->payment_status !== 'paid' => $paid > 0 ? HowItIsPaid::PartlyPaid : HowItIsPaid::AtTheDoor,
                in_array(strtolower((string) $order->payment_method), $this->payLater->gateways(), true) => HowItIsPaid::Instalments,
                default => HowItIsPaid::Paid,
            },
            owed: $isCash && $order->payment_status !== 'paid' ? max(0.0, (float) $order->order_amount - $paid) : 0.0,
            // A delivery the shop gave away is written with its price and taken off again beside it.
            delivery: max(0.0, (float) $order->shipping_cost - ($order->is_shipping_free ? (float) $order->extra_discount : 0.0)),
            customerId: $order->is_guest ? 0 : (int) $order->customer_id,
            channel: $kept->first()?->channel ?? ($kept->isEmpty() ? FactsOfASale::channelOfTheRequest() : null),
            currency: $this->currency->forOneReading()->forOrder($order),
            influencerShopId: $this->facts->whoBroughtTheOrder((int) $order->id),
            sharedBy: DeliveryShare::tryFrom((string) $kept->map(static fn (WhoShipsDecision $row): ?string => $row->goods[ParcelOfGoods::SHARED_BY] ?? null)->filter()->first()),
        );
    }

    /** @return array<string, mixed>|null the address as it was when the order was placed */
    private static function address(Order $order): ?array
    {
        $kept = $order->shipping_address_data;
        $kept = is_string($kept) ? json_decode($kept, true) : $kept;

        return $kept === null ? null : (array) $kept;
    }
}
