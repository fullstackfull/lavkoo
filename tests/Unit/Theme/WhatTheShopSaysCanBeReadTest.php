<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Services\Theme\Experience\ExperienceStyles;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ColoursOfTheLook;
use Tests\TestCase;

/** What the website writes is read in every ready look, by day, by night and in a section that stands on the colour of the brand. */
class WhatTheShopSaysCanBeReadTest extends TestCase
{
    private const TEXT = ColoursOfTheLook::TEXT;

    private const MARK = ColoursOfTheLook::MARK;

    /** @return array<string, array{string|null}> */
    public static function looks(): array
    {
        $looks = array_keys(ExperiencePresets::all());

        return ['the look as it comes' => [null]] + array_combine($looks, array_map(static fn (string $look): array => [$look], $looks));
    }

    #[DataProvider('looks')]
    public function test_words_and_signs_are_read_by_day_and_by_night(?string $look): void
    {
        $colours = $this->colours($look);
        foreach (['day', 'night'] as $light) {
            foreach ([
                'what was marked with the hand' => ['var(--lk-on-primary)', 'var(--lk-primary)', self::TEXT],
                'to leave, to take away' => ['var(--lk-error)', 'var(--lk-surface-alt)', self::TEXT],
                'in stock, answered, saved' => ['var(--lk-success)', 'var(--lk-surface-alt)', self::TEXT],
                'a hint in a field' => ['var(--lk-muted-text)', 'var(--lk-pane-over)', self::TEXT],
                'a button that sleeps' => ['var(--lk-muted-text)', 'var(--lk-fill) over var(--lk-surface)', self::TEXT],
                'the ring around what is chosen by key' => ['var(--lk-primary)', 'var(--lk-background)', self::MARK],
                'the ring on a pane' => ['var(--lk-primary)', 'var(--lk-surface)', self::MARK],
            ] as $what => [$ink, $ground, $least]) {
                $this->assertGreaterThanOrEqual($least, $colours->read($ink, $ground, $light), "{$what} by {$light}");
            }
            $this->assertGreaterThanOrEqual(self::MARK, $colours->read('var(--lk-second-ink)', 'var(--lk-ground)', $light, faded: .8), "the arrow of a menu by {$light}");
        }
    }

    /** Ground and ink turned round for the brand, and the words for what went well or wrong stayed as dark as on paper: 1.6 to 1 on the green. */
    #[DataProvider('looks')]
    public function test_a_section_on_the_colour_of_the_brand_says_what_went_well_and_what_went_wrong(?string $look): void
    {
        foreach ([[], ['light' => ['primary' => '#D9B8FF', 'on_primary' => '#2A1040']], ['light' => ['primary' => '#7A1F3D']]] as $own) {
            $colours = $this->colours($look, $own);
            foreach (['success', 'warning', 'error', 'muted-text', 'text'] as $ink) {
                foreach (['background', 'surface', 'surface-alt'] as $ground) {
                    $this->assertGreaterThanOrEqual(self::TEXT, $colours->read("var(--lk-{$ink})", "var(--lk-{$ground})", 'brand'), "{$ink} on {$ground}");
                }
            }
        }
    }

    /** A ring in the pale gold of the lamps is not seen on a light page (1.4 to 1), and neither are words that are faded. */
    public function test_no_sheet_draws_a_ring_in_pale_gold_or_fades_what_must_be_read(): void
    {
        foreach ([...glob(resource_path('assets/lavkoo/*.scss')), ...glob(resource_path('assets/lavkoo/areas/*.scss'))] as $file) {
            $sheet = (string) file_get_contents($file);
            $words = preg_replace(['/\.lk-icon \{ color: var\(--lk-good\)/', '/ button \{[^{}]*/'], '', $sheet);
            $this->assertSame(0, preg_match('/(?<![-\w])color: var\(--lk-(good|back)\)/', $words), basename($file) . ': the brighter tones are for signs, words are written in success and error');
            $this->assertSame(0, preg_match('/outline: [^;]*var\(--lk-highlight\)/', $sheet), basename($file));
        }
        $this->assertStringNotContainsString('::selection { background: var(--lk-sand)', (string) file_get_contents(resource_path('assets/lavkoo/_base.scss')));
        $this->assertSame(0, preg_match('/&:disabled[^{]*\{ opacity|\.is-off > \* \{ opacity/', (string) file_get_contents(resource_path('assets/lavkoo/_lk.scss'))), 'a button, a step and a page that sleep are quiet and not faded');
        $this->assertSame(0, preg_match('/\.lk-vows [^\n]*\.lk-icon \{[^}]*var\(--lk-accent\)/', (string) file_get_contents(resource_path('assets/lavkoo/areas/product.scss'))), 'the accent is a ground, a sign is not seen in it');
        $this->assertStringContainsString('.lk-icon { opacity: .8;', (string) file_get_contents(resource_path('assets/lavkoo/_shell.scss')));
        $this->assertStringNotContainsString('#5b46a8', (string) file_get_contents(resource_path('assets/lavkoo/builder.css')));
        $this->assertStringContainsString('focus-visible { outline: 3px solid var(--strong)', (string) file_get_contents(resource_path('views/partials/plain-page/look.blade.php')));
    }

    /** The page of a wallet and the towns of an address were painted by hand, in the colours of no shop. */
    public function test_parts_that_painted_themselves_wear_the_colours_of_the_shop(): void
    {
        foreach (['payment-methods/mtn-cash/payment', 'partials/address/_unified-address-script'] as $view) {
            $source = (string) file_get_contents(resource_path("views/{$view}.blade.php"));
            preg_match('~<style>(.*?)</style>~s', $source, $style);
            $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,6}\b/i', $style[1], $view);
        }
    }

    private function colours(?string $look, array $own = []): ColoursOfTheLook
    {
        return ColoursOfTheLook::ofTheSite(ExperienceStyles::css((new ExperienceResolver())->resolve(own: $own + ($look === null ? [] : ['preset' => $look]))));
    }
}
