<?php

namespace Tests\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Every way the application has of changing or removing a line of a trail that is only added to, through its model or a query built on it. Two trails keep that
 * rule, the panel's and the platform admin API's, and a way that one refuses and the other lets through would be found by neither test alone.
 */
trait TriesEveryWayToChangeALine
{
    /** @return array<string, array{0: Closure(Model, string): mixed}> each is given a line of the trail and the name of a column of it that holds a number */
    public static function waysToChangeALine(): array
    {
        return [
            'update on the line' => [static fn (Model $line): bool => $line->update(['action' => 'changed'])],
            'a changed line saved' => [static fn (Model $line): bool => $line->forceFill(['action' => 'changed'])->save()],
            'delete on the line' => [static fn (Model $line): ?bool => $line->newQuery()->findOrFail($line->getKey())->delete()],
            'destroy by id' => [static fn (Model $line): int => $line::destroy($line->getKey())],
            'increment on the line' => [static fn (Model $line, string $number): int => $line->increment($number)],
            'update on a query' => [static fn (Model $line): int => $line->newQuery()->where('action', $line->action)->update(['action' => 'changed'])],
            'update from another table on a query' => [static fn (Model $line): int => $line->newQuery()->updateFrom(['action' => 'changed'])],
            'touch on a query' => [static fn (Model $line): mixed => $line->newQuery()->touch('created_at')],
            'delete on a query' => [static fn (Model $line): mixed => $line->newQuery()->delete()],
            'delete on a query of one line' => [static fn (Model $line): mixed => $line->newQuery()->whereKey($line->getKey())->delete()],
            'forceDelete on a query' => [static fn (Model $line): mixed => $line->newQuery()->forceDelete()],
            'increment on a query' => [static fn (Model $line, string $number): int => $line->newQuery()->increment($number)],
            'increment of several columns on a query' => [static fn (Model $line, string $number): int => $line->newQuery()->incrementEach([$number => 1])],
            'decrement on a query' => [static fn (Model $line, string $number): int => $line->newQuery()->decrement($number)],
            'decrement of several columns on a query' => [static fn (Model $line, string $number): int => $line->newQuery()->decrementEach([$number => 1])],
            'upsert on a query' => [static fn (Model $line): int => $line->newQuery()->upsert([['id' => $line->getKey(), 'action' => 'changed']], ['id'], ['action'])],
            'updateOrInsert on a query' => [static fn (Model $line): bool => $line->newQuery()->updateOrInsert(['id' => $line->getKey()], ['action' => 'changed'])],
            'truncate on a query' => [static fn (Model $line): mixed => $line->newQuery()->truncate()],
            'updateOrCreate on an existing line' => [static fn (Model $line): Model => $line->newQuery()->updateOrCreate(['id' => $line->getKey()], ['action' => 'changed'])],
            'a query that updates every line through the model' => [static fn (Model $line): mixed => $line->newQuery()->get()->each->update(['action' => 'changed'])],
        ];
    }
}
