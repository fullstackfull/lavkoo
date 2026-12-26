<?php

namespace App\Services\Theme\Experience;

/** What the field to search in shows while it is empty, one phrase after the other, as the merchant wrote them. */
final class SearchExamples
{
    /**
     * @param  array<string, mixed>  $experience  a resolved look
     * @return array<int, string> nothing where nothing was written: the field then says what it always said
     */
    public static function of(array $experience, string $locale): array
    {
        $written = $experience['search'] ?? [];
        $lines = ($locale === 'en' ? ($written['examples_en'] ?? '') : '') ?: ($written['examples'] ?? '');

        return $lines === '' ? [] : explode("\n", $lines);
    }
}
