<?php

namespace Lavkoo\Validation\Readers;

use App\Services\SellerCenter\Navigation;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Tree;

/**
 * The menus as the panels draw them: the area of the rail, the group, the entry, and the pages inside an entry.
 *
 * The menu of a module's own file and the list of groups written in PHP inside the template are read too. A right or a switch that hides an
 * entry is not worked out here; the crawl of the running panel says which entries were drawn.
 */
final class Menus
{
    private const ADMIN = 'resources/views/layouts/admin/partials/v2/_side-bar.blade.php';

    private const VENDOR = 'resources/views/layouts/vendor/partials/v2/_side-bar.blade.php';

    private const OF_A_MODULE = [
        'Modules/TaxModule/Addon/tax_routes.php' => 'admin', 'Modules/TaxModule/Addon/tax_report_routes.php' => 'admin',
        'Modules/TaxModule/Addon/vendor_tax_report_routes.php' => 'vendor',
    ];

    public function __construct(private readonly Tree $tree)
    {
    }

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        $features = array_merge($this->ofASideBar(self::ADMIN, 'admin'), $this->ofASideBar(self::VENDOR, 'vendor'), $this->ofTheSellerCenter());
        foreach (self::OF_A_MODULE as $file => $panel) {
            foreach ($this->flat(is_file($this->tree->root . '/' . $file) ? include $this->tree->root . '/' . $file : []) as $entry) {
                $features[] = $this->entry(panel: $panel, path: ['module', $entry['name']], target: $entry['path'], source: $file, permission: '');
            }
        }
        foreach ($this->tree->files('resources/views', '.blade.php') as $file) {
            if (preg_match('#(inline-menu|-settings-menu|_third-party-\w+-menu|third-party-payment-method-menu|_inhouse-shop-menu|_inline-menu)\.blade\.php$#', $file)) {
                array_push($features, ...$this->ofTabsThatArePages($file, str_contains($file, 'vendor-views') ? 'vendor' : 'admin'));
            }
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function ofASideBar(string $file, string $panel): array
    {
        $text = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $this->tree->read($file));
        preg_match_all(
            '/data-section="(?<section>[\w-]+)"'
            . '|class="v2-ctx-group-head"><span>\{\{\s*translate\([\'"](?<group>[^\'"]+)[\'"]\)'
            . '|module_permission_check\([\'"](?<permission>[\w-]+)[\'"]\)'
            . '|class="v2-nav-(?<level>item|child|btn)\b(?<attributes>(?:\{\{.*?\}\}|[^>])*?)>(?<body>.*?)(?=<a\b|<\/a>)'
            . '|\[[\'"](?<slug>[\w-]+)[\'"],\s*[\'"](?<label>[^\'"]+)[\'"],\s*[\'"](?<route>(?:admin|vendor)\.[\w.-]+)[\'"]/s',
            $text,
            $tokens,
            PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
        );

        $features = [];
        $section = $group = $permission = $parent = '';
        foreach ($tokens as $token) {
            if ($token['section'] !== null) {
                [$section, $group, $parent] = [$token['section'], '', ''];
            } elseif ($token['group'] !== null) {
                [$group, $parent] = [$token['group'], ''];
            } elseif ($token['permission'] !== null) {
                $permission = 'module:' . $token['permission'];
            } elseif (($token['slug'] ?? null) !== null) {
                $features[] = $this->entry($panel, [$section, $token['label']], $token['route'], $file, $permission);
            } elseif ($token['level'] !== null) {
                $label = preg_match('/translate\([\'"]([^\'"]+)[\'"]\)/', (string) $token['body'], $found) ? $found[1] : '';
                $target = preg_match('/href="\{\{\s*route\(\s*[\'"]([\w.-]+)[\'"]\s*(?:,\s*(\[[^\]]*\]))?/', (string) $token['attributes'], $found)
                    ? $found[1] . (isset($found[2]) ? ' ' . preg_replace('/\s+/', ' ', $found[2]) : '')
                    : '';
                if ($label === '' || $target === '') {
                    continue;
                }
                if ($token['level'] !== 'child') {
                    $parent = $label;
                }
                $features[] = $this->entry($panel, array_values(array_unique(array_filter([$section, $group, $parent, $label]))), $target, $file, $permission);
            }
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function ofTabsThatArePages(string $file, string $panel): array
    {
        $text = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $this->tree->read($file));
        preg_match_all('/<a\b((?:\{\{.*?\}\}|[^>])*?)>(.*?)<\/a>/s', $text, $links, PREG_SET_ORDER);
        $features = [];
        foreach ($links as [, $attributes, $body]) {
            if (preg_match('/route\(\s*(?:name:\s*)?[\'"]([\w.-]+)[\'"]/', $attributes, $target)) {
                $label = preg_match('/translate\([\'"]([^\'"]+)[\'"]\)/', $body, $found) ? $found[1] : $target[1];
                $page = basename($file, '.blade.php');
                $features[] = $this->entry($panel, [trim(str_replace(['_', '-', 'inline', 'menu'], ' ', $page)), $label], $target[1], $file, '');
            }
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function ofTheSellerCenter(): array
    {
        $features = [];
        foreach (Navigation::groups() as $group) {
            foreach ($group['items'] as $item) {
                $features[] = $this->entry(
                    panel: 'vendor',
                    path: ['seller center', $group['label'], $item['label']],
                    target: ($item['route'] ?? $item['url']) . (isset($item['params']) ? ' ' . json_encode($item['params']) : ''),
                    source: 'app/Services/SellerCenter/Navigation.php',
                    permission: isset($item['permission']) ? 'seller_can:' . $item['permission'] : '',
                );
            }
        }

        return $features;
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private function entry(string $panel, array $path, string $target, string $source, string $permission): array
    {
        return Feature::of(
            kind: 'menu',
            surface: $panel,
            key: $panel . ' > ' . implode(' > ', $path) . ' > ' . $target,
            name: implode(' / ', array_map(Feature::words(...), $path)),
            source: $source,
            facts: ['role' => $panel === 'admin' ? 'employee' : 'shop owner or staff', 'permission' => $permission, 'opens' => $target, 'market' => Feature::PLATFORM],
        );
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return list<array{name: string, path: string}>
     */
    private function flat(array $entries): array
    {
        $flat = [];
        foreach ($entries as $entry) {
            $flat[] = ['name' => $entry['name'], 'path' => $entry['path']];
            array_push($flat, ...$this->flat($entry['sub_routes'] ?? []));
        }

        return $flat;
    }
}
