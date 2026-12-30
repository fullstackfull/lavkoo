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
use App\Models\NotificationMessage;
use App\Models\Translation;
use App\Services\Notification\MarketNotificationText;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;

/**
 * I1-03's write path: the admin screen where ONE market is given push wording of its own.
 *
 * `MarketNotificationText` has been able to READ a market's row since `2027_01_10_100000` added the column, and the resolver's own suite
 * ({@see AMarketsOwnNotificationWordingTest}) proves a Kuwaiti order's push comes from the Kuwaiti row. What did not exist was any way for
 * an operator to create that row: the column was reachable from a database client and from nowhere in the application, and a mechanism
 * nobody can reach is not a feature. This is the half that makes it usable, and the half where the ways to get it wrong are:
 *
 *  - **the two halves of one screen must not write each other's rows.** A market's row shares `(user_type, key)` with the platform's and
 *    the table has no unique key, so a save that forgot its market would rewrite the wording EVERY market falls back to. Asserted in both
 *    directions: a market's save leaves every platform row exactly as it was, and the platform's own save creates no market row;
 *  - **a save that names a market the employee may not write is REFUSED**, not quietly treated as a save of the platform's own. The two
 *    halves carry different fields -- the platform's by row id, a market's by message key -- so falling through would have found none of
 *    the market form's fields and written an empty message over every platform row. That is asserted by the platform's wording still
 *    being there afterwards, which is the thing that would have been lost;
 *  - **a market gets a row only for what it actually writes.** Opening Kuwait's tab creates nothing, so "this market says what the
 *    platform says" stays the default, and clearing the field again deletes the row rather than freezing a copy of today's platform words;
 *  - **what the screen wrote is what the resolver reads.** Asserted by asking the resolver, so a screen that writes a row no sender would
 *    ever find cannot pass.
 *
 * The real routes, the real controller, the real Blade and the real role check (`module:marketing` stays on) are used throughout.
 *
 * Engine: SQLite (PHP 8.3.6) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class AMarketsOwnWordingScreenTest extends TestCase
{
    use BuildsFulfillmentSchema;

    private const MIGRATION = '2027_01_10_100000_add_storefront_to_notification_messages_table.php';

    /** An employee whose role holds `marketing`, which is the permission this screen already sits behind, and whom nothing restricts. */
    private const MARKETING_ADMIN = 4;

    /** The same permission, restricted to Kuwait by {@see StaffCountryScope}. */
    private const KUWAITI_MARKETING_ADMIN = 5;

    private const A_KEY = 'order_pending_message';

    private const ANOTHER_KEY = 'order_delivered_message';

    private const KUWAITI_WORDING = 'Order {orderId} is on its way from our Kuwait pharmacy';

    private const KUWAITI_WORDING_IN_ARABIC = 'طلبك {orderId} في الطريق من صيدليتنا في الكويت';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
        $this->buildTheWordingTable();
        $this->buildTheMarketingEmployees();
        $this->buildTheCountryScopes();
        $this->seedTheLanguageSettings();

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class,
            NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        ToastMagic::clear();

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->signInAs(self::MARKETING_ADMIN);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('notification_messages');
        Schema::dropIfExists(StaffCountryScope::TABLE);

        parent::tearDown();
    }

    // ---- the chooser is offered only where a market may have wording of its own ---------------------------------------------------------

    public function test_while_storefronts_are_off_the_screen_offers_no_market_at_all(): void
    {
        config(['gcc.storefronts.enabled' => false]);

        $page = $this->openTheScreen();

        $page->assertOk();
        self::assertStringNotContainsString('id="market-wording"', $page->getContent(), 'a one-market platform was offered a market chooser');
    }

    public function test_before_the_migration_has_run_the_screen_offers_no_market(): void
    {
        $this->takeTheMarketColumnAway();

        $page = $this->openTheScreen();

        $page->assertOk();
        self::assertStringNotContainsString('id="market-wording"', $page->getContent(), 'a market was offered before there was anywhere to store one');
    }

    public function test_the_screen_offers_every_configured_market_to_an_unrestricted_employee(): void
    {
        $page = $this->openTheScreen();

        $page->assertOk()->assertSee('id="market-wording"', escape: false);
        self::assertSame(
            StorefrontResolver::fromConfig()->configuredCountries(),
            $this->marketsOffered($page->getContent()),
            'the markets offered are not the configured ones, in the order they were configured',
        );
    }

    /**
     * A market that is configured but not yet SELLING is offered, deliberately: wording is prepared before a market opens, not after, and
     * an operator who had to switch a half-written market on to give it words would be writing them in public.
     */
    public function test_a_market_that_is_not_active_yet_is_still_offered(): void
    {
        config(['gcc.storefronts.countries.AE.active' => false]);

        self::assertContains('AE', $this->marketsOffered($this->openTheScreen()->getContent()));
    }

    // ---- opening a market's tab writes nothing -----------------------------------------------------------------------------------------

    public function test_opening_a_markets_tab_creates_no_row_for_that_market(): void
    {
        $this->openTheScreen(market: 'KW')->assertOk();

        self::assertSame(0, $this->rowsOf(market: 'KW')->count(), 'merely looking at Kuwait gave Kuwait a copy of the platform wording');
        self::assertGreaterThan(0, $this->platformRows()->count(), 'the platform rows the screen is built from were not created');
    }

    public function test_the_markets_tab_shows_the_platform_wording_as_the_placeholder(): void
    {
        $this->openTheScreen()->assertOk();
        $platform = (string) $this->platformRows()->get(self::A_KEY)?->message;

        $page = $this->openTheScreen(market: 'KW')->assertOk()->getContent();

        self::assertStringContainsString('placeholder="' . e($platform) . '"', $page, 'the words this market is sent today are not shown');
        self::assertStringContainsString('name="message_' . self::A_KEY . '[]"', $page, 'the market form is keyed by the message key');
    }

    /** The words of an add-on that is switched off, or of an earlier version, were deleted by the first person who opened this screen. */
    public function test_a_message_the_screen_does_not_offer_keeps_what_somebody_wrote_when_the_screen_is_opened_and_saved(): void
    {
        NotificationMessage::query()->create(['user_type' => 'customer', 'key' => 'auction_won', 'message' => 'You won it']);

        $page = $this->openTheScreen()->assertOk()->getContent();
        $this->post(route('admin.push-notification.update'), ['type' => 'customer'])->assertRedirect();

        self::assertSame('You won it', NotificationMessage::query()->where('key', 'auction_won')->value('message'));
        self::assertStringNotContainsString('You won it', $page, 'a message nobody can send was offered');
    }

    // ---- the save ----------------------------------------------------------------------------------------------------------------------

    public function test_a_markets_save_writes_a_row_only_for_the_keys_it_filled(): void
    {
        $this->openTheScreen()->assertOk();

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => self::KUWAITI_WORDING])->assertRedirect();

        $rows = $this->rowsOf(market: 'KW');
        self::assertSame([self::A_KEY], $rows->keys()->all(), 'a market was given rows for messages it wrote nothing for');
        self::assertSame(self::KUWAITI_WORDING, (string) $rows->get(self::A_KEY)->message);
        self::assertSame('customer', (string) $rows->get(self::A_KEY)->user_type);
    }

    public function test_a_markets_save_leaves_every_platform_row_exactly_as_it_was(): void
    {
        $this->openTheScreen()->assertOk();
        $before = $this->platformRows()->map(static fn (NotificationMessage $row): array => [(string) $row->message, (int) $row->status])->all();

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => self::KUWAITI_WORDING, self::ANOTHER_KEY => 'Delivered in Kuwait']);

        $after = $this->platformRows()->map(static fn (NotificationMessage $row): array => [(string) $row->message, (int) $row->status])->all();
        self::assertSame($before, $after, 'a save of one market rewrote the wording every market falls back to');
    }

    /** The point of the whole mechanism: a row the screen wrote is a row the sender finds. */
    public function test_what_the_screen_wrote_is_what_the_resolver_reads_for_that_market(): void
    {
        config(['gcc.notifications.market_templates' => true]);
        $this->openTheScreen()->assertOk();

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => self::KUWAITI_WORDING]);

        self::assertSame(
            self::KUWAITI_WORDING,
            app(MarketNotificationText::class)->of(key: self::A_KEY, userType: 'customer', language: 'en', country: 'KW'),
            'the row the screen wrote is not the row a Kuwaiti push reads',
        );
        self::assertNull(
            app(MarketNotificationText::class)->of(key: self::A_KEY, userType: 'customer', language: 'en', country: 'AE'),
            'the row the screen wrote for Kuwait was read for another market',
        );
    }

    public function test_a_second_locale_is_stored_as_a_translation_of_the_markets_own_row(): void
    {
        $this->openTheScreen()->assertOk();
        $platformRowId = (int) $this->platformRows()->get(self::A_KEY)->id;

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => [
            'en' => self::KUWAITI_WORDING,
            'sa' => self::KUWAITI_WORDING_IN_ARABIC,
        ]]);

        $marketRowId = (int) $this->rowsOf(market: 'KW')->get(self::A_KEY)->id;
        $translations = Translation::query()->where('translationable_type', NotificationMessage::class)->get();

        self::assertCount(1, $translations);
        self::assertSame($marketRowId, (int) $translations->first()->translationable_id, 'the market wording was translated onto another row');
        self::assertNotSame($platformRowId, $marketRowId, 'the market wrote over the platform row');
        self::assertSame(self::KUWAITI_WORDING_IN_ARABIC, (string) $translations->first()->value);
        self::assertSame('sa', (string) $translations->first()->locale);
    }

    public function test_a_second_save_updates_the_markets_row_rather_than_adding_another(): void
    {
        $this->openTheScreen()->assertOk();
        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => self::KUWAITI_WORDING]);
        $first = (int) $this->rowsOf(market: 'KW')->get(self::A_KEY)->id;

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => 'Second thoughts about Kuwait']);

        $rows = $this->rowsOf(market: 'KW');
        self::assertCount(1, $rows, 'the second save left a second row for the same key, which the resolver would have to choose between');
        self::assertSame($first, (int) $rows->get(self::A_KEY)->id);
        self::assertSame('Second thoughts about Kuwait', (string) $rows->get(self::A_KEY)->message);
    }

    public function test_clearing_the_field_deletes_the_markets_row_and_its_translations(): void
    {
        config(['gcc.notifications.market_templates' => true]);
        $this->openTheScreen()->assertOk();
        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => [
            'en' => self::KUWAITI_WORDING,
            'sa' => self::KUWAITI_WORDING_IN_ARABIC,
        ]]);

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => '']);

        self::assertSame(0, $this->rowsOf(market: 'KW')->count(), 'the market kept a row after its wording was cleared');
        self::assertSame(0, Translation::query()->where('translationable_type', NotificationMessage::class)->count(), 'the cleared row left its translations behind');
        self::assertNull(
            app(MarketNotificationText::class)->of(key: self::A_KEY, userType: 'customer', language: 'en', country: 'KW'),
            'the market does not follow the platform again after its wording was cleared',
        );
    }

    public function test_a_markets_status_switch_is_its_own(): void
    {
        $this->openTheScreen()->assertOk();

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => self::KUWAITI_WORDING], on: false);

        self::assertSame(0, (int) $this->rowsOf(market: 'KW')->get(self::A_KEY)->status, 'the market switch was not stored');
        self::assertSame(1, (int) $this->platformRows()->get(self::A_KEY)->status, 'switching one market off switched the platform off');
    }

    public function test_a_text_written_in_arabic_only_is_kept_and_the_english_follows_the_platform(): void
    {
        config(['gcc.notifications.market_templates' => true]);
        $this->openTheScreen()->assertOk();

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => ['en' => '', 'sa' => self::KUWAITI_WORDING_IN_ARABIC]])->assertRedirect();

        $sent = fn (string $language): string|false|null => app(MarketNotificationText::class)->of(key: self::A_KEY, userType: 'customer', language: $language, country: 'KW');
        self::assertSame(self::KUWAITI_WORDING_IN_ARABIC, $sent('sa'), 'the Arabic text was lost because no English stood beside it');
        self::assertSame((string) $this->platformRows()->get(self::A_KEY)->message, $sent('en'));
    }

    public function test_emptying_one_language_takes_that_language_alone_away(): void
    {
        $this->openTheScreen()->assertOk();
        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => ['en' => self::KUWAITI_WORDING, 'sa' => self::KUWAITI_WORDING_IN_ARABIC]]);

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => ['en' => self::KUWAITI_WORDING, 'sa' => '']]);

        self::assertSame(self::KUWAITI_WORDING, (string) $this->rowsOf(market: 'KW')->get(self::A_KEY)->message);
        self::assertSame(0, Translation::query()->where('translationable_type', NotificationMessage::class)->count());
    }

    public function test_a_message_is_switched_off_for_one_market_without_writing_a_text(): void
    {
        config(['gcc.notifications.market_templates' => true]);
        $this->openTheScreen()->assertOk();

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => ''], on: false);
        self::assertFalse(app(MarketNotificationText::class)->of(key: self::A_KEY, userType: 'customer', language: 'en', country: 'KW'));

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => '']);
        self::assertSame(0, $this->rowsOf(market: 'KW')->count(), 'a market that says and does what the platform does keeps no row');
    }

    // ---- the employee's own markets ----------------------------------------------------------------------------------------------------

    public function test_a_restricted_employee_is_offered_their_own_market_and_no_other(): void
    {
        $this->signInAs(self::KUWAITI_MARKETING_ADMIN);

        self::assertSame(['KW'], $this->marketsOffered($this->openTheScreen()->assertOk()->getContent()));
    }

    public function test_a_market_outside_the_employees_scope_is_shown_the_platforms_own_screen(): void
    {
        $this->signInAs(self::KUWAITI_MARKETING_ADMIN);

        $page = $this->openTheScreen(market: 'AE')->assertOk()->getContent();

        self::assertStringNotContainsString('name="message_' . self::A_KEY . '[]"', $page, 'the market form was served for a market this employee may not write');
        self::assertStringContainsString('name="message' . (int) $this->platformRows()->get(self::A_KEY)->id . '[]"', $page, 'the platform screen was not served instead');
    }

    /**
     * The refusal that matters. Before it, this POST fell through to the platform's save, which takes its fields by ROW ID and would have
     * found none of them -- writing a null message and a false status over every platform row for this user type. What is asserted is not
     * the toast: it is that the wording every market falls back to is still there.
     */
    public function test_a_save_that_names_a_market_the_employee_may_not_write_is_refused_and_writes_nothing(): void
    {
        $this->openTheScreen()->assertOk();
        $before = $this->platformRows()->map(static fn (NotificationMessage $row): array => [(string) $row->message, (int) $row->status])->all();
        $this->signInAs(self::KUWAITI_MARKETING_ADMIN);

        $this->saveTheMarket(market: 'AE', words: [self::A_KEY => 'Wording for a market that is not mine'])->assertRedirect();

        self::assertSame(0, $this->rowsOf(market: 'AE')->count(), 'another market was given wording by an employee restricted to Kuwait');
        self::assertSame($before, $this->platformRows()->map(static fn (NotificationMessage $row): array => [(string) $row->message, (int) $row->status])->all());
    }

    public function test_a_save_that_names_a_market_while_the_mechanism_is_unavailable_is_refused(): void
    {
        $this->openTheScreen()->assertOk();
        $before = $this->platformRows()->map(static fn (NotificationMessage $row): array => [(string) $row->message, (int) $row->status])->all();
        config(['gcc.storefronts.enabled' => false]);

        $this->saveTheMarket(market: 'KW', words: [self::A_KEY => self::KUWAITI_WORDING])->assertRedirect();

        self::assertSame(0, $this->rowsOf(market: 'KW')->count());
        self::assertSame($before, $this->platformRows()->map(static fn (NotificationMessage $row): array => [(string) $row->message, (int) $row->status])->all());
    }

    // ---- the platform's own save is the save it has always been ------------------------------------------------------------------------

    public function test_the_platforms_own_save_writes_the_platform_row_and_creates_no_market_row(): void
    {
        $this->openTheScreen()->assertOk();
        $row = $this->platformRows()->get(self::A_KEY);

        $this->post(route('admin.push-notification.update'), [
            'type' => 'customer',
            'lang' . $row->id => ['en'],
            'message' . $row->id => ['The platform has had second thoughts'],
            'status' . $row->id => 1,
        ])->assertRedirect();

        self::assertSame('The platform has had second thoughts', (string) $this->platformRows()->get(self::A_KEY)->message);
        self::assertSame(0, NotificationMessage::query()->whereNotNull(MarketNotificationText::COLUMN)->count(), 'the platform save wrote a market row');
    }

    /** What nobody wrote in a language is said to be missing, and a text that is emptied goes: until now it was filled with the English one, and stayed. */
    public function test_a_text_that_is_emptied_goes_and_its_field_stays_empty(): void
    {
        $this->openTheScreen()->assertOk();
        $row = $this->platformRows()->get(self::A_KEY);
        $save = fn (?string $arabic) => $this->post(route('admin.push-notification.update'), [
            'type' => 'customer',
            'lang' . $row->id => ['en', 'sa'],
            'message' . $row->id => ['Your order is here', $arabic],
            'status' . $row->id => 1,
        ])->assertRedirect(route('admin.push-notification.index', ['type' => 'customer']));
        $kept = static fn (): array => Translation::query()->where('translationable_type', NotificationMessage::class)->where('locale', 'sa')->pluck('value')->all();

        $save('وصل طلبك');
        self::assertSame(['وصل طلبك'], $kept());

        $save(null);
        self::assertSame([], $kept());
        self::assertSame(1, substr_count($this->openTheScreen()->getContent(), '>Your order is here</textarea>'), 'the English text was offered as the Arabic one');
    }

    /**
     * An installation leaves a note to its owner where a text belongs, and the screen offered it as the text of every language, so the first save stored it as a translation too.
     * A field nobody filled in is empty now, the sentence that is sent stands behind it, and saving the screen as it is keeps it so.
     */
    public function test_a_note_to_the_owner_is_no_text_of_the_message_and_the_sentence_that_is_sent_stands_behind_its_field(): void
    {
        $this->openTheScreen()->assertOk();
        $row = $this->platformRows()->get(self::A_KEY);
        $row->update(['message' => 'order pen message']);
        Translation::create(['translationable_type' => NotificationMessage::class, 'translationable_id' => $row->id, 'locale' => 'sa', 'key' => self::A_KEY, 'value' => 'order pen message']);

        $page = $this->openTheScreen()->assertOk()->getContent();
        self::assertStringNotContainsString('order pen message', $page);
        self::assertSame(['', ''], $this->textsOffered(page: $page, row: $row));
        self::assertStringContainsString('data-k-ready="We have received your order no. {orderId}. Thank you."', $page);
        self::assertStringContainsString('data-k-ready="استلمنا طلبك رقم {orderId}. شكرًا لك."', $page);

        $this->post(route('admin.push-notification.update'), [
            'type' => 'customer', 'lang' . $row->id => ['en', 'sa'], 'message' . $row->id => $this->textsOffered(page: $page, row: $row), 'status' . $row->id => 1,
        ])->assertRedirect();

        self::assertNull($row->fresh()->message);
        self::assertSame(0, $row->translations()->count(), 'the note of the installation is still stored as the Arabic text');
        self::assertSame(['', ''], $this->textsOffered(page: $this->openTheScreen()->getContent(), row: $row));
    }

    /** A market follows the platform where it says nothing itself, so what stands behind its field is what the platform sends to a reader of that language. */
    public function test_a_market_reads_behind_each_field_what_the_platform_sends_in_that_language(): void
    {
        $this->openTheScreen()->assertOk();
        $this->platformRows()->get(self::A_KEY)->update(['message' => 'order pen message']);
        $this->platformRows()->get(self::ANOTHER_KEY)->update(['message' => 'It is with you']);

        $page = $this->openTheScreen(market: 'KW')->assertOk()->getContent();

        self::assertStringNotContainsString('order pen message', $page);
        self::assertStringContainsString('placeholder="We have received your order no. {orderId}. Thank you."', $page);
        self::assertStringContainsString('placeholder="استلمنا طلبك رقم {orderId}. شكرًا لك."', $page);
        self::assertSame(2, substr_count($page, 'placeholder="It is with you"'), 'both languages follow the text that was written for everybody');
    }

    // ---- the world ---------------------------------------------------------------------------------------------------------------------

    /** @return list<string> what stands in the fields of one message, language by language */
    private function textsOffered(string $page, NotificationMessage $row): array
    {
        preg_match_all('/<textarea name="message' . $row->id . '\[\]"[^>]*>(.*?)<\/textarea>/s', $page, $found);

        return array_map(html_entity_decode(...), $found[1]);
    }

    private function openTheScreen(?string $market = null, string $tab = 'customer'): \Illuminate\Testing\TestResponse
    {
        return $this->get(route('admin.push-notification.index', array_filter(['type' => $tab, 'market' => $market])));
    }

    /**
     * Posts the market form as the screen does: one `lang_<key>[]` and one `message_<key>[]` per locale, and a status switch that is
     * absent when it is off, which is what an unchecked checkbox sends.
     *
     * @param array<string, string|array<string, string>> $words the key's words, or its words by locale
     */
    private function saveTheMarket(string $market, array $words, bool $on = true, string $tab = 'customer'): \Illuminate\Testing\TestResponse
    {
        $form = ['type' => 'customer', 'tab' => $tab, 'market' => $market];

        foreach ($words as $key => $written) {
            $byLocale = is_array($written) ? $written : ['en' => $written];
            $form['lang_' . $key] = array_keys($byLocale);
            $form['message_' . $key] = array_values($byLocale);

            if ($on) {
                $form['status_' . $key] = 1;
            }
        }

        return $this->post(route('admin.push-notification.update'), $form);
    }

    /** @return \Illuminate\Support\Collection<string, NotificationMessage> */
    private function rowsOf(string $market): \Illuminate\Support\Collection
    {
        return NotificationMessage::query()->where(MarketNotificationText::COLUMN, $market)->orderBy('id')->get()->keyBy('key');
    }

    /** @return \Illuminate\Support\Collection<string, NotificationMessage> */
    private function platformRows(string $userType = 'customer'): \Illuminate\Support\Collection
    {
        return NotificationMessage::query()
            ->where('user_type', $userType)
            ->whereNull(MarketNotificationText::COLUMN)
            ->orderBy('key')
            ->get()
            ->keyBy('key');
    }

    /** @return list<string> the markets the chooser offers, in the order it offers them */
    private function marketsOffered(string $page): array
    {
        if (!str_contains($page, 'id="market-wording"')) {
            return [];
        }

        $chooser = explode('</select>', explode('id="market-wording"', $page, 2)[1], 2)[0];
        preg_match_all('/<option value="([A-Z]{2})"/', $chooser, $found);

        return $found[1];
    }

    private function buildTheWordingTable(): void
    {
        Schema::dropIfExists('notification_messages');
        Schema::create('notification_messages', static function (Blueprint $table): void {
            $table->id();
            $table->string('user_type')->nullable();
            $table->string('key')->nullable();
            $table->text('message')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        (require database_path('migrations/' . self::MIGRATION))->up();
        app(MarketNotificationText::class)->forgetTheSchema();

        self::assertTrue(Schema::hasColumn('notification_messages', MarketNotificationText::COLUMN), 'the column this screen writes is there');
    }

    private function takeTheMarketColumnAway(): void
    {
        Schema::table('notification_messages', static function (Blueprint $table): void {
            $table->dropIndex('notif_messages_market_type_key_idx');
            $table->dropColumn(MarketNotificationText::COLUMN);
        });
        app(MarketNotificationText::class)->forgetTheSchema();
    }

    private function buildTheMarketingEmployees(): void
    {
        DB::table('admin_roles')->insert([['id' => 4, 'name' => 'Marketing', 'module_access' => json_encode(['marketing']), 'status' => 1]]);
        DB::table('admins')->insert([
            ['id' => self::MARKETING_ADMIN, 'name' => 'Marketing', 'email' => 'marketing@example.test', 'admin_role_id' => 4],
            ['id' => self::KUWAITI_MARKETING_ADMIN, 'name' => 'Kuwaiti marketing', 'email' => 'kw-marketing@example.test', 'admin_role_id' => 4],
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
            ['admin_id' => self::KUWAITI_MARKETING_ADMIN, 'country' => 'KW', 'created_at' => now(), 'updated_at' => now()],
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
        ]);
        clearWebConfigCacheKeys();
    }

    private function signInAs(int $admin): void
    {
        $this->actingAs(Admin::query()->findOrFail($admin), 'admin');
    }
}
