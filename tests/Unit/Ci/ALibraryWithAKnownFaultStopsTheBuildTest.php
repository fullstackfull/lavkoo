<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

class ALibraryWithAKnownFaultStopsTheBuildTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function test_a_high_or_critical_fault_stops_the_build_and_a_lower_one_is_told(): void
    {
        $this->assertSame(1, $this->ask($this->report('high'))->getExitCode());
        $this->assertSame(1, $this->ask($this->report('critical'))->getExitCode());

        foreach (['medium', 'low', null] as $grade) {
            $answer = $this->ask($this->report($grade));
            $this->assertSame(0, $answer->getExitCode());
            $this->assertStringContainsString('acme/library', $answer->getOutput());
        }
    }

    public function test_no_fault_passes_and_no_report_does_not(): void
    {
        $this->assertSame(0, $this->ask('{"advisories": [], "abandoned": []}')->getExitCode());
        $this->assertSame(2, $this->ask('')->getExitCode());
        $this->assertSame(2, $this->ask('The network is down')->getExitCode());
    }

    public function test_a_composer_that_names_no_grades_did_not_check(): void
    {
        $this->assertSame(2, $this->ask('{"advisories": {"acme/library": [{"advisoryId": "PKSA-1", "title": "A fault"}]}}')->getExitCode());
        $this->assertSame(1, $this->ask($this->report('High'))->getExitCode());
    }

    public function test_an_exception_has_a_reason_and_ends_on_its_day(): void
    {
        $exception = ['advisory' => 'PKSA-1', 'package' => 'acme/library', 'reason' => 'the part is not used', 'until' => '2027-01-31'];

        $this->assertSame(0, $this->ask($this->report('high'), [$exception], today: '2027-01-31')->getExitCode());
        $this->assertSame(1, $this->ask($this->report('high'), [$exception], today: '2027-02-01')->getExitCode());
        $this->assertSame(1, $this->ask($this->report('high'), [['advisory' => 'PKSA-2'] + $exception], today: '2027-01-01')->getExitCode());
        $this->assertSame(2, $this->ask($this->report('high'), [['reason' => ' '] + $exception])->getExitCode());
        $this->assertSame(2, $this->ask($this->report('high'), [['until' => 'later'] + $exception])->getExitCode());
    }

    public function test_the_check_runs_every_day_and_on_every_change_and_deploys_nothing(): void
    {
        $text = (string) file_get_contents(self::ROOT . '/.github/workflows/libraries.yml');
        $workflow = Yaml::parse($text);

        $this->assertArrayHasKey('pull_request', $workflow['on']);
        $this->assertNotEmpty($workflow['on']['schedule']);
        $this->assertSame(['contents' => 'read'], $workflow['permissions']);
        $this->assertStringContainsString('php scripts/ci/library-advisories.php', $text);
        $this->assertDoesNotMatchRegularExpression('/secrets\.|deploy\.|ssh|rsync|docker|artisan|composer (install|update)/i', $text);
    }

    private function report(?string $grade): string
    {
        return json_encode(['advisories' => ['acme/library' => [['advisoryId' => 'PKSA-1', 'severity' => $grade, 'title' => 'A fault']]]], JSON_THROW_ON_ERROR);
    }

    /** @param list<array<string, string>> $exceptions */
    private function ask(string $report, array $exceptions = [], string $today = '2026-12-30'): Process
    {
        $list = tempnam(sys_get_temp_dir(), 'exceptions');
        file_put_contents($list, json_encode($exceptions, JSON_THROW_ON_ERROR));

        try {
            $process = new Process([PHP_BINARY, self::ROOT . '/scripts/ci/library-advisories.php', "--exceptions={$list}", "--today={$today}"], input: $report);
            $process->run();

            return $process;
        } finally {
            unlink($list);
        }
    }
}
