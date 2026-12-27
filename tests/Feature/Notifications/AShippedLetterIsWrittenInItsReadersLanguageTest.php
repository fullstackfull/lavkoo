<?php

namespace Tests\Feature\Notifications;

use App\Enums\EmailTemplateKey;
use App\Services\EmailTemplateService;
use App\Services\Notification\MessageLanguage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AShippedLetterIsWrittenInItsReadersLanguageTest extends TestCase
{
    #[DataProvider('letters')]
    public function test_the_words_are_arabic_for_an_arabic_reader_and_english_for_an_english_one(string $userType, string $templateName): void
    {
        foreach (['sa' => true, 'en' => false] as $language => $arabic) {
            $written = $this->inThe(language: $language, userType: $userType, templateName: $templateName);

            $this->assertSame($arabic ? 1 : 0, preg_match('/\p{Arabic}/u', $written), "{$userType}/{$templateName} in {$language}: {$written}");
            $this->assertStringNotContainsString('mail_', $written);
        }

        $names = static fn (string $text): array => array_values(array_unique(self::placeholdersOf(text: $text)));
        $this->assertEqualsCanonicalizing(
            $names($this->inThe(language: 'en', userType: $userType, templateName: $templateName)),
            $names($this->inThe(language: 'sa', userType: $userType, templateName: $templateName)),
        );
    }

    public static function letters(): array
    {
        $lists = [
            'admin' => EmailTemplateKey::ADMIN_EMAIL_LIST, 'vendor' => EmailTemplateKey::VENDOR_EMAIL_LIST,
            'customer' => EmailTemplateKey::CUSTOMER_EMAIL_LIST, 'delivery-man' => EmailTemplateKey::DELIVERY_MAN_EMAIL_LIST,
        ];
        $letters = [];
        foreach ($lists as $userType => $names) {
            foreach ($names as $name) {
                $letters["{$userType} {$name}"] = [$userType, $name];
            }
        }

        return $letters;
    }

    public function test_only_a_body_nobody_wrote_over_is_taken_for_a_shipped_one(): void
    {
        $service = new EmailTemplateService;
        $shippedBefore = '<p><b>Hi {userName},</b></p><p>Please click the link below to change your password.</p>';

        $this->assertTrue($service->isAsShipped(userType: 'customer', templateName: 'forgot-password', body: $shippedBefore));
        $this->assertFalse($service->isAsShipped(userType: 'customer', templateName: 'forgot-password', body: $shippedBefore . ' Our own words.'));
        $this->assertFalse($service->isAsShipped(userType: 'customer', templateName: 'forgot-password', body: null));
    }

    public function test_a_suspended_shop_is_not_told_that_it_can_use_its_panel(): void
    {
        $this->assertStringContainsString('cannot be used', $this->inThe(language: 'en', userType: 'vendor', templateName: 'account-suspended'));
    }

    private function inThe(string $language, string $userType, string $templateName): string
    {
        $service = new EmailTemplateService;

        return app(MessageLanguage::class)->write(language: $language, callback: static fn (): string => preg_replace('/<[^>]+>/', ' ', $service->getTitleData(userType: $userType, templateName: $templateName)
            . ' ' . $service->getBodyData(userType: $userType, templateName: $templateName)));
    }

    /** @return array<int, string> */
    private static function placeholdersOf(string $text): array
    {
        preg_match_all('/\{[a-zA-Z]+\}/', $text, $found);

        return $found[0];
    }
}
