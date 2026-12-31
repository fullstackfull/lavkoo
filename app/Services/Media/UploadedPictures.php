<?php

namespace App\Services\Media;

use App\Services\Theme\Studio\PictureSizes;
use App\Utils\InstallationDisk;
use Generator;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Constraint;
use Intervention\Image\Image;

/**
 * The smaller copies of the pictures a shop uploads: its products, categories, brands, sellers, banners and articles.
 *
 * Pictures of people and what customers send have none. They stand in a folder of their own beside the uploads (`product/x.webp` has `sized/product/x.webp.w480.webp`), so they are never taken for a picture of the
 * shop and the whole folder may be emptied at any time. A page names a copy only after it saw it on the disk; without one the picture is served as it was
 * uploaded. The smallest is written last and stands for all of them. Only pictures on the disk of this server have copies: asking a far disk for each picture
 * of a page would cost more than it saves.
 */
class UploadedPictures
{
    public const FOLDER = 'sized';

    public const FOLDERS = ['product', 'product/thumbnail', 'category', 'brand', 'shop', 'shop/banner', 'banner', 'deal', 'blog/image', 'business-pages'];

    /** No screen draws a picture larger than this, so an upload is stored no larger. */
    private const LONGEST_SIDE = 2400;

    private const LADDER = [160, 480, 960, 1600];

    /** A copy that is nearly as wide as the picture saves nothing. */
    private const WORTH_A_COPY = 1.2;

    private const DISK = 'public';

    /** With 5 GB free a disk is not nearly full, however large it is. */
    private const ROOM_THAT_IS_ENOUGH = 5 * 1024 ** 3;

    /** @return array{width: int, height: int, srcset: string}|null null for a picture that has no copies */
    public static function of(?string $address): ?array
    {
        $folders = implode('|', self::FOLDERS);
        if (preg_match("~^(.*/storage/(?:app/public/)?)((?:{$folders})/[\w.-]+\.(?:jpe?g|png|webp))$~i", (string) $address, $said) !== 1) {
            return null;
        }

        $disk = Storage::disk(self::DISK);
        if (!is_file($disk->path(self::copy(path: $said[2], width: self::LADDER[0])))) {
            return null;
        }

        $size = @getimagesize($disk->path($said[2]));
        if ($size === false) {
            return null;
        }
        $copies = array_map(static fn (int $width): string => $said[1] . self::copy(path: $said[2], width: $width) . " {$width}w", self::widthsOf($size[0]));

        return ['width' => $size[0], 'height' => $size[1], 'srcset' => implode(', ', [...$copies, "{$address} {$size[0]}w"])];
    }

    public static function withinReason(Image $picture): Image
    {
        return max($picture->width(), $picture->height()) <= self::LONGEST_SIDE ? $picture : $picture->resize(self::LONGEST_SIDE, self::LONGEST_SIDE, static function (Constraint $constraint): void {
            $constraint->aspectRatio();
            $constraint->upsize();
        });
    }

    /** Makes the copies of a picture that was just stored, after the page has answered. Work outside a page leaves it to the run of the night. */
    public static function makeAfterThePage(string $path): void
    {
        if (request()->route() !== null && InstallationDisk::name() === self::DISK && in_array(dirname(ltrim($path, '/')), self::FOLDERS, true)) {
            app()->terminating(static fn (): bool => app(self::class)->make(path: ltrim($path, '/')));
        }
    }

    public static function forget(string $path): void
    {
        Storage::disk(self::DISK)->delete(array_map(static fn (int $width): string => self::copy(path: ltrim($path, '/'), width: $width), self::LADDER));
    }

    public function __construct(private readonly PictureSizes $pictures)
    {
    }

    /** @return bool whether the picture has copies now */
    public function make(string $path): bool
    {
        $disk = Storage::disk(self::DISK);
        $size = $disk->exists($path) ? @getimagesize($disk->path($path)) : false;
        $widths = $size === false ? [] : self::widthsOf($size[0]);
        if ($widths === []) {
            return false;
        }

        $copies = $this->pictures->narrower(bytes: (string) $disk->get($path), extension: strtolower(pathinfo($path, PATHINFO_EXTENSION)), widths: array_reverse($widths));
        foreach ($copies as $width => $bytes) {
            $disk->put(self::copy(path: $path, width: $width), $bytes);
        }

        return $copies !== [];
    }

    /** @return Generator<int, string> the pictures of the shop that have no copies yet and are wide enough for one */
    public function waiting(): Generator
    {
        $disk = Storage::disk(self::DISK);
        foreach (self::FOLDERS as $folder) {
            foreach ($disk->files($folder) as $path) {
                if (preg_match('~^[\w.-]+\.(?:jpe?g|png|webp)$~i', basename($path)) === 1 && !is_file($disk->path(self::copy(path: $path, width: self::LADDER[0])))
                    && self::widthsOf(@getimagesize($disk->path($path))[0] ?? 0) !== []) {
                    yield $path;
                }
            }
        }
    }

    public function hasRoom(): bool
    {
        $root = Storage::disk(self::DISK)->path('');
        $free = @disk_free_space($root);

        return $free === false || $free > min(0.1 * (float) @disk_total_space($root), self::ROOM_THAT_IS_ENOUGH);
    }

    private static function copy(string $path, int $width): string
    {
        return self::FOLDER . "/{$path}.w{$width}.webp";
    }

    /** @return array<int, int> */
    private static function widthsOf(int $width): array
    {
        return array_values(array_filter(self::LADDER, static fn (int $step): bool => $step * self::WORTH_A_COPY < $width));
    }
}
