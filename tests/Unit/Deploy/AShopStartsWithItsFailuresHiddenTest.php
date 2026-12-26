<?php

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** With APP_DEBUG on, a page that fails prints the settings, the queries and the files of the shop to whoever opened it. Nothing a shop is started from turns it on. */
class AShopStartsWithItsFailuresHiddenTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function whatAShopIsStartedFrom(): array
    {
        return [
            'the example every new copy begins with' => ['.env.example', '/^APP_DEBUG=false$/m'],
            'the installer' => ['app/Traits/InstallationTrail.php', "/'APP_DEBUG' => 'false'/"],
            'the settings when nothing is said' => ['config/app.php', "/'debug' => \(bool\) env\('APP_DEBUG', false\)/"],
            'a staging shop' => ['scripts/staging/shop.env.template', '/^APP_DEBUG=false$/m'],
            'a test world' => ['scripts/staging-world/world.env.template', '/^APP_DEBUG=false$/m'],
        ];
    }

    #[DataProvider('whatAShopIsStartedFrom')]
    public function test_it_is_off(string $file, string $written): void
    {
        $this->assertMatchesRegularExpression($written, (string) file_get_contents(base_path($file)));
    }
}
