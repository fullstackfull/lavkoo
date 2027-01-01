<?php

namespace App\Services\Fulfillment\Decision\Trying;

use App\Enums\Fulfillment\HowItIsPaid;
use App\Enums\Fulfillment\ParcelJob;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\DestinationAsked;
use App\Services\Fulfillment\Decision\Data\LineAsked;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\PaymentAsked;
use App\Services\Fulfillment\Decision\Data\SellerAsked;
use Illuminate\Support\Carbon;

/** A parcel somebody made up on a page to see what would become of it. What was left empty is not known, exactly as with an order. */
final class DraftOfAnOrder
{
    /** @param array<string, mixed> $said the names are those of the parameters of `ParcelAsked` and its parts */
    public static function parcel(array $said): ParcelAsked
    {
        $word = static fn (array $of, string $key): ?string => is_scalar($of[$key] ?? null) && trim((string) $of[$key]) !== '' ? trim((string) $of[$key]) : null;
        $number = static fn (array $of, string $key): ?int => is_numeric($of[$key] ?? null) ? (int) $of[$key] : null;
        $words = static fn (array $of, string $key): ?array => is_array($of[$key] ?? null) ? array_values(array_map(strval(...), array_filter($of[$key], is_scalar(...)))) : null;
        $country = static fn (array $of, string $key): ?string => ($code = $word($of, $key)) === null ? null : strtoupper($code);
        [$seller, $to, $payment] = [(array) ($said['seller'] ?? []), (array) ($said['to'] ?? []), (array) ($said['payment'] ?? [])];
        $choice = AccountOfACompany::ofKey((string) $word($said, 'choice'));
        $at = $word($said, 'at');
        $clock = $word($said, 'clock');

        return new ParcelAsked(
            job: ParcelJob::tryFrom((string) $word($said, 'job')) ?? ParcelJob::Deliver,
            seller: new SellerAsked(
                market: $country($seller, 'market'), legalEntityId: $number($seller, 'legal_entity_id'), branch: $word($seller, 'branch'), channel: $word($seller, 'channel'),
                sellerId: $number($seller, 'seller_id'), supplier: $word($seller, 'supplier'), influencerShopId: $number($seller, 'influencer_shop_id'),
                customerId: $number($seller, 'customer_id'), customerGroups: $words($seller, 'customer_groups'),
            ),
            from: $country($said, 'from'),
            to: new DestinationAsked(
                country: $country($to, 'country'), governorateId: $number($to, 'governorate_id'), cityId: $number($to, 'city_id'), centreId: $number($to, 'centre_id'),
                districtId: $number($to, 'district_id'), villageId: $number($to, 'village_id'), postcode: $word($to, 'postcode'), areas: $words($to, 'areas'),
            ),
            lines: array_map(static fn (mixed $line): LineAsked => new LineAsked(
                productId: (int) $number((array) $line, 'product_id'), quantity: max(1, (int) $number((array) $line, 'quantity')), sku: $word((array) $line, 'sku'),
                brandId: $number((array) $line, 'brand_id'), categoryIds: ($ids = $words((array) $line, 'category_ids')) === null ? null : array_map(intval(...), $ids),
                weightGrams: $number((array) $line, 'weight_grams'), sizeMillimetres: ($size = $words((array) $line, 'size_millimetres')) === null ? null : array_map(intval(...), $size),
                value: $word((array) $line, 'value'), stockKind: $word((array) $line, 'stock_kind'), goodsKinds: $words((array) $line, 'goods_kinds'), suppliedFrom: $country((array) $line, 'supplied_from'),
            ), array_values((array) ($said['lines'] ?? []))),
            payment: new PaymentAsked(how: HowItIsPaid::tryFrom((string) $word($payment, 'how')) ?? HowItIsPaid::Paid, cash: $word($payment, 'cash') ?? '0', cashCurrency: $country($payment, 'cash_currency')),
            warehouseId: $number($said, 'warehouse_id'), heldBy: AccountOfACompany::ofKey((string) $word($said, 'held_by')), suppliedByHolder: (bool) ($said['supplied_by_holder'] ?? false),
            currency: $country($said, 'currency'), speed: $word($said, 'speed'), deliveryPolicy: $word($said, 'delivery_policy'), isMixed: isset($said['is_mixed']) ? (bool) $said['is_mixed'] : null,
            at: $at === null ? null : Carbon::parse($at, $clock), clock: $clock, choice: $choice === null ? null : new ManualChoice($choice, $word($said, 'choice_service')),
            customerPays: $word($said, 'customer_pays'), broughtBy: AccountOfACompany::ofKey((string) $word($said, 'brought_by')), broughtByService: $word($said, 'brought_by_service'),
        );
    }
}
