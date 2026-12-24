<?php

namespace Tests\Feature\Localization;

use App\Models\Order;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BootsTheStorefront;
use Tests\Support\BuildsBlogSchema;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\BuildsGuestUsersTable;
use Tests\Support\FillsMissingTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;
use Throwable;

/**
 * Arabic shows right-to-left and English left-to-right on the pages of the shop itself: the real boot of a visitor's request runs over the
 * tables it reads, and the page is asked for by its address and answered whole, layout and all.
 */
class TheShopsOwnPagesOpenInTheDirectionOfTheLanguageTest extends TestCase
{
    use BootsTheStorefront;
    use BuildsBlogSchema;
    use BuildsFulfillmentSchema;
    use BuildsGuestUsersTable;
    use FillsMissingTables;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::addLocation(resource_path('themes/default'));
        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        $this->createTablesTheBootReads();
        $this->createGuestUsersTable();
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Riyal', 'symbol' => 'SAR', 'code' => 'SAR']);
        DB::table('business_settings')->insert([
            ['type' => 'social_login', 'value' => '[]'], ['type' => 'apple_login', 'value' => '[]'], ['type' => 'system_default_currency', 'value' => '1'],
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> the language of the visitor and what the page opens with */
    public static function languages(): array
    {
        return ['Arabic' => ['sa', 'lang="ar" dir="rtl"'], 'English' => ['en', 'lang="en" dir="ltr"']];
    }

    #[DataProvider('languages')]
    public function test_a_page_of_the_shop_opens_in_the_default_language_of_the_shop(string $code, string $expected): void
    {
        $this->setLanguageList(default: $code);
        $this->bootForAWebRequestAt(route('contacts'));

        $this->assertOpensWith($expected, $this->thePageAt(route('contacts')));
    }

    /** @return array<string, array{string, string, string}> the shop's own language, the one the visitor chose and what the page then opens with */
    public static function choices(): array
    {
        return ['Arabic in a shop that opens in English' => ['en', 'sa', 'lang="ar" dir="rtl"'], 'English in a shop that opens in Arabic' => ['sa', 'en', 'lang="en" dir="ltr"']];
    }

    #[DataProvider('choices')]
    public function test_the_next_page_of_a_visitor_who_chooses_a_language_opens_in_it(string $default, string $chosen, string $expected): void
    {
        $this->setLanguageList(default: $default);
        $this->bootForAWebRequestAt(route('contacts'));
        $this->withSession(['_token' => 'the-token-of-the-page'])
            ->postJson('/change-language', ['language_code' => $chosen], ['X-CSRF-TOKEN' => 'the-token-of-the-page'])->assertOk();

        $this->assertOpensWith($expected, $this->thePageAt(route('contacts')));
    }

    #[DataProvider('languages')]
    public function test_the_blog_opens_in_the_language_of_the_shop_on_the_website_and_inside_the_app(string $code, string $expected): void
    {
        $this->buildBlogSchema();
        DB::table('business_settings')->insert(['type' => 'blog_feature_active_status', 'value' => '1']);
        $this->setLanguageList(default: $code);

        foreach (['frontend.blog.index', 'app.blog.index'] as $page) {
            $this->bootForAWebRequestAt(route($page));

            $this->assertOpensWith($expected, $this->thePageAt(route($page)));
        }
    }

    #[DataProvider('languages')]
    public function test_the_invoice_of_an_order_opens_in_the_language_of_the_shop(string $code, string $expected): void
    {
        $this->setLanguageList(default: $code);
        $this->bootForAWebRequestAt(route('generate-invoice', ['id' => 100]));
        DB::table('orders')->insert(['id' => 100, 'customer_id' => 1, 'order_status' => 'delivered', 'payment_status' => 'paid', 'created_at' => now(), 'updated_at' => now()]);

        $invoice = $this->answered(fn (): string => view(VIEW_FILE_NAMES['order_invoice'], ['order' => Order::findOrFail(100), 'invoiceSettings' => []])->render());

        $this->assertOpensWith($expected, $invoice);
    }

    /** The page as the visitor receives it. */
    private function thePageAt(string $address): string
    {
        $this->withoutExceptionHandling();

        return $this->answered(fn (): string => $this->get($address)->assertOk()->getContent());
    }

    /** A table only the header, the footer or a window of the layout reads is made, empty, when the page asks for it. */
    private function answered(Closure $page): string
    {
        return $this->fillMissingTables(function () use ($page): string {
            try {
                return $page();
            } catch (Throwable $failure) {
                for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
                    if ($cause instanceof QueryException) {
                        throw $cause;
                    }
                }
                throw $failure;
            }
        });
    }

    private function setLanguageList(string $default): void
    {
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'status' => 1, 'direction' => 'ltr', 'default' => $default === 'en'],
            ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'status' => 1, 'direction' => 'rtl', 'default' => $default === 'sa'],
        ])]);
        Cache::flush();
    }

    private function assertOpensWith(string $expected, string $page): void
    {
        preg_match('/<html\b(?<attributes>[^>]*)>/', $page, $match);

        $this->assertSame($expected, preg_replace('/\s+style=.*$/s', '', trim($match['attributes'] ?? 'no page at all')));
    }
}
