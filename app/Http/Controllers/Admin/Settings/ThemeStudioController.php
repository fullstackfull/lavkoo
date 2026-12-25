<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RememberThemeDraft;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Models\ThemeVersion;
use App\Services\AuditLogger;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\Studio\ThemeLookEditor;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeCopyToMarket;
use App\Services\Theme\ThemePermissionService;
use App\Services\Theme\ThemeStorefrontSelection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
    ) {
        $this->middleware(ScopePromotionsToStaffCountries::class);
        $this->middleware(RememberThemeDraft::class)->only('saveLook');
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

        $before = $version->settings['experience'] ?? [];
        $described = $this->look->save($version, $look);

        if (($before['engine'] ?? null) !== ($look['engine'] ?? null) || ($before['preset'] ?? null) !== ($look['preset'] ?? null)) {
            $this->audit->record(
                action: 'theme.look_chosen',
                subject: ['type' => ThemeVersion::class, 'id' => $version->id],
                before: array_intersect_key($before, ['engine' => true, 'preset' => true]),
                after: array_intersect_key($look, ['engine' => true, 'preset' => true]),
            );
        }

        return $this->answer($version, $described);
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

        $refused = [];
        foreach (['engine' => ExperienceContract::ENGINES, 'preset' => array_keys(ExperiencePresets::all())] as $key => $options) {
            if (($look[$key] ?? null) !== null && !in_array($look[$key], $options, true)) {
                $refused[] = $key;
            }
        }

        return [
            ...$refused,
            ...ExperienceContract::refused(array_diff_key($look, ['engine' => true, 'preset' => true, 'app' => true])),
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
