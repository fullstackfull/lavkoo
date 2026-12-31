<?php

namespace Tests\Unit\Storefront;

use App\Enums\EmailTemplateKey;
use App\Services\Notification\BroadcastMarkets;
use App\Services\Notification\NotificationTypeRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\NotificationTypeScanner;
use Tests\TestCase;

/**
 * I1-07: every notification the code sends is listed as necessary or marketing. The scan reads the code for the types it names (NotificationTypeScanner) and fails for one that is not
 * listed and for a listed one that no code names, so a type added to the code is classified when it is added. What the scan cannot read, a type built from a variable, it cannot report.
 */
class NotificationTypeRegistryTest extends TestCase
{
    private function scanner(): NotificationTypeScanner
    {
        return new NotificationTypeScanner();
    }

    // ---- the scan against the code ----------------------------------------------------------------------------------------------

    public function test_every_notification_type_the_code_names_is_classified(): void
    {
        $unclassified = [];

        foreach ($this->scanner()->typesNamedInCode() as $channel => $named) {
            foreach ($named as $type => $place) {
                if (!array_key_exists($type, NotificationTypeRegistry::all()[$channel])) {
                    $unclassified[] = "{$channel} [{$type}], named by {$place}";
                }
            }
        }

        $this->assertSame([], $unclassified, 'These types are sent by the code and are not listed as necessary or marketing in NotificationTypeRegistry.');
    }

    public function test_every_classified_notification_type_is_named_by_the_code(): void
    {
        $unused = [];
        $named = $this->scanner()->typesNamedInCode();

        foreach (NotificationTypeRegistry::all() as $channel => $types) {
            foreach (array_keys($types) as $type) {
                if (!array_key_exists($type, $named[$channel])) {
                    $unused[] = "{$channel} [{$type}]";
                }
            }
        }

        $this->assertSame([], $unused, 'These types are listed in NotificationTypeRegistry and no code names them.');
    }

    public function test_the_scan_sees_the_types_it_claims_to_see(): void
    {
        $named = $this->scanner()->typesNamedInCode();

        foreach (['order_pending_message', 'order_canceled', 'fund_added_by_admin_message', 'auction_won', 'customer_block_message', 'notification', 'theme_version_changed', 'referral_code_used', 'maintenance_mode'] as $type) {
            $this->assertArrayHasKey($type, $named[NotificationTypeRegistry::PUSH]);
        }
        foreach (['order-place', 'forgot-password', 'digital-product-otp', 'AbandonedCartReminderMail', 'AddFundToWallet', 'email-templates.customer-message'] as $type) {
            $this->assertArrayHasKey($type, $named[NotificationTypeRegistry::EMAIL]);
        }
        foreach (['order_created', 'order_status_changed', 'cart_marketing', 'otp'] as $type) {
            $this->assertArrayHasKey($type, $named[NotificationTypeRegistry::WHATSAPP]);
        }
        $this->assertArrayNotHasKey('SendMail', $named[NotificationTypeRegistry::EMAIL], 'the carrier of the templates is not a type of its own');
        $this->assertGreaterThan(60, count($named[NotificationTypeRegistry::PUSH]));
        $this->assertGreaterThan(20, count($named[NotificationTypeRegistry::EMAIL]));
    }

    // ---- what each pattern of the scan reads ------------------------------------------------------------------------------------

    public function test_the_scan_reads_a_new_message_key_in_the_admin_list_and_in_the_message_map(): void
    {
        $adminList = "<?php\nclass S {\n  public function getMessageKeyData(string \$type): array {\n    \$customer = [\n      'order_pending_message',\n      'flash_sale_message',\n    ];\n    return match (\$type) { 'customer' => \$customer };\n  }\n  public function getAddData() {}\n}";
        $messageMap = "<?php\ntrait T {\n  protected function pushNotificationMessage() {\n    \$notificationKey = [\n      'pending' => 'order_pending_message',\n      'promo' => 'flash_sale_message',\n    ];\n    \$data = \$notificationKey[\$key];\n  }\n}";

        $this->assertSame(['order_pending_message', 'flash_sale_message'], $this->scanner()->messageKeysOfTheAdminList($adminList));
        $this->assertSame(['order_pending_message', 'flash_sale_message'], $this->scanner()->messageKeysOfTheMessageMap($messageMap));
        $this->assertSame(['pending', 'promo'], $this->scanner()->keysAnsweredByTheMessageMap($messageMap), 'the keys a sender may pass');
    }

    public function test_the_scan_reads_the_type_a_push_payload_carries_however_it_is_written(): void
    {
        $code = <<<'PHP'
            <?php
            $payload = ['title' => translate('X'), 'order_details_id' => $data['order_details_id'] ?? '', 'type' => 'flash_sale'];
            $notification['type'] = 'campaign';
            $audit = ['subject' => ['type' => 'seller', 'id' => 1]];
            public const TYPE = 'beacon';
            PHP;

        $this->assertEqualsCanonicalizing(['flash_sale', 'campaign', 'beacon'], $this->scanner()->payloadTypesIn($code));
    }

    public function test_the_scan_reads_a_mailable_a_mailed_view_and_a_template_event(): void
    {
        $mailer = "Mail::to(\$user)->send(new \\App\\Mail\\NewPromoMail(\$user)); Mail::to(\$a)->send(new SendMail(\$data)); Mail::send('email-templates.promo', \$data, fn () => 1);";
        $events = "<?php\nclass C {\n protected function events(): array {\n return [\n 'order_created' =>\n 'Order Created',\n 'flash_sale' =>\n 'Flash sale',\n ];\n }\n protected function recipientFields() {}\n}";

        $this->assertSame(['NewPromoMail'], $this->scanner()->mailablesSentIn($mailer));
        $this->assertSame(['LaterMail'], $this->scanner()->mailablesSentIn("SendEmailJob::dispatch(mailTo: \$user['email'], data: new LaterMail(\$user))->afterCommit();"));
        $this->assertSame(['email-templates.promo'], $this->scanner()->viewsMailedIn($mailer));
        $this->assertSame(['order_created', 'flash_sale'], $this->scanner()->eventsOfTheTemplateAutomation($events));
    }

    // ---- the classification -----------------------------------------------------------------------------------------------------

    public function test_the_marketing_types_are_exactly_these(): void
    {
        $marketing = [];
        foreach (NotificationTypeRegistry::all() as $channel => $types) {
            $marketing[$channel] = array_keys(array_filter($types, static fn (string $classification): bool => $classification === NotificationTypeRegistry::MARKETING));
            sort($marketing[$channel]);
        }

        $this->assertSame([
            NotificationTypeRegistry::PUSH => ['notification', 'referral_code_used'],
            NotificationTypeRegistry::EMAIL => ['AbandonedCartReminderMail', 'NewsletterMail', 'PriceDropMail', 'ReviewInvitationMail'],
            NotificationTypeRegistry::WHATSAPP => ['abandoned_cart', 'campaign', 'cart_marketing', 'price_drop', 'review_invitation'],
        ], $marketing);
    }

    public function test_every_type_is_necessary_or_marketing(): void
    {
        foreach (NotificationTypeRegistry::all() as $channel => $types) {
            foreach ($types as $type => $classification) {
                $this->assertContains($classification, [NotificationTypeRegistry::NECESSARY, NotificationTypeRegistry::MARKETING], "{$channel} [{$type}]");
            }
        }
    }

    #[DataProvider('typesOfWhatTheCustomerAlreadyHas')]
    public function test_the_types_of_an_order_a_refund_a_payment_and_a_code_are_necessary(string $channel, string $type): void
    {
        $this->assertSame(NotificationTypeRegistry::NECESSARY, NotificationTypeRegistry::classificationOf(channel: $channel, type: $type));
        $this->assertFalse(NotificationTypeRegistry::isMarketing(channel: $channel, type: $type));
    }

    /** @return array<string, array{string, string}> */
    public static function typesOfWhatTheCustomerAlreadyHas(): array
    {
        $push = ['order_pending_message', 'order_confirmation_message', 'order_processing_message', 'out_for_delivery_message', 'order_delivered_message', 'order_returned_message', 'order_failed_message', 'order_canceled',
            'order_refunded_message', 'refund_request_canceled_message', 'refund_request_status_changed_by_admin', 'order_edit_message', 'order_edit_return_amount_message', 'order_edit_due_payment_message',
            'fund_added_by_admin_message', 'withdraw_request_status_message', 'cash_collect_by_admin_message', 'message_from_seller', 'customer_block_message', 'order', 'refund', 'wallet', 'chatting'];
        $email = ['order-place', 'order-received', 'order-delivered', 'add-fund-to-wallet', 'forgot-password', 'reset-password-verification', 'registration-verification', 'digital-product-otp', 'digital-product-download'];
        $whatsapp = ['order_created', 'order_status_changed', 'otp'];

        $cases = [];
        foreach ([NotificationTypeRegistry::PUSH => $push, NotificationTypeRegistry::EMAIL => $email, NotificationTypeRegistry::WHATSAPP => $whatsapp] as $channel => $types) {
            foreach ($types as $type) {
                $cases["{$channel} {$type}"] = [$channel, $type];
            }
        }

        return $cases;
    }

    public function test_only_the_marketing_senders_ask_the_stop(): void
    {
        $this->assertSame([
            'app/Http/Controllers/Admin/CartMarketingController.php',
            'app/Listeners/SendReferralRegistrationNotificationListener.php',
            // Every kind of message to a customer leaves here, and only the ones that offer something ask it.
            'app/Services/CustomerMessages/CustomerMessenger.php',
            'app/Services/Marketing/Newsletter.php',
            // The admin broadcast's own marketing question (push/notification), asked in the service that answers every market question
            // a broadcast has rather than in the controller, so the send and the resend cannot disagree about it (I1-07).
            'app/Services/Notification/BroadcastMarkets.php',
            'app/Services/Retention/AbandonedCartService.php',
            'app/Services/Storefront/StorefrontMarketingStop.php',
        ], $this->scanner()->filesNaming('StorefrontMarketingStop'), 'A sender that asks the stop is a marketing sender: classify it in NotificationTypeRegistry and list it here. No order, refund, payment or code message asks it.');
    }

    // ---- what the code does today, pinned so that changing it is deliberate ----------------------------------------------------

    /**
     * The admin broadcast (NotificationController::add) sends its customer push to FCM topics and one push to every approved seller.
     *
     * **This docblock said until 2026-12-08 that the stop is never asked, and that is no longer true.** The broadcast now asks it, through
     * BroadcastMarkets::messagesToPublish(), as every marketing type does (I1-07). What is pinned here is what the
     * platform does AS SHIPPED: the switch is off, so the broadcast is published to every market it names exactly as before, and the
     * controller still reads nothing of the storefront system itself -- every market question a broadcast has is answered in one service,
     * which is what keeps the send and the resend from disagreeing. BroadcastMarketTest drives both sides of the switch.
     */
    public function test_the_admin_broadcast_goes_to_one_topic_and_asks_the_stop_only_through_the_one_service(): void
    {
        $broadcast = 'app/Http/Controllers/Admin/Notification/NotificationController.php';
        $named = $this->scanner()->filesNamingEachOf('sendPushNotificationToTopic', 'Storefront');

        $this->assertContains($broadcast, $named['sendPushNotificationToTopic']);
        $this->assertNotContains($broadcast, $named['Storefront'], 'the broadcast reads the storefront system itself instead of through BroadcastMarkets');
        $this->assertSame(NotificationTypeRegistry::MARKETING, NotificationTypeRegistry::classificationOf(channel: NotificationTypeRegistry::PUSH, type: 'notification'));
        $this->assertFalse(app(BroadcastMarkets::class)->asksTheMarketingStop(), 'the stop is asked on an installation that never turned it on');
    }

    /**
     * NotificationAutomationService is named by no other file of the application: nothing calls trigger() or triggerOrderStatusChanged(),
     * so the automation it holds never runs. A finding about the application, not about the marketing stop. Pinned so that wiring it up is
     * a visible change, which has to classify what it then sends.
     */
    public function test_the_notification_automation_has_no_caller(): void
    {
        $this->assertSame(['app/Services/NotificationAutomationService.php'], $this->scanner()->filesNaming('NotificationAutomationService'));
    }

    /**
     * Three pushes the code prepares and never sends. customer_block_message and customer_unblock_message are messages the push map
     * answers to, and their only sender, customerStatusUpdateNotification, is named by no other file. order_edit_due_payment_message is a
     * message the admin can edit and a key the push map's own literal does not answer to, so the due-payment push that OrderManager raises,
     * through OrderEditDuePaymentEvent and its listener, finds no message and sends nothing -- which is what this platform ships, and is
     * asserted of the map as the scanner reads it.
     *
     * Since 2026-12-07 that key, and `refund_request_message` beside it, are added to the map when
     * `config('gcc.notifications.vendor_due_payment_and_refund_request')` is on, which is owner-decisions item 18 and is off by default;
     * `Tests\Feature\Notifications\TheTwoVendorMessagesBehindTheSwitchTest` drives both states through the real senders. Findings about
     * the application, not about the marketing stop. Pinned so that sending any of them is deliberate.
     */
    public function test_the_blocked_customer_pushes_and_the_due_payment_push_are_never_sent(): void
    {
        $answered = $this->scanner()->keysAnsweredByTheMessageMap((string) file_get_contents(base_path('app/Traits/PushNotificationTrait.php')));
        $named = $this->scanner()->filesNamingEachOf('customerStatusUpdateNotification', 'sendPushNotificationAfterDuePayment');

        $this->assertContains('customer_block_message', $answered);
        $this->assertContains('customer_unblock_message', $answered);
        $this->assertSame(['app/Traits/PushNotificationTrait.php'], $named['customerStatusUpdateNotification'], 'their only sender has no caller');

        $this->assertNotContains('order_edit_due_payment_message', $answered, "the push map's literal answers to no such key, so with the switch off the send finds no message");
        $this->assertArrayHasKey('order_edit_due_payment_message', $this->scanner()->typesNamedInCode()[NotificationTypeRegistry::PUSH], 'the admin can still edit the message');
        $this->assertContains('app/Utils/OrderManager.php', $named['sendPushNotificationAfterDuePayment'], 'the push is raised; it is the message that is missing');
    }

    /**
     * A FOURTH thing the code prepares and never sends, found by asking of the e-mail family what the push map was asked of: of the
     * seventeen keys of `App\Enums\EmailTemplateKey`, sixteen are offered on the admin's template screen and sent by a named caller.
     * `order-delivered` is neither. It is declared in the enum, it has a row in `EmailTemplateService`'s hidden-field map, it is
     * classified NECESSARY here -- and it is in none of the four lists that screen reads, so no operator can edit or switch it, and no
     * file of `app/` or `Modules/` names it, in either of the two forms the code names a key by, beyond those three places. There is no title, no body and no sender: it is a vestige of the
     * product this platform was built from, not a message a customer is failing to receive.
     *
     * Pinned rather than built. Writing it would mean authoring a customer-facing e-mail in two languages and switching on a message no
     * tracker criterion asks for, which is the owner's call; the day somebody does, this case fails and the key is already classified.
     */
    public function test_the_delivered_order_email_is_declared_and_offered_to_nobody(): void
    {
        $lists = [EmailTemplateKey::ADMIN_EMAIL_LIST, EmailTemplateKey::VENDOR_EMAIL_LIST, EmailTemplateKey::CUSTOMER_EMAIL_LIST, EmailTemplateKey::DELIVERY_MAN_EMAIL_LIST];

        $this->assertNotContains(EmailTemplateKey::ORDER_DELIVERED, array_merge(...$lists), 'no user type is offered this template, so no row is ever written for it');
        $named = $this->scanner()->filesNamingEachOf("'" . EmailTemplateKey::ORDER_DELIVERED . "'", 'EmailTemplateKey::ORDER_DELIVERED');
        $complaint = 'something now names the delivered-order e-mail. If it SENDS it, add the key to the list the operator edits and give it a title and a body; this case is the measurement that it was sent by nothing.';

        $this->assertSame(
            ['app/Enums/EmailTemplateKey.php', 'app/Services/Notification/NotificationTypeRegistry.php'],
            $named["'" . EmailTemplateKey::ORDER_DELIVERED . "'"],
            $complaint,
        );
        $this->assertSame(
            ['app/Services/EmailTemplateService.php'],
            $named['EmailTemplateKey::ORDER_DELIVERED'],
            $complaint . ' Its one reference is the hidden-field map, which says which fields the screen would hide if the screen offered it.',
        );
        $this->assertSame(
            NotificationTypeRegistry::NECESSARY,
            NotificationTypeRegistry::classificationOf(channel: NotificationTypeRegistry::EMAIL, type: EmailTemplateKey::ORDER_DELIVERED),
            'and it is classified already, so wiring it up does not have to classify it first',
        );
    }

    public function test_a_type_nobody_classified_is_refused_rather_than_guessed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('flash_sale_message');

        NotificationTypeRegistry::isMarketing(channel: NotificationTypeRegistry::PUSH, type: 'flash_sale_message');
    }

    public function test_a_channel_nobody_listed_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        NotificationTypeRegistry::classificationOf(channel: 'sms', type: 'otp');
    }
}
