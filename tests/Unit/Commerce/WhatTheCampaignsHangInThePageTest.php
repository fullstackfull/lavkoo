<?php

namespace Tests\Unit\Commerce;

use App\Models\ExperienceCampaign;
use App\Services\Commerce\CampaignCalendar;
use Tests\TestCase;

/** The head of the campaigns says what a customer sees now. It must say what the shop shows: one winner in a place, the higher priority, then the older. */
class WhatTheCampaignsHangInThePageTest extends TestCase
{
    public function test_every_campaign_is_in_exactly_one_state(): void
    {
        $campaigns = collect([
            $this->campaign(id: 1, status: 'active', from: '-1 day', to: '+1 day'),
            $this->campaign(id: 2, status: 'scheduled', from: '+2 days', to: '+4 days'),
            $this->campaign(id: 3, status: 'active', from: '-4 days', to: '-2 days'),
            $this->campaign(id: 4, status: 'paused', from: '-1 day', to: '+1 day'),
            $this->campaign(id: 5, status: 'draft'),
            $this->campaign(id: 6, status: 'ended'),
        ]);

        $this->assertSame(['live' => 1, 'coming' => 1, 'paused' => 1, 'draft' => 1, 'over' => 2], CampaignCalendar::count(campaigns: $campaigns));
    }

    public function test_two_campaigns_in_one_place_show_the_higher_priority_and_then_the_older(): void
    {
        $campaigns = collect([
            $this->campaign(id: 9, status: 'active', priority: 40, slots: ['hero', 'top']),
            $this->campaign(id: 7, status: 'active', priority: 40, slots: ['hero']),
            $this->campaign(id: 5, status: 'active', priority: 10, slots: ['hero', 'bottom']),
            $this->campaign(id: 1, status: 'paused', priority: 99, slots: ['middle']),
        ]);
        $seen = CampaignCalendar::seenNow(campaigns: $campaigns);

        $this->assertEqualsCanonicalizing(['hero', 'top', 'bottom'], array_keys($seen));
        $this->assertSame([7, 9, 5], [$seen['hero']['campaign']->id, $seen['top']['campaign']->id, $seen['bottom']['campaign']->id]);
    }

    public function test_the_days_carry_what_runs_and_what_comes_and_nothing_that_waits_for_a_hand(): void
    {
        $days = CampaignCalendar::daysOf(campaigns: collect([
            $this->campaign(id: 1, status: 'active', slots: ['hero']),
            $this->campaign(id: 2, status: 'scheduled', from: '+2 days', to: '+4 days', slots: ['hero']),
            $this->campaign(id: 3, status: 'draft', slots: ['hero']),
        ]));

        $this->assertSame([1, 2], array_map(static fn (array $one): int => $one['campaign']->id, $days['places']['hero']));
        $this->assertSame([true, false], array_column($days['places']['hero'], 'isSeen'));
        $this->assertSame([0.0, 100.0], [$days['places']['hero'][0]['from'], $days['places']['hero'][0]['to']]);
        $this->assertGreaterThan($days['today'], $days['places']['hero'][1]['from']);
    }

    /** A banner keeps its title and its picture in its first block; a form that read the section alone emptied both when it was saved again. */
    public function test_what_a_banner_says_is_read_from_its_first_block(): void
    {
        $section = ['type' => 'promotional_banner', 'settings' => ['columns' => 2], 'blocks' => [['settings' => ['title' => 'Eid', 'image' => '/eid.webp', 'subtitle' => '']]]];

        $this->assertSame(['columns' => 2, 'title' => 'Eid', 'image' => '/eid.webp'], CampaignCalendar::saidBy(section: $section));
        $this->assertSame('/eid.webp', CampaignCalendar::pictureOf(section: $section));
        $this->assertNull(CampaignCalendar::pictureOf(section: ['type' => 'spacer', 'settings' => ['height' => 20]]));
    }

    /** @param list<string> $slots */
    private function campaign(int $id, string $status, ?string $from = null, ?string $to = null, int $priority = 30, array $slots = []): ExperienceCampaign
    {
        return (new ExperienceCampaign())->forceFill([
            'id' => $id, 'name' => "Campaign $id", 'status' => $status, 'page' => 'home', 'priority' => $priority,
            'starts_at' => $from === null ? null : now()->modify($from), 'ends_at' => $to === null ? null : now()->modify($to),
            'overrides' => array_map(static fn (string $slot): array => ['slot' => $slot, 'section' => ['type' => 'spacer', 'settings' => []]], $slots),
        ]);
    }
}
