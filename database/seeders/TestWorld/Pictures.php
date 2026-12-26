<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use Illuminate\Contracts\Filesystem\Filesystem;
use RuntimeException;

/** The pictures of the test world: our own ready scenes in a few tints, laid where the shop keeps its uploads. Nothing is fetched and nothing shows a real product or person. */
final class Pictures
{
    private const FOLDERS = ['product', 'product/thumbnail', 'category', 'brand', 'shop', 'shop/banner', 'banner', 'deal', 'seller', 'profile'];

    /** @var array<string, array{int, int, int}> how much red, green and blue is added to a scene */
    private const TINTS = ['plain' => [0, 0, 0], 'rose' => [18, -8, -4], 'sage' => [-10, 10, -6], 'sky' => [-12, -2, 16], 'sand' => [14, 6, -14]];

    public function __construct(private readonly Filesystem $disk)
    {
    }

    /** @return list<string> */
    public static function tints(): array
    {
        return array_keys(self::TINTS);
    }

    public static function nameOf(string $scene, int $number): string
    {
        return "world-{$scene}-" . self::tints()[$number % count(self::TINTS)] . '.webp';
    }

    public function lay(): int
    {
        $laid = 0;

        foreach ([...array_column(Goods::SHELVES, 'picture'), 'premium'] as $scene) {
            foreach (array_keys(self::TINTS) as $number => $tint) {
                $picture = $this->tinted(scene: $scene, tint: $tint);
                foreach (self::FOLDERS as $folder) {
                    $this->disk->put("{$folder}/" . self::nameOf(scene: $scene, number: $number), $picture);
                    $laid++;
                }
            }
        }

        return $laid;
    }

    private function tinted(string $scene, string $tint): string
    {
        $file = public_path("assets/lavkoo/beauty/{$scene}-square-800x800.webp");
        $image = is_file($file) ? imagecreatefromwebp($file) : throw new RuntimeException("The ready picture {$file} is not there.");
        [$red, $green, $blue] = self::TINTS[$tint];
        imagefilter($image, IMG_FILTER_COLORIZE, $red, $green, $blue);
        ob_start();
        imagewebp($image, null, 78);

        return (string) ob_get_clean();
    }
}
