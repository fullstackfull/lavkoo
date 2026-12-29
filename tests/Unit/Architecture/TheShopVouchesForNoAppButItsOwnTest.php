<?php

namespace Tests\Unit\Architecture;

use App\Services\DeepLink\AppLinkService;
use App\Services\DeepLink\AssociationFileWriter;
use Tests\TestCase;

/**
 * Two files under `/.well-known/` tell a telephone which app may open the addresses of the shop. The repository was born with the ones of the platform's
 * maker: they named its demonstration app and its signature, so a telephone was told to trust an app that is not the shop's, and the page of the app links
 * told the owner that an app was published although nobody had published one. Until the owner publishes the shop's own app from that page, they name none.
 */
final class TheShopVouchesForNoAppButItsOwnTest extends TestCase
{
    private const OF_THE_PLATFORMS_MAKER = 'com.sixamtech';

    public function test_the_files_name_no_app_of_somebody_else(): void
    {
        foreach (['assetlinks.json', 'apple-app-site-association'] as $name) {
            foreach (array_filter([public_path(".well-known/$name"), base_path(".well-known/$name")], 'is_file') as $file) {
                $this->assertStringNotContainsString(self::OF_THE_PLATFORMS_MAKER, (string) file_get_contents($file), $file);
                $this->assertIsArray(json_decode((string) file_get_contents($file), associative: true), "$file is no JSON");
            }
        }
    }

    public function test_the_page_says_that_nothing_is_published_until_the_owner_publishes_it(): void
    {
        $published = (new AssociationFileWriter($this->app->make(AppLinkService::class)))->published();

        $this->assertTrue($published['exists']);
        if ($published['package'] === null && $published['app_id'] === null) {
            $this->assertFalse($published['claims_an_app']);
        }
        $this->assertStringStartsNotWith(self::OF_THE_PLATFORMS_MAKER, (string) $published['package']);
    }
}
