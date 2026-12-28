<?php

namespace Tests\Unit\Architecture;

use Illuminate\Support\Facades\Blade;
use ParseError;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** A directive that touches the word before it is left standing as text, and the page breaks only when somebody opens it: `@endunless@endif` closes one question and not two. */
class EveryTemplateOfThePanelsCompilesTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function rooms(): array
    {
        return ['the platform' => ['admin-views'], 'the shops' => ['vendor-views'], 'the frames' => ['layouts'], 'the parts' => ['components']];
    }

    #[DataProvider('rooms')]
    public function test_every_template_becomes_a_program(string $room): void
    {
        $broken = [];
        $templates = Finder::create()->files()->in(resource_path("views/{$room}"))->name('*.blade.php');
        foreach ($templates as $template) {
            try {
                token_get_all(Blade::compileString($template->getContents()), TOKEN_PARSE);
            } catch (ParseError $error) {
                $broken[$template->getRelativePathname()] = $error->getMessage();
            }
        }

        $this->assertGreaterThan(0, count($templates));
        $this->assertSame([], $broken);
    }
}
