<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The goods of a market: made before its sales, and written after them with what the sales have left on the shelf. */
final class MarketGoods
{
    private const PRODUCT = 'App\Models\Product';

    /** Of every hundred goods, how many the platform itself sells. */
    private const OF_THE_PLATFORM = 30;

    /** What the shelf received, by how often it is so of a hundred goods. */
    private const SHELF = ['none' => 5, 'few' => 12, 'usual' => 75, 'plenty' => 8];

    /** @var array<int, int> the quantity each of the first shops keeps in its warehouse, by the shop's place */
    private array $warehouses = [];

    public function __construct(private readonly MarketStage $stage)
    {
    }

    public function stock(): void
    {
        $dice = $this->stage->dice('goods');
        $shelves = $this->shelves();
        $brands = DB::table('brands')->orderBy('id')->pluck('id', 'name')->all();
        $attributes = DB::table('attributes')->orderBy('id')->pluck('id')->all();
        $lines = array_keys(Goods::LINES);

        for ($number = 1; $number <= $this->stage->size->products(); $number++) {
            $shelf = $shelves[($number - 1) % count($shelves)];
            $brand = array_keys(Goods::BRANDS)[intdiv($number * 7, 3) % count(Goods::BRANDS)];
            $line = $lines[intdiv($number - 1, count($shelves)) % count($lines)];
            $this->stage->products[] = $this->product(number: $number, shelf: $shelf, brand: $brand, brandId: $brands[$brand], line: $line, attributes: $attributes, dice: $dice);
        }

        $this->warehousesOfTheFirstShops();
    }

    /** @return list<array{slug: string, category: int, kind: int, picture: string, name: string, arabic: string, price: float, sizes: list<string>, isInColours: bool}> */
    private function shelves(): array
    {
        $ids = DB::table('categories')->pluck('id', 'slug')->all();
        $shelves = [];

        foreach (Goods::SHELVES as $slug => $shelf) {
            foreach ($shelf['goods'] as [$name, $arabic, $price, $sizes]) {
                $shelves[] = [
                    'slug' => $slug, 'category' => $ids[$slug], 'kind' => $ids[$slug . '-' . Str::slug($name)], 'picture' => $shelf['picture'], 'name' => $name, 'arabic' => $arabic, 'price' => (float) $price, 'sizes' => $sizes,
                    'isInColours' => in_array($slug, Goods::IN_COLOURS, true),
                ];
            }
        }

        return $shelves;
    }

    /** @param array<string, mixed> $shelf
     *  @param list<int> $attributes */
    private function product(int $number, array $shelf, string $brand, int $brandId, string $line, array $attributes, Dice $dice): ProductOnSale
    {
        $market = $this->stage->market;
        $id = $this->stage->rows->idFor('products');
        $code = sprintf('%s%05d', $market->code, $number);
        $isOfThePlatform = $dice->happens(self::OF_THE_PLATFORM);
        $place = $dice->between(0, count($this->stage->sellers) - 1);
        $seller = $isOfThePlatform ? null : $this->stage->sellers[$place];
        $price = $market->priceOf($shelf['price'] * $dice->between(70, 160) / 100);
        $isDiscounted = $dice->happens(35);
        $isAPercentage = $dice->happens(70);
        $discount = match (true) {
            !$isDiscounted => 0,
            $isAPercentage => $dice->oneOf([5, 10, 15, 20, 30]),
            default => max($market->coin, (int) (floor($price * 0.1 / $market->coin) * $market->coin)),
        };
        $choices = $this->choices(shelf: $shelf, code: $code, price: $price, dice: $dice);
        $received = $this->received($dice);

        foreach ($choices as $which => $choice) {
            $choices[$which]['stock'] = intdiv($received, count($choices)) + ($which < $received % count($choices) ? 1 : 0);
        }

        $isOnSale = !$dice->happens(4);
        $since = $this->stage->daysAgo($this->stage->size->days() + $dice->between(5, 60), $dice);
        $name = "{$brand} {$line} " . Str::lower($shelf['name']) . " {$number}";
        $arabicName = "{$shelf['arabic']} " . Goods::LINES[$line] . ' من ' . Goods::BRANDS[$brand] . " {$number}";
        $picture = Pictures::nameOf(scene: $shelf['picture'], number: $number);
        $others = [$picture, Pictures::nameOf(scene: $shelf['picture'], number: $number + 1), Pictures::nameOf(scene: $shelf['picture'], number: $number + 2)];
        $image = static fn (string $file): array => ['image_name' => $file, 'storage' => 'public'];
        $colours = $shelf['isInColours'] ? array_map(static fn (array $choice): string => Goods::COLOURS[$choice['label']], $choices) : [];
        $title = $shelf['isInColours'] ? 'Colour' : 'Size';

        $row = [
            'id' => $id, 'added_by' => $isOfThePlatform ? 'admin' : 'seller', 'user_id' => $isOfThePlatform ? 1 : $seller['id'], 'shop_id' => $isOfThePlatform ? null : $seller['shop'], 'name' => $name, 'slug' => Str::slug($name) . '-' . strtolower($code), 'code' => $code,
            'product_type' => 'physical', 'category_ids' => json_encode([['id' => (string) $shelf['category'], 'position' => 1], ['id' => (string) $shelf['kind'], 'position' => 2]]), 'category_id' => (string) $shelf['category'], 'sub_category_id' => (string) $shelf['kind'], 'brand_id' => (string) $brandId,
            'unit' => 'pc', 'min_qty' => 1, 'refundable' => 1, 'images' => json_encode(array_map($image, $others)), 'color_image' => '[]', 'thumbnail' => $picture, 'thumbnail_storage_type' => 'public', 'colors' => json_encode($colours), 'variant_product' => 0,
            'attributes' => json_encode($choices === [] || $shelf['isInColours'] ? [] : [(string) $attributes[0]]),
            'choice_options' => json_encode($choices === [] || $shelf['isInColours'] ? [] : [['name' => "choice_{$attributes[0]}", 'title' => 'Size', 'options' => array_column($choices, 'label')]]),
            'published' => 1, 'unit_price' => $market->written($price), 'purchase_price' => $market->written($market->percentOf($price, 60)), 'tax' => '0', 'tax_type' => 'percent', 'tax_model' => 'exclude',
            'discount' => $isAPercentage || $discount === 0 ? (string) $discount : $market->written($discount), 'discount_type' => $isAPercentage ? 'percent' : 'flat', 'minimum_order_qty' => 1,
            'details' => "<p>{$name}. A test product with an invented name; nothing is promised of it.</p>", 'free_shipping' => 0, 'status' => (int) $isOnSale, 'featured' => (int) $dice->happens(8), 'featured_status' => 1, 'request_status' => 1,
            'shipping_cost' => $market->written(0), 'multiply_qty' => 0, 'storefront_country' => $market->code, 'legal_entity_id' => $this->stage->company, 'weight_grams' => $dice->between(40, 900),
        ] + MarketStage::at($since);

        $this->stage->inArabic(type: self::PRODUCT, id: $id, words: ['name' => $arabicName, 'description' => "<p>{$arabicName}. منتج تجريبي باسم مبتكر، ولا يوعد عنه بشيء.</p>"]);
        $product = new ProductOnSale(
            row: $row, price: $price, discount: $isAPercentage ? $market->percentOf($price, $discount) : $discount, choices: $choices, stock: $received, seller: $isOfThePlatform ? -1 : $place, isOnSale: $isOnSale && $received > 0, choiceTitle: $title,
            copyForAnOrder: json_encode(self::asTheShopReads($row) + ['current_stock' => $received, 'variation' => $this->variation($choices)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );

        if ($received > 0) {
            $this->stage->rows->add('stock_movements', [
                'product_id' => $id, 'seller_id' => $isOfThePlatform ? null : $seller['id'], 'type' => StockMovement::TYPE_RECEIPT, 'qty_change' => $received, 'balance_after' => $received, 'reason' => null, 'reference_type' => null, 'reference_id' => null,
                'note' => 'Opening stock of the test world', 'created_by' => $isOfThePlatform ? 1 : $seller['id'], 'created_by_type' => $isOfThePlatform ? 'admin' : 'seller',
            ] + MarketStage::at($since));
        }

        return $product;
    }

    /** An order keeps the product as the shop read it: a number as a number, not the text it was stored as. @param array<string, mixed> $row @return array<string, mixed> */
    private static function asTheShopReads(array $row): array
    {
        foreach ((new Product())->getCasts() as $column => $kind) {
            if (isset($row[$column]) && in_array($kind, ['integer', 'float'], true)) {
                $row[$column] = $kind === 'float' ? (float) $row[$column] : (int) $row[$column];
            }
        }

        return $row;
    }

    /** @param array<string, mixed> $shelf
     *  @return list<array{type: string, label: string, price: int, sku: string, stock: int}> */
    private function choices(array $shelf, string $code, int $price, Dice $dice): array
    {
        $labels = match (true) {
            $shelf['isInColours'] => array_slice(array_keys(Goods::COLOURS), $dice->between(0, 2), $dice->between(2, 4)),
            count($shelf['sizes']) > 1 => $shelf['sizes'],
            default => [],
        };
        $coin = $this->stage->market->coin;

        return array_map(static fn (string $label, int $place): array => [
            'type' => str_replace(' ', '', $label), 'label' => $label, 'price' => $shelf['isInColours'] ? $price : (int) (round($price * (1 + 0.6 * $place) / $coin) * $coin), 'sku' => "{$code}-" . ($place + 1), 'stock' => 0,
        ], $labels, array_keys($labels));
    }

    private function received(Dice $dice): int
    {
        return match ($dice->weighed(self::SHELF)) {
            'none' => 0,
            'few' => $dice->between(3, 9),
            'plenty' => $dice->between(2000, 9000),
            default => $dice->between(40, 260),
        };
    }

    /** @param list<array{type: string, price: int, sku: string, stock: int}> $choices */
    private function variation(array $choices): string
    {
        return json_encode(array_map(fn (array $choice): array => ['type' => $choice['type'], 'price' => (float) $this->stage->market->written($choice['price']), 'sku' => $choice['sku'], 'qty' => $choice['stock']], $choices));
    }

    private function warehousesOfTheFirstShops(): void
    {
        $shops = array_slice($this->stage->sellers, 0, MarketStage::WAREHOUSES - 1);

        foreach ($shops as $place => $seller) {
            $address = $this->stage->market->address($place + 50);
            $this->warehouses[$place] = $this->stage->rows->add('warehouses', [
                'seller_id' => $seller['id'], 'name' => "Warehouse {$address['city']}", 'code' => "{$this->stage->market->code}-WH" . ($place + 2), 'address' => $address['address'], 'is_default' => 1, 'status' => 'active', 'created_by' => $seller['id'],
            ] + MarketStage::at($this->stage->now->subDays(150)));
        }
    }

    public function writeWhatIsLeft(): void
    {
        foreach ($this->stage->products as $product) {
            $this->stage->rows->addWithoutId('products', $product->row + ['current_stock' => $product->stock, 'variation' => $this->variation($product->choices)]);

            if (isset($this->warehouses[$product->seller])) {
                $this->stage->rows->add('warehouse_stock', ['warehouse_id' => $this->warehouses[$product->seller], 'product_id' => $product->id(), 'quantity' => $product->stock] + MarketStage::at($this->stage->now));
            }
            if ($product->seller < 0 && $this->stage->warehouse !== null) {
                $this->inThePlatformsWarehouse($product);
            }
        }
    }

    private function inThePlatformsWarehouse(ProductOnSale $product): void
    {
        $places = $product->choices === [] ? [['type' => '', 'sku' => $product->row['code'], 'stock' => $product->stock]] : $product->choices;

        foreach ($places as $place) {
            $this->stage->rows->add('inventory_location_balances', [
                'location_id' => $this->stage->warehouse, 'product_id' => $product->id(), 'variant_key' => $place['type'], 'sku' => $place['sku'], 'available' => $place['stock'], 'reserved' => 0, 'unfulfillable' => 0, 'inbound' => 0, 'total' => $place['stock'],
                'quality' => 'manual', 'source_synced_at' => $this->stage->now->toDateTimeString(),
            ] + MarketStage::at($this->stage->now));
        }
    }
}
