<?php

namespace Tests\Support;

/**
 * What a person can do on the pages of the panels and the shop, read from the Blade files alone.
 *
 * A redesign moves controls about; it may not lose one. So every template is reduced to the things a
 * function hangs on -- the routes it names, the forms it sends, the fields it holds, the windows it
 * opens, the hooks its script holds on to, and the permission, the setting or the state that shows it -- and
 * {@see lost()} compares two readings.
 *
 * The comparison is made per page and not per file: a page is a template nobody includes, together with
 * everything it includes, so a button that moves from the page into a partial of the same page, or
 * from one partial to the next, is not a loss. The layout is a page of its own, or a control lost from a
 * page would hide behind the one of the menu.
 *
 * It reads sets and does not count: a page that links to the same place twice and then once has lost
 * nothing. What it cannot see is a control drawn by a script or by a PHP string.
 */
final class PageInventory
{
    /** The folders of templates a person sees a page of, and what each is called in the matrix. */
    public const AREAS = [
        'resources/views/admin-views' => 'admin',
        'resources/views/vendor-views' => 'vendor',
        'resources/views/seller-views' => 'seller',
        'resources/views/layouts' => 'layout',
        'resources/views/components' => 'component',
        'resources/views/partials' => 'partial',
        'resources/views/system-partials' => 'partial',
        'resources/views/file-exports' => 'export',
        'resources/views/theme-sections' => 'shop',
        'resources/views/web-views' => 'shop',
        'resources/themes/default' => 'shop',
        'Modules/AI/resources/views' => 'module',
        'Modules/Blog/resources/views' => 'module',
        'Modules/TaxModule/resources/views' => 'module',
    ];

    /** Scripts of the application itself, whose selectors make an id or a class more than decoration. */
    private const SCRIPTS = [
        'public/assets/back-end/js', 'public/assets/backend', 'public/assets/kohl/js', 'public/assets/new/back-end/js',
        'public/assets/lavkoo/js', 'public/assets/lavkoo-panels/js', 'resources/themes/default/public/assets', 'resources/themes/default/public/js',
    ];

    private const BLADE_ECHO = '\{\{.*?\}\}|\{!!.*?!!\}';

    /** Names that are looked up in a script and are still the frame of a page and not a function of it. */
    private const FRAME_CLASSES = '/^(?:fi|fi-.+|v2-.+|k|k-.+|fa|fa-.+|tio-.+|js|col-.+|mb-.+|mt-.+|fs-.+|p[xytbse]?-.+|title-color|form-.+|table-.+|text-.+|bg-.+)$/';

    /** What makes a condition a matter of function: a right, a state, a setting or an add-on, and not the last row of a loop. */
    private const CONDITION_OF_A_FUNCTION = '/permission|status|publish|config|setting|module|role|auth|enable|allow|active|payment|refund|type/i';

    /** @param list<string> $folders */
    private function __construct(private readonly string $root, private readonly array $folders)
    {
    }

    /**
     * @param list<string>|null $folders the folders of templates to read; without them, those of AREAS
     * @return array<string, array{in: list<string>, has: list<string>}> per template, what it includes and what it holds
     */
    public static function of(string $root, ?array $folders = null): array
    {
        return (new self(rtrim($root, '/'), $folders ?? array_keys(self::AREAS)))->read();
    }

    /**
     * What stood on a page of $before and stands on it no longer.
     *
     * @param array<string, array{in: list<string>, has: list<string>}> $before
     * @param array<string, array{in: list<string>, has: list<string>}> $now
     * @return list<string> "page :: what is gone", sorted
     */
    public static function lost(array $before, array $now): array
    {
        $lost = [];
        foreach (self::pages($before) as $page) {
            if (!isset($now[$page])) {
                $lost[] = $page . ' :: the whole page';
                continue;
            }

            foreach (array_diff(self::holds($before, $page), self::holds($now, $page)) as $gone) {
                $lost[] = $page . ' :: ' . $gone;
            }
        }
        sort($lost);

        return $lost;
    }

    /**
     * The templates no other template includes: those a controller, or an answer to a script, draws.
     *
     * @param array<string, array{in: list<string>, has: list<string>}> $inventory
     * @return list<string>
     */
    public static function pages(array $inventory): array
    {
        $included = array_flip(array_merge([], ...array_values(array_column($inventory, 'in'))));

        return array_values(array_filter(array_keys($inventory), static fn (string $file): bool => !isset($included[$file])));
    }

    /**
     * Everything a page holds, its own and that of whatever it includes.
     *
     * @param array<string, array{in: list<string>, has: list<string>}> $inventory
     * @return list<string>
     */
    public static function holds(array $inventory, string $page): array
    {
        $seen = [];
        $open = [$page];
        $holds = [];
        while (($file = array_pop($open)) !== null) {
            if (isset($seen[$file]) || !isset($inventory[$file])) {
                continue;
            }
            $seen[$file] = true;
            $holds += array_flip($inventory[$file]['has']);
            array_push($open, ...$inventory[$file]['in']);
        }
        $holds = array_map('strval', array_keys($holds));
        sort($holds);

        return $holds;
    }

    /**
     * Whether a page draws this file, in itself or through whatever it includes.
     *
     * @param array<string, array{in: list<string>, has: list<string>}> $inventory
     */
    public static function draws(array $inventory, string $page, string $file): bool
    {
        $seen = [];
        $open = [$page];
        while (($next = array_pop($open)) !== null) {
            if ($next === $file) {
                return true;
            }
            if (!isset($seen[$next])) {
                $seen[$next] = true;
                array_push($open, ...($inventory[$next]['in'] ?? []));
            }
        }

        return false;
    }

    /** @return array<string, array{in: list<string>, has: list<string>}> */
    private function read(): array
    {
        $texts = [];
        foreach ($this->folders as $area) {
            foreach ($this->files($area, '.blade.php') as $file) {
                $texts[$file] = $this->withoutComments((string) file_get_contents($this->root . '/' . $file));
            }
        }
        ksort($texts);

        [$ids, $classes, $data] = $this->hooksOfTheScripts($texts);

        $inventory = [];
        foreach ($texts as $file => $text) {
            $inventory[$file] = [
                'in' => array_values(array_intersect($this->includes($file, $text), array_keys($texts))),
                'has' => $this->controls($text, $ids, $classes, $data),
            ];
        }

        return $inventory;
    }

    /** @return list<string> */
    private function files(string $folder, string $suffix): array
    {
        $path = $this->root . '/' . $folder;
        if (!is_dir($path)) {
            return [];
        }
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getFilename(), $suffix)) {
                $files[] = substr($file->getPathname(), strlen($this->root) + 1);
            }
        }
        sort($files);

        return $files;
    }

    private function withoutComments(string $text): string
    {
        return (string) preg_replace(['/\{\{--.*?--\}\}/s', '/<!--(?!\[if).*?-->/s'], '', $text);
    }

    /**
     * The ids, classes and data attributes the scripts look something up by.
     *
     * @param array<string, string> $texts
     * @return array{0: array<string, true>, 1: array<string, true>, 2: array<string, true>}
     */
    private function hooksOfTheScripts(array $texts): array
    {
        $scripts = [];
        foreach (self::SCRIPTS as $folder) {
            foreach ($this->files($folder, '.js') as $file) {
                if (!str_ends_with($file, '.min.js') && !str_contains($file, '/libs/') && !str_contains($file, '/vendor/jquery')) {
                    $scripts[] = (string) file_get_contents($this->root . '/' . $file);
                }
            }
        }
        foreach ($texts as $text) {
            preg_match_all('/<script\b[^>]*>(.*?)<\/script>/s', $text, $inline);
            array_push($scripts, ...$inline[1]);
        }

        $ids = $classes = $data = [];
        foreach ($scripts as $script) {
            preg_match_all('/([\'"`])((?:(?!\1)[^\\\\\n]|\\\\.){1,240})\1/', $script, $strings);
            foreach ($strings[2] as $string) {
                preg_match_all('/(?<![\w\/])([#.])([A-Za-z_][\w-]*)/', $string, $selectors, PREG_SET_ORDER);
                foreach ($selectors as [, $kind, $name]) {
                    $kind === '#' ? $ids[$name] = true : $classes[$name] = true;
                }
                preg_match_all('/\[data-([a-z][\w-]*)/', $string, $attributes);
                $data += array_fill_keys($attributes[1], true);
            }
            preg_match_all('/getElementById\(\s*[\'"]([\w-]+)/', $script, $byId);
            $ids += array_fill_keys($byId[1], true);
            preg_match_all('/(?:\.data|\.attr|getAttribute)\(\s*[\'"](?:data-)?([\w-]+)[\'"]/', $script, $read);
            $data += array_fill_keys($read[1], true);
            preg_match_all('/\.dataset\.(\w+)/', $script, $read);
            foreach ($read[1] as $name) {
                $data[strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name))] = true;
            }
        }

        $frame = $this->classesOfBootstrap();
        foreach (array_keys($classes) as $name) {
            if (isset($frame[$name]) || preg_match(self::FRAME_CLASSES, (string) $name)) {
                unset($classes[$name]);
            }
        }

        return [$ids, $classes, $data];
    }

    /** @return array<string, true> */
    private function classesOfBootstrap(): array
    {
        $names = [];
        foreach (['public/assets/back-end/css/bootstrap.css', 'public/assets/backend/libs/bootstrap/bootstrap.min.css'] as $sheet) {
            preg_match_all('/\.([A-Za-z_][\w-]*)/', (string) @file_get_contents($this->root . '/' . $sheet), $found);
            $names += array_fill_keys($found[1], true);
        }

        return $names;
    }

    /** @return list<string> */
    private function includes(string $file, string $text): array
    {
        $files = [];
        preg_match_all('/@(?:include(?:If|First|When|Unless)?|each|component)\s*\(((?:[^()]|\((?1)\))*)\)/s', $text, $calls);
        foreach ($calls[1] as $arguments) {
            preg_match_all('/[\'"]((?:[\w-]+::)?[\w-]+(?:\.[\w-]+)+)[\'"]/', $arguments, $views);
            foreach ($views[1] as $view) {
                $files[] = $this->fileOf($view, $file);
            }
        }
        preg_match_all('/<x-([\w.:-]+)/', $text, $tags);
        foreach ($tags[1] as $tag) {
            $files[] = 'resources/views/components/' . str_replace('.', '/', $tag) . '.blade.php';
        }

        return array_values(array_unique($files));
    }

    private function fileOf(string $view, string $from): string
    {
        if (str_contains($view, '::')) {
            [$module, $name] = explode('::', $view);
            foreach (['AI', 'Blog', 'TaxModule'] as $folder) {
                if (strtolower($folder) === strtolower($module)) {
                    return "Modules/$folder/resources/views/" . str_replace('.', '/', $name) . '.blade.php';
                }
            }
        }
        $path = str_replace('.', '/', $view) . '.blade.php';

        // A page of the shop looks in its theme first; a shared component finds there what it does not have beside it.
        $places = str_starts_with($from, 'resources/themes/default') ? ['resources/themes/default/', 'resources/views/'] : ['resources/views/', 'resources/themes/default/'];
        foreach ($places as $place) {
            if (is_file($this->root . '/' . $place . $path)) {
                return $place . $path;
            }
        }

        return 'resources/views/' . $path;
    }

    /**
     * @param array<string, true> $ids
     * @param array<string, true> $classes
     * @param array<string, true> $data
     * @return list<string>
     */
    private function controls(string $text, array $ids, array $classes, array $data): array
    {
        $holds = [];
        preg_match_all('/\b(?:route|to_route)\(\s*(?:name:\s*)?[\'"]([\w.\-]+)[\'"]/', $text, $routes);
        foreach ($routes[1] as $name) {
            $holds['route ' . $name] = true;
        }
        preg_match_all('/\burl\(\s*(?:path:\s*)?[\'"]([^\'"]+)[\'"]/', $text, $addresses);
        foreach ($addresses[1] as $address) {
            $holds['address ' . $address] = true;
        }
        preg_match_all('/module_permission_check\(\s*(?:\w+:\s*)?([^)]*)\)/', $text, $permissions);
        foreach ($permissions[1] as $permission) {
            $holds['permission ' . trim($permission, " '\"")] = true;
        }
        preg_match_all('/getWebConfig\(\s*(?:name:\s*)?[\'"]([\w-]+)[\'"]/', $text, $settings);
        foreach ($settings[1] as $setting) {
            $holds['setting ' . $setting] = true;
        }

        preg_match_all('/@(?:if|elseif|unless)\s*(\((?:[^()\'"]|\'[^\']*\'|"[^"]*"|(?1))*+\))/', $text, $conditions);
        foreach ($conditions[1] as $condition) {
            $condition = trim((string) preg_replace('/\s+/', ' ', substr($condition, 1, -1)));
            if (preg_match(self::CONDITION_OF_A_FUNCTION, $condition)) {
                $holds['when ' . $this->short($condition)] = true;
            }
        }

        $markup = (string) preg_replace('/<script\b[^>]*>.*?<\/script>/s', '', $text);
        $quoted = '"(?:' . self::BLADE_ECHO . '|[^"])*+"|\'(?:' . self::BLADE_ECHO . '|[^\'])*+\'';
        preg_match_all('/<([a-z][\w.-]*)((?:' . self::BLADE_ECHO . '|' . $quoted . '|->|=>|[^>"\'])*+)>/is', $markup, $tags, PREG_SET_ORDER);
        foreach ($tags as [, $tag, $attributes]) {
            foreach ($this->controlsOfATag(strtolower($tag), $attributes, $quoted, $ids, $classes, $data) as $control) {
                $holds[$control] = true;
            }
        }
        $holds = array_map('strval', array_keys($holds));
        sort($holds);

        return $holds;
    }

    /**
     * @param array<string, true> $ids
     * @param array<string, true> $classes
     * @param array<string, true> $data
     * @return \Generator<string>
     */
    private function controlsOfATag(string $tag, string $text, string $quoted, array $ids, array $classes, array $data): \Generator
    {
        preg_match_all('/([:@\w.-]+)\s*=\s*(' . $quoted . ')/s', $text, $found, PREG_SET_ORDER);
        $attributes = [];
        foreach ($found as [, $name, $value]) {
            $attributes[strtolower($name)] = trim((string) preg_replace('/\s+/', ' ', substr($value, 1, -1)));
        }

        if ($tag === 'form') {
            yield 'form ' . strtoupper($attributes['method'] ?? 'GET') . ' ' . $this->short($attributes['action'] ?? 'the page itself');
        }
        if (in_array($tag, ['input', 'select', 'textarea', 'button'], true) && ($attributes['name'] ?? '') !== '') {
            yield 'field ' . $this->short($attributes['name']);
        }
        if ($tag === 'input' && ($attributes['type'] ?? '') === 'file') {
            yield 'file ' . $this->short($attributes['name'] ?? $attributes['id'] ?? '');
        }
        foreach (['data-toggle', 'data-bs-toggle'] as $toggle) {
            $opens = $attributes['data-bs-target'] ?? $attributes['data-target'] ?? $attributes['href'] ?? '';
            if (in_array($attributes[$toggle] ?? '', ['modal', 'offcanvas', 'collapse', 'tab', 'pill'], true) && $opens !== '') {
                yield 'opens ' . $this->short($opens);
            }
        }
        if ($tag === 'details' && isset($attributes['id'])) {
            yield 'opens ' . $this->short('#' . $attributes['id']);
        }
        if (isset($attributes['download'])) {
            yield 'download ' . $this->short($attributes['href'] ?? '');
        }
        if (isset($attributes['id'], $ids[$attributes['id']])) {
            yield '#' . $attributes['id'];
        }
        $written = $tag === 'x-lk.price' ? ' ' . ($attributes['written'] ?? '') : '';
        $plain = (string) preg_replace('/' . self::BLADE_ECHO . '/s', ' ', ($attributes['class'] ?? '') . $written);
        foreach (preg_split('/\s+/', $plain, -1, PREG_SPLIT_NO_EMPTY) as $class) {
            if (isset($classes[$class])) {
                yield '.' . $class;
            }
        }
        foreach (array_keys($attributes) as $name) {
            if (str_starts_with($name, 'data-') && !str_starts_with($name, 'data-bs-') && isset($data[substr($name, 5)])) {
                yield $name;
            }
        }
    }

    private function short(string $value): string
    {
        return mb_strimwidth($value, 0, 140, '…');
    }
}
