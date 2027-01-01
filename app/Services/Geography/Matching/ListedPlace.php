<?php

namespace App\Services\Geography\Matching;

use App\Services\Fulfillment\ProviderCityListStore;

/** One row a carrier's adapter handed over, made fit to be kept. The id, the parent and the fields stay word for word as they were sent. */
final readonly class ListedPlace
{
    private const LONGEST_REF = 191;

    /**
     * @param array<string, string> $names by language
     * @param array<string, string>|null $fields
     * @param string|null $parentAr the name of the parent, where the carrier writes it beside the place
     */
    private function __construct(
        public string $level,
        public ?string $id,
        public ?string $parent,
        public ?string $nameAr,
        public ?string $nameEn,
        public array $names,
        public ?array $fields,
        public bool $isSelectable,
        public ?string $coverage,
        public ?int $ourPlaceId,
        public ?string $release,
        public ?bool $isSelected,
        public ?string $parentAr = null,
        public ?string $parentEn = null,
        public ?string $prefix = null,
    ) {
    }

    /** Null for a row that names nothing. @param array<string, mixed> $row */
    public static function of(array $row, string $level): ?self
    {
        $level = self::text($row['level'] ?? null) ?? $level;
        $id = self::text($row['id'] ?? null);
        $names = array_filter(array_map(self::text(...), (array) ($row['names'] ?? [])));
        $name = self::text($row['name'] ?? null);
        $arabic = $names['ar'] ?? ($name !== null && PlaceNames::isArabic($name) ? $name : null);
        $english = $names['en'] ?? ($name !== null && !PlaceNames::isArabic($name) ? $name : null);
        if ($arabic === null && $english === null) {
            $english = array_values($names)[0] ?? null;
        }

        if (($arabic === null && $english === null) || strlen((string) $id) > self::LONGEST_REF) {
            return null;
        }

        $fields = array_filter((array) ($row['fields'] ?? []), is_scalar(...));
        $ours = $row['our_place_id'] ?? null;
        $parentNames = array_filter(array_map(self::text(...), (array) ($row['parent_names'] ?? [])));

        return new self(
            level: $level,
            id: $id,
            parent: self::text($row['parent'] ?? null),
            nameAr: self::short($arabic),
            nameEn: self::short($english),
            names: $names,
            fields: $fields === [] ? null : array_map(strval(...), $fields),
            isSelectable: (bool) ($row['selectable'] ?? true),
            coverage: match ($row['coverage'] ?? null) {
                true, 'served' => 'served',
                false, 'not_served' => 'not_served',
                default => null,
            },
            ourPlaceId: is_numeric($ours) && (int) $ours > 0 ? (int) $ours : null,
            release: self::text($row['release'] ?? null),
            isSelected: isset($row['selected']) ? (bool) $row['selected'] : null,
            parentAr: self::short($parentNames['ar'] ?? null),
            parentEn: self::short($parentNames['en'] ?? null),
            prefix: self::text($row['prefix'] ?? null),
        );
    }

    /** What the place is known by inside its own list, where two levels may count from 1 and a carrier may give no id at all. It is never sent. */
    public function key(): string
    {
        return $this->id !== null
            ? self::keyOf($this->level, $this->id)
            : self::hashed([$this->level, 'named', $this->parent, PlaceNames::exact($this->nameAr), PlaceNames::exact($this->nameEn), $this->fields]);
    }

    public static function keyOf(string $level, string $id): string
    {
        return self::hashed([$level, 'numbered', $id]);
    }

    /** What the place says of itself: two rows of one id that differ in it are not one place read twice. */
    public function says(): string
    {
        return self::hashed([$this->nameAr, $this->nameEn, $this->parent, $this->fields]);
    }

    /** @return array<string, mixed> */
    public function kept(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed> $kept */
    public static function opened(array $kept): self
    {
        return new self(...$kept);
    }

    /** @param list<mixed> $parts */
    private static function hashed(array $parts): string
    {
        return substr(hash('sha256', (string) json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)), 0, ProviderCityListStore::MAX_ID_LENGTH);
    }

    private static function text(mixed $value): ?string
    {
        $text = is_scalar($value) && !is_bool($value) ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }

    private static function short(?string $name): ?string
    {
        return $name === null ? null : mb_substr($name, 0, ProviderCityListStore::MAX_NAME_LENGTH);
    }
}
