<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Schema;

/** A request to be told that something is back is kept after it was answered; everybody who asks for the requests means the open ones. */
final class StillWaiting implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (self::isKept(table: $model->getTable())) {
            $builder->whereNull($model->qualifyColumn('told_at'));
        }
    }

    /** Code that runs before its migration deletes an answered request, as it always did. */
    public static function isKept(string $table): bool
    {
        return once(static fn (): bool => Schema::hasColumn($table, 'told_at'));
    }
}
