<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Services\Theme\Experience\ExperienceStyles;
use App\Services\Theme\Experience\GardenPalette;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A shop whose merchant chose no colour stands in the garden of the app; a colour that was chosen is drawn as chosen, and everything that is made of it is made of it. */
class TheGardenLightsTheShopTest extends TestCase
{
    /** Written on by what is written with, beyond the pairs the contract itself holds. */
    private const INKS = [
        ['second-ink', 'surface', ExperienceContrast::TEXT], ['sand-text', 'surface', ExperienceContrast::TEXT], ['sand-bright', 'surface', ExperienceContrast::TEXT],
        ['sand', 'surface', ExperienceContrast::GRAPHICS], ['good', 'surface', ExperienceContrast::GRAPHICS], ['back', 'surface', ExperienceContrast::GRAPHICS],
        ['before', 'surface', ExperienceContrast::GRAPHICS], ['rest', 'surface', ExperienceContrast::GRAPHICS],
        ['success', 'good-fill', ExperienceContrast::TEXT], ['error', 'back-fill', ExperienceContrast::TEXT], ['warning', 'warning-fill', ExperienceContrast::TEXT],
    ];

    /** @return array<string, array{string, string}> */
    public static function everyLookInBothLights(): array
    {
        $cases = [];
        foreach (array_keys(ExperiencePresets::all()) as $preset) {
            foreach ([GardenPalette::DAY, GardenPalette::NIGHT] as $light) {
                $cases["{$preset}, {$light}"] = [$preset, $light];
            }
        }

        return $cases;
    }

    #[DataProvider('everyLookInBothLights')]
    public function test_what_is_made_of_the_palette_can_be_read(string $preset, string $light): void
    {
        $garden = $this->garden(own: ['preset' => $preset], light: $light);
        $colours = $garden->lights() + $garden->worn();
        $contrast = new ExperienceContrast();
        $lost = [];

        foreach (self::INKS as [$ink, $ground, $least]) {
            $ratio = $contrast->ratio($colours[$ink], $colours[$ground]);
            if ($ratio < $least) {
                $lost[] = sprintf('%s on %s: %.2f', $ink, $ground, $ratio);
            }
        }
        foreach (['lamp' => 'lamp-ink', 'lamp-card' => 'lamp-card-ink'] as $lamp => $ink) {
            preg_match_all('/#[0-9A-F]{6}/', $colours[$lamp], $falls);
            $this->assertCount(3, $falls[0], $lamp);
            foreach ($falls[0] as $colour) {
                $this->assertGreaterThanOrEqual(ExperienceContrast::TEXT, $contrast->ratio($colours[$ink], $colour), "{$ink} on {$colour}");
            }
        }

        $this->assertSame([], $lost);
    }

    public function test_only_a_colour_nobody_chose_is_the_gardens(): void
    {
        $usual = $this->garden(own: [])->worn();
        $this->assertSame(['#E5EDE3', '#FBFDF9', '#053522'], [$usual['background'], $usual['surface'], $usual['primary']]);

        $chosen = $this->garden(own: ['light' => ['background' => '#FFEEDD']])->worn();
        $this->assertSame(['#FFEEDD', '#FBFDF9'], [$chosen['background'], $chosen['surface']]);
        $this->assertSame(array_keys(ExperienceContract::defaults()['light']), array_values(array_intersect(array_keys(ExperienceContract::defaults()['light']), array_keys($chosen))));
    }

    public function test_a_chosen_colour_is_carried_into_what_is_made_of_it(): void
    {
        $usual = $this->garden(own: [])->lights();
        $chosen = $this->garden(own: ['light' => ['primary' => '#7A1F3D', 'accent' => '#C04A78', 'background' => '#FFF4F7']])->lights();

        foreach (['ground' => '#FFF4F7', 'lamp' => '#7A1F3D', 'lamp-card' => '#C04A78', 'lamp-glow' => 'rgba(122,31,61,0.34)', 'light-below' => 'rgba(208,177,187,0.6)'] as $name => $colour) {
            $this->assertStringContainsString($colour, $chosen[$name], $name);
        }
        $this->assertSame([$usual['pane'], $usual['good']], [$chosen['pane'], $chosen['good']], 'what has nothing to do with the chosen colours stays');
        $this->assertSame(array_keys($usual), array_values(array_intersect(array_keys($usual), array_keys($chosen))));
    }

    /** The names of a department and of a day stand on the page itself as often as on a pane. */
    public function test_words_in_a_chosen_accent_are_read_on_the_page_and_on_a_pane(): void
    {
        $garden = $this->garden(own: ['light' => ['accent' => '#F2A65A', 'background' => '#F6F1FB', 'surface' => '#FFFFFF', 'text' => '#1E1030']]);
        $contrast = new ExperienceContrast();

        foreach (['background', 'surface'] as $ground) {
            foreach (['sand-text', 'sand-bright'] as $ink) {
                $this->assertGreaterThanOrEqual(ExperienceContrast::TEXT, $contrast->ratio($garden->lights()[$ink], $garden->worn()[$ground]), "{$ink} on {$ground}");
            }
        }
    }

    /** What stands in the evening of the shop is written in ivory and in its sand, whatever colours the merchant chose. */
    #[DataProvider('everyLookInBothLights')]
    public function test_the_evening_of_the_shop_is_made_of_its_day(string $preset): void
    {
        $contrast = new ExperienceContrast();
        foreach ([['preset' => $preset], ['light' => ['primary' => '#D9B8FF', 'accent' => '#4A1A2C']]] as $own) {
            $evening = $this->garden(own: $own)->evening();
            foreach (['evening-lit', 'evening-soft', 'evening', 'evening-ink', 'evening-deep'] as $ground) {
                $this->assertGreaterThanOrEqual(ExperienceContrast::TEXT, $contrast->ratio('#FFFDF7', $evening[$ground]), "ivory on {$ground}");
                $this->assertGreaterThanOrEqual(ExperienceContrast::TEXT, $contrast->ratio($evening['evening-sand'], $evening[$ground]), "sand on {$ground}");
            }
        }
        $this->assertSame('#0A3527', $this->garden(own: [])->evening()['evening'], 'the shop as it comes keeps its green');
    }

    /** The depth of the shadows is a setting of the look: none at nought, the garden's own as it comes, and deeper above it. */
    public function test_the_shade_is_as_deep_as_the_look_asks(): void
    {
        $shades = [];
        foreach ([0, ExperienceContract::defaults()['shape']['shadow'], 100] as $depth) {
            preg_match('/--lk-shade:([^;}]+)/', ExperienceStyles::css((new ExperienceResolver())->resolve(own: ['shape' => ['shadow' => $depth]])), $shade);
            $shades[] = $shade[1];
        }

        $this->assertSame(['rgba(18,70,48,0)', 'rgba(18,70,48,.42)', 'rgba(18,70,48,1)'], $shades);
    }

    /** What an offer is marked with is a colour of the look; as long as nobody chooses it, it is the light of the shop. */
    public function test_an_offer_is_marked_in_the_colour_the_look_gives_the_offers(): void
    {
        $asItComes = ExperienceStyles::css((new ExperienceResolver())->resolve(own: []));
        $chosen = ExperienceStyles::css((new ExperienceResolver())->resolve(own: ['light' => ['highlight' => '#A32638']]));

        $this->assertStringContainsString('--lk-offer:var(--lk-lamp)', $asItComes);
        $this->assertStringContainsString('--lk-offer:#A32638', $chosen);
        $this->assertMatchesRegularExpression('/--lk-offer-ink:#(FFFFFF|FFFDF7|F[0-9A-F]{5})/i', $chosen);
    }

    /** A page may turn from day to night, and a part of it may be night in both: whatever one light names, the other has to name as well. */
    public function test_every_light_names_the_same_things(): void
    {
        preg_match_all('/([^{}]+)\{([^{}]+)\}/', ExperienceStyles::css((new ExperienceResolver())->resolve(own: [])), $rules, PREG_SET_ORDER);
        $named = [];
        foreach ($rules as [, $selector, $body]) {
            if (str_contains($selector, 'data-lk-mode') || str_contains($selector, 'data-lk-scheme')) {
                preg_match_all('/(--[a-z0-9-]+):/', $body, $names);
                $named[$selector] = $names[1];
                sort($named[$selector]);
            }
        }

        $this->assertCount(5, $named);
        $this->assertCount(1, array_unique(array_map(serialize(...), $named)));
    }

    private function garden(array $own, string $light = GardenPalette::DAY): GardenPalette
    {
        return new GardenPalette((new ExperienceResolver())->resolve(own: $own)[$light], $light);
    }
}
