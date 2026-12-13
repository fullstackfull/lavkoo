<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The storefront-flag ALTER is measured on every engine this programme runs, and the figures are the ones a job took (M2-V4, `axis-m`:993).
 *
 * The criterion asks for the ALTER time on EVERY engine in use. What made it MISSING was not the absence of a figure -- the runbook carried
 * one for MySQL 8.0.46 -- but that the engine the pilot server runs had never been run with the migration at all. A figure for one engine
 * reads as the answer and is half of it.
 *
 * So this is the shape of the claim rather than the claim itself: every engine the workflow starts a database on must be an engine the
 * measurement job measures, the measurement must be of the column the migration really adds, on the shape the runbook names, and the
 * runbook's table must carry a figure for each engine with the job it was read in. Add a third engine to CI and this fails until it is
 * measured too, which is what "every engine in use" has to mean to survive the next engine.
 *
 * **Its limit, stated rather than implied:** the table it measures is built to the shape of this platform's `products`, not restored from
 * it. The structure-only copy of the real Saudi schema is P0-C and is not available to this programme; `axis-m`:857 and `axis-m`:994 are the
 * criteria that need it and they stay MISSING. What a measurement of this shape answers is the ENGINE's half of the question -- whether
 * adding this column rewrites 200,000 rows -- which is what an operator scheduling the ALTER has to know.
 */
class TheAlterTimeIsMeasuredOnEveryEngineInUseTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    private const SCRIPT = 'docs/gcc/tools/measure_alter_time_on_this_engine.php';

    private const RUNBOOK = 'docs/gcc/STOREFRONT_FLAG_RUNBOOK.md';

    private const MIGRATION = 'database/migrations/2026_11_25_100000_add_storefront_country_to_products.php';

    private const JOB = 'alter-time-measurement';

    /** The heading of the runbook section the figures live under. */
    private const SECTION = '## What the ALTER costs on each engine in use';

    public function test_every_engine_the_workflow_starts_a_database_on_is_an_engine_the_measurement_measures(): void
    {
        $workflow = Yaml::parse($this->read(self::WORKFLOW));

        $started = [];
        foreach ($workflow['jobs'] as $jobId => $job) {
            if ($jobId === self::JOB) {
                continue;
            }
            foreach ($this->imagesOf($job) as $image) {
                $started[$image] = $image;
            }
        }

        $this->assertNotEmpty($started, 'no job in the workflow starts a database, so this guard proved nothing');

        $measured = $this->imagesOf($workflow['jobs'][self::JOB] ?? []);

        $this->assertSame(
            [],
            array_values(array_diff($started, $measured)),
            'These engine images are started by a CI job and are not measured by ' . self::JOB . ", so the ALTER time is not known on every\n"
            . "engine in use. Add the image to that job's matrix and record its figure in " . self::RUNBOOK . '.',
        );
    }

    public function test_the_measurement_job_runs_the_script_and_is_asked_for_rather_than_run_on_every_change(): void
    {
        $workflow = Yaml::parse($this->read(self::WORKFLOW));
        $job = $workflow['jobs'][self::JOB] ?? null;

        $this->assertNotNull($job, self::JOB . ' is no longer a job of ' . self::WORKFLOW);
        $this->assertStringContainsString('inputs.measure_alter_time', (string) ($job['if'] ?? ''), self::JOB . ' no longer waits to be asked for, so every pull request pays for 200,000 rows on two engines.');
        $this->assertArrayHasKey('measure_alter_time', $workflow['on']['workflow_dispatch']['inputs'], 'the workflow takes no measure_alter_time input, so the job can never be asked for.');

        $steps = implode("\n", array_map(static fn (array $step): string => (string) ($step['run'] ?? ''), $job['steps'] ?? []));
        $this->assertStringContainsString(self::SCRIPT, $steps, self::JOB . ' no longer runs ' . self::SCRIPT . ', so whatever it reports is not this measurement.');
    }

    public function test_the_column_measured_is_the_column_the_migration_adds(): void
    {
        $migration = $this->read(self::MIGRATION);
        $column = $this->theColumnMeasured();

        $this->assertSame(1, preg_match("/private const COLUMN = '([a-z_]+)'/", $migration, $named), 'the migration no longer names the column it adds in one place');
        $this->assertStringContainsString($named[1], $column, 'the measurement times a different column from the one the migration adds');

        // The four facts of the migration's own column: char, two characters, the Saudi default, and the byte-for-byte collation.
        $this->assertMatchesRegularExpression('/\bCHAR\(2\)/i', $column, 'the measured column is not the char(2) the migration adds');
        $this->assertStringContainsString("DEFAULT 'SA'", $column, "the measured column does not carry the migration's 'SA' default, and a default is most of what makes this ALTER instant or not");
        $this->assertStringContainsString('ascii_bin', $column, 'the measured column is not the ascii_bin the migration adds, and the collation is part of what the engine has to write');
        $this->assertStringContainsString('NOT NULL', $column, 'the measured column is nullable where the migration adds it NOT NULL');
    }

    public function test_the_shape_measured_is_the_shape_the_runbook_names(): void
    {
        $runbook = $this->read(self::RUNBOOK);
        $section = $this->theSection($runbook);

        foreach ([
            'ROWS_THE_RUNBOOK_MEASURED' => '/([\d,]+) rows/',
            'COLUMNS_THE_RUNBOOK_MEASURED' => '/(\d+) columns/',
            'INDEXES_THE_RUNBOOK_MEASURED' => '/(\d+) indexes/',
        ] as $constant => $pattern) {
            $this->assertSame(1, preg_match($pattern, $section, $named), "the runbook section no longer names the figure {$constant} is checked against");
            $this->assertSame(
                $this->constantOfTheScript($constant),
                (int) str_replace(',', '', $named[1]),
                "{$constant} in " . self::SCRIPT . ' and the shape ' . self::RUNBOOK . ' records have drifted apart, so one of the two is describing a measurement that was never taken.',
            );
        }
    }

    public function test_the_runbook_carries_a_figure_for_each_engine_measured_and_says_which_job_read_it(): void
    {
        $section = $this->theSection($this->read(self::RUNBOOK));
        $workflow = Yaml::parse($this->read(self::WORKFLOW));

        foreach ($this->enginesOf($workflow['jobs'][self::JOB]) as $engine) {
            $row = $this->rowNaming($section, $engine);
            $this->assertNotNull($row, "{$engine} is measured by the job and " . self::RUNBOOK . " carries no row for it, so its figure is nowhere a reader can find it.");
            $this->assertMatchesRegularExpression('/run \d{6,}/', $row, "the {$engine} row names no run, so the figure cannot be checked against the log it came from");
            $this->assertMatchesRegularExpression('/job \d{6,}/', $row, "the {$engine} row names no job id, and a run id alone does not say which engine's log holds the figure");
        }
    }

    public function test_the_three_measurements_the_script_takes_are_the_three_the_runbook_reports(): void
    {
        $script = $this->read(self::SCRIPT);
        $section = $this->theSection($this->read(self::RUNBOOK));

        $this->assertSame(1, preg_match('/const MEASUREMENTS = \[(.*?)\];/s', $script, $block), 'the script no longer declares what it measures in one place');

        $this->assertSame(
            3,
            preg_match_all("/'([^']+)' =>/", $block[1], $named),
            'the script no longer takes three readings: the operator\'s own statement, whether the engine can do it instantly, and what a rebuild costs.',
        );

        foreach ($named[1] as $measurement) {
            $this->assertStringContainsString($measurement, $section, "the runbook reports no `{$measurement}` figure, so one of the three readings is taken and never written down");
        }
    }

    /** @return list<string> the engine labels of the measurement job's matrix */
    private function enginesOf(array $job): array
    {
        return array_values($job['strategy']['matrix']['engine'] ?? []);
    }

    /** @return list<string> every database image a job starts, with the matrix expanded, so `${{ matrix.image }}` is read as the images it stands for */
    private function imagesOf(array $job): array
    {
        $declared = $job['services']['mysql']['image'] ?? null;
        if ($declared === null) {
            return [];
        }

        if (!str_contains((string) $declared, '${{')) {
            return [(string) $declared];
        }

        $images = [];
        foreach ($job['strategy']['matrix']['include'] ?? [] as $include) {
            if (isset($include['image'])) {
                $images[] = (string) $include['image'];
            }
        }

        return array_values(array_unique($images));
    }

    private function theColumnMeasured(): string
    {
        $script = $this->read(self::SCRIPT);
        $this->assertSame(1, preg_match('/const THE_COLUMN = "(.*?)";/s', $script, $named), 'the script no longer names the column it adds in one place');

        return $named[1];
    }

    private function constantOfTheScript(string $constant): int
    {
        $script = $this->read(self::SCRIPT);
        $this->assertSame(1, preg_match("/const {$constant} = (\d+);/", $script, $named), "the script no longer declares {$constant}");

        return (int) $named[1];
    }

    /** The runbook's measurement section, up to the next heading of the same level. */
    private function theSection(string $runbook): string
    {
        $this->assertSame(
            1,
            preg_match('/' . preg_quote(self::SECTION, '/') . '.*?(?=\n## |\z)/s', $runbook, $section),
            'the runbook no longer carries the section "' . self::SECTION . '", so the figures this guard checks are not where it reads them',
        );

        return $section[0];
    }

    private function rowNaming(string $section, string $engine): ?string
    {
        foreach (explode("\n", $section) as $line) {
            if (str_starts_with(trim($line), '|') && str_contains($line, $engine)) {
                return $line;
            }
        }

        return null;
    }

    private function read(string $path): string
    {
        $full = dirname(__DIR__, 3) . '/' . $path;
        $this->assertFileExists($full);

        return (string) file_get_contents($full);
    }
}
