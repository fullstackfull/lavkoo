<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\KeepTheSignInOnHttps;
use App\Http\Middleware\SayHowAPageMayBeUsed;
use App\Services\Security\PageSourceReports;
use App\Services\Security\WhereAPageMayLoadFrom;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Lottery;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response as Answer;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The cookies of a sign-in follow the browser's own connection, and every page says which devices it uses, from where it loads and for how long it keeps to https. */
class ASignInStaysOnHttpsAndAPageSaysWhatItMayUseTest extends TestCase
{
    use SetsAnOperatingRule;

    protected function tearDown(): void
    {
        Lottery::determineResultsNormally();
        parent::tearDown();
    }

    /** @return iterable<string, array{0: string, 1: array<string, string>, 2: array<string, mixed>, 3: bool}> */
    public static function connections(): iterable
    {
        yield 'a shop on plain http still signs in' => ['http://shop.test/sign-in-here', [], [], false];
        yield 'a shop on https' => ['https://shop.test/sign-in-here', [], [], true];
        yield 'https that ends at a proxy nobody named' => ['http://shop.test/sign-in-here', ['X-Forwarded-Proto' => 'https'], [], true];
        yield 'a shop that writes every address with https' => ['http://shop.test/sign-in-here', [], ['session.shop_forces_https' => true], true];
        yield 'the installation decided against it' => ['https://shop.test/sign-in-here', [], ['session.secure' => false], false];
        yield 'the installation decided for it' => ['http://shop.test/sign-in-here', [], ['session.secure' => true], true];
    }

    #[DataProvider('connections')]
    public function test_the_cookies_of_a_sign_in_follow_the_connection(string $address, array $headers, array $settings, bool $isHttpsOnly): void
    {
        config(['session.driver' => 'file', ...$settings]);
        Route::middleware('web')->get('sign-in-here', static fn () => response('ok')->withCookie(Cookie::make('remember_me', 'x')));

        $cookies = collect($this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get($address, $headers)->headers->getCookies())->keyBy(fn ($cookie) => $cookie->getName());

        foreach ([config('session.cookie'), 'XSRF-TOKEN', 'remember_me'] as $name) {
            $this->assertSame($isHttpsOnly, $cookies[$name]->isSecure(), $name);
        }
        $this->assertSame($settings['session.secure'] ?? null, config('session.secure'), 'the next request decides for itself');
    }

    public function test_the_session_ships_with_no_decision_of_its_own(): void
    {
        $this->assertNull(config('session.secure'));
        $this->assertContains(KeepTheSignInOnHttps::class, (new \ReflectionProperty(app(\Illuminate\Contracts\Http\Kernel::class), 'middleware'))->getValue(app(\Illuminate\Contracts\Http\Kernel::class)));
    }

    public function test_a_page_closes_what_it_does_not_use_and_a_frame_of_a_payment_keeps_what_it_needs(): void
    {
        $shop = (string) $this->answerOf('/products')->headers->get('Permissions-Policy');
        $panel = (string) $this->answerOf('/admin/dashboard')->headers->get('Permissions-Policy');

        $this->assertStringContainsString('usb=()', $shop);
        $this->assertStringContainsString('camera=(self)', $panel);
        foreach (['payment', 'publickey', 'geolocation', 'microphone', 'camera'] as $leftAlone) {
            $this->assertStringNotContainsString($leftAlone, $shop);
        }
        $this->assertStringNotContainsString('payment', $panel);
    }

    public function test_sources_are_watched_and_never_refused(): void
    {
        $this->operatingRule(key: WhereAPageMayLoadFrom::SWITCH, value: true);
        getWebConfig(name: 'company_name');
        $panel = $this->answerOf('/admin/dashboard')->headers;
        $this->assertStringContainsString("object-src 'none'", (string) $panel->get('Content-Security-Policy-Report-Only'));
        $this->assertFalse($panel->has('Content-Security-Policy'));

        Lottery::alwaysLose();
        $this->assertFalse($this->answerOf('/products')->headers->has('Content-Security-Policy-Report-Only'));
        Lottery::alwaysWin();
        $this->assertTrue($this->answerOf('/products')->headers->has('Content-Security-Policy-Report-Only'));
        $this->assertFalse($this->answerOf('/products', new Response('{}', 200, ['Content-Type' => 'application/json']))->headers->has('Content-Security-Policy-Report-Only'));

        // What is no page of its own is the same answer every time, whoever asks and however the lot falls.
        foreach ([403, 404, 500, 302] as $status) {
            $this->assertFalse($this->answerOf('/products', new Response('page', $status))->headers->has('Content-Security-Policy-Report-Only'), (string) $status);
        }

        $this->operatingRule(key: WhereAPageMayLoadFrom::SWITCH, value: false);
        getWebConfig(name: 'company_name');
        $this->assertFalse($this->answerOf('/admin/dashboard')->headers->has('Content-Security-Policy-Report-Only'));
    }

    /** The header is no reason of its own to ask the database: a page made while the settings are not at hand is not watched, the next one is. */
    public function test_the_header_asks_the_database_nothing(): void
    {
        $this->operatingRule(key: WhereAPageMayLoadFrom::SWITCH, value: true);
        app()->forgetScopedInstances();
        DB::enableQueryLog();

        $this->answerOf('/admin/dashboard');
        $this->assertSame([], DB::getQueryLog());
    }

    /** Invented sources end the lines of a day, and leave neither more lines nor more kept entries behind them. A body that says it is long is not read. */
    public function test_invented_reports_fill_neither_the_log_nor_the_cache(): void
    {
        $lines = 0;
        Log::shouldReceive('warning')->andReturnUsing(static function () use (&$lines): void {
            $lines++;
        });
        $kept = 0;
        Event::listen(KeyWritten::class, static function (KeyWritten $event) use (&$kept): void {
            $kept += str_starts_with($event->key, 'page_sources:') && substr_count($event->key, ':') === 2 ? 1 : 0;
        });
        $reports = app(PageSourceReports::class);
        $report = static fn (int $number): string => json_encode(['csp-report' => ['violated-directive' => 'script-src', 'blocked-uri' => "https://a{$number}.example/x.js"]]);

        $this->call('POST', '/' . WhereAPageMayLoadFrom::REPORT_PATH, server: ['HTTP_CONTENT_LENGTH' => 90000], content: $report(0))->assertNoContent();
        $this->assertSame(0, $lines);
        for ($number = 1; $number <= 150; $number++) {
            $reports->note(body: $report($number));
        }
        $this->assertSame([100, 100], [$lines, $kept]);
    }

    /** Browsers send reports by themselves, so they have a count of their own and use up no other. */
    public function test_reports_do_not_use_up_what_a_visitor_may_do_otherwise(): void
    {
        $limits = array_filter(Route::getRoutes()->getByName('page-sources.report')->gatherMiddleware(), static fn (mixed $step): bool => is_string($step) && str_starts_with($step, 'throttle:'));

        $this->assertSame(['throttle:60,1,page-sources'], array_values($limits));
    }

    public function test_a_report_is_one_line_a_day_and_names_no_visitor(): void
    {
        $written = [];
        Log::shouldReceive('warning')->andReturnUsing(function (string $what, array $line) use (&$written): void {
            $written[] = [$what, $line];
        });
        $report = json_encode(['csp-report' => ['document-uri' => 'https://shop.test/vendor/orders/77?token=abc', 'violated-directive' => 'script-src-elem', 'blocked-uri' => 'https://cdn.unknown.example/a.js?visitor=5']]);

        foreach ([$report, $report, 'no json', json_encode(['csp-report' => ['violated-directive' => ['x'], 'blocked-uri' => 5]]),
            json_encode(['csp-report' => ['violated-directive' => 'script-src', 'blocked-uri' => 'chrome-extension://abc/x.js']])] as $body) {
            $this->call('POST', '/' . WhereAPageMayLoadFrom::REPORT_PATH, content: $body)->assertNoContent();
        }

        $this->assertSame([['page_sources.would_be_refused', ['rule' => 'script-src-elem', 'source' => 'cdn.unknown.example', 'page' => 'panel']]], $written);
    }

    public function test_https_is_remembered_only_where_the_owner_said_so_and_only_on_https(): void
    {
        $this->assertFalse($this->answerOf('https://shop.test/products')->headers->has('Strict-Transport-Security'));

        $this->operatingRule(key: SayHowAPageMayBeUsed::HTTPS_DAYS, value: 1);

        $this->assertSame('max-age=86400', $this->answerOf('https://shop.test/products')->headers->get('Strict-Transport-Security'));
        $this->assertFalse($this->answerOf('http://shop.test/products')->headers->has('Strict-Transport-Security'));
    }

    private function answerOf(string $address, ?Response $page = null): Answer
    {
        $request = Request::create($address, server: ['REMOTE_ADDR' => '203.0.113.9']);
        app()->instance('request', $request);

        return app(SayHowAPageMayBeUsed::class)->handle($request, static fn (): Response => $page ?? new Response('page'));
    }
}
