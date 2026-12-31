<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\PublicProfile;
use App\Models\Theme;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Support\Collection;

/** What the countries and the themes of the shop say otherwise than the shop itself, and which step wins where several speak. */
class ProfileSteps
{
    public function __construct(private readonly ProfileSettings $settings, private readonly StorefrontThemeResolver $themes)
    {
    }

    public function isOn(): bool
    {
        return (bool) $this->settings->get('steps.on');
    }

    public function hasCountry(string $code): bool
    {
        return in_array($code, StorefrontResolver::fromConfig()->countriesOffered(), true);
    }

    /** @return list<array{code: string, name: string, sheet: ProfileSettingSheet|null}> */
    public function countries(): array
    {
        $sheets = ProfileSettingSheet::query()->where('scope', 'store')->where('storefront_country', '!=', '')->get()->keyBy('storefront_country');

        return array_map(static fn (string $code): array => ['code' => $code, 'name' => StorefrontChoice::nameOf(country: $code), 'sheet' => $sheets->get($code)], StorefrontResolver::fromConfig()->countriesOffered());
    }

    /** @return Collection<int, array{theme: Theme, seen: bool, sheet: ProfileSettingSheet|null}> those customers see first */
    public function themes(): Collection
    {
        $sheets = ProfileSettingSheet::query()->where('scope', 'theme')->get()->keyBy('scope_id');
        $seen = array_map(fn (string $country): ?int => $this->themeOf($country), StorefrontResolver::fromConfig()->countriesOffered());

        return Theme::query()->orderBy('name')->get()
            ->map(static fn (Theme $theme): array => ['theme' => $theme, 'seen' => in_array($theme->id, $seen, true), 'sheet' => $sheets->get($theme->id)])
            ->sortByDesc('seen')->values();
    }

    public function themeOf(string $country): ?int
    {
        return $this->themes->activeThemeServedBy(storefront: $country)?->id;
    }

    /**
     * Every setting somebody said something about, with the step that wins and those it wins over. What the shop alone says stands last.
     *
     * @return list<array{key: string, group: string, value: mixed, from: string, limited: bool, over: array<string, mixed>}>
     */
    public function whoWins(string $country, ?int $themeId, ?int $typeId, ?PublicProfile $profile): array
    {
        $asked = ['typeId' => $typeId, 'profile' => $profile, 'themeId' => $themeId, 'country' => $country];
        $rows = [];
        foreach (array_diff_key(ProfileSettingRegistry::all(), ProfileSettingRegistry::ofTheCommission()) as $key => $rule) {
            $said = $this->settings->saidAtEach($key, ...$asked);
            if (count($said) > 1) {
                $rows[] = ['key' => $key, 'group' => $rule['group'], 'over' => array_reverse(array_slice($said, 0, -1), preserve_keys: true)] + $this->settings->explain($key, ...$asked);
            }
        }

        usort($rows, static fn (array $one, array $other): int => ($one['from'] === 'store') <=> ($other['from'] === 'store'));

        return $rows;
    }
}
