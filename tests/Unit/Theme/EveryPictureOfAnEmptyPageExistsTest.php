<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\Scenes;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** A drawn picture that does not exist stops the page, and the pages of an empty list are the ones nobody opens in a full shop. */
class EveryPictureOfAnEmptyPageExistsTest extends TestCase
{
    public function test_every_picture_a_view_names_is_one_of_the_house(): void
    {
        $asked = [];
        foreach (File::allFiles(directory: resource_path()) as $file) {
            if (!str_ends_with(haystack: $file->getFilename(), needle: '.blade.php')) {
                continue;
            }
            preg_match_all('~<x-(?:k|lk)\.(?:empty|scene)\b[^>]*?\s(?:scene|name)="([a-z0-9_-]+)"~', $file->getContents(), $names);
            foreach ($names[1] as $name) {
                $asked[$name][] = $file->getRelativePathname();
            }
        }

        $this->assertGreaterThan(10, count($asked));
        $this->assertSame([], array_diff_key($asked, array_flip(Scenes::names())));
    }
}
