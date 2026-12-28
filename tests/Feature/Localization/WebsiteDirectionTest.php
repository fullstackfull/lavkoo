<?php

namespace Tests\Feature\Localization;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\PaymentRequest;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsGuestUsersTable;

/**
 * Arabic is shown right-to-left and English left-to-right on the website. The direction is not worked out from the language code: it is the
 * `direction` of the entry of the language list (the `language` business setting), copied into the session when the visitor switches language
 * (POST /change-language) or, with no choice made, when the default language of the list is read (getDefaultLanguage()); and every page of the
 * website opens with an <html> tag whose dir is that session value.
 *
 * Rendered here, through their real routes: the maintenance page, the page of a missing address and of every other refusal, and the page an
 * unsubscribe link lands on; and, from their templates, the two pages a payment waits on. The shop's own layout, the blog's and the invoice are
 * rendered over the tables they need in {@see TheShopsOwnPagesOpenInTheDirectionOfTheLanguageTest}. The scan here covers every template that opens
 * a page, the auctions' among them, whose add-on is not in this repository: it says what their first line takes its direction from.
 * What makes getDefaultLanguage() run before a page on a real request, the web boot of AppServiceProvider, runs there and not here: a test of
 * this class that needs it calls it first, as that boot does.
 */
class WebsiteDirectionTest extends ApiAddressTestCase
{
    use BuildsGuestUsersTable;

    /** What the first line of each template of the website may say about the direction: the session value, or the variable of that session value. */
    private const ACCEPTED_DIR_EXPRESSIONS = ["session()->get('direction') ?? 'ltr'", '$direction'];

    /**
     * The templates that open a page and are not a page of the website a customer reads, by the start of their path, with what each of them is.
     *
     * @var array<string, string>
     */
    private const NOT_A_PAGE_A_CUSTOMER_READS_IN_THEIR_LANGUAGE = [
        'resources/views/admin-views/' => 'the admin panel and its papers',
        'resources/views/vendor-views/' => 'the vendor panel and its papers',
        'resources/views/seller-views/' => 'the papers of the seller panel, whose direction is App\\Services\\SellerCenter\\Shell::direction()',
        'resources/views/layouts/admin/' => 'the shell of the admin panel',
        'resources/views/layouts/vendor/' => 'the shell of the vendor panel',
        'resources/views/layouts/seller/' => 'the shell of the seller panel',
        'resources/views/components/k/entry.blade.php' => 'the page of entry of the admin and vendor panels',
        'resources/views/layouts/blank.blade.php' => 'the shell of the installer and of the update screen, which are in English',
        'resources/views/auction-time-form.blade.php' => 'a form of the admin panel',
        'resources/views/components/letter/' => 'the frame of every e-mail, which opens in the direction of its recipient',
        'resources/views/components/paper/' => 'the sheet of a printed report of the panels, whose direction is that of the panel',
        'resources/views/file-exports/' => 'a spreadsheet',
        'Modules/TaxModule/resources/views/6valley/file-exports/' => 'a spreadsheet',
        'Modules/Blog/resources/views/layouts/' => 'the shell the add-on was generated with; its pages are drawn by the theme',
        'resources/views/payment-methods/mtn-cash/payment.blade.php' => 'written in Arabic alone, and right-to-left whatever the session holds',
    ];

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

    /** @return array<string, array{0: array<string, array{direction: string}>, 1: string, 2: string}> the language list, the language in it and what the page opens with */
    public static function languagesOfAVisitor(): array
    {
        $list = ['en' => ['direction' => 'ltr'], 'sa' => ['direction' => 'rtl']];

        return ['Arabic' => [$list, 'sa', 'lang="ar" dir="rtl"'], 'English' => [$list, 'en', 'lang="en" dir="ltr"']];
    }

    /** @param array<string, array{direction: string}> $list */
    #[DataProvider('languagesOfAVisitor')]
    public function test_the_page_of_an_address_that_is_missing_opens_in_the_language_of_the_visitor(array $list, string $code, string $expected): void
    {
        $this->setLanguageList($list);
        $this->postJson('/change-language', ['language_code' => $code])->assertOk();
        $this->createGuestUsersTable();

        // An address the website has a route for, and no page behind it: the invoice of an order nobody placed.
        $page = $this->get(route('generate-invoice', ['id' => 404]))->assertNotFound();

        $this->assertOpensWith($expected, $page->getContent());
        $this->assertSame($this->textIn(language: $code, key: 'page_Not_found'), $this->headingOf($page->getContent()));
    }

    /**
     * An address no route knows never reaches the visitor's session, so its page is in the default language of the shop, words and direction both.
     *
     * @param array<string, array{direction: string}> $list
     */
    #[DataProvider('languagesOfAVisitor')]
    public function test_the_page_of_an_address_nobody_has_heard_of_opens_in_the_default_language(array $list, string $code, string $expected): void
    {
        $list[$code]['default'] = true;
        $this->setLanguageList($list);

        $page = $this->get('/an-address-nobody-has-heard-of')->assertNotFound();

        $this->assertOpensWith($expected, $page->getContent());
        $this->assertSame($this->textIn(language: $code, key: 'page_Not_found'), $this->headingOf($page->getContent()));
    }

    /** What the tab of the browser names each refusal, by its status. */
    private const TITLE_OF_A_REFUSAL = [
        401 => 'Unauthorized', 402 => 'Payment_Required', 403 => 'Forbidden', 404 => 'page_Not_found', 405 => 'Method_Not_Allowed', 419 => 'Page_Expired',
        429 => 'Too_Many_Requests', 500 => 'We_are_sorry_server_is_not_responding', 503 => 'site_under_maintenance',
    ];

    /** @return array<string, array{int}> every refusal that has a page of its own */
    public static function refusals(): array
    {
        $statuses = array_filter(array_map(
            static fn (string $file): string => basename($file, '.blade.php'),
            glob(dirname(__DIR__, 3) . '/resources/views/errors/*.blade.php') ?: [],
        ), ctype_digit(...));

        return array_combine($statuses, array_map(static fn (string $status): array => [(int) $status], $statuses));
    }

    #[DataProvider('refusals')]
    public function test_the_page_of_every_refusal_opens_in_the_language_of_the_visitor(int $status): void
    {
        Route::middleware('web')->get('/refused', static fn () => abort($status));

        foreach (self::languagesOfAVisitor() as [$list, $code, $expected]) {
            $this->setLanguageList($list);
            $this->postJson('/change-language', ['language_code' => $code])->assertOk();
            $this->forgetTheLanguageOfTheLastRequest();

            $page = $this->get('/refused')->assertStatus($status)->getContent();
            $this->assertOpensWith($expected, $page);
            $this->assertStringContainsString("<title>{$this->textIn(language: $code, key: self::TITLE_OF_A_REFUSAL[$status])}</title>", $page);
            $this->assertStringContainsString($status === 503 ? 'maintenance-mode-icon' : $this->textIn(language: $code, key: 'home'), $page);
        }
    }

    /** @param array<string, array{direction: string}> $list */
    #[DataProvider('languagesOfAVisitor')]
    public function test_the_page_of_an_unsubscribe_link_opens_in_the_language_of_the_visitor(array $list, string $code, string $expected): void
    {
        $this->setLanguageList($list);
        $this->postJson('/change-language', ['language_code' => $code])->assertOk();
        $this->forgetTheLanguageOfTheLastRequest();

        $page = $this->get(URL::signedRoute('marketing.unsubscribe', ['token' => 'a-token-nobody-wrote']))->assertOk();

        $this->assertOpensWith($expected, $page->getContent());
    }

    /** @param array<string, array{direction: string}> $list */
    #[DataProvider('languagesOfAVisitor')]
    public function test_the_pages_a_payment_waits_on_open_in_the_language_of_the_visitor(array $list, string $code, string $expected): void
    {
        $this->setLanguageList($list);
        $this->postJson('/change-language', ['language_code' => $code])->assertOk();

        $this->forgetTheLanguageOfTheLastRequest();
        $this->assertOpensWith($expected, view('payment.myfatoorah-pending', [
            'reference' => 'payment-1', 'amount' => '1.000', 'currency' => 'KWD', 'retryUrl' => 'https://shop.test/again',
        ])->render());

        // Each of them is the first page of a request of its own, so it has nothing before it that could have put the language in force.
        foreach ($this->pagesThatHandACustomerToAGateway() as $page => $data) {
            $this->forgetTheLanguageOfTheLastRequest();
            $html = view("payment.{$page}", $data)->render();

            $this->assertOpensWith($expected, $html, $page);
            $this->assertStringContainsString("<title>{$this->textIn($code, 'payment')}</title>", $html, $page);
        }
    }

    public function test_every_page_that_hands_a_customer_to_a_gateway_is_opened_by_the_test_above(): void
    {
        $extending = [];
        foreach (glob(resource_path('views/payment/*.blade.php')) as $path) {
            if (str_contains((string) file_get_contents($path), "@extends('payment.layouts.master')")) {
                $extending[] = basename($path, '.blade.php');
            }
        }

        // Paystack's page posts to an address this platform has no route for, so nobody can be shown it: its controller hands the customer on itself.
        $this->assertFalse(Route::has('paystack.payment'), 'the page of Paystack can be opened, so it belongs with the others');
        $this->assertEqualsCanonicalizing([...array_keys($this->pagesThatHandACustomerToAGateway()), 'paystack'], $extending);
    }

    /** @return array<string, array<string, mixed>> every page that extends the payment layout, with what its controller hands it */
    private function pagesThatHandACustomerToAGateway(): array
    {
        $payment = [
            'id' => 'payment-1', 'attribute' => 'order', 'attribute_id' => '100001', 'payment_amount' => 10, 'currency_code' => 'SAR',
            'payer_information' => '{}', 'additional_data' => '{}',
        ];
        $payer = (object) ['name' => 'Huda', 'email' => 'huda@example.test', 'phone' => '0551234567'];

        return [
            'stripe' => ['config' => (object) ['published_key' => 'pk_of_nobody'], 'data' => (object) $payment],
            'paytm' => ['checkSum' => 'sum', 'paramList' => ['ORDER_ID' => '100001']],
            'senang-pay' => ['config' => (object) ['secret_key' => 'nobodys', 'merchant_id' => '1'], 'payment_data' => (object) $payment, 'payer' => $payer],
            'razor-pay' => ['data' => (object) $payment, 'payer' => $payer, 'business_name' => 'Lavkoo', 'business_logo' => null],
            'payment-view-marcedo-pogo' => ['config' => (object) ['public_key' => 'pk_of_nobody'], 'data' => (new PaymentRequest())->forceFill($payment), 'amount' => $payment['payment_amount']],
        ];
    }

    private function assertOpensWith(string $expected, string $page, string $name = ''): void
    {
        preg_match('/<html\b(?<attributes>[^>]*)>/', $page, $match);

        $this->assertSame($expected, trim($match['attributes'] ?? 'no page at all'), $name);
    }

    private function headingOf(string $page): string
    {
        preg_match('/<h2[^>]*>(?<heading>[^<]*)<\/h2>/', $page, $match);

        return trim($match['heading'] ?? 'no heading at all');
    }

    /** What the page writes for a key: the language file's text, which translate() opens with a capital. */
    private function textIn(string $language, string $key): string
    {
        $texts = [];
        foreach (['new-messages', 'messages'] as $file) {
            $texts += include resource_path("lang/{$language}/{$file}.php");
        }

        return ucfirst($texts[$key]);
    }

    /** Each request of a visitor is a process of its own, and the language of the last one is not in force when the next begins. */
    private function forgetTheLanguageOfTheLastRequest(): void
    {
        $this->app->setLocale('en');
    }

    public function test_every_template_of_the_website_that_opens_a_page_takes_its_direction_from_the_session(): void
    {
        $templates = $this->templatesOfTheWebsiteThatOpenAPage();

        $this->assertSame([
            'resources/themes/default/auction/layouts/auction-app.blade.php',
            'resources/themes/default/layouts/front-end/app.blade.php',
            'resources/themes/default/web-views/blogs/blog-layouts.blade.php',
            'resources/themes/default/web-views/maintenance-mode.blade.php',
            'resources/views/errors/503.blade.php',
            'resources/views/errors/illustrated-layout.blade.php',
            'resources/views/errors/layout.blade.php',
            'resources/views/errors/minimal.blade.php',
            'resources/views/payment/layouts/master.blade.php',
            'resources/views/payment/myfatoorah-pending.blade.php',
            'resources/views/web-views/marketing/unsubscribed.blade.php',
        ], array_keys($templates), 'a template of the website opens a page that this list does not know');
        $this->assertStringContainsString("(session('direction') ?? 'ltr') === 'rtl'", (string) file_get_contents(resource_path('views/components/paper/invoice.blade.php')), 'the invoice, which every one who opens it shares, reads the same session');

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

    public function test_every_template_left_out_of_the_website_is_still_there_to_be_left_out(): void
    {
        $templates = array_keys($this->templatesThatOpenAPage());

        foreach (self::NOT_A_PAGE_A_CUSTOMER_READS_IN_THEIR_LANGUAGE as $start => $what) {
            $this->assertNotSame([], $this->templatesStartingWith($start, $templates), "{$start} opens no page any more, so it need not be left out as {$what}");
        }
    }

    /** @return array<string, string> the source of each template of the website that opens a page, by repository-relative path */
    private function templatesOfTheWebsiteThatOpenAPage(): array
    {
        $templates = $this->templatesThatOpenAPage();
        foreach (array_keys(self::NOT_A_PAGE_A_CUSTOMER_READS_IN_THEIR_LANGUAGE) as $start) {
            $templates = array_diff_key($templates, array_flip($this->templatesStartingWith($start, array_keys($templates))));
        }

        return $templates;
    }

    /**
     * @param list<string> $templates
     *
     * @return list<string>
     */
    private function templatesStartingWith(string $start, array $templates): array
    {
        return array_values(array_filter($templates, static fn (string $file): bool => str_starts_with($file, $start)));
    }

    /** @return array<string, string> the source of each template that opens a page, by repository-relative path */
    private function templatesThatOpenAPage(): array
    {
        $templates = [];
        foreach ([resource_path('themes'), resource_path('views'), ...glob(base_path('Modules/*/resources/views'))] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                $source = $file->isFile() && str_ends_with($file->getFilename(), '.blade.php') ? (string) file_get_contents($file->getPathname()) : '';
                if (str_contains($source, '<html')) {
                    $templates[substr($file->getPathname(), strlen(base_path()) + 1)] = $source;
                }
            }
        }
        ksort($templates);

        return $templates;
    }
}
