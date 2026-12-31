<?php

namespace App\Services\Seo;

use App\Models\SocialMedia;
use App\Services\Storefront\MarketSupportTelephone;

/**
 * The structured data of the pages of the shop, as the lines a page prints. Each says only what the page itself shows: a search engine sets a shop back for
 * telling a machine what it does not tell a reader, so the telephone and the address a seller gave the shop are not told here.
 */
final class WhatAPageTellsAMachine
{
    /** What a search engine puts its reader's words in the place of. */
    private const WORDS_LOOKED_FOR = '{search_term_string}';

    public function __construct(
        private readonly StructuredDataBuilder  $schema,
        private readonly SeoTagRenderer         $tags,
        private readonly MarketSupportTelephone $telephone,
    ) {
    }

    /** @param array<string, mixed> $shop the settings of the website every page is given */
    public function ofTheHome(array $shop): string
    {
        $home = route('home');
        $name = $shop['company_name'] ?? null;

        return $this->tags->renderJsonLd($this->schema->organization([
            'name' => $name,
            'url' => $home,
            'logo' => $shop['web_logo']['path'] ?? null,
            'description' => $shop['meta_description'] ?? null,
            'phone' => $this->telephone->shown(),
            'social_links' => collect($shop['social_media'] ?? [])->map(static fn (SocialMedia $account): ?string => $account->link)->all(),
        ])) . $this->tags->renderJsonLd($this->schema->website([
            'name' => $name,
            'url' => $home,
            'search_url' => route('products', ['data_from' => 'search', 'page' => 1]) . '&name=' . self::WORDS_LOOKED_FOR,
        ]));
    }

    /** @param array<string, mixed> $shop what the page of a shop knows of it */
    public function ofAShop(array $shop): string
    {
        return $this->tags->renderJsonLd($this->schema->store([
            'name' => $shop['name'],
            'url' => route('vendor-shop', ['slug' => $shop['slug']]),
            'image' => $shop['image_full_url']['path'] ?? null,
            'rating' => $shop['average_rating'],
            'review_count' => $shop['total_review'],
        ]));
    }

    /** @param list<array<string, mixed>> $places the places a page names, each with what stands there of it */
    public function ofThePlaces(array $places): string
    {
        return implode('', array_map(fn (array $place): string => $this->tags->renderJsonLd($this->schema->store([
            'name' => $place['title'],
            'address' => $place['address'] ?? null,
            'phone' => $place['phone'] ?? null,
        ])), array_values($places)));
    }

    /** @param array<string, string|null> $way the way back as the page draws it: words => address */
    public function ofTheWayBack(array $way): string
    {
        return $this->tags->renderJsonLd($this->schema->breadcrumbs(
            array_map(static fn (string|int $words, ?string $address): array => ['name' => (string) $words, 'url' => $address], array_keys($way), $way),
        ));
    }
}
