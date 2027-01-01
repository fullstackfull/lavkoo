<?php

namespace App\Services\Payments\Panel\Data;

/** One thing that is different between two versions of the settings. `field` is null where a whole row came or went; `from` and `to` are then the rows. */
final readonly class SettingChange
{
    public const ADDED = 'added';
    public const REMOVED = 'removed';
    public const CHANGED = 'changed';

    /** @param list<string>|null $markets the markets it is felt in; null for every market of the shop */
    public function __construct(
        public string $kind,
        public string $section,
        public string $key,
        public ?string $field,
        public mixed $from,
        public mixed $to,
        public ?string $gateway,
        public ?array $markets,
        public string $permission,
    ) {
    }

    public function path(): string
    {
        return implode(' ', array_filter([$this->section, $this->key, $this->field]));
    }
}
