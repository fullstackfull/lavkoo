<?php

namespace Tests\Feature\SellerCenter;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The settings promise "minutes left when the countdown turns amber" and "turns red", and the countdown of a seller did neither. */
class TheCountdownTurnsAsItWasSetTest extends TestCase
{
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 12:00:00');
        $this->operatingRule(key: 'ops_sla_closing_minutes', value: 90);
        $this->operatingRule(key: 'ops_sla_soon_minutes', value: 300);
    }

    /** @return array<string, array{int, string}> */
    public static function hours(): array
    {
        return ['over' => [-1, 'is-late'], 'red' => [90, 'is-closing'], 'amber' => [91, 'is-soon'], 'amber still' => [300, 'is-soon'], 'within the day' => [301, 'is-near'], 'far' => [1440, '']];
    }

    #[DataProvider('hours')]
    public function test_an_hour_wears_the_state_the_policy_gives_it(int $minutes, string $state): void
    {
        $clock = view('seller-views.partials._due', ['at' => now()->addMinutes($minutes)])->render();

        $this->assertMatchesRegularExpression('/<time class="k-due ' . $state . '"/', $clock);
        preg_match('/data-k-until="([^"]+)"/', $clock, $words);
        $counts = json_decode(html_entity_decode($words[1]), true);
        $this->assertSame([90, 300], [$counts['closing'], $counts['soon']], 'the page goes on by the same two figures');
    }

    /** What the page counts on with is what it was drawn with. */
    public function test_every_state_of_the_clock_has_a_tone_and_is_kept_up_by_the_page(): void
    {
        $script = (string) file_get_contents(resource_path('assets/lavkoo-panels/areas/centre.js'));
        $sheet = (string) file_get_contents(public_path('assets/lavkoo-panels/css/areas/centre.css'));

        foreach (['is-late', 'is-closing', 'is-soon', 'is-near'] as $state) {
            $this->assertStringContainsString("'{$state}'", $script);
        }
        $this->assertStringContainsString('.k-due.is-soon b{color:var(--p-warn)}', $sheet);
        $this->assertStringContainsString('.k-due:is(.is-closing,.is-late) b{color:var(--p-bad)}', $sheet);
    }
}
