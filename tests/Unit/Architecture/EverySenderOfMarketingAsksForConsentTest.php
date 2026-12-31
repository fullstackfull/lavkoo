<?php

namespace Tests\Unit\Architecture;

use App\Services\CustomerMessages\MessageKind;
use App\Services\Marketing\MarketingConsent;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\ZenderOtpService;
use App\Utils\SMSModule;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use ReflectionParameter;
use Tests\Support\MethodSource;
use Tests\TestCase;

/**
 * NOTHING IS SENT TO MARKET SOMETHING BY A FILE THAT DOES NOT ASK WHETHER ITS READER AGREED (axis-i:181).
 *
 * What a message is, necessary or marketing, is said where every type of message is listed ({@see NotificationTypeRegistry}), and a type the
 * code names and nobody listed fails there. Here each marketing one is tied to the file that decides who is sent it, and that file has to put
 * the question to the one gate about the channel the message travels by and a purpose of the one list, which is what a customer's box and an
 * unsubscribe link answer.
 *
 * A TEXT MESSAGE HAS NO TYPE, because the only thing sent by SMS is a code that proves who is asking. So the files that send one are listed
 * instead, and a file that is not on the list has to ask the gate about SMS: that is what the first sender of an offer by SMS meets.
 *
 * WHAT IT CANNOT SEE: a sender that talks to a gateway by itself instead of through the services named here.
 */
class EverySenderOfMarketingAsksForConsentTest extends TestCase
{
    /**
     * Every marketing message, the file that decides who is sent it, and the question that file has to ask.
     *
     * @var array<string, array{string, string, string}>
     */
    private const WHO_ASKS = [
        'push referral_code_used' => ['app/Listeners/SendReferralRegistrationNotificationListener.php', 'CHANNEL_PUSH', 'PURPOSE_REFERRAL'],
        // A broadcast goes to a topic and has no reader to ask about, so whoever is put on the topic is asked about, and taken off it again.
        'push notification' => ['app/Services/Notification/BrowserPushTopics.php', 'CHANNEL_PUSH', 'PURPOSE_BROADCAST'],
        'email AbandonedCartReminderMail' => ['app/Services/Retention/AbandonedCartService.php', 'CHANNEL_EMAIL', 'PURPOSE_ABANDONED_CART'],
        'email NewsletterMail' => ['app/Services/Marketing/Newsletter.php', 'CHANNEL_EMAIL', 'PURPOSE_NEWSLETTER'],
        'whatsapp cart_marketing' => ['app/Http/Controllers/Admin/CartMarketingController.php', 'CHANNEL_WHATSAPP', 'PURPOSE_CART_MARKETING'],
        'whatsapp abandoned_cart' => ['app/Services/Retention/AbandonedCartService.php', 'CHANNEL_WHATSAPP', 'PURPOSE_ABANDONED_CART'],
        'email PriceDropMail' => [self::THE_MESSENGER, 'CHANNEL_EMAIL', 'PURPOSE_PRICE_DROP'],
        'whatsapp price_drop' => [self::THE_MESSENGER, 'CHANNEL_WHATSAPP', 'PURPOSE_PRICE_DROP'],
        'email ReviewInvitationMail' => [self::THE_MESSENGER, 'CHANNEL_EMAIL', 'PURPOSE_REVIEW_INVITATION'],
        'whatsapp review_invitation' => [self::THE_MESSENGER, 'CHANNEL_WHATSAPP', 'PURPOSE_REVIEW_INVITATION'],
        'whatsapp campaign' => [self::THE_MESSENGER, 'CHANNEL_WHATSAPP', 'PURPOSE_BROADCAST'],
    ];

    private const THE_MESSENGER = 'app/Services/CustomerMessages/CustomerMessenger.php';

    /** @var array<string, string> the files that try one channel after the other, and the question each puts about the one it is about to use */
    private const ASKS_ABOUT_EACH_CHANNEL_IT_TRIES = [
        'app/Services/Retention/AbandonedCartService.php' => 'channel: $channel, purpose: MarketingConsent::PURPOSE_ABANDONED_CART)',
        self::THE_MESSENGER => 'channel: $channel, purpose: $purpose)',
    ];

    /** The files that send a text message, each with a code that somebody asked for: to sign in, to be verified, to open what they paid for. */
    private const SENDS_A_CODE = [
        'app/Http/Controllers/Admin/ThirdParty/SMSModuleController.php',
        'app/Http/Controllers/Customer/Auth/CustomerAuthController.php',
        'app/Http/Controllers/Customer/Auth/ForgotPasswordController.php',
        'app/Http/Controllers/RestAPI/v1/OrderController.php',
        'app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php',
        'app/Http/Controllers/RestAPI/v1/auth/ForgotPasswordController.php',
        'app/Http/Controllers/RestAPI/v1/auth/PhoneVerificationController.php',
        'app/Http/Controllers/RestAPI/v2/delivery_man/auth/LoginController.php',
        'app/Http/Controllers/RestAPI/v2/seller/auth/ForgotPasswordController.php',
        'app/Http/Controllers/RestAPI/v3/seller/auth/ForgotPasswordController.php',
        'app/Http/Controllers/Vendor/Auth/ForgotPasswordController.php',
        'app/Http/Controllers/Web/WebController.php',
        'app/Services/Refund/GuestOrderKey.php',
        'app/Services/Web/CustomerAuthService.php',
        // The two doors themselves.
        'app/Services/ZenderOtpService.php',
        'app/Utils/SMSModule.php',
    ];

    public function test_every_marketing_message_is_decided_by_a_file_that_asks_about_its_own_channel_and_purpose(): void
    {
        $marketing = [];
        foreach (NotificationTypeRegistry::all() as $channel => $types) {
            foreach (array_keys($types, NotificationTypeRegistry::MARKETING, true) as $type) {
                $marketing[] = "{$channel} {$type}";
            }
        }
        $this->assertEqualsCanonicalizing(array_keys(self::WHO_ASKS), $marketing, 'a marketing message has nobody named here who asks for consent');

        foreach (self::WHO_ASKS as $message => [$file, $channel, $purpose]) {
            $this->assertStringContainsString(
                self::ASKS_ABOUT_EACH_CHANNEL_IT_TRIES[$file] ?? "channel: MarketingConsent::{$channel}, purpose: MarketingConsent::{$purpose},",
                $this->questionsPutToTheGateIn(file: $file),
                "{$file} does not ask whether anybody agreed to '{$message}'",
            );
            $this->assertContains(constant(MarketingConsent::class . "::{$purpose}"), MarketingConsent::PURPOSES, "no box answers for {$purpose}");
        }
    }

    /** The messenger asks about the purpose the kind of its message names, so each kind names the one written above. */
    public function test_every_kind_of_message_that_offers_something_names_the_purpose_it_is_asked_about(): void
    {
        foreach (array_filter(MessageKind::cases(), static fn (MessageKind $kind): bool => $kind->isMarketing()) as $kind) {
            foreach ([NotificationTypeRegistry::EMAIL, NotificationTypeRegistry::WHATSAPP] as $channel) {
                [$file, , $purpose] = self::WHO_ASKS["{$channel} {$kind->typeOn(channel: $channel)}"];

                $this->assertTrue(NotificationTypeRegistry::isMarketing(channel: $channel, type: $kind->typeOn(channel: $channel)));
                if ($file === self::THE_MESSENGER) {
                    $this->assertSame(constant(MarketingConsent::class . "::{$purpose}"), $kind->purpose(), $kind->value);
                }
            }
        }
    }

    /** What offers something is sent from the places written here, and each is given only people who were asked about. A preview is drawn for the panel and sent to nobody. */
    public function test_a_marketing_message_leaves_by_one_way_only(): void
    {
        $kinds = 'app/Services/CustomerMessages/Kinds';
        $preview = 'app/Services/CustomerMessages/MessagePreview.php';

        $this->assertSame(['app/Services/Retention/CartReminderChannels.php'], $this->filesMatching('/new\s+AbandonedCartReminderMail\b/'));
        $this->assertSame(["{$kinds}/WordsToAGroup.php", $preview, 'app/Services/Marketing/Newsletter.php'], $this->filesMatching('/new\s+NewsletterMail\b/'));
        $this->assertSame(["{$kinds}/PriceDrop.php", $preview], $this->filesMatching('/new\s+PriceDropMail\b/'));
        $this->assertSame(["{$kinds}/ReviewInvitation.php", $preview], $this->filesMatching('/new\s+ReviewInvitationMail\b/'));
        $this->assertSame(
            // The other one tells a customer about the state of their own order.
            ['app/Services/Notification/WhatsAppTemplate.php', 'app/Services/NotificationAutomationService.php'],
            $this->filesMatching('/->sendWhatsAppTemplate\(/'),
        );
        $this->assertSame(
            ['app/Http/Controllers/Admin/CartMarketingController.php', self::THE_MESSENGER, 'app/Services/Retention/CartReminderChannels.php'],
            $this->filesMatching('/(?:->templates|\(WhatsAppTemplate::class\))->send\(/'),
        );
    }

    public function test_whoever_sends_a_text_message_sends_a_code_or_asks_for_consent_to_be_sent_an_offer_by_sms(): void
    {
        $senders = $this->filesMatching('/\b(?:SMSModule|SmsGateway)::send\w*\(|\bZenderOtpService\b/');
        $unlisted = array_filter(
            array_diff($senders, self::SENDS_A_CODE),
            fn (string $file): bool => !str_contains($this->questionsPutToTheGateIn(file: $file), 'channel: MarketingConsent::CHANNEL_SMS,'),
        );

        $this->assertSame([], array_values($unlisted), 'a text message is sent by a file that is not known to send a code and does not ask for consent');
        $this->assertSame([], array_values(array_diff(self::SENDS_A_CODE, $senders)), 'a file on the list sends no text message any more');

        // The doors take a number and a code and no words of the sender's own: the text around the code is the gateway account's.
        $this->assertSame(['phone', 'token'], $this->parametersOf(SMSModule::class, 'sendCentralizedSMS'));
        $this->assertSame(['phone', 'otp'], $this->parametersOf(ZenderOtpService::class, 'send'));
    }

    /** What this file asks the consent gate about somebody: each call with its arguments on a line of its own, comments aside. */
    private function questionsPutToTheGateIn(string $file): string
    {
        $code = MethodSource::withoutComments((string) file_get_contents(base_path($file)));
        preg_match_all('/->allows(?:Person|Customer|Email)(\((?:[^()]++|(?1))*\))/', $code, $calls);

        return implode("\n", preg_replace('/\s+/', ' ', $calls[1]));
    }

    /** @return list<string> the files of the application whose code, comments aside, matches */
    private function filesMatching(string $pattern): array
    {
        $matching = [];

        foreach ([app_path(), base_path('Modules')] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                $code = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';

                // The comments are taken out of the few files that are left, because that is the slow half.
                if (preg_match($pattern, $code) === 1 && preg_match($pattern, MethodSource::withoutComments($code)) === 1) {
                    $matching[] = str_replace(base_path() . '/', '', $file->getPathname());
                }
            }
        }
        sort($matching);

        return $matching;
    }

    /** @return list<string> */
    private function parametersOf(string $class, string $method): array
    {
        return array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            (new ReflectionMethod($class, $method))->getParameters(),
        );
    }
}
