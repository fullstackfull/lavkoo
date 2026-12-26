<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\ExperiencePage;
use App\Models\ThemeSection;
use App\Services\PlatformAdmin\Management\PlatformThemeDrafts;
use App\Services\PlatformAdmin\Management\PlatformThemes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * The themes of the markets from the phone (F-037): read, previewed and changed as DRAFTS, through the services of the web editor.
 *
 * What customers are shown does not change by anything done here -- the published version and the shop's banners are compared byte for byte. What does
 * change it is asked in {@see ThemePublicationsFromThePhoneTest}. The settings a phone is offered come from the registry, and what it sends is held to the same registry.
 */
class ThemesFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        $this->token = $this->operator()['token'];
    }

    /** The owner opened these two on 2026-12-26 (F-048). A third way to change what customers see is not one of them. */
    public function test_one_route_publishes_a_theme_and_one_brings_a_version_back_and_both_ask_for_the_freshest_second_factor(): void
    {
        $named = [];
        foreach ($this->platformRoutes() as $route) {
            if (preg_match('/publish|restor|rollback|activate/i', $route->uri() . ' ' . $route->getName()) === 1) {
                $named[$route->getName()] = in_array('platform_admin_step_up:weighty', $route->gatherMiddleware(), true);
            }
        }

        $this->assertSame(['platform_admin.theme_publication.publish' => true, 'platform_admin.theme_versions.restore' => true], $named);
    }

    public function test_the_themes_are_listed_for_the_markets_of_the_grant_whichever_they_are(): void
    {
        // A seventh market, as the platform's own list of markets would carry one. Synthetic, and in this test's configuration alone.
        config(['gcc.storefronts.countries.EG' => ['active' => false] + config('gcc.storefronts.countries.KW')]);

        $answer = $this->read(token: $this->operator(countries: ['KW', 'EG'])['token'], path: 'themes', query: [])->assertOk();

        $this->assertSame(['KW', 'EG'], array_column($answer->json('data'), 'market'));
        $kuwait = $answer->json('data.0');
        $this->assertSame([true, 'Kuwait look', true, 'published', 'draft'], [$kuwait['can_be_edited'], $kuwait['theme']['name'], $kuwait['theme']['is_own'], $kuwait['published']['state'], $kuwait['draft']['state']]);
        $this->assertFalse($answer->json('data.1.can_be_edited'), 'a market without a theme of its own has nothing to edit yet');
    }

    public function test_a_page_of_the_draft_is_its_sections_in_order_with_the_stamp_a_change_needs(): void
    {
        $answer = $this->read(token: $this->token, path: 'theme-draft')->assertOk()->json('data');

        $this->assertSame([$this->stamp(), $this->draft->id, 'home'], [$answer['stamp'], $answer['draft_id'], $answer['page']]);
        $this->assertSame($this->sectionsOfTheDraft(), array_column($answer['sections'], 'id'));
        $this->assertSame(['undo' => 0, 'redo' => 0], $answer['steps']);
        $this->assertContains('home', array_column($answer['pages'], 'slug'));
        $this->assertSame('home', $this->read(token: $this->token, path: 'theme-draft', query: ['market' => 'KW', 'page' => 'nowhere'])->json('data.page'));
    }

    public function test_the_form_of_a_section_is_the_registrys_without_what_needs_the_web_editor(): void
    {
        $form = $this->read(token: $this->token, path: "theme-sections/{$this->hero->id}")->assertOk()->json('data');
        $card = $form['cards'][0];

        $this->assertSame($this->slide->id, $card['id']);
        $this->assertNotContains('focal_point', array_column($form['fields'], 'key'));
        $this->assertNotContains('banner_id', array_column($card['fields'], 'key'));
        $this->assertGreaterThan(0, $card['only_on_the_web']);
        $title = array_column($card['fields'], null, 'key')['title'];
        $this->assertSame(['text', 'Glow'], [$title['type'], $title['value']]);
        $this->assertSame([], array_diff(array_column($card['fields'], 'type'), ['text', 'textarea', 'image', 'link', 'boolean', 'select', 'number', 'color']));
    }

    /** Words, a picture and a link change in the draft, and neither the version customers see nor any banner of the shop does. */
    public function test_a_card_is_rewritten_in_the_draft_alone(): void
    {
        $this->send(token: $this->token, path: 'theme-pictures', body: ['picture' => self::picture()])->assertOk();
        $picture = $this->read(token: $this->token, path: 'theme-pictures')->json('data.items.0.url');
        $live = $this->whatCustomersSee();

        $done = $this->change('words', ['card' => $this->slide->id, 'fields' => ['title' => 'Glow more', 'image' => $picture, 'link' => 'https://example.test/offer']])->assertOk();

        $settings = $this->slide->refresh()->settings;
        $this->assertSame(['Glow more', $picture, 'https://example.test/offer'], [$settings['title'], $settings['image'], $settings['link']]);
        $this->assertSame($live, $this->whatCustomersSee());
        $this->assertSame([$this->stamp(), ['undo' => 1, 'redo' => 0]], [$done->json('data.stamp'), $done->json('data.steps')]);
    }

    /** A slide drawn from a banner the published version draws too: the banner is live, so the draft is given a row of its own. */
    public function test_a_card_that_shares_a_live_banner_leaves_that_banner_as_it_was(): void
    {
        $this->giveBanner(id: 90, markets: ['KW'], type: 'Theme Banner', published: true);
        $linked = json_encode(['title' => 'Banner 90', 'banner_id' => 90, 'image' => 'b.webp']);
        DB::table('theme_blocks')->update(['settings' => $linked]);
        $banner = (array) DB::table('banners')->find(90);

        $this->change('words', ['card' => $this->slide->id, 'fields' => ['title' => 'Changed on the phone']])->assertOk();

        $this->assertSame($banner, (array) DB::table('banners')->find(90));
        $this->assertNotSame(90, (int) $this->slide->refresh()->settings['banner_id']);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function fieldsThatAreRefused(): array
    {
        return [
            'the banner behind the card' => [['banner_id' => 1], 'banner_id'],
            'a setting nobody has' => [['onclick' => 'x'], 'onclick'],
            'a link that runs a script' => [['link' => 'javascript:alert(1)'], 'link'],
            'a choice that is not one' => [['align' => 'diagonal'], 'align'],
            'a number past its limit' => [['overlay' => 900], 'overlay'],
            'a list where a word belongs' => [['link' => ['en' => 'https://example.test/offer']], 'link'],
            'a list where a choice belongs' => [['align' => ['left']], 'align'],
        ];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('fieldsThatAreRefused')]
    public function test_a_field_that_is_not_offered_or_a_value_it_does_not_take_keeps_nothing_of_the_change(array $fields, string $refused): void
    {
        $before = $this->stamp();

        $answer = $this->change('words', ['card' => $this->slide->id, 'fields' => ['title' => 'Kept by nobody'] + $fields])->assertStatus(422);

        $this->assertSame([$refused], array_keys($answer->json('errors.0.fields')));
        $this->assertSame($before, $this->stamp());
        $this->assertSame(['undo' => 0, 'redo' => 0], $this->read(token: $this->token, path: 'theme-draft')->json('data.steps'), 'a refusal is not a step');
    }

    /** @return array<string, array{0: string}> */
    public static function theActsOnTheDraft(): array
    {
        return array_combine($acts = ['theme_draft.step', 'theme_section.words', 'theme_draft.order', 'theme_section.visibility', 'theme_look.write'], array_map(static fn (string $act): array => [$act], $acts));
    }

    #[DataProvider('theActsOnTheDraft')]
    public function test_a_draft_somebody_changed_meanwhile_is_not_written_over(string $act): void
    {
        $request = $this->requestOfTheAct(act: $act);
        DB::table('theme_blocks')->where('id', $this->slide->id)->update(['settings' => json_encode(['title' => 'Changed on the web'])]);
        $now = $this->stamp();

        $this->send(token: $this->token, path: $request['path'], body: $request['body'])->assertConflict()->assertJsonPath('errors.0.code', 'theme_draft_changed')->assertJsonPath('errors.0.stamp', $now);

        $this->assertSame($now, $this->stamp());
    }

    #[DataProvider('theActsOnTheDraft')]
    public function test_a_change_that_does_not_say_which_draft_it_read_is_refused(string $act): void
    {
        $request = $this->requestOfTheAct(act: $act);

        $this->send(token: $this->token, path: $request['path'], body: array_diff_key($request['body'], ['stamp' => 1]))->assertStatus(422);
    }

    public function test_the_sections_are_put_in_the_order_given_and_a_list_that_misses_one_is_refused(): void
    {
        $asGiven = array_reverse($this->sectionsOfTheDraft());

        $this->send(token: $this->token, path: 'theme-draft/order', body: ['stamp' => $this->stamp(), 'page' => 'home', 'sections' => $asGiven])->assertOk();
        $this->assertSame($asGiven, $this->sectionsOfTheDraft());

        $another = ThemeSection::query()->where('theme_version_id', '!=', $this->draft->id)->value('id');
        foreach ([[$asGiven[0]], [$asGiven[0], $asGiven[0]], [$asGiven[0], $another]] as $wrong) {
            $this->send(token: $this->token, path: 'theme-draft/order', body: ['stamp' => $this->stamp(), 'page' => 'home', 'sections' => $wrong])->assertStatus(422);
        }
        $this->assertSame($asGiven, $this->sectionsOfTheDraft());
    }

    public function test_a_section_and_a_card_are_hidden_and_shown_again(): void
    {
        $this->change('visibility', ['state' => 'hidden'])->assertOk();
        $this->change('visibility', ['state' => 'hidden', 'card' => $this->slide->id])->assertOk();
        $this->assertSame([false, false], [$this->hero->refresh()->is_visible, (bool) $this->slide->refresh()->is_visible]);

        $this->change('visibility', ['state' => 'visible'])->assertOk();
        $this->assertSame([true, false], [$this->hero->refresh()->is_visible, (bool) $this->slide->refresh()->is_visible]);
        $this->change('visibility', ['state' => 'visible', 'card' => 9999])->assertNotFound()->assertJsonPath('errors.0.code', 'theme_card_not_found');
    }

    public function test_the_steps_go_back_and_forward_and_say_when_there_are_none(): void
    {
        $first = $this->stamp();
        $this->change('words', ['card' => $this->slide->id, 'fields' => ['title' => 'Second']])->assertOk();
        $second = $this->stamp();

        $this->step('undo')->assertOk()->assertJsonPath('data.stamp', $first)->assertJsonPath('data.steps', ['undo' => 0, 'redo' => 1]);
        $this->step('undo')->assertConflict()->assertJsonPath('errors.0.reason', PlatformThemeDrafts::NOTHING_TO_TRAVEL);
        $this->step('redo')->assertOk()->assertJsonPath('data.stamp', $second);
        $this->assertSame('Second', $this->slide->refresh()->settings['title']);
    }

    public function test_the_look_offers_a_few_settings_and_a_change_keeps_the_rest(): void
    {
        $look = $this->read(token: $this->token, path: 'theme-look')->assertOk()->json('data');
        $this->assertSame(['light', 'dark', 'glass', 'motion'], array_column($look['groups'], 'key'));
        $this->assertSame(PlatformThemes::LOOK['glass'], array_column($look['groups'][2]['fields'], 'key'));

        $this->paint(['glass' => ['blur' => 9]])->assertOk();

        $settings = $this->draft->refresh()->settings;
        $this->assertSame(9, (int) $settings['experience']['glass']['blur']);
        $this->assertSame('forest', $settings['experience']['preset'], 'what was not named is as it was');
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function looksThatAreRefused(): array
    {
        return [
            'a setting only the web offers' => [['glass' => ['radius' => 4]]],
            'a group only the web offers' => [['typography' => ['scale' => 2]]],
            'a colour that is none' => [['light' => ['background' => 'red; } body {']]],
            'a number past its limit' => [['glass' => ['blur' => 900]]],
        ];
    }

    /** @param array<string, mixed> $look */
    #[DataProvider('looksThatAreRefused')]
    public function test_a_look_that_is_not_offered_is_refused(array $look): void
    {
        $before = $this->stamp();

        $this->paint($look)->assertStatus(422)->assertJsonPath('errors.0.code', 'invalid_body');

        $this->assertSame($before, $this->stamp());
    }

    public function test_a_colour_nobody_could_read_is_refused_with_the_pairs_it_breaks(): void
    {
        $colours = array_column($this->read(token: $this->token, path: 'theme-look')->json('data.groups.0.fields'), 'value', 'key');
        $before = $this->stamp();

        $refused = $this->paint(['light' => ['text' => $colours['background']]])->assertConflict()->assertJsonPath('errors.0.reason', PlatformThemeDrafts::CONTRAST);

        $this->assertNotEmpty($refused->json('errors.0.contrast'));
        $this->assertSame($before, $this->stamp());
    }

    public function test_a_draft_is_started_from_what_customers_see_and_a_second_one_is_not(): void
    {
        $this->send(token: $this->token, path: 'theme-draft')->assertConflict()->assertJsonPath('errors.0.reason', PlatformThemeDrafts::EXISTS);
        $this->prepareFor(act: 'theme_draft.start');
        $this->read(token: $this->token, path: 'theme-draft')->assertNotFound()->assertJsonPath('errors.0.code', 'theme_draft_not_found');

        $id = $this->send(token: $this->token, path: 'theme-draft')->assertOk()->json('data.draft_id');

        $this->assertSame('draft', DB::table('theme_versions')->where('id', $id)->value('status'));
        $this->assertSame(2, DB::table('theme_sections')->where('theme_version_id', $id)->count());
    }

    public function test_a_picture_is_kept_for_the_theme_and_a_file_that_is_none_is_not(): void
    {
        $id = $this->send(token: $this->token, path: 'theme-pictures', body: ['picture' => self::picture(), 'label' => 'Spring'])->assertOk()->json('data.id');

        $this->assertSame([[$id, 'Spring']], array_map(static fn (array $picture): array => [$picture['id'], $picture['label']], $this->read(token: $this->token, path: 'theme-pictures')->assertOk()->json('data.items')));
        $this->send(token: $this->token, path: 'theme-pictures', body: ['picture' => UploadedFile::fake()->create('shell.php', 4, 'text/x-php')])->assertStatus(422);
        $this->assertSame(1, DB::table('theme_assets')->count());
    }

    public function test_a_preview_link_is_of_this_markets_theme_alone(): void
    {
        $saudi = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Saudi look', country: 'SA', active: true), revision: 1, spacerHeight: 60);
        $live = $this->whatCustomersSee();

        $answer = $this->read(token: $this->token, path: 'theme-preview')->assertOk()->json('data');

        $this->assertStringContainsString('theme_preview=', $answer['url']);
        $this->assertGreaterThan(0, $answer['expires_in']);
        $this->read(token: $this->token, path: 'theme-preview', query: ['market' => 'KW', 'version' => $saudi->id])->assertNotFound()->assertJsonPath('errors.0.code', 'theme_version_not_found');
        $this->assertSame($live, $this->whatCustomersSee());
        $this->assertSame([], preg_grep('/' . preg_quote(explode('theme_preview=', $answer['url'])[1], '/') . '/', DB::table('platform_admin_audit_logs')->pluck('context')->all()), 'a link that opens a draft is not kept in the trail');
    }

    public function test_a_section_of_another_markets_draft_is_not_there(): void
    {
        $other = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Saudi look', country: 'SA', active: true), revision: 1, spacerHeight: 60);
        $section = (int) ThemeSection::query()->where('theme_version_id', $other->id)->value('id');

        $this->read(token: $this->token, path: "theme-sections/{$section}")->assertNotFound()->assertJsonPath('errors.0.code', 'theme_section_not_found');
        $this->send(token: $this->token, path: "theme-sections/{$section}/visibility", body: ['stamp' => $this->stamp(), 'state' => 'hidden'])->assertNotFound();
        $this->assertTrue((bool) DB::table('theme_sections')->where('id', $section)->value('is_visible'));
    }

    public function test_while_the_markets_share_one_theme_only_the_market_it_belongs_to_edits_it(): void
    {
        config(['gcc.storefronts.themes.enabled' => false]);
        $this->forgetWhatTheThemeResolverLearnt();

        $this->read(token: $this->token, path: 'theme-draft')->assertConflict()->assertJsonPath('errors.0.reason', 'markets_do_not_have_themes_of_their_own');
    }

    public function test_the_words_of_the_form_are_in_the_language_the_phone_asks_for(): void
    {
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([
            ['id' => 1, 'name' => 'english', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true],
            ['id' => 2, 'name' => 'arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => false],
        ])]);
        $labelsIn = fn (string $language): array => array_column(
            $this->getJson(self::PREFIX . '/theme-look?market=KW', $this->bearer($this->token) + ['Accept-Language' => $language])->assertOk()->json('data.groups'),
            'label',
        );

        $this->assertNotSame($labelsIn('en'), $labelsIn('ar'));
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', implode(' ', $labelsIn('ar')));

        $choices = collect($this->getJson(self::PREFIX . "/theme-sections/{$this->hero->id}?market=KW", $this->bearer($this->token) + ['Accept-Language' => 'ar'])
            ->assertOk()->json('data.fields'))->flatMap(static fn (array $field): array => $field['options'])->pluck('label');
        $this->assertNotEmpty($choices);
        $this->assertSame([], $choices->reject(static fn (string $label): bool => preg_match('/\p{Arabic}/u', $label) === 1)->values()->all(),
            'the choices of a section are named by the words of the web editor');
    }

    /** `translate()` writes a word it does not know into the language files, so what somebody typed is answered as it was typed and never passed to it. */
    public function test_what_somebody_typed_is_not_taken_for_a_word_of_the_platform(): void
    {
        DB::table('theme_blocks')->where('id', $this->slide->id)->update(['settings' => json_encode(['title' => 'spf_50_for_every_day'])]);
        ExperiencePage::query()->create(['theme_id' => $this->draft->theme_id, 'slug' => 'gift-guide', 'title' => 'gift_guide_2027', 'kind' => 'landing', 'is_enabled' => true, 'sort_order' => 9]);

        $this->assertSame('spf_50_for_every_day', $this->read(token: $this->token, path: "theme-sections/{$this->hero->id}")->assertOk()->json('data.cards.0.label'));
        $pages = $this->read(token: $this->token, path: 'theme-draft')->assertOk()->json('data.pages');
        $this->assertSame('gift_guide_2027', array_column($pages, 'title', 'slug')['gift-guide']);
    }

    /** @param array<string, mixed> $body */
    private function change(string $what, array $body): TestResponse
    {
        return $this->send(token: $this->token, path: "theme-sections/{$this->hero->id}/{$what}", body: ['stamp' => $this->stamp()] + $body);
    }

    private function step(string $direction): TestResponse
    {
        return $this->send(token: $this->token, path: 'theme-draft/step', body: ['stamp' => $this->stamp(), 'direction' => $direction]);
    }

    /** @param array<string, mixed> $look */
    private function paint(array $look): TestResponse
    {
        return $this->send(token: $this->token, path: 'theme-look', body: ['stamp' => $this->stamp(), 'look' => $look]);
    }

    private function whatCustomersSee(): string
    {
        $versions = DB::table('theme_versions')->where('status', 'published')->orderBy('id')->get();
        $sections = DB::table('theme_sections')->whereIn('theme_version_id', $versions->pluck('id'))->orderBy('id')->get();

        return json_encode([$versions, $sections, DB::table('theme_blocks')->whereIn('theme_section_id', $sections->pluck('id'))->orderBy('id')->get(), DB::table('banners')->orderBy('id')->get()], JSON_THROW_ON_ERROR);
    }
}
