<?php

namespace Tests\Feature\Theme;

use App\Http\Controllers\Admin\BusinessSettings\WebsiteSetupController;
use App\Http\Requests\Admin\WebsiteSetupRequest;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\StorefrontBrand;
use App\Services\Theme\UploadedLogos;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * The panel says of an uploaded logo that it stands "at the top of every page of the site". The look of the site is drawn with a logo of its own and showed that one
 * whatever was uploaded, so a shop that changed its logo saw nothing change. The owner now says which of the two is worn.
 */
final class TheSiteShowsTheUploadedLogosWhenTheOwnerSaysSoTest extends TestCase
{
    use SetsAnOperatingRule;

    private const HEAD = 'the-logo-of-the-head.webp';

    private const FOOT = 'the-light-logo-of-the-foot.webp';

    private const PHONE = 'the-short-logo.webp';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        foreach (['company_web_logo' => self::HEAD, 'company_footer_logo' => self::FOOT, 'company_mobile_logo' => self::PHONE] as $setting => $file) {
            $this->uploaded(setting: $setting, file: $file);
        }
        $this->operatingRule(key: 'language', value: []);
    }

    public function test_the_logo_of_the_look_is_worn_until_the_owner_says_otherwise(): void
    {
        $this->assertStringContainsString('lavkoo-logo-green.svg', $this->logo());
        $this->assertStringNotContainsString(self::HEAD, $this->logo());
        $this->assertStringNotContainsString('is-for-a-phone', $this->headOfThePage());
    }

    public function test_the_uploaded_logos_are_worn_once_the_owner_says_so_by_day_by_night_and_on_a_phone(): void
    {
        $this->operatingRule(key: UploadedLogos::SETTING, value: 1);

        $this->assertMatchesRegularExpression('#lk-logo__light" src="[^"]*' . preg_quote(self::HEAD, '#') . '#', $this->logo());
        $this->assertMatchesRegularExpression('#lk-logo__dark" src="[^"]*' . preg_quote(self::FOOT, '#') . '#', $this->logo());
        $this->assertStringNotContainsString('lavkoo-logo-green.svg', $this->logo());
        $this->assertStringContainsString('is-for-a-phone', $this->headOfThePage());
        $this->assertStringContainsString(self::PHONE, $this->headOfThePage());
        $this->assertStringNotContainsString('lk-top__rings', $this->headOfThePage());
    }

    public function test_a_file_that_is_gone_leaves_the_drawn_logo_in_its_place(): void
    {
        $this->operatingRule(key: UploadedLogos::SETTING, value: 1);
        Storage::disk('public')->delete('company/' . self::HEAD);

        $this->assertStringContainsString('lavkoo-logo-green.svg', $this->logo());
    }

    public function test_a_shop_without_a_logo_for_the_foot_or_the_phone_shows_the_one_it_has(): void
    {
        $this->operatingRule(key: UploadedLogos::SETTING, value: 1);
        DB::table('business_settings')->whereIn('type', ['company_footer_logo', 'company_mobile_logo'])->delete();

        $this->assertSame(4, substr_count($this->headOfThePage(), self::HEAD), 'by day and by night, on a screen and on a phone');
    }

    public function test_a_country_with_a_logo_of_its_own_wears_it(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        Storage::disk('public')->put('company/the-kuwaiti-logo.webp', 'a picture');
        $this->operatingRule(key: StorefrontBrand::SETTING_PREFIX . 'KW', value: ['company_web_logo' => json_encode(['image_name' => 'the-kuwaiti-logo.webp', 'storage' => 'public'])]);

        $this->assertStringContainsString('lavkoo-logo-green.svg', $this->logo());
        $kuwait = new StorefrontContext(country: 'KW', currency: 'KWD', storefrontsEnabled: true);
        $kuwait->serve(fn () => $this->assertStringContainsString('the-kuwaiti-logo.webp', $this->logo()));
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function waysToSaveThePage(): array
    {
        return ['the switch is on' => [[UploadedLogos::SETTING => '1'], '1'], 'the switch is off' => [[], '0']];
    }

    #[DataProvider('waysToSaveThePage')]
    public function test_the_page_of_the_marks_saves_what_the_switch_says(array $sent, string $kept): void
    {
        $request = WebsiteSetupRequest::create('/admin/business-settings/website-setup', 'POST', ['primary' => '#053522', 'secondary' => '#c9a77e', 'panel-sidebar' => '#053522', 'primary_light' => '#c7d3c2'] + $sent);

        $this->app->make(WebsiteSetupController::class)->updateWebsiteSetup($request);

        $this->assertSame($kept, (string) DB::table('business_settings')->where('type', UploadedLogos::SETTING)->value('value'));
    }

    /** A shop without the picture shown while a page opens could not save the page, and nothing on it said that this one is asked for as well. */
    public function test_a_picture_that_is_asked_for_says_so_beside_its_name(): void
    {
        $page = view('admin-views.business-settings.website-setup._marks', ['businessSetting' => [UploadedLogos::SETTING => 0]])->render();

        preg_match_all('#<input[^>]*type="file"[^>]*name="(\w+)"[^>]*id="([\w-]+)" required#s', $page, $asked, PREG_SET_ORDER);
        $this->assertContains('loader_gif', array_column($asked, 1));
        foreach ($asked as [, $field, $id]) {
            $this->assertMatchesRegularExpression('#<label class="k-worn__name" for="' . $id . '">[^<]+<span class="k-line__must"#', $page, $field);
        }
    }

    private function uploaded(string $setting, string $file): void
    {
        Storage::disk('public')->put('company/' . $file, 'a picture');
        $this->operatingRule(key: $setting, value: ['image_name' => $file, 'storage' => 'public']);
    }

    private function logo(bool $isForAPhone = false): string
    {
        return view('partials.experience.logo', ['web_config' => $this->settingsOfTheSite(), 'isForAPhone' => $isForAPhone])->render();
    }

    /** The link at the head of the page, which is one part of a header that asks for a whole shop. */
    private function headOfThePage(): string
    {
        $header = (string) file_get_contents(resource_path('themes/default/layouts/front-end/partials/_header.blade.php'));
        $this->assertSame(1, preg_match('#<a class="lk-top__logo".*?</a>#s', $header, $link));

        return Blade::render($link[0], ['web_config' => $this->settingsOfTheSite(), '__experience' => ['a look']]);
    }

    /** @return array<string, mixed> */
    private function settingsOfTheSite(): array
    {
        return app(StorefrontBrand::class)->dress([
            'company_name' => 'The shop',
            'web_logo' => getWebConfig(name: 'company_web_logo'),
            'mob_logo' => getWebConfig(name: 'company_mobile_logo'),
            'footer_logo' => getWebConfig(name: 'company_footer_logo'),
        ]);
    }
}
