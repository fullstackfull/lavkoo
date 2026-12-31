<?php

namespace App\Services\Seo;

/** What the page of a department or a brand says of itself in a search, where nobody wrote a sentence for it: the words over its picture, else what stands in it. */
final class WordsOfADepartment
{
    /**
     * @param array<string, mixed> $departments the head of a department ({@see \App\Services\CategoryPageService::getPageHeader()})
     * @param array<string, mixed> $brand the head of a brand ({@see \App\Services\BrandPageService::getPageHeader()})
     */
    public function said(array $departments, array $brand): string
    {
        [$shown, $head, $holds] = !empty($brand['brand'])
            ? [$brand['brand'], $brand, $brand['categories'] ?? []]
            : [$departments['category'] ?? null, $departments, $departments['subCategories'] ?? []];

        if ($shown === null) {
            return '';
        }

        $overThePicture = trim(implode(' ', array_filter([$head['banner']['title'] ?? null, $head['banner']['sub_title'] ?? null])));
        $names = collect($holds)->pluck('name')->filter()->implode(', ');

        return $overThePicture === '' && $names === '' ? '' : BeginningOfAText::inPlainWords($shown['name'] . ' — ' . ($overThePicture ?: $names));
    }
}
