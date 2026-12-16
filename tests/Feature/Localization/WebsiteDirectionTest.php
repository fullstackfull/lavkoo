<?php

namespace Tests\Feature\Localization;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * Arabic is shown right-to-left and English left-to-right on the website. The direction is not worked out from the language code: it is the
 * `direction` of the entry of the language list (the `language` business setting), copied into the session when the visitor switches language
 * (POST /change-language) or, with no choice made, when the default language of the list is read (getDefaultLanguage()); and every page of the
 * website opens with an <html> tag whose dir is that session value.
 *
 * Rendered here: the maintenance page, through its real route and its real template, because it is the one page of the website that is a whole
 * page and needs nothing of the store. The other layouts (the shop's, the auctions', the blog's, the invoice) are not rendered: a scan checks
 * that each of them takes its dir from the same session value, which proves what their first line says and not that the page renders.
 * Not covered: what makes getDefaultLanguage() run before a page on a real request (the web boot of AppServiceProvider, which does not run
 * in a test); the test calls it first, as that boot does.
 */
class WebsiteDirectionTest extends ApiAddressTestCase
{
    /** What the first line of each template of the website may say about the direction: the session value, or the variable of that session value. */
    private const ACCEPTED_DIR_EXPRESSIONS = ["session()->get('direction') ?? 'ltr'", '$direction'];

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::addLocation(resource_path('themes/default'));
        View::share('web_config', ['fav_icon' => ['path' => '/favicon.png']]);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        DB::table('business_settings')->insert([
            ['type' => 'maintenance_message_setup', 'value' => json_encode(['business_number' => 0, 'business_email' => 0, 'maintenance_message' => 'Back soon', 'message_body' => 'We are updating the store'])],
            ['type' => 'maintenance_duration_setup', 'value' => json_encode(['maintenance_duration' => 'until_change'])],
        ]);
    }

    /** @param array<string, array{direction?: string, default?: bool}> $languages the entries of the language list by code */
    private function setLanguageList(array $languages): void
    {
        $list = [];
        foreach ($languages as $code => $entry) {
            $list[] = ['id' => count($list) + 1, 'name' => strtoupper($code), 'code' => $code, 'status' => 1, 'default' => false, ...$entry];
        }
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode($list)]);
        Cache::flush();
    }

    /** The website is in maintenance. Set after a language switch, which clears the cache. */
    private function putTheWebsiteInMaintenance(): void
    {
        Cache::put('system_maintenance_mode', [
            'status' => 1, 'selectedSystems' => ['user_website' => 1, 'vendor_panel' => 0], 'maintenance_duration' => ['maintenance_duration' => 'until_change'],
        ], now()->addHour());
    }

    private function directionOfThePage(): string
    {
        $this->putTheWebsiteInMaintenance();
        $page = $this->get('/maintenance-mode')->assertOk()->getContent();

        preg_match('/<html\b[^>]*\sdir="(?<direction>[^"]*)"/', $page, $match);

        return $match['direction'] ?? 'no dir attribute';
    }

    /** @return array<string, array{0: array<string, array{direction: string}>, 1: array<string, string>}> the language list and the direction each language must give */
    public static function languageLists(): array
    {
        return [
            'Arabic is right-to-left and English left-to-right' => [['en' => ['direction' => 'ltr'], 'sa' => ['direction' => 'rtl']], ['sa' => 'rtl', 'en' => 'ltr']],
            'a list that says the opposite is believed, not the language code' => [['en' => ['direction' => 'rtl'], 'sa' => ['direction' => 'ltr']], ['sa' => 'ltr', 'en' => 'rtl']],
        ];
    }

    /**
     * @param array<string, array{direction: string}> $list
     * @param array<string, string> $expectedDirections
     */
    #[DataProvider('languageLists')]
    public function test_a_visitor_who_switches_language_gets_the_direction_of_that_language_in_the_session_and_on_the_page(array $list, array $expectedDirections): void
    {
        $this->setLanguageList($list);

        foreach ($expectedDirections as $code => $expectedDirection) {
            $this->postJson('/change-language', ['language_code' => $code])->assertOk();

            $this->assertSame($expectedDirection, session('direction'), "after the switch to {$code}");
            $this->assertSame($expectedDirection, $this->directionOfThePage(), "the page after the switch to {$code}");
        }
    }

    /** @return array<string, array{0: string, 1: string}> the default language of the list and its direction */
    public static function defaultLanguages(): array
    {
        return [
            'English is the default' => ['en', 'ltr'],
            'Arabic is the default' => ['sa', 'rtl'],
        ];
    }

    #[DataProvider('defaultLanguages')]
    public function test_a_visitor_who_chose_no_language_gets_the_direction_of_the_default_language(string $defaultCode, string $expectedDirection): void
    {
        $this->setLanguageList(['en' => ['direction' => 'ltr', 'default' => $defaultCode === 'en'], 'sa' => ['direction' => 'rtl', 'default' => $defaultCode === 'sa']]);

        $this->assertSame($defaultCode, getDefaultLanguage());

        $this->assertSame($expectedDirection, session('direction'));
        $this->assertSame($expectedDirection, $this->directionOfThePage());
    }

    public function test_a_language_whose_entry_names_no_direction_is_left_to_right(): void
    {
        $this->setLanguageList(['en' => ['direction' => 'ltr'], 'sa' => []]);

        $this->postJson('/change-language', ['language_code' => 'sa'])->assertOk();

        $this->assertSame('ltr', session('direction'));
        $this->assertSame('ltr', $this->directionOfThePage());
    }

    public function test_every_template_of_the_website_that_opens_a_page_takes_its_direction_from_the_session(): void
    {
        $templates = $this->templatesOfTheWebsiteThatOpenAPage();

        $this->assertSame([
            'resources/themes/default/auction/layouts/auction-app.blade.php',
            'resources/themes/default/layouts/front-end/app.blade.php',
            'resources/themes/default/web-views/blogs/blog-layouts.blade.php',
            'resources/themes/default/web-views/maintenance-mode.blade.php',
            'resources/themes/default/web-views/order/invoice.blade.php',
        ], array_keys($templates), 'a template of the website opens a page that this list does not know');

        foreach ($templates as $file => $source) {
            $this->assertSame(1, preg_match('/<html\b[^\n]*?\sdir="\{\{\s*(?<expression>.+?)\s*\}\}"/', $source, $match), "{$file} has no dir written from the session");
            $this->assertContains($match['expression'], self::ACCEPTED_DIR_EXPRESSIONS, "{$file} decides its direction by something else than the session value");
            if ($match['expression'] === '$direction') {
                $this->assertStringContainsString("\$direction = Session::get('direction') ?? 'ltr';", $source, "{$file} takes its direction from something else than the session value");
            }
        }
    }

    /**
     * Every file that puts the visitor's language into the session. The direction belongs with it, because `getDefaultLanguage()` fills
     * both only on the branch where the session holds NO language: once `local` is set, it returns early and never looks at the direction
     * again. So a writer that sets the language and leaves the direction behind leaves it behind for the rest of the visit.
     *
     * `app/Utils/Helpers.php` was the fifth entry until round 23. `Helpers::default_lang()` was `getDefaultLanguage()` twice over -- the
     * same twenty-six lines, minus the guard against a language list with no row -- and it now delegates, so the file writes the session
     * language no longer and this census is the shorter by one. Its entry read `Helpers::language_code()`, a method that was in no version
     * of the file this census has seen; what it was counting was `default_lang()`.
     */
    private const WRITERS_OF_THE_SESSION_LANGUAGE = [
        'Modules/Blog/app/Services/Frontend/FrontendBlogService.php' => 'the blog page, from its ?locale= parameter',
        'app/Http/Controllers/Seller/PreferencesController.php' => 'the seller panel top-bar EN / ar switch',
        'app/Http/Controllers/SharedController.php' => 'the website language switch, POST /change-language',
        'app/Utils/language.php' => 'getDefaultLanguage(), the default language of the list',
    ];

    /**
     * The one writer that deliberately does not touch the direction, with its reason. A notification is not a page: `MessageLanguage::write`
     * binds `session('local')` for the length of one message so `translate()` writes it in the recipient's language, and puts back what was
     * there before -- after a failure as well. Writing a direction there would hand the visitor who happened to trigger the message the
     * recipient's reading direction.
     */
    private const WRITERS_THAT_DELIBERATELY_LEAVE_THE_DIRECTION_ALONE = [
        'app/Services/Notification/MessageLanguage.php' => 'binds one message\'s language and puts the visitor\'s back; a message has no page to lay out',
    ];

    /** The blog page is reachable, and its ?locale= parameter is matched against getLanguageCode() of each entry's code. */
    private function openTheBlogToVisitors(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'blog_feature_active_status'], ['value' => 1]);
        Cache::flush();
    }

    public function test_the_blog_language_switch_leaves_a_direction_behind_it_as_the_website_switch_does(): void
    {
        $this->setLanguageList(['en' => ['direction' => 'ltr'], 'sa' => ['direction' => 'rtl'], 'bd' => []]);
        $this->openTheBlogToVisitors();

        $this->postJson('/change-language', ['language_code' => 'sa'])->assertOk();
        $this->assertSame('rtl', session('direction'), 'the website switch did not put Arabic right-to-left');

        $this->get('/blog?locale=' . getLanguageCode('bd'));

        $this->assertSame('bd', session('local'), 'the blog page did not take the language its locale parameter named');
        $this->assertSame(
            'ltr',
            session('direction'),
            'the blog page took the language of an entry that names no direction and left the previous language\'s direction in the session'
        );
    }

    /**
     * End to end, and held up by two independent things: the blog page now writing a direction, and the maintenance template now having
     * something to fall back on. Either alone keeps this green, which is why each has a test of its own beside this one.
     */
    public function test_a_page_after_the_blog_language_switch_still_opens_with_a_direction(): void
    {
        $this->setLanguageList(['en' => ['direction' => 'ltr'], 'bd' => []]);
        $this->openTheBlogToVisitors();

        $this->get('/blog?locale=' . getLanguageCode('bd'));

        $this->assertSame('bd', session('local'), 'the blog page did not take the language its locale parameter named');
        $this->assertSame('ltr', $this->directionOfThePage(), 'a page opened after the blog switch has no direction of its own');
    }

    /**
     * The state the audit probe of 2026-11-29 found and no test exercised: a session that holds a language and no direction.
     * `getDefaultLanguage()` returns early on the branch where `local` is set, so nothing fills the direction for the rest of the visit,
     * and the page is left to its template. Two of the five templates had nothing to fall back on and rendered `dir=""`.
     */
    public function test_a_page_opens_left_to_right_for_a_session_that_holds_a_language_and_no_direction(): void
    {
        $this->setLanguageList(['en' => ['direction' => 'ltr'], 'sa' => ['direction' => 'rtl', 'default' => true]]);

        $this->withSession(['local' => 'sa']);

        $this->assertSame('sa', getDefaultLanguage(), 'the language of the session was not the one read back');
        $this->assertNull(session('direction'), 'this case needs a session that holds a language and no direction');
        $this->assertSame('ltr', $this->directionOfThePage(), 'the page rendered a dir that is not a direction');
    }

    public function test_the_blog_language_switch_takes_the_direction_of_an_entry_that_names_one(): void
    {
        $this->setLanguageList(['en' => ['direction' => 'ltr'], 'sa' => ['direction' => 'rtl']]);
        $this->openTheBlogToVisitors();

        $this->get('/blog?locale=' . getLanguageCode('sa'));

        $this->assertSame('sa', session('local'));
        $this->assertSame('rtl', session('direction'));
        $this->assertSame('rtl', $this->directionOfThePage());
    }

    public function test_every_writer_of_the_session_language_writes_its_direction_in_the_same_breath(): void
    {
        $writers = [];
        foreach ([...array_keys(self::WRITERS_OF_THE_SESSION_LANGUAGE), ...array_keys(self::WRITERS_THAT_DELIBERATELY_LEAVE_THE_DIRECTION_ALONE)] as $file) {
            $this->assertFileExists(base_path($file), "a writer this census names is not in the tree: {$file}");
        }

        foreach (['app', 'Modules'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || !str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }
                $source = (string) file_get_contents($file->getPathname());
                if (preg_match('/(?:->|::)put\(\s*(?<quote>[\'"])local\g{quote}\s*,/', $source) === 1) {
                    $writers[] = substr($file->getPathname(), strlen(base_path()) + 1);
                }
            }
        }
        sort($writers);

        $census = array_values(array_unique([...array_keys(self::WRITERS_OF_THE_SESSION_LANGUAGE), ...array_keys(self::WRITERS_THAT_DELIBERATELY_LEAVE_THE_DIRECTION_ALONE)]));
        sort($census);

        $this->assertSame(
            $census,
            $writers,
            'a file writes the visitor\'s language into the session and this census does not know it'
        );

        foreach (array_keys(self::WRITERS_OF_THE_SESSION_LANGUAGE) as $file) {
            $this->assertSame(
                1,
                preg_match('/(?:->|::)put\(\s*(?<quote>[\'"])direction\g{quote}\s*,/', (string) file_get_contents(base_path($file))),
                "{$file} writes the visitor's language into the session and never writes the direction of it"
            );
        }
    }

    public function test_no_template_of_the_website_opens_a_page_whose_direction_can_be_nothing_at_all(): void
    {
        foreach ($this->templatesOfTheWebsiteThatOpenAPage() as $file => $source) {
            $this->assertSame(1, preg_match('/<html\b[^\n]*?\sdir="\{\{\s*(?<expression>.+?)\s*\}\}"/', $source, $match), "{$file} has no dir at all");

            $expression = $match['expression'];
            if (str_starts_with($expression, '$')) {
                $this->assertSame(
                    1,
                    preg_match('/\\' . $expression . '\s*=\s*Session::get\(\s*\'direction\'\s*\)\s*\?\?\s*\'ltr\';/', $source),
                    "{$file} writes its dir from {$expression}, which is the session value with nothing to fall back on"
                );
                $this->assertSame(
                    1,
                    preg_match('/\$lang\s*=\s*getDefaultLanguage\(\);(?:.*\n)*?\s*\\' . $expression . '\s*=\s*Session::get/', $source),
                    "{$file} reads the session direction before getDefaultLanguage(), which is what puts one there"
                );
                continue;
            }

            $this->assertStringContainsString("?? 'ltr'", $expression, "{$file} opens with a dir that is empty whenever the session holds no direction");
        }
    }

    /** @return array<string, string> the source of each template of the website that opens a page, by repository-relative path */
    private function templatesOfTheWebsiteThatOpenAPage(): array
    {
        $templates = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('themes'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php') && str_contains((string) file_get_contents($file->getPathname()), '<html')) {
                $templates[substr($file->getPathname(), strlen(base_path()) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }
        ksort($templates);

        return $templates;
    }
}
