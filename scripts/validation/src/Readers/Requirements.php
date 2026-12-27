<?php

namespace Lavkoo\Validation\Readers;

use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Tree;

/** What was asked for: the cards of axis A to M, the classed features, the theme plan and the list of what the phone may do. */
final class Requirements
{
    private const SURFACES = ['f' => 'theme-studio', 'g' => 'admin', 'j' => 'customer-app', 'k' => 'seller-app', 'l' => 'super-admin'];

    /** Documents whose first column names something to be tried: file => [prefix, surface]. */
    private const TABLES = [
        'docs/gcc/GCC-20-DAILY-MANAGEMENT-AUDIT.md' => ['phone', 'super-admin'],
        'docs/theme-v2/BUILDER_ACCEPTANCE.md' => ['studio step', 'theme-studio'],
        'docs/theme-v2/BEAUTY_PLATFORM.md' => ['beauty platform', 'theme-studio'],
        'docs/theme-v2/STARTER_THEMES.md' => ['starter', 'theme-studio'],
    ];

    public function __construct(private readonly Tree $tree)
    {
    }

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        $features = [];
        foreach ($this->tree->files('docs/gcc/tracker', '.md') as $file) {
            if (!preg_match('#/axis-([a-z])-#', $file, $axis)) {
                continue;
            }
            $cards = preg_split('/^#### /m', $this->tree->read($file)) ?: [];
            foreach (array_slice($cards, 1) as $card) {
                if (preg_match('/^(\S+)\s+(.+)/', $card, $title)) {
                    $features[] = $this->feature('axis ' . rtrim($title[1], '.'), rtrim($title[1], '.') . ': ' . $title[2], $file, self::SURFACES[$axis[1]] ?? 'platform', ['criteria' => preg_match_all('/^\s+- \[(?:MET|CODED|MISSING|BLOCKED)/m', $card)]);
                }
            }
        }
        preg_match_all('/^\| (F-\d{3}) \| ([^|]+) \|/m', $this->tree->read('docs/gcc/FEATURE_CLASSES.md'), $rows, PREG_SET_ORDER);
        foreach ($rows as [, $id, $name]) {
            $features[] = $this->feature('classed ' . $id, $id . ': ' . $name, 'docs/gcc/FEATURE_CLASSES.md', 'platform');
        }
        foreach (self::TABLES as $file => [$prefix, $surface]) {
            preg_match_all('/^\| (?!-|Case \||Component \||Rule \||Without a mouse|Function|Step|Pass|Part|Film|Page|Theme \||Asked for|Controls)([^|]{4,}?) \|/m', $this->tree->read($file), $rows);
            foreach (array_unique($rows[1]) as $name) {
                $features[] = $this->feature($prefix . ' ' . $name, ucfirst($prefix) . ': ' . $name, $file, $surface);
            }
        }

        return $features;
    }

    /**
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private function feature(string $key, string $name, string $source, string $surface, array $facts = []): array
    {
        return Feature::of(kind: 'requirement', surface: $surface, key: $key, name: str_replace(['`', '**'], '', $name), source: $source, facts: $facts);
    }
}
