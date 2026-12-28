<?php

namespace Tests\Feature\Notifications;

use App\Enums\EmailTemplateKey;
use App\Http\Controllers\Admin\EmailTemplatesController;
use App\Models\EmailTemplate;
use App\Models\Translation;
use App\Repositories\EmailTemplatesRepository;
use App\Services\Notification\MarketEmailTemplate;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use App\Traits\EmailTemplateTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Storefront\OrderNotificationTestCase;

/**
 * I1-03's e-mail half: an e-mail about a Kuwaiti order is written from KUWAIT's template.
 *
 * **What was wrong.** `email_templates` holds one row per `(user_type, template_name)` for the whole installation -- the subject line, the
 * body, the button, the footer and the copyright notice -- and nothing on it named a market. The push half of this requirement was closed
 * with `notification_messages.storefront_country` and {@see \App\Services\Notification\MarketNotificationText}; the e-mail half was left,
 * so a Kuwaiti customer's order confirmation was still written from the platform's template, with the platform's footer and the platform's
 * copyright line, however many locales had been translated. A locale is not a market: the delivery promise, the returns window and the
 * legal footer of a Gulf company differ by country, not by language.
 *
 * **The unit is the ROW and not the field, and that is a decision this test pins.** The push resolver can fall back field by field because
 * its answer is one string. A template is five translated fields, a design, a button and its link: falling back field by field would post
 * an e-mail assembled out of two markets' templates -- Kuwait's body under the platform's footer -- which is harder to approve than either
 * template alone. So a market that has written a template is written from it whole, and one that has not is written from the platform's
 * whole.
 *
 * **What is asserted is the e-mail the RECIPIENT would have been sent**, rendered by the real mailer inside the real queued listener, read
 * out of the HTML that would have left the server. `Mail::fake()` is deliberately not used: it captures the mailable with its view
 * unrendered, and a resolver that answers correctly while the sender never asks it looks identical from inside the resolver.
 *
 * **Saudi Arabia cannot be moved by this mechanism**, and that is a property rather than a side effect: the platform row already IS the
 * default market's template, so the default market is read as the platform row even when somebody writes an SA override.
 *
 * Engine: SQLite (PHP 8.3.6). Nothing here is engine-specific -- one nullable column, read by equality -- but it runs on MySQL 8 and
 * MariaDB 11.4.2 in CI through the group that holds tests/Feature/Notifications.
 */
class AMarketsOwnEmailTemplateTest extends OrderNotificationTestCase
{
    private const MIGRATION = '2027_01_11_100000_add_storefront_to_email_templates_table.php';

    private const PLATFORM_TITLE = 'Your order is placed';

    private const PLATFORM_BODY = 'Order {orderId} is on its way';

    private const PLATFORM_FOOTER = 'Please contact us for any queries';

    private const PLATFORM_COPYRIGHT = 'Copyright 2026 Lavkoo. All rights reserved.';

    private const KUWAITI_TITLE = 'Your Kuwait order is placed';

    private const KUWAITI_BODY = 'Order {orderId} leaves our Kuwait pharmacy within two hours';

    private const KUWAITI_FOOTER = 'Lavkoo Kuwait, licence 12345, Salmiya';

    private const KUWAITI_COPYRIGHT = 'Copyright 2026 Lavkoo Kuwait W.L.L.';

    private const KUWAITI_TITLE_IN_ARABIC = 'تم إنشاء طلبك في الكويت';

    private const KUWAITI_BODY_IN_ARABIC = 'طلبك {orderId} يخرج من صيدليتنا في الكويت خلال ساعتين';

    private const PLATFORM_BODY_IN_ARABIC = 'طلبك {orderId} في الطريق';

    private const EMIRATI_ORDER = 9104;

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureTheEmailsTheMailerRenders();
        $this->runTheMarketTemplateMigration();
    }

    // ---- the text as shipped ----------------------------------------------------------------------------------------------------------------

    /** The rows of the templates are written when the panel's screen is first opened: before that a letter was promised and never written. */
    public function test_a_letter_whose_template_nobody_has_opened_yet_is_sent_as_it_is_shipped(): void
    {
        $sender = new class {
            use EmailTemplateTrait;

            public function send(string $template): void
            {
                $this->sendingMail(sendMailTo: 'reader@example.test', userType: 'customer', templateName: $template, data: [
                    'userName' => 'Reader', 'subject' => 'Password reset', 'title' => 'Password reset', 'passwordResetURL' => 'https://shop.example/reset/abc',
                ]);
            }
        };

        $sender->send(template: 'a-letter-no-list-names');
        self::assertSame([], $this->bodiesOfTheEmailsTheMailerSent());

        $sender->send(template: EmailTemplateKey::FORGET_PASSWORD);
        self::assertStringContainsString('https://shop.example/reset/abc', $this->bodyOfTheEmailTheMailerSent());
        self::assertSame(0, EmailTemplate::query()->count(), 'the row is the panel\'s to write');
    }

    // ---- the switch ships off ----------------------------------------------------------------------------------------------------------

    public function test_the_switch_ships_off_and_off_an_override_is_not_read_at_all(): void
    {
        self::assertFalse((bool) config('gcc.notifications.market_templates'), 'the switch ships off');

        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->switchStorefrontsOn();

        $this->placeOrderMailFor($this->aKuwaitiOrderFor($this->aCustomerWhoReads('en')));

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertStringContainsString(self::PLATFORM_FOOTER, $body, 'the platform of today: the one template, whatever a market has written');
        self::assertStringNotContainsString(self::KUWAITI_FOOTER, $body);
    }

    /**
     * With the switch off the resolver costs ONE config read and asks the database nothing, which is what keeps a `hasColumn` off every
     * e-mail this platform sends.
     */
    public function test_off_the_resolver_asks_the_database_nothing(): void
    {
        $statements = [];
        DB::listen(static function (\Illuminate\Database\Events\QueryExecuted $query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        self::assertNull(app(MarketEmailTemplate::class)->of(templateName: 'order-place', userType: 'customer', country: 'KW'));
        self::assertSame([], $statements, 'not even the schema is asked while the switch is off');
    }

    public function test_before_the_migration_has_run_the_switch_changes_nothing(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->takeTheMarketColumnAway();
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        self::assertFalse(app(MarketEmailTemplate::class)->isEnabled(), 'the switch alone is not enough: the column has to be there');

        $this->placeOrderMailFor($this->aKuwaitiOrderFor($this->aCustomerWhoReads('en')));

        self::assertStringContainsString(self::PLATFORM_FOOTER, $this->bodyOfTheEmailTheMailerSent());
    }

    // ---- the criterion -----------------------------------------------------------------------------------------------------------------

    public function test_an_email_about_a_kuwaiti_order_is_written_from_kuwaits_own_template(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        $order = $this->aKuwaitiOrderFor($this->aCustomerWhoReads('en'));
        $this->placeOrderMailFor($order);

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertStringContainsString('Order ' . $order->id . ' leaves our Kuwait pharmacy within two hours', $body, "Kuwait's own body, with the order it is about");
        self::assertStringNotContainsString(self::PLATFORM_BODY_IN_ARABIC, $body);
        self::assertStringNotContainsString('is on its way', $body, "and not the platform's body");
        self::assertSame(self::KUWAITI_TITLE, $this->titleInTheRenderedEmail($body), "the heading of the e-mail is Kuwait's too");
    }

    /**
     * The whole template moves together, which is the ROW-unit decision: the footer and the copyright notice of the e-mail are Kuwait's,
     * not the platform's under Kuwait's body. A field-by-field fallback would show the platform's legal footer on a Kuwaiti company's
     * message.
     */
    public function test_the_email_is_never_assembled_out_of_two_markets_templates(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        $this->placeOrderMailFor($this->aKuwaitiOrderFor($this->aCustomerWhoReads('en')));

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertSame(self::KUWAITI_FOOTER, $this->textInTheSlot(slot: 'view-footer-text', body: $body));
        self::assertSame(self::KUWAITI_COPYRIGHT, $this->textInTheSlot(slot: 'view-copyright-text', body: $body));
    }

    /** The override's OWN translation is what an Arabic-reading Kuwaiti customer is sent, not the platform's Arabic. */
    public function test_a_kuwaiti_customer_who_reads_arabic_is_sent_kuwaits_arabic(): void
    {
        $platform = $this->seedThePlatformTemplate();
        $this->translate($platform, locale: 'sa', values: ['body' => self::PLATFORM_BODY_IN_ARABIC]);
        $kuwait = $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->translate($kuwait, locale: 'sa', values: ['title' => self::KUWAITI_TITLE_IN_ARABIC, 'body' => self::KUWAITI_BODY_IN_ARABIC]);
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        $order = $this->aKuwaitiOrderFor($this->customerWhoReadsArabic());
        $this->placeOrderMailFor($order);

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertStringContainsString(str_replace('{orderId}', (string) $order->id, self::KUWAITI_BODY_IN_ARABIC), $body);
        self::assertStringNotContainsString(str_replace('{orderId}', (string) $order->id, self::PLATFORM_BODY_IN_ARABIC), $body, "and not the platform's Arabic");
        self::assertSame(self::KUWAITI_TITLE_IN_ARABIC, $this->titleInTheRenderedEmail($body));
    }

    /**
     * A market that has written a template but not translated it into this recipient's language is sent its OWN untranslated words, which
     * is today's fallback for every template row and is what the row-unit decision means for a language.
     */
    public function test_an_untranslated_override_sends_its_own_words_and_not_another_markets(): void
    {
        $platform = $this->seedThePlatformTemplate();
        $this->translate($platform, locale: 'sa', values: ['body' => self::PLATFORM_BODY_IN_ARABIC]);
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        $order = $this->aKuwaitiOrderFor($this->customerWhoReadsArabic());
        $this->placeOrderMailFor($order);

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertStringContainsString('Order ' . $order->id . ' leaves our Kuwait pharmacy', $body, "Kuwait's own untranslated body");
        self::assertStringNotContainsString(str_replace('{orderId}', (string) $order->id, self::PLATFORM_BODY_IN_ARABIC), $body, "and never the platform's Arabic under Kuwait's name");
    }

    // ---- what is left exactly as it is -------------------------------------------------------------------------------------------------

    public function test_a_market_with_no_template_of_its_own_is_written_from_the_platforms(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        $order = $this->sellOrderIn(country: 'AE', orderId: self::EMIRATI_ORDER, orderColumns: [
            'customer_id' => $this->aCustomerWhoReads('en')->id,
        ]);
        $this->placeOrderMailFor($order);

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertStringContainsString('Order ' . $order->id . ' is on its way', $body, 'the Emirates have written none, so the platform writes it');
        self::assertStringNotContainsString(self::KUWAITI_FOOTER, $body, "and certainly not Kuwait's");
    }

    /** The platform row IS the default market's template, so writing an SA override cannot move Saudi wording. */
    public function test_the_default_market_is_written_from_the_platform_row_even_when_an_sa_override_exists(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'SA');
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        $order = $this->sellOrderIn(country: 'SA', orderId: self::SA_ORDER, orderColumns: [
            'customer_id' => $this->aCustomerWhoReads('en')->id,
        ]);
        $this->placeOrderMailFor($order);

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertStringContainsString('Order ' . $order->id . ' is on its way', $body);
        self::assertStringNotContainsString(self::KUWAITI_FOOTER, $body, 'the SA row is not read as an override');
    }

    public function test_while_storefronts_are_off_an_order_of_another_market_is_written_from_the_platforms(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->readEachMarketsOwnTemplate();

        $order = $this->sellOrderIn(country: 'KW', orderId: self::KW_ORDER, orderColumns: [
            'customer_id' => $this->aCustomerWhoReads('en')->id,
        ]);
        $this->placeOrderMailFor($order);

        self::assertStringContainsString(self::PLATFORM_FOOTER, $this->bodyOfTheEmailTheMailerSent());
    }

    /**
     * An override switched off is read as NOT WRITTEN, so the platform's template is sent. `status` on this table decides whether the
     * admin screen offers a template and no sender checks it, so reading 0 as silence would let a template screen stop an order
     * confirmation -- a different and much larger decision than wording.
     */
    public function test_an_override_switched_off_sends_the_platforms_template_rather_than_nothing(): void
    {
        $this->seedThePlatformTemplate();
        $kuwait = $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $kuwait->update(['status' => 0]);
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        $order = $this->aKuwaitiOrderFor($this->aCustomerWhoReads('en'));
        $this->placeOrderMailFor($order);

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertStringContainsString('Order ' . $order->id . ' is on its way', $body);
        self::assertStringContainsString(self::PLATFORM_FOOTER, $body);
    }

    // ---- the platform's own readers still find the platform's own row ------------------------------------------------------------------

    /**
     * The trap the column lays, written as the case that would have caught it: the OVERRIDE row is created FIRST, so it has the lower id
     * and an unordered `first()` can hand it back. With the switch off the sender must still write from the platform's template -- "off
     * changes nothing" is the whole contract of the switch, and a market's row does not disappear when the switch is turned off again.
     */
    public function test_off_a_send_reads_the_platform_row_even_when_the_override_was_written_first(): void
    {
        $override = $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $platform = $this->seedThePlatformTemplate();
        self::assertLessThan($platform->id, $override->id, "the override is the lower id, which is what makes this a trap");
        $this->switchStorefrontsOn();

        $this->placeOrderMailFor($this->aKuwaitiOrderFor($this->aCustomerWhoReads('en')));

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertStringContainsString(self::PLATFORM_FOOTER, $body);
        self::assertStringNotContainsString(self::KUWAITI_FOOTER, $body, "a market's row is not read while the switch is off, whatever its id");
    }

    /**
     * A CENSUS, so a new reader of this table cannot quietly be handed a market's row. The admin screen edits the platform's templates and
     * its housekeeping counts them; the sender falls back to them. Each statement that reads the table for the platform has to carry the
     * narrowing, and a new one that does not fails here with its own line.
     */
    public function test_every_platform_read_of_the_template_table_narrows_to_the_platforms_own_row(): void
    {
        $files = [
            'app/Http/Controllers/Admin/EmailTemplatesController.php',
            'app/Traits/EmailTemplateTrait.php',
        ];
        $reads = 0;

        foreach ($files as $file) {
            $lines = preg_split('/\r?\n/', (string) file_get_contents(base_path($file))) ?: [];
            foreach ($lines as $number => $line) {
                $isARead = preg_match('/emailTemplatesRepo->(getFirstWhere|getListWhere|getList)\(|EmailTemplate::(with|where|query)\(/', $line) === 1;
                if (!$isARead) {
                    continue;
                }

                $statement = implode(' ', array_slice($lines, $number, 4));
                $reads++;
                self::assertMatchesRegularExpression(
                    '/thePlatformsOwnRow|thePlatformsTemplate|->of\(/',
                    $statement,
                    $file . ':' . ($number + 1) . ' reads email_templates for the platform and does not narrow to the platform\'s own row,'
                    . " so once a market writes a template of its own this read can be handed it instead",
                );
            }
        }

        self::assertGreaterThanOrEqual(5, $reads, 'every read of the table in these two files was examined');
    }

    /**
     * A context left bound to another market while the switch is OFF reads nothing. This is the case the `isEnabled()` guard exists for and
     * the only one that can tell it apart from the default-market rule: with storefronts off a request is bound to no market at all, so a
     * context that somehow still names Kuwait -- a worker that handled a Kuwaiti request before the switch was turned off -- must not be
     * served a market's template.
     */
    public function test_a_context_still_bound_to_a_market_while_storefronts_are_off_reads_the_platform_row(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->readEachMarketsOwnTemplate();
        $order = $this->sellOrderIn(country: 'KW', orderId: self::KW_ORDER, orderColumns: [
            'customer_id' => $this->aCustomerWhoReads('en')->id,
        ]);
        $this->bindTheContextTo('KW');

        self::assertFalse((bool) config('gcc.storefronts.enabled'), 'storefronts are off, which is the platform of today');
        self::assertNull(
            app(MarketEmailTemplate::class)->of(templateName: 'order-place', userType: 'customer'),
            'the market in force is read through the resolver, which answers for nobody while storefronts are off',
        );

        $this->placeOrderMailFor($order);

        self::assertStringContainsString(self::PLATFORM_FOOTER, $this->bodyOfTheEmailTheMailerSent());
    }

    /**
     * Two rows for one market -- which this table permits, because it has no unique key and never had one -- answer the SAME way on every
     * engine and on every request: the lowest id. Without the rule an installation that holds two would send one template today and the
     * other tomorrow, with nothing in the panel to explain it.
     */
    public function test_two_rows_for_one_market_answer_with_the_lowest_id(): void
    {
        $this->seedThePlatformTemplate();
        $first = $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $second = $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $second->update(['footer_text' => 'the second row, which must not be the one that is read']);
        self::assertLessThan($second->id, $first->id);
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();

        $this->placeOrderMailFor($this->aKuwaitiOrderFor($this->aCustomerWhoReads('en')));

        $body = $this->bodyOfTheEmailTheMailerSent();
        self::assertSame(self::KUWAITI_FOOTER, $this->textInTheSlot(slot: 'view-footer-text', body: $body));
        self::assertStringNotContainsString('the second row', $body);
    }

    /**
     * The ADMIN screen's own read, through the filter the controller builds: it edits the PLATFORM's template and never a market's. The
     * override is written FIRST so that it holds the lower id, which is what an unordered `first()` would be handed.
     */
    public function test_the_admin_screens_read_finds_the_platform_row_and_not_a_markets(): void
    {
        $override = $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $platform = $this->seedThePlatformTemplate();
        self::assertLessThan($platform->id, $override->id);

        $filter = (new \ReflectionMethod(EmailTemplatesController::class, 'thePlatformsTemplate'))
            ->invoke(app(EmailTemplatesController::class), templateName: 'order-place', userType: 'customer');
        $found = app(EmailTemplatesRepository::class)->getFirstWhere(params: $filter);

        self::assertSame($platform->id, $found?->id, "the screen edits the platform's wording, not one market's");
    }

    // ---- the leak this requirement exists to close -------------------------------------------------------------------------------------

    /**
     * One worker sends one market's e-mail after another's. The template is read inside the send, so the second message is not written from
     * the template the first one left in force -- the mail-account equivalent of this is
     * {@see MarketMailAccountTest::test_two_markets_messages_sent_by_one_worker_do_not_inherit_each_others_account}.
     */
    public function test_two_markets_emails_sent_by_one_worker_do_not_inherit_each_others_template(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');
        $this->readEachMarketsOwnTemplate();
        $this->switchStorefrontsOn();
        $customer = $this->aCustomerWhoReads('en');

        $kuwaiti = $this->aKuwaitiOrderFor($customer);
        $emirati = $this->sellOrderIn(country: 'AE', orderId: self::EMIRATI_ORDER, orderColumns: ['customer_id' => $customer->id]);

        $this->placeOrderMailFor($kuwaiti);
        $this->placeOrderMailFor($emirati);

        $bodies = $this->bodiesOfTheEmailsTheMailerSent();
        self::assertCount(2, $bodies);
        self::assertStringContainsString('Order ' . $kuwaiti->id . ' leaves our Kuwait pharmacy', $bodies[0]);
        self::assertStringContainsString(self::KUWAITI_FOOTER, $bodies[0]);
        self::assertStringContainsString('Order ' . $emirati->id . ' is on its way', $bodies[1], "the Emirati order is not written from Kuwait's template");
        self::assertStringContainsString(self::PLATFORM_FOOTER, $bodies[1]);
    }

    // ---- the migration -----------------------------------------------------------------------------------------------------------------

    /** The column may not be dropped while a market's template depends on it, or two templates for one name become two platform templates. */
    public function test_the_column_is_not_dropped_while_a_market_has_written_a_template(): void
    {
        $this->seedThePlatformTemplate();
        $this->giveTheMarketItsOwnTemplate(country: 'KW');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/email_templates holds a market override/');

        (require database_path('migrations/' . self::MIGRATION))->down();
    }

    // ---- the world ---------------------------------------------------------------------------------------------------------------------

    private function runTheMarketTemplateMigration(): void
    {
        (require database_path('migrations/' . self::MIGRATION))->up();
        app(MarketEmailTemplate::class)->forgetTheSchema();

        self::assertTrue(Schema::hasColumn('email_templates', MarketEmailTemplate::COLUMN), 'the migration under test ran');
    }

    private function takeTheMarketColumnAway(): void
    {
        DB::table('email_templates')->update([MarketEmailTemplate::COLUMN => null]);
        (require database_path('migrations/' . self::MIGRATION))->down();
        app(MarketEmailTemplate::class)->forgetTheSchema();

        self::assertFalse(Schema::hasColumn('email_templates', MarketEmailTemplate::COLUMN));
    }

    /** A storefront context bound to one market, as a request served from it leaves behind. */
    private function bindTheContextTo(string $country): void
    {
        $this->app->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: $country));
    }

    private function readEachMarketsOwnTemplate(): void
    {
        config(['gcc.notifications.market_templates' => true]);
        app(MarketEmailTemplate::class)->forgetTheSchema();
    }

    private function seedThePlatformTemplate(): EmailTemplate
    {
        return EmailTemplate::create([
            'template_name' => 'order-place', 'user_type' => 'customer', 'template_design_name' => 'order-place',
            'title' => self::PLATFORM_TITLE, 'body' => self::PLATFORM_BODY, 'status' => 1,
            'footer_text' => self::PLATFORM_FOOTER, 'copyright_text' => self::PLATFORM_COPYRIGHT,
        ]);
    }

    /**
     * One market's own template for the same name. The column is not on the model's fillable list, because nothing in the application
     * writes it yet -- a screen per market is the rest of I1-03 -- so it is written the way a migration-aware writer would.
     */
    private function giveTheMarketItsOwnTemplate(string $country): EmailTemplate
    {
        $row = EmailTemplate::create([
            'template_name' => 'order-place', 'user_type' => 'customer', 'template_design_name' => 'order-place',
            'title' => self::KUWAITI_TITLE, 'body' => self::KUWAITI_BODY, 'status' => 1,
            'footer_text' => self::KUWAITI_FOOTER, 'copyright_text' => self::KUWAITI_COPYRIGHT,
        ]);

        DB::table('email_templates')->where('id', $row->id)->update([MarketEmailTemplate::COLUMN => $country]);

        return $row->refresh();
    }

    /** @param array<string, string> $values */
    private function translate(EmailTemplate $row, string $locale, array $values): void
    {
        foreach ($values as $key => $value) {
            Translation::create([
                'translationable_type' => EmailTemplate::class, 'translationable_id' => $row->id,
                'locale' => $locale, 'key' => $key, 'value' => $value,
            ]);
        }
    }

    private function aKuwaitiOrderFor(object $customer): \App\Models\Order
    {
        return $this->sellOrderIn(country: 'KW', orderId: self::KW_ORDER, orderColumns: ['customer_id' => $customer->id]);
    }

    private function aCustomerWhoReads(string $language): \App\Models\User
    {
        return $this->makeCustomer(['app_language' => $language, 'f_name' => 'Noura', 'l_name' => 'Al Sabah']);
    }

    /** The heading the rendered e-mail carries, which the design writes from the template row's own `title`. */
    private function titleInTheRenderedEmail(string $body): string
    {
        self::assertSame(1, preg_match('/view-mail-title[^"]*"[^>]*>\s*(.*?)\s*</s', $body, $found), 'the e-mail has one heading');

        return html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5);
    }

    /** What the rendered e-mail put in one of its text slots, read out of the HTML by the class the design gives that slot. */
    private function textInTheSlot(string $slot, string $body): string
    {
        self::assertSame(1, preg_match('/class="[^"]*\b' . $slot . '"[^>]*>\s*(.*?)\s*</s', $body, $found), "the e-mail has one [{$slot}] slot");

        return html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5);
    }

    /** @return list<string> */
    private function bodiesOfTheEmailsTheMailerSent(): array
    {
        return collect(\Illuminate\Support\Facades\Mail::mailer(self::CAPTURING_MAILER)->getSymfonyTransport()->messages())
            ->map(static fn (object $message): string => (string) $message->getOriginalMessage()->getHtmlBody())
            ->values()
            ->all();
    }
}
