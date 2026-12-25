<?php

namespace Tests\Unit\Theme;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * How a shop's own page is arranged from the editor is one stylesheet that names parts of pages written elsewhere. A name no page carries arranges nothing, and the merchant
 * who chose it sees no change and no fault.
 */
class ThePageItselfIsArrangedByNamesThePagesCarryTest extends TestCase
{
    public function test_every_name_the_arrangement_uses_is_written_on_a_page(): void
    {
        $pages = '';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('resources/themes/default'), FilesystemIterator::SKIP_DOTS)) as $file) {
            $pages .= str_ends_with($file->getFilename(), '.blade.php') ? file_get_contents($file->getPathname()) : '';
        }

        $names = $this->namesOfTheArrangement();
        $this->assertGreaterThan(8, count($names));
        $this->assertSame([], array_values(array_filter($names, static fn (string $name): bool => preg_match('/(?<![\w-])' . preg_quote($name, '/') . '(?![\w-])/', $pages) !== 1)));
    }

    /** @return list<string> */
    private function namesOfTheArrangement(): array
    {
        $rules = (string) preg_replace('~//.*~', '', (string) file_get_contents(base_path('resources/assets/lavkoo/_screens.scss')));
        $selectors = implode("\n", preg_match_all('/[^{};]+(?=\{)/', $rules, $found) ? $found[0] : []);
        preg_match_all('/[.#]([a-zA-Z_][\w-]*)/', $selectors, $names);

        return array_values(array_unique(array_diff($names[1], ['lk', 'lk-page-core'])));
    }
}
