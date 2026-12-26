<?php

namespace App\Services\Theme;

use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\AuditLogger;
use App\Services\Theme\Experience\ExperienceResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orchestrates the theme lifecycle (Phase 1.1): resolve effective settings, publish a version
 * atomically, and duplicate a version into a fresh draft (for editing / revisions).
 *
 * Publish and duplicate are transactional and non-destructive; settings resolution is a pure
 * deep-merge of baseline defaults with a version's overrides, so it is unit-testable without a DB.
 */
class ThemeManager
{
    /** Baseline theme configuration. A version's `settings` override any subset of these. */
    public function defaultSettings(): array
    {
        return [
            'branding' => [
                'logo' => null, 'mobile_logo' => null, 'favicon' => null,
                'logo_width' => 140, 'logo_height' => 40,
            ],
            // The storefront's design language: a violet -> blue gradient on a light, tinted
            // canvas. Every one of these is editable in Theme Settings; they are only the
            // starting point a fresh theme publishes with.
            'colors' => [
                'primary' => '#7B3FE4', 'secondary' => '#26ABF2', 'accent' => '#BF23CD',
                'background' => '#ffffff', 'surface' => '#F7F5FD', 'text' => '#14082E',
                'muted_text' => '#8B84A3', 'border' => '#E4DFF2',
                'success' => '#1E9E5A', 'warning' => '#d97706', 'error' => '#E23A3A',
            ],
            'typography' => [
                'heading_font' => 'inherit', 'body_font' => 'inherit',
                'heading_font_ar' => 'inherit', 'body_font_ar' => 'inherit',
                'base_font_size' => 16, 'line_height' => 1.6,
            ],
            'layout' => [
                'container_width' => 1200, 'page_spacing' => 24, 'border_radius' => 8,
                'button_style' => 'rounded', 'input_style' => 'outline', 'card_style' => 'shadow',
            ],
        ];
    }

    /**
     * Effective settings for a version: the defaults, the shared identity a theme of another storefront inherits (the settings of the default storefront's published theme, F-12) and the
     * version's own overrides, each laid over the one before. `$channel` is the surface the settings are for, the website or the apps.
     */
    public function resolveSettings(?ThemeVersion $version, string $channel = ThemeVersion::CHANNEL_WEB): array
    {
        [$own, $shared] = $this->ownAndShared(version: $version, channel: $channel);
        $looks = app(ExperienceResolver::class);

        return $looks->layOver(
            settings: $this->deepMerge($this->deepMerge($this->defaultSettings(), $shared), $own),
            experience: $looks->resolve(own: ExperienceResolver::lookIn($own), shared: ExperienceResolver::lookIn($shared), channel: $channel, olderColors: ExperienceResolver::olderColorsIn($own)),
        );
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function ownAndShared(?ThemeVersion $version, string $channel): array
    {
        $own = $version?->settings ?? [];

        return [is_array($own) ? $own : [], app(StorefrontThemeResolver::class)->sharedIdentityBeneath(version: $version, channel: $channel)];
    }

    /** Create a theme together with an initial empty draft version. */
    public function createTheme(array $attributes, array $settings = []): Theme
    {
        return DB::transaction(function () use ($attributes, $settings) {
            $theme = Theme::create($attributes);
            ThemeVersion::create([
                'theme_id' => $theme->id,
                'label'    => 'Initial draft',
                'status'   => ThemeVersion::STATUS_DRAFT,
                'settings' => $settings ?: null,
            ]);

            // Home, header and footer exist for every theme from the moment it does — the clients
            // ask for them by name, so they are the engine's guarantee rather than the merchant's
            // first chore.
            app(ExperiencePageService::class)->ensureSystemPages($theme);

            return $theme->refresh();
        });
    }

    /**
     * Make a theme the single active one (deactivates all others). Atomic. While themes are kept by storefront, the single active one of ITS storefront: the
     * active theme of every other storefront stays as it is.
     */
    public function activate(Theme $theme): Theme
    {
        $activated = DB::transaction(function () use ($theme) {
            app(StorefrontThemeResolver::class)->themesSharingStorefrontWith(theme: $theme)
                ->where('id', '!=', $theme->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            // Read again before the flag is set: an instance loaded while this theme was the active one
            // holds is_active already true, so the save would find nothing dirty and write nothing,
            // leaving the storefront with no active theme at all now the others are deactivated.
            $theme->refresh();
            $theme->is_active = true;
            $theme->save();

            return $theme->refresh();
        });

        // AFTER the commit, and BOTH caches: flushing inside the transaction let a request racing
        // the commit re-cache the old theme, and forgetting only the web renderer left every
        // installed app on the previous theme for a full delivery TTL. While themes are kept by
        // storefront, only the copies of the storefront this theme is for go stale (F-02).
        $themes = app(StorefrontThemeResolver::class);
        $storefronts = $themes->storefrontsAffectedBy(theme: $activated);
        // After the commit of whoever asked, which is this one unless it runs inside a transaction of its own (F-048).
        DB::afterCommit(static function () use ($storefronts): void {
            app(StorefrontThemeRenderer::class)->flush(storefronts: $storefronts);
            app(ThemeDelivery::class)->flush(storefronts: $storefronts);
        });

        // After the commit, like every audit line here: a rolled-back activation never happened,
        // and the trail must not say otherwise.
        app(AuditLogger::class)->record(action: 'theme.activated', subject: $activated, context: $themes->auditContextOf(theme: $activated) ?: null);

        return $activated;
    }

    /** Takes the theme of a storefront out of sight, so that storefront wears the shared one again. Nothing of the theme is lost, and the shared theme itself is never taken away. */
    public function returnToTheShared(Theme $theme): bool
    {
        $themes = app(StorefrontThemeResolver::class);
        if (!$themes->mayReturnToTheShared(theme: $theme)) {
            return false;
        }

        $theme->is_active = false;
        $theme->save();
        $storefronts = $themes->storefrontsAffectedBy(theme: $theme);
        DB::afterCommit(static function () use ($storefronts): void {
            app(StorefrontThemeRenderer::class)->flush(storefronts: $storefronts);
            app(ThemeDelivery::class)->flush(storefronts: $storefronts);
        });
        app(AuditLogger::class)->record(action: 'theme.returned_to_shared', subject: $theme, context: $themes->auditContextOf(theme: $theme) ?: null);

        return true;
    }

    /** Publish a version: previous published version of the same theme is archived. Atomic. */
    /**
     * Puts a version live.
     *
     * `$channel` is null for every caller that has one today, and null means BOTH the website and the apps: the behaviour, the archiving
     * and the cache flushes are then byte for byte what they were. Naming `web` or `app` publishes for that channel alone (F-02), so a
     * shop can put a redesign on its website and leave its apps on the design they have until their release goes out -- and it does
     * anything only while `gcc.theme.publish_per_channel` is on, because the live-version lookup ignores the column otherwise and a
     * channel-only publish would then go live everywhere.
     */
    public function publish(ThemeVersion $version, ?string $changeNote = null, ?string $channel = null): ThemeVersion
    {
        // A channel is also ignored before the column exists: a deploy is not atomic with its migrations, and a publish that recorded a
        // channel the lookup cannot read would go live on both surfaces while reading as one channel's alone.
        $channel = $this->publishesPerChannel()
            && in_array($channel, ThemeVersion::CHANNELS, true)
            && Schema::hasColumn($version->getTable(), 'published_channel')
                ? $channel
                : null;

        $published = DB::transaction(function () use ($version, $changeNote, $channel) {
            // What the OTHER surface is serving as this publish begins -- so it goes on serving it. A shop's ordinary starting state is
            // ONE design live everywhere, and that version is what the other surface is being served: archiving it on the way past would
            // leave that surface with no live version at all, which is the opposite of "leave the apps on the design they have". It is
            // narrowed to the other channel instead. Where that channel already has a version of its own, the one published for both was
            // serving nobody else and is archived as before.
            $narrowed = $channel === null ? null : ThemeVersion::query()
                ->where('theme_id', $version->theme_id)
                ->where('id', '!=', $version->id)
                ->liveFor($this->theOtherChannel($channel))
                ->first();
            $narrowed = $narrowed?->published_channel === null ? $narrowed : null;

            // What this publish replaces. For a publish of BOTH that is every other published version, as it always was. For a publish of
            // ONE channel it is the version live on that channel and the version live on both -- the one live on the OTHER channel is
            // deliberately left alone, which is the whole point.
            ThemeVersion::query()
                ->where('theme_id', $version->theme_id)
                ->where('status', ThemeVersion::STATUS_PUBLISHED)
                ->where('id', '!=', $version->id)
                ->when($channel !== null, fn ($query) => $query
                    ->when($narrowed !== null, fn ($kept) => $kept->where('id', '!=', $narrowed->id))
                    ->where(function ($replaced) use ($channel): void {
                        $replaced->whereNull('published_channel')->orWhere('published_channel', $channel);
                    }))
                ->update(['status' => ThemeVersion::STATUS_ARCHIVED]);

            $narrowed?->forceFill(['published_channel' => $this->theOtherChannel((string) $channel)])->save();

            $version->status = ThemeVersion::STATUS_PUBLISHED;
            $version->published_at = now();

            if (Schema::hasColumn($version->getTable(), 'published_channel')) {
                $version->published_channel = $channel;
            }

            // What this publish was for, in the merchant's words. Written here rather than on the
            // draft so the note describes what went live, and only when the column exists — a
            // deploy is not atomic with its migrations.
            $note = is_string($changeNote) ? trim($changeNote) : '';
            if ($note !== '' && Schema::hasColumn($version->getTable(), 'change_note')) {
                $version->change_note = mb_substr($note, 0, 300);
            }

            $version->save();

            // Whatever goes live is registered in Promotion -> Banners (blocks composed before the
            // smart link included), so Banner Setup always lists what the storefront shows.
            app(ThemeBannerLink::class)->syncVersion($version);

            // Stamp the revision and checksum a client syncs against INSIDE the publishing
            // transaction: a version must never be observable as live without an addressable
            // revision, or a phone would be told to refetch a page it cannot identify.
            app(ThemeDelivery::class)->stampVersion($version);

            // Both caches: the storefront's rendered structure and the app's negotiated payloads.


            return $version->refresh();
        });

        // Flushed AFTER the commit, never inside it: a request racing the commit could re-cache
        // the pre-publish page, and it would then be served for a full TTL. While themes are kept
        // by storefront, a publish for one storefront leaves the cached pages of the others alone.
        $themes = app(StorefrontThemeResolver::class);
        $theme = $themes->keepsThemesByStorefront() ? $published->theme : null;
        $storefronts = $theme === null ? null : $themes->storefrontsAffectedBy(theme: $theme);

        // A publish for ONE channel flushes that channel's cache and leaves the other's alone: an app still serving the previous design
        // must not be told to refetch, and a website still serving it must not be emptied. With no channel both are flushed, as always. The
        // renderer is asked either way, because it holds a copy of a page for each surface and drops the one that is named.
        //
        // The commit is the outermost one: an act of the platform app publishes inside the transaction that also holds its line of the audit trail, and a
        // cache emptied before that one ends would be filled again from the version it replaces (F-048).
        //
        // Announced AFTER the commit, never inside it: a client woken by the beacon must find the
        // new revision, and a rolled-back transaction must announce nothing. The beacon's topic is
        // global on purpose (see ThemeSyncBeacon), so the markets this publish is for travel in the
        // payload instead: a client of another market can then ignore a revision that is not its own.
        // The beacon wakes the APPS, so a publish for the website alone does not sound it: a phone woken by it would fetch a design that
        // is not live for it.
        DB::afterCommit(static function () use ($storefronts, $channel, $published): void {
            app(StorefrontThemeRenderer::class)->flush(storefronts: $storefronts, channel: $channel);

            if ($channel !== ThemeVersion::CHANNEL_WEB) {
                app(ThemeDelivery::class)->flush(storefronts: $storefronts);
                app(ThemeSyncBeacon::class)->announce(revision: (int) ($published->revision ?: 1), storefronts: $storefronts);
            }
        });

        // A storefront that serves no theme yet is served this one from its first publish on. Where another is served, choosing between them stays an act of its own.
        $theme ??= $published->theme;
        if ($theme !== null && !$themes->themesSharingStorefrontWith(theme: $theme)->where('is_active', true)->exists()) {
            $this->activate($theme);
        }

        // The system-wide trail (spec §49). Publishing is the action that changes what every
        // customer sees, so it is the one that must always answer "who, and when".
        app(AuditLogger::class)->record(
            action: 'theme.published',
            subject: $published,
            after: array_filter([
                'revision' => $published->revision,
                'label' => $published->label,
                'change_note' => $published->change_note ?? null,
                // Said in the trail, because "the website only" and "everywhere" are different acts.
                'published_channel' => $channel,
            ], static fn ($value) => $value !== null),
            context: ['theme_id' => $published->theme_id] + ($theme === null ? [] : $themes->auditContextOf(theme: $theme)),
        );

        return $published;
    }

    /** Whether a version may be published for one channel at a time (F-02). Off as it ships, and then every publish is for both. */
    private function publishesPerChannel(): bool
    {
        return app(StorefrontThemeResolver::class)->publishesEachSurfaceApart();
    }

    private function theOtherChannel(string $channel): string
    {
        return $channel === ThemeVersion::CHANNEL_WEB ? ThemeVersion::CHANNEL_APP : ThemeVersion::CHANNEL_WEB;
    }

    /** Duplicate a version (with its sections + blocks) into a new draft. */
    public function createDraftFrom(ThemeVersion $source, ?string $label = null): ThemeVersion
    {
        return DB::transaction(function () use ($source, $label) {
            $draft = ThemeVersion::create([
                'theme_id'            => $source->theme_id,
                'label'               => $label ?? ('Draft of #' . $source->id),
                'status'              => ThemeVersion::STATUS_DRAFT,
                'settings'            => $source->settings,
                'based_on_version_id' => $source->id,
            ]);

            foreach ($source->sections()->with('blocks')->get() as $section) {
                $newSection = ThemeSection::create([
                    'theme_version_id' => $draft->id,
                    'page'             => $section->page,
                    'type'             => $section->type,
                    'sort_order'       => $section->sort_order,
                    'is_visible'       => $section->is_visible,
                    'settings'         => $section->settings,
                    // The SAME uuid, deliberately: a draft's copy of a section is the same logical
                    // section, and clients key per-section state and checksums by this identity.
                    // Schedules and targeting travel too — a Ramadan schedule that silently
                    // vanished on the next edit would be worse than no scheduling at all.
                    ...$section->copyableDeliveryRules(keepUuid: true),
                ]);

                foreach ($section->blocks as $block) {
                    ThemeBlock::create([
                        'theme_section_id' => $newSection->id,
                        'type'             => $block->type,
                        'sort_order'       => $block->sort_order,
                        'is_visible'       => $block->is_visible,
                        'settings'         => $block->settings,
                    ]);
                }
            }

            return $draft;
        });
    }

    /**
     * Restore a previous version by copying it into a NEW draft (Phase 1 "restore revision").
     *
     * Deliberately non-destructive: it never mutates or deletes the archived version, and never
     * publishes directly. The merchant reviews the restored draft and publishes it explicitly, so a
     * mis-clicked restore can't change the live storefront.
     */
    public function restoreVersion(ThemeVersion $source): ThemeVersion
    {
        $draft = $this->createDraftFrom($source, self::labelOfARestored(versionId: (int) $source->id));

        $themes = app(StorefrontThemeResolver::class);
        $theme = $themes->keepsThemesByStorefront() ? $source->theme : null;

        app(AuditLogger::class)->record(
            action: 'theme.restored',
            subject: $draft,
            context: ['restored_from_version_id' => $source->id, 'theme_id' => $source->theme_id] + ($theme === null ? [] : $themes->auditContextOf(theme: $theme)),
        );

        return $draft;
    }

    public static function labelOfARestored(int $versionId): string
    {
        return 'Restored from #' . $versionId;
    }

    /** Version history for a theme, newest first — what the revision list renders. */
    public function versionHistory(int $themeId, int $limit = 30): \Illuminate\Support\Collection
    {
        return ThemeVersion::query()
            ->where('theme_id', $themeId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'label', 'status', 'based_on_version_id', 'published_at', 'created_at']);
    }

    /** The published version of the currently active theme a draft is started from, if any. */
    public function activeThemePublishedVersion(): ?ThemeVersion
    {
        $themes = app(StorefrontThemeResolver::class);

        return $themes->versionToEditFrom(theme: $themes->activeTheme());
    }

    /** Deep-merge $override into $base; associative sub-arrays merge, everything else overrides. */
    private function deepMerge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && $this->isAssoc($base[$key])) {
                $base[$key] = $this->deepMerge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
        return $base;
    }

    private function isAssoc(array $arr): bool
    {
        if ($arr === []) {
            return true;
        }
        return array_keys($arr) !== range(0, count($arr) - 1);
    }
}
