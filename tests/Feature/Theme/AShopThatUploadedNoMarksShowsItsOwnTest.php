<?php

namespace Tests\Feature\Theme;

use App\Models\Shop;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\View\ViewException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BootsTheStorefront;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\BuildsGuestUsersTable;
use Tests\Support\FillsMissingTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A new shop has chosen no icon and no logo in its panel yet, and its settings name files that never came with it. Its pages then named no icon, so a phone put none on its home
 * screen, and the panels and their doors held an empty picture where the icon and the logo stand, although the signs its look is drawn with lie beside them.
 */
final class AShopThatUploadedNoMarksShowsItsOwnTest extends TestCase
{
    use BootsTheStorefront;
    use BuildsFulfillmentSchema;
    use BuildsGuestUsersTable;
    use FillsMissingTables;
    use RestoresLanguageFiles;

    private const TAB = '#<link rel="(?:shortcut )?icon"[^>]*href="([^"]*)"#s';

    private const HOME_SCREEN = '#<link rel="apple-touch-icon"[^>]*href="([^"]*)"#s';

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::addLocation(resource_path('themes/default'));
        Storage::fake('public');
        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        $this->createTablesTheBootReads();
        $this->createGuestUsersTable();
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Riyal', 'symbol' => 'SAR', 'code' => 'SAR']);
        DB::table('business_settings')->insert([
            ['type' => 'social_login', 'value' => '[]'], ['type' => 'apple_login', 'value' => '[]'], ['type' => 'system_default_currency', 'value' => '1'],
            ['type' => 'language', 'value' => json_encode([['id' => 1, 'name' => 'English', 'code' => 'en', 'status' => 1, 'direction' => 'ltr', 'default' => true]])],
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{?string}> */
    public static function stateOfTheSettings(): array
    {
        return ['nothing was ever saved' => [null], 'the setting names a file that is not there' => ['2021-03-02-603df1634614f.png']];
    }

    #[DataProvider('stateOfTheSettings')]
    public function test_a_page_of_the_site_names_an_icon_for_the_tab_and_for_the_home_screen_of_a_phone(?string $kept): void
    {
        $this->marksAre($kept);

        $page = $this->pageOfTheSite();

        $this->assertIsAMarkOfTheShop($page, self::TAB);
        $this->assertIsAMarkOfTheShop($page, self::HOME_SCREEN);
    }

    public function test_a_page_that_stands_alone_has_both_icons_while_no_database_answers(): void
    {
        config(['database.connections.nowhere' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'none', 'username' => 'none', 'password' => ''], 'database.default' => 'nowhere', 'cache.default' => 'array']);
        cache()->flush();
        $request = Request::create('/a-page');
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);

        $page = view('errors.503')->render();

        $this->assertIsAMarkOfTheShop($page, self::TAB);
        $this->assertIsAMarkOfTheShop($page, self::HOME_SCREEN);
    }

    #[DataProvider('stateOfTheSettings')]
    public function test_the_doors_of_both_panels_show_the_icon_and_the_logo_of_the_shop(?string $kept): void
    {
        $this->marksAre($kept);
        $this->withViewErrors([]);

        foreach (['admin', 'vendor'] as $panel) {
            $door = Blade::render('<x-k.entry title="a title" heading="a heading" line="a line" :$panel>a form</x-k.entry>', ['panel' => $panel]);

            $this->assertIsAMarkOfTheShop($door, self::TAB);
            $this->assertIsAMarkOfTheShop($door, '#<a class="k-entry__logo"[^>]*>\s*<img[^>]*src="([^"]*)"#s');
        }
    }

    /** @return array<string, array{string}> */
    public static function housesOfThePanels(): array
    {
        return ['of the staff' => ['layouts/admin/app'], 'of a seller' => ['layouts/vendor/app'], 'of the seller centre' => ['layouts/seller/app']];
    }

    #[DataProvider('housesOfThePanels')]
    public function test_the_tab_of_a_panel_shows_the_icon_of_the_shop(string $layout): void
    {
        $this->marksAre(null);
        $this->assertSame(1, preg_match('#<link rel="shortcut icon".*?}}">#s', (string) file_get_contents(resource_path("views/{$layout}.blade.php")), $line), $layout);

        $this->assertIsAMarkOfTheShop(Blade::render($line[0]), self::TAB);
    }

    public function test_the_arch_of_a_seller_who_gave_no_picture_holds_a_shop_and_not_the_logo_of_the_platform_cut_to_its_shape(): void
    {
        $this->marksAre('the-picture-of-the-owner.png');
        Storage::disk('public')->put('company/the-picture-of-the-owner.png', 'a picture');
        $picture = fn (?string $name): string => $this->addressIn(view('layouts.vendor.partials.v2._shop-of-the-menu', ['shop' => (new Shop())->forceFill(['name' => $name]), 'home' => '/'])->render(), '#<a class="v2-brand-logo"[^>]*>\s*<img[^>]*src="([^"]*)"#s');

        $this->assertStringEndsWith('placeholder/shop.png', $picture('A shop'));
        $this->assertStringEndsWith('company/the-picture-of-the-owner.png', $picture(null), 'without a name beside it nothing cuts the logo');
    }

    public function test_what_the_owner_uploads_is_shown_everywhere_instead(): void
    {
        $this->marksAre('the-picture-of-the-owner.png');
        Storage::disk('public')->put('company/the-picture-of-the-owner.png', 'a picture');

        $page = $this->pageOfTheSite();
        $this->withViewErrors([]);
        $door = Blade::render('<x-k.entry title="a title" heading="a heading" line="a line">a form</x-k.entry>');

        foreach ([[$page, self::TAB], [$page, self::HOME_SCREEN], [$door, self::TAB], [$door, '#<a class="k-entry__logo"[^>]*>\s*<img[^>]*src="([^"]*)"#s']] as [$html, $where]) {
            $this->assertStringEndsWith('company/the-picture-of-the-owner.png', $this->addressIn($html, $where));
        }
    }

    private function marksAre(?string $kept): void
    {
        foreach ($kept === null ? [] : ['company_web_logo', 'company_footer_logo', 'company_mobile_logo', 'company_fav_icon'] as $setting) {
            DB::table('business_settings')->insert(['type' => $setting, 'value' => $kept]);
        }
        cache()->flush();
    }

    private function pageOfTheSite(): string
    {
        $this->bootForAWebRequestAt(route('contacts'));
        $this->withoutExceptionHandling();

        return $this->fillMissingTables(function (): string {
            try {
                return $this->get(route('contacts'))->assertOk()->getContent();
            } catch (ViewException $failure) {
                for ($cause = $failure; $cause !== null && !$cause instanceof QueryException;) {
                    $cause = $cause->getPrevious();
                }
                throw $cause ?? $failure;
            }
        });
    }

    private function assertIsAMarkOfTheShop(string $html, string $where): void
    {
        $address = $this->addressIn($html, $where);

        $this->assertMatchesRegularExpression('#/assets/lavkoo/brand/[^/]+$#', $address);
        $this->assertGreaterThan(0, filesize(public_path(substr($address, strpos($address, 'assets/')))));
    }

    private function addressIn(string $html, string $where): string
    {
        $this->assertSame(1, preg_match($where, $html, $found), "nothing in the page answers {$where}");

        return html_entity_decode($found[1]);
    }
}
