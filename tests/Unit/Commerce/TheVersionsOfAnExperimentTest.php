<?php

namespace Tests\Unit\Commerce;

use App\Models\ExperienceExperiment;
use App\Services\Commerce\ExperimentReach;
use App\Services\Commerce\ExperimentVersions;
use Illuminate\Support\Facades\DB;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The page of the experiments shows each version as a visitor meets it, and says only what was counted. */
class TheVersionsOfAnExperimentTest extends TestCase
{
    use SetsAnOperatingRule;

    public function test_a_version_keeps_what_it_does_not_change_and_version_a_takes_what_is_left(): void
    {
        [$published, $second, $third] = $this->versions(visitors: ['b' => 41]);

        $this->assertSame(['A', 'B', 'C'], [$published['letter'], $second['letter'], $third['letter']]);
        $this->assertSame([50, 30, 20], [$published['share'], $second['share'], $third['share']]);
        $this->assertSame(['title' => 'New', 'subtitle' => 'Kept'], $second['says']);
        $this->assertSame(['title'], $second['changes']);
        $this->assertSame([], $published['changes']);
    }

    public function test_the_visitors_of_version_a_are_unknown_and_not_nought(): void
    {
        [$published, $second, $third] = $this->versions(visitors: ['b' => 41]);

        $this->assertNull($published['visitors'], 'the shop marks no section for the visitors who keep the published one, so nobody knows how many they were');
        $this->assertSame([41, 0], [$second['visitors'], $third['visitors']]);
    }

    public function test_an_app_that_does_not_say_who_is_looking_is_not_one_visitor_more(): void
    {
        $this->plainTable(name: 'analytics_events', columns: 'id name visitor_id is_bot is_internal properties occurred_at');
        foreach (['one', 'two', '', ''] as $visitor) {
            DB::table('analytics_events')->insert(['name' => 'section_viewed', 'visitor_id' => $visitor, 'is_bot' => 0, 'is_internal' => 0, 'properties' => json_encode(['experiment' => 'test:b']), 'occurred_at' => now()]);
        }

        $this->assertSame(['test:b' => 2], app(ExperimentReach::class)->visitors());
    }

    /** @return list<array<string, mixed>> */
    private function versions(array $visitors): array
    {
        $this->mock(ExperimentReach::class)->shouldReceive('variantVisitors')->andReturn($visitors);
        $experiment = (new ExperienceExperiment())->forceFill(['key' => 'test', 'variants' => [
            ['key' => 'b', 'weight' => 30, 'settings' => ['title' => 'New']],
            ['key' => 'c', 'weight' => 20, 'settings' => ['subtitle' => 'Other']],
        ]]);

        return app(ExperimentVersions::class)->of(experiment: $experiment, section: ['now' => ['title' => 'Old', 'subtitle' => 'Kept']]);
    }
}
