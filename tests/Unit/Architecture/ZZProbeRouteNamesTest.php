<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

final class ZZProbeRouteNamesTest extends TestCase
{
    public function test_probe(): void
    {
        $registered = [];

        foreach (app('router')->getRoutes() as $route) {
            if ($route->getName() !== null) {
                $registered[$route->getName()] = true;
            }
        }

        $missing = [];
        $seen = 0;

        foreach ($this->everyFile() as $file => $source) {
            $lines = explode("\n", $source);

            foreach ($lines as $number => $line) {
                if (preg_match_all('/(?<![:>$\w])route\(\s*[\'"]([a-zA-Z0-9_.\-]+)[\'"]\s*[,)]/', $line, $matches, PREG_SET_ORDER) === 0) {
                    continue;
                }

                foreach ($matches as $match) {
                    $seen++;

                    if (!isset($registered[$match[1]])) {
                        $missing[$match[1]][] = $file . ':' . ($number + 1) . '  ' . trim(substr($line, 0, 150));
                    }
                }
            }
        }

        ksort($missing);
        $report = "names seen: {$seen}, registered: " . count($registered) . ", missing: " . count($missing) . "\n\n";

        foreach ($missing as $name => $places) {
            $report .= "### {$name}\n" . implode("\n", array_slice(array_unique($places), 0, 4)) . "\n\n";
        }

        file_put_contents('/tmp/claude-0/s/246064219848/scratchpad/probe/names2.txt', $report);
        $this->assertTrue(true);
    }

    /** @return array<string, string> */
    private function everyFile(): array
    {
        $files = [];

        foreach (['app', 'Modules', 'resources/views', 'routes'] as $tree) {
            $directory = base_path($tree);

            if (!is_dir($directory)) {
                continue;
            }

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $entry) {
                if ($entry->isFile() && $entry->getExtension() === 'php') {
                    $files[str_replace(base_path() . '/', '', $entry->getPathname())] = file_get_contents($entry->getPathname());
                }
            }
        }

        ksort($files);

        return $files;
    }
}
