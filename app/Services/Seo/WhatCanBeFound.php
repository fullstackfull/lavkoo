<?php

namespace App\Services\Seo;

use App\Models\Brand;
use App\Models\BusinessPage;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Support\Collection;

/**
 * The kinds of page that can have words of their own for the search, and what one of them is called, so that nobody has to know its number.
 * What an employee may not see is not named here either: the models are read with the scopes the screen was opened under.
 */
class WhatCanBeFound
{
    /** The kind, as the address of the screen names it, with its model and the column its name stands in. */
    private const KINDS = [
        'product' => [Product::class, 'name'],
        'category' => [Category::class, 'name'],
        'brand' => [Brand::class, 'name'],
        'vendor' => [Shop::class, 'name'],
        'page' => [BusinessPage::class, 'title'],
    ];

    private const MOST = 12;

    /** @return array<string, class-string> */
    public static function models(): array
    {
        return array_map(static fn (array $kind): string => $kind[0], self::KINDS);
    }

    /** The kind a kept row speaks of; rows were written with the name of the model and with the bare kind. */
    public static function kindOf(string $seoableType): ?string
    {
        return isset(self::KINDS[$seoableType]) ? $seoableType : (array_search($seoableType, self::models(), true) ?: null);
    }

    public static function nameOf(?string $kind, int $id): ?string
    {
        if (!isset(self::KINDS[$kind]) || $id < 1) {
            return null;
        }
        [$model, $column] = self::KINDS[$kind];

        $name = $model::query()->find($id)?->{$column};

        return $name === null ? null : nameForItsReaders($name);
    }

    /** Those of one kind whose name has the words in it, the newest first; all of them when there are no words. @return Collection<int, string> names by id */
    public static function called(string $kind, string $words = ''): Collection
    {
        [$model, $column] = self::KINDS[$kind];

        return $model::query()
            ->when($words !== '', fn ($query) => $query->where($column, 'like', '%' . addcslashes($words, '%_\\') . '%'))
            ->latest('id')->limit(self::MOST)->get()->pluck($column, 'id')->map(nameForItsReaders(...));
    }
}
