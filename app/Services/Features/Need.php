<?php

namespace App\Services\Features;

use Closure;
use Illuminate\Support\Facades\Schema;
use Nwidart\Modules\Facades\Module;

/** Something a feature cannot work without. While it is missing the feature cannot be used, whatever its switch says. */
final readonly class Need
{
    /** @param Closure(): bool $isThere */
    private function __construct(private Closure $isThere, public string $why, public ?string $technical = null)
    {
    }

    /** The database update that brings these tables, or columns written `table.column`. */
    public static function database(string ...$names): self
    {
        return new self(
            isThere: static fn (): bool => collect($names)->every(static function (string $name): bool {
                [$table, $column] = explode('.', $name) + [1 => null];

                return $column === null ? Schema::hasTable($table) : Schema::hasTable($table) && Schema::hasColumn($table, $column);
            }),
            why: 'the_database_update_has_not_run',
            technical: implode(', ', $names),
        );
    }

    /** An add-on that is in the shop and switched on. One that carries a paper of its own says there whether it is published. */
    public static function addon(string $name): self
    {
        return new self(isThere: static fn (): bool => (bool) Module::find($name)?->isEnabled() && (!is_file(base_path("Modules/$name/Addon/info.php")) || getCheckAddonPublishedStatus(moduleName: $name)), why: 'the_add_on_is_not_installed', technical: $name);
    }

    /** A key, an account or a first line somebody has to give. Only whether it is there is ever said, never what it is. @param Closure(): bool $isThere */
    public static function given(Closure $isThere, string $why): self
    {
        return new self(isThere: $isThere, why: $why);
    }

    public function isThere(): bool
    {
        return ($this->isThere)();
    }
}
