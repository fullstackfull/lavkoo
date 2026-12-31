#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * How heavy the pages of the shop are, against what each of them may weigh.
 *
 *   php scripts/ci/page-weights.php              prints every page and answers 1 when one is over its limit
 *   php scripts/ci/page-weights.php --write      sets the limits anew at what stands now with a little room (ROOM); the difference is what a reviewer sees
 *   [--root=DIR] [--budgets=FILE]                another tree, or another list of limits
 *
 * It reads files and asks nobody: a page is its view, the layout it stands in and every part either of them may include, and its weight is every style
 * sheet and script those name, each once, as it lies on the disk. A part that is only there sometimes is counted, so a figure is the heaviest that page gets.
 * What this cannot see is time: that is measured with real visitors in Monitoring -> Web vitals.
 *
 * The home page of a ready-made theme is counted beside them: what its sections wear and do, and its pictures as a phone fetches them.
 */

/** How much a figure may grow before somebody has to say yes, in KB: enough for a repair, too little for another library. */
const ROOM = ['pages' => ['css' => 24, 'js' => 24], 'themes' => ['css' => 8, 'js' => 8, 'pictures' => 40]];

$options = getopt('', ['root:', 'budgets:', 'write']);
$root = rtrim((string) ($options['root'] ?? dirname(__DIR__, 2)), '/');
$file = (string) ($options['budgets'] ?? __DIR__ . '/page-budgets.json');
$budgets = json_decode((string) @file_get_contents($file), true);

/* A ready-made theme may name the shop it belongs to with a class of the application. The tool runs before anything is installed, so it finds that file itself. */
spl_autoload_register(static function (string $class) use ($root): void {
    $path = "{$root}/app/" . str_replace('\\', '/', substr($class, strlen('App\\'))) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($path)) {
        require $path;
    }
});

if (!is_array($budgets) || !is_array($budgets['pages'] ?? null) || $budgets['pages'] === []) {
    fwrite(STDERR, "page-weights: the list of limits cannot be read, so nothing was checked.\n");
    exit(2);
}

final class PageWeights
{
    private const VIEWS = ['resources/themes/default', 'resources/views'];

    /** @var array<string, string> */
    private array $named;

    public function __construct(private readonly string $root)
    {
        $names = "{$root}/resources/themes/default/file_names.php";
        $this->named = is_file($names) ? array_filter((array) require $names, is_string(...)) : [];
    }

    /** @return array{css: int, js: int, missing: list<string>} */
    public function of(string $view): array
    {
        $start = $this->viewFile($view);
        if ($start === null) {
            return ['css' => 0, 'js' => 0, 'missing' => [$view]];
        }

        $assets = $this->assetsFrom([$start]);
        $weight = ['css' => 0, 'js' => 0, 'missing' => []];
        foreach ($assets as $asset) {
            is_file("{$this->root}/{$asset}") ? $weight[pathinfo($asset, PATHINFO_EXTENSION)] += (int) filesize("{$this->root}/{$asset}") : $weight['missing'][] = $asset;
        }

        return $weight;
    }

    /** @return array{css: int, js: int, pictures: int, missing: list<string>} */
    public function ofTheme(string $starter): array
    {
        $folder = "{$this->root}/app/Services/Theme";
        require_once "{$folder}/Starters/StarterDefinitions.php";
        require_once "{$folder}/Components/ComponentLibrary.php";

        $parts = App\Services\Theme\Starters\StarterDefinitions::parts();
        $home = App\Services\Theme\Starters\StarterDefinitions::theme($starter)['home'];
        $sections = [];
        foreach ($home as $name => $section) {
            [$type, $settings, $cards] = (is_string($name) ? $parts[ltrim($name, '@')]['section'] : $section) + [1 => [], 2 => []];
            $sections[] = ['type' => $type, 'settings' => is_string($name) ? array_replace($settings, $section) : $settings, 'cards' => $cards];
        }

        $areas = ['sells' => ['home', true], 'offers' => ['offers', true], 'tells' => ['story', true], 'hands' => ['hands', true], 'says' => ['words', false]];
        $weight = ['css' => 0, 'js' => 0, 'pictures' => 0, 'missing' => []];
        foreach (array_keys(array_filter(App\Services\Theme\Components\ComponentLibrary::worn(sections: $sections))) as $worn) {
            [$area, $acts] = $areas[$worn];
            $weight['css'] += (int) @filesize("{$this->root}/public/assets/lavkoo/css/areas/{$area}.css");
            $weight['js'] += $acts ? (int) @filesize("{$this->root}/public/assets/lavkoo/js/areas/{$area}.js") : 0;
        }

        $pictures = [];
        array_walk_recursive($sections, static function (mixed $value, int|string $key) use (&$pictures): void {
            if (in_array($key, ['photo', 'picture'], true) && is_string($value)) {
                $pictures[$value] = true;
            }
        });
        foreach (array_keys($pictures) as $picture) {
            $heaviest = $this->pictureOnAPhone((string) $picture);
            $heaviest === null ? $weight['missing'][] = $picture : $weight['pictures'] += $heaviest;
        }

        return $weight;
    }

    private function pictureOnAPhone(string $name): ?int
    {
        foreach (["beauty/{$name}-phone-*.webp", "beauty/{$name}-*.webp", "*/{$name}.webp", "*/{$name}.svg", "*/{$name}-*.webp"] as $looksLike) {
            $files = array_filter(glob("{$this->root}/public/assets/lavkoo/{$looksLike}") ?: [], static fn (string $file): bool => !preg_match('/\.w\d+\.webp$/', $file));
            if ($files !== []) {
                return (int) max(array_map(filesize(...), $files));
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $files
     * @return list<string>
     */
    private function assetsFrom(array $files): array
    {
        $assets = [];
        $seen = [];
        while (($file = array_pop($files)) !== null) {
            if (isset($seen[$file])) {
                continue;
            }
            $seen[$file] = true;
            $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($file));

            preg_match_all('~<(?:link|script)\b[^>]*?(?:theme_asset|dynamicAsset)\(\s*(?:path:\s*)?["\']([^"\'{$]+\.(?:css|js))["\']~s', $source, $found);
            $assets += array_fill_keys($found[1], true);
            foreach (['lk' => 'lavkoo', 'k' => 'lavkoo-panels'] as $prefix => $folder) {
                preg_match_all('~<x-' . $prefix . '\.area\b([^>]*)>~', $source, $areas);
                foreach ($areas[1] as $area) {
                    if (preg_match('~(?<![:\w])name="([\w-]+)"~', $area, $name)) {
                        $assets["public/assets/{$folder}/css/areas/{$name[1]}.css"] = true;
                        if (preg_match('~\sscript\b~', $area)) {
                            $assets["public/assets/{$folder}/js/areas/{$name[1]}.js"] = true;
                        }
                    }
                }
            }
            array_push($files, ...$this->partsOf($source));
        }

        return array_keys($assets);
    }

    /** @return list<string> the files of what a view extends, includes and is built of */
    private function partsOf(string $source): array
    {
        $names = [];
        preg_match_all('/@(?:extends|include\w*|each)\s*(\((?:[^()]++|(?1))*\))/', $source, $asked);
        foreach ($asked[1] as $words) {
            preg_match_all('/VIEW_FILE_NAMES\[[\'"]([\w-]+)[\'"]\]/', $words, $keys);
            preg_match_all('/[\'"]([\w-]+(?:\.[\w-]+)+)[\'"]/', $words, $views);
            array_push($names, ...array_map(fn (string $key): string => $this->named[$key] ?? '', $keys[1]), ...$views[1]);
        }
        preg_match_all('/<x-((?:[\w-]+\.)*[\w-]+)/', $source, $components);
        array_push($names, ...array_map(static fn (string $name): string => "components.{$name}", $components[1]));

        return array_values(array_filter(array_map($this->viewFile(...), array_unique($names))));
    }

    private function viewFile(string $view): ?string
    {
        foreach ($view === '' ? [] : self::VIEWS as $folder) {
            $path = "{$this->root}/{$folder}/" . str_replace('.', '/', $view) . '.blade.php';
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}

$weights = new PageWeights($root);
$over = 0;
$unread = 0;
$line = static fn (string $name, string $kind, int $is, int $most): string => sprintf("%-8s %-30s %-9s %8.1f KB of %8.1f KB\n", $is > $most ? 'TOO MUCH' : 'fine', $name, $kind, $is / 1024, $most / 1024);

foreach (['pages' => ['css', 'js'], 'themes' => ['css', 'js', 'pictures']] as $group => $kinds) {
    foreach ($budgets[$group] ?? [] as $name => $limit) {
        $is = $group === 'pages' ? $weights->of((string) ($limit['view'] ?? '')) : $weights->ofTheme($name);
        foreach ($is['missing'] as $missing) {
            $unread++;
            fwrite(STDERR, "page-weights: {$name} names {$missing}, and there is no such file.\n");
        }
        foreach ($kinds as $kind) {
            if (isset($options['write'])) {
                $budgets[$group][$name][$kind] = ((int) ceil($is[$kind] / 1024) + ROOM[$group][$kind]) * 1024;
                continue;
            }
            $most = (int) ($limit[$kind] ?? 0);
            $over += $is[$kind] > $most ? 1 : 0;
            echo $line($name, $kind, $is[$kind], $most);
        }
    }
}

if (isset($options['write'])) {
    file_put_contents($file, json_encode($budgets, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    echo "The limits are written anew.\n";
}
if ($over > 0) {
    echo "\n{$over} figure(s) over the limit. Make the page lighter, or, where the weight is worth it, set the limits anew and say why:  php scripts/ci/page-weights.php --write\n";
}

exit($unread > 0 ? 2 : ($over > 0 ? 1 : 0));
