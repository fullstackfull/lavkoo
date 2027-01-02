<?php

namespace App\Support\Database;

use Illuminate\Database\Schema\MySqlBuilder;
use PDOException;
use PDOStatement;

/**
 * Asks inside a transaction whether a table or a column is there, without fixing what that transaction can see.
 *
 * In MySQL 8 the information schema is read like any other table, so under REPEATABLE READ one question about a table before a lock leaves everything that is
 * read after the lock as old as the question: two who give the money of one order back at the same time then do not see each other. A statement that reads no
 * row fixes nothing. MariaDB has no such reading, which is why nothing of this is seen there.
 */
final class SchemaBuilderThatKeepsNoPicture extends MySqlBuilder
{
    private const NO_SUCH_TABLE = '42S02';

    public function hasTable($table): bool
    {
        return $this->connection->transactionLevel() > 0 ? $this->nothingOf(table: $table) !== null : parent::hasTable($table);
    }

    /** @return list<string> */
    public function getColumnListing($table): array
    {
        if ($this->connection->transactionLevel() === 0) {
            return parent::getColumnListing($table);
        }

        $nothing = $this->nothingOf(table: $table);

        return $nothing === null ? [] : array_map(static fn (int $at): string => $nothing->getColumnMeta($at)['name'], range(0, $nothing->columnCount() - 1));
    }

    /** No row of a table, and null where there is no such table. */
    private function nothingOf(string $table): ?PDOStatement
    {
        $question = 'select * from ' . $this->grammar->wrapTable($table) . ' limit 0 /* instead of information_schema */';
        $begun = microtime(true);
        try {
            $nothing = $this->connection->getPdo()->prepare($question);
            $nothing->execute();
        } catch (PDOException $failure) {
            return ($failure->errorInfo[0] ?? null) === self::NO_SUCH_TABLE ? null : throw $failure;
        } finally {
            // Whoever counts or times what the database is asked hears of this one too, and the note in it says what kind of question it is.
            $this->connection->logQuery(query: $question, bindings: [], time: round((microtime(true) - $begun) * 1000, 2));
        }

        return $nothing;
    }
}
