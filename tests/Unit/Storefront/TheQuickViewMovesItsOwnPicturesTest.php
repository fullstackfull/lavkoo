<?php

namespace Tests\Unit\Storefront;

use PHPUnit\Framework\TestCase;

/**
 * The page of a product has pictures of the same classes as the window that opens over it. Looked up in the whole page the sliders of both were
 * found, the script stopped, and the window of a similar product never opened: they are looked up inside the window.
 */
class TheQuickViewMovesItsOwnPicturesTest extends TestCase
{
    public function test_every_slider_and_colour_is_looked_up_inside_the_window(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__, 3) . '/resources/themes/default/web-views/partials/_quick-view-data.blade.php');
        $script = substr($view, (int) strpos($view, 'function initSliderWithZoom'));

        preg_match_all('/([\'"])((?:#quick-view )?\.(?:quickviewSlider\w*|swiper-quickview-button-\w+))\1/', $script, $lookedUp);

        $this->assertCount(6, $lookedUp[2]);
        $this->assertSame([], array_filter($lookedUp[2], static fn (string $selector): bool => !str_starts_with($selector, '#quick-view ')));
        $this->assertStringNotContainsString('$(document).on(', $script);
    }
}
