<?php

namespace Tests\Support\Structure;

use Illuminate\Database\Connection;
use RuntimeException;

/**
 * A structure-only SQL file of a real database (`mysqldump --no-data`), read so that nothing but tables can come out of it (`m:491`, `m:927`).
 *
 * A file that carries a row, or anything that is not a table, is refused WHOLE before a single statement runs: such a file is somebody's
 * data, and it has no business in a test database. The counter of each table (`AUTO_INCREMENT=81234`) is left out, because it says how many
 * orders the store has had and because the tests expect their first order to be the first.
 */
final class StructureFile
{
    /** What `mysqldump` writes around the tables; it is read past and never run. */
    private const READ_PAST = '/^(?:SET\s|DROP\s+TABLE\s+IF\s+EXISTS\s+`[^`]+`$)/i';

    private const A_TABLE = '/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`\s*\(/i';

    /** @param array<string, string> $tables name => its CREATE TABLE statement */
    private function __construct(private readonly array $tables)
    {
    }

    public static function read(string $path): self
    {
        $sql = is_file($path) ? (string) file_get_contents($path) : throw new RuntimeException("The structure file {$path} does not exist.");
        $tables = [];

        foreach (self::statements($sql) as $statement) {
            if (preg_match(self::READ_PAST, $statement) === 1) {
                continue;
            }
            if (preg_match(self::A_TABLE, $statement, $match) !== 1 || preg_match('/\)[^)]*\bSELECT\b/i', self::withoutTexts($statement)) === 1) {
                throw new RuntimeException('The structure file is refused: it may hold tables only, and it holds a statement that begins "' . substr((string) preg_replace('/\s+/', ' ', $statement), 0, 24) . '". Export it again without rows (scripts/deploy/export-structure.sh).');
            }
            $tables[$match[1]] = (string) preg_replace('/\)([^)\'"]*)\sAUTO_INCREMENT=\d+/i', ')$1', $statement);
        }

        return $tables === [] ? throw new RuntimeException('The structure file is refused: it names no table.') : new self($tables);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->tables);
    }

    public function buildIn(Connection $connection): void
    {
        $connection->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($this->tables as $create) {
                $connection->unprepared($create);
            }
        } finally {
            $connection->statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /**
     * The statements of a dump: comments left out, one written for a version of the engine read as the statement it hides, and no semicolon inside a text taken for an end.
     *
     * @return list<string>
     */
    private static function statements(string $sql): array
    {
        $statements = [];
        $current = '';
        $pattern = '/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"|`[^`]*`|\/\*M!\d+\\\\-[^\n]*\*\/|\/\*(?:M?!\d*)?|\*\/|(?:--[ \t\r\n]|#)[^\n]*|;|[^\'"`\/*#;-]+|./s';
        preg_match_all($pattern, $sql, $tokens);

        $inComment = false;
        foreach ($tokens[0] as $token) {
            if ($token === '*/') {
                $inComment = false;
            } elseif ($inComment) {
                continue;
            } elseif (str_starts_with($token, '/*') && str_ends_with($token, '*/')) {
                continue; // The line with which MariaDB's mysqldump tells its own client to refuse shell commands.
            } elseif (str_starts_with($token, '/*')) {
                $inComment = $token === '/*';
            } elseif ($token === ';') {
                $statements[] = trim($current);
                $current = '';
            } elseif (preg_match('/^(?:--[ \t\r\n]|#)/', $token) !== 1) {
                $current .= $token;
            }
        }
        $statements[] = trim($current);

        return array_values(array_filter($statements, static fn (string $statement): bool => $statement !== ''));
    }

    private static function withoutTexts(string $statement): string
    {
        return (string) preg_replace('/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|`[^`]*`/s', '', $statement);
    }
}
