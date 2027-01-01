<?php

namespace App\Services\Fulfillment\Contracts;

use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * A shipping company whose account can also hold goods of a shop: what it lists, what stands in a place, what was sent in and what is packed.
 *
 * A question that gets no answer throws. Something that is ASKED FOR never does: its answer says done, refused or unknown, and unknown is never asked again.
 */
interface KeepsGoodsForTheShop
{
    /**
     * @return array{goods: list<array{sku: string, name: ?string, barcode: ?string, external_key: ?string}>, is_last: bool}
     *
     * @throws DeskDidNotAnswer
     */
    public function listedGoods(ProviderConfig $account, int $page): array;

    /** @param array{sku: string, name: string, price: string, tax: string, barcode: ?string} $good */
    public function makeGood(ProviderConfig $account, array $good): DeskAnswer;

    /** @param array{name: string, length: float, width: float, height: float} $box */
    public function makeBox(ProviderConfig $account, array $box): DeskAnswer;

    /**
     * @param list<string> $skus
     * @return list<array{sku: string, place: ?string, on_hand: ?int, forecasted: ?int}> a row that names no place says null, and is nobody's to place
     *
     * @throws DeskDidNotAnswer
     */
    public function stockIn(ProviderConfig $account, string $place, array $skus): array;

    /**
     * @param list<string> $skus
     * @return list<array{sku: string, place: null, on_hand: ?int, forecasted: ?int}>
     *
     * @throws DeskDidNotAnswer
     */
    public function stockEverywhere(ProviderConfig $account, array $skus): array;

    /** Says what the count IS. There is no way here to add to it or take from it. */
    public function setStock(ProviderConfig $account, string $place, string $sku, int $units): DeskAnswer;

    /** @param list<array{sku: string, units: int}> $lines */
    public function announceGoods(ProviderConfig $account, string $place, bool $isComingIn, string $reference, ?string $waybill, ?string $day, array $lines): DeskAnswer;

    /**
     * @return list<array{order: string, lines: list<array{sku: string, name: ?string, units: int}>}>
     *
     * @throws DeskDidNotAnswer
     */
    public function ordersToPack(ProviderConfig $account, string $place): array;

    public function sayPacked(ProviderConfig $account, string $order, bool $isPickedOnly): DeskAnswer;

    /**
     * @param list<array{sku: string, units: int}> $lines
     * @return list<array{code: string, name: string, city: ?string}> the branches that have every line
     *
     * @throws DeskDidNotAnswer
     */
    public function branchesWith(ProviderConfig $account, string $city, array $lines): array;
}
