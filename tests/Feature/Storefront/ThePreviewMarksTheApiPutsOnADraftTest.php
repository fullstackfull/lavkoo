<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsThemePreviewWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/**
 * What the API puts on a DRAFT, and what it deliberately does not put on a published page (F-07.1, the owner's item 5 of the round-12
 * direction: "correct the requirement's wording to match the behaviour actually proven, separating the API response from the web pages'
 * noindex controls").
 *
 * **The two halves really are different, and conflating them is what made the criterion unprovable as worded.** On the WEB the mark is
 * added by a middleware that keys on the token's PRESENCE -- `NoIndexThemePreview` asks `$request->query('theme_preview')` and nothing
 * about whether that token is live -- so every web response to a request carrying one is marked, the 404 of a matched route included.
 * That is the right rule for a browser: the URL is in somebody's history whatever the token turned out to be, and the middleware cannot
 * tell a tampered token from a mistyped one. In the API the mark is added by the CONTROLLER to the payload it is about --
 * `ThemeSectionController::markAsDraft`, called only on the branch that serves a draft -- so a request whose token is not live is served
 * the PUBLISHED page, with its ETag and its ordinary cacheability, and marking that would mean telling every client not to cache a page
 * that is public.
 *
 * So "ANY response carrying a preview token is noindex and no-store" is true of the web and false of the API, and the criterion is split
 * in two on the tracker rather than left standing over both.
 *
 * **A stale note corrected while this was written.** The verifier note on the card says the API answer "gets Cache-Control no-store,
 * private from ThemeSectionController::home but no X-Robots-Tag", and proposes wording that says the API "carries no noindex header".
 * That was main's behaviour and is no longer true: `markAsDraft` sets `X-Robots-Tag: noindex, nofollow` as well, added in `e2b21b89`. The
 * proposed wording would have written yesterday's behaviour into the requirement.
 *
 * **What this class adds to the 49 cases already in {@see StorefrontThemePreviewTokenTest}**, which assert `noindex` and `no-store` on a
 * draft and the absence of `no-store` on the published answer: the exact and complete header values rather than a substring of them,
 * `private` on `/theme/sections` (the card's own note says only `no-store` was asserted there), `nofollow` (asserted nowhere before this),
 * and the ABSENCE of the robots mark on the published page both routes serve for a token that is not live -- which is the clause that
 * tells the API's rule apart from the web's and the reason the criterion had to be split.
 */
class ThePreviewMarksTheApiPutsOnADraftTest extends TestCase
{
    use BuildsThemePreviewWorld;
    use BuildsThemeWorld;

    private const DRAFT_HEADERS = ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private'];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        $this->givePreviewWorld();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();

        parent::tearDown();
    }

    // ---- the draft: the whole header value, on both routes ------------------------------------------------------

    public function test_the_home_page_of_a_live_token_carries_exactly_the_marks_of_a_draft(): void
    {
        $response = $this->appHome(token: $this->previewTokenOf(version: $this->saudiDraft));

        $this->assertAppServes(height: self::SAUDI_DRAFT, response: $response);
        $this->assertSame(
            self::DRAFT_HEADERS,
            $this->theMarksOn($response->headers->all()),
            'the app is served a draft whose headers are not the ones a draft is meant to carry',
        );
    }

    /** `private` on this route is the gap the card names: "private is asserted on /theme/home only". */
    public function test_the_sections_of_a_live_token_carry_exactly_the_marks_of_a_draft(): void
    {
        $response = $this->appSections(token: $this->previewTokenOf(version: $this->saudiDraft));

        $this->assertAppServes(height: self::SAUDI_DRAFT, response: $response);
        $this->assertSame(self::DRAFT_HEADERS, $this->theMarksOn($response->headers->all()));
    }

    // ---- and the published page, which is where the API's rule parts from the web's -----------------------------

    /**
     * The clause that makes the split necessary: a token that is not live gets the PUBLISHED page, and the published page carries no
     * robots mark and no `no-store`, because it is the public page and telling clients not to cache it would cost every one of them the
     * download.
     */
    #[DataProvider('tokensThatAreNotLive')]
    public function test_the_home_page_served_for_a_token_that_is_not_live_carries_no_draft_marks(string $kind): void
    {
        $response = $this->appHome(token: $this->tokenThatIsNotLive(kind: $kind));

        $this->assertAppServes(height: self::SAUDI_PUBLISHED, response: $response);
        $response->assertHeaderMissing('X-Robots-Tag');
        $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertHeader('ETag');
    }

    #[DataProvider('tokensThatAreNotLive')]
    public function test_the_sections_served_for_a_token_that_is_not_live_carry_no_draft_marks(string $kind): void
    {
        $response = $this->appSections(token: $this->tokenThatIsNotLive(kind: $kind));

        $this->assertAppServes(height: self::SAUDI_PUBLISHED, response: $response);
        $response->assertHeaderMissing('X-Robots-Tag');
        $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_request_with_no_token_at_all_carries_no_draft_marks(): void
    {
        $response = $this->appHome();

        $this->assertAppServes(height: self::SAUDI_PUBLISHED, response: $response);
        $response->assertHeaderMissing('X-Robots-Tag');
    }

    /**
     * And with the storefront switches OFF -- which is how the platform ships -- a draft is still marked.
     *
     * The card claims this ("the marks do not depend on the storefront switches") and no test ran it. It matters because the switches
     * are off on every shop today: if the marks depended on them, every preview served right now would be cacheable and indexable.
     */
    public function test_a_draft_is_marked_with_the_storefront_switches_off_too(): void
    {
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.themes.enabled' => false]);

        $response = $this->appHome(token: $this->previewTokenOf(version: $this->saudiDraft));

        $response->assertOk();
        $response->assertJsonPath('preview', true);
        $this->assertSame(
            self::DRAFT_HEADERS,
            $this->theMarksOn($response->headers->all()),
            'a draft served while the storefront switches are off -- which is every shop today -- is not marked',
        );
    }

    // ---- where each mark comes from, so the split cannot silently un-split --------------------------------------

    /**
     * The API marks the PAYLOAD and the web marks the REQUEST, which is the whole of the difference.
     *
     * Asserted on the source because it is a claim about which branch does the marking, and a response cannot show that: a controller
     * that moved its call to `markAsDraft` out of the draft branch would mark the published page too, and every test above would still
     * pass except these.
     */
    public function test_the_api_marks_the_draft_branch_and_not_the_request(): void
    {
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/RestAPI/v1/ThemeSectionController.php'));

        $this->assertSame(
            2,
            preg_match_all('/\$this->markAsDraft\(/', $controller),
            'the API no longer marks its draft from exactly the two places it serves one from: read whether the published page is now '
            . 'marked too, which would make it uncacheable for every client',
        );
        $this->assertStringContainsString(
            "return \$response->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex, nofollow');",
            $controller,
            'the marks the API puts on a draft have changed',
        );
    }

    public function test_the_web_marks_the_request_and_not_the_payload(): void
    {
        $middleware = (string) file_get_contents(base_path('app/Http/Middleware/NoIndexThemePreview.php'));

        $this->assertStringContainsString(
            'if ($request->query(StorefrontThemeRenderer::PREVIEW_TOKEN_KEY))',
            $middleware,
            'the web mark no longer keys on the token being PRESENT: a browser that was sent a preview link now keeps whichever response '
            . 'it got in its cache and offers the URL to crawlers',
        );
        $this->assertStringContainsString("'X-Robots-Tag', 'noindex, nofollow'", $middleware);
        $this->assertStringContainsString("'Cache-Control', 'no-store, private'", $middleware);
    }

    /**
     * The marks on a response, read in a fixed order so the assertion is of the whole value.
     *
     * @param array<string, list<string|null>> $headers
     * @return array<string, string>
     */
    private function theMarksOn(array $headers): array
    {
        $marks = [];

        foreach (['X-Robots-Tag', 'Cache-Control'] as $name) {
            $marks[$name] = implode(', ', $headers[strtolower($name)] ?? []);
        }

        return $marks;
    }
}
