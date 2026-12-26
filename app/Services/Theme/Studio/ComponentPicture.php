<?php

namespace App\Services\Theme\Studio;

use App\Services\Media\MediaSpecification;
use App\Services\Media\MediaSpecifications;
use App\Services\Theme\SectionRegistry;

/**
 * What picture fits a field of a component as it is set now: its columns, its height, its shape, the width of its section, and the screen the picture is for.
 *
 * A definition says how its pictures are laid out under `picture`, on the field, on the card or on the section, and the nearest one is followed:
 *
 *     'picture' => 'half'                                                     one of LAYOUTS
 *     'picture' => ['as' => 'half', 'ratio' => '4:5']                         with a shape of its own
 *     'picture' => ['size' => [1080, 1920], 'least' => [540, 960]]            a size that no setting changes
 *     'picture' => ['size' => [1920, 1080], 'phone' => [1080, 1920]]          and another one on a phone and in the app
 *     'picture' => ['as' => 'band', 'height' => 520, 'phone_height' => 400]   a height that no setting changes
 *     'picture' => [['when' => ['style' => ['side']], 'as' => 'half'], 'band'] the first one whose settings are chosen
 *
 * One that says nothing is read from the settings it has: columns make tiles, a height alone makes a band. So a new component is guided without a word here.
 */
final class ComponentPicture
{
    public const LAYOUTS = ['band', 'half', 'tile', 'card', 'mosaic'];

    public const DESKTOP = 'desktop';
    public const PHONE = 'mobile';
    public const APP = 'app';

    /** The page of a phone as a design is drawn on it, and the most a band takes of its height. */
    private const PHONE_WIDTH = 390;
    private const PHONE_BAND = 440;
    private const APP_BAND_SHAPE = 0.71;

    private const PAGE_WIDTHS = ['narrow' => 820, 'full' => 1440];
    private const CARD_WIDTHS = [self::DESKTOP => 380, self::PHONE => 300, self::APP => 300];

    /** Screens show more than one dot for a pixel of the design. */
    private const DENSITY = [self::DESKTOP => 1.6, self::PHONE => 2.77, self::APP => 2.77];
    private const LEAST_DENSITY = [self::DESKTOP => 1.0, self::PHONE => 1.5, self::APP => 1.5];
    private const WIDEST = [self::DESKTOP => 1920, self::PHONE => 1080, self::APP => 1080];
    private const NARROWEST = 480;

    private const RATIOS = ['wide' => 16 / 9, 'square' => 1.0, 'portrait' => 3 / 4, 'tall' => 3 / 4, 'landscape' => 4 / 3];
    /** The shapes the look gives its cards differ from those a banner names by the same word. */
    private const LOOK_RATIOS = ['square' => 1.0, 'portrait' => 4 / 5, 'tall' => 3 / 4, 'landscape' => 4 / 3];

    /** How many columns and rows a tile of the mosaic takes. */
    private const SPANS = ['wide' => [2, 1], 'tall' => [1, 2], 'large' => [2, 2], 'strip' => [4, 1]];

    public function __construct(private readonly SectionRegistry $registry, private readonly MediaSpecifications $specifications)
    {
    }

    /**
     * Every field of a form that takes a film, and every one that takes a picture, for each screen it may have a picture of its own for.
     *
     * @param  array<string, mixed>  $section  the settings of the section, saved or not
     * @param  array<string, mixed>|null  $block  those of the card being edited, when it is one
     * @param  array{container_width?: int, image_ratio?: string}  $look
     * @return array<string, MediaSpecification> by the name the field is stored under: `image`, `image_mobile`, `image_app`
     */
    public function ofForm(string $type, array $section, ?string $blockType = null, ?array $block = null, array $look = []): array
    {
        $schema = $blockType === null ? $this->registry->ownSchemaFor($type) : $this->registry->blockSchemaFor($blockType);
        $guides = [];

        foreach (array_filter($schema, static fn (array $field): bool => $field['type'] === 'image') as $key => $field) {
            foreach (empty($field['versions']) ? [self::DESKTOP] : [self::DESKTOP, self::PHONE, self::APP] as $screen) {
                $name = $screen === self::DESKTOP ? $key : "{$key}_{$screen}";
                $guides[$name] = $this->of(type: $type, section: $section, field: $key, screen: $screen, blockType: $blockType, block: $block, look: $look);
            }
        }

        return $guides + array_map(
            fn (array $field): MediaSpecification => $this->specifications->for($field['film'] ?? 'theme_film'),
            array_filter($schema, static fn (array $field): bool => $field['type'] === 'video'),
        );
    }

    public function of(string $type, array $section, string $field = 'image', string $screen = self::DESKTOP, ?string $blockType = null, ?array $block = null, array $look = []): MediaSpecification
    {
        $sectionDefinition = $this->registry->types()[$type] ?? [];
        $blockDefinition = $blockType === null ? [] : ($this->registry->blockTypes()[$blockType] ?? []);
        $schema = $this->registry->schemaFor($type);
        $said = ($blockType === null ? $schema : ($blockDefinition['schema'] ?? []))[$field]['picture'] ?? $blockDefinition['picture'] ?? $sectionDefinition['picture'] ?? null;
        $chosen = new ChosenSettings(schema: $schema, settings: $section);
        $rule = $this->ruleIn($said, $chosen) ?? $this->ruleRead($chosen);

        $specification = $this->specifications->for('theme_picture');
        $isWhole = ($rule['fit'] ?? $this->fitOf($chosen, $block)) === 'contain';
        $words = ['for' => "picture_of_this_part_{$screen}"];
        if ($rule === null) {
            return $specification->drawnAt(width: $specification->width, height: $specification->height, leastWidth: $specification->leastWidth, leastHeight: $specification->leastHeight, fit: $isWhole ? 'contain' : 'cover', for: $words['for']);
        }
        if (isset($rule['size'])) {
            [$width, $height] = $screen === self::DESKTOP ? $rule['size'] : ($rule['phone'] ?? $rule['size']);
            [$leastWidth, $leastHeight] = $rule['least'] ?? [intdiv($width, 2), intdiv($height, 2)];

            return $specification->drawnAt(width: $width, height: $height, leastWidth: $leastWidth, leastHeight: $leastHeight, fit: $isWhole ? 'contain' : 'cover', safe: $rule['safe'] ?? null, for: $words['for'], aim: $this->aimOf($width * $height));
        }

        $place = fn (string $on): array => $this->place(rule: $rule, on: $on, chosen: $chosen, block: $block ?? [], look: $look);
        [$drawnWidth, $drawnHeight, $isFree] = $place($screen);
        $width = (int) max(self::NARROWEST, min(self::WIDEST[$screen], ceil($drawnWidth * self::DENSITY[$screen] / 40) * 40));
        $height = max(2, (int) round($width * $drawnHeight / $drawnWidth / 2) * 2);
        $leastWidth = min($width, (int) round($drawnWidth * self::LEAST_DENSITY[$screen]));

        return $specification->drawnAt(
            width: $width,
            height: $height,
            leastWidth: $leastWidth,
            leastHeight: min($height, max(1, (int) round($leastWidth * $drawnHeight / $drawnWidth))),
            fit: $isWhole ? 'contain' : 'cover',
            safe: $isWhole || $isFree || $screen !== self::DESKTOP || !empty(($block ?? $section)["{$field}_" . self::PHONE]) ? null : $this->seenOnBoth($drawnWidth / $drawnHeight, $place(self::PHONE)),
            freeShape: $isFree,
            for: $words['for'],
            aim: $this->aimOf($width * $height),
        );
    }

    /** @return array<string, mixed>|null */
    private function ruleIn(mixed $said, ChosenSettings $chosen): ?array
    {
        $cases = is_array($said) && array_is_list($said) ? $said : [$said];

        foreach (array_filter($cases) as $case) {
            $rule = is_string($case) ? ['as' => $case] : $case;
            if ($chosen->fulfil($rule['when'] ?? [])) {
                return $rule;
            }
        }

        return null;
    }

    /** @return array{as: string}|null */
    private function ruleRead(ChosenSettings $chosen): ?array
    {
        return match (true) {
            $chosen->number('columns') !== null => ['as' => 'tile'],
            $chosen->number('height') !== null => ['as' => 'band'],
            $chosen->text('ratio') !== null => ['as' => 'card'],
            default => null,
        };
    }

    /** @return array{0: float, 1: float, 2: bool} the width and the height it is drawn at, and whether it keeps its own shape */
    private function place(array $rule, string $on, ChosenSettings $chosen, array $block, array $look): array
    {
        $page = $on === self::DESKTOP ? (self::PAGE_WIDTHS[$chosen->text('width') ?? ''] ?? (int) ($look['container_width'] ?? 1200)) : self::PHONE_WIDTH;
        $gap = $chosen->number('gap') ?? 20;
        $columns = $on === self::DESKTOP ? ($chosen->number('columns') ?? 3) : ($chosen->number('columns', $on) ?? 2);

        if ($rule['as'] === 'mosaic') {
            return $this->tileOfTheMosaic(on: $on, chosen: $chosen, span: $block['span'] ?? 'small', page: $page, gap: $gap);
        }

        $width = match ($rule['as']) {
            'half' => $on === self::DESKTOP ? $page / 2 : $page,
            'tile' => max(60, ($page - $gap * ($columns - 1)) / max(1, $columns)),
            'card' => self::CARD_WIDTHS[$on],
            default => $page,
        };
        $height = ($on === self::DESKTOP ? null : $rule['phone_height'] ?? null) ?? $rule['height'] ?? $chosen->number('height', $on === self::DESKTOP ? null : $on) ?? $chosen->number('height');
        $ratio = $rule['ratio'] ?? $chosen->text('ratio');
        if ($ratio === null && $height === null) {
            $ratio = self::LOOK_RATIOS[$chosen->text('image_ratio') ?? ''] ?? self::LOOK_RATIOS[$look['image_ratio'] ?? 'square'] ?? 1.0;
        }
        if ($ratio !== null) {
            $shape = $this->shapeOf($ratio);

            return [$width, $width / ($shape ?? 4 / 3), $shape === null];
        }

        return [$width, match (true) {
            $rule['as'] !== 'band' || $on === self::DESKTOP => (float) $height,
            $on === self::PHONE => (float) min(self::PHONE_BAND, $height),
            default => max(90.0, min($height, $width * self::APP_BAND_SHAPE)),
        }, false];
    }

    /** @return array{0: float, 1: float, 2: bool} */
    private function tileOfTheMosaic(string $on, ChosenSettings $chosen, string $span, int $page, int $gap): array
    {
        $height = $chosen->number('height', $on === self::DESKTOP ? null : $on) ?? $chosen->number('height') ?? 240;
        [$across, $down] = self::SPANS[$span] ?? [1, 1];
        if ($chosen->text('display') === 'swipe') {
            return [$height * $across / $down, $height, false];
        }
        $isLocked = $chosen->isOn('layout_lock');
        $columns = $on === self::DESKTOP || $isLocked ? 4 : 2;
        $across = min($across, $columns);
        $cell = ($page - $gap * ($columns - 1)) / $columns;
        if ($isLocked && $on !== self::DESKTOP) {
            $height *= $cell / ((1140 - 3 * $gap) / 4);
        }

        return [$cell * $across + $gap * ($across - 1), $height * $down + $gap * ($down - 1), false];
    }

    /** null for a picture that keeps the shape it came in */
    private function shapeOf(int|float|string $ratio): ?float
    {
        if (is_numeric($ratio)) {
            return max(0.1, (float) $ratio);
        }
        if (preg_match('~^(\d+(?:\.\d+)?)\s*[:/x]\s*(\d+(?:\.\d+)?)$~', $ratio, $sides) === 1 && $sides[1] > 0 && $sides[2] > 0) {
            return $sides[1] / $sides[2];
        }

        return self::RATIOS[$ratio] ?? null;
    }

    private function fitOf(ChosenSettings $chosen, ?array $block): string
    {
        $own = $block['image_fit'] ?? 'section';

        return $own === 'section' || $own === null || $own === '' ? ($chosen->text('image_fit') ?? 'cover') : $own;
    }

    /**
     * The middle part that neither screen cuts away, while one picture serves both.
     *
     * @param  array{0: float, 1: float, 2: bool}  $phone
     * @return array{0: int, 1: int}|null
     */
    private function seenOnBoth(float $shape, array $phone): ?array
    {
        $other = $phone[0] / $phone[1];
        $seen = [(int) floor(min(1, $other / $shape) * 100), (int) floor(min(1, $shape / $other) * 100)];

        return min($seen) >= 95 ? null : [max(10, $seen[0]), max(10, $seen[1])];
    }

    /** The kilobytes a WebP of so many pixels needs to look good. */
    private function aimOf(int $pixels): int
    {
        return (int) max(40, min(400, ceil($pixels * 0.16 / 1024 / 10) * 10));
    }
}
