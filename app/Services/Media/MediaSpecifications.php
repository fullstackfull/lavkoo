<?php

namespace App\Services\Media;

use InvalidArgumentException;

/** Reads config/media-specifications.php. The weight a door takes is worked out here, so what is written beside a field is what the server does. */
class MediaSpecifications
{
    /** @var array<string, MediaSpecification> */
    private array $read = [];

    public function for(string $purpose): MediaSpecification
    {
        $entry = config('media-specifications.' . $purpose);
        if (!is_array($entry)) {
            throw new InvalidArgumentException(message: "No media specification is written for \"{$purpose}\".");
        }

        return $this->read[$purpose] ??= MediaSpecification::fromEntry(key: $purpose, entry: $entry, largest: $this->largest(of: $entry['largest'] ?? 'server'));
    }

    /** @return array<string, MediaSpecification> */
    public function all(): array
    {
        $purposes = array_keys(config('media-specifications'));

        return array_combine($purposes, array_map($this->for(...), $purposes));
    }

    /** The specification of a banner by the place it was given in Banner Setup. */
    public function forBannerType(?string $type): MediaSpecification
    {
        return $this->for(purpose: match ($type) {
            'Main Banner' => 'main_banner',
            'Main Section Banner', 'Home Promo Banner', 'Category Section Banner' => 'section_banner',
            'Footer Banner' => 'footer_banner',
            'Popup Banner' => 'popup_banner',
            'Category Banner', 'Brand Banner' => 'page_top_banner',
            default => 'free_banner',
        });
    }

    private function largest(int|string $of): int
    {
        $server = checkServerUploadMaxFileSizeInMB(maxLimit: 1024);

        return match (true) {
            is_int($of) => min($of, $server),
            $of === 'picture' => getFileUploadMaxSize(type: 'image', unit: 'kb'),
            $of === 'file' => getFileUploadMaxSize(type: 'file', unit: 'kb'),
            default => $server,
        };
    }
}
