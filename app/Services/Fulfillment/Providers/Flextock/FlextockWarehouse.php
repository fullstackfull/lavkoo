<?php

namespace App\Services\Fulfillment\Providers\Flextock;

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
use App\Services\Fulfillment\Providers\Entrusted\EntrustedPlanner;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\KeepsGoods;
use App\Services\Fulfillment\Providers\Entrusted\ParcelFacts;
use App\Services\Fulfillment\Providers\Entrusted\PrintsLabels;
use App\Services\Fulfillment\Providers\Entrusted\ReadsManyAtOnce;
use App\Services\Fulfillment\Providers\Entrusted\RunsErrands;
use App\Services\Fulfillment\Providers\Entrusted\Sighting;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/**
 * Flextock as a warehouse (help.flextock.com/external-integration, read 2027-01-01).
 *
 * An order is made and followed by the shop's own number. Its details, its cancellation, its label and its return want the code Flextock gave it, and the
 * answer to a new order does not name that code: a person copies it from Flextock's portal, and until then those four say so.
 *
 * Who brings the parcel is a fact of the contract (`delivery_by`). Where it is Flextock, no courier of the shop is named to it.
 */
class FlextockWarehouse implements CompanyDesk, KeepsGoods, PrintsLabels, ReadsManyAtOnce, RunsErrands
{
    public const BY_THE_COMPANY = 'company';
    public const BY_THE_SHOP = 'shop';

    private const SOURCE = 'custom';
    private const ORDERS_AT_ONCE = 100;
    private const SKUS_AT_ONCE = 100;
    private const LENGTH_OF_A_SKU = [3, 100];
    private const LENGTH_OF_A_NAME = [3, 200];
    private const LENGTH_OF_A_DESCRIPTION = 1000;
    private const MOST_LENGTH_OF_AN_IMAGE = 500;

    public function __construct(private readonly FlextockClient $client)
    {
    }

    public function refusal(ProviderFulfillment $shipment, EntrustedParcel $parcel, Order $order, ProviderConfig $account): ?string
    {
        $by = $account->string('delivery_by');
        $namesACourier = $parcel->own_courier_code !== null || $parcel->own_waybill !== null;

        return match (true) {
            $parcel->units->contains(static fn (CarrierParcelUnit $unit): bool => $unit->company_sku === null) => 'hold_mapping_missing',
            !in_array($by, [self::BY_THE_COMPANY, self::BY_THE_SHOP], true) => 'flextock_contract_does_not_say_who_delivers',
            $by === self::BY_THE_COMPANY && $namesACourier => 'flextock_delivers_itself',
            $by === self::BY_THE_SHOP && ($parcel->own_courier_code === null || preg_match('/^[A-Za-z0-9]+$/', (string) $parcel->own_waybill) !== 1) => 'flextock_needs_the_waybill_of_the_shop',
            default => null,
        };
    }

    public function wishesOf(ProviderConfig $account): array
    {
        return [...($account->string('delivery_by') === self::BY_THE_SHOP ? [EntrustedPlanner::OWN_COURIER, EntrustedPlanner::OWN_WAYBILL] : []), EntrustedPlanner::MAY_BE_OPENED, EntrustedPlanner::NOTE];
    }

    public function bodyOf(ProviderFulfillment $shipment, EntrustedParcel $parcel, Order $order, ProviderConfig $account): array
    {
        $decimals = $shipment->money_decimals;
        $cash = round((float) $shipment->cod_amount, $decimals);
        $paid = round((float) $shipment->total_amount - $cash, $decimals);
        $shipping = round((float) $shipment->shipping_allocation, $decimals);

        return EntrustedAddress::filled([
            'allow_package_open' => $parcel->may_be_opened,
            'customer_address' => self::address($order, $parcel, $account),
            'line_items' => $parcel->units->groupBy('company_sku')->map(static fn (Collection $same, string $sku): array => [
                'sku_code' => $sku, 'quantity' => (int) $same->sum('quantity'), 'sku_promotional_price' => null,
                'sku_price' => round((float) $same->sum('line_total') / max(1, (int) $same->sum('quantity')), $decimals),
            ])->values()->all(),
            // What the shares of an order come to below the worth of the goods is a reduction, and a fee cannot say one.
            'discounts_data' => $shipping < 0 ? [['value' => -$shipping, 'discount_type' => 'fixed', 'discount_code' => 'ORDER']] : [],
            'payment_data' => array_values(array_filter([
                $cash > 0 ? ['value' => $cash, 'payment_type' => 'cash_on_delivery'] : null,
                $paid > 0 || $cash <= 0 ? [
                    'value' => max(0.0, $paid), 'payment_type' => 'prepaid', 'payment_method' => mb_substr((string) $order->payment_method, 0, 60) ?: 'prepaid', 'payment_reference' => $parcel->our_number,
                ] : null,
            ])),
            'shipment_data' => $parcel->own_waybill === null ? [] : ['courier_name_code' => $parcel->own_courier_code, 'tracking_number' => $parcel->own_waybill],
        ]) + [
            'order_code' => $parcel->our_number, 'order_date' => $order->created_at->format('Y-m-d'), 'order_currency' => $shipment->currency,
            'shipping_fees' => max(0.0, $shipping), 'is_free_shipping' => $shipping <= 0, 'is_gift_order' => false, 'integration_source' => $account->string('integration_source', self::SOURCE),
            'requires_self_delivery' => $parcel->own_waybill !== null,
        ];
    }

    public function book(ProviderFulfillment $shipment, array $body, ProviderConfig $account): CompanyAnswer
    {
        return $this->client->ask($account, FlextockOperation::CreateOrder, $body, fulfillmentId: $shipment->id);
    }

    /** The answer names nothing: the order is known by the number it was made under. */
    public function bookedAs(CompanyAnswer $answer): ?ParcelFacts
    {
        return new ParcelFacts();
    }

    public function saysItIsThereAlready(CompanyAnswer $answer): bool
    {
        return $answer->kind === CompanyAnswer::REFUSED && str_contains((string) $answer->message, 'already exists');
    }

    public function knowsOurNumber(): bool
    {
        return true;
    }

    public function look(EntrustedParcel $parcel, ProviderConfig $account): Sighting
    {
        $answer = $this->client->ask($account, FlextockOperation::OrderStatus, ['order_code' => $parcel->our_number], fulfillmentId: $parcel->provider_fulfillment_id);
        $facts = self::factsOf($answer->data);

        return match (true) {
            $answer->ok() && $facts->word !== null => Sighting::found($facts),
            $answer->status === 400 && $answer->message === 'Error order code.' => Sighting::absent(),
            default => Sighting::unknown($answer->message),
        };
    }

    public function mostAtOnce(): int
    {
        return self::ORDERS_AT_ONCE;
    }

    public function lookAtMany(Collection $parcels, ProviderConfig $account): array
    {
        $ours = $parcels->pluck('provider_fulfillment_id', 'our_number');
        $answer = $this->client->ask($account, FlextockOperation::OrderStatus, ['order_code_array' => $ours->keys()->map(strval(...))->all()]);
        $found = [];
        foreach ($answer->ok() ? $answer->rows('successful_orders') : [] as $row) {
            $facts = self::factsOf($row);
            if ($facts->word !== null && $ours->has((string) $facts->ourNumber)) {
                $found[$ours[$facts->ourNumber]] = $facts;
            }
        }

        return $found;
    }

    public function cannotCancel(EntrustedParcel $parcel): ?string
    {
        return $parcel->remote_code === null ? 'flextock_code_is_needed' : null;
    }

    public function cancel(EntrustedParcel $parcel, ProviderConfig $account): CompanyAnswer
    {
        return $this->client->ask($account, FlextockOperation::CancelOrder, ['order_code' => $parcel->remote_code, 'order_type' => 'outbound'], fulfillmentId: $parcel->provider_fulfillment_id);
    }

    public function statusOf(string $word): ?FulfillmentStatus
    {
        return FlextockStates::of($word);
    }

    public function cannotPrint(EntrustedParcel $parcel): ?string
    {
        return $this->cannotCancel($parcel);
    }

    /** Only accounts whose contract is for delivery or shipment alone get one; Flextock refuses it to the others. */
    public function label(EntrustedParcel $parcel, ProviderConfig $account): ?string
    {
        $answer = $this->client->ask(
            $account,
            FlextockOperation::Labels,
            ['orders' => [['order_code' => $parcel->remote_code, 'order_type' => 'outbound']]],
            fulfillmentId: $parcel->provider_fulfillment_id,
            isAFile: true,
        );

        return $answer->ok() ? $answer->file : null;
    }

    public function errands(): array
    {
        return [StepOfAParcel::BringBack];
    }

    public function reasons(StepOfAParcel $kind): array
    {
        return [];
    }

    public function cannotRun(StepOfAParcel $kind, EntrustedParcel $parcel): ?string
    {
        return $this->cannotCancel($parcel) ?? ($parcel->own_waybill === null ? null : 'flextock_return_by_the_shop_is_closed');
    }

    public function run(EntrustedErrand $errand, EntrustedParcel $parcel, Order $order, ProviderConfig $account): CompanyAnswer
    {
        return $this->client->ask($account, FlextockOperation::CreateReturn, [
            'outbound_order_code' => $parcel->remote_code, 'order_date' => now()->format('Y-m-d'), 'integration_source' => $account->string('integration_source', self::SOURCE),
            'customer_address' => self::address($order, $parcel, $account), 'cash_returned' => $errand->step->cash, 'requires_self_delivery' => false,
            'return_skus' => $errand->goods()->groupBy('sku')->map(static fn (Collection $same, string $sku): array => [
                'sku_code' => $sku, 'quantity' => (int) $same->sum('quantity'), 'is_damaged' => $errand->step->reason === 'damaged',
            ])->values()->all(),
        ]);
    }

    /** A return is taken with a word and no number, so it cannot be followed from here. */
    public function ranAs(CompanyAnswer $answer): ParcelFacts
    {
        return new ParcelFacts();
    }

    public function lookForErrand(EntrustedErrand $errand, ProviderConfig $account): Sighting
    {
        return Sighting::unknown(translate('entrusted_errand_is_looked_for_by_hand'));
    }

    public function statusOfErrand(EntrustedErrand $errand, string $word): ?FulfillmentStatus
    {
        return null;
    }

    public function listed(ProviderConfig $account, int $page): array
    {
        $answer = $this->client->ask($account, FlextockOperation::Products);
        if (!$answer->ok() || !array_is_list($answer->data)) {
            throw EntrustedRefusal::because('entrusted_company_does_not_answer', (string) $answer->message);
        }

        return ['is_last' => true, 'rows' => array_values(array_filter(array_map(static fn (array $row): ?array => CompanyAnswer::word($row['sku_code'] ?? null) === null ? null
            : ['sku' => (string) CompanyAnswer::word($row['sku_code']), 'title' => CompanyAnswer::word($row['sku_name'] ?? null)], $answer->rows())))];
    }

    /** Flextock answers 200 whatever became of each product, and says it in the line of that product. */
    public function make(ProviderConfig $account, array $good): CompanyAnswer
    {
        $description = mb_strlen($good['description']) >= self::LENGTH_OF_A_NAME[0] ? $good['description'] : $good['title'];
        if (!self::fits($good['sku'], self::LENGTH_OF_A_SKU) || !self::fits($good['title'], self::LENGTH_OF_A_NAME) || !self::fits($good['image'], [3, self::MOST_LENGTH_OF_AN_IMAGE])) {
            throw EntrustedRefusal::because('flextock_product_facts_do_not_fit', $good['title']);
        }
        $answer = $this->client->ask($account, FlextockOperation::CreateProducts, ['products' => [[
            'sku_code' => $good['sku'], 'sku_name' => $good['title'], 'sku_description' => mb_substr($description, 0, self::LENGTH_OF_A_DESCRIPTION), 'sku_image_url' => $good['image'],
            'price' => $good['price'], 'merchant_promotional_price' => null,
        ]]]);
        $line = collect($answer->rows('response'))->firstWhere('sku_code', $good['sku']);

        return match (true) {
            !$answer->ok() => $answer,
            $line === null => new CompanyAnswer(kind: CompanyAnswer::UNKNOWN, status: $answer->status),
            str_contains((string) ($line['message'] ?? ''), 'created successfully') => $answer,
            default => new CompanyAnswer(kind: CompanyAnswer::REFUSED, message: mb_substr((string) CompanyAnswer::word($line['message'] ?? null), 0, 300), status: $answer->status),
        };
    }

    public function skusAtOnce(): int
    {
        return self::SKUS_AT_ONCE;
    }

    /** Asked by SKU, never for "what changed": that question marks every answered SKU as read, for everybody else who asks it. */
    public function stockOf(ProviderConfig $account, array $skus): array
    {
        $answer = $this->client->ask($account, FlextockOperation::Stock, ['skus' => $skus]);
        if (!$answer->ok() || !is_array($answer->get('skus'))) {
            throw EntrustedRefusal::because('entrusted_company_does_not_answer', (string) $answer->message);
        }

        return collect($answer->rows('skus'))->filter(static fn (array $row): bool => in_array($row['sku_code'] ?? null, $skus, true))->map(static fn (array $row): array => [
            'company_sku' => (string) $row['sku_code'],
        ] + array_map(static fn (string $field): ?int => is_numeric(data_get($row, $field)) ? (int) data_get($row, $field) : null, [
            'on_hand' => 'sellable.total_quantity', 'available' => 'sellable.on_ground_quantity', 'reserved' => 'sellable.reserved_quantity', 'damaged' => 'non_sellable.total_quantity',
        ]))->values()->all();
    }

    /** Whether a code typed by a person is that of an order with these goods. */
    public function isTheCodeOf(string $code, EntrustedParcel $parcel, ProviderConfig $account): bool
    {
        $answer = $this->client->ask($account, FlextockOperation::OrderDetails, ['order_code' => $code], fulfillmentId: $parcel->provider_fulfillment_id);
        if (!$answer->ok()) {
            throw EntrustedRefusal::because('entrusted_company_does_not_answer', (string) $answer->message);
        }
        $there = collect((array) $answer->get('sku', []))->map(static fn (mixed $row): ?string => is_array($row) ? CompanyAnswer::word($row['sku_code'] ?? $row['sku'] ?? null) : CompanyAnswer::word($row))
            ->filter()->unique()->sort()->values()->all();

        return $answer->text('order_code') === $code && $there === $parcel->units->pluck('company_sku')->unique()->sort()->values()->all();
    }

    /** @param array<string, mixed> $row */
    private static function factsOf(array $row): ParcelFacts
    {
        return new ParcelFacts(
            trackingNumber: CompanyAnswer::word($row['tracking_number'] ?? null),
            trackingUrl: CompanyAnswer::word($row['tracking_url'] ?? null),
            carrierName: CompanyAnswer::word($row['courier_name'] ?? null),
            word: FlextockStates::wordOf(CompanyAnswer::word($row['order_status'] ?? null), CompanyAnswer::word($row['order_sub_status'] ?? null)),
            ourNumber: CompanyAnswer::word($row['order_code'] ?? null),
        );
    }

    /** @return array<string, mixed> */
    private static function address(Order $order, EntrustedParcel $parcel, ProviderConfig $account): array
    {
        $door = EntrustedAddress::of($order, $account->country);

        return EntrustedAddress::filled([
            'first_name' => $door->firstName, 'last_name' => $door->lastName, 'phone_number' => $door->mobile, 'country' => $parcel->place_fields['country'] ?? null,
            'city' => $parcel->place_fields['city'] ?? null, 'area' => $parcel->place_fields['area'] ?? null, 'address_line1' => $door->line,
            'building_no' => $door->building, 'floor_no' => $door->floor, 'apartment_no' => $door->apartment, 'note' => $parcel->courier_note,
        ]);
    }

    /** @param array{int, int} $between */
    private static function fits(string $word, array $between): bool
    {
        return mb_strlen($word) >= $between[0] && mb_strlen($word) <= $between[1];
    }
}
