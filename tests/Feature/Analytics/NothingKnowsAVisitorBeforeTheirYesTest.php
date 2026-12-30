<?php

namespace Tests\Feature\Analytics;

use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Privacy\ConsentRules;
use App\Services\Telemetry\TelemetryRecorder;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The home page hands out no cookie to know a visitor by before their yes, none where nothing is measured, and takes back what was left after a no. */
class NothingKnowsAVisitorBeforeTheirYesTest extends TestCase
{
    use OpensTheWholeShop, SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->operatingRule(key: 'analytics_enabled', value: true);
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_home_page_leaves_no_cookie_of_measuring_before_a_yes(): void
    {
        $this->assertSame([], $this->cookiesOfMeasuring($this->home()));
        $this->assertSame([], $this->cookiesOfMeasuring($this->home(answer: PrivacyGate::REFUSED)));
        $this->assertSame([TelemetryRecorder::VISITOR_COOKIE], $this->cookiesOfMeasuring($this->home(answer: PrivacyGate::ACCEPTED)));
    }

    public function test_the_home_page_leaves_none_where_nothing_is_measured(): void
    {
        $this->operatingRule(key: 'analytics_enabled', value: false);

        foreach ([null, PrivacyGate::ACCEPTED, PrivacyGate::REFUSED] as $answer) {
            $this->assertSame([], $this->cookiesOfMeasuring($this->home(answer: $answer)), (string) $answer);
        }
    }

    public function test_a_no_takes_back_the_cookies_that_were_left(): void
    {
        $page = $this->home(answer: PrivacyGate::REFUSED, cookies: [TelemetryRecorder::VISITOR_COOKIE => 'known', VisitorContext::CAMPAIGN_COOKIE => 'spring']);

        $page->assertCookieExpired(TelemetryRecorder::VISITOR_COOKIE);
        $page->assertCookieExpired(VisitorContext::CAMPAIGN_COOKIE);
    }

    public function test_the_basket_the_sign_in_and_the_language_wait_for_no_answer(): void
    {
        $names = array_map(static fn ($cookie): string => $cookie->getName(), $this->home()->headers->getCookies());

        $this->assertContains(config('session.cookie'), $names);
    }

    public function test_nobody_is_known_for_an_experiment_before_a_yes(): void
    {
        $this->assertNull(app(VisitorContext::class)->visitorId(Request::create('/')));
    }

    public function test_an_owner_who_only_tells_measures_until_the_no(): void
    {
        $this->operatingRule(key: ConsentRules::RULE, value: ['SA' => ConsentRules::TELL]);

        $this->assertSame([TelemetryRecorder::VISITOR_COOKIE], $this->cookiesOfMeasuring($this->home()));
        $this->assertSame([], $this->cookiesOfMeasuring($this->home(answer: PrivacyGate::REFUSED)));
    }

    private function home(?string $answer = null, array $cookies = []): TestResponse
    {
        foreach ([VisitorContext::class, PrivacyGate::class] as $ofOneRequest) {
            $this->app->forgetInstance($ofOneRequest);
        }
        cookie()->flushQueuedCookies();

        return $this->withUnencryptedCookies($cookies + ($answer === null ? [] : [PrivacyGate::CONSENT_COOKIE => $answer]))
            ->get('/', ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/126.0'])->assertOk();
    }

    /** @return list<string> */
    private function cookiesOfMeasuring(TestResponse $page): array
    {
        $names = [];
        foreach ($page->headers->getCookies() as $cookie) {
            if (!$cookie->isCleared() && in_array($cookie->getName(), [TelemetryRecorder::VISITOR_COOKIE, VisitorContext::CAMPAIGN_COOKIE], true)) {
                $names[$cookie->getName()] = true;
            }
        }

        return array_keys($names);
    }
}
