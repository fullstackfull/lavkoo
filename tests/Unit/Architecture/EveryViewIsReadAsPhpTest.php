<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use Illuminate\Support\Facades\Blade;
use ParseError;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Every Blade file of the project compiled and read as PHP. Blade takes a directive that touches a word for text ("@endunless@endif" leaves the second one standing), and
 * such a page answers with a server error only when somebody opens it, which may be long after the change that broke it.
 */
class EveryViewIsReadAsPhpTest extends TestCase
{
    private const FOLDERS = ['resources/views', 'resources/themes', 'Modules', 'app/Packages'];

    public function test_every_view_of_the_project_is_read_as_php(): void
    {
        $read = 0;
        $broken = [];
        foreach (self::FOLDERS as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($folder), FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!str_ends_with($file->getPathname(), '.blade.php')) {
                    continue;
                }
                $read++;
                $fault = $this->faultIn(view: (string) file_get_contents($file->getPathname()));
                if ($fault !== null) {
                    $broken[] = substr($file->getPathname(), strlen(base_path()) + 1) . ': ' . $fault;
                }
            }
        }

        $this->assertGreaterThan(1500, $read, 'the folders of the views were found');
        $this->assertSame([], $broken, 'these views are no PHP once Blade has compiled them; a directive needs a space, a line or a sign before it');
    }

    public function test_a_directive_that_touches_a_word_is_found(): void
    {
        $this->assertNull($this->faultIn(view: '@if (true) @unless (false) yes @endunless @endif'));
        $this->assertNotNull($this->faultIn(view: '@if (true) @unless (false) yes @endunless@endif'));
    }

    private function faultIn(string $view): ?string
    {
        try {
            token_get_all(Blade::compileString($view), TOKEN_PARSE);
        } catch (ParseError $fault) {
            return $fault->getMessage() . ' (line ' . $fault->getLine() . ' of the compiled view)';
        }

        return null;
    }
}
