<?php

namespace Modules\AI\app\Services;

use App\Services\Fulfillment\Support\HtmlSanitizer;

/**
 * An answer of the provider as it may be shown and put into a form. What it writes is shaped by words other people typed, so it is cleaned like them.
 *
 * A description keeps the few tags its template asks for. Everything else is words: a title, or the values of a form.
 */
final class AnswerCleaner
{
    private const WRITTEN_AS_HTML = ['product_description', 'blog_description', 'auction_description'];

    private const TAGS_OF_A_DESCRIPTION = '<p><br><b><strong><i><em><u><h1><h2><h3><h4><ul><ol><li><span><div><blockquote><table><thead><tbody><tr><th><td>';

    public function clean(string $section, string $answer): string
    {
        $answer = WordsForTheProvider::withoutMarks($answer);

        if (in_array($section, self::WRITTEN_AS_HTML, true)) {
            $html = preg_replace('/^\s*```[a-z]*\s*|\s*```\s*$/i', '', $answer);

            return strip_tags(HtmlSanitizer::clean($html), self::TAGS_OF_A_DESCRIPTION);
        }

        $values = json_decode($answer, true);

        return is_array($values)
            ? json_encode($this->wordsOnly($values), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)
            : $this->wordsOnly($answer);
    }

    private function wordsOnly(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->wordsOnly(...), $value);
        }
        if (!is_string($value)) {
            return $value;
        }

        // A tag begins with a letter, so "under <10 kg" is left as it was written.
        do {
            $before = $value;
            $value = preg_replace('~</?[a-z!][^>]*>~i', '', $value) ?? '';
        } while ($value !== $before);

        return $value;
    }
}
