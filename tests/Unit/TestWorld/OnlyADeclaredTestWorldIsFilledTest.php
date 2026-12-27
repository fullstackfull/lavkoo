<?php

namespace Tests\Unit\TestWorld;

use App\Models\ExperiencePage;
use App\Models\Theme;
use App\Models\ThemeAsset;
use App\Models\ThemeBlock;
use App\Models\ThemeSavedPart;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\TestWorld\DeclaredTestWorld;
use Database\Seeders\TestWorld\TestWorldBuilder;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

/** The commands that fill and empty a test world write to thousands of rows, so the one thing that matters most of them is where they refuse to. */
class OnlyADeclaredTestWorldIsFilledTest extends TestCase
{
    public static function placesThatAreNoTestWorld(): array
    {
        return [
            'a live server, even with a declared world' => ['production', 'lavkoo_world', 'lavkoo_world'],
            'an environment nobody has named' => ['', 'lavkoo_world', 'lavkoo_world'],
            'no world declared' => ['staging', '', 'lavkoo_world'],
            'another database than the declared one' => ['staging', 'lavkoo_world', 'lavkoo_live'],
            'a declared database that is not named as a test one' => ['staging', 'shop', 'shop'],
        ];
    }

    #[DataProvider('placesThatAreNoTestWorld')]
    public function test_it_refuses(string $environment, string $declared, string $connected): void
    {
        $this->assertNotNull($this->world()->refusal(environment: $environment, declared: $declared, connected: $connected));
    }

    public function test_the_declared_world_of_a_staging_server_is_filled(): void
    {
        $this->assertNull($this->world()->refusal(environment: 'staging', declared: 'lavkoo_world', connected: 'lavkoo_world'));
    }

    public function test_a_world_that_is_emptied_keeps_everything_its_designs_are_made_of(): void
    {
        $kept = (new ReflectionClassConstant(TestWorldBuilder::class, 'KEPT'))->getValue();

        foreach ([Theme::class, ThemeVersion::class, ThemeSection::class, ThemeBlock::class, ThemeAsset::class, ThemeSavedPart::class, ExperiencePage::class] as $model) {
            $this->assertContains((new $model())->getTable(), $kept, "{$model} is emptied, and the designs that stay are broken");
        }
    }

    private function world(): DeclaredTestWorld
    {
        return new DeclaredTestWorld(new Application());
    }
}
