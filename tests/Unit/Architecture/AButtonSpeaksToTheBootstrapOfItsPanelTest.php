<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The admin panel loads Bootstrap 5, which hears `data-bs-toggle` alone. The vendor panel loads Bootstrap 4, which hears `data-toggle` alone.
 * A button written for the other one is drawn, is pressed and does nothing, without an error anywhere.
 */
class AButtonSpeaksToTheBootstrapOfItsPanelTest extends TestCase
{
    private const ADMIN = ['resources/views/admin-views', 'resources/views/layouts/admin', 'Modules/AI/resources/views/admin-views', 'Modules/Blog/resources/views/admin-views'];

    private const VENDOR = ['resources/views/vendor-views', 'resources/views/layouts/vendor', 'Modules/TaxModule/resources/views/6valley/vendor'];

    /** The pages that show developers the parts of the panel are wired to nothing. */
    private const SAMPLES = 'layouts/admin/component';

    public function test_a_button_of_the_admin_panel_is_written_for_bootstrap_5(): void
    {
        $this->assertSame([], $this->tagsWith(attribute: 'data-toggle', without: 'data-bs-toggle', folders: self::ADMIN));
    }

    public function test_a_button_of_the_vendor_panel_is_written_for_bootstrap_4(): void
    {
        $this->assertSame([], $this->tagsWith(attribute: 'data-bs-toggle', without: 'data-toggle', folders: self::VENDOR));
    }

    /** The admin panel's jQuery no longer raises "ready" as an event, so what waited for it that way never ran; `$(function () {})` does. */
    public function test_nothing_of_the_admin_panel_waits_for_an_event_that_never_comes(): void
    {
        $waiting = [];
        foreach ([...self::ADMIN, 'public/assets/new/back-end/js'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (preg_match('/\(document\)\.on\([\'"]ready[\'"]/', file_get_contents($file->getPathname()))) {
                    $waiting[] = $folder . '/' . $file->getFilename();
                }
            }
        }

        $this->assertSame([], $waiting);
    }

    /** @return list<string> the file and the tag */
    private function tagsWith(string $attribute, string $without, array $folders): array
    {
        $found = [];
        foreach ($folders as $folder) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/' . $folder, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (str_contains($file->getPathname(), self::SAMPLES)) {
                    continue;
                }
                $source = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($file->getPathname()));
                preg_match_all('/<[a-z][^<]*?\s' . $attribute . '="(?:[^<]*?)>/s', $source, $tags);
                foreach ($tags[0] as $tag) {
                    if (!preg_match('/\s' . $without . '="/', $tag)) {
                        $found[] = $folder . '/' . basename($file->getPathname()) . ': ' . substr(preg_replace('/\s+/', ' ', $tag), 0, 120);
                    }
                }
            }
        }

        return $found;
    }
}
