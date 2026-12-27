<?php

namespace Tests\Unit\Storefront;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** A service of another company is loaded with the account the owner typed, and not at all while none is typed. The quick view loaded one with an account written in the page. */
class ThePagesOfTheShopTellNoStrangersAccountWhoCameTest extends TestCase
{
    public function test_the_sharing_buttons_are_loaded_with_the_account_of_the_shop_only(): void
    {
        $loaded = 0;
        foreach (File::allFiles(resource_path('themes')) as $view) {
            preg_match_all('~platform-api\.sharethis\.com/js/sharethis\.js#property=(.{0,24})~', $view->getContents(), $places);
            foreach ($places[1] as $account) {
                $loaded++;
                $this->assertStringStartsWith('{{ $shareThisPropertyId', $account, $view->getRelativePathname());
                $this->assertStringContainsString("getWebConfig(name: 'sharethis_property_id')", $view->getContents(), $view->getRelativePathname());
            }
        }

        $this->assertGreaterThan(0, $loaded);
    }
}
