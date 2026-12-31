<?php

namespace App\Services\Catalog\Sheets;

use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Support\Facades\Storage;

/** The pictures a line names. They were put into the shop's own folders before: a line only says which of them belong to the product. */
final class PicturesOfASheet
{
    private const FOLDERS = ['thumbnail' => 'product/thumbnail/', 'images' => 'product/'];

    public static function disk(): string
    {
        return config('filesystems.disks.default') ?? 'public';
    }

    /** @return list<string> */
    public function namesOf(Product $product): array
    {
        $images = json_decode((string) $product->getRawOriginal('images'), true);

        return array_values(array_filter(array_map(
            static fn (mixed $image): string => (string) (is_array($image) ? ($image['image_name'] ?? '') : $image),
            is_array($images) ? $images : [],
        ), static fn (string $name): bool => $name !== ''));
    }

    /** @return list<string>|null the names of the cell, or null when one of them is no picture of the shop */
    public function namedIn(string $column, string $cell): ?array
    {
        $names = array_map(static fn (string $one): string => ProductService::importedFileName(cell: $one), array_filter(array_map(trim(...), explode(',', $cell)), static fn (string $one): bool => $one !== ''));
        foreach ($names as $name) {
            if ($name !== 'def.png' && !Storage::disk(self::disk())->exists(self::FOLDERS[$column] . $name)) {
                return null;
            }
        }

        return array_values(array_unique($names));
    }

    /** @param list<string> $names */
    public static function asStored(array $names): string
    {
        return json_encode(array_map(static fn (string $name): array => ['image_name' => $name, 'storage' => self::disk()], $names));
    }
}
