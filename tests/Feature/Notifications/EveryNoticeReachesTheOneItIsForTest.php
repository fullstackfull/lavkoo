<?php

namespace Tests\Feature\Notifications;

use App\Enums\EmailTemplateKey;
use App\Events\AddFundToWalletEvent;
use App\Events\CashCollectEvent;
use App\Events\ChattingEvent;
use App\Events\CustomerRegistrationEvent;
use App\Events\CustomerStatusUpdateEvent;
use App\Events\DeliverymanPasswordResetEvent;
use App\Events\DigitalProductDownloadEvent;
use App\Events\DigitalProductOtpVerificationEvent;
use App\Events\EmailVerificationEvent;
use App\Events\OrderEditDuePaymentEvent;
use App\Events\OrderEditEvent;
use App\Events\OrderEditReturnPaymentEvent;
use App\Events\OrderPlacedEvent;
use App\Events\OrderReceivedNotifySellerEvent;
use App\Events\OrderStatusEvent;
use App\Events\PasswordResetEvent;
use App\Events\ProductRequestStatusUpdateEvent;
use App\Events\RefundEvent;
use App\Events\RequestProductRestockEvent;
use App\Events\VendorRegistrationEvent;
use App\Events\WithdrawStatusUpdateEvent;
use App\Models\DeliveryMan;
use App\Models\NotificationMessage;
use App\Models\Order;
use App\Models\Seller;
use App\Models\Translation;
use App\Models\User;
use App\Services\CustomerWalletService;
use App\Services\PushNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Storefront\OrderNotificationTestCase;

/**
 * Each message an operator can word in the panel, raised by the event the platform raises it with: it leaves for the phone or the address of
 * the person it is about and for nobody else's, in the words that person reads, with the order, the shop and the names of that one event.
 */
class EveryNoticeReachesTheOneItIsForTest extends OrderNotificationTestCase
{
    private const DEVICES = ['customer' => 'customer-device', 'seller' => 'seller-device', 'delivery_man' => 'rider-device'];

    private const NAMES = 'the {userName} of {shopName} by {deliveryManName} for {orderId}';

    /** The status an order moves to, where the message is asked for by the status and not by its own name. */
    private const STATUS_OF = [
        'order_pending_message' => 'pending',
        'order_confirmation_message' => 'confirmed',
        'order_processing_message' => 'processing',
        'out_for_delivery_message' => 'out_for_delivery',
        'order_delivered_message' => 'delivered',
        'order_returned_message' => 'returned',
        'order_failed_message' => 'failed',
        'order_canceled' => 'canceled',
    ];

    /** @return array<string, array{string, string}> */
    public static function pushes(): array
    {
        $cases = [];
        foreach (['customer', 'seller', 'delivery_man'] as $userType) {
            foreach (self::keysOf(userType: $userType) as $key) {
                $cases["{$userType} {$key}"] = [$userType, $key];
            }
        }

        return $cases;
    }

    #[DataProvider('pushes')]
    public function test_a_push_reaches_the_phone_it_is_for_in_the_words_of_its_reader(string $userType, string $key): void
    {
        config(['gcc.notifications.vendor_due_payment_and_refund_request' => true]);
        $order = $this->anOrderOfThreePeople();
        $this->word(userType: $userType, key: $key);

        $this->raise(userType: $userType, key: $key, order: $order);

        $told = array_values(array_filter(
            $this->pushesSent(),
            static fn ($push): bool => str_starts_with($push['message']['notification']['body'] ?? $push['message']['data']['body'], "{$userType} {$key} بالعربية"),
        ));
        $this->assertCount(1, $told, "{$userType} {$key} is told once, in the language its reader chose");
        $message = $told[0]['message'];
        $this->assertSame(str_starts_with($key, 'your_referred') ? 'promoter-device' : self::DEVICES[$userType], $message['token']);
        $this->assertNotSame('', $message['notification']['title'] ?? $message['data']['title']);

        $body = $message['notification']['body'] ?? $message['data']['body'];
        if (($message['data']['order_id'] ?? '') !== '') {
            $this->assertSame((string) $order->id, $message['data']['order_id']);
            $this->assertStringEndsWith("for {$order->id}", $body);
            $this->assertStringNotContainsString('{', $body, 'no name of a field reaches a phone');
        }
    }

    #[DataProvider('pushes')]
    public function test_a_push_the_operator_switched_off_reaches_nobody(string $userType, string $key): void
    {
        config(['gcc.notifications.vendor_due_payment_and_refund_request' => true]);
        $order = $this->anOrderOfThreePeople();
        NotificationMessage::query()->update(['status' => 0]);
        $this->word(userType: $userType, key: $key, status: 0);

        $this->raise(userType: $userType, key: $key, order: $order);

        $this->assertSame([], $this->pushesSent());
    }

    /** @return array<string, array{string, string}> */
    public static function letters(): array
    {
        $cases = [];
        foreach (['admin' => EmailTemplateKey::ADMIN_EMAIL_LIST, 'vendor' => EmailTemplateKey::VENDOR_EMAIL_LIST, 'customer' => EmailTemplateKey::CUSTOMER_EMAIL_LIST, 'delivery-man' => EmailTemplateKey::DELIVERY_MAN_EMAIL_LIST] as $userType => $names) {
            foreach ($names as $name) {
                $cases["{$userType} {$name}"] = [$userType, $name];
            }
        }

        return $cases;
    }

    #[DataProvider('letters')]
    public function test_a_letter_reaches_the_address_it_is_for_with_what_it_is_about(string $userType, string $templateName): void
    {
        $this->keepTheLetters();
        $order = $this->anOrderOfThreePeople();
        $this->seedEmailTemplate(templateName: $templateName, userType: $userType, titleInEnglish: "{$userType} {$templateName}", titleInArabic: "{$userType} {$templateName} بالعربية", design: $templateName);
        DB::table('email_templates')->where('template_name', $templateName)->update(['body' => 'to {userName}{vendorName}{adminName}{deliveryManName} for {orderId}']);
        $data = [
            'subject' => "about {$templateName}", 'title' => $templateName, 'userType' => $userType, 'templateName' => $templateName,
            'orderId' => $order->id, 'order' => $order, 'verificationCode' => '482913', 'passwordResetURL' => 'http://localhost/reset/tok-55',
            ['admin' => 'adminName', 'vendor' => 'vendorName', 'customer' => 'userName', 'delivery-man' => 'deliveryManName'][$userType] => 'Noura',
        ];

        event($this->eventOfTheLetter(templateName: $templateName, email: "{$userType}@example.test", data: $data));

        $sent = Mail::mailer(self::CAPTURING_MAILER)->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $letter = $sent[0]->getOriginalMessage();
        $body = $letter->getHtmlBody();
        $this->assertSame("{$userType}@example.test", $letter->getTo()[0]->getAddress());
        $this->assertSame("about {$templateName}", $letter->getSubject());
        $this->assertStringContainsString("{$userType} {$templateName}", $body);
        $this->assertStringContainsString("for {$order->id}", $body);
        $this->assertMatchesRegularExpression('/to (\{\w+\})*Noura(\{\w+\})* for/', $body);

        match ($templateName) {
            EmailTemplateKey::REGISTRATION_VERIFICATION, EmailTemplateKey::DIGITAL_PRODUCT_OTP, EmailTemplateKey::RESET_PASSWORD_VERIFICATION => $this->assertStringContainsString('482913', $body, 'the code is in the letter'),
            EmailTemplateKey::FORGET_PASSWORD => $this->assertStringContainsString('reset/tok-55', $body, 'the way back is in the letter'),
            default => null,
        };
    }

    public function test_a_shop_that_reads_its_own_letter_of_a_new_order_reads_its_number(): void
    {
        $this->keepTheLetters();
        $order = $this->anOrderOfThreePeople();

        event(new OrderReceivedNotifySellerEvent(email: 'seller@example.test', orderId: $order->id));

        $this->assertStringContainsString((string) $order->id, $this->bodyOfTheEmailTheMailerSent());
    }

    public function test_the_phone_that_asked_for_a_product_that_ran_out_is_told_which_product(): void
    {
        event(new RequestProductRestockEvent(key: 'message_from_customer', data: ['firebase_token' => 'seller-device', 'title' => 'كريم', 'body' => '3 طلبات', 'image' => '']));

        $push = $this->theOnePushSent();
        $this->assertSame(['seller-device', 'كريم', '3 طلبات'], [$push['message']['token'], $push['message']['notification']['title'], $push['message']['notification']['body']]);
    }

    private static function keysOf(string $userType): array
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/app/Services/PushNotificationService.php');
        $variable = $userType === 'seller' ? 'vendor' : $userType;
        preg_match('/\$' . $variable . ' = \[(.*?)\];/s', $source, $list);
        preg_match_all("/'([a-z_]+)'/", $list[1], $keys);

        return $keys[1];
    }

    public function test_the_messages_tried_here_are_all_the_panel_offers(): void
    {
        foreach (['customer', 'seller', 'delivery_man'] as $userType) {
            $this->assertSame(app(PushNotificationService::class)->getMessageKeyData(userType: $userType), self::keysOf(userType: $userType));
        }
    }

    private function anOrderOfThreePeople(): Order
    {
        $this->switchStorefrontsOn();
        $sellerId = $this->sellerWhoReadsArabic()->id;
        DB::table('shops')->insert(['seller_id' => $sellerId, 'name' => 'دار الجمال', 'created_at' => now(), 'updated_at' => now()]);
        $customer = $this->customerWhoReadsArabic();
        $this->promoterWhoReads(customerId: $customer->id, language: 'sa');

        return $this->sellOrderIn(country: 'KW', orderId: self::KW_ORDER, orderColumns: [
            'customer_id' => $customer->id,
            'seller_is' => 'seller',
            'seller_id' => $sellerId,
            'delivery_man_id' => $this->deliveryMan(id: 1, token: self::DEVICES['delivery_man'], language: 'sa')->id,
            'deliveryman_charge' => self::CHARGE_STORED,
        ]);
    }

    private function keepTheLetters(): void
    {
        $this->captureTheEmailsTheMailerRenders();
        config(['mail.driver' => self::CAPTURING_MAILER, 'mail.mailer' => self::CAPTURING_MAILER]);
    }

    private function word(string $userType, string $key, int $status = 1): void
    {
        NotificationMessage::where(['user_type' => $userType, 'key' => $key])->delete();
        $row = NotificationMessage::create(['user_type' => $userType, 'key' => $key, 'message' => "{$userType} {$key} in English", 'status' => $status]);
        Translation::create([
            'translationable_type' => NotificationMessage::class, 'translationable_id' => $row->id,
            'locale' => 'sa', 'key' => 'message', 'value' => "{$userType} {$key} بالعربية " . self::NAMES,
        ]);
    }

    private function raise(string $userType, string $key, Order $order): void
    {
        $about = (object) ['key' => self::STATUS_OF[$key] ?? $key, 'type' => $userType, 'order' => $order];
        $language = 'sa';
        $token = self::DEVICES[$userType];

        if ($key === 'fund_added_by_admin_message') {
            app(CustomerWalletService::class)->sendPushNotificationMessage(request: request()->merge(['amount' => 25]), customer: User::find($order->customer_id));

            return;
        }

        event(match (true) {
            str_starts_with($key, 'message_from_') => new ChattingEvent(key: $key, type: $userType, userData: $this->person(userType: $userType, order: $order), messageForm: User::find($order->customer_id)),
            $key === 'withdraw_request_status_message' => new WithdrawStatusUpdateEvent(key: $key, type: $userType, lang: $language, status: 1, fcmToken: $token),
            str_starts_with($key, 'cash_collect_') => new CashCollectEvent(key: $key, type: $userType, lang: $language, amount: 12.5, fcmToken: $token, currencyCode: 'KWD'),
            str_starts_with($key, 'product_request_') => new ProductRequestStatusUpdateEvent(key: $key, type: $userType, lang: $language, fcmToken: $token),
            $key === 'order_refunded_message' => new RefundEvent(status: 'refunded', order: $order, refund: ['id' => 5], orderDetails: null),
            $key === 'refund_request_canceled_message' && $userType === 'customer' => new RefundEvent(status: 'rejected', order: $order, refund: ['id' => 5], orderDetails: null),
            $key === 'refund_request_message' => new RefundEvent(status: 'refund_request', order: $order, refund: ['id' => 5], orderDetails: null),
            $key === 'refund_request_status_changed_by_admin' => new RefundEvent(status: 'approved', order: $order, refund: ['id' => 5], orderDetails: null),
            $key === 'order_edit_message' => new OrderEditEvent(notification: $about),
            $key === 'order_edit_return_amount_message' => new OrderEditReturnPaymentEvent(notification: $about),
            $key === 'order_edit_due_payment_message' => new OrderEditDuePaymentEvent(notification: $about),
            $key === 'new_order_message' => new OrderPlacedEvent(notification: $about),
            str_starts_with($key, 'your_referred') => new OrderStatusEvent(key: $key, type: 'promoter', order: $order),
            default => new OrderStatusEvent(key: $about->key, type: $userType, order: $order),
        });
    }

    private function person(string $userType, Order $order): object
    {
        return match ($userType) {
            'customer' => User::find($order->customer_id),
            'seller' => Seller::find($order->seller_id),
            'delivery_man' => DeliveryMan::find($order->delivery_man_id),
        };
    }

    private function eventOfTheLetter(string $templateName, string $email, array $data): object
    {
        return match ($templateName) {
            EmailTemplateKey::ORDER_PLACE, EmailTemplateKey::ORDER_RECEIVED => new OrderPlacedEvent(email: $email, data: $data),
            EmailTemplateKey::FORGET_PASSWORD => new PasswordResetEvent(email: $email, data: $data),
            EmailTemplateKey::REGISTRATION_VERIFICATION => new EmailVerificationEvent(email: $email, data: $data),
            EmailTemplateKey::REGISTRATION_FROM_POS => new CustomerRegistrationEvent(email: $email, data: $data),
            EmailTemplateKey::ACCOUNT_BLOCK, EmailTemplateKey::ACCOUNT_UNBLOCK => new CustomerStatusUpdateEvent(email: $email, data: $data),
            EmailTemplateKey::DIGITAL_PRODUCT_DOWNLOAD => new DigitalProductDownloadEvent(email: $email, data: $data),
            EmailTemplateKey::DIGITAL_PRODUCT_OTP => new DigitalProductOtpVerificationEvent(email: $email, data: $data),
            EmailTemplateKey::ADD_FUND_TO_WALLET => new AddFundToWalletEvent(email: $email, data: $data),
            EmailTemplateKey::RESET_PASSWORD_VERIFICATION => new DeliverymanPasswordResetEvent(email: $email, data: $data),
            default => new VendorRegistrationEvent(email: $email, data: $data),
        };
    }
}
