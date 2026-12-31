<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\PublicProfile;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Answers a setting of the profiles: shipped value, shop, market of the shop, theme, type, profile, and last the limits of the shop.
 */
class ProfileSettings
{
    public const CACHE_KEY = 'profile_setting_sheets_in_force';

    /** @var array<string, array<string, mixed>>|null address of a sheet => its values */
    private ?array $sheets = null;

    /** @var array<string, array<string, mixed>> sheets read as a draft for one preview */
    private array $drafts = [];

    /** The one profile a preview was made of, which may be looked at before it is shown. */
    private ?int $profileLookedAt = null;

    /** The country or the theme a preview shows, whatever this request is served from. */
    private ?string $countryLookedAt = null;
    private ?int $themeLookedAt = null;

    /** @var array<string, int|null> country => the theme its customers see, asked for only where a theme says something at all */
    private array $themes = [];

    private ?bool $isSaidByATheme = null;

    public function isPreviewing(PublicProfile $profile): bool
    {
        return $this->profileLookedAt === $profile->id;
    }

    public function get(string $key, ?int $typeId = null, ?PublicProfile $profile = null, ?int $themeId = null): mixed
    {
        return $this->explain(key: $key, typeId: $typeId, profile: $profile, themeId: $themeId)['value'];
    }

    /**
     * The value and the step it comes from, so the panel can say why something is as it is. A country and a theme that are not named are those of the request.
     *
     * @return array{value: mixed, from: string, limited: bool}
     */
    public function explain(string $key, ?int $typeId = null, ?PublicProfile $profile = null, ?int $themeId = null, ?string $country = null): array
    {
        $said = $this->saidAtEach(key: $key, typeId: $typeId, profile: $profile, themeId: $themeId, country: $country);
        $value = end($said);
        $allowed = $this->withinTheLimits(key: $key, value: $value, country: $country);

        return ['value' => $allowed, 'from' => (string) array_key_last($said), 'limited' => $allowed !== $value];
    }

    /**
     * What every step that says something says, from the widest to the one that wins, before the limits of the shop.
     *
     * @return array<string, mixed> step => value, the shipped one first
     */
    public function saidAtEach(string $key, ?int $typeId = null, ?PublicProfile $profile = null, ?int $themeId = null, ?string $country = null): array
    {
        $rule = ProfileSettingRegistry::of($key);
        $said = ['shipped' => $rule['default']];
        $country ??= $this->countryLookedAt ?? (string) StorefrontCatalog::storefront();
        $isOfATheme = in_array('theme', $rule['scopes'], true);

        foreach ($this->steps(typeId: $typeId ?? $profile?->type_id, profile: $profile, themeId: $isOfATheme ? $themeId ?? $this->themeInForce($country) : null, country: $country) as $step => $address) {
            $sheet = $this->sheet($address);
            if (array_key_exists($key, $sheet) && in_array(strtok($step, '_'), $rule['scopes'], true)) {
                $said[$step] = $sheet[$key];
            }
        }

        return $said;
    }

    /** Reads this sheet as its draft until the request ends. Only a preview does so. */
    public function previewing(ProfileSettingSheet $sheet): void
    {
        $this->profileLookedAt = $sheet->scope === 'profile' ? $sheet->scope_id : null;
        $this->themeLookedAt = $sheet->scope === 'theme' ? $sheet->scope_id : null;
        $this->countryLookedAt = $sheet->storefront_country ?: null;
        if (is_array($sheet->draft)) {
            $this->drafts[self::address($sheet->scope, $sheet->scope_id, $sheet->storefront_country)] = ProfileSettingRegistry::clean(values: $sheet->draft, scope: $sheet->scope);
        }
    }

    public function forget(): void
    {
        $this->sheets = null;
        $this->themes = [];
        $this->isSaidByATheme = null;
        Cache::forget(self::CACHE_KEY);
    }

    public static function address(string $scope, int $scopeId = 0, string $country = ''): string
    {
        return "$scope:$scopeId:$country";
    }

    /** @return array<string, string> */
    private function steps(?int $typeId, ?PublicProfile $profile, ?int $themeId, string $country): array
    {
        return array_filter([
            'store' => self::address('store'),
            'store_market' => $country === '' ? null : self::address('store', country: StorefrontCountry::of($country)),
            'theme' => $themeId === null ? null : self::address('theme', $themeId),
            'type' => $typeId === null ? null : self::address('type', $typeId),
            'profile' => $profile?->id === null ? null : self::address('profile', $profile->id),
        ]);
    }

    /** @return list<string> the answers a choice may be given here: those the shop allows, and its own look always */
    public function choicesOf(string $key, ?string $country = null): array
    {
        $limit = ['look.card' => 'limits.cards', 'look.colours' => 'limits.colours', 'look.letters' => 'limits.letters'][$key] ?? null;
        $choices = ProfileSettingRegistry::of($key)['choices'];

        return $limit === null ? $choices : array_values(array_filter($choices, fn (string $choice): bool => $choice === 'shop' || in_array($choice, $this->limit($limit, $country), true)));
    }

    private function withinTheLimits(string $key, mixed $value, ?string $country): mixed
    {
        return match ($key) {
            'content.products_max' => min($value, $this->limit('limits.products_max', $country)),
            'look.card', 'look.colours', 'look.letters' => in_array($value, $choices = $this->choicesOf($key, $country), true) ? $value : $choices[0],
            default => $value,
        };
    }

    private function limit(string $key, ?string $country): mixed
    {
        return $this->explain(key: $key, country: $country)['value'];
    }

    /** The theme customers of a country are shown. While no theme says anything about the profiles nobody is asked for it. */
    private function themeInForce(string $country): ?int
    {
        if ($this->themeLookedAt !== null) {
            return $this->themeLookedAt;
        }
        $this->isSaidByATheme ??= preg_grep('/^theme:/', array_keys(array_filter($this->sheets ??= $this->inForce()))) !== [];
        if (!$this->isSaidByATheme) {
            return null;
        }
        if (!array_key_exists($country, $this->themes)) {
            $themes = app(StorefrontThemeResolver::class);
            try {
                $this->themes[$country] = ($country === '' ? $themes->activeTheme() : $themes->activeThemeServedBy(storefront: $country))?->id;
            } catch (QueryException) {
                // A shop whose themes are not built yet shows none.
                $this->themes[$country] = null;
            }
        }

        return $this->themes[$country];
    }

    /** @return array<string, mixed> */
    private function sheet(string $address): array
    {
        return $this->drafts[$address] ?? ($this->sheets ??= $this->inForce())[$address] ?? [];
    }

    /** @return array<string, array<string, mixed>> */
    private function inForce(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, static fn (): array => ProfileSettingSheet::query()->get()
                ->mapWithKeys(static fn (ProfileSettingSheet $sheet): array => [
                    self::address($sheet->scope, $sheet->scope_id, $sheet->storefront_country) => ProfileSettingRegistry::clean(values: $sheet->live ?? [], scope: $sheet->scope),
                ])->all());
        } catch (QueryException) {
            // Before the tables of the profiles are built every setting is the shipped one, and nothing is on.
            return [];
        }
    }
}
