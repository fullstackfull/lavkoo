<?php

namespace Tests\Feature\Security;

use App\Events\DigitalProductOtpVerificationEvent;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAGuestOfTheApp;
use Tests\Support\KeepsOrderDebugLogClean;

/** The code a buyer is sent for a bought file has six digits through every door that sends one, as the field of the app, and the window of the website has a place for each (SEC-18). */
final class TheCodeOfAFileHasSixDigitsTest extends ApiAddressTestCase
{
    use BuildsAGuestOfTheApp;
    use KeepsOrderDebugLogClean;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheShopOfAGuest();
        $this->rememberOrderDebugLog();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->setTheShopsSetting('mail_config', '{"status":1}');
        Event::fake([DigitalProductOtpVerificationEvent::class]);
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();
        $this->removeTheFilesOfTheShop();

        parent::tearDown();
    }

    public function test_every_door_sends_six_digits_and_the_window_has_six_places(): void
    {
        $guest = $this->aNewGuest(keepsASecret: false)['id'];
        $line = $this->giveTheGuestWhatAGuestCanOwn($guest)['guide'];

        $answers = [];
        foreach ([
            'the website' => ['GET', "/digital-product-download/{$line}"],
            'the website, once more' => ['POST', '/digital-product-download-otp-reset'],
            'the app' => ['GET', "/api/v1/customer/order/digital-product-download/{$line}?guest_id={$guest}"],
            'the app, once more' => ['POST', '/api/v1/customer/order/digital-product-download-otp-resend'],
        ] as $door => [$method, $address]) {
            DB::table('digital_product_otp_verifications')->delete();

            $answers[$door] = $this->json($method, $address, $method === 'POST' ? ['guest_id' => $guest, 'order_details_id' => $line] : [])->assertOk();

            $code = (string) DB::table('digital_product_otp_verifications')->value('token');
            $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $code, $door);
            Event::assertDispatched(DigitalProductOtpVerificationEvent::class, static fn (DigitalProductOtpVerificationEvent $letter): bool => (string) $letter->data['verificationCode'] === $code);
        }

        $this->assertSame(6, substr_count((string) $answers['the website']->json('view'), 'name="opt-field[]"'));
        $this->assertStringContainsString('otp_value.length === otp_fields.length', (string) file_get_contents(public_path('assets/front-end/js/tracking.js')));
    }
}
