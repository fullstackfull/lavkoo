<?php

namespace Tests\Feature\Analytics;

use App\Providers\AppServiceProvider;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Privacy\ConsentRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * No page brings a tag of an advertising company to life by itself: each stands in the template that consent.js opens after a yes, and a visitor who said no is
 * not sent one at all.
 */
class NoAdvertisingCompanyIsAskedBeforeAYesTest extends TestCase
{
    use OpensTheWholeShop, SetsAnOperatingRule;

    private const TAGS = [
        'meta_pixel' => 'connect.facebook.net', 'linkedin_insight' => 'snap.licdn.com', 'tiktok_tag' => 'analytics.tiktok.com', 'snapchat_tag' => 'sc-static.net',
        'twitter_tag' => 'static.ads-twitter.com', 'pinterest_tag' => 's.pinimg.com', 'google_tag_manager' => 'googletagmanager.com/gtm.js', 'google_analytics' => 'googletagmanager.com/gtag',
    ];

    private const A_PRODUCT = '/product/lamp-12';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
        $this->operatingRule(key: 'sharethis_property_id', value: 'the-id-of-the-share-buttons');
        DB::table('analytic_scripts')->delete();
        foreach (array_keys(self::TAGS) as $type) {
            $this->shop->row('analytic_scripts', 'platform', ['type' => $type, 'script_id' => "the-id-of-$type", 'is_active' => 1]);
        }
        Cache::flush();
        (new AppServiceProvider($this->app))->boot();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function pages(): array
    {
        return ['the home page' => ['/'], 'the products' => ['/products'], 'the contacts' => ['/contacts'], 'the blog' => ['/blog'], 'a product' => [self::A_PRODUCT]];
    }

    #[DataProvider('pages')]
    public function test_every_tag_waits_in_the_template_until_the_visitor_answers(string $address): void
    {
        [$live, $held, $attributes] = $this->pageOf(address: $address);

        foreach (self::TAGS as $type => $company) {
            $this->assertStringNotContainsString($company, $live, $type);
            $this->assertStringContainsString($company, $held, $type);
            $this->assertStringContainsString("the-id-of-$type", $held);
        }
        $this->assertStringContainsString('data-asks="1"', $attributes);
        $this->assertStringContainsString('data-starts="0"', $attributes);
        $this->assertStringContainsString('data-consent-open', $live, 'The answer can be changed later.');
    }

    public function test_no_page_runs_a_script_of_another_house_before_the_answer(): void
    {
        foreach (array_merge(...array_values(self::pages())) as $address) {
            $this->assertSame([], $this->foreignScriptsIn($this->pageOf(address: $address)[0]), $address);
        }
        $this->assertStringContainsString('platform-api.sharethis.com', $this->pageOf(address: self::A_PRODUCT)[3], 'The share buttons wait and are not lost.');
        $this->assertStringNotContainsString('sharethis', $this->pageOf(address: self::A_PRODUCT, answer: PrivacyGate::REFUSED)[3]);
    }

    public function test_a_shop_whose_only_tag_is_the_share_buttons_asks_too(): void
    {
        DB::table('analytic_scripts')->delete();
        Cache::flush();
        (new AppServiceProvider($this->app))->boot();
        config(['analytics.enabled' => false]);

        $this->assertStringContainsString('data-asks="1"', $this->pageOf(address: self::A_PRODUCT)[2]);
        $this->operatingRule(key: 'sharethis_property_id', value: '');
        $this->assertStringContainsString('data-asks="0"', $this->pageOf(address: self::A_PRODUCT)[2]);
    }

    public function test_a_visitor_who_said_no_is_sent_no_tag(): void
    {
        [$live, $held] = $this->pageOf(address: '/', answer: PrivacyGate::REFUSED);

        foreach (self::TAGS as $type => $company) {
            $this->assertStringNotContainsString($company, $live . $held, $type);
        }
    }

    public function test_a_browser_that_asks_not_to_be_tracked_is_neither_asked_nor_sent_a_tag(): void
    {
        $this->operatingRule(key: 'analytics_respect_do_not_track', value: true);
        [$live, $held, $attributes] = $this->pageOf(address: '/', headers: ['Sec-GPC' => '1']);

        $this->assertStringNotContainsString('connect.facebook.net', $live . $held);
        $this->assertStringContainsString('data-asks="0"', $attributes);
    }

    public function test_the_tags_start_by_themselves_only_where_the_owner_said_so(): void
    {
        foreach ([[ConsentRules::ASK_FIRST, 1, 0], [ConsentRules::TELL, 1, 1], [ConsentRules::DO_NOT_ASK, 0, 1]] as [$rule, $asks, $starts]) {
            $this->operatingRule(key: ConsentRules::RULE, value: ['SA' => $rule]);
            $attributes = $this->pageOf(address: '/')[2];

            $this->assertStringContainsString("data-asks=\"$asks\"", $attributes, $rule);
            $this->assertStringContainsString("data-starts=\"$starts\"", $attributes, $rule);
        }
    }

    public function test_a_no_is_as_easy_as_a_yes_and_kept_as_long(): void
    {
        [, , $attributes, $page] = $this->pageOf(address: '/');

        $this->assertSame(2, preg_match_all('~<button type="button" class="([^"]+)" id="cookie-(?:reject|accept)">~', $page, $buttons));
        $this->assertSame(...array_map(static fn (string $class): string => trim(str_replace('cookie-accept', '', $class)), $buttons[1]));
        $this->assertStringContainsString('data-days="180"', $attributes);
        $this->assertSame(1, preg_match("~'; max-age=' \+ 60 \* 60 \* 24 \* Number\(held\.dataset\.days\)~", (string) file_get_contents(public_path('assets/front-end/js/consent.js'))));
    }

    /** @return list<string> the hosts of the scripts of a page that are not the shop's own */
    private function foreignScriptsIn(string $page): array
    {
        preg_match_all('~<(?:script|iframe)[^>]*\ssrc=["\'](?:https?:)?//([^/"\']+)~i', $page, $found);

        return array_values(array_diff(array_unique($found[1]), [parse_url((string) config('app.url'), PHP_URL_HOST), 'localhost']));
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} what stands outside the template, what stands in it, its attributes and the whole page */
    private function pageOf(string $address, ?string $answer = null, array $headers = []): array
    {
        $this->app->forgetInstance(PrivacyGate::class);
        $page = (string) $this->withUnencryptedCookies($answer === null ? [] : [PrivacyGate::CONSENT_COOKIE => $answer])
            ->get($address, $headers + ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/126.0'])->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<template id="consent"([^>]*)>(.*?)</template>~s', $page, $found), $address);

        $live = (string) preg_replace('~<template [^>]*data-consent-tags[^>]*>.*?</template>~s', '', $page);
        $this->assertStringNotContainsString('analytics-beacon.js', $live, 'What the shop itself measures waits as well.');

        return [$live, $found[2], $found[1], $page];
    }
}
