<?php

namespace Lavkoo\Validation;

/** Which templates nothing in the repository draws: neither by their whole name, nor by the beginning of one, nor through a template that is itself drawn. */
final class Templates
{
    private const FOLDERS = ['app', 'Modules', 'resources/views', 'resources/themes', 'routes', 'config'];

    /** It lists templates and draws none. */
    private const LISTS_THEM = 'app/Console/Commands/AuditUiConsistency.php';

    /** @return array<string, true> the files of the templates nothing draws */
    public static function nothingDraws(Tree $tree): array
    {
        [$templates, $whole, $beginnings] = self::read($tree);
        $drawnBy = [];
        foreach ($templates as $file => $name) {
            $by = $whole[$name] ?? [];
            foreach ($beginnings as $beginning => $files) {
                $by += str_starts_with($name, $beginning) ? $files : [];
            }
            unset($by[$file]);
            $drawnBy[$file] = array_keys($by);
        }

        $drawn = [];
        do {
            $before = count($drawn);
            foreach ($drawnBy as $file => $by) {
                foreach ($by as $one) {
                    if (!isset($templates[$one]) || isset($drawn[$one])) {
                        $drawn[$file] = true;
                    }
                }
            }
        } while (count($drawn) > $before);

        return array_map(static fn (): bool => true, array_filter(array_diff_key($templates, $drawn), static fn (string $name): bool => !str_starts_with($name, 'errors.')));
    }

    /** @return array{array<string, string>, array<string, array<string, true>>, array<string, array<string, true>>} */
    private static function read(Tree $tree): array
    {
        $templates = $whole = $beginnings = [];
        foreach (array_merge(...array_map(static fn (string $folder): array => $tree->files($folder, '.php'), self::FOLDERS)) as $file) {
            if ($file === self::LISTS_THEM) {
                continue;
            }
            if (preg_match('~^(?:Modules/\w+/resources/views|resources/views|resources/themes/default)/(.*)\.blade\.php$~', $file, $found)) {
                $templates[$file] = str_replace('/', '.', $found[1]);
            }
            $text = $tree->read($file);
            preg_match_all('~[\'"]([\w:./@-]{3,140})(?:[\'"]|(?<=[./_-])[{$])~', $text, $names);
            foreach ($names[1] as $name) {
                $name = (string) preg_replace('~^.*::~', '', str_replace('/', '.', $name));
                $whole[$name][$file] = true;
                if (str_contains($name, '.') && preg_match('~[._-]$~', $name)) {
                    $beginnings[$name][$file] = true;
                }
            }
            preg_match_all('~<x-([\w.:-]+)~', $text, $components);
            foreach ($components[1] as $name) {
                $whole["components.{$name}"][$file] = true;
            }
        }

        return [$templates, $whole, $beginnings];
    }
}
