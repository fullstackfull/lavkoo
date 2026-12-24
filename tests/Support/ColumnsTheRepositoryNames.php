<?php

namespace Tests\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use ReflectionClass;

/**
 * Every column this repository knows of: what its migrations define and what its models may be filled with or cast. The tables of the
 * platform's installer are in no migration, so their models are all that is known of them here.
 */
final class ColumnsTheRepositoryNames
{
    /** @return array<string, list<string>> table => columns */
    public static function byTable(): array
    {
        $columns = [];
        foreach ([...glob(base_path('database/migrations/*.php')), ...glob(base_path('Modules/*/database/migrations/*.php'))] as $file) {
            self::ofAMigration((string) file_get_contents($file), $columns);
        }
        foreach ([...glob(base_path('app/Models/*.php')), ...glob(base_path('app/Models/*/*.php')), base_path('app/User.php'), ...glob(base_path('Modules/*/app/Models/*.php'))] as $file) {
            self::ofAModel((string) file_get_contents($file), $columns);
        }
        ksort($columns);

        return array_map(static fn (array $names): array => array_keys($names), $columns);
    }

    /** @param array<string, array<string, true>> $columns */
    private static function ofAMigration(string $source, array &$columns): void
    {
        preg_match_all('/Schema::(?:create|table)\(\s*(?:\'(\w+)\'|(?:self|static)::(\w+))\s*,/', $source, $calls, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($calls as $position => $call) {
            $table = $call[1][0];
            if ($table === '' && preg_match('/const (?:string )?' . $call[2][0] . ' = \'(\w+)\'/', $source, $constant) === 1) {
                $table = $constant[1];
            }
            $body = substr($source, $call[0][1], ($calls[$position + 1][0][1] ?? strlen($source)) - $call[0][1]);
            preg_match_all('/\$\w+->(?!foreign|index|unique|drop|primary|after|references|on\b)\w+\(\s*(?:column:\s*)?\'(\w+)\'/', $body, $names);
            foreach ($table === '' ? [] : $names[1] as $name) {
                $columns[$table][$name] = true;
            }
        }
    }

    /** @param array<string, array<string, true>> $columns */
    private static function ofAModel(string $source, array &$columns): void
    {
        if (preg_match('/^namespace ([^;]+);/m', $source, $namespace) !== 1 || preg_match('/^(?:final )?class (\w+)/m', $source, $name) !== 1) {
            return;
        }
        $class = $namespace[1] . '\\' . $name[1];
        if (!is_subclass_of($class, Model::class)) {
            return;
        }
        $defaults = (new ReflectionClass($class))->getDefaultProperties();
        $table = $defaults['table'] ?? Str::snake(Str::pluralStudly($name[1]));
        foreach ([...$defaults['fillable'], ...array_keys($defaults['casts'])] as $column) {
            $columns[$table][$column] = true;
        }
    }
}
