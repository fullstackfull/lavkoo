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

    /**
     * What to call a locale in a refusal, or 'english' when the setting cannot name it.
     *
     * All four requests carried this method byte for byte -- md5 a3d53fd4268612555e2b06fd162b5ac1 on every copy -- and
     * it belongs here beside the readers that feed it: `messages()` calls it once per locale `localesToValidate()`
     * answers. `webConfigList()` rather than the accessor is the whole point of the method: the setting is null when its
     * `business_settings` row is not there and a raw string when the row is not JSON, and this is read while the request
     * is already refusing, so `foreach (null)` here is a 500 in place of "the title is required".
     *
     * `$code` carries no type because it does not always arrive as one. `messages()` passes the keys of the posted `lang`
     * map, and a payload whose `lang` is a plain list has integer keys, so a `string` hint would turn the malformed
     * payload this trait exists to answer back into the TypeError it exists to prevent.
     *
     * The global `getLanguageName()` in `app/Utils/language.php` is NOT this method: it falls back to the raw code where
     * this falls back to 'english', so swapping it in would change the wording of every refusal in a locale the setting
     * does not name.
     */
    public function getLanguageName($code): mixed
    {
        $name = 'english';
        foreach (webConfigList(name: 'language') as $language) {
            if ($language['code'] == $code) {
                $name = $language['name'];
            }
        }
        return $name;
    }

    private function messageInLanguage(string $field, string $languageName, string $problem): string
    {
        return translate($field) . " ($languageName): " . translate($problem);
    }
}
