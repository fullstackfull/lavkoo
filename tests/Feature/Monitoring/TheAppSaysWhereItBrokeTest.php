<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Ingest\AppFaultRecorder;
use App\Services\Monitoring\Operations\MonitoringConfiguration;
use App\Services\Monitoring\Support\MonitoringSettings;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsMonitoringStore;
use Tests\TestCase;

/** The owner may ask the customer app where in its code it broke. Nothing is taken before, and nothing but places in the code after. */
class TheAppSaysWhereItBrokeTest extends TestCase
{
    use BuildsMonitoringStore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildMonitoringStore();
        app(MonitoringSettings::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->dropMonitoringStore();
        parent::tearDown();
    }

    public function test_nothing_is_taken_or_asked_for_until_the_owner_switches_it_on(): void
    {
        $this->tell([$this->fault()])->assertNoContent()->assertHeaderMissing(AppFaultRecorder::HEADER);
        $this->assertSame(0, DB::table('monitoring_error_groups')->count());

        $this->switchOn();
        $this->tell([])->assertNoContent()->assertHeader(AppFaultRecorder::HEADER, 'wanted');
        $this->assertSame([], app(MonitoringConfiguration::class)->save(values: [AppFaultRecorder::SWITCH => '0'])['refused']);
        app(MonitoringSettings::class)->forget();
        $this->tell([$this->fault()])->assertHeaderMissing(AppFaultRecorder::HEADER);
        $this->assertSame(0, DB::table('monitoring_errors')->count());
    }

    public function test_one_fault_of_two_releases_is_one_line_with_both_times_and_a_solved_one_opens_again(): void
    {
        $this->switchOn();
        $this->tell([$this->fault(times: 3)]);
        DB::table('monitoring_error_groups')->update(['status' => 'resolved']);
        $this->tell([$this->fault(line: 40)], version: '1.5.0');

        $group = DB::table('monitoring_error_groups')->sole();
        $this->assertSame(['StateError', 'package:app/cart.dart', 'customer_app', 'open', 4, '1.4.2', '1.5.0'], [
            $group->exception_class, $group->file, $group->channel, $group->status, (int) $group->occurrences, $group->release, $group->last_release,
        ]);
        $this->assertSame(['android', 'android'], DB::table('monitoring_errors')->pluck('platform')->all());
        $this->assertStringContainsString('Cart.add (package:app/cart.dart:12:3)', DB::table('monitoring_errors')->value('stack_trace'));
    }

    public function test_words_people_and_anything_that_is_no_place_in_the_code_are_not_kept(): void
    {
        $this->switchOn();
        $this->tell([
            ['error' => 'Bad state: sara@example.com', 'trace' => ['Cart.add (package:app/cart.dart:1:1)']],
            ['error' => 'StateError', 'trace' => ['sara@example.com', '+966500000000', ['x']]],
            ['error' => 'StateError'],
            'words',
            ['message' => 'sara@example.com', 'user' => 7] + $this->fault(places: ['Cart.add (package:app/cart.dart:12:3)', 'https://shop.example/?token=1', 'main (dart:async)']),
        ])->assertNoContent();

        $this->assertSame("Cart.add (package:app/cart.dart:12:3)\nmain (dart:async)", DB::table('monitoring_errors')->sole()->stack_trace);
        $everything = json_encode([DB::table('monitoring_error_groups')->get(), DB::table('monitoring_errors')->get()]);
        $this->assertDoesNotMatchRegularExpression('/sara|966|token|"user_id":7/', $everything);
        foreach (['text', 7, null] as $nothing) {
            $this->tell($nothing)->assertNoContent();
        }
    }

    private function fault(int $times = 1, int $line = 12, ?array $places = null): array
    {
        return ['error' => 'StateError', 'times' => $times, 'trace' => $places ?? ['State.setState (package:flutter/src/widgets/framework.dart:1200:9)', "Cart.add (package:app/cart.dart:{$line}:3)"]];
    }

    private function tell(mixed $faults, string $version = '1.4.2')
    {
        return $this->postJson('/api/v1/app-health', ['platform' => 'android', 'app_version' => $version, 'sessions' => 1, 'crashes' => 1, 'faults' => $faults]);
    }

    private function switchOn(): void
    {
        app(MonitoringConfiguration::class)->save(values: [AppFaultRecorder::SWITCH => '1']);
        app(MonitoringSettings::class)->forget();
    }
}
