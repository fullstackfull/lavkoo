<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\Components\ComponentLibrary;
use Tests\TestCase;

/** DEF-PORT-230: five sections stood in the picker of the studio as an empty tile. Each has its picture there, or a drawing of its shape. */
class EverySectionIsDrawnInThePickerTest extends TestCase
{
    public function test_every_section_without_a_picture_has_a_drawing_of_its_shape(): void
    {
        $sheet = (string) file_get_contents(public_path('assets/lavkoo/css/builder.css'));
        $undrawn = [];

        foreach (ComponentLibrary::sections() + ComponentLibrary::blocks() as $type => $definition) {
            $shape = $definition['preview'] ?? 'block';
            if (!is_file(public_path("assets/lavkoo/components/{$type}.webp")) && !str_contains($sheet, ".tb-thumb[data-shape=\"{$shape}\"]::before")) {
                $undrawn[$type] = $shape;
            }
        }

        $this->assertSame([], $undrawn);
    }
}
