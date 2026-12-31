<?php

namespace App\Services\Catalog;

use App\Services\Privacy\ReaderOfTheAnswer;

/**
 * What a product, or the copy of it an order line keeps, tells whoever is neither its shop nor the staff.
 *
 * The cost is answered as the whole number 0 and not left out: the customer app 16.2.1 and the seller app 16.2.2 read `purchase_price` without a null
 * check, and one of their models reads it into an `int`.
 */
class ProductAsOthersReadIt
{
    private const COST = 'purchase_price';

    private const COST_OTHERS_READ = 0;

    private const FIELDS = [
        self::COST => self::COST_OTHERS_READ,
        'denied_note' => null,
        'fulfillment_provider' => null,
        'temp_shipping_cost' => null,
        ReorderPoint::COLUMN => null,
    ];

    /** What storageLink() answers for a file that has no address. */
    private const NO_ADDRESS = ['key' => null, 'path' => null, 'status' => 404];

    /** What a digital product delivers. A buyer is given the address of it with the order line, from {@see \App\Services\DigitalFileAddressService}. */
    private const READY_FILE = ['digital_file_ready' => null, 'digital_file_ready_full_url' => self::NO_ADDRESS];

    /** The same of one variation of it. */
    public const VARIATION_FILE = ['file' => null, 'file_full_url' => self::NO_ADDRESS];

    public function __construct(private readonly ReaderOfTheAnswer $reader)
    {
    }

    /** @param array<string, mixed> $product a product as it is serialised */
    public static function product(array $product): array
    {
        return self::copy(product: array_replace($product, array_intersect_key(self::READY_FILE, $product)));
    }

    /** @param array<string, mixed> $product the copy of a product an order line keeps */
    public static function copy(array $product): array
    {
        $product = array_replace($product, array_intersect_key(self::FIELDS, $product));

        if (isset($product['variation'])) {
            $product['variation'] = self::variationsWithoutCost(variations: $product['variation']);
        }

        if (is_array($product['digital_variation'] ?? null)) {
            $product['digital_variation'] = array_map(fn (array $variation): array => array_replace($variation, array_intersect_key(self::VARIATION_FILE, $variation)), $product['digital_variation']);
        }

        return $product;
    }

    /** The copy as whoever reads this answer may read it: whole for the staff and for the shop that sold it, with the file it delivers for a buyer who has paid. */
    public function copyForTheReader(array $product, bool $isPaid = true): array
    {
        $isTheirs = ($product['added_by'] ?? null) === 'seller' && $this->reader->isTheShop(sellerId: $product['user_id'] ?? null);

        return match (true) {
            $isTheirs || $this->reader->readsEverything() => $product,
            !$isPaid || $this->reader->isARider() => self::product(product: $product),
            default => self::copy(product: $product),
        };
    }

    /** `order_details.product_details` as whoever reads this answer may read it: the text of the column, or what an answer laid it out as. */
    public function storedCopyForTheReader(string|array|null $copy, bool $isPaid = true): string|array|null
    {
        if ($copy === null || $this->reader->readsEverything()) {
            return $copy;
        }

        $product = is_array($copy) ? $copy : json_decode($copy, true);

        if (!is_array($product)) {
            return $copy;
        }

        $read = $this->copyForTheReader(product: $product, isPaid: $isPaid);

        return is_array($copy) ? $read : json_encode($read, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** The column holds a JSON text; an answer that was already laid out holds the list. */
    private static function variationsWithoutCost(mixed $variations): mixed
    {
        if (is_string($variations)) {
            return str_contains($variations, self::COST)
                ? json_encode(self::variationsWithoutCost(variations: json_decode($variations, true)), JSON_UNESCAPED_UNICODE)
                : $variations;
        }

        return is_array($variations)
            ? array_map(fn (mixed $variation): mixed => is_array($variation) && isset($variation[self::COST]) ? array_replace($variation, [self::COST => self::COST_OTHERS_READ]) : $variation, $variations)
            : $variations;
    }
}
