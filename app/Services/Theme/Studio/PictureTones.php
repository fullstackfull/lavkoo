<?php

namespace App\Services\Theme\Studio;

use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Experience\ExperienceStyles;
use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The colour a photograph has along each of its edges, so the ground its words stand on goes on in the same colour and no shade has to lie over the picture.
 *
 * It is read once from the smallest copy that stands on this computer and remembered; a picture that lies elsewhere, or cannot be opened, has no tone, and whoever asked
 * keeps the green of the house. No page waits for another computer because of it.
 */
final class PictureTones
{
    public const EDGES = ['top', 'bottom', 'left', 'right'];

    /** What the words on a ground may differ by at least; a little above what is asked for, because part of them is drawn thinner. */
    private const READ = 5.5;

    private const IVORY = '#FFFDF7';

    private const DEEP = '#04231A';

    /** The picture is looked at this many points wide and high, and an edge is this many of them deep. */
    private const POINTS = 24;

    private const DEPTH = 4;

    /** The value of a colour field nobody has touched. */
    private const NOT_CHOSEN = '#ffffff';

    private const MOST_PIXELS = 16_000_000;

    private const REMEMBERED_AS = 'picture-tones:1:';

    private const ASKED_AGAIN_AFTER = 3600;

    public function __construct(private readonly ExperienceContrast $contrast)
    {
    }

    /**
     * The ground that goes on from one edge of a picture, and the ink that is read on it, as the two properties a style sheet takes them by. Empty where the picture has no tone.
     *
     * @param  string  $as  what stands after the names of the properties, where one place needs the tone of two edges
     */
    public function style(?string $address, string $edge, string $as = ''): string
    {
        $tone = $this->of($address)[$edge] ?? null;
        if ($tone === null) {
            return '';
        }
        $ink = $this->contrast->inkOn(ground: $tone);

        return "--lk-foot{$as}:" . $this->readUnder(ink: $ink, tone: $tone) . ";--lk-said{$as}:{$ink};";
    }

    /**
     * The same under words whose colour the merchant chose: the picture's own tone where his colour is read on it, and else what the theme lays under light or under dark words.
     */
    public function styleUnder(string $ink, ?string $address, string $edge): string
    {
        if (preg_match('/^#[0-9a-f]{6}$/i', $ink) !== 1) {
            $ink = ExperienceContrast::LIGHT_INK;
        }
        $tone = $this->of($address)[$edge] ?? null;
        // White is what the field holds until somebody chooses, so on a pale photograph it gives way to the ink that can be read there.
        if ($tone !== null && strtolower($ink) === self::NOT_CHOSEN) {
            $ink = $this->contrast->inkOn(ground: $tone);
        }
        $isDark = $this->contrast->inkOn(ground: $ink) === ExperienceContrast::LIGHT_INK;
        $isAlike = $tone !== null && ($this->contrast->inkOn(ground: $tone) === ExperienceContrast::DARK_INK) === $isDark;

        return ($isAlike ? '--lk-foot:' . $this->readUnder(ink: $ink, tone: $tone) . ';' : ($isDark ? '--lk-foot:#F6F0E4;' : '')) . "--lk-said:{$ink};";
    }

    private function readUnder(string $ink, string $tone): string
    {
        $towards = $this->contrast->inkOn(ground: $ink) === ExperienceContrast::LIGHT_INK ? self::IVORY : self::DEEP;
        for ($share = 0; $share < 100; $share += 5) {
            $ground = ExperienceStyles::mix(over: $tone, color: $towards, share: $share);
            if ($this->contrast->ratio($ink, $ground) >= self::READ) {
                return $ground;
            }
        }

        return $towards;
    }

    /**
     * The edge of the picture itself that lies under words at the start or at the end of a line, whichever way the page is read and whether or not the merchant has the picture
     * turned round with it.
     *
     * @param  array<string, mixed>  $section
     */
    public static function edgeUnder(string $place, array $section): string
    {
        $isReadFromTheRight = session('direction') === 'rtl';
        $isAtTheRight = ($place === 'end') !== $isReadFromTheRight;
        $isTurned = ($section['mirror'] ?? null) === ($isReadFromTheRight ? 'in_right_to_left' : 'in_left_to_right');

        return $isAtTheRight === $isTurned ? 'left' : 'right';
    }

    /** Whether the ground written by the methods above, or the green that stands where they wrote none, is one of the night. */
    public static function isNight(string $style): bool
    {
        return preg_match('/--lk-said[^:;]*:' . ExperienceContrast::DARK_INK . '/', $style) !== 1;
    }

    /** @return array<string, string> a colour for each edge, or nothing */
    public function of(?string $address): array
    {
        $file = $this->fileOf(address: (string) $address);
        if ($file === null) {
            return [];
        }
        $known = Cache::get(self::REMEMBERED_AS . sha1($file));
        if (is_array($known)) {
            return $known;
        }
        $tones = $this->read(file: $file);
        $tones === [] ? Cache::put(self::REMEMBERED_AS . sha1($file), $tones, self::ASKED_AGAIN_AFTER) : Cache::forever(self::REMEMBERED_AS . sha1($file), $tones);

        return $tones;
    }

    /** Only a picture that came with the theme or was stored by the shop, and only below the folder it belongs to. */
    private function fileOf(string $address): ?string
    {
        $path = rawurldecode((string) parse_url($address, PHP_URL_PATH));
        if (str_contains($path, '..') || preg_match('~\.(?:jpe?g|png|webp)$~i', $path) !== 1) {
            return null;
        }
        if (preg_match('~/assets/lavkoo/.+$~', $path, $said) === 1) {
            return public_path($said[0]);
        }

        return preg_match('~/storage/(?:app/public/)?(.+)$~', $path, $said) === 1 ? Storage::disk('public')->path($said[1]) : null;
    }

    /** @return array<string, string> */
    private function read(string $file): array
    {
        $copy = PictureSizes::copiesOf($file)[0] ?? $file;
        $file = is_file($copy) ? $copy : $file;
        $size = is_file($file) ? @getimagesize($file) : false;
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MOST_PIXELS) {
            return [];
        }
        $picture = @imagecreatefromstring((string) file_get_contents($file));
        if ($picture === false) {
            return [];
        }
        $small = imagecreatetruecolor(self::POINTS, self::POINTS);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 253, 247));
        imagecopyresampled($small, $picture, 0, 0, 0, 0, self::POINTS, self::POINTS, imagesx($picture), imagesy($picture));
        $last = self::POINTS - self::DEPTH;

        return [
            'top' => $this->average($small, 0, 0, self::POINTS, self::DEPTH), 'bottom' => $this->average($small, 0, $last, self::POINTS, self::DEPTH),
            'left' => $this->average($small, 0, 0, self::DEPTH, self::POINTS), 'right' => $this->average($small, $last, 0, self::DEPTH, self::POINTS),
        ];
    }

    private function average(GdImage $picture, int $left, int $top, int $width, int $height): string
    {
        $sum = [0, 0, 0];
        for ($x = $left; $x < $left + $width; $x++) {
            for ($y = $top; $y < $top + $height; $y++) {
                $point = imagecolorat($picture, $x, $y);
                $sum = [$sum[0] + ($point >> 16 & 255), $sum[1] + ($point >> 8 & 255), $sum[2] + ($point & 255)];
            }
        }

        return vsprintf('#%02X%02X%02X', array_map(static fn (int $colour): int => (int) round($colour / ($width * $height)), $sum));
    }
}
