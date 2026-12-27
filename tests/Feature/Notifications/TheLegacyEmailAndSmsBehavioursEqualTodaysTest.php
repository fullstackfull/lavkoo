<?php

namespace Tests\Feature\Notifications;

use App\Traits\EmailTemplateTrait;
use App\Utils\SMSModule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Storefront\OrderNotificationTestCase;

/**
 * I1-10: the e-mail variable substitution and the SMS provider order equal today's, pinned where nothing pinned them.
 *
 * Both halves were named by I1-10's two criteria and held by no test in any tree: `EmailTemplateTrait::textVariableFormat` is what turns
 * `{orderId}` into a number in every one of this platform's e-mail templates, and `SMSModule::send` is the fixed chain of six gateways a
 * one-time code travels down. Neither is being changed by the storefront work -- which is the point of the criterion -- so what is wanted
 * is a FENCE: the day somebody reorders the chain, renames a placeholder or adds one to the title, these cases say so.
 *
 * Two quirks are pinned AS THEY ARE, and both are customer-visible if they ever fire. They are recorded here and on the card rather than
 * corrected, because changing either changes the text a customer receives:
 *
 *   1. `{shopId}` in a BODY is substituted only when a shop NAME was also passed -- the guard on that line reads `$shopName`, not
 *      `$shopId` -- so a caller that passes a shop id and no name leaves the literal `{shopId}` in the message.
 *   2. A TITLE is substituted with six of the eight placeholders, and the two that are left behave DIFFERENTLY from each other --
 *      measured, not assumed. `{shopId}` is not passed to the title's call, but the guard on its line reads the shop NAME, which the
 *      title's call DOES pass, so the replacement runs with a null id and the placeholder is replaced by NOTHING: a subject line that
 *      held a shop id loses it silently, which is worse than keeping it. `{emailId}` has no such guard and survives as written, so it
 *      reaches the customer in the subject line of the e-mail.
 *
 * Every assertion is read out of the e-mail THE MAILER RENDERED, not out of the mailable, so what is measured is the text that left.
 */
class TheLegacyEmailAndSmsBehavioursEqualTodaysTest extends OrderNotificationTestCase
{
    /** The six gateways of `SMSModule::send`, in the order it tries them, and `not_found` when none of them is on. */
    private const GATEWAY_ORDER = ['twilio', 'nexmo', '2factor', 'msg91', 'releans', 'alphanet_sms'];

    /** Every placeholder `textVariableFormat` knows, with what this test passes for it. */
    private const PLACEHOLDERS = [
        'userName' => 'Sara Alharbi',
        'adminName' => 'The platform owner',
        'vendorName' => 'Al Nahdi',
        'shopName' => 'Al Nahdi Pharmacy',
        'shopId' => '41',
        'deliveryManName' => 'Faisal',
        'orderId' => '100042',
        'emailId' => 'sara@example.test',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureTheEmailsTheMailerRenders();
        // `MailAccount::forThisMessage` writes the LEGACY top-level `mail.*` keys of this installation and purges the built mailer, so
        // the driver has to be the capturing one there too or the send resolves a transport this container has not got -- and the trait
        // swallows the failure, which would read as "the platform sent nothing".
        config(['mail.driver' => 'array', 'mail.mailer' => 'array']);
        $this->createTheAddonSettingsTable();
    }

    /** `addon_settings` lives in the installation dump rather than in a migration, so every suite that reads it builds it. */
    private function createTheAddonSettingsTable(): void
    {
        if (Schema::hasTable('addon_settings')) {
            return;
        }

        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }

    public function test_every_placeholder_of_a_body_is_replaced_with_what_the_caller_passed(): void
    {
        $this->seedTemplateWhoseBodyAndTitleHoldEveryPlaceholder();

        $this->sendTheTemplate(self::PLACEHOLDERS);

        // The sentence of the BODY, not the whole page: the title is rendered into the same HTML and the title is a different call
        // with a different list of placeholders (the case below).
        $body = $this->sentenceOfTheRenderedBody();
        foreach (self::PLACEHOLDERS as $placeholder => $value) {
            $this->assertStringContainsString($value, $body, "{{$placeholder}} was not replaced in the body");
            $this->assertStringNotContainsString('{' . $placeholder . '}', $body, "the literal {{$placeholder}} reached the customer");
        }
        $this->assertStringContainsString('Dear Sara Alharbi', $body);
    }

    /**
     * Quirk 1, pinned and NOT corrected: the guard on the `{shopId}` line reads the shop NAME.
     *
     * A caller with a shop id and no name is not hypothetical -- the data array is assembled per sender, and a sender that knows which
     * shop an order belongs to without carrying its name is one line of code away. What the customer then receives is the word `{shopId}`
     * in the middle of a sentence.
     */
    public function test_the_shop_id_of_a_body_is_replaced_only_when_a_shop_name_is_passed_as_well(): void
    {
        $this->seedTemplateWhoseBodyAndTitleHoldEveryPlaceholder();

        $this->sendTheTemplate(['orderId' => '100042', 'shopId' => '41']);

        $body = $this->sentenceOfTheRenderedBody();
        $this->assertStringContainsString('100042', $body, 'the order id is replaced, so the substitution ran at all');
        $this->assertStringContainsString('{shopId}', $body, 'RECORDED, NOT FIXED: the shop id is replaced only when a shop name comes with it');
        $this->assertStringNotContainsString('41', $body);
    }

    /** Quirk 2, pinned and NOT corrected: the title's call passes six of the eight placeholders. */
    public function test_a_title_replaces_six_placeholders_and_leaves_the_shop_id_and_the_e_mail_address_as_written(): void
    {
        $this->seedTemplateWhoseBodyAndTitleHoldEveryPlaceholder();

        $this->sendTheTemplate(self::PLACEHOLDERS);

        $title = $this->titleOfTheRenderedEmail();
        foreach (['userName', 'adminName', 'vendorName', 'shopName', 'deliveryManName', 'orderId'] as $replaced) {
            $this->assertStringContainsString(self::PLACEHOLDERS[$replaced], $title, "{{$replaced}} was not replaced in the title");
        }
        // RECORDED, NOT FIXED, and the two behave differently: the shop id is replaced by NOTHING, because the guard on its line reads
        // the shop NAME -- which the title's call does pass -- while the id it would substitute is null. The e-mail address has no such
        // guard and survives as written, into the subject line of a real message.
        $this->assertStringNotContainsString('{shopId}', $title, 'the shop id placeholder is not left as written');
        $this->assertStringNotContainsString(self::PLACEHOLDERS['shopId'], $title, 'and it is not replaced with the id either: a subject line loses it silently');
        $this->assertStringContainsString('Al Nahdi Pharmacy /  / Faisal', $title, 'what is left where the shop id stood is an empty space');
        $this->assertStringContainsString('{emailId}', $title, 'the e-mail address reaches the customer as written');
    }

    public function test_a_template_that_holds_no_placeholder_is_sent_exactly_as_it_is(): void
    {
        $this->seedEmailTemplate(templateName: 'plain-note', userType: 'customer', titleInEnglish: 'A plain subject', titleInArabic: 'موضوع', design: 'registration');
        DB::table('email_templates')->where('template_name', 'plain-note')->update(['body' => 'Nothing in this sentence is a placeholder.']);

        $this->sendTheTemplate(self::PLACEHOLDERS, template: 'plain-note');

        $this->assertStringContainsString('Nothing in this sentence is a placeholder.', $this->bodyOfTheEmailTheMailerSent());
        $this->assertSame('A plain subject', $this->titleOfTheRenderedEmail());
    }

    /**
     * The SMS chain: six gateways in one fixed order, and `not_found` when none of them is switched on.
     *
     * The ORDER is read behaviourally rather than from the source, out of the queries the chain makes: `get_settings` asks
     * `addon_settings` for one `key_name` per gateway, so the ordered list of those bindings IS the order the platform tries them in. With
     * every gateway switched off the whole chain is walked and nothing is sent, which is what makes this case safe to run -- each of the
     * six senders below it talks to its provider over cURL, which no test double can intercept.
     */
    public function test_the_six_sms_gateways_are_asked_for_in_the_order_this_platform_has_always_tried_them(): void
    {
        $this->givenEveryGatewayIsConfiguredAndSwitchedOff();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $answer = SMSModule::send('+966500000000', '123456');
        DB::disableQueryLog();

        $this->assertSame('not_found', $answer, 'a platform with no gateway switched on sends nothing and says so');
        $this->assertSame(self::GATEWAY_ORDER, $this->gatewaysAskedFor(), 'the order the chain tries its gateways in has changed');
    }

    public function test_the_chain_stops_asking_once_a_gateway_answers_that_it_is_on(): void
    {
        $this->givenEveryGatewayIsConfiguredAndSwitchedOff();
        DB::table('addon_settings')->where('key_name', '2factor')->update(['live_values' => json_encode(['status' => 1, 'api_key' => 'k'])]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            SMSModule::send('+966500000000', '123456');
        } catch (\Throwable) {
            // The third gateway sends over cURL and there is no provider here. What this case is about is which gateways were ASKED
            // about before that attempt, and the queries for them have already been made.
        }
        DB::disableQueryLog();

        // `2factor` appears twice because its own sender reads its configuration again, which is the platform as it is and is pinned
        // rather than tidied; what this case is about is that nothing BELOW it was asked.
        $this->assertSame(['twilio', 'nexmo', '2factor', '2factor'], $this->gatewaysAskedFor(), 'the chain asked about a gateway below the one that answered');
    }

    /** The one sentence of the body, out of the rendered page: the design partial prints it inside a `view-mail-body` block. */
    private function sentenceOfTheRenderedBody(): string
    {
        $html = $this->bodyOfTheEmailTheMailerSent();
        $this->assertSame(1, preg_match('/<div[^>]*view-mail-body[^>]*>(?<body>.*?)<\\/div>/s', $html, $match), 'the e-mail has no body block');

        return trim((string) $match['body']);
    }

    /**
     * The title of the one e-mail that left, read out of the heading the design partial renders.
     *
     * The base class's `titleOfTheEmailSent()` reads the mailable through `Mail::assertSent`, which needs `Mail::fake()` -- and faking
     * the mailer leaves the view unrendered, so the substitution would be read before it had happened. This reads the rendered message.
     */
    private function titleOfTheRenderedEmail(): string
    {
        $html = $this->bodyOfTheEmailTheMailerSent();
        $this->assertSame(1, preg_match('/<h[1-3][^>]*class="[^"]*view-mail-title[^"]*"[^>]*>\\s*(?<title>.*?)\\s*<\\/h[1-3]>/s', $html, $match), 'the e-mail has no title heading');

        return trim((string) $match['title']);
    }

    /** @return list<string> the gateways `get_settings` was asked about, in the order it asked */
    private function gatewaysAskedFor(): array
    {
        $asked = [];
        foreach (DB::getQueryLog() as $query) {
            if (!str_contains((string) $query['query'], 'addon_settings') || !in_array('sms_config', $query['bindings'], true)) {
                continue;
            }
            foreach ($query['bindings'] as $binding) {
                if (in_array($binding, self::GATEWAY_ORDER, true)) {
                    $asked[] = (string) $binding;
                }
            }
        }

        return $asked;
    }

    private function givenEveryGatewayIsConfiguredAndSwitchedOff(): void
    {
        foreach (self::GATEWAY_ORDER as $gateway) {
            DB::table('addon_settings')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'key_name' => $gateway,
                'settings_type' => 'sms_config',
                'mode' => 'live',
                'is_active' => 1,
                'live_values' => json_encode(['status' => 0]),
                'test_values' => json_encode(['status' => 0]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function seedTemplateWhoseBodyAndTitleHoldEveryPlaceholder(): void
    {
        $withEveryPlaceholder = implode(' / ', array_map(static fn (string $key) => '{' . $key . '}', array_keys(self::PLACEHOLDERS)));

        $this->seedEmailTemplate(templateName: 'every-placeholder', userType: 'customer', titleInEnglish: $withEveryPlaceholder, titleInArabic: 'عنوان', design: 'registration');
        DB::table('email_templates')->where('template_name', 'every-placeholder')
            ->update(['body' => 'Dear ' . $withEveryPlaceholder . ', thank you.']);
    }

    /**
     * The real trait, called the way every one of its twenty-seven callers calls it.
     *
     * `sendingMail` is protected, so it is reached through a throwaway class that uses the trait -- which is the trait under test and not
     * a copy of it.
     *
     * @param array<string, string> $data
     */
    private function sendTheTemplate(array $data, string $template = 'every-placeholder'): void
    {
        $sender = new class () {
            use EmailTemplateTrait;

            /** @param array<string, string> $data */
            public function sendIt(string $to, string $template, array $data): void
            {
                $this->sendingMail(sendMailTo: $to, userType: 'customer', templateName: $template, data: $data);
            }
        };

        $sender->sendIt('sara@example.test', $template, $data + ['subject' => 'A subject']);
    }
}
