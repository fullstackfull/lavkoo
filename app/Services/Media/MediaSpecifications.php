<?php

namespace App\Services\Media;

use InvalidArgumentException;

/** Reads config/media-specifications.php. The weight a door takes is worked out here, so what is written beside a field is what the server does. */
class MediaSpecifications
{
    /** What the customer app and the seller app upload through a door whose rule is the same as the website's. */
    public const FOR_THE_APPS = [
        'person', 'review_photo', 'refund_photo', 'chat_media', 'chat_file', 'product', 'product_color', 'social_sharing', 'vendor_avatar', 'vendor_cover',
        'identity_photo', 'brand_document', 'vendor_document', 'digital_product', 'digital_preview',
    ];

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

    /** The kilobytes the server itself lets through in one file, whatever a field allows: the lower of the two limits of PHP. */
    public static function serverTakes(): int
    {
        $limits = array_filter(array_map(static fn (string $name): int => ini_parse_quantity((string) ini_get($name)), ['upload_max_filesize', 'post_max_size']));

        return $limits === [] ? PHP_INT_MAX : intdiv(min($limits), 1024);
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
