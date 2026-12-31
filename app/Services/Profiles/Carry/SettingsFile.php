<?php

namespace App\Services\Profiles\Carry;

use App\Models\Profile\ProfileType;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Storefront\StorefrontResolver;

/** The file itself: what it looks like, and what of it this shop can take. Nothing in it is believed: what is not known here, or out of its bounds, is left out and named. */
class SettingsFile
{
    public const WHAT = 'settings-of-the-profiles';
    public const FORMAT = 1;

    private const MOST_PLACES = 200;

    public function __construct(private readonly SettingsOfThisShop $shop, private readonly CarriedAgreements $agreements)
    {
    }

    public function write(bool $withAgreements): string
    {
        return json_encode(
            ['what' => self::WHAT, 'format' => self::FORMAT, 'holds' => $this->shop->read()] + ($withAgreements ? ['agreements' => $this->agreements->inForce()] : []),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array{holds: array<string, array<string, mixed>>, agreements: list<array<string, mixed>>, left_out: list<string>}
     *
     * @throws ProfileRefusedException
     */
    public function read(string $file): array
    {
        $said = json_decode($file, associative: true, depth: 12);
        if (!is_array($said) || ($said['what'] ?? null) !== self::WHAT || !is_array($said['holds'] ?? null) || count($said['holds']) > self::MOST_PLACES) {
            throw new ProfileRefusedException(translate('this_is_no_file_of_these_settings'));
        }
        if (($said['format'] ?? null) !== self::FORMAT) {
            throw new ProfileRefusedException(translate('this_file_was_written_by_another_version_of_the_shop'));
        }

        $holds = $leftOut = [];
        foreach ($said['holds'] as $place => $values) {
            $values = is_array($values) ? $values : [];
            $kept = $this->taken((string) $place, $values);
            foreach (array_diff_key($values, $kept) as $key => $refused) {
                $leftOut[] = mb_substr(sideBySide([$place, $key]), 0, 120);
            }
            $kept === [] || $holds[$place] = $kept;
        }
        $agreements = is_array($said['agreements'] ?? null) ? $this->agreements->readable($said['agreements']) : [];

        return ['holds' => $holds, 'agreements' => $agreements, 'left_out' => $leftOut];
    }

    /** @return array<string, mixed> */
    private function taken(string $place, array $values): array
    {
        [$kind, $name] = explode(':', $place, 2) + [1 => ''];
        $isKnown = $kind === 'store' ? $name === '' || $this->isServed($name) : ProfileType::query()->where('key', $name)->exists();
        if (!$isKnown) {
            return [];
        }

        return match ($kind) {
            'store', 'type' => array_diff_key(ProfileSettingRegistry::clean(values: $values, scope: $kind), ProfileSettingRegistry::ofTheCommission()),
            'kind' => array_filter(['is_active' => is_bool($values['is_active'] ?? null) ? $values['is_active'] : null, 'sort' => is_int($values['sort'] ?? null) ? max(-9999, min(9999, $values['sort'])) : null], static fn (mixed $value): bool => $value !== null),
            'words' => collect($values)->map($this->word(...))->filter()->all(),
            default => [],
        };
    }

    private function word(mixed $word, int|string $at): ?string
    {
        $parts = explode('|', (string) $at);
        if (!is_string($word) || count($parts) !== 4) {
            return null;
        }
        [$country, $place, $form, $locale] = $parts;
        $fits = isset(ProfileNames::PLACES[$place]) && in_array($form, ProfileNames::FORMS, true) && in_array($locale, ProfileForm::languages(), true) && ($country === '' || $this->isServed($country));
        $word = $fits ? mb_substr(trim(strip_tags($word)), 0, ProfileNames::PLACES[$place]) : '';

        return $word === '' ? null : $word;
    }

    private function isServed(string $country): bool
    {
        return in_array($country, StorefrontResolver::fromConfig()->countriesOffered(), true);
    }
}
