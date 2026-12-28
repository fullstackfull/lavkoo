<?php

namespace Tests\Unit\Theme;

use App\Models\ExperienceCampaign;
use App\Models\ThemeBlock;
use App\Models\ThemeSavedPart;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\Components\ComponentSamples;
use App\Services\Theme\Studio\ReadyPictures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * A domain points at `public/` or at the folder above it (`index.php` stands in both), and the pictures that came with the themes have to be found on either.
 * The folder is a constant of the process, so each of the two is asked in a process of its own.
 */
final class TheShippedPicturesAreFoundWhereverTheDomainPointsTest extends TestCase
{
    private const PROGRAM = <<<'PHP'
        require 'vendor/autoload.php';
        define('DOMAIN_POINTED_DIRECTORY', $argv[1]);
        echo json_encode([
            'ready' => App\Services\Theme\Studio\ReadyPictures::address(scene: 'makeup'),
            'sample' => App\Services\Theme\Components\ComponentSamples::picture('tall-sage'),
            'held' => array_map(static fn (string $model): array => (new $model())->fromJson($argv[2]), $argv[3] === '' ? [] : explode(',', $argv[3])),
        ]);
        PHP;

    /** @return array<string, array{0: string, 1: string}> the constant and the folder a request is answered from */
    public static function documentRoots(): array
    {
        return ['the domain points at public/' => ['public', 'public'], 'the domain points above it' => ['root', '']];
    }

    #[DataProvider('documentRoots')]
    public function test_a_shipped_picture_is_addressed_where_it_is_served(string $pointedAt, string $folder): void
    {
        $said = $this->askedOf(pointedAt: $pointedAt);

        foreach (['ready', 'sample'] as $picture) {
            $this->assertFileExists(base_path($folder . $said[$picture]), $said[$picture]);
        }
    }

    #[DataProvider('documentRoots')]
    public function test_a_design_drawn_on_the_other_kind_of_host_shows_its_pictures(string $pointedAt, string $folder): void
    {
        $name = '/assets/lavkoo/beauty/makeup-desktop-1920x720.webp';
        $models = [ThemeSection::class, ThemeBlock::class, ThemeVersion::class, ThemeSavedPart::class, ExperienceCampaign::class];
        $said = $this->askedOf(pointedAt: $pointedAt, held: [
            'image' => "/public{$name}", 'image_mobile' => $name, 'cards' => [['image' => "https://shop.example/public{$name}"]],
            'text' => '/public/pages', 'own' => '/storage/theme-assets/3/a-10x10.webp', 'columns' => 3, 'isWide' => true,
        ], models: $models);

        $right = $said['ready'];
        $this->assertCount(count($models), $said['held']);
        foreach ($said['held'] as $read) {
            $this->assertSame([
                'image' => $right, 'image_mobile' => $right, 'cards' => [['image' => "https://shop.example{$right}"]],
                'text' => '/public/pages', 'own' => '/storage/theme-assets/3/a-10x10.webp', 'columns' => 3, 'isWide' => true,
            ], $read);
        }
        $this->assertFileExists(base_path($folder . $right));
    }

    public function test_the_folders_are_named_by_the_end_both_addresses_share(): void
    {
        foreach ([ReadyPictures::FOLDER, ComponentSamples::FOLDER] as $folder) {
            $this->assertStringStartsWith('/assets/', $folder);
            $this->assertDirectoryExists(public_path($folder));
        }
    }

    private function askedOf(string $pointedAt, array $held = [], array $models = []): array
    {
        $asked = new Process([PHP_BINARY, '-r', self::PROGRAM, '--', $pointedAt, json_encode($held, JSON_UNESCAPED_SLASHES), implode(',', $models)], base_path());
        $asked->mustRun();

        return json_decode($asked->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
