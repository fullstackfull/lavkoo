<?php

namespace Tests\Support;

use Illuminate\Routing\Route;
use ReflectionClass;
use ReflectionException;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Reads the code behind an address and answers whether it writes. It follows the method of the controller into the private methods, the
 * services it was given and the static helpers it names, four calls deep, and stops at the repositories, whose method names say what they do.
 *
 * What it cannot see: a write inside a package, behind an interface that has more than one maker, in a job, an event or a model observer, in a
 * call through a variable, and in raw SQL built from parts. A session or a cache that changes is not counted as a write: hundreds of pages
 * remember something about their reader. An address whose NAME says that it changes something is found by {@see saysItChanges()} instead.
 */
final class WhatAnAddressWrites
{
    private const DEPTH = 4;

    private const WRITES = [
        '/->(?:save|saveQuietly|saveOrFail|forceDelete|delete|deleteQuietly|destroy|restore|insert|insertGetId|insertOrIgnore|upsert|update|updateQuietly|updateOrInsert|updateOrCreate|firstOrCreate|create|createMany|createQuietly|increment|decrement|sync|syncWithoutDetaching|attach|detach|truncate)\s*\(/',
        '/[Rr]epo(?:sitory)?->(?:add|update|delete|remove|save|create|insert|store|upsert|destroy|force)\w*\s*\(/',
        '/\b(?!Carbon|Sitemap|Url|Session|Secret)[A-Z]\w+::(?:create|insert|insertGetId|insertOrIgnore|upsert|updateOrInsert|updateOrCreate|firstOrCreate|destroy|truncate)\s*\(/',
        '/\bFile::(?:delete|put|move|copy|append|deleteDirectory)\s*\(|\bStorage::(?!url|disk\([^)]*\)->(?:url|exists|get))\S*(?:delete|put\w*|move|copy|append)\s*\(|\bunlink\s*\(|\bfile_put_contents\s*\(/',
        '/\bDB::(?:statement|unprepared|insert|update|delete)\s*\(/',
    ];

    /** What looks like a write and is none: a collection, a request, a query builder of the view. */
    private const NO_WRITES = '/(?:collect\([^)]*\)|\$request|request\(\)|Cache::\w+\([^)]*\)|cache\(\)|session\(\)|Cookie::\w+|cookie\(\))->(?:\w+)\s*\(/';

    /** @var array<string, list<string>> */
    private array $known = [];

    /** @return list<string> the writes, each with the method it stands in; empty when none was found */
    public function of(Route $route): array
    {
        $uses = $route->getAction('uses');

        try {
            $code = is_string($uses) ? new ReflectionMethod(...explode('@', str_contains($uses, '@') ? $uses : "$uses@__invoke")) : new ReflectionFunction($uses);
        } catch (ReflectionException) {
            return [];
        }

        return $this->written(code: $code, depth: self::DEPTH);
    }

    public function saysItChanges(Route $route): bool
    {
        $uses = $route->getActionMethod();

        return preg_match('/^(?:delete|destroy|remove|clear|cancel|store|save|reset|toggle|switch|logout|set|change|approve|reject|add|update|generate)(?!\w*(?:View|Response|Details|Pdf|PDF|Invoice|Page|List)$)/i', str_replace('get', '', $uses)) === 1
            || preg_match('#(?:^|/)[\w-]*\b(?:delete|remove|clear|status)\b[\w-]*(?:/\{[^}]*\})*$#', $route->uri()) === 1;
    }

    /** @return list<string> */
    private function written(ReflectionFunctionAbstract $code, int $depth): array
    {
        $file = (string) $code->getFileName();
        if ($depth === 0 || !str_starts_with($file, base_path()) || str_contains($file, '/vendor/')) {
            return [];
        }

        $name = ($code instanceof ReflectionMethod ? $code->getDeclaringClass()->getShortName() . '::' : '') . $code->getName();
        $key = "$name:$file:{$code->getStartLine()}:$depth";
        if (isset($this->known[$key])) {
            return $this->known[$key];
        }
        $this->known[$key] = [];

        $source = $this->sourceOf(code: $code);
        $writes = [];
        foreach (self::WRITES as $pattern) {
            preg_match_all($pattern, (string) preg_replace(self::NO_WRITES, '', $source), $found);
            foreach (array_unique($found[0]) as $write) {
                $writes[] = "$name $write";
            }
        }
        if ($code instanceof ReflectionMethod) {
            foreach ($this->callsOf(source: $source, code: $code) as $called) {
                array_push($writes, ...$this->written(code: $called, depth: $depth - 1));
            }
        }

        return $this->known[$key] = array_values(array_unique($writes));
    }

    private function sourceOf(ReflectionFunctionAbstract $code): string
    {
        $lines = array_slice((array) file((string) $code->getFileName()), $code->getStartLine() - 1, $code->getEndLine() - $code->getStartLine() + 1);

        return implode('', array_map(
            static fn (array|string $token): string => is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]),
            token_get_all('<?php ' . implode('', $lines)),
        ));
    }

    /** @return list<ReflectionMethod> */
    private function callsOf(string $source, ReflectionMethod $code): array
    {
        $class = $code->getDeclaringClass();
        $called = [];
        preg_match_all('/(?:\$this->|self::|static::)(\w+)\s*\(/', $source, $own);
        foreach (array_unique($own[1]) as $method) {
            $called[] = [$class->getName(), $method];
        }

        preg_match_all('/\$this->(\w+)->(\w+)\s*\(/', $source, $given, PREG_SET_ORDER);
        foreach ($given as [, $property, $method]) {
            $type = $class->hasProperty($property) ? $class->getProperty($property)->getType() : null;
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $called[] = [$type->getName(), $method];
            }
        }

        foreach ($code->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                preg_match_all('/\$' . $parameter->getName() . '->(\w+)\s*\(/', $source, $asked);
                foreach (array_unique($asked[1]) as $method) {
                    $called[] = [$type->getName(), $method];
                }
            }
        }

        $imports = $this->importsOf(class: $class);
        preg_match_all('/\b(?:app\(\s*)?([A-Z]\w+)::(?:class\s*\)\s*->)?(\w+)\s*\(/', $source, $static, PREG_SET_ORDER);
        foreach ($static as [, $short, $method]) {
            $called[] = [$imports[$short] ?? $class->getNamespaceName() . '\\' . $short, $method];
        }

        $methods = [];
        foreach ($called as [$name, $method]) {
            // The words a page shows for the first time are kept in the language file by `translate()`: true of every page, so of none in particular.
            if ($method === 'translate' || str_contains($name, 'Repositor') || str_contains($name, '\\Models\\') || !class_exists($name) || !method_exists($name, $method)) {
                continue;
            }
            $methods["$name::$method"] = new ReflectionMethod($name, $method);
        }

        return array_values($methods);
    }

    /** @return array<string, string> */
    private function importsOf(ReflectionClass $class): array
    {
        static $read = [];

        return $read[$class->getName()] ??= (static function () use ($class): array {
            preg_match_all('/^use ([\w\\\\]+?)(?: as (\w+))?;/m', (string) file_get_contents((string) $class->getFileName()), $uses, PREG_SET_ORDER);

            return array_column(array_map(static fn (array $use): array => [$use[2] ?? class_basename($use[1]), $use[1]], $uses), 1, 0);
        })();
    }
}
