<?php

namespace Tests\Feature\Theme;

use App\Services\Theme\StorefrontThemeRenderer;
use Mockery\MockInterface;
use Tests\TestCase;

/** The studio offers "visible" with a value of its own for a tablet and a phone, for the bar above the page as for every section. */
class AnAnnouncementIsHiddenOnTheScreenItWasHiddenOnTest extends TestCase
{
    public function test_a_bar_hidden_on_a_phone_is_hidden_there_and_shown_elsewhere(): void
    {
        $this->assertStringContainsString('@media (max-width:767.98px){.tb-announcement[data-tb-section="7"]{display:none;}}', $this->drawn(['visible_mobile' => false]));
        $this->assertStringContainsString('@media (max-width:991.98px){.tb-announcement[data-tb-section="7"]{display:none;}}', $this->drawn(['visible_tablet' => false]));
        $this->assertStringNotContainsString('<style>', $this->drawn([]));
    }

    /** @param array<string, bool> $own */
    private function drawn(array $own): string
    {
        $this->mock(StorefrontThemeRenderer::class, fn (MockInterface $renderer) => $renderer->shouldReceive('sectionsFor')->with('header')
            ->andReturn([['id' => 7, 'type' => 'announcement_bar', 'settings' => ['text' => 'Free words', 'background' => null, 'dismissible' => false, ...$own]]]));

        return view('theme-sections.header')->render();
    }
}
