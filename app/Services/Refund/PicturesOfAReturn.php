<?php

namespace App\Services\Refund;

use App\Utils\ImageManager;
use Illuminate\Http\UploadedFile;

/** The photographs that come with a return and with what is said about it, kept beside each other. */
final class PicturesOfAReturn
{
    /**
     * @param array<array-key, UploadedFile> $images
     * @return list<array{image_name: string, storage: string}>
     */
    public static function keep(array $images): array
    {
        return array_map(static fn (UploadedFile $image): array => [
            'image_name' => ImageManager::upload('refund/', 'webp', $image),
            'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
        ], array_values($images));
    }
}
