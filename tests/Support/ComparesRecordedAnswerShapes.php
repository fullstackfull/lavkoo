<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Comparing one answer against the shape committed beside it, and recording it when asked to.
 *
 * The rule, the message and the engine question are here rather than copied into each suite that drives a subset of
 * one contract: two copies of a comparison are two comparisons, and the one nobody updated is the one that passes.
 *
 * @see RecordsAnswerShapes which turns an answer into a shape
 */
trait ComparesRecordedAnswerShapes
{
    use RecordsAnswerShapes;

    /**
     * @param string $directory where the contract lives, relative to the application root
     * @param string $updateVariable the environment variable that regenerates it
     * @param string $carryOver what somebody has to do in the app repository after a regeneration
     * @param bool $record whether a regeneration run may write the contract FROM this answer. A suite that drives a
     *     recorded answer a SECOND way -- the same endpoint asked differently, to show the two agree -- passes false,
     *     because otherwise whichever of the two ran last would be the committed contract and the comparison would be
     *     a comparison of an answer against itself.
     */
    protected function assertAnswerIsTheRecordedShape(
        TestResponse $answer,
        string $name,
        string $endpoint,
        string $directory,
        string $updateVariable,
        string $carryOver,
        bool $record = true,
    ): void {
        $this->assertSame(200, $answer->status(), "{$endpoint} must answer before its shape means anything: " . substr((string) $answer->getContent(), 0, 300));

        $shape = $this->shapeOf($answer->json());

        // **A REFUSAL IS NOT A CONTRACT, and 200 does not tell them apart on this API.** Several of these controllers
        // validate their input and answer `{"errors": [...]}` with a status of 200, so a case that asserted only the
        // status recorded the refusal as the shape the app was written against -- which is what `wallet-list` and
        // `loyalty-list` recorded the first time they were taken, because both REQUIRE `limit` and `offset` and the
        // addresses had neither. The contract then said nothing about the lists and the app's own record of them was
        // a record of an error. So an answer whose shape is nothing but an errors block is refused here.
        $this->assertNotSame(
            ['errors'],
            array_keys(is_array($shape) ? $shape : []),
            "{$endpoint} answered a refusal rather than its content: " . substr((string) $answer->getContent(), 0, 300)
                . '. A shape recorded from a refusal is a contract about nothing.',
        );
        $file = base_path($directory . '/' . $name . '.json');

        if ($record && getenv($updateVariable)) {
            $this->assertTrue($this->onTheEngineThePlatformRunsOn(), 'a shape is recorded on the engine the platform runs on: run the update with -c phpunit.mysql.xml');
            file_put_contents($file, json_encode(['endpoint' => $endpoint, 'shape' => $shape], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }

        $this->assertFileExists($file, "no recorded shape for {$endpoint}; regenerate with {$updateVariable}=1");
        $recorded = json_decode((string) file_get_contents($file), true);
        $drift = "the answer of {$endpoint} is no longer the shape the app was written against. Read the difference above key by key,"
            . " say which screen of the app reads the key that moved, then regenerate with {$updateVariable}=1 against"
            . ' phpunit.mysql.xml and ' . $carryOver;

        if ($this->onTheEngineThePlatformRunsOn()) {
            $this->assertSame($this->pathsOf($recorded['shape']), $this->pathsOf($shape), $drift);
        } else {
            $this->assertSame($this->keysOf($recorded['shape']), $this->keysOf($shape), $drift . ' (keys only: see the note on the engine.)');
        }

        $this->assertSame($endpoint, $recorded['endpoint'], 'the recorded file names the endpoint it belongs to');
    }

    /**
     * Whether this run is on the engine the platform runs on, and so whether the LEAF TYPES of an answer are the ones
     * a device gets.
     *
     * Part of the shape of an answer belongs to the engine and not to the code: `orders.currency_rate` is a DECIMAL,
     * so MySQL and MariaDB hand PHP the string '1.000000' and SQLite hands it the integer 1. The types are therefore
     * recorded and checked on the real engine, and the SQLite run -- which is the whole suite, on every push --
     * checks the KEYS, which are the code's own and are the half a rename or a dropped field moves. The seller
     * contract was made red by exactly this difference after its files were first recorded on SQLite.
     */
    protected function onTheEngineThePlatformRunsOn(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * The key paths of a shape without the type at each leaf.
     *
     * @param mixed $shape
     * @return list<string>
     */
    protected function keysOf($shape): array
    {
        return array_map(
            static fn (string $path): string => str_contains($path, ': ') ? substr($path, 0, strrpos($path, ': ')) : $path,
            $this->pathsOf($shape),
        );
    }
}
