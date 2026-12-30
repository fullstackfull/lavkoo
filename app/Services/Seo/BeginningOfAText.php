<?php

namespace App\Services\Seo;

use Illuminate\Support\Str;

/** The beginning of a longer text as a search engine, a shared link and the foot of the page show it: its words without their markup, up to where a word ends. */
final class BeginningOfAText
{
    /** What a search engine shows of a description. */
    private const LETTERS = 160;

    private const NOT_FOR_READERS = '#<(style|script)\b.*?</\1\s*>#is';

    private const BEGINS_OR_ENDS_A_LINE = '#</?(?:p|div|br|hr|li|ul|ol|dl|dt|dd|h[1-6]|table|tr|td|th|blockquote|section|article|figure|figcaption)\b[^>]*>#i';

    /** The marks that would stand before the three dots; the first two are the comma and the semicolon of Arabic. */
    private const MARKS_AT_THE_END = '/[\x{060C}\x{061B}\s.,:;…-]+$/u';

    public static function inPlainWords(?string $written): string
    {
        $apart = (string) preg_replace([self::NOT_FOR_READERS, self::BEGINS_OR_ENDS_A_LINE], ' ', (string) $written);
        $words = (string) Str::squish(html_entity_decode(strip_tags($apart), ENT_QUOTES | ENT_HTML5));

        if (mb_strlen($words) <= self::LETTERS) {
            return $words;
        }

        // A single word longer than that, an address for instance, has no better place to end.
        $beginning = preg_match('/^.{1,' . self::LETTERS . '}(?= )/u', $words, $whole) ? $whole[0] : mb_substr($words, 0, self::LETTERS);

        return preg_replace(self::MARKS_AT_THE_END, '', $beginning) . '…';
    }
}
