<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Starters\StarterDefinitions;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\Studio\ThemeLookEditor;
use App\Services\Theme\Studio\ThemeMedia;
use App\Services\Theme\Studio\ThemeParts;
use App\Services\Theme\ThemeAssetService;
use App\Services\Theme\ThemeBuilderService;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePermissionService;
use Closure;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * The changes a phone may make to a DRAFT of a market's theme (F-037). **Nothing here publishes, restores or schedules**, and nothing here writes a row
 * a customer is shown: {@see PlatformPanelHand} puts the request under the rule that only the draft may change.
 *
 * Every change goes through the web editor's own service, and is made on the draft the phone last read: a draft somebody else has changed since is not
 * written over but answered with its new stamp.
 */
final class PlatformThemeDrafts
{
    public const DIRECTIONS = ['undo', 'redo'];

    public const EXISTS = 'theme_draft_is_there_already';

    public const NOTHING_PUBLISHED = 'theme_has_no_published_version';

    public const NOTHING_TO_TRAVEL = 'nothing_to_undo_or_redo';

    public const DOES_NOT_FIT = 'section_does_not_fit_the_page';

    public const CONTRAST = 'colours_cannot_be_read_on_each_other';

    public function __construct(
        private readonly PlatformThemes $themes,
        private readonly StorefrontThemeResolver $resolver,
        private readonly ThemeManager $manager,
        private readonly ThemeBuilderService $builder,
        private readonly ThemePermissionService $permissions,
        private readonly ThemeDraftHistory $history,
        private readonly ThemeLookEditor $look,
        private readonly ThemeAssetService $assets,
        private readonly ThemeMedia $media,
        private readonly SectionRegistry $registry,
        private readonly StarterThemeLibrary $starters,
        private readonly ThemeParts $parts,
    ) {
    }

    /** @return array{draft_id: int, stamp: string, steps: array{undo: int, redo: int}} a draft of what customers see now, as the web editor starts one */
    public function start(string $market): array
    {
        $theme = $this->themes->themeOf(market: $market);
        $this->refuseUnless(isAllowed: $this->permissions->canEditTheme(theme: $theme));

        if ($this->themes->draftOf(theme: $theme) !== null) {
            throw PlatformAdminApiException::notPossible(reason: self::EXISTS);
        }

        $published = $this->resolver->versionToEditFrom(theme: $theme) ?? throw PlatformAdminApiException::notPossible(reason: self::NOTHING_PUBLISHED);

        return $this->themes->stamped(draft: $this->manager->createDraftFrom(source: $published));
    }

    /** @return array<string, mixed> */
    public function travel(string $market, string $stamp, string $direction): array
    {
        $draft = $this->draftAsRead(market: $market, stamp: $stamp);
        $this->refuseUnless(isAllowed: $this->permissions->canManageStylesOfTheme(theme: $draft->theme));
        $moved = $direction === 'redo' ? $this->history->redo(version: $draft) : $this->history->undo(version: $draft);

        if ($moved === null) {
            throw PlatformAdminApiException::notPossible(reason: self::NOTHING_TO_TRAVEL);
        }

        return $this->themes->stamped(draft: $draft->refresh());
    }

    /**
     * Changes the words, pictures and links of a section, or of one card of it. What is not named keeps what it has.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    public function rewrite(string $market, string $stamp, int $sectionId, ?int $cardId, array $fields): array
    {
        return $this->change(market: $market, stamp: $stamp, change: function (ThemeVersion $draft) use ($sectionId, $cardId, $fields): void {
            $section = $this->themes->sectionOf(draft: $draft, sectionId: $sectionId);
            $part = $cardId === null ? $section : $this->themes->cardOf(section: $section, cardId: $cardId);
            $schema = $part instanceof ThemeBlock ? $this->registry->blockSchemaFor($part->type) : $this->registry->ownSchemaFor($part->type);
            $this->refuseFields(fields: array_diff_key($fields, PlatformThemeForm::settable(schema: $schema)), because: 'not a field this can be given here');

            $settings = $fields + ($part->settings ?? []);
            $part instanceof ThemeBlock ? $this->builder->updateBlock(block: $part, settings: $settings) : $this->builder->updateSection(section: $part, settings: $settings);

            $stored = $part->refresh()->settings ?? [];
            $this->refuseFields(
                fields: array_filter($fields, static fn (mixed $sent, string $key): bool => !PlatformThemeForm::wasKept(sent: $sent, stored: $stored[$key] ?? null), ARRAY_FILTER_USE_BOTH),
                because: 'not a value this field takes',
            );
        });
    }

    /**
     * @param list<int> $sectionIds every section of the page, in the order it is to have
     *
     * @return array<string, mixed>
     */
    public function arrange(string $market, string $stamp, string $page, array $sectionIds): array
    {
        return $this->change(market: $market, stamp: $stamp, change: function (ThemeVersion $draft) use ($page, $sectionIds): void {
            $present = ThemeSection::query()->where('theme_version_id', $draft->id)->where('page', $page)->pluck('id')->map(intval(...))->all();

            if (count($sectionIds) !== count($present) || array_diff($present, $sectionIds) !== []) {
                throw PlatformAdminApiException::invalidField(field: 'sections', expected: 'every section of the page, each of them once');
            }

            $this->builder->reorderSections(version: $draft, page: $page, orderedIds: $sectionIds);
        });
    }

    /**
     * Puts a ready-made section on a page of the draft: after the section that is named, or last.
     *
     * @return array<string, mixed> the draft as it is now, and the section that was added
     */
    public function add(string $market, string $stamp, string $page, string $part, ?int $afterId): array
    {
        isset(StarterDefinitions::parts()[$part]) || throw PlatformAdminApiException::notFound(what: 'theme_part');
        $placed = [];
        $done = $this->change(market: $market, stamp: $stamp, change: function (ThemeVersion $draft) use ($market, $page, $part, $afterId, &$placed): void {
            $this->themes->isPageOf(draft: $draft, page: $page) || throw PlatformAdminApiException::invalidField(field: 'page', expected: 'a page of this theme');
            $afterId === null || $this->themes->sectionOf(draft: $draft, sectionId: $afterId);
            $placed = $this->parts->put(version: $draft, page: $page, sections: $this->starters->fromShelf(ready: $part) ?? [], market: $market, after: $afterId)['placed'];

            if ($placed === []) {
                throw PlatformAdminApiException::notPossible(reason: self::DOES_NOT_FIT);
            }
        });

        return $done + ['section_id' => $placed[0]];
    }

    /** @return array<string, mixed> */
    public function show(string $market, string $stamp, int $sectionId, ?int $cardId, bool $isVisible): array
    {
        return $this->change(market: $market, stamp: $stamp, change: function (ThemeVersion $draft) use ($sectionId, $cardId, $isVisible): void {
            $section = $this->themes->sectionOf(draft: $draft, sectionId: $sectionId);
            $cardId === null
                ? $this->builder->setSectionVisibility(section: $section, visible: $isVisible)
                : $this->builder->setBlockVisibility(block: $this->themes->cardOf(section: $section, cardId: $cardId), visible: $isVisible);
        });
    }

    /**
     * Repaints the draft within the settings a phone is offered. A colour that would make something unreadable is refused and nothing of it is kept;
     * what was unreadable before is not the fault of this change and does not stop it.
     *
     * @param array<string, array<string, mixed>> $changes
     *
     * @return array<string, mixed>
     */
    public function repaint(string $market, string $stamp, array $changes): array
    {
        return $this->change(market: $market, stamp: $stamp, change: function (ThemeVersion $draft) use ($changes): void {
            $this->refuseUnless(isAllowed: $this->permissions->canManageStylesOfTheme(theme: $draft->theme));
            $this->refuseLookFields(changes: $changes);

            $before = $this->look->read(version: $draft);
            $after = $this->look->save(version: $draft, look: array_replace_recursive((array) $before['own'], $changes));
            $worse = $this->newlyUnreadable(before: $before, after: $after);

            if ($worse !== []) {
                throw PlatformAdminApiException::notPossible(reason: self::CONTRAST, extra: ['contrast' => $worse]);
            }
        });
    }

    /**
     * Adds a picture to the library of this market's theme. It is shown nowhere until a draft names it.
     *
     * @return array<string, mixed>
     */
    public function keepPicture(PlatformAdminPrincipal $principal, string $market, UploadedFile $picture, ?string $label): array
    {
        $theme = $this->themes->themeOf(market: $market);
        $this->refuseUnless(isAllowed: $this->permissions->canEditTheme(theme: $theme));
        $kept = $this->assets->upload(theme: $theme, file: $picture, label: $label, adminId: $principal->adminId());

        if ($kept['asset'] === null) {
            throw PlatformAdminApiException::notPossible(reason: (string) ($kept['error'] ?? 'the_upload_failed'));
        }

        return $this->themes->picture(described: $this->media->described(asset: $kept['asset']));
    }

    /**
     * One change, on the draft the phone read, as one step that can be undone. What is refused leaves neither a change nor a step.
     *
     * @param Closure(ThemeVersion): void $change
     *
     * @return array{draft_id: int, stamp: string, steps: array{undo: int, redo: int}}
     */
    private function change(string $market, string $stamp, Closure $change): array
    {
        $draft = $this->draftAsRead(market: $market, stamp: $stamp);
        $this->refuseUnless(isAllowed: $this->permissions->canEditTheme(theme: $draft->theme) && $this->builder->isEditable(version: $draft));
        $trail = $this->history->remember(version: $draft);

        try {
            $change($draft);
        } catch (Throwable $refusal) {
            $this->history->takeBack(version: $draft, before: $trail);

            throw $refusal;
        }

        $this->history->settle(version: $draft, before: $trail);

        return $this->themes->stamped(draft: $draft->refresh());
    }

    private function draftAsRead(string $market, string $stamp): ThemeVersion
    {
        $draft = $this->themes->editable(market: $market, forWriting: true);
        $now = $this->history->stampOf(version: $draft);

        if (!hash_equals($now, $stamp)) {
            throw PlatformAdminApiException::themeDraftChanged(stamp: $now);
        }

        return $draft;
    }

    private function refuseUnless(bool $isAllowed): void
    {
        if (!$isAllowed) {
            throw PlatformAdminApiException::panelPermissionMissing(module: PlatformPanelHand::THEMES);
        }
    }

    /** @param array<string, mixed> $fields */
    private function refuseFields(array $fields, string $because): void
    {
        if ($fields !== []) {
            throw PlatformAdminApiException::invalidBody(errors: array_map(static fn (): array => [$because], $fields));
        }
    }

    /** @param array<string, array<string, mixed>> $changes */
    private function refuseLookFields(array $changes): void
    {
        $refused = array_flip(ExperienceContract::refused(values: $changes));

        foreach ($changes as $group => $fields) {
            $refused += array_flip(array_map(
                static fn (string|int $key): string => "{$group}.{$key}",
                array_diff(is_array($fields) ? array_keys($fields) : [], PlatformThemes::LOOK[$group] ?? []),
            ));
        }

        $this->refuseFields(fields: $refused, because: 'not a setting of the look this can be given here');
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return list<array<string, mixed>>
     */
    private function newlyUnreadable(array $before, array $after): array
    {
        $was = [];

        foreach ($before['contrast'] as $failure) {
            $was["{$failure['mode']}.{$failure['foreground']}.{$failure['background']}"] = $failure['ratio'];
        }

        return array_values(array_filter(
            $after['contrast'],
            static fn (array $failure): bool => $failure['ratio'] < ($was["{$failure['mode']}.{$failure['foreground']}.{$failure['background']}"] ?? INF),
        ));
    }
}
