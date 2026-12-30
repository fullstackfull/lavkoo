<?php

namespace App\Models\Profile;

use App\Models\Translation;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Words in the languages of the shop: the first language stands in the column, the others among the translations. What a language does not say is read from the column. */
trait SaysInLanguages
{
    public function translations(): MorphMany
    {
        return $this->morphMany(Translation::class, 'translationable');
    }

    public function said(string $field, ?string $locale = null): ?string
    {
        $locale ??= getDefaultLanguage();
        $word = $this->translations->first(static fn (Translation $line): bool => $line->key === $field && $line->locale === $locale)?->value;

        return ($word ?: $this->getAttribute($field)) ?: null;
    }

    /**
     * Writes the languages beside the first one. An empty word gives the place back to the first language.
     *
     * @param array<string, array<string, ?string>> $words language => field => words
     * @return array<string, ?string> what is different now, as "language.field" => words
     */
    public function writeTranslations(array $words): array
    {
        $changed = [];
        foreach ($words as $locale => $fields) {
            foreach ($fields as $field => $value) {
                $at = ['locale' => $locale, 'key' => $field];
                $before = $this->translations()->where($at)->value('value');
                if ((string) $before === (string) $value) {
                    continue;
                }
                $value === null || $value === '' ? $this->translations()->where($at)->delete() : $this->translations()->updateOrCreate($at, ['value' => $value]);
                $changed["$locale.$field"] = $value;
            }
        }
        $this->unsetRelation('translations');

        return $changed;
    }
}
