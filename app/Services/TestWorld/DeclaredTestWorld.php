<?php

namespace App\Services\TestWorld;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Whether the database that is connected was declared to be the test world, which is what every command that fills or empties one asks before its first row.
 *
 * Three answers have to agree: the application calls itself a disposable environment, the server names one database as its test world (`LAVKOO_TEST_WORLD`), and
 * that is the very database it is connected to, under a name of the test databases. A server nobody declared anything about is refused.
 */
final class DeclaredTestWorld
{
    public const VARIABLE = 'LAVKOO_TEST_WORLD';

    private const DISPOSABLE_ENVIRONMENTS = ['staging', 'testing', 'local'];

    private const NAME_OF_A_TEST_DATABASE = '/^lavkoo_[a-z0-9_]+$/';

    public function __construct(private readonly Application $application)
    {
    }

    /** @throws RuntimeException with the reason */
    public function assertConnected(): void
    {
        $refusal = $this->refusal(environment: (string) $this->application->environment(), declared: (string) config('test_world.database'), connected: (string) DB::connection()->getDatabaseName());

        if ($refusal !== null) {
            throw new RuntimeException($refusal);
        }
    }

    /** Why this is not the test world, or null when it is. */
    public function refusal(string $environment, string $declared, string $connected): ?string
    {
        return match (true) {
            !in_array($environment, self::DISPOSABLE_ENVIRONMENTS, true) => "Refused: the environment is '{$environment}'. A test world is made only in " . implode(', ', self::DISPOSABLE_ENVIRONMENTS) . '.',
            $declared === '' => 'Refused: no database is declared to be a test world. Name it in ' . self::VARIABLE . '.',
            $declared !== $connected => "Refused: the test world is '{$declared}', and the database that is connected is '{$connected}'.",
            preg_match(self::NAME_OF_A_TEST_DATABASE, $connected) !== 1 => "Refused: '{$connected}' is not the name of a test database (lavkoo_ and a word).",
            default => null,
        };
    }
}
