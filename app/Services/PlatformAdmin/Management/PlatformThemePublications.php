<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\Theme;
use App\Models\ThemeVersion;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\PublishValidator;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePermissionService;

/**
 * What turns a draft of a market's theme into what its customers see, and what brings an earlier version back (F-048), through the theme manager of the
 * panel and its last check before a publish.
 *
 * A publish names the draft that was read, as it was read, and the versions customers were seeing then: a draft or a published version somebody changed
 * meanwhile is refused with what stands now. **An earlier version comes back as a new draft**, as in the panel, so that it is looked at before customers
 * get it; the draft that stood is kept among the versions.
 *
 * **A market without a theme of its own is served the default market's**, so a publish of that one changes them all: it says which markets see it, and it is
 * published only by an operator who sees every one of them, and whose role publishes in each.
 */
final class PlatformThemePublications
{
    public const NOT_READY = 'theme_is_not_ready_to_publish';

    public const NOT_PUBLISHED_APART = 'website_and_apps_are_published_together';

    public const IS_THE_DRAFT = 'version_is_the_draft_already';

    public const SEEN_ELSEWHERE = 'theme_is_seen_in_markets_that_are_not_yours';

    public function __construct(
        private readonly PlatformThemes $themes,
        private readonly StorefrontThemeResolver $resolver,
        private readonly ThemeManager $manager,
        private readonly PublishValidator $validator,
        private readonly ThemePermissionService $permissions,
        private readonly ThemeDraftHistory $history,
    ) {
    }

    /** @return array<string, mixed> what a publish would change: the draft as it is, what customers see now, and what the last check says of it */
    public function read(PlatformAdminPrincipal $principal, string $market): array
    {
        $theme = $this->themes->themeOf(market: $market);
        $draft = $this->themes->draftOf(theme: $theme);
        $markets = $this->marketsServed(theme: $theme);
        $findings = $draft === null ? ['blocking' => [], 'warnings' => []] : $this->validator->inspect(version: $draft);

        return [
            'theme' => ['id' => (int) $theme->id, 'name' => (string) $theme->name],
            'draft' => $draft === null ? null : $this->themes->version(version: $draft) + ['stamp' => $this->history->stampOf(version: $draft)],
            'live' => array_map(fn (?ThemeVersion $version): ?array => $version === null ? null : $this->themes->version(version: $version), $this->liveOf(theme: $theme)),
            'markets' => $markets,
            'may_publish' => array_diff($markets, $principal->markets) === [],
            'surfaces' => $this->resolver->publishesEachSurfaceApart() ? ThemeVersion::CHANNELS : [],
            'blocking' => array_map(self::said(...), $findings['blocking']),
            'warnings' => array_map(self::said(...), $findings['warnings']),
        ];
    }

    /**
     * @param array<string, int|null> $seen the version of each surface customers were seeing when the person decided
     * @param string|null $surface the website or the apps alone, where they are published apart; null for both
     *
     * @return array{answer: array<string, mixed>, before: array<string, int|null>, after: array<string, int|null>}
     */
    public function publish(PlatformAdminPrincipal $principal, string $market, int $draftId, string $stamp, array $seen, ?string $surface, ?string $note): array
    {
        $theme = $this->held(market: $market);
        $this->refuseUnless(isAllowed: $this->permissions->canPublishTheme(theme: $theme), permission: ThemePermissionService::PUBLISH);

        $markets = $this->marketsServed(theme: $theme);

        if (array_diff($markets, $principal->markets) !== []) {
            throw PlatformAdminApiException::notPossible(reason: self::SEEN_ELSEWHERE);
        }

        $this->refuseUnless(isAllowed: $markets === [] || $this->permissions->canPublish(countries: $markets), permission: ThemePermissionService::PUBLISH);

        if ($surface !== null && !$this->resolver->publishesEachSurfaceApart()) {
            throw PlatformAdminApiException::notPossible(reason: self::NOT_PUBLISHED_APART);
        }

        $live = $this->idsOf(live: $this->liveOf(theme: $theme));
        $asked = $surface === null ? array_fill_keys(ThemeVersion::CHANNELS, $draftId) : [$surface => $draftId];

        if (array_intersect_assoc($asked, $live) !== $asked) {
            $this->publishTheDraft(market: $market, draftId: $draftId, stamp: $stamp, seen: $seen, live: $live, surface: $surface, note: $note);
        }

        return ['answer' => $this->read(principal: $principal, market: $market), 'before' => $live, 'after' => $this->idsOf(live: $this->liveOf(theme: $theme->refresh()))];
    }

    /**
     * Keeps the draft as it is under a name, and goes on in a copy of it.
     *
     * @return array<string, mixed>
     */
    public function keep(string $market, int $draftId, string $stamp, string $name): array
    {
        $theme = $this->held(market: $market);
        $this->refuseUnless(isAllowed: $this->permissions->canEditTheme(theme: $theme), permission: ThemePermissionService::EDIT);
        $draft = $this->themes->draftOf(theme: $theme) ?? throw PlatformAdminApiException::notFound(what: 'theme_draft');

        if ($this->isKeptAlready(draft: $draft, keptId: $draftId, stamp: $stamp, name: $name)) {
            return $this->themes->stamped(draft: $draft) + ['kept_version_id' => $draftId];
        }

        $this->refuseAnotherDraft(draft: $draft, draftId: $draftId, stamp: $stamp);
        $goesOn = $this->manager->createDraftFrom(source: $draft, label: $draft->label);
        $draft->update(['label' => $name]);

        return $this->themes->stamped(draft: $goesOn) + ['kept_version_id' => $draftId];
    }

    /**
     * @param int|null $seenDraftId the draft that stood when the person decided, null where there was none
     *
     * @return array{answer: array<string, mixed>, before: ?int, after: int}
     */
    public function restore(string $market, int $versionId, ?int $seenDraftId): array
    {
        $theme = $this->held(market: $market);
        $this->refuseUnless(isAllowed: $this->permissions->canRestoreTheme(theme: $theme), permission: ThemePermissionService::RESTORE);
        $source = ThemeVersion::query()->where('theme_id', $theme->id)->find($versionId) ?? throw PlatformAdminApiException::notFound(what: 'theme_version');
        $draft = $this->themes->draftOf(theme: $theme);

        if ($draft !== null && $draft->id > (int) $seenDraftId && $draft->based_on_version_id === $versionId && $draft->label === ThemeManager::labelOfARestored(versionId: $versionId)) {
            return ['answer' => $this->themes->stamped(draft: $draft), 'before' => (int) $draft->id, 'after' => (int) $draft->id];
        }

        if ($draft?->id !== $seenDraftId) {
            throw PlatformAdminApiException::changedMeanwhile(what: 'theme_draft_in_use', current: ['draft_id' => $draft?->id]);
        }

        if ($draft?->id === $source->id) {
            throw PlatformAdminApiException::notPossible(reason: self::IS_THE_DRAFT);
        }

        $restored = $this->manager->restoreVersion(source: $source);

        return ['answer' => $this->themes->stamped(draft: $restored), 'before' => $seenDraftId, 'after' => (int) $restored->id];
    }

    /**
     * @param array<string, int|null> $seen
     * @param array<string, int|null> $live
     */
    private function publishTheDraft(string $market, int $draftId, string $stamp, array $seen, array $live, ?string $surface, ?string $note): void
    {
        $draft = $this->themes->editable(market: $market, forWriting: true);
        $this->refuseAnotherDraft(draft: $draft, draftId: $draftId, stamp: $stamp);

        if (array_intersect_key($seen, $live) !== $live) {
            throw PlatformAdminApiException::changedMeanwhile(what: 'theme_version', current: ['live' => $live]);
        }

        $blocking = $this->validator->inspect(version: $draft)['blocking'];
        if ($blocking !== []) {
            throw PlatformAdminApiException::notPossible(reason: self::NOT_READY, extra: ['blocking' => count($blocking)]);
        }

        $this->manager->publish(version: $draft, changeNote: $note, channel: $surface);
    }

    /** @throws PlatformAdminApiException when what was read is not the draft any more, or not as it was */
    private function refuseAnotherDraft(ThemeVersion $draft, int $draftId, string $stamp): void
    {
        $now = $this->history->stampOf(version: $draft);

        if ((int) $draft->id !== $draftId || !hash_equals($now, $stamp)) {
            throw PlatformAdminApiException::themeDraftChanged(stamp: $now);
        }
    }

    private function isKeptAlready(ThemeVersion $draft, int $keptId, string $stamp, string $name): bool
    {
        $kept = $draft->based_on_version_id === $keptId ? ThemeVersion::query()->find($keptId) : null;

        return $kept !== null && $kept->label === $name && hash_equals($this->history->stampOf(version: $kept), $stamp);
    }

    /** The market's theme, held until the act is over: two people cannot publish, keep or restore in it at once. */
    private function held(string $market): Theme
    {
        return Theme::query()->lockForUpdate()->findOrFail($this->themes->themeOf(market: $market)->id);
    }

    /**
     * The open markets whose customers are served this theme: its own, and for the default market's every one without a theme of its own. While the default
     * market has no theme in use those are served none, and its theme is the one they will get.
     *
     * @return list<string>
     */
    private function marketsServed(Theme $theme): array
    {
        if (!$this->resolver->keepsThemesByStorefront()) {
            return array_column(StorefrontResolver::fromConfig()->activeStorefronts(), 'country');
        }

        $isTheDefaults = $this->resolver->storefrontOf(theme: $theme) === StorefrontResolver::fromConfig()->defaultCountry();
        $served = array_filter($this->resolver->servedByStorefront(), static fn (array $storefront): bool => $storefront['theme']?->is($theme) ?? $isTheDefaults);

        return array_values(array_column($served, 'country'));
    }

    /** @return array<string, ThemeVersion|null> what each surface of the market serves of its own theme */
    private function liveOf(Theme $theme): array
    {
        return array_map(fn (string $channel): ?ThemeVersion => $this->resolver->versionLiveFor(channel: $channel, theme: $theme), array_combine(ThemeVersion::CHANNELS, ThemeVersion::CHANNELS));
    }

    /**
     * @param array<string, ThemeVersion|null> $live
     *
     * @return array<string, int|null>
     */
    private function idsOf(array $live): array
    {
        return array_map(static fn (?ThemeVersion $version): ?int => $version === null ? null : (int) $version->id, $live);
    }

    private function refuseUnless(bool $isAllowed, string $permission): void
    {
        if (!$isAllowed) {
            throw PlatformAdminApiException::panelPermissionMissing(module: $permission);
        }
    }

    /**
     * @param array<string, mixed> $finding
     *
     * @return array{section_id: ?int, page: string, section: string, reason: string, remedy: string}
     */
    private static function said(array $finding): array
    {
        return [
            'section_id' => $finding['section_id'],
            'page' => (string) $finding['page'],
            'section' => translate($finding['label']),
            'reason' => translate($finding['reason_key']),
            'remedy' => translate($finding['fix_key']),
        ];
    }
}
