<?php

namespace App\Services\Seo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** What the search engines may do with a page of the shop: read from what a form of the panel or the seller app sent, written as the tables keep it. */
class RulesForSearchEngines
{
    public const HIDDEN = 'noindex';

    /** The rules kept by a word: the field each is sent in, and its word. */
    private const KEPT_BY_A_WORD = [
        'no_follow' => ['meta_no_follow', 'nofollow'],
        'no_image_index' => ['meta_no_image_index', 'noimageindex'],
        'no_archive' => ['meta_no_archive', 'noarchive'],
    ];

    /** A rule nobody asked for on a page that is hidden: "no" to every reader, and not empty {@see \App\Traits\IsHiddenOnlyByAChoice}. */
    private const LEFT_OPEN = '0';

    /** The sizes the form offers for a picture, where the search engines call them by another name. */
    private const SIZES = ['medium' => 'standard', 'small' => 'standard'];

    /** The rules kept as they are sent. */
    private const KEPT_AS_SENT = [
        'no_snippet' => 'meta_no_snippet',
        'max_snippet' => 'meta_max_snippet',
        'max_snippet_value' => 'meta_max_snippet_value',
        'max_video_preview' => 'meta_max_video_preview',
        'max_video_preview_value' => 'meta_max_video_preview_value',
        'max_image_preview' => 'meta_max_image_preview',
        'max_image_preview_value' => 'meta_max_image_preview_value',
    ];

    /**
     * The columns a save writes.
     *
     * The word "noindex" and a nought hide the page, whichever version of the seller app sent them; everything else shows it. Most forms (a brand, a
     * sub category, a deal) do not ask at all: a new page of theirs is shown, and one that is kept already stays as it is.
     *
     * @return array<string, string|int>
     */
    public static function sentIn(Request $request, ?Model $kept = null): array
    {
        if ($kept !== null && !$request->has('meta_index')) {
            return [];
        }

        $isHidden = in_array(self::word($request, 'meta_index'), [self::HIDDEN, '0'], true);

        return ['index' => $isHidden ? self::HIDDEN : '']
            + array_map(static fn (array $rule): string => self::isAsked($request, $rule[0]) ? $rule[1] : ($isHidden ? self::LEFT_OPEN : ''), self::KEPT_BY_A_WORD)
            + array_map(static fn (string $field): string|int => self::word($request, $field) ?: 0, self::KEPT_AS_SENT);
    }

    /** What the head of a page says to every search engine, in one line: a rule that asks for a number or a size and has none is left out. */
    public static function saidBy(Model $row): string
    {
        return implode(', ', array_filter([
            $row->index === self::HIDDEN ? 'noindex' : 'index',
            $row->no_follow ? 'nofollow' : 'follow',
            $row->no_image_index ? 'noimageindex' : '',
            $row->no_archive ? 'noarchive' : '',
            $row->no_snippet ? 'nosnippet' : '',
            $row->max_snippet && $row->max_snippet_value ? 'max-snippet:' . $row->max_snippet_value : '',
            $row->max_video_preview && $row->max_video_preview_value ? 'max-video-preview:' . $row->max_video_preview_value : '',
            $row->max_image_preview && $row->max_image_preview_value ? 'max-image-preview:' . (self::SIZES[$row->max_image_preview_value] ?? $row->max_image_preview_value) : '',
        ]));
    }

    /** The apps send "follow" and a nought where a rule is not asked for. */
    private static function isAsked(Request $request, string $field): bool
    {
        return !in_array(self::word($request, $field), ['', '0', 'follow'], true);
    }

    private static function word(Request $request, string $field): string
    {
        $sent = $request->input($field);

        return is_scalar($sent) ? (string) $sent : '';
    }
}
