<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Middleware\MeetOtherEditorsOfAThemeDraft;
use App\Http\Middleware\RememberThemeDraft;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Models\Theme;
use App\Models\ThemeAsset;
use App\Models\ThemeSavedPart;
use App\Models\ThemeVersion;
use App\Services\AuditLogger;
use App\Services\Media\MediaSpecification;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Starters\StarterContent;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\Studio\ComponentPicture;
use App\Services\Theme\Studio\ReadyPictures;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\Studio\ThemeLookEditor;
use App\Services\Theme\Studio\ThemeMedia;
use App\Services\Theme\Studio\ThemeParts;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeBuilderService;
use App\Services\Theme\ThemeCopyToMarket;
use App\Services\Theme\ThemePermissionService;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\ThemeStorefrontSelection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\ComponentAttributeBag;

/**
 * The look of a draft, and going back and forth through what was done to it.
 *
 * It writes drafts only. Publishing stays where it was, behind its own capability and its own checks.
 */
class ThemeStudioController extends Controller
{
    public function __construct(
        private readonly ThemeLookEditor $look,
        private readonly ThemeDraftHistory $history,
        private readonly ThemePermissionService $permissions,
        private readonly AuditLogger $audit,
        private readonly ThemeCopyToMarket $copies,
        private readonly ThemeStorefrontSelection $selection,
        private readonly StorefrontThemeRenderer $storefront,
        private readonly ThemeParts $parts,
        private readonly ThemeBuilderService $builder,
        private readonly ThemeMedia $media,
        private readonly StarterThemeLibrary $starters,
        private readonly ComponentPicture $pictures,
        private readonly SectionRegistry $registry,
    ) {
        $this->middleware(ScopePromotionsToStaffCountries::class);
        $this->middleware([MeetOtherEditorsOfAThemeDraft::class, RememberThemeDraft::class])->only(['saveLook', 'putPart', 'exchangeMedia']);
        $this->middleware(MeetOtherEditorsOfAThemeDraft::class)->only(['undo', 'redo']);
    }

    public function saveLook(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->find($request->integer('version_id'));

        if ($refusal = $this->refusalOf($version)) {
            return $refusal;
        }

        $look = $request->input('look', []);
        $refused = $this->refusedIn($look);
        if ($refused !== []) {
            return $this->fail(translate('some_values_of_the_look_are_not_allowed'), ['refused' => $refused]);
        }

        return $this->answer($version, $this->look->save($version, $look));
    }

    public function undo(Request $request): JsonResponse
    {
        return $this->travel($request, forwards: false);
    }

    public function redo(Request $request): JsonResponse
    {
        return $this->travel($request, forwards: true);
    }

    private function travel(Request $request, bool $forwards): JsonResponse
    {
        $version = ThemeVersion::query()->find($request->integer('version_id'));

        if ($refusal = $this->refusalOf($version)) {
            return $refusal;
        }

        $moved = $forwards ? $this->history->redo($version) : $this->history->undo($version);

        return $moved !== null ? $this->answer($version, $this->look->read($version), ['sections_changed' => $moved === ThemeDraftHistory::SECTIONS]) : $this->fail(translate('there_is_nothing_more_to_undo_or_redo'));
    }

    /** Sends sections of this theme to the end of the same page of another market's draft. Neither theme's published version is touched. */
    public function copySections(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->with('theme')->find($request->integer('version_id'));
        $market = strtoupper((string) $request->string('market'));
        $refusal = $this->refusalOf($version, writes: false);

        if ($refusal !== null) {
            return $refusal;
        }
        if (!$this->permissions->canEdit(countries: [$market]) || !$this->selection->mayReach($market)) {
            return $this->fail(translate('this_theme_belongs_to_another_market'));
        }

        $copied = $this->copies->copySections(source: $version, sectionIds: array_map(intval(...), (array) $request->input('sections', [])), market: $market);
        if ($copied['refused'] !== null) {
            return $this->fail(translate($copied['refused']));
        }

        $this->storefront->flush();
        $this->audit->record(action: 'theme.sections_copied_to_market', subject: $copied['version'], after: $copied['report']);

        return response()->json([
            'status' => 'success',
            'message' => translate('the_sections_were_added_to_the_draft_of_that_market'),
            'missing' => $copied['report']['catalogue_missing'],
        ]);
    }

    /** The sections and layouts kept to be used again. */
    public function parts(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->with('theme')->find($request->integer('version_id'));

        return $this->refusalOf($version, writes: false) ?? response()->json([
            'status' => 'success', 'parts' => $this->parts->kept(), 'ready' => $this->starters->shelf(locale: getDefaultLanguage()),
        ]);
    }

    /** What a copy of sections of this page is made of, for the clipboard of the editor. */
    public function takeParts(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->with('theme')->find($request->integer('version_id'));

        return $this->refusalOf($version, writes: false) ?? response()->json(['status' => 'success', 'taken' => $this->takenBy($request, $version)]);
    }

    public function keepPart(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->with('theme')->find($request->integer('version_id'));
        $refusal = $this->refusalOf($version, writes: false) ?? $this->refusalToArrange();
        if ($refusal !== null) {
            return $refusal;
        }

        $kind = $request->input('kind') === ThemeSavedPart::PAGE ? ThemeSavedPart::PAGE : ThemeSavedPart::SECTION;
        $name = mb_substr(trim(strip_tags((string) $request->string('name'))), 0, 120);
        $taken = $this->takenBy($request, $version);
        if ($name === '' || $taken['sections'] === [] || !$this->parts->canKeep()) {
            return $this->fail(translate($this->parts->canKeep() ? 'choose_what_to_keep_and_give_it_a_name' : 'saved_sections_need_the_latest_database_update'));
        }

        $this->parts->keep(kind: $kind, name: $name, page: (string) $request->string('page'), taken: $taken, adminId: auth('admin')->id());

        return response()->json(['status' => 'success', 'message' => translate('kept_in_your_library'), 'parts' => $this->parts->kept()]);
    }

    /** Puts kept or copied sections on a page of a draft. */
    public function putPart(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->with('theme')->find($request->integer('version_id'));
        $refusal = $this->refusalOf($version, writes: false) ?? $this->refusalToArrange($version);
        if ($refusal !== null) {
            return $refusal;
        }

        $part = $request->filled('part_id') ? $this->partOf($request) : null;
        $from = match (true) {
            $part !== null => ['market' => $part->storefront_country, 'sections' => $part->sections],
            $request->filled('ready') => ['sections' => $this->starters->fromShelf((string) $request->string('ready'))],
            default => $request->input('taken'),
        };
        if (!is_array($from['sections'] ?? null)) {
            return $this->fail(translate('there_is_nothing_to_paste'));
        }

        $put = $this->parts->put(
            version: $version,
            page: (string) $request->string('page'),
            sections: $from['sections'],
            market: is_string($from['market'] ?? null) ? $from['market'] : null,
            after: $request->integer('after') ?: null,
            isReplacing: $request->boolean('replace'),
        );

        return $put['placed'] === []
            ? $this->fail(translate('none_of_these_sections_can_stand_on_this_page'))
            : response()->json(['status' => 'success', 'message' => translate('added_to_the_page')] + $put);
    }

    public function forgetPart(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->with('theme')->find($request->integer('version_id'));
        $refusal = $this->refusalOf($version, writes: false) ?? $this->refusalToArrange();
        if ($refusal !== null) {
            return $refusal;
        }

        $part = $this->partOf($request);
        if ($part === null) {
            return $this->fail(translate('that_saved_section_was_not_found'));
        }
        $this->parts->forget($part);

        return response()->json(['status' => 'success', 'parts' => $this->parts->kept()]);
    }

    /** What fits every picture field of the form that is open, with the settings it holds now, saved or not. */
    public function guidePictures(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->with('theme')->find($request->integer('version_id'));
        $refusal = $this->refusalOf($version, writes: false);
        if ($refusal !== null) {
            return $refusal;
        }

        $type = (string) $request->string('type');
        $blockType = $request->filled('block_type') ? (string) $request->string('block_type') : null;
        if (!$this->registry->has($type) || ($blockType !== null && !$this->registry->hasBlockType($type, $blockType))) {
            return $this->fail(translate('unknown_section_type'));
        }

        $asked = $this->pictures->ofForm(
            type: $type,
            section: $this->registry->normalizeSettings($type, (array) $request->input('section', [])),
            blockType: $blockType,
            block: $blockType === null ? null : $this->registry->normalizeBlockSettings($blockType, (array) $request->input('block', [])),
            look: $this->look->read($version)['web']['layout'] ?? [],
        );

        return response()->json(['status' => 'success', 'guides' => array_map(
            static fn (MediaSpecification $guide): string => view('components.media-guide-words', ['guide' => $guide, 'attributes' => new ComponentAttributeBag()])->render(),
            $asked,
        )]);
    }

    /** What a picture shows, in words: kept with it, and written beside it where it is put. */
    public function describeMedia(Request $request): JsonResponse
    {
        return $this->withPicture($request, function (ThemeAsset $asset) use ($request): JsonResponse {
            return response()->json(['status' => 'success', 'item' => $this->media->described($this->media->describe(asset: $asset, words: (string) $request->string('label')))]);
        });
    }

    public function cropMedia(Request $request): JsonResponse
    {
        return $this->withPicture($request, function (ThemeAsset $asset) use ($request): JsonResponse {
            $part = array_map(static fn (string $side): int => max(0, min(1000, $request->integer($side))), ['left' => 'left', 'top' => 'top', 'width' => 'width', 'height' => 'height']);
            $cropped = $this->media->crop(asset: $asset, part: $part, adminId: auth('admin')->id());

            return $cropped['asset'] === null
                ? $this->fail(translate($cropped['error']))
                : response()->json(['status' => 'success', 'item' => $this->media->described($cropped['asset'])]);
        });
    }

    /** Shows another picture wherever the draft shows this one, everything around it left as it is. */
    public function exchangeMedia(Request $request): JsonResponse
    {
        $version = ThemeVersion::query()->with('theme')->find($request->integer('version_id'));

        $refusal = $this->refusalOf($version, writes: false) ?? $this->refusalToArrange($version);
        if ($refusal !== null) {
            return $refusal;
        }
        [$old, $new] = array_map(fn (string $which): ?array => $this->placeOfPicture(id: $request->input($which), theme: $version->theme), ['id', 'with']);

        return match (true) {
            config('app.mode') === 'demo' => $this->fail(translate('you_can_not_update_this_on_demo_mode')),
            $old === null || $new === null || $old['isFilm'] !== $new['isFilm'] => $this->fail(translate('the_image_was_not_found')),
            !$this->permissions->canEdit() => $this->fail(translate('you_do_not_have_permission_to_edit_a_theme')),
            default => response()->json(['status' => 'success', 'changed' => $this->media->exchange(draft: $version, old: $old['ending'], new: $new['url'])]),
        };
    }

    /** Copies a picture that came with the theme to the theme's own, where it can be cropped and described. */
    public function adoptMedia(Request $request): JsonResponse
    {
        $theme = ThemeVersion::query()->with('theme')->find($request->integer('version_id'))?->theme;

        return match (true) {
            config('app.mode') === 'demo' => $this->fail(translate('you_can_not_update_this_on_demo_mode')),
            $theme === null => $this->fail(translate('the_image_was_not_found')),
            !$this->permissions->canEdit() => $this->fail(translate('you_do_not_have_permission_to_edit_a_theme')),
            default => $this->adopted($this->media->adopt(theme: $theme, id: (string) $request->string('id'), inArabic: StarterContent::isArabic(getDefaultLanguage()), adminId: auth('admin')->id())),
        };
    }

    /** @param  array{asset: ?ThemeAsset, error: ?string}  $kept */
    private function adopted(array $kept): JsonResponse
    {
        return $kept['asset'] === null
            ? $this->fail(translate($kept['error']))
            : response()->json(['status' => 'success', 'item' => $this->media->described($kept['asset'])]);
    }

    /**
     * Where a picture is: one of this theme's own, or one that came with the shop. The ending finds it in a draft that was written under another domain as well.
     *
     * @return array{ending: string, url: string, isFilm: bool}|null
     */
    private function placeOfPicture(mixed $id, Theme $theme): ?array
    {
        $ready = ReadyPictures::find(id: $id, inArabic: false);
        if ($ready !== null) {
            return ['ending' => $ready['address'], 'url' => $ready['address'], 'isFilm' => false];
        }
        $asset = ThemeAsset::query()->where('theme_id', $theme->id)->find((int) $id);

        return $asset === null ? null : ['ending' => '/' . $asset->path, 'url' => $asset->url, 'isFilm' => $asset->isFilm()];
    }

    /** @param  callable(ThemeAsset): JsonResponse  $work */
    private function withPicture(Request $request, callable $work): JsonResponse
    {
        $asset = ThemeAsset::query()->with('theme')->find($request->integer('id'));

        return match (true) {
            config('app.mode') === 'demo' => $this->fail(translate('you_can_not_update_this_on_demo_mode')),
            $asset?->theme === null => $this->fail(translate('the_image_was_not_found')),
            !$this->permissions->canEdit() => $this->fail(translate('you_do_not_have_permission_to_edit_a_theme')),
            default => $work($asset),
        };
    }

    private function partOf(Request $request): ?ThemeSavedPart
    {
        $part = $this->parts->canKeep() ? ThemeSavedPart::query()->find($request->integer('part_id')) : null;

        return $part !== null && $this->parts->mayUse($part) ? $part : null;
    }

    /** @return array{market: string, sections: array<int, array<string, mixed>>} */
    private function takenBy(Request $request, ThemeVersion $version): array
    {
        return $this->parts->take(version: $version, page: (string) $request->string('page'), sectionIds: array_map(intval(...), (array) $request->input('sections', [])));
    }

    /** Arranging a page asks for less than repainting it: the capability of the builder's own section actions. */
    private function refusalToArrange(?ThemeVersion $version = null): ?JsonResponse
    {
        return match (true) {
            !$this->permissions->canEdit() => $this->fail(translate('you_do_not_have_permission_to_edit_a_theme')),
            $version !== null && !$this->builder->isEditable($version) => $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first')),
            default => null,
        };
    }

    /** A step may carry colours as well as sections, so going back through them asks for what repainting asks for. */
    private function refusalOf(?ThemeVersion $version, bool $writes = true): ?JsonResponse
    {
        return match (true) {
            config('app.mode') === 'demo' => $this->fail(translate('you_can_not_update_this_on_demo_mode')),
            $version === null => $this->fail(translate('theme_version_not_found')),
            !$this->permissions->mayWorkOnTheThemeOf($version) => $this->fail(translate('this_theme_belongs_to_another_market')),
            $writes && !$this->permissions->canManageStyles() => $this->fail(translate('you_do_not_have_permission_to_manage_global_styles')),
            $writes && $version->status !== ThemeVersion::STATUS_DRAFT => $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first')),
            default => null,
        };
    }

    /** @return array<int, string> */
    private function refusedIn(mixed $look): array
    {
        if (!is_array($look)) {
            return ['look'];
        }

        return [
            ...(($look['preset'] ?? null) === null || ExperiencePresets::exists($look['preset']) ? [] : ['preset']),
            ...ExperienceContract::refused(array_diff_key($look, ['app' => true, 'preset' => true])),
            ...array_map(static fn (string $path): string => "app.{$path}", ExperienceContract::refused($look['app'] ?? null)),
        ];
    }

    private function answer(ThemeVersion $version, array $described, array $more = []): JsonResponse
    {
        return response()->json(['status' => 'success', 'look' => $described, 'history' => $this->history->depth($version)] + $more);
    }

    private function fail(string $message, array $data = []): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message] + $data, 422);
    }
}
