<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Two faults the crawl of both panels found: a library of the platform that a page read from another host, and a button that cleared no filter. */
class AScreenAsksNoStrangerForWhatItHasItselfTest extends TestCase
{
    /** The hosts that own the script they serve: maps, analytics, the payment forms and the share buttons. */
    private const OWNERS = ['maps.googleapis.com', 'www.googletagmanager.com', 'sdk.mercadopago.com', 'checkout.razorpay.com', 'js.stripe.com', 'platform-api.sharethis.com'];

    /**
     * A seller could not choose the dates of his papers on the registration page wherever cdn.jsdelivr.net did not answer: the calendar stood on a
     * copy of moment.js read from there, while the platform serves its own.
     */
    public function test_a_page_reads_no_library_from_another_host(): void
    {
        $asked = [];
        foreach (Finder::create()->files()->name('*.blade.php')->in([resource_path('views'), resource_path('themes'), base_path('Modules')]) as $view) {
            preg_match_all('#<script[^>]*src="https?://([^/"]+)#', $view->getContents(), $hosts);
            array_push($asked, ...array_diff($hosts[1], self::OWNERS));
        }

        $this->assertSame([], $asked);
        $this->assertFileExists(public_path('assets/front-end/js/moment.min.js'));
    }

    /** The panels wrote themselves in a font of Google's although they carry the same font, so Google learnt of every page a seller opened. */
    public function test_a_page_of_the_panels_reads_no_font_and_no_style_from_another_host(): void
    {
        $asked = [];
        $panels = array_map(resource_path(...), ['views/layouts', 'views/admin-views', 'views/vendor-views', 'views/seller-views', 'views/components']);
        foreach (Finder::create()->files()->name('*.blade.php')->in($panels) as $view) {
            preg_match_all('#<link[^>]*href="https?://[^"]+|@import url\(["\']?https?://[^)]+#', $view->getContents(), $links);
            array_push($asked, ...$links[0]);
        }

        $this->assertSame([], $asked);
        $this->assertFileExists(public_path('assets/backend/libs/fonts/inter/inter.css'));
    }

    #[DataProvider('panels')]
    public function test_the_restock_requests_are_shown_without_a_filter_again(string $panel): void
    {
        $filter = (string) file_get_contents(resource_path("views/$panel/product/partials/offcanvas/_restock-list-filter-offcanvas.blade.php"));

        $this->assertMatchesRegularExpression('/<a class="btn btn-secondary w-100"\s+href="\{\{ url\(\)->current\(\) \}\}">\s*\{\{ translate\(\'Clear_Filter\'\) \}\}/', $filter);
    }

    /** @return array<string, array{0: string}> */
    public static function panels(): array
    {
        return ['admin' => ['admin-views'], 'vendor' => ['vendor-views']];
    }
}
