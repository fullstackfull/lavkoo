<?php

namespace App\Http\Controllers\Admin\Telemetry;

use App\Services\Marketplace\SellerOperationsOverview;
use App\Services\Analytics\Support\AnalyticsPolicy;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\Banner;
use App\Services\Analytics\Reporting\AnalyticsNavigation;
use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\Analytics\CampaignService;
use App\Services\Analytics\Reporting\AnalyticsReporting;
use App\Services\Analytics\Reporting\RealTraffic;
use App\Services\Analytics\Reporting\TakingsByCurrency;
use App\Services\Analytics\Reporting\ThingsOfTheVisits;
use App\Services\Analytics\Reporting\VisitsOverTime;
use App\Services\Analytics\Reporting\WaysThroughTheShop;
use App\Services\Analytics\Reporting\WhatEachCurrencyTook;
use App\Services\Analytics\Reporting\WhatEachWayEarned;
use App\Services\Analytics\Reporting\WhatThePartsSold;
use App\Services\Analytics\Reporting\WhenTheShopIsBusy;
use App\Services\Analytics\Reporting\WhoBuysAgain;
use App\Services\Analytics\Reporting\Window;
use App\Services\Analytics\WayToTheBasket;
use App\Services\BannerService;
use App\Services\OperationalCosts\Reports\CsvExporter;
use App\Services\Platform\Policy;
use App\Services\Privacy\FormerlyClosedAccounts;
use App\Services\Search\WordsOfTheSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Analytics area.
 *
 * Thin on purpose: it resolves the section and the date window, asks the reporting service for
 * that section's data, and renders. Every judgement about what a number means lives in the
 * reporting service, so the screens and any future export or API cannot disagree about what
 * "sessions" counts.
 */
class AnalyticsController extends BaseController
{
    public function __construct(
        private readonly AnalyticsReporting $reporting,
        private readonly CampaignService $campaigns,
        private readonly AnalyticsPermissionService $permissions,
        private readonly ThingsOfTheVisits $things,
        private readonly TakingsByCurrency $takings,
    ) {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * Signature is the project's ControllerInterface one — `?Request`, `?string $type` — because
     * BaseController declares it and PHP checks compatibility at class load. A nicer parameter
     * name here is a fatal error on every admin page.
     */
    public function index(?Request $request = null, ?string $type = null): View|JsonResponse|RedirectResponse
    {
        $request ??= request();

        // `?section[]=x` hands the request an array, and casting one to string is a PHP warning the
        // error handler turns into a throw — a 500 raised before the check below ever gets to say
        // there is no such section. A section nobody can spell is simply the default one.
        $requestedSection = $request->query('section', 'overview');
        $section = $type ?: (is_string($requestedSection) ? $requestedSection : 'overview');

        if (!AnalyticsNavigation::has($section)) {
            $section = 'overview';
        }

        // Checked before any data is fetched, so a section this admin may not open never runs its
        // queries — the difference between a page they cannot see and data they cannot reach.
        if (!$this->permissions->can($this->permissions->capabilityForSection($section))) {
            return redirect()
                ->route('admin.analytics.section', ['section' => 'overview'])
                ->with('error', translate('access_Denied') . '!');
        }

        $window = $this->window($request);

        return view('admin-views.analytics.index', [
            'section' => $section,
            'meta' => AnalyticsNavigation::meta($section),
            'navigation' => AnalyticsNavigation::grouped($this->permissions),
            'window' => $window,
            'ranges' => Window::RANGES,
            'question' => AnalyticsNavigation::question(section: $section, window: $window),
            'health' => $this->reporting->collectionHealth(),
            'data' => $this->dataFor($section, $window, $request),
        ]);
    }

    /**
     * A CSV of whatever is on screen.
     *
     * Streamed rather than built in memory: a year of daily rows for a busy dimension is not
     * something to assemble in a string before sending the first byte.
     */
    public function export(Request $request, string $dimension): StreamedResponse|RedirectResponse
    {
        if (!in_array($dimension, AnalyticsReporting::DIMENSIONS, true)
            || !$this->permissions->can(AnalyticsPermissionService::EXPORT)) {
            return back();
        }

        $window = $this->window($request);
        $breakdown = $this->reporting->breakdown($window, $dimension, 5000);

        $filename = "analytics-{$dimension}-{$window->fromDate()}-to-{$window->toDate()}.csv";

        // A visitor writes the words of a search, so none of them may arrive in Excel as a formula.
        $asAText = app(CsvExporter::class);

        return response()->streamDownload(function () use ($breakdown, $dimension, $asAText) {
            $handle = fopen('php://output', 'wb');

            // A BOM, because a merchant opens this in Excel and Arabic product names without one
            // arrive as mojibake.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                $dimension, 'sessions', 'visitors', 'new_visitors', 'pageviews', 'events',
                'bounce_rate_pct', 'engagement_rate_pct', 'avg_duration_seconds',
                'cart_adds', 'orders', 'revenue', 'conversion_rate_pct', 'share_pct',
            ]);

            foreach ($breakdown['rows'] as $row) {
                fputcsv($handle, [
                    $asAText->cell((string) $row['key']), $row['sessions'], $row['visitors'], $row['new_visitors'],
                    $row['pageviews'], $row['events'], $row['bounce_rate'], $row['engagement_rate'],
                    $row['avg_duration'], $row['cart_adds'], $row['orders'],
                    $row['revenue'] === null ? null : amountForAFile(amount: $row['revenue'], currencyCode: $breakdown['currency_code'] ?? null),
                    $row['conversion_rate'], $row['share'],
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The buyers by the month and by the source of their first purchase, every currency by itself. */
    public function exportBuyers(WhoBuysAgain $buyers, CsvExporter $exporter): StreamedResponse|RedirectResponse
    {
        if (!$this->permissions->can(AnalyticsPermissionService::EXPORT)) {
            return back();
        }

        $rows = [];

        foreach ($buyers->inEachCurrency() as $code => $of) {
            foreach (['months' => 'first_month', 'sources' => 'first_source'] as $kind => $name) {
                foreach ($of[$kind] as $key => $row) {
                    $rows[] = [
                        $code, $name, $key, $row['buyers'], $row['again'], (string) $row['again_pct'], $row['purchases'], $row['days_between'] === null ? null : (string) $row['days_between'],
                        amountForAFile(amount: $row['spent'], currencyCode: $code), amountForAFile(amount: $row['worth'], currencyCode: $code),
                    ];
                }
            }
        }

        return response()->streamDownload(static function () use ($exporter, $rows): void {
            $exporter->write(fopen('php://output', 'wb'), [
                'currency', 'by', 'first_purchase', 'buyers', 'bought_again', 'bought_again_pct', 'purchases', 'days_between_purchases', 'spent', 'spent_per_buyer',
            ], $rows);
        }, 'buyers-' . now()->toDateString() . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Create a campaign link.
     *
     * The destination is validated here and never again taken from a request — the redirect
     * endpoint only ever follows a row that passed this check.
     */
    public function storeCampaign(Request $request): RedirectResponse
    {
        if (!$this->permissions->can(AnalyticsPermissionService::CAMPAIGNS)) {
            return back()->with('error', translate('access_Denied') . '!');
        }

        $result = $this->campaigns->create($request->all(), auth('admin')->id());

        $answer = redirect()->route('admin.analytics.section', ['section' => 'campaigns']);

        if ($result['ok']) {
            return $answer->with('success', translate('campaign_link_created'));
        }

        $why = translate((string) $result['error']);

        return $answer->withInput()->with('error', $why)->withErrors(isset($result['field']) ? [$result['field'] => $why] : []);
    }

    public function toggleCampaign(Request $request, int $id): RedirectResponse
    {
        if (!$this->permissions->can(AnalyticsPermissionService::CAMPAIGNS)) {
            return back()->with('error', translate('access_Denied') . '!');
        }

        $this->campaigns->setActive($id, $request->boolean('active'));

        return redirect()->route('admin.analytics.section', ['section' => 'campaigns']);
    }

    /** The QR for one short link, as an SVG the browser can render or a merchant can save. */
    public function campaignQr(int $id): \Illuminate\Http\Response|RedirectResponse
    {
        // The same capability the campaigns section is gated on. Without it, an employee whose role
        // grants only the reports module — which implies analytics_view and nothing more — could
        // walk the ids and read every campaign's short code out of its QR.
        if (!$this->permissions->can(AnalyticsPermissionService::CAMPAIGNS)) {
            return redirect()->route('admin.analytics.section', ['section' => 'overview'])
                ->with('error', translate('access_Denied') . '!');
        }

        $campaign = $this->campaigns->find($id);

        if ($campaign === null) {
            return back();
        }

        $svg = $this->campaigns->qrSvg($campaign->code, 512);

        if ($svg === null) {
            return back();
        }

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="qr-' . $campaign->code . '.svg"',
        ]);
    }

    /** The Live screen polls this rather than reloading a page every few seconds. */
    public function live(Request $request): JsonResponse
    {
        // Gated like the section it feeds. A polled JSON feed is still the same data, and the
        // section's own check does not run for it.
        if (!$this->permissions->can($this->permissions->capabilityForSection('live'))) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        $live = $this->liveWithNames(minutes: max(1, min(120, (int) $request->query('minutes', 30))));

        return response()->json([
            ...$live,
            // The part of the page that shows it, by the view that drew it first, so the words and the amounts of the two can never differ.
            'drawn' => $live['state'] === 'not_installed' ? null : view('admin-views.analytics.partials._live-now', ['live' => $live])->render(),
        ]);
    }

    // -------------------------------------------------------------------------------------------

    private function window(Request $request): Window
    {
        return Window::askedBy(request: $request);
    }

    /** @return array<string, mixed> */
    private function searchData(Window $window): array
    {
        $unanswered = $this->reporting->breakdown($window, 'search_no_results', 50);

        return [
            'terms' => $this->reporting->breakdown($window, 'search_term', 50),
            'no_results' => $unanswered,
            'words' => $this->permissions->can(AnalyticsPermissionService::SETTINGS)
                ? app(WordsOfTheSearch::class)->toShow(unanswered: collect($unanswered['rows'] ?? [])->sortByDesc('events')->pluck('key')->map(strval(...)))
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dataFor(string $section, Window $window, Request $request): array
    {
        return match ($section) {
            'overview' => $this->overviewData($window),
            'live' => ['live' => $this->liveWithNames()],
            'campaigns' => [
                'campaigns' => $this->campaigns->all(),
                // A campaign's revenue is one sum of its whole life, in whatever money each sale was.
                'has_one_money' => $this->reporting->hasOnlyEverSoldInOneCurrency(),
                'currency_code' => $this->reporting->currencyOfEverythingSold(),
                'allowed_hosts' => app(\App\Services\Analytics\Support\CampaignDestination::class)->allowedHosts(),
                'ready' => $this->campaigns->ready(),
                // Whether a short link opens the app on a phone that has it. Without this the
                // section could not tell a merchant why their QR code opens a browser.
                'app_links' => $this->appLinkState(),
                // Per-day, per-link. The rollup has written a `campaign_link` dimension every day
                // since it was built and no section asked for it, so the day-by-day series was
                // reachable only by guessing the export URL — while this page read lifetime
                // counters off analytics_campaigns and could not answer "which day did it work".
                'per_day' => $this->withCampaignNames($this->reporting->breakdown($window, 'campaign_link', 500)),
                'earned' => $this->earnedBy('campaign_id', Window::between(now()->subDays(729)->toDateString(), now()->toDateString())),
            ],
            'acquisition' => [
                'sources' => $this->reporting->breakdown($window, 'source', 30),
                'mediums' => $this->reporting->breakdown($window, 'medium', 20),
                'campaigns' => $this->reporting->breakdown($window, 'campaign', 20),
                'basis' => $this->reporting->breakdown($window, 'attribution_basis', 10),
                'landing' => $this->reporting->breakdown($window, 'landing_path', 20),
                'earned' => $this->earnedBy('source', $window),
                'earned_by_campaign' => $this->earnedBy('campaign', $window),
                'bought' => $this->reporting->ready() ? app(RealTraffic::class)->visitsThatBought(way: 'source', window: $window) : [],
            ],
            'audience' => [
                'devices' => $this->reporting->breakdown($window, 'device', 10),
                'os' => $this->reporting->breakdown($window, 'os', 10),
                'browsers' => $this->reporting->breakdown($window, 'browser', 10),
                'countries' => $this->reporting->breakdown($window, 'country', 20),
                'languages' => $this->reporting->breakdown($window, 'language', 10),
                'app_versions' => $this->reporting->breakdown($window, 'app_version', 10),
                'new_vs_returning' => $this->reporting->breakdown($window, 'new_vs_returning', 4),
            ],
            'retention' => ['cohorts' => $this->reporting->cohorts()],
            'behaviour' => [
                'pages' => $this->reporting->breakdown($window, 'path', 50),
                'landing' => $this->reporting->breakdown($window, 'landing_path', 25),
            ],
            'catalogue' => [
                'products' => $this->things->named($this->reporting->breakdown($window, 'product', 40), 'product'),
                'categories' => $this->things->named($this->reporting->breakdown($window, 'category', 30), 'category'),
                'brands' => $this->things->named($this->reporting->breakdown($window, 'brand', 20), 'brand'),
                'banners' => $this->withBannerNames($this->reporting->breakdown($window, 'banner', 30)),
                'sections' => $this->withSectionNames($this->reporting->breakdown($window, 'theme_section', 30)),
            ],
            'search' => $this->searchData($window),
            'vendors' => [
                'shops' => $this->things->named($this->reporting->breakdown($window, 'vendor', 40), 'vendor'),
                // Storefront numbers and operational state on one screen: a shop whose traffic is
                // falling and whose automation has been suspended for a week is one story, not two.
                'attention' => $this->shopsThatNeedSomebody(),
            ],
            'funnel' => [
                'funnel' => $this->reporting->funnel($window),
                'gateways' => $this->reporting->breakdown($window, 'gateway', 10),
            ],
            'revenue' => [
                'totals' => $this->reporting->totals($window),
                'trend' => $this->reporting->trend($window),
                'sources' => $this->reporting->breakdown($window, 'source', 20),
                'campaigns' => $this->reporting->breakdown($window, 'campaign', 20),
                'currencies' => $this->reporting->ready() ? app(WhatEachCurrencyTook::class)->in($window) : [],
                'earned' => $this->earnedBy('source', $window),
                'earned_by_campaign' => $this->earnedBy('campaign', $window),
            ],
            'buyers' => $this->buyersData($request),
            'parts' => ['is_followed' => app(WayToTheBasket::class)->isFollowed(), 'parts' => $this->reporting->ready() ? app(WhatThePartsSold::class)->of($window) : []],
            'timing' => [
                'busy' => $this->reporting->ready() ? app(WhenTheShopIsBusy::class)->of($window) : null,
                'hours' => $this->reporting->breakdown($window, 'hour', 24),
                'weekdays' => $this->reporting->breakdown($window, 'weekday', 7),
            ],
            'events' => ['events' => $this->reporting->breakdown($window, 'event', 60)],
            'journeys' => $this->journeyData($request) + ['ways' => $this->reporting->ready() ? app(WaysThroughTheShop::class)->of($window) : null],
            'quality' => [
                'health' => $this->reporting->collectionHealth(),
                'excluded' => $this->reporting->excludedTraffic($window),
                'events' => $this->reporting->breakdown($window, 'event', 40),
                // What the pipeline wrote, what it threw away because a request overflowed the
                // buffer, and who it refused to measure. All three were recorded and read by
                // nothing, so a shortfall had no explanation anywhere on this screen.
                'pipeline' => $this->reporting->pipelineHealth(),
            ],
            // The clearest case in the whole control-surface audit: this page opened with
            // "Read-only for now, and honest about it" and printed config() values with no form, so
            // every privacy decision about live customer traffic was an environment variable and a
            // deploy.
            'settings' => [
                'values' => app(AnalyticsPolicy::class)->all() + app(Policy::class)->all(group: 'analytics'),
                'country_header' => app(AnalyticsPolicy::class)->countryHeader(),
                'fields' => app(Policy::class)->shownIn('analytics'),
                'left_by_formerly_closed_accounts' => app(FormerlyClosedAccounts::class)->whatIsLeft(),
            ],
            default => [],
        };
    }

    /** @return array<string, mixed> AnalyticsReporting::live() with the names of the goods in it and the money its amounts are in */
    private function liveWithNames(int $minutes = 30): array
    {
        $live = $this->reporting->live($minutes);
        $codes = [];

        foreach ($live['events'] ?? [] as $event) {
            $event->currency = $codes[(string) $event->currency] ??= $this->takings->codeOf(recorded: $event->currency);
        }

        return $live + ['names' => $this->things->namesIn($live['events'] ?? [])];
    }

    /** @return array<string, mixed> */
    private function overviewData(Window $window): array
    {
        $trend = $this->reporting->trend($window);

        return [
            'totals' => $this->reporting->totals($window),
            'trend' => $trend,
            'sky' => $trend === [] ? null : app(VisitsOverTime::class)->of(window: $window, trend: $trend),
            'sources' => $this->reporting->breakdown($window, 'source', 8),
            'devices' => $this->reporting->breakdown($window, 'device', 6),
            'pages' => $this->reporting->breakdown($window, 'path', 8),
            'funnel' => $this->reporting->funnel($window),
        ];
    }

    /** @return array<int, array<string, mixed>> SellerOperationsOverview::attentionBySeller(), each shop by its name, the most pressing first */
    private function shopsThatNeedSomebody(): array
    {
        $attention = app(SellerOperationsOverview::class)->attentionBySeller();
        $names = $this->things->named(['rows' => array_map(static fn (int $sellerId): array => ['key' => $sellerId], array_keys($attention))], 'vendor')['rows'];

        foreach ($names as $shop) {
            $attention[$shop['key']]['name'] = $shop['name'] ?? null;
        }

        uasort($attention, static fn (array $one, array $other): int => [$other['critical'], $other['issues']] <=> [$one['critical'], $one['issues']]);

        return $attention;
    }

    /**
     * @param array<string, mixed> $breakdown
     * @return array<string, mixed>
     */
    private function withCampaignNames(array $breakdown): array
    {
        $names = collect($this->campaigns->all())->pluck('row.name', 'row.id');

        foreach ($breakdown['rows'] ?? [] as $index => $row) {
            $breakdown['rows'][$index] += ['name' => $names[(int) $row['key']] ?? null, 'deleted' => !isset($names[(int) $row['key']])];
        }

        return $breakdown;
    }

    /** @return array{buyers: array<string, array<string, mixed>>, money: string|null, may_export: bool} the currency that was asked for, else the one with the most buyers */
    private function buyersData(Request $request): array
    {
        $buyers = app(WhoBuysAgain::class)->inEachCurrency();
        $asked = $request->query('money');

        return [
            'buyers' => $buyers,
            'money' => is_string($asked) && isset($buyers[$asked]) ? $asked : array_key_first($buyers),
            'may_export' => $this->permissions->can(AnalyticsPermissionService::EXPORT),
        ];
    }

    /** @return array<string, array<string, array{orders: int, revenue: float}>> what was taken over each of the ways, in each currency by itself */
    private function earnedBy(string $way, Window $window): array
    {
        return $this->reporting->ready() ? app(WhatEachWayEarned::class)->by(way: $way, window: $window) : [];
    }

    /**
     * One visitor's trail, and the id that was actually accepted.
     *
     * The id travels to the view so the lookup form repopulates from what passed this check and
     * never from the raw query: `?visitor[]=x` reaching htmlspecialchars() in the blade took the
     * whole section down, and a guard here that the view then works around buys nothing.
     *
     * @return array<string, mixed>
     */
    private function journeyData(Request $request): array
    {
        $value = $request->query('visitor');
        $visitorId = is_string($value) ? trim($value) : '';

        $journey = $visitorId !== '' ? $this->reporting->journey($visitorId) : null;

        return [
            'visitor' => $visitorId,
            'journey' => $journey,
            'names' => $this->things->namesIn(collect($journey['events'] ?? [])->flatten()),
            'has_one_money' => $this->reporting->hasOnlyEverSoldInOneCurrency(),
            'currency_code' => $this->reporting->currencyOfEverythingSold(),
        ];
    }

    /**
     * Banners, named the way the merchant recognises them.
     *
     * Not ThingsOfTheVisits: the banner form has no title field, so almost every banner's `title` is
     * null and a table of blank labels would be useless. What identifies a banner to the person
     * who placed it is where it sits — "Main Banner", "Home Promo Banner" — so that is the label,
     * with the title added when there happens to be one.
     *
     * @param  array<string, mixed>  $breakdown
     * @return array<string, mixed>
     */
    /**
     * Composed sections, named by what they are rather than by a row id.
     *
     * A merchant reading "#4014: 812 views" has to go and look it up. The type and the page it
     * sits on are what they arranged, so that is what the report says.
     *
     * @param  array<string, mixed>  $breakdown
     * @return array<string, mixed>
     */
    private function withSectionNames(array $breakdown): array
    {
        if (($breakdown['rows'] ?? []) === []) {
            return $breakdown;
        }

        $ids = array_filter(array_map(static fn (array $row) => (int) $row['key'], $breakdown['rows']));

        if ($ids === []) {
            return $breakdown;
        }

        try {
            $sections = \App\Models\ThemeSection::whereIn('id', $ids)->get(['id', 'type', 'page'])->keyBy('id');
            $labels = app(\App\Services\Theme\SectionRegistry::class)->types();
        } catch (\Throwable) {
            return $breakdown;
        }

        foreach ($breakdown['rows'] as $index => $row) {
            $section = $sections[(int) $row['key']] ?? null;

            $breakdown['rows'][$index]['name'] = $section === null
                ? null
                : translate($labels[$section->type]['label'] ?? $section->type)
                    . ' — ' . translate($section->page);
        }

        return $breakdown;
    }

    private function withBannerNames(array $breakdown): array
    {
        if (($breakdown['rows'] ?? []) === []) {
            return $breakdown;
        }

        $ids = array_filter(array_map(static fn (array $row) => (int) $row['key'], $breakdown['rows']));

        if ($ids === []) {
            return $breakdown;
        }

        try {
            $banners = Banner::whereIn('id', $ids)->get(['id', 'title', 'banner_type'])->keyBy('id');
        } catch (\Throwable) {
            return $breakdown;
        }

        foreach ($breakdown['rows'] as $index => $row) {
            $banner = $banners[(int) $row['key']] ?? null;

            $breakdown['rows'][$index]['name'] = $banner === null
                ? null
                : trim(($banner->title ? $banner->title . ' — ' : '')
                    . (app(BannerService::class)->getPlacementTag($banner->banner_type)
                        ?? (string) $banner->banner_type));
            $breakdown['rows'][$index]['deleted'] = $banner === null;
        }

        return $breakdown;
    }

    /**
     * Whether campaign short links currently open the mobile app.
     *
     * Three things have to line up: the app has to be set up at all, /go/* has to be on the
     * published path list, and the file on disk has to actually carry that list. Any one of them
     * missing means a QR code on a poster opens a browser, and the campaigns section is where a
     * merchant would look to find out why.
     *
     * @return array<string, mixed>
     */
    private function appLinkState(): array
    {
        $links = app(\App\Services\DeepLink\AppLinkService::class);
        $writer = app(\App\Services\DeepLink\AssociationFileWriter::class);

        $path = '/' . trim((string) config('analytics.campaigns.path', 'go'), '/') . '/x';
        $published = $writer->published();
        $settings = $links->settings();

        return [
            'configured' => $links->isConfiguredForAnyPlatform(),
            'campaign_path_is_published' => $links->opensTheApp($path),
            // A file that does not exist, or exists and names no app, is not "current" — it is a
            // deployment where nothing opens the app. Reporting it as current told the merchant
            // their poster worked when nothing had ever been published.
            'files_are_current' => $writer->isCurrent($settings),
            'published_claims_an_app' => $published['claims_an_app'],
            'setup_url' => route('admin.system-setup.app-deep-link'),
        ];
    }

}
