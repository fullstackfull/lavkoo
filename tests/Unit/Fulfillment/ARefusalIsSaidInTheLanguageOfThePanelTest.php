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
        foreach (['Fulfillment', 'SalesChannels', 'OperationalCosts'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path("Services/{$folder}"), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $services .= $file->getFilename() === 'RefusalInWords.php' ? '' : file_get_contents($file->getPathname());
            }
        }

        foreach ((new ReflectionClassConstant(RefusalInWords::class, 'KNOWN'))->getValue() as $written => $key) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', RefusalInWords::of($written), $key);
            $this->assertStringContainsString(str_replace(':value', '', explode(':value', $written)[0]), $services, "nothing says: {$written}");
        }
    }

    public function test_what_a_refusal_names_stays_in_it_and_is_escaped(): void
    {
        $this->assertSame('اختر دولة المتجر من: SA, <b>AE</b> أو اتركها فارغة', RefusalInWords::of('The storefront country must be one of: SA, <b>AE</b>, or empty.'));
        $this->assertStringContainsString('&lt;b&gt;AE', SafeToast::compose('', 'The storefront country must be one of: SA, <b>AE</b>, or empty.'));
        $this->assertSame('A provider said something else.', RefusalInWords::of('A provider said something else.'));
    }
}
