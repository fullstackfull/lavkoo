<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Fulfillment\Contracts\KeepsGoodsForTheShop;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Support\ProviderConfig;
use Carbon\Carbon;

/**
 * The goods and the stock of an account of OTO. Every address and every field with the page and the day it was read: docs/integrations/oto-stock-and-money.md.
 *
 * `updateStockQuantity` is only ever used with `set`, which replaces the count: OTO's two pages on `adjust` contradict each other on what a number without a
 * sign does.
 */
class OtoGoods implements KeepsGoodsForTheShop
{
    private const ON_A_PAGE = 100;

    public function __construct(private readonly AnswersOfOto $oto)
    {
    }

    public function listedGoods(ProviderConfig $account, int $page): array
    {
        $told = $this->oto->question($account, 'oto_product_list', 'POST', 'productList', ['pageSize' => self::ON_A_PAGE, 'currentPage' => $page]);
        $rows = $this->rows($told, 'products');
        $goods = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '') {
                $goods[] = ['sku' => $sku, 'name' => $this->word($row['name'] ?? null), 'barcode' => $this->word($row['barcode'] ?? null), 'external_key' => $this->word($row['productId'] ?? null)];
            }
        }
        $isCounted = is_numeric($told['productCount'] ?? null);
        if ($rows === [] && $isCounted && ($page - 1) * self::ON_A_PAGE < (int) $told['productCount']) {
            throw new DeskDidNotAnswer('OTO sent an empty page before the end of its list.');
        }

        return ['goods' => $goods, 'is_last' => $rows === [] || ($isCounted ? $page * self::ON_A_PAGE >= (int) $told['productCount'] : count($rows) < self::ON_A_PAGE)];
    }

    public function makeGood(ProviderConfig $account, array $good): DeskAnswer
    {
        return $this->oto->request($account, 'oto_product_create', 'createProduct', array_filter([
            'sku' => $good['sku'], 'productName' => $good['name'], 'price' => $good['price'], 'taxAmount' => $good['tax'], 'barcode' => $good['barcode'],
        ], static fn (mixed $value): bool => $value !== null), referenceAt: 'productId');
    }

    public function makeBox(ProviderConfig $account, array $box): DeskAnswer
    {
        return $this->oto->request($account, 'oto_box_create', 'addBox', [
            'name' => $box['name'], 'length' => $box['length'], 'width' => $box['width'], 'height' => $box['height'],
        ], alreadyThere: 'OTO1147');
    }

    public function stockIn(ProviderConfig $account, string $place, array $skus): array
    {
        return $this->stockRows($this->oto->question($account, 'oto_stock_of_a_place', 'GET', 'checkInventoryStock', ['sku' => implode(',', $skus), 'pickupLocationCode' => $place]));
    }

    public function stockEverywhere(ProviderConfig $account, array $skus): array
    {
        return array_map(static fn (array $row): array => ['place' => null] + $row, $this->stockRows($this->oto->question($account, 'oto_stock_of_the_account', 'GET', 'checkGlobalStock', ['sku' => implode(',', $skus)])));
    }

    public function setStock(ProviderConfig $account, string $place, string $sku, int $units): DeskAnswer
    {
        return $this->oto->request($account, 'oto_stock_set', 'updateStockQuantity', ['actionType' => 'set', 'locationCode' => $place, 'sku' => $sku, 'qty' => $units], referenceAt: 'transactionID');
    }

    public function announceGoods(ProviderConfig $account, string $place, bool $isComingIn, string $reference, ?string $waybill, ?string $day, array $lines): DeskAnswer
    {
        return $this->oto->request($account, 'oto_inventory_order_create', 'createInventoryOrder', array_filter([
            'action' => $isComingIn ? 'inbound' : 'outbound', 'locationCode' => $place, 'orderDate' => now()->format('d/m/Y'),
            'deliveryDate' => $day === null ? null : Carbon::parse($day)->format('d/m/Y'), 'waybillNumber' => $waybill, 'description' => $reference,
            'items' => array_map(static fn (array $line): array => ['sku' => $line['sku'], 'qty' => $line['units']], $lines),
        ], static fn (mixed $value): bool => $value !== null), referenceAt: 'otoId');
    }

    public function ordersToPack(ProviderConfig $account, string $place): array
    {
        $told = $this->oto->question($account, 'oto_packing_orders', 'POST', 'getPackingOrders', ['warehouseCode' => $place]);

        return array_map(fn (array $order): array => [
            'order' => (string) ($order['orderId'] ?? ''),
            'lines' => array_map(fn (array $line): array => ['sku' => (string) ($line['sku'] ?? ''), 'name' => $this->word($line['name'] ?? null), 'units' => (int) ($line['quantity'] ?? 0)], $this->rows($order, 'items')),
        ], $this->rows($told, 'orders'));
    }

    public function sayPacked(ProviderConfig $account, string $order, bool $isPickedOnly): DeskAnswer
    {
        return $this->oto->request($account, 'oto_packing_status', 'updatePackingStatus', ['orderId' => $order, 'packingStatus' => $isPickedOnly ? 'picked' : 'packed']);
    }

    public function branchesWith(ProviderConfig $account, string $city, array $lines): array
    {
        $told = $this->oto->question($account, 'oto_pickup_branches', 'POST', 'availableStoresForPickup', [
            'items' => array_map(static fn (array $line): array => ['sku' => $line['sku'], 'qty' => $line['units']], $lines), 'selectedCity' => $city,
        ], nothing: ['OTO1184', 'OTO1186']);

        return array_values(array_map(fn (array $store): array => ['code' => (string) ($store['storeCode'] ?? ''), 'name' => (string) ($store['storeName'] ?? ''), 'city' => $this->word($store['city'] ?? null)], $this->rows($told, 'stores')));
    }

    /**
     * @param array<string, mixed> $told
     * @return list<array{sku: string, place: ?string, on_hand: ?int, forecasted: ?int}>
     */
    private function stockRows(array $told): array
    {
        if (!is_array($told['stock'] ?? null)) {
            throw new DeskDidNotAnswer('OTO answered without a stock.');
        }
        $rows = [];
        foreach ($told['stock'] as $sku => $places) {
            foreach (array_filter((array) $places, 'is_array') as $row) {
                $rows[] = ['sku' => (string) ($row['sku'] ?? $sku), 'place' => $this->word($row['pickupLocationCode'] ?? null), 'on_hand' => $this->units($row['quantityOnHand'] ?? null), 'forecasted' => $this->units($row['quantityForecasted'] ?? null)];
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function rows(array $told, string $at): array
    {
        return array_values(array_filter((array) ($told[$at] ?? []), 'is_array'));
    }

    private function units(mixed $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
    }

    private function word(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
