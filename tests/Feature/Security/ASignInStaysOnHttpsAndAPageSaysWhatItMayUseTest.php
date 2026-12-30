<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\KeepTheSignInOnHttps;
use App\Http\Middleware\SayHowAPageMayBeUsed;
use App\Services\Security\WhereAPageMayLoadFrom;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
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
        $panel = $this->answerOf('/admin/dashboard')->headers;
        $this->assertStringContainsString("object-src 'none'", (string) $panel->get('Content-Security-Policy-Report-Only'));
        $this->assertFalse($panel->has('Content-Security-Policy'));

        Lottery::alwaysLose();
        $this->assertFalse($this->answerOf('/products')->headers->has('Content-Security-Policy-Report-Only'));
        Lottery::alwaysWin();
        $this->assertTrue($this->answerOf('/products')->headers->has('Content-Security-Policy-Report-Only'));
        $this->assertFalse($this->answerOf('/products', new Response('{}', 200, ['Content-Type' => 'application/json']))->headers->has('Content-Security-Policy-Report-Only'));

        $this->operatingRule(key: WhereAPageMayLoadFrom::SWITCH, value: false);
        $this->assertFalse($this->answerOf('/admin/dashboard')->headers->has('Content-Security-Policy-Report-Only'));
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
