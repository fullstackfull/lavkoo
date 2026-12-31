<?php

namespace App\Services\Catalog;

use App\Models\Color;

/** The names of the shop's colours, read once for all the products of an answer. */
final class NamesOfTheColours
{
    /** @var array<string, array{code: string, name: string}>|null */
    private ?array $colours = null;

    /**
     * @param  iterable<mixed>  $codes
     * @return array<string, string>  the name by the code, in the order of the shop's own list
     */
    public function of(iterable $codes): array
    {
        $asked = [];
        foreach ($codes as $code) {
            $asked[strtolower((string) $code)] = true;
        }
        if ($asked === []) {
            return [];
        }

        $this->colours ??= Color::orderBy('id')->get(['code', 'name'])
            ->mapWithKeys(static fn (Color $colour): array => [strtolower((string) $colour->code) => ['code' => (string) $colour->code, 'name' => (string) $colour->name]])->all();

        return array_column(array_intersect_key($this->colours, $asked), 'name', 'code');
    }
}
