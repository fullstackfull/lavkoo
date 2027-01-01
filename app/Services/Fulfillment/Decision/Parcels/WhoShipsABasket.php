<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Enums\Fulfillment\HowItIsPaid;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Models\ShippingAddress;
use App\Services\Fulfillment\Decision\Contracts\DecidesWhoShips;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\WhoShipsByTheOwnersRules;
use App\Services\Geography\Data\PlaceAsked;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who would ship what is ticked in a basket, asked before money is taken and wherever a way of delivery is shown. It writes nothing and calls nobody. */
final class WhoShipsABasket
{
    private const CASH_ON_DELIVERY = 'cash_on_delivery';

    public function __construct(
        private readonly DecidesWhoShips $decides,
        private readonly WhoShipsByTheOwnersRules $rules,
        private readonly ParcelsOfGoods $parcels,
        private readonly BnplMode $payLater,
        private readonly TablesOfTheShop $tables,
        private readonly FactsTheShopHolds $facts,
    ) {
    }

    /**
     * @param list<int|string> $cartGroupIds
     * @param string|null $method how it is to be paid; before the customer chose, it is asked as if it were paid
     * @return list<array{parcel: ParcelOfGoods, answer: WhoShips}> empty while the rules are off
     */
    public function ask(array $cartGroupIds, ?ShippingAddress $address, ?string $method = null, ?string $country = null, ?PlaceAsked $place = null): array
    {
        if (!OwnersRules::areOn() || $cartGroupIds === []) {
            return [];
        }
        $rows = StorefrontCatalog::restrictJoinedProducts(DB::table('carts')->join('products', 'products.id', '=', 'carts.product_id'))
            ->whereIn('carts.cart_group_id', $cartGroupIds)->where('carts.is_checked', 1)->orderBy('carts.id')->get(['carts.*']);
        $products = DB::table('products')->whereIn('id', $rows->pluck('product_id')->unique())->get()->keyBy('id');
        $rows = $rows->filter(static fn (object $row): bool => ($products[$row->product_id]->product_type ?? null) !== 'digital')->values();
        if ($rows->isEmpty()) {
            return [];
        }
        $lines = $rows->map(static fn (object $row): GoodsLine => new GoodsLine(
            id: (int) $row->id, group: (string) $row->cart_group_id, product: $products[$row->product_id], quantity: (int) $row->quantity,
            sellerId: $row->seller_is === 'seller' ? (int) $row->seller_id : 0, holder: $products[$row->product_id]->fulfillment_provider ?? null, accountId: null, isPlaced: false,
            stored: ((float) $row->price - (float) $row->discount) * (int) $row->quantity, variant: (string) ($row->variant ?? ''),
        ));
        $delivery = $this->tables->has('cart_shippings') ? DB::table('cart_shippings')->whereIn('cart_group_id', $cartGroupIds)->pluck('shipping_cost', 'cart_group_id') : collect();

        $sales = $rows->groupBy('cart_group_id')->map(fn (Collection $group, string $id): FactsOfASale => $this->sale($group, $lines->where('group', $id), $delivery->get($id), $method))->all();

        return array_map(
            fn (ParcelOfGoods $parcel): array => ['parcel' => $parcel, 'answer' => $this->decides->decide($parcel->asked)],
            $this->parcels->split(lines: $lines, to: ParcelsOfGoods::destination($address, $country, $place), sales: $sales),
        );
    }

    /** May this service of this account be shown for the basket? Always where nothing the owner set up speaks of it, and otherwise only where it was chosen for all of it. Who cannot name the service it shows passes none, and shows nothing where the owner chose one. */
    public function mayOffer(AccountOfACompany $account, array $cartGroupIds, ShippingAddress $address, ?string $service = null): bool
    {
        foreach ($this->ask($cartGroupIds, $address) as ['parcel' => $parcel, 'answer' => $answer]) {
            $isChosen = $answer->isChosen() && $answer->chosen->account->is($account) && ($answer->chosen->service === null || $answer->chosen->service === $service);
            $mayAsBefore = $answer->outcome === WhoShipsOutcome::AsBefore && $this->rules->whyForbidden($account, $parcel->asked) === [];
            if (!$isChosen && !$mayAsBefore) {
                return false;
            }
        }

        return true;
    }

    /** @param Collection<int, object> $rows of `carts` @param Collection<int, GoodsLine> $lines */
    private function sale(Collection $rows, Collection $lines, mixed $ofTheGroup, ?string $method): FactsOfASale
    {
        $delivery = (float) ($ofTheGroup ?? 0) + (float) $rows->sum(static fn (object $row): float => (float) ($row->shipping_cost ?? 0));
        $tax = (float) $rows->sum(static fn (object $row): float => ($row->tax_model ?? null) === 'exclude' ? (float) $row->tax * (int) $row->quantity : 0.0);
        $first = $rows->first();

        return new FactsOfASale(
            how: match (true) {
                $method === self::CASH_ON_DELIVERY => HowItIsPaid::AtTheDoor,
                $method !== null && in_array(strtolower($method), $this->payLater->gateways(), true) => HowItIsPaid::Instalments,
                default => HowItIsPaid::Paid,
            },
            owed: $method === self::CASH_ON_DELIVERY ? (float) $lines->sum('stored') + $tax + $delivery : 0.0,
            delivery: $delivery,
            customerId: $first->is_guest ? 0 : (int) $first->customer_id,
            channel: FactsOfASale::channelOfTheRequest(),
            influencerShopId: $this->facts->whoBringsTheBasket(),
        );
    }
}
