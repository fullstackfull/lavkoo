<?php

namespace App\Services\Theme\Studio;

use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Experience\ExperienceStyles;
use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The colour a photograph has along each of its edges, so the ground its words stand on goes on in the same colour and no shade has to lie over the picture, and where in it
 * the things stand, so no frame cuts them off and no words cover them.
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

    /** To find the things the picture is looked at a little closer, and what differs from its neighbours by less than this is light on a wall and no thing. */
    private const CLOSER = 48;

    private const LIGHT = 40;

    /** Fewer points than these that differ, and the picture is a cloth or a wall. */
    private const LEAST = 5000;

    /** The one point in this many at either end that is left out: a petal beside the bottle does not move it. */
    private const STRAY = .04;

    private const REMEMBERED_AS = 'picture-tones:4:';

    private const ASKED_AGAIN_AFTER = 3600;

    /** @var array<string, array<string, mixed>> what was read since the page began, so a picture that stands on it twice is asked for once */
    private static array $read = [];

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
    public function styleUnder(string $ink, ?string $address, string $edge, string $as = ''): string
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

        return ($isAlike ? "--lk-foot{$as}:" . $this->readUnder(ink: $ink, tone: $tone) . ';' : ($isDark ? "--lk-foot{$as}:#F6F0E4;" : '')) . "--lk-said{$as}:{$ink};";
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
        return array_intersect_key($this->recordOf(address: $address), array_flip(self::EDGES));
    }

    /**
     * The part of the picture its things take, in hundredths of its width and height. Nothing for a cloth, a wall, or a picture that is not here.
     *
     * @return array{left: int, top: int, right: int, bottom: int}|null
     */
    public function things(?string $address): ?array
    {
        return $this->recordOf(address: $address)['things'] ?? null;
    }

    /**
     * Where a frame of another shape holds the picture so that its things stay whole, as the two properties a style sheet takes it by. A point the merchant chose is written on the
     * picture itself and goes before it.
     */
    public function focus(?string $address, string $as = ''): string
    {
        $things = $this->things(address: $address);

        return $things === null ? '' : sprintf('--lk-at-x%1$s:%2$d%%;--lk-at-y%1$s:%3$d%%;', $as, $this->held($things['left'], $things['right']), $this->held($things['top'], $things['bottom']));
    }

    /**
     * Whether words at the start or the end of the line would lie on the things of the picture.
     *
     * @param  array<string, mixed>  $section
     */
    public function wouldLieUnder(string $place, ?string $address, array $section): bool
    {
        $things = $this->things(address: $address);

        return $things !== null && (self::edgeUnder(place: $place, section: $section) === 'left' ? $things['left'] < 38 : $things['right'] > 62);
    }

    /**
     * The side a wide photograph leaves free: where it stands on the page, the edge of the picture itself that lies there, and how much of its width it takes in hundredths.
     * Nothing where its things stand in the middle.
     *
     * @param  array<string, mixed>  $section
     * @return array{side: string, edge: string, share: int}|null
     */
    public function freeSideOf(?string $address, array $section): ?array
    {
        $things = $this->things(address: $address);
        $edge = match (true) {
            $things === null => null,
            $things['right'] <= 62 => 'right',
            $things['left'] >= 38 => 'left',
            default => null,
        };
        $isTurned = ExperienceStyles::turned(section: $section) === (session('direction') === 'rtl' ? 'lk-turned-rtl' : 'lk-turned-ltr');

        return $edge === null ? null : ['side' => $isTurned ? ($edge === 'right' ? 'left' : 'right') : $edge, 'edge' => $edge, 'share' => min(52, $edge === 'right' ? 100 - $things['right'] : $things['left'])];
    }

    /** A frame that shows half of the picture has its things in the middle; one that shows more of it is only the better off. */
    private function held(int $from, int $to): int
    {
        return max(0, min(100, $from + $to - 50));
    }

    /** @return array<string, mixed> */
    private function recordOf(?string $address): array
    {
        $file = $this->fileOf(address: (string) $address);
        if ($file === null) {
            return [];
        }
        $key = self::REMEMBERED_AS . sha1($file);
        $known = self::$read[$key] ?? Cache::get($key);
        if (!is_array($known)) {
            $known = $this->read(file: $file);
            $known === [] ? Cache::put($key, $known, self::ASKED_AGAIN_AFTER) : Cache::forever($key, $known);
        }

        return self::$read[$key] = $known;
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

    /** @return array<string, mixed> */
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
        $small = $this->squareOf(picture: $picture, points: self::POINTS);
        $last = self::POINTS - self::DEPTH;

        return [
            'top' => $this->middle($small, 0, 0, self::POINTS, self::DEPTH), 'bottom' => $this->middle($small, 0, $last, self::POINTS, self::DEPTH),
            'left' => $this->middle($small, 0, 0, self::DEPTH, self::POINTS), 'right' => $this->middle($small, $last, 0, self::DEPTH, self::POINTS),
            'things' => $this->thingsIn(small: $this->squareOf(picture: $picture, points: self::CLOSER)),
        ];
    }

    private function squareOf(GdImage $picture, int $points): GdImage
    {
        $small = imagecreatetruecolor($points, $points);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 253, 247));
        imagecopyresampled($small, $picture, 0, 0, 0, 0, $points, $points, imagesx($picture), imagesy($picture));

        return $small;
    }

    /** @return array{left: int, top: int, right: int, bottom: int}|null */
    private function thingsIn(GdImage $small): ?array
    {
        $columns = $rows = array_fill(0, self::CLOSER, 0);
        for ($x = 1; $x < self::CLOSER - 1; $x++) {
            for ($y = 1; $y < self::CLOSER - 1; $y++) {
                $differs = max(0, $this->apart($small, $x - 1, $y, $x + 1, $y) + $this->apart($small, $x, $y - 1, $x, $y + 1) - self::LIGHT);
                $columns[$x] += $differs;
                $rows[$y] += $differs;
            }
        }
        if (array_sum($columns) < self::LEAST) {
            return null;
        }

        return ['left' => $this->reached($columns, self::STRAY), 'top' => $this->reached($rows, self::STRAY), 'right' => $this->reached($columns, 1 - self::STRAY), 'bottom' => $this->reached($rows, 1 - self::STRAY)];
    }

    private function apart(GdImage $picture, int $x, int $y, int $toX, int $toY): int
    {
        [$one, $other] = [imagecolorat($picture, $x, $y), imagecolorat($picture, $toX, $toY)];

        return abs(($one >> 16 & 255) - ($other >> 16 & 255)) + abs(($one >> 8 & 255) - ($other >> 8 & 255)) + abs(($one & 255) - ($other & 255));
    }

    /** @param  array<int, int>  $line */
    private function reached(array $line, float $share): int
    {
        $goal = array_sum($line) * $share;
        $sum = 0;
        foreach ($line as $at => $amount) {
            $sum += $amount;
            if ($sum >= $goal) {
                return (int) round(100 * ($at + .5) / count($line));
            }
        }

        return 100;
    }

    /** The colour in the middle of all those along the edge, so a leaf that reaches it does not tint the ground. */
    private function middle(GdImage $picture, int $left, int $top, int $width, int $height): string
    {
        $seen = [[], [], []];
        for ($x = $left; $x < $left + $width; $x++) {
            for ($y = $top; $y < $top + $height; $y++) {
                $point = imagecolorat($picture, $x, $y);
                $seen[0][] = $point >> 16 & 255;
                $seen[1][] = $point >> 8 & 255;
                $seen[2][] = $point & 255;
            }
        }

        return vsprintf('#%02X%02X%02X', array_map(static function (array $line): int {
            sort($line);

            return $line[intdiv(count($line), 2)];
        }, $seen));
    }
}
