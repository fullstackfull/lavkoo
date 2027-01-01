<?php

namespace App\Services\Payments\Panel\Data;

use DateTimeInterface;

/** One version of the settings. `content` is null in a list of versions. */
final readonly class PublishedSettings
{
    public function __construct(
        public int $version,
        public ?SettingsContent $content,
        public ?DateTimeInterface $publishedAt = null,
        public ?int $adminId = null,
        public ?string $adminName = null,
        public ?string $words = null,
    ) {
    }
}
