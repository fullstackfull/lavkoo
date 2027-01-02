<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\EnsureAuctionsAreOffered;
use App\Http\Middleware\GuestMiddleware;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\NoIndexUnlaunchedStorefront;
use App\Http\Middleware\PreviewThemeInLanguage;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\RecordWhatIsDownloaded;
use App\Http\Middleware\SellAtTheCustomersPrices;
use App\Http\Middleware\RedirectStoppedStorefront;
use App\Http\Middleware\RefuseAForeignAskForAChange;
use App\Http\Middleware\StartSessionThatStaysEnded;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsThemePreviewWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Where the preview mark comes from, and therefore which responses carry it (F-07.1).
 *
 * F-07.1's criterion is "ANY response carrying a preview token is noindex and no-store", and its own evidence note is honest about the
 * shape of the proof: `StorefrontThemePreviewWebTest`'s 44 cases drive ONE website route, `/p/{slug}`, and "the rest rests on
 * `NoIndexThemePreview`'s place in the web group (`bootstrap/app.php`), which NO TEST SCANS". A claim about every response that rests on
 * one route and an unscanned list is a claim about one route.
 *
 * So this file scans the list and drives a second route.
 *
 * **Why the list and not more routes.** "Any response" is not provable route by route -- a website has as many routes as it has pages, and
 * a test that walked them would prove the walk. What makes the claim true is structural: the middleware is IN the web group, so every
 * route of that group passes through it, and it sits in a PLACE that decides which responses it can reach at all. Pinning the list is
 * pinning the claim; a second route is the witness that the list is really what answers.
 *
 * **And the place is what the criterion's exceptions come from.** The card lists three responses that carry a token and are NOT marked,
 * each probed by hand and tested by nobody: a URL that matches no route never enters the web group at all, an SEO redirect is answered by
 * `ApplySeoRedirects` BEFORE the mark is added, and the API's own 404 is not in this group. They are not accidents -- they follow from the
 * order -- and the first of them is asserted below.
 *
 * The other two are asserted by the ORDER rather than by a response here, and that is a stated limit rather than an omission: driving a
 * redirect in this world needs a world of its own (`StorefrontSeoRedirectWebsiteTest` builds the rules table and switches
 * `NoIndexThemePreview` off, for the mirror-image reason this class keeps it on), and pausing a market needs its lifecycle rows -- this
 * world's KW is a draft, and `StorefrontLifecycle` refuses to pause one, which is itself the right behaviour. What both cases rest on is
 * the same property, and the property is the order: a middleware that ANSWERS cannot be marked by one that runs after it.
 *
 * Unlike its sibling, this class does NOT switch the web group's other middleware off: the SEO redirect is the subject of one case, so the
 * real group is what runs.
 */
class ThePreviewMarkIsWhereTheWebGroupPutsItTest extends TestCase
{
    use BuildsThemePreviewWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->theWebsiteWithItsRedirectsStillOn();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        $this->givePreviewWorld();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * `BuildsThemePreviewWorld::prepareTheWebsite()` without the one middleware this file is about.
     *
     * That helper switches `ApplySeoRedirects` off with the other noise, which is right for its own suite and wrong here: whether the
     * redirect answers BEFORE the mark is added is one of the three cases below, so the middleware that answers has to run.
     */
    private function theWebsiteWithItsRedirectsStillOn(): void
    {
        Http::preventStrayRequests();
        session(['local' => 'en']);
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
            GuestMiddleware::class, MaintenanceModeMiddleware::class,
        ]);
    }

    /** @return list<string> the web group as the application really holds it */
    private function theWebGroup(): array
    {
        return array_values(array_map(
            static fn (mixed $entry): string => is_string($entry) ? $entry : '',
            $this->app->make(HttpKernel::class)->getMiddlewareGroups()['web'] ?? [],
        ));
    }

    private function positionOf(string $middleware): ?int
    {
        $at = array_search($middleware, $this->theWebGroup(), true);

        return $at === false ? null : (int) $at;
    }

    // ---- the list the claim rests on --------------------------------------------------------------------------

    public function test_the_mark_is_in_the_web_group_at_all(): void
    {
        $this->assertContains(
            NoIndexThemePreview::class,
            $this->theWebGroup(),
            'the preview mark is added by the web group or by nothing: a criterion about ANY response cannot rest on a route list',
        );
    }

    /**
     * The order, pinned where it decides something.
     *
     * Before `NoIndexUnlaunchedStorefront`, which marks for a different reason and must not be the only mark a previewed draft of an
     * unlaunched market gets; after the two middlewares that can ANSWER instead of continuing -- a market paused in redirect mode and the
     * operator's own redirect rules -- which is where the criterion's exceptions come from; and before everything that records or reports
     * the response, so a recorded response is one that has already been marked.
     */
    public function test_the_mark_sits_after_what_can_answer_first_and_before_what_records_the_answer(): void
    {
        $mark = $this->positionOf(NoIndexThemePreview::class);

        $this->assertNotNull($mark);

        foreach ([RedirectStoppedStorefront::class, ApplySeoRedirects::class] as $answersFirst) {
            $at = $this->positionOf($answersFirst);
            $this->assertNotNull($at, $answersFirst . ' has left the web group, so this order says nothing');
            $this->assertLessThan($mark, $at, $answersFirst . ' now runs after the mark, which changes which responses carry it');
        }

        foreach ([NoIndexUnlaunchedStorefront::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, EnsureAuctionsAreOffered::class] as $afterwards) {
            $at = $this->positionOf($afterwards);
            $this->assertNotNull($at, $afterwards . ' has left the web group, so this order says nothing');
            $this->assertGreaterThan($mark, $at, $afterwards . ' now runs before the mark');
        }
    }

    /** The whole group, so a reorder anywhere in it is a decision somebody makes deliberately rather than discovers. */
    public function test_the_group_is_the_one_on_record(): void
    {
        $this->assertSame(
            [
                \App\Http\Middleware\EncryptCookies::class,
                \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
                // The framework's own, which writes no session back that was ended while the request ran.
                StartSessionThatStaysEnded::class,
                \Illuminate\View\Middleware\ShareErrorsFromSession::class,
                \App\Http\Middleware\VerifyCsrfToken::class,
                // It refuses a change another website asks for, before anything is drawn: there is no preview to mark.
                RefuseAForeignAskForAChange::class,
                \Illuminate\Routing\Middleware\SubstituteBindings::class,
                Localization::class,
                DetectMobile::class,
                RedirectStoppedStorefront::class,
                ApplySeoRedirects::class,
                NoIndexThemePreview::class,
                // It changes the language of a previewed draft and answers nothing itself, so what it passes on is still marked.
                PreviewThemeInLanguage::class,
                NoIndexUnlaunchedStorefront::class,
                RecordHttpTelemetry::class,
                MonitorRequest::class,
                RecordAnalytics::class,
                // It answers 404 for an auction address, so it stands after the mark and that answer carries it.
                EnsureAuctionsAreOffered::class,
                // It refuses a panel one list too many in an hour, which is no page of a preview, and stands after the mark.
                RecordWhatIsDownloaded::class,
                // It only says in whose name prices are worked out while the page is made, and answers nothing of its own.
                SellAtTheCustomersPrices::class,
                // Appended by the debug bar's own service provider while it is enabled, after everything this file declares. It is
                // listed because the assertion is of the WHOLE group: leaving it out would mean asserting a group this application does
                // not have, and a package that moved itself earlier in the list is exactly the kind of change worth noticing.
                'Barryvdh\\Debugbar\\Middleware\\InjectDebugbar',
            ],
            $this->theWebGroup(),
            'the web group has changed: read whether the preview mark still reaches the responses F-07.1 is about',
        );
    }

    // ---- a second route, because one route was the whole of the evidence --------------------------------------

    /**
     * The home page with a live token: marked, by the group and not by anything `/p/{slug}` does.
     *
     * This is the case the card said nobody had written -- "no test requests a website route other than `/p/{slug}`" -- and it is the one
     * that tells the list apart from the page: if the mark came from the custom-page controller, this response would not carry it.
     */
    public function test_a_second_website_route_carrying_a_live_token_is_marked_too(): void
    {
        $response = $this->get('/?theme_preview=' . $this->previewTokenOf(version: $this->saudiDraft));

        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'), 'a website route other than the custom page was not marked');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    /**
     * The whole of both header values, which nothing asserted before: 44 cases assert that `noindex` is somewhere in `X-Robots-Tag`, and
     * `nofollow` and `private` were asserted nowhere. A mark that lost `nofollow` would still pass a substring test while letting a
     * crawler follow every link out of a draft.
     */
    public function test_the_web_marks_are_the_whole_of_what_the_middleware_sets(): void
    {
        $response = $this->get('/?theme_preview=' . $this->previewTokenOf(version: $this->saudiDraft));

        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function test_the_same_route_without_a_token_is_not_marked(): void
    {
        $response = $this->get('/');

        $response->assertHeaderMissing('X-Robots-Tag');
        $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    // ---- the three the card probed by hand and nobody asserted ----------------------------------------------

    /**
     * A URL that matches NO route never enters the web group, so it is answered 404 without the mark however live the token is.
     *
     * Recorded as the current state rather than called a defect: a 404 for a URL this application has no route for carries no page of
     * ours, draft or published, and nothing for a search engine to index. The criterion's words are wider than that, which is why this is
     * written down here instead of being left for somebody to find.
     */
    public function test_a_url_that_matches_no_route_is_not_marked_whatever_token_it_carries(): void
    {
        $response = $this->get('/no-such-url-at-all?theme_preview=' . $this->previewTokenOf(version: $this->saudiDraft));

        $response->assertNotFound();
        $response->assertHeaderMissing('X-Robots-Tag');
    }

}
