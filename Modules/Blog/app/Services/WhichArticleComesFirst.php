<?php

namespace Modules\Blog\app\Services;

use Illuminate\Support\Collection;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Models\BlogCategory;

/**
 * The first page of the blog in every order it can be given, so that whoever chooses one sees what it does before a reader does. The shop puts its list in order by
 * itself ({@see \Modules\Blog\app\Traits\BlogTrait::getPriorityWiseBlogQuery()} and its neighbour for the categories); the same readings stand here side by side, and `house` is the order it has while nobody chose one.
 */
final class WhichArticleComesFirst
{
    /** As many as the first page of the blog holds. */
    public const ON_THE_FIRST_PAGE = 7;

    private const LETTERS = SORT_NATURAL | SORT_FLAG_CASE;

    /** @return array{first: Collection<int, array{thing: Blog, name: string, places: array<string, int>}>, all: int} */
    public static function articles(): array
    {
        $articles = WhatIsInTheMagazine::narrow(articles: Blog::query()->with(['category', 'translations']), state: WhatIsInTheMagazine::SHOWN)
            ->orderBy('id')->get(['id', 'title', 'category_id', 'click_count', 'publish_date', 'created_at']);

        return self::inEveryOrder(things: $articles, called: 'title');
    }

    /** @return array{first: Collection<int, array{thing: BlogCategory, name: string, places: array<string, int>}>, all: int} */
    public static function categories(): array
    {
        $categories = BlogCategory::active()->with('translations')->orderByDesc('click_count')->orderByDesc('id')->get();

        return self::inEveryOrder(things: $categories, called: 'name');
    }

    private static function inEveryOrder(Collection $things, string $called): array
    {
        $names = $things->mapWithKeys(fn(Blog|BlogCategory $thing): array => [$thing->id => self::nameOf(thing: $thing, called: $called)]);
        // Two that are equal stand as they were written, as they do in the shop once an order of one's own is chosen.
        $asWritten = $things->sortBy('id');
        $orders = [
            'house' => $things,
            'most_clicked' => $asWritten->sortByDesc('click_count'),
            'a_to_z' => $asWritten->sortBy(fn($thing): string => $names[$thing->id], self::LETTERS),
            'z_to_a' => $asWritten->sortByDesc(fn($thing): string => $names[$thing->id], self::LETTERS),
        ];
        $places = array_map(fn(Collection $order): array => $order->pluck('id')->flip()->map(fn(int $at): int => $at + 1)->all(), $orders);

        return [
            'first' => $things
                ->map(fn($thing): array => ['thing' => $thing, 'name' => $names[$thing->id], 'places' => array_map(fn(array $order): int => $order[$thing->id], $places)])
                ->filter(fn(array $line): bool => min($line['places']) <= self::ON_THE_FIRST_PAGE)
                ->values(),
            'all' => $things->count(),
        ];
    }

    /** The name a reader finds, by which the shop also sorts: the one in the language of the shop, else the first one written. */
    private static function nameOf(Blog|BlogCategory $thing, string $called): string
    {
        $told = $thing->translations->where('key', $called)->where('locale', getDefaultLanguage())->where('is_draft', 0)->first()?->value;

        return (string) ($told ?? $thing->$called);
    }
}
