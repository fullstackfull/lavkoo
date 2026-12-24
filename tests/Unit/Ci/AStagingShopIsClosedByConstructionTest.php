<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * The staging shop of scripts/staging is behind a password, has no way out and holds no secret of the repository (`axis-m`:332).
 *
 * CI starts it and looks (`staging-door`, scripts/staging/check-the-door.sh). What CI cannot start is a whole shop, because the platform's
 * installation database is bought and not in the repository, so the order a whole one is built in is held here.
 */
class AStagingShopIsClosedByConstructionTest extends TestCase
{
    public function test_only_the_door_is_reached_from_outside_and_only_the_door_reaches_out(): void
    {
        $compose = Yaml::parse($this->read('scripts/staging/compose.yml'));

        $this->assertTrue($compose['networks']['inside']['internal']);
        $this->assertSame(['database' => ['inside'], 'shop' => ['inside'], 'worker' => ['inside'], 'door' => ['inside', 'outside']], array_map(static fn (array $service): array => $service['networks'], $compose['services']));
        $this->assertSame(['door'], array_keys(array_filter($compose['services'], static fn (array $service): bool => isset($service['ports']))));
        $this->assertSame(['worker', 'door'], array_keys(array_filter($compose['services'], static fn (array $service): bool => ($service['profiles'] ?? []) === ['after-the-audit'])));
    }

    public function test_a_whole_shop_is_audited_before_anybody_can_open_it_and_before_a_queued_job_can_run(): void
    {
        $steps = ['| sql', 'artisan migrate --force', 'fulfillment:sanitization-plan', 'GccStagingSeeder', 'fulfillment:outbound-audit', 'up -d --wait worker door'];
        $whole = strstr($this->read('scripts/staging/start.sh'), "echo '== the installation database'");
        $positions = array_map(static fn (string $step): int|false => strpos($whole, $step), $steps);
        $inOrder = $positions;
        sort($inOrder);

        $this->assertNotContains(false, $positions);
        $this->assertSame($inOrder, $positions);
        $this->assertStringContainsString("set -euo pipefail\n", $this->read('scripts/staging/start.sh'), 'an audit that fails must stop the start, though its answer is piped');
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function refusedStarts(): iterable
    {
        yield 'no installation database' => [[], 'needs --shop-database=FILE'];
        yield 'a file that is not there' => [['--shop-database=/nowhere/shop.sql'], 'there is no file /nowhere/shop.sql'];
        yield 'secrets inside the repository' => [['--door-only', '--state=' . __DIR__ . '/staging'], 'must be outside the repository'];
        yield 'an address that is none' => [['--door-only', '--listen=everywhere'], '--listen is an address and a port'];
        yield 'an option it does not know' => [['--open'], 'unknown option --open'];
    }

    /** @param list<string> $options */
    #[DataProvider('refusedStarts')]
    public function test_a_start_that_cannot_be_right_is_refused_before_anything_is_written(array $options, string $reason): void
    {
        $state = sys_get_temp_dir() . '/staging-' . bin2hex(random_bytes(6));
        $start = new Process(['bash', $this->path('scripts/staging/start.sh'), ...$options], env: ['STAGING_STATE' => $state]);

        $this->assertSame(1, $start->run());
        $this->assertStringContainsString($reason, $start->getErrorOutput());
        $this->assertDirectoryDoesNotExist($state);
        $this->assertDirectoryDoesNotExist(__DIR__ . '/staging');
    }

    public function test_every_secret_is_made_at_the_start_and_none_is_written_in_the_repository(): void
    {
        preg_match_all('/^(\w*(?:KEY|PASSWORD|SECRET|TOKEN)\w*)=(.*)$/m', $this->read('scripts/staging/shop.env.template'), $secrets);

        $this->assertSame(['APP_KEY' => '@KEY@', 'DB_PASSWORD' => '@DATABASE_PASSWORD@'], array_combine($secrets[1], $secrets[2]));
    }

    public function test_ci_starts_it_on_every_change_of_the_code_and_the_gate_waits_for_the_answer(): void
    {
        $jobs = Yaml::parse($this->read('.github/workflows/ci.yml'))['jobs'];

        $this->assertStringContainsString('scripts/staging/check-the-door.sh', end($jobs['staging-door']['steps'])['run']);
        $this->assertContains('staging-door', $jobs['every-gate-passed']['needs']);
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->path($file));
    }

    private function path(string $file): string
    {
        return dirname(__DIR__, 3) . '/' . $file;
    }
}
