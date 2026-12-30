<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileName;
use App\Models\Profile\ProfileType;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * What a type of profile is called: the shop's own word where it wrote one, else the shipped one. A word of the shop never passes through `translate()`, which
 * would write it into the language files.
 */
class ProfileNames
{
    public const CACHE_KEY = 'profile_names_of_the_shop';

    /** Where a word stands => how long it may be. */
    public const PLACES = ['one' => 60, 'many' => 60, 'list_title' => 90, 'list_text' => 191];

    /** `any` is a word about nobody in particular; the two others are about one woman or one man. */
    public const FORMS = ['any', 'f', 'm'];

    /** @var array<string, string>|null */
    private ?array $words = null;

    public function of(ProfileType $type, string $place, ?string $gender = null, ?string $locale = null): string
    {
        $locale ??= getDefaultLanguage();
        $form = $place === 'one' && in_array($gender, ['f', 'm'], true) ? $gender : 'any';

        foreach (array_unique([(string) StorefrontCatalog::storefront(), '']) as $country) {
            foreach (array_unique([$form, 'any']) as $asked) {
                $word = $this->words()[self::address($type->id, $country, $place, $asked, $locale)] ?? null;
                if ($word !== null) {
                    return $word;
                }
            }
        }

        return $this->shipped(type: $type, place: $place, form: $form);
    }

    /** An empty word gives the place back to the shipped one. */
    public function write(ProfileType $type, string $place, string $form, string $locale, ?string $value, string $country = ''): void
    {
        abort_unless(isset(self::PLACES[$place]) && in_array($form, self::FORMS, true), 422);
        $at = ['type_id' => $type->id, 'storefront_country' => $country, 'place' => $place, 'form' => $form, 'locale' => $locale];
        $value = mb_substr(trim(strip_tags((string) $value)), 0, self::PLACES[$place]);

        $value === '' ? ProfileName::query()->where($at)->delete() : ProfileName::query()->updateOrCreate($at, ['value' => $value]);
        $this->forget();
    }

    public function forget(): void
    {
        $this->words = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** A type the shop made itself has no shipped word, and is called by its key until it is given one. */
    private function shipped(ProfileType $type, string $place, string $form): string
    {
        if (!$type->is_shipped) {
            return ucfirst(str_replace('_', ' ', $type->key));
        }

        return match ($place) {
            'one' => translate('profile_type_' . $type->key . ($form === 'any' ? '' : '_' . $form)),
            'many', 'list_title' => translate('profile_types_' . $type->key),
            default => translate('profile_list_text'),
        };
    }

    /** @return array<string, string> */
    private function words(): array
    {
        try {
            return $this->words ??= Cache::rememberForever(self::CACHE_KEY, static fn (): array => ProfileName::query()->get()
                ->mapWithKeys(static fn (ProfileName $name): array => [self::address($name->type_id, $name->storefront_country, $name->place, $name->form, $name->locale) => $name->value])->all());
        } catch (QueryException) {
            return [];
        }
    }

    private static function address(int $typeId, string $country, string $place, string $form, string $locale): string
    {
        return "$typeId:$country:$place:$form:$locale";
    }
}
