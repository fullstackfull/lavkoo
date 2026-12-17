<?php

namespace Modules\Blog\app\Traits;

/**
 * How the four blog form requests read the locales and the English value out of a payload.
 *
 * All four are posted a `lang` map of locale => locale beside fields keyed to match -- `title[en]`, `name[sa]` -- and all
 * four indexed both as though they were certainly there. No rule in any of them validates `lang`, and `$this['absent']`
 * is null, so `array_keys($this['lang'])` was a TypeError and `$this['title'][...]` was "Trying to access array offset on
 * null": a 500 in place of the `required|array` refusals these same classes declare, on the refusal path, where the
 * author's typed post is already lost.
 */
trait BlogLocalePayloadTrait
{
    /** The `lang` map this payload carries, or an empty list when it carries none or carries something else. */
    public function postedLanguages(): array
    {
        return is_array($this['lang'] ?? null) ? $this['lang'] : [];
    }

    /**
     * The locales to build rules and messages for: the ones posted, or English alone.
     *
     * English is the fallback because it is the one locale every rule in these four treats as required, so a payload
     * that leaves `lang` out is still judged on the fields it does carry and answered by the refusal it has earned.
     *
     * @return list<string>
     */
    public function localesToValidate(): array
    {
        $posted = array_keys($this->postedLanguages());

        return $posted === [] ? ['en'] : $posted;
    }

    /**
     * What this payload carries for a field in English, or null.
     *
     * The English key is whatever `lang` holds 'en' under -- `'en'` for the map the forms post, `0` for a plain list --
     * which is what the `array_search()` in each `after()` was for, and why this keeps it rather than reading `['en']`
     * outright. Answers null for a field that is absent or is not an array, which is what `required|array` refuses.
     */
    public function englishValueOf(string $field): mixed
    {
        $values = $this[$field] ?? null;
        if (!is_array($values)) {
            return null;
        }

        $englishKey = array_search('en', $this->postedLanguages(), strict: true);

        return $values[$englishKey === false ? 'en' : $englishKey] ?? null;
    }
}
