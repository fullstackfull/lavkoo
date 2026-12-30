<?php

namespace Tests\Unit\Architecture;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A page that is shared says which card it is shown on, and the picture has a line of its own.
 *
 * Every page of the site wrote the address of its picture where the kind of the card belongs, so it was shown without a card.
 */
class ASharedPageNamesTheKindOfItsCardTest extends TestCase
{
    public function test_every_template_names_a_kind_of_card_and_not_a_picture(): void
    {
        $kinds = [];
        foreach (['resources', 'Modules'] as $folder) {
            foreach (File::allFiles(base_path($folder)) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')) {
                    preg_match_all('/"twitter:card" content="([^"]*)"/', $file->getContents(), $found);
                    $kinds = [...$kinds, ...$found[1]];
                }
            }
        }

        $this->assertNotEmpty($kinds);
        $this->assertSame([], array_values(array_diff($kinds, ['summary', 'summary_large_image'])));
    }
}
