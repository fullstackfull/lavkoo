<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\RememberThemeDraft;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Models\ThemeAsset;
use App\Models\ThemeVersion;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePermissionService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Global theme settings — branding, colors, typography, layout (Phase 1.2).
 *
 * ThemeManager already defined the settings schema and merge semantics, but there was no way for a
 * merchant to actually edit them, which made the whole global-settings feature unusable. This is
 * that editor.
 *
 * Settings are always written to a DRAFT version: the live storefront changes only on publish,
 * consistent with the rest of the builder.
 */
class ThemeSettingsController extends BaseController
{
    public function __construct(
        private readonly ThemeManager            $themeManager,
        private readonly StorefrontThemeRenderer $storefront,
        private readonly ThemePermissionService  $permissions,
    )
    {
        // Slice 4 of the staff country scopes (GCC-14c), as on the theme library and the builder: a restricted employee reaches only the
        // themes of their own markets. Inert while the switch is off, and it refuses an action this screen gains until somebody gives it a
        // rule in `StaffPromotionRoutes`.
        $this->middleware(ScopePromotionsToStaffCountries::class);
        $this->middleware(RememberThemeDraft::class)->only('update');
    }

    public function index(Request|null $request, ?string $type = null): View|RedirectResponse
    {
        $version = $this->resolveDraft($request?->get('version'));

        // A version NAMED in the query is a version this employee asked for by id; the fallbacks below name none, and what they resolve is
        // this storefront's own. Reading another market's settings is reading its branding, its colours and its type.
        if ($request?->get('version') && ($refusal = $this->refuseAnotherMarket($version))) {
            return $refusal;
        }

        return view('admin-views.theme.settings', [
            'version'  => $version,
            'settings' => $this->themeManager->settingsWithoutTheLook($version),
            'decidedByTheLook' => $this->decidedByTheLook($version),
            'defaults' => $this->themeManager->defaultSettings(),
            'editable' => $version?->status === ThemeVersion::STATUS_DRAFT,
            // Uploaded images for this theme, so branding fields can be filled by clicking a
            // thumbnail instead of hand-copying a URL from the theme list.
            'assets'   => $this->themeAssets($version),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if (config('app.mode') == 'demo') {
            ToastMagic::error(translate('you_can_not_update_this_on_demo_mode'));
            return back();
        }

        // The colours and type of every page at once — separable from arranging one section, so a
        // shop can let staff compose without letting them repaint the storefront.
        if (!$this->permissions->canManageStyles()) {
            ToastMagic::error(translate('you_do_not_have_permission_to_manage_global_styles') . '!');
            return back();
        }

        $version = ThemeVersion::find($request['version_id']);
        if (!$version) {
            ToastMagic::error(translate('theme_version_not_found') . '!');
            return back();
        }

        // The capability above says whether this employee may repaint a storefront AT ALL; this says whether they may repaint THIS one.
        // Asked before the draft check on purpose: an employee who holds no market here should be told that, not that the version they
        // named happens to be published.
        if ($refusal = $this->refuseAnotherMarket($version)) {
            return $refusal;
        }

        // Editing a published version directly would change the live storefront with no review
        // step, so it is refused here exactly as in the builder.
        if ($version->status !== ThemeVersion::STATUS_DRAFT) {
            ToastMagic::error(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
            return back();
        }

        // The look Theme Studio keeps on this version is no field of this form, nor is what that look decides, so the form takes neither away.
        $sent = $this->sanitize((array) $request->get('settings', []), $this->themeManager->defaultSettings());
        foreach ($this->decidedByTheLook($version) as $group => $keys) {
            $keys = array_flip($keys);
            $sent[$group] = array_diff_key($sent[$group] ?? [], $keys) + array_intersect_key($version->settings[$group] ?? [], $keys);
        }
        $version->settings = array_filter($sent) + array_intersect_key($version->settings ?? [], ['experience' => true]);
        $version->save();

        $this->storefront->flush();
        ToastMagic::success(translate('theme_settings_saved_successfully'));

        return back();
    }

    /**
     * Refuses the global styles of a market this employee does not hold (F-15, criterion 3).
     *
     * `ThemeManagementController` refuses publishing, activating, deleting, scheduling and restoring another market's theme with the same
     * question; the colours and type of every page were the one write of the theme system it did not cover, and they are the most visible
     * thing a storefront has. Returns null when the action may proceed, so a caller reads as `if ($refusal = ...) { return $refusal; }`
     * and cannot forget the early return.
     */
    private function refuseAnotherMarket(?ThemeVersion $version): ?RedirectResponse
    {
        if ($this->permissions->mayWorkOnTheThemeOf($version)) {
            return null;
        }

        ToastMagic::error(translate('this_theme_belongs_to_another_market') . '!');

        return redirect()->route('admin.theme.index');
    }

    /** @return array<string, array<int, string>> the fields of this form that have no say while the version is drawn in a look */
    private function decidedByTheLook(?ThemeVersion $version): array
    {
        return isset($this->themeManager->resolveSettings($version)['experience']) ? ExperienceResolver::DECIDED_BY_THE_LOOK : [];
    }

    /**
     * Keep only keys that exist in the schema, and coerce each value to the default's type, so the
     * form can never write arbitrary structures into the settings JSON.
     */
    private function sanitize(array $input, array $schema): array
    {
        $clean = [];

        foreach ($schema as $group => $fields) {
            if (!is_array($fields) || !isset($input[$group]) || !is_array($input[$group])) {
                continue;
            }

            foreach ($fields as $key => $default) {
                if (!array_key_exists($key, $input[$group])) {
                    continue;
                }
                $value = $input[$group][$key];

                if (is_int($default)) {
                    $clean[$group][$key] = is_numeric($value) ? (int) $value : $default;
                } elseif (is_float($default)) {
                    $clean[$group][$key] = is_numeric($value) ? (float) $value : $default;
                } else {
                    $clean[$group][$key] = is_scalar($value) ? trim((string) $value) : $default;
                }
            }
        }

        return $clean;
    }

    /**
     * Images uploaded for the version's theme.
     *
     * Guarded by hasTable because theme_assets shipped in a later migration than themes: a partially
     * migrated installation must still be able to open theme settings.
     *
     * @return \Illuminate\Support\Collection<int, ThemeAsset>
     */
    private function themeAssets(?ThemeVersion $version): Collection
    {
        if (!$version || !Schema::hasTable('theme_assets')) {
            return collect();
        }

        try {
            return ThemeAsset::where('theme_id', $version->theme_id)->latest('id')->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /** The active theme's newest draft, creating one from the published version when needed. */
    private function resolveDraft(?string $versionId): ?ThemeVersion
    {
        if ($versionId) {
            return ThemeVersion::find($versionId);
        }

        $published = $this->themeManager->activeThemePublishedVersion();
        if ($published) {
            return ThemeVersion::where('theme_id', $published->theme_id)
                ->where('status', ThemeVersion::STATUS_DRAFT)
                ->latest('id')->first()
                ?: $this->themeManager->createDraftFrom($published);
        }

        return ThemeVersion::where('status', ThemeVersion::STATUS_DRAFT)->latest('id')->first();
    }
}
