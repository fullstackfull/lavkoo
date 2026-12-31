<?php

namespace Tests\Feature\Installation;

use App\Http\Controllers\InstallController;
use App\Services\Installation\DataOfANewShop;
use App\Services\Installation\OpeningWords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The first pages an owner sees stand before there is a database: they ask it nothing, they speak the language of the browser and no word of them is a bare key. */
class TheOpeningOfTheShopNeedsNoDatabaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['step1', 'step2', 'step4', 'purchase.code', 'install.db', 'import_sql', 'force-import-sql', 'system_settings', 'system.activation-check', 'update-system'] as $name) {
            Route::has($name) ?: Route::any("/opening/{$name}")->name($name);
        }
        Route::getRoutes()->refreshNameLookups();
        config(['database.default' => 'nowhere', 'database.connections.nowhere' => ['driver' => 'sqlite', 'database' => '/nowhere/at-all.sqlite']]);
        DB::purge('nowhere');
    }

    /** @return array<string, array{string, list<string>}> */
    public static function pages(): array
    {
        return [
            'what to have ready' => ['installation.step0', []],
            'the server' => ['installation.step1', []],
            'the purchase' => ['installation.step2', ['name', 'email', 'username', 'purchase_key']],
            'the database' => ['installation.step3', ['DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'types[]']],
            'the data' => ['installation.step4', []],
            'the manager' => ['installation.step5', ['company_name', 'admin_name', 'admin_phone', 'admin_email', 'admin_password', 'currency_model']],
            'the licence' => ['installation.activation-check', ['name', 'email', 'username', 'purchase_key']],
            'an update' => ['update.update-software', ['name', 'email', 'username', 'purchase_key']],
        ];
    }

    /** @param list<string> $fields */
    #[DataProvider('pages')]
    public function test_a_page_of_the_opening_is_drawn_without_a_database(string $view, array $fields): void
    {
        foreach (['ar' => 'rtl', 'en' => 'ltr'] as $language => $direction) {
            $html = $this->drawn(view: $view, language: $language);

            $this->assertStringContainsString("<html lang=\"{$language}\" dir=\"{$direction}\">", $html);
            $this->assertStringNotContainsString('new-messages.', $html);
            foreach ($fields as $field) {
                $this->assertStringContainsString("name=\"{$field}\"", $html);
            }
        }
    }

    public function test_the_shop_is_only_opened_on_a_server_that_has_what_it_needs(): void
    {
        $this->assertStringContainsString(route('step2'), $this->drawn(view: 'installation.step1', language: 'en'));
        $this->assertStringNotContainsString(route('step2'), $this->drawn(view: 'installation.step1', language: 'en', data: ['permission' => ['curl_enabled' => 1, 'db_file_write_perm' => 0, 'routes_file_write_perm' => 1]]));
    }

    public function test_a_check_that_failed_never_reads_like_one_that_passed(): void
    {
        $html = $this->drawn(view: 'installation.step1', language: 'en', data: ['permission' => ['curl_enabled' => 1, 'db_file_write_perm' => 0, 'routes_file_write_perm' => 0]]);

        $this->assertStringContainsString('The settings file cannot be written', $html);
        $this->assertStringContainsString('The file of the addresses cannot be written', $html);
        $this->assertStringNotContainsString('file can be written', $html);
    }

    public function test_details_that_open_no_database_are_kept_in_the_form_but_never_the_password(): void
    {
        $typed = ['DB_HOST' => '127.0.0.1:1', 'DB_DATABASE' => 'my_shop', 'DB_USERNAME' => 'shopkeeper', 'DB_PASSWORD' => 'only-for-this-test'];
        $answer = app(InstallController::class)->databaseInstallation(Request::create(uri: '/database_installation', method: 'POST', parameters: $typed));

        $this->assertStringEndsWith('/step3', $answer->getTargetUrl());
        $this->assertSame(['DB_HOST' => '127.0.0.1:1', 'DB_DATABASE' => 'my_shop', 'DB_USERNAME' => 'shopkeeper'], session()->getOldInput());
    }

    public function test_a_full_database_is_only_emptied_by_the_button_that_says_so(): void
    {
        $this->assertStringNotContainsString(route('force-import-sql'), $this->drawn(view: 'installation.step4', language: 'en'));

        session()->flash('error', 'The database is not empty');
        $html = $this->drawn(view: 'installation.step4', language: 'en');

        $this->assertStringContainsString('Delete everything and bring in the data', $html);
        $this->assertStringContainsString(route('force-import-sql'), $html);
        $this->assertStringNotContainsString('"' . route('import_sql') . '"', $html);
    }

    public function test_a_database_is_never_emptied_for_a_file_that_is_not_there(): void
    {
        Artisan::shouldReceive('call')->never();
        $empty = tempnam(sys_get_temp_dir(), 'shop');

        foreach ([$empty . '-gone', $empty, dirname($empty)] as $path) {
            $data = new DataOfANewShop(path: $path);
            $this->assertStringEndsWith('/step4', app(InstallController::class)->forceImportSQL(data: $data)->getTargetUrl());
            $this->assertStringEndsWith('/step4', app(InstallController::class)->importSQL(data: $data)->getTargetUrl());
            $this->assertFalse(app(InstallController::class)->step4(data: $data)->getData()['isDataThere']);
        }
        unlink($empty);

        session()->flash('error', 'The database is not empty');
        $html = $this->drawn(view: 'installation.step4', language: 'en', data: ['isDataThere' => false]);
        $this->assertStringContainsString('nothing in the database was deleted', $html);
        $this->assertStringNotContainsString(route('force-import-sql'), $html);
        $this->assertStringNotContainsString(route('import_sql'), $html);
    }

    public function test_a_database_is_emptied_only_after_the_file_was_read(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'shop');
        file_put_contents($file, 'select 1;');
        config(['database.connections.nowhere.database' => ':memory:']);
        DB::purge('nowhere');
        Artisan::shouldReceive('call')->once()->with('db:wipe')->andReturn(0);

        $this->assertStringEndsWith('/step5', app(InstallController::class)->forceImportSQL(data: new DataOfANewShop(path: $file))->getTargetUrl());
        unlink($file);
    }

    public function test_a_language_the_shop_does_not_speak_is_answered_in_the_next_one_the_browser_names(): void
    {
        $this->assertSame('es', $this->words(languages: 'de-DE,de;q=0.9,es;q=0.8,en;q=0.7')->code);
        $this->assertSame('en', $this->words(languages: 'de-DE')->code);
        $this->assertSame('rtl', $this->words(languages: 'ar-SA,ar')->direction());
    }

    /** @param array<string, mixed> $data */
    private function drawn(string $view, string $language, array $data = []): string
    {
        app()->instance('request', Request::create(uri: '/', server: ['HTTP_ACCEPT_LANGUAGE' => $language]));

        return view($view, $data + ['permission' => ['curl_enabled' => 1, 'db_file_write_perm' => 1, 'routes_file_write_perm' => 1], 'errors' => new ViewErrorBag])->render();
    }

    private function words(string $languages): OpeningWords
    {
        return OpeningWords::for(request: Request::create(uri: '/', server: ['HTTP_ACCEPT_LANGUAGE' => $languages]));
    }
}
