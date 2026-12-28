<?php

namespace App\Services\Catalogue;

use App\Models\Brand;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** The brands of the shop under the first letter of the name they are read by, so that a wall of plates has a rail to go along. */
class BrandLetters
{
    /** What does not begin with a letter stands under this one. */
    public const OTHER = '#';

    /** @return Collection<string, list<int>> the letters that hold a brand, in the order of the alphabet, each with its brands */
    public function all(): Collection
    {
        return Brand::active()->get()
            ->groupBy(fn (Brand $brand): string => $this->of(name: (string) $brand->name))
            ->map(static fn (Collection $brands): array => $brands->pluck('id')->all())
            ->sortKeysUsing(static fn (string|int $one, string|int $other): int => [$one === self::OTHER, (string) $one] <=> [$other === self::OTHER, (string) $other]);
    }

    /** A name is written in the language it is read in, so the brands are put in order after they were read. */
    public function inOrder(Collection $brands, bool $backwards = false): Collection
    {
        return $brands->sortBy(callback: fn (Brand $brand): string => $this->plain(name: (string) $brand->name), options: SORT_NATURAL, descending: $backwards);
    }

    public function of(string $name): string
    {
        $first = mb_strtoupper(mb_substr($this->plain(name: $name), 0, 1));

        return preg_match('/^\p{L}$/u', $first) ? $first : self::OTHER;
    }

    /** The name without what does not change its place in the alphabet: capitals, accents, the marks on an alif. */
    private function plain(string $name): string
    {
        $name = strtr(mb_strtolower(trim($name)), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا']);

        return preg_match('/\p{Arabic}/u', $name) ? $name : (Str::ascii($name) ?: $name);
    }
}
