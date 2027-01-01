<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelUnit;
use App\Models\EntrustedErrand;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Entrusted\CompanyAnswer;
use App\Services\Fulfillment\Providers\Entrusted\CompanyDesk;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedAddress;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedPlanner;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\KeepsGoods;
use App\Services\Fulfillment\Providers\Entrusted\ParcelFacts;
use App\Services\Fulfillment\Providers\Entrusted\RunsErrands;
use App\Services\Fulfillment\Providers\Entrusted\Sighting;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/**
 * Bosta as a warehouse: goods stand there, and an order put to it is packed and sent by Bosta itself (docs-fulfillment.bosta.co, read 2027-01-01). The
 * waybill of that parcel is made there; it is tied to the order here and followed, and no delivery is booked for it.
 */
class BostaWarehouse implements CompanyDesk, KeepsGoods, RunsErrands
{
    private const REASONS = [
        'CHANGED_MIND', 'DAMAGED_PRODUCT', 'WRONG_ITEM', 'DEFECTIVE_PRODUCT', 'SIZE_FIT_ISSUE', 'COLOR_STYLE_ISSUE', 'LATE_DELIVERY', 'POOR_QUALITY', 'MISSING_PARTS', 'OTHER',
    ];
    private const PRODUCTS_ON_A_PAGE = 100;

    public function __construct(private readonly BostaClient $client)
    {
    }

    public function refusal(ProviderFulfillment $shipment, EntrustedParcel $parcel, Order $order, ProviderConfig $account): ?string
    {
        return $parcel->units->contains(static fn (CarrierParcelUnit $unit): bool => $unit->company_sku === null) ? 'hold_mapping_missing' : null;
    }

    public function wishesOf(ProviderConfig $account): array
    {
        return [EntrustedPlanner::MAY_BE_OPENED, EntrustedPlanner::NOTE];
    }

    public function bodyOf(ProviderFulfillment $shipment, EntrustedParcel $parcel, Order $order, ProviderConfig $account): array
    {
        $key = $account->secret(EntrustedCompanies::WEBHOOK_KEY);

        return [
            'type' => 'FORWARD',
            'orderAlias' => $parcel->our_number,
            // Bosta makes nothing twice under one of these.
            'uniqueOrderReference' => $parcel->our_number,
            'items' => $this->goods($parcel->units, $shipment->money_decimals),
            'shippingAddress' => self::address($order, $parcel, $account),
            'shipment' => EntrustedAddress::filled(['codAmount' => (string) (float) $shipment->cod_amount, 'note' => $parcel->courier_note, 'allowToOpenPackage' => $parcel->may_be_opened]),
            'customer' => self::person($order, $account),
        ] + ($key === null ? [] : ['externalPlatform' => ['platform' => 'custom_api', 'webhookUrl' => route('fulfillment.webhooks.entrusted', ['account' => $account->string('public_key')])]]);
    }

    public function book(ProviderFulfillment $shipment, array $body, ProviderConfig $account): CompanyAnswer
    {
        return $this->client->ask($account, BostaOperation::CreateOrder, $body, fulfillmentId: $shipment->id);
    }

    public function bookedAs(CompanyAnswer $answer): ?ParcelFacts
    {
        $order = (array) $answer->get('data.order', []);

        return CompanyAnswer::word($order['id'] ?? null) === null ? null : self::factsOf($order);
    }

    /** With a key of its own for each order Bosta answers a repeated one as it answered the first. */
    public function saysItIsThereAlready(CompanyAnswer $answer): bool
    {
        return false;
    }

    public function knowsOurNumber(): bool
    {
        return false;
    }

    public function look(EntrustedParcel $parcel, ProviderConfig $account): Sighting
    {
        if ($parcel->remote_id !== null) {
            return $this->view($parcel->remote_id, $account, $parcel->provider_fulfillment_id);
        }

        $answer = $this->client->ask($account, BostaOperation::FindOrders, ['orderNumber' => $parcel->our_number], fulfillmentId: $parcel->provider_fulfillment_id);
        if (!$answer->ok() || !is_array($answer->get('data'))) {
            return Sighting::unknown($answer->message);
        }
        $rows = $answer->rows('data');
        if ($rows === []) {
            return Sighting::absent();
        }

        return count($rows) === 1 && in_array($parcel->our_number, array_map(CompanyAnswer::word(...), [$rows[0]['orderAlias'] ?? null, $rows[0]['orderNumber'] ?? null, $rows[0]['uniqueOrderReference'] ?? null]), true)
            ? Sighting::found(self::factsOf($rows[0]))
            : Sighting::unknown(null);
    }

    public function cannotCancel(EntrustedParcel $parcel): ?string
    {
        return $parcel->remote_id === null ? 'entrusted_waits_for_the_company' : null;
    }

    public function cancel(EntrustedParcel $parcel, ProviderConfig $account): CompanyAnswer
    {
        return $this->client->ask($account, BostaOperation::CancelOrder, about: ['number' => (string) $parcel->remote_id], fulfillmentId: $parcel->provider_fulfillment_id);
    }

    public function statusOf(string $word): ?FulfillmentStatus
    {
        return BostaStates::ofAnOrder($word);
    }

    public function errands(): array
    {
        return [StepOfAParcel::BringBack, StepOfAParcel::Exchange];
    }

    public function reasons(StepOfAParcel $kind): array
    {
        return $kind === StepOfAParcel::BringBack ? self::REASONS : [];
    }

    public function cannotRun(StepOfAParcel $kind, EntrustedParcel $parcel): ?string
    {
        return $parcel->remote_id === null ? 'entrusted_waits_for_the_company' : null;
    }

    public function run(EntrustedErrand $errand, EntrustedParcel $parcel, Order $order, ProviderConfig $account): CompanyAnswer
    {
        $back = $errand->goods()->map(static fn (object $unit): array => [
            'orderItemId' => $unit->sku, 'skuCode' => $unit->sku, 'quantity' => $unit->quantity,
        ])->values()->all();
        $common = ['referenceOrderId' => $parcel->remote_id, 'customer' => self::person($order, $account), 'shipment' => ['codAmount' => (string) $errand->step->cash]];
        $door = self::address($order, $parcel, $account);
        if ($errand->kind() === StepOfAParcel::BringBack) {
            return $this->client->ask($account, BostaOperation::CreateReturn, $common + ['returnReason' => $errand->step->reason, 'items' => $back, 'pickupAddress' => $door]);
        }
        $prices = $parcel->units->pluck('line_total', 'order_detail_id');
        $quantities = $parcel->units->pluck('quantity', 'order_detail_id');

        return $this->client->ask($account, BostaOperation::CreateExchange, $common + [
            'returnItems' => $back, 'shippingAddress' => $door,
            'items' => $errand->goods()->map(static fn (object $unit): array => [
                'skuCode' => $unit->sku, 'quantity' => $unit->quantity, 'price' => round((float) $prices[$unit->order_detail_id] / max(1, (int) $quantities[$unit->order_detail_id]), 2),
            ])->values()->all(),
        ]);
    }

    public function ranAs(CompanyAnswer $answer): ParcelFacts
    {
        return self::factsOf((array) $answer->get('data.order', []));
    }

    /** A return carries no number of ours at Bosta, so one whose answer was lost cannot be told from another, and a person looks for it there. */
    public function lookForErrand(EntrustedErrand $errand, ProviderConfig $account): Sighting
    {
        return $errand->remote_id === null ? Sighting::unknown(translate('entrusted_errand_is_looked_for_by_hand')) : $this->view($errand->remote_id, $account, null);
    }

    public function statusOfErrand(EntrustedErrand $errand, string $word): ?FulfillmentStatus
    {
        $status = BostaStates::ofAnOrder($word);

        return $status === FulfillmentStatus::Delivered && $errand->kind() === StepOfAParcel::BringBack ? FulfillmentStatus::Returned : $status;
    }

    public function listed(ProviderConfig $account, int $page): array
    {
        $answer = $this->client->ask($account, BostaOperation::Products, ['page' => $page, 'limit' => self::PRODUCTS_ON_A_PAGE]);
        if (!$answer->ok() || !is_array($answer->get('data'))) {
            throw EntrustedRefusal::because('entrusted_company_does_not_answer', (string) $answer->message);
        }
        $rows = $answer->rows('data');
        $total = $answer->get('meta.total');

        return [
            'rows' => array_values(array_filter(array_map(static fn (array $row): ?array => CompanyAnswer::word($row['skuCode'] ?? null) === null ? null
                : ['sku' => (string) CompanyAnswer::word($row['skuCode']), 'title' => CompanyAnswer::word($row['name'] ?? null)], $rows))),
            'is_last' => $rows === [] || (is_numeric($total) ? $page * self::PRODUCTS_ON_A_PAGE >= (int) $total : count($rows) < self::PRODUCTS_ON_A_PAGE),
        ];
    }

    public function make(ProviderConfig $account, array $good): CompanyAnswer
    {
        if ($good['cost'] === null || $good['cost'] <= 0 || $good['cost'] >= $good['price']) {
            throw EntrustedRefusal::because('bosta_needs_a_cost_below_the_price', $good['title']);
        }

        return $this->client->ask($account, BostaOperation::CreateProduct, EntrustedAddress::filled([
            'name' => $good['title'], 'description' => $good['description'], 'skuCode' => $good['sku'], 'price' => $good['price'], 'itemValue' => $good['cost'],
            'images' => $good['image'] === '' ? [] : [['url' => $good['image']]], 'weight' => $good['weight_grams'],
        ]));
    }

    public function skusAtOnce(): int
    {
        return 1;
    }

    /** Bosta counts what is on hand, free and reserved. Of damaged goods, goods held back and goods under inspection it says nothing. */
    public function stockOf(ProviderConfig $account, array $skus): array
    {
        $rows = [];
        foreach ($skus as $sku) {
            $answer = $this->client->ask($account, BostaOperation::Product, about: ['number' => $sku]);
            if ($answer->status === 404) {
                continue;
            }
            $good = (array) $answer->get('data', []);
            if (!$answer->ok() || CompanyAnswer::word($good['skuCode'] ?? null) !== $sku) {
                throw EntrustedRefusal::because('entrusted_company_does_not_answer', (string) $answer->message);
            }
            $rows[] = ['company_sku' => $sku] + array_map(
                static fn (string $field): ?int => is_numeric($good[$field] ?? null) ? (int) $good[$field] : null,
                ['on_hand' => 'quantityOnHand', 'available' => 'availableQuantity', 'reserved' => 'quantityReserved'],
            );
        }

        return $rows;
    }

    private function view(string $id, ProviderConfig $account, ?int $fulfillmentId): Sighting
    {
        $answer = $this->client->ask($account, BostaOperation::ViewOrder, about: ['number' => $id], fulfillmentId: $fulfillmentId);
        $facts = self::factsOf((array) $answer->get('data', []));

        return $answer->ok() && $facts->remoteId === $id ? Sighting::found($facts) : Sighting::unknown($answer->message);
    }

    /** @param Collection<int, CarrierParcelUnit> $units @return list<array<string, mixed>> one row for each SKU, whatever lines of the order it lies in */
    private function goods(Collection $units, int $decimals): array
    {
        return $units->groupBy('company_sku')->map(static fn (Collection $same, string $sku): array => [
            'skuCode' => $sku, 'quantity' => (int) $same->sum('quantity'), 'price' => round((float) $same->sum('line_total') / max(1, (int) $same->sum('quantity')), $decimals),
        ])->values()->all();
    }

    /** @param array<string, mixed> $order */
    private static function factsOf(array $order): ParcelFacts
    {
        return new ParcelFacts(
            remoteId: CompanyAnswer::word($order['id'] ?? null),
            trackingNumber: CompanyAnswer::word(data_get($order, 'shipment.trackingNumber')) ?? CompanyAnswer::word($order['trackingNumber'] ?? null),
            trackingUrl: CompanyAnswer::word(data_get($order, 'shipment.trackingUrl')),
            carrierName: CompanyAnswer::word(data_get($order, 'shipment.shippingPartnerName')),
            word: CompanyAnswer::word($order['displayStatus'] ?? null) ?? CompanyAnswer::word($order['status'] ?? null),
            ourNumber: CompanyAnswer::word($order['orderAlias'] ?? null),
        );
    }

    /** @return array<string, mixed> */
    private static function address(Order $order, EntrustedParcel $parcel, ProviderConfig $account): array
    {
        $door = EntrustedAddress::of($order, $account->country);
        $place = $parcel->place_fields;

        return EntrustedAddress::filled([
            'firstLine' => $door->line, 'cityName' => $place['city'] ?? null, 'cityId' => $place['cityId'] ?? null, 'districtId' => $place['districtId'] ?? null,
            'buildingNumber' => $door->building, 'floor' => $door->floor, 'apartment' => $door->apartment,
        ]);
    }

    /** @return array<string, string> */
    private static function person(Order $order, ProviderConfig $account): array
    {
        $door = EntrustedAddress::of($order, $account->country);

        return EntrustedAddress::filled(['firstName' => $door->firstName, 'lastName' => $door->lastName, 'mobile' => $door->mobile]);
    }
}
