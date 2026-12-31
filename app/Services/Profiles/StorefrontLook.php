<?php

namespace App\Services\Profiles;

use App\Models\Profile\PublicProfile;
use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Experience\ExperienceStyles;

/**
 * The look of the shop as the small shop of somebody wears it: other colours and lighter or stronger letters out of a closed list, nothing else. It is made for the page
 * that is being drawn and kept nowhere, so no page of the shop itself can wear it.
 */
class StorefrontLook
{
    /** The colour each is named after and the light one beside it. Every other colour is made of the two. */
    private const MADE_OF = [
        'rose' => ['#8E2F4F', '#EBC2CB'],
        'plum' => ['#5B2A6B', '#D9BFE4'],
        'sea' => ['#1F4E79', '#B9D4E8'],
        'clay' => ['#8A4123', '#EBC7AE'],
        'olive' => ['#4C5A22', '#D8DDAE'],
        'night' => ['#2B2F45', '#C9CCE2'],
    ];

    private const WEIGHTS = ['fine' => '500', 'strong' => '800'];

    private const WHITE = '#FFFFFF';

    private const BLACK = '#000000';

    private readonly ExperienceContrast $contrast;

    public function __construct(private readonly ProfileSettings $settings)
    {
        $this->contrast = new ExperienceContrast();
    }

    /**
     * @param array<string, mixed> $experience the look of the shop
     * @return array<string, mixed>
     */
    public function worn(array $experience, PublicProfile $of): array
    {
        $weight = self::WEIGHTS[$this->settings->get('look.letters', profile: $of)] ?? null;
        if ($weight !== null) {
            $experience['typography']['heading_weight'] = $weight;
        }
        $made = self::MADE_OF[$this->settings->get('look.colours', profile: $of)] ?? null;
        if ($made === null) {
            return $experience;
        }

        $dressed = array_replace($experience, ['light' => $this->day($made, $experience['light']) + $experience['light'], 'dark' => $this->night($made, $experience['dark']) + $experience['dark']]);
        $dressed['glass']['opacity'] = max($dressed['glass']['opacity'], ...array_values($this->contrast->glassIsTooClearIn($dressed)), ...[0]);

        // Where a word of the page would be hard to read, the shop's own colours stay.
        return $this->contrast->failures($dressed) === [] ? $dressed : $experience;
    }

    /**
     * @param array{0: string, 1: string} $made
     * @param array<string, string> $shop
     * @return array<string, string>
     */
    private function day(array $made, array $shop): array
    {
        [$main, $light] = $made;
        $grounds = [$this->mix(self::WHITE, $main, 8), $this->mix(self::WHITE, $main, 2), $this->mix(self::WHITE, $main, 14)];
        $text = $this->readable($main, on: $grounds, ink: self::BLACK, least: 10);

        return [
            'primary' => $this->readable($main, on: [...$grounds, self::WHITE], ink: self::BLACK, least: ExperienceContrast::TEXT), 'on_primary' => self::WHITE,
            'accent' => $light, 'on_accent' => $this->readable($main, on: [$light], ink: self::BLACK, least: ExperienceContrast::TEXT),
            'border' => $this->mix($grounds[0], $main, 16),
        ] + $this->alike($grounds, $text, $light, $shop);
    }

    /**
     * @param array{0: string, 1: string} $made
     * @param array<string, string> $shop
     * @return array<string, string>
     */
    private function night(array $made, array $shop): array
    {
        [$main, $light] = $made;
        $grounds = [$this->mix($main, self::BLACK, 80), $this->mix($main, self::BLACK, 68), $this->mix($main, self::BLACK, 52)];
        $text = $this->readable($light, on: $grounds, ink: self::WHITE, least: 11);

        return [
            'primary' => $this->readable($light, on: $grounds, ink: self::WHITE, least: 7), 'on_primary' => $grounds[0], 'accent' => $light, 'on_accent' => $grounds[0],
            'border' => $this->mix($grounds[1], $light, 16),
        ] + $this->alike($grounds, $text, $light, $shop);
    }

    /**
     * What day and night are made of alike.
     *
     * @param list<string> $grounds the page, what lies on it and what lies beside that
     * @param array<string, string> $shop
     * @return array<string, string>
     */
    private function alike(array $grounds, string $text, string $light, array $shop): array
    {
        $said = fn (string $colour): string => $this->readable($colour, on: $grounds, ink: $text, least: ExperienceContrast::TEXT);

        return [
            'background' => $grounds[0], 'surface' => $grounds[1], 'surface_alt' => $grounds[2], 'glass_tint' => $grounds[1], 'text' => $text, 'highlight' => $light,
            'muted_text' => $said($this->mix($text, $grounds[0], 36)), 'success' => $said($shop['success']), 'warning' => $said($shop['warning']), 'error' => $said($shop['error']),
        ];
    }

    /**
     * A colour brought towards the ink until it is read on everything it stands on.
     *
     * @param list<string> $on
     */
    private function readable(string $colour, array $on, string $ink, float $least): string
    {
        for ($share = 0; $share < 100; $share += 4) {
            $brought = $this->mix($colour, $ink, $share);
            if (min(array_map(fn (string $ground): float => $this->contrast->ratio($brought, $ground), $on)) >= $least) {
                return $brought;
            }
        }

        return $ink;
    }

    private function mix(string $over, string $color, int $share): string
    {
        return ExperienceStyles::mix(over: $over, color: $color, share: $share);
    }
}
