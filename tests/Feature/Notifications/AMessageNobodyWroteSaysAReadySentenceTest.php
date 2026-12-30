<?php

namespace Tests\Feature\Notifications;

use App\Events\OrderStatusEvent;
use App\Models\NotificationMessage;
use App\Models\Order;
use App\Models\Translation;
use App\Services\Notification\RoadOfMessages;
use App\Services\Notification\WhatAMessageSays;
use App\Services\PushNotificationService;
use App\Services\Theme\LocalisedSettings;
use App\Utils\Helpers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Storefront\OrderNotificationTestCase;

/**
 * An installation leaves a note to its owner where the text of a push belongs, "customize your order pending message message" or "order pen message", and switches the message on.
 * The screen of the messages stored the note as the translation of every language as well. Both reached the phones as they stood, an English note on an Arabic phone among them.
 *
 * Until somebody writes a text the phone says a ready sentence in the language of its owner; what somebody wrote is sent as it was, and a message that is switched off stays silent.
 */
class AMessageNobodyWroteSaysAReadySentenceTest extends OrderNotificationTestCase
{
    private const ORDER_ID = 4401;

    private const IN_ENGLISH = 'We have received your order no. 4401. Thank you.';

    private const IN_ARABIC = 'استلمنا طلبك رقم 4401. شكرًا لك.';

    private const EVERY_LANGUAGE = ['en', 'sa', 'ae', 'ks', 'bd', 'es', 'in'];

    public static function whatAnInstallationLeaves(): array
    {
        return [
            'the note of the installer' => ['customize your order pending message message'],
            'the first row of its database' => ['order pen message'],
            'nothing' => [null],
            'a blank' => ['  '],
            'the English sentence a new row begins with' => ['We have received your order no. {orderId}. Thank you.'],
        ];
    }

    #[DataProvider('whatAnInstallationLeaves')]
    public function test_a_note_to_the_owner_never_reaches_a_phone(?string $note): void
    {
        $this->theMessageSays(text: $note, translations: ['sa' => $note]);

        $this->assertSame(self::IN_ARABIC, $this->bodySentToTheCustomerWhoReads('sa'));
    }

    #[DataProvider('whatAnInstallationLeaves')]
    public function test_a_reader_of_english_is_sent_the_english_sentence(?string $note): void
    {
        $this->theMessageSays(text: $note, translations: ['sa' => $note]);

        $this->assertSame(self::IN_ENGLISH, $this->bodySentToTheCustomerWhoReads('en'));
    }

    /** The apps store `ar` for Arabic, which no shop files its texts under: the Arabic an owner had written stayed unread, and an English text was sent in its place. */
    public function test_a_phone_that_asks_for_arabic_is_sent_the_arabic_of_the_shop(): void
    {
        $this->theMessageSays(text: 'Order {orderId} is here', translations: ['sa' => 'وصل الطلب {orderId}']);

        $this->assertSame('وصل الطلب 4401', $this->bodySentToTheCustomerWhoReads('ar'));
    }

    public function test_a_phone_that_asks_for_arabic_is_sent_the_ready_sentence_in_arabic(): void
    {
        $this->theMessageSays(text: 'order pen message', translations: []);

        $this->assertSame(self::IN_ARABIC, $this->bodySentToTheCustomerWhoReads('ar'));
    }

    public function test_a_reader_whose_language_the_shop_has_no_texts_in_is_written_to_in_the_first_language_of_the_shop(): void
    {
        $this->setStoreLanguages(default: 'sa');
        LocalisedSettings::forget();
        $this->theMessageSays(text: 'order pen message', translations: []);

        $this->assertSame(self::IN_ARABIC, $this->bodySentToTheCustomerWhoReads('fr'));
    }

    public function test_a_text_written_for_everybody_is_sent_before_a_ready_sentence(): void
    {
        $this->theMessageSays(text: 'Order {orderId} is here', translations: ['sa' => 'order pen message']);

        $this->assertSame('Order 4401 is here', $this->bodySentToTheCustomerWhoReads('sa'));
    }

    public function test_a_message_that_is_switched_off_is_not_sent(): void
    {
        $this->theMessageSays(text: null, translations: [], isOn: false);

        $this->sendTheCustomerWhoReads('sa');

        $this->assertSame([], $this->pushesSent());
    }

    public function test_a_shop_is_told_of_a_new_order_in_its_own_language(): void
    {
        NotificationMessage::where(['user_type' => 'seller', 'key' => 'new_order_message'])->update(['message' => 'customize your new order message message']);
        $order = $this->anOrder(['seller_id' => $this->sellerWhoReads('ar')->id, 'seller_is' => 'seller']);

        event(new OrderStatusEvent(key: 'new_order_message', type: 'seller', order: $order));

        $this->assertSame('لديك طلب جديد رقم 4401.', $this->theOnePushSent()['message']['notification']['body']);
    }

    /** The app of the sellers asks through a door of its own when a rider hands over cash. */
    public function test_the_other_door_to_the_messages_gives_the_same_answer(): void
    {
        $says = static fn (): mixed => Helpers::push_notificatoin_message('cash_collect_by_seller_message', 'delivery_man', 'ar');
        $message = NotificationMessage::create(['user_type' => 'delivery_man', 'key' => 'cash_collect_by_seller_message', 'message' => 'customize your cash collect by seller message message', 'status' => 1]);
        $this->assertSame('استلم المتجر النقد الذي حصّلته.', $says());

        $message->update(['message' => 'Thank you for the cash']);
        $this->assertSame('Thank you for the cash', $says());

        $message->update(['status' => 0]);
        $this->assertSame(0, $says());
    }

    /** @return array<string, array{string}> */
    public static function readers(): array
    {
        return ['customers' => ['customer'], 'shops' => ['seller'], 'riders' => ['delivery_man']];
    }

    /** Only what the sender fills in may stand in braces, or the braces themselves would arrive. */
    #[DataProvider('readers')]
    public function test_every_message_has_a_ready_sentence_in_every_language(string $userType): void
    {
        $this->theShopSpeaksEveryLanguage();
        $says = app(WhatAMessageSays::class);

        foreach (app(PushNotificationService::class)->getMessageKeyData(userType: $userType) as $key) {
            $sentences = array_map(static fn (string $language): string => $says->readySentence(userType: $userType, key: $key, language: $language), array_combine(self::EVERY_LANGUAGE, self::EVERY_LANGUAGE));

            $this->assertNotContains('', $sentences, "{$key} has no ready sentence");
            $this->assertCount(5, array_unique($sentences), "{$key} says the same in two languages: " . json_encode($sentences, JSON_UNESCAPED_UNICODE));
            foreach ($sentences as $language => $sentence) {
                preg_match_all('/\{\w+\}/', $sentence, $inBraces);
                $this->assertSame([], array_diff($inBraces[0], array_keys(app(RoadOfMessages::class)->wordsOf($key))), "{$key} in {$language} asks for a word that nobody fills in");
            }
        }
    }

    /** @param array<string, string|null> $translations text by language */
    private function theMessageSays(?string $text, array $translations, bool $isOn = true): void
    {
        $message = NotificationMessage::where(['user_type' => 'customer', 'key' => 'order_pending_message'])->sole();
        $message->update(['message' => $text, 'status' => (int) $isOn]);
        foreach (array_filter($translations, is_string(...)) as $language => $translated) {
            Translation::create(['translationable_type' => NotificationMessage::class, 'translationable_id' => $message->id, 'locale' => $language, 'key' => $message->key, 'value' => $translated]);
        }
    }

    private function bodySentToTheCustomerWhoReads(string $language): string
    {
        $this->sendTheCustomerWhoReads($language);

        return $this->theOnePushSent()['message']['notification']['body'];
    }

    private function sendTheCustomerWhoReads(string $language): void
    {
        $customer = $this->makeCustomer(['cm_firebase_token' => 'customer-device', 'app_language' => $language]);

        event(new OrderStatusEvent(key: 'pending', type: 'customer', order: $this->anOrder(['customer_id' => $customer->id])));
    }

    /** @param array<string, mixed> $columns */
    private function anOrder(array $columns): Order
    {
        DB::table('orders')->insert(['id' => self::ORDER_ID, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(), ...$columns]);

        return Order::findOrFail(self::ORDER_ID);
    }

    private function theShopSpeaksEveryLanguage(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode(array_map(
            static fn (string $code): array => ['id' => $code, 'name' => $code, 'code' => $code, 'direction' => 'ltr', 'status' => 1, 'default' => $code === 'en'],
            self::EVERY_LANGUAGE,
        ))]);
        Cache::flush();
        LocalisedSettings::forget();
    }
}
