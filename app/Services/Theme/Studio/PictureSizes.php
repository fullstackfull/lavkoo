<?php

namespace App\Services\Theme\Studio;

use App\Services\Media\UploadedPictures;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * The smaller copies of a picture of the theme library, and the name that tells about them.
 *
 * A picture whose size could be read is stored as `…-1920x700.jpg`, and beside it stands one WebP for each width of the ladder it is wider than:
 * `…-1920x700.w960.webp`. The pictures that come with the ready-made shop are named the same way and stand in AVIF as well. Whoever draws the address knows from the name alone which widths there are, so no page asks the disk or the database for them.
 */
final class PictureSizes
{
    public const LADDER = [480, 960, 1600];

    private const NAME = '~^(.*/(?:theme-assets|lavkoo/beauty)/.+-(\d{1,5})x(\d{1,5}))\.(?:jpg|png|webp)$~';

    private const RASTER = ['jpg', 'png', 'webp'];

    /** What a pixel takes while a picture and a copy of it are held in memory. */
    private const BYTES_PER_PIXEL = 9;

    /** @return array{width: int, height: int, srcset: string}|null null for an address that tells no size and has no copies */
    public static function of(?string $address): ?array
    {
        if (preg_match(self::NAME, (string) $address, $said) !== 1) {
            return UploadedPictures::of($address);
        }

        $copies = array_map(static fn (int $width): string => "{$said[1]}.w{$width}.webp {$width}w", self::widthsBelow((int) $said[2]));

        return ['width' => (int) $said[2], 'height' => (int) $said[3], 'srcset' => $copies === [] ? '' : implode(', ', [...$copies, "{$address} {$said[2]}w"])];
    }

    /** The same widths in the lighter format, for a picture that came with the theme. */
    public static function lighter(?string $address): string
    {
        $size = str_contains((string) $address, ReadyPictures::FOLDER) ? self::of($address) : null;

        return $size === null ? '' : str_replace('.webp', '.avif', $size['srcset'] ?: "{$address} {$size['width']}w");
    }

    /** @return array<int, string> the copies that stand beside a stored file */
    public static function copiesOf(string $path): array
    {
        return preg_match('~^(.+-(\d{1,5})x\d{1,5})\.(?:jpg|png|webp)$~', $path, $said) === 1
            ? array_map(static fn (int $width): string => "{$said[1]}.w{$width}.webp", self::widthsBelow((int) $said[2]))
            : [];
    }

    /** Stores a picture with its smaller copies. One that cannot be opened here -- an animation, or more pixels than there is memory for -- is stored as it came. */
    public function store(Filesystem $disk, string $base, string $extension, string $bytes): string
    {
        $picture = $this->open(bytes: $bytes, extension: $extension);
        if ($picture === null) {
            $disk->put("{$base}.{$extension}", $bytes);

            return "{$base}.{$extension}";
        }

        $path = sprintf('%s-%dx%d.%s', $base, imagesx($picture), imagesy($picture), $extension);
        $disk->put($path, $bytes);
        foreach (self::copiesOf($path) as $index => $copy) {
            $disk->put($copy, $this->webp(imagescale($picture, self::LADDER[$index], -1, IMG_BICUBIC)));
        }

        return $path;
    }

    /**
     * The picture in each of these widths, by width. Nothing for one that cannot be opened here.
     *
     * @param  array<int, int>  $widths
     * @return array<int, string>
     */
    public function narrower(string $bytes, string $extension, array $widths): array
    {
        $picture = $this->open(bytes: $bytes, extension: $extension === 'jpeg' ? 'jpg' : $extension);

        return $picture === null ? [] : array_map(fn (int $width): string => $this->webp(imagescale($picture, $width, -1, IMG_BICUBIC)), array_combine($widths, $widths));
    }

    /**
     * One part of a picture, as the bytes of a new one. The four numbers are thousandths of its width and height.
     *
     * @return array{bytes: string, extension: string}|null
     */
    public function cut(string $bytes, string $extension, int $left, int $top, int $width, int $height): ?array
    {
        $picture = $this->open(bytes: $bytes, extension: $extension);
        if ($picture === null || $width < 1 || $height < 1 || $left + $width > 1000 || $top + $height > 1000) {
            return null;
        }

        [$wide, $high] = [imagesx($picture), imagesy($picture)];
        $part = imagecrop($picture, [
            'x' => (int) round($wide * $left / 1000), 'y' => (int) round($high * $top / 1000),
            'width' => max(1, (int) round($wide * $width / 1000)), 'height' => max(1, (int) round($high * $height / 1000)),
        ]);

        return $part === false ? null : ['bytes' => $this->webp($part, quality: 90), 'extension' => 'webp'];
    }

    private function open(string $bytes, string $extension): ?GdImage
    {
        $size = in_array($extension, self::RASTER, true) ? @getimagesizefromstring($bytes) : false;
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > 99999 || $size[1] > 99999 || !$this->fitsInMemory(pixels: $size[0] * $size[1])) {
            return null;
        }

        $picture = @imagecreatefromstring($bytes);
        if ($picture === false) {
            return null;
        }
        imagepalettetotruecolor($picture);
        imagealphablending($picture, false);
        imagesavealpha($picture, true);

        return $picture;
    }

    private function fitsInMemory(int $pixels): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        return $limit <= 0 || $pixels * self::BYTES_PER_PIXEL < $limit - memory_get_usage(true);
    }

    private function webp(GdImage $picture, int $quality = 80): string
    {
        imagesavealpha($picture, true);
        ob_start();
        imagewebp($picture, null, $quality);

        return (string) ob_get_clean();
    }

    /** @return array<int, int> */
    private static function widthsBelow(int $width): array
    {
        return array_values(array_filter(self::LADDER, static fn (int $step): bool => $step < $width));
    }
}
