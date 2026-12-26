<?php

namespace App\Services\Theme;

use App\Models\ExperiencePage;
use App\Models\Theme;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontUrl;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * The one place that answers "which theme does this storefront serve" (GCC F-01). Every reader of the active theme asks here, and a scan test fails when a file reads
 * it any other way.
 *
 * While the storefront themes are switched off (gcc.storefronts.themes.enabled), or before the themes migration has run, one theme is active for the whole platform and
 * that is the answer for every request, exactly as it always was: nothing else is read, not even the storefront. While they are on, a theme belongs to the storefront its
 * `storefront_country` names (NULL, or the default country, is the default storefront's), and a request is served the active theme of its storefront, or the default
 * storefront's when its own has none. A request that no middleware bound to a storefront (the admin panel, a queue, a console command) is the default storefront's, and so
 * is every request while storefronts are off (GCC_STOREFRONTS_ENABLED), because the caches of the theme are keyed by storefront only while they are on.
 */
#[Singleton]
final class StorefrontThemeResolver
{
    public const COLUMN = 'storefront_country';

    /** Names, on the address of a preview, the storefront whose draft it shows while customers cannot reach that storefront. */
    public const MARKET_NOT_OPEN_YET = 'market_not_open_yet';

    private const TABLE = 'themes';

    /** How long a "no" is remembered, so a worker started before the migration notices it without a restart. A "yes" lasts for the process. */
    private const NEGATIVE_ANSWER_SECONDS = 30;

    /** @var array{value: bool, at: int}|null */
    private ?array $columnAnswer = null;

    /** Whether themes belong to storefronts: the switch is on and the themes migration has run. */
    public function keepsThemesByStorefront(): bool
    {
        return (bool) config('gcc.storefronts.themes.enabled') && $this->columnReady();
    }

    /** The active theme of the storefront the request is served from, else the default storefront's. */
    public function activeTheme(): ?Theme
    {
        // The switch is read BEFORE the request's storefront, and that order is a property somebody pinned: switched off, the storefront
        // is not read at all, so a configuration that cannot be resolved does not break the one theme the platform serves
        // (`StorefrontThemeSwitchTest::test_switched_off_the_storefront_is_not_read_at_all`). Delegating straight to the method below
        // resolves the storefront first and threw. Found by that test, which is what it is for.
        if (!$this->keepsThemesByStorefront()) {
            return Theme::query()->where('is_active', true)->first();
        }

        return $this->activeThemeServedBy(storefront: $this->requestStorefront());
    }

    /** The published version of the active theme, which is what a customer is shown. */
    public function publishedVersion(): ?ThemeVersion
    {
        return $this->publishedVersionOf(theme: $this->activeTheme());
    }

    /**
     * The active theme the storefront NAMED would be served -- its own, else the default storefront's -- for a reader asking about a
     * market nobody is being served from (I2-12: the readiness check of a market an operator is about to open).
     *
     * {@see self::activeTheme()} is this question asked of the request's own storefront, so there is one answer and not two: a readiness
     * report that resolved the theme its own way could say a market is ready while the renderer serves it nothing.
     */
    public function activeThemeServedBy(string $storefront): ?Theme
    {
        if (!$this->keepsThemesByStorefront()) {
            return Theme::query()->where('is_active', true)->first();
        }

        $default = $this->defaultStorefront();

        return $this->activeThemeOf(storefront: $storefront) ?? ($storefront === $default ? null : $this->activeThemeOf(storefront: $default));
    }

    /** Whether a named storefront has a published version for each surface its customers use, the website and the apps. */
    public function isServedOnEverySurfaceBy(string $storefront): bool
    {
        $theme = $this->activeThemeServedBy(storefront: $storefront);

        return !in_array(null, $this->versionPerSurface(theme: $theme), true);
    }

    /**
     * The versions of the request's storefront that customers are being shown: one while a publish is for both surfaces, up to two where the
     * website and the apps were published apart. For a reader that asks about what is live and not about one surface of it.
     *
     * @return list<ThemeVersion>
     */
    public function versionsServedToCustomers(): array
    {
        return array_values(collect($this->versionPerSurface(theme: $this->activeTheme()))->filter()->unique('id')->all());
    }

    /** The version of a theme a new draft of it starts from: the website's, and the apps' where the website has none of its own. */
    public function versionToEditFrom(?Theme $theme): ?ThemeVersion
    {
        return collect($this->versionPerSurface(theme: $theme))->filter()->first();
    }

    /** @return array<string, ThemeVersion|null> one entry, asked once, while a publish is for both surfaces */
    private function versionPerSurface(?Theme $theme): array
    {
        if (!$this->publishesEachSurfaceApart()) {
            return ['both' => $this->publishedVersionOf(theme: $theme)];
        }

        return array_map(fn (string $channel): ?ThemeVersion => $this->versionLiveFor($channel, $theme), array_combine(ThemeVersion::CHANNELS, ThemeVersion::CHANNELS));
    }

    /** Whether a publish may name the website or the apps alone (F-02, f:71). Off as it ships, and then every publish is for both. */
    public function publishesEachSurfaceApart(): bool
    {
        return (bool) config('gcc.theme.publish_per_channel', false);
    }

    /**
     * The design identity every storefront shares (F-12): the settings of the default storefront's published theme, which a theme of another storefront lays its own settings over, key by key, so that it
     * overrides the keys it sets and inherits the rest. Empty for a theme of the default storefront, which is the identity, for a version that belongs to no theme, for every theme while themes are not
     * kept by storefront, and while the default storefront has nothing published.
     *
     * The website lays its version over the website's identity and the apps over theirs, so the caller says which of the two it speaks for.
     *
     * @return array<string, mixed>
     */
    public function sharedIdentityBeneath(?ThemeVersion $version, string $channel = ThemeVersion::CHANNEL_WEB): array
    {
        if ($version === null || !$this->keepsThemesByStorefront()) {
            return [];
        }

        $theme = $version->theme;
        if ($theme === null || $this->storefrontOf(theme: $theme) === $this->defaultStorefront()) {
            return [];
        }

        $shared = $this->versionLiveFor($channel, $this->activeThemeOf(storefront: $this->defaultStorefront()))?->settings;

        return is_array($shared) ? $shared : [];
    }

    /**
     * Whether a version may be previewed on this request (F-07): while themes are kept by storefront, only a version of a theme of the storefront the request is served from, so a preview token or a
     * session preview of one storefront's draft is ignored on every other storefront, as a foreign token is. A storefront customers cannot reach yet has no address of its own, so its draft is shown on an
     * address that names it ({@see previewAddressOf()}). A theme that names no country is the default storefront's. Any version while they are not.
     */
    public function mayPreview(ThemeVersion $version): bool
    {
        if (!$this->keepsThemesByStorefront()) {
            return true;
        }

        $theme = $version->theme;

        if ($theme === null) {
            return false;
        }

        $storefront = $this->storefrontOf(theme: $theme);

        return $storefront === $this->requestStorefront()
            || ($storefront === request()->query(self::MARKET_NOT_OPEN_YET) && !$this->customersReach(storefront: $storefront));
    }

    /** Where a version is seen as the customers of its storefront see it, or will once that storefront opens. */
    public function previewAddressOf(ThemeVersion $version, ?string $page = null): string
    {
        $address = $page === null || in_array($page, ExperiencePage::SYSTEM_SLUGS, true) ? ['home', []] : ['experience-page', ['slug' => $page]];
        $storefront = $version->theme ? $this->storefrontOf(theme: $version->theme) : $this->defaultStorefront();
        $own = $page === null ? null : ShopScreens::sampleOf(slug: $page, brandId: $this->firstNamedOn(version: $version, page: $page, rule: PageSubject::ONLY_BRANDS), departmentId: $this->firstNamedOn(version: $version, page: $page, rule: PageSubject::ONLY_DEPARTMENTS));
        $address = $own ?? $address;

        if (!$this->keepsThemesByStorefront() || $storefront === $this->requestStorefront()) {
            return route(...$address);
        }

        if (!$this->customersReach(storefront: $storefront)) {
            return route($address[0], $address[1] + [self::MARKET_NOT_OPEN_YET => $storefront]);
        }

        return app(StorefrontPathPrefix::class)->isEnabled()
            ? app(StorefrontUrl::class)->of(url: route(...$address), country: $storefront)
            : route($address[0], $address[1] + ['storefront' => $storefront]);
    }

    private function firstNamedOn(ThemeVersion $version, string $page, string $rule): ?int
    {
        return in_array($page, PageSubject::OF_EITHER, true)
            ? ThemeSection::query()->where(['theme_version_id' => $version->id, 'page' => $page, 'is_visible' => true])->orderBy('sort_order')->pluck('settings')
                ->flatMap(static fn (?array $settings): array => ContentSource::pickedIds($settings[$rule] ?? null))->first()
            : null;
    }

    private function customersReach(string $storefront): bool
    {
        return in_array($storefront, StorefrontResolver::fromConfig()->reachableCountries(), true);
    }

    /** The themes activating this one competes with: every theme while themes are not kept by storefront, else those of its storefront. */
    public function themesSharingStorefrontWith(Theme $theme): Builder
    {
        return $this->keepsThemesByStorefront() ? $this->themesOf(storefront: $this->storefrontOf(theme: $theme)) : Theme::query();
    }

    /**
     * The storefronts whose cached copies of a theme go stale when it changes (F-02): only its own, unless it is the default storefront's, which every storefront without a theme of
     * its own falls back to, or themes are not kept by storefront, where one theme serves all. Null means every storefront, which is what a change always reached.
     *
     * @return list<string>|null
     */
    public function storefrontsAffectedBy(Theme $theme): ?array
    {
        if (!$this->keepsThemesByStorefront()) {
            return null;
        }

        $storefront = $this->storefrontOf(theme: $theme);

        return $storefront === $this->defaultStorefront() ? null : [$storefront];
    }

    /**
     * What an audit line of a change of a theme adds to say which storefront it was for. Nothing while themes are not kept by storefront, so the lines stay what they were.
     *
     * @return array<string, string>
     */
    public function auditContextOf(Theme $theme): array
    {
        return $this->keepsThemesByStorefront() ? ['storefront' => $this->storefrontOf(theme: $theme)] : [];
    }

    /** The storefront a theme belongs to: the default one for a theme that names no country. */
    public function storefrontOf(Theme $theme): string
    {
        return (string) ($theme->getAttribute(self::COLUMN) ?: $this->defaultStorefront());
    }

    /**
     * What each storefront a request can reach is served, for the admin list. A storefront with no theme of its own is shown with the default storefront's, and
     * one that has none to show is shown with no theme: the built-in pages.
     *
     * @return list<array{country: string, label: string, theme: ?Theme, inherited: bool}>
     */
    public function servedByStorefront(): array
    {
        if (!$this->keepsThemesByStorefront()) {
            return [];
        }

        $default = $this->defaultStorefront();
        $defaultTheme = $this->activeThemeOf(storefront: $default);

        return array_map(function (array $storefront) use ($default, $defaultTheme): array {
            $own = $storefront['country'] === $default ? $defaultTheme : $this->activeThemeOf(storefront: $storefront['country']);
            $served = $own ?? $defaultTheme;

            return [
                'country' => $storefront['country'],
                'label' => ProductCountry::label(country: $storefront['country']),
                'theme' => $served,
                'inherited' => $own === null && $served !== null,
            ];
        }, StorefrontResolver::fromConfig()->activeStorefronts());
    }

    /** Whether a storefront that wears this theme has a shared one to go back to. */
    public function mayReturnToTheShared(Theme $theme): bool
    {
        return $this->keepsThemesByStorefront()
            && $theme->is_active
            && $this->storefrontOf(theme: $theme) !== $this->defaultStorefront()
            && $this->activeThemeOf(storefront: $this->defaultStorefront()) !== null;
    }

    /**
     * What the form of a new theme may say of its storefront: one of the configured ones, and nothing at all while themes are not kept by storefront.
     *
     * @return array<string, list<mixed>>
     */
    public function newThemeRules(): array
    {
        return $this->keepsThemesByStorefront() ? [self::COLUMN => ['nullable', Rule::in(ProductCountry::options())]] : [];
    }

    /**
     * What a theme that is created now records of its storefront: nothing while themes are not kept by storefront, NULL for the default storefront and for a country
     * that is not a configured one (the theme is then the default storefront's), the country otherwise.
     *
     * @return array<string, string|null>
     */
    public function newThemeAttributes(mixed $requestedCountry): array
    {
        if (!$this->keepsThemesByStorefront()) {
            return [];
        }

        $isAnotherConfiguredStorefront = $requestedCountry !== $this->defaultStorefront() && in_array($requestedCountry, ProductCountry::options(), true);

        return [self::COLUMN => $isAnotherConfiguredStorefront ? $requestedCountry : null];
    }

    private function publishedVersionOf(?Theme $theme): ?ThemeVersion
    {
        return $theme === null ? null : ThemeVersion::query()->where('theme_id', $theme->id)->published()->first();
    }

    /**
     * The version live for ONE channel (F-02): the one published for it, or the one published for both.
     *
     * While `gcc.theme.publish_per_channel` is off this is the same question as {@see publishedVersionOf()} and is answered by the same
     * query, so a platform that has never switched it on resolves exactly the version it resolves today -- and so does one whose rows all
     * carry a null channel, which is every row until something is published for a channel.
     */
    public function versionLiveFor(string $channel, ?Theme $theme): ?ThemeVersion
    {
        if ($theme === null) {
            return null;
        }

        if (!$this->publishesEachSurfaceApart()) {
            return $this->publishedVersionOf(theme: $theme);
        }

        return ThemeVersion::query()->where('theme_id', $theme->id)->liveFor($channel)->first();
    }

    /**
     * The version the WEBSITE of the request's storefront is serving: what the renderer builds a page from (F-02).
     *
     * While `gcc.theme.publish_per_channel` is off this is {@see publishedVersion()}, the same query it always was, so a platform that has
     * never switched it on renders exactly the version it renders today.
     *
     * It asks {@see activeTheme()} and NOT `activeThemeServedBy($storefront)`: switched off, the request's storefront is deliberately not
     * read at all (`StorefrontThemeSwitchTest::test_switched_off_the_storefront_is_not_read_at_all`), and a reader that resolved it would
     * throw on a configuration the one theme a platform serves does not need.
     */
    public function versionServedToTheWeb(): ?ThemeVersion
    {
        return $this->versionLiveFor(ThemeVersion::CHANNEL_WEB, $this->activeTheme());
    }

    /** The version the APPS of the request's storefront are served: what the delivery payload is built from (F-02). */
    public function versionServedToTheApps(): ?ThemeVersion
    {
        return $this->versionLiveFor(ThemeVersion::CHANNEL_APP, $this->activeTheme());
    }

    /** The theme a storefront is worked on in: the active one, or the newest while none has gone live yet. */
    public function themeOf(string $storefront): ?Theme
    {
        $active = $this->themesIn(storefront: $storefront)->where('is_active', true)->orderBy('id')->first();

        return $active ?? $this->themesIn(storefront: $storefront)->orderByDesc('id')->first();
    }

    /** @return Collection<int, Theme> the other themes of a storefront: no customer is served one until it is chosen */
    public function otherThemesIn(string $storefront): Collection
    {
        $kept = $this->themeOf(storefront: $storefront);

        return $kept === null ? new Collection() : $this->themesIn(storefront: $storefront)->whereKeyNot($kept->id)->orderByDesc('id')->get()
            ->filter(fn (Theme $theme): bool => $this->keepsThemesByStorefront() || in_array($theme->storefront_country, [null, $kept->storefront_country], true))
            ->values();
    }

    private function themesIn(string $storefront): Builder
    {
        return $this->keepsThemesByStorefront() ? $this->themesOf(storefront: $storefront) : Theme::query();
    }

    private function activeThemeOf(string $storefront): ?Theme
    {
        return $this->themesOf(storefront: $storefront)->where('is_active', true)->orderBy('id')->first();
    }

    /** The themes of a storefront: those of the default storefront include the ones that name no country. */
    public function themesOf(string $storefront): Builder
    {
        $default = $this->defaultStorefront();

        return Theme::query()->when(
            $storefront === $default,
            fn (Builder $themes) => $themes->where(fn (Builder $own) => $own->whereNull(self::COLUMN)->orWhere(self::COLUMN, $default)),
            fn (Builder $themes) => $themes->where(self::COLUMN, $storefront),
        );
    }

    private function defaultStorefront(): string
    {
        return StorefrontResolver::fromConfig()->defaultCountry();
    }

    /** The storefront whose themes a request of the shop is served: its own while themes are kept by storefront, and otherwise the default one, which every storefront shows. */
    public function storefrontServedTo(): string
    {
        return $this->keepsThemesByStorefront() ? $this->requestStorefront() : $this->defaultStorefront();
    }

    /** The storefront the request is served from. While storefronts are off the only storefront is the default one, whatever a payment callback bound the request to: the page caches key on it the same way. */
    private function requestStorefront(): string
    {
        return StorefrontResolver::fromConfig()->isEnabled() ? StorefrontContext::current()->storefront : $this->defaultStorefront();
    }

    private function columnReady(): bool
    {
        $answer = $this->columnAnswer;
        if ($answer !== null && ($answer['value'] || time() - $answer['at'] < self::NEGATIVE_ANSWER_SECONDS)) {
            return $answer['value'];
        }

        $ready = Schema::hasColumn(self::TABLE, self::COLUMN);
        $this->columnAnswer = ['value' => $ready, 'at' => time()];

        return $ready;
    }
}
