<?php

namespace Tests\Feature\Theme;

use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Services\Theme\Experience\ExperienceStyles;
use App\Services\Theme\Experience\SearchExamples;
use App\Services\Theme\OfferCalendar;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\SectionReadiness;
use App\Services\Theme\SectionRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Mockery;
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

    public function test_phrases_a_merchant_wrote_stand_before_what_customers_searched_for_and_carry_no_number(): void
    {
        $phrases = [$this->card('phrase', ['text' => 'Gifts', 'link' => '/gifts']), $this->card('phrase', ['text' => ' Serum ']), $this->card('phrase', ['text' => ''])];
        $data = Mockery::mock(SectionDataResolver::class)->makePartial();
        $data->shouldReceive('trendingSearches')->andReturn(collect([(object) ['term' => 'serum', 'searches' => '41'], (object) ['term' => 'kohl', 'searches' => '7']]));
        $this->app->instance(SectionDataResolver::class, $data);
        $found = fn (array $settings): array => $data->searchTerms(settings: $this->settings('trending_searches', $settings), blocks: $phrases)->map(static fn (object $term): array => (array) $term)->all();

        $serum = ['term' => 'serum', 'searches' => 41, 'link' => null];
        $kohl = ['term' => 'kohl', 'searches' => 7, 'link' => null];
        $written = [['term' => 'Gifts', 'searches' => null, 'link' => '/gifts'], ['term' => 'Serum', 'searches' => null, 'link' => null]];
        $this->assertSame([$serum, $kohl], $found([]), 'as before a merchant could write any');
        $this->assertSame($written, $found(['terms_from' => 'written']));
        $this->assertSame([...$written, $kohl], $found(['terms_from' => 'mixed']));
        $this->assertCount(1, $found(['terms_from' => 'mixed', 'limit' => 1]));

        $drawn = $this->drawn('trending_searches', ['terms_from' => 'mixed', 'style' => 'ranked'], $phrases, ['searchTerms' => $data->searchTerms(settings: $this->settings('trending_searches', ['terms_from' => 'mixed']), blocks: $phrases)]);
        $this->assertStringContainsString('href="/gifts"', $drawn);
        $this->assertStringContainsString('name=Serum&amp;data_from=search', $drawn);
        $this->assertSame(1, substr_count($drawn, 'ml-trend__count'));

        $verdict = app(SectionReadiness::class)->verdict('trending_searches', $this->settings('trending_searches', ['terms_from' => 'written']), []);
        $this->assertSame([SectionReadiness::NEEDS_CHOICE, 'write_a_phrase_for_this_section_to_have_something_to_show'], [$verdict['state'], $verdict['reason_key']]);
    }

    public function test_the_empty_search_field_shows_the_phrases_of_the_language_that_is_read(): void
    {
        $look = fn (array $own): array => (new ExperienceResolver())->resolve(own: ['search' => $own]);
        $written = $look(['examples' => " سيروم \n\n عطر\nسيروم", 'examples_en' => 'Serum']);

        $this->assertSame([], SearchExamples::of(experience: $look([]), locale: 'sa'));
        $this->assertSame(['سيروم', 'عطر'], SearchExamples::of(experience: $written, locale: 'sa'));
        $this->assertSame(['Serum'], SearchExamples::of(experience: $written, locale: 'en'));
        $this->assertSame(['Serum'], SearchExamples::of(experience: $look(['examples' => 'Serum']), locale: 'en'));

        $this->assertSame(['search.examples'], ExperienceContract::refused(['search' => ['examples' => '<b>Serum</b>']]));
        $this->assertSame(['search.examples'], ExperienceContract::refused(['search' => ['examples' => implode("\n", range(1, 9))]]));
        $this->assertSame([], ExperienceContract::clean(['search' => ['examples' => '<script>alert(1)</script>']]));
        $this->assertSame(60, mb_strlen(ExperienceContract::clean(['search' => ['examples' => str_repeat('س', 90)]])['search']['examples']));
        $this->assertArrayNotHasKey('data-lk-examples', ExperienceStyles::attributes($written));
        $this->assertStringNotContainsString('Serum', ExperienceStyles::css($written));
    }

    public function test_the_calendar_says_by_itself_what_is_on_what_is_coming_and_what_is_over(): void
    {
        Carbon::setTestNow('2026-03-10 12:00:00');
        session()->put('local', 'sa');
        app()->setLocale('sa');
        $offers = [
            $this->card('calendar_offer', ['title' => 'Later', 'starts_on' => '2026-04-20 09:00']),
            $this->card('calendar_offer', ['title' => 'Soon', 'starts_on' => '2027-03-11 09:00', 'ends_on' => '2027-03-12 09:00']),
            $this->card('calendar_offer', ['title' => 'Gone', 'ends_on' => '2026-03-10 11:59', 'link' => '/gone']),
            $this->card('calendar_offer', ['title' => 'Always']),
            $this->card('calendar_offer', ['title' => 'Now', 'starts_on' => '2026-03-01 00:00', 'ends_on' => '2026-03-15 23:59', 'link' => '/now']),
        ];
        $order = fn (array $settings, array $cards): array => array_map(static fn (array $offer): string => "{$offer['settings']['title']} {$offer['state']}", OfferCalendar::shown(settings: $this->settings('offer_calendar', $settings), offers: $cards));

        $this->assertSame(['Now now', 'Always now', 'Later coming', 'Soon coming'], $order([], $offers));
        $this->assertSame(['Later coming', 'Soon coming', 'Gone over', 'Always now', 'Now now'], $order(['show_over' => true, 'sort_by' => 'as_written'], $offers));

        $drawn = $this->drawn('offer_calendar', ['show_over' => true], OfferCalendar::shown(settings: ['show_over' => true], offers: $offers));
        foreach (['يبدأ في 20 أبريل<', 'يبدأ في 11 مارس 2027', 'حتى 15 مارس<', 'انتهى العرض', 'href="/now"'] as $said) {
            $this->assertStringContainsString($said, $drawn);
        }
        $this->assertStringNotContainsString('href="/gone"', $drawn, 'what is over leads nowhere');

        $this->assertSame(['starts_at' => null, 'ends_at' => Carbon::parse('2026-03-10 11:59')->toIso8601String(), 'starts_said' => null, 'ends_said' => '10 مارس'], OfferCalendar::asSent(offer: $offers[2]['settings']));

        $verdict = fn (array $settings): array => app(SectionReadiness::class)->verdict('offer_calendar', $this->settings('offer_calendar', $settings), [$offers[2]]);
        $this->assertSame([SectionReadiness::NOT_NOW, 'every_offer_written_here_is_over'], [$verdict([])['state'], $verdict([])['reason_key']]);
        $this->assertSame(SectionReadiness::READY, $verdict(['show_over' => true])['state']);
    }

    public function test_questions_are_sorted_by_their_subjects_and_searched_where_the_merchant_asked_for_it(): void
    {
        $asked = fn (array $settings, array $subjects): string => $this->drawn('faq', $settings, $cards = array_map(fn (string $subject): array => $this->card('qa', ['subject' => $subject, 'question' => "About {$subject}?"]), $subjects), ['blocks' => $cards, '__section' => ['blocks' => $cards]]);

        foreach ([['', ''], ['Delivery', 'Delivery'], []] as $subjects) {
            $this->assertStringNotContainsString('lk-asked', $asked([], $subjects), 'nothing to choose between');
        }
        $drawn = $asked([], ['Delivery', ' Perfumes ', 'Delivery', '']);
        $this->assertSame(['', 'Delivery', 'Perfumes'], $this->all('/<button type="button" data-subject="([^"]*)"/', $drawn));
        $this->assertSame(['Delivery', 'Perfumes', 'Delivery', ''], $this->all('/<details[^>]* data-subject="([^"]*)"/', $drawn));
        $this->assertStringNotContainsString('type="search"', $drawn);

        $searched = $asked(['with_search' => true], ['']);
        $this->assertStringContainsString('type="search"', $searched);
        $this->assertStringContainsString('<div class="lk-asked__by" hidden>', $searched, 'it is shown by the script that answers it');
        $this->assertStringNotContainsString('data-subject', $searched);
    }

    public function test_categories_stand_in_tinted_rows_and_the_other_styles_are_as_they_were(): void
    {
        $data = Mockery::mock(SectionDataResolver::class);
        $data->shouldReceive('categories')->andReturn(collect([(object) ['id' => 4, 'name' => 'Perfumes', 'icon' => null]]));
        $drawn = fn (array $settings): string => $this->drawn('category_grid', $settings, [], ['__resolver' => $data, '__placeholder' => '']);

        $rows = $drawn(['style' => 'rows', 'row_colors' => 'palette_in_turn', 'row_columns' => 3]);
        $this->assertStringContainsString('class="lk-cats-rows is-palette_in_turn ml-cats--rows"  style="--lk-rows:3"', $rows);
        $this->assertMatchesRegularExpression('#<a href="[^"]*category_id=4" class="lk-cat-row.*?lk-cat-row__name">Perfumes</span>\s*<span class="lk-cat-row__art is-letter" aria-hidden="true">P</span>#s', $rows);
        $this->assertStringContainsString('is-one_calm', $drawn(['style' => 'rows']));
        $this->assertStringContainsString('class="ml-grid ml-cats--circles" ', $drawn([]));
    }

    public function test_the_words_of_a_tile_stand_under_its_picture_and_one_of_them_comes_first_on_a_phone(): void
    {
        $this->assertArrayNotHasKey('first_on_phone', app(SectionDataResolver::class)->blockCards([$this->card('mosaic_tile', ['title' => 'Winter'])])[0], 'a card nobody moved is sent as it always was');
        $cards = app(SectionDataResolver::class)->blockCards([$this->card('mosaic_tile', ['title' => 'Winter']), $this->card('mosaic_tile', ['title' => 'Oud', 'first_on_phone' => true])]);
        $drawn = fn (array $settings): string => view('theme-sections.partials.banner-mosaic', ['cards' => $cards, 'settings' => $this->settings('banner_mosaic', $settings), 'placeholder' => '/none.png', 'gap' => 16])->render();

        $over = $drawn([]);
        $this->assertStringNotContainsString('lk-words-below', $over);
        $this->assertSame(2, substr_count($over, '--lk-over:'), 'the words of each tile stand on a ground that rises over its photograph');
        $this->assertMatchesRegularExpression('#lk-first-on-phone.*?Oud#s', $over);
        $this->assertSame(1, substr_count($over, 'lk-first-on-phone'));

        $below = $drawn(['words_place' => 'below']);
        $this->assertStringNotContainsString('--lk-over:', $below, 'nothing rises over a photograph that has no words on it');
        $this->assertStringNotContainsString('style="color:', $below, 'white letters are not written on the page');
        $this->assertMatchesRegularExpression('#<span class="lk-tile-picture">.*?</span>\s*<span class="ml-tile__body">\s*<span class="ml-tile__words">\s*<h4>Winter#s', $below);
    }

    public function test_a_slide_may_lead_to_a_second_place(): void
    {
        $cards = app(SectionDataResolver::class)->blockCards([$this->card('slide', ['title' => 'Winter', 'link' => '/products'])]);
        $this->assertArrayNotHasKey('second_link', $cards[0], 'a slide with one button is sent as it always was');
        $this->assertStringNotContainsString('lk-hero-second', $this->hero($cards));

        $cards = app(SectionDataResolver::class)->blockCards([$this->card('slide', ['title' => 'Winter', 'link' => '/products', 'second_link' => '/brands', 'second_button_text' => 'Our <b>brands</b>'])]);
        $drawn = $this->hero($cards);
        $this->assertStringContainsString('<a href="/brands" class="lk-hero-second">Our &lt;b&gt;brands&lt;/b&gt;</a>', $drawn);
        $this->assertStringContainsString('<a href="/products" class="ml-btn">', $drawn);
    }

    public function test_what_goes_on_by_itself_has_a_button_to_stop_it_which_is_seen_where_the_look_asks_for_it(): void
    {
        $still = ['image' => '/a.png', 'title' => 'Winter', 'span' => 'small'];
        $turning = ['images' => ['/a.png', '/b.png']] + $still;
        $this->assertStringNotContainsString('data-lk-pause', $this->hero([$still]));
        $this->assertStringNotContainsString('data-lk-pause', $this->hero([$still, $still], ['autoplay' => false]));
        $this->assertStringContainsString('data-lk-pause', $this->hero([$still, $still]));
        $this->assertStringContainsString('data-lk-pause', $this->hero([$turning]));
        foreach (['banner-grid', 'banner-mosaic'] as $partial) {
            $drawn = fn (array $card): string => view("theme-sections.partials.{$partial}", ['cards' => [$card], 'settings' => [], 'placeholder' => '/none.png'])->render();
            $this->assertStringNotContainsString('data-lk-pause', $drawn($still));
            $this->assertStringContainsString('data-lk-pause', $drawn($turning));
        }

        $moves = fn (array $chosen): string => ExperienceStyles::attributes(app(ExperienceResolver::class)->resolve(own: ['motion' => $chosen]))['data-lk-moves'];
        $this->assertStringNotContainsString('pause_button', $moves([]));
        $this->assertStringContainsString('pause_button', $moves(['pause_button' => true]));
    }

    public function test_a_long_text_folds_only_where_the_merchant_said_after_how_many_lines(): void
    {
        $text = fn (array $settings): string => $this->drawn('rich_text', ['content' => '<p>Long words</p>'] + $settings, resolved: ['sectionKey' => 'one']);

        $this->assertStringNotContainsString('<button', $text([]));
        $this->assertStringNotContainsString('data-lk-fold', $text([]));

        $folded = $text(['fold_after' => 4]);
        $this->assertStringContainsString('id="one-words" data-lk-fold style="--lk-fold:4"', $folded);
        $this->assertStringContainsString('aria-controls="one-words"', $folded);
        $this->assertStringContainsString('<p class="lk-text__fold" hidden>', $folded, 'it is shown by the script that answers it');
        $this->assertStringContainsString('Long words', $folded, 'all of it can be read without the script');
    }

    public function test_buttons_can_be_swiped_and_be_words_with_a_line_under_them(): void
    {
        $drawn = $this->drawn('button_group', ['arrangement' => 'swipe'], [$this->card('button', ['title' => 'Perfumes', 'link' => '/products', 'style' => 'underlined'])]);

        $this->assertStringContainsString('lk-buttons lk-items is-swipe', $drawn);
        $this->assertStringContainsString('ml-btn is-underlined', $drawn);
    }

    public function test_the_score_and_the_downloads_of_the_app_are_only_what_the_merchant_typed(): void
    {
        // The phone beside the words shows the departments of the shop with their pictures; the column is one of the first schema (installation/backup/database.sql).
        Schema::table('categories', static fn (Blueprint $table) => $table->string('icon', 250)->nullable());
        $app = fn (array $settings): string => $this->drawn('app_download', ['title' => 'Our app', 'qr' => false] + $settings);

        $this->assertStringNotContainsString('ml-getapp__told', $app([]));
        $this->assertStringNotContainsString(translate('app_rating'), $app(['downloads' => '10,000']));
        $this->assertStringContainsString('<bdi>10,000</bdi>', $app(['downloads' => '10,000']));
        $this->assertStringContainsString('<bdi>4.8</bdi>', $app(['store_score' => '4.8']));
        $this->assertStringContainsString(translate('app_rating'), $app(['store_score' => '4.8']));
        $this->assertStringNotContainsString(translate('downloads'), $app(['store_score' => '4.8']));
    }

    /** @param  array<int, array<string, mixed>>  $cards */
    private function hero(array $cards, array $settings = []): string
    {
        return view('theme-sections.partials.hero', ['slides' => $cards, 'settings' => $settings, 'placeholder' => '/none.png'])->render();
    }

    /** @return  list<string> */
    private function all(string $pattern, string $drawn): array
    {
        preg_match_all($pattern, $drawn, $found);

        return $found[1];
    }

    /** @return  array{type: string, settings: array<string, mixed>} */
    private function card(string $type, array $settings): array
    {
        return ['id' => 1, 'type' => $type, 'settings' => app(SectionRegistry::class)->normalizeBlockSettings($type, $settings)];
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
