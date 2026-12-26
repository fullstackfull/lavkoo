<?php

namespace Tests\Feature\Theme;

use App\Services\Theme\SectionReadiness;
use App\Services\Theme\SectionRegistry;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The sentence of a named person, the phrases to search for, the calendar of offers and the questions by subject: what a merchant wrote is drawn, and nothing where nothing was written.
 */
class WhatAMerchantWritesOnAPageTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        $this->buildThemeWorld();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->rollBackStaffScopeMigration();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_sentence_is_drawn_with_the_name_of_who_said_it_or_not_at_all(): void
    {
        $readiness = app(SectionReadiness::class);
        foreach ([['words' => 'Said'], ['name' => 'Noura'], ['words' => ' ', 'name' => 'Noura'], ['words' => 'Said', 'name' => "\n"]] as $written) {
            $settings = $this->settings('quote', $written);
            $this->assertFalse($readiness->willRender('quote', $settings, [], []));
            $this->assertSame(SectionReadiness::NEEDS_CHOICE, $readiness->verdict('quote', $settings, [])['state']);
        }
        $whole = ['words' => 'Said <b>so</b>', 'name' => 'Noura', 'role' => 'Founder'];
        $this->assertTrue($readiness->willRender('quote', $this->settings('quote', $whole), [], []));
        $this->assertSame(SectionReadiness::READY, $readiness->verdict('quote', $this->settings('quote', $whole), [])['state']);

        $drawn = $this->drawn('quote', $whole);
        $this->assertStringContainsString('Said &lt;b&gt;so&lt;/b&gt;', $drawn);
        $this->assertStringContainsString('<figcaption><b>Noura</b><span>Founder</span></figcaption>', $drawn);
        $this->assertStringNotContainsString('--lk-panel', $drawn);
        $this->assertStringNotContainsString('lk-saying__portrait', $drawn);
        $this->assertStringContainsString('--lk-panel:#053522;--lk-ink:#FFFFFF', $this->drawn('quote', ['band_color' => '#053522', ...$whole]));
        $this->assertStringNotContainsString('--lk-panel', $this->drawn('quote', ['band_color' => '#053522', 'style' => 'plain', ...$whole]));
    }

    /** @return  array<string, mixed> */
    private function settings(string $type, array $settings): array
    {
        return app(SectionRegistry::class)->normalizeSettings($type, $settings);
    }

    /** @param  array<int, array{type: string, settings: array<string, mixed>}>  $blocks */
    private function drawn(string $type, array $settings, array $blocks = [], array $resolved = []): string
    {
        return view("theme-sections.types.{$type}", [
            's' => $this->settings($type, $settings),
            '__ready' => app(SectionReadiness::class),
            '__section' => ['uuid' => 'one'],
            'rawBlocks' => $blocks,
            'loop' => (object) ['index' => 0, 'first' => true],
            ...$resolved,
        ])->render();
    }
}
