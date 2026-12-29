<?php

namespace Tests\Feature\Notifications;

use App\Events\CustomerStatusUpdateEvent;
use App\Http\Controllers\Admin\EmailTemplatesController;
use App\Models\EmailTemplate;
use App\Services\EmailTemplateService;
use App\Services\Notification\MarketEmailTemplate;
use App\Services\Notification\MarketTemplateWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Storefront\OrderNotificationTestCase;

/**
 * A shop that has been open for a while holds letters its first script wrote: English, with the name and the address the shop had that day standing in the text. Where nobody has touched one,
 * the customer reads the words of today in his own language under the name of today. One word of the owner's keeps it his.
 */
final class AStoredLetterNobodyWroteOverGoesOutInTheWordsOfTodayTest extends OrderNotificationTestCase
{
    private const LETTERS = __DIR__ . '/../../Fixtures/letters-of-the-first-script.php';

    private const NAME_THEN = 'Rose Corner';

    private const ADDRESS_THEN = 'https://rose-corner.test';

    private const NAME_NOW = 'Jasmine House';

    private const FOOT = 'Please contact us for any queries, we are always happy to help.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureTheEmailsTheMailerRenders();
        $this->setStoreLanguages(default: 'sa');
        DB::table('business_settings')->updateOrInsert(['type' => 'company_name'], ['value' => self::NAME_NOW]);
        Cache::flush();
        $this->fillTheRowsAsTheFirstScriptDid();
        $this->travel(1)->days();
    }

    #[DataProvider('letters')]
    public function test_every_letter_of_the_first_script_is_known_again_whatever_the_shop_is_called_today(string $letter): void
    {
        $row = $this->stored(letter: $letter);

        $this->assertSame(['title', 'body', 'footer_text', 'copyright_text'], (new EmailTemplateService)->fieldsNobodyWroteOver(template: $row));
    }

    /** @return array<string, array{string}> */
    public static function letters(): array
    {
        return array_map(static fn (string $letter): array => [$letter], array_combine(array_keys(require self::LETTERS), array_keys(require self::LETTERS)));
    }

    #[DataProvider('lettersThatNameTheShop')]
    public function test_the_reader_gets_it_in_his_language_and_under_the_name_of_today(string $letter, string $words): void
    {
        $sent = $this->sent(letter: $letter);

        $this->assertStringContainsString($this->inArabic(words: $words), $sent);
        $this->assertStringContainsString(self::NAME_NOW, $sent);
        foreach ([self::NAME_THEN, self::ADDRESS_THEN, 'Hi ', 'All right reserved', 'happy to help'] as $ofTheOldLetter) {
            $this->assertStringNotContainsString($ofTheOldLetter, $sent);
        }
    }

    public static function lettersThatNameTheShop(): array
    {
        return [
            'a customer is blocked' => ['customer account-block', 'mail_text_account_block'],
            'a customer is let in again' => ['customer account-unblock', 'mail_text_account_unblock'],
            'a customer of the till' => ['customer registration-from-pos', 'mail_text_registration_from_pos'],
            'a shop has applied' => ['vendor registration', 'mail_text_registration'],
            'a shop is let in' => ['vendor registration-approved', 'mail_text_registration_approved'],
            'a shop is not let in' => ['vendor registration-denied', 'mail_text_registration_denied'],
            'a shop is suspended' => ['vendor account-suspended', 'mail_text_account_suspended'],
            'a shop is open again' => ['vendor account-activation', 'mail_text_account_activation'],
        ];
    }

    /** Each word of the body in turn, so that no single change can slip through. */
    #[DataProvider('letters')]
    public function test_one_word_of_the_owners_in_the_body_keeps_the_whole_letter_his(string $letter): void
    {
        $row = $this->stored(letter: $letter);
        $body = (string) $row->getRawOriginal('body');
        preg_match_all('/(?<![<\/{"\w=])\p{L}{2,}(?![\w}"=>])/u', $body, $words, PREG_OFFSET_CAPTURE);
        $this->assertNotEmpty($words[0]);

        foreach ($words[0] as [$word, $at]) {
            $row->setRawAttributes(['body' => substr_replace($body, 'Dear', $at, strlen($word))] + $row->getAttributes(), sync: true);

            $this->assertSame([], (new EmailTemplateService)->fieldsNobodyWroteOver(template: $row), "'{$word}' became 'Dear' in {$letter}");
        }
    }

    public function test_a_letter_the_owner_changed_by_one_word_leaves_as_he_wrote_it(): void
    {
        $row = $this->stored(letter: 'customer account-block');
        $row->update(['body' => str_replace('support center', 'support team', $row->body)]);

        $sent = $this->sent(letter: 'customer account-block');

        $this->assertStringContainsString('please contact with admin or support team', $sent);
        $this->assertStringContainsString('visit the' . self::NAME_THEN, $sent);
        $this->assertStringContainsString(self::FOOT, $sent);
        $this->assertStringNotContainsString($this->inArabic(words: 'mail_text_account_block'), $sent);
    }

    #[DataProvider('whatStandsBesideTheBody')]
    public function test_beside_a_body_he_left_alone_his_own_title_foot_or_copyright_line_stays(string $field, string $his): void
    {
        $this->stored(letter: 'customer forgot-password')->update([$field => $his]);

        $sent = $this->sent(letter: 'customer forgot-password');

        $this->assertStringContainsString($his, $sent);
        $this->assertStringContainsString($this->inArabic(words: 'mail_text_forgot_password'), $sent);
    }

    public static function whatStandsBesideTheBody(): array
    {
        return [
            'the title' => ['title', 'You Asked For A New Password'],
            'the foot' => ['footer_text', 'Please call us for any queries, we are always happy to help.'],
            'the copyright line' => ['copyright_text', 'Copyright ' . date('Y') . ' Rose Corner Trading Company. All right reserved.'],
        ];
    }

    public function test_a_name_the_owner_wrote_into_a_letter_himself_is_not_taken_for_the_former_name_of_the_shop(): void
    {
        $row = $this->stored(letter: 'customer account-block');
        $hisName = static fn (string $text): string => str_replace(self::NAME_THEN, 'The Rose Company', $text);
        $row->update(['body' => $hisName($row->body), 'copyright_text' => $hisName($row->copyright_text)]);

        $this->assertStringContainsString('visit theThe Rose Company', $this->sent(letter: 'customer account-block'));
    }

    public function test_a_letter_that_was_only_switched_off_and_on_again_is_known_by_the_rows_beside_it(): void
    {
        $row = $this->stored(letter: 'customer account-block');
        $row->update(['status' => 0]);
        $row->update(['status' => 1]);

        $sent = $this->sent(letter: 'customer account-block');

        $this->assertStringContainsString($this->inArabic(words: 'mail_text_account_block'), $sent);
        $this->assertStringNotContainsString(self::NAME_THEN, $sent);
    }

    /** He has put a logo or a link on each of them, and has changed no word. */
    #[DataProvider('letters')]
    public function test_a_shop_whose_owner_has_saved_every_letter_once_still_has_them_known_again(string $letter): void
    {
        $this->saveEveryLetterOnce();

        $this->assertSame(['title', 'body', 'footer_text', 'copyright_text'], (new EmailTemplateService)->fieldsNobodyWroteOver(template: $this->stored(letter: $letter)));
    }

    #[DataProvider('linesOfTheOwnerInEveryLetter')]
    public function test_a_line_the_owner_wrote_under_every_letter_stays_under_every_letter(string $his): void
    {
        $this->saveEveryLetterOnce();
        EmailTemplate::query()->update(['copyright_text' => $his]);

        $sent = $this->sent(letter: 'customer forgot-password');

        $this->assertStringContainsString($his, $sent);
        $this->assertStringContainsString($this->inArabic(words: 'mail_text_forgot_password'), $sent);
    }

    /** @return array<string, array{string}> */
    public static function linesOfTheOwnerInEveryLetter(): array
    {
        return [
            'the name of his company' => ['Copyright ' . date('Y') . ' Rose Trading Company. All right reserved.'],
            'the year he opened in' => ['Copyright 1998 ' . self::NAME_NOW . '. All right reserved.'],
        ];
    }

    public function test_the_letter_a_country_was_given_in_a_later_year_is_known_by_the_year_it_was_copied_from(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.notifications.market_templates' => true]);
        Schema::table('email_templates', static fn (Blueprint $table) => $table->string('storefront_country', 2)->nullable());
        app(MarketEmailTemplate::class)->forgetTheSchema();
        $this->saveEveryLetterOnce();
        $this->travel(1)->years();

        $ofKuwait = app(MarketTemplateWriter::class)->openedFor(market: 'KW', platform: $this->stored(letter: 'customer forgot-password'));

        $this->assertSame(['title', 'body', 'footer_text', 'copyright_text'], (new EmailTemplateService)->fieldsNobodyWroteOver(template: $ofKuwait));
    }

    public function test_the_year_of_a_letter_nobody_has_saved_is_the_one_that_stands_in_it(): void
    {
        $in2031 = '2031-02-03 10:00:00';
        EmailTemplate::query()->toBase()->update(['created_at' => $in2031, 'updated_at' => $in2031]);

        $sent = $this->sent(letter: 'customer forgot-password');

        $this->assertStringNotContainsString('All right reserved', $sent);
        $this->assertStringNotContainsString(self::NAME_THEN, $sent);
    }

    public function test_a_row_that_was_missing_is_filled_in_english_whoever_opens_the_page_of_the_letters(): void
    {
        $this->stored(letter: 'customer account-block')->delete();
        (fn () => $this->getEmailTemplateForData(userType: 'customer'))->call(app(EmailTemplatesController::class));

        $this->setStoreLanguages(default: 'en');

        $this->assertStringContainsString('Your account has been blocked.', $this->sent(letter: 'customer account-block'));
    }

    private function fillTheRowsAsTheFirstScriptDid(): void
    {
        foreach (require self::LETTERS as $letter) {
            EmailTemplate::create([
                ...array_map(static fn (string $text): string => strtr($text, ['{companyName}' => self::NAME_THEN, '{websiteUrl}' => self::ADDRESS_THEN]), $letter),
                'template_design_name' => $letter['template_name'],
                'footer_text' => self::FOOT,
                'copyright_text' => 'Copyright ' . date('Y') . ' ' . self::NAME_THEN . '. All right reserved.',
                'status' => 1,
            ]);
        }
    }

    private function saveEveryLetterOnce(): void
    {
        EmailTemplate::all()->each(static fn (EmailTemplate $row): bool => $row->update(['social_media' => ['facebook']]));
    }

    private function stored(string $letter): EmailTemplate
    {
        [$userType, $templateName] = explode(' ', $letter);

        return EmailTemplate::where(['user_type' => $userType, 'template_name' => $templateName])->sole();
    }

    private function inArabic(string $words): string
    {
        $texts = (require lang_path('sa/new-messages.php')) + (require lang_path('sa/messages.php'));

        return strtr($texts[$words], ['{companyName}' => self::NAME_NOW]);
    }

    private function sent(string $letter): string
    {
        [$userType, $templateName] = explode(' ', $letter);
        event(new CustomerStatusUpdateEvent(email: 'reader@example.test', data: [
            'subject' => 'a letter', 'title' => 'a letter', 'userType' => $userType, 'templateName' => $templateName, 'userName' => 'Noura', 'vendorName' => 'Hamad',
            'passwordResetURL' => 'https://jasmine-house.test/reset',
        ]));

        return $this->bodyOfTheEmailTheMailerSent();
    }
}
