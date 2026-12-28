<?php

namespace Tests\Unit\Theme;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Some pages of the system settings draw a field once and repeat the line for every phone, app or company. The name of such a field is put together
 * while the page is drawn, so reading the template cannot tell whether it is still there. These cases draw the part and read what the browser is given.
 */
class ThePagesOfTheBackRoomKeepEveryFieldTest extends TestCase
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
    }

    public static function apps(): array
    {
        return [
            'customers, who can be let in with any version' => ['user_app_version_control', true, 0],
            'vendors' => ['seller_app_version_control', false, 1],
            'couriers' => ['delivery_man_app_version_control', false, 1],
        ];
    }

    #[DataProvider('apps')]
    public function test_every_app_asks_for_a_version_and_an_address_for_both_phones(string $type, bool $canBeSwitchedOff, int $hiddenStatus): void
    {
        $html = view('admin-views.system-setup.partials._gate-of-an-app', [
            'type' => $type, 'app' => 'An app', 'whose' => 'Somebody', 'scene' => 'van', 'canBeSwitchedOff' => $canBeSwitchedOff,
            'control' => ['for_android' => ['status' => 1, 'version' => '3.1', 'link' => 'https://example.com/a'], 'for_ios' => ['status' => 0, 'version' => '4.2', 'link' => 'https://example.com/i']],
        ])->render();

        $this->assertStringContainsString('name="type" value="' . $type . '"', $html);
        foreach (['for_android' => ['3.1', 'https://example.com/a'], 'for_ios' => ['4.2', 'https://example.com/i']] as $phone => [$version, $link]) {
            $this->assertMatchesRegularExpression('/name="' . $phone . '\[version\]"[^>]*value="' . preg_quote($version, '/') . '"/', $html);
            $this->assertMatchesRegularExpression('/name="' . $phone . '\[link\]"[^>]*value="' . preg_quote($link, '/') . '"/', $html);
            $this->assertStringContainsString('<input type="hidden" name="' . $phone . '[status]" value="' . $hiddenStatus . '">', $html);
        }
        $this->assertSame($canBeSwitchedOff ? 1 : 0, preg_match_all('/id="for_android-force-update" checked/', $html));
        $this->assertSame(0, preg_match_all('/id="for_ios-force-update" checked/', $html));
    }

    public function test_the_three_companies_to_sign_in_with_are_all_on_the_page_of_the_ways_in(): void
    {
        $page = file_get_contents(resource_path('views/admin-views/system-setup/login-settings/customer-login-setup.blade.php'));

        $this->assertMatchesRegularExpression("/@foreach \(\['google' => .*'facebook' => .*'apple' => .* as \\\$house => /", $page);
        $this->assertStringContainsString('name="{{ $house }}_login" id="{{ $house }}_login"', $page);
        $this->assertStringContainsString('$isLinked = (bool) $configStatus[$house]', $page);
    }

    public function test_what_was_set_at_the_installation_is_still_read_there_and_no_secret_is_written_into_the_page(): void
    {
        $page = file_get_contents(resource_path('views/admin-views/system-setup/environment-index.blade.php'));

        foreach (['app_name', 'app_url', 'db_connection', 'db_host', 'db_port', 'db_database', 'db_username', 'db_password', 'buyer_username', 'purchase_code'] as $field) {
            $this->assertStringContainsString("['$field', ", $page);
        }
        $this->assertStringContainsString('name="{{ $name }}"', $page);
        foreach (['DB_PASSWORD', 'PURCHASE_CODE'] as $secret) {
            $this->assertSame(1, substr_count($page, $secret));
            $this->assertStringContainsString("env('$secret') ? '••••••••' : ''", $page);
        }
    }

    public function test_the_code_of_every_search_engine_still_has_its_field(): void
    {
        $page = file_get_contents(resource_path('views/admin-views/seo-settings/web-master-tool.blade.php'));

        foreach (['google_search_console_code', 'bing_webmaster_code', 'baidu_webmaster_code', 'yandex_webmaster_code'] as $field) {
            $this->assertStringContainsString("'$field' => ['", $page);
        }
        $this->assertStringContainsString('@foreach ($engines as $field => ', $page);
        $this->assertStringContainsString('name="{{ $field }}" id="{{ $field }}" value="{{ $webMasterToolData[$field] }}"', $page);
    }
}
