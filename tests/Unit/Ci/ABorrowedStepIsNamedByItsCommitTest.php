<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/** A tag of somebody else's repository can be moved to other code; a commit cannot. The steps GitHub publishes itself keep their tags. */
class ABorrowedStepIsNamedByItsCommitTest extends TestCase
{
    public function test_every_step_of_somebody_else_is_named_by_its_commit_and_says_its_version(): void
    {
        $asked = 0;
        foreach (glob(__DIR__ . '/../../../.github/workflows/*.yml') as $file) {
            preg_match_all('/^\s*-?\s*uses:\s*(?!actions\/|github\/|\.\/)(\S+)(.*)$/m', (string) file_get_contents($file), $steps, PREG_SET_ORDER);
            foreach ($steps as [, $step, $version]) {
                $asked++;
                $this->assertMatchesRegularExpression('/^[\w.-]+\/[\w.\/-]+@[0-9a-f]{40}$/', $step, basename($file));
                $this->assertMatchesRegularExpression('/^\s+# v?\d+\.\d+/', $version, basename($file) . ": {$step}");
            }
        }

        $this->assertGreaterThan(0, $asked);
    }
}
