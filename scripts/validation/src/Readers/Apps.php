<?php

namespace Lavkoo\Validation\Readers;

use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Tree;

/** The screens, the named routes and the calls to the server of one of the two apps, read from its Dart files. */
final class Apps
{
    /** @param 'customer-app'|'seller-app' $app */
    public function __construct(private readonly Tree $tree, private readonly string $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        return array_merge($this->routes(), $this->screens(), $this->calls());
    }

    /** @return list<array<string, mixed>> */
    private function routes(): array
    {
        $file = 'lib/helper/route_healper.dart';
        $code = $this->code($file);
        preg_match_all('/static const String (\w+)\s*=\s*[\'"]([^\'"]+)[\'"]/', $code, $names, PREG_SET_ORDER);
        $features = [];
        foreach ($names as [, $name, $path]) {
            $isDrawn = preg_match('/path:\s*' . $name . '\b/', $code);
            $features[] = $this->feature('app-route', $name . ' ' . $path, $path, $file, ['unused' => $isDrawn ? '' : 'The name is declared and no screen is registered for it']);
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function screens(): array
    {
        $features = [];
        foreach ($this->tree->files('lib', '.dart') as $file) {
            if (!preg_match('#/screens/|_screen(_view)?\d*\.dart$|_page\.dart$#', $file)) {
                continue;
            }
            preg_match_all('/^class ([A-Z]\w*) extends (?:Stateful|Stateless)Widget/m', $this->code($file), $classes);
            foreach ($classes[1] as $class) {
                $features[] = $this->feature('app-screen', $file . ' ' . $class, trim((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $class)), $file);
            }
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function calls(): array
    {
        $calls = [];
        foreach ($this->tree->files('lib', '.dart') as $file) {
            preg_match_all('#[\'"](/?api/v?[\w/.${}-]+[^\'"]*)[\'"]#', $this->code($file), $found);
            foreach ($found[1] as $address) {
                $calls['/' . ltrim($address, '/')] ??= $file;
            }
        }
        foreach ($this->tree->files('lib/features/platform_admin/domain/repositories', '.dart') as $file) {
            preg_match_all('#\.(get|post|delete|put)\w*\(\s*[\'"](/[\w/${}.-]+)[\'"]#', $this->code($file), $found, PREG_SET_ORDER);
            foreach ($found as [, , $address]) {
                $calls['/api/platform-admin/v1' . $address] ??= $file;
            }
        }
        ksort($calls);

        return array_map(
            fn (string $address): array => $this->feature('app-call', $address, $address, $calls[$address], str_starts_with($address, '/api/platform-admin') ? ['surface' => 'super-admin'] : []),
            array_keys($calls),
        );
    }

    /**
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private function feature(string $kind, string $key, string $name, string $source, array $facts = []): array
    {
        $isOfThePlatform = str_contains($source, 'features/platform_admin/');

        return Feature::of(
            kind: $kind,
            surface: $facts['surface'] ?? ($isOfThePlatform ? 'super-admin' : $this->app),
            key: $this->app . ' ' . $key,
            name: $name,
            source: $source,
            facts: array_diff_key($facts, ['surface' => 0]) + ['role' => $isOfThePlatform ? 'platform owner' : ($this->app === 'customer-app' ? 'customer or guest' : 'shop owner or staff')],
        );
    }

    /** Dart without its comments. */
    private function code(string $file): string
    {
        return (string) preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m', '#\s//\s.*$#m'], '', $this->tree->read($file));
    }
}
