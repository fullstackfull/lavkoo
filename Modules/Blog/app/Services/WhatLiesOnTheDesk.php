<?php

namespace Modules\Blog\app\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Models\BlogCategory;

/**
 * The sheet a writer finds on the desk: a blank one, the article as readers have it, or the draft beside it. The columns of an article hold its English words, every other
 * language stands in the translations, once for readers and once for the draft.
 */
final class WhatLiesOnTheDesk
{
    /**
     * @param iterable<string> $languages
     * @return array{words: array<string, array{title: string, description: string}>, category: ?int, writer: ?string, date: string, cover: ?string, isShown: bool, isDraft: bool, saved: ?Carbon}
     */
    public static function of(?Blog $blog, iterable $languages, bool $asDraft = false): array
    {
        $draft = $asDraft ? (array) $blog?->draft() : [];

        return [
            'words' => self::words(blog: $blog, draft: $draft, languages: $languages, asDraft: $asDraft),
            'category' => (int) ($draft['category_id'] ?? $blog?->category_id) ?: null,
            'writer' => $draft['writer'] ?? $blog?->writer,
            'date' => Carbon::parse($draft['publish_date'] ?? $blog?->publish_date ?? now())->format('Y-m-d'),
            'cover' => $blog ? self::cover(blog: $blog, asDraft: $asDraft) : null,
            'isShown' => (bool) ($blog?->is_published && $blog->status),
            'isDraft' => (bool) $blog?->is_draft,
            'saved' => $blog?->updated_at,
        ];
    }

    /** @return Collection<int, string> every category, by the name the shop calls it in its first language */
    public static function categories(): Collection
    {
        $language = getDefaultLanguage();

        return BlogCategory::withoutGlobalScopes()->with('translations')->orderByDesc('updated_at')->get()
            ->mapWithKeys(fn(BlogCategory $category) => [$category->id => self::nameOf(category: $category, language: $language)]);
    }

    private static function nameOf(BlogCategory $category, string $language): string
    {
        $translated = $language === 'en' ? null : $category->translations->where('key', 'name')->firstWhere('locale', $language)?->value;

        return (string) ($translated ?: $category->name);
    }

    private static function words(?Blog $blog, array $draft, iterable $languages, bool $asDraft): array
    {
        $words = [];
        foreach ($languages as $language) {
            foreach (['title', 'description'] as $part) {
                $words[$language][$part] = (string) match (true) {
                    !$blog => '',
                    $language === 'en' => $draft[$part] ?? $blog->$part,
                    default => self::translated(blog: $blog, language: $language, part: $part, asDraft: $asDraft),
                };
            }
        }

        return $words;
    }

    /** A draft that says nothing in a language yet begins with the words readers have. */
    private static function translated(Blog $blog, string $language, string $part, bool $asDraft): ?string
    {
        $written = $blog->translations->where('locale', $language)->where('key', $part);

        return ($asDraft ? $written->firstWhere('is_draft', 1)?->value : null) ?? $written->firstWhere('is_draft', 0)?->value;
    }

    /** Nothing, if no picture was laid down yet or its file is gone: the sheet then asks for one. */
    private static function cover(Blog $blog, bool $asDraft): ?string
    {
        $isOnTheDraft = !$blog->is_published || ($asDraft && filled($blog->draft_image));
        $picture = (array) ($isOnTheDraft ? $blog->draft_thumbnail_full_url : $blog->thumbnail_full_url);

        return ($picture['status'] ?? null) === 200 ? $picture['path'] : null;
    }
}
