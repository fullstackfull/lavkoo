<?php

namespace Tests\Feature\SellersSupervised;

use App\Models\Seller;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Rap2hpoutre\FastExcel\FastExcel;
use Tests\Support\PublicAnswers\WholeShop;

/** Every way a seller saves a product, each at its own address: the panel, the app and the older app. The words are those of a product that is kept as `Lamp`. */
trait SavesProductsAsASeller
{
    /** A plain product without sizes, so that a form is only what a test is about. */
    private function layAPlainProduct(int $id = WholeShop::PRODUCT): void
    {
        DB::table('products')->where('id', $id)->update([
            'name' => 'Lamp', 'details' => 'A lamp', 'code' => "CODE$id", 'variation' => '[]', 'attributes' => '[]', 'colors' => '[]', 'choice_options' => '[]', 'color_image' => '[]',
            'images' => json_encode([['image_name' => 'one.webp', 'storage' => 'public'], ['image_name' => 'two.webp', 'storage' => 'public']]), 'thumbnail' => 'card.webp', 'thumbnail_storage_type' => 'public',
            'category_ids' => json_encode([['id' => '1', 'position' => 1]]), 'category_id' => 1, 'sub_category_id' => null, 'sub_sub_category_id' => null, 'brand_id' => 1, 'video_url' => null,
            'unit_price' => 100, 'discount' => 0, 'discount_type' => 'flat', 'current_stock' => 50, 'request_status' => 1, 'status' => 1, 'tax_model' => 'exclude', 'suspended_at' => null,
        ]);
        DB::table('translations')->where('translationable_id', $id)->delete();
        DB::table('product_stocks')->where('product_id', $id)->delete();
    }

    /** @return array<string, array{string}> */
    public static function everyDoor(): array
    {
        return ['the panel' => ['panel'], 'the app' => ['v3'], 'the older app' => ['v2']];
    }

    /** @param array<string, mixed> $fields name, description, images, category_id, brand_id, unit_price, current_stock, and what a door knows besides */
    private function save(string $door, array $fields, int $id = WholeShop::PRODUCT): TestResponse
    {
        $row = DB::table('products')->where('id', $id)->first();
        $fields += ['name' => 'Lamp', 'description' => 'A lamp', 'category_id' => 1, 'brand_id' => 1, 'unit_price' => 100, 'current_stock' => 50, 'code' => $row?->code ?? 'NEWCODE1'];
        $language = ['name' => [$fields['name']], 'description' => [$fields['description']], 'lang' => ['en']];
        $common = array_diff_key($fields, ['name' => 1, 'description' => 1, 'images' => 1]) + ['product_type' => 'physical', 'unit' => 'pc', 'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude', 'discount' => 0, 'discount_type' => 'flat', 'minimum_order_qty' => 1, 'shipping_cost' => 0];
        $pictures = array_map(static fn (string $name): array => ['image_name' => $name, 'storage' => 'public'], $fields['images'] ?? ['one.webp', 'two.webp']);
        $lists = ['colors' => [], 'tags' => [], 'choice' => [], 'choice_no' => [], 'choice_attributes' => [], 'color_image' => []];

        return match ($door) {
            'panel' => $this->asSeller()->post("/vendor/products/update/$id", $language + $common),
            'v3' => $this->withToken(WholeShop::SHOP_TOKEN)->putJson("/api/v3/seller/products/update/$id", array_map(json_encode(...), $language + array_diff_key($lists, $common) + ['images' => $pictures]) + $common + ['thumbnail' => 'card.webp']),
            'v2' => $this->withToken(WholeShop::SHOP_TOKEN)->putJson("/api/v2/seller/products/update/$id", $language + $common + $lists + ['images' => array_column($pictures, 'image_name'), 'thumbnail' => 'card.webp', 'purchase_price' => 5]),
        };
    }

    /** @param array<string, mixed> $fields */
    private function add(string $door, array $fields): object
    {
        $last = (int) DB::table('products')->max('id');
        $common = $fields + ['product_type' => 'physical', 'unit' => 'pc', 'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude', 'discount' => 0, 'discount_type' => 'flat', 'minimum_order_qty' => 1, 'shipping_cost' => 0, 'category_id' => 1, 'brand_id' => 1, 'unit_price' => 100, 'current_stock' => 5, 'code' => 'NEWCODE' . $last];
        $language = ['name' => ['New lamp'], 'description' => ['A new lamp'], 'lang' => ['en']];
        $lists = ['colors' => [], 'tags' => [], 'choice' => [], 'choice_no' => [], 'choice_attributes' => [], 'color_image' => []];
        $pictures = [['image_name' => 'new.webp', 'storage' => 'public']];

        $answer = match ($door) {
            'panel' => $this->asSeller()->post('/vendor/products/add', $language + $common + ['existing_thumbnail' => 'new.webp', 'existing_images' => ['new.webp']]),
            'v3' => $this->withToken(WholeShop::SHOP_TOKEN)->postJson('/api/v3/seller/products/add', array_map(json_encode(...), $language + array_diff_key($lists, $common) + ['images' => $pictures]) + $common + ['thumbnail' => 'new.webp']),
            'v2' => $this->withToken(WholeShop::SHOP_TOKEN)->postJson('/api/v2/seller/products/add', $language + $common + $lists + ['images' => ['new.webp'], 'thumbnail' => 'new.webp', 'purchase_price' => 5]),
            'the sheet' => $this->asSeller()->post('/vendor/products/bulk-import', ['products_file' => $this->sheetOf($common)]),
        };
        $answer->assertSessionHasNoErrors();
        $added = DB::table('products')->where('id', '>', $last)->get();
        $this->assertCount(1, $added, $door . ' answered: ' . substr((string) $answer->getContent(), 0, 400) . json_encode(session()->all()));

        return $added->first();
    }

    private function asSeller(): static
    {
        return $this->actingAs(Seller::query()->findOrFail(WholeShop::SHOP_ID), 'seller');
    }

    /** @param array<string, mixed> $of */
    private function sheetOf(array $of): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet') . '.xlsx';
        (new FastExcel(collect([[
            'name' => 'New lamp', 'category_id' => $of['category_id'], 'sub_category_id' => $of['sub_category_id'] ?? '', 'sub_sub_category_id' => '', 'brand_id' => 1, 'unit' => 'pc', 'minimum_order_qty' => 1, 'status' => 1,
            'refundable' => 0, 'youtube_video_url' => '', 'unit_price' => 10, 'tax_ids' => '999', 'discount' => 0, 'discount_type' => 'flat', 'current_stock' => 5, 'details' => 'A new lamp', 'thumbnail' => 'product/thumbnail/new.webp',
        ]])))->export($path);
        $this->beforeApplicationDestroyed(static fn () => is_file($path) && unlink($path));

        return new UploadedFile(path: $path, originalName: 'products.xlsx', test: true);
    }
}
