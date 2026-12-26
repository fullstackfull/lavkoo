<?php

namespace Tests\Feature\PlatformAdmin;

use App\Enums\GlobalConstant;
use App\Http\Controllers\Admin\SystemSetup\SystemLoginSetupController;
use App\Http\Requests\Admin\LoginSetupRequest;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The login-URL screen writes one of two `business_settings` rows, and it asked for neither.
 *
 * `LoginSetupRequest::rules()` asked `'type' => 'required'` and `'url' => 'required'`, and the handler re-asked the word itself:
 * `if ($request['type'] == 'admin_login_url' || $request->type == 'employee_login_url')` wrapped the only write. So an unknown word wrote
 * nothing -- and then fell through to a bare `return back()` with no toast of either kind. The admin pressed save, the page came back
 * unchanged, and nothing on it said whether the URL had moved. That is the half the census register called "a wart and not a data
 * defect", and it is closed here by asking for the word the screen's own form sends.
 *
 * The second half is a lockout, and it is a data defect. `url` was `required` and nothing more, while the route that serves the page is
 * `Route::get('{loginUrl}')` under the `login` prefix -- ONE path segment. A value carrying a slash is therefore stored happily and then
 * matches no route at all: `LoginController::index()` is never reached, `login/<value>` is a 404, and the admin login page cannot be
 * opened from the application again. `test_a_url_that_no_route_could_serve_is_refused` measures that the segment is unreachable rather
 * than asserting it.
 *
 * Neither new rule carries a custom message. `type` is a hidden field, so Laravel's own `in` and `regex` messages are what the screen's
 * siblings use (`RefundStatusRequest`, and the bounds of the three passes before this one), and a custom one here would be the odd case
 * out. The messages already in `messages()` are the two `required` ones that were always there.
 */
class TheLoginUrlScreenAsksForOneOfItsTwoWordsTest extends TestCase
{
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();

        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        // What the installer seeds: `InstallationTrail` writes both rows with these two values.
        DB::table('business_settings')->insert([
            ['type' => 'admin_login_url', 'value' => 'admin'],
            ['type' => 'employee_login_url', 'value' => 'employee'],
        ]);

        ToastMagic::clear();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** Words a hand-made POST can carry that are not one of the screen's two. */
    public static function wordsTheScreenDoesNotWrite(): iterable
    {
        yield 'a word of its own'              => ['banana'];
        yield 'a real key mis-cased'          => ['Admin_login_url'];
        yield 'a real key with a space'       => ['admin_login_url '];
        yield 'another business setting'      => ['company_name'];
        yield 'the vendor login key it is not' => ['vendor_login_url'];
        yield 'nothing at all'                => [''];
    }

    #[DataProvider('wordsTheScreenDoesNotWrite')]
    public function test_a_type_the_screen_does_not_write_is_refused(string $word): void
    {
        $this->assertSame(['type'], array_keys($this->refusalOf($word, 'somewhere')->errors()));
        $this->assertSame(
            ['admin_login_url' => 'admin', 'employee_login_url' => 'employee'],
            $this->theStoredLoginUrls(),
            'the settings moved for a word the screen does not write',
        );
    }

    public function test_the_type_field_carries_exactly_the_two_keys_the_form_sends(): void
    {
        $this->assertSame(
            ['admin_login_url', 'employee_login_url'],
            $this->theWordsTheTypeFieldAllows(),
        );
        $this->assertSame(GlobalConstant::ADMIN_PANEL_LOGIN_URL_KEYS, $this->theWordsTheTypeFieldAllows());
    }

    public function test_the_screens_own_form_sends_nothing_but_those_two(): void
    {
        $blade = (string) file_get_contents(
            base_path('resources/views/admin-views/system-setup/login-settings/login-url-setup.blade.php'),
        );

        preg_match_all('/name="type"\s+value="([^"]+)"/', $blade, $found);

        $this->assertSame(GlobalConstant::ADMIN_PANEL_LOGIN_URL_KEYS, array_values(array_unique($found[1])));
    }

    public function test_both_words_still_save_and_say_so(): void
    {
        foreach (['admin_login_url' => 'office', 'employee_login_url' => 'staff'] as $type => $url) {
            ToastMagic::clear();

            $this->save($type, $url);

            $this->assertSame($url, $this->theStoredLoginUrls()[$type], $type . ' was not written');
            $this->assertStringContainsString('Updated', $this->toasts(), 'the save said nothing');
        }
    }

    public function test_the_admin_and_employee_urls_may_still_not_be_made_the_same(): void
    {
        $this->save('admin_login_url', 'employee');

        $this->assertSame('admin', $this->theStoredLoginUrls()['admin_login_url'], 'the duplicate was written');
        $this->assertStringContainsString('must be different', $this->toasts());
    }

    public function test_a_save_that_changes_nothing_is_still_a_save(): void
    {
        // The pair is compared with the OTHER of the two, never with itself, so re-saving the same word is not a duplicate.
        $this->save('admin_login_url', 'admin');

        $this->assertSame('admin', $this->theStoredLoginUrls()['admin_login_url']);
        $this->assertStringContainsString('Updated', $this->toasts());
    }

    public function test_the_word_is_stored_in_the_lower_case_the_screen_has_always_stored(): void
    {
        $this->save('admin_login_url', 'OFFICE');

        $this->assertSame('office', $this->theStoredLoginUrls()['admin_login_url']);
    }

    /**
     * Values the one-segment route cannot serve, plus the two whitespace cases.
     *
     * The slash and backslash cases are a lockout outright: no route matches them. The whitespace cases DID work, via percent-encoding
     * (`login/the%20admin` reaches `{loginUrl}` and `array_search` matches the stored `the admin`), and are refused deliberately: a
     * trailing space is invisible on the screen that shows the value back, and an admin who adds one by typo must then know to visit
     * `login/admin%20`. That is a narrowing of what may be stored, not a defect being closed, and it is named here as such.
     *
     * @return iterable<string, array{string}>
     */
    public static function urlsNoRouteCouldServe(): iterable
    {
        yield 'two segments'              => ['admin/panel'];
        yield 'a leading slash'           => ['/admin'];
        yield 'a trailing slash'          => ['admin/'];
        yield 'a backslash'               => ['admin\\panel'];
        yield 'a space inside'            => ['the admin'];
        yield 'a trailing space'          => ['admin '];
        yield 'a tab'                     => ["admin\tpanel"];
    }

    #[DataProvider('urlsNoRouteCouldServe')]
    public function test_a_url_that_no_route_could_serve_is_refused(string $url): void
    {
        $this->assertSame(['url'], array_keys($this->refusalOf('admin_login_url', $url)->errors()));
        $this->assertSame('admin', $this->theStoredLoginUrls()['admin_login_url']);
    }

    public function test_the_route_that_serves_the_page_really_does_take_one_segment_only(): void
    {
        // The measurement the regex rests on, rather than a claim about it: the login group's own route matches a single segment, so a
        // stored value with a slash in it would have left the admin login page unreachable from the application.
        $uris = array_map(
            static fn ($route): string => $route->uri(),
            array_filter(
                app('router')->getRoutes()->getRoutes(),
                static fn ($route): bool => str_starts_with($route->uri(), 'login/') && $route->methods() === ['GET', 'HEAD'],
            ),
        );

        $this->assertContains('login/{loginUrl}', array_values($uris));

        foreach ($uris as $uri) {
            $this->assertStringNotContainsString('{loginUrl?}', $uri);
            $this->assertSame(1, substr_count($uri, '{'), $uri . ' takes more than the one segment');
        }
    }

    public function test_the_handler_no_longer_re_asks_the_question_the_request_answers(): void
    {
        $source = (string) file_get_contents(
            base_path('app/Http/Controllers/Admin/SystemSetup/SystemLoginSetupController.php'),
        );

        $this->assertStringNotContainsString("\$request['type'] == 'admin_login_url' || \$request->type == 'employee_login_url'", $source,
            'the handler still re-asks what the request now bounds, so an unknown word would again write nothing and say nothing');
        $this->assertStringContainsString('GlobalConstant::ADMIN_PANEL_LOGIN_URL_KEYS', $source,
            'and the other of the pair is read from the one list');
    }

    private function save(string $type, string $url): void
    {
        app(SystemLoginSetupController::class)->updateLoginSetupView($this->requestFor($type, $url));
    }

    private function refusalOf(string $type, string $url): ValidationException
    {
        $rules = $this->theRuleSet();

        try {
            app('validator')->make(['type' => $type, 'url' => $url], $rules)->validate();
        } catch (ValidationException $refused) {
            return $refused;
        }

        $this->fail('the screen accepted type=' . var_export($type, true) . ' url=' . var_export($url, true));
    }

    /** @return array<string, mixed> */
    private function theRuleSet(): array
    {
        // Built with `new` rather than through the container, for the reason APaymentGatewayIsOneTheScreenConfiguresTest records:
        // FormRequestServiceProvider validates a request the moment the container hands one over, which would validate the empty
        // current request instead of the posted one.
        $request = LoginSetupRequest::createFrom($this->requestFor('admin_login_url', 'admin'), new LoginSetupRequest());
        $request->setContainer(app())->setRedirector(app('redirect'));

        return $request->rules();
    }

    /** @return list<string> the words the `type` field's own `Rule::in` allows */
    private function theWordsTheTypeFieldAllows(): array
    {
        foreach ((array) $this->theRuleSet()['type'] as $rule) {
            if ($rule instanceof In) {
                return array_values(array_map(
                    static fn (string $word): string => trim($word, '"'),
                    explode(',', substr((string) $rule, strlen('in:'))),
                ));
            }
        }

        $this->fail('the type field carries no Rule::in at all, so nothing bounds the word');
    }

    private function requestFor(string $type, string $url): LoginSetupRequest
    {
        return LoginSetupRequest::createFrom(Request::create(
            '/admin/system-setup/login-settings/login-url-setup',
            'POST',
            ['type' => $type, 'url' => $url],
            server: ['HTTP_REFERER' => 'http://localhost/admin/system-setup/login-settings/login-url-setup'],
        ), new LoginSetupRequest());
    }

    /** @return array<string, string> */
    private function theStoredLoginUrls(): array
    {
        return DB::table('business_settings')
            ->whereIn('type', GlobalConstant::ADMIN_PANEL_LOGIN_URL_KEYS)
            ->orderBy('type')
            ->pluck('value', 'type')
            ->all();
    }

    private function toasts(): string
    {
        return implode(' | ', array_map(
            static fn (array $toast): string => (string) ($toast['message'] ?? ''),
            array_values((array) session('laravel-toaster-magic::messages', [])),
        ));
    }
}
