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

    /** The same object with its words in the language of whoever reads them, for a page or an answer. Saving it afterwards writes none of them. */
    public function forItsReader(): static
    {
        $words = array_map($this->said(...), array_combine(self::WORDS, self::WORDS));

        return $this->forceFill($words)->syncOriginalAttributes(self::WORDS)->unsetRelation('translations');
    }

    /**
     * Says other words in this object alone, for a look at them before anybody else sees them. Nothing is written.
     *
     * @param array<string, array<string, ?string>> $words language => field => words, the first language of the shop among them
     */
    public function sayInstead(array $words, string $first): static
    {
        $this->forceFill($words[$first] ?? []);
        unset($words[$first]);
        $lines = $this->translations->reject(static fn (Translation $line): bool => array_key_exists($line->key, $words[$line->locale] ?? []))->values();
        foreach ($words as $locale => $fields) {
            foreach (array_filter($fields) as $field => $value) {
                $lines->push((new Translation())->forceFill(['locale' => $locale, 'key' => $field, 'value' => $value]));
            }
        }

        return $this->setRelation('translations', $lines);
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
