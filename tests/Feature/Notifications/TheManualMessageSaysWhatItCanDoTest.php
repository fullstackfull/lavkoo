<?php

namespace Tests\Feature\Notifications;

use App\Services\Fulfillment\Support\RefusalInWords;
use App\Services\ManualWhatsAppMessageService;
use Tests\TestCase;

/** Every reason the chat service gives for not writing to a customer is read by a person, so each is a sentence of the panel. */
class TheManualMessageSaysWhatItCanDoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        session()->put('local', 'en');
    }

    public function test_every_reason_of_the_service_has_its_words(): void
    {
        $written = file_get_contents((new \ReflectionClass(ManualWhatsAppMessageService::class))->getFileName());
        preg_match_all("/(?:'reason' =>|\\?|:)\\s*'([A-Z][^']+\\.)'/", $written, $reasons);

        $this->assertGreaterThanOrEqual(7, count($reasons[1]));
        foreach ($reasons[1] as $reason) {
            $said = RefusalInWords::of($reason);
            $this->assertNotSame($reason, $said, "\"{$reason}\" reaches the page as the service wrote it for its log");
        }
    }
}
