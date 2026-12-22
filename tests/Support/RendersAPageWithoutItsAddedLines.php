<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;

/**
 * Renders a page from its view with some lines taken out of it, so a test can hold the page as it is and the page as it was before those
 * lines were added side by side, byte for byte.
 *
 * The lines come out of the view in the tree and the page is not compared with a stored copy: a page that changes anywhere else needs
 * nothing done here, and the day the lines are no longer where a test says they are, the test fails rather than compare a page with itself.
 */
trait RendersAPageWithoutItsAddedLines
{
    /**
     * @param string $view the view the lines were added to, by the name the application renders it under
     * @param string $addedLines a pattern that matches the lines once, from the start of the first to the end of the last
     * @param Closure(): string $page asks for the page and answers what came back
     */
    protected function pageWithoutTheAddedLines(string $view, string $addedLines, Closure $page): string
    {
        $finder = View::getFinder();
        $before = preg_replace(pattern: $addedLines, replacement: '', subject: File::get($finder->find($view)), count: $takenOut);
        $this->assertSame(1, $takenOut, "the added lines are in {$view} once");

        $directory = storage_path('framework/testing/views-before-' . getmypid());
        $file = $directory . '/' . str_replace('.', '/', $view) . '.blade.php';
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $before);
        $locations = $finder->getPaths();
        $finder->prependLocation($directory);
        $finder->flush();

        try {
            return $page();
        } finally {
            $finder->setPaths($locations);
            $finder->flush();
            File::delete(Blade::getCompiledPath($file));
            File::deleteDirectory($directory);
        }
    }
}
