<?php

namespace Tests\Unit\Fulfillment;

use App\Services\Fulfillment\Support\RefusalInWords;
use App\Services\Fulfillment\Support\SafeToast;
use ReflectionClassConstant;
use Tests\TestCase;

class ARefusalIsSaidInTheLanguageOfThePanelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        session()->put('local', 'sa');
        app()->setLocale('sa');
    }

    public function test_every_refusal_of_the_list_is_said_in_arabic_and_is_still_written_by_a_service(): void
    {
        $services = '';
        foreach (['Fulfillment', 'SalesChannels', 'OperationalCosts', 'Markets', 'Storefront', 'Shipping', 'Accounting', 'Address'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path("Services/{$folder}"), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $services .= $file->getFilename() === 'RefusalInWords.php' ? '' : file_get_contents($file->getPathname());
            }
        }

        $services .= file_get_contents(app_path('Services/ChatwootService.php')) . file_get_contents(app_path('Services/ManualWhatsAppMessageService.php')) . file_get_contents(app_path('Http/Controllers/Admin/CartMarketingController.php'))
            . file_get_contents(app_path('Services/Notification/WhatsAppTemplate.php'));
        $services = stripslashes($services);

        foreach ((new ReflectionClassConstant(RefusalInWords::class, 'KNOWN'))->getValue() as $written => $key) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', RefusalInWords::of($written), $key);
            foreach (array_filter(preg_split('/:(?:value|\d)|[.:,]/', $written), static fn (string $part): bool => strlen($part) > 6) as $part) {
                $this->assertStringContainsString($part, $services, "nothing says: {$written}");
            }
        }
    }

    /** The sentence showed a number of Saudi Arabia to the staff of a shop in another country, who then typed theirs with that code. */
    public function test_a_number_without_its_country_is_refused_with_one_of_the_shops_own_country_as_the_example(): void
    {
        $this->assertStringEndsWith('+9665xxxxxxxx', RefusalInWords::of('Phone number must include country code.'));

        config(['home.mobiles_begin_with' => '7', 'home.phone.country_code' => '964', 'home.phone.national_length' => 10]);
        $this->assertStringEndsWith('+9647xxxxxxxxx', RefusalInWords::of('Phone number must include country code.'));
    }

    public function test_what_a_refusal_names_stays_in_it_and_is_escaped(): void
    {
        $this->assertSame('اختر دولة المتجر من: SA, <b>AE</b> أو اتركها فارغة', RefusalInWords::of('The storefront country must be one of: SA, <b>AE</b>, or empty.'));
        $this->assertStringContainsString('&lt;b&gt;AE', SafeToast::compose('', 'The storefront country must be one of: SA, <b>AE</b>, or empty.'));
        $this->assertSame('السوق SA معرّف في إعدادات المنصة، ولا يمكن تغيير هذا الحقل من هنا: currency, path', RefusalInWords::of('SA is described by the configuration, and its currency, path cannot be changed here.'));
        $this->assertSame('النص رقم 88 كتبه المدير رقم 1، ويعتمد النصَّ شخص غير كاتبه', RefusalInWords::of('Text 88 was written by admin 1, and a text is approved by someone other than its author.'));
        $this->assertSame('A provider said something else.', RefusalInWords::of('A provider said something else.'));
    }
}
