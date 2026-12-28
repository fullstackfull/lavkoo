<?php

namespace Tests\Unit\Localization;

use App\Services\Monitoring\RemedyInWords;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** The line that repairs a reading is written by the server in English. Whoever opens the page is told in his own language what kind of work it is and whose. */
class WhatHasToBeDoneOnTheServerIsToldToItsReaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        session()->put('local', 'sa');
    }

    public function test_every_line_of_the_monitoring_is_told_in_arabic(): void
    {
        $lines = [];
        foreach ((new Finder())->files()->in(app_path('Services/Monitoring'))->name('*.php') as $file) {
            preg_match_all("~remedy: *'((?:[^'\\\\]|\\\\.)+)'~", $file->getContents(), $found);
            array_push($lines, ...$found[1]);
        }
        $this->assertGreaterThan(40, count($lines));

        $general = translate('give_these_lines_to_whoever_looks_after_the_server');
        foreach ($lines as $line) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) RemedyInWords::of(remedy: $line), $line);
        }
        $this->assertLessThan(count($lines) / 5, count(array_filter($lines, static fn (string $line): bool => RemedyInWords::of(remedy: $line) === $general)));
    }

    #[DataProvider('kinds')]
    public function test_the_kind_of_work_is_known(string $line, string $key): void
    {
        $this->assertSame(translate($key), RemedyInWords::of(remedy: $line));
    }

    public static function kinds(): array
    {
        return [
            'the tasks of the server' => ['Gauges are sampled by `php artisan monitoring:flush`, scheduled every minute.', 'the_server_has_to_do_its_tasks_every_minute_have_that_looked_at'],
            'a copy' => ['Add php artisan monitoring:backup-recorded as the last line of whatever script takes the backup.', 'let_the_script_that_makes_the_copy_report_here_when_it_is_done'],
            'a release' => ['Add `php artisan monitoring:deploy-recorded` as the last step of the deploy script.', 'let_the_last_step_of_a_release_report_here'],
            'a step of the database' => ['php artisan migrate --path=database/prepared/one.php', 'a_step_of_the_database_is_missing_have_it_run'],
            'a gauge of a machine' => ['On bare metal these appear once the platform driver is loaded: modprobe coretemp', 'only_a_machine_of_its_own_has_this_gauge_a_rented_one_cannot_show_it_and_nothing_is_wrong'],
            'a setting' => ['MONITORING_ENABLED=true', 'this_is_set_in_the_settings_of_the_server'],
            'new code' => ['Register one Http::globalMiddleware in MonitoringServiceProvider::boot().', 'this_needs_new_code_give_these_lines_to_the_developer'],
        ];
    }

    public function test_where_nothing_has_to_be_done_nothing_is_said(): void
    {
        $this->assertNull(RemedyInWords::of(remedy: null));
        $this->assertNull(RemedyInWords::of(remedy: ' '));
    }

    public function test_the_fold_says_it_first_and_keeps_the_line_of_the_server(): void
    {
        $this->blade('<x-mon.server-says remedy="php artisan search:reindex-products" />')
            ->assertSeeInOrder([translate('have_the_index_of_the_search_written_anew'), 'php artisan search:reindex-products']);
    }

    public function test_a_line_of_a_table_says_it_first_as_well(): void
    {
        $line = 'php artisan migrate --path=database/prepared/one.php';

        $this->blade('<x-mon.table :columns="$columns" :rows="$rows" />', ['columns' => ['A', 'B'], 'rows' => [['one', ['text' => '7', 'more' => $line, 'how' => RemedyInWords::of(remedy: $line)]]]])
            ->assertSeeInOrder([translate('a_step_of_the_database_is_missing_have_it_run'), $line]);
    }
}
