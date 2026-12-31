<?php

namespace App\Services\Language;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** What a form says beside the first language of the shop, as `in_languages[locale][field]`. A form or an app that does not ask leaves everything as it stands. */
class WordsInOtherLanguages
{
    public const FIELD = 'in_languages';

    private const LONGEST = 191;

    /** @return list<string> */
    public static function languages(): array
    {
        $languages = collect(webConfigList(name: 'language'));
        $first = $languages->first(static fn (array $language): bool => !empty($language['default']))['code'] ?? 'en';

        return $languages->filter(static fn (array $language): bool => ($language['status'] ?? 1) == 1 && $language['code'] !== $first)->pluck('code')->values()->all();
    }

    /** @param list<string> $fields */
    public function keep(?Model $model, array $fields, Request $request): void
    {
        $said = $request->input(self::FIELD);
        if ($model === null || !is_array($said)) {
            return;
        }

        $changed = $model->writeTranslations(collect($said)->only(self::languages())->map(static fn (mixed $words): array => array_map(
            static fn (mixed $word): ?string => is_string($word) ? Str::limit(trim(strip_tags($word)), self::LONGEST, '') : null,
            Arr::only((array) $words, $fields),
        ))->all());
        if ($changed !== []) {
            $model->touch();
        }
    }
}
