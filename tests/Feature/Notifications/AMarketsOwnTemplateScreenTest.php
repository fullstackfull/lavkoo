<?php

namespace Tests\Feature\Notifications;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Models\EmailTemplate;
use App\Models\Translation;
use App\Services\EmailTemplateService;
use App\Services\Notification\MarketEmailTemplate;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;

/**
 * I1-03's other write path: the admin screen where ONE market is given an e-mail template of its own.
 *
 * {@see AMarketsOwnEmailTemplateTest} proves that an e-mail about a Kuwaiti order is written from Kuwait's template where Kuwait has one.
 * Nothing in the application could create one, so the column was reachable from a database client and from nowhere else. This is the half
 * that makes it usable, and it is NOT the push screen written twice -- a template is not a string:
 *
 *  - **a market's template starts as a COPY of the platform's**, because the resolver reads an override WHOLE. A market's row that began
 *    empty would send a blank subject under a blank footer, so the operator edits from what that market is sent today. The platform's
 *    translations are copied with it, so a market given a template still writes to every recipient in their own language;
 *  - **the copy's image files are its own**, copied byte for byte. Two rows pointing at one file means the market's e-mail loses its
 *    artwork the day the platform replaces it, because the replace deletes the file it replaced;
 *  - **the status switch means something else here, and the screen says so.** `MarketEmailTemplate` reads an override whose status is 0 as
 *    NOT WRITTEN, so switching a market off makes it follow the platform and keeps its wording -- it cannot stop that market's mail;
 *  - **and a save that names a market the employee may not write is REFUSED**, for the reason it is refused on the push screen: falling
 *    through would change the template every market falls back to from a form that asked to change one market's.
 *
 * The real routes, the real controller, the real Blade and the real role check (`module:system_settings` stays on) are used throughout.
 *
 * Engine: SQLite (PHP 8.3.6) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class AMarketsOwnTemplateScreenTest extends TestCase
{
    use BuildsFulfillmentSchema;

    private const MIGRATION = '2027_01_11_100000_add_storefront_to_email_templates_table.php';

    /** An employee whose role holds `system_settings`, which is the permission this screen already sits behind, and whom nothing restricts. */
    private const SETTINGS_ADMIN = 4;

    /** The same permission, restricted to Kuwait by {@see StaffCountryScope}. */
    private const KUWAITI_SETTINGS_ADMIN = 5;

    private const USER_TYPE = 'customer';

    private const TEMPLATE = 'order-place';

    private const KUWAITI_TITLE = 'Your Kuwait order is on its way';

    private const KUWAITI_TITLE_IN_ARABIC = 'طلبك من الكويت في الطريق';

    private const EMIRATI_TITLE = 'Your UAE order is on its way';

    private const PLATFORM_BANNER = 'the-platforms-banner.png';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
        $this->buildTheTemplateTables();
        $this->buildTheSettingsEmployees();
        $this->buildTheCountryScopes();
        $this->seedTheLanguageSettings();
        $this->seedThePlatformsTemplates();

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class,
            NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        ToastMagic::clear();

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->signInAs(self::SETTINGS_ADMIN);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('social_medias');
        Schema::dropIfExists(StaffCountryScope::TABLE);

        parent::tearDown();
    }

    // ---- the chooser is offered only where a market may have a template of its own -----------------------------------------------------

    public function test_while_storefronts_are_off_the_screen_offers_no_market_at_all(): void
    {
        config(['gcc.storefronts.enabled' => false]);

        $page = $this->openTheScreen()->assertOk();

        self::assertStringNotContainsString('id="market-template"', $page->getContent(), 'a one-market platform was offered a market chooser');
    }

    public function test_before_the_migration_has_run_the_screen_offers_no_market(): void
    {
        $this->takeTheMarketColumnAway();

        $page = $this->openTheScreen()->assertOk();

        self::assertStringNotContainsString('id="market-template"', $page->getContent(), 'a market was offered before there was anywhere to store one');
    }

    public function test_an_address_with_a_template_that_does_not_exist_is_not_found(): void
    {
        $this->get(route('admin.system-setup.email-templates.view', [self::USER_TYPE, 'no-such-letter']))->assertNotFound();
    }

    public function test_the_screen_offers_every_configured_market_to_an_unrestricted_employee(): void
    {
        self::assertSame(
            StorefrontResolver::fromConfig()->configuredCountries(),
            $this->marketsOffered($this->openTheScreen()->assertOk()->getContent()),
        );
    }

    public function test_a_restricted_employee_is_offered_their_own_market_and_no_other(): void
    {
        $this->signInAs(self::KUWAITI_SETTINGS_ADMIN);

        self::assertSame(['KW'], $this->marketsOffered($this->openTheScreen()->assertOk()->getContent()));
    }

    /**
     * The market the screen was ASKED for is narrowed by the same rule as the market it saves. An address is not a permission: an employee
     * who may not write one market's template may not read its wording either, and reading it is the whole difference these rows carry.
     */
    public function test_a_market_the_employee_may_not_write_is_not_opened_by_naming_it_in_the_address(): void
    {
        $this->saveTheTemplate(market: 'AE', title: self::EMIRATI_TITLE)->assertRedirect();
        $this->signInAs(self::KUWAITI_SETTINGS_ADMIN);

        $page = $this->openTheScreen(market: 'AE')->assertOk()->getContent();

        self::assertStringNotContainsString(e(self::EMIRATI_TITLE), $page, 'a Kuwait-scoped employee read another market\'s template by naming it in the address');
        self::assertStringContainsString(e((string) $this->platformsTemplate()->title), $page, 'and was not shown the platform\'s template instead');
        self::assertStringNotContainsString(
            e(translate('send_this_market_its_own_template')),
            $page,
            'the refused market was opened as a market screen all the same, so a save would carry it',
        );
    }

    // ---- opening a market's tab writes nothing -----------------------------------------------------------------------------------------

    public function test_opening_a_markets_tab_creates_no_template_for_that_market(): void
    {
        $this->openTheScreen(market: 'KW')->assertOk();

        self::assertNull($this->marketsTemplate(market: 'KW'), 'merely looking at Kuwait gave Kuwait a copy of the platform template');
    }

    public function test_a_market_with_no_template_of_its_own_is_shown_the_platforms_words_and_told_so(): void
    {
        $page = $this->openTheScreen(market: 'KW')->assertOk()->getContent();

        self::assertStringContainsString(e((string) $this->platformsTemplate()->title), $page, 'the words this market is sent today are not shown');
        self::assertStringContainsString(
            e(translate('this_market_follows_the_platforms_template_until_you_save_one_of_its_own')),
            $page,
            'the screen does not say that this market has no template of its own yet',
        );
    }

    /** The platform's switch says whether that e-mail is sent at all; a market's says whether it is sent ITS OWN words. Not the same control. */
    public function test_the_market_screen_does_not_show_the_platforms_send_or_do_not_send_switch(): void
    {
        $platform = $this->openTheScreen()->assertOk()->getContent();
        $market = $this->openTheScreen(market: 'KW')->assertOk()->getContent();

        self::assertStringContainsString(e(translate('enable_this_option_to_send_email_notifications.')), $platform);
        self::assertStringNotContainsString(e(translate('enable_this_option_to_send_email_notifications.')), $market);
        self::assertStringContainsString(e(translate('send_this_market_its_own_template')), $market);
    }

    // ---- the save ----------------------------------------------------------------------------------------------------------------------

    public function test_the_first_save_of_a_market_makes_that_markets_own_template_and_writes_the_submitted_words_into_it(): void
    {
        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE)->assertRedirect();

        $own = $this->marketsTemplate(market: 'KW');
        self::assertNotNull($own, 'the first save of a market created no template for it');
        self::assertSame(self::KUWAITI_TITLE, (string) $own->title);
        self::assertSame(self::TEMPLATE, (string) $own->template_name);
        self::assertSame(self::USER_TYPE, (string) $own->user_type);
    }

    public function test_a_markets_save_leaves_the_platforms_template_exactly_as_it_was(): void
    {
        $before = $this->platformsTemplate()->only(['title', 'body', 'footer_text', 'copyright_text', 'status', 'banner_image', 'logo', 'image']);

        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);

        self::assertSame($before, $this->platformsTemplate()->only(array_keys($before)), 'a save of one market rewrote the platform template');
    }

    /** The point of the whole mechanism: a row the screen wrote is a row the sender finds. */
    public function test_what_the_screen_wrote_is_what_the_resolver_reads_for_that_market(): void
    {
        config(['gcc.notifications.market_templates' => true]);

        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);

        self::assertSame(
            self::KUWAITI_TITLE,
            app(MarketEmailTemplate::class)->of(templateName: self::TEMPLATE, userType: self::USER_TYPE, country: 'KW')?->title,
            'the row the screen wrote is not the row a Kuwaiti e-mail reads',
        );
        self::assertNull(
            app(MarketEmailTemplate::class)->of(templateName: self::TEMPLATE, userType: self::USER_TYPE, country: 'AE'),
            'the row the screen wrote for Kuwait was read for another market',
        );
    }

    /**
     * The copy carries the platform's translations, so the day a market is given a template it still writes in every language the
     * platform already did -- rather than dropping every recipient of another language to the untranslated English of the new row.
     */
    public function test_the_markets_first_copy_carries_the_platforms_translations(): void
    {
        $platform = $this->platformsTemplate();
        $this->giveThePlatformsTemplateAnArabicTitle();

        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);

        $own = $this->marketsTemplate(market: 'KW');
        self::assertSame(
            self::KUWAITI_TITLE_IN_ARABIC,
            (string) $this->translationsOf($own)->firstWhere('key', 'title')?->value,
            'the copy was made without the translations the platform had',
        );
        self::assertSame(
            self::KUWAITI_TITLE_IN_ARABIC,
            (string) $this->translationsOf($platform)->firstWhere('key', 'title')?->value,
            'the copy took the platform translation away instead of copying it',
        );
    }

    public function test_a_second_save_updates_the_markets_template_rather_than_adding_another(): void
    {
        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);
        $first = (int) $this->marketsTemplate(market: 'KW')->id;

        $this->saveTheTemplate(market: 'KW', title: 'Second thoughts about Kuwait');

        self::assertSame(1, EmailTemplate::query()->where(MarketEmailTemplate::COLUMN, 'KW')->count(), 'the second save left a second row for one market');
        self::assertSame($first, (int) $this->marketsTemplate(market: 'KW')->id);
        self::assertSame('Second thoughts about Kuwait', (string) $this->marketsTemplate(market: 'KW')->title);
    }

    public function test_a_second_locale_is_stored_as_a_translation_of_the_markets_own_row(): void
    {
        $platform = $this->platformsTemplate();

        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE, arabicTitle: self::KUWAITI_TITLE_IN_ARABIC);

        $own = $this->marketsTemplate(market: 'KW');
        self::assertSame(self::KUWAITI_TITLE_IN_ARABIC, (string) $this->translationsOf($own)->firstWhere('key', 'title')?->value);
        self::assertCount(0, $this->translationsOf($platform), 'the market wording was translated onto the platform row');
    }

    /**
     * The copy's columns are the platform's, and the ARRAY columns are still arrays.
     *
     * `hide_field`, `pages` and `social_media` are cast to arrays, so a copy made by handing `create()` the stored values would encode
     * an already-encoded value a second time -- and `hide_field` is what decides which fields the screen even shows, so a market's
     * template would have come up with the wrong editor.
     */
    public function test_the_markets_copy_carries_the_platforms_columns_and_its_array_columns_are_still_arrays(): void
    {
        $platform = $this->platformsTemplate();

        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);

        $own = $this->marketsTemplate(market: 'KW');
        self::assertSame($platform->hide_field, $own->hide_field, 'the copy did not carry the fields the screen hides, as an array');
        self::assertSame((string) $platform->template_design_name, (string) $own->template_design_name, 'the copy is rendered by another design');
        self::assertSame((string) $platform->body, (string) $own->body, 'the copy did not start from the words this market is sent today');
    }

    /**
     * Two rows must never point at one file: `FileManagerTrait::update()` DELETES the file it replaces, so a market whose banner was the
     * platform's would lose its artwork the day the platform changed its own.
     */
    public function test_the_markets_copy_gets_image_files_of_its_own(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('email-template/' . self::PLATFORM_BANNER, 'the-platforms-banner-bytes');
        $this->platformsTemplate()->forceFill(['banner_image' => self::PLATFORM_BANNER])->save();

        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);

        $own = $this->marketsTemplate(market: 'KW');
        self::assertNotNull($own->banner_image, 'the copy was made without the banner the platform has');
        self::assertNotSame(self::PLATFORM_BANNER, (string) $own->banner_image, 'the two rows point at one file');
        self::assertSame(
            'the-platforms-banner-bytes',
            Storage::disk('public')->get('email-template/' . $own->banner_image),
            'the copy names a file that does not hold the platform artwork',
        );
    }

    public function test_removing_a_markets_template_takes_its_own_files_and_leaves_the_platforms(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('email-template/' . self::PLATFORM_BANNER, 'the-platforms-banner-bytes');
        $this->platformsTemplate()->forceFill(['banner_image' => self::PLATFORM_BANNER])->save();
        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);
        $copied = (string) $this->marketsTemplate(market: 'KW')->banner_image;

        $this->post($this->forgetRoute(), ['market' => 'KW'])->assertRedirect();

        self::assertFalse(Storage::disk('public')->exists('email-template/' . $copied), 'the removed template left its own file on the disk');
        self::assertTrue(Storage::disk('public')->exists('email-template/' . self::PLATFORM_BANNER), 'removing a market template deleted the platform artwork');
    }

    // ---- switching a market off, and taking its template away --------------------------------------------------------------------------

    public function test_switching_a_market_off_makes_it_follow_the_platform_and_keeps_its_wording(): void
    {
        config(['gcc.notifications.market_templates' => true]);
        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);

        $this->post($this->statusRoute(), ['market' => 'KW', 'status' => 0])->assertOk();

        self::assertSame(0, (int) $this->marketsTemplate(market: 'KW')->status, 'the market switch was not stored');
        self::assertSame(self::KUWAITI_TITLE, (string) $this->marketsTemplate(market: 'KW')->title, 'switching the market off threw its wording away');
        self::assertNull(
            app(MarketEmailTemplate::class)->of(templateName: self::TEMPLATE, userType: self::USER_TYPE, country: 'KW'),
            'a market switched off is still sent its own template',
        );
    }

    public function test_the_platforms_switch_is_not_moved_by_a_markets(): void
    {
        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);

        $this->post($this->statusRoute(), ['market' => 'KW', 'status' => 0])->assertOk();

        self::assertSame(1, (int) $this->platformsTemplate()->status, 'switching one market off switched the platform off');
    }

    public function test_removing_a_markets_template_takes_its_row_and_its_translations_and_leaves_the_platforms(): void
    {
        config(['gcc.notifications.market_templates' => true]);
        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE, arabicTitle: self::KUWAITI_TITLE_IN_ARABIC);
        $own = $this->marketsTemplate(market: 'KW');

        $this->post($this->forgetRoute(), ['market' => 'KW'])->assertRedirect();

        self::assertNull($this->marketsTemplate(market: 'KW'), 'the market kept its template after it was removed');
        self::assertCount(0, $this->translationsOf($own), 'the removed template left its translations behind');
        self::assertNotNull($this->platformsTemplate(), 'removing a market template removed the platform one');
        self::assertNull(app(MarketEmailTemplate::class)->of(templateName: self::TEMPLATE, userType: self::USER_TYPE, country: 'KW'));
    }

    // ---- the employee's own markets ----------------------------------------------------------------------------------------------------

    /**
     * The refusal that matters. Falling through to the platform's save would have written this form's fields over the template every
     * market falls back to, so what is asserted is that the platform's own words are still there afterwards.
     */
    public function test_a_save_that_names_a_market_the_employee_may_not_write_is_refused_and_writes_nothing(): void
    {
        $before = $this->platformsTemplate()->only(['title', 'body', 'footer_text', 'copyright_text']);
        $this->signInAs(self::KUWAITI_SETTINGS_ADMIN);

        $this->saveTheTemplate(market: 'AE', title: 'A template for a market that is not mine')->assertRedirect();

        self::assertNull($this->marketsTemplate(market: 'AE'), 'another market was given a template by an employee restricted to Kuwait');
        self::assertSame($before, $this->platformsTemplate()->only(array_keys($before)));
    }

    public function test_a_status_change_that_names_a_market_the_employee_may_not_write_is_refused(): void
    {
        $this->saveTheTemplate(market: 'AE', title: 'The platforms own operator wrote this');
        $this->signInAs(self::KUWAITI_SETTINGS_ADMIN);

        $this->post($this->statusRoute(), ['market' => 'AE', 'status' => 0])->assertForbidden();

        self::assertSame(1, (int) $this->marketsTemplate(market: 'AE')->status, 'another market was switched by an employee restricted to Kuwait');
    }

    public function test_a_removal_that_names_a_market_the_employee_may_not_write_is_refused(): void
    {
        $this->saveTheTemplate(market: 'AE', title: 'The platforms own operator wrote this');
        $this->signInAs(self::KUWAITI_SETTINGS_ADMIN);

        $this->post($this->forgetRoute(), ['market' => 'AE'])->assertRedirect();

        self::assertNotNull($this->marketsTemplate(market: 'AE'), 'another market lost its template to an employee restricted to Kuwait');
    }

    /** "Remove this market's template" with no market named is nothing at all: there is no platform template to remove from this screen. */
    public function test_a_removal_that_names_no_market_removes_nothing(): void
    {
        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE);

        $this->post($this->forgetRoute(), ['market' => ''])->assertRedirect();

        self::assertNotNull($this->marketsTemplate(market: 'KW'), 'a removal that named no market removed a market template');
        self::assertNotNull($this->platformsTemplate(), 'a removal that named no market removed the platform template');
    }

    public function test_a_save_that_names_a_market_while_the_mechanism_is_unavailable_is_refused(): void
    {
        $before = $this->platformsTemplate()->only(['title', 'body']);
        config(['gcc.storefronts.enabled' => false]);

        $this->saveTheTemplate(market: 'KW', title: self::KUWAITI_TITLE)->assertRedirect();

        self::assertSame(0, EmailTemplate::query()->whereNotNull(MarketEmailTemplate::COLUMN)->count());
        self::assertSame($before, $this->platformsTemplate()->only(array_keys($before)));
    }

    // ---- the platform's own save is the save it has always been ------------------------------------------------------------------------

    public function test_the_platforms_own_save_writes_the_platform_row_and_creates_no_market_row(): void
    {
        $this->saveTheTemplate(market: null, title: 'The platform has had second thoughts')->assertRedirect();

        self::assertSame('The platform has had second thoughts', (string) $this->platformsTemplate()->title);
        self::assertSame(0, EmailTemplate::query()->whereNotNull(MarketEmailTemplate::COLUMN)->count(), 'the platform save wrote a market row');
    }

    // ---- the world ---------------------------------------------------------------------------------------------------------------------

    private function openTheScreen(?string $market = null): TestResponse
    {
        return $this->get(route('admin.system-setup.email-templates.view', array_filter([self::USER_TYPE, self::TEMPLATE, 'market' => $market])));
    }

    private function saveTheTemplate(?string $market, string $title, ?string $arabicTitle = null): TestResponse
    {
        $platform = $this->platformsTemplate();
        $titles = ['en' => $title] + ($arabicTitle === null ? [] : ['sa' => $arabicTitle]);

        return $this->post(route('admin.system-setup.email-templates.update', [self::TEMPLATE, self::USER_TYPE]), [
            'market' => $market,
            'lang' => array_keys($titles),
            'title' => $titles,
            'body' => ['en' => (string) $platform->body],
            'footer_text' => ['en' => (string) $platform->footer_text],
            'copyright_text' => ['en' => (string) $platform->copyright_text],
            'button_url' => (string) $platform->button_url,
        ]);
    }

    private function statusRoute(): string
    {
        return route('admin.system-setup.email-templates.update-status', [self::TEMPLATE, self::USER_TYPE]);
    }

    private function forgetRoute(): string
    {
        return route('admin.system-setup.email-templates.forget-market', [self::TEMPLATE, self::USER_TYPE]);
    }

    private function platformsTemplate(): EmailTemplate
    {
        return EmailTemplate::query()
            ->where('template_name', self::TEMPLATE)
            ->where('user_type', self::USER_TYPE)
            ->whereNull(MarketEmailTemplate::COLUMN)
            ->orderBy('id')
            ->firstOrFail();
    }

    private function marketsTemplate(string $market): ?EmailTemplate
    {
        return EmailTemplate::query()
            ->where('template_name', self::TEMPLATE)
            ->where('user_type', self::USER_TYPE)
            ->where(MarketEmailTemplate::COLUMN, $market)
            ->orderBy('id')
            ->first();
    }

    /** @return Collection<int, Translation> */
    private function translationsOf(EmailTemplate $template): Collection
    {
        return Translation::query()
            ->where('translationable_type', EmailTemplate::class)
            ->where('translationable_id', $template->id)
            ->get();
    }

    private function giveThePlatformsTemplateAnArabicTitle(): void
    {
        Translation::query()->create([
            'translationable_type' => EmailTemplate::class,
            'translationable_id' => $this->platformsTemplate()->id,
            'locale' => 'sa',
            'key' => 'title',
            'value' => self::KUWAITI_TITLE_IN_ARABIC,
        ]);
    }

    /** @return list<string> the markets the chooser offers, in the order it offers them */
    private function marketsOffered(string $page): array
    {
        if (!str_contains($page, 'id="market-template"')) {
            return [];
        }

        $chooser = explode('</select>', explode('id="market-template"', $page, 2)[1], 2)[0];
        preg_match_all('/<option value="([A-Z]{2})"/', $chooser, $found);

        return $found[1];
    }

    private function buildTheTemplateTables(): void
    {
        Schema::dropIfExists('email_templates');
        Schema::create('email_templates', static function (Blueprint $table): void {
            $table->id();
            $table->string('template_name')->nullable();
            $table->string('user_type')->nullable();
            $table->string('template_design_name')->nullable();
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('banner_image')->nullable();
            $table->string('image')->nullable();
            $table->string('logo')->nullable();
            $table->string('button_name')->nullable();
            $table->string('button_url')->nullable();
            $table->string('footer_text')->nullable();
            $table->string('copyright_text')->nullable();
            $table->json('pages')->nullable();
            $table->json('social_media')->nullable();
            $table->json('hide_field')->nullable();
            $table->tinyInteger('button_content_status')->default(1);
            $table->tinyInteger('product_information_status')->default(1);
            $table->tinyInteger('order_information_status')->default(1);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });
        Schema::dropIfExists('social_medias');
        Schema::create('social_medias', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('link')->nullable();
            $table->string('icon')->nullable();
            $table->integer('active_status')->default(1);
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        (require database_path('migrations/' . self::MIGRATION))->up();
        app(MarketEmailTemplate::class)->forgetTheSchema();

        self::assertTrue(Schema::hasColumn('email_templates', MarketEmailTemplate::COLUMN), 'the column this screen writes is there');
    }

    /**
     * The PLATFORM's template rows, written by the real defaults.
     *
     * The screen writes these itself the first time it is opened -- which the tests of the screen above exercise -- but a test of the SAVE
     * should not have to render a page first to have something to save, so the same service the housekeeping uses is called here.
     */
    private function seedThePlatformsTemplates(): void
    {
        $service = new EmailTemplateService();

        foreach ($service->getEmailTemplateData(userType: self::USER_TYPE) as $name) {
            EmailTemplate::create($service->getAddData(
                userType: self::USER_TYPE,
                templateName: $name,
                hideField: $service->getHiddenField(userType: self::USER_TYPE, templateName: $name),
                title: $service->getTitleData(userType: self::USER_TYPE, templateName: $name),
                body: $service->getBodyData(userType: self::USER_TYPE, templateName: $name),
            ));
        }
    }

    private function takeTheMarketColumnAway(): void
    {
        Schema::table('email_templates', static function (Blueprint $table): void {
            $table->dropIndex('email_templates_market_type_name_idx');
            $table->dropColumn(MarketEmailTemplate::COLUMN);
        });
        app(MarketEmailTemplate::class)->forgetTheSchema();
    }

    private function buildTheSettingsEmployees(): void
    {
        DB::table('admin_roles')->insert([['id' => 4, 'name' => 'System settings', 'module_access' => json_encode(['system_settings']), 'status' => 1]]);
        DB::table('admins')->insert([
            ['id' => self::SETTINGS_ADMIN, 'name' => 'Settings', 'email' => 'settings@example.test', 'admin_role_id' => 4],
            ['id' => self::KUWAITI_SETTINGS_ADMIN, 'name' => 'Kuwaiti settings', 'email' => 'kw-settings@example.test', 'admin_role_id' => 4],
        ]);
    }

    private function buildTheCountryScopes(): void
    {
        // A country scope is only enforced once the products carry a market, so the real migration runs here too.
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();

        Schema::dropIfExists(StaffCountryScope::TABLE);
        Schema::create(StaffCountryScope::TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('country', 2);
            $table->timestamps();
        });
        DB::table(StaffCountryScope::TABLE)->insert([
            ['admin_id' => self::KUWAITI_SETTINGS_ADMIN, 'country' => 'KW', 'created_at' => now(), 'updated_at' => now()],
        ]);
        config(['gcc.staff.country_scopes' => true]);
        StaffCountryScope::forgetTheSchema();
    }

    private function seedTheLanguageSettings(): void
    {
        DB::table('business_settings')->insert([
            ['type' => 'language', 'value' => json_encode([
                ['id' => 1, 'name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true],
                ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => false],
            ])],
            ['type' => 'pnc_language', 'value' => json_encode(['en', 'sa'])],
            // The preview beside the editor renders the real e-mail design, which prints money, so it asks for the platform's currency.
            ['type' => 'system_default_currency', 'value' => '1'],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => 1, 'status' => 1],
        ]);
        clearWebConfigCacheKeys();
    }

    private function signInAs(int $admin): void
    {
        $this->actingAs(Admin::query()->findOrFail($admin), 'admin');
    }
}
