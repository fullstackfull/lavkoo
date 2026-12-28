<?php

namespace App\Services\Theme;

/**
 * The road of an order through the garden at night, measured: from the lit shop far away to the customer's door, with a lamp at each station.
 *
 * Everything is reckoned here once and drawn by components/lk/garden.blade.php, so the picture needs no script. It is drawn for a page read from right to left; the
 * sheet turns the drawing round for the others. `tall` is seen on a telephone and wherever the road is the page, `wide` lies across a page, `low` is the small one of a card.
 */
final class GardenRoad
{
    private const SHAPES = [
        'tall' => [
            'width' => 392, 'height' => 508, 'far' => [196, 66], 'near' => [176, 536], 'places' => [[256, 106], [152, 154], [250, 222], [166, 312], [212, 432]],
            'exits' => [[324, 160], [66, 228], [326, 284], [62, 392], [62, 400]], 'hills' => ['M0 94C70 60 128 58 196 78S328 90 392 64', 'M0 176C88 146 150 172 214 180S334 162 392 158', 'M0 286C70 264 160 290 230 288S340 268 392 264'],
            'moon' => [92, 50], 'lying' => false,
        ],
        'wide' => [
            'width' => 960, 'height' => 300, 'far' => [912, 86], 'near' => [-60, 330], 'places' => [[806, 122], [646, 144], [474, 184], [288, 208], [108, 268]],
            'exits' => [[706, 226], [540, 250], [440, 262], [330, 262], [290, 268]], 'hills' => ['M0 92C150 40 300 44 470 70S800 84 960 48', 'M0 150C200 112 380 140 540 138S820 116 960 104', 'M0 226C180 196 420 232 620 206S880 172 960 176'],
            'moon' => [180, 44], 'lying' => true,
        ],
        'low' => [
            'width' => 420, 'height' => 128, 'far' => [392, 58], 'near' => [-60, 140], 'places' => [[346, 64], [268, 70], [190, 85], [114, 92], [40, 114]],
            'exits' => [[306, 112], [228, 116], [152, 119], [70, 120], [10, 118]], 'hills' => ['M0 58C80 34 150 40 220 50S360 48 420 34', 'M0 92C90 74 190 92 280 78S380 66 420 68'],
            'moon' => null, 'lying' => true,
        ],
    ];

    private const STEPS = 24;

    /** What stands behind the middle of the road at a place: how far the order has come beyond its lamp. */
    private const BESIDE_THE_LAMP = .42;

    /** Where along the road an order that has arrived turns to the door. */
    private const TURNS_TO_THE_DOOR = 4.6;

    /** @var array<string, mixed> */
    private readonly array $shape;

    /** @var list<int> the places of the five that this order goes through */
    private readonly array $places;

    /** @var list<array{0: float, 1: float, 2: float}> the middle of the road with how far along it is, counted in places from the shop */
    private readonly array $middle;

    /**
     * @param  int  $stations  five for what is carried, three for what is read on a screen
     * @param  int  $reached  how many of them are behind the order
     * @param  bool  $left  whether it left the road after the last of them; one that came back had been at the door
     */
    public function __construct(string $shape, int $stations, private readonly int $reached, private readonly bool $left = false)
    {
        $this->shape = self::SHAPES[$shape];
        $this->places = $stations === 3 ? [0, 2, 4] : [0, 1, 2, 3, 4];
        $this->middle = $this->middleOfTheRoad();
    }

    /** @return array<string, mixed> */
    public function drawn(): array
    {
        $last = $this->reached > 0 ? $this->places[$this->reached - 1] : null;
        $lit = $last === 4 ? self::TURNS_TO_THE_DOOR : $this->litSoFar();
        $behind = array_values(array_filter($this->middle, static fn (array $point): bool => $point[2] <= $lit));
        $behind = $last === 4 ? [...$behind, ...$this->turnToTheDoor(from: end($behind))] : $behind;

        return [
            'width' => $this->shape['width'],
            'height' => $this->shape['height'],
            'moon' => $this->shape['moon'],
            'hills' => array_map(fn (string $line): string => $line . 'V' . $this->shape['height'] . 'H0Z', $this->shape['hills']),
            'road' => $this->strip($this->middle, 1),
            'behind' => count($behind) > 1 ? $this->strip($behind, .2) : null,
            'far' => $this->shape['far'],
            'lamps' => $this->lamps(isLeft: $this->left ? $last : null),
            'door' => $this->door(),
            'walker' => !$this->left && $behind !== [] && $this->reached > 0 && $last !== 4 ? array_slice(end($behind), 0, 2) : null,
            'stones' => $this->left && $last !== null ? $this->stones($last) : [],
            'end' => $this->left && $last !== null ? $this->shape['exits'][$last] : null,
        ];
    }

    /**
     * Where the words of each station stand, in hundredths of the drawing, from the side reading begins at and from above.
     *
     * @return list<array{at: float, down: float, side: string}>
     */
    public function words(): array
    {
        $words = [];
        foreach ($this->places as $number => $place) {
            [$x, $foot, $near] = $place === 4 ? [...$this->footOfTheDoor(), $this->nearness(4)] : $this->footOfTheLamp($place);
            $above = $place === 4 ? 84 * $this->doorScale() : 60 * $near;
            $words[$number] = [
                'at' => round(100 - $x / $this->shape['width'] * 100, 2),
                'down' => round(($foot - $above) / $this->shape['height'] * 100, 2),
                'side' => $this->shape['lying'] ? 'middle' : ($place % 2 === 0 ? 'start' : 'end'),
            ];
        }

        return $words;
    }

    /** @return array{at: float, down: float, side: string}|null where the words of an order stand that left the road, and on which side of its end there is room for them */
    public function wordsOfTheEnd(): ?array
    {
        if (!$this->left || $this->reached < 1) {
            return null;
        }
        $place = $this->places[$this->reached - 1];
        [$x, $y] = $this->shape['exits'][$place];

        return ['at' => round(100 - $x / $this->shape['width'] * 100, 2), 'down' => round($y / $this->shape['height'] * 100, 2), 'side' => $place < 2 ? 'after' : 'before'];
    }

    private function litSoFar(): float
    {
        return $this->reached > 0 ? $this->places[$this->reached - 1] + 1 + ($this->left ? 0 : self::BESIDE_THE_LAMP) : 0;
    }

    /**
     * The last steps, off the middle of the road and up to the sill.
     *
     * @param  array{0: float, 1: float, 2: float}  $from
     * @return list<array{0: float, 1: float, 2: float}>
     */
    private function turnToTheDoor(array $from): array
    {
        [$doorX, $doorY] = $this->footOfTheDoor();
        [$placeX, $placeY] = $this->shape['places'][4];
        $turn = $this->shape['lying'] ? [$doorX, $from[1] + ($placeY - $from[1]) * .5] : [$placeX, $placeY + 14];
        $steps = [];
        for ($step = 1; $step <= 12; $step++) {
            $part = $step / 12;
            $rest = 1 - $part;
            $steps[] = [
                $rest ** 2 * $from[0] + 2 * $rest * $part * $turn[0] + $part ** 2 * $doorX,
                $rest ** 2 * $from[1] + 2 * $rest * $part * $turn[1] + $part ** 2 * $doorY,
                $from[2] + $part * (5 - $from[2]),
            ];
        }

        return $steps;
    }

    /** @return list<array{0: float, 1: float, 2: float}> */
    private function middleOfTheRoad(): array
    {
        $all = [$this->shape['far'], ...$this->shape['places'], $this->shape['near']];
        $middle = [];
        for ($piece = 1; $piece < count($all); $piece++) {
            [$x, $y] = $all[$piece - 1];
            [$toX, $toY] = $all[$piece];
            // A path that comes towards one swings from side to side, one that lies across the page rises and falls.
            [$handle, $other] = $this->shape['lying']
                ? [[($x + $toX) / 2, $y], [($x + $toX) / 2, $toY]]
                : [[$x, ($y + $toY) / 2], [$toX, ($y + $toY) / 2]];
            for ($step = $piece === 1 ? 0 : 1; $step <= self::STEPS; $step++) {
                $part = $step / self::STEPS;
                $rest = 1 - $part;
                $between = static fn (int $axis): float => $rest ** 3 * [$x, $y][$axis] + 3 * $rest ** 2 * $part * $handle[$axis] + 3 * $rest * $part ** 2 * $other[$axis] + $part ** 3 * [$toX, $toY][$axis];
                $middle[] = [$between(0), $between(1), $piece - 1 + $part];
            }
        }

        return $middle;
    }

    /** Half the breadth of the road where it is that near. */
    private function breadth(float $x, float $y): float
    {
        $near = $this->shape['lying'] ? ($this->shape['far'][0] - $x) / ($this->shape['far'][0] - $this->shape['near'][0]) : ($y - 62) / 466;
        $most = $this->shape['lying'] ? $this->shape['height'] * .17 : 92;

        return ($this->shape['lying'] ? $this->shape['height'] * .017 : 5) + max(0, $near) ** 1.5 * $most;
    }

    private function nearness(int $place): float
    {
        [$x, $y] = $this->shape['places'][$place];
        if (!$this->shape['lying']) {
            return .42 + ($y - 62) / 466 * 1.05;
        }

        return ($this->shape['height'] / 300) ** .8 * (.72 + ($this->shape['far'][0] - $x) / ($this->shape['far'][0] - $this->shape['near'][0]) * .62);
    }

    /** @param list<array{0: float, 1: float, 2: float}> $points */
    private function strip(array $points, float $share): string
    {
        $one = [];
        $other = [];
        $last = count($points) - 1;
        // The strip that shines is a line on the ground, so where the road lies across the page it does not grow as broad as the road.
        foreach ($points as $at => [$x, $y]) {
            [$fromX, $fromY] = $points[max(0, $at - 1)];
            [$toX, $toY] = $points[min($last, $at + 1)];
            $length = hypot($toX - $fromX, $toY - $fromY) ?: 1;
            $half = $this->breadth($x, $y) * $share;
            $flat = $this->shape['lying'] ? 1 : .5;
            $aside = ($toY - $fromY) / $length * $half;
            $below = ($toX - $fromX) / $length * $half * $flat;
            $one[] = $this->point($x - $aside, $y + $below);
            array_unshift($other, $this->point($x + $aside, $y - $below));
        }

        return 'M' . implode('L', [...$one, ...$other]) . 'Z';
    }

    /** @return list<array{x: float, y: float, near: float, lit: bool}> */
    private function lamps(?int $isLeft): array
    {
        $lamps = [];
        foreach ($this->places as $number => $place) {
            // Where the order went off the road stands its end, and no lamp.
            if ($place === 4 || ($isLeft !== null && !$this->shape['lying'] && $place === $isLeft + 2)) {
                continue;
            }
            [$x, $y, $near] = $this->footOfTheLamp($place);
            $lamps[] = ['x' => $x, 'y' => $y, 'near' => $near, 'lit' => $number < $this->reached];
        }

        return $lamps;
    }

    /** @return array{0: float, 1: float, 2: float} */
    private function footOfTheLamp(int $place): array
    {
        [$x, $y] = $this->shape['places'][$place];
        $near = $this->nearness($place);
        if ($this->shape['lying']) {
            return [$x, round($y - $this->breadth($x, $y) - 3 * $near, 1), round($near, 3)];
        }

        return [round($x + ($place % 2 === 0 ? 1 : -1) * ($this->breadth($x, $y) + 12 * $near), 1), $y, round($near, 3)];
    }

    /** @return array{x: float, y: float, near: float, lit: bool} */
    private function door(): array
    {
        [$x, $y] = $this->footOfTheDoor();

        return ['x' => $x, 'y' => $y, 'near' => $this->doorScale(), 'lit' => $this->reached === count($this->places)];
    }

    private function doorScale(): float
    {
        return $this->shape['lying'] ? round(($this->shape['height'] / 300) ** .72 * 1.32, 3) : 1;
    }

    /** @return array{0: float, 1: float} */
    private function footOfTheDoor(): array
    {
        [$x, $y] = $this->shape['places'][4];

        return $this->shape['lying'] ? [$x, round($y - $this->breadth($x, $y) + 4, 1)] : [round($x + $this->breadth($x, $y) + 34, 1), $y + 6];
    }

    /** @return list<array{x: float, y: float, r: float}> the way off the road, in stones */
    private function stones(int $from): array
    {
        [$x, $y] = $this->shape['places'][$from];
        [$toX, $toY] = $this->shape['exits'][$from];
        $middleX = $x + ($toX - $x) * .35;
        $stones = [];
        for ($stone = 1; $stone < 8; $stone++) {
            $part = $stone / 8;
            $rest = 1 - $part;
            $stones[] = [
                'x' => round($x * $rest ** 2 + 2 * $rest * $part * $middleX + $toX * $part ** 2, 1),
                'y' => round($y * $rest ** 2 + 2 * $rest * $part * $toY + $toY * $part ** 2, 1),
                'r' => round(2 + 1.2 * $part, 2),
            ];
        }

        return $stones;
    }

    private function point(float $x, float $y): string
    {
        return round($x, 1) . ' ' . round($y, 1);
    }
}
