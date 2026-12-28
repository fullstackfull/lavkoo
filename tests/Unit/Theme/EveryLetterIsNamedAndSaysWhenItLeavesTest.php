<?php

namespace Tests\Unit\Theme;

use App\Enums\EmailTemplateKey;
use App\Http\Requests\Admin\EmailTemplateRequest;
use App\Services\EmailTemplateService;
use App\Services\Notification\WhatALetterIsFor;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

class EveryLetterIsNamedAndSaysWhenItLeavesTest extends TestCase
{
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberLanguageFiles();

        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function test_a_letter_that_is_added_is_given_a_name_a_moment_and_only_words_it_can_fill_in(): void
    {
        $lists = ['admin' => EmailTemplateKey::ADMIN_EMAIL_LIST, 'vendor' => EmailTemplateKey::VENDOR_EMAIL_LIST, 'customer' => EmailTemplateKey::CUSTOMER_EMAIL_LIST, 'delivery-man' => EmailTemplateKey::DELIVERY_MAN_EMAIL_LIST];
        foreach ($lists as $reader => $letters) {
            foreach ($letters as $letter) {
                $this->assertNotSame(translate(str_replace('-', '_', $letter)), WhatALetterIsFor::nameOf(letter: $letter), "$letter has no name of its own");
                $this->assertNotSame('', WhatALetterIsFor::leavesWhen(letter: $letter), "$letter does not say when it leaves");
                $words = WhatALetterIsFor::filledIn(reader: $reader, letter: $letter);
                $this->assertArrayHasKey('{companyName}', $words);
                preg_match_all('/{[a-zA-Z]+}/', (new EmailTemplateService)->getBodyData(userType: $reader, templateName: $letter), $used);
                $this->assertSame([], array_diff($used[0], array_keys($words)), "$letter uses a word the panel cannot explain");
            }
        }
    }

    public function test_the_pictures_of_a_letter_are_looked_at_before_they_are_kept(): void
    {
        $this->assertSame(['logo', 'icon', 'banner_image'], array_keys((new EmailTemplateRequest)->rules()));
    }

    public function test_pages_can_be_kept_when_no_social_link_is_chosen(): void
    {
        $asked = new EmailTemplateRequest(['title' => ['en' => 'a'], 'body' => ['en' => 'b'], 'button_url' => null, 'footer_text' => ['en' => ''], 'copyright_text' => ['en' => ''], 'pages' => ['contact_us' => 'on']]);
        $kept = (new EmailTemplateService)->getUpdateData(request: $asked, template: null);
        $this->assertSame(['contact_us'], $kept['pages']);
        $this->assertNull($kept['social_media']);
    }
}
