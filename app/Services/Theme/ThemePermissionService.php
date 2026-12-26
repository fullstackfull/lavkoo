<?php

namespace App\Services\Theme;

use App\Models\ExperiencePage;
use App\Models\Theme;
use App\Models\ThemeAsset;
use App\Models\ThemeVersion;
use App\Services\Staff\StaffMarketScreens;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Throwable;

/**
 * Separate view / edit / publish permissions for the theme system (Phase 1 security requirement).
 *
 * The spec asks for these to be distinct because they carry very different risk: viewing a theme is
 * harmless, editing a draft is recoverable, but PUBLISHING changes the live storefront for every
 * customer. A single "themes" permission would let anyone who can tweak a colour also push it live.
 *
 * It layers on the existing admin RBAC rather than inventing a parallel system: the coarse
 * `themes_and_addons` module grant is still required (enforced by route middleware), and these
 * finer capabilities are read from the role's module_access. A role that predates this feature and
 * simply has the module keeps view+edit, so nothing breaks for existing admins — but publishing is
 * granted explicitly.
 *
 * The capabilities say WHAT an employee may do. Until F-15 nothing said WHERE, so an employee scoped
 * to the Emirati market who held `theme_publish` could publish, restore, activate or delete the
 * SAUDI storefront's theme: the capability answered yes and no code compared the theme with a
 * market. {@see mayWorkOn()} is that second half, and it is deliberately a separate question rather
 * than folded into {@see can()} — most callers of `can()` hold no theme, and a check that silently
 * passes when it has nothing to judge is worse than no check.
 *
 * An employee whose countries name roles of their own (g:254) holds a capability where the role of the
 * country holds it as well, so `can()` asks for the storefront this request works on: publishing the
 * Kuwaiti theme needs the publish permission of Kuwait, whatever the role of Riyadh allows.
 */
class ThemePermissionService
{
    public const VIEW    = 'theme_view';
    public const EDIT    = 'theme_edit';
    public const PUBLISH = 'theme_publish';

    /**
     * Two capabilities that are edits with a wider blast radius than editing one section.
     *
     * Restoring replaces the draft somebody may be part-way through composing, and the global
     * styles are the colours and type of every page at once. Neither changes what customers see
     * until a publish, which is why they sit beside EDIT rather than beside PUBLISH — but a shop
     * that wants a junior staff member arranging sections without repainting the whole storefront
     * needs them to be separable, and they were not.
     */
    public const RESTORE = 'theme_restore';
    public const STYLES  = 'theme_styles';

    /** The coarse module that already gates the theme routes. */
    private const MODULE = 'themes_and_addons';

    public function __construct(
        private readonly StorefrontThemeResolver $themes,
        private readonly ThemeStorefrontSelection $reach,
        private readonly StaffModuleAccess $access,
    ) {
    }

    /**
     * Whether the signed-in employee may work on this theme AT ALL, whatever capability they hold: it is a theme of a market they hold.
     *
     * True of every theme while themes do not belong to storefronts, and for every employee the staff country scopes do not restrict —
     * the master admin, an employee with no scope row, and everybody while that switch is off. A theme that does not exist is never
     * workable, so a caller that could not load one gets a no rather than a yes by default.
     */
    public function mayWorkOn(?Theme $theme): bool
    {
        if (!$this->themes->keepsThemesByStorefront()) {
            return $theme !== null;
        }

        return $theme !== null && $this->reach->mayReach($this->themes->storefrontOf(theme: $theme));
    }

    /**
     * The same question asked of whatever a screen has in hand -- a theme, a version, an asset or a page of the experience -- where READING
     * the theme may itself fail.
     *
     * The schedule path is deliberately resilient to a theme read that throws (`StorefrontThemeScheduledPublishTest`: the schedule is
     * still stored, and its audit line simply names no storefront), so a guard that made that read load-bearing would turn a tolerated
     * failure into a 500. A market that cannot be read is not a market an employee can be judged against: an employee the scopes do not
     * restrict is not being judged at all and proceeds exactly as before, and a restricted one is refused, because failing OPEN there
     * would hand them every market the moment a theme read failed. The exception is not reported here -- the write path that follows
     * reports it once, and reporting the same failure twice buys nothing.
     */
    public function mayWorkOnTheThemeOf(Theme|ThemeVersion|ThemeAsset|ExperiencePage|null $subject): bool
    {
        try {
            $theme = $subject instanceof Theme ? $subject : $subject?->theme;
        } catch (Throwable) {
            return !$this->reach->restrictsTheSignedInEmployee();
        }

        return $this->mayWorkOn($theme instanceof Theme ? $theme : null);
    }

    /** The verbs F-15 names and the one of the look, each asked of one theme: the capability in the market the theme is of, whatever the request says it works on, and the market together. */
    public function canEditTheme(?Theme $theme): bool
    {
        return $this->mayWorkOn($theme) && $this->canEdit(countries: [$this->themes->storefrontOf(theme: $theme)]);
    }

    public function canPublishTheme(?Theme $theme): bool
    {
        return $this->mayWorkOn($theme) && $this->canPublish(countries: [$this->themes->storefrontOf(theme: $theme)]);
    }

    public function canRestoreTheme(?Theme $theme): bool
    {
        return $this->mayWorkOn($theme) && $this->canRestore(countries: [$this->themes->storefrontOf(theme: $theme)]);
    }

    public function canManageStylesOfTheme(?Theme $theme): bool
    {
        return $this->mayWorkOn($theme) && $this->canManageStyles(countries: [$this->themes->storefrontOf(theme: $theme)]);
    }

    /**
     * The master admin (role 1) keeps full access, consistent with the rest of the panel.
     *
     * @param list<string> $countries the markets the thing itself says it is for, as a campaign does; none when the request says it
     */
    public function can(string $capability, array $countries = []): bool
    {
        $admin = auth('admin')->user();

        return $this->access->inEveryOneOf(
            admin: $admin,
            countries: $countries !== [] ? $countries : $this->countriesOfTheWork(admin: $admin),
            permissions: self::holding(capability: $capability),
        );
    }

    /** @return list<Closure(list<string>): bool> the question {@see StaffModuleAccess} asks of each role */
    private static function holding(string $capability): array
    {
        return [static fn (array $granted): bool => self::roleHolds(capability: $capability, granted: $granted)];
    }

    /**
     * Whether one role holds a capability. An explicit grant always wins.
     *
     * Backward compatibility: an existing role holding the module keeps everything it could do before
     * this feature — which is everything except publishing. Pushing to the live storefront must be
     * granted deliberately; restoring and restyling could already be done by anyone with the module,
     * and taking that away from existing roles would be a silent regression dressed as security.
     *
     * @param list<string> $granted
     */
    private static function roleHolds(string $capability, array $granted): bool
    {
        return in_array($capability, $granted, true)
            || (in_array(self::MODULE, $granted, true) && $capability !== self::PUBLISH);
    }

    /**
     * The countries whose role has to hold a capability for what this request works on: the storefronts of the themes it names, found as
     * the staff scope finds them; the storefront the theme screens are set to, when it names none; the storefront a page of the shop is
     * served from, which is where a draft is previewed. A collection, a segment or an experiment dresses every storefront, so every
     * country of the employee is asked, and so it is for a theme nobody can find.
     *
     * @return list<string> none while no country of theirs names a role: their own role answers alone, as it always did
     */
    private function countriesOfTheWork(mixed $admin): array
    {
        $everyCountry = $this->access->countriesUnderRoles(admin: $admin);
        $request = request();

        if ($everyCountry === []) {
            return [];
        }

        if (StaffModuleAccess::modulesOf(request: $request) === []) {
            return [$this->themes->storefrontServedTo()];
        }

        $named = StaffMarketScreens::worksOnOneStorefront(request: $request) ? StaffMarketScreens::themesNamedBy(request: $request) : null;
        $countries = match (true) {
            $named === null => [],
            $named === [] => [$this->themes->keepsThemesByStorefront()
                ? $this->reach->current(request: $request)
                : StorefrontResolver::fromConfig()->defaultCountry()],
            default => Theme::query()->findMany($named)->map(fn (Theme $theme): string => $this->themes->storefrontOf(theme: $theme))->unique()->values()->all(),
        };

        return $countries === [] ? $everyCountry : $countries;
    }

    public function canView(): bool
    {
        return $this->can(self::VIEW);
    }

    /** @param list<string> $countries the markets what is edited runs in, when it names them itself */
    public function canEdit(array $countries = []): bool
    {
        return $this->can(self::EDIT, $countries);
    }

    /** @param list<string> $countries the markets what is published runs in, when it names them itself */
    public function canPublish(array $countries = []): bool
    {
        return $this->can(self::PUBLISH, $countries);
    }

    /**
     * Whether what is live already may be shown in these markets as well. Nobody was ever asked to publish for that, so an employee none of
     * whose countries names a role still is not; one whose countries do has to hold the permission in each market it reaches.
     *
     * @param list<string> $countries
     */
    public function mayExtendWhatIsLiveTo(array $countries): bool
    {
        return $this->access->countriesHolding(
            admin: auth('admin')->user(),
            countries: $countries,
            permissions: self::holding(capability: self::PUBLISH),
        ) === array_values($countries);
    }

    /** @param list<string> $countries the markets the theme is of, when the request does not say it */
    public function canRestore(array $countries = []): bool
    {
        return $this->can(self::RESTORE, $countries);
    }

    /** @param list<string> $countries the markets the theme is of, when the request does not say it */
    public function canManageStyles(array $countries = []): bool
    {
        return $this->can(self::STYLES, $countries);
    }

    /**
     * Every capability a role can be granted, with the label the role form shows.
     *
     * These were enforced from the day they were written and offered by nothing: the role form had
     * no theme section, so `theme_publish` — the one capability that deliberately does NOT come
     * with the module — could not be granted to anybody. Any admin who was not the master admin
     * could compose a page and never publish it, with no way for anyone to fix that.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            self::VIEW    => 'theme_view_the_builder',
            self::EDIT    => 'theme_edit_pages_and_sections',
            self::PUBLISH => 'theme_publish_to_the_live_storefront',
            self::RESTORE => 'theme_restore_an_older_version',
            self::STYLES  => 'theme_manage_global_styles',
        ];
    }
}
