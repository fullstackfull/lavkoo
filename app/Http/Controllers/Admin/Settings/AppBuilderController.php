<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Models\ExperiencePage;
use App\Models\Theme;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Commerce\CampaignResolver;
use App\Services\Theme\BuilderReadiness;
use App\Services\Theme\Channel;
use App\Services\Theme\ExperiencePageService;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemeStorefrontSelection;
use App\Services\Theme\ThemePermissionService;
use App\Services\Theme\ThemePortabilityService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The App Builder: the same engine, entered as the app rather than as the theme.
 *
 * The builder was reached through Theme Management, which is where a merchant goes to change the
 * website's colours — so composing the phone app meant opening the website's settings and knowing
 * that the page you wanted was one of three links in a toolbar. The work is the same work; where it
 * lives is what was wrong.
 *
 * This adds the missing half rather than a second builder: pages of a channel, which nothing could
 * manage before, and a catalogue of what can be put on them. Everything already built — the
 * composer, the publish gate, the version history, the global styles — is linked, not rebuilt. A
 * second implementation of any of it would be the duplication this whole architecture is designed
 * to avoid.
 */
class AppBuilderController extends BaseController
{
    public function __construct(
        private readonly ExperiencePageService $pages,
        private readonly SectionRegistry $registry,
        private readonly ThemePermissionService $permissions,
        private readonly BuilderReadiness $readiness,
        private readonly ThemePortabilityService $portability,
        private readonly StorefrontThemeResolver $themes,
        private readonly ThemeStorefrontSelection $selection,
        private readonly StarterThemeLibrary $starters,
    ) {
        // Slice 4 of the staff country scopes (GCC-14c), as on the theme library and the builder: a restricted employee reaches only the
        // pages of the themes of their own markets. Inert while the switch is off, and it refuses an action this screen gains until
        // somebody gives it a rule in `StaffPromotionRoutes`.
        $this->middleware(ScopePromotionsToStaffCountries::class);
    }

    /** Straight into composing: the App Builder's front door is the app's home page. */
    public function index(?Request $request, ?string $type = null): RedirectResponse
    {
        return redirect()->route('admin.theme.builder.index', [
            'page' => 'home',
            'channel' => $request ? $this->channel($request) : Channel::CUSTOMER_APP,
        ]);
    }

    /** Every page this channel has, and the controls that change them. */
    public function pages(Request $request): View
    {
        $channel = $this->channel($request);
        $theme = $this->activeTheme();
        $health = $this->readiness->checks();

        return view('admin-views.app-builder.pages', [
            'channel' => $channel,
            'theme'   => $theme,
            'pages'   => $theme ? $this->pages->forChannel($theme->id, $channel) : [],
            'ready'   => $this->pages->isReady(),
            'draft'   => $theme ? $this->latestDraft($theme) : null,
            'drawn'   => $theme ? $this->shapesOnThePagesOf($theme) : [],
            'editable' => $this->permissions->canEdit(),
            // What this server can and cannot do right now — the checks features run for
            // themselves, gathered where the merchant will actually see them.
            'health'   => $health,
            'allGood'  => !in_array(false, array_column($health, 'ok'), true),
        ]);
    }

    /** What can be put on a page, as a catalogue rather than as a dropdown inside the builder. */
    public function sections(Request $request): View
    {
        $channel = $this->channel($request);

        return view('admin-views.app-builder.sections', [
            'channel'   => $channel,
            'catalogue' => $this->registry->catalogue(null),
            'channels'  => Channel::RENDERABLE,
        ]);
    }

    /**
     * The images a merchant composes with, scoped to the experience being composed.
     *
     * Uploading and deleting stay the theme's own actions — this screen renders the active
     * theme's library where the composing happens, instead of asking a merchant to know that
     * their app's images live under the website's Theme Management.
     */
    public function media(Request $request): View
    {
        $theme = $this->activeTheme();
        $assetsReady = Schema::hasTable('theme_assets');

        return view('admin-views.app-builder.media', [
            'channel'      => $this->channel($request),
            // The relation loads only when its table exists — this screen is where a merchant
            // learns the table is missing, and it must not 500 while telling them.
            'theme'        => $assetsReady ? $theme?->load('assets') : $theme,
            'assetsReady'  => $assetsReady,
            'editable'     => $this->permissions->canEdit(),
        ]);
    }

    /**
     * The ready-made themes, and the file form of a composed experience: import, export and the annotated example of Theme
     * Management, shown where a merchant working on the app will look for them.
     */
    public function templates(Request $request): View
    {
        $theme = $this->activeTheme();
        $exportable = null;

        if ($theme !== null) {
            try {
                $exportable = $this->themes->versionLiveFor(ThemeVersion::CHANNEL_APP, $theme) ?? $this->latestDraft($theme);
            } catch (\Throwable) {
                $exportable = null;
            }
        }

        return view('admin-views.app-builder.templates', [
            'channel'    => $this->channel($request),
            'theme'      => $theme,
            'exportable' => $exportable,
            'starters'   => $this->starters->all(),
            'installedStarters' => $this->starters->installedOnes(storefront: $this->selection->current(request: $request)),
            'editable'   => $this->permissions->canEdit(),
        ]);
    }

    /**
     * Experience Health (Phase 3.7–3.8): what is quietly wrong, why a section is or is not
     * showing, and what WOULD serve at another time or to another kind of shopper.
     *
     * Evaluations only — the same resolvers the serve path runs, asked hypothetical questions
     * (§59–62). Nothing here mutates anything, so it is safe at any hour on a live shop.
     */
    public function health(Request $request): View
    {
        $experienceHealth = app(\App\Services\Commerce\ExperienceHealth::class);
        $campaigns = app(CampaignResolver::class);

        // Time-travel (§61): evaluate campaign windows as of a chosen moment. Parse failures
        // simply mean "now" — a bad date must not take the health page down.
        $at = null;
        if (is_string($request->get('at')) && trim($request->get('at')) !== '') {
            try {
                $at = \Illuminate\Support\Carbon::parse($request->get('at'));
            } catch (\Throwable) {
                $at = null;
            }
        }

        $campaignNames = \Illuminate\Support\Facades\Schema::hasTable('experience_campaigns')
            ? \App\Models\ExperienceCampaign::query()->pluck('name', 'id')->all()
            : [];

        // Segment preview (§62): a synthetic viewer carrying one segment key — never a real
        // customer, never a mutation.
        $asSegment = is_string($request->get('as_segment')) ? trim($request->get('as_segment')) : '';
        $segmentPreview = null;
        if ($asSegment !== '') {
            $viewer = new \App\Services\Theme\ViewerContext(
                authenticated: true,
                segments: [$asSegment],
            );
            $visibility = app(\App\Services\Theme\SectionVisibility::class);
            $segmentPreview = collect($this->publishedHomeSections())
                ->map(fn (array $section) => [
                    'label'  => $section['type'] . ' · #' . $section['sort_order'],
                    'shown'  => $visibility->passes($section, $viewer),
                    'reason' => $visibility->reasonFor($section, $viewer),
                ])
                ->all();
        }

        $overrides = $campaigns->overridesFor('home', $at);

        return view('admin-views.app-builder.health', [
            'homePage'       => $this->homePageDressedBy(campaigns: $campaigns, overrides: $overrides, segmentPreview: $segmentPreview),
            'channel'        => $this->channel($request),
            'findings'       => $experienceHealth->findings(),
            'infra'          => $this->readiness->checks(),
            'overrides'      => $overrides,
            'campaignNames'  => $campaignNames,
            'at'             => $at,
            'experiments'    => \Illuminate\Support\Facades\Schema::hasTable('experience_experiments')
                ? \App\Models\ExperienceExperiment::query()
                    ->where('status', \App\Models\ExperienceExperiment::STATUS_RUNNING)->get()
                : collect(),
            'segments'       => \Illuminate\Support\Facades\Schema::hasTable('customer_segments')
                ? \App\Models\CustomerSegment::query()->where('status', true)->pluck('name', 'key')->all()
                : [],
            'asSegment'      => $asSegment,
            'segmentPreview' => $segmentPreview,
        ]);
    }

    /**
     * The home page of the app as it stands at the chosen moment, for a picture of it: its own sections, what the chosen kind of shopper is not shown,
     * and the campaigns where the serving path puts them.
     *
     * @param  array<int, array{slot: string, section: array<string, mixed>, campaign_id: int}>  $overrides
     * @param  array<int, array{label: string, shown: bool, reason: ?string}>|null  $segmentPreview
     * @return array<int, array{type: string, shown: bool, campaign: ?int}>
     */
    private function homePageDressedBy(CampaignResolver $campaigns, array $overrides, ?array $segmentPreview): array
    {
        $sections = array_map(
            static fn (array $section, int $position): array => [
                'type' => $section['type'], 'shown' => $segmentPreview[$position]['shown'] ?? $section['is_visible'], 'campaign' => null,
            ],
            $stands = $this->publishedHomeSections(),
            array_keys($stands),
        );

        return $campaigns->splice(
            sections: $sections,
            overrides: $overrides,
            make: static fn (array $section, int $campaignId): array => ['type' => (string) ($section['type'] ?? ''), 'shown' => true, 'campaign' => $campaignId],
            typeOf: static fn (array $section): string => $section['type'],
        );
    }

    /**
     * What stands on each page of a theme, as the shapes its catalogue draws: of the draft that is worked on, or of what is live where there is none.
     *
     * @return array<string, list<string>>
     */
    private function shapesOnThePagesOf(Theme $theme): array
    {
        $version = $this->latestDraft($theme) ?? $this->themes->versionLiveFor(ThemeVersion::CHANNEL_APP, $theme);
        if ($version === null) {
            return [];
        }
        $types = $this->registry->types();

        return ThemeSection::query()->where(['theme_version_id' => $version->id, 'is_visible' => true])->orderBy('sort_order')->get(['page', 'type'])
            ->groupBy('page')
            ->map(static fn (Collection $sections): array => $sections->map(static fn (ThemeSection $section): string => $types[$section->type]['preview'] ?? 'block')->all())
            ->all();
    }

    /** @return array<int, array<string, mixed>> the published home, as visibility sees it */
    private function publishedHomeSections(): array
    {
        try {
            $theme = $this->activeTheme();
            $versionId = $this->themes->versionLiveFor(ThemeVersion::CHANNEL_APP, $theme)?->id;

            if ($versionId === null) {
                return [];
            }

            return ThemeSection::query()
                ->where('theme_version_id', $versionId)
                ->where('page', 'home')
                ->orderBy('sort_order')
                ->get()
                ->map(fn ($section) => [
                    'type'       => $section->type,
                    'sort_order' => $section->sort_order,
                    'is_visible' => (bool) $section->is_visible,
                    'settings'   => $section->settings ?? [],
                    'starts_at'  => $section->starts_at,
                    'ends_at'    => $section->ends_at,
                    'platforms'  => $section->platforms,
                    'audience'   => $section->audience,
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public function storePage(Request $request): RedirectResponse
    {
        if (!$this->guard()) {
            return back();
        }

        // Asked for from inside the editor, the page belongs to the theme being edited. That is often a draft beside the live one.
        $edited = $request->filled('version_id') ? ThemeVersion::query()->with('theme')->find($request->integer('version_id')) : null;
        if ($edited !== null && ($refusal = $this->refuseAnotherMarket($edited))) {
            return $refusal;
        }
        $theme = $edited?->theme ?? $this->activeTheme();

        if ($theme === null) {
            ToastMagic::error(translate('start_the_design_of_this_storefront_first') . '!');
            return back();
        }

        $page = $this->pages->create(
            theme: $theme,
            title: (string) ($request['title'] ?? ''),
            slug: $request['slug'] ?? null,
            // A page made here belongs to the channel being composed, unless the merchant asks for
            // one both clients read.
            channel: $request->boolean('shared')
                ? ExperiencePage::CHANNEL_SHARED
                : $this->channel($request),
        );

        if ($page === null) {
            ToastMagic::error(translate('that_page_name_is_already_taken_or_cannot_be_used') . '!');
            return back();
        }

        ToastMagic::success(translate('page_created_successfully'));

        return $edited === null ? back() : redirect()->route('admin.theme.builder.index', [
            'page' => $page->slug, 'version' => $edited->id, 'channel' => $this->channel($request),
        ]);
    }

    public function updatePage(Request $request): RedirectResponse
    {
        if (!$this->guard()) {
            return back();
        }

        $page = ExperiencePage::find($request['page_id']);

        if ($page === null) {
            ToastMagic::error(translate('page_Not_found') . '!');
            return back();
        }

        if ($refusal = $this->refuseAnotherMarket($page)) {
            return $refusal;
        }

        $updated = $this->pages->update(
            page: $page,
            title: $request['title'] ?? null,
            enabled: $request->has('enabled') ? $request->boolean('enabled') : null,
        );

        $updated
            ? ToastMagic::success(translate('page_updated_successfully'))
            : ToastMagic::error(translate('a_built_in_page_cannot_be_turned_off') . '!');

        return back();
    }

    public function deletePage(Request $request): RedirectResponse
    {
        if (!$this->guard()) {
            return back();
        }

        $page = ExperiencePage::find($request['page_id']);

        if ($page === null) {
            ToastMagic::error(translate('page_Not_found') . '!');
            return back();
        }

        if ($refusal = $this->refuseAnotherMarket($page)) {
            return $refusal;
        }

        $this->pages->delete($page)
            ? ToastMagic::success(translate('page_deleted_successfully'))
            : ToastMagic::error(translate('a_built_in_page_cannot_be_deleted') . '!');

        return back();
    }

    // ---------------------------------------------------------------------------------------

    /**
     * The channel being composed.
     *
     * The App Builder is the customer app's front door, so that is what it opens on; the same
     * screens serve the website when asked, which is what keeps this one builder rather than two.
     */
    private function channel(Request $request): string
    {
        return Channel::normalize($request->get('channel')) ?? Channel::CUSTOMER_APP;
    }

    private function activeTheme(): ?Theme
    {
        return $this->themes->activeTheme()
            ?? Theme::query()->orderByDesc('id')->first();
    }

    private function latestDraft(Theme $theme): ?ThemeVersion
    {
        try {
            return ThemeVersion::query()
                ->where('theme_id', $theme->id)
                ->draft()
                ->orderByDesc('id')
                ->first();
        } catch (\Throwable) {
            // An unmigrated install has no drafts; the screens reporting that must still open.
            return null;
        }
    }

    /**
     * Refuses a page of a theme of a market this employee does not hold (F-15, criterion 3).
     *
     * {@see guard()} above says whether this employee may edit an experience AT ALL; this says whether they may edit THIS one. A page is
     * reached by the id the form posts, so without this an employee scoped to one market could rename, turn off or delete a page of
     * another market's shop front. Creating one needs no such check: it is made in the theme the resolver answers for the storefront
     * being composed, which is already one of theirs. Returns null when the action may proceed.
     */
    private function refuseAnotherMarket(ExperiencePage|ThemeVersion $page): ?RedirectResponse
    {
        if ($this->permissions->mayWorkOnTheThemeOf($page)) {
            return null;
        }

        ToastMagic::error(translate('this_theme_belongs_to_another_market') . '!');

        return back();
    }

    /** Editing pages is editing the experience, and is gated on the same permission. */
    private function guard(): bool
    {
        if (config('app.mode') === 'demo') {
            ToastMagic::error(translate('you_can_not_update_this_on_demo_mode'));
            return false;
        }

        if (!$this->permissions->canEdit()) {
            ToastMagic::error(translate('you_do_not_have_permission_to_edit_a_theme') . '!');
            return false;
        }

        return true;
    }
}
