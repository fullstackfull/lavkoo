<?php

namespace Tests\Feature\Blog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Modules\Blog\app\Http\Controllers\Admin\BlogDownloadAppController;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The page where the invitation to the app is written showed a blue picture of the maker of the template behind it until the owner chose one, although the shop shows none then. */
final class TheInvitationToTheAppIsSeenInThePanelAsTheShopShowsItTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        View::addLocation(resource_path('themes/default'));
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withViewErrors([]);
        Storage::fake('public')->put('company/the-ground.webp', 'a picture');
        DB::table('business_settings')->insert([
            ['type' => 'blog_feature_download_app_status', 'value' => '1'], ['type' => 'blog_feature_download_app_title', 'value' => json_encode(['en' => 'Read it in the app'])],
        ]);
        clearWebConfigCacheKeys();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_no_picture_lies_behind_it_until_one_is_chosen(): void
    {
        $this->assertSame([null, null], [$this->groundInThePanel(), $this->groundInTheShop()]);
    }

    public function test_the_chosen_picture_lies_behind_it_in_both_places(): void
    {
        DB::table('business_settings')->insert(['type' => 'blog_feature_download_app_background', 'value' => json_encode(['image_name' => 'the-ground.webp', 'storage' => 'public'])]);
        clearWebConfigCacheKeys();

        $this->assertStringEndsWith('company/the-ground.webp', (string) $this->groundInThePanel());
        $this->assertSame($this->groundInTheShop(), $this->groundInThePanel());
    }

    private function groundInThePanel(): ?string
    {
        $page = app(BlogDownloadAppController::class)->appDownloadSetup()->render();
        $this->assertSame(1, preg_match('#<img class="k-invite__ground"[^>]*src="([^"]*)"[^>]*>#', $page, $ground), $page);

        return preg_match('#\shidden\b#', $ground[0]) === 1 ? null : $ground[1];
    }

    private function groundInTheShop(): ?string
    {
        $card = view('web-views.blogs.partials._download-app-card', ['blogPlatform' => 'web'])->render();
        $this->assertStringContainsString('Read it in the app', $card);

        return preg_match('#data-bg-img="([^"]*)"#', $card, $ground) === 1 ? $ground[1] : null;
    }
}
