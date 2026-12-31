<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Who may make, narrow or end a grant of the platform admin API: an operator on the server, and nothing else (GCC-20, L-15 criterion 5).
 *
 * `PlatformAdminGrantService` is the one class that writes `platform_admin_grants`, and the console commands are the only callers it has. Both halves are
 * a claim about the shape of the tree rather than about one route: a controller, a job, a listener or a seeder that called it would let a request make
 * the grant the request is then judged by, and a second writer of the table would do the same without calling anything. So the whole tree is read, and a
 * new caller is a line somebody writes here on purpose.
 */
class OnlyTheConsoleMakesAPlatformAdminGrantTest extends TestCase
{
    private const SERVICE_FILE = 'app/Services/PlatformAdmin/PlatformAdminGrantService.php';

    private const MODEL_FILE = 'app/Models/PlatformAdminGrant.php';

    /** Who uses the service, and what each one does with it: the commands of the server, and the page of the panel that gives access to the phones. */
    private const CALLERS = [
        'app/Console/Commands/PlatformAdminGrantCommand.php' => 'makes, narrows and gives back a grant',
        'app/Console/Commands/PlatformAdminRevokeCommand.php' => 'ends a grant and its sessions',
        'app/Console/Commands/PlatformAdminRevokeTokensCommand.php' => 'ends the sessions and leaves the grant',
        'app/Http/Requests/Admin/PhoneAccessRequest.php' => 'checks what the panel asks for against the rules of the service',
        'app/Services/PlatformAdmin/PhoneAccessOfThePanel.php' => 'makes, narrows and ends a grant from the panel, asked for by the owner of the shop with their password',
    ];

    /** Where code that runs lives. The tests are not walked: they call the service to prove what it refuses. */
    private const WALKED = ['app', 'bootstrap', 'config', 'database', 'Modules', 'public', 'resources/views', 'routes'];

    /** A statement that writes the table, through the query builder or through its model. */
    private const WRITES_THE_TABLE = [
        '/[\'"]platform_admin_grants[\'"]\s*\)\s*(?:->\s*(?:where\w*|when|lockForUpdate)\s*\([^;]*?\)\s*)*->\s*(?:insert\w*|update\w*|upsert|delete|increment|decrement|truncate)\s*\(/s',
        '/\bnew\s+PlatformAdminGrant\s*\(/',
        '/\bPlatformAdminGrant::(?:create|forceCreate|insert\w*|upsert|updateOrCreate|firstOrCreate|updateOrInsert|destroy|truncate)\s*\(/',
        '/\bPlatformAdminGrant::(?:query|where\w*)\s*\([^;]*?->\s*(?:create|forceCreate|insert\w*|update\w*|upsert|firstOrCreate|delete|forceDelete|increment|decrement)\s*\(/s',
        '/\$grant\s*->\s*(?:save|saveQuietly|update|updateQuietly|forceFill|fill|delete|forceDelete|push|increment|decrement)\s*\(/',
    ];

    public function test_nothing_outside_the_console_uses_the_grant_service(): void
    {
        $callers = $this->filesWhere(static fn (string $code): bool => str_contains($code, 'PlatformAdminGrantService'));

        $this->assertSame(
            array_keys(self::CALLERS),
            array_values(array_diff($callers, [self::SERVICE_FILE])),
            'a grant of the platform admin API is made by a command an operator runs on the server or by the page of the panel that asks for the password: a caller that is not one of these is a third way to make one',
        );
    }

    public function test_nothing_but_the_service_writes_the_grants_table(): void
    {
        $writers = $this->filesWhere(fn (string $code): bool => $this->writesAGrant(code: $code));

        $this->assertSame([self::SERVICE_FILE], $writers, 'a second writer of platform_admin_grants makes a grant nobody approved and nobody audited');
    }

    /** The patterns bite: each way of writing the table is recognised, and each way of reading it is not. */
    public function test_the_walk_tells_a_write_from_a_read(): void
    {
        $writes = [
            "DB::table('platform_admin_grants')->insert(['admin_id' => 7]);",
            "DB::table('platform_admin_grants')->where('admin_id', 7)->update(['level' => 2]);",
            "DB::table('platform_admin_grants')->where('admin_id', 7)->lockForUpdate()->delete();",
            'PlatformAdminGrant::create([]);',
            "PlatformAdminGrant::query()->where('admin_id', 7)->update(['level' => 2]);",
            "PlatformAdminGrant::updateOrCreate(['admin_id' => 7], ['level' => 2]);",
            '$row = new PlatformAdminGrant();',
            '$grant->forceFill([])->save();',
        ];
        $reads = [
            "DB::table('platform_admin_grants')->where('admin_id', 7)->first();",
            "PlatformAdminGrant::query()->whereKey(\$grant->getKey())->lockForUpdate()->first(); DB::table('sessions')->insert([]);",
            'PlatformAdminGrant::fingerprintOf(admin: $admin);',
            "Schema::hasTable('platform_admin_grants');",
        ];

        foreach ($writes as $statement) {
            $this->assertTrue($this->writesAGrant(code: $statement), $statement);
        }
        foreach ($reads as $statement) {
            $this->assertFalse($this->writesAGrant(code: $statement), $statement);
        }
    }

    private function writesAGrant(string $code): bool
    {
        foreach (self::WRITES_THE_TABLE as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable(string): bool $matches asked of the file's code, without its comments
     *
     * @return list<string> the files of the tree that match, from the root of the repository
     */
    private function filesWhere(callable $matches): array
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        $walked = 0;

        foreach (self::WALKED as $directory) {
            if (!is_dir("{$root}/{$directory}")) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$directory}", \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $walked++;
                $source = (string) file_get_contents($file->getPathname());

                // A cheap look first: the tree is thousands of files and only a handful name the grant at all.
                if (str_contains($source, 'PlatformAdminGrant') || str_contains($source, 'platform_admin_grants')) {
                    if ($matches($this->codeOf(source: $source))) {
                        $found[] = str_replace('\\', '/', ltrim(substr($file->getPathname(), strlen($root)), '/\\'));
                    }
                }
            }
        }

        $this->assertGreaterThan(2000, $walked, 'the walk read the tree');
        $this->assertFileExists("{$root}/" . self::MODEL_FILE);
        sort($found);

        return $found;
    }

    /** The code of a file without its comments: a docblock that names the service is not a caller of it. */
    private function codeOf(string $source): string
    {
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
