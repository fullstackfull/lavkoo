<?php

namespace Modules\Blog\app\Services;

use App\Services\Panel\OrderOfAList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Blog\app\Models\Blog;

/**
 * The magazine of the shop as its editor asks for it: what readers see now, what was taken off the page, and what is still being written. An article that readers see
 * may have a draft beside it at the same time, so it is counted in both.
 */
final class WhatIsInTheMagazine
{
    public const SHOWN = 'shown';

    public const HIDDEN = 'hidden';

    public const DRAFTS = 'drafts';

    public const ALL = [self::SHOWN, self::HIDDEN, self::DRAFTS];

    public static function narrow(Builder $articles, ?string $state): Builder
    {
        return match ($state) {
            self::SHOWN => $articles->where('is_published', 1)->where('status', 1),
            self::HIDDEN => $articles->where('is_published', 1)->where('status', 0),
            self::DRAFTS => $articles->where('is_draft', 1),
            default => $articles,
        };
    }

    /** What a person types is looked for in the title in every language, in the draft that is not out yet, in the writer and in the category. */
    public static function search(Builder $articles, ?string $words): Builder
    {
        if (blank($words)) {
            return $articles;
        }

        return $articles->where(function (Builder $either) use ($words) {
            $either->where('title', 'like', "%{$words}%")
                ->orWhere('writer', 'like', "%{$words}%")
                ->orWhereHas('translations', fn (Builder $told) => $told->where('key', 'title')->where('value', 'like', "%{$words}%"))
                ->orWhereHas('category', fn (Builder $category) => $category->where(fn (Builder $called) => $called->where('name', 'like', "%{$words}%")
                    ->orWhereHas('translations', fn (Builder $told) => $told->where('key', 'name')->where('value', 'like', "%{$words}%"))));
        });
    }

    /** @return array{shown: int, hidden: int, drafts: int, all: int, reads: int, most: int} */
    public static function count(): array
    {
        $row = Blog::query()->withoutGlobalScopes()->toBase()->selectRaw(
            'SUM(CASE WHEN is_published = 1 AND status = 1 THEN 1 ELSE 0 END) AS shown_now, '
            . 'SUM(CASE WHEN is_published = 1 AND status = 0 THEN 1 ELSE 0 END) AS taken_off, '
            . 'SUM(CASE WHEN is_draft = 1 THEN 1 ELSE 0 END) AS being_written, '
            . 'COUNT(*) AS everything, SUM(click_count) AS all_reads, MAX(click_count) AS most_reads',
        )->first();

        return [
            self::SHOWN => (int) $row->shown_now,
            self::HIDDEN => (int) $row->taken_off,
            self::DRAFTS => (int) $row->being_written,
            'all' => (int) $row->everything,
            'reads' => (int) $row->all_reads,
            'most' => (int) $row->most_reads,
        ];
    }

    public static function newest(): ?Blog
    {
        return self::narrow(articles: Blog::query()->with('category'), state: self::SHOWN)->orderByDesc('publish_date')->orderByDesc('id')->first();
    }

    public static function order(Request $request): OrderOfAList
    {
        return OrderOfAList::asked(request: $request, columns: [
            'date' => ['publish_date', OrderOfAList::DAYS],
            'reads' => ['click_count', OrderOfAList::FIGURES],
            'title' => ['title', OrderOfAList::NAMES],
        ], byItself: '-date');
    }
}
