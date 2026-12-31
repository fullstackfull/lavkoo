<?php

namespace App\Services\CustomerMessages\Kinds;

use App\Models\CustomerMessage;
use App\Models\Product;

/** What the messages about one product share. */
trait SaysSomethingOfAProduct
{
    private function productOf(CustomerMessage $message): ?Product
    {
        return Product::query()->active()->find($message->product_id);
    }

    public function page(CustomerMessage $message): ?string
    {
        $slug = Product::query()->whereKey($message->product_id)->value('slug');

        return $slug === null ? route('home') : route('product', $slug);
    }

    private function pictureOf(Product $product): string
    {
        return (string) getStorageImages(path: $product->thumbnail_full_url, type: 'product');
    }

    /** @return array<string, string> what opens the product in every app there is, whatever this message is called */
    private function opensTheProduct(Product $product, string $status): array
    {
        return ['type' => 'product_restock_update', 'product_id' => (string) $product->id, 'slug' => (string) $product->slug, 'status' => $status, 'opens' => 'product'];
    }
}
