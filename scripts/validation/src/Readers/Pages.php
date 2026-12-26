<?php

namespace Lavkoo\Validation\Readers;

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Tree;

/**
 * What a person can open and use on the pages, read from the Blade files: the page, its forms with their fields, its filters, tabs,
 * buttons and files.
 *
 * A control belongs to the file it is written in, so one that several pages include is counted once. A control drawn by a script or from
 * a PHP string is not seen, and neither is a plain link: where it leads is in the list of addresses.
 */
final class Pages
{
    private const FOLDERS = [
        'resources/views/admin-views' => 'admin',
        'resources/views/layouts/admin' => 'admin',
        'resources/views/vendor-views' => 'vendor',
        'resources/views/seller-views' => 'vendor',
        'resources/views/layouts/vendor' => 'vendor',
        'resources/views/layouts/seller' => 'vendor',
        'resources/views/theme-sections' => 'website',
        'resources/views/web-views' => 'website',
        'resources/views/payment' => 'website',
        'resources/views/errors' => 'website',
        'resources/themes/default' => 'website',
        'resources/views/components' => 'platform',
        'resources/views/partials' => 'platform',
        'resources/views/system-partials' => 'platform',
        'Modules/AI/resources/views' => 'admin',
        'Modules/Blog/resources/views' => 'admin',
        'Modules/TaxModule/resources/views' => 'admin',
    ];

    private const THEME_STUDIO = '#admin-views/(theme|app-builder|app-carousel)/#';

    /** The menu of the panel is read by {@see Menus}, and the first version of it is drawn nowhere. */
    private const NOT_READ = '#layouts/(admin|vendor)/partials/(v2/)?_(side-bar|rail)\.blade\.php$#';

    private const NOT_MARKUP = '/<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>/s';

    private const ECHO = '\{\{.*?\}\}|\{!!.*?!!\}';

    private const FILE_WORDS = '/export|download|pdf|print|invoice|barcode\.generate|sample/i';

    /** Classes and attributes that a script of the application hangs a function on. */
    private const HOOK_CLASS = '/^(?:delete|get|open|show|add|remove|edit|update|copy|status|reset|clear|submit|action|print|export|generate|quick|call|trigger|change|toggle|js|check|approve|deny|reject|cancel|confirm|refund|withdraw|assign|send|pay|apply|select|upload|form)[-_]/';

    public function __construct(private readonly Tree $tree)
    {
    }

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        $texts = $this->texts();
        $addresses = $this->addressesOfTheTemplates();
        $features = [];
        foreach ($texts as $file => $text) {
            $surface = $this->surfaceOf($file);
            if ($this->isAPage($text) || isset($addresses[$file])) {
                $features[] = Feature::of(
                    kind: 'screen',
                    surface: $surface,
                    key: $file,
                    name: $this->titleOf($file, $text),
                    source: $file,
                    facts: ['addresses' => $addresses[$file] ?? [], 'role' => $this->roleOf($surface), 'market' => $this->marketOf($surface)],
                );
            }
            array_push($features, ...$this->controlsOf($file, $text, $surface));
        }

        return $features;
    }

    /**
     * Every template with the ids of its controls written on them, as `data-feature`: what a browser draws from it says which function of the
     * inventory each control is. For the copy of the code a test world runs, never for the repository.
     *
     * @return array<string, string>
     */
    public function marked(): array
    {
        $marked = [];
        foreach ($this->texts() as $file => $text) {
            $written = [];
            preg_match_all(self::NOT_MARKUP, $text, $leftOut, PREG_OFFSET_CAPTURE);
            $removed = 0;
            foreach ($leftOut[0] as [$part, $at]) {
                $written[$at - $removed] = $part;
                $removed += strlen($part);
            }
            $markup = (string) preg_replace(self::NOT_MARKUP, '', $text);
            foreach ($this->controlsIn($markup) as $kind => $controls) {
                foreach ($controls as $key => $control) {
                    foreach ($control['at'] as $at) {
                        $written[$at] = ' data-feature="' . Feature::id($kind, $file . ' :: ' . $key) . '"' . ($written[$at] ?? '');
                    }
                }
            }
            krsort($written);
            foreach ($written as $at => $part) {
                $markup = substr_replace($markup, $part, $at, 0);
            }
            $marked[$file] = $markup;
        }

        return $marked;
    }

    /** @return array<string, string> the templates without their comments */
    private function texts(): array
    {
        $texts = [];
        foreach (array_keys(self::FOLDERS) as $folder) {
            foreach ($this->tree->files($folder, '.blade.php') as $file) {
                if (!preg_match(self::NOT_READ, $file)) {
                    $texts[$file] = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/<!--(?!\[if)(?:(?!-->|@php).)*-->/s'], '', $this->tree->read($file));
                }
            }
        }

        return $texts;
    }

    private function surfaceOf(string $file): string
    {
        if (preg_match(self::THEME_STUDIO, $file)) {
            return 'theme-studio';
        }
        if (preg_match('#^Modules/\w+/resources/views/(?:.*/)?(web|theme|vendor|customer)[-/]#', $file, $part)) {
            return $part[1] === 'vendor' ? 'vendor' : 'website';
        }
        foreach (self::FOLDERS as $folder => $surface) {
            if (str_starts_with($file, $folder . '/')) {
                return $surface;
            }
        }

        return 'platform';
    }

    private function roleOf(string $surface): string
    {
        return match ($surface) {
            'admin', 'theme-studio' => 'employee',
            'vendor' => 'shop owner or staff',
            'website' => 'customer or guest',
            default => '',
        };
    }

    private function marketOf(string $surface): string
    {
        return in_array($surface, ['website', 'vendor', 'theme-studio'], true) ? Feature::EACH_MARKET : Feature::PLATFORM;
    }

    private function isAPage(string $text): bool
    {
        return (bool) preg_match('/@extends\s*\(|<html\b/i', $text);
    }

    private function titleOf(string $file, string $text): string
    {
        if (preg_match('/@section\(\s*[\'"]title[\'"]\s*,\s*(?:\w+\([^)]*\)\s*\.\s*)?translate\(\s*[\'"]([^\'"]+)/', $text, $title)) {
            return Feature::words($title[1]);
        }
        $parts = explode('/', substr($file, 0, -strlen('.blade.php')));
        $name = ltrim((string) array_pop($parts), '_');

        return Feature::words(str_replace('-', ' ', end($parts) . ': ' . $name));
    }

    /** @return list<array<string, mixed>> */
    private function controlsOf(string $file, string $text, string $surface): array
    {
        $features = [];
        $page = $this->titleOf($file, $text);
        foreach ($this->controlsIn((string) preg_replace(self::NOT_MARKUP, '', $text)) as $kind => $controls) {
            foreach ($controls as $key => $control) {
                $features[] = Feature::of(
                    kind: $kind,
                    surface: $surface,
                    key: $file . ' :: ' . $key,
                    name: $page . ': ' . Feature::words($control['name']),
                    source: $file,
                    facts: ['fields' => array_map('strval', array_keys($control['fields'] ?? [])), 'role' => $this->roleOf($surface), 'market' => $this->marketOf($surface)],
                );
            }
        }

        return $features;
    }

    /** @return array<string, array<string, array{name: string, at: list<int>, fields?: array<string, bool>}>> kind => key => the control, and where each of its tags is */
    private function controlsIn(string $markup): array
    {
        $quoted = '"(?:' . self::ECHO . '|[^"])*+"|\'(?:' . self::ECHO . '|[^\'])*+\'';
        preg_match_all('/<(\/?[a-z][\w.:-]*)((?:' . self::ECHO . '|' . $quoted . '|->|=>|[^>"\'])*+)>/is', $markup, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $found = [];
        $form = null;
        foreach ($tags as $tag) {
            $name = strtolower($tag[1][0]);
            $is = $this->attributes($tag[2][0], $quoted);
            $end = $tag[0][1] + strlen($tag[0][0]);
            $behindTheName = $tag[1][1] + strlen($tag[1][0]);
            if ($name === '/form') {
                $form = null;
            } elseif ($name === 'form') {
                $form = $this->formKey($is);
                $kind = strtoupper($is['method'] ?? 'GET') === 'GET' ? 'filter' : 'form';
                $found[$kind][$form] ??= ['name' => $this->formName($is), 'sends' => $form, 'fields' => []];
                $found[$kind][$form]['at'][] = $behindTheName;
                $form = [$kind, $form];
            } elseif (in_array($name, ['input', 'select', 'textarea'], true) || str_starts_with($name, 'x-') && isset($is['name'])) {
                if ($form !== null && ($is['name'] ?? '') !== '' && ($is['name'] ?? '') !== '_method') {
                    $found[$form[0]][$form[1]]['fields'][$this->short($is['name'])] = true;
                }
            } elseif (in_array($is['data-bs-toggle'] ?? $is['data-toggle'] ?? '', ['tab', 'pill'], true)) {
                $opens = $this->short($is['data-bs-target'] ?? $is['data-target'] ?? $is['href'] ?? $is['id'] ?? '');
                $found['tab'][$opens] ??= ['name' => $this->labelAfter($markup, $end, $is) ?: $opens];
                $found['tab'][$opens]['at'][] = $behindTheName;
            } elseif ($name === 'a' && preg_match(self::FILE_WORDS, ($is['href'] ?? '') . (isset($is['download']) ? 'download' : ''))) {
                $target = $this->target($is['href'] ?? '');
                $found['export'][$target] ??= ['name' => $this->labelAfter($markup, $end, $is) ?: $target];
                $found['export'][$target]['at'][] = $behindTheName;
            } elseif (in_array($name, ['button', 'a'], true) || $name === 'input' && in_array($is['type'] ?? '', ['button', 'submit'], true)) {
                $hook = $this->hookOf($name, $is);
                if ($hook !== '') {
                    $label = $this->labelAfter($markup, $end, $is);
                    $key = $hook . ($label === '' ? '' : ' "' . $label . '"');
                    $found['button'][$key] ??= ['name' => $label ?: $hook];
                    $found['button'][$key]['at'][] = $behindTheName;
                }
            }
        }

        return $found;
    }

    /** @return array<string, string> */
    private function attributes(string $text, string $quoted): array
    {
        preg_match_all('/([:@\w.-]+)(?:\s*=\s*(' . $quoted . '))?/s', $text, $found, PREG_SET_ORDER);
        $attributes = [];
        foreach ($found as $pair) {
            $attributes[strtolower($pair[1])] ??= trim((string) preg_replace('/\s+/', ' ', substr($pair[2] ?? '""', 1, -1)));
        }

        return $attributes;
    }

    /** @param array<string, string> $is */
    private function formKey(array $is): string
    {
        return strtoupper($is['method'] ?? 'GET') . ' ' . ($this->target($is['action'] ?? '') ?: 'the page itself') . (($is['id'] ?? '') === '' ? '' : ' #' . $this->short($is['id']));
    }

    /** @param array<string, string> $is */
    private function formName(array $is): string
    {
        $target = $this->target($is['action'] ?? '');

        return ($target === '' || $target === '#' ? ($is['id'] ?? '') ?: 'the page itself' : preg_replace('/^(admin|vendor)\./', '', $target));
    }

    /** The name of the route an address is written with, or the address. */
    private function target(string $address): string
    {
        return preg_match('/route\(\s*(?:name:\s*)?[\'"]([\w.\-]+)[\'"]/', $address, $route) ? $route[1] : $this->short($address);
    }

    /** @param array<string, string> $is */
    private function hookOf(string $tag, array $is): string
    {
        foreach (['data-bs-target', 'data-target'] as $opens) {
            if (($is[$opens] ?? '') !== '') {
                return 'opens ' . $this->short($is[$opens]);
            }
        }
        if (($is['onclick'] ?? '') !== '') {
            return 'onclick ' . $this->short($is['onclick']);
        }
        foreach (preg_split('/\s+/', (string) preg_replace('/' . self::ECHO . '/s', ' ', $is['class'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $class) {
            if (preg_match(self::HOOK_CLASS, $class)) {
                return '.' . $class;
            }
        }
        foreach ($is as $name => $value) {
            if (preg_match('/^data-(?!bs-|dismiss|original|placement|trigger|color|label$)/', $name)) {
                return $name . (preg_match('/^data-(action|act|role|do|cmd|type)$/', $name) ? '=' . $this->short($value) : '');
            }
        }

        return $tag === 'a' || ($is['type'] ?? 'submit') === 'submit' && ($is['id'] ?? '') === '' ? '' : (($is['id'] ?? '') === '' ? '' : '#' . $this->short($is['id']));
    }

    /** @param array<string, string> $is */
    private function labelAfter(string $markup, int $end, array $is): string
    {
        foreach ([substr($markup, $end, 900), $is['title'] ?? '', $is['aria-label'] ?? '', $is['value'] ?? ''] as $at => $text) {
            if ($at === 0) {
                $text = (string) preg_split('/<\/(?:a|button)>|<(?:a|button|form)\b/', $text, 2)[0];
            }
            if (preg_match('/translate\(\s*(?:\w+:\s*)?[\'"]([^\'"]+)[\'"]/', $text, $label)) {
                return mb_strimwidth($label[1], 0, 70, '…');
            }
        }

        return '';
    }

    private function short(string $value): string
    {
        return mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $value)), 0, 90, '…');
    }

    /** @return array<string, list<string>> the addresses whose controller names each template */
    private function addressesOfTheTemplates(): array
    {
        $drawnBy = [];
        foreach (Route::getRoutes() as $route) {
            if (!in_array('GET', $route->methods(), true)) {
                continue;
            }
            foreach ($this->templatesOf($route) as $file) {
                $drawnBy[$file][$route->uri()] = true;
            }
        }

        return array_map(static function (array $addresses): array {
            $addresses = array_keys($addresses);
            sort($addresses);

            return array_slice($addresses, 0, 8);
        }, $drawnBy);
    }

    /** @return list<string> */
    private function templatesOf(RegisteredRoute $route): array
    {
        static $known = [];
        [$class, $method] = array_pad(explode('@', $route->getActionName()), 2, '__invoke');
        if ($class === 'Closure' || !method_exists($class, $method)) {
            return [];
        }

        return $known["$class@$method"] ??= $this->templatesNamedIn($class, $method);
    }

    /** @return list<string> */
    private function templatesNamedIn(string $class, string $method): array
    {
        $body = $this->bodyOf($class, $method);
        preg_match_all('/\$this->(\w+)\(/', $body, $own);
        foreach (array_unique($own[1]) as $helper) {
            if (method_exists($class, $helper) && $helper !== $method) {
                $body .= $this->bodyOf($class, $helper);
            }
        }
        preg_match_all('/[\'"]((?:[\w-]+::)?[\w-]+(?:\.[\w-]+)+)[\'"]/', $body, $names);
        preg_match_all('/\b(\w+)::(\w+)\[VIEW\]/', $body, $constants, PREG_SET_ORDER);
        foreach ($constants as [, $enum, $constant]) {
            foreach (['Admin', 'Vendor', 'Web'] as $side) {
                $listed = "App\\Enums\\ViewPaths\\$side\\$enum::$constant";
                if (defined($listed)) {
                    $names[1][] = constant($listed)[VIEW] ?? '';
                }
            }
        }
        $files = [];
        foreach ($names[1] as $name) {
            $name = str_replace('theme.', '', $name);
            $path = str_replace('.', '/', (string) preg_replace('/^[\w-]+::/', '', $name)) . '.blade.php';
            foreach (str_contains($name, '::') ? ['Modules/AI/resources/views/', 'Modules/Blog/resources/views/', 'Modules/TaxModule/resources/views/'] : ['resources/views/', 'resources/themes/default/'] as $folder) {
                if (is_file($this->tree->root . '/' . $folder . $path)) {
                    $files[$folder . $path] = true;
                }
            }
        }

        return array_keys($files);
    }

    private function bodyOf(string $class, string $method): string
    {
        $code = new \ReflectionMethod($class, $method);
        if ($code->getFileName() === false || str_contains($code->getFileName(), '/vendor/')) {
            return '';
        }

        return implode('', array_slice(file($code->getFileName()), $code->getStartLine() - 1, $code->getEndLine() - $code->getStartLine() + 1));
    }
}
